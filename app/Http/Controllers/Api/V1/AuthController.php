<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Phone;
use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\DeviceLogin;
use App\Models\DeviceToken;
use App\Models\Merchant;
use App\Models\MerchantChangeRequest;
use App\Models\Rank;
use App\Models\User;
use App\Services\Otp\OtpChallengeStarter;
use App\Services\Otp\OtpChannel;
use App\Services\Store\CartService;
use App\Services\WhatsApp\WhatsAppOtpService;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AuthController extends ApiController
{
    /** Every app session. */
    private const ABILITY_APP = 'app';

    /** Sessions opened with a WhatsApp code, which may set a password without knowing the old one. */
    private const ABILITY_SET_PASSWORD = 'set-password';

    public function __construct(
        protected WhatsAppOtpService $whatsAppOtp,
        protected OtpChallengeStarter $otpStarter,
    ) {}

    /**
     * Step 1 (older app builds): always WhatsApp - get a challenge code the customer must
     * send to our WhatsApp number.
     */
    public function start(Request $request): JsonResponse
    {
        return $this->startVerification($request, OtpChannel::WHATSAPP);
    }

    /**
     * Step 1: verify the number on the channel chosen in the dashboard. Over WhatsApp the
     * customer sends us a code first and the app polls /check; over SMS the OTP is texted
     * at once and the app goes straight to code entry. Used to register a new number and
     * to sign in when the password and PIN are both forgotten.
     */
    public function otpStart(Request $request): JsonResponse
    {
        return $this->startVerification($request, null);
    }

    private function startVerification(Request $request, ?string $channel): JsonResponse
    {
        $request->merge(['phone' => Phone::normalize((string) $request->input('phone'))]);

        $validated = $request->validate([
            'phone' => ['required', 'regex:'.Phone::PATTERN],
            'full_name' => ['nullable', 'string', 'max:255'],
        ]);

        $started = $this->otpStarter->start($validated['phone'], [
            'purpose' => 'login',
            'full_name' => $validated['full_name'] ?? null,
        ], $channel);

        return $this->ok($started, $started['channel'] === OtpChannel::SMS
            ? __('api.auth.sms_sent')
            : __('api.auth.challenge_created'));
    }

    /**
     * Step 2 (poll): has the customer's message arrived? If so the OTP has been sent to them.
     */
    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate(['challenge_id' => ['required', 'string', 'max:100']]);

        if (! $this->whatsAppOtp->find($validated['challenge_id'])) {
            throw new ApiException('CHALLENGE_EXPIRED', __('store.auth.wa_expired'), 410);
        }

        try {
            $sent = $this->whatsAppOtp->sendOtpIfChallengeReceived($validated['challenge_id']);
        } catch (Throwable $e) {
            report($e);

            throw new ApiException('WHATSAPP_UNAVAILABLE', __('store.auth.wa_unavailable'), 503);
        }

        return $this->ok([
            'otp_sent' => $sent,
            'otp_expires_in_seconds' => $sent ? WhatsAppOtpService::OTP_MINUTES * 60 : null,
        ]);
    }

    /**
     * Step 3: exchange the OTP for an access token (the account is created on first sign-in).
     */
    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'string', 'max:100'],
            'otp' => ['required', 'digits:6'],
            'device_name' => ['required', 'string', 'max:100'],
            'device_token' => ['nullable', 'string', 'max:512'],
            'platform' => ['nullable', Rule::in(['android', 'ios'])],
        ]);

        $pending = $this->whatsAppOtp->find($validated['challenge_id']);

        // A challenge started for something else (e.g. changing a phone number) cannot sign anyone in
        if (! $pending || ($pending['meta']['purpose'] ?? 'login') !== 'login') {
            throw new ApiException('CHALLENGE_EXPIRED', __('store.auth.wa_expired'), 410);
        }

        $challenge = $this->whatsAppOtp->verify($validated['challenge_id'], $validated['otp']);

        if (! $challenge) {
            throw new ApiException('INVALID_OTP', __('store.auth.wa_wrong_otp'), 422);
        }

        $user = DB::transaction(fn () => $this->resolveUser($challenge));

        $this->ensureMaySignIn($user);

        $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now()])->save();

        // Having just proved the number, this session may also choose a new password
        return $this->issueSession($user, $validated, [self::ABILITY_APP, self::ABILITY_SET_PASSWORD]);
    }

    /**
     * How a phone number signs in: with its password, or over WhatsApp when it has none
     * (which is also how a new number registers).
     */
    public function methods(Request $request): JsonResponse
    {
        $request->merge(['phone' => Phone::normalize((string) $request->input('phone'))]);
        $validated = $request->validate(['phone' => ['required', 'regex:'.Phone::PATTERN]]);

        return $this->ok([
            'has_password' => User::where('phone_number', $validated['phone'])
                ->where('role', '!=', 'admin')
                ->whereNotNull('password_set_at')
                ->exists(),
            // Where a code goes when one is needed (new number, forgotten password)
            'otp_channel' => OtpChannel::current(),
        ]);
    }

    /**
     * Sign in with phone number and password.
     */
    public function login(Request $request): JsonResponse
    {
        $request->merge(['phone' => Phone::normalize((string) $request->input('phone'))]);

        $validated = $request->validate([
            'phone' => ['required', 'regex:'.Phone::PATTERN],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
            'device_token' => ['nullable', 'string', 'max:512'],
            'platform' => ['nullable', Rule::in(['android', 'ios'])],
        ]);

        $user = User::where('phone_number', $validated['phone'])->first();

        // One answer for "no such account" and "wrong password", so numbers cannot be probed
        if (! $user || $user->role === 'admin' || ! Hash::check($validated['password'], $user->password)) {
            throw new ApiException('INVALID_CREDENTIALS', __('api.auth.invalid_credentials'), 422);
        }

        $this->ensureMaySignIn($user);

        // Accounts registered on the website before this flag existed
        if ($user->password_set_at === null) {
            $user->forceFill(['password_set_at' => now()])->save();
        }
        $this->customerOf($user);

        return $this->issueSession($user, $validated, [self::ABILITY_APP]);
    }

    /**
     * First-time details after a WhatsApp sign-up: a name and a password of the customer's own.
     */
    public function completeProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureMaySetPassword($request);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'governorate' => ['nullable', 'string', 'max:100'],
            'area' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $user, $validated) {
            $user->full_name = $validated['full_name'];
            if (! empty($validated['email'])) {
                $user->email = $validated['email'];
            }
            if (! empty($validated['governorate'])) {
                $user->governorate = $validated['governorate'];
            }
            if (! empty($validated['area'])) {
                $user->area = $validated['area'];
            }
            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'password_set_at' => now(),
            ])->save();

            if (! empty($validated['date_of_birth'])) {
                $this->customer($request)->update(['date_of_birth' => $validated['date_of_birth']]);
            }
        });

        return $this->ok($this->profile($request)->getData(true)['data'], __('api.auth.profile_completed'));
    }

    /**
     * Change the password. A session opened with a WhatsApp code may do so without the old one,
     * which is how a forgotten password is replaced.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $verifiedByOtp = $user->currentAccessToken()->can(self::ABILITY_SET_PASSWORD);

        $validated = $request->validate([
            'current_password' => [$verifiedByOtp ? 'nullable' : 'required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! $verifiedByOtp && ! Hash::check($validated['current_password'], $user->password)) {
            throw new ApiException('WRONG_PASSWORD', __('api.auth.wrong_current_password'), 422);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'password_set_at' => now(),
        ])->save();

        // Whoever knew the old password is signed out everywhere else
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();
        // Other phones must prove themselves again with the new password
        DeviceLogin::where('user_id', $user->id)->where('device_name', '!=', $user->currentAccessToken()->name)->delete();

        return $this->ok(null, __('api.auth.password_updated'));
    }

    public function logout(Request $request): JsonResponse
    {
        $validated = $request->validate(['device_token' => ['nullable', 'string', 'max:512']]);

        // Stop pushing to this device once it is signed out
        if (! empty($validated['device_token'])) {
            DeviceToken::where('user_id', $request->user()->id)->where('token', $validated['device_token'])->delete();
        }

        $request->user()->currentAccessToken()->delete();

        return $this->ok(null, __('api.auth.signed_out'));
    }

    public function logoutAll(Request $request): JsonResponse
    {
        DeviceToken::where('user_id', $request->user()->id)->delete();
        // Signing out everywhere also stops every phone signing back in on its own
        DeviceLogin::where('user_id', $request->user()->id)->delete();
        $request->user()->tokens()->delete();

        return $this->ok(null, __('api.auth.signed_out'));
    }

    /**
     * Let this phone sign back in without the password, once the customer has locked the
     * app with fingerprint, Face ID or the app PIN. Returns a secret the phone keeps in its
     * encrypted storage; asking again replaces it.
     */
    public function enableQuickLogin(Request $request): JsonResponse
    {
        $validated = $request->validate(['device_name' => ['required', 'string', 'max:100']]);
        $secret = Str::random(64);

        // A device name belongs to one install, so a new account on it replaces the old one
        DeviceLogin::updateOrCreate(
            ['device_name' => $validated['device_name']],
            ['user_id' => $request->user()->id, 'secret_hash' => DeviceLogin::hash($secret), 'last_used_at' => null],
        );

        return $this->ok(['secret' => $secret]);
    }

    /**
     * Sign in with the phone's secret instead of the password. The app only sends it after
     * the customer has confirmed themselves on the phone.
     */
    public function quickLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_name' => ['required', 'string', 'max:100'],
            'secret' => ['required', 'string', 'size:64'],
            'device_token' => ['nullable', 'string', 'max:512'],
            'platform' => ['nullable', Rule::in(['android', 'ios'])],
        ]);

        $login = DeviceLogin::with('user')->where('device_name', $validated['device_name'])->first();

        if (! $login || ! hash_equals($login->secret_hash, DeviceLogin::hash($validated['secret'])) || ! $login->user) {
            throw new ApiException('QUICK_LOGIN_INVALID', __('api.auth.quick_login_invalid'), 422);
        }

        $this->ensureMaySignIn($login->user);
        $login->forceFill(['last_used_at' => now()])->save();

        return $this->issueSession($login->user, $validated, [self::ABILITY_APP]);
    }

    public function disableQuickLogin(Request $request): JsonResponse
    {
        $validated = $request->validate(['device_name' => ['required', 'string', 'max:100']]);

        DeviceLogin::where('user_id', $request->user()->id)->where('device_name', $validated['device_name'])->delete();

        return $this->ok(null, __('api.saved'));
    }

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->ok([
            'user' => ApiPresenter::user($user),
            'customer' => ApiPresenter::wallet($this->customer($request)),
            'merchant' => $user->merchant ? ApiPresenter::merchant($user->merchant) : null,
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'preferred_language' => ['sometimes', 'required', Rule::in(['ar', 'en'])],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'governorate' => ['sometimes', 'nullable', 'string', 'max:100'],
            'area' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $user->fill(collect($validated)->only(['full_name', 'preferred_language', 'governorate', 'area'])->all());
        if (array_key_exists('email', $validated) && $validated['email']) {
            $user->email = $validated['email'];
        }
        $user->save();

        if (array_key_exists('date_of_birth', $validated)) {
            $this->customer($request)->update(['date_of_birth' => $validated['date_of_birth']]);
        }

        return $this->profile($request);
    }

    public function deviceToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', Rule::in(['android', 'ios'])],
        ]);

        DeviceToken::register($request->user(), $validated['device_token'], $validated['platform'] ?? null);

        return $this->ok(null, __('api.saved'));
    }

    private function ensureMaySignIn(User $user): void
    {
        if ($user->role === 'admin') {
            throw new ApiException('FORBIDDEN', __('api.forbidden'), 403);
        }

        if (! $user->is_active) {
            throw new ApiException('ACCOUNT_FROZEN_FRAUD', __('api.account_frozen'), 403);
        }
    }

    private function ensureMaySetPassword(Request $request): void
    {
        if (! $request->user()->currentAccessToken()->can(self::ABILITY_SET_PASSWORD)) {
            throw new ApiException('OTP_REQUIRED', __('api.auth.verify_to_set_password'), 403);
        }
    }

    /**
     * Record the sign-in and hand the app its access token.
     *
     * @param  array{device_name: string, device_token?: ?string, platform?: ?string}  $device
     * @param  list<string>  $abilities
     */
    private function issueSession(User $user, array $device, array $abilities): JsonResponse
    {
        $user->forceFill(['last_login_at' => now()])->save();
        $user->load('boundMerchant');

        if (! empty($device['device_token'])) {
            DeviceToken::register($user, $device['device_token'], $device['platform'] ?? null);
        }

        // One live token per device
        $user->tokens()->where('name', $device['device_name'])->delete();
        $token = $user->createToken($device['device_name'], $abilities);

        return $this->ok([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String()
                ?? (config('sanctum.expiration') ? now()->addMinutes(config('sanctum.expiration'))->toIso8601String() : null),
            'is_new_user' => $user->wasRecentlyCreated,
            'user' => ApiPresenter::user($user),
            'customer' => ApiPresenter::wallet($this->customerOf($user)),
        ], __('api.auth.signed_in'));
    }

    private function resolveUser(array $challenge): User
    {
        $user = User::where('phone_number', $challenge['phone'])->lockForUpdate()->first();

        if (! $user) {
            $user = User::create([
                'full_name' => $challenge['meta']['full_name'] ?: __('api.auth.default_name'),
                'phone_number' => $challenge['phone'],
                'email' => $challenge['phone'].'@customer.maqam-eg.com',
                'password' => Hash::make(Str::random(40)),
                'role' => 'customer',
                'is_active' => true,
                'preferred_language' => app()->getLocale(),
            ]);
        }

        $this->customerOf($user);

        return $user;
    }

    private function customerOf(User $user): Customer
    {
        return $user->customer()->firstOrCreate([], [
            'rank_id' => Rank::where('is_active', true)->orderBy('min_points')->value('id'),
            'points_balance' => 0,
            'total_points_earned' => 0,
            'total_points_spent' => 0,
        ]);
    }

    /**
     * Bind the signed-in user to a merchant, once. After this, scans auto-credit the merchant.
     */
    public function bindMerchant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'merchant_code' => ['required', 'string', 'max:50'],
        ]);

        $user = $request->user();

        if ($user->bound_merchant_id) {
            throw new ApiException('ALREADY_BOUND', __('api.merchant.already_bound'), 409);
        }

        $merchant = Merchant::where('merchant_code', trim($validated['merchant_code']))
            ->where('is_approved', true)->first();

        if (! $merchant) {
            throw new ApiException('MERCHANT_NOT_FOUND', __('api.qr.merchant_not_found'), 422);
        }

        if ($merchant->user_id === $user->id) {
            throw new ApiException('MERCHANT_SELF_BIND', __('api.merchant.cannot_bind_self'), 422);
        }

        $user->update(['bound_merchant_id' => $merchant->id]);
        $user->load('boundMerchant');

        return $this->ok([
            'user' => ApiPresenter::user($user),
        ], __('api.merchant.bound'));
    }

    public function requestMerchantChange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'merchant_code' => ['required', 'string', 'max:50'],
        ]);

        $user = $request->user();

        if (! $user->bound_merchant_id) {
            throw new ApiException('NOT_BOUND', __('api.merchant.not_bound'), 422);
        }

        $pending = MerchantChangeRequest::where('user_id', $user->id)
            ->where('status', 'pending')->exists();

        if ($pending) {
            throw new ApiException('CHANGE_PENDING', __('api.merchant.change_pending'), 409);
        }

        $merchant = Merchant::where('merchant_code', trim($validated['merchant_code']))
            ->where('is_approved', true)->first();

        if (! $merchant) {
            throw new ApiException('MERCHANT_NOT_FOUND', __('api.qr.merchant_not_found'), 422);
        }

        if ($merchant->id === $user->bound_merchant_id) {
            throw new ApiException('SAME_MERCHANT', __('api.merchant.same_merchant'), 422);
        }

        MerchantChangeRequest::create([
            'user_id' => $user->id,
            'current_merchant_id' => $user->bound_merchant_id,
            'requested_merchant_code' => $validated['merchant_code'],
            'requested_merchant_id' => $merchant->id,
        ]);

        return $this->ok(null, __('api.merchant.change_requested'));
    }

    public function merchantChangeStatus(Request $request): JsonResponse
    {
        $latest = MerchantChangeRequest::where('user_id', $request->user()->id)
            ->latest()->first();

        return $this->ok($latest ? [
            'status' => $latest->status,
            'requested_merchant' => $latest->requestedMerchant
                ? ApiPresenter::merchant($latest->requestedMerchant)
                : null,
            'reviewed_at' => $latest->reviewed_at?->toIso8601String(),
        ] : null);
    }
}

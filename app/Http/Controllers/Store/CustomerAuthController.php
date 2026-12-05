<?php

namespace App\Http\Controllers\Store;

use App\Exceptions\ApiException;
use App\Support\Phone;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Rank;
use App\Models\User;
use App\Services\Otp\OtpChallengeStarter;
use App\Services\Otp\OtpChannel;
use App\Services\Store\CartService;
use App\Services\WhatsApp\WhatsAppOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CustomerAuthController extends Controller
{
    public function __construct(
        protected CartService $cartService,
        protected WhatsAppOtpService $whatsAppOtp,
        protected OtpChallengeStarter $otpStarter
    ) {}

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('store.profile');
        }

        return view('store.auth.login', [
            'otpChannel' => OtpChannel::current(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string'],
            'password' => ['nullable', 'string'],
        ]);

        $cleanPhone = Phone::normalize($validated['phone']);

        $user = User::where('phone_number', $cleanPhone)
            ->orWhere('email', $validated['phone'])
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'phone' => __('store.auth.user_not_found'),
            ]);
        }

        $this->ensureActive($user);

        if (empty($validated['password'])) {
            try {
                $started = $this->otpStarter->start($user->phone_number, ['purpose' => 'store_login']);
            } catch (ApiException $e) {
                throw ValidationException::withMessages([
                    'phone' => $e->getMessage(),
                ]);
            }

            session([
                'whatsapp_otp_id' => $started['challenge_id'],
                'otp_channel' => $started['channel'],
            ]);

            return redirect()->route('store.login.whatsapp');
        }

        if (! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => __('store.auth.wrong_password'),
            ]);
        }

        return $this->completeLogin($user);
    }

    public function showWhatsApp(): View|RedirectResponse
    {
        $challenge = $this->whatsAppOtp->find(session('whatsapp_otp_id'));

        if (! $challenge) {
            return redirect()->route('store.login')->withErrors(['phone' => __('store.auth.wa_expired')]);
        }

        $channel = session('otp_channel', $challenge['code'] === null ? OtpChannel::SMS : OtpChannel::WHATSAPP);
        $businessNumber = $channel === OtpChannel::WHATSAPP ? $this->whatsAppOtp->businessNumber() : null;

        if ($channel === OtpChannel::WHATSAPP && ! $businessNumber) {
            return redirect()->route('store.login')->withErrors(['phone' => __('store.auth.wa_expired')]);
        }

        return view('store.auth.whatsapp', [
            'channel' => $channel,
            'code' => $challenge['code'],
            'businessNumber' => $businessNumber,
            'otpSent' => $challenge['otp_hash'] !== null,
        ]);
    }

    public function checkWhatsApp(): JsonResponse
    {
        $id = session('whatsapp_otp_id');

        if (! $this->whatsAppOtp->find($id)) {
            return response()->json(['expired' => true]);
        }

        try {
            return response()->json(['sent' => $this->whatsAppOtp->sendOtpIfChallengeReceived($id)]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['sent' => false, 'message' => __('store.auth.wa_unavailable')], 502);
        }
    }

    public function verifyWhatsApp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $id = session('whatsapp_otp_id');

        if (! $this->whatsAppOtp->find($id)) {
            return redirect()->route('store.login')->withErrors(['phone' => __('store.auth.wa_expired')]);
        }

        $challenge = $this->whatsAppOtp->verify($id, $validated['otp']);
        $user = $challenge ? User::where('phone_number', $challenge['phone'])->first() : null;

        if (! $user) {
            throw ValidationException::withMessages([
                'otp' => __('store.auth.wa_wrong_otp'),
            ]);
        }

        $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now()])->save();
        session()->forget(['whatsapp_otp_id', 'otp_channel']);

        return $this->completeLogin($user);
    }

    private function completeLogin(User $user): RedirectResponse
    {
        $this->ensureActive($user);

        // Logging in regenerates the session id, so remember the guest cart's id first
        $guestSessionId = session()->getId();
        Auth::login($user, true);

        $this->cartService->transferGuestCartToUser($user->id, $guestSessionId);

        return redirect()->intended(route('store.profile'))
            ->with('success', __('store.auth.welcome_back', ['name' => $user->full_name]))
            ->with('ask_permissions', true);
    }

    /**
     * A frozen account (admin "freeze") must not sign in on the website either.
     */
    private function ensureActive(User $user): void
    {
        if (! $user->is_active) {
            throw ValidationException::withMessages(['phone' => __('api.account_frozen')]);
        }
    }

    public function showRegister(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('store.profile');
        }

        return view('store.auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'))]);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'regex:'.Phone::PATTERN],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $cleanPhone = $validated['phone'];

        if (User::where('phone_number', $cleanPhone)->exists()) {
            throw ValidationException::withMessages([
                'phone' => __('store.auth.phone_taken'),
            ]);
        }

        $user = User::create([
            'full_name' => $validated['full_name'],
            'phone_number' => $cleanPhone,
            'email' => $validated['email'] ?? ($cleanPhone.'@customer.maqam-eg.com'),
            'password' => Hash::make($validated['password']),
            'role' => 'customer',
            'is_active' => true,
            'preferred_language' => app()->getLocale(),
        ]);
        $user->forceFill(['password_set_at' => now()])->save();

        $silverRank = Rank::where('name_en', 'Silver')->first() ?? Rank::first();
        Customer::create([
            'user_id' => $user->id,
            'rank_id' => $silverRank?->id,
            'points_balance' => 0,
            'total_points_earned' => 0,
            'total_points_spent' => 0,
        ]);

        $guestSessionId = session()->getId();
        Auth::login($user, true);

        // Bring along what they put in the cart before registering
        $this->cartService->transferGuestCartToUser($user->id, $guestSessionId);

        return redirect()->intended(route('store.profile'))
            ->with('success', __('store.auth.registration_successful'))
            ->with('ask_permissions', true);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('store.home')->with('success', __('store.auth.logged_out'));
    }
}

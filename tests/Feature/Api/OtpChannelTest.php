<?php

namespace Tests\Feature\Api;

use App\Models\Admin;
use App\Models\Rank;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OtpChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'otp.sms_misr.url' => 'https://smsmisr.test/api/v2',
            'otp.sms_misr.client_id' => 'client-123',
            'otp.sms_misr.api_key' => 'secret-key',
            'otp.sms_misr.sender' => 'MAQAM',
            'otp.sms_misr.language' => 'ar',
            'otp.meta_whatsapp.url' => 'https://graph.facebook.test',
            'otp.meta_whatsapp.token' => null,
            'otp.meta_whatsapp.phone_number_id' => null,
            'otp.meta_whatsapp.otp_template' => null,
        ]);

        Rank::create([
            'name_en' => 'Silver', 'name_ar' => 'فضي', 'min_points' => 0, 'max_points' => 999,
            'customer_points_per_scan' => 10, 'merchant_points_per_scan' => 5,
            'wheel_win_probability' => 0, 'wheel_cost_points' => 50, 'is_active' => true,
        ]);
    }

    private function useChannel(string $channel): void
    {
        SystemSetting::updateOrCreate(['key' => 'otp_channel'], ['value' => $channel, 'group' => 'security']);
        Cache::forget('setting.otp_channel');
    }

    private function sentOtp(): ?string
    {
        $otp = null;
        Http::assertSent(function (Request $r) use (&$otp) {
            if (str_contains($r->url(), 'smsmisr.test') && preg_match('/\b(\d{6})\b/', (string) $r['code'], $m)) {
                $otp = $m[1];
            }

            return true;
        });

        return $otp;
    }

    public function test_sms_is_the_default_channel(): void
    {
        $this->postJson('/api/v1/auth/methods', ['phone' => '01012345678'])
            ->assertOk()->assertJsonPath('data.otp_channel', 'sms');
    }

    public function test_sms_channel_texts_the_code_directly_and_signs_up(): void
    {
        $this->useChannel('sms');
        Http::fake(['smsmisr.test/*' => Http::response(['ok' => true, 'data' => ['id' => 'msg_1']], 202)]);

        $start = $this->postJson('/api/v1/auth/otp/start', ['phone' => '+20 101 234 5678', 'full_name' => 'أحمد'])
            ->assertOk()
            ->assertJsonPath('data.channel', 'sms')
            ->assertJsonPath('data.otp_sent', true)
            ->json('data');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://smsmisr.test/api/v2/otp'
            && $r->hasHeader('X-Client-Id', 'client-123')
            && $r->hasHeader('Authorization', 'Bearer secret-key')
            && $r->hasHeader('Idempotency-Key')
            && $r['to'] === '+201012345678'
            && $r['sender'] === 'MAQAM'
            && $r['language'] === 'ar');

        // The poll endpoint also reports it as sent, so either app flow works
        $this->postJson('/api/v1/auth/otp/check', ['challenge_id' => $start['challenge_id']])
            ->assertOk()->assertJsonPath('data.otp_sent', true);

        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $start['challenge_id'], 'otp' => $this->sentOtp(), 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.phone_number', '01012345678');
    }

    public function test_whatsapp_channel_sends_otp_via_meta_cloud_api_and_signs_up(): void
    {
        $this->useChannel('whatsapp');
        config([
            'otp.meta_whatsapp.token' => 'meta-token',
            'otp.meta_whatsapp.phone_number_id' => '987654321',
            'otp.meta_whatsapp.otp_template' => 'maqam_otp',
            'otp.meta_whatsapp.otp_language' => 'ar',
        ]);
        Http::fake(['graph.facebook.test/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        $start = $this->postJson('/api/v1/auth/otp/start', ['phone' => '+20 101 234 5678', 'full_name' => 'أحمد'])
            ->assertOk()
            ->assertJsonPath('data.channel', 'whatsapp')
            ->assertJsonPath('data.otp_sent', true)
            ->json('data');

        $otp = null;
        Http::assertSent(function (Request $r) use (&$otp) {
            if (str_contains($r->url(), 'graph.facebook.test/v21.0/987654321/messages')) {
                $otp = data_get($r->data(), 'template.components.0.parameters.0.text');
            }

            return $r['to'] === '201012345678' && data_get($r->data(), 'template.name') === 'maqam_otp';
        });

        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $start['challenge_id'], 'otp' => $otp, 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.phone_number', '01012345678');
    }

    public function test_forgotten_password_over_sms_allows_setting_a_new_one(): void
    {
        $this->useChannel('sms');
        Http::fake(['smsmisr.test/*' => Http::response(['ok' => true, 'data' => ['id' => 'msg_2']], 202)]);
        $user = User::create([
            'full_name' => 'أحمد', 'phone_number' => '01012345678', 'email' => 'a@example.com',
            'password' => Hash::make('old-password'), 'role' => 'customer', 'is_active' => true,
        ]);
        $user->forceFill(['password_set_at' => now()])->save();

        $start = $this->postJson('/api/v1/auth/otp/start', ['phone' => '01012345678'])->assertOk()->json('data');
        $token = $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $start['challenge_id'], 'otp' => $this->sentOtp(), 'device_name' => 'Pixel'])
            ->assertOk()->assertJsonPath('data.is_new_user', false)->json('data.token');

        $this->withToken($token)->putJson('/api/v1/user/password', ['password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertOk();

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_phone_change_over_sms_verifies_the_new_number(): void
    {
        $this->useChannel('sms');
        Http::fake(['smsmisr.test/*' => Http::response(['ok' => true, 'data' => ['id' => 'msg_3']], 202)]);

        $user = User::create([
            'full_name' => 'أحمد', 'phone_number' => '01012345678', 'email' => '01012345678@customer.maqam-eg.com',
            'password' => Hash::make('secret-pass'), 'role' => 'customer', 'is_active' => true,
        ]);
        Sanctum::actingAs($user, ['app']);

        // Older builds without any_channel stay on WhatsApp and do not send an SMS
        $this->postJson('/api/v1/user/phone/start', ['phone' => '01212345678'])
            ->assertStatus(503)->assertJsonPath('error_code', 'WHATSAPP_UNAVAILABLE');
        Http::assertNothingSent();

        // Current builds send any_channel=true and receive the OTP over SMS
        $start = $this->postJson('/api/v1/user/phone/start', ['phone' => '01212345678', 'any_channel' => true])
            ->assertOk()
            ->assertJsonPath('data.channel', 'sms')
            ->assertJsonPath('data.otp_sent', true)
            ->json('data');

        Http::assertSent(fn (Request $r) => $r['to'] === '+201212345678' && $r['sender'] === 'MAQAM');

        $otp = $this->sentOtp();

        // A phone-change SMS challenge cannot be used to sign in
        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $start['challenge_id'], 'otp' => $otp, 'device_name' => 'Pixel'])
            ->assertStatus(410);

        $this->postJson('/api/v1/user/phone/verify', ['challenge_id' => $start['challenge_id'], 'otp' => $otp])
            ->assertOk()
            ->assertJsonPath('data.phone_number', '01212345678');

        $fresh = $user->fresh();
        $this->assertSame('01212345678', $fresh->phone_number);
        $this->assertSame('01212345678@customer.maqam-eg.com', $fresh->email);
        $this->assertNotNull($fresh->phone_verified_at);
    }

    public function test_sms_codes_are_limited_to_one_per_minute_per_number(): void
    {
        $this->useChannel('sms');
        Http::fake(['smsmisr.test/*' => Http::response(['ok' => true, 'data' => ['id' => 'msg_4']], 202)]);

        $this->postJson('/api/v1/auth/otp/start', ['phone' => '01012345678'])->assertOk();
        $this->postJson('/api/v1/auth/otp/start', ['phone' => '01012345678'])
            ->assertStatus(429)->assertJsonPath('error_code', 'OTP_TOO_SOON');
    }

    public function test_a_refused_sms_is_reported_and_can_be_retried(): void
    {
        $this->useChannel('sms');
        Http::fake(['smsmisr.test/*' => Http::response(['ok' => false, 'error' => ['code' => 'invalid_sender']], 422)]);

        $this->postJson('/api/v1/auth/otp/start', ['phone' => '01012345678'])
            ->assertStatus(503)->assertJsonPath('error_code', 'SMS_UNAVAILABLE');

        // The failed attempt does not start the cooldown
        $this->postJson('/api/v1/auth/otp/start', ['phone' => '01012345678'])
            ->assertStatus(503)->assertJsonPath('error_code', 'SMS_UNAVAILABLE');
    }

    public function test_older_builds_stay_on_whatsapp_when_sms_is_chosen(): void
    {
        $this->useChannel('sms');
        Http::fake();

        $this->postJson('/api/v1/auth/whatsapp/start', ['phone' => '01012345678'])
            ->assertStatus(503)->assertJsonPath('error_code', 'WHATSAPP_UNAVAILABLE');

        Http::assertNothingSent();
    }

    public function test_admin_can_switch_the_channel_and_only_to_a_known_one(): void
    {
        $this->useChannel('whatsapp');
        $admin = User::create([
            'full_name' => 'Admin', 'phone_number' => 'admin-x', 'email' => 'admin@example.com',
            'password' => Hash::make('secret-pass'), 'role' => 'admin', 'is_active' => true,
        ]);
        Admin::create(['user_id' => $admin->id, 'role' => 'super_admin']);

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('name="settings[otp_channel]"', false);

        $this->actingAs($admin)->put('/admin/settings', ['settings' => ['otp_channel' => 'pigeon']])
            ->assertSessionHasErrors('settings.otp_channel');

        $this->actingAs($admin)->put('/admin/settings', ['settings' => ['otp_channel' => 'sms']])->assertRedirect();
        $this->postJson('/api/v1/auth/methods', ['phone' => '01012345678'])->assertJsonPath('data.otp_channel', 'sms');

        $this->actingAs($admin)->put('/admin/settings', ['settings' => ['otp_channel' => 'whatsapp']])->assertRedirect();
        $this->postJson('/api/v1/auth/methods', ['phone' => '01012345678'])->assertJsonPath('data.otp_channel', 'whatsapp');
    }

    public function test_web_store_passwordless_login_follows_selected_channel_and_wording(): void
    {
        $user = User::create([
            'full_name' => 'أحمد', 'phone_number' => '01012345678', 'email' => 'a@example.com',
            'password' => Hash::make('secret-pass'), 'role' => 'customer', 'is_active' => true,
        ]);

        $this->useChannel('sms');
        $this->get('/login')
            ->assertOk()
            ->assertSee(__('store.auth.login_lead_sms'))
            ->assertSee(__('store.auth.password_optional_sms'));

        Http::fake(['smsmisr.test/*' => Http::response(['ok' => true, 'data' => ['id' => 'msg_5']], 202)]);

        $this->post('/login', ['phone' => '01012345678'])
            ->assertRedirect(route('store.login.whatsapp'));

        $this->get(route('store.login.whatsapp'))
            ->assertOk()
            ->assertSee(__('store.auth.sms_heading'))
            ->assertSee(__('store.auth.sms_otp_lead'));

        $this->post(route('store.login.whatsapp.verify'), ['otp' => $this->sentOtp()])
            ->assertRedirect(route('store.profile'));

        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->useChannel('whatsapp');
        $this->get('/login')
            ->assertOk()
            ->assertSee(__('store.auth.login_lead'))
            ->assertSee(__('store.auth.password_optional'));

        $this->post('/login', ['phone' => '01012345678'])
            ->assertSessionHasErrors('phone');
    }
}

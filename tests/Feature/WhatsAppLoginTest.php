<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'otp.meta_whatsapp.url' => 'https://graph.facebook.test',
            'otp.meta_whatsapp.version' => 'v21.0',
            'otp.meta_whatsapp.token' => 'meta-token',
            'otp.meta_whatsapp.phone_number_id' => '123456789',
            'otp.meta_whatsapp.otp_template' => 'maqam_otp',
            'otp.meta_whatsapp.otp_language' => 'ar',
        ]);

        SystemSetting::updateOrCreate(['key' => 'otp_channel'], ['value' => 'whatsapp', 'group' => 'security']);
        Cache::forget('setting.otp_channel');
    }

    protected function sentOtp(): ?string
    {
        $otp = null;
        Http::assertSent(function (Request $request) use (&$otp) {
            $value = data_get($request->data(), 'template.components.0.parameters.0.text');
            if (str_contains($request->url(), 'graph.facebook.test') && is_string($value) && preg_match('/^\d{6}$/', $value)) {
                $otp = $value;
            }

            return true;
        });

        return $otp;
    }

    public function test_otp_is_sent_via_meta_whatsapp_and_logs_user_in(): void
    {
        Http::fake(['graph.facebook.test/*' => Http::response(['messages' => [['id' => 'wamid.123']]])]);
        $user = User::factory()->create(['phone_number' => '01012345678']);

        $this->post(route('store.login.submit'), ['phone' => '01012345678'])
            ->assertRedirect(route('store.login.whatsapp'));
        $this->assertGuest();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'graph.facebook.test/v21.0/123456789/messages')
            && $r->hasHeader('Authorization', 'Bearer meta-token')
            && $r['to'] === '201012345678'
            && data_get($r->data(), 'template.name') === 'maqam_otp');

        $this->get(route('store.login.whatsapp'))->assertOk()->assertSee(__('store.auth.wa_otp_lead'));
        $this->postJson(route('store.login.whatsapp.check'))->assertJson(['sent' => true]);

        $otp = $this->sentOtp();
        $this->assertNotNull($otp);

        $wrong = $otp === '111111' ? '222222' : '111111';
        $this->post(route('store.login.whatsapp.verify'), ['otp' => $wrong])->assertSessionHasErrors('otp');
        $this->assertGuest();

        $this->post(route('store.login.whatsapp.verify'), ['otp' => $otp])->assertRedirect(route('store.profile'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_phone_alone_no_longer_logs_in(): void
    {
        Http::fake(['graph.facebook.test/*' => Http::response(['messages' => [['id' => 'wamid.123']]])]);
        User::factory()->create(['phone_number' => '01012345678']);

        $this->post(route('store.login.submit'), ['phone' => '01012345678']);

        $this->assertGuest();
    }

    public function test_login_falls_back_to_error_when_whatsapp_service_is_down(): void
    {
        Http::fake(['graph.facebook.test/*' => Http::response(['error' => ['message' => 'Service down']], 500)]);
        User::factory()->create(['phone_number' => '01012345678']);

        $this->post(route('store.login.submit'), ['phone' => '01012345678'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_password_login_still_works(): void
    {
        $user = User::factory()->create(['phone_number' => '01012345678']);

        $this->post(route('store.login.submit'), ['phone' => '01012345678', 'password' => 'password'])
            ->assertRedirect(route('store.profile'));

        $this->assertAuthenticatedAs($user);
    }
}

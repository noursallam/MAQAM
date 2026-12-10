<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WazinderLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.provider' => 'wazinder',
            'services.wazinder.url' => 'http://wazinder.test/api/v1',
            'services.wazinder.key' => 'test-key',
            'services.wazinder.session' => 'maqam',
            'services.wazinder.webhook_secret' => 'test-secret',
            'services.wazinder.phone' => '201000000000',
        ]);

        Http::fake([
            'wazinder.test/api/v1/sessions/status/*' => Http::response(['status' => 'open']),
            'wazinder.test/api/v1/chats/send*' => Http::response(['success' => true]),
        ]);
    }

    private function incoming(string $text, string $from = '201012345678@s.whatsapp.net', string $secret = 'test-secret', array $with = []): TestResponse
    {
        $body = json_encode($with + [
            'channel' => 'dm',
            'session_id' => 'maqam',
            'remote_id' => $from,
            'text' => $text,
            'received_at' => now()->toIso8601String(),
        ]);
        $timestamp = (string) now()->timestamp;

        return $this->call('POST', '/api/webhooks/wazinder', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WAZINDER_TIMESTAMP' => $timestamp,
            'HTTP_X_WAZINDER_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
        ], $body);
    }

    private function startChallenge(): array
    {
        return $this->postJson('/api/v1/auth/whatsapp/start', ['phone' => '01012345678'])
            ->assertOk()->json('data');
    }

    private function check(array $challenge, bool $sent): void
    {
        $this->postJson('/api/v1/auth/whatsapp/check', ['challenge_id' => $challenge['challenge_id']])
            ->assertOk()->assertJsonPath('data.otp_sent', $sent);
    }

    public function test_app_signs_in_through_wazinder_with_the_same_api(): void
    {
        $challenge = $this->startChallenge();
        $this->assertSame('201000000000', $challenge['whatsapp_number']);

        $this->check($challenge, false);
        $this->incoming($challenge['code'])->assertOk();
        $this->check($challenge, true);

        $otp = null;
        Http::assertSent(function (Request $r) use (&$otp) {
            if (str_contains($r->url(), '/chats/send?id=maqam')
                && $r['receiver'] === '201012345678'
                && preg_match('/\b(\d{6})\b/', $r['message']['text'], $m)) {
                $otp = $m[1];
            }

            return true;
        });
        $this->assertNotNull($otp);

        $this->postJson('/api/v1/auth/whatsapp/verify', [
            'challenge_id' => $challenge['challenge_id'], 'otp' => $otp, 'device_name' => 'test',
        ])->assertOk();
    }

    public function test_anonymous_lid_sender_is_accepted(): void
    {
        $challenge = $this->startChallenge();
        $this->incoming($challenge['code'], '190365936152604@lid')->assertOk();

        $this->check($challenge, true);
    }

    public function test_code_from_another_number_group_or_session_is_ignored(): void
    {
        $challenge = $this->startChallenge();
        $this->incoming($challenge['code'], '201099999999@s.whatsapp.net')->assertOk();
        $this->incoming($challenge['code'], with: ['channel' => 'group'])->assertOk();
        $this->incoming($challenge['code'], with: ['session_id' => 'other'])->assertOk();

        $this->check($challenge, false);
    }

    public function test_webhook_with_a_bad_signature_is_rejected(): void
    {
        $challenge = $this->startChallenge();
        $this->incoming($challenge['code'], secret: 'wrong')->assertUnauthorized();

        config(['services.wazinder.webhook_secret' => null]);
        $this->incoming($challenge['code'], secret: '')->assertUnauthorized();

        $this->check($challenge, false);
    }
}

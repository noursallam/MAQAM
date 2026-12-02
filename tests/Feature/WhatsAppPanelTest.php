<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.senderbot.url' => 'http://senderbot.test',
            'services.senderbot.token' => 'test-token',
            'services.senderbot.session' => 'maqam',
        ]);
    }

    protected function admin(): User
    {
        $user = User::factory()->create(['role' => 'admin']);
        Admin::create(['user_id' => $user->id, 'role' => 'super_admin']);

        return $user;
    }

    protected function fakeStatus(array $data, int $code = 200): void
    {
        Http::fake([
            'senderbot.test/sessions/status/*' => $code === 200
                ? Http::response(['success' => true, 'data' => $data])
                : Http::response(['success' => false, 'message' => 'Session not found'], $code),
            'senderbot.test/sessions/delete/*' => Http::response(['success' => true, 'data' => []]),
            'senderbot.test/sessions/add' => Http::response(['success' => true, 'data' => ['qr' => 'pairing-string']]),
        ]);
    }

    protected function pairingStarted(): bool
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), '/sessions/delete/')
            || str_contains($r->url(), '/sessions/add'))->isNotEmpty();
    }

    public function test_dropped_socket_with_paired_keys_reads_as_reconnecting(): void
    {
        $this->fakeStatus([
            'status' => 'connecting',
            'valid_session' => false,
            'creds_exist' => true,
            'in_memory' => true,
            'persisted_on_disk' => true,
            'last_disconnect' => ['code' => 428, 'reason' => 'connectionClosed'],
            'user_info' => ['id' => '201000000000:5@s.whatsapp.net', 'name' => 'MAQAM'],
        ]);

        $this->actingAs($this->admin())->getJson(route('admin.whatsapp.status'))
            ->assertOk()
            ->assertJson([
                'connected' => false,
                'state' => 'reconnecting',
                'phone' => '201000000000',
                'last_disconnect' => 'code: 428 · reason: connectionClosed',
            ]);
    }

    public function test_session_missing_from_senderbot_reads_as_not_loaded(): void
    {
        $this->fakeStatus([], 404);

        $this->actingAs($this->admin())->getJson(route('admin.whatsapp.status'))
            ->assertOk()
            ->assertJson(['connected' => false, 'state' => 'not_loaded']);
    }

    public function test_logged_out_session_reads_as_disconnected(): void
    {
        $this->fakeStatus(['status' => 'logged_out', 'valid_session' => false, 'creds_exist' => true]);

        $this->actingAs($this->admin())->getJson(route('admin.whatsapp.status'))
            ->assertJson(['state' => 'disconnected']);
    }

    public function test_new_qr_does_not_delete_a_session_that_is_only_reconnecting(): void
    {
        $this->fakeStatus(['status' => 'connecting', 'valid_session' => false, 'creds_exist' => true]);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson(route('admin.whatsapp.connect'))
            ->assertStatus(409)
            ->assertJson(['ok' => false, 'needs_confirm' => true]);
        $this->assertFalse($this->pairingStarted());

        // Confirmed by the admin: pairing goes ahead
        $this->actingAs($admin)->postJson(route('admin.whatsapp.connect'), ['force' => true])
            ->assertOk()
            ->assertJsonStructure(['qr']);
        $this->assertTrue($this->pairingStarted());
    }

    public function test_new_qr_is_refused_while_a_number_is_linked(): void
    {
        $this->fakeStatus(['status' => 'authenticated', 'valid_session' => true, 'user_info' => ['id' => '201000000000@s.whatsapp.net']]);

        $this->actingAs($this->admin())->postJson(route('admin.whatsapp.connect'))
            ->assertStatus(409)
            ->assertJson(['state' => 'connected']);
        $this->assertFalse($this->pairingStarted());
    }

    public function test_new_qr_is_generated_when_nothing_is_paired(): void
    {
        $this->fakeStatus([], 404);

        $this->actingAs($this->admin())->postJson(route('admin.whatsapp.connect'))
            ->assertOk()
            ->assertJson(['ok' => true]);
        $this->assertTrue($this->pairingStarted());
    }
}

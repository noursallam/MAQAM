<?php

namespace App\Services\WhatsApp;

use App\Support\Phone;
use Endroid\QrCode\QrCode as EndroidQrCode;
use Endroid\QrCode\Writer\PngWriter;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Models\SystemSetting;

class SenderBotService implements WhatsAppGateway
{
    /** Overrides the session name from `.env` once the panel has had to move to a fresh one. */
    public const SESSION_SETTING = 'senderbot_session_id';

    private string $baseUrl;
    private string $token;
    private string $sessionId;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.senderbot.url', ''), '/');
        $this->token = (string) config('services.senderbot.token', '');
        $this->sessionId = (string) ($this->savedSessionId() ?: config('services.senderbot.session', 'maqam'));
    }

    private function savedSessionId(): ?string
    {
        try {
            return SystemSetting::getValue(self::SESSION_SETTING);
        } catch (\Throwable) {
            // No settings table yet (fresh install, some tests): use the name from .env
            return null;
        }
    }

    public function sessionId(): string
    {
        return $this->sessionId;
    }

    /**
     * Moves to a brand-new session name. Senderbot can only delete a session it has
     * loaded in memory; one kept on its disk but not loaded cannot be reached through
     * its API and makes every new pairing fail with "Session already exists". A new
     * name sidesteps it (the old one stays inert on Senderbot's side).
     */
    public function resetSession(): string
    {
        // Gone already or not loaded: either way the new name takes over
        $this->client()->delete("{$this->baseUrl}/sessions/delete/{$this->sessionId}");

        $base = (string) config('services.senderbot.session', 'maqam');
        $this->sessionId = $base.'-'.Str::lower(Str::random(6));
        SystemSetting::updateOrCreate(
            ['key' => self::SESSION_SETTING],
            ['value' => $this->sessionId, 'group' => 'whatsapp', 'description' => 'Senderbot session in use', 'is_public' => false],
        );

        return $this->sessionId;
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->token !== '';
    }

    /**
     * Current state of the WhatsApp session.
     *
     * `state` is what the panel shows:
     * - connected: a number is paired and the session is live
     * - reconnecting: a number was paired (its keys are still there) but the socket is
     *   down for now; Senderbot may bring it back, so pairing again would throw it away
     * - not_loaded: Senderbot has no such session in memory (never created, or it
     *   restarted and did not load it back); a paired session may still sit on its disk
     * - disconnected: nothing paired
     *
     * @return array{exists: bool, connected: bool, state: string, status: string, phone: ?string, name: ?string, creds_exist: ?bool, in_memory: ?bool, persisted_on_disk: ?bool, last_disconnect: ?string}
     * @throws Exception
     */
    public function status(): array
    {
        $response = $this->client()->get("{$this->baseUrl}/sessions/status/{$this->sessionId}");

        // Session not created yet (or not loaded in memory)
        if (in_array($response->status(), [403, 404], true)) {
            return [
                'exists' => false, 'connected' => false, 'state' => 'not_loaded', 'status' => 'not_found',
                'phone' => null, 'name' => null, 'creds_exist' => null, 'in_memory' => false,
                'persisted_on_disk' => null, 'last_disconnect' => null,
            ];
        }

        $data = $this->data($response, 'status');
        $status = strtolower((string) ($data['status'] ?? 'unknown'));
        $userInfo = is_array($data['user_info'] ?? null) ? $data['user_info'] : [];
        $jid = (string) ($userInfo['id'] ?? '');
        $phone = $jid !== '' ? preg_replace('/[:@].*$/', '', $jid) : null;

        // "connected" alone only means the socket is open, not that a number is paired
        $connected = array_key_exists('valid_session', $data)
            ? (bool) $data['valid_session']
            : $status === 'authenticated';

        $credsExist = array_key_exists('creds_exist', $data) ? (bool) $data['creds_exist'] : null;
        $loggedOut = str_contains(str_replace(['_', ' ', '-'], '', $status), 'loggedout');
        $wasPaired = $credsExist ?? ($phone !== null);

        return [
            'exists' => true,
            'connected' => $connected,
            'state' => match (true) {
                $connected => 'connected',
                $wasPaired && ! $loggedOut => 'reconnecting',
                default => 'disconnected',
            },
            'status' => $status,
            'phone' => $phone,
            'name' => $userInfo['name'] ?? null,
            'creds_exist' => $credsExist,
            'in_memory' => array_key_exists('in_memory', $data) ? (bool) $data['in_memory'] : null,
            'persisted_on_disk' => array_key_exists('persisted_on_disk', $data) ? (bool) $data['persisted_on_disk'] : null,
            'last_disconnect' => $this->describeDisconnect($data['last_disconnect'] ?? null),
        ];
    }

    /**
     * Senderbot's last_disconnect as one readable line (its shape is not fixed).
     */
    private function describeDisconnect(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if (! is_array($value)) {
            return null;
        }

        $parts = [];
        array_walk_recursive($value, function ($v, $k) use (&$parts) {
            if (is_scalar($v) && $v !== '') {
                $parts[] = is_int($k) ? (string) $v : "{$k}: {$v}";
            }
        });

        return $parts ? Str::limit(implode(' · ', $parts), 300) : null;
    }

    /**
     * Start a fresh session and return its pairing QR as an image data URI.
     *
     * @throws Exception
     */
    public function startPairing(): string
    {
        // A stale unpaired session blocks /sessions/add, so drop it first
        $this->client()->delete("{$this->baseUrl}/sessions/delete/{$this->sessionId}");

        $response = $this->client()->timeout(40)->post("{$this->baseUrl}/sessions/add", [
            'id' => $this->sessionId,
            'isLegacy' => false,
        ]);

        // A session stuck on Senderbot's disk that its API cannot delete: start a fresh one
        if (str_contains(strtolower((string) $response->json('message')), 'already exists')) {
            $this->resetSession();
            $response = $this->client()->timeout(40)->post("{$this->baseUrl}/sessions/add", [
                'id' => $this->sessionId,
                'isLegacy' => false,
            ]);
        }

        $data = $this->data($response, 'add session');
        $qr = (string) ($data['qr'] ?? $data['qrcode'] ?? $data['qr_code'] ?? '');

        if ($qr === '') {
            throw new Exception('Senderbot did not return a QR code.');
        }

        if (str_starts_with($qr, 'data:image')) {
            return $qr;
        }

        // Raw pairing string: render it ourselves
        return (new PngWriter)->write(new EndroidQrCode(data: $qr, size: 320, margin: 12))->getDataUri();
    }

    /**
     * @throws Exception
     */
    public function disconnect(): void
    {
        $response = $this->client()->delete("{$this->baseUrl}/sessions/delete/{$this->sessionId}");

        if (! $response->successful() && ! in_array($response->status(), [403, 404], true)) {
            $this->data($response, 'delete session');
        }
    }

    /**
     * Whether the given phone has sent us a message containing $needle recently.
     *
     * WhatsApp delivers many chats under an anonymous "@lid" address that carries
     * no phone number, so a message is often not in the phone's own chat. When it
     * is not there, chats of that kind active since $since are searched as well.
     * That match cannot tell who sent the message; callers must only reply to
     * $phone itself, never to the chat the message was found in.
     *
     * @param  int  $since  Unix time before which messages are ignored (0 = no limit)
     *
     * @throws Exception
     */
    public function hasIncomingText(string $phone, string $needle, int $since = 0): bool
    {
        if ($this->chatHasIncomingText($this->toWhatsAppNumber($phone).'@s.whatsapp.net', $needle, $since)) {
            return true;
        }

        foreach ($this->recentLidChats($since) as $jid) {
            if ($this->chatHasIncomingText($jid, $needle, $since)) {
                return true;
            }
        }

        return false;
    }

    public function hasIncomingTextFromPhone(string $phone, string $needle, int $since = 0): bool
    {
        return $this->chatHasIncomingText($this->toWhatsAppNumber($phone).'@s.whatsapp.net', $needle, $since);
    }

    /**
     * @throws Exception
     */
    private function chatHasIncomingText(string $jid, string $needle, int $since): bool
    {
        $response = $this->client()->get("{$this->baseUrl}/chats/{$jid}", [
            'id' => $this->sessionId,
            'limit' => 25,
        ]);

        // No chat with this number yet
        if ($response->status() === 404) {
            return false;
        }

        $data = $this->data($response, 'chat history');
        $messages = is_array($data['messages'] ?? null) ? $data['messages'] : $data;

        foreach ($messages as $message) {
            if (! is_array($message) || ($message['key']['fromMe'] ?? $message['fromMe'] ?? false)) {
                continue;
            }

            if (isset($message['messageTimestamp']) && (int) $message['messageTimestamp'] < $since) {
                continue;
            }

            $content = is_array($message['message'] ?? null) ? $message['message'] : [];
            $text = $content['conversation']
                ?? $content['extendedTextMessage']['text']
                ?? $message['text']
                ?? $message['body']
                ?? '';

            if (is_string($text) && str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The most recently active "@lid" chats, newest first.
     *
     * @return list<string>
     *
     * @throws Exception
     */
    private function recentLidChats(int $since): array
    {
        $response = $this->client()->get("{$this->baseUrl}/chats", ['id' => $this->sessionId]);

        if ($response->status() === 404) {
            return [];
        }

        return collect($this->data($response, 'chat list'))
            ->filter(fn ($chat) => is_array($chat)
                && str_ends_with((string) ($chat['id'] ?? ''), '@lid')
                && (int) ($chat['conversationTimestamp'] ?? 0) >= $since)
            ->sortByDesc('conversationTimestamp')
            // Each one costs a request on every poll
            ->take(5)
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * @throws Exception
     */
    public function sendText(string $phone, string $text): void
    {
        $response = $this->client()->post("{$this->baseUrl}/chats/send?id={$this->sessionId}", [
            'receiver' => $this->toWhatsAppNumber($phone),
            'message' => ['text' => $text],
        ]);

        $this->data($response, 'send message');
    }

    /**
     * Local Egyptian mobile (01xxxxxxxxx) to international digits (201xxxxxxxxx).
     */
    public function toWhatsAppNumber(string $phone): string
    {
        return Phone::toInternational($phone);
    }

    private function client(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new Exception('Senderbot is not configured (SENDER_BOT_URL / SENDER_BOT).');
        }

        return Http::withToken($this->token)->acceptJson()->timeout(15);
    }

    /**
     * Unwrap the `{ success, message, data }` envelope.
     *
     * @throws Exception
     */
    private function data(Response $response, string $action): array
    {
        $body = $response->json() ?? [];

        if (! $response->successful() || ($body['success'] ?? true) === false) {
            Log::warning("Senderbot: {$action} failed", [
                'http_status' => $response->status(),
                'message' => $body['message'] ?? null,
            ]);

            throw new Exception((string) ($body['message'] ?? "Senderbot request failed ({$response->status()})."));
        }

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }
}

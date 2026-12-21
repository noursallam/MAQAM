<?php

namespace App\Services\WhatsApp;

use App\Support\Phone;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Wazinder has no API for reading chats: it posts each incoming message to our
 * webhook, so we remember the verification codes it delivers and look them up
 * when the app polls. The number is paired from Wazinder's own dashboard.
 */
class WazinderService implements WhatsAppGateway
{
    /** Longer than a challenge lives, so a code is never forgotten while still usable. */
    private const REMEMBER_MINUTES = 15;

    public function isConfigured(): bool
    {
        return (string) config('services.wazinder.url') !== '' && (string) config('services.wazinder.key') !== '';
    }

    public function sessionId(): string
    {
        return (string) config('services.wazinder.session');
    }

    public function dashboardUrl(): string
    {
        return preg_replace('#/api/v\d+/?$#', '', (string) config('services.wazinder.url')).'/app/sessions';
    }

    public function status(): array
    {
        $response = $this->client()->get($this->url('sessions/status/'.rawurlencode($this->sessionId())));

        if ($response->status() === 404) {
            return ['exists' => false, 'connected' => false, 'state' => 'disconnected', 'status' => 'not_found', 'phone' => null, 'name' => null, 'last_disconnect' => null];
        }

        if (! $response->successful()) {
            throw new Exception("Wazinder status request failed ({$response->status()}).");
        }

        $body = $response->json() ?? [];
        $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
        $status = strtolower((string) ($data['status'] ?? $data['state'] ?? 'unknown'));
        $connected = in_array($status, ['open', 'connected', 'authenticated'], true);

        $jid = (string) ($data['phone'] ?? $data['phone_number'] ?? $data['user_info']['id'] ?? $data['user']['id'] ?? '');
        $phone = preg_replace('/\D/', '', preg_replace('/[:@].*$/', '', $jid));
        // WAZINDER_PHONE covers a status answer that does not say which number is linked
        $phone = $phone ?: preg_replace('/\D/', '', (string) config('services.wazinder.phone'));

        return [
            'exists' => true,
            'connected' => $connected,
            'state' => match (true) {
                $connected => 'connected',
                $status === 'connecting' => 'reconnecting',
                default => 'disconnected',
            },
            'status' => $status,
            'phone' => $phone ?: null,
            'name' => $data['name'] ?? $data['user_info']['name'] ?? null,
            'last_disconnect' => null,
        ];
    }

    /**
     * Called by the webhook for every message a customer sends us. Only
     * verification codes are kept; the rest of the conversation is none of our business.
     */
    public function rememberIncoming(string $from, string $text, int $at): void
    {
        preg_match_all('/MAQAM-\d{6}/', $text, $matches);

        foreach (array_unique($matches[0]) as $code) {
            Cache::lock($this->key($code).':lock', 10)->block(5, function () use ($code, $from, $at) {
                $senders = Cache::get($this->key($code), []);
                $senders[$from] = $at;
                Cache::put($this->key($code), $senders, now()->addMinutes(self::REMEMBER_MINUTES));
            });
        }
    }

    /**
     * An anonymous "@lid" sender carries no phone number, so it is accepted for any
     * phone; callers must only reply to $phone itself, never to the sender.
     */
    public function hasIncomingText(string $phone, string $needle, int $since = 0): bool
    {
        $number = $this->toWhatsAppNumber($phone);

        foreach (Cache::get($this->key($needle), []) as $from => $at) {
            $from = (string) $from;

            if ($at >= $since && (str_ends_with($from, '@lid') || preg_replace('/[:@].*$/', '', $from) === $number)) {
                return true;
            }
        }

        return false;
    }

    public function hasIncomingTextFromPhone(string $phone, string $needle, int $since = 0): bool
    {
        $number = $this->toWhatsAppNumber($phone);

        foreach (Cache::get($this->key($needle), []) as $from => $at) {
            $from = (string) $from;

            if ($at >= $since && str_ends_with($from, '@s.whatsapp.net') && preg_replace('/[:@].*$/', '', $from) === $number) {
                return true;
            }
        }

        return false;
    }

    public function sendText(string $phone, string $text): void
    {
        $response = $this->client()->post($this->url('chats/send?id='.rawurlencode($this->sessionId())), [
            'receiver' => $this->toWhatsAppNumber($phone),
            'message' => ['text' => $text],
        ]);

        if (! $response->successful() || $response->json('success') === false) {
            $message = $response->json('message') ?? $response->json('error');

            Log::warning('Wazinder: send message failed', ['http_status' => $response->status(), 'message' => $message]);

            throw new Exception(is_string($message) ? $message : "Wazinder request failed ({$response->status()}).");
        }
    }

    /**
     * Local Egyptian mobile (01xxxxxxxxx) to international digits (201xxxxxxxxx).
     */
    public function toWhatsAppNumber(string $phone): string
    {
        return Phone::toInternational($phone);
    }

    private function key(string $code): string
    {
        return 'wazinder_in:'.$code;
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.wazinder.url'), '/').'/'.$path;
    }

    private function client(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new Exception('Wazinder is not configured (WAZINDER_API_KEY).');
        }

        return Http::withToken((string) config('services.wazinder.key'))->acceptJson()->timeout(15);
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\WhatsApp\WazinderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class WazinderWebhookController extends Controller
{
    public function __invoke(Request $request, WazinderService $wazinder): JsonResponse
    {
        if (! $this->signed($request)) {
            Log::warning('Wazinder: webhook rejected (bad signature)');

            return response()->json(['ok' => false], 401);
        }

        $payload = $request->json()->all();
        $from = (string) ($payload['remote_id'] ?? '');

        // Shape only, never the text or the sender's number: enough to see why a message was ignored
        Log::info('Wazinder: webhook received', [
            'fields' => array_keys($payload),
            'channel' => $payload['channel'] ?? null,
            'session_id' => $payload['session_id'] ?? null,
            'sender_type' => str_contains($from, '@') ? substr(strrchr($from, '@'), 1) : null,
            'has_code' => preg_match('/MAQAM-\d{6}/', (string) ($payload['text'] ?? '')) === 1,
        ]);

        // Private messages to our own number only
        if (($payload['channel'] ?? null) === 'dm'
            && ($payload['session_id'] ?? null) === $wazinder->sessionId()
            && $from !== '') {
            $wazinder->rememberIncoming($from, (string) ($payload['text'] ?? ''), $this->receivedAt($payload));
        }

        return response()->json(['ok' => true]);
    }

    private function signed(Request $request): bool
    {
        $secret = (string) config('services.wazinder.webhook_secret');

        if ($secret === '') {
            return false;
        }

        $expected = 'sha256='.hash_hmac(
            'sha256',
            $request->header('X-Wazinder-Timestamp').'.'.$request->getContent(),
            $secret
        );

        return hash_equals($expected, (string) $request->header('X-Wazinder-Signature'));
    }

    private function receivedAt(array $payload): int
    {
        try {
            return isset($payload['received_at']) ? Carbon::parse($payload['received_at'])->timestamp : now()->timestamp;
        } catch (Throwable) {
            return now()->timestamp;
        }
    }
}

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
        // Wazinder sends camelCase here although its documentation shows snake_case
        $session = $payload['sessionId'] ?? $payload['session_id'] ?? null;

        // Private messages to our own number only
        if (($payload['channel'] ?? null) === 'dm'
            && $session === $wazinder->sessionId()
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
        $at = $payload['receivedAt'] ?? $payload['received_at'] ?? null;

        try {
            return $at ? Carbon::parse($at)->timestamp : now()->timestamp;
        } catch (Throwable) {
            return now()->timestamp;
        }
    }
}

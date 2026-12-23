<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Customer-initiated WhatsApp verification: the customer first sends us a
 * challenge code, and only then do we reply with their OTP.
 *
 * A challenge is identified by an unguessable id, so the same flow serves
 * the web store (id kept in the session) and the mobile API (id kept by the app).
 */
class WhatsAppOtpService
{
    public const CHALLENGE_MINUTES = 10;
    public const OTP_MINUTES = 5;
    private const MAX_ATTEMPTS = 5;

    public function startDirect(string $phone, array $meta, callable $deliver, int $minutes = self::OTP_MINUTES): array
    {
        $otp = (string) random_int(100000, 999999);

        $deliver($otp, $minutes);

        $challenge = [
            'id' => Str::random(48),
            'phone' => $phone,
            'code' => null,
            'started_at' => now()->timestamp,
            'expires_at' => now()->addMinutes($minutes)->timestamp,
            'otp_hash' => Hash::make($otp),
            'attempts' => 0,
            'meta' => $meta,
        ];

        $this->store($challenge);

        return $challenge;
    }

    public function find(?string $id): ?array
    {
        $challenge = $id ? Cache::get($this->key($id)) : null;

        if (! is_array($challenge) || $challenge['expires_at'] < now()->timestamp) {
            return null;
        }

        return $challenge;
    }

    public function sendOtpIfChallengeReceived(string $id): bool
    {
        $challenge = $this->find($id);

        return $challenge !== null && $challenge['otp_hash'] !== null;
    }

    public function verify(string $id, string $otp): ?array
    {
        return Cache::lock($this->key($id).':lock', 20)->block(10, function () use ($id, $otp) {
            $challenge = $this->find($id);

            if (! $challenge || $challenge['otp_hash'] === null) {
                return null;
            }

            if (! Hash::check($otp, $challenge['otp_hash'])) {
                $challenge['attempts']++;

                $challenge['attempts'] >= self::MAX_ATTEMPTS
                    ? Cache::forget($this->key($id))
                    : $this->store($challenge);

                return null;
            }

            Cache::forget($this->key($id));

            return $challenge;
        });
    }

    private function store(array $challenge): void
    {
        Cache::put(
            $this->key($challenge['id']),
            $challenge,
            max(1, $challenge['expires_at'] - now()->timestamp)
        );
    }

    private function key(string $id): string
    {
        return 'wa_otp:'.hash('sha256', $id);
    }
}

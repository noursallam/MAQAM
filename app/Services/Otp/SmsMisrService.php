<?php

namespace App\Services\Otp;

use App\Support\Phone;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SmsMisrService implements OtpProvider
{
    public function isConfigured(): bool
    {
        $config = config('otp.sms_misr');

        return filled($config['client_id'])
            && filled($config['api_key'])
            && filled($config['sender']);
    }

    /**
     * @throws Exception when the gateway is not configured or refuses the message
     */
    public function send(string $phone, string $otp, int $minutes = 5): void
    {
        if (! $this->isConfigured()) {
            throw new Exception('SMS Misr is not configured (SMS_MISR_CLIENT_ID / SMS_MISR_API_KEY / SMS_MISR_SENDER).');
        }

        $config = config('otp.sms_misr');

        $response = Http::acceptJson()
            ->asJson()
            ->withToken($config['api_key'])
            ->withHeaders([
                'X-Client-Id' => $config['client_id'],
                'Idempotency-Key' => (string) Str::uuid(),
            ])
            ->timeout($config['timeout'])
            ->post(rtrim($config['url'], '/').'/otp', [
                'sender' => $config['sender'],
                'to' => '+'.ltrim(Phone::toInternational($phone), '+'),
                'language' => $config['language'],
                'code' => $otp,
            ]);

        if (! $response->successful() || $response->json('ok') === false) {
            $error = $response->json('error.code') ?? $response->json('error.message') ?? $response->json('message') ?? '';
            $detail = $error !== '' ? ", {$error}" : '';

            throw new Exception("SMS Misr refused the message (HTTP {$response->status()}{$detail}).");
        }
    }
}

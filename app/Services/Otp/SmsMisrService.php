<?php

namespace App\Services\Otp;

use App\Support\Phone;
use Exception;
use Illuminate\Support\Facades\Http;

/**
 * Sends text messages through SMS Misr.
 */
class SmsMisrService
{
    public function isConfigured(): bool
    {
        $config = config('otp.sms_misr');

        return filled($config['username']) && filled($config['password']) && filled($config['sender']);
    }

    /**
     * @throws Exception when the gateway is not configured or refuses the message
     */
    public function send(string $phone, string $message): void
    {
        if (! $this->isConfigured()) {
            throw new Exception('SMS Misr is not configured (SMS_MISR_USERNAME / SMS_MISR_PASSWORD / SMS_MISR_SENDER).');
        }

        $config = config('otp.sms_misr');

        $response = Http::asForm()->acceptJson()->timeout($config['timeout'])->post($config['url'], [
            'environment' => $config['environment'],
            'username' => $config['username'],
            'password' => $config['password'],
            'sender' => $config['sender'],
            'mobile' => Phone::toInternational($phone),
            'language' => $config['language'],
            'message' => $message,
        ]);

        $code = (string) ($response->json('code') ?? $response->json('Code') ?? '');

        if (! $response->successful() || $code !== (string) $config['success_code']) {
            throw new Exception("SMS Misr refused the message (HTTP {$response->status()}, code {$code}).");
        }
    }
}

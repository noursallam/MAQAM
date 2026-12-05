<?php

namespace App\Services\Otp;

use App\Support\Phone;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends OTPs through SMS Misr's approved template API.
 */
class SmsMisrService implements OtpProvider
{
    public function isConfigured(): bool
    {
        $config = config('otp.sms_misr');

        return filled($config['username'])
            && filled($config['password'])
            && filled($config['sender'])
            && filled($config['template']);
    }

    /**
     * @throws Exception when the gateway is not configured or refuses the message
     */
    public function send(string $phone, string $otp, int $minutes = 5): void
    {
        if (! $this->isConfigured()) {
            throw new Exception('SMS Misr is not configured (SMS_MISR_USERNAME / SMS_MISR_PASSWORD / SMS_MISR_SENDER / SMS_MISR_TEMPLATE).');
        }

        $config = config('otp.sms_misr');

        $response = Http::asForm()->acceptJson()->timeout($config['timeout'])->post($config['url'], [
            'environment' => $config['environment'],
            'username' => $config['username'],
            'password' => $config['password'],
            'sender' => $config['sender'],
            'mobile' => Phone::toInternational($phone),
            'template' => $config['template'],
            'otp' => $otp,
        ]);

        $code = (string) ($response->json('code') ?? $response->json('Code') ?? '');

        if (! $response->successful() || $code !== (string) $config['success_code']) {
            throw new Exception("SMS Misr refused the message (HTTP {$response->status()}, code {$code}).");
        }

        // In SMS Misr test mode (environment=2) messages aren't delivered to handsets,
        // so log the text locally so developers can read the OTP during testing.
        if ((int) $config['environment'] === 2) {
            Log::info('SMS Misr test message', [
                'mobile' => Phone::toInternational($phone),
                'sms_id' => $response->json('SMSID'),
                'otp' => $otp,
            ]);
        }
    }
}

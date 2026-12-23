<?php

namespace App\Services\Otp;

use App\Models\SystemSetting;
use App\Support\Phone;
use Exception;
use Illuminate\Support\Facades\Http;

class MetaWhatsAppService implements OtpProvider
{
    public function isConfigured(): bool
    {
        $config = config('otp.meta_whatsapp');

        return filled($config['token'])
            && filled($config['phone_number_id'])
            && filled($config['otp_template']);
    }

    public function send(string $phone, string $otp, int $minutes = 5): void
    {
        if (! $this->isConfigured()) {
            throw new Exception('Meta WhatsApp is not configured (META_WHATSAPP_TOKEN / META_WHATSAPP_PHONE_NUMBER_ID / META_WHATSAPP_OTP_TEMPLATE).');
        }

        $config = config('otp.meta_whatsapp');
        $url = rtrim((string) $config['url'], '/').'/'.trim((string) $config['version'], '/').'/'.$config['phone_number_id'].'/messages';
        $supportContact = $config['support_contact']
            ?: SystemSetting::getValue('store_phone', '')
            ?: 'maqam-eg.com';

        $response = Http::withToken($config['token'])
            ->acceptJson()
            ->timeout($config['timeout'])
            ->post($url, [
                'messaging_product' => 'whatsapp',
                'to' => Phone::toInternational($phone),
                'type' => 'template',
                'template' => [
                    'name' => $config['otp_template'],
                    'language' => ['code' => $config['otp_language']],
                    'components' => [
                        [
                            'type' => 'body',
                            'parameters' => [
                                ['type' => 'text', 'text' => $otp],
                                ['type' => 'text', 'text' => $supportContact],
                            ],
                        ],
                        [
                            'type' => 'button',
                            'sub_type' => 'url',
                            'index' => '0',
                            'parameters' => [
                                ['type' => 'text', 'text' => $otp],
                            ],
                        ],
                    ],
                ],
            ]);

        if (! $response->successful()) {
            $message = (string) ($response->json('error.message') ?? '');
            throw new Exception("Meta WhatsApp refused the message (HTTP {$response->status()}".($message !== '' ? ": {$message}" : '').').');
        }
    }
}

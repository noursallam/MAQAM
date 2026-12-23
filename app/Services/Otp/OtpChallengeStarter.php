<?php

namespace App\Services\Otp;

use App\Exceptions\ApiException;
use App\Services\WhatsApp\WhatsAppOtpService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Starts phone verification on the configured channel and returns what the app shows next.
 *
 *   whatsapp: { channel, challenge_id, code, whatsapp_number, whatsapp_url, expires_in_seconds,
 *               poll_interval_seconds, otp_sent: false }  - the app waits, polling /check
 *   sms:      { channel, challenge_id, otp_sent: true, otp_expires_in_seconds }
 *               - the code is already on its way; the app goes straight to code entry
 */
class OtpChallengeStarter
{
    /** Minimum seconds between two SMS codes to the same number. */
    private const SMS_COOLDOWN_SECONDS = 60;

    public function __construct(
        protected WhatsAppOtpService $otp,
        protected SmsMisrService $sms,
        protected MetaWhatsAppService $whatsApp,
    ) {}

    /**
     * @throws ApiException
     */
    public function start(string $phone, array $meta, ?string $channel = null): array
    {
        $resolved = $channel ?? OtpChannel::current();
        $provider = $this->provider($resolved);

        if ($provider === null) {
            throw new ApiException(strtoupper($resolved).'_UNAVAILABLE', __('api.auth.sms_unavailable'), 503);
        }

        return $this->startDirect($resolved, $provider, $phone, $meta);
    }

    public function provider(string $channel): ?OtpProvider
    {
        return match ($channel) {
            OtpChannel::SMS => $this->sms,
            OtpChannel::WHATSAPP => $this->whatsApp,
            default => null,
        };
    }

    private function startDirect(string $channel, OtpProvider $provider, string $phone, array $meta): array
    {
        $cooldownKey = "otp_{$channel}_cooldown:{$phone}";

        if (! Cache::add($cooldownKey, true, self::SMS_COOLDOWN_SECONDS)) {
            throw new ApiException('OTP_TOO_SOON', __('api.auth.otp_too_soon', ['seconds' => self::SMS_COOLDOWN_SECONDS]), 429);
        }

        $minutes = (int) config('otp.sms.otp_minutes', 5);

        try {
            $challenge = $this->otp->startDirect($phone, $meta, function (string $otp, int $ttl) use ($provider, $phone) {
                $provider->send($phone, $otp, $ttl);
            }, $minutes);
        } catch (Throwable $e) {
            Cache::forget($cooldownKey);
            Log::warning('OTP not sent', ['channel' => $channel, 'error' => $e->getMessage()]);
            report($e);

            $message = $channel === OtpChannel::WHATSAPP
                ? __('store.auth.wa_unavailable')
                : __('api.auth.sms_unavailable');

            throw new ApiException(strtoupper($channel).'_UNAVAILABLE', $message, 503);
        }

        return [
            'channel' => $channel,
            'challenge_id' => $challenge['id'],
            'code' => null,
            'whatsapp_number' => null,
            'whatsapp_url' => null,
            'expires_in_seconds' => $minutes * 60,
            'poll_interval_seconds' => null,
            'otp_sent' => true,
            'otp_expires_in_seconds' => $minutes * 60,
        ];
    }
}

<?php

namespace App\Services\Otp;

use App\Models\SystemSetting;

/**
 * Which channel one-time codes go out on: the dashboard setting, else config/otp.php.
 */
class OtpChannel
{
    public const WHATSAPP = 'whatsapp';
    public const SMS = 'sms';

    public static function current(): string
    {
        $channel = (string) (SystemSetting::getValue('otp_channel') ?: config('otp.channel'));

        return in_array($channel, config('otp.channels'), true) ? $channel : self::WHATSAPP;
    }
}

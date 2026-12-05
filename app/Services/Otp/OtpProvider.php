<?php

namespace App\Services\Otp;

interface OtpProvider
{
    public function isConfigured(): bool;

    public function send(string $recipient, string $otp, int $minutes): void;
}

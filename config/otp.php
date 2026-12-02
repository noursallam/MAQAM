<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Verification channel
    |--------------------------------------------------------------------------
    |
    | How one-time codes reach customers (new sign-ups, forgotten password and
    | PIN, changing the phone number):
    |
    |   whatsapp - the customer sends a short code to our linked WhatsApp
    |              number first, then receives the OTP in reply.
    |   sms      - we text the OTP straight to the number through SMS Misr.
    |
    | Admins can switch it from Settings in the dashboard; this is the value
    | used until they do.
    |
    */

    'channel' => env('OTP_CHANNEL', 'whatsapp'),

    'channels' => ['whatsapp', 'sms'],

    'sms' => [
        // Minutes an SMS code stays valid
        'otp_minutes' => (int) env('OTP_SMS_MINUTES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS Misr
    |--------------------------------------------------------------------------
    |
    | Credentials, sender ID and approved Arabic OTP template come from the
    | SMS Misr panel. environment is 1 for live and 2 for test.
    |
    */

    'sms_misr' => [
        'url' => env('SMS_MISR_URL', 'https://smsmisr.com/api/OTP/'),
        'username' => env('SMS_MISR_USERNAME'),
        'password' => env('SMS_MISR_PASSWORD'),
        'sender' => env('SMS_MISR_SENDER'),
        'template' => env('SMS_MISR_TEMPLATE'),
        'environment' => (int) env('SMS_MISR_ENVIRONMENT', 1),
        'success_code' => env('SMS_MISR_SUCCESS_CODE', '4901'),
        'timeout' => 15,
    ],

];

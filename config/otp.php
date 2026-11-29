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
    | Credentials and sender ID come from the SMS Misr panel. environment is
    | 1 for live and 2 for test. language is 1 English, 2 Arabic, 3 Unicode.
    | The URL and success code are configurable so they can follow the API
    | version on your account without a code change.
    |
    */

    'sms_misr' => [
        'url' => env('SMS_MISR_URL', 'https://smsmisr.com/api/SMS/'),
        'username' => env('SMS_MISR_USERNAME'),
        'password' => env('SMS_MISR_PASSWORD'),
        'sender' => env('SMS_MISR_SENDER'),
        'environment' => (int) env('SMS_MISR_ENVIRONMENT', 1),
        'language' => (int) env('SMS_MISR_LANGUAGE', 2),
        'success_code' => env('SMS_MISR_SUCCESS_CODE', '1901'),
        'timeout' => 15,
    ],

];

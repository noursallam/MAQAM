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

    'channel' => env('OTP_CHANNEL', 'sms'),

    'channels' => ['sms', 'whatsapp'],

    'sms' => [
        // Minutes an SMS code stays valid
        'otp_minutes' => (int) env('OTP_SMS_MINUTES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS Misr
    |--------------------------------------------------------------------------
    |
    | Client ID, API key, and approved sender ID come from the SMS Misr panel.
    |
    */

    'sms_misr' => [
        'url' => env('SMS_MISR_URL', 'https://api.smsmisr.com/api/v2'),
        'client_id' => env('SMS_MISR_CLIENT_ID'),
        'api_key' => env('SMS_MISR_API_KEY'),
        'sender' => env('SMS_MISR_SENDER'),
        'language' => env('SMS_MISR_LANGUAGE', 'ar'),
        'timeout' => 15,
    ],

    'meta_whatsapp' => [
        'url' => env('META_WHATSAPP_URL', 'https://graph.facebook.com'),
        'version' => env('META_WHATSAPP_API_VERSION', 'v21.0'),
        'token' => env('META_WHATSAPP_TOKEN'),
        'phone_number_id' => env('META_WHATSAPP_PHONE_NUMBER_ID'),
        'otp_template' => env('META_WHATSAPP_OTP_TEMPLATE'),
        'otp_language' => env('META_WHATSAPP_OTP_LANGUAGE', 'ar'),
        'support_contact' => env('META_WHATSAPP_SUPPORT_CONTACT'),
        'timeout' => 15,
    ],

];

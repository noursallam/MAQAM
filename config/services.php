<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gemini' => [
        // Supports both spellings; project .env currently uses GEMENI_API_KEY
        'key' => env('GEMINI_API_KEY', env('GEMENI_API_KEY')),
        'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        'cache_minutes' => (int) env('GEMINI_CACHE_MINUTES', 1440),
    ],

    'firebase' => [
        // Service-account key (Firebase console > Project settings > Service accounts). Never place it under public/
        'credentials' => env('FIREBASE_CREDENTIALS', storage_path('app/private/firebase/service-account.json')),
        // Web app config (Firebase console > Project settings > Your apps > Web). Public values, used by the browser
        'web' => [
            'api_key' => env('FIREBASE_WEB_API_KEY'),
            'project_id' => env('FIREBASE_WEB_PROJECT_ID'),
            'messaging_sender_id' => env('FIREBASE_WEB_MESSAGING_SENDER_ID'),
            'app_id' => env('FIREBASE_WEB_APP_ID'),
            // Cloud Messaging > Web Push certificates > Key pair
            'vapid_key' => env('FIREBASE_WEB_VAPID_KEY'),
        ],
    ],

    'geocoding' => [
        // OpenStreetMap Nominatim, or a self-hosted copy with the same API
        'url' => env('GEOCODING_URL', 'https://nominatim.openstreetmap.org'),
        'user_agent' => env('GEOCODING_USER_AGENT', 'MAQAM/1.0 (+'.env('APP_URL', 'http://localhost').')'),
        'email' => env('GEOCODING_EMAIL'),
    ],

    'whatsapp' => [
        // 'senderbot' or 'wazinder'
        'provider' => env('WHATSAPP_PROVIDER', 'senderbot'),
        // A code sent from the customer's own number signs them in without us sending anything back
        'direct_verify' => filter_var(env('WHATSAPP_DIRECT_VERIFY', true), FILTER_VALIDATE_BOOL),
    ],

    'wazinder' => [
        'url' => env('WAZINDER_URL', 'https://wazinder.tadreebcamp.com/api/v1'),
        'key' => env('WAZINDER_API_KEY'),
        // The name given to the number in the Wazinder dashboard
        'session' => env('WAZINDER_SESSION', 'maqam'),
        'webhook_secret' => env('WAZINDER_WEBHOOK_SECRET'),
        // The linked number in international digits, e.g. 201001234567
        'phone' => env('WAZINDER_PHONE'),
    ],

    'senderbot' => [
        // WhatsApp microservice (see docs/Senderbot.json); SENDER_BOT is the bearer token
        'url' => env('SENDER_BOT_URL', 'http://127.0.0.1:3333'),
        'token' => env('SENDER_BOT'),
        'session' => env('SENDER_BOT_SESSION', 'maqam'),
    ],

];

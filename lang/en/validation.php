<?php

/*
 * Only what differs from Laravel's built-in English messages, which still apply for every
 * other rule: a phone message that says what a valid number looks like, and readable names.
 */
return [

    'custom' => [
        'phone' => [
            'regex' => 'Enter a valid 11-digit Egyptian mobile number starting with 010, 011, 012 or 015.',
        ],
        'phone_number' => [
            'regex' => 'Enter a valid 11-digit Egyptian mobile number starting with 010, 011, 012 or 015.',
        ],
    ],

    'attributes' => [
        'phone' => 'mobile number',
        'phone_number' => 'mobile number',
        'full_name' => 'name',
        'governorate' => 'governorate',
        'payment_method' => 'payment method',
        'otp' => 'verification code',
        'recipient_name' => 'recipient name',
    ],

];

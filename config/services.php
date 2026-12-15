<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'sms_gateway' => [
        'simulate' => env('SMS_SIMULATE', true),
        'driver' => env('SMS_GATEWAY_DRIVER', 'log'), // 'log' | 'africastalking' | 'http'
        'username' => env('AFRICASTALKING_USERNAME'),
        'api_key' => env('AFRICASTALKING_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID'),
        'webhook_secret' => env('SMS_WEBHOOK_SECRET'),
    ],

    'clamav' => [
        'enabled' => env('CLAMAV_ENABLED', true),
        'binary'  => env('CLAMAV_BINARY', 'clamscan'), // e.g., '/usr/bin/clamscan' or '/usr/local/bin/clamscan'
        'fail_open' => env('CLAMAV_FAIL_OPEN', false), // false = block upload if scanner binary is unavailable
    ],

    'sqids' => [
        'alphabet' => env('SQIDS_ALPHABET'),
        'min_length' => env('SQIDS_MIN_LENGTH', 6),
    ],
    
    'ocr_space' => [
    'key' => env('OCR_SPACE_API_KEY'),
    ],

];

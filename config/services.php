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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'partner' => [
        'api_key' => env('PARTNER_API_KEY'),
        'allowed_ips' => env('PARTNER_ALLOWED_IPS'),
        'include_phone' => filter_var(env('PARTNER_INCLUDE_PHONE', true), FILTER_VALIDATE_BOOLEAN),
        'rate_limit' => (int) env('PARTNER_RATE_LIMIT', 120),
    ],

    'admin' => [
        'email' => env('ADMIN_EMAIL'),
    ],

    'payments' => [
        'tracking_key' => env('PAYMENTS_TRACKING_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];

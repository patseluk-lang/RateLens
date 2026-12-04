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

    'frankfurter' => [
        'base_url' => env('FRANKFURTER_BASE_URL', 'https://api.frankfurter.dev/v2'),
        'timeout' => (int) env('FRANKFURTER_TIMEOUT', 5),
        'retries' => (int) env('FRANKFURTER_RETRIES', 2),
        'latest_ttl' => (int) env('FRANKFURTER_LATEST_TTL', 900),
        'historical_ttl' => (int) env('FRANKFURTER_HISTORICAL_TTL', 86400),
        'timeseries_ttl' => (int) env('FRANKFURTER_TIMESERIES_TTL', 21600),
        'currency_ttl' => (int) env('FRANKFURTER_CURRENCY_TTL', 86400),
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

];

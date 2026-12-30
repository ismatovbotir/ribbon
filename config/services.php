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

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
    ],

    // hippo.uz business register: company by INN at seller sign-up. Uses the
    // token if set, otherwise username + password.
    'hippo' => [
        'url' => env('HIPPO_URL'),
        'token' => env('HIPPO_TOKEN'),
        'username' => env('HIPPO_USERNAME'),
        'password' => env('HIPPO_PASSWORD'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        // Only the Super Admin is notified for now — when other admin
        // roles need their own notification targets later, add more keys
        // here rather than broadcasting to a single shared chat.
        'super_admin_chat_id' => env('TELEGRAM_SUPER_ADMIN_CHAT_ID'),
    ],

];

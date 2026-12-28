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

    'turnstile' => [
        'default_agent_id' => env('TURNSTILE_AGENT_ID'),
    ],

    'bulk_sms' => [
        'base_url' => env('BULK_SMS_BASE_URL', 'https://messaging-service.co.tz'),
        'username' => env('BULK_SMS_USERNAME'),
        'password' => env('BULK_SMS_PASSWORD'),
        'sender_id' => env('BULK_SMS_SENDER_ID', 'AUREX'),
        'test_mode' => env('BULK_SMS_TEST_MODE', true),
        'timeout' => (int) env('BULK_SMS_TIMEOUT', 15),
        'chunk_size' => (int) env('BULK_SMS_CHUNK_SIZE', 100),
    ],

    'whatsapp' => [
        'base_url' => env('WHATSAPP_API_URL', 'https://graph.facebook.com/v22.0'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'verification_template' => env('WHATSAPP_VERIFICATION_TEMPLATE', 'verification_code'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 15),
    ],

];

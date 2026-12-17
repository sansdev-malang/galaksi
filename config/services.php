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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'winpay' => [
        'driver' => env('PAYMENT_DRIVER') ?: 'manual_sim',
        'env' => env('WINPAY_ENV') ?: 'sandbox',
        'base_url' => env('WINPAY_BASE_URL') ?: 'https://sandbox-snap.winpay.id',
        'merchant_id' => env('WINPAY_MERCHANT_ID'),
        'partner_id' => env('WINPAY_PARTNER_ID'),
        'channel_id' => env('WINPAY_CHANNEL_ID') ?: 'WEB',
        'terminal_id' => env('WINPAY_TERMINAL_ID'),
        'sub_merchant_id' => env('WINPAY_SUB_MERCHANT_ID'),
        'secret_key' => env('WINPAY_SECRET_KEY'),
        'private_key' => env('WINPAY_PRIVATE_KEY'),
        'private_key_path' => env('WINPAY_PRIVATE_KEY_PATH'),
        'public_key' => env('WINPAY_PUBLIC_KEY'),
        'sandbox_base_url' => env('WINPAY_SANDBOX_BASE_URL') ?: 'https://sandbox-snap.winpay.id',
        'sandbox_merchant_id' => env('WINPAY_SANDBOX_MERCHANT_ID'),
        'sandbox_partner_id' => env('WINPAY_SANDBOX_PARTNER_ID'),
        'sandbox_private_key' => env('WINPAY_SANDBOX_PRIVATE_KEY'),
        'sandbox_public_key' => env('WINPAY_SANDBOX_PUBLIC_KEY'),
        'production_base_url' => env('WINPAY_PRODUCTION_BASE_URL') ?: 'https://snap.winpay.id',
        'production_merchant_id' => env('WINPAY_PRODUCTION_MERCHANT_ID'),
        'production_partner_id' => env('WINPAY_PRODUCTION_PARTNER_ID'),
        'production_private_key' => env('WINPAY_PRODUCTION_PRIVATE_KEY'),
        'production_public_key' => env('WINPAY_PRODUCTION_PUBLIC_KEY'),
    ],

    'fonnte' => [
        'driver' => env('WHATSAPP_DRIVER') ?: 'log',
        'token' => env('FONNTE_TOKEN'),
        'endpoint' => env('FONNTE_ENDPOINT') ?: 'https://api.fonnte.com/send',
    ],

    'webpush' => [
        'subject' => env('VAPID_SUBJECT') ?: 'mailto:panitia@galaksi.saans.sch.id',
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],

];

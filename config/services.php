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

    'meta' => [
        'app_secret' => env('META_APP_SECRET'),
        'webhook_verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),
        'graph_version' => env('META_GRAPH_VERSION', 'v23.0'),
        'ads_access_token' => env('META_ADS_ACCESS_TOKEN'),
        'order_confirm_phrase' => env('ORDER_CONFIRM_PHRASE', 'আপনার অর্ডারটা কনফার্ম করা হলো'),
        'attribution_window_days' => (int) env('ATTRIBUTION_WINDOW_DAYS', 28),
        'purchase_currency' => env('PURCHASE_CURRENCY', 'BDT'),
        'purchase_default_value' => (float) env('PURCHASE_DEFAULT_VALUE', 0),
        'capi_test_event_code' => env('META_CAPI_TEST_EVENT_CODE'),
    ],

    'messenger' => [
        'purchase_event_name' => env('MESSENGER_PURCHASE_EVENT_NAME', 'MessengerPurchase'),
    ],

    'whatsapp' => [
        'purchase_event_name' => env('WHATSAPP_PURCHASE_EVENT_NAME', 'WhatsAppPurchase'),
        'app_secret' => env('WHATSAPP_APP_SECRET') ?: env('META_APP_SECRET'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN') ?: env('META_WEBHOOK_VERIFY_TOKEN'),
    ],

];

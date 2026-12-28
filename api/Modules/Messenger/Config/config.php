<?php

return [

    'name' => 'Messenger',

    'app_secret' => env('MESSENGER_APP_SECRET'),
    'webhook_verify_token' => env('MESSENGER_WEBHOOK_VERIFY_TOKEN'),
    'graph_version' => env('MESSENGER_GRAPH_VERSION', 'v27.0'),
    'ads_access_token' => env('MESSENGER_ADS_ACCESS_TOKEN'),
    'capi_test_event_code' => env('MESSENGER_CAPI_TEST_EVENT_CODE'),

    'order_confirm_phrase' => env('MESSENGER_ORDER_CONFIRM_PHRASE', 'আপনার অর্ডারটা কনফার্ম করা হলো'),
    'attribution_window_days' => (int) env('MESSENGER_ATTRIBUTION_WINDOW_DAYS', 28),

    'event_name' => env('MESSENGER_EVENT_NAME', 'Purchase'),
    'event_currency' => env('MESSENGER_EVENT_CURRENCY', 'BDT'),
    'event_default_value' => (float) env('MESSENGER_EVENT_DEFAULT_VALUE', 0),

];

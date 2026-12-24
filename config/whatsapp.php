<?php

return [
    'enabled' => env('WHATSAPP_ENABLED', false),
    'graph_api_version' => env('WHATSAPP_GRAPH_API_VERSION', ''),
    'access_token' => env('WHATSAPP_ACCESS_TOKEN', ''),
    'app_secret' => env('WHATSAPP_APP_SECRET', ''),
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN', ''),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
    'waba_id' => env('WHATSAPP_WABA_ID', ''),
    'phone_hmac_key' => env('WHATSAPP_PHONE_HMAC_KEY', ''),
    'test_user_ids' => array_filter(array_map('trim', explode(',', (string) env('WHATSAPP_TEST_USER_IDS', '')))),
    'admin_user_ids' => array_filter(array_map('trim', explode(',', (string) env('WHATSAPP_ADMIN_USER_IDS', '')))),
    'default_locale' => env('WHATSAPP_DEFAULT_LOCALE', 'en_US'),
    'queue' => env('WHATSAPP_QUEUE', 'whatsapp'),
    'connect_timeout' => max(1, min(10, (int) env('WHATSAPP_CONNECT_TIMEOUT_SECONDS', 5))),
    'request_timeout' => max(1, min(25, (int) env('WHATSAPP_REQUEST_TIMEOUT_SECONDS', 15))),
    'optout_keywords' => array_filter(array_map('trim', explode(',', (string) env('WHATSAPP_OPTOUT_KEYWORDS', 'STOP')))),
];

<?php

return [
    'uba' => [
        'base_url' => env('UBA_BASE_URL'),
        'api_key'  => env('UBA_API_KEY')
    ],
    'gtb' => [
        'encryption_secret' => env('GTBANK_ENCRYPTION_SECRET'),
        'base_url' => env('GTB_BASE_URL'),
        'encryption_base_url' => env('GTB_ENCRYPTION_BASE_URL'),
        'sender' =>  env('GTB_SENDER'),
        'terminal_id' => env('GTB_TERMINAL_ID'),
        'merchant_id' => env('GTB_MERCHANT_ID'),
        'merchant_name' => env('GTB_MERCHANT_NAME')
    ],
    'fcmb' => [
        'base_url' => env('GTB_BASE_URL'),
    ]
];

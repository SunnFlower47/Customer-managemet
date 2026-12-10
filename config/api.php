<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Valid API Keys
    |--------------------------------------------------------------------------
    |
    | List of valid API keys for WhatsApp and other external services
    |
    */

    'valid_keys' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('API_VALID_KEYS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Rate limiting configuration for API endpoints
    |
    */

    'rate_limit' => [
        'max_attempts' => 60,
        'decay_minutes' => 1,
    ],
];

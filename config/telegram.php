<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Bot Credentials & Transport Mode (ENV ONLY — never store in DB or logs)
    |--------------------------------------------------------------------------
    */
    'bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET', ''),
    'mode' => env('TELEGRAM_MODE', 'webhook'), // webhook | polling

    'api_base_url' => env('TELEGRAM_API_BASE_URL', 'https://api.telegram.org'),
    'timeout' => (int) env('TELEGRAM_HTTP_TIMEOUT', 10),
    'retries' => (int) env('TELEGRAM_HTTP_RETRIES', 2),
    'max_message_length' => 4096,

    /*
    |--------------------------------------------------------------------------
    | Account Linking & 2-Step Confirmation Tokens
    |--------------------------------------------------------------------------
    */
    'link_token_ttl_minutes' => (int) env('TELEGRAM_LINK_TOKEN_TTL_MINUTES', 10),
    'confirmation_ttl_seconds' => (int) env('TELEGRAM_CONFIRMATION_TTL_SECONDS', 60),
    'action_rate_limit_per_hour' => (int) env('TELEGRAM_ACTION_RATE_LIMIT_PER_HOUR', 20),

    /*
    |--------------------------------------------------------------------------
    | Polling Configuration
    |--------------------------------------------------------------------------
    */
    'polling' => [
        'timeout' => (int) env('TELEGRAM_POLLING_TIMEOUT', 25),
        'sleep_on_error' => (int) env('TELEGRAM_POLLING_SLEEP_ON_ERROR', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alert Deduplication, Anti-Flap & Mass Outage Grouping
    |--------------------------------------------------------------------------
    */
    'alert' => [
        'cooldown_seconds' => (int) env('TELEGRAM_ALERT_COOLDOWN_SECONDS', 300),
        'anti_flap_polls' => (int) env('TELEGRAM_ALERT_ANTI_FLAP_POLLS', 2),
        'anti_flap_minutes' => (int) env('TELEGRAM_ALERT_ANTI_FLAP_MINUTES', 0),
        'mikrotik_down_consecutive_failures' => (int) env('TELEGRAM_MIKROTIK_DOWN_FAILURES', 3),
        'mass_outage_threshold' => (int) env('TELEGRAM_MASS_OUTAGE_THRESHOLD', 3),
        'mass_outage_window_seconds' => (int) env('TELEGRAM_MASS_OUTAGE_WINDOW_SECONDS', 120),
    ],
];

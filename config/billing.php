<?php

return [
    'auto_generate_enabled' => env('BILLING_AUTO_GENERATE_ENABLED', true),
    'generation_mode' => env('BILLING_GENERATION_MODE', 'monthly_first'), // monthly_first | per_payment_date
    'monthly_generate_day' => (int) env('BILLING_MONTHLY_GENERATE_DAY', 1),
    'generate_time' => env('BILLING_GENERATE_TIME', '08:00'),
    'bill_new_customer_immediately' => env('BILLING_NEW_CUSTOMER_IMMEDIATELY', false),
    'new_customer_cutoff_day' => env('BILLING_NEW_CUSTOMER_CUTOFF_DAY') !== null && env('BILLING_NEW_CUSTOMER_CUTOFF_DAY') !== ''
        ? (int) env('BILLING_NEW_CUSTOMER_CUTOFF_DAY')
        : null,
    'include_bayar_double' => env('BILLING_INCLUDE_BAYAR_DOUBLE', true),
];

<?php

return [
    /*
    |--------------------------------------------------------------------------
    | GenieACS (TR-069 / NBI REST API) Integration
    |--------------------------------------------------------------------------
    |
    | Default aman untuk pengembangan dan pengujian:
    | - GENIEACS_ENABLED=false
    | - GENIEACS_MOCK_MODE=true
    | - GENIEACS_ALLOW_PPPOE_WRITE=false
    |
    | Kredensial (NBI URL, Basic Auth, Bearer Token) HANYA berasal dari .env
    | dan tidak pernah disimpan ke database atau ditulis ke log / AuditTrail.
    |
    */

    'enabled' => filter_var(env('GENIEACS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'mock_mode' => filter_var(env('GENIEACS_MOCK_MODE', true), FILTER_VALIDATE_BOOLEAN),

    'nbi_url' => rtrim((string) env('GENIEACS_NBI_URL', 'http://127.0.0.1:7557'), '/'),

    'auth' => [
        // none | basic | bearer
        'type' => strtolower((string) env('GENIEACS_AUTH_TYPE', 'none')),
        'username' => (string) env('GENIEACS_AUTH_USERNAME', ''),
        'password' => (string) env('GENIEACS_AUTH_PASSWORD', ''),
        'token' => (string) env('GENIEACS_AUTH_TOKEN', ''),
    ],

    'http' => [
        'timeout_seconds' => max(3, (int) env('GENIEACS_TIMEOUT_SECONDS', 12)),
        'retry_times' => max(0, min(3, (int) env('GENIEACS_RETRY_TIMES', 1))),
        'retry_sleep_ms' => max(100, (int) env('GENIEACS_RETRY_SLEEP_MS', 250)),
        'verify_ssl' => filter_var(env('GENIEACS_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'operational' => [
        'auto_sync_enabled' => filter_var(env('GENIEACS_AUTO_SYNC_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'sync_interval_minutes' => max(1, (int) env('GENIEACS_SYNC_INTERVAL_MINUTES', 15)),
        'sync_limit' => max(10, min(5000, (int) env('GENIEACS_SYNC_LIMIT', 1000))),
        'auto_link_by_pppoe' => filter_var(env('GENIEACS_AUTO_LINK_BY_PPPOE', true), FILTER_VALIDATE_BOOLEAN),
        'use_connection_request' => filter_var(env('GENIEACS_CONNECTION_REQUEST', true), FILTER_VALIDATE_BOOLEAN),
        'online_threshold_minutes' => max(1, (int) env('GENIEACS_ONLINE_THRESHOLD_MINUTES', 15)),
        'allow_pppoe_write' => filter_var(env('GENIEACS_ALLOW_PPPOE_WRITE', false), FILTER_VALIDATE_BOOLEAN),
        'default_wlan_24_index' => max(1, (int) env('GENIEACS_DEFAULT_WLAN_24_INDEX', 1)),
        'default_wlan_5_index' => max(1, (int) env('GENIEACS_DEFAULT_WLAN_5_INDEX', 5)),
    ],

    'projection' => [
        '_id',
        '_lastInform',
        '_registered',
        '_deviceId',
        '_tags',
        'VirtualParameters',
        'InternetGatewayDevice.DeviceInfo',
        'InternetGatewayDevice.WANDevice',
        'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
        'InternetGatewayDevice.LANDevice.1.Hosts',
        'Device.DeviceInfo',
        'Device.WiFi',
        'Device.Hosts',
        'Device.PPP',
        'Device.IP',
    ],
];

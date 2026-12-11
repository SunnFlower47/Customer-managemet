<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Standard Common MIB OIDs (Vendor-Neutral RFC Standards Only)
    |--------------------------------------------------------------------------
    | Only SNMPv2-MIB and IF-MIB OIDs belong in PHP configuration.
    | Vendor-specific OIDs MUST live strictly in verified profile YAML files.
    */
    'standard_oids' => [
        'sysDescr' => '1.3.6.1.2.1.1.1.0',
        'sysObjectID' => '1.3.6.1.2.1.1.2.0',
        'sysUpTime' => '1.3.6.1.2.1.1.3.0',
        'sysName' => '1.3.6.1.2.1.1.5.0',

        'ifDescr' => '1.3.6.1.2.1.2.2.1.2',
        'ifName' => '1.3.6.1.2.1.31.1.1.1.1',
        'ifSpeed' => '1.3.6.1.2.1.2.2.1.5',
        'ifOperStatus' => '1.3.6.1.2.1.2.2.1.8',
        'ifInOctets' => '1.3.6.1.2.1.2.2.1.10',
        'ifOutOctets' => '1.3.6.1.2.1.2.2.1.16',
        'ifHighSpeed' => '1.3.6.1.2.1.31.1.1.1.15',
        'ifHCInOctets' => '1.3.6.1.2.1.31.1.1.1.6',
        'ifHCOutOctets' => '1.3.6.1.2.1.31.1.1.1.10',
    ],

    /*
    |--------------------------------------------------------------------------
    | Profile Engine & Migration Compatibility Flags
    |--------------------------------------------------------------------------
    */
    'profiles_path' => resource_path('olt-profiles'),
    'load_fake_profiles' => (bool) env('OLT_LOAD_FAKE_PROFILES', false),

    // Write operations remain disabled until verified vendor profiles exist
    'write_enabled' => (bool) env('OLT_WRITE_ENABLED', false),

    // Legacy hardcoded drivers (deprecated) are only used if no profile matches AND flag is true
    'legacy_drivers_enabled' => (bool) env('OLT_LEGACY_DRIVERS_ENABLED', false),

    // Background polling / sync / auto-discovery must be explicitly enabled
    'auto_sync_enabled' => (bool) env('OLT_AUTO_SYNC_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Transport Settings
    |--------------------------------------------------------------------------
    */
    'transport' => [
        'snmp' => [
            'timeout_ms' => (int) env('OLT_SNMP_TIMEOUT_MS', 1500),
            'retries' => (int) env('OLT_SNMP_RETRIES', 2),
            'max_walk_oids' => (int) env('OLT_SNMP_MAX_WALK', 2000),
            // GETBULK max-repetitions MUST always be > 0 (0 causes ~45s hang on ZTE C300 V2.1.0)
            'max_repetitions' => (int) env('OLT_SNMP_MAX_REPETITIONS', 20),
            'chunk_size' => (int) env('OLT_SNMP_CHUNK_SIZE', 250),
        ],
        'telnet' => [
            'connect_timeout' => (int) env('OLT_TELNET_CONNECT_TIMEOUT', 5),
            'read_timeout' => (int) env('OLT_TELNET_READ_TIMEOUT', 5),
            'lock_ttl' => (int) env('OLT_TELNET_LOCK_TTL', 30),
            'lock_wait' => (int) env('OLT_TELNET_LOCK_WAIT', 5),
        ],
        'ssh' => [
            'timeout' => (int) env('OLT_SSH_TIMEOUT', 10),
        ],
    ],

    'probe' => [
        'default_max_oids' => (int) env('OLT_PROBE_MAX_OIDS', 2000),
        'walk_delay_ms' => (int) env('OLT_PROBE_WALK_DELAY_MS', 25),
        'storage_dir' => 'olt-probe',
    ],

    'verify' => [
        'default_limit' => (int) env('OLT_VERIFY_DEFAULT_LIMIT', 50),
        'delay_ms' => (int) env('OLT_VERIFY_DELAY_MS', 25),
        'max_seconds' => (int) env('OLT_VERIFY_MAX_SECONDS', 60),
        'storage_dir' => 'olt-verify',
    ],

    /*
    |--------------------------------------------------------------------------
    | Mock Mode Settings (Testing / Local Development Without Hardware)
    |--------------------------------------------------------------------------
    */
    'mock_mode' => (bool) env('OLT_MOCK_MODE', true),

    'mock_ip_addresses' => [
        '127.0.0.1',
        'localhost',
        '::1',
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring & Anti-Flap Configuration
    |--------------------------------------------------------------------------
    */
    'monitoring' => [
        'polling_interval' => (int) env('OLT_REALTIME_POLLING_INTERVAL', 30),
        'rx_polling_interval' => (int) env('OLT_RX_POLLING_INTERVAL', 300),
        'cache_duration' => (int) env('OLT_CACHE_DURATION', 30),
        'auto_sync_interval' => (int) env('OLT_AUTO_SYNC_INTERVAL', 300),
        'sync_lock_ttl' => (int) env('OLT_SYNC_LOCK_TTL', 120),
        'anti_flap_polls' => (int) env('OLT_ANTI_FLAP_POLLS', 2),
    ],

    'realtime_polling_interval' => (int) env('OLT_REALTIME_POLLING_INTERVAL', 30),
    'temperature_threshold_warning' => (float) env('OLT_TEMPERATURE_THRESHOLD_WARNING', 70.0),
    'temperature_threshold_critical' => (float) env('OLT_TEMPERATURE_THRESHOLD_CRITICAL', 85.0),
    'fan_speed_minimum' => (int) env('OLT_FAN_SPEED_MINIMUM', 2000),

    'rx_power_ranges' => [
        'excellent' => ['min' => -15, 'max' => -8],
        'good' => ['min' => -20, 'max' => -15],
        'fair' => ['min' => -25, 'max' => -20],
        'poor' => ['min' => -30, 'max' => -25],
        'critical' => ['min' => -999, 'max' => -30],
    ],
];

<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Multi-Server Admin / Billing Portals
    |--------------------------------------------------------------------------
    |
    | Daftar server portal admin & billing yang ditampilkan pada halaman
    | Welcome dan switcher pada halaman Login.
    |
    */
    'servers' => [
        [
            'key' => 'primary',
            'name' => 'Server 1',
            'badge' => 'Server Utama',
            'host' => env('PORTAL_PRIMARY_HOST', 'andrinet.id'),
            'url' => rtrim((string) env('PORTAL_PRIMARY_URL', 'https://andrinet.id'), '/'),
            'description' => 'Portal Admin, Billing, Penagih & Monitoring Jaringan Server Utama.',
            'accent' => 'blue',
            'icon' => 'fa-server',
        ],
        [
            'key' => 'secondary',
            'name' => 'Server 2',
            'badge' => 'Server Baru',
            'host' => env('PORTAL_SECONDARY_HOST', 'serverbaruandri.online'),
            'url' => rtrim((string) env('PORTAL_SECONDARY_URL', 'https://serverbaruandri.online'), '/'),
            'description' => 'Portal Admin, Billing, Penagih & Monitoring Jaringan Server Baru.',
            'accent' => 'emerald',
            'icon' => 'fa-cloud',
        ],
    ],
];

<?php

namespace App\Console\Commands;

use App\Models\IsolirLog;
use App\Models\Mikrotik;
use App\Models\MikrotikPppoeUser;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\OltSyncLog;
use App\Models\Onu;
use App\Models\Pelanggan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class NetworkDemoMockCommand extends Command
{
    protected $signature = 'demo:network-mock
        {--clean : Hapus seluruh data mock demo MikroTik & OLT tanpa menyentuh data asli}';

    protected $description = 'LOCAL ONLY: Isi atau hapus data mock realistis untuk preview Dashboard MikroTik & Menu OLT.';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Perintah demo:network-mock DILARANG dijalankan pada environment production!');
            return self::FAILURE;
        }

        if ($this->option('clean')) {
            return $this->cleanDemoData();
        }

        // Clean previous demo entries first so command is safely idempotent
        $this->cleanDemoData(silent: true);

        $this->seedMikrotikDemo();
        $this->seedOltDemo();

        $this->info('Data mock demo MikroTik & OLT berhasil ditambahkan ke database lokal.');
        $this->line('• Dashboard MikroTik: 3 router demo, 22 PPPoE secrets, 4 riwayat isolir.');
        $this->line('• Menu OLT: 3 OLT demo (ZTE C320, ZTE C600 Titan, Huawei Mode Terbatas), 6 PON port, 14 ONU.');
        $this->line('Untuk menghapus semua data mock ini kapan saja, jalankan:');
        $this->warn('  php artisan demo:network-mock --clean');

        return self::SUCCESS;
    }

    protected function cleanDemoData(bool $silent = false): int
    {
        $demoOltIds = Olt::withTrashed()
            ->where('kode_olt', 'like', 'DEMO-OLT-%')
            ->pluck('id');

        if ($demoOltIds->isNotEmpty()) {
            Onu::withTrashed()->whereIn('olt_id', $demoOltIds)->forceDelete();
            OltPonPort::whereIn('olt_id', $demoOltIds)->delete();
            OltSyncLog::whereIn('olt_id', $demoOltIds)->delete();
            Olt::withTrashed()->whereIn('id', $demoOltIds)->forceDelete();
        }

        // Also ensure any orphan DEMO serials are removed
        Onu::withTrashed()->where('serial_number', 'like', 'ZTEGDM%')->forceDelete();

        $demoRouterIds = Mikrotik::withTrashed()
            ->where('nama', 'like', '[DEMO] %')
            ->pluck('id');

        if (Schema::hasTable('isolir_logs')) {
            IsolirLog::where('pppoe_username', 'like', 'demo_%')
                ->orWhereIn('mikrotik_id', $demoRouterIds)
                ->delete();
        }

        if ($demoRouterIds->isNotEmpty()) {
            MikrotikPppoeUser::whereIn('mikrotik_id', $demoRouterIds)->delete();
            Mikrotik::withTrashed()->whereIn('id', $demoRouterIds)->forceDelete();
        }

        if (!$silent) {
            $this->info('Seluruh data mock demo MikroTik & OLT berhasil dibersihkan (data asli tidak tersentuh).');
        }

        return self::SUCCESS;
    }

    protected function seedMikrotikDemo(): void
    {
        $core = Mikrotik::create([
            'nama' => '[DEMO] Router Core Pusat',
            'ip_address' => '127.0.0.1',
            'port' => 8729,
            'use_ssl' => true,
            'ssl_verify' => false,
            'isolir_profile' => 'ISOLIR',
            'routeros_version' => 'v7.1+',
            'username' => 'billing_bot',
            'password' => 'demo-secret-123',
            'location' => 'POP Pusat Ciater',
            'description' => 'Data simulasi lokal (hapus dengan php artisan demo:network-mock --clean)',
            'is_active' => true,
            'connection_status' => 'online',
            'last_connected_at' => now()->subMinutes(2),
        ]);

        $south = Mikrotik::create([
            'nama' => '[DEMO] Router POP Selatan',
            'ip_address' => '10.254.0.2',
            'port' => 8729,
            'use_ssl' => true,
            'ssl_verify' => false,
            'isolir_profile' => 'ISOLIR_SELATAN',
            'routeros_version' => 'v7',
            'username' => 'billing_bot',
            'password' => 'demo-secret-123',
            'location' => 'POP Cibatu Selatan',
            'description' => 'Data simulasi lokal',
            'is_active' => true,
            'connection_status' => 'online',
            'last_connected_at' => now()->subMinutes(5),
        ]);

        Mikrotik::create([
            'nama' => '[DEMO] Router Cabang Lama (v6)',
            'ip_address' => '10.254.0.3',
            'port' => 8728,
            'use_ssl' => false,
            'ssl_verify' => false,
            'isolir_profile' => 'ISOLIR',
            'routeros_version' => 'v6',
            'username' => 'api_user',
            'password' => 'demo-secret-123',
            'location' => 'POP Barat',
            'description' => 'Simulasi router error & non-SSL',
            'is_active' => true,
            'connection_status' => 'error',
            'last_error' => 'Simulasi: Connection timed out after 5s (cek firewall port 8728)',
            'last_connected_at' => now()->subHours(3),
        ]);

        $coreUsers = [
            ['demo_budi@pusat', 'PAKET-10M', '10.10.1.11', true],
            ['demo_siti@pusat', 'PAKET-10M', '10.10.1.12', true],
            ['demo_agus@pusat', 'PAKET-15M', '10.10.1.13', true],
            ['demo_dewi@pusat', 'PAKET-15M', '10.10.1.14', true],
            ['demo_rudi@pusat', 'PAKET-20M', '10.10.1.15', true],
            ['demo_rina@pusat', 'PAKET-20M', '10.10.1.16', true],
            ['demo_hendri@pusat', 'PAKET-10M', '10.10.1.17', true],
            ['demo_yuni@pusat', 'PAKET-8M', '10.10.1.18', true],
            ['demo_doni@pusat', 'PAKET-8M', '10.10.1.19', true],
            ['demo_farah@pusat', 'PAKET-10M', '10.10.1.20', true],
            ['demo_andri@pusat', 'PAKET-15M', '10.10.1.21', false],
            ['demo_wati@pusat', 'ISOLIR', '10.10.99.2', false],
            ['demo_joko@pusat', 'ISOLIR', '10.10.99.3', true],
            ['demo_nina@pusat', 'PAKET-8M', null, false],
        ];

        foreach ($coreUsers as [$username, $profile, $ip, $active]) {
            MikrotikPppoeUser::create([
                'mikrotik_id' => $core->id,
                'username' => $username,
                'password' => 'demo-pppoe-pass',
                'service' => 'pppoe',
                'profile' => $profile,
                'remote_address' => $ip,
                'status' => $active ? 'active' : 'offline',
                'is_active' => $active,
                'last_seen' => $active ? now()->subMinutes(1) : now()->subHours(4),
            ]);
        }

        $southUsers = [
            ['demo_asep@selatan', 'PAKET-10M', '10.20.1.10', true],
            ['demo_dadang@selatan', 'PAKET-10M', '10.20.1.11', true],
            ['demo_eneng@selatan', 'PAKET-8M', '10.20.1.12', true],
            ['demo_ujang@selatan', 'PAKET-15M', '10.20.1.13', true],
            ['demo_mimin@selatan', 'PAKET-8M', '10.20.1.14', true],
            ['demo_cecep@selatan', 'PAKET-20M', '10.20.1.15', true],
            ['demo_tuti@selatan', 'PAKET-10M', '10.20.1.16', false],
            ['demo_udin@selatan', 'ISOLIR_SELATAN', '10.20.99.5', false],
        ];

        foreach ($southUsers as [$username, $profile, $ip, $active]) {
            MikrotikPppoeUser::create([
                'mikrotik_id' => $south->id,
                'username' => $username,
                'password' => 'demo-pppoe-pass',
                'service' => 'pppoe',
                'profile' => $profile,
                'remote_address' => $ip,
                'status' => $active ? 'active' : 'offline',
                'is_active' => $active,
                'last_seen' => $active ? now()->subMinutes(2) : now()->subHours(6),
            ]);
        }

        $samplePelangganId = Pelanggan::query()->value('id');
        if (Schema::hasTable('isolir_logs') && $samplePelangganId !== null) {
            $logs = [
                [$core->id, 'demo_wati@pusat', 'isolate', 'profile', 'PAKET-10M', 'ISOLIR', 'Tagihan lewat jatuh tempo (simulasi)', 'telegram', 'success', now()->subMinutes(18)],
                [$core->id, 'demo_joko@pusat', 'isolate', 'profile', 'PAKET-8M', 'ISOLIR', 'Isolir manual admin (simulasi)', 'web', 'success', now()->subHours(1)],
                [$core->id, 'demo_budi@pusat', 'unisolate', 'profile', 'ISOLIR', 'PAKET-10M', 'Pembayaran lunas terverifikasi (simulasi)', 'system', 'success', now()->subHours(2)],
                [$south->id, 'demo_udin@selatan', 'isolate', 'profile', 'PAKET-10M', 'ISOLIR_SELATAN', 'Auto-isolir H+3 (simulasi)', 'scheduler', 'success', now()->subHours(5)],
            ];

            foreach ($logs as [$mtId, $user, $action, $mode, $prev, $applied, $reason, $actorType, $status, $at]) {
                IsolirLog::create([
                    'pelanggan_id' => $samplePelangganId,
                    'mikrotik_id' => $mtId,
                    'pppoe_username' => $user,
                    'action' => $action,
                    'mode' => $mode,
                    'previous_profile' => $prev,
                    'previous_disabled' => false,
                    'applied_profile' => $applied,
                    'reason' => $reason,
                    'actor_type' => $actorType,
                    'actor_name' => 'Demo System',
                    'status' => $status,
                    'isolated_at' => $action === 'isolate' ? $at : null,
                    'unisolated_at' => $action === 'unisolate' ? $at : null,
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);
            }
        }
    }

    protected function seedOltDemo(): void
    {
        $oltC320 = Olt::create([
            'kode_olt' => 'DEMO-OLT-ZTE-C320',
            'nama' => '[DEMO] ZTE C320 POP Pusat',
            'ip_address' => '192.0.2.32',
            'port' => 161,
            'snmp_community' => 'demo_ro_community',
            'snmp_version' => '2c',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'profile_id' => 'zte_c3xx_v21_mib1082',
            'connection_type' => 'snmp',
            'status' => 'online',
            'total_ports' => 16,
            'ports_terpakai' => 4,
            'onu_terhubung' => 10,
            'alamat' => 'POP Pusat Ciater, Rak 1 Unit 2 (Data Mock)',
            'description' => 'Data simulasi lokal ZTE C320 V2.1.0 (hapus dengan php artisan demo:network-mock --clean)',
            'latitude' => -6.485149,
            'longitude' => 107.556575,
            'last_checked_at' => now()->subMinutes(2),
        ]);

        $portsC320 = [];
        for ($p = 1; $p <= 4; $p++) {
            $portsC320[$p] = OltPonPort::create([
                'olt_id' => $oltC320->id,
                'card' => 1,
                'port' => $p,
                'port_name' => "gpon-olt_1/1/{$p}",
                'status' => $p <= 3 ? 'up' : 'down',
                'onu_count' => $p === 1 ? 5 : ($p === 2 ? 3 : ($p === 3 ? 2 : 0)),
                'tx_power' => 4.20,
                'last_synced_at' => now()->subMinutes(2),
            ]);
        }

        $onusC320 = [
            ['ZTEGDM000101', 'Demo Budi Santoso', 'F670L', 'online', 1, 1, 1, -18.42, 2.35],
            ['ZTEGDM000102', 'Demo Siti Rahma', 'F609', 'online', 1, 1, 2, -20.15, 2.10],
            ['ZTEGDM000103', 'Demo Agus Pratama', 'F670L', 'online', 1, 1, 3, -25.80, 1.95],
            ['ZTEGDM000104', 'Demo Dewi Lestari', 'F660', 'dying_gasp', 1, 1, 4, null, null],
            ['ZTEGDM000105', 'Demo Rudi Hartono', 'F609', 'los', 1, 1, 5, null, null],
            ['ZTEGDM000201', 'Demo Rina Kartika', 'F670L', 'online', 1, 2, 1, -19.05, 2.40],
            ['ZTEGDM000202', 'Demo Hendri Wijaya', 'F660', 'online', 1, 2, 2, -28.40, 1.80],
            ['ZTEGDM000203', 'Demo Yuni Astuti', 'F609', 'offline', 1, 2, 3, null, null],
            ['ZTEGDM000301', 'Demo Doni Saputra', 'F670L', 'syncing', 1, 3, 1, -21.30, 2.00],
            ['ZTEGDM000302', 'Demo Farah Nabila', 'F609', 'auth_failed', 1, 3, 2, null, null],
        ];

        foreach ($onusC320 as [$sn, $nama, $model, $status, $card, $port, $onuId, $rx, $tx]) {
            Onu::create([
                'olt_id' => $oltC320->id,
                'olt_pon_port_id' => $portsC320[$port]->id,
                'serial_number' => $sn,
                'nama' => $nama,
                'description' => 'Data mock ONU lokal',
                'vendor' => 'ZTE',
                'model' => $model,
                'status' => $status,
                'is_active' => $status === 'online',
                'is_registered' => true,
                'card' => $card,
                'port' => $port,
                'onu_id' => $onuId,
                'rx_power' => $rx,
                'tx_power' => $tx,
                'last_online_at' => $status === 'online' ? now() : now()->subHours(2),
                'last_synced_at' => now()->subMinutes(2),
            ]);
        }

        OltSyncLog::create([
            'olt_id' => $oltC320->id,
            'sync_type' => 'full',
            'status' => 'completed',
            'progress_percentage' => 100,
            'total_items' => 10,
            'processed_items' => 10,
            'new_onus' => 10,
            'updated_onus' => 0,
            'errors' => 0,
            'started_at' => now()->subMinutes(3),
            'completed_at' => now()->subMinutes(2),
        ]);

        // OLT Demo 2: ZTE Titan C600
        $oltC600 = Olt::create([
            'kode_olt' => 'DEMO-OLT-ZTE-C600',
            'nama' => '[DEMO] ZTE Titan C600 POP Utara',
            'ip_address' => '192.0.2.60',
            'port' => 161,
            'snmp_community' => 'demo_c600_ro',
            'snmp_version' => '2c',
            'vendor' => 'ZTE',
            'model' => 'C600',
            'profile_id' => 'zte_c600_titan',
            'connection_type' => 'snmp',
            'status' => 'online',
            'total_ports' => 32,
            'ports_terpakai' => 2,
            'onu_terhubung' => 4,
            'alamat' => 'POP Utara Cibatu (Data Mock)',
            'description' => 'Data simulasi lokal ZTE Titan C600',
            'last_checked_at' => now()->subMinutes(4),
        ]);

        $portC600 = OltPonPort::create([
            'olt_id' => $oltC600->id,
            'card' => 1,
            'port' => 1,
            'port_name' => 'gpon_olt-1/1/1',
            'status' => 'up',
            'onu_count' => 4,
            'tx_power' => 4.80,
            'last_synced_at' => now()->subMinutes(4),
        ]);

        foreach ([
            ['ZTEGDM600101', 'Demo C600 Pelanggan 1', 'EG8021V5', 'online', 1, -17.90],
            ['ZTEGDM600102', 'Demo C600 Pelanggan 2', 'F670L', 'online', 2, -21.55],
            ['ZTEGDM600103', 'Demo C600 Pelanggan 3', 'F670L', 'dying_gasp', 3, null],
            ['ZTEGDM600104', 'Demo C600 Pelanggan 4', 'EG8021V5', 'online', 4, -23.10],
        ] as [$sn, $nama, $model, $status, $onuId, $rx]) {
            Onu::create([
                'olt_id' => $oltC600->id,
                'olt_pon_port_id' => $portC600->id,
                'serial_number' => $sn,
                'nama' => $nama,
                'vendor' => 'ZTE',
                'model' => $model,
                'status' => $status,
                'is_active' => $status === 'online',
                'is_registered' => true,
                'card' => 1,
                'port' => 1,
                'onu_id' => $onuId,
                'rx_power' => $rx,
                'last_online_at' => $status === 'online' ? now() : now()->subHours(1),
                'last_synced_at' => now()->subMinutes(4),
            ]);
        }

        // OLT Demo 3: Non-ZTE (Mode Terbatas Generic IF-MIB)
        Olt::create([
            'kode_olt' => 'DEMO-OLT-HUAWEI',
            'nama' => '[DEMO] Huawei MA5608T (Mode Terbatas)',
            'ip_address' => '192.0.2.88',
            'port' => 161,
            'snmp_community' => 'demo_ro',
            'snmp_version' => '2c',
            'vendor' => 'Huawei',
            'model' => 'MA5608T',
            'profile_id' => null,
            'connection_type' => 'snmp',
            'status' => 'offline',
            'total_ports' => 8,
            'ports_terpakai' => 0,
            'onu_terhubung' => 0,
            'alamat' => 'POP Timur (Simulasi Mode Terbatas IF-MIB)',
            'description' => 'Contoh tampilan OLT non-ZTE yang otomatis fallback ke Mode Terbatas',
            'last_checked_at' => now()->subHours(1),
        ]);
    }
}

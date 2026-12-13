<?php

namespace App\Console\Commands;

use App\Contracts\GenieAcsClientInterface;
use App\Services\GenieAcs\GenieAcsSettingService;
use Illuminate\Console\Command;

class GenieAcsDoctorCommand extends Command
{
    protected $signature = 'genieacs:doctor';

    protected $description = 'Diagnosa konfigurasi dan konektivitas server GenieACS NBI API';

    public function handle(GenieAcsClientInterface $client, GenieAcsSettingService $settings): int
    {
        $env = $settings->envStatus();
        $effective = $settings->getEffective();

        $this->info('=== GenieACS Doctor ===');
        $this->table(
            ['Pemeriksaan', 'Status'],
            [
                ['Integrasi Aktif (UI/Effective)', $effective['is_enabled'] ? 'AKTIF' : 'NONAKTIF'],
                ['Mode Transport', $env['mock_mode'] ? 'MOCK (Simulasi Lokal)' : 'LIVE (NBI REST API)'],
                ['GENIEACS_NBI_URL', $env['nbi_url'] ?: '(kosong)'],
                ['Auth Mode (.env)', strtoupper($env['auth_type']) . ($env['auth_type'] !== 'none' ? ($env['auth_configured'] ? ' (terpasang)' : ' (BELUM LENGKAP)') : '')],
                ['Auto-Sync Terjadwal', $effective['auto_sync_enabled'] ? "AKTIF (tiap {$effective['sync_interval_minutes']} menit)" : 'NONAKTIF'],
                ['Auto-Link Pelanggan by PPPoE', $effective['auto_link_by_pppoe'] ? 'AKTIF' : 'NONAKTIF'],
                ['Ubah PPPoE WAN (Write)', $effective['allow_pppoe_write'] ? 'AKTIF (Hati-hati)' : 'NONAKTIF (Aman)'],
                ['Tabel genieacs_settings', $env['table_ready'] ? 'OK' : 'BELUM MIGRATE'],
            ]
        );

        if ($env['insecure_public_http']) {
            $this->warn('PERINGATAN KEAMANAN: GENIEACS_NBI_URL memakai HTTP publik tanpa TLS! Gunakan HTTPS reverse proxy + auth/IP whitelist.');
        }

        $ping = $client->ping();
        if ($ping['ok']) {
            $this->info("[OK] {$ping['message']} ({$ping['latency_ms']} ms)");
            return self::SUCCESS;
        }

        $this->error("[GAGAL] {$ping['message']}");
        return self::FAILURE;
    }
}

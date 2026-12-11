<?php

namespace App\Console\Commands;

use App\Services\GenieAcs\GenieAcsSettingService;
use App\Services\GenieAcs\GenieAcsSyncService;
use Illuminate\Console\Command;

class GenieAcsSyncCommand extends Command
{
    protected $signature = 'genieacs:sync
        {--force : Jalankan sync meskipun auto-sync/integrasi sedang nonaktif di pengaturan}
        {--limit= : Batas maksimal perangkat yang ditarik dari GenieACS}';

    protected $description = 'Sinkronisasi perangkat ONT/ONU dari server GenieACS NBI API ke database lokal (Hybrid OLT+ACS)';

    public function handle(GenieAcsSyncService $syncService, GenieAcsSettingService $settings): int
    {
        $force = (bool) $this->option('force');
        $limitOpt = $this->option('limit');
        $limit = is_numeric($limitOpt) ? (int) $limitOpt : null;

        if (!$force && (!$settings->isEnabled() || !$settings->get('auto_sync_enabled', false))) {
            $this->line('GenieACS sync dilewati (integrasi atau auto_sync_enabled belum aktif). Gunakan --force untuk menjalankan manual.');
            return self::SUCCESS;
        }

        try {
            $result = $syncService->syncAll($limit, $force);
            if (!($result['success'] ?? false)) {
                $this->warn((string) ($result['message'] ?? 'Sync GenieACS gagal.'));
                return self::FAILURE;
            }

            $this->info((string) $result['message']);
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Sync GenieACS gagal: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}

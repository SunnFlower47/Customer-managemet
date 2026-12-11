<?php

namespace App\Console\Commands;

use App\Services\OltRealtimeMonitoringService;
use Illuminate\Console\Command;

class MonitorAllOlts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'olts:monitor {--force : Jalankan meskipun OLT_AUTO_SYNC_ENABLED=false}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Monitor all OLT devices';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (!$this->option('force') && !config('olt.auto_sync_enabled', false)) {
            $this->info('OLT monitoring dilewati karena OLT_AUTO_SYNC_ENABLED=false. Gunakan --force untuk menjalankan manual.');
            return self::SUCCESS;
        }

        $this->info('Starting OLT realtime monitoring...');

        app(OltRealtimeMonitoringService::class)->monitorAllOlts();

        $this->info('OLT realtime monitoring completed.');
        return self::SUCCESS;
    }
}

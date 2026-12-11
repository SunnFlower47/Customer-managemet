<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Jobs\AutoDiscoverOnuJob;
use Illuminate\Console\Command;

class CheckUnregisteredOnu extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'olts:check-unregistered {--force : Jalankan meskipun OLT_AUTO_SYNC_ENABLED=false}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check for unregistered ONUs and auto-discover them';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (!$this->option('force') && !config('olt.auto_sync_enabled', false)) {
            $this->info('OLT unregistered discovery dilewati karena OLT_AUTO_SYNC_ENABLED=false. Gunakan --force untuk menjalankan manual.');
            return self::SUCCESS;
        }

        $this->info('Checking for unregistered ONUs...');
        
        $olts = Olt::active()->get();
        
        foreach ($olts as $olt) {
            $this->info("Checking OLT: {$olt->kode_olt}");
            
            // Dispatch job to discover ONUs
            AutoDiscoverOnuJob::dispatch($olt);
        }
        
        $this->info('Auto-discovery jobs dispatched.');
        return self::SUCCESS;
    }
}

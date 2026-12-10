<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Mikrotik;
use App\Services\MikrotikService;

class MikrotikSyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mikrotik:sync {--id= : Optional ID of specific router to sync}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize PPPoE users from MikroTik routers to database';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $routerId = $this->option('id');

        if ($routerId) {
            $routers = Mikrotik::where('id', $routerId)->get();
        } else {
            $routers = Mikrotik::where('is_active', true)->get();
        }

        $this->info("Starting synchronization via Socket...");

        foreach ($routers as $router) {
            $this->info("Syncing Router: {$router->nama} ({$router->ip_address})...");

            try {
                // Fresh service instance per router so socket/connection state never leaks across routers
                $mikrotikService = app()->make(MikrotikService::class);
                $result = $mikrotikService->syncPppoeUsers($router);

                if (!empty($result['success'])) {
                    $deleted = $result['deleted'] ?? 0;
                    $this->info("✓ Success! Total: {$result['total']}, New: {$result['new']}, Updated: {$result['updated']}, Deleted: {$deleted}");
                } else {
                    $this->error("✗ Failed: " . ($result['message'] ?? 'Unknown error'));
                }
            } catch (\Throwable $e) {
                $this->error("✗ Exception: " . $e->getMessage());
            }

            $this->newLine();
        }

        $this->info('Synchronization completed.');
    }
}

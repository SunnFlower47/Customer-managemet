<?php

namespace App\Console\Commands;

use App\Jobs\SendTelegramAlertJob;
use App\Models\Mikrotik;
use App\Services\AlertStateService;
use App\Services\MikrotikService;
use App\Services\TelegramSettingService;
use App\Support\TelegramAlertFormatter;
use Illuminate\Console\Command;

class MikrotikHealthCommand extends Command
{
    protected $signature = 'mikrotik:health';

    protected $description = 'Check connectivity health of active MikroTik routers and emit DOWN (after 3 failures) / UP alerts';

    public function handle(AlertStateService $alertStates, TelegramSettingService $settings): int
    {
        $routers = Mikrotik::where('is_active', true)->get();

        if ($routers->isEmpty()) {
            return self::SUCCESS;
        }

        $alertsEnabled = $settings->isCategoryEnabled('notify_mikrotik_health');
        $requiredFailures = max(1, (int) $settings->get('mikrotik_down_consecutive_failures', 3));
        $cooldown = max(0, (int) $settings->get('alert_cooldown_seconds', 300));

        foreach ($routers as $router) {
            /** @var MikrotikService $service */
            $service = app()->make(MikrotikService::class);
            $result = $service->testConnection($router);

            if (!empty($result['success'])) {
                $router->update([
                    'connection_status' => 'online',
                    'last_connected_at' => now(),
                    'last_error' => null,
                ]);

                $recovery = $alertStates->evaluateRecovery("mikrotik:{$router->id}:health");
                if ($alertsEnabled && $recovery['should_send_recovery']) {
                    $affectedCount = $router->pelanggans()->count();
                    $affectedNames = $router->pelanggans()->orderBy('nama')->limit(10)->pluck('nama');

                    $message = TelegramAlertFormatter::format(
                        title: '✅ ROUTER MIKROTIK KEMBALI UP',
                        location: "Router {$router->nama} ({$router->ip_address})",
                        affectedCustomers: $affectedNames,
                        totalAffected: $affectedCount,
                        detailUrl: url("/mikrotiks/{$router->id}"),
                        notes: 'Koneksi ke router MikroTik telah pulih.'
                    );

                    SendTelegramAlertJob::dispatch($message, 'view-mikrotik');
                }

                continue;
            }

            $errorMessage = (string) ($result['message'] ?? 'Connection failed');
            $router->update([
                'connection_status' => 'offline',
                'last_error' => $errorMessage,
            ]);

            $eval = $alertStates->evaluateFailure(
                "mikrotik:{$router->id}:health",
                $requiredFailures,
                0,
                $cooldown,
                ['error' => $errorMessage]
            );

            if ($alertsEnabled && $eval['should_send']) {
                $affectedCount = $router->pelanggans()->count();
                $affectedNames = $router->pelanggans()->orderBy('nama')->limit(10)->pluck('nama');

                $message = TelegramAlertFormatter::format(
                    title: '🚨 ROUTER MIKROTIK DOWN',
                    location: "Router {$router->nama} ({$router->ip_address})",
                    affectedCustomers: $affectedNames,
                    totalAffected: $affectedCount,
                    detailUrl: url("/mikrotiks/{$router->id}"),
                    notes: "Gagal terhubung {$requiredFailures}x beruntun. Error: {$errorMessage}"
                );

                SendTelegramAlertJob::dispatch($message, 'view-mikrotik');
            }
        }

        return self::SUCCESS;
    }
}

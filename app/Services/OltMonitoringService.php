<?php

namespace App\Services;

use App\DataTransferObjects\Olt\OltSystemInfo;
use App\DataTransferObjects\Olt\PonPortData;
use App\Models\Olt;
use App\Models\OltPonPort;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class OltMonitoringService
{
    public function __construct(protected ?OltEventService $oltEventService = null)
    {
        $this->oltEventService ??= app(OltEventService::class);
    }

    public function monitor(Olt $olt, bool $updateDatabase = true): array
    {
        try {
            $driver = OltDriverFactory::create($olt);
            $capabilities = $driver->getCapabilities();
            $connectionResult = $driver->testConnection();

            if (!$connectionResult->success) {
                if ($updateDatabase) {
                    $olt->update([
                        'status' => 'offline',
                        'last_error' => $connectionResult->message,
                        'last_checked_at' => now(),
                    ]);
                }

                $this->oltEventService->recordConnectionStatus($olt, false, $connectionResult->message);

                return array_merge($connectionResult->toArray(), [
                    'capabilities' => $capabilities->toArray(),
                ]);
            }

            $sysResult = $capabilities->supports('system_info') ? $driver->getSystemInfo() : null;
            $statsResult = $driver->getStatistics();
            $portsResult = $capabilities->supports('pon_ports') ? $driver->getPonPorts() : null;
            $bwResult = $capabilities->supports('bandwidth_usage') ? $driver->getBandwidthUsage() : null;
            $alarmResult = $capabilities->supports('alarms') ? $driver->getAlarms() : null;

            $systemInfo = $sysResult && $sysResult->success
                ? ($sysResult->data instanceof OltSystemInfo ? $sysResult->data->toArray() : (array) $sysResult->data)
                : [];

            $ponPorts = $portsResult && $portsResult->success
                ? array_map(
                    fn ($p) => $p instanceof PonPortData ? $p->toArray() : (array) $p,
                    (array) $portsResult->data
                )
                : [];

            $statistics = $statsResult->success ? (array) $statsResult->data : [];
            $bandwidth = $bwResult && $bwResult->success ? (array) $bwResult->data : [];
            $alarms = $alarmResult && $alarmResult->success ? (array) $alarmResult->data : [];

            $totalOnu = 0;
            $portsUsed = 0;
            foreach ($ponPorts as $port) {
                if (($port['status'] ?? 'unknown') === 'up') {
                    $portsUsed++;
                }
                $totalOnu += (int) ($port['onu_count'] ?? 0);
            }

            if ($updateDatabase) {
                $updatePayload = [
                    'status' => 'online',
                    'onu_terhubung' => $totalOnu > 0 ? $totalOnu : $olt->onu_terhubung,
                    'ports_terpakai' => $portsUsed,
                    'last_checked_at' => now(),
                    'last_error' => null,
                ];

                if (!empty($systemInfo['firmware_version']) && empty($olt->firmware_version)) {
                    $updatePayload['firmware_version'] = (string) $systemInfo['firmware_version'];
                }

                $olt->update($updatePayload);
                $this->syncPonPorts($olt, $ponPorts);
            }

            $this->oltEventService->recordConnectionStatus($olt, true);

            $monitoringData = [
                'success' => true,
                'capabilities' => $capabilities->toArray(),
                'system_info' => $systemInfo,
                'statistics' => $statistics,
                'pon_ports' => $ponPorts,
                'bandwidth' => $bandwidth,
                'alarms' => $alarms,
                'total_onu' => $totalOnu,
                'ports_used' => $portsUsed,
                'total_ports' => $olt->total_ports,
            ];

            Cache::put(
                "olt_data_{$olt->id}",
                $monitoringData,
                now()->addSeconds((int) config('olt.monitoring.cache_duration', 30))
            );

            return $monitoringData;
        } catch (Throwable $e) {
            Log::error("OLT Monitoring Error [{$olt->kode_olt}]: " . $e->getMessage());

            if ($updateDatabase) {
                $olt->update([
                    'status' => 'error',
                    'last_error' => $e->getMessage(),
                    'last_checked_at' => now(),
                ]);
            }

            $this->oltEventService->recordConnectionStatus($olt, false, $e->getMessage());

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'capabilities' => OltDriverFactory::capabilitiesFor($olt)->toArray(),
            ];
        }
    }

    protected function syncPonPorts(Olt $olt, array $ponPorts): void
    {
        foreach ($ponPorts as $portData) {
            OltPonPort::updateOrCreate(
                [
                    'olt_id' => $olt->id,
                    'card' => $portData['card'] ?? 1,
                    'port' => $portData['port'] ?? 1,
                ],
                [
                    'port_name' => $portData['port_name'] ?? null,
                    'status' => $portData['status'] ?? 'unknown',
                    'onu_count' => $portData['onu_count'] ?? 0,
                    'rx_power' => $portData['rx_power'] ?? null,
                    'tx_power' => $portData['tx_power'] ?? null,
                    'description' => $portData['description'] ?? null,
                    'last_synced_at' => now(),
                ]
            );
        }
    }

    public function monitorAll(): void
    {
        foreach (Olt::active()->get() as $olt) {
            $this->monitor($olt, true);
            usleep(250000);
        }
    }

    public function getCachedData(Olt $olt): ?array
    {
        return Cache::get("olt_data_{$olt->id}");
    }
}

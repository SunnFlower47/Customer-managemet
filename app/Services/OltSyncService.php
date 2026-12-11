<?php

namespace App\Services;

use App\DataTransferObjects\Olt\OnuData;
use App\DataTransferObjects\Olt\PonPortData;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\OltSyncLog;
use App\Models\Onu;
use App\Models\OnuService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class OltSyncService
{
    public function __construct(protected OltMonitoringService $monitoringService)
    {
    }

    public function sync(Olt $olt, string $syncType = 'full'): OltSyncLog
    {
        $lock = Cache::lock("olt:sync:{$olt->id}", max(10, (int) config('olt.monitoring.sync_lock_ttl', 120)));
        try {
            $lock->block(2);
        } catch (LockTimeoutException $e) {
            throw new \App\Exceptions\Olt\TimeoutException("Sinkronisasi OLT '{$olt->kode_olt}' sedang berjalan di proses lain.", 0, $e);
        }

        $syncLog = OltSyncLog::create([
            'olt_id' => $olt->id,
            'sync_type' => $syncType,
            'status' => 'running',
            'progress_percentage' => 0,
            'started_at' => now(),
        ]);

        $oltEventService = app(OltEventService::class);
        $oltEventService->logEvent($olt, 'sync_started', 'info', null, 'Sinkronisasi OLT dimulai');

        try {
            $driver = OltDriverFactory::create($olt);
            $capabilities = $driver->getCapabilities();

            $conn = $driver->testConnection();
            if (!$conn->success) {
                throw new \RuntimeException($conn->message);
            }

            $syncLog->update(['progress_percentage' => 10]);

            $ponPorts = [];
            if ($capabilities->supports('pon_ports')) {
                $portsRes = $driver->getPonPorts();
                if ($portsRes->success && is_array($portsRes->data)) {
                    $ponPorts = array_map(fn ($p) => $p instanceof PonPortData ? $p->toArray() : (array) $p, $portsRes->data);
                }
            }

            $syncLog->update(['total_items' => count($ponPorts), 'progress_percentage' => 30]);

            $newOnus = 0;
            $updatedOnus = 0;

            // Preferred path: single batch poll per OLT
            if ($capabilities->supports('onu_list')) {
                $batchRes = $driver->pollAllOnus();
                if ($batchRes->success && is_array($batchRes->data)) {
                    foreach ($batchRes->data as $onuItem) {
                        $onuArr = $onuItem instanceof OnuData ? $onuItem->toArray() : (array) $onuItem;
                        $portArr = [
                            'card' => $onuArr['card'] ?? 1,
                            'port' => $onuArr['port'] ?? 1,
                            'port_name' => $onuArr['port_name'] ?? null,
                            'status' => 'up',
                        ];

                        $result = $this->syncOnu($olt, $portArr, $onuArr);
                        $result['new'] ? $newOnus++ : $updatedOnus++;
                    }
                }
            }

            $syncLog->update([
                'status' => 'completed',
                'progress_percentage' => 100,
                'processed_items' => count($ponPorts),
                'new_onus' => $newOnus,
                'updated_onus' => $updatedOnus,
                'completed_at' => now(),
            ]);

            $olt->update(['last_checked_at' => now()]);
            $oltEventService->recordConnectionStatus($olt, true);
            $oltEventService->logEvent($olt, 'sync_completed', 'info', [
                'new_onus' => $newOnus,
                'updated_onus' => $updatedOnus,
            ], "Sinkronisasi selesai: {$newOnus} ONU baru, {$updatedOnus} ONU di-update");

            return $syncLog;
        } catch (Throwable $e) {
            Log::error("OLT Sync Error [{$olt->kode_olt}]: " . $e->getMessage());

            $syncLog->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'errors' => $syncLog->errors + 1,
                'completed_at' => now(),
            ]);

            $oltEventService->recordConnectionStatus($olt, false, $e->getMessage());
            $oltEventService->logEvent($olt, 'sync_failed', 'critical', [
                'error' => $e->getMessage(),
            ], 'Sinkronisasi gagal: ' . $e->getMessage());

            return $syncLog;
        } finally {
            $lock->release();
        }
    }

    protected function syncOnu(Olt $olt, array $portData, array $onuData): array
    {
        $isNew = false;

        $ponPort = OltPonPort::firstOrCreate(
            [
                'olt_id' => $olt->id,
                'card' => $portData['card'] ?? 1,
                'port' => $portData['port'] ?? 1,
            ],
            [
                'port_name' => $portData['port_name'] ?? null,
                'status' => $portData['status'] ?? 'unknown',
                'onu_count' => 0,
                'last_synced_at' => now(),
            ]
        );

        $onu = Onu::firstOrNew([
            'olt_id' => $olt->id,
            'serial_number' => $onuData['serial_number'] ?? null,
        ]);

        if (!$onu->exists) {
            $isNew = true;
        }

        $unmapped = empty($onu->pelanggan_id);

        $onu->fill([
            'olt_pon_port_id' => $ponPort->id,
            'mac_address' => $onuData['mac_address'] ?? null,
            'nama' => $onuData['nama'] ?? $onu->nama,
            'ont_type' => $onuData['ont_type'] ?? $onu->ont_type,
            'vendor' => $onuData['vendor'] ?? $olt->vendor,
            'model' => $onuData['model'] ?? $onu->model,
            'status' => $onuData['status'] ?? 'unknown',
            'card' => $onuData['card'] ?? $portData['card'] ?? 1,
            'port' => $onuData['port'] ?? $portData['port'] ?? 1,
            'onu_id' => $onuData['onu_id'] ?? null,
            'rx_power' => $onuData['rx_power'] ?? null,
            'olt_rx_power' => $onuData['olt_rx_power'] ?? null,
            'tx_power' => $onuData['tx_power'] ?? null,
            'ip_address' => $onuData['ip_address'] ?? null,
            'uptime_seconds' => $onuData['uptime_seconds'] ?? 0,
            'last_online_at' => ($onuData['status'] ?? 'unknown') === 'online' ? now() : $onu->last_online_at,
            'last_synced_at' => now(),
            'olt_config' => $onuData['config'] ?? null,
            'unmapped_to_pelanggan' => $unmapped,
        ]);

        $onu->save();

        if ($onu->exists && !empty($onuData['config'])) {
            $this->syncOnuServices($onu, $onuData['config']);
        }

        return ['new' => $isNew, 'onu' => $onu];
    }

    protected function syncOnuServices(Onu $onu, array $config): void
    {
        try {
            if ($onu->services()->count() > 0) {
                return;
            }

            if (isset($config['services']) && is_array($config['services'])) {
                foreach ($config['services'] as $serviceId => $serviceConfig) {
                    OnuService::create([
                        'onu_id' => $onu->id,
                        'service_id' => $serviceId,
                        'wan_mode' => $serviceConfig['wan_mode'] ?? 'pppoe',
                        'vlan_id' => $serviceConfig['vlan_id'] ?? null,
                        'pppoe_username' => $serviceConfig['pppoe_username'] ?? null,
                        'pppoe_password' => $serviceConfig['pppoe_password'] ?? null,
                        'static_ip' => $serviceConfig['static_ip'] ?? null,
                        'static_gateway' => $serviceConfig['static_gateway'] ?? null,
                        'static_subnet' => $serviceConfig['static_subnet'] ?? null,
                        'download_speed' => $serviceConfig['download_speed'] ?? null,
                        'upload_speed' => $serviceConfig['upload_speed'] ?? null,
                        'wifi_config' => $config['wifi'] ?? $serviceConfig['wifi'] ?? null,
                        'lan_port_config' => $config['lan_ports'] ?? $serviceConfig['lan_ports'] ?? null,
                        'is_active' => $serviceConfig['is_active'] ?? true,
                    ]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Failed to sync ONU services', ['onu_id' => $onu->id, 'error' => $e->getMessage()]);
        }
    }

    public function getSyncProgress(int $syncLogId): ?OltSyncLog
    {
        return OltSyncLog::find($syncLogId);
    }
}

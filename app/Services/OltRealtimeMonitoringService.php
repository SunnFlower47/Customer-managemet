<?php

namespace App\Services;

use App\Contracts\OltDriverInterface;
use App\DataTransferObjects\Olt\OnuData;
use App\Models\Olt;
use App\Models\Onu;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class OltRealtimeMonitoringService
{
    protected int $pollingInterval;

    public function __construct(
        protected OltEventService $oltEventService,
        protected OnuEventService $onuEventService
    ) {
        $this->pollingInterval = (int) config('olt.monitoring.polling_interval', config('olt.realtime_polling_interval', 30));
    }

    public function monitorAllOlts(): void
    {
        foreach (Olt::active()->get() as $olt) {
            try {
                $this->monitorOlt($olt);
            } catch (Throwable $e) {
                Log::error("Realtime monitoring error for OLT {$olt->kode_olt}: " . $e->getMessage());
            }
        }
    }

    public function monitorOlt(Olt $olt): void
    {
        $lock = Cache::lock("olt:realtime:{$olt->id}", max(10, (int) config('olt.monitoring.sync_lock_ttl', 120)));
        if (!$lock->get()) {
            Log::info("Skip realtime monitoring for OLT {$olt->kode_olt}: lock busy.");
            return;
        }

        try {
            $driver = OltDriverFactory::create($olt);
            $capabilities = $driver->getCapabilities();

            if ($capabilities->supports('hardware_monitoring')) {
                $this->monitorHardware($olt, $driver);
            }

            if ($capabilities->supports('onu_list') || $capabilities->supports('onu_details')) {
                $this->monitorOnusBatch($olt, $driver);
            }

            $olt->update(['last_checked_at' => now()]);
            $this->oltEventService->recordConnectionStatus($olt, true);
        } catch (Throwable $e) {
            Log::error("Realtime monitoring error for OLT {$olt->kode_olt}: " . $e->getMessage());
            $this->oltEventService->recordConnectionStatus($olt, false, $e->getMessage());
        } finally {
            $lock->release();
        }
    }

    protected function monitorHardware(Olt $olt, OltDriverInterface $driver): void
    {
        try {
            $tempResult = $driver->getOltTemperature();
            if ($tempResult->success && is_numeric($tempResult->data) && (float) $tempResult->data > 0) {
                $temp = (float) $tempResult->data;
                $olt->update(['temperature' => $temp, 'last_temperature_check' => now()]);
                $this->oltEventService->logTemperatureEvent($olt, $temp);
            }

            $fanResult = $driver->getFanSpeed();
            if ($fanResult->success && !empty($fanResult->data) && is_array($fanResult->data)) {
                $fanSpeed = $fanResult->data;
                $olt->update(['fan_speed' => $fanSpeed, 'last_fan_check' => now()]);
                foreach ($fanSpeed as $speed) {
                    if ($speed < 1000) {
                        $this->oltEventService->logFanEvent($olt, $fanSpeed, 'fan_failure');
                    } elseif ($speed < 2000) {
                        $this->oltEventService->logFanEvent($olt, $fanSpeed, 'fan_slow');
                    }
                }
            }

            $powerResult = $driver->getPowerSupplyStatus();
            if ($powerResult->success && is_array($powerResult->data) && !empty($powerResult->data)) {
                $powerStatus = $powerResult->data;
                $statusVal = (string) ($powerStatus['status'] ?? 'unknown');
                $olt->update(['power_supply_status' => $statusVal, 'last_power_check' => now()]);

                if ($statusVal !== 'normal' && $statusVal !== 'unknown') {
                    $this->oltEventService->logPowerSupplyEvent(
                        $olt,
                        $statusVal,
                        $statusVal === 'critical' ? 'power_supply_failure' : 'power_supply_warning'
                    );
                }
            }
        } catch (Throwable $e) {
            Log::error("Hardware monitoring error for OLT {$olt->kode_olt}: " . $e->getMessage());
        }
    }

    /**
     * Batch poll all ONUs on the OLT in a single pass rather than polling per ONU.
     * Supports separate RX poll interval and preserves previous rx_power when RX walk fails.
     */
    protected function monitorOnusBatch(Olt $olt, OltDriverInterface $driver): void
    {
        $rxInterval = max(0, (int) config('olt.monitoring.rx_polling_interval', 300));
        $rxCacheKey = "olt_last_rx_poll_{$olt->id}";
        $lastRxTs = Cache::get($rxCacheKey);
        $shouldPollRx = $rxInterval === 0 || $lastRxTs === null || (now()->timestamp - (int) $lastRxTs) >= $rxInterval;

        if ($driver instanceof \App\Drivers\ProfileDrivenSnmpDriver) {
            $batchResult = $driver->pollAllOnus($shouldPollRx);
        } else {
            $batchResult = $driver->pollAllOnus();
        }

        if (!$batchResult->success || !is_array($batchResult->data)) {
            return;
        }

        $rxPollFailed = (bool) ($batchResult->meta['rx_poll_failed'] ?? false);
        if ($shouldPollRx && !$rxPollFailed) {
            Cache::put($rxCacheKey, now()->timestamp, max(3600, $rxInterval * 2));
        }

        $polledBySerial = [];
        foreach ($batchResult->data as $item) {
            $arr = $item instanceof OnuData ? $item->toArray() : (array) $item;
            if (!empty($arr['serial_number'])) {
                $polledBySerial[strtoupper((string) $arr['serial_number'])] = $arr;
            }
        }

        $onus = Onu::where('olt_id', $olt->id)->get();
        foreach ($onus as $onu) {
            $details = $polledBySerial[strtoupper((string) $onu->serial_number)] ?? null;
            if ($details === null) {
                continue;
            }

            $oldStatus = (string) ($onu->status ?? 'unknown');
            $oldRxPower = $onu->rx_power;
            $newStatus = (string) ($details['status'] ?? $oldStatus);

            // Preserve existing rx_power when RX was not polled this cycle or RX walk failed
            $newRxPower = (!$shouldPollRx || $rxPollFailed)
                ? $onu->rx_power
                : ($details['rx_power'] ?? $onu->rx_power);

            $onu->fill([
                'status' => $newStatus,
                'rx_power' => $newRxPower,
                'tx_power' => $details['tx_power'] ?? $onu->tx_power,
                'last_online_at' => $newStatus === 'online' ? now() : $onu->last_online_at,
                'last_synced_at' => now(),
            ]);

            $this->onuEventService->recordPollStatus($onu, $oldStatus, $newStatus);

            if ($oldRxPower !== null && $onu->rx_power !== null && abs((float) $oldRxPower - (float) $onu->rx_power) >= 1.0) {
                $this->onuEventService->logRxPowerChange($onu, (float) $oldRxPower, (float) $onu->rx_power);
            }

            $onu->save();
        }
    }

    public function getPollingInterval(): int
    {
        return $this->pollingInterval;
    }

    public function setPollingInterval(int $seconds): void
    {
        $this->pollingInterval = $seconds;
    }
}

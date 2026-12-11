<?php

namespace App\Services;

use App\Events\OnuAlertTriggered;
use App\Models\Onu;
use App\Models\OnuEvent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class OnuEventService
{
    /**
     * Log ONU event
     */
    public function logEvent(
        Onu $onu,
        string $eventType,
        string $severity = 'info',
        ?string $oldValue = null,
        ?string $newValue = null,
        ?array $eventData = null,
        ?string $message = null,
        ?int $userId = null
    ): OnuEvent {
        // Update ONU last event
        $onu->update([
            'last_event_at' => now(),
            'last_event_type' => $eventType,
        ]);

        return OnuEvent::create([
            'onu_id' => $onu->id,
            'event_type' => $eventType,
            'severity' => $severity,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'event_data' => $eventData,
            'message' => $message ?? $this->getDefaultMessage($eventType, $oldValue, $newValue),
            'user_id' => $userId ?? Auth::id(),
        ]);
    }

    /**
     * Log LOS event
     */
    public function logLos(Onu $onu, bool $dispatchAlert = true): OnuEvent
    {
        $event = $this->logEvent(
            $onu,
            'los',
            'critical',
            $onu->status,
            'los',
            null,
            "Loss of Signal detected untuk ONU {$onu->serial_number}"
        );

        if ($dispatchAlert) {
            OnuAlertTriggered::dispatch($onu, 'los', $onu->status, 'los');
        }

        return $event;
    }

    /**
     * Log Dying Gasp event
     */
    public function logDyingGasp(Onu $onu, bool $dispatchAlert = true): OnuEvent
    {
        $event = $this->logEvent(
            $onu,
            'dying_gasp',
            'critical',
            $onu->status,
            'dying_gasp',
            null,
            "Dying Gasp detected untuk ONU {$onu->serial_number}"
        );

        if ($dispatchAlert) {
            OnuAlertTriggered::dispatch($onu, 'dying_gasp', $onu->status, 'dying_gasp');
        }

        return $event;
    }

    /**
     * Log status change
     */
    public function logStatusChange(Onu $onu, string $oldStatus, string $newStatus): OnuEvent
    {
        $severity = in_array($newStatus, ['los', 'dying_gasp']) ? 'critical' : 'info';

        $event = $this->logEvent(
            $onu,
            'status_change',
            $severity,
            $oldStatus,
            $newStatus,
            null,
            "Status ONU berubah dari {$oldStatus} ke {$newStatus}"
        );

        if (in_array($newStatus, ['offline', 'los', 'dying_gasp'], true)) {
            OnuAlertTriggered::dispatch($onu, $newStatus, $oldStatus, $newStatus);
        } elseif ($newStatus === 'online' && in_array($oldStatus, ['offline', 'los', 'dying_gasp'], true)) {
            OnuAlertTriggered::dispatch($onu, 'recovered', $oldStatus, $newStatus);
        }

        return $event;
    }

    /**
     * Log RX power change
     */
    public function logRxPowerChange(Onu $onu, ?float $oldPower, ?float $newPower): OnuEvent
    {
        $severity = 'info';
        if ($newPower !== null) {
            if ($newPower < -27) {
                $severity = 'critical';
            } elseif ($newPower < -25) {
                $severity = 'warning';
            }
        }

        return $this->logEvent(
            $onu,
            'rx_power_change',
            $severity,
            $oldPower !== null ? (string) $oldPower : null,
            $newPower !== null ? (string) $newPower : null,
            ['old_rx_power' => $oldPower, 'new_rx_power' => $newPower],
            "RX Power berubah dari " . ($oldPower ?? 'N/A') . " dBm ke " . ($newPower ?? 'N/A') . " dBm"
        );
    }

    /**
     * Log user action (reboot, reset, disable, etc)
     */
    public function logUserAction(Onu $onu, string $action, ?string $message = null): OnuEvent
    {
        $eventType = match($action) {
            'reboot' => 'reboot',
            'reset' => 'reset',
            'disable' => 'disabled',
            'enable' => 'enabled',
            default => 'config_changed',
        };

        return $this->logEvent(
            $onu,
            $eventType,
            'info',
            null,
            null,
            ['action' => $action],
            $message ?? "User melakukan {$action} pada ONU {$onu->serial_number}",
            Auth::id()
        );
    }

    /**
     * Resolve event
     */
    public function resolveEvent(OnuEvent $event): bool
    {
        return $event->update(['resolved_at' => now()]);
    }

    /**
     * Evaluate ONU status change through anti-flap streak threshold before recording critical down events.
     */
    public function recordPollStatus(Onu $onu, string $oldStatus, string $newStatus, ?int $requiredPolls = null): ?OnuEvent
    {
        $threshold = max(1, $requiredPolls ?? (int) config('olt.monitoring.anti_flap_polls', 2));
        $downStatuses = ['offline', 'los', 'dying_gasp'];

        if (in_array($newStatus, $downStatuses, true)) {
            $streakKey = "onu_flap:{$onu->id}:{$newStatus}";
            $emittedKey = "onu_flap:{$onu->id}:emitted";
            $streak = (int) Cache::get($streakKey, 0) + 1;
            Cache::put($streakKey, $streak, now()->addMinutes(30));

            if ($streak < $threshold) {
                return null;
            }

            if (Cache::get($emittedKey) === $newStatus) {
                return null;
            }

            Cache::put($emittedKey, $newStatus, now()->addMinutes(60));
            $event = $this->logStatusChange($onu, $oldStatus, $newStatus);

            if ($newStatus === 'los') {
                $this->logLos($onu, false);
            } elseif ($newStatus === 'dying_gasp') {
                $this->logDyingGasp($onu, false);
            }

            return $event;
        }

        if ($newStatus === 'online') {
            foreach ($downStatuses as $s) {
                Cache::forget("onu_flap:{$onu->id}:{$s}");
            }
            $wasEmitted = Cache::pull("onu_flap:{$onu->id}:emitted");

            OnuEvent::where('onu_id', $onu->id)
                ->whereNull('resolved_at')
                ->whereIn('event_type', ['los', 'dying_gasp', 'status_change'])
                ->update(['resolved_at' => now()]);

            if ($wasEmitted !== null || in_array($oldStatus, $downStatuses, true)) {
                $recovery = $this->logStatusChange($onu, $oldStatus, 'online');
                $this->resolveEvent($recovery);

                return $recovery;
            }
        }

        return null;
    }

    /**
     * Get default message for event type
     */
    protected function getDefaultMessage(string $eventType, ?string $oldValue = null, ?string $newValue = null): string
    {
        $messages = [
            'los' => 'Loss of Signal detected',
            'dying_gasp' => 'Dying Gasp detected',
            'status_change' => "Status berubah dari {$oldValue} ke {$newValue}",
            'rx_power_change' => "RX Power berubah dari {$oldValue} dBm ke {$newValue} dBm",
            'tx_power_change' => "TX Power berubah dari {$oldValue} dBm ke {$newValue} dBm",
            'online' => 'ONU online',
            'offline' => 'ONU offline',
            'reboot' => 'ONU di-reboot',
            'reset' => 'ONU di-reset',
            'disabled' => 'ONU di-disable',
            'enabled' => 'ONU di-enable',
            'config_changed' => 'Konfigurasi ONU berubah',
            'vlan_changed' => 'VLAN ONU berubah',
            'serial_changed' => 'Serial Number ONU berubah',
        ];

        return $messages[$eventType] ?? "Event: {$eventType}";
    }
}


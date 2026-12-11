<?php

namespace App\Listeners\Telegram;

use App\Events\OnuAlertTriggered;
use App\Jobs\SendTelegramAlertJob;
use App\Services\AlertStateService;
use App\Services\TelegramSettingService;
use App\Support\TelegramAlertFormatter;

class SendOnuTelegramAlertListener
{
    public function __construct(
        protected AlertStateService $alertStates,
        protected TelegramSettingService $settings
    ) {
    }

    public function handle(OnuAlertTriggered $event): void
    {
        if (!$this->settings->isCategoryEnabled('notify_onu_alerts')) {
            return;
        }
        $onu = $event->onu->loadMissing(['olt', 'odp', 'pelanggan']);

        if ($event->eventType === 'recovered') {
            $result = $this->alertStates->processOnuRecovery($onu);
            $this->dispatchRecovery($result['action'], $onu);
            return;
        }

        $result = $this->alertStates->processOnuDown($onu, $event->eventType);

        if ($result['action'] === 'send_mass_outage') {
            $items = collect($result['affected_items'] ?? []);
            $names = $items->pluck('pelanggan_nama')->filter()->values();
            $location = $this->formatLocation($onu, includePon: true);
            $detailUrl = $onu->olt_id ? url("/olts/{$onu->olt_id}") : url('/onus');

            $message = TelegramAlertFormatter::format(
                title: "🚨 GANGGUAN MASSAL ONU ({$items->count()} ONU)",
                location: $location,
                affectedCustomers: $names,
                totalAffected: $items->count(),
                detailUrl: $detailUrl,
                notes: "Terdeteksi {$items->count()} ONU mengalami gangguan dalam window monitoring."
            );

            SendTelegramAlertJob::dispatch($message, 'view-onu');
            return;
        }

        if ($result['action'] === 'send_single_onu') {
            $label = match ($event->eventType) {
                'los' => 'LOS (Loss of Signal)',
                'dying_gasp' => 'Dying Gasp',
                default => 'Offline',
            };

            $customerName = $onu->pelanggan?->nama ?? ($onu->nama ?: $onu->serial_number);
            $message = TelegramAlertFormatter::format(
                title: "⚠️ ONU {$label}",
                location: $this->formatLocation($onu, includePon: true),
                affectedCustomers: [$customerName],
                totalAffected: 1,
                detailUrl: url("/onus/{$onu->id}"),
                notes: "SN: {$onu->serial_number}" . ($onu->pelanggan?->pppoe ? " | PPPoE: {$onu->pelanggan->pppoe}" : '')
            );

            SendTelegramAlertJob::dispatch($message, 'view-onu');
        }
    }

    protected function dispatchRecovery(string $action, $onu): void
    {
        if ($action === 'send_mass_recovery') {
            $message = TelegramAlertFormatter::format(
                title: '✅ PEMULIHAN GANGGUAN MASSAL ONU',
                location: $this->formatLocation($onu, includePon: true),
                affectedCustomers: [$onu->pelanggan?->nama ?? $onu->serial_number],
                totalAffected: 1,
                detailUrl: $onu->olt_id ? url("/olts/{$onu->olt_id}") : url('/onus'),
                notes: 'Seluruh ONU pada PON/OLT ini telah kembali online.'
            );

            SendTelegramAlertJob::dispatch($message, 'view-onu');
            return;
        }

        if ($action === 'send_single_recovery') {
            $customerName = $onu->pelanggan?->nama ?? ($onu->nama ?: $onu->serial_number);
            $message = TelegramAlertFormatter::format(
                title: '✅ ONU KEMBALI ONLINE',
                location: $this->formatLocation($onu, includePon: true),
                affectedCustomers: [$customerName],
                totalAffected: 1,
                detailUrl: url("/onus/{$onu->id}"),
                notes: "SN: {$onu->serial_number}"
            );

            SendTelegramAlertJob::dispatch($message, 'view-onu');
        }
    }

    protected function formatLocation($onu, bool $includePon = true): string
    {
        $parts = [];
        if ($onu->olt) {
            $parts[] = "OLT {$onu->olt->nama} ({$onu->olt->kode_olt})";
        }
        if ($includePon && $onu->card !== null && $onu->port !== null) {
            $parts[] = "PON {$onu->card}/{$onu->port}";
        }
        if ($onu->odp) {
            $parts[] = "ODP {$onu->odp->nama}";
        }

        return !empty($parts) ? implode(' | ', $parts) : 'Lokasi belum terpetakan';
    }
}

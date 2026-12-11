<?php

namespace App\Listeners\Telegram;

use App\Events\AutoIsolirLimitExceeded;
use App\Events\IsolirFailed;
use App\Events\PelangganIsolated;
use App\Jobs\SendTelegramAlertJob;
use App\Services\AlertStateService;
use App\Services\TelegramSettingService;
use App\Support\TelegramAlertFormatter;

class SendIsolirTelegramListener
{
    public function __construct(
        protected AlertStateService $alertStates,
        protected TelegramSettingService $settings
    ) {
    }

    public function handleIsolated(PelangganIsolated $event): void
    {
        if (!$this->settings->isCategoryEnabled('notify_isolir_events')) {
            return;
        }
        $pelanggan = $event->pelanggan->loadMissing(['mikrotik', 'odp']);
        $location = $this->resolveLocation($pelanggan);

        $message = TelegramAlertFormatter::format(
            title: '🔒 ISOLIR PELANGGAN BERHASIL',
            location: $location,
            affectedCustomers: [$pelanggan->nama],
            totalAffected: 1,
            detailUrl: url("/pelanggans/{$pelanggan->id}"),
            notes: "PPPoE: {$pelanggan->pppoe} | Alasan: {$event->reason}"
        );

        SendTelegramAlertJob::dispatch($message, 'view-pelanggan');
    }

    public function handleIsolirFailed(IsolirFailed $event): void
    {
        if (!$this->settings->isCategoryEnabled('notify_isolir_events')) {
            return;
        }
        $pelanggan = $event->pelanggan->loadMissing(['mikrotik', 'odp']);

        if (!$this->alertStates->shouldSendWithCooldown("isolir_failed:{$pelanggan->id}:{$event->action}", 120)) {
            return;
        }

        $message = TelegramAlertFormatter::format(
            title: '❌ ISOLIR / UNISOLIR GAGAL',
            location: $this->resolveLocation($pelanggan),
            affectedCustomers: [$pelanggan->nama],
            totalAffected: 1,
            detailUrl: url("/pelanggans/{$pelanggan->id}"),
            notes: "Aksi: {$event->action} | PPPoE: {$pelanggan->pppoe} | Error: {$event->errorMessage}"
        );

        SendTelegramAlertJob::dispatch($message, 'isolir-pelanggan');
    }

    public function handleLimitExceeded(AutoIsolirLimitExceeded $event): void
    {
        if (!$this->settings->isCategoryEnabled('notify_isolir_events')) {
            return;
        }
        if (!$this->alertStates->shouldSendWithCooldown('auto_isolir:limit_exceeded:' . today()->toDateString(), 1800)) {
            return;
        }

        $candidateNames = !empty($event->candidateIds)
            ? \App\Models\Pelanggan::whereIn('id', $event->candidateIds)->orderBy('nama')->pluck('nama')
            : [];

        $message = TelegramAlertFormatter::format(
            title: '🚨 BATAS AUTO-ISOLIR TERCAPAI',
            location: 'Billing Auto-Isolir Scheduler',
            affectedCustomers: $candidateNames,
            totalAffected: $event->candidateCount,
            detailUrl: url('/pelanggans'),
            notes: "Kandidat overdue ({$event->candidateCount}) melebihi ISOLIR_MAX_PER_RUN ({$event->maxPerRun}). Eksekusi dihentikan otomatis untuk mencegah isolir massal yang tidak disengaja."
        );

        SendTelegramAlertJob::dispatch($message, 'isolir-pelanggan');
    }

    protected function resolveLocation($pelanggan): string
    {
        $parts = [];
        if ($pelanggan->mikrotik) {
            $parts[] = "Router {$pelanggan->mikrotik->nama}";
        }
        if ($pelanggan->odp) {
            $parts[] = "ODP {$pelanggan->odp->nama}";
        }

        return !empty($parts) ? implode(' | ', $parts) : 'MikroTik / Pelanggan';
    }
}

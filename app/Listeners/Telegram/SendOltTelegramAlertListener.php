<?php

namespace App\Listeners\Telegram;

use App\Events\OltRecovered;
use App\Events\OltUnreachable;
use App\Jobs\SendTelegramAlertJob;
use App\Models\Onu;
use App\Services\AlertStateService;
use App\Services\TelegramSettingService;
use App\Support\TelegramAlertFormatter;

class SendOltTelegramAlertListener
{
    public function __construct(
        protected AlertStateService $alertStates,
        protected TelegramSettingService $settings
    ) {
    }

    public function handleUnreachable(OltUnreachable $event): void
    {
        if (!$this->settings->isCategoryEnabled('notify_olt_alerts')) {
            return;
        }

        $olt = $event->olt;
        $eval = $this->alertStates->evaluateFailure(
            "olt:{$olt->id}:unreachable",
            max(1, (int) $this->settings->get('alert_anti_flap_polls', 1)),
            max(0, (int) $this->settings->get('alert_anti_flap_minutes', 0)),
            max(0, (int) $this->settings->get('alert_cooldown_seconds', 300)),
            ['reason' => $event->reason]
        );

        if (!$eval['should_send']) {
            return;
        }

        $customers = Onu::where('olt_id', $olt->id)
            ->with('pelanggan:id,nama')
            ->get()
            ->pluck('pelanggan.nama')
            ->filter()
            ->unique()
            ->values();

        $message = TelegramAlertFormatter::format(
            title: '🚨 OLT TIDAK TERJANGKAU (UNREACHABLE)',
            location: "OLT {$olt->nama} ({$olt->kode_olt} - {$olt->ip_address})",
            affectedCustomers: $customers,
            totalAffected: $customers->count(),
            detailUrl: url("/olts/{$olt->id}"),
            notes: $event->reason !== '' ? $event->reason : 'Koneksi ke OLT gagal.'
        );

        SendTelegramAlertJob::dispatch($message, 'view-olt');
    }

    public function handleRecovered(OltRecovered $event): void
    {
        $olt = $event->olt;
        $eval = $this->alertStates->evaluateRecovery("olt:{$olt->id}:unreachable");

        if (!$eval['should_send_recovery'] || !$this->settings->isCategoryEnabled('notify_olt_alerts')) {
            return;
        }

        $customers = Onu::where('olt_id', $olt->id)
            ->with('pelanggan:id,nama')
            ->get()
            ->pluck('pelanggan.nama')
            ->filter()
            ->unique()
            ->values();

        $message = TelegramAlertFormatter::format(
            title: '✅ KONEKSI OLT PULIH',
            location: "OLT {$olt->nama} ({$olt->kode_olt} - {$olt->ip_address})",
            affectedCustomers: $customers,
            totalAffected: $customers->count(),
            detailUrl: url("/olts/{$olt->id}"),
            notes: 'OLT kembali online dan dapat dijangkau.'
        );

        SendTelegramAlertJob::dispatch($message, 'view-olt');
    }
}

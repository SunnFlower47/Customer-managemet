<?php

namespace App\Listeners\Telegram;

use App\Events\PaymentProofSubmitted;
use App\Jobs\SendTelegramAlertJob;
use App\Services\AlertStateService;
use App\Services\TelegramSettingService;
use App\Support\TelegramAlertFormatter;

class SendPaymentProofTelegramListener
{
    public function __construct(
        protected AlertStateService $alertStates,
        protected TelegramSettingService $settings
    ) {
    }

    public function handle(PaymentProofSubmitted $event): void
    {
        if (!$this->settings->isCategoryEnabled('notify_payment_proof')) {
            return;
        }

        $proof = $event->paymentProof->loadMissing(['pelanggan.odp', 'pembayaran']);

        $cooldown = max(0, (int) $this->settings->get('alert_cooldown_seconds', 300));
        if (!$this->alertStates->shouldSendWithCooldown("payment_proof:{$proof->id}", $cooldown)) {
            return;
        }

        $pelanggan = $proof->pelanggan;
        $pembayaran = $proof->pembayaran;

        $locationParts = [];
        if ($pelanggan?->odp) {
            $locationParts[] = "ODP {$pelanggan->odp->nama}";
        }
        $location = !empty($locationParts) ? implode(' | ', $locationParts) : 'Portal Pelanggan';

        $amount = $pembayaran ? number_format((float) $pembayaran->jumlah, 0, ',', '.') : '0';
        $kode = $pembayaran?->kode_pembayaran ?? '-';

        $message = TelegramAlertFormatter::format(
            title: '💳 BUKTI PEMBAYARAN MASUK',
            location: $location,
            affectedCustomers: [$pelanggan?->nama ?? 'Pelanggan'],
            totalAffected: 1,
            detailUrl: url("/admin/payment-proofs/{$proof->id}"),
            notes: "Invoice: {$kode} | Nominal: Rp {$amount}"
        );

        SendTelegramAlertJob::dispatch($message, 'view-payment-proof');
    }
}

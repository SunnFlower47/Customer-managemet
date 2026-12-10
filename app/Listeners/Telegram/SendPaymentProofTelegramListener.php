<?php

namespace App\Listeners\Telegram;

use App\Events\PaymentProofSubmitted;
use App\Jobs\SendTelegramAlertJob;
use App\Services\AlertStateService;
use App\Support\TelegramAlertFormatter;

class SendPaymentProofTelegramListener
{
    public function __construct(protected AlertStateService $alertStates)
    {
    }

    public function handle(PaymentProofSubmitted $event): void
    {
        $proof = $event->paymentProof->loadMissing(['pelanggan.odp', 'pembayaran']);

        if (!$this->alertStates->shouldSendWithCooldown("payment_proof:{$proof->id}", 300)) {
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

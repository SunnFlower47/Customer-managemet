<?php

namespace App\Listeners;

use App\Events\PembayaranLunas;
use App\Models\Pembayaran;
use App\Services\IsolirService;
use App\Support\BillingDueDateHelper;

class UnisolatePelangganOnPembayaranLunas
{
    public function __construct(protected IsolirService $isolirService)
    {
    }

    public function handle(PembayaranLunas $event): void
    {
        $pembayaran = $event->pembayaran;
        $pelanggan = $pembayaran->pelanggan?->fresh();

        if (!$pelanggan || $pelanggan->status !== 'isolir') {
            return;
        }

        $graceDays = (int) config('mikrotik.isolir.grace_days', 3);

        $otherUnpaidBills = Pembayaran::where('pelanggan_id', $pelanggan->id)
            ->where('id', '!=', $pembayaran->id)
            ->where('status', 'belum_bayar')
            ->get();

        foreach ($otherUnpaidBills as $otherBill) {
            if (BillingDueDateHelper::isPastDueWithGrace($otherBill, $pelanggan, $graceDays)) {
                // Still has another overdue unpaid bill -> keep isolated
                return;
            }
        }

        $this->isolirService->unisolate(
            $pelanggan,
            "Pembayaran {$pembayaran->kode_pembayaran} terverifikasi lunas",
            $event->actor
        );
    }
}

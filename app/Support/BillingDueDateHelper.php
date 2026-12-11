<?php

namespace App\Support;

use App\Models\Pelanggan;
use App\Models\Pembayaran;
use Carbon\Carbon;

class BillingDueDateHelper
{
    public static function dueDateForBill(Pembayaran $bill, Pelanggan $pelanggan): Carbon
    {
        $monthStart = Carbon::create((int) $bill->tahun_tagihan, (int) $bill->bulan_tagihan, 1)->startOfDay();
        $dueDay = max(1, (int) ($pelanggan->tanggal_pembayaran ?? 1));
        $clampedDay = min($dueDay, $monthStart->daysInMonth);

        return $monthStart->copy()->day($clampedDay)->startOfDay();
    }

    public static function isPastDueWithGrace(Pembayaran $bill, Pelanggan $pelanggan, int $graceDays, ?Carbon $asOf = null): bool
    {
        $now = ($asOf ? $asOf->copy() : now())->startOfDay();
        $cutoff = self::dueDateForBill($bill, $pelanggan)->addDays(max(0, $graceDays));

        return $now->gt($cutoff);
    }
}

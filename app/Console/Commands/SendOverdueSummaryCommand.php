<?php

namespace App\Console\Commands;

use App\Jobs\SendTelegramAlertJob;
use App\Models\Pembayaran;
use App\Services\AlertStateService;
use App\Services\TelegramSettingService;
use App\Support\BillingDueDateHelper;
use App\Support\TelegramAlertFormatter;
use Illuminate\Console\Command;

class SendOverdueSummaryCommand extends Command
{
    protected $signature = 'billing:send-overdue-summary';

    protected $description = 'Send daily Telegram summary of overdue unpaid customer bills (non-spam summary)';

    public function handle(AlertStateService $alertStates, TelegramSettingService $settings): int
    {
        if (!$settings->isCategoryEnabled('notify_overdue_summary')) {
            return self::SUCCESS;
        }
        $key = 'billing:overdue_summary:' . today()->toDateString();
        if (!$alertStates->shouldSendWithCooldown($key, 3600 * 12)) {
            $this->info('Overdue summary already sent today.');
            return self::SUCCESS;
        }

        $today = now();
        $overdueBills = Pembayaran::with(['pelanggan:id,nama,tanggal_pembayaran,status'])
            ->where('status', 'belum_bayar')
            ->get()
            ->filter(function (Pembayaran $bill) use ($today) {
                if (!$bill->pelanggan) {
                    return false;
                }

                return BillingDueDateHelper::dueDateForBill($bill, $bill->pelanggan)->lt($today->copy()->startOfDay());
            })
            ->values();

        if ($overdueBills->isEmpty()) {
            $this->info('No overdue bills today.');
            return self::SUCCESS;
        }

        $totalBills = $overdueBills->count();
        $totalNominal = number_format((float) $overdueBills->sum('jumlah'), 0, ',', '.');
        $customerNames = $overdueBills
            ->pluck('pelanggan.nama')
            ->filter()
            ->unique()
            ->values();

        $message = TelegramAlertFormatter::format(
            title: '📊 RINGKASAN HARIAN TAGIHAN OVERDUE',
            location: 'Billing & Penagihan',
            affectedCustomers: $customerNames,
            totalAffected: $customerNames->count(),
            detailUrl: url('/pembayarans?status=belum_bayar'),
            notes: "Total {$totalBills} tagihan jatuh tempo (belum_bayar) | Total Nominal: Rp {$totalNominal}"
        );

        SendTelegramAlertJob::dispatch($message, 'view-pembayaran');

        $this->info("Dispatched daily overdue summary ({$totalBills} bills, {$customerNames->count()} customers).");

        return self::SUCCESS;
    }
}

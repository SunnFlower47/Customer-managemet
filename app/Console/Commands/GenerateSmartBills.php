<?php

namespace App\Console\Commands;

use App\Services\BillingGenerationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateSmartBills extends Command
{
    protected $signature = 'bills:generate-smart
        {--date= : Simulasi tanggal eksekusi (YYYY-MM-DD)}
        {--force : Jalankan meski auto-generate nonaktif atau sebelum tanggal terbit bulanan}';

    protected $description = 'Generate monthly bills according to Billing Settings (monthly_first or per_payment_date)';

    public function handle(BillingGenerationService $generator): int
    {
        $asOf = $this->option('date')
            ? Carbon::parse((string) $this->option('date'))->startOfDay()
            : Carbon::now()->startOfDay();

        $force = (bool) $this->option('force');

        $this->info("Running scheduled bill generation for {$asOf->format('d/m/Y')}...");

        $summary = $generator->generateForSchedule($asOf, $force);

        if ($summary['skipped_reason'] === 'auto_generate_disabled') {
            $this->info('Auto-generate tagihan sedang nonaktif di Pengaturan Tagihan. Dilewati.');
            return self::SUCCESS;
        }

        if ($summary['skipped_reason'] === 'before_monthly_generate_day') {
            $this->info('Belum memasuki tanggal terbit tagihan bulanan sesuai Pengaturan Tagihan. Dilewati.');
            return self::SUCCESS;
        }

        $this->info("Mode: {$summary['mode']} | Periode: {$summary['month']}/{$summary['year']}");
        $this->info("- Total pelanggan aktif diperiksa : {$summary['total_active']}");
        $this->info("- Tagihan baru dibuat             : {$summary['generated']}");
        $this->info("- Sudah ada sebelumnya (skip)     : {$summary['skipped_existing']}");
        $this->info("- Pelanggan baru ditunda (skip)   : {$summary['skipped_new_customer']}");
        $this->info("- Belum jatuh tempo terbit (skip) : {$summary['skipped_not_due_yet']}");

        if ($summary['skipped_no_package'] > 0) {
            $this->warn("- Tanpa paket valid (skip)        : {$summary['skipped_no_package']}");
        }

        return self::SUCCESS;
    }
}

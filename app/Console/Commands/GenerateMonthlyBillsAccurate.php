<?php

namespace App\Console\Commands;

use App\Services\BillingGenerationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateMonthlyBillsAccurate extends Command
{
    protected $signature = 'bills:generate-monthly-accurate
        {month? : Bulan tagihan (1-12)}
        {year? : Tahun tagihan}
        {--ignore-new-customer-rule : Tetap tagih pelanggan baru di bulan pemasangan}';

    protected $description = 'Generate monthly bills idempotently for all eligible active customers';

    public function handle(BillingGenerationService $generator): int
    {
        $month = (int) ($this->argument('month') ?: Carbon::now()->month);
        $year = (int) ($this->argument('year') ?: Carbon::now()->year);

        if ($month < 1 || $month > 12) {
            $this->error('Invalid month. Please provide month between 1-12.');
            return self::FAILURE;
        }

        if ($year < 2020 || $year > 2100) {
            $this->error('Invalid year. Please provide year between 2020-2100.');
            return self::FAILURE;
        }

        $this->info("Generating bills for {$month}/{$year}...");

        $summary = $generator->generateForPeriod(
            month: $month,
            year: $year,
            ignoreDueDate: true,
            respectNewCustomerRule: !(bool) $this->option('ignore-new-customer-rule'),
        );

        $this->info("Summary ({$month}/{$year}):");
        $this->info("- Total active customers : {$summary['total_active']}");
        $this->info("- New bills generated    : {$summary['generated']}");
        $this->info("- Already exist (skip)   : {$summary['skipped_existing']}");
        $this->info("- New customer deferred  : {$summary['skipped_new_customer']}");

        if ($summary['skipped_no_package'] > 0) {
            $this->warn("- Missing package (skip) : {$summary['skipped_no_package']}");
        }

        return self::SUCCESS;
    }
}

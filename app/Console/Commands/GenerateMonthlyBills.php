<?php

namespace App\Console\Commands;

use App\Services\BillingGenerationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateMonthlyBills extends Command
{
    protected $signature = 'bills:generate-monthly';

    protected $description = 'Generate monthly bills for all eligible active customers (delegates to BillingGenerationService)';

    public function handle(BillingGenerationService $generator): int
    {
        $now = Carbon::now();
        $month = $now->month;
        $year = $now->year;

        $this->info("Generating bills for {$month}/{$year}...");

        $summary = $generator->generateForPeriod(
            month: $month,
            year: $year,
            ignoreDueDate: true,
            respectNewCustomerRule: true,
        );

        $this->info("Successfully generated {$summary['generated']} bills for {$month}/{$year} (skipped existing: {$summary['skipped_existing']}, deferred new: {$summary['skipped_new_customer']})");

        return self::SUCCESS;
    }
}

<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Unified bill generation controlled by Pengaturan Tagihan (Settings -> Tagihan)
// Runs daily at the configured generate_time (default 08:00 WIB):
// - mode "monthly_first": generates all eligible bills on/after monthly_generate_day (idempotent catch-up)
// - mode "per_payment_date": generates bills as each customer reaches their payment day (Feb/30-day safe)
$billingGenerateTime = '08:00';
$autoIsolirTime = '09:30';
try {
    $billingEffective = app(\App\Services\BillingSettingService::class)->getEffective();
    $billingGenerateTime = (string) ($billingEffective['generate_time'] ?? '08:00');
    $autoIsolirTime = (string) ($billingEffective['auto_isolir_time'] ?? '09:30');
} catch (\Throwable) {
    $billingGenerateTime = (string) config('billing.generate_time', '08:00');
    $autoIsolirTime = (string) config('mikrotik.isolir.auto_time', '09:30');
}

Schedule::command('bills:generate-smart')
    ->dailyAt($billingGenerateTime)
    ->withoutOverlapping()
    ->description("Generate monthly bills according to Billing Settings ({$billingGenerateTime} WIB)");

// OLT Monitoring - Monitor all OLT devices only when OLT_AUTO_SYNC_ENABLED=true
Schedule::command('olts:monitor')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('olt.auto_sync_enabled', false))
    ->description('Monitor all OLT devices status');

// OLT Sync - Sync database every 5 minutes (batch per OLT + withoutOverlapping)
Schedule::command('olts:sync')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('olt.auto_sync_enabled', false))
    ->description('Sync OLT database with devices');

// Check unregistered ONUs every 10 minutes
Schedule::command('olts:check-unregistered')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('olt.auto_sync_enabled', false))
    ->description('Check and auto-discover unregistered ONUs');

// MikroTik Sync - Sync PPPoE users every 10 minutes
Schedule::command('mikrotik:sync')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->description('Synchronize MikroTik PPPoE users with local database');

// Billing Auto-Isolir controlled by Pengaturan Tagihan (disabled & dry-run by default)
Schedule::command('billing:auto-isolir')
    ->dailyAt($autoIsolirTime)
    ->withoutOverlapping()
    ->description("Auto-isolir overdue customers according to Billing Settings ({$autoIsolirTime} WIB)");

// MikroTik router health check every minute
Schedule::command('mikrotik:health')
    ->everyMinute()
    ->withoutOverlapping()
    ->description('Check MikroTik router connectivity health and send DOWN/UP alerts');

// Daily summary of overdue bills (one summary alert, not per-customer spam)
Schedule::command('billing:send-overdue-summary')
    ->dailyAt('09:45')
    ->withoutOverlapping()
    ->description('Send daily Telegram summary of overdue unpaid bills');

// GenieACS periodic sync (runs only when enabled and auto_sync_enabled are true)
Schedule::command('genieacs:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when(function () {
        try {
            $svc = app(\App\Services\GenieAcs\GenieAcsSettingService::class);
            return $svc->isEnabled() && (bool) $svc->get('auto_sync_enabled', false);
        } catch (\Throwable) {
            return false;
        }
    })
    ->description('Sync ONT/ONU devices from GenieACS NBI API (Hybrid OLT + ACS)');

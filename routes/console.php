<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule smart bill generation daily at 9:00 AM
Schedule::command('bills:generate-smart')
    ->dailyAt('09:00')
    ->description('Generate bills based on customer payment dates and check payment status');

// Schedule accurate monthly bill generation on the 1st of every month at 8:00 AM
Schedule::command('bills:generate-monthly-accurate')
    ->monthlyOn(1, '08:00')
    ->description('Generate accurate monthly bills for all active customers');

// Keep the old monthly command as backup
Schedule::command('bills:generate-monthly')
    ->monthlyOn(1, '09:00')
    ->description('Generate monthly bills for all active customers (backup method)');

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

// Billing Auto-Isolir (disabled & dry-run by default via ISOLIR_AUTO_ENABLED=false / ISOLIR_DRY_RUN=true)
Schedule::command('billing:auto-isolir')
    ->dailyAt('09:30')
    ->withoutOverlapping()
    ->description('Auto-isolir overdue customers when ISOLIR_AUTO_ENABLED=true');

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

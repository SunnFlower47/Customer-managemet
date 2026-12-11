<?php

namespace App\Services;

use App\Models\BillingSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class BillingSettingService
{
    public const CACHE_KEY = 'billing_settings_singleton';

    public const MODE_MONTHLY_FIRST = 'monthly_first';
    public const MODE_PER_PAYMENT_DATE = 'per_payment_date';

    public function getCachedRecord(): ?BillingSetting
    {
        if (!Schema::hasTable('billing_settings')) {
            return null;
        }

        if (app()->runningUnitTests()) {
            return BillingSetting::first();
        }

        return Cache::remember(self::CACHE_KEY, 60, function () {
            return BillingSetting::first();
        });
    }

    /**
     * Get effective billing generation settings merging DB overrides over config defaults.
     */
    public function getEffective(): array
    {
        $record = $this->getCachedRecord();

        $mode = $record
            ? (string) $record->generation_mode
            : (string) config('billing.generation_mode', self::MODE_MONTHLY_FIRST);

        if (!in_array($mode, [self::MODE_MONTHLY_FIRST, self::MODE_PER_PAYMENT_DATE], true)) {
            $mode = self::MODE_MONTHLY_FIRST;
        }

        $monthlyDay = $record
            ? (int) $record->monthly_generate_day
            : (int) config('billing.monthly_generate_day', 1);
        $monthlyDay = max(1, min(28, $monthlyDay));

        $generateTime = $record && !empty($record->generate_time)
            ? (string) $record->generate_time
            : (string) config('billing.generate_time', '08:00');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $generateTime)) {
            $generateTime = '08:00';
        }

        $cutoffDay = $record
            ? ($record->new_customer_cutoff_day !== null ? (int) $record->new_customer_cutoff_day : null)
            : config('billing.new_customer_cutoff_day');

        if ($cutoffDay !== null) {
            $cutoffDay = max(1, min(31, (int) $cutoffDay));
        }

        return [
            'auto_generate_enabled' => $record
                ? (bool) $record->auto_generate_enabled
                : (bool) config('billing.auto_generate_enabled', true),
            'generation_mode' => $mode,
            'monthly_generate_day' => $monthlyDay,
            'generate_time' => $generateTime,
            'bill_new_customer_immediately' => $record
                ? (bool) $record->bill_new_customer_immediately
                : (bool) config('billing.bill_new_customer_immediately', false),
            'new_customer_cutoff_day' => $cutoffDay,
            'include_bayar_double' => $record
                ? (bool) $record->include_bayar_double
                : (bool) config('billing.include_bayar_double', true),
        ];
    }

    public function save(array $attributes): BillingSetting
    {
        $record = BillingSetting::first() ?? new BillingSetting();
        $record->fill($attributes);
        $record->save();

        Cache::forget(self::CACHE_KEY);

        return $record->fresh();
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}

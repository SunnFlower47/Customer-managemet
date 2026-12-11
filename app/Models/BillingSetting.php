<?php

namespace App\Models;

use App\Services\BillingSettingService;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class BillingSetting extends Model
{
    use Auditable;

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(BillingSettingService::CACHE_KEY));
        static::deleted(fn () => Cache::forget(BillingSettingService::CACHE_KEY));
    }

    protected $fillable = [
        'auto_generate_enabled',
        'generation_mode',
        'monthly_generate_day',
        'generate_time',
        'bill_new_customer_immediately',
        'new_customer_cutoff_day',
        'include_bayar_double',
    ];

    protected function casts(): array
    {
        return [
            'auto_generate_enabled' => 'boolean',
            'monthly_generate_day' => 'integer',
            'bill_new_customer_immediately' => 'boolean',
            'new_customer_cutoff_day' => 'integer',
            'include_bayar_double' => 'boolean',
        ];
    }
}

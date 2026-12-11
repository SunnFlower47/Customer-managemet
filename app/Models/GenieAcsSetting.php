<?php

namespace App\Models;

use App\Services\GenieAcs\GenieAcsSettingService;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class GenieAcsSetting extends Model
{
    use Auditable;

    protected $table = 'genieacs_settings';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(GenieAcsSettingService::CACHE_KEY));
        static::deleted(fn () => Cache::forget(GenieAcsSettingService::CACHE_KEY));
    }

    protected $fillable = [
        'is_enabled',
        'auto_sync_enabled',
        'sync_interval_minutes',
        'auto_link_by_pppoe',
        'use_connection_request',
        'online_threshold_minutes',
        'allow_pppoe_write',
        'default_wlan_24_index',
        'default_wlan_5_index',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'auto_sync_enabled' => 'boolean',
            'sync_interval_minutes' => 'integer',
            'auto_link_by_pppoe' => 'boolean',
            'use_connection_request' => 'boolean',
            'online_threshold_minutes' => 'integer',
            'allow_pppoe_write' => 'boolean',
            'default_wlan_24_index' => 'integer',
            'default_wlan_5_index' => 'integer',
        ];
    }
}

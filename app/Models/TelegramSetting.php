<?php

namespace App\Models;

use App\Services\TelegramSettingService;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class TelegramSetting extends Model
{
    use Auditable;

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(TelegramSettingService::CACHE_KEY));
        static::deleted(fn () => Cache::forget(TelegramSettingService::CACHE_KEY));
    }

    protected $fillable = [
        'is_enabled',
        'mode',
        'alert_cooldown_seconds',
        'alert_anti_flap_polls',
        'alert_anti_flap_minutes',
        'mikrotik_down_consecutive_failures',
        'mass_outage_threshold',
        'mass_outage_window_seconds',
        'action_rate_limit_per_hour',
        'confirmation_ttl_seconds',
        'link_token_ttl_minutes',
        'notify_onu_alerts',
        'notify_olt_alerts',
        'notify_mikrotik_health',
        'notify_payment_proof',
        'notify_overdue_summary',
        'notify_isolir_events',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'alert_cooldown_seconds' => 'integer',
            'alert_anti_flap_polls' => 'integer',
            'alert_anti_flap_minutes' => 'integer',
            'mikrotik_down_consecutive_failures' => 'integer',
            'mass_outage_threshold' => 'integer',
            'mass_outage_window_seconds' => 'integer',
            'action_rate_limit_per_hour' => 'integer',
            'confirmation_ttl_seconds' => 'integer',
            'link_token_ttl_minutes' => 'integer',
            'notify_onu_alerts' => 'boolean',
            'notify_olt_alerts' => 'boolean',
            'notify_mikrotik_health' => 'boolean',
            'notify_payment_proof' => 'boolean',
            'notify_overdue_summary' => 'boolean',
            'notify_isolir_events' => 'boolean',
        ];
    }
}

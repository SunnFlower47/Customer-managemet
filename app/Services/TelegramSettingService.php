<?php

namespace App\Services;

use App\Models\TelegramSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class TelegramSettingService
{
    public const CACHE_KEY = 'telegram_settings_singleton';

    public function getCachedRecord(): ?TelegramSetting
    {
        if (!Schema::hasTable('telegram_settings')) {
            return null;
        }

        if (app()->runningUnitTests()) {
            return TelegramSetting::first();
        }

        return Cache::remember(self::CACHE_KEY, 60, function () {
            return TelegramSetting::first();
        });
    }

    /**
     * Get effective operational settings merging UI DB overrides (when saved) over env/config defaults.
     */
    public function getEffective(): array
    {
        $record = $this->getCachedRecord();

        return [
            'is_enabled' => $record ? (bool) $record->is_enabled : true,
            'mode' => $record ? (string) $record->mode : (string) config('telegram.mode', 'webhook'),
            'alert_cooldown_seconds' => $record ? (int) $record->alert_cooldown_seconds : (int) config('telegram.alert.cooldown_seconds', 300),
            'alert_anti_flap_polls' => $record ? (int) $record->alert_anti_flap_polls : (int) config('telegram.alert.anti_flap_polls', 2),
            'alert_anti_flap_minutes' => $record ? (int) $record->alert_anti_flap_minutes : (int) config('telegram.alert.anti_flap_minutes', 0),
            'mikrotik_down_consecutive_failures' => $record ? (int) $record->mikrotik_down_consecutive_failures : (int) config('telegram.alert.mikrotik_down_consecutive_failures', 3),
            'mass_outage_threshold' => $record ? (int) $record->mass_outage_threshold : (int) config('telegram.alert.mass_outage_threshold', 3),
            'mass_outage_window_seconds' => $record ? (int) $record->mass_outage_window_seconds : (int) config('telegram.alert.mass_outage_window_seconds', 120),
            'action_rate_limit_per_hour' => $record ? (int) $record->action_rate_limit_per_hour : (int) config('telegram.action_rate_limit_per_hour', 20),
            'confirmation_ttl_seconds' => $record ? (int) $record->confirmation_ttl_seconds : (int) config('telegram.confirmation_ttl_seconds', 60),
            'link_token_ttl_minutes' => $record ? (int) $record->link_token_ttl_minutes : (int) config('telegram.link_token_ttl_minutes', 10),
            'notify_onu_alerts' => $record ? (bool) $record->notify_onu_alerts : true,
            'notify_olt_alerts' => $record ? (bool) $record->notify_olt_alerts : true,
            'notify_mikrotik_health' => $record ? (bool) $record->notify_mikrotik_health : true,
            'notify_payment_proof' => $record ? (bool) $record->notify_payment_proof : true,
            'notify_overdue_summary' => $record ? (bool) $record->notify_overdue_summary : true,
            'notify_isolir_events' => $record ? (bool) $record->notify_isolir_events : true,
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->getEffective()[$key] ?? $default;
    }

    public function isCategoryEnabled(string $toggleKey): bool
    {
        $effective = $this->getEffective();

        return (bool) ($effective['is_enabled'] ?? true) && (bool) ($effective[$toggleKey] ?? true);
    }

    public function save(array $attributes): TelegramSetting
    {
        $record = TelegramSetting::first() ?? new TelegramSetting();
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

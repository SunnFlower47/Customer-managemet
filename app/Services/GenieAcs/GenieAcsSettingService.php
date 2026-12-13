<?php

namespace App\Services\GenieAcs;

use App\Models\GenieAcsSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class GenieAcsSettingService
{
    public const CACHE_KEY = 'genieacs_settings_singleton';

    public function getCachedRecord(): ?GenieAcsSetting
    {
        if (!Schema::hasTable('genieacs_settings')) {
            return null;
        }

        if (app()->runningUnitTests()) {
            return GenieAcsSetting::first();
        }

        return Cache::remember(self::CACHE_KEY, 60, function () {
            return GenieAcsSetting::first();
        });
    }

    /**
     * Merge saved UI operational overrides over .env/config defaults.
     *
     * @return array<string, mixed>
     */
    public function getEffective(): array
    {
        $record = $this->getCachedRecord();

        return [
            'is_enabled' => $record ? (bool) $record->is_enabled : (bool) config('genieacs.enabled', false),
            'auto_sync_enabled' => $record ? (bool) $record->auto_sync_enabled : (bool) config('genieacs.operational.auto_sync_enabled', false),
            'sync_interval_minutes' => $record ? (int) $record->sync_interval_minutes : (int) config('genieacs.operational.sync_interval_minutes', 15),
            'auto_link_by_pppoe' => $record ? (bool) $record->auto_link_by_pppoe : (bool) config('genieacs.operational.auto_link_by_pppoe', true),
            'use_connection_request' => $record ? (bool) $record->use_connection_request : (bool) config('genieacs.operational.use_connection_request', true),
            'online_threshold_minutes' => $record ? (int) $record->online_threshold_minutes : (int) config('genieacs.operational.online_threshold_minutes', 15),
            'allow_pppoe_write' => $record ? (bool) $record->allow_pppoe_write : (bool) config('genieacs.operational.allow_pppoe_write', false),
            'default_wlan_24_index' => $record ? (int) $record->default_wlan_24_index : (int) config('genieacs.operational.default_wlan_24_index', 1),
            'default_wlan_5_index' => $record ? (int) $record->default_wlan_5_index : (int) config('genieacs.operational.default_wlan_5_index', 5),
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->getEffective()[$key] ?? $default;
    }

    public function isEnabled(): bool
    {
        return (bool) $this->get('is_enabled', false);
    }

    public function isMockMode(): bool
    {
        return (bool) config('genieacs.mock_mode', true);
    }

    public function isPppoeWriteAllowed(): bool
    {
        return (bool) $this->get('allow_pppoe_write', false);
    }

    /**
     * Safe environment status summary (never exposes passwords or tokens).
     *
     * @return array<string, mixed>
     */
    public function envStatus(): array
    {
        $nbiUrl = (string) config('genieacs.nbi_url', '');
        $authType = strtolower((string) config('genieacs.auth.type', 'none'));
        $authConfigured = match ($authType) {
            'basic' => trim((string) config('genieacs.auth.username', '')) !== ''
                && trim((string) config('genieacs.auth.password', '')) !== '',
            'bearer' => trim((string) config('genieacs.auth.token', '')) !== '',
            default => false,
        };

        $parsed = parse_url($nbiUrl);
        $host = $parsed['host'] ?? '';
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $isLocalHost = in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            || str_starts_with($host, '10.')
            || str_starts_with($host, '192.168.')
            || (bool) preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $host);

        return [
            'table_ready' => Schema::hasTable('genieacs_settings'),
            'mock_mode' => $this->isMockMode(),
            'nbi_url' => $nbiUrl,
            'nbi_url_configured' => $nbiUrl !== '',
            'auth_type' => $authType,
            'auth_configured' => $authConfigured,
            'timeout_seconds' => (int) config('genieacs.http.timeout_seconds', 12),
            'verify_ssl' => (bool) config('genieacs.http.verify_ssl', true),
            'insecure_public_http' => !$this->isMockMode() && $scheme === 'http' && !$isLocalHost && $host !== '',
        ];
    }

    public function save(array $attributes): GenieAcsSetting
    {
        $record = GenieAcsSetting::first() ?? new GenieAcsSetting();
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

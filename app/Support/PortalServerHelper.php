<?php

namespace App\Support;

use App\Models\CompanyProfile;
use App\Models\Paket;
use App\Models\Pelanggan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PortalServerHelper
{
    /**
     * Resolve configured portal servers with active-host flags and login URLs.
     */
    public static function resolveServers(?string $currentHost = null): array
    {
        $normalizedCurrent = self::normalizeHost($currentHost ?? request()->getHost());
        $configured = config('portals.servers', []);
        $resolved = [];
        $matchedAny = false;

        foreach ($configured as $server) {
            $serverHost = self::normalizeHost((string) ($server['host'] ?? ''));
            $isCurrent = $serverHost !== '' && $normalizedCurrent === $serverHost;

            if ($isCurrent) {
                $matchedAny = true;
            }

            $baseUrl = rtrim((string) ($server['url'] ?? ('https://' . $serverHost)), '/');

            $resolved[] = array_merge($server, [
                'host' => $serverHost,
                'url' => $baseUrl,
                'login_url' => $isCurrent ? route('login') : ($baseUrl . '/login'),
                'is_current' => $isCurrent,
            ]);
        }

        return [
            'servers' => $resolved,
            'current_host' => $normalizedCurrent,
            'is_known_server' => $matchedAny,
            'active_server' => collect($resolved)->firstWhere('is_current', true),
        ];
    }

    /**
     * Safely load CompanyProfile even when migrations have not run yet.
     */
    public static function safeCompanyProfile(): ?CompanyProfile
    {
        try {
            if (!Schema::hasTable('company_profiles')) {
                return null;
            }

            return CompanyProfile::first();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Safely load cached public stats for Welcome page.
     */
    public static function safeWelcomeStats(): array
    {
        try {
            $totalPelanggan = Schema::hasTable('pelanggans')
                ? (int) Cache::remember('welcome_total_pelanggan', 3600, fn () => Pelanggan::count())
                : 0;

            $totalPaket = Schema::hasTable('pakets')
                ? (int) Cache::remember('welcome_total_paket', 3600, fn () => Paket::count())
                : 0;

            return [
                'total_pelanggan' => $totalPelanggan,
                'total_paket' => $totalPaket,
            ];
        } catch (\Throwable) {
            return [
                'total_pelanggan' => 0,
                'total_paket' => 0,
            ];
        }
    }

    private static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        return $host;
    }
}

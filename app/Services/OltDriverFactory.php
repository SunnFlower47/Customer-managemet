<?php

namespace App\Services;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\OltDriverInterface;
use App\DataTransferObjects\Olt\DriverCapabilities;
use App\Drivers\GenericSnmpDriver;
use App\Drivers\LegacyOltDriverAdapter;
use App\Drivers\MockOltDriver;
use App\Drivers\ProfileDrivenCliDriver;
use App\Drivers\ProfileDrivenSnmpDriver;
use App\Drivers\ZteC300Driver;
use App\Drivers\ZteC320Driver;
use App\Exceptions\Olt\ProfileErrorException;
use App\Exceptions\Olt\UnsupportedOperationException;
use App\Models\Olt;
use App\Services\Olt\Profiles\OltProfileRegistry;

class OltDriverFactory
{
    public static function create(Olt $olt, array $probeFacts = [], bool $allowNetworkAutoDetect = true): OltDriverInterface
    {
        $mockMode = (bool) config('olt.mock_mode', false);
        $mockIps = array_map('strtolower', (array) config('olt.mock_ip_addresses', ['127.0.0.1', 'localhost']));
        $isMockIp = in_array(strtolower((string) $olt->ip_address), $mockIps, true);

        if ($isMockIp) {
            if (!$mockMode) {
                throw new UnsupportedOperationException(
                    "Mock mode dinonaktifkan untuk production. IP '{$olt->ip_address}' hanya untuk testing."
                );
            }

            return new MockOltDriver($olt);
        }

        /** @var OltProfileRegistry $registry */
        $registry = app(OltProfileRegistry::class);

        $snmp = null;
        $connType = strtolower((string) ($olt->connection_type ?? 'snmp'));
        $hasManualOverride = trim((string) ($olt->profile_id ?? '')) !== '';

        // Optional SNMP auto-detect when no manual profile_id is set
        if ($allowNetworkAutoDetect && !$hasManualOverride && in_array($connType, ['snmp', ''], true)) {
            $snmp = app(SnmpClientInterface::class);
            if (empty($probeFacts)) {
                $probeFacts = self::tryAutoDetectFacts($olt);
            }
        }

        $resolved = $registry->resolveWithMeta($olt, $probeFacts, $snmp);
        $profile = $resolved['profile'];
        $selectionMode = $resolved['selection_mode'];
        $ambiguityWarning = $resolved['warning'];

        if ($profile !== null) {
            if ($profile->driverClass && class_exists($profile->driverClass)) {
                $custom = app()->make($profile->driverClass, ['olt' => $olt, 'profile' => $profile]);
                if (!$custom instanceof OltDriverInterface) {
                    throw new ProfileErrorException("driver_class '{$profile->driverClass}' harus mengimplementasikan OltDriverInterface.");
                }

                return $custom;
            }

            if (in_array($connType, ['telnet', 'ssh'], true)) {
                return new ProfileDrivenCliDriver($olt, $profile, null, null, $selectionMode, $ambiguityWarning);
            }

            return new ProfileDrivenSnmpDriver($olt, $profile, $snmp, $selectionMode, $ambiguityWarning);
        }

        // Legacy fallback ONLY when explicitly opted in via compatibility flag
        if ((bool) config('olt.legacy_drivers_enabled', false)) {
            $vendor = strtoupper((string) ($olt->vendor ?? ''));
            $model = strtoupper((string) ($olt->model ?? ''));

            if ($vendor === 'ZTE' && $model === 'C300') {
                return new LegacyOltDriverAdapter($olt, new ZteC300Driver($olt));
            }
            if ($vendor === 'ZTE' && $model === 'C320') {
                return new LegacyOltDriverAdapter($olt, new ZteC320Driver($olt));
            }
        }

        // Standard vendor-neutral GenericSnmpDriver (limited IF-MIB mode)
        $connType = strtolower((string) ($olt->connection_type ?? 'snmp'));
        if ($connType === 'snmp' || $connType === '') {
            return new GenericSnmpDriver($olt);
        }

        throw new ProfileErrorException(
            "Tidak ada profil OLT terverifikasi untuk vendor '{$olt->vendor}' model '{$olt->model}' "
            . "dengan tipe koneksi '{$olt->connection_type}'."
        );
    }

    public static function capabilitiesFor(Olt $olt): DriverCapabilities
    {
        try {
            return self::create($olt, [], false)->getCapabilities();
        } catch (\Throwable $e) {
            return new DriverCapabilities(
                features: [],
                profileName: 'Tidak tersedia',
                verified: false,
                limited: true,
                experimental: false
            );
        }
    }

    public static function getSupportedVendors(): array
    {
        $registry = app(OltProfileRegistry::class);
        $vendors = [];

        foreach ($registry->all() as $profile) {
            $key = $profile->vendor;
            if (!isset($vendors[$key])) {
                $vendors[$key] = [
                    'models' => [],
                    'connection_types' => ['snmp', 'telnet'],
                    'verified' => $profile->verified,
                ];
            }
            $vendors[$key]['models'] = array_values(array_unique(array_merge($vendors[$key]['models'], $profile->models)));
        }

        // Always keep common ISP OLT vendors selectable (unmatched vendors safely fall back to Generic IF-MIB)
        foreach (['ZTE', 'Huawei', 'FiberHome', 'VSOL', 'CDATA', 'Hioso', 'BDCOM'] as $standardVendor) {
            if (!isset($vendors[$standardVendor])) {
                $vendors[$standardVendor] = [
                    'models' => ['*'],
                    'connection_types' => ['snmp', 'telnet'],
                    'verified' => false,
                ];
            }
        }

        $vendors['Generic'] = [
            'models' => ['*'],
            'connection_types' => ['snmp'],
            'verified' => false,
        ];

        return $vendors;
    }

    protected static function tryAutoDetectFacts(Olt $olt): array
    {
        try {
            /** @var SnmpClientInterface $snmp */
            $snmp = app(SnmpClientInterface::class);
            $sysObjectId = $snmp->get($olt, (string) config('olt.standard_oids.sysObjectID', '1.3.6.1.2.1.1.2.0'));
            $sysDescr = $snmp->get($olt, (string) config('olt.standard_oids.sysDescr', '1.3.6.1.2.1.1.1.0'));

            return [
                'sysObjectID' => is_scalar($sysObjectId) ? (string) $sysObjectId : '',
                'sysDescr' => is_scalar($sysDescr) ? (string) $sysDescr : '',
            ];
        } catch (\Throwable) {
            return [];
        }
    }
}

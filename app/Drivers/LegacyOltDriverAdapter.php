<?php

namespace App\Drivers;

use App\DataTransferObjects\Olt\DriverCapabilities;
use App\DataTransferObjects\Olt\DriverResult;
use App\DataTransferObjects\Olt\OltSystemInfo;
use App\DataTransferObjects\Olt\OnuData;
use App\DataTransferObjects\Olt\PonPortData;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\OnuService;
use App\ValueObjects\Olt\PonLocation;

/**
 * Compatibility adapter wrapping @deprecated BaseOltDriver subclasses when OLT_LEGACY_DRIVERS_ENABLED=true.
 */
class LegacyOltDriverAdapter extends AbstractModernOltDriver
{
    public function __construct(
        Olt $olt,
        protected BaseOltDriver $legacyDriver
    ) {
        parent::__construct($olt, null);
    }

    public function getCapabilities(): DriverCapabilities
    {
        $writeEnabled = (bool) config('olt.write_enabled', false);

        return new DriverCapabilities(
            features: [
                'test_connection' => true,
                'system_info' => true,
                'pon_ports' => true,
                'onu_list' => true,
                'onu_details' => true,
                'bandwidth_usage' => true,
                'alarms' => true,
                'hardware_monitoring' => true,
                'discover_unconfigured' => method_exists($this->legacyDriver, 'discoverUnconfiguredOnus'),
                'provision_onu' => $writeEnabled,
                'reboot_onu' => $writeEnabled,
                'unregister_onu' => $writeEnabled,
                'apply_service_config' => $writeEnabled,
            ],
            profileId: 'legacy_' . strtolower($this->legacyDriver->getVendorName()),
            profileName: 'Legacy Driver (' . get_class($this->legacyDriver) . ')',
            verified: false,
            limited: false,
            experimental: true
        );
    }

    public function testConnection(): DriverResult
    {
        $res = $this->legacyDriver->testConnection();

        return !empty($res['success'])
            ? DriverResult::ok($res, (string) ($res['message'] ?? 'OK'))
            : DriverResult::failure((string) ($res['message'] ?? 'Koneksi legacy driver gagal'));
    }

    public function getSystemInfo(): DriverResult
    {
        $info = $this->legacyDriver->getSystemInfo();

        return DriverResult::ok(new OltSystemInfo(
            description: (string) ($info['description'] ?? ''),
            uptime: isset($info['uptime']) ? (string) $info['uptime'] : null,
            name: (string) ($info['system_name'] ?? $info['name'] ?? $this->olt->nama),
            firmwareVersion: $info['firmware_version'] ?? null,
            hardwareVersion: $info['hardware_version'] ?? null,
            serialNumber: $info['serial_number'] ?? null
        ));
    }

    public function getPonPorts(): DriverResult
    {
        $ports = [];
        foreach ($this->legacyDriver->getPonPorts() as $row) {
            $loc = PonLocation::fromCardPort((int) ($row['card'] ?? 1), (int) ($row['port'] ?? 1));
            $ports[] = new PonPortData(
                location: $loc,
                portName: (string) ($row['port_name'] ?? $loc->formatPort()),
                status: (string) ($row['status'] ?? 'unknown'),
                onuCount: (int) ($row['onu_count'] ?? 0)
            );
        }

        return DriverResult::ok($ports);
    }

    public function pollAllOnus(): DriverResult
    {
        $onus = [];
        foreach ($this->legacyDriver->getPonPorts() as $portRow) {
            $list = $this->legacyDriver->getOnuList((int) ($portRow['card'] ?? 1), (int) ($portRow['port'] ?? 1));
            foreach ($list as $row) {
                $sn = (string) ($row['serial_number'] ?? '');
                if ($sn === '') {
                    continue;
                }
                $onus[] = new OnuData(
                    serialNumber: $sn,
                    location: PonLocation::fromCardPort((int) ($row['card'] ?? $portRow['card'] ?? 1), (int) ($row['port'] ?? $portRow['port'] ?? 1), $row['onu_id'] ?? null),
                    status: (string) ($row['status'] ?? 'unknown'),
                    rxPower: isset($row['rx_power']) ? (float) $row['rx_power'] : null,
                    txPower: isset($row['tx_power']) ? (float) $row['tx_power'] : null,
                    macAddress: $row['mac_address'] ?? null,
                    vendor: $row['vendor'] ?? $this->olt->vendor,
                    model: $row['model'] ?? null
                );
            }
        }

        return DriverResult::ok($onus);
    }

    public function getOnuList(int $card, int $port): DriverResult
    {
        $items = [];
        foreach ($this->legacyDriver->getOnuList($card, $port) as $row) {
            $sn = (string) ($row['serial_number'] ?? '');
            if ($sn === '') {
                continue;
            }
            $items[] = new OnuData(
                serialNumber: $sn,
                location: PonLocation::fromCardPort($card, $port, $row['onu_id'] ?? null),
                status: (string) ($row['status'] ?? 'unknown'),
                rxPower: isset($row['rx_power']) ? (float) $row['rx_power'] : null,
                txPower: isset($row['tx_power']) ? (float) $row['tx_power'] : null,
                macAddress: $row['mac_address'] ?? null,
                vendor: $row['vendor'] ?? null,
                model: $row['model'] ?? null
            );
        }

        return DriverResult::ok($items);
    }

    public function getOnuDetails(string $serialNumber): DriverResult
    {
        $d = $this->legacyDriver->getOnuDetails($serialNumber);
        if (empty($d) || (isset($d['success']) && $d['success'] === false)) {
            return DriverResult::failure((string) ($d['message'] ?? 'ONU tidak ditemukan'));
        }

        return DriverResult::ok(new OnuData(
            serialNumber: $serialNumber,
            location: PonLocation::fromCardPort((int) ($d['card'] ?? 1), (int) ($d['port'] ?? 1), $d['onu_id'] ?? null),
            status: (string) ($d['status'] ?? 'unknown'),
            rxPower: isset($d['rx_power']) ? (float) $d['rx_power'] : null,
            oltRxPower: isset($d['olt_rx_power']) ? (float) $d['olt_rx_power'] : null,
            txPower: isset($d['tx_power']) ? (float) $d['tx_power'] : null
        ));
    }

    public function getStatistics(): DriverResult
    {
        return DriverResult::ok($this->legacyDriver->getStatistics());
    }

    public function getBandwidthUsage(?int $card = null, ?int $port = null): DriverResult
    {
        return DriverResult::ok($this->legacyDriver->getBandwidthUsage($card, $port));
    }

    public function getAlarms(): DriverResult
    {
        return DriverResult::ok($this->legacyDriver->getAlarms());
    }

    public function getOnuConfig(string $serialNumber): DriverResult
    {
        return DriverResult::ok($this->legacyDriver->getOnuConfig($serialNumber));
    }

    public function discoverUnconfiguredOnus(): DriverResult
    {
        return DriverResult::ok($this->legacyDriver->discoverUnconfiguredOnus());
    }

    public function getOltTemperature(): DriverResult
    {
        return DriverResult::ok($this->legacyDriver->getOltTemperature());
    }

    public function getFanSpeed(): DriverResult
    {
        return DriverResult::ok($this->legacyDriver->getFanSpeed());
    }

    public function getPowerSupplyStatus(): DriverResult
    {
        return DriverResult::ok($this->legacyDriver->getPowerSupplyStatus());
    }

    protected function wrapLegacyWrite(string $feature, callable $call): DriverResult
    {
        if (!config('olt.write_enabled', false)) {
            return DriverResult::unsupported($feature, 'Operasi tulis dinonaktifkan (OLT_WRITE_ENABLED=false)');
        }

        $res = $call();
        return !empty($res['success'])
            ? DriverResult::ok($res, (string) ($res['message'] ?? 'OK'))
            : DriverResult::failure((string) ($res['message'] ?? 'Operasi gagal'));
    }

    public function provisionOnu(array $data): DriverResult
    {
        return $this->wrapLegacyWrite('provision_onu', fn () => $this->legacyDriver->provisionOnu($data));
    }

    public function rebootOnu(string $serialNumber): DriverResult
    {
        return $this->wrapLegacyWrite('reboot_onu', fn () => $this->legacyDriver->rebootOnu($serialNumber));
    }

    public function applyServiceConfig(Onu $onu, OnuService $service, array $payload = []): DriverResult
    {
        return $this->wrapLegacyWrite('apply_service_config', fn () => $this->legacyDriver->configureService($onu, $service, $payload));
    }
}

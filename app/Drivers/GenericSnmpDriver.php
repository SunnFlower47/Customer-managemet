<?php

namespace App\Drivers;

use App\Contracts\Olt\SnmpClientInterface;
use App\DataTransferObjects\Olt\DriverCapabilities;
use App\DataTransferObjects\Olt\DriverResult;
use App\Models\Olt;
use App\Services\Olt\Transports\SnmpClient;

/**
 * Fallback SNMP driver restricted strictly to standard SNMPv2-MIB & IF-MIB OIDs.
 */
class GenericSnmpDriver extends AbstractModernOltDriver
{
    public function __construct(
        Olt $olt,
        protected ?SnmpClientInterface $snmp = null
    ) {
        parent::__construct($olt, null);
        $this->snmp ??= app(SnmpClientInterface::class);
    }

    public function getCapabilities(): DriverCapabilities
    {
        return new DriverCapabilities(
            features: [
                'test_connection' => true,
                'system_info' => true,
                'pon_ports' => true,
                'bandwidth_usage' => true,
                'onu_list' => false,
                'onu_details' => false,
                'alarms' => false,
                'hardware_monitoring' => false,
                'discover_unconfigured' => false,
                'provision_onu' => false,
                'reboot_onu' => false,
                'unregister_onu' => false,
                'apply_service_config' => false,
            ],
            profileId: null,
            profileName: 'Generic IF-MIB Fallback',
            verified: false,
            limited: true,
            experimental: false,
            isMock: false
        );
    }

    public function testConnection(): DriverResult
    {
        $oid = (string) config('olt.standard_oids.sysDescr', '1.3.6.1.2.1.1.1.0');
        $descr = $this->snmp->get($this->olt, $oid);

        return DriverResult::ok(
            ['sysDescr' => (string) $descr],
            'Koneksi SNMP berhasil (mode terbatas: IF-MIB)'
        );
    }

    public function getSystemInfo(): DriverResult
    {
        return DriverResult::ok($this->readStandardSystemInfo($this->snmp));
    }

    public function getPonPorts(): DriverResult
    {
        return DriverResult::ok($this->readIfMibPorts($this->snmp));
    }

    public function pollAllOnus(): DriverResult
    {
        return $this->unsupportedResult('onu_list');
    }

    public function getOnuList(int $card, int $port): DriverResult
    {
        return $this->unsupportedResult('onu_list');
    }

    public function getOnuDetails(string $serialNumber): DriverResult
    {
        return $this->unsupportedResult('onu_details');
    }

    public function getStatistics(): DriverResult
    {
        $info = $this->readStandardSystemInfo($this->snmp);

        return DriverResult::ok([
            'uptime' => $info->uptime,
            'last_check' => now()->toDateTimeString(),
            'mode' => 'limited_if_mib',
        ]);
    }

    public function getBandwidthUsage(?int $card = null, ?int $port = null): DriverResult
    {
        $ports = $this->readIfMibPorts($this->snmp);
        $traffic = [];

        foreach ($ports as $p) {
            if ($card !== null && $p->location->slot !== $card) {
                continue;
            }
            if ($port !== null && $p->location->port !== $port) {
                continue;
            }

            $traffic[] = [
                'port' => $p->portName,
                'if_index' => $p->ifIndex,
                'in_octets' => $p->inOctets ?? 0,
                'out_octets' => $p->outOctets ?? 0,
                'status' => $p->status,
            ];
        }

        return DriverResult::ok($traffic);
    }

    public function getAlarms(): DriverResult
    {
        return $this->unsupportedResult('alarms');
    }

    public function getOnuConfig(string $serialNumber): DriverResult
    {
        return $this->unsupportedResult('onu_config');
    }

    public function discoverUnconfiguredOnus(): DriverResult
    {
        return $this->unsupportedResult('discover_unconfigured');
    }

    public function getOltTemperature(): DriverResult
    {
        return $this->unsupportedResult('hardware_monitoring');
    }

    public function getFanSpeed(): DriverResult
    {
        return $this->unsupportedResult('hardware_monitoring');
    }

    public function getPowerSupplyStatus(): DriverResult
    {
        return $this->unsupportedResult('hardware_monitoring');
    }
}

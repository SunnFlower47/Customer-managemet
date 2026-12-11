<?php

namespace App\Drivers;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\OltDriverInterface;
use App\DataTransferObjects\Olt\DriverCapabilities;
use App\DataTransferObjects\Olt\DriverResult;
use App\DataTransferObjects\Olt\OltProfile;
use App\DataTransferObjects\Olt\OltSystemInfo;
use App\DataTransferObjects\Olt\PonPortData;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\OnuService;
use App\ValueObjects\Olt\PonLocation;

abstract class AbstractModernOltDriver implements OltDriverInterface
{
    public function __construct(
        protected Olt $olt,
        protected ?OltProfile $profile = null
    ) {
    }

    public function getProfile(): ?OltProfile
    {
        return $this->profile;
    }

    public function formatPonLocation(PonLocation $location, bool $withOnuId = false): string
    {
        if ($withOnuId) {
            return $location->formatOnu($this->profile?->onuTemplate());
        }

        return $location->formatPort($this->profile?->portTemplate());
    }

    // Write operations are always gated by OLT_WRITE_ENABLED and device capabilities
    public function provisionOnu(array $data): DriverResult
    {
        return $this->guardWriteOperation('provision_onu');
    }

    public function unregisterOnu(string $serialNumber): DriverResult
    {
        return $this->guardWriteOperation('unregister_onu');
    }

    public function rebootOnu(string $serialNumber): DriverResult
    {
        return $this->guardWriteOperation('reboot_onu');
    }

    public function resetOnu(string $serialNumber): DriverResult
    {
        return $this->guardWriteOperation('reboot_onu');
    }

    public function disableOnu(string $serialNumber): DriverResult
    {
        return $this->guardWriteOperation('apply_service_config');
    }

    public function enableOnu(string $serialNumber): DriverResult
    {
        return $this->guardWriteOperation('apply_service_config');
    }

    public function applyServiceConfig(Onu $onu, OnuService $service, array $payload = []): DriverResult
    {
        return $this->guardWriteOperation('apply_service_config');
    }

    public function clearOnuConfig(string $serialNumber): DriverResult
    {
        return $this->guardWriteOperation('apply_service_config');
    }

    public function changeOnuSerialNumber(string $oldSerial, string $newSerial): DriverResult
    {
        return $this->guardWriteOperation('apply_service_config');
    }

    protected function guardWriteOperation(string $feature): DriverResult
    {
        if (!config('olt.write_enabled', false)) {
            return DriverResult::unsupported(
                $feature,
                'Tidak didukung perangkat ini (operasi tulis dinonaktifkan: OLT_WRITE_ENABLED=false)'
            );
        }

        if (!$this->getCapabilities()->supports($feature)) {
            return DriverResult::unsupported($feature);
        }

        return DriverResult::unsupported($feature, "Operasi tulis '{$feature}' memerlukan profil terverifikasi dan driver khusus.");
    }

    protected function unsupportedResult(string $feature): DriverResult
    {
        return DriverResult::unsupported($feature);
    }

    /**
     * Read standard MIB-II system information (vendor-neutral OIDs only).
     */
    protected function readStandardSystemInfo(SnmpClientInterface $snmp): OltSystemInfo
    {
        $oids = (array) config('olt.standard_oids', []);

        $descr = (string) ($snmp->get($this->olt, $oids['sysDescr'] ?? '1.3.6.1.2.1.1.1.0') ?: '');
        $objectId = $snmp->get($this->olt, $oids['sysObjectID'] ?? '1.3.6.1.2.1.1.2.0');
        $uptime = $snmp->get($this->olt, $oids['sysUpTime'] ?? '1.3.6.1.2.1.1.3.0');
        $name = $snmp->get($this->olt, $oids['sysName'] ?? '1.3.6.1.2.1.1.5.0');

        $firmware = null;
        if ($this->profile && !empty($this->profile->match['sys_descr_regex']) && $descr !== '') {
            if (@preg_match((string) $this->profile->match['sys_descr_regex'], $descr, $m) === 1 && !empty($m['firmware'])) {
                $firmware = (string) $m['firmware'];
            }
        }

        return new OltSystemInfo(
            description: $descr,
            objectId: $objectId !== null && $objectId !== false ? (string) $objectId : null,
            uptime: $uptime !== null && $uptime !== false ? (string) $uptime : null,
            name: $name !== null && $name !== false ? (string) $name : $this->olt->nama,
            firmwareVersion: $firmware ?? $this->olt->firmware_version
        );
    }

    /**
     * Read standard IF-MIB interface table as fallback ports & traffic.
     *
     * @return list<PonPortData>
     */
    protected function readIfMibPorts(SnmpClientInterface $snmp): array
    {
        $oids = (array) config('olt.standard_oids', []);
        $descrBase = $oids['ifDescr'] ?? '1.3.6.1.2.1.2.2.1.2';
        $statusBase = $oids['ifOperStatus'] ?? '1.3.6.1.2.1.2.2.1.8';
        $inBase = $oids['ifHCInOctets'] ?? '1.3.6.1.2.1.31.1.1.1.6';
        $outBase = $oids['ifHCOutOctets'] ?? '1.3.6.1.2.1.31.1.1.1.10';

        $descrs = $snmp->walk($this->olt, $descrBase);
        $statuses = $snmp->walk($this->olt, $statusBase);
        $inOctets = $snmp->walk($this->olt, $inBase);
        $outOctets = $snmp->walk($this->olt, $outBase);

        if (empty($inOctets) && empty($outOctets)) {
            $inOctets = $snmp->walk($this->olt, $oids['ifInOctets'] ?? '1.3.6.1.2.1.2.2.1.10');
            $outOctets = $snmp->walk($this->olt, $oids['ifOutOctets'] ?? '1.3.6.1.2.1.2.2.1.16');
        }

        $statusByIdx = $this->reindexByLastArc($statuses);
        $inByIdx = $this->reindexByLastArc($inOctets);
        $outByIdx = $this->reindexByLastArc($outOctets);
        $descrByIdx = $this->reindexByLastArc($descrs);

        $ports = [];
        $defaultFrame = $this->profile?->defaultFrame() ?? 1;

        foreach ($descrByIdx as $ifIndex => $descr) {
            $location = PonLocation::parse((string) $descr, $defaultFrame);
            if ($location->rawName === (string) $descr && !preg_match('/\d+\/\d+/', (string) $descr)) {
                $location = new PonLocation(frame: $defaultFrame, slot: 1, port: (int) $ifIndex, rawName: (string) $descr);
            }

            $rawOp = (int) ($statusByIdx[$ifIndex] ?? 0);
            $status = match ($rawOp) {
                1 => 'up',
                2 => 'down',
                default => 'unknown',
            };

            $ports[] = new PonPortData(
                location: $location,
                portName: (string) $descr,
                status: $status,
                onuCount: 0,
                ifIndex: (int) $ifIndex,
                inOctets: isset($inByIdx[$ifIndex]) ? (int) $inByIdx[$ifIndex] : null,
                outOctets: isset($outByIdx[$ifIndex]) ? (int) $outByIdx[$ifIndex] : null
            );
        }

        return $ports;
    }

    /**
     * @param array<string, mixed> $rows
     * @return array<int|string, mixed>
     */
    protected function reindexByLastArc(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $oid => $val) {
            $parts = explode('.', ltrim((string) $oid, '.'));
            $idx = end($parts);
            if ($idx !== false) {
                $indexed[$idx] = $val;
            }
        }

        return $indexed;
    }
}

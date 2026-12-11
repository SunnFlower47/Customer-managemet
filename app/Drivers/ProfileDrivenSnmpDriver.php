<?php

namespace App\Drivers;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\Olt\TelnetClientInterface;
use App\DataTransferObjects\Olt\DriverCapabilities;
use App\DataTransferObjects\Olt\DriverResult;
use App\DataTransferObjects\Olt\OltProfile;
use App\DataTransferObjects\Olt\OnuData;
use App\DataTransferObjects\Olt\PonPortData;
use App\Exceptions\Olt\TimeoutException;
use App\Models\Olt;
use App\Services\Olt\Profiles\ProfileDataMapper;
use App\ValueObjects\Olt\PonLocation;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class ProfileDrivenSnmpDriver extends AbstractModernOltDriver
{
    /** @var list<OnuData>|null */
    protected ?array $batchOnuCache = null;

    public function __construct(
        Olt $olt,
        OltProfile $profile,
        protected ?SnmpClientInterface $snmp = null,
        protected ?TelnetClientInterface $telnet = null
    ) {
        parent::__construct($olt, $profile);
        $this->snmp ??= app(SnmpClientInterface::class);
        $this->telnet ??= app(TelnetClientInterface::class);
    }

    public function getCapabilities(): DriverCapabilities
    {
        $writeEnabled = (bool) config('olt.write_enabled', false);
        $p = $this->profile;

        return new DriverCapabilities(
            features: [
                'test_connection' => true,
                'system_info' => $p->protocolFor('system_info') !== null,
                'pon_ports' => $p->protocolFor('pon_ports') !== null,
                'onu_list' => $p->protocolFor('onu_list') !== null && !empty($p->snmp['oids']['onu_serial']),
                'onu_details' => $p->protocolFor('onu_details') !== null && !empty($p->snmp['oids']['onu_serial']),
                'bandwidth_usage' => $p->protocolFor('bandwidth_usage') !== null,
                'alarms' => $p->protocolFor('alarms') !== null,
                'hardware_monitoring' => $p->protocolFor('temperature') !== null
                    || $p->protocolFor('fan_speed') !== null
                    || $p->protocolFor('power_supply') !== null,
                'discover_unconfigured' => $p->protocolFor('discover_unconfigured') !== null,
                'provision_onu' => $writeEnabled && $p->verified && $p->protocolFor('provision_onu') !== null,
                'reboot_onu' => $writeEnabled && $p->verified && $p->protocolFor('reboot_onu') !== null,
                'unregister_onu' => $writeEnabled && $p->verified && $p->protocolFor('unregister_onu') !== null,
                'apply_service_config' => $writeEnabled && $p->verified && $p->protocolFor('apply_service_config') !== null,
            ],
            profileId: $p->id,
            profileName: $p->name,
            verified: $p->verified,
            limited: false,
            experimental: !$p->verified,
            isMock: $p->isFake,
            source: $p->source
        );
    }

    public function testConnection(): DriverResult
    {
        $sysDescr = $this->snmp->get($this->olt, (string) config('olt.standard_oids.sysDescr', '1.3.6.1.2.1.1.1.0'));
        $sysObjectId = $this->snmp->get($this->olt, (string) config('olt.standard_oids.sysObjectID', '1.3.6.1.2.1.1.2.0'));

        return DriverResult::ok([
            'sysDescr' => (string) $sysDescr,
            'sysObjectID' => (string) $sysObjectId,
            'profile' => $this->profile->id,
        ], "Koneksi SNMP berhasil ({$this->profile->name})");
    }

    public function getSystemInfo(): DriverResult
    {
        return DriverResult::ok($this->readStandardSystemInfo($this->snmp));
    }

    public function getPonPorts(): DriverResult
    {
        if ($this->profile->protocolFor('pon_ports') === null) {
            return $this->unsupportedResult('pon_ports');
        }

        $portOidDef = $this->profile->snmp['oids']['pon_port_status'] ?? null;
        if (!$portOidDef || empty($portOidDef['oid'])) {
            return DriverResult::ok($this->readIfMibPorts($this->snmp));
        }

        $maxWalk = (int) config('olt.transport.snmp.max_walk_oids', 2000);
        $rawStatuses = $this->snmp->walk($this->olt, (string) $portOidDef['oid'], $maxWalk);
        $indexFormat = (string) ($portOidDef['index_format'] ?? '{slot}.{port}');
        $defaultFrame = $this->profile->defaultFrame();

        $ports = [];
        foreach ($rawStatuses as $oid => $rawVal) {
            $parts = ProfileDataMapper::extractIndexParts((string) $oid, (string) $portOidDef['oid'], $indexFormat);
            $location = ProfileDataMapper::buildPonLocation($parts, $defaultFrame);

            $ports[] = new PonPortData(
                location: $location,
                portName: $this->formatPonLocation($location),
                status: $this->profile->mapPonPortStatus($rawVal)
            );
        }

        return DriverResult::ok($ports);
    }

    public function pollAllOnus(): DriverResult
    {
        if (!$this->getCapabilities()->supports('onu_list')) {
            return $this->unsupportedResult('onu_list');
        }

        $lockKey = 'olt:poll:' . ($this->olt->id ?: md5((string) $this->olt->ip_address));
        $lock = Cache::lock($lockKey, max(10, (int) config('olt.monitoring.sync_lock_ttl', 120)));

        try {
            $lock->block(5);
        } catch (LockTimeoutException $e) {
            throw new TimeoutException("OLT '{$this->olt->kode_olt}' sedang disinkronkan oleh proses lain.", 0, $e);
        }

        try {
            $oids = (array) ($this->profile->snmp['oids'] ?? []);
            $maxWalk = (int) config('olt.transport.snmp.max_walk_oids', 2000);

            $serialDef = $oids['onu_serial'];
            $serialRows = $this->walkIndexedTable($serialDef, $maxWalk);

            $statusRows = !empty($oids['onu_status']) ? $this->walkIndexedTable($oids['onu_status'], $maxWalk) : [];
            $rxRows = !empty($oids['onu_rx_power']) ? $this->walkIndexedTable($oids['onu_rx_power'], $maxWalk) : [];
            $txRows = !empty($oids['onu_tx_power']) ? $this->walkIndexedTable($oids['onu_tx_power'], $maxWalk) : [];
            $distRows = !empty($oids['onu_distance']) ? $this->walkIndexedTable($oids['onu_distance'], $maxWalk) : [];

            $defaultFrame = $this->profile->defaultFrame();
            $onus = [];

            foreach ($serialRows as $suffix => $entry) {
                $serial = trim((string) $entry['value']);
                if ($serial === '') {
                    continue;
                }

                $location = ProfileDataMapper::buildPonLocation($entry['parts'], $defaultFrame);
                $rawStatus = $statusRows[$suffix]['value'] ?? 'unknown';

                $rxPower = isset($rxRows[$suffix])
                    ? ProfileDataMapper::convertNumeric($rxRows[$suffix]['value'], (array) ($oids['onu_rx_power']['unit'] ?? []))
                    : null;

                $txPower = isset($txRows[$suffix])
                    ? ProfileDataMapper::convertNumeric($txRows[$suffix]['value'], (array) ($oids['onu_tx_power']['unit'] ?? []))
                    : null;

                $distance = isset($distRows[$suffix]) && is_numeric($distRows[$suffix]['value'])
                    ? (int) $distRows[$suffix]['value']
                    : null;

                $onus[] = new OnuData(
                    serialNumber: $serial,
                    location: $location,
                    status: $this->profile->mapOnuStatus($rawStatus),
                    rxPower: $rxPower,
                    txPower: $txPower,
                    vendor: $this->profile->vendor,
                    distance: $distance
                );
            }

            $this->batchOnuCache = $onus;

            return DriverResult::ok($onus, 'Batch poll ONU selesai', ['count' => count($onus)]);
        } finally {
            $lock->release();
        }
    }

    public function getOnuList(int $card, int $port): DriverResult
    {
        if (!$this->getCapabilities()->supports('onu_list')) {
            return $this->unsupportedResult('onu_list');
        }

        if ($this->batchOnuCache === null) {
            $batch = $this->pollAllOnus();
            if (!$batch->success) {
                return $batch;
            }
        }

        $filtered = array_values(array_filter(
            $this->batchOnuCache ?? [],
            fn (OnuData $onu) => $onu->location->slot === $card && $onu->location->port === $port
        ));

        return DriverResult::ok($filtered);
    }

    public function getOnuDetails(string $serialNumber): DriverResult
    {
        if (!$this->getCapabilities()->supports('onu_details')) {
            return $this->unsupportedResult('onu_details');
        }

        if ($this->batchOnuCache === null) {
            $batch = $this->pollAllOnus();
            if (!$batch->success) {
                return $batch;
            }
        }

        foreach ($this->batchOnuCache ?? [] as $onu) {
            if (strcasecmp($onu->serialNumber, trim($serialNumber)) === 0) {
                return DriverResult::ok($onu);
            }
        }

        return DriverResult::failure("ONU '{$serialNumber}' tidak ditemukan pada OLT.");
    }

    public function getStatistics(): DriverResult
    {
        $info = $this->readStandardSystemInfo($this->snmp);

        return DriverResult::ok([
            'uptime' => $info->uptime,
            'last_check' => now()->toDateTimeString(),
            'profile' => $this->profile->id,
        ]);
    }

    public function getBandwidthUsage(?int $card = null, ?int $port = null): DriverResult
    {
        if ($this->profile->protocolFor('bandwidth_usage') === null) {
            return $this->unsupportedResult('bandwidth_usage');
        }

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
        if ($this->profile->protocolFor('alarms') === 'cli') {
            $cmdDef = $this->profile->cli['commands']['show_alarms'] ?? null;
            if (!$cmdDef || empty($cmdDef['command'])) {
                return $this->unsupportedResult('alarms');
            }

            $raw = $this->telnet->execute($this->olt, (string) $cmdDef['command'], $this->telnetOptions());
            $rows = ProfileDataMapper::parseCli($raw, (array) ($cmdDef['parser'] ?? []));

            return DriverResult::ok($rows);
        }

        return $this->unsupportedResult('alarms');
    }

    public function getOnuConfig(string $serialNumber): DriverResult
    {
        return $this->unsupportedResult('onu_config');
    }

    public function discoverUnconfiguredOnus(): DriverResult
    {
        if ($this->profile->protocolFor('discover_unconfigured') === 'cli') {
            $cmdDef = $this->profile->cli['commands']['show_unconfigured'] ?? null;
            if (!$cmdDef || empty($cmdDef['command'])) {
                return $this->unsupportedResult('discover_unconfigured');
            }

            $raw = $this->telnet->execute($this->olt, (string) $cmdDef['command'], $this->telnetOptions());
            $rows = ProfileDataMapper::parseCli($raw, (array) ($cmdDef['parser'] ?? []));
            $defaultFrame = $this->profile->defaultFrame();

            $items = [];
            foreach ($rows as $row) {
                $loc = PonLocation::parse((string) ($row['location'] ?? '1/1/1'), $defaultFrame);
                $items[] = [
                    'serial_number' => $row['serial_number'] ?? '',
                    'card' => $loc->slot,
                    'port' => $loc->port,
                    'port_name' => $this->formatPonLocation($loc),
                    'vendor' => $row['vendor'] ?? null,
                    'model' => $row['model'] ?? null,
                ];
            }

            return DriverResult::ok($items);
        }

        return $this->unsupportedResult('discover_unconfigured');
    }

    public function getOltTemperature(): DriverResult
    {
        $def = $this->profile->snmp['oids']['olt_temperature'] ?? null;
        if (!$def || empty($def['oid']) || $this->profile->protocolFor('temperature') === null) {
            return $this->unsupportedResult('temperature');
        }

        $raw = $this->snmp->get($this->olt, (string) $def['oid']);
        $val = ProfileDataMapper::convertNumeric($raw, (array) ($def['unit'] ?? []));

        return $val !== null
            ? DriverResult::ok($val)
            : DriverResult::failure('Nilai temperatur SNMP tidak valid.');
    }

    public function getFanSpeed(): DriverResult
    {
        return $this->unsupportedResult('fan_speed');
    }

    public function getPowerSupplyStatus(): DriverResult
    {
        return $this->unsupportedResult('power_supply');
    }

    /**
     * @return array<string, array{parts: array, value: mixed}>
     */
    protected function walkIndexedTable(array $oidDef, int $maxWalk): array
    {
        $baseOid = (string) $oidDef['oid'];
        $indexFormat = (string) ($oidDef['index_format'] ?? '{slot}.{port}.{onu_id}');
        $rows = $this->snmp->walk($this->olt, $baseOid, $maxWalk);

        $mapped = [];
        foreach ($rows as $fullOid => $value) {
            $parts = ProfileDataMapper::extractIndexParts((string) $fullOid, $baseOid, $indexFormat);
            if (empty($parts) || !isset($parts['_suffix'])) {
                continue;
            }
            $mapped[(string) $parts['_suffix']] = [
                'parts' => $parts,
                'value' => $value,
            ];
        }

        return $mapped;
    }

    protected function telnetOptions(): array
    {
        return array_filter([
            'prompt_regex' => $this->profile->cli['prompt_regex'] ?? null,
            'pagination_command' => $this->profile->cli['pagination_command'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }
}

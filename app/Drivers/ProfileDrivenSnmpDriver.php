<?php

namespace App\Drivers;

use App\Contracts\Olt\SnmpClientInterface;
use App\DataTransferObjects\Olt\DriverCapabilities;
use App\DataTransferObjects\Olt\DriverResult;
use App\DataTransferObjects\Olt\OltProfile;
use App\DataTransferObjects\Olt\OltSystemInfo;
use App\DataTransferObjects\Olt\OnuData;
use App\DataTransferObjects\Olt\PonPortData;
use App\Exceptions\Olt\TimeoutException;
use App\Models\Olt;
use App\Services\Olt\Profiles\ProfileDataMapper;
use App\ValueObjects\Olt\PonLocation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProfileDrivenSnmpDriver extends AbstractModernOltDriver
{
    /** @var list<OnuData>|null */
    protected ?array $batchOnuCache = null;

    /** @var array<string, mixed> */
    protected array $lastPollMeta = [];

    public function __construct(
        Olt $olt,
        OltProfile $profile,
        protected ?SnmpClientInterface $snmp = null,
        protected string $selectionMode = 'auto',
        protected ?string $ambiguityWarning = null
    ) {
        parent::__construct($olt, $profile);
        $this->snmp ??= app(SnmpClientInterface::class);
    }

    public function getCapabilities(): DriverCapabilities
    {
        $writeEnabled = (bool) config('olt.write_enabled', false);
        $p = $this->profile;

        return new DriverCapabilities(
            features: [
                'test_connection' => true,
                'system_info' => $p->protocolFor('system_info') === 'snmp',
                'pon_ports' => $p->protocolFor('pon_ports') === 'snmp',
                'onu_list' => $p->protocolFor('onu_list') === 'snmp' && $p->oid('onu_serial') !== null,
                'onu_details' => $p->protocolFor('onu_details') === 'snmp' && $p->oid('onu_serial') !== null,
                'bandwidth_usage' => $p->protocolFor('bandwidth_usage') === 'snmp',
                'alarms' => $p->protocolFor('alarms') === 'snmp' && $p->oid('alarms') !== null,
                'hardware_monitoring' => $p->protocolFor('hardware_monitoring') === 'snmp'
                    && ($p->oid('hardware_temperature') !== null || $p->oid('hardware_fan_rpm') !== null || $p->oid('hardware_card_cpu') !== null),
                'discover_unconfigured' => $p->protocolFor('discover_unconfigured') === 'snmp' && $p->oid('uncfg_serial') !== null,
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
            source: $p->source,
            selectionMode: $this->selectionMode,
            confidenceSummary: $p->confidenceSummary(),
            ambiguityWarning: $this->ambiguityWarning
        );
    }

    public function testConnection(): DriverResult
    {
        $sysDescr = (string) $this->snmp->get($this->olt, (string) config('olt.standard_oids.sysDescr', '1.3.6.1.2.1.1.1.0'));
        $sysObjectId = (string) $this->snmp->get($this->olt, (string) config('olt.standard_oids.sysObjectID', '1.3.6.1.2.1.1.2.0'));

        return DriverResult::ok([
            'sysDescr' => $sysDescr,
            'sysObjectID' => $sysObjectId,
            'profile' => $this->profile->id,
        ], "Koneksi SNMP berhasil ({$this->profile->name})");
    }

    public function getSystemInfo(): DriverResult
    {
        $sysDescr = (string) $this->snmp->get($this->olt, (string) config('olt.standard_oids.sysDescr', '1.3.6.1.2.1.1.1.0'));
        $sysObjectId = (string) $this->snmp->get($this->olt, (string) config('olt.standard_oids.sysObjectID', '1.3.6.1.2.1.1.2.0'));
        $sysUpTime = (string) $this->snmp->get($this->olt, (string) config('olt.standard_oids.sysUpTime', '1.3.6.1.2.1.1.3.0'));
        $sysName = (string) $this->snmp->get($this->olt, (string) config('olt.standard_oids.sysName', '1.3.6.1.2.1.1.5.0'));

        return DriverResult::ok(new OltSystemInfo(
            description: $sysDescr,
            objectId: $sysObjectId,
            uptime: $sysUpTime,
            name: $sysName ?: $this->olt->nama,
            firmwareVersion: $this->olt->firmware_version
        ));
    }

    public function getPonPorts(): DriverResult
    {
        $maxWalk = (int) config('olt.transport.snmp.max_walk_oids', 2000);
        $ponStatusDef = $this->profile->oid('pon_port_status');
        $defaultFrame = $this->profile->defaultFrame();
        $ports = [];

        if ($ponStatusDef !== null) {
            $baseOid = (string) $ponStatusDef['oid'];
            $rows = $this->snmp->walk($this->olt, $baseOid, $maxWalk);

            foreach ($rows as $oid => $rawStatus) {
                $parts = ProfileDataMapper::extractIndexParts($oid, $baseOid);
                if (count($parts) < 2) {
                    continue;
                }
                $slot = $parts[count($parts) - 2];
                $port = $parts[count($parts) - 1];
                $location = new PonLocation($defaultFrame, $slot, $port);
                $ports[] = new PonPortData(
                    location: $location,
                    portName: $this->formatPonLocation($location),
                    status: $this->profile->mapPonPortStatus($rawStatus)
                );
            }

            return DriverResult::ok($ports);
        }

        // Standard IF-MIB fallback for PON ports (prefers ifName, falls back to ifDescr)
        $ifNames = $this->walkIfPortNames($maxWalk);
        $ifOper = $this->safeWalkOptional((string) config('olt.standard_oids.ifOperStatus', '1.3.6.1.2.1.2.2.1.8'), $maxWalk);
        $operBase = (string) config('olt.standard_oids.ifOperStatus', '1.3.6.1.2.1.2.2.1.8');

        $operByIfIndex = [];
        foreach ($ifOper['rows'] as $oid => $val) {
            $parts = ProfileDataMapper::extractIndexParts($oid, $operBase);
            if (!empty($parts)) {
                $operByIfIndex[$parts[0]] = $val;
            }
        }

        foreach ($ifNames as $ifIndex => $name) {
            $parsed = ProfileDataMapper::parseIfNameSlotPort($name);
            if ($parsed === null) {
                continue;
            }
            $location = new PonLocation($parsed['frame'], $parsed['slot'], $parsed['port']);
            $rawOper = $operByIfIndex[$ifIndex] ?? '4';
            $ports[] = new PonPortData(
                location: $location,
                portName: $this->formatPonLocation($location),
                status: $this->profile->mapPonPortStatus($rawOper),
                extra: ['if_index' => $ifIndex, 'if_name' => $name]
            );
        }

        return DriverResult::ok($ports);
    }

    /**
     * Batch-poll all ONUs in one pass per column (never per-ONU polling).
     * Optional columns (RX, TX, last_down_cause, distance, name, description, model, admin_state)
     * fail gracefully without aborting the entire poll.
     */
    public function pollAllOnus(bool $includeRx = true): DriverResult
    {
        $lockTtl = max(10, (int) config('olt.monitoring.sync_lock_ttl', 120));
        $lock = Cache::lock("olt:poll:{$this->olt->id}", $lockTtl);

        if (!$lock->get()) {
            throw new TimeoutException("OLT {$this->olt->kode_olt} sedang dipoll proses lain (lock sibuk).");
        }

        try {
            return $this->executeBatchPoll($includeRx);
        } finally {
            $lock->release();
        }
    }

    protected function executeBatchPoll(bool $includeRx = true): DriverResult
    {
        $startedAt = microtime(true);
        $serialDef = $this->profile->oid('onu_serial');
        if ($serialDef === null) {
            return $this->unsupportedResult('onu_list');
        }

        $maxWalk = (int) config('olt.transport.snmp.max_walk_oids', 2000);
        $chunkSize = max(1, (int) config('olt.transport.snmp.chunk_size', 250));
        $defaultFrame = $this->profile->defaultFrame();
        $decoder = $this->profile->indexDecoder;
        $usesBitPackedDecoder = !empty($decoder['scheme']) && $decoder['scheme'] !== 'standard';
        $mapViaIfName = (($decoder['port_mapping'] ?? '') === 'map_via_ifname');

        // For .1012 (map_via_ifname), build valid slot/port map from IF-MIB ifName/ifDescr
        // so we NEVER equate raw IF-MIB ifIndex with .1012 ONU table prefix!
        $ifPortMap = [];
        if ($mapViaIfName) {
            foreach ($this->walkIfPortNames($maxWalk) as $ifIndex => $ifName) {
                $parsed = ProfileDataMapper::parseIfNameSlotPort($ifName);
                if ($parsed !== null) {
                    $ifPortMap["{$parsed['slot']}.{$parsed['port']}"] = [
                        'frame' => $parsed['frame'],
                        'slot' => $parsed['slot'],
                        'port' => $parsed['port'],
                        'if_name' => $ifName,
                        'if_index' => $ifIndex,
                    ];
                }
            }
        }

        // Core required column: onu_serial (uses raw=true for octet_hex so 8-byte binary SN is never corrupted)
        $serialBase = (string) $serialDef['oid'];
        $serialIsOctetHex = strtolower((string) ($serialDef['type'] ?? 'string')) === 'octet_hex';
        $serialStripPrefix = isset($serialDef['strip_prefix']) ? (string) $serialDef['strip_prefix'] : null;
        $serialRows = $this->snmp->walk($this->olt, $serialBase, $maxWalk, 0, $serialIsOctetHex);

        // Optional / secondary columns: each failure is isolated
        $optionalFailures = [];
        $rxPollFailed = false;

        $statusByKey = $this->walkColumnIndexed('onu_status', $maxWalk, $decoder, $defaultFrame, $optionalFailures);
        $typeByKey = $this->walkColumnIndexed('onu_type', $maxWalk, $decoder, $defaultFrame, $optionalFailures);
        $nameByKey = $this->walkColumnIndexed('onu_name', $maxWalk, $decoder, $defaultFrame, $optionalFailures);
        $descByKey = $this->walkColumnIndexed('onu_description', $maxWalk, $decoder, $defaultFrame, $optionalFailures);
        $adminByKey = $this->walkColumnIndexed('onu_admin_state', $maxWalk, $decoder, $defaultFrame, $optionalFailures);
        $causeByKey = $this->walkColumnIndexed('onu_last_down_cause', $maxWalk, $decoder, $defaultFrame, $optionalFailures);
        $distByKey = $this->walkColumnIndexed('onu_distance', $maxWalk, $decoder, $defaultFrame, $optionalFailures);

        $rxByKey = [];
        $txByKey = [];
        if ($includeRx) {
            $rxByKey = $this->walkColumnIndexed('onu_rx_power', $maxWalk, $decoder, $defaultFrame, $optionalFailures, true);
            if (array_key_exists('onu_rx_power', $optionalFailures)) {
                $rxPollFailed = true;
            }
            $txByKey = $this->walkColumnIndexed('onu_tx_power', $maxWalk, $decoder, $defaultFrame, $optionalFailures, true);
        }

        $rxDef = $this->profile->oid('onu_rx_power') ?? [];
        $txDef = $this->profile->oid('onu_tx_power') ?? [];
        $adminEnum = (array) ($this->profile->oid('onu_admin_state')['enum'] ?? []);
        $causeEnum = (array) ($this->profile->oid('onu_last_down_cause')['enum'] ?? []);

        $onus = [];
        foreach (array_chunk($serialRows, $chunkSize, true) as $chunk) {
            foreach ($chunk as $fullOid => $rawSerial) {
                $parts = ProfileDataMapper::extractIndexParts($fullOid, $serialBase);
                $coords = $this->resolveCoordinatesFromParts($parts, $decoder, $defaultFrame, $usesBitPackedDecoder);
                if ($coords === null) {
                    continue;
                }

                $frame = $coords['frame'];
                $slot = $coords['slot'];
                $port = $coords['port'];
                $onuId = $coords['onu_id'];

                if ($mapViaIfName && isset($ifPortMap["{$slot}.{$port}"])) {
                    $frame = $ifPortMap["{$slot}.{$port}"]['frame'];
                }

                $serial = $serialIsOctetHex
                    ? ProfileDataMapper::decodeOctetHexSerial($rawSerial, $serialStripPrefix)
                    : ProfileDataMapper::decodeOctetHexSerial($rawSerial, $serialStripPrefix);

                if ($serial === '') {
                    continue;
                }

                $key = "{$slot}.{$port}.{$onuId}";

                $rxPower = null;
                $rxOutOfRange = false;
                if ($includeRx && !$rxPollFailed && array_key_exists($key, $rxByKey)) {
                    $scaled = $this->scaleOpticalPower($rxByKey[$key], $rxDef);
                    $rxPower = $scaled['value'];
                    $rxOutOfRange = $scaled['out_of_range'];
                }

                $txPower = null;
                if ($includeRx && array_key_exists($key, $txByKey)) {
                    $scaledTx = $this->scaleOpticalPower($txByKey[$key], $txDef);
                    $txPower = $scaledTx['value'];
                }

                $rawAdmin = $adminByKey[$key] ?? null;
                $adminState = $rawAdmin !== null ? ($adminEnum[(string) $rawAdmin] ?? (string) $rawAdmin) : null;

                $rawCause = $causeByKey[$key] ?? null;
                $lastDownCause = $rawCause !== null ? ($causeEnum[(string) $rawCause] ?? (string) $rawCause) : null;

                $distance = isset($distByKey[$key]) && is_numeric($distByKey[$key]) ? (int) $distByKey[$key] : null;

                $location = new PonLocation($frame, $slot, $port, $onuId);
                $onus[] = new OnuData(
                    serialNumber: $serial,
                    location: $location,
                    status: $this->profile->mapOnuStatus($statusByKey[$key] ?? 'unknown'),
                    rxPower: $rxPower,
                    txPower: $txPower,
                    vendor: $this->profile->vendor,
                    model: isset($typeByKey[$key]) ? trim((string) $typeByKey[$key]) : null,
                    name: isset($nameByKey[$key]) ? trim((string) $nameByKey[$key]) : null,
                    rxOutOfRange: $rxOutOfRange,
                    lastDownCause: $lastDownCause,
                    description: isset($descByKey[$key]) ? trim((string) $descByKey[$key]) : null,
                    adminState: $adminState,
                    distanceMeters: $distance,
                    extra: [
                        'mapped_via_ifname' => $mapViaIfName ? ($ifPortMap["{$slot}.{$port}"]['if_name'] ?? null) : null,
                        'rx_polled' => $includeRx && !$rxPollFailed,
                    ]
                );
            }
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $this->batchOnuCache = $onus;
        $this->lastPollMeta = [
            'count' => count($onus),
            'profile' => $this->profile->id,
            'duration_ms' => $durationMs,
            'rx_included' => $includeRx,
            'rx_poll_failed' => $rxPollFailed,
            'optional_column_failures' => $optionalFailures,
            'chunk_size' => $chunkSize,
        ];

        Log::info("OLT SNMP batch poll selesai ({$this->olt->kode_olt}, profil {$this->profile->id})", [
            'onu_count' => count($onus),
            'duration_ms' => $durationMs,
            'rx_included' => $includeRx,
            'rx_poll_failed' => $rxPollFailed,
            'optional_failures' => array_keys($optionalFailures),
        ]);

        return DriverResult::ok($onus, 'Batch poll ONU selesai', $this->lastPollMeta);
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

        return DriverResult::failure("ONU dengan SN '{$serialNumber}' tidak ditemukan pada hasil poll.");
    }

    public function discoverUnconfiguredOnus(): DriverResult
    {
        $uncfgSerialDef = $this->profile->oid('uncfg_serial');
        if ($this->profile->protocolFor('discover_unconfigured') !== 'snmp' || $uncfgSerialDef === null) {
            return $this->unsupportedResult('discover_unconfigured');
        }

        $maxWalk = (int) config('olt.transport.snmp.max_walk_oids', 2000);
        $defaultFrame = $this->profile->defaultFrame();
        $decoder = $this->profile->indexDecoder;
        $base = (string) $uncfgSerialDef['oid'];
        $isOctetHex = strtolower((string) ($uncfgSerialDef['type'] ?? 'string')) === 'octet_hex';

        $serialRows = $this->snmp->walk($this->olt, $base, $maxWalk, 0, $isOctetHex);
        $optionalFailures = [];
        $modelRows = $this->walkRawSuffixIndexed('uncfg_model', $maxWalk, $optionalFailures);
        $fwRows = $this->walkRawSuffixIndexed('uncfg_firmware', $maxWalk, $optionalFailures);

        $discovered = [];
        foreach ($serialRows as $oid => $rawSn) {
            $parts = ProfileDataMapper::extractIndexParts($oid, $base);
            if (count($parts) < 2) {
                continue;
            }
            $suffixKey = implode('.', $parts);
            $decoded = ProfileDataMapper::decodeIndex($parts[0], $decoder, $defaultFrame);
            $location = new PonLocation($decoded['frame'], $decoded['slot'], $decoded['port'], $parts[1]);

            $discovered[] = [
                'serial_number' => ProfileDataMapper::decodeOctetHexSerial($rawSn),
                'interface' => $this->formatPonLocation($location),
                'slot' => $decoded['slot'],
                'port' => $decoded['port'],
                'entry' => $parts[1],
                'model' => $modelRows[$suffixKey] ?? null,
                'firmware' => $fwRows[$suffixKey] ?? null,
            ];
        }

        return DriverResult::ok($discovered, 'Discovery unconfigured ONU via SNMP selesai', [
            'count' => count($discovered),
            'optional_failures' => $optionalFailures,
        ]);
    }

    public function getOltTemperature(): DriverResult
    {
        $tempDef = $this->profile->oid('hardware_temperature') ?? $this->profile->oid('olt_temperature');
        if ($tempDef === null) {
            return $this->unsupportedResult('hardware_monitoring');
        }

        $raw = $this->snmp->get($this->olt, (string) $tempDef['oid']);
        $converted = ProfileDataMapper::convertUnit($raw, $tempDef);
        if ($converted === null) {
            return DriverResult::failure('Nilai suhu OLT tidak numerik.');
        }

        return DriverResult::ok($converted, 'Pembacaan suhu OLT selesai', [
            'unit' => is_string($tempDef['unit'] ?? null) ? $tempDef['unit'] : 'C',
        ]);
    }

    public function getFanSpeed(): DriverResult
    {
        $fanDef = $this->profile->oid('hardware_fan_rpm');
        if ($fanDef === null) {
            return $this->unsupportedResult('hardware_monitoring');
        }

        $maxWalk = (int) config('olt.transport.snmp.max_walk_oids', 2000);
        $base = (string) $fanDef['oid'];
        $rows = $this->snmp->walk($this->olt, $base, $maxWalk);
        $fans = [];
        foreach ($rows as $oid => $rpm) {
            $parts = ProfileDataMapper::extractIndexParts($oid, $base);
            $fans[] = [
                'index' => $parts[0] ?? count($fans),
                'rpm' => is_numeric($rpm) ? (int) $rpm : null,
            ];
        }

        return DriverResult::ok(['fans' => $fans, 'unit' => (string) ($fanDef['unit'] ?? 'RPM')]);
    }

    public function getPowerSupplyStatus(): DriverResult
    {
        return $this->unsupportedResult('hardware_monitoring');
    }

    public function getHardwareHealth(): DriverResult
    {
        if (!$this->getCapabilities()->supports('hardware_monitoring') && $this->profile->oid('hardware_card_type') === null) {
            return $this->unsupportedResult('hardware_monitoring');
        }

        $maxWalk = (int) config('olt.transport.snmp.max_walk_oids', 2000);
        $health = [
            'temperature' => null,
            'fans' => [],
            'cards' => [],
            'verified' => $this->profile->verified,
        ];
        $failures = [];

        if ($this->profile->oid('hardware_temperature') !== null || $this->profile->oid('olt_temperature') !== null) {
            try {
                $res = $this->getOltTemperature();
                if ($res->success && is_numeric($res->data)) {
                    $health['temperature'] = (float) $res->data;
                }
            } catch (Throwable $e) {
                $failures['hardware_temperature'] = $e->getMessage();
            }
        }

        if ($this->profile->oid('hardware_fan_rpm') !== null) {
            try {
                $res = $this->getFanSpeed();
                if ($res->success) {
                    $health['fans'] = $res->data['fans'] ?? [];
                }
            } catch (Throwable $e) {
                $failures['hardware_fan_rpm'] = $e->getMessage();
            }
        }

        $cpuRows = $this->walkRawSuffixIndexed('hardware_card_cpu', $maxWalk, $failures);
        $memRows = $this->walkRawSuffixIndexed('hardware_card_mem', $maxWalk, $failures);
        $typeRows = $this->walkRawSuffixIndexed('hardware_card_type', $maxWalk, $failures);

        $cardKeys = array_values(array_unique(array_merge(array_keys($cpuRows), array_keys($memRows), array_keys($typeRows))));
        foreach ($cardKeys as $slotKey) {
            $health['cards'][$slotKey] = [
                'slot_key' => $slotKey,
                'type' => $typeRows[$slotKey] ?? null,
                'cpu_pct' => isset($cpuRows[$slotKey]) && is_numeric($cpuRows[$slotKey]) ? (int) $cpuRows[$slotKey] : null,
                'mem_pct' => isset($memRows[$slotKey]) && is_numeric($memRows[$slotKey]) ? (int) $memRows[$slotKey] : null,
            ];
        }

        return DriverResult::ok($health, 'Pembacaan hardware OLT selesai', ['optional_failures' => $failures]);
    }

    public function getStatistics(): DriverResult
    {
        return DriverResult::ok([
            'last_check' => now()->toDateTimeString(),
            'profile' => $this->profile->id,
            'last_poll' => $this->lastPollMeta,
        ]);
    }

    public function getBandwidthUsage(?int $card = null, ?int $port = null): DriverResult
    {
        $generic = new GenericSnmpDriver($this->olt, $this->snmp);

        return $generic->getBandwidthUsage($card, $port);
    }

    public function getAlarms(): DriverResult
    {
        $alarmDef = $this->profile->oid('alarms');
        if ($alarmDef === null) {
            return $this->unsupportedResult('alarms');
        }

        $rows = $this->snmp->walk($this->olt, (string) $alarmDef['oid'], (int) config('olt.transport.snmp.max_walk_oids', 2000));

        return DriverResult::ok(array_values($rows));
    }

    public function getOnuConfig(string $serialNumber): DriverResult
    {
        return $this->unsupportedResult('onu_config');
    }

    /**
     * Walk an optional profile OID column and index results by "{slot}.{port}.{onu_id}".
     *
     * @param array<string, string> $optionalFailures
     * @return array<string, mixed>
     */
    protected function walkColumnIndexed(
        string $oidKey,
        int $maxWalk,
        array $defaultDecoder,
        int $defaultFrame,
        array &$optionalFailures,
        bool $allowTrailingOnuPort = false
    ): array {
        $def = $this->profile->oid($oidKey);
        if ($def === null) {
            return [];
        }

        $baseOid = (string) $def['oid'];
        $isRaw = strtolower((string) ($def['type'] ?? 'string')) === 'octet_hex';
        $effectiveDecoder = !empty($def['index_decoder_override'])
            ? ['scheme' => (string) $def['index_decoder_override']]
            : $defaultDecoder;
        $usesBitPacked = !empty($effectiveDecoder['scheme']) && $effectiveDecoder['scheme'] !== 'standard';

        try {
            $rows = $this->snmp->walk($this->olt, $baseOid, $maxWalk, 0, $isRaw);
        } catch (Throwable $e) {
            $optionalFailures[$oidKey] = $e->getMessage();
            Log::warning("OLT {$this->olt->kode_olt}: walk kolom opsional '{$oidKey}' gagal (dilanjutkan): {$e->getMessage()}");

            return [];
        }

        $indexed = [];
        foreach ($rows as $oid => $val) {
            $parts = ProfileDataMapper::extractIndexParts($oid, $baseOid);
            $coords = $this->resolveCoordinatesFromParts($parts, $effectiveDecoder, $defaultFrame, $usesBitPacked, $allowTrailingOnuPort);
            if ($coords === null) {
                continue;
            }
            $indexed["{$coords['slot']}.{$coords['port']}.{$coords['onu_id']}"] = $val;
        }

        return $indexed;
    }

    /**
     * @param array<string, string> $failures
     * @return array<string, mixed>
     */
    protected function walkRawSuffixIndexed(string $oidKey, int $maxWalk, array &$failures): array
    {
        $def = $this->profile->oid($oidKey);
        if ($def === null) {
            return [];
        }

        $base = (string) $def['oid'];
        try {
            $rows = $this->snmp->walk($this->olt, $base, $maxWalk);
        } catch (Throwable $e) {
            $failures[$oidKey] = $e->getMessage();
            return [];
        }

        $out = [];
        foreach ($rows as $oid => $val) {
            $parts = ProfileDataMapper::extractIndexParts($oid, $base);
            if (!empty($parts)) {
                $out[implode('.', $parts)] = $val;
            }
        }

        return $out;
    }

    /**
     * @param list<int> $parts
     * @return array{frame: int, slot: int, port: int, onu_id: int}|null
     */
    protected function resolveCoordinatesFromParts(
        array $parts,
        array $decoder,
        int $defaultFrame,
        bool $usesBitPackedDecoder,
        bool $allowTrailingOnuPort = false
    ): ?array {
        if ($usesBitPackedDecoder) {
            // Bit-packed index: {ifIndex}.{onuId} or {ifIndex}.{onuId}.{onuPort}
            if (count($parts) < 2) {
                return null;
            }
            $ifIndex = $parts[0];
            $onuId = $parts[1];
            $decoded = ProfileDataMapper::decodeIndex($ifIndex, $decoder, $defaultFrame);

            return [
                'frame' => $decoded['frame'],
                'slot' => $decoded['slot'],
                'port' => $decoded['port'],
                'onu_id' => $onuId,
            ];
        }

        // Standard 3-part index: {slot}.{port}.{onu_id}
        if (count($parts) < 3) {
            return null;
        }

        if ($allowTrailingOnuPort && count($parts) >= 4) {
            return [
                'frame' => $defaultFrame,
                'slot' => $parts[count($parts) - 4],
                'port' => $parts[count($parts) - 3],
                'onu_id' => $parts[count($parts) - 2],
            ];
        }

        return [
            'frame' => $defaultFrame,
            'slot' => $parts[count($parts) - 3],
            'port' => $parts[count($parts) - 2],
            'onu_id' => $parts[count($parts) - 1],
        ];
    }

    /**
     * @return array{value: ?float, out_of_range: bool, sentinel: bool}
     */
    protected function scaleOpticalPower(mixed $raw, array $oidDef): array
    {
        if (!empty($oidDef['scale_strategy']) || !empty($this->profile->rxScale['strategy'])) {
            $scaleConfig = array_merge($this->profile->rxScale, [
                'strategy' => $oidDef['scale_strategy'] ?? ($this->profile->rxScale['strategy'] ?? 'linear_0_002_minus_30'),
            ]);

            return ProfileDataMapper::scaleRxPower($raw, $scaleConfig);
        }

        $converted = ProfileDataMapper::convertUnit($raw, $oidDef);
        if ($converted === null) {
            return ['value' => null, 'out_of_range' => false, 'sentinel' => true];
        }

        if ($converted < -40.0 || $converted > 10.0) {
            return ['value' => null, 'out_of_range' => true, 'sentinel' => false];
        }

        return ['value' => $converted, 'out_of_range' => false, 'sentinel' => false];
    }

    /**
     * Walk IF-MIB ifName (falling back to ifDescr) to get [ifIndex => name].
     *
     * @return array<int, string>
     */
    protected function walkIfPortNames(int $maxWalk): array
    {
        $ifNameOid = (string) config('olt.standard_oids.ifName', '1.3.6.1.2.1.31.1.1.1.1');
        $res = $this->safeWalkOptional($ifNameOid, $maxWalk);
        $base = $ifNameOid;

        if (empty($res['rows'])) {
            $ifDescrOid = (string) config('olt.standard_oids.ifDescr', '1.3.6.1.2.1.2.2.1.2');
            $res = $this->safeWalkOptional($ifDescrOid, $maxWalk);
            $base = $ifDescrOid;
        }

        $map = [];
        foreach ($res['rows'] as $oid => $name) {
            $parts = ProfileDataMapper::extractIndexParts($oid, $base);
            if (!empty($parts)) {
                $map[$parts[0]] = trim((string) $name);
            }
        }

        return $map;
    }

    /**
     * @return array{rows: array<string, mixed>, error: ?string}
     */
    protected function safeWalkOptional(string $oid, int $maxWalk): array
    {
        try {
            return ['rows' => $this->snmp->walk($this->olt, $oid, $maxWalk), 'error' => null];
        } catch (Throwable $e) {
            return ['rows' => [], 'error' => $e->getMessage()];
        }
    }
}

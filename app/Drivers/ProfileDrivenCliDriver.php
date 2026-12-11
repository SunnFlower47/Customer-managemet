<?php

namespace App\Drivers;

use App\Contracts\Olt\SshClientInterface;
use App\Contracts\Olt\TelnetClientInterface;
use App\DataTransferObjects\Olt\DriverCapabilities;
use App\DataTransferObjects\Olt\DriverResult;
use App\DataTransferObjects\Olt\OltProfile;
use App\DataTransferObjects\Olt\OltSystemInfo;
use App\DataTransferObjects\Olt\OnuData;
use App\DataTransferObjects\Olt\PonPortData;
use App\Models\Olt;
use App\Services\Olt\Profiles\ProfileDataMapper;
use App\ValueObjects\Olt\PonLocation;

class ProfileDrivenCliDriver extends AbstractModernOltDriver
{
    /** @var list<OnuData>|null */
    protected ?array $batchOnuCache = null;

    public function __construct(
        Olt $olt,
        OltProfile $profile,
        protected ?TelnetClientInterface $telnet = null,
        protected ?SshClientInterface $ssh = null,
        protected string $selectionMode = 'auto',
        protected ?string $ambiguityWarning = null
    ) {
        parent::__construct($olt, $profile);
        $this->telnet ??= app(TelnetClientInterface::class);
        $this->ssh ??= app(SshClientInterface::class);
    }

    public function getCapabilities(): DriverCapabilities
    {
        $writeEnabled = (bool) config('olt.write_enabled', false);
        $commands = (array) ($this->profile->cli['commands'] ?? []);
        $p = $this->profile;

        return new DriverCapabilities(
            features: [
                'test_connection' => true,
                'system_info' => !empty($commands['show_version']),
                'pon_ports' => !empty($commands['show_pon_ports']),
                'onu_list' => !empty($commands['show_onu_list']),
                'onu_details' => !empty($commands['show_onu_list']) || !empty($commands['show_onu_detail_info']),
                'bandwidth_usage' => false,
                'alarms' => !empty($commands['show_alarms']),
                'hardware_monitoring' => !empty($commands['show_fan']) || !empty($commands['show_processor']) || !empty($commands['show_card']),
                'discover_unconfigured' => !empty($commands['show_unconfigured']),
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
        $cmdDef = $this->profile->cli['commands']['show_version'] ?? null;
        if (!$cmdDef || empty($cmdDef['command'])) {
            return $this->unsupportedResult('test_connection');
        }

        $raw = $this->runCliCommand((string) $cmdDef['command']);

        return DriverResult::ok(['output' => $raw], "Koneksi CLI berhasil ({$this->profile->name})");
    }

    public function getSystemInfo(): DriverResult
    {
        $cmdDef = $this->profile->cli['commands']['show_version'] ?? null;
        if (!$cmdDef || empty($cmdDef['command'])) {
            return $this->unsupportedResult('system_info');
        }

        $raw = $this->runCliCommand((string) $cmdDef['command']);
        $parsed = ProfileDataMapper::parseCli($raw, (array) ($cmdDef['parser'] ?? []));

        return DriverResult::ok(new OltSystemInfo(
            description: $raw,
            name: $this->olt->nama,
            firmwareVersion: $parsed['firmware'] ?? $this->olt->firmware_version,
            extra: $parsed
        ));
    }

    public function getPonPorts(): DriverResult
    {
        $cmdDef = $this->profile->cli['commands']['show_pon_ports'] ?? null;
        if (!$cmdDef || empty($cmdDef['command'])) {
            return $this->unsupportedResult('pon_ports');
        }

        $raw = $this->runCliCommand((string) $cmdDef['command']);
        $rows = ProfileDataMapper::parseCli($raw, (array) ($cmdDef['parser'] ?? []));
        $defaultFrame = $this->profile->defaultFrame();

        $ports = [];
        foreach ($rows as $row) {
            $location = PonLocation::parse((string) ($row['location'] ?? '1/1/1'), $defaultFrame);
            $ports[] = new PonPortData(
                location: $location,
                portName: $this->formatPonLocation($location),
                status: $this->profile->mapPonPortStatus($row['status'] ?? 'unknown'),
                onuCount: (int) ($row['onu_count'] ?? 0)
            );
        }

        return DriverResult::ok($ports);
    }

    public function pollAllOnus(): DriverResult
    {
        $cmdDef = $this->profile->cli['commands']['show_onu_list'] ?? null;
        if (!$cmdDef || empty($cmdDef['command'])) {
            return $this->unsupportedResult('onu_list');
        }

        $raw = $this->runCliCommand((string) $cmdDef['command']);
        $rows = ProfileDataMapper::parseCli($raw, (array) ($cmdDef['parser'] ?? []));
        $defaultFrame = $this->profile->defaultFrame();

        $onus = [];
        foreach ($rows as $row) {
            $serial = trim((string) ($row['serial_number'] ?? ''));
            if ($serial === '') {
                continue;
            }

            $location = PonLocation::parse((string) ($row['location'] ?? '1/1/1:1'), $defaultFrame);
            $rx = isset($row['rx_power']) && is_numeric($row['rx_power']) ? (float) $row['rx_power'] : null;

            $onus[] = new OnuData(
                serialNumber: $serial,
                location: $location,
                status: $this->profile->mapOnuStatus($row['status'] ?? 'unknown'),
                rxPower: $rx,
                vendor: $this->profile->vendor
            );
        }

        $this->batchOnuCache = $onus;

        return DriverResult::ok($onus, 'Batch poll CLI selesai', ['count' => count($onus)]);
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

        return DriverResult::failure("ONU '{$serialNumber}' tidak ditemukan di CLI.");
    }

    public function getStatistics(): DriverResult
    {
        return DriverResult::ok(['last_check' => now()->toDateTimeString(), 'profile' => $this->profile->id]);
    }

    public function getBandwidthUsage(?int $card = null, ?int $port = null): DriverResult
    {
        return $this->unsupportedResult('bandwidth_usage');
    }

    public function getAlarms(): DriverResult
    {
        $cmdDef = $this->profile->cli['commands']['show_alarms'] ?? null;
        if (!$cmdDef || empty($cmdDef['command'])) {
            return $this->unsupportedResult('alarms');
        }

        $raw = $this->runCliCommand((string) $cmdDef['command']);

        return DriverResult::ok(ProfileDataMapper::parseCli($raw, (array) ($cmdDef['parser'] ?? [])));
    }

    public function getOnuConfig(string $serialNumber): DriverResult
    {
        return $this->unsupportedResult('onu_config');
    }

    /**
     * Execute a read-only CLI command declared in the profile and return parsed rows + unparsed_lines.
     *
     * @param array<string, string> $params
     */
    public function runProfileCommand(string $commandKey, array $params = []): DriverResult
    {
        $cmdDef = $this->profile->cli['commands'][$commandKey] ?? null;
        if (!$cmdDef || empty($cmdDef['command'])) {
            return $this->unsupportedResult($commandKey);
        }

        $command = (string) $cmdDef['command'];
        foreach ($params as $key => $value) {
            if (!preg_match('/^[A-Za-z0-9_\/:\.\-]+$/', $value)) {
                return DriverResult::failure("Parameter CLI '{$key}' mengandung karakter tidak valid.");
            }
            $command = str_replace('{' . $key . '}', $value, $command);
        }

        $raw = $this->runCliCommand($command);
        $parsed = ProfileDataMapper::parseCliWithUnparsed($raw, (array) ($cmdDef['parser'] ?? []));

        return DriverResult::ok([
            'command' => $command,
            'rows' => $parsed['rows'],
            'unparsed_lines' => $parsed['unparsed_lines'],
            'raw' => $raw,
        ]);
    }

    public function getFanSpeed(): DriverResult
    {
        $res = $this->runProfileCommand('show_fan');
        if (!$res->success) {
            return $res;
        }

        return DriverResult::ok([
            'fans' => $res->data['rows'],
            'unparsed_lines' => $res->data['unparsed_lines'],
            'unit' => '%',
        ]);
    }

    public function getHardwareHealth(): DriverResult
    {
        $health = ['fans' => [], 'processors' => [], 'unparsed_lines' => [], 'verified' => $this->profile->verified];
        $hasAny = false;

        $fanRes = $this->runProfileCommand('show_fan');
        if ($fanRes->success) {
            $hasAny = true;
            $health['fans'] = $fanRes->data['rows'];
            $health['unparsed_lines']['show_fan'] = $fanRes->data['unparsed_lines'];
        }

        $procRes = $this->runProfileCommand('show_processor');
        if ($procRes->success) {
            $hasAny = true;
            $health['processors'] = $procRes->data['rows'];
            $health['unparsed_lines']['show_processor'] = $procRes->data['unparsed_lines'];
        }

        if (!$hasAny) {
            return $this->unsupportedResult('hardware_monitoring');
        }

        return DriverResult::ok($health, 'Pembacaan hardware CLI selesai');
    }

    public function discoverUnconfiguredOnus(): DriverResult
    {
        $cmdDef = $this->profile->cli['commands']['show_unconfigured'] ?? null;
        if (!$cmdDef || empty($cmdDef['command'])) {
            return $this->unsupportedResult('discover_unconfigured');
        }

        $raw = $this->runCliCommand((string) $cmdDef['command']);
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
            ];
        }

        return DriverResult::ok($items);
    }

    public function getOltTemperature(): DriverResult
    {
        return $this->unsupportedResult('temperature');
    }

    public function getPowerSupplyStatus(): DriverResult
    {
        return $this->unsupportedResult('power_supply');
    }

    protected function runCliCommand(string $command): string
    {
        $options = array_filter([
            'prompt_regex' => $this->profile->cli['prompt_regex'] ?? null,
            'pagination_command' => $this->profile->cli['pagination_command'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        if (strtolower((string) $this->olt->connection_type) === 'ssh') {
            return $this->ssh->execute($this->olt, $command, $options);
        }

        return $this->telnet->execute($this->olt, $command, $options);
    }
}

<?php

namespace App\Drivers;

use App\DataTransferObjects\Olt\DriverCapabilities;
use App\DataTransferObjects\Olt\DriverResult;
use App\DataTransferObjects\Olt\OltProfile;
use App\DataTransferObjects\Olt\OltSystemInfo;
use App\DataTransferObjects\Olt\OnuData;
use App\DataTransferObjects\Olt\PonPortData;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\OnuService;
use App\Services\Olt\Profiles\OltProfileRegistry;
use App\ValueObjects\Olt\PonLocation;
use Illuminate\Support\Str;

/**
 * Simulation OLT Driver driven by a profile + mock dataset (only for OLT_MOCK_MODE=true in non-production).
 */
class MockOltDriver extends AbstractModernOltDriver
{
    /** @var list<OnuData> */
    protected array $dataset = [];

    public function __construct(Olt $olt, ?OltProfile $profile = null)
    {
        if ($profile === null && !app()->isProduction()) {
            $profile = app(OltProfileRegistry::class)->findById('demo_fake', includeFake: true);
        }

        parent::__construct($olt, $profile ?? $this->fallbackSimulationProfile());
        $this->initializeDataset();
    }

    protected function fallbackSimulationProfile(): OltProfile
    {
        return OltProfile::fromArray([
            'id' => 'simulation_mock',
            'name' => 'Simulation Dataset Profile',
            'vendor' => strtoupper((string) ($this->olt->vendor ?: 'MOCK')),
            'family' => 'SIMULATION',
            'models' => ['*'],
            'firmware_range' => '*',
            'verified' => false,
            'is_fake' => true,
            'source' => 'simulation:dataset',
            'protocols' => [
                'system_info' => 'mock',
                'pon_ports' => 'mock',
                'onu_list' => 'mock',
                'onu_details' => 'mock',
                'bandwidth_usage' => 'mock',
                'alarms' => 'mock',
                'temperature' => 'mock',
                'discover_unconfigured' => 'mock',
            ],
            'port_format' => [
                'pon_template' => 'pon-{frame}/{slot}/{port}',
                'onu_template' => 'pon-{frame}/{slot}/{port}:{onu_id}',
                'default_frame' => 1,
            ],
        ]);
    }

    protected function initializeDataset(): void
    {
        $this->dataset = [
            new OnuData(
                serialNumber: 'DEMO00010001',
                location: new PonLocation(1, 1, 1, 1),
                status: 'online',
                rxPower: -21.40,
                oltRxPower: -22.10,
                txPower: 2.40,
                macAddress: '02:00:00:00:01:01',
                vendor: $this->profile->vendor,
                model: 'SIM-ONT-1',
                distance: 1100,
                uptimeSeconds: 86400,
                ipAddress: '192.0.2.10'
            ),
            new OnuData(
                serialNumber: 'DEMO00010002',
                location: new PonLocation(1, 1, 1, 2),
                status: 'online',
                rxPower: -18.85,
                oltRxPower: -19.20,
                txPower: 2.25,
                macAddress: '02:00:00:00:01:02',
                vendor: $this->profile->vendor,
                model: 'SIM-ONT-1',
                distance: 920,
                uptimeSeconds: 43200,
                ipAddress: '192.0.2.11'
            ),
            new OnuData(
                serialNumber: 'DEMO00010003',
                location: new PonLocation(1, 1, 2, 1),
                status: 'los',
                rxPower: null,
                txPower: null,
                macAddress: '02:00:00:00:02:01',
                vendor: $this->profile->vendor,
                model: 'SIM-ONT-2',
                distance: null,
                uptimeSeconds: 0
            ),
            new OnuData(
                serialNumber: 'DEMO00010004',
                location: new PonLocation(1, 1, 2, 2),
                status: 'offline',
                rxPower: -28.90,
                txPower: null,
                macAddress: '02:00:00:00:02:02',
                vendor: $this->profile->vendor,
                model: 'SIM-ONT-2',
                distance: 1500,
                uptimeSeconds: 0
            ),
        ];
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
                'discover_unconfigured' => true,
                'provision_onu' => $writeEnabled,
                'reboot_onu' => $writeEnabled,
                'unregister_onu' => $writeEnabled,
                'apply_service_config' => $writeEnabled,
            ],
            profileId: $this->profile->id,
            profileName: $this->profile->name,
            verified: false,
            limited: false,
            experimental: true,
            isMock: true,
            source: $this->profile->source
        );
    }

    public function testConnection(): DriverResult
    {
        return DriverResult::ok([
            'profile' => $this->profile->id,
            'mode' => 'simulation',
        ], "Koneksi simulasi berhasil ({$this->profile->name})");
    }

    public function getSystemInfo(): DriverResult
    {
        return DriverResult::ok(new OltSystemInfo(
            description: "Simulation OLT ({$this->profile->name}) - {$this->olt->nama}",
            objectId: (string) ($this->profile->match['sys_object_id_prefix'] ?? null),
            uptime: '12 days, 04:15:00',
            name: $this->olt->nama,
            firmwareVersion: $this->olt->firmware_version ?? 'Sim-v1.0',
            hardwareVersion: 'Sim-HW-1',
            serialNumber: 'SIM-' . strtoupper(Str::random(6))
        ));
    }

    public function getPonPorts(): DriverResult
    {
        $p1 = new PonLocation(1, 1, 1);
        $p2 = new PonLocation(1, 1, 2);

        return DriverResult::ok([
            new PonPortData($p1, $this->formatPonLocation($p1), 'up', 2, -20.1, 3.1, 'Simulasi PON 1/1'),
            new PonPortData($p2, $this->formatPonLocation($p2), 'up', 2, -24.5, 2.9, 'Simulasi PON 1/2'),
        ]);
    }

    public function pollAllOnus(): DriverResult
    {
        return DriverResult::ok($this->dataset, 'Simulasi batch poll ONU');
    }

    public function getOnuList(int $card, int $port): DriverResult
    {
        $filtered = array_values(array_filter(
            $this->dataset,
            fn (OnuData $onu) => $onu->location->slot === $card && $onu->location->port === $port
        ));

        return DriverResult::ok($filtered);
    }

    public function getOnuDetails(string $serialNumber): DriverResult
    {
        foreach ($this->dataset as $onu) {
            if (strcasecmp($onu->serialNumber, $serialNumber) === 0) {
                return DriverResult::ok($onu);
            }
        }

        $dbOnu = Onu::where('serial_number', $serialNumber)->first();
        if ($dbOnu) {
            return DriverResult::ok(new OnuData(
                serialNumber: $dbOnu->serial_number,
                location: PonLocation::fromCardPort((int) ($dbOnu->card ?? 1), (int) ($dbOnu->port ?? 1), $dbOnu->onu_id),
                status: $dbOnu->status ?? 'unknown',
                rxPower: $dbOnu->rx_power !== null ? (float) $dbOnu->rx_power : null,
                txPower: $dbOnu->tx_power !== null ? (float) $dbOnu->tx_power : null
            ));
        }

        return DriverResult::failure("ONU '{$serialNumber}' tidak ditemukan dalam dataset simulasi.");
    }

    public function getStatistics(): DriverResult
    {
        return DriverResult::ok([
            'uptime' => '12 days, 04:15:00',
            'cpu_usage' => 18.5,
            'memory_usage' => 42.0,
            'mode' => 'simulation',
        ]);
    }

    public function getBandwidthUsage(?int $card = null, ?int $port = null): DriverResult
    {
        return DriverResult::ok([
            ['port' => 'pon-1/1/1', 'download' => 125000, 'upload' => 42000, 'status' => 'up'],
        ]);
    }

    public function getAlarms(): DriverResult
    {
        return DriverResult::ok([
            [
                'severity' => 'warning',
                'location' => 'pon-1/1/2:1',
                'message' => 'Simulasi alarm LOS pada ONU DEMO00010003',
            ],
        ]);
    }

    public function getOnuConfig(string $serialNumber): DriverResult
    {
        return DriverResult::ok([
            'serial_number' => $serialNumber,
            'services' => [],
            'simulation' => true,
        ]);
    }

    public function discoverUnconfiguredOnus(): DriverResult
    {
        return DriverResult::ok([
            [
                'serial_number' => 'DEMONEW90001',
                'card' => 1,
                'port' => 1,
                'port_name' => $this->formatPonLocation(new PonLocation(1, 1, 1)),
                'vendor' => $this->profile->vendor,
                'model' => 'SIM-ONT-NEW',
                'signal' => -20.5,
            ],
        ]);
    }

    public function getOltTemperature(): DriverResult
    {
        return DriverResult::ok(41.5);
    }

    public function getFanSpeed(): DriverResult
    {
        return DriverResult::ok(['fan1' => 3100, 'fan2' => 3050]);
    }

    public function getPowerSupplyStatus(): DriverResult
    {
        return DriverResult::ok(['status' => 'normal', 'voltage' => 48.1]);
    }

    protected function guardWriteOperation(string $feature): DriverResult
    {
        if (!config('olt.write_enabled', false)) {
            return DriverResult::unsupported(
                $feature,
                'Tidak didukung perangkat ini (OLT_WRITE_ENABLED=false)'
            );
        }

        return DriverResult::ok(['simulated' => true], "Simulasi aksi '{$feature}' berhasil (OLT_WRITE_ENABLED=true).");
    }

    public function applyServiceConfig(Onu $onu, OnuService $service, array $payload = []): DriverResult
    {
        return $this->guardWriteOperation('apply_service_config');
    }
}

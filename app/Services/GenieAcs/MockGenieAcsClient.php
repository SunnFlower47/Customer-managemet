<?php

namespace App\Services\GenieAcs;

use App\Contracts\GenieAcsClientInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MockGenieAcsClient implements GenieAcsClientInterface
{
    private const CACHE_KEY = 'genieacs_mock_devices_v1';

    public function isMock(): bool
    {
        return true;
    }

    public function ping(): array
    {
        $devices = $this->loadDevices();

        return [
            'ok' => true,
            'mode' => 'mock',
            'status' => 200,
            'device_count' => count($devices),
            'message' => 'Mode Simulasi (GENIEACS_MOCK_MODE=true) aktif dengan ' . count($devices) . ' perangkat ONT simulasi.',
            'latency_ms' => 4,
        ];
    }

    public function listDevices(array $query = [], ?array $projection = null, int $limit = 1000): array
    {
        $devices = array_values($this->loadDevices());

        if (isset($query['_id'])) {
            $targetId = (string) $query['_id'];
            $devices = array_values(array_filter($devices, fn (array $d) => ($d['_id'] ?? '') === $targetId));
        }

        return array_slice($devices, 0, max(1, $limit));
    }

    public function getDevice(string $deviceId): ?array
    {
        $devices = $this->loadDevices();

        return $devices[$deviceId] ?? null;
    }

    public function createTask(string $deviceId, array $task, bool $connectionRequest = true): array
    {
        $devices = $this->loadDevices();
        if (!isset($devices[$deviceId])) {
            return [
                'ok' => false,
                'status' => 'failed',
                'http_status' => 404,
                'task_id' => null,
                'message' => "Perangkat simulasi {$deviceId} tidak ditemukan.",
                'raw' => null,
            ];
        }

        $taskId = 'mock-' . Str::lower(Str::random(10));
        $taskName = (string) ($task['name'] ?? 'unknown');

        if ($taskName === 'setParameterValues' && is_array($task['parameterValues'] ?? null)) {
            foreach ($task['parameterValues'] as $entry) {
                if (is_array($entry) && isset($entry[0])) {
                    $this->applyMockPathValue($devices[$deviceId], (string) $entry[0], $entry[1] ?? null);
                }
            }
            $devices[$deviceId]['_lastInform'] = now()->toIso8601String();
            $this->saveDevices($devices);
        } elseif ($taskName === 'refreshObject') {
            $devices[$deviceId]['_lastInform'] = now()->toIso8601String();
            $this->saveDevices($devices);
        } elseif ($taskName === 'reboot') {
            $devices[$deviceId]['_lastInform'] = now()->toIso8601String();
            $this->saveDevices($devices);
        }

        return [
            'ok' => true,
            'status' => $connectionRequest ? 'executed' : 'queued',
            'http_status' => $connectionRequest ? 200 : 202,
            'task_id' => $taskId,
            'message' => $connectionRequest
                ? '[SIMULASI] Perintah berhasil dieksekusi oleh ONT mock.'
                : '[SIMULASI] Perintah masuk antrean ONT mock.',
            'raw' => ['_id' => $taskId, 'name' => $taskName, 'device' => $deviceId],
        ];
    }

    public function listTasks(string $deviceId): array
    {
        return [];
    }

    public function deleteTask(string $taskId): bool
    {
        return true;
    }

    public static function resetMockState(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function loadDevices(): array
    {
        if (app()->runningUnitTests()) {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
            $defaults = $this->defaultDevices();
            Cache::put(self::CACHE_KEY, $defaults, 600);

            return $defaults;
        }

        return Cache::remember(self::CACHE_KEY, 3600, fn () => $this->defaultDevices());
    }

    /**
     * @param  array<string, array<string, mixed>>  $devices
     */
    protected function saveDevices(array $devices): void
    {
        Cache::put(self::CACHE_KEY, $devices, 3600);
    }

    /**
     * Apply a dotted parameter update into mock device tree.
     *
     * @param  array<string, mixed>  $device
     */
    protected function applyMockPathValue(array &$device, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $cursor = &$device;

        foreach ($segments as $index => $segment) {
            $isLast = $index === count($segments) - 1;
            if ($isLast) {
                $cursor[$segment] = ['_value' => $value, '_type' => is_bool($value) ? 'xsd:boolean' : 'xsd:string'];
                return;
            }

            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }
            $cursor = &$cursor[$segment];
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function defaultDevices(): array
    {
        $now = now();

        return [
            '00259E-F670L-ZTEGDM000201' => [
                '_id' => '00259E-F670L-ZTEGDM000201',
                '_lastInform' => $now->copy()->subMinutes(2)->toIso8601String(),
                '_deviceId' => [
                    '_Manufacturer' => 'ZTE',
                    '_OUI' => '00259E',
                    '_ProductClass' => 'F670L',
                    '_SerialNumber' => 'ZTEGDM000201',
                ],
                '_tags' => ['MOCK', 'GPON'],
                'VirtualParameters' => [
                    'RXPower' => ['_value' => -19.05],
                    'pppoeUsername' => ['_value' => 'demo_agus@pusat'],
                    'pppoeIP' => ['_value' => '10.10.1.12'],
                ],
                'InternetGatewayDevice' => [
                    'DeviceInfo' => [
                        'Manufacturer' => ['_value' => 'ZTE'],
                        'ModelName' => ['_value' => 'F670L'],
                        'SoftwareVersion' => ['_value' => 'V1.1.20P3T2'],
                        'UpTime' => ['_value' => 172840],
                    ],
                    'WANDevice' => [
                        '1' => [
                            'WANConnectionDevice' => [
                                '1' => [
                                    'WANPPPConnection' => [
                                        '1' => [
                                            'Username' => ['_value' => 'demo_agus@pusat'],
                                            'ExternalIPAddress' => ['_value' => '10.10.1.12'],
                                            'ConnectionStatus' => ['_value' => 'Connected'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'LANDevice' => [
                        '1' => [
                            'WLANConfiguration' => [
                                '1' => [
                                    'Enable' => ['_value' => true],
                                    'SSID' => ['_value' => 'ANDRINET-AGUS-2.4G'],
                                    'Standard' => ['_value' => 'n'],
                                    'Channel' => ['_value' => 6],
                                    'BeaconType' => ['_value' => '11i'],
                                    'TotalAssociations' => ['_value' => 3],
                                    'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => '']]],
                                ],
                                '5' => [
                                    'Enable' => ['_value' => true],
                                    'SSID' => ['_value' => 'ANDRINET-AGUS-5G'],
                                    'Standard' => ['_value' => 'ac'],
                                    'Channel' => ['_value' => 36],
                                    'BeaconType' => ['_value' => '11i'],
                                    'TotalAssociations' => ['_value' => 1],
                                    'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => '']]],
                                ],
                            ],
                            'Hosts' => [
                                'Host' => [
                                    '1' => [
                                        'HostName' => ['_value' => 'Redmi-Note-13'],
                                        'IPAddress' => ['_value' => '192.168.1.4'],
                                        'MACAddress' => ['_value' => 'A4:50:46:11:22:33'],
                                        'InterfaceType' => ['_value' => '802.11'],
                                        'Active' => ['_value' => true],
                                    ],
                                    '2' => [
                                        'HostName' => ['_value' => 'Samsung-SmartTV'],
                                        'IPAddress' => ['_value' => '192.168.1.8'],
                                        'MACAddress' => ['_value' => 'D0:03:DF:44:55:66'],
                                        'InterfaceType' => ['_value' => 'Ethernet'],
                                        'Active' => ['_value' => true],
                                    ],
                                    '3' => [
                                        'HostName' => ['_value' => 'iPhone-Budi'],
                                        'IPAddress' => ['_value' => '192.168.1.12'],
                                        'MACAddress' => ['_value' => 'F8:FF:C2:77:88:99'],
                                        'InterfaceType' => ['_value' => '802.11'],
                                        'Active' => ['_value' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            '485754-HG8245H-HWTC48575443' => [
                '_id' => '485754-HG8245H-HWTC48575443',
                '_lastInform' => $now->copy()->subMinutes(4)->toIso8601String(),
                '_deviceId' => [
                    '_Manufacturer' => 'Huawei Technologies Co., Ltd',
                    '_OUI' => '485754',
                    '_ProductClass' => 'HG8245H5',
                    '_SerialNumber' => 'HWTC48575443',
                ],
                '_tags' => ['MOCK', 'HUAWEI'],
                'VirtualParameters' => [
                    'RXPower' => ['_value' => -21.40],
                ],
                'InternetGatewayDevice' => [
                    'DeviceInfo' => [
                        'Manufacturer' => ['_value' => 'Huawei'],
                        'ModelName' => ['_value' => 'HG8245H5'],
                        'SoftwareVersion' => ['_value' => 'V5R019C00S125'],
                        'UpTime' => ['_value' => 86400],
                    ],
                    'WANDevice' => [
                        '1' => [
                            'WANConnectionDevice' => [
                                '2' => [
                                    'WANPPPConnection' => [
                                        '1' => [
                                            'Username' => ['_value' => 'demo_dewi@pusat'],
                                            'ExternalIPAddress' => ['_value' => '10.10.1.18'],
                                            'ConnectionStatus' => ['_value' => 'Connected'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'LANDevice' => [
                        '1' => [
                            'WLANConfiguration' => [
                                '1' => [
                                    'Enable' => ['_value' => true],
                                    'SSID' => ['_value' => 'WIFI-RUMAH-DEWI'],
                                    'Standard' => ['_value' => 'n'],
                                    'Channel' => ['_value' => 11],
                                    'BeaconType' => ['_value' => 'WPA2'],
                                    'TotalAssociations' => ['_value' => 2],
                                    'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => '']]],
                                ],
                            ],
                            'Hosts' => [
                                'Host' => [
                                    '1' => [
                                        'HostName' => ['_value' => 'OPPO-A78'],
                                        'IPAddress' => ['_value' => '192.168.100.5'],
                                        'MACAddress' => ['_value' => 'BC:3A:EA:10:20:30'],
                                        'InterfaceType' => ['_value' => '802.11'],
                                        'Active' => ['_value' => true],
                                    ],
                                    '2' => [
                                        'HostName' => ['_value' => 'Laptop-Kerja'],
                                        'IPAddress' => ['_value' => '192.168.100.9'],
                                        'MACAddress' => ['_value' => '00:1A:2B:3C:4D:5E'],
                                        'InterfaceType' => ['_value' => '802.11'],
                                        'Active' => ['_value' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            '000AC2-AN5506-FHTT1234ABCD' => [
                '_id' => '000AC2-AN5506-FHTT1234ABCD',
                '_lastInform' => $now->copy()->subMinutes(45)->toIso8601String(),
                '_deviceId' => [
                    '_Manufacturer' => 'FiberHome',
                    '_OUI' => '000AC2',
                    '_ProductClass' => 'AN5506-04-FA',
                    '_SerialNumber' => 'FHTT1234ABCD',
                ],
                '_tags' => ['MOCK', 'FIBERHOME'],
                'InternetGatewayDevice' => [
                    'DeviceInfo' => [
                        'Manufacturer' => ['_value' => 'FiberHome'],
                        'ModelName' => ['_value' => 'AN5506-04-FA'],
                        'SoftwareVersion' => ['_value' => 'RP2613'],
                        'UpTime' => ['_value' => 0],
                    ],
                    'WANDevice' => [
                        '1' => [
                            'X_FH_GponInterfaceConfig' => [
                                'RXPower' => ['_value' => -24.80],
                            ],
                            'WANConnectionDevice' => [
                                '1' => [
                                    'WANPPPConnection' => [
                                        '1' => [
                                            'Username' => ['_value' => 'demo_budi@pusat'],
                                            'ExternalIPAddress' => ['_value' => '10.10.1.25'],
                                            'ConnectionStatus' => ['_value' => 'Disconnected'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'LANDevice' => [
                        '1' => [
                            'WLANConfiguration' => [
                                '1' => [
                                    'Enable' => ['_value' => true],
                                    'SSID' => ['_value' => 'WIFI-WARUNG-BUDI'],
                                    'Standard' => ['_value' => 'n'],
                                    'Channel' => ['_value' => 1],
                                    'BeaconType' => ['_value' => 'WPA2'],
                                    'TotalAssociations' => ['_value' => 0],
                                    'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => '']]],
                                ],
                            ],
                            'Hosts' => [
                                'Host' => [],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}

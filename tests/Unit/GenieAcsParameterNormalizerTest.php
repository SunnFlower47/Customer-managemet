<?php

namespace Tests\Unit;

use App\Services\GenieAcs\GenieAcsParameterNormalizer;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class GenieAcsParameterNormalizerTest extends TestCase
{
    public function test_normalizes_tr098_zte_device_with_virtual_params_wlans_and_hosts(): void
    {
        $normalizer = new GenieAcsParameterNormalizer();

        $raw = [
            '_id' => '00259E-F670L-ZTEG12345678',
            '_lastInform' => '2026-12-11T16:00:00.000Z',
            '_deviceId' => [
                '_Manufacturer' => 'ZTE',
                '_ProductClass' => 'F670L',
                '_SerialNumber' => 'zteg12345678',
            ],
            'VirtualParameters' => [
                'RXPower' => ['_value' => -19.25],
            ],
            'InternetGatewayDevice' => [
                'DeviceInfo' => [
                    'SoftwareVersion' => ['_value' => 'V1.1.20P3T2'],
                    'UpTime' => ['_value' => 3600],
                ],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Username' => ['_value' => 'agus@isp'],
                                        'ExternalIPAddress' => ['_value' => '10.20.30.40'],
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
                                'SSID' => ['_value' => 'HOME-24G'],
                                'Standard' => ['_value' => 'n'],
                                'Channel' => ['_value' => 6],
                                'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => TestCredentials::value('wlan-norm')]]],
                            ],
                            '5' => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'HOME-5G'],
                                'Standard' => ['_value' => 'ac'],
                                'Channel' => ['_value' => 36],
                            ],
                        ],
                        'Hosts' => [
                            'Host' => [
                                '1' => [
                                    'HostName' => ['_value' => 'Pixel-9'],
                                    'IPAddress' => ['_value' => '192.168.1.10'],
                                    'MACAddress' => ['_value' => 'aa:bb:cc:dd:ee:ff'],
                                    'InterfaceType' => ['_value' => '802.11'],
                                    'Active' => ['_value' => true],
                                ],
                                '2' => [
                                    'HostName' => ['_value' => 'Old-Phone'],
                                    'IPAddress' => ['_value' => '192.168.1.11'],
                                    'MACAddress' => ['_value' => '11:22:33:44:55:66'],
                                    'Active' => ['_value' => false],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $result = $normalizer->normalize($raw);

        $this->assertSame('ZTEG12345678', $result['serial_number']);
        $this->assertSame('F670L', $result['product_class']);
        $this->assertSame('V1.1.20P3T2', $result['software_version']);
        $this->assertSame(-19.25, $result['rx_power']);
        $this->assertSame('agus@isp', $result['pppoe_username']);
        $this->assertSame('10.20.30.40', $result['wan_ip']);
        $this->assertSame('HOME-24G', $result['ssid_24']);
        $this->assertSame('HOME-5G', $result['ssid_5']);
        $this->assertSame(1, $result['connected_hosts_count']);
        $this->assertCount(2, $result['wlans']);
        $this->assertCount(2, $result['hosts']);
        $this->assertSame('TR-098', $result['data_model']);
        $this->assertSame(
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase',
            $result['wlans'][0]['password_path']
        );
        // Ensure plaintext WiFi password is never copied into normalized WLAN snapshot
        $this->assertArrayNotHasKey('password', $result['wlans'][0]);
    }

    public function test_normalizes_tr181_device_and_millidbm_rx_scale(): void
    {
        $normalizer = new GenieAcsParameterNormalizer();

        $raw = [
            '_id' => 'ABCDEF-ONT181-SNTR181001',
            '_lastInform' => '2026-12-11T16:05:00.000Z',
            'Device' => [
                'DeviceInfo' => [
                    'Manufacturer' => ['_value' => 'GenericONT'],
                    'ModelName' => ['_value' => 'ONT-181'],
                    'SerialNumber' => ['_value' => 'SNTR181001'],
                    'SoftwareVersion' => ['_value' => '2.0.1'],
                    'UpTime' => ['_value' => 1200],
                ],
                'Optical' => [
                    'Interface' => [
                        '1' => [
                            'X_RXPower' => ['_value' => -20500],
                        ],
                    ],
                ],
                'PPP' => [
                    'Interface' => [
                        '1' => [
                            'Username' => ['_value' => 'budi@tr181'],
                            'Status' => ['_value' => 'Up'],
                        ],
                    ],
                ],
                'WiFi' => [
                    'SSID' => [
                        '1' => [
                            'SSID' => ['_value' => 'TR181-WIFI'],
                            'Enable' => ['_value' => true],
                        ],
                    ],
                    'AccessPoint' => [
                        '1' => [
                            'AssociatedDeviceNumberOfEntries' => ['_value' => 4],
                            'Security' => ['ModeEnabled' => ['_value' => 'WPA2-Personal']],
                        ],
                    ],
                ],
            ],
        ];

        $result = $normalizer->normalize($raw);

        $this->assertSame('TR-181', $result['data_model']);
        $this->assertSame('SNTR181001', $result['serial_number']);
        $this->assertSame(-20.5, $result['rx_power']);
        $this->assertSame('budi@tr181', $result['pppoe_username']);
        $this->assertSame('Device.PPP.Interface.1.Username', $result['wan']['username_path']);
        $this->assertSame('TR181-WIFI', $result['ssid_24']);
        $this->assertSame('Device.WiFi.AccessPoint.1.Security.KeyPassphrase', $result['wlans'][0]['password_path']);
    }
}

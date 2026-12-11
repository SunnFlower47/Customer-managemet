<?php

namespace App\Services\GenieAcs;

use Carbon\Carbon;

class GenieAcsParameterNormalizer
{
    /**
     * Normalize a raw GenieACS device JSON into a vendor-agnostic array.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function normalize(array $raw): array
    {
        $deviceId = (string) ($raw['_id'] ?? '');
        $deviceMeta = is_array($raw['_deviceId'] ?? null) ? $raw['_deviceId'] : [];

        $serialNumber = $this->firstNonEmptyString([
            $deviceMeta['_SerialNumber'] ?? null,
            $this->extractValue($raw, 'InternetGatewayDevice.DeviceInfo.SerialNumber'),
            $this->extractValue($raw, 'Device.DeviceInfo.SerialNumber'),
            $this->extractValue($raw, 'VirtualParameters.serialNumber'),
        ]);

        if ($serialNumber === '' && $deviceId !== '') {
            $parts = explode('-', $deviceId);
            $serialNumber = (string) end($parts);
        }

        $manufacturer = $this->firstNonEmptyString([
            $deviceMeta['_Manufacturer'] ?? null,
            $this->extractValue($raw, 'InternetGatewayDevice.DeviceInfo.Manufacturer'),
            $this->extractValue($raw, 'Device.DeviceInfo.Manufacturer'),
        ]);

        $productClass = $this->firstNonEmptyString([
            $deviceMeta['_ProductClass'] ?? null,
            $this->extractValue($raw, 'InternetGatewayDevice.DeviceInfo.ModelName'),
            $this->extractValue($raw, 'Device.DeviceInfo.ModelName'),
            $this->extractValue($raw, 'InternetGatewayDevice.DeviceInfo.ProductClass'),
            $this->extractValue($raw, 'Device.DeviceInfo.ProductClass'),
        ]);

        $softwareVersion = $this->firstNonEmptyString([
            $this->extractValue($raw, 'InternetGatewayDevice.DeviceInfo.SoftwareVersion'),
            $this->extractValue($raw, 'Device.DeviceInfo.SoftwareVersion'),
        ]);

        $uptimeRaw = $this->extractFirst($raw, [
            'InternetGatewayDevice.DeviceInfo.UpTime',
            'Device.DeviceInfo.UpTime',
        ]);
        $uptimeSeconds = is_numeric($uptimeRaw) ? max(0, (int) $uptimeRaw) : 0;

        $lastInformAt = $this->parseTimestamp($raw['_lastInform'] ?? null);
        $rxPower = $this->extractRxPower($raw);
        $wan = $this->extractWanPppoe($raw);
        $wlans = $this->extractWlans($raw);
        $hosts = $this->extractHosts($raw);

        $ssid24 = null;
        $ssid5 = null;
        foreach ($wlans as $wlan) {
            if ($ssid24 === null && $wlan['band'] === '2.4GHz' && $wlan['ssid'] !== '') {
                $ssid24 = $wlan['ssid'];
            }
            if ($ssid5 === null && $wlan['band'] === '5GHz' && $wlan['ssid'] !== '') {
                $ssid5 = $wlan['ssid'];
            }
        }

        $activeHostCount = count(array_filter($hosts, fn (array $host) => (bool) ($host['active'] ?? true)));

        return [
            'device_id' => $deviceId,
            'serial_number' => strtoupper(trim($serialNumber)),
            'manufacturer' => $manufacturer ?: null,
            'product_class' => $productClass ?: null,
            'software_version' => $softwareVersion ?: null,
            'uptime_seconds' => $uptimeSeconds,
            'last_inform_at' => $lastInformAt,
            'rx_power' => $rxPower,
            'wan_ip' => $wan['wan_ip'],
            'pppoe_username' => $wan['pppoe_username'],
            'wan' => $wan,
            'ssid_24' => $ssid24,
            'ssid_5' => $ssid5,
            'wlans' => $wlans,
            'hosts' => $hosts,
            'connected_hosts_count' => $activeHostCount,
            'tags' => array_values(array_filter(is_array($raw['_tags'] ?? null) ? $raw['_tags'] : [], 'is_string')),
            'data_model' => isset($raw['Device']) && !isset($raw['InternetGatewayDevice']) ? 'TR-181' : 'TR-098',
        ];
    }

    /**
     * Extract a scalar parameter value from a GenieACS nested object path.
     *
     * @param  array<string, mixed>  $raw
     */
    public function extractValue(array $raw, string $dotPath): mixed
    {
        $segments = explode('.', $dotPath);
        $cursor = $raw;

        foreach ($segments as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }
            $cursor = $cursor[$segment];
        }

        if (is_array($cursor) && array_key_exists('_value', $cursor)) {
            return $cursor['_value'];
        }

        return is_scalar($cursor) ? $cursor : null;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<int, string>  $paths
     */
    protected function extractFirst(array $raw, array $paths): mixed
    {
        foreach ($paths as $path) {
            $value = $this->extractValue($raw, $path);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Extract RX optical power (dBm) from VirtualParameters or vendor-specific TR-069 nodes.
     *
     * @param  array<string, mixed>  $raw
     */
    protected function extractRxPower(array $raw): ?float
    {
        $candidate = $this->extractFirst($raw, [
            'VirtualParameters.RXPower',
            'VirtualParameters.rxPower',
            'VirtualParameters.RxPower',
            'VirtualParameters.opticalRxPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
            'Device.Optical.Interface.1.X_RXPower',
        ]);

        if ($candidate === null || !is_numeric($candidate)) {
            return null;
        }

        $value = (float) $candidate;

        // Normalize common vendor integer scales (e.g. -1950 -> -19.50 or -19500 -> -19.50)
        if ($value < -1000 && $value >= -50000) {
            $value = $value / 1000.0;
        } elseif ($value < -100 && $value >= -1000) {
            $value = $value / 100.0;
        }

        if ($value < -45.0 || $value > 10.0) {
            return null;
        }

        return round($value, 2);
    }

    /**
     * Extract WAN PPPoE info & writable paths (never includes password).
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    protected function extractWanPppoe(array $raw): array
    {
        $result = [
            'pppoe_username' => null,
            'wan_ip' => null,
            'connection_status' => null,
            'connection_path' => null,
            'username_path' => null,
            'password_path' => null,
        ];

        // 1. TR-098 WANConnectionDevice.*.WANPPPConnection.*
        $wanDevices = $this->getNode($raw, 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice');
        if (is_array($wanDevices)) {
            foreach ($wanDevices as $connIndex => $connNode) {
                if (!ctype_digit((string) $connIndex) || !is_array($connNode)) {
                    continue;
                }
                $pppNodes = $connNode['WANPPPConnection'] ?? null;
                if (!is_array($pppNodes)) {
                    continue;
                }
                foreach ($pppNodes as $pppIndex => $pppNode) {
                    if (!ctype_digit((string) $pppIndex) || !is_array($pppNode)) {
                        continue;
                    }
                    $username = trim((string) ($this->readNodeValue($pppNode, 'Username') ?? ''));
                    $ip = trim((string) ($this->readNodeValue($pppNode, 'ExternalIPAddress') ?? ''));
                    $status = trim((string) ($this->readNodeValue($pppNode, 'ConnectionStatus') ?? ''));
                    $basePath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.{$connIndex}.WANPPPConnection.{$pppIndex}";

                    if ($username !== '' || ($result['connection_path'] === null && $ip !== '')) {
                        $result = [
                            'pppoe_username' => $username !== '' ? $username : $result['pppoe_username'],
                            'wan_ip' => $ip !== '' ? $ip : $result['wan_ip'],
                            'connection_status' => $status !== '' ? $status : $result['connection_status'],
                            'connection_path' => $basePath,
                            'username_path' => "{$basePath}.Username",
                            'password_path' => "{$basePath}.Password",
                        ];
                        if ($username !== '') {
                            break 2;
                        }
                    }
                }
            }
        }

        // 2. TR-181 Device.PPP.Interface.*
        if ($result['pppoe_username'] === null) {
            $tr181Ppp = $this->getNode($raw, 'Device.PPP.Interface');
            if (is_array($tr181Ppp)) {
                foreach ($tr181Ppp as $idx => $node) {
                    if (!ctype_digit((string) $idx) || !is_array($node)) {
                        continue;
                    }
                    $username = trim((string) ($this->readNodeValue($node, 'Username') ?? ''));
                    if ($username !== '') {
                        $basePath = "Device.PPP.Interface.{$idx}";
                        $result['pppoe_username'] = $username;
                        $result['connection_status'] = trim((string) ($this->readNodeValue($node, 'Status') ?? '')) ?: null;
                        $result['connection_path'] = $basePath;
                        $result['username_path'] = "{$basePath}.Username";
                        $result['password_path'] = "{$basePath}.Password";
                        break;
                    }
                }
            }
        }

        // 3. Fallback VirtualParameters & WANIPConnection for WAN IP
        if ($result['pppoe_username'] === null) {
            $vpUser = $this->extractFirst($raw, [
                'VirtualParameters.pppoeUsername',
                'VirtualParameters.PPPoEUsername',
                'VirtualParameters.pppoeUser',
            ]);
            if (is_string($vpUser) && trim($vpUser) !== '') {
                $result['pppoe_username'] = trim($vpUser);
            }
        }

        if ($result['wan_ip'] === null) {
            $vpIp = $this->extractFirst($raw, [
                'VirtualParameters.pppoeIP',
                'VirtualParameters.WANIP',
                'VirtualParameters.wanIP',
                'InternetGatewayDevice.ManagementServer.ConnectionRequestURL',
                'Device.ManagementServer.ConnectionRequestURL',
            ]);
            if (is_string($vpIp)) {
                $extractedIp = $this->extractIpFromString($vpIp);
                if ($extractedIp !== null) {
                    $result['wan_ip'] = $extractedIp;
                }
            }
        }

        return $result;
    }

    /**
     * Extract WLAN interfaces (SSID, band, enabled, paths) without exposing passwords.
     *
     * @param  array<string, mixed>  $raw
     * @return array<int, array<string, mixed>>
     */
    protected function extractWlans(array $raw): array
    {
        $wlans = [];

        // TR-098: InternetGatewayDevice.LANDevice.1.WLANConfiguration.{i}
        $tr098Wlans = $this->getNode($raw, 'InternetGatewayDevice.LANDevice.1.WLANConfiguration');
        if (is_array($tr098Wlans)) {
            foreach ($tr098Wlans as $index => $node) {
                if (!ctype_digit((string) $index) || !is_array($node)) {
                    continue;
                }
                $idx = (int) $index;
                $ssid = trim((string) ($this->readNodeValue($node, 'SSID') ?? ''));
                $enabled = $this->toBool($this->readNodeValue($node, 'Enable'), true);
                if ($ssid === '' && !$enabled) {
                    continue;
                }

                $standard = strtolower((string) ($this->readNodeValue($node, 'Standard') ?? ''));
                $channel = (int) ($this->readNodeValue($node, 'Channel') ?? 0);
                $band = ($idx >= 5 || $channel > 14 || str_contains($standard, 'ac') || str_contains($standard, 'ax') || $standard === 'a')
                    ? '5GHz'
                    : '2.4GHz';

                $basePath = "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$idx}";
                $passwordPath = $this->detectTr098PasswordPath($node, $basePath);
                $securityMode = $this->firstNonEmptyString([
                    $this->readNodeValue($node, 'BeaconType'),
                    $this->readNodeValue($node, 'WPAEncryptionModes'),
                ]) ?: 'WPA2';

                $wlans[] = [
                    'index' => $idx,
                    'band' => $band,
                    'ssid' => $ssid,
                    'enabled' => $enabled,
                    'channel' => $channel > 0 ? $channel : null,
                    'security_mode' => $securityMode,
                    'total_associations' => (int) ($this->readNodeValue($node, 'TotalAssociations') ?? 0),
                    'ssid_path' => "{$basePath}.SSID",
                    'enable_path' => "{$basePath}.Enable",
                    'password_path' => $passwordPath,
                    'has_password' => $passwordPath !== null,
                ];
            }
        }

        // TR-181: Device.WiFi.SSID.{i} + Device.WiFi.AccessPoint.{i}
        if ($wlans === []) {
            $tr181Ssids = $this->getNode($raw, 'Device.WiFi.SSID');
            $tr181Aps = $this->getNode($raw, 'Device.WiFi.AccessPoint');
            if (is_array($tr181Ssids)) {
                foreach ($tr181Ssids as $index => $node) {
                    if (!ctype_digit((string) $index) || !is_array($node)) {
                        continue;
                    }
                    $idx = (int) $index;
                    $ssid = trim((string) ($this->readNodeValue($node, 'SSID') ?? ''));
                    $enabled = $this->toBool($this->readNodeValue($node, 'Enable'), true);
                    if ($ssid === '' && !$enabled) {
                        continue;
                    }

                    $apNode = is_array($tr181Aps[$index] ?? null) ? $tr181Aps[$index] : [];
                    $band = $idx >= 2 && str_contains(strtolower($ssid), '5g') ? '5GHz' : ($idx >= 5 ? '5GHz' : '2.4GHz');
                    $securityMode = trim((string) ($this->readNodeValue($apNode['Security'] ?? [], 'ModeEnabled') ?? '')) ?: 'WPA2-Personal';

                    $wlans[] = [
                        'index' => $idx,
                        'band' => $band,
                        'ssid' => $ssid,
                        'enabled' => $enabled,
                        'channel' => null,
                        'security_mode' => $securityMode,
                        'total_associations' => (int) ($this->readNodeValue($apNode, 'AssociatedDeviceNumberOfEntries') ?? 0),
                        'ssid_path' => "Device.WiFi.SSID.{$idx}.SSID",
                        'enable_path' => "Device.WiFi.SSID.{$idx}.Enable",
                        'password_path' => "Device.WiFi.AccessPoint.{$idx}.Security.KeyPassphrase",
                        'has_password' => true,
                    ];
                }
            }
        }

        usort($wlans, fn (array $a, array $b) => $a['index'] <=> $b['index']);

        return $wlans;
    }

    /**
     * Extract connected LAN/WiFi hosts (phones, laptops, etc).
     *
     * @param  array<string, mixed>  $raw
     * @return array<int, array<string, mixed>>
     */
    protected function extractHosts(array $raw): array
    {
        $hosts = [];
        $hostNodes = $this->getNode($raw, 'InternetGatewayDevice.LANDevice.1.Hosts.Host');
        if (!is_array($hostNodes)) {
            $hostNodes = $this->getNode($raw, 'Device.Hosts.Host');
        }

        if (!is_array($hostNodes)) {
            return [];
        }

        foreach ($hostNodes as $index => $node) {
            if (!ctype_digit((string) $index) || !is_array($node)) {
                continue;
            }

            $ip = trim((string) ($this->readNodeValue($node, 'IPAddress') ?? ''));
            $mac = strtoupper(trim((string) ($this->readNodeValue($node, 'MACAddress') ?? ($this->readNodeValue($node, 'PhysAddress') ?? ''))));
            $hostname = trim((string) ($this->readNodeValue($node, 'HostName') ?? ''));
            $interface = trim((string) ($this->readNodeValue($node, 'InterfaceType') ?? ($this->readNodeValue($node, 'Layer1Interface') ?? 'LAN/WiFi')));
            $active = $this->toBool($this->readNodeValue($node, 'Active'), true);

            if ($ip === '' && $mac === '' && $hostname === '') {
                continue;
            }

            $hosts[] = [
                'hostname' => $hostname !== '' ? $hostname : 'Perangkat Tidak Bernama',
                'ip_address' => $ip !== '' ? $ip : '-',
                'mac_address' => $mac !== '' ? $mac : '-',
                'interface_type' => $interface !== '' ? $interface : 'LAN/WiFi',
                'active' => $active,
            ];
        }

        return $hosts;
    }

    /**
     * @param  array<string, mixed>  $wlanNode
     */
    protected function detectTr098PasswordPath(array $wlanNode, string $basePath): string
    {
        if (isset($wlanNode['PreSharedKey']['1']['KeyPassphrase'])) {
            return "{$basePath}.PreSharedKey.1.KeyPassphrase";
        }
        if (isset($wlanNode['KeyPassphrase'])) {
            return "{$basePath}.KeyPassphrase";
        }
        if (isset($wlanNode['PreSharedKey']['1']['PreSharedKey'])) {
            return "{$basePath}.PreSharedKey.1.PreSharedKey";
        }

        // Standard TR-098 default used by ZTE/Huawei/FiberHome
        return "{$basePath}.PreSharedKey.1.KeyPassphrase";
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    protected function getNode(array $raw, string $dotPath): mixed
    {
        $cursor = $raw;
        foreach (explode('.', $dotPath) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    protected function readNodeValue(mixed $node, string $key): mixed
    {
        if (!is_array($node) || !array_key_exists($key, $node)) {
            return null;
        }
        $val = $node[$key];
        if (is_array($val) && array_key_exists('_value', $val)) {
            return $val['_value'];
        }

        return is_scalar($val) ? $val : null;
    }

    protected function toBool(mixed $value, bool $default = false): bool
    {
        if ($value === null) {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        return filter_var((string) $value, FILTER_VALIDATE_BOOLEAN);
    }

    protected function parseTimestamp(mixed $value): ?Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function extractIpFromString(string $input): ?string
    {
        if (filter_var(trim($input), FILTER_VALIDATE_IP)) {
            return trim($input);
        }

        if (preg_match('/\b(\d{1,3}(?:\.\d{1,3}){3})\b/', $input, $m)) {
            return filter_var($m[1], FILTER_VALIDATE_IP) ? $m[1] : null;
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $values
     */
    protected function firstNonEmptyString(array $values): string
    {
        foreach ($values as $v) {
            if (is_scalar($v) && trim((string) $v) !== '') {
                return trim((string) $v);
            }
        }

        return '';
    }
}

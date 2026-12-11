<?php

namespace App\Services\GenieAcs;

use App\Contracts\GenieAcsClientInterface;
use App\Models\GenieAcsTaskLog;
use App\Models\Onu;
use App\Models\User;

class GenieAcsRemoteService
{
    public function __construct(
        protected GenieAcsClientInterface $client,
        protected GenieAcsSettingService $settings,
        protected GenieAcsSyncService $syncService
    ) {}

    /**
     * Trigger a TR-069 refreshObject (Summon) to pull fresh WiFi/Hosts/WAN data.
     *
     * @return array<string, mixed>
     */
    public function summon(Onu $onu, ?User $actor = null): array
    {
        $guard = $this->guardRemoteAction($onu);
        if ($guard !== null) {
            return $guard;
        }

        $snapshot = is_array($onu->acs_snapshot) ? $onu->acs_snapshot : [];
        $rootObject = ($snapshot['data_model'] ?? 'TR-098') === 'TR-181'
            ? 'Device.'
            : 'InternetGatewayDevice.';

        $useConnReq = (bool) $this->settings->get('use_connection_request', true);
        $result = $this->client->createTask((string) $onu->genieacs_device_id, [
            'name' => 'refreshObject',
            'objectName' => $rootObject,
        ], $useConnReq);

        $this->recordLog(
            onu: $onu,
            actor: $actor,
            taskType: 'summon',
            result: $result,
            summary: "Summon / Refresh parameter {$rootObject} pada {$onu->serial_number}",
            payloadRedacted: ['objectName' => $rootObject, 'connection_request' => $useConnReq]
        );

        if ($result['ok']) {
            try {
                $this->syncService->syncSingleOnu($onu);
            } catch (\Throwable) {
                // Keep original task success response even if follow-up snapshot pull times out
            }
        }

        return [
            'success' => $result['ok'],
            'status' => $result['status'],
            'message' => $result['message'],
            'task_id' => $result['task_id'],
        ];
    }

    /**
     * Update WiFi SSID, optional WPA2 password, and enabled state on a specific WLAN index.
     *
     * @return array<string, mixed>
     */
    public function updateWifi(
        Onu $onu,
        int $wlanIndex,
        string $ssid,
        ?string $password = null,
        ?bool $enabled = null,
        ?User $actor = null
    ): array {
        $guard = $this->guardRemoteAction($onu);
        if ($guard !== null) {
            return $guard;
        }

        $ssid = trim($ssid);
        if ($ssid === '' || strlen($ssid) > 32 || preg_match('/[\r\n\x00-\x1F\x7F]/', $ssid)) {
            return [
                'success' => false,
                'status' => 'failed',
                'message' => 'SSID WiFi harus 1–32 karakter dan tidak boleh mengandung karakter kontrol.',
            ];
        }

        $hasNewPassword = $password !== null && $password !== '';
        if ($hasNewPassword) {
            if (strlen($password) < 8 || strlen($password) > 63 || preg_match('/[\r\n\x00-\x1F\x7F]/', $password)) {
                return [
                    'success' => false,
                    'status' => 'failed',
                    'message' => 'Password WiFi (WPA2) harus 8–63 karakter tanpa karakter kontrol.',
                ];
            }
        }

        $wlan = $this->resolveWlanPaths($onu, $wlanIndex);
        $parameterValues = [
            [$wlan['ssid_path'], $ssid, 'xsd:string'],
        ];

        if ($enabled !== null) {
            $parameterValues[] = [$wlan['enable_path'], $enabled, 'xsd:boolean'];
        }

        if ($hasNewPassword) {
            $parameterValues[] = [$wlan['password_path'], $password, 'xsd:string'];
        }

        $useConnReq = (bool) $this->settings->get('use_connection_request', true);
        $result = $this->client->createTask((string) $onu->genieacs_device_id, [
            'name' => 'setParameterValues',
            'parameterValues' => $parameterValues,
        ], $useConnReq);

        $summary = sprintf(
            'Ubah WiFi WLAN #%d (%s) -> SSID "%s"%s',
            $wlanIndex,
            $wlan['band'],
            $ssid,
            $hasNewPassword ? ' + password diperbarui' : ''
        );

        $this->recordLog(
            onu: $onu,
            actor: $actor,
            taskType: 'update_wifi',
            result: $result,
            summary: $summary,
            payloadRedacted: [
                'wlan_index' => $wlanIndex,
                'band' => $wlan['band'],
                'ssid' => $ssid,
                'password' => $hasNewPassword ? '[REDACTED]' : null,
                'enabled' => $enabled,
                'connection_request' => $useConnReq,
            ]
        );

        if ($result['ok']) {
            if ($result['status'] === 'executed') {
                try {
                    $this->syncService->syncSingleOnu($onu);
                } catch (\Throwable) {
                    // Fallback update local cached SSID label
                    if ($wlan['band'] === '5GHz') {
                        $onu->update(['acs_ssid_5' => $ssid]);
                    } else {
                        $onu->update(['acs_ssid_24' => $ssid]);
                    }
                }
            }
        }

        return [
            'success' => $result['ok'],
            'status' => $result['status'],
            'message' => $result['message'],
            'task_id' => $result['task_id'],
        ];
    }

    /**
     * Send remote reboot task to ONT via GenieACS.
     *
     * @return array<string, mixed>
     */
    public function reboot(Onu $onu, ?User $actor = null): array
    {
        $guard = $this->guardRemoteAction($onu);
        if ($guard !== null) {
            return $guard;
        }

        $useConnReq = (bool) $this->settings->get('use_connection_request', true);
        $result = $this->client->createTask((string) $onu->genieacs_device_id, [
            'name' => 'reboot',
        ], $useConnReq);

        $this->recordLog(
            onu: $onu,
            actor: $actor,
            taskType: 'reboot',
            result: $result,
            summary: "Remote Reboot ONT {$onu->serial_number} via GenieACS",
            payloadRedacted: ['action' => 'reboot', 'connection_request' => $useConnReq]
        );

        return [
            'success' => $result['ok'],
            'status' => $result['status'],
            'message' => $result['message'],
            'task_id' => $result['task_id'],
        ];
    }

    /**
     * Optional PPPoE WAN credential update (only allowed when allow_pppoe_write is enabled).
     *
     * @return array<string, mixed>
     */
    public function updateWanPppoe(
        Onu $onu,
        string $username,
        ?string $password = null,
        ?User $actor = null
    ): array {
        $guard = $this->guardRemoteAction($onu);
        if ($guard !== null) {
            return $guard;
        }

        if (!$this->settings->isPppoeWriteAllowed()) {
            return [
                'success' => false,
                'status' => 'failed',
                'message' => 'Fitur ubah PPPoE WAN via GenieACS sedang dinonaktifkan (mode aman). Aktifkan di Pengaturan Sistem -> GenieACS jika diperlukan.',
            ];
        }

        $username = trim($username);
        if ($username === '' || strlen($username) > 128 || preg_match('/[\r\n\x00-\x1F\x7F\s]/', $username)) {
            return [
                'success' => false,
                'status' => 'failed',
                'message' => 'Username PPPoE tidak valid (tidak boleh kosong atau mengandung spasi/karakter kontrol).',
            ];
        }

        $hasNewPassword = $password !== null && $password !== '';
        if ($hasNewPassword && (strlen($password) > 128 || preg_match('/[\r\n\x00-\x1F\x7F]/', $password))) {
            return [
                'success' => false,
                'status' => 'failed',
                'message' => 'Password PPPoE tidak valid.',
            ];
        }

        $wan = is_array($onu->acs_snapshot['wan'] ?? null) ? $onu->acs_snapshot['wan'] : [];
        $usernamePath = $wan['username_path'] ?? null;
        $passwordPath = $wan['password_path'] ?? null;

        if (!is_string($usernamePath) || $usernamePath === '') {
            return [
                'success' => false,
                'status' => 'failed',
                'message' => 'Path WAN PPPoE belum terdeteksi di snapshot GenieACS. Jalankan Summon / Refresh terlebih dahulu.',
            ];
        }

        $parameterValues = [
            [$usernamePath, $username, 'xsd:string'],
        ];
        if ($hasNewPassword && is_string($passwordPath) && $passwordPath !== '') {
            $parameterValues[] = [$passwordPath, $password, 'xsd:string'];
        }

        $useConnReq = (bool) $this->settings->get('use_connection_request', true);
        $result = $this->client->createTask((string) $onu->genieacs_device_id, [
            'name' => 'setParameterValues',
            'parameterValues' => $parameterValues,
        ], $useConnReq);

        $this->recordLog(
            onu: $onu,
            actor: $actor,
            taskType: 'update_pppoe',
            result: $result,
            summary: sprintf(
                'Ubah PPPoE WAN pada %s -> username "%s"%s',
                $onu->serial_number,
                $username,
                $hasNewPassword ? ' + password diperbarui' : ''
            ),
            payloadRedacted: [
                'username' => $username,
                'password' => $hasNewPassword ? '[REDACTED]' : null,
                'username_path' => $usernamePath,
                'connection_request' => $useConnReq,
            ]
        );

        if ($result['ok'] && $result['status'] === 'executed') {
            try {
                $this->syncService->syncSingleOnu($onu);
            } catch (\Throwable) {
                $onu->update(['acs_pppoe_username' => $username]);
            }
        }

        return [
            'success' => $result['ok'],
            'status' => $result['status'],
            'message' => $result['message'],
            'task_id' => $result['task_id'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function guardRemoteAction(Onu $onu): ?array
    {
        if (!$this->settings->isEnabled()) {
            return [
                'success' => false,
                'status' => 'failed',
                'message' => 'Integrasi GenieACS sedang nonaktif. Aktifkan di Pengaturan Sistem -> GenieACS.',
            ];
        }

        if (!$onu->hasGenieAcs()) {
            return [
                'success' => false,
                'status' => 'failed',
                'message' => 'Perangkat ONU ini belum terdaftar di server GenieACS.',
            ];
        }

        return null;
    }

    /**
     * @return array{band: string, ssid_path: string, enable_path: string, password_path: string}
     */
    protected function resolveWlanPaths(Onu $onu, int $wlanIndex): array
    {
        $snapshot = is_array($onu->acs_snapshot) ? $onu->acs_snapshot : [];
        $wlans = is_array($snapshot['wlans'] ?? null) ? $snapshot['wlans'] : [];

        foreach ($wlans as $wlan) {
            if ((int) ($wlan['index'] ?? 0) === $wlanIndex) {
                return [
                    'band' => (string) ($wlan['band'] ?? ($wlanIndex >= 5 ? '5GHz' : '2.4GHz')),
                    'ssid_path' => (string) ($wlan['ssid_path'] ?? "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.SSID"),
                    'enable_path' => (string) ($wlan['enable_path'] ?? "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.Enable"),
                    'password_path' => (string) ($wlan['password_path'] ?? "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.PreSharedKey.1.KeyPassphrase"),
                ];
            }
        }

        $isTr181 = ($snapshot['data_model'] ?? 'TR-098') === 'TR-181';
        if ($isTr181) {
            return [
                'band' => $wlanIndex >= 5 ? '5GHz' : '2.4GHz',
                'ssid_path' => "Device.WiFi.SSID.{$wlanIndex}.SSID",
                'enable_path' => "Device.WiFi.SSID.{$wlanIndex}.Enable",
                'password_path' => "Device.WiFi.AccessPoint.{$wlanIndex}.Security.KeyPassphrase",
            ];
        }

        return [
            'band' => $wlanIndex >= 5 ? '5GHz' : '2.4GHz',
            'ssid_path' => "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.SSID",
            'enable_path' => "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.Enable",
            'password_path' => "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.PreSharedKey.1.KeyPassphrase",
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $payloadRedacted
     */
    protected function recordLog(
        Onu $onu,
        ?User $actor,
        string $taskType,
        array $result,
        string $summary,
        array $payloadRedacted
    ): void {
        GenieAcsTaskLog::create([
            'onu_id' => $onu->id,
            'user_id' => $actor?->id,
            'genieacs_device_id' => (string) $onu->genieacs_device_id,
            'task_type' => $taskType,
            'genieacs_task_id' => $result['task_id'] ?? null,
            'status' => $result['status'] ?? ($result['ok'] ? 'executed' : 'failed'),
            'summary' => $summary,
            'payload_redacted' => $payloadRedacted,
            'error_message' => $result['ok'] ? null : ($result['message'] ?? 'Unknown error'),
            'executed_at' => ($result['status'] ?? '') === 'executed' ? now() : null,
        ]);

        $onu->auditLog(
            'genieacs_' . $taskType,
            null,
            array_merge($payloadRedacted, [
                'status' => $result['status'] ?? 'unknown',
                'task_id' => $result['task_id'] ?? null,
            ]),
            $summary
        );
    }
}

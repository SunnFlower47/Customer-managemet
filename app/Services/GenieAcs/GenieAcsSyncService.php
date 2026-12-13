<?php

namespace App\Services\GenieAcs;

use App\Contracts\GenieAcsClientInterface;
use App\Models\Onu;
use App\Models\Pelanggan;
use Illuminate\Support\Facades\Log;

class GenieAcsSyncService
{
    public function __construct(
        protected GenieAcsClientInterface $client,
        protected GenieAcsParameterNormalizer $normalizer,
        protected GenieAcsSettingService $settings
    ) {}

    /**
     * Sync all devices from GenieACS NBI API into `onus` table (Hybrid OLT + GenieACS).
     *
     * @return array<string, mixed>
     */
    public function syncAll(?int $limit = null, bool $force = false): array
    {
        $effective = $this->settings->getEffective();

        if (!$force && !($effective['is_enabled'] ?? false)) {
            return [
                'success' => false,
                'skipped' => true,
                'message' => 'Integrasi GenieACS sedang nonaktif. Aktifkan di Pengaturan Sistem -> GenieACS terlebih dahulu.',
                'total' => 0,
                'created' => 0,
                'updated' => 0,
                'hybrid_merged' => 0,
                'auto_linked_customers' => 0,
                'errors' => 0,
            ];
        }

        $maxDevices = $limit ?? (int) config('genieacs.operational.sync_limit', 1000);
        $rawDevices = $this->client->listDevices([], null, $maxDevices);

        $stats = [
            'success' => true,
            'skipped' => false,
            'mode' => $this->client->isMock() ? 'mock' : 'live',
            'total' => count($rawDevices),
            'created' => 0,
            'updated' => 0,
            'hybrid_merged' => 0,
            'auto_linked_customers' => 0,
            'errors' => 0,
        ];

        foreach ($rawDevices as $raw) {
            if (!is_array($raw)) {
                continue;
            }

            try {
                $outcome = $this->syncRawDevice($raw, $effective);
                if ($outcome['action'] === 'created') {
                    $stats['created']++;
                } elseif ($outcome['action'] === 'updated') {
                    $stats['updated']++;
                }
                if ($outcome['hybrid_merged']) {
                    $stats['hybrid_merged']++;
                }
                if ($outcome['customer_linked']) {
                    $stats['auto_linked_customers']++;
                }
            } catch (\Throwable $e) {
                $stats['errors']++;
                Log::warning('Failed to sync GenieACS device', [
                    'device_id' => $raw['_id'] ?? 'unknown',
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $stats['message'] = sprintf(
            'Sync GenieACS (%s) selesai: %d perangkat (%d baru, %d diperbarui, %d hybrid OLT+ACS, %d otomatis tertaut pelanggan).',
            strtoupper($stats['mode']),
            $stats['total'],
            $stats['created'],
            $stats['updated'],
            $stats['hybrid_merged'],
            $stats['auto_linked_customers']
        );

        return $stats;
    }

    /**
     * Refresh a single ONU record directly from GenieACS.
     */
    public function syncSingleOnu(Onu $onu): ?Onu
    {
        if (!$onu->hasGenieAcs()) {
            return null;
        }

        $raw = $this->client->getDevice((string) $onu->genieacs_device_id);
        if (!$raw) {
            return null;
        }

        $this->syncRawDevice($raw, $this->settings->getEffective());

        return $onu->fresh();
    }

    /**
     * Normalize and upsert one GenieACS device into the `onus` table without overwriting OLT fiber fields.
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $effectiveSettings
     * @return array{onu: Onu, action: string, hybrid_merged: bool, customer_linked: bool}
     */
    public function syncRawDevice(array $raw, array $effectiveSettings): array
    {
        $data = $this->normalizer->normalize($raw);
        $deviceId = $data['device_id'];
        $serial = $data['serial_number'];

        if ($deviceId === '' || $serial === '') {
            throw new \RuntimeException('Perangkat GenieACS tidak memiliki _id atau serial_number yang valid.');
        }

        $existing = Onu::withTrashed()
            ->where('genieacs_device_id', $deviceId)
            ->first();

        if (!$existing) {
            $existing = Onu::withTrashed()
                ->whereRaw('UPPER(serial_number) = ?', [strtoupper($serial)])
                ->first();
        }

        $thresholdMinutes = max(1, (int) ($effectiveSettings['online_threshold_minutes'] ?? 15));
        $isAcsOnline = $data['last_inform_at'] !== null
            && $data['last_inform_at']->greaterThanOrEqualTo(now()->subMinutes($thresholdMinutes));

        $snapshot = [
            'data_model' => $data['data_model'],
            'tags' => $data['tags'],
            'wan' => $data['wan'],
            'wlans' => $data['wlans'],
            'hosts' => $data['hosts'],
            'synced_at' => now()->toIso8601String(),
        ];

        $customerLinked = false;
        $hybridMerged = false;

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            $hasOlt = $existing->olt_id !== null;
            $newSource = $hasOlt ? 'hybrid' : 'genieacs';
            if ($hasOlt && $existing->source !== 'hybrid') {
                $hybridMerged = true;
            }

            $updates = [
                'genieacs_device_id' => $deviceId,
                'source' => $newSource,
                'vendor' => $existing->vendor ?: $data['manufacturer'],
                'model' => $existing->model ?: $data['product_class'],
                'acs_product_class' => $data['product_class'],
                'acs_software_version' => $data['software_version'],
                'acs_wan_ip' => $data['wan_ip'],
                'acs_pppoe_username' => $data['pppoe_username'],
                'acs_rx_power' => $data['rx_power'],
                'acs_ssid_24' => $data['ssid_24'],
                'acs_ssid_5' => $data['ssid_5'],
                'acs_connected_hosts_count' => $data['connected_hosts_count'],
                'acs_last_inform_at' => $data['last_inform_at'],
                'acs_snapshot' => $snapshot,
                'last_synced_at' => now(),
            ];

            if (!$hasOlt) {
                $updates['status'] = $isAcsOnline ? 'online' : 'offline';
                $updates['ip_address'] = $data['wan_ip'] ?: $existing->ip_address;
                $updates['rx_power'] = $data['rx_power'] ?? $existing->rx_power;
                $updates['uptime_seconds'] = $data['uptime_seconds'];
                if ($isAcsOnline) {
                    $updates['last_online_at'] = $data['last_inform_at'] ?? now();
                } else {
                    $updates['last_offline_at'] = $existing->last_offline_at ?? now();
                }
            } elseif ($existing->ip_address === null && $data['wan_ip']) {
                $updates['ip_address'] = $data['wan_ip'];
            }

            if ($existing->pelanggan_id === null && !empty($effectiveSettings['auto_link_by_pppoe'])) {
                $pelanggan = $this->findCustomerByPppoe($data['pppoe_username']);
                if ($pelanggan) {
                    $updates['pelanggan_id'] = $pelanggan->id;
                    $updates['odp_id'] = $existing->odp_id ?: $pelanggan->odp_id;
                    $updates['unmapped_to_pelanggan'] = false;
                    $customerLinked = true;
                }
            }

            $existing->update($updates);

            return [
                'onu' => $existing->fresh(),
                'action' => 'updated',
                'hybrid_merged' => $hybridMerged,
                'customer_linked' => $customerLinked,
            ];
        }

        $pelanggan = !empty($effectiveSettings['auto_link_by_pppoe'])
            ? $this->findCustomerByPppoe($data['pppoe_username'])
            : null;
        if ($pelanggan) {
            $customerLinked = true;
        }

        $onu = Onu::create([
            'olt_id' => null,
            'olt_pon_port_id' => null,
            'pelanggan_id' => $pelanggan?->id,
            'odp_id' => $pelanggan?->odp_id,
            'serial_number' => $serial,
            'genieacs_device_id' => $deviceId,
            'source' => 'genieacs',
            'nama' => $pelanggan?->nama ?: ($data['ssid_24'] ?: $serial),
            'vendor' => $data['manufacturer'],
            'model' => $data['product_class'],
            'ont_type' => $data['product_class'],
            'acs_product_class' => $data['product_class'],
            'acs_software_version' => $data['software_version'],
            'status' => $isAcsOnline ? 'online' : 'offline',
            'is_active' => true,
            'is_registered' => true,
            'rx_power' => $data['rx_power'],
            'acs_rx_power' => $data['rx_power'],
            'ip_address' => $data['wan_ip'],
            'acs_wan_ip' => $data['wan_ip'],
            'acs_pppoe_username' => $data['pppoe_username'],
            'acs_ssid_24' => $data['ssid_24'],
            'acs_ssid_5' => $data['ssid_5'],
            'acs_connected_hosts_count' => $data['connected_hosts_count'],
            'uptime_seconds' => $data['uptime_seconds'],
            'last_online_at' => $isAcsOnline ? ($data['last_inform_at'] ?? now()) : null,
            'last_offline_at' => !$isAcsOnline ? now() : null,
            'last_synced_at' => now(),
            'acs_last_inform_at' => $data['last_inform_at'],
            'acs_snapshot' => $snapshot,
            'unmapped_to_pelanggan' => $pelanggan === null,
        ]);

        return [
            'onu' => $onu,
            'action' => 'created',
            'hybrid_merged' => false,
            'customer_linked' => $customerLinked,
        ];
    }

    protected function findCustomerByPppoe(?string $pppoeUsername): ?Pelanggan
    {
        if (!is_string($pppoeUsername) || trim($pppoeUsername) === '') {
            return null;
        }

        $normalized = strtolower(trim($pppoeUsername));

        return Pelanggan::query()
            ->whereRaw('LOWER(pppoe) = ?', [$normalized])
            ->first();
    }
}

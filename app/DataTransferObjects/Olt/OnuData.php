<?php

namespace App\DataTransferObjects\Olt;

use App\ValueObjects\Olt\PonLocation;

class OnuData
{
    public function __construct(
        public readonly string $serialNumber,
        public readonly PonLocation $location,
        public readonly string $status = 'unknown', // online | offline | los | dying_gasp | unknown
        public readonly ?float $rxPower = null,
        public readonly ?float $oltRxPower = null,
        public readonly ?float $txPower = null,
        public readonly ?string $macAddress = null,
        public readonly ?string $vendor = null,
        public readonly ?string $model = null,
        public readonly ?string $name = null,
        public readonly ?int $distance = null,
        public readonly ?int $uptimeSeconds = null,
        public readonly ?string $ipAddress = null,
        public readonly array $config = []
    ) {
    }

    public function toArray(): array
    {
        return [
            'serial_number' => $this->serialNumber,
            'mac_address' => $this->macAddress,
            'nama' => $this->name,
            'card' => $this->location->slot,
            'port' => $this->location->port,
            'frame' => $this->location->frame,
            'onu_id' => $this->location->onuId,
            'port_name' => $this->location->formatPort(),
            'status' => $this->status,
            'rx_power' => $this->rxPower,
            'olt_rx_power' => $this->oltRxPower,
            'tx_power' => $this->txPower,
            'vendor' => $this->vendor,
            'model' => $this->model,
            'distance' => $this->distance,
            'uptime_seconds' => $this->uptimeSeconds,
            'ip_address' => $this->ipAddress,
            'config' => $this->config,
        ];
    }
}

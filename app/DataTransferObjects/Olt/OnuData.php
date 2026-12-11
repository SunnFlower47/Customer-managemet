<?php

namespace App\DataTransferObjects\Olt;

use App\ValueObjects\Olt\PonLocation;

readonly class OnuData
{
    public function __construct(
        public string $serialNumber,
        public PonLocation $location,
        public string $status = 'unknown',
        public ?float $rxPower = null,
        public ?float $txPower = null,
        public ?float $oltRxPower = null,
        public ?string $macAddress = null,
        public ?string $vendor = null,
        public ?string $model = null,
        public ?string $name = null,
        public ?int $uptimeSeconds = null,
        public bool $rxOutOfRange = false,
        public ?string $lastDownCause = null,
        public ?string $description = null,
        public ?string $adminState = null,
        public ?float $distance = null,
        public ?int $distanceMeters = null,
        public ?string $ipAddress = null,
        public array $extra = []
    ) {
    }

    public function toArray(): array
    {
        return [
            'serial_number' => $this->serialNumber,
            'frame' => $this->location->frame,
            'card' => $this->location->slot,
            'port' => $this->location->port,
            'onu_id' => $this->location->onuId,
            'status' => $this->status,
            'rx_power' => $this->rxPower,
            'rx_out_of_range' => $this->rxOutOfRange,
            'tx_power' => $this->txPower,
            'olt_rx_power' => $this->oltRxPower,
            'mac_address' => $this->macAddress,
            'vendor' => $this->vendor,
            'model' => $this->model,
            'nama' => $this->name,
            'description' => $this->description,
            'admin_state' => $this->adminState,
            'last_down_cause' => $this->lastDownCause,
            'distance_meters' => $this->distanceMeters,
            'uptime_seconds' => $this->uptimeSeconds ?? 0,
            'extra' => $this->extra,
        ];
    }
}

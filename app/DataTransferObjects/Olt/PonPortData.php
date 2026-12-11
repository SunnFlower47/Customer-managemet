<?php

namespace App\DataTransferObjects\Olt;

use App\ValueObjects\Olt\PonLocation;

class PonPortData
{
    public function __construct(
        public readonly PonLocation $location,
        public readonly string $portName,
        public readonly string $status = 'unknown', // up | down | unknown
        public readonly int $onuCount = 0,
        public readonly ?float $rxPower = null,
        public readonly ?float $txPower = null,
        public readonly ?string $description = null,
        public readonly ?int $ifIndex = null,
        public readonly ?int $inOctets = null,
        public readonly ?int $outOctets = null
    ) {
    }

    public function toArray(): array
    {
        return [
            'card' => $this->location->slot,
            'port' => $this->location->port,
            'frame' => $this->location->frame,
            'port_name' => $this->portName,
            'port_number' => $this->location->shortIdentifier(),
            'name' => $this->portName,
            'status' => $this->status,
            'onu_count' => $this->onuCount,
            'rx_power' => $this->rxPower,
            'tx_power' => $this->txPower,
            'description' => $this->description,
            'if_index' => $this->ifIndex,
            'in_octets' => $this->inOctets,
            'out_octets' => $this->outOctets,
        ];
    }
}

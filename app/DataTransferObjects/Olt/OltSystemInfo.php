<?php

namespace App\DataTransferObjects\Olt;

class OltSystemInfo
{
    public function __construct(
        public readonly string $description = '',
        public readonly ?string $objectId = null,
        public readonly ?string $uptime = null,
        public readonly ?string $name = null,
        public readonly ?string $firmwareVersion = null,
        public readonly ?string $hardwareVersion = null,
        public readonly ?string $serialNumber = null,
        public readonly array $extra = []
    ) {
    }

    public function toArray(): array
    {
        return [
            'description' => $this->description,
            'object_id' => $this->objectId,
            'uptime' => $this->uptime,
            'name' => $this->name,
            'system_name' => $this->name,
            'firmware_version' => $this->firmwareVersion,
            'hardware_version' => $this->hardwareVersion,
            'serial_number' => $this->serialNumber,
            'extra' => $this->extra,
        ];
    }
}

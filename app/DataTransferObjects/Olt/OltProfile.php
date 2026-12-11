<?php

namespace App\DataTransferObjects\Olt;

class OltProfile
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $vendor,
        public readonly string $family,
        public readonly array $models,
        public readonly string $firmwareRange,
        public readonly bool $verified,
        public readonly bool $isFake,
        public readonly ?string $source,
        public readonly ?string $driverClass,
        public readonly array $match,
        public readonly array $protocols,
        public readonly array $portFormat,
        public readonly array $cli,
        public readonly array $snmp,
        public readonly array $statusMap,
        public readonly string $filePath = ''
    ) {
    }

    public static function fromArray(array $data, string $filePath = ''): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            name: (string) ($data['name'] ?? ''),
            vendor: strtoupper((string) ($data['vendor'] ?? '')),
            family: (string) ($data['family'] ?? ''),
            models: array_values(array_map('strtoupper', (array) ($data['models'] ?? []))),
            firmwareRange: (string) ($data['firmware_range'] ?? '*'),
            verified: (bool) ($data['verified'] ?? false),
            isFake: (bool) ($data['is_fake'] ?? false),
            source: isset($data['source']) ? trim((string) $data['source']) : null,
            driverClass: !empty($data['driver_class']) ? (string) $data['driver_class'] : null,
            match: (array) ($data['match'] ?? []),
            protocols: (array) ($data['protocols'] ?? []),
            portFormat: (array) ($data['port_format'] ?? []),
            cli: (array) ($data['cli'] ?? []),
            snmp: (array) ($data['snmp'] ?? []),
            statusMap: (array) ($data['status_map'] ?? []),
            filePath: $filePath
        );
    }

    public function protocolFor(string $feature): ?string
    {
        $proto = $this->protocols[$feature] ?? null;

        return is_string($proto) && $proto !== '' ? strtolower($proto) : null;
    }

    public function mapOnuStatus(mixed $raw): string
    {
        $map = (array) ($this->statusMap['onu'] ?? []);
        $key = strtolower(trim((string) $raw));
        $normalized = $map[(string) $raw] ?? $map[$key] ?? 'unknown';

        return in_array($normalized, ['online', 'offline', 'los', 'dying_gasp', 'unknown'], true)
            ? $normalized
            : 'unknown';
    }

    public function mapPonPortStatus(mixed $raw): string
    {
        $map = (array) ($this->statusMap['pon_port'] ?? []);
        $key = strtolower(trim((string) $raw));
        $normalized = $map[(string) $raw] ?? $map[$key] ?? 'unknown';

        return in_array($normalized, ['up', 'down', 'unknown'], true) ? $normalized : 'unknown';
    }

    public function portTemplate(): string
    {
        return (string) ($this->portFormat['pon_template'] ?? 'pon-{frame}/{slot}/{port}');
    }

    public function onuTemplate(): string
    {
        return (string) ($this->portFormat['onu_template'] ?? 'pon-{frame}/{slot}/{port}:{onu_id}');
    }

    public function defaultFrame(): int
    {
        return (int) ($this->portFormat['default_frame'] ?? 1);
    }
}

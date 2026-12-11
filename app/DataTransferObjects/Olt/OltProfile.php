<?php

namespace App\DataTransferObjects\Olt;

readonly class OltProfile
{
    public const VALID_ONU_STATUSES = [
        'online',
        'offline',
        'los',
        'dying_gasp',
        'auth_failed',
        'syncing',
        'unknown',
    ];

    /**
     * @param list<string> $models
     * @param array<string, mixed> $match
     * @param array<string, ?string> $protocols
     * @param array<string, mixed> $portFormat
     * @param array<string, mixed> $snmp
     * @param array<string, mixed> $cli
     * @param array<string, array<string, string>> $statusMap
     * @param array<string, mixed> $indexDecoder
     * @param array<string, mixed> $rxScale
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $vendor,
        public string $family,
        public array $models,
        public ?string $firmwareRange,
        public string $source,
        public bool $verified,
        public bool $isFake,
        public array $match,
        public array $protocols,
        public array $portFormat,
        public array $snmp,
        public array $cli,
        public array $statusMap,
        public ?string $driverClass = null,
        public int $priority = 0,
        public array $indexDecoder = [],
        public array $rxScale = [],
        public array $raw = []
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            name: (string) ($data['name'] ?? ''),
            vendor: (string) ($data['vendor'] ?? ''),
            family: (string) ($data['family'] ?? ''),
            models: array_values(array_map('strval', (array) ($data['models'] ?? []))),
            firmwareRange: isset($data['firmware_range']) ? (string) $data['firmware_range'] : null,
            source: (string) ($data['source'] ?? ''),
            verified: (bool) ($data['verified'] ?? false),
            isFake: (bool) ($data['is_fake'] ?? false),
            match: (array) ($data['match'] ?? []),
            protocols: (array) ($data['protocols'] ?? []),
            portFormat: (array) ($data['port_format'] ?? []),
            snmp: (array) ($data['snmp'] ?? []),
            cli: (array) ($data['cli'] ?? []),
            statusMap: (array) ($data['status_map'] ?? []),
            driverClass: isset($data['driver_class']) && $data['driver_class'] !== '' ? (string) $data['driver_class'] : null,
            priority: (int) ($data['priority'] ?? 0),
            indexDecoder: (array) ($data['index_decoder'] ?? []),
            rxScale: (array) ($data['rx_scale'] ?? []),
            raw: $data
        );
    }

    public function protocolFor(string $feature): ?string
    {
        $proto = $this->protocols[$feature] ?? null;

        return is_string($proto) && $proto !== '' ? strtolower($proto) : null;
    }

    public function oid(string $key): ?array
    {
        $oids = $this->snmp['oids'] ?? [];

        return isset($oids[$key]) && is_array($oids[$key]) ? $oids[$key] : null;
    }

    public function probeOid(): ?string
    {
        $oid = $this->match['probe_oid'] ?? null;

        return is_string($oid) && $oid !== '' ? ltrim($oid, '.') : null;
    }

    public function hasOnuStatusValue(mixed $rawValue): bool
    {
        $map = (array) ($this->statusMap['onu'] ?? []);
        $key = trim((string) $rawValue);

        return array_key_exists($key, $map) || array_key_exists(strtolower($key), $map);
    }

    public function mapOnuStatus(mixed $rawValue): string
    {
        $map = (array) ($this->statusMap['onu'] ?? []);
        $key = trim((string) $rawValue);
        $mapped = $map[$key] ?? $map[strtolower($key)] ?? null;

        if (is_string($mapped) && in_array($mapped, self::VALID_ONU_STATUSES, true)) {
            return $mapped;
        }

        return 'unknown';
    }

    public function mapPonPortStatus(mixed $rawValue): string
    {
        $map = (array) ($this->statusMap['pon_port'] ?? []);
        $key = trim((string) $rawValue);
        $mapped = $map[$key] ?? $map[strtolower($key)] ?? null;

        if (is_string($mapped) && in_array($mapped, ['up', 'down', 'unknown'], true)) {
            return $mapped;
        }

        return 'unknown';
    }

    public function portTemplate(): string
    {
        return (string) ($this->portFormat['pon'] ?? $this->portFormat['pon_template'] ?? $this->portFormat['port_template'] ?? '{frame}/{slot}/{port}');
    }

    public function onuTemplate(): string
    {
        return (string) ($this->portFormat['onu'] ?? $this->portFormat['onu_template'] ?? '{frame}/{slot}/{port}:{onu_id}');
    }

    public function ponPortTemplate(): string
    {
        return $this->portTemplate();
    }

    public function onuPortTemplate(): string
    {
        return $this->onuTemplate();
    }

    public function defaultFrame(): int
    {
        return (int) ($this->portFormat['default_frame'] ?? 1);
    }

    /**
     * Count profile fields per confidence level (high, medium, low).
     *
     * @return array{high: int, medium: int, low: int, total: int, overall: string}
     */
    public function confidenceSummary(): array
    {
        $counts = ['high' => 0, 'medium' => 0, 'low' => 0];

        $collect = static function (mixed $item) use (&$counts): void {
            if (!is_array($item)) {
                return;
            }
            $c = strtolower((string) ($item['confidence'] ?? ''));
            if (array_key_exists($c, $counts)) {
                $counts[$c]++;
            }
        };

        $collect($this->portFormat);
        $collect($this->indexDecoder);
        $collect($this->rxScale);
        $collect($this->statusMap);

        foreach ((array) ($this->snmp['oids'] ?? []) as $oidDef) {
            $collect($oidDef);
        }

        foreach ((array) ($this->cli['commands'] ?? []) as $cmdDef) {
            $collect($cmdDef);
        }

        $total = $counts['high'] + $counts['medium'] + $counts['low'];
        $overall = 'unknown';
        if ($total > 0) {
            if ($counts['low'] > 0) {
                $overall = 'low';
            } elseif ($counts['medium'] > 0) {
                $overall = 'medium';
            } else {
                $overall = 'high';
            }
        }

        return [
            'high' => $counts['high'],
            'medium' => $counts['medium'],
            'low' => $counts['low'],
            'total' => $total,
            'overall' => $overall,
        ];
    }
}

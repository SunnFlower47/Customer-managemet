<?php

namespace Tests\Support;

use App\Contracts\Olt\SnmpClientInterface;
use App\Exceptions\Olt\ConnectionFailedException;
use App\Exceptions\Olt\TimeoutException;
use App\Models\Olt;
use InvalidArgumentException;
use Throwable;

class FakeSnmpClient implements SnmpClientInterface
{
    /** @var array<string, mixed> Legacy scalar map */
    public array $scalars = [];

    /** @var array<string, array<string, mixed>> Legacy subtree walk map */
    public array $walks = [];

    /** @var array<string, mixed> Flat OID map */
    public array $oids = [];

    /** @var array<string, mixed> Optional raw representations for octet_hex columns */
    public array $rawOids = [];

    /** @var list<array<string, mixed>> Recorded OID calls for assertions */
    public array $calls = [];

    /** @var list<string> OID prefixes that should throw TimeoutException */
    public array $timeoutPrefixes = [];

    public ?Throwable $nextException = null;
    public bool $shouldTimeout = false;
    public bool $shouldFailConnection = false;

    public function __construct(array $oids = [], array $rawOids = [])
    {
        foreach ($oids as $k => $v) {
            $this->oids[ltrim((string) $k, '.')] = $v;
        }
        foreach ($rawOids as $k => $v) {
            $this->rawOids[ltrim((string) $k, '.')] = $v;
        }
    }

    public function get(Olt $olt, string $oid, bool $raw = false): mixed
    {
        $key = ltrim($oid, '.');
        $this->calls[] = ['op' => 'get', 'oid' => $oid, 'raw' => $raw];

        $this->checkFailures($olt, $key);

        if ($raw && array_key_exists($key, $this->rawOids)) {
            return $this->rawOids[$key];
        }

        if (array_key_exists($oid, $this->scalars)) {
            return $this->scalars[$oid];
        }
        if (array_key_exists($key, $this->scalars)) {
            return $this->scalars[$key];
        }

        if (array_key_exists($key, $this->oids)) {
            return $this->oids[$key];
        }

        return null;
    }

    public function getNext(Olt $olt, string $oid, bool $raw = false): ?array
    {
        $prefix = ltrim($oid, '.');
        $this->calls[] = ['op' => 'getnext', 'oid' => $oid, 'raw' => $raw];

        $this->checkFailures($olt, $prefix);

        $source = $this->mergedWalkSource($raw);
        foreach ($source as $key => $val) {
            $cleanKey = ltrim((string) $key, '.');
            if ($cleanKey === $prefix || str_starts_with($cleanKey, $prefix . '.')) {
                return ['oid' => $cleanKey, 'value' => $val];
            }
        }

        return null;
    }

    public function walk(
        Olt $olt,
        string $oid,
        int $maxOids = 2000,
        int $delayMs = 0,
        bool $raw = false,
        ?int $maxRepetitions = null
    ): array {
        $effectiveMaxRep = $maxRepetitions ?? (int) config('olt.transport.snmp.max_repetitions', 20);
        if ($effectiveMaxRep <= 0) {
            throw new InvalidArgumentException(
                "SNMP max_repetitions harus > 0 (diterima: {$effectiveMaxRep})."
            );
        }

        $prefix = ltrim($oid, '.');
        $this->calls[] = ['op' => 'walk', 'oid' => $oid, 'max' => $maxOids, 'raw' => $raw];

        $this->checkFailures($olt, $prefix);

        $results = [];

        // Check legacy $this->walks map first
        foreach ($this->walks as $walkPrefix => $rows) {
            $cleanWalkPrefix = ltrim((string) $walkPrefix, '.');
            if ($cleanWalkPrefix === $prefix || str_starts_with($cleanWalkPrefix, $prefix . '.')) {
                foreach ($rows as $k => $v) {
                    $results[(string) $k] = $v;
                }
            }
        }

        // Also check flat $this->oids / $this->rawOids
        $source = $raw ? array_merge($this->oids, $this->rawOids) : $this->oids;
        foreach ($source as $key => $val) {
            if ($key === $prefix || str_starts_with($key, $prefix . '.')) {
                $results[$key] = $val;
            }
        }

        return array_slice($results, 0, max(1, $maxOids), true);
    }

    public function countWalkCalls(string $oid): int
    {
        return count(array_filter($this->calls, fn ($c) => ($c['op'] ?? '') === 'walk' && ($c['oid'] ?? '') === $oid));
    }

    protected function mergedWalkSource(bool $raw): array
    {
        $flat = $raw ? array_merge($this->oids, $this->rawOids) : $this->oids;
        foreach ($this->walks as $rows) {
            foreach ($rows as $k => $v) {
                $flat[ltrim((string) $k, '.')] = $v;
            }
        }
        return $flat;
    }

    protected function checkFailures(Olt $olt, string $oid): void
    {
        if ($this->nextException !== null) {
            $e = $this->nextException;
            $this->nextException = null;
            throw $e;
        }

        if ($this->shouldTimeout) {
            throw new TimeoutException("FakeSnmp timeout untuk {$olt->ip_address}");
        }

        if ($this->shouldFailConnection) {
            throw new ConnectionFailedException("FakeSnmp connection failed untuk {$olt->ip_address}");
        }

        foreach ($this->timeoutPrefixes as $prefix) {
            $clean = ltrim($prefix, '.');
            if ($oid === $clean || str_starts_with($oid, $clean . '.')) {
                throw new TimeoutException("FakeSnmp timeout pada prefix {$clean}");
            }
        }
    }
}

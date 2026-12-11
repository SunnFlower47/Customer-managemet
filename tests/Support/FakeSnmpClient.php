<?php

namespace Tests\Support;

use App\Contracts\Olt\SnmpClientInterface;
use App\Models\Olt;
use Throwable;

class FakeSnmpClient implements SnmpClientInterface
{
    /** @var array<string, mixed> */
    public array $scalars = [];

    /** @var array<string, array<string, mixed>> */
    public array $walks = [];

    /** @var list<array{op: string, oid: string}> */
    public array $calls = [];

    public ?Throwable $nextException = null;

    public function get(Olt $olt, string $oid): mixed
    {
        $this->calls[] = ['op' => 'get', 'oid' => $oid];

        if ($this->nextException !== null) {
            $e = $this->nextException;
            $this->nextException = null;
            throw $e;
        }

        if (array_key_exists($oid, $this->scalars)) {
            return $this->scalars[$oid];
        }

        return null;
    }

    public function walk(Olt $olt, string $oid, int $maxOids = 2000, int $delayMs = 0): array
    {
        $this->calls[] = ['op' => 'walk', 'oid' => $oid, 'max' => $maxOids];

        if ($this->nextException !== null) {
            $e = $this->nextException;
            $this->nextException = null;
            throw $e;
        }

        $base = ltrim($oid, '.');
        $matched = [];

        foreach ($this->walks as $prefix => $rows) {
            if (ltrim((string) $prefix, '.') === $base || str_starts_with(ltrim((string) $prefix, '.'), $base . '.')) {
                foreach ($rows as $k => $v) {
                    $matched[(string) $k] = $v;
                }
            }
        }

        return array_slice($matched, 0, max(1, $maxOids), true);
    }

    public function countWalkCalls(string $oid): int
    {
        return count(array_filter($this->calls, fn ($c) => $c['op'] === 'walk' && $c['oid'] === $oid));
    }
}

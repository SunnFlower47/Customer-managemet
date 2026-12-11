<?php

namespace App\Contracts\Olt;

use App\Models\Olt;

interface SnmpClientInterface
{
    public function get(Olt $olt, string $oid): mixed;

    /**
     * @return array<string, mixed>
     */
    public function walk(Olt $olt, string $oid, int $maxOids = 2000, int $delayMs = 0): array;
}

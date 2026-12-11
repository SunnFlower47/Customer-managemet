<?php

namespace App\Contracts\Olt;

use App\Models\Olt;

interface SnmpClientInterface
{
    /**
     * Perform a single SNMP GET for the given OID.
     *
     * @param bool $raw When true, preserves raw/library formatting (e.g. Hex-STRING / raw octet bytes)
     *                  so binary fields like 8-byte ONU serial numbers are not corrupted.
     */
    public function get(Olt $olt, string $oid, bool $raw = false): mixed;

    /**
     * Perform a single SNMP GETNEXT starting at the given OID.
     *
     * Returns ['oid' => string, 'value' => mixed] when a child OID under the subtree exists,
     * or null when no matching entry exists.
     *
     * @return array{oid: string, value: mixed}|null
     */
    public function getNext(Olt $olt, string $oid, bool $raw = false): ?array;

    /**
     * Walk an SNMP subtree and return associative array [oid => value].
     *
     * @param int      $maxOids         Upper bound on returned OIDs to protect OLT CPU.
     * @param int      $delayMs         Optional delay in milliseconds between batches/requests.
     * @param bool     $raw             Preserve raw/hex octet representation for binary columns.
     * @param int|null $maxRepetitions  GETBULK max-repetitions; MUST be > 0 (defaults to config).
     *
     * @return array<string, mixed>
     */
    public function walk(
        Olt $olt,
        string $oid,
        int $maxOids = 2000,
        int $delayMs = 0,
        bool $raw = false,
        ?int $maxRepetitions = null
    ): array;
}

<?php

namespace App\Services\Olt\Transports;

use App\Contracts\Olt\SnmpClientInterface;
use App\Exceptions\Olt\AuthFailedException;
use App\Exceptions\Olt\ConnectionFailedException;
use App\Exceptions\Olt\TimeoutException;
use App\Exceptions\Olt\UnsupportedOperationException;
use App\Models\Olt;
use InvalidArgumentException;

class SnmpClient implements SnmpClientInterface
{
    public function __construct(
        protected ?int $timeoutMs = null,
        protected ?int $retries = null,
        protected ?int $maxRepetitions = null
    ) {
        $this->timeoutMs ??= (int) config('olt.transport.snmp.timeout_ms', 1500);
        $this->retries ??= (int) config('olt.transport.snmp.retries', 2);
        $this->maxRepetitions ??= (int) config('olt.transport.snmp.max_repetitions', 20);
    }

    /**
     * Validate and return GETBULK max-repetitions.
     * Always enforces > 0 because max-repetitions=0 hangs ZTE C300/C320 V2.1.0 (~45s).
     */
    public function resolveMaxRepetitions(?int $override = null): int
    {
        $value = $override ?? $this->maxRepetitions ?? (int) config('olt.transport.snmp.max_repetitions', 20);
        if ($value <= 0) {
            throw new InvalidArgumentException(
                "SNMP max_repetitions harus > 0 (diterima: {$value}). Nilai 0 dapat membuat OLT ZTE hang."
            );
        }

        return $value;
    }

    public function get(Olt $olt, string $oid, bool $raw = false): mixed
    {
        $this->ensureSnmpExtension();
        $version = $this->normalizeVersion($olt->snmp_version);
        $this->configureRetrievalMode($raw);

        $target = $this->buildTarget($olt);
        $timeoutUs = max(100_000, $this->timeoutMs * 1000);
        $retries = max(0, $this->retries);
        $community = (string) ($olt->snmp_community ?? '');

        if ($version === '3') {
            $result = $this->snmp3Get($olt, $target, $oid, $timeoutUs, $retries);
        } elseif ($version === '1') {
            $result = @snmpget($target, $community, $oid, $timeoutUs, $retries);
        } else {
            $result = @snmp2_get($target, $community, $oid, $timeoutUs, $retries);
        }

        if ($result === false) {
            $this->throwClassifiedError($olt, "SNMP GET {$oid} gagal");
        }

        return $raw ? $result : $this->cleanValue($result);
    }

    public function getNext(Olt $olt, string $oid, bool $raw = false): ?array
    {
        $this->ensureSnmpExtension();
        $version = $this->normalizeVersion($olt->snmp_version);
        $this->configureRetrievalMode($raw);

        $target = $this->buildTarget($olt);
        $timeoutUs = max(100_000, $this->timeoutMs * 1000);
        $retries = max(0, $this->retries);
        $community = (string) ($olt->snmp_community ?? '');
        $normalizedPrefix = ltrim($oid, '.');

        if ($version === '3') {
            $walk = $this->walk($olt, $oid, 1, 0, $raw, 1);
            foreach ($walk as $k => $v) {
                $cleanKey = ltrim((string) $k, '.');
                if (str_starts_with($cleanKey, $normalizedPrefix . '.') || $cleanKey === $normalizedPrefix) {
                    return ['oid' => $cleanKey, 'value' => $v];
                }
            }

            return null;
        }

        $fn = $version === '1' ? 'snmpgetnext' : 'snmp2_getnext';
        if (function_exists($fn)) {
            $result = @$fn($target, $community, $oid, $timeoutUs, $retries);
            if ($result !== false) {
                return [
                    'oid' => $normalizedPrefix . '.0',
                    'value' => $raw ? $result : $this->cleanValue($result),
                ];
            }
        }

        $walk = $this->walk($olt, $oid, 1, 0, $raw, 1);
        foreach ($walk as $k => $v) {
            return ['oid' => ltrim((string) $k, '.'), 'value' => $v];
        }

        return null;
    }

    /**
     * Note on PHP ext-snmp GETBULK limitation:
     * Procedural `snmp2_real_walk()` uses GETNEXT internally and does not expose a GETBULK
     * max-repetitions parameter. When the OOP `\SNMP` class is available, we configure
     * `$session->max_oids = $maxRep` (> 0). In all cases we strictly validate `$maxRep > 0`
     * and cap the returned table per column via `$maxOids`.
     */
    public function walk(
        Olt $olt,
        string $oid,
        int $maxOids = 2000,
        int $delayMs = 0,
        bool $raw = false,
        ?int $maxRepetitions = null
    ): array {
        $maxRep = $this->resolveMaxRepetitions($maxRepetitions);
        $this->ensureSnmpExtension();
        $version = $this->normalizeVersion($olt->snmp_version);
        $this->configureRetrievalMode($raw);

        $target = $this->buildTarget($olt);
        $timeoutUs = max(100_000, $this->timeoutMs * 1000);
        $retries = max(0, $this->retries);
        $community = (string) ($olt->snmp_community ?? '');

        $rows = false;
        if ($version === '3') {
            $rows = $this->snmp3Walk($olt, $target, $oid, $timeoutUs, $retries);
        } elseif ($version === '2c' && class_exists(\SNMP::class)) {
            try {
                $session = new \SNMP(\SNMP::VERSION_2C, $target, $community, $timeoutUs, $retries);
                $session->valueretrieval = $raw ? SNMP_VALUE_LIBRARY : SNMP_VALUE_PLAIN;
                $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
                $session->max_oids = $maxRep;
                $rows = @$session->walk($oid, false, $maxRep, $maxOids);
                $session->close();
            } catch (\Throwable) {
                $rows = false;
            }
        }

        if ($rows === false) {
            if ($version === '1') {
                $rows = @snmp_real_walk($target, $community, $oid, $timeoutUs, $retries);
            } else {
                $rows = @snmp2_real_walk($target, $community, $oid, $timeoutUs, $retries);
            }
        }

        if ($rows === false || !is_array($rows)) {
            $this->throwClassifiedError($olt, "SNMP WALK {$oid} gagal");
        }

        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }

        $limited = [];
        $count = 0;
        foreach ($rows as $key => $val) {
            $limited[ltrim((string) $key, '.')] = $raw ? $val : $this->cleanValue($val);
            $count++;
            if ($maxOids > 0 && $count >= $maxOids) {
                break;
            }
        }

        return $limited;
    }

    protected function configureRetrievalMode(bool $raw): void
    {
        if (function_exists('snmp_set_valueretrieval')) {
            if ($raw && defined('SNMP_VALUE_LIBRARY')) {
                @snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
            } elseif (defined('SNMP_VALUE_PLAIN')) {
                @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
            }
        }

        if (function_exists('snmp_set_oid_output_format') && defined('SNMP_OID_OUTPUT_NUMERIC')) {
            @snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        }

        if (function_exists('snmp_set_quick_print')) {
            @snmp_set_quick_print(!$raw);
        }
    }

    protected function ensureSnmpExtension(): void
    {
        if (!extension_loaded('snmp') || !function_exists('snmp2_get')) {
            throw new UnsupportedOperationException('Ekstensi PHP SNMP tidak terpasang pada server ini.');
        }
    }

    protected function normalizeVersion(?string $version): string
    {
        $v = strtolower(trim((string) ($version ?: '2c')));
        if (!in_array($v, ['1', '2c', '3'], true)) {
            throw new UnsupportedOperationException("Versi SNMP '{$version}' tidak didukung (gunakan 1, 2c, atau 3).");
        }

        return $v;
    }

    protected function snmp3Get(Olt $olt, string $target, string $oid, int $timeoutUs, int $retries): mixed
    {
        if (!function_exists('snmp3_get')) {
            throw new UnsupportedOperationException('SNMPv3 tidak didukung oleh ekstensi PHP SNMP pada server ini (tidak boleh downgrade diam-diam ke v2c).');
        }

        $secName = (string) ($olt->username ?: $olt->snmp_community ?: '');
        $authPass = (string) ($olt->decrypted_password ?? '');

        if ($secName === '') {
            throw new AuthFailedException('SNMPv3 membutuhkan username/security name.');
        }

        $secLevel = $authPass !== '' ? 'authPriv' : 'noAuthNoPriv';
        $authProto = $authPass !== '' ? 'SHA' : '';
        $privProto = $authPass !== '' ? 'AES' : '';

        return @snmp3_get($target, $secName, $secLevel, $authProto, $authPass, $privProto, $authPass, $oid, $timeoutUs, $retries);
    }

    protected function snmp3Walk(Olt $olt, string $target, string $oid, int $timeoutUs, int $retries): mixed
    {
        if (!function_exists('snmp3_real_walk')) {
            throw new UnsupportedOperationException('SNMPv3 walk tidak didukung oleh ekstensi PHP SNMP pada server ini (tidak boleh downgrade diam-diam ke v2c).');
        }

        $secName = (string) ($olt->username ?: $olt->snmp_community ?: '');
        $authPass = (string) ($olt->decrypted_password ?? '');

        if ($secName === '') {
            throw new AuthFailedException('SNMPv3 membutuhkan username/security name.');
        }

        $secLevel = $authPass !== '' ? 'authPriv' : 'noAuthNoPriv';
        $authProto = $authPass !== '' ? 'SHA' : '';
        $privProto = $authPass !== '' ? 'AES' : '';

        return @snmp3_real_walk($target, $secName, $secLevel, $authProto, $authPass, $privProto, $authPass, $oid, $timeoutUs, $retries);
    }

    protected function buildTarget(Olt $olt): string
    {
        $port = (int) ($olt->port ?: 161);
        return "{$olt->ip_address}:{$port}";
    }

    protected function cleanValue(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);
        if (preg_match('/^(STRING|INTEGER|Counter32|Counter64|Gauge32|Timeticks|OID|IpAddress|Hex-STRING):\s*(.*)$/i', $trimmed, $m)) {
            $trimmed = trim($m[2]);
        }

        return trim($trimmed, "\"'");
    }

    protected function throwClassifiedError(Olt $olt, string $prefix): never
    {
        $last = error_get_last();
        $detail = (string) ($last['message'] ?? 'No response');
        $lower = strtolower($detail);

        if (str_contains($lower, 'timeout') || str_contains($lower, 'no response')) {
            throw new TimeoutException("{$prefix} ({$olt->ip_address}): timeout.");
        }

        if (str_contains($lower, 'auth') || str_contains($lower, 'community') || str_contains($lower, 'security')) {
            throw new AuthFailedException("{$prefix} ({$olt->ip_address}): autentikasi SNMP gagal.");
        }

        throw new ConnectionFailedException("{$prefix} ({$olt->ip_address}): {$detail}");
    }
}

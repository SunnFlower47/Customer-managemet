<?php

namespace App\Services\Olt\Transports;

use App\Contracts\Olt\SnmpClientInterface;
use App\Exceptions\Olt\AuthFailedException;
use App\Exceptions\Olt\ConnectionFailedException;
use App\Exceptions\Olt\TimeoutException;
use App\Exceptions\Olt\UnsupportedOperationException;
use App\Models\Olt;
use Throwable;

class SnmpClient implements SnmpClientInterface
{
    public function get(Olt $olt, string $oid): mixed
    {
        $this->assertExtensionLoaded();
        $version = $this->normalizeVersion($olt->snmp_version ?? '2c');
        $target = $this->formatTarget($olt);
        $timeoutUs = max(100000, (int) config('olt.transport.snmp.timeout_ms', 1500) * 1000);
        $retries = max(0, (int) config('olt.transport.snmp.retries', 2));

        if (class_exists(\SNMP::class)) {
            return $this->withOoSession($olt, $version, $target, $timeoutUs, $retries, function (\SNMP $session) use ($oid) {
                $value = @$session->get($oid, true);
                $this->throwIfSessionError($session, 'SNMP GET gagal');

                return $value;
            });
        }

        return $this->withPlainRetrieval(function () use ($version, $target, $olt, $oid, $timeoutUs, $retries) {
            $community = (string) ($olt->snmp_community ?? 'public');
            $lastError = null;

            set_error_handler(function (int $severity, string $message) use (&$lastError) {
                $lastError = $message;
                return true;
            });

            try {
                if ($version === '1') {
                    $result = snmpget($target, $community, $oid, $timeoutUs, $retries);
                } elseif ($version === '2c') {
                    if (!function_exists('snmp2_get')) {
                        throw new UnsupportedOperationException('Fungsi snmp2_get tidak tersedia; tidak melakukan downgrade ke SNMPv1.');
                    }
                    $result = snmp2_get($target, $community, $oid, $timeoutUs, $retries);
                } else {
                    throw new UnsupportedOperationException('SNMPv3 membutuhkan kelas ekstensi \SNMP.');
                }
            } finally {
                restore_error_handler();
            }

            if ($result === false) {
                $this->classifyErrorMessage($lastError ?? 'SNMP GET tidak merespons');
            }

            return $result;
        });
    }

    public function walk(Olt $olt, string $oid, int $maxOids = 2000, int $delayMs = 0): array
    {
        $this->assertExtensionLoaded();
        $version = $this->normalizeVersion($olt->snmp_version ?? '2c');
        $target = $this->formatTarget($olt);
        $timeoutUs = max(100000, (int) config('olt.transport.snmp.timeout_ms', 1500) * 1000);
        $retries = max(0, (int) config('olt.transport.snmp.retries', 2));
        $maxOids = max(1, $maxOids);

        if ($delayMs > 0) {
            usleep(min($delayMs, 500) * 1000);
        }

        if (class_exists(\SNMP::class)) {
            return $this->withOoSession($olt, $version, $target, $timeoutUs, $retries, function (\SNMP $session) use ($oid, $maxOids) {
                $rows = @$session->walk($oid, true, $maxOids);
                $this->throwIfSessionError($session, 'SNMP WALK gagal');

                if (!is_array($rows)) {
                    return [];
                }

                return array_slice($rows, 0, $maxOids, true);
            });
        }

        return $this->withPlainRetrieval(function () use ($version, $target, $olt, $oid, $timeoutUs, $retries, $maxOids) {
            $community = (string) ($olt->snmp_community ?? 'public');
            $lastError = null;

            set_error_handler(function (int $severity, string $message) use (&$lastError) {
                $lastError = $message;
                return true;
            });

            try {
                if ($version === '1') {
                    $result = snmprealwalk($target, $community, $oid, $timeoutUs, $retries);
                } elseif ($version === '2c') {
                    if (!function_exists('snmp2_real_walk')) {
                        throw new UnsupportedOperationException('Fungsi snmp2_real_walk tidak tersedia; tidak melakukan downgrade ke SNMPv1.');
                    }
                    $result = snmp2_real_walk($target, $community, $oid, $timeoutUs, $retries);
                } else {
                    throw new UnsupportedOperationException('SNMPv3 membutuhkan kelas ekstensi \SNMP.');
                }
            } finally {
                restore_error_handler();
            }

            if ($result === false) {
                $this->classifyErrorMessage($lastError ?? 'SNMP WALK gagal');
            }

            return is_array($result) ? array_slice($result, 0, $maxOids, true) : [];
        });
    }

    protected function normalizeVersion(?string $version): string
    {
        $normalized = strtolower(trim((string) ($version ?: '2c')));
        $normalized = ltrim($normalized, 'v');

        if (!in_array($normalized, ['1', '2c', '3'], true)) {
            throw new UnsupportedOperationException("Versi SNMP '{$version}' tidak didukung.");
        }

        return $normalized;
    }

    protected function assertExtensionLoaded(): void
    {
        if (!extension_loaded('snmp') && !class_exists(\SNMP::class) && !function_exists('snmpget')) {
            throw new UnsupportedOperationException('Ekstensi PHP SNMP (php-snmp) belum terpasang pada server.');
        }
    }

    protected function formatTarget(Olt $olt): string
    {
        $port = $olt->port ?: 161;

        return $port === 161 ? (string) $olt->ip_address : "{$olt->ip_address}:{$port}";
    }

    protected function withPlainRetrieval(callable $callback): mixed
    {
        $previous = function_exists('snmp_get_valueretrieval') ? snmp_get_valueretrieval() : null;
        if (function_exists('snmp_set_valueretrieval') && defined('SNMP_VALUE_PLAIN')) {
            snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
        }

        try {
            return $callback();
        } finally {
            if ($previous !== null && function_exists('snmp_set_valueretrieval')) {
                snmp_set_valueretrieval($previous);
            }
        }
    }

    protected function withOoSession(
        Olt $olt,
        string $version,
        string $target,
        int $timeoutUs,
        int $retries,
        callable $callback
    ): mixed {
        $ooVersion = match ($version) {
            '1' => \SNMP::VERSION_1,
            '2c' => \SNMP::VERSION_2c,
            '3' => \SNMP::VERSION_3,
        };

        $communityOrSecName = (string) ($version === '3'
            ? ($olt->username ?? '')
            : ($olt->snmp_community ?? 'public'));

        if ($version === '3' && $communityOrSecName === '') {
            throw new AuthFailedException('SNMPv3 membutuhkan username/securityName; tidak melakukan downgrade ke v1/v2c.');
        }

        try {
            $session = new \SNMP($ooVersion, $target, $communityOrSecName, $timeoutUs, $retries);
            $session->valueretrieval = SNMP_VALUE_PLAIN;
            $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
            $session->exceptions_enabled = 0;

            return $callback($session);
        } catch (TimeoutException | AuthFailedException | ConnectionFailedException | UnsupportedOperationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ConnectionFailedException('Koneksi SNMP gagal: ' . $e->getMessage(), previous: $e);
        } finally {
            if (isset($session)) {
                @$session->close();
            }
        }
    }

    protected function throwIfSessionError(\SNMP $session, string $context): void
    {
        $errno = $session->getErrno();
        if ($errno === 0) {
            return;
        }

        $msg = "{$context}: " . $session->getError();
        if ($errno === \SNMP::ERRNO_TIMEOUT) {
            throw new TimeoutException($msg);
        }
        if (in_array($errno, [\SNMP::ERRNO_AUTH_FAILURE ?? -1], true)) {
            throw new AuthFailedException($msg);
        }

        $this->classifyErrorMessage($msg);
    }

    protected function classifyErrorMessage(string $message): never
    {
        $lower = strtolower($message);
        if (str_contains($lower, 'timeout') || str_contains($lower, 'no response')) {
            throw new TimeoutException($message);
        }
        if (str_contains($lower, 'auth') || str_contains($lower, 'community') || str_contains($lower, 'authorization')) {
            throw new AuthFailedException($message);
        }

        throw new ConnectionFailedException($message);
    }
}

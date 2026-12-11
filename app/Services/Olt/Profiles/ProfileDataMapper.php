<?php

namespace App\Services\Olt\Profiles;

use App\ValueObjects\Olt\PonLocation;

class ProfileDataMapper
{
    /**
     * Extract index parts (slot/port/onu_id or ifIndex) from a full OID given a base table OID.
     *
     * @return array<string, int|string>
     */
    public static function extractIndexParts(string $fullOid, string $baseOid, string $indexFormat = '{slot}.{port}.{onu_id}'): array
    {
        $full = ltrim($fullOid, '.');
        $base = ltrim($baseOid, '.');

        if (!str_starts_with($full, $base . '.')) {
            return [];
        }

        $suffix = substr($full, strlen($base) + 1);
        $parts = explode('.', $suffix);
        $tokens = explode('.', trim($indexFormat));
        $result = ['_suffix' => $suffix];

        foreach ($tokens as $idx => $token) {
            if (!isset($parts[$idx])) {
                continue;
            }
            $key = trim($token, '{}');
            $result[$key] = (int) $parts[$idx];
        }

        return $result;
    }

    public static function buildPonLocation(array $indexParts, int $defaultFrame = 1): PonLocation
    {
        return new PonLocation(
            frame: (int) ($indexParts['frame'] ?? $defaultFrame),
            slot: (int) ($indexParts['slot'] ?? $indexParts['card'] ?? 1),
            port: (int) ($indexParts['port'] ?? 1),
            onuId: isset($indexParts['onu_id']) ? (int) $indexParts['onu_id'] : null
        );
    }

    public static function convertNumeric(mixed $raw, array $unitConfig = []): ?float
    {
        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            return null;
        }

        $num = (float) $raw;
        $invalidValues = array_map('floatval', (array) ($unitConfig['invalid_values'] ?? []));
        if (in_array($num, $invalidValues, true)) {
            return null;
        }

        $scale = (float) ($unitConfig['scale'] ?? 1.0);
        $offset = (float) ($unitConfig['offset'] ?? 0.0);

        return round(($num * $scale) + $offset, 2);
    }

    /**
     * Parse CLI text using profile regex definition (mode: single|lines).
     *
     * @return array<int, array<string, string>>|array<string, string>
     */
    public static function parseCli(string $output, array $parserConfig): array
    {
        $regex = (string) ($parserConfig['regex'] ?? '');
        $mode = strtolower((string) ($parserConfig['mode'] ?? 'lines'));

        if ($regex === '' || @preg_match($regex, '') === false) {
            return [];
        }

        if ($mode === 'single') {
            if (preg_match($regex, $output, $match) === 1) {
                return self::extractNamedGroups($match);
            }

            return [];
        }

        $rows = [];
        foreach (preg_split('/\r?\n/', $output) as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '') {
                continue;
            }
            if (preg_match($regex, $trimmed, $match) === 1) {
                $extracted = self::extractNamedGroups($match);
                if (!empty($extracted)) {
                    $rows[] = $extracted;
                }
            }
        }

        return $rows;
    }

    /**
     * @param array<int|string, string> $match
     * @return array<string, string>
     */
    protected static function extractNamedGroups(array $match): array
    {
        $named = [];
        foreach ($match as $key => $value) {
            if (is_string($key)) {
                $named[$key] = trim($value);
            }
        }

        return $named;
    }
}

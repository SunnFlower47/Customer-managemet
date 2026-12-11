<?php

namespace App\Services\Olt\Profiles;

class ProfileDataMapper
{
    /**
     * Extract numeric index parts after stripping the base OID prefix.
     *
     * @return list<int>
     */
    public static function extractIndexParts(string $fullOid, string $baseOid): array
    {
        $full = ltrim($fullOid, '.');
        $base = rtrim(ltrim($baseOid, '.'), '.');

        if (!str_starts_with($full, $base . '.')) {
            return [];
        }

        $suffix = substr($full, strlen($base) + 1);
        if ($suffix === '') {
            return [];
        }

        return array_values(array_map('intval', explode('.', $suffix)));
    }

    /**
     * Decode a 32-bit ZTE ifIndex into frame/slot/port according to declarative profile config.
     *
     * @return array{frame: int, slot: int, port: int}
     */
    public static function decodeIndex(int $ifIndex, array $decoder, int $defaultFrame = 1): array
    {
        $scheme = strtolower((string) ($decoder['scheme'] ?? ''));

        if ($scheme === 'zte_1012') {
            return [
                'frame' => $defaultFrame,
                'slot' => ($ifIndex >> 16) & 0xFF,
                'port' => ($ifIndex >> 8) & 0xFF,
            ];
        }

        if ($scheme === 'zte_1082') {
            return [
                'frame' => $defaultFrame,
                'slot' => ($ifIndex >> 8) & 0xFF,
                'port' => $ifIndex & 0xFF,
            ];
        }

        $slotShift = (int) ($decoder['slot_shift'] ?? 8);
        $slotMask = (int) ($decoder['slot_mask'] ?? 0xFF);
        $portShift = (int) ($decoder['port_shift'] ?? 0);
        $portMask = (int) ($decoder['port_mask'] ?? 0xFF);

        return [
            'frame' => $defaultFrame,
            'slot' => ($ifIndex >> $slotShift) & $slotMask,
            'port' => ($ifIndex >> $portShift) & $portMask,
        ];
    }

    /**
     * Encode slot/port into a 32-bit ZTE ifIndex for a given MIB scheme.
     */
    public static function encodeIndex(int $slot, int $port, string $scheme): int
    {
        if (strtolower($scheme) === 'zte_1012') {
            return 0x10000000 | (($slot & 0xFF) << 16) | (($port & 0xFF) << 8);
        }

        return 0x11010000 + (($slot & 0xFF) * 0x100) + ($port & 0xFF);
    }

    /**
     * Parse GPON interface name (e.g. gpon-olt_1/2/3 or gpon_olt-1/2/3) into frame/slot/port.
     *
     * @return array{frame: int, slot: int, port: int}|null
     */
    public static function parseIfNameSlotPort(string $ifName): ?array
    {
        if (preg_match('/gpon[-_](?:olt|onu)[-_](\d+)\/(\d+)\/(\d+)/i', $ifName, $m)) {
            return [
                'frame' => (int) $m[1],
                'slot' => (int) $m[2],
                'port' => (int) $m[3],
            ];
        }

        return null;
    }

    /**
     * Decode an ONU Serial Number from raw SNMP octet bytes, Hex-STRING, or prefixed string.
     *
     * For 8-byte binary/hex serial numbers:
     * - First 4 bytes -> ASCII vendor code (e.g. ZTEG, HWTC)
     * - Last 4 bytes  -> ALWAYS 8 uppercase hex digits (even if bytes happen to be printable ASCII)
     */
    public static function decodeOctetHexSerial(mixed $raw, ?string $stripPrefix = null): string
    {
        if ($raw === null) {
            return '';
        }

        $str = (string) $raw;

        // Strip SNMP library type prefix if present
        if (preg_match('/^Hex-STRING:\s*(.+)$/is', trim($str), $m)) {
            $hexBytes = self::parseHexByteSequence($m[1]);
            if (count($hexBytes) === 8) {
                return self::formatEightByteSerial($hexBytes);
            }
        }

        if (preg_match('/^STRING:\s*"?(.*?)"?$/is', trim($str), $m)) {
            $str = $m[1];
        }

        // Handle raw 8-byte binary string directly (crucial when last 4 bytes are printable ASCII)
        if (strlen($str) === 8) {
            $bytes = array_values(unpack('C8', $str));
            return self::formatEightByteSerial($bytes);
        }

        $trimmed = trim($str, " \t\r\n\"'");

        // Handle space/colon/dash separated 8-byte hex (e.g. "5A 54 45 47 41 42 43 44")
        $hexBytes = self::parseHexByteSequence($trimmed);
        if (count($hexBytes) === 8) {
            return self::formatEightByteSerial($hexBytes);
        }

        // Handle 16-char pure hex string (e.g. "5A54454741424344" or "0x5A54454741424344")
        $cleanHex = preg_replace('/^0x/i', '', $trimmed);
        if (preg_match('/^[0-9A-Fa-f]{16}$/', $cleanHex)) {
            $bytes = [];
            for ($i = 0; $i < 16; $i += 2) {
                $bytes[] = hexdec(substr($cleanHex, $i, 2));
            }
            return self::formatEightByteSerial($bytes);
        }

        // Handle string serial with optional prefix stripping (e.g. "1,ZTEGC1234567")
        if ($stripPrefix !== null && $stripPrefix !== '' && str_starts_with($trimmed, $stripPrefix)) {
            $trimmed = substr($trimmed, strlen($stripPrefix));
        }

        return strtoupper(trim($trimmed));
    }

    /**
     * Format 8 byte values into 4 ASCII vendor chars + 8 uppercase hex chars.
     *
     * @param list<int> $bytes
     */
    protected static function formatEightByteSerial(array $bytes): string
    {
        $vendor = '';
        for ($i = 0; $i < 4; $i++) {
            $b = $bytes[$i];
            $vendor .= ($b >= 32 && $b <= 126) ? chr($b) : sprintf('%02X', $b);
        }

        $tail = '';
        for ($i = 4; $i < 8; $i++) {
            $tail .= sprintf('%02X', $bytes[$i]);
        }

        return strtoupper($vendor . $tail);
    }

    /**
     * @return list<int>
     */
    protected static function parseHexByteSequence(string $input): array
    {
        $tokens = preg_split('/[\s:\-]+/', trim($input)) ?: [];
        if (count($tokens) !== 8) {
            return [];
        }

        $bytes = [];
        foreach ($tokens as $tok) {
            if (!preg_match('/^[0-9A-Fa-f]{2}$/', $tok)) {
                return [];
            }
            $bytes[] = (int) hexdec($tok);
        }

        return $bytes;
    }

    /**
     * Scale raw RX optical power value using named profile strategy, sentinel checks,
     * and physical sanity range (-40.0 .. +10.0 dBm).
     *
     * @return array{value: ?float, out_of_range: bool, sentinel: bool}
     */
    public static function scaleRxPower(mixed $raw, array $scaleConfig): array
    {
        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            return ['value' => null, 'out_of_range' => false, 'sentinel' => true];
        }

        $num = (float) $raw;
        $intVal = (int) round($num);

        // Sentinel checks
        $sentinels = array_map('intval', (array) ($scaleConfig['sentinels'] ?? [65535, -32768]));
        $minSentinel = isset($scaleConfig['min_sentinel']) ? (float) $scaleConfig['min_sentinel'] : -80000.0;
        $maxSentinel = isset($scaleConfig['max_sentinel']) ? (float) $scaleConfig['max_sentinel'] : 2147480000.0;

        if (in_array($intVal, $sentinels, true) || $num <= $minSentinel || $num >= $maxSentinel) {
            return ['value' => null, 'out_of_range' => false, 'sentinel' => true];
        }

        $strategy = strtolower((string) ($scaleConfig['strategy'] ?? 'linear_0_002_minus_30'));
        $dbm = null;

        if ($strategy === 'linear_0_002_minus_30') {
            $dbm = round($num * 0.002 - 30.0, 3);
        } elseif ($strategy === 'multi_range') {
            if ($num >= 1 && $num <= 65534) {
                $signed16 = $intVal >= 32768 ? $intVal - 65536 : $intVal;
                $dbm = round($signed16 * 0.002 - 30.0, 3);
            } elseif ($num >= -50000 && $num <= -3000) {
                $dbm = round($num / 1000.0, 3);
            } elseif ($num >= -500 && $num <= -5) {
                $dbm = round($num / 10.0, 3);
            } else {
                return ['value' => null, 'out_of_range' => true, 'sentinel' => false];
            }
        } else {
            $dbm = self::convertUnit($num, $scaleConfig);
        }

        $validMin = (float) ($scaleConfig['valid_min'] ?? -40.0);
        $validMax = (float) ($scaleConfig['valid_max'] ?? 10.0);

        if ($dbm === null || $dbm < $validMin || $dbm > $validMax) {
            return ['value' => null, 'out_of_range' => true, 'sentinel' => false];
        }

        return ['value' => $dbm, 'out_of_range' => false, 'sentinel' => false];
    }

    /**
     * Apply unit conversion defined in profile OID metadata (scale + offset + invalid_values).
     */
    public static function convertUnit(mixed $rawValue, array $oidDef): ?float
    {
        if ($rawValue === null || $rawValue === '' || !is_numeric($rawValue)) {
            return null;
        }

        $unitCfg = isset($oidDef['unit']) && is_array($oidDef['unit']) ? $oidDef['unit'] : $oidDef;
        $val = (float) $rawValue;

        $invalidValues = array_map('floatval', (array) ($unitCfg['invalid_values'] ?? []));
        if (in_array($val, $invalidValues, true)) {
            return null;
        }

        $scale = isset($unitCfg['scale']) ? (float) $unitCfg['scale'] : 1.0;
        $offset = isset($unitCfg['offset']) ? (float) $unitCfg['offset'] : 0.0;

        return round(($val * $scale) + $offset, 3);
    }

    /**
     * Parse CLI text output using a named-group regex parser definition.
     * Preserved for backward compatibility (returns matched rows only).
     *
     * @return array<int|string, mixed>
     */
    public static function parseCli(string $rawOutput, array $parser): array
    {
        $regex = (string) ($parser['regex'] ?? '');
        $mode = (string) ($parser['mode'] ?? 'multiline');

        if ($regex === '') {
            return [];
        }

        if ($mode === 'single') {
            if (@preg_match($regex, $rawOutput, $matches) === 1) {
                return self::onlyNamedGroups($matches);
            }

            return [];
        }

        return self::parseCliWithUnparsed($rawOutput, $parser)['rows'];
    }

    /**
     * Parse CLI text output and also report unrecognized non-empty lines as unparsed_lines.
     *
     * @return array{rows: list<array<string, string>>, unparsed_lines: list<string>}
     */
    public static function parseCliWithUnparsed(string $rawOutput, array $parser): array
    {
        $regex = (string) ($parser['regex'] ?? '');
        if ($regex === '') {
            return ['rows' => [], 'unparsed_lines' => []];
        }

        $rows = [];
        $unparsed = [];
        $lines = preg_split('/\r\n|\r|\n/', $rawOutput) ?: [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || preg_match('/^[-=]{3,}$/', $trimmed)) {
                continue;
            }

            if (@preg_match($regex, $line, $matches) === 1) {
                $rows[] = self::onlyNamedGroups($matches);
            } else {
                $unparsed[] = $trimmed;
            }
        }

        return [
            'rows' => $rows,
            'unparsed_lines' => $unparsed,
        ];
    }

    /**
     * @param array<int|string, string> $matches
     * @return array<string, string>
     */
    protected static function onlyNamedGroups(array $matches): array
    {
        $named = [];
        foreach ($matches as $key => $val) {
            if (is_string($key) && $val !== '') {
                $named[$key] = trim($val);
            }
        }

        return $named;
    }
}

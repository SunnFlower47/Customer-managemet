<?php

namespace App\Console\Commands;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\Olt\TelnetClientInterface;
use App\Models\Olt;
use App\Services\Olt\Profiles\OltProfileRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class OltProbeCommand extends Command
{
    protected $signature = 'olt:probe
        {olt : ID atau kode_olt}
        {--walk= : Base OID opsional untuk walk bertahap}
        {--max= : Batas maksimum OID pada --walk (default 2000)}
        {--cmd= : Perintah CLI read-only opsional (hanya awalan show / display)}';

    protected $description = 'Read-only probe to capture sanitized OLT MIB-II/IF-MIB/SNMP/CLI output for building vendor profiles';

    public function handle(
        SnmpClientInterface $snmp,
        TelnetClientInterface $telnet,
        OltProfileRegistry $registry
    ): int {
        $identifier = trim((string) $this->argument('olt'));
        $olt = is_numeric($identifier)
            ? Olt::find((int) $identifier)
            : Olt::where('kode_olt', $identifier)->first();

        if (!$olt) {
            $this->error("OLT '{$identifier}' tidak ditemukan.");
            return self::FAILURE;
        }

        $cmd = $this->option('cmd');
        if ($cmd !== null && !$this->isReadOnlyCommand((string) $cmd)) {
            $this->error("Perintah CLI ditolak: '{$cmd}'. Probe hanya mengizinkan perintah read-only berawalan 'show' atau 'display' tanpa metakarakter/aksi tulis.");
            return self::FAILURE;
        }

        $walkOid = $this->option('walk');
        if ($walkOid !== null && !preg_match('/^\.?[0-9]+(\.[0-9]+)*$/', (string) $walkOid)) {
            $this->error("Format OID --walk tidak valid: '{$walkOid}'.");
            return self::FAILURE;
        }

        $defaultMax = (int) config('olt.probe.default_max_oids', 2000);
        $maxOids = $this->option('max') !== null ? max(1, min((int) $this->option('max'), 5000)) : $defaultMax;
        $delayMs = max(0, (int) config('olt.probe.walk_delay_ms', 25));

        $report = [
            'probed_at' => now()->setTimezone('Asia/Jakarta')->toIso8601String(),
            'olt' => [
                'kode_olt' => $olt->kode_olt,
                'vendor' => $olt->vendor,
                'model' => $olt->model,
                'ip_masked' => self::maskIp((string) $olt->ip_address),
                'connection_type' => $olt->connection_type,
            ],
            'mib_ii' => [],
            'if_mib' => [],
            'walk' => null,
            'cli_cmd' => null,
            'detected_profile' => null,
        ];

        $secrets = array_values(array_filter([
            $olt->ip_address,
            $olt->snmp_community,
            $olt->username,
            $olt->decrypted_password,
        ], fn ($v) => is_string($v) && $v !== ''));

        $onus = $olt->onus()->with('pelanggan')->get(['id', 'olt_id', 'pelanggan_id', 'nama', 'description', 'serial_number', 'mac_address']);
        $piiLiterals = [];
        $fallbackIdentifiers = [];
        foreach ($onus as $onu) {
            foreach ([$onu->nama, $onu->description, $onu->pelanggan?->nama] as $freeVal) {
                if (is_string($freeVal) && strlen(trim($freeVal)) >= 3) {
                    $piiLiterals[] = trim($freeVal);
                }
            }
            foreach ([$onu->serial_number, $onu->mac_address] as $idVal) {
                if (is_string($idVal) && strlen(trim($idVal)) >= 6) {
                    $fallbackIdentifiers[] = trim($idVal);
                }
            }
        }
        $piiLiterals = array_values(array_unique($piiLiterals));
        $fallbackIdentifiers = array_values(array_unique($fallbackIdentifiers));

        $probeFacts = [];

        // 1. Standard MIB-II + IF-MIB SNMP check
        try {
            $std = (array) config('olt.standard_oids', []);
            $sysDescr = (string) ($snmp->get($olt, $std['sysDescr'] ?? '1.3.6.1.2.1.1.1.0') ?? '');
            $sysObjectId = (string) ($snmp->get($olt, $std['sysObjectID'] ?? '1.3.6.1.2.1.1.2.0') ?? '');
            $sysUpTime = (string) ($snmp->get($olt, $std['sysUpTime'] ?? '1.3.6.1.2.1.1.3.0') ?? '');
            $sysName = (string) ($snmp->get($olt, $std['sysName'] ?? '1.3.6.1.2.1.1.5.0') ?? '');

            $probeFacts = [
                'sysDescr' => $sysDescr,
                'sysObjectID' => $sysObjectId,
            ];

            $report['mib_ii'] = [
                'success' => true,
                'sysDescr' => self::maskSensitiveText($sysDescr, $secrets, $piiLiterals, false, $fallbackIdentifiers),
                'sysObjectID' => self::maskSensitiveText($sysObjectId, $secrets, $piiLiterals, false, $fallbackIdentifiers),
                'sysUpTime' => self::maskSensitiveText($sysUpTime, $secrets, $piiLiterals, false, $fallbackIdentifiers),
                'sysName' => self::maskSensitiveText($sysName, $secrets, $piiLiterals, false, $fallbackIdentifiers),
            ];

            // Test IF-MIB
            $ifDescrs = $snmp->walk($olt, $std['ifDescr'] ?? '1.3.6.1.2.1.2.2.1.2', min(200, $maxOids), $delayMs);
            $ifStatuses = $snmp->walk($olt, $std['ifOperStatus'] ?? '1.3.6.1.2.1.2.2.1.8', min(200, $maxOids), $delayMs);
            $report['if_mib'] = [
                'interface_count' => count($ifDescrs),
                'sample_ifDescr' => array_slice(
                    array_map(fn ($v) => self::maskSensitiveText((string) $v, $secrets, $piiLiterals, true, $fallbackIdentifiers), $ifDescrs),
                    0,
                    10,
                    true
                ),
                'sample_ifOperStatus' => array_slice($ifStatuses, 0, 10, true),
            ];
        } catch (Throwable $e) {
            $report['mib_ii'] = [
                'success' => false,
                'error' => self::maskSensitiveText($e->getMessage(), $secrets, $piiLiterals, false, $fallbackIdentifiers),
            ];
        }

        // 2. Optional OID walk
        if ($walkOid !== null) {
            try {
                $walkRows = $snmp->walk($olt, (string) $walkOid, $maxOids, $delayMs);
                $maskedRows = [];
                foreach ($walkRows as $oidKey => $val) {
                    $maskedRows[(string) $oidKey] = self::maskSensitiveText((string) $val, $secrets, $piiLiterals, true, $fallbackIdentifiers);
                }

                $report['walk'] = [
                    'base_oid' => (string) $walkOid,
                    'max_oids' => $maxOids,
                    'count' => count($maskedRows),
                    'rows' => $maskedRows,
                ];
            } catch (Throwable $e) {
                $report['walk'] = [
                    'base_oid' => (string) $walkOid,
                    'error' => self::maskSensitiveText($e->getMessage(), $secrets, $piiLiterals, false, $fallbackIdentifiers),
                ];
            }
        }

        // 3. Optional read-only CLI command
        if ($cmd !== null) {
            try {
                $rawCli = $telnet->execute($olt, trim((string) $cmd));
                if (stripos((string) $cmd, 'version') !== false) {
                    $probeFacts['show_version'] = $rawCli;
                }

                $report['cli_cmd'] = [
                    'command' => trim((string) $cmd),
                    'output' => self::maskSensitiveText($rawCli, $secrets, $piiLiterals, false, $fallbackIdentifiers),
                ];
            } catch (Throwable $e) {
                $report['cli_cmd'] = [
                    'command' => trim((string) $cmd),
                    'error' => self::maskSensitiveText($e->getMessage(), $secrets, $piiLiterals, false, $fallbackIdentifiers),
                ];
            }
        }

        // Match against profile registry
        $detected = $registry->resolve($olt, $probeFacts);
        if ($detected) {
            $report['detected_profile'] = [
                'id' => $detected->id,
                'name' => $detected->name,
                'verified' => $detected->verified,
            ];
        }

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $olt->kode_olt) ?: 'olt_' . $olt->id;
        $storageDir = trim((string) config('olt.probe.storage_dir', 'olt-probe'), '/');
        $fileName = "{$storageDir}/probe_{$safeCode}_" . now()->format('Ymd_His') . '.json';

        Storage::disk('local')->put(
            $fileName,
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        $this->info('=== RINGKASAN OLT PROBE (SIAP TEMPEL) ===');
        $this->line('OLT: ' . $olt->kode_olt . ' (' . ($olt->vendor ?: '-') . ' ' . ($olt->model ?: '-') . ')');
        $this->line('IP (Masked): ' . $report['olt']['ip_masked']);
        $this->line('sysObjectID: ' . ($report['mib_ii']['sysObjectID'] ?? '-'));
        $this->line('sysDescr: ' . ($report['mib_ii']['sysDescr'] ?? '-'));
        $this->line('IF-MIB interfaces: ' . ($report['if_mib']['interface_count'] ?? 0));
        $this->line('Profil terdeteksi: ' . ($report['detected_profile']['id'] ?? 'Tidak ada (fallback Generic IF-MIB)'));
        if ($report['walk']) {
            $this->line('Walk count: ' . ($report['walk']['count'] ?? 0));
        }
        $this->line("File laporan tersimpan di storage/app/{$fileName}");

        return self::SUCCESS;
    }

    public function isReadOnlyCommand(string $command): bool
    {
        if (preg_match('/[\r\n\x00]/', $command)) {
            return false;
        }

        $trimmed = trim($command);
        if ($trimmed === '' || preg_match('/[;|&`><$\\\\]/', $trimmed)) {
            return false;
        }

        if (!preg_match('/^(show|display)\s+\S+/i', $trimmed)) {
            return false;
        }

        // Reject mutating keywords anywhere in a read-only probe command
        if (preg_match('/\b(configure|conf\s+t|write|delete|erase|reload|reboot|reset|shutdown|no\s+|set\s+|add\s+|create\s+|clear\s+)\b/i', $trimmed)) {
            return false;
        }

        return true;
    }

    public static function maskIp(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            return "xxx.xxx.xxx.{$parts[3]}";
        }

        return '[MASKED_IP]';
    }

    /**
     * @param list<string> $secrets
     * @param list<string> $piiLiterals
     * @param list<string> $fallbackIdentifiers
     */
    public static function maskSensitiveText(
        string $text,
        array $secrets = [],
        array $piiLiterals = [],
        bool $maskFreeTextWalk = false,
        array $fallbackIdentifiers = []
    ): string {
        $masked = $text;

        foreach ($secrets as $secret) {
            if ($secret !== '' && strlen($secret) >= 3) {
                $replacement = filter_var($secret, FILTER_VALIDATE_IP) ? self::maskIp($secret) : '[REDACTED]';
                $masked = str_ireplace($secret, $replacement, $masked);
            }
        }

        foreach ($piiLiterals as $pii) {
            if ($pii !== '' && strlen($pii) >= 3) {
                $masked = str_ireplace($pii, '[REDACTED_TEXT]', $masked);
            }
        }

        // Mask explicit credential / SNMP community fields (preserve label, mask value)
        $masked = (string) preg_replace(
            '/\b((?:snmp[-_ ]?)?community|password|passwd|pwd|secret|token|auth[-_ ]?key|priv[-_ ]?key)(\s*[:=]\s*|\s+)("[^"\r\n]*"|\'[^\'\r\n]*\'|\S+)/i',
            '$1$2[REDACTED]',
            $masked
        );

        // Mask quoted ONU free-text description/name fields (preserve label, mask value)
        $masked = (string) preg_replace(
            '/\b((?:onu[-_ ]?)?(?:description|desc|name|alias|customer|pelanggan|alamat|remark|note|user[-_ ]?info))(\s*[:=]?\s*)(?:"[^"\r\n]*"|\'[^\'\r\n]*\')/i',
            '$1$2[REDACTED_TEXT]',
            $masked
        );

        // Mask colon/equals/eol free-text ONU description/name fields (preserve label, mask value)
        $masked = (string) preg_replace(
            '/\b((?:onu[-_ ]?)?(?:description|desc|name|alias|customer|pelanggan|alamat|remark|note|user[-_ ]?info))(\s*[:=]\s*|\s+)(?!\[REDACTED)[^\r\n]+/im',
            '$1$2[REDACTED_TEXT]',
            $masked
        );

        // Mask quoted customer free-text in CLI / SNMP strings (e.g. onu 1 "Budi Santoso Jl Merdeka")
        $masked = (string) preg_replace(
            '/"[^"\r\n]*\s+[^"\r\n]*"/',
            '"[REDACTED_TEXT]"',
            $masked
        );

        // Mask MAC addresses (colon/hyphen and Cisco dotted) BEFORE IPv6 checks
        $masked = (string) preg_replace_callback(
            '/\b(?:[0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})\b/',
            fn ($m) => "xx:xx:xx:xx:xx:{$m[1]}",
            $masked
        );
        $masked = (string) preg_replace_callback(
            '/\b[0-9A-Fa-f]{4}\.[0-9A-Fa-f]{4}\.([0-9A-Fa-f]{4})\b/',
            fn ($m) => "xxxx.xxxx.{$m[1]}",
            $masked
        );

        // Mask any remaining IPv4 and IPv6 addresses
        $masked = (string) preg_replace_callback(
            '/\b(\d{1,3}\.\d{1,3}\.\d{1,3}\.(\d{1,3}))\b/',
            fn ($m) => "xxx.xxx.xxx.{$m[2]}",
            $masked
        );
        $masked = (string) preg_replace(
            '/(?<![0-9A-Fa-f:])(?:(?:[0-9A-Fa-f]{1,4}:){7}[0-9A-Fa-f]{1,4}|(?:[0-9A-Fa-f]{1,4}:){1,6}:[0-9A-Fa-f]{0,4}(?::[0-9A-Fa-f]{1,4})*)/',
            '[MASKED_IP]',
            $masked
        );

        // Mask common vendor ONU serial numbers (4 alpha prefix + 8 hex, 16-hex GPON SN, or labeled SN)
        $masked = (string) preg_replace_callback(
            '/\b([A-Za-z]{4})([A-Fa-f0-9]{4})([A-Fa-f0-9]{4})\b/',
            fn ($m) => "{$m[1]}****{$m[3]}",
            $masked
        );
        $masked = (string) preg_replace_callback(
            '/\b[A-Fa-f0-9]{12}([A-Fa-f0-9]{4})\b/',
            fn ($m) => "********{$m[1]}",
            $masked
        );
        $masked = (string) preg_replace(
            '/\b(sn|serial(?:[-_ ]?number)?)(\s*[:=]\s*|\s+)(?![A-Za-z]{4}\*{4})(?!\[REDACTED)(\S{5,})/i',
            '$1$2[REDACTED_SN]',
            $masked
        );

        // Mask any leftover non-standard DB ONU serial/MAC identifiers
        foreach ($fallbackIdentifiers as $identifier) {
            if ($identifier !== '') {
                $masked = str_ireplace($identifier, '[REDACTED_ID]', $masked);
            }
        }

        // For SNMP walk / IF-MIB description rows, mask arbitrary unlabelled multi-word free text (e.g. customer names/addresses)
        if ($maskFreeTextWalk) {
            $trimmed = trim($masked);
            $hasMaskedTokens = str_contains($trimmed, '[REDACTED') || str_contains($trimmed, '****') || str_contains($trimmed, 'xx:xx:xx:') || str_contains($trimmed, 'xxx.xxx.xxx.');
            if (
                !$hasMaskedTokens
                && !is_numeric($trimmed)
                && !preg_match('/^\.?[0-9]+(?:\.[0-9]+)+$/', $trimmed)
                && preg_match('/\p{L}{2,}.*\s+\p{L}{2,}/u', $trimmed)
            ) {
                return '[REDACTED_TEXT]';
            }

            if ($hasMaskedTokens) {
                // Also scrub any unlabelled multi-word prose sitting alongside masked SN/MAC/IP on the same row
                $masked = (string) preg_replace(
                    '/\b(?!(?:MAC|SN|IP|xx|xxx)\b)[A-Za-z]{2,}(?:\s+(?!(?:MAC|SN|IP|xx:|xxx\.|\[REDACTED|\S*\*{4}))[A-Za-z0-9.,-]{2,})+\b/',
                    '[REDACTED_TEXT]',
                    $masked
                );
            }
        }

        return $masked;
    }
}

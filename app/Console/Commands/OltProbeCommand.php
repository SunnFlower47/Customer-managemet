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

        $secrets = array_filter([
            $olt->ip_address,
            $olt->snmp_community,
            $olt->username,
            $olt->decrypted_password,
        ], fn ($v) => is_string($v) && $v !== '');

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
                'sysDescr' => self::maskSensitiveText($sysDescr, $secrets),
                'sysObjectID' => self::maskSensitiveText($sysObjectId, $secrets),
                'sysUpTime' => self::maskSensitiveText($sysUpTime, $secrets),
                'sysName' => self::maskSensitiveText($sysName, $secrets),
            ];

            // Test IF-MIB
            $ifDescrs = $snmp->walk($olt, $std['ifDescr'] ?? '1.3.6.1.2.1.2.2.1.2', min(200, $maxOids), $delayMs);
            $ifStatuses = $snmp->walk($olt, $std['ifOperStatus'] ?? '1.3.6.1.2.1.2.2.1.8', min(200, $maxOids), $delayMs);
            $report['if_mib'] = [
                'interface_count' => count($ifDescrs),
                'sample_ifDescr' => array_slice(
                    array_map(fn ($v) => self::maskSensitiveText((string) $v, $secrets), $ifDescrs),
                    0,
                    10,
                    true
                ),
                'sample_ifOperStatus' => array_slice($ifStatuses, 0, 10, true),
            ];
        } catch (Throwable $e) {
            $report['mib_ii'] = [
                'success' => false,
                'error' => self::maskSensitiveText($e->getMessage(), $secrets),
            ];
        }

        // 2. Optional OID walk
        if ($walkOid !== null) {
            try {
                $walkRows = $snmp->walk($olt, (string) $walkOid, $maxOids, $delayMs);
                $maskedRows = [];
                foreach ($walkRows as $oidKey => $val) {
                    $maskedRows[(string) $oidKey] = self::maskSensitiveText((string) $val, $secrets);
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
                    'error' => self::maskSensitiveText($e->getMessage(), $secrets),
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
                    'output' => self::maskSensitiveText($rawCli, $secrets),
                ];
            } catch (Throwable $e) {
                $report['cli_cmd'] = [
                    'command' => trim((string) $cmd),
                    'error' => self::maskSensitiveText($e->getMessage(), $secrets),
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
        $trimmed = trim($command);
        if ($trimmed === '' || preg_match('/[\r\n\x00;|&`><$\\\\]/', $trimmed)) {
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
     */
    public static function maskSensitiveText(string $text, array $secrets = []): string
    {
        $masked = $text;

        foreach ($secrets as $secret) {
            if ($secret !== '' && strlen($secret) >= 3) {
                $replacement = filter_var($secret, FILTER_VALIDATE_IP) ? self::maskIp($secret) : '[REDACTED]';
                $masked = str_replace($secret, $replacement, $masked);
            }
        }

        // Mask any remaining IPv4 addresses
        $masked = (string) preg_replace_callback(
            '/\b(\d{1,3}\.\d{1,3}\.\d{1,3}\.(\d{1,3}))\b/',
            fn ($m) => "xxx.xxx.xxx.{$m[2]}",
            $masked
        );

        // Mask common vendor ONU serial numbers (4 alpha prefix + 8 hex/alnum chars, e.g. ZTEGC8A57F6B / HWTC12345678)
        $masked = (string) preg_replace_callback(
            '/\b([A-Z]{4})([A-F0-9]{4})([A-F0-9]{4})\b/',
            fn ($m) => "{$m[1]}****{$m[3]}",
            $masked
        );

        // Mask MAC addresses partially
        $masked = (string) preg_replace_callback(
            '/\b([0-9A-Fa-f]{2}[:-]){2}[0-9A-Fa-f]{2}[:-][0-9A-Fa-f]{2}[:-][0-9A-Fa-f]{2}[:-]([0-9A-Fa-f]{2})\b/',
            fn ($m) => "xx:xx:xx:xx:xx:{$m[2]}",
            $masked
        );

        return $masked;
    }
}

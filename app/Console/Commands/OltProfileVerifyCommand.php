<?php

namespace App\Console\Commands;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\Olt\TelnetClientInterface;
use App\DataTransferObjects\Olt\OltProfile;
use App\DataTransferObjects\Olt\OnuData;
use App\Drivers\ProfileDrivenCliDriver;
use App\Drivers\ProfileDrivenSnmpDriver;
use App\Models\Olt;
use App\Services\Olt\Profiles\OltProfileRegistry;
use App\Services\Olt\Profiles\ProfileDataMapper;
use App\ValueObjects\Olt\PonLocation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class OltProfileVerifyCommand extends Command
{
    protected $signature = 'olt:profile:verify
        {olt : ID atau kode_olt dari tabel olts}
        {--profile= : Paksa uji dengan profile_id tertentu (tidak mengubah DB/YAML)}
        {--limit=50 : Batas maksimum entri per walk SNMP}
        {--delay= : Jeda antar request (ms), default dari config}
        {--max-seconds= : Batas waktu maksimal eksekusi (detik), default dari config}';

    protected $description = 'READ-ONLY: Verifikasi kecocokan profil OLT eksperimental terhadap perangkat (tanpa mengubah status verified).';

    public function handle(
        OltProfileRegistry $registry,
        SnmpClientInterface $snmp,
        TelnetClientInterface $telnet
    ): int {
        $startedAt = microtime(true);
        $identifier = (string) $this->argument('olt');

        $olt = is_numeric($identifier)
            ? Olt::find((int) $identifier)
            : Olt::where('kode_olt', $identifier)->first();

        if (!$olt) {
            $this->error("OLT '{$identifier}' tidak ditemukan.");
            return self::FAILURE;
        }

        $limit = max(1, (int) ($this->option('limit') ?: config('olt.verify.default_limit', 50)));
        $delayMs = max(0, (int) ($this->option('delay') !== null && $this->option('delay') !== ''
            ? $this->option('delay')
            : config('olt.verify.delay_ms', 25)));
        $maxSeconds = max(5, (int) ($this->option('max-seconds') ?: config('olt.verify.max_seconds', 60)));

        $secrets = array_values(array_filter([
            (string) ($olt->snmp_community ?? ''),
            (string) ($olt->decrypted_password ?? ''),
            (string) ($olt->ip_address ?? ''),
        ]));
        $piiLiterals = [];
        $fallbackIdentifiers = array_values(array_filter([(string) $olt->nama, (string) $olt->kode_olt]));

        $checks = [];
        $suggestions = [];

        // 1. Collect basic MIB-II facts
        $probeFacts = [];
        try {
            $probeFacts['sysDescr'] = (string) $snmp->get($olt, (string) config('olt.standard_oids.sysDescr', '1.3.6.1.2.1.1.1.0'));
            $probeFacts['sysObjectID'] = (string) $snmp->get($olt, (string) config('olt.standard_oids.sysObjectID', '1.3.6.1.2.1.1.2.0'));
            $this->pauseIfNeeded($delayMs);
        } catch (Throwable $e) {
            $checks['snmp_connectivity'] = [
                'status' => 'FAIL',
                'detail' => 'Gagal membaca sysDescr/sysObjectID: ' . OltProbeCommand::maskSensitiveText($e->getMessage(), $secrets, $piiLiterals, false, $fallbackIdentifiers),
            ];
            $suggestions[] = 'Periksa IP, port SNMP, community/kredensial SNMPv3, dan ACL di perangkat OLT.';
        }

        // 2. Resolve profile (CLI --profile override > OLT manual profile_id > auto-detect)
        $forcedProfileId = trim((string) ($this->option('profile') ?? ''));
        $profile = null;
        $selectionMode = 'auto';
        $ambiguityWarning = null;

        if ($forcedProfileId !== '') {
            $profile = $registry->get($forcedProfileId);
            $selectionMode = 'cli_override';
            if (!$profile) {
                $this->error("Profil '{$forcedProfileId}' tidak ditemukan di registry.");
                return self::FAILURE;
            }
        } else {
            $resolved = $registry->resolveWithMeta($olt, $probeFacts, $snmp);
            $profile = $resolved['profile'];
            $selectionMode = $resolved['selection_mode'];
            $ambiguityWarning = $resolved['warning'];
        }

        if ($profile === null) {
            $checks['profile_detection'] = [
                'status' => 'FAIL',
                'detail' => 'Tidak ada profil yang cocok (fallback ke mode Terbatas IF-MIB).',
            ];
            $suggestions[] = 'Jalankan `php artisan olt:probe` untuk menangkap sysDescr/sysObjectID atau pilih profil manual dengan `--profile=`.';

            return $this->finalizeReport($olt, null, $selectionMode, $checks, $suggestions, $secrets, $piiLiterals, $fallbackIdentifiers, $startedAt);
        }

        $checks['profile_detection'] = [
            'status' => $ambiguityWarning ? 'WARN' : 'PASS',
            'detail' => $ambiguityWarning
                ? "Profil terpilih '{$profile->id}' ({$selectionMode}) dengan peringatan: {$ambiguityWarning}"
                : "Profil terpilih '{$profile->id}' ({$selectionMode}, verified=" . ($profile->verified ? 'true' : 'false') . ').',
        ];
        if ($ambiguityWarning) {
            $suggestions[] = 'Set profil manual pada halaman Edit OLT setelah hasil verifikasi di bawah memastikan subtree yang benar.';
        }

        // 3. Conflict #1: Dual-subtree probe (.1012 vs .1082)
        $resp1012 = $this->safeGetNext($snmp, $olt, '1.3.6.1.4.1.3902.1012.3.28.2.1.4', $delayMs);
        $resp1082 = $this->safeGetNext($snmp, $olt, '1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4', $delayMs);

        if ($resp1012 !== null && $resp1082 !== null) {
            $checks['conflict_1_subtree'] = [
                'status' => 'WARN',
                'detail' => 'Kedua subtree .1012 dan .1082 merespons (khas C300/C320 V2.1.0). Pastikan memilih satu profil secara eksplisit.',
            ];
            $suggestions[] = 'Pilih profil zte_c3xx_v21_mib1082 atau zte_c3xx_mib1012 secara manual setelah membandingkan RX & enum.';
        } elseif ($resp1012 !== null || $resp1082 !== null) {
            $activeTree = $resp1082 !== null ? '.1082' : '.1012';
            $checks['conflict_1_subtree'] = [
                'status' => 'PASS',
                'detail' => "Hanya subtree {$activeTree} yang merespons probe status ONU.",
            ];
        } else {
            $checks['conflict_1_subtree'] = [
                'status' => 'FAIL',
                'detail' => 'Baik subtree .1012 maupun .1082 tidak merespons probe status ONU.',
            ];
        }

        // 4. Read IF-MIB ifName/ifDescr for index cross-check & port naming check
        $ifNames = $this->collectIfNames($snmp, $olt, $limit, $delayMs);
        $ifSlotPorts = [];
        foreach ($ifNames as $name) {
            $parsed = ProfileDataMapper::parseIfNameSlotPort($name);
            if ($parsed !== null) {
                $ifSlotPorts["{$parsed['slot']}.{$parsed['port']}"] = $name;
            }
        }

        // 5. Run bounded read-only SNMP poll with temporary max_walk_oids override
        $prevMaxWalk = config('olt.transport.snmp.max_walk_oids');
        config(['olt.transport.snmp.max_walk_oids' => $limit]);

        $onus = [];
        $pollMeta = [];
        try {
            $driver = new ProfileDrivenSnmpDriver($olt, $profile, $snmp, $selectionMode, $ambiguityWarning);
            $pollResult = $driver->pollAllOnus(true);
            $pollMeta = $pollResult->meta;
            if ($pollResult->success && is_array($pollResult->data)) {
                $onus = $pollResult->data;
            }
        } catch (Throwable $e) {
            $checks['onu_poll'] = [
                'status' => 'FAIL',
                'detail' => 'Poll ONU gagal: ' . OltProbeCommand::maskSensitiveText($e->getMessage(), $secrets, $piiLiterals, false, $fallbackIdentifiers),
            ];
        } finally {
            config(['olt.transport.snmp.max_walk_oids' => $prevMaxWalk]);
        }

        // Collect customer PII from ONU name/description so it is strictly masked in saved artifacts
        foreach ($onus as $onu) {
            if ($onu instanceof OnuData) {
                if (!empty($onu->name)) {
                    $piiLiterals[] = $onu->name;
                }
                if (!empty($onu->description)) {
                    $piiLiterals[] = $onu->description;
                }
                if (!empty($onu->serialNumber)) {
                    $piiLiterals[] = $onu->serialNumber;
                }
            }
        }

        // Sanity check: ONU count > 0
        $onuCount = count($onus);
        $checks['onu_count'] = [
            'status' => $onuCount > 0 ? 'PASS' : 'FAIL',
            'detail' => "Jumlah ONU terbaca: {$onuCount} (batas walk: {$limit}).",
        ];
        if ($onuCount === 0) {
            $suggestions[] = 'Pastikan OID onu_serial cocok dengan perangkat atau cek apakah OLT memang memiliki ONU terdaftar.';
        }

        // Sanity check & Conflict #2: Enum status (0-based vs 1-based)
        $knownStatusCount = 0;
        $unknownStatusCount = 0;
        $statusBreakdown = [];
        foreach ($onus as $onu) {
            $st = $onu->status;
            $statusBreakdown[$st] = ($statusBreakdown[$st] ?? 0) + 1;
            if ($st === 'unknown') {
                $unknownStatusCount++;
            } else {
                $knownStatusCount++;
            }
        }

        if ($onuCount === 0) {
            $checks['conflict_2_status_enum'] = ['status' => 'FAIL', 'detail' => 'Tidak ada ONU untuk memverifikasi enum status.'];
        } elseif ($unknownStatusCount === 0) {
            $checks['conflict_2_status_enum'] = [
                'status' => 'PASS',
                'detail' => 'Seluruh status ONU masuk enum valid: ' . json_encode($statusBreakdown),
            ];
        } elseif ($knownStatusCount > 0) {
            $checks['conflict_2_status_enum'] = [
                'status' => 'WARN',
                'detail' => "Sebagian status ({$unknownStatusCount}/{$onuCount}) bernilai unknown — periksa offset enum 0-based vs 1-based.",
            ];
            $suggestions[] = 'Periksa nilai raw OID status ONU untuk memastikan apakah perangkat memakai 0-based (.1012: 3=Working) atau 1-based (.1082: 4=Working).';
        } else {
            $checks['conflict_2_status_enum'] = [
                'status' => 'FAIL',
                'detail' => 'Semua status ONU bernilai unknown — kemungkinan enum offset (0-based vs 1-based) tidak cocok.',
            ];
        }

        // Sanity check & Conflict #3: Serial number format & duplicates
        $invalidSerials = 0;
        $seenSerials = [];
        $duplicateSerials = 0;
        foreach ($onus as $onu) {
            $sn = $onu->serialNumber;
            if (!preg_match('/^[A-Z0-9]{8,16}$/', $sn)) {
                $invalidSerials++;
            }
            if (isset($seenSerials[$sn])) {
                $duplicateSerials++;
            }
            $seenSerials[$sn] = true;
        }

        $checks['conflict_3_serial_format'] = [
            'status' => ($onuCount > 0 && $invalidSerials === 0) ? 'PASS' : ($onuCount === 0 ? 'FAIL' : 'WARN'),
            'detail' => "Validasi format SN: " . ($onuCount - $invalidSerials) . "/{$onuCount} valid (tidak valid: {$invalidSerials}).",
        ];
        if ($invalidSerials > 0) {
            $suggestions[] = 'Periksa tipe OID onu_serial (octet_hex vs string dengan strip_prefix "1,").';
        }

        $checks['duplicate_serials'] = [
            'status' => $duplicateSerials === 0 ? 'PASS' : 'FAIL',
            'detail' => "SN duplikat terdeteksi: {$duplicateSerials}.",
        ];

        // Sanity check: Index decode vs IF-MIB ifName
        $indexMatched = 0;
        $indexMismatched = 0;
        if (!empty($ifSlotPorts) && $onuCount > 0) {
            foreach ($onus as $onu) {
                $slotPortKey = "{$onu->location->slot}.{$onu->location->port}";
                if (isset($ifSlotPorts[$slotPortKey])) {
                    $indexMatched++;
                } else {
                    $indexMismatched++;
                }
            }
            $checks['index_vs_ifname'] = [
                'status' => $indexMismatched === 0 ? 'PASS' : ($indexMatched > 0 ? 'WARN' : 'FAIL'),
                'detail' => "Konsistensi dekode slot/port vs ifName: {$indexMatched}/{$onuCount} cocok (tidak cocok: {$indexMismatched}).",
            ];
            if ($indexMismatched > 0) {
                $suggestions[] = 'Periksa skema index_decoder (zte_1012 vs zte_1082) dan strategi map_via_ifname.';
            }
        } else {
            $checks['index_vs_ifname'] = [
                'status' => 'WARN',
                'detail' => 'Tidak ada ifName GPON dari IF-MIB untuk mencocokkan hasil dekode indeks.',
            ];
        }

        // Conflict #4: ONU Type/Model OID check
        $withModel = count(array_filter($onus, fn (OnuData $o) => !empty($o->model)));
        $checks['conflict_4_onu_type_oid'] = [
            'status' => $withModel > 0 ? 'PASS' : 'WARN',
            'detail' => "Kolom onu_type terisi pada {$withModel}/{$onuCount} ONU.",
        ];
        if ($onuCount > 0 && $withModel === 0) {
            $suggestions[] = 'Jika onu_type kosong pada C3xx, uji OID alternatif .1012.3.28.1.1.1 vs .1012.3.50.11.2.1.17 via olt:probe.';
        }

        // Conflict #5: Last Down Cause check
        $hasCauseOid = $profile->oid('onu_last_down_cause') !== null;
        $withCause = count(array_filter($onus, fn (OnuData $o) => !empty($o->lastDownCause)));
        if (!$hasCauseOid) {
            $checks['conflict_5_last_down_cause'] = [
                'status' => 'PASS',
                'detail' => 'Profil ini tidak mendeklarasikan tabel last_down_cause terpisah (sesuai C600).',
            ];
        } else {
            $checks['conflict_5_last_down_cause'] = [
                'status' => $withCause > 0 ? 'PASS' : 'WARN',
                'detail' => "Kolom onu_last_down_cause terisi pada {$withCause}/{$onuCount} ONU.",
            ];
        }

        // Sanity check: RX Power range
        $rxValid = 0;
        $rxOutOfRange = 0;
        $rxPollFailed = (bool) ($pollMeta['rx_poll_failed'] ?? false);
        foreach ($onus as $onu) {
            if ($onu->rxOutOfRange) {
                $rxOutOfRange++;
            } elseif ($onu->rxPower !== null) {
                $rxValid++;
            }
        }

        if ($rxPollFailed) {
            $checks['rx_power_range'] = [
                'status' => 'WARN',
                'detail' => 'Walk RX power gagal/timeout (kolom opsional; poll status tetap berhasil).',
            ];
            $suggestions[] = 'Periksa OID onu_rx_power atau naikkan timeout SNMP / pisahkan rx_polling_interval.';
        } elseif ($rxOutOfRange > 0) {
            $checks['rx_power_range'] = [
                'status' => 'FAIL',
                'detail' => "Ditemukan {$rxOutOfRange} ONU dengan RX power di luar rentang -40..+10 dBm (valid: {$rxValid}).",
            ];
            $suggestions[] = 'Periksa strategi rx_scale (linear_0_002_minus_30 vs multi_range) dan nilai sentinel perangkat.';
        } elseif ($rxValid > 0) {
            $checks['rx_power_range'] = [
                'status' => 'PASS',
                'detail' => "RX power valid pada {$rxValid}/{$onuCount} ONU (0 out-of-range).",
            ];
        } else {
            $checks['rx_power_range'] = [
                'status' => 'WARN',
                'detail' => 'Tidak ada sampel RX power numerik (semua sentinel/offline atau belum tersedia).',
            ];
        }

        // Conflict #7: Port naming convention check against ifName
        $expectedPonPrefix = str_contains($profile->ponPortTemplate(), 'gpon_olt-') ? 'gpon_olt-' : 'gpon-olt_';
        if (!empty($ifSlotPorts)) {
            $firstIfName = (string) reset($ifSlotPorts);
            $matchesConvention = str_starts_with(strtolower($firstIfName), strtolower($expectedPonPrefix));
            $checks['conflict_7_port_naming'] = [
                'status' => $matchesConvention ? 'PASS' : 'FAIL',
                'detail' => $matchesConvention
                    ? "Konvensi penamaan port '{$expectedPonPrefix}' cocok dengan ifName perangkat."
                    : "Konvensi profil '{$expectedPonPrefix}' TIDAK cocok dengan ifName aktual (contoh prefix berbeda).",
            ];
            if (!$matchesConvention) {
                $suggestions[] = 'Sesuaikan port_format (gpon-olt_/gpon-onu_ untuk C3xx vs gpon_olt-/gpon_onu- untuk C600).';
            }
        } else {
            $checks['conflict_7_port_naming'] = [
                'status' => 'WARN',
                'detail' => 'Tidak ada ifName GPON untuk memverifikasi konvensi dash/underscore.',
            ];
        }

        // Conflict #6 & SNMP vs CLI cross-check (within time budget, only if CLI credentials exist or mock telnet bound)
        $elapsed = microtime(true) - $startedAt;
        if ($elapsed < $maxSeconds && $onuCount > 0 && !empty($profile->cli['commands']['show_pon_power_onu_rx'])) {
            $this->runCliCrossChecks($olt, $profile, $telnet, $onus, $checks, $suggestions, $secrets, $piiLiterals, $fallbackIdentifiers);
        } else {
            $checks['conflict_6_rx_snmp_vs_cli'] = [
                'status' => 'WARN',
                'detail' => 'Cross-check CLI dilewati (tidak ada ONU, batas waktu tercapai, atau command CLI tidak tersedia).',
            ];
            $checks['cross_check_snmp_vs_cli_count'] = [
                'status' => 'WARN',
                'detail' => 'Cross-check jumlah ONU per PON (SNMP vs CLI) dilewati.',
            ];
        }

        return $this->finalizeReport($olt, $profile, $selectionMode, $checks, $suggestions, $secrets, $piiLiterals, $fallbackIdentifiers, $startedAt);
    }

    /**
     * @param list<OnuData> $onus
     * @param array<string, array{status: string, detail: string}> $checks
     * @param list<string> $suggestions
     * @param list<string> $secrets
     * @param list<string> $piiLiterals
     * @param list<string> $fallbackIdentifiers
     */
    protected function runCliCrossChecks(
        Olt $olt,
        OltProfile $profile,
        TelnetClientInterface $telnet,
        array $onus,
        array &$checks,
        array &$suggestions,
        array $secrets,
        array $piiLiterals,
        array $fallbackIdentifiers
    ): void {
        if (empty($olt->username) && empty($olt->password) && !app()->runningUnitTests()) {
            $checks['conflict_6_rx_snmp_vs_cli'] = [
                'status' => 'WARN',
                'detail' => 'Kredensial Telnet/CLI belum diisi pada OLT sehingga cross-check RX SNMP vs CLI dilewati.',
            ];
            $checks['cross_check_snmp_vs_cli_count'] = [
                'status' => 'WARN',
                'detail' => 'Kredensial Telnet/CLI belum diisi pada OLT sehingga cross-check jumlah ONU per PON dilewati.',
            ];
            return;
        }

        $sampleOnu = $onus[0];
        $ponLoc = new PonLocation($sampleOnu->location->frame, $sampleOnu->location->slot, $sampleOnu->location->port);
        $oltIface = $ponLoc->formatPort($profile->ponPortTemplate());

        try {
            $cliDriver = new ProfileDrivenCliDriver($olt, $profile, $telnet);
            $cliRes = $cliDriver->runProfileCommand('show_pon_power_onu_rx', ['olt_iface' => $oltIface]);

            if (!$cliRes->success) {
                $checks['conflict_6_rx_snmp_vs_cli'] = ['status' => 'WARN', 'detail' => 'CLI show_pon_power_onu_rx tidak berhasil dijalankan.'];
                $checks['cross_check_snmp_vs_cli_count'] = ['status' => 'WARN', 'detail' => 'Cross-check jumlah ONU per PON gagal dijalankan.'];
                return;
            }

            $cliRows = (array) ($cliRes->data['rows'] ?? []);
            $cliRxByLoc = [];
            foreach ($cliRows as $row) {
                if (!empty($row['location']) && isset($row['rx_power']) && is_numeric($row['rx_power'])) {
                    $cliRxByLoc[$row['location']] = (float) $row['rx_power'];
                }
            }

            // Compare RX SNMP vs CLI on the sampled PON
            $compared = 0;
            $maxDiff = 0.0;
            $snmpPonCount = 0;
            foreach ($onus as $onu) {
                if ($onu->location->slot === $ponLoc->slot && $onu->location->port === $ponLoc->port) {
                    $snmpPonCount++;
                    $locKey = "{$onu->location->frame}/{$onu->location->slot}/{$onu->location->port}:{$onu->location->onuId}";
                    if ($onu->rxPower !== null && array_key_exists($locKey, $cliRxByLoc)) {
                        $compared++;
                        $diff = abs($onu->rxPower - $cliRxByLoc[$locKey]);
                        if ($diff > $maxDiff) {
                            $maxDiff = $diff;
                        }
                    }
                }
            }

            if ($compared === 0) {
                $checks['conflict_6_rx_snmp_vs_cli'] = [
                    'status' => 'WARN',
                    'detail' => "Tidak ada pasangan ONU yang cocok antara SNMP dan CLI pada {$oltIface}.",
                ];
            } elseif ($maxDiff <= 1.0) {
                $checks['conflict_6_rx_snmp_vs_cli'] = [
                    'status' => 'PASS',
                    'detail' => "RX SNMP vs CLI cocok pada {$compared} sampel di {$oltIface} (selisih maks " . round($maxDiff, 3) . ' dBm).',
                ];
            } else {
                $checks['conflict_6_rx_snmp_vs_cli'] = [
                    'status' => 'FAIL',
                    'detail' => "Selisih RX SNMP vs CLI terlalu besar (" . round($maxDiff, 3) . " dBm pada {$compared} sampel di {$oltIface}).",
                ];
                $suggestions[] = 'Konfirmasi rumus skala RX (linear_0_002_minus_30 vs multi_range /1000 atau /10).';
            }

            $cliPonCount = count($cliRows);
            $checks['cross_check_snmp_vs_cli_count'] = [
                'status' => $snmpPonCount === $cliPonCount ? 'PASS' : 'WARN',
                'detail' => "Cross-check jumlah ONU pada {$oltIface}: SNMP={$snmpPonCount}, CLI={$cliPonCount}.",
            ];
        } catch (Throwable $e) {
            $checks['conflict_6_rx_snmp_vs_cli'] = [
                'status' => 'WARN',
                'detail' => 'CLI cross-check gagal: ' . OltProbeCommand::maskSensitiveText($e->getMessage(), $secrets, $piiLiterals, false, $fallbackIdentifiers),
            ];
            $checks['cross_check_snmp_vs_cli_count'] = [
                'status' => 'WARN',
                'detail' => 'Cross-check jumlah ONU per PON gagal karena sesi CLI tidak tersedia.',
            ];
        }
    }

    /**
     * @param array<string, array{status: string, detail: string}> $checks
     * @param list<string> $suggestions
     * @param list<string> $secrets
     * @param list<string> $piiLiterals
     * @param list<string> $fallbackIdentifiers
     */
    protected function finalizeReport(
        Olt $olt,
        ?OltProfile $profile,
        string $selectionMode,
        array $checks,
        array $suggestions,
        array $secrets,
        array $piiLiterals,
        array $fallbackIdentifiers,
        float $startedAt
    ): int {
        $passCount = 0;
        $warnCount = 0;
        $failCount = 0;

        $maskedChecks = [];
        foreach ($checks as $name => $item) {
            $status = $item['status'];
            if ($status === 'PASS') {
                $passCount++;
            } elseif ($status === 'WARN') {
                $warnCount++;
            } else {
                $failCount++;
            }

            $maskedChecks[$name] = [
                'status' => $status,
                'detail' => OltProbeCommand::maskSensitiveText(
                    (string) $item['detail'],
                    $secrets,
                    $piiLiterals,
                    false,
                    $fallbackIdentifiers
                ),
            ];
        }

        $overall = $failCount > 0 ? 'FAIL' : ($warnCount > 0 ? 'WARN' : 'PASS');

        $report = [
            'generated_at' => now()->toIso8601String(),
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'read_only' => true,
            'verified_modified' => false,
            'olt' => [
                'id' => $olt->id,
                'kode_olt' => $olt->kode_olt,
                'ip_masked' => OltProbeCommand::maskIp((string) $olt->ip_address),
                'vendor' => $olt->vendor,
                'model' => $olt->model,
            ],
            'profile' => $profile ? [
                'id' => $profile->id,
                'name' => $profile->name,
                'verified' => $profile->verified,
                'selection_mode' => $selectionMode,
                'confidence' => $profile->confidenceSummary(),
            ] : null,
            'summary' => [
                'overall' => $overall,
                'pass' => $passCount,
                'warn' => $warnCount,
                'fail' => $failCount,
            ],
            'checks' => $maskedChecks,
            'suggestions' => array_values(array_unique($suggestions)),
        ];

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $olt->kode_olt) ?: 'olt_' . $olt->id;
        $storageDir = trim((string) config('olt.verify.storage_dir', 'olt-verify'), '/');
        $fileName = "{$storageDir}/verify_{$safeCode}_" . now()->format('Ymd_His') . '.json';

        Storage::disk('local')->put(
            $fileName,
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        $this->info('=== HASIL VERIFIKASI PROFIL OLT (READ-ONLY) ===');
        $this->line("OLT: {$olt->kode_olt} | IP: {$report['olt']['ip_masked']}");
        $this->line('Profil: ' . ($profile ? "{$profile->id} ({$selectionMode}, verified=false)" : 'Tidak ada'));
        $this->line("Status Keseluruhan: {$overall} (PASS={$passCount}, WARN={$warnCount}, FAIL={$failCount})");

        foreach ($maskedChecks as $name => $item) {
            $this->line(sprintf('  [%s] %s: %s', $item['status'], $name, $item['detail']));
        }

        if (!empty($report['suggestions'])) {
            $this->warn('Saran Perbaikan:');
            foreach ($report['suggestions'] as $s) {
                $this->line("  - {$s}");
            }
        }

        $this->line("Artefak tersensor tersimpan di: storage/app/{$fileName}");
        $this->line('Catatan: Command ini READ-ONLY dan tidak pernah mengubah field verified pada YAML profil.');

        return $failCount > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{oid: string, value: mixed}|null
     */
    protected function safeGetNext(SnmpClientInterface $snmp, Olt $olt, string $oid, int $delayMs): ?array
    {
        try {
            $res = $snmp->getNext($olt, $oid);
            $this->pauseIfNeeded($delayMs);

            return $res;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<int, string>
     */
    protected function collectIfNames(SnmpClientInterface $snmp, Olt $olt, int $limit, int $delayMs): array
    {
        $ifNameOid = (string) config('olt.standard_oids.ifName', '1.3.6.1.2.1.31.1.1.1.1');
        $ifDescrOid = (string) config('olt.standard_oids.ifDescr', '1.3.6.1.2.1.2.2.1.2');

        foreach ([$ifNameOid, $ifDescrOid] as $base) {
            try {
                $rows = $snmp->walk($olt, $base, $limit, $delayMs);
                if (!empty($rows)) {
                    $map = [];
                    foreach ($rows as $oid => $val) {
                        $parts = ProfileDataMapper::extractIndexParts($oid, $base);
                        if (!empty($parts)) {
                            $map[$parts[0]] = trim((string) $val);
                        }
                    }
                    return $map;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return [];
    }

    protected function pauseIfNeeded(int $delayMs): void
    {
        if ($delayMs > 0 && !app()->runningUnitTests()) {
            usleep($delayMs * 1000);
        }
    }
}

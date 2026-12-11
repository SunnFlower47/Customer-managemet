<?php

namespace App\Services\Olt\Profiles;

use App\Contracts\Olt\SnmpClientInterface;
use App\DataTransferObjects\Olt\OltProfile;
use App\Exceptions\Olt\ProfileErrorException;
use App\Models\Olt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Yaml\Yaml;

class OltProfileRegistry
{
    /** @var array<string, list<string>> */
    protected array $lastValidationErrors = [];

    public function __construct(
        protected ?OltProfileValidator $validator = null,
        protected ?string $profilesPath = null
    ) {
        $this->validator ??= new OltProfileValidator();
    }

    /**
     * Load all valid profiles recursively from profiles directory (keyed by profile id).
     * Hard guard: fake profiles (is_fake=true or id='demo_fake') are NEVER loaded in production.
     *
     * @return Collection<string, OltProfile>
     */
    public function all(?bool $includeFake = null): Collection
    {
        $this->lastValidationErrors = [];
        $allowFake = $this->shouldAllowFake($includeFake);

        $dir = $this->profilesPath ?? (string) config('olt.profiles_path', resource_path('olt-profiles'));
        if (!is_dir($dir)) {
            $isStaleCrossOsCachedPath = DIRECTORY_SEPARATOR === '/' && preg_match('/^[A-Za-z]:[\\\\\/]/', $dir) === 1;
            $fallbackDir = resource_path('olt-profiles');
            if ($this->profilesPath === null && ($dir === '' || $isStaleCrossOsCachedPath) && is_dir($fallbackDir)) {
                $dir = $fallbackDir;
            } else {
                return collect();
            }
        }

        $profiles = collect();
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        $paths = [];

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if (!in_array($ext, ['yaml', 'yml'], true)) {
                continue;
            }
            if (str_starts_with($file->getFilename(), '_')) {
                continue;
            }
            $paths[] = $file->getPathname();
        }

        sort($paths);

        foreach ($paths as $path) {
            try {
                $parsed = Yaml::parseFile($path);
                if (!is_array($parsed)) {
                    $this->lastValidationErrors[$path] = ['File YAML bukan array/map yang valid.'];
                    continue;
                }

                $isFake = (bool) ($parsed['is_fake'] ?? false)
                    || (($parsed['id'] ?? '') === 'demo_fake')
                    || str_contains(str_replace('\\', '/', $path), '/fake/');

                if ($isFake && (!$allowFake || app()->isProduction())) {
                    continue;
                }

                $errors = $this->validator->validate($parsed);
                if (!empty($errors)) {
                    $this->lastValidationErrors[$path] = $errors;
                    continue;
                }

                $profile = OltProfile::fromArray($parsed);
                $profiles->put($profile->id, $profile);
            } catch (\Throwable $e) {
                $this->lastValidationErrors[$path] = [$e->getMessage()];
                Log::warning("Gagal memuat profil OLT '{$path}': {$e->getMessage()}");
            }
        }

        return $profiles;
    }

    public function getLastValidationErrors(): array
    {
        return $this->lastValidationErrors;
    }

    public function findById(string $id, ?bool $includeFake = null): ?OltProfile
    {
        if (app()->isProduction() && ($id === 'demo_fake' || str_contains($id, 'fake'))) {
            throw new ProfileErrorException("Profil fake '{$id}' dilarang dimuat pada environment production.");
        }

        return $this->all($includeFake)->get($id);
    }

    public function get(string $id, ?bool $includeFake = null): ?OltProfile
    {
        return $this->findById($id, $includeFake);
    }

    public function loadFile(string $filePath): OltProfile
    {
        if (!is_file($filePath)) {
            throw new ProfileErrorException("File profil OLT tidak ditemukan: {$filePath}");
        }

        $parsed = Yaml::parseFile($filePath);
        if (!is_array($parsed)) {
            throw new ProfileErrorException("File profil OLT tidak valid (bukan mapping YAML): {$filePath}");
        }

        $isFake = (bool) ($parsed['is_fake'] ?? false)
            || (($parsed['id'] ?? '') === 'demo_fake')
            || str_contains(str_replace('\\', '/', $filePath), '/fake/');

        if ($isFake && app()->isProduction()) {
            throw new ProfileErrorException("Profil fake '{$filePath}' dilarang dimuat pada environment production.");
        }

        $this->validator->validateOrFail($parsed, basename($filePath));

        return OltProfile::fromArray($parsed);
    }

    /**
     * Resolve best matching profile for an OLT (backward-compatible wrapper).
     *
     * @param array{sysObjectID?: string, sysDescr?: string, showVersion?: string, probe_results?: array<string, mixed>} $probeFacts
     */
    public function resolve(Olt $olt, array $probeFacts = [], ?SnmpClientInterface $snmp = null): ?OltProfile
    {
        return $this->resolveWithMeta($olt, $probeFacts, $snmp)['profile'];
    }

    /**
     * Resolve profile with full selection metadata (manual override, auto-detect, probe OID, ambiguity warning).
     *
     * Priority order:
     *  1. Manual per-OLT override ($olt->profile_id) — ALWAYS wins over auto-detect.
     *  2. sysObjectID prefix match (e.g. C600 1.3.6.1.4.1.3902.1082.1001.600).
     *  3. Probe OID per family (GETNEXT on each family's ONU status column, checking enum decode).
     *     If >1 family passes -> pick highest priority + emit ambiguity warning.
     *  4. Fallback to sysDescr regex / vendor+model metadata match.
     *  5. None -> null (Limited GenericSnmpDriver mode).
     *
     * @param array{sysObjectID?: string, sysDescr?: string, showVersion?: string, probe_results?: array<string, mixed>} $probeFacts
     * @return array{profile: ?OltProfile, selection_mode: string, matched_profiles: list<string>, warning: ?string}
     */
    public function resolveWithMeta(Olt $olt, array $probeFacts = [], ?SnmpClientInterface $snmp = null): array
    {
        $all = $this->all()->all();

        // 1. Manual override per OLT ALWAYS wins
        $manualId = trim((string) ($olt->profile_id ?? ''));
        if ($manualId !== '') {
            if (isset($all[$manualId])) {
                return [
                    'profile' => $all[$manualId],
                    'selection_mode' => 'manual',
                    'matched_profiles' => [$manualId],
                    'warning' => null,
                ];
            }

            return [
                'profile' => null,
                'selection_mode' => 'manual_missing',
                'matched_profiles' => [],
                'warning' => "Profil manual '{$manualId}' tidak ditemukan di registry.",
            ];
        }

        $sysObjectId = ltrim((string) ($probeFacts['sysObjectID'] ?? ''), '.');
        $sysDescr = (string) ($probeFacts['sysDescr'] ?? '');
        $showVersion = (string) ($probeFacts['showVersion'] ?? '');

        // 2. Specific sysObjectID prefix match (e.g. C600 Titan)
        if ($sysObjectId !== '') {
            $oidMatches = [];
            foreach ($all as $profile) {
                $prefix = ltrim((string) ($profile->match['sys_object_id_prefix'] ?? ''), '.');
                if ($prefix !== '' && str_starts_with($sysObjectId, $prefix)) {
                    $oidMatches[] = ['profile' => $profile, 'len' => strlen($prefix)];
                }
            }

            if (count($oidMatches) === 1) {
                $p = $oidMatches[0]['profile'];
                return [
                    'profile' => $p,
                    'selection_mode' => 'auto',
                    'matched_profiles' => [$p->id],
                    'warning' => null,
                ];
            }

            if (count($oidMatches) > 1) {
                usort($oidMatches, fn ($a, $b) => ($b['len'] <=> $a['len']) ?: ($b['profile']->priority <=> $a['profile']->priority));
                if ($oidMatches[0]['len'] > $oidMatches[1]['len']) {
                    $p = $oidMatches[0]['profile'];
                    return [
                        'profile' => $p,
                        'selection_mode' => 'auto',
                        'matched_profiles' => [$p->id],
                        'warning' => null,
                    ];
                }
            }
        }

        // 3. Probe OID per family (GETNEXT on each family's ONU status column)
        $probeCandidates = $this->evaluateProbeOids($olt, $all, $probeFacts, $snmp);
        if (!empty($probeCandidates)) {
            usort($probeCandidates, fn (OltProfile $a, OltProfile $b) => $b->priority <=> $a->priority);
            $chosen = $probeCandidates[0];
            $ids = array_values(array_map(fn (OltProfile $p) => $p->id, $probeCandidates));
            $warning = null;

            if (count($probeCandidates) > 1) {
                $warning = 'Terdeteksi lebih dari satu keluarga MIB (' . implode(', ', $ids)
                    . ') — ambigu, pilih manual atau jalankan olt:profile:verify';
                Log::warning("OLT {$olt->kode_olt}: {$warning}");
            }

            return [
                'profile' => $chosen,
                'selection_mode' => 'auto',
                'matched_profiles' => $ids,
                'warning' => $warning,
            ];
        }

        // 4. Fallback: sysDescr / showVersion / vendor + model scoring
        $vendor = strtolower(trim((string) ($olt->vendor ?? '')));
        $model = strtolower(trim((string) ($olt->model ?? '')));

        $best = null;
        $bestScore = 0;

        foreach ($all as $profile) {
            $score = 0;

            $sysDescrRegex = (string) ($profile->match['sys_descr_regex'] ?? '');
            if ($sysDescr !== '' && $sysDescrRegex !== '' && @preg_match($sysDescrRegex, $sysDescr) === 1) {
                $score += 70;
            }

            $showVerRegex = (string) ($profile->match['show_version_regex'] ?? '');
            if ($showVersion !== '' && $showVerRegex !== '' && @preg_match($showVerRegex, $showVersion) === 1) {
                $score += 70;
            }

            if ($vendor !== '' && strtolower($profile->vendor) === $vendor) {
                $score += 30;
                if ($model !== '') {
                    foreach ($profile->models as $candidateModel) {
                        $cm = strtolower($candidateModel);
                        if ($cm === $model || $cm === '*' || str_contains($model, $cm)) {
                            $score += 30;
                            break;
                        }
                    }
                }
            }

            if ($score > $bestScore || ($score === $bestScore && $score >= 60 && $best !== null && $profile->priority > $best->priority)) {
                $bestScore = $score;
                $best = $profile;
            }
        }

        if ($bestScore >= 60 && $best !== null) {
            return [
                'profile' => $best,
                'selection_mode' => 'auto',
                'matched_profiles' => [$best->id],
                'warning' => null,
            ];
        }

        return [
            'profile' => null,
            'selection_mode' => 'fallback',
            'matched_profiles' => [],
            'warning' => null,
        ];
    }

    protected function shouldAllowFake(?bool $includeFake): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        if ($includeFake !== null) {
            return $includeFake;
        }

        return (bool) config('olt.load_fake_profiles', false);
    }

    /**
     * Evaluate probe_oid for every profile that declares one.
     *
     * @param array<string, OltProfile> $profiles
     * @return list<OltProfile>
     */
    protected function evaluateProbeOids(
        Olt $olt,
        array $profiles,
        array $probeFacts,
        ?SnmpClientInterface $snmp
    ): array {
        $precomputed = isset($probeFacts['probe_results']) && is_array($probeFacts['probe_results'])
            ? $probeFacts['probe_results']
            : null;

        if ($precomputed === null && $snmp === null) {
            return [];
        }

        $sysDescr = (string) ($probeFacts['sysDescr'] ?? '');
        $sysObjectId = ltrim((string) ($probeFacts['sysObjectID'] ?? ''), '.');
        $modelHint = strtolower(trim((string) ($olt->model ?? '')));

        $cache = [];
        $matched = [];

        foreach ($profiles as $profile) {
            $probeOid = $profile->probeOid();
            if ($probeOid === null) {
                continue;
            }

            if ($profile->id === 'zte_c600_titan') {
                $isExplicitC600 = ($sysObjectId !== '' && str_starts_with($sysObjectId, '1.3.6.1.4.1.3902.1082.1001.600'))
                    || ($sysDescr !== '' && preg_match('/C600|C610|C620|C650|C680|Titan/i', $sysDescr) === 1)
                    || str_contains($modelHint, 'c600')
                    || str_contains($modelHint, 'titan');

                $isExplicitC3xx = ($sysDescr !== '' && preg_match('/C300|C320/i', $sysDescr) === 1)
                    || str_contains($modelHint, 'c300')
                    || str_contains($modelHint, 'c320');

                if ($isExplicitC3xx && !$isExplicitC600) {
                    continue;
                }
            }

            if (in_array($profile->id, ['zte_c3xx_mib1012', 'zte_c3xx_v21_mib1082'], true)) {
                $isExplicitC600 = ($sysObjectId !== '' && str_starts_with($sysObjectId, '1.3.6.1.4.1.3902.1082.1001.600'))
                    || ($sysDescr !== '' && preg_match('/C600|C610|C620|C650|C680|Titan/i', $sysDescr) === 1)
                    || str_contains($modelHint, 'c600')
                    || str_contains($modelHint, 'titan');

                if ($isExplicitC600) {
                    continue;
                }
            }

            if (!array_key_exists($probeOid, $cache)) {
                if ($precomputed !== null) {
                    $cache[$probeOid] = $precomputed[$probeOid] ?? null;
                } else {
                    try {
                        $next = $snmp->getNext($olt, $probeOid);
                        $cache[$probeOid] = $next['value'] ?? null;
                    } catch (\Throwable) {
                        $cache[$probeOid] = null;
                    }
                }
            }

            $val = $cache[$probeOid];
            if ($val !== null && $profile->hasOnuStatusValue($val)) {
                $matched[] = $profile;
            }
        }

        return $matched;
    }
}

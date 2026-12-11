<?php

namespace App\Services\Olt\Profiles;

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

    public function __construct(protected ?OltProfileValidator $validator = null)
    {
        $this->validator ??= new OltProfileValidator();
    }

    /**
     * Load all valid profiles from profiles directory.
     * Hard guard: fake profiles (is_fake=true or id='demo_fake') are NEVER loaded in production.
     *
     * @return Collection<int, OltProfile>
     */
    public function all(?bool $includeFake = null): Collection
    {
        $this->lastValidationErrors = [];
        $allowFake = $this->shouldAllowFake($includeFake);

        $dir = (string) config('olt.profiles_path', resource_path('olt-profiles'));
        if (!is_dir($dir)) {
            return collect();
        }

        $profiles = collect();
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));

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

            $path = $file->getPathname();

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
                    Log::warning('Mengabaikan profil OLT tidak valid.', [
                        'file' => basename($path),
                        'errors' => $errors,
                    ]);
                    continue;
                }

                $profiles->push(OltProfile::fromArray($parsed, $path));
            } catch (\Throwable $e) {
                $this->lastValidationErrors[$path] = [$e->getMessage()];
                Log::warning('Gagal parsing file profil OLT.', [
                    'file' => basename($path),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $profiles->sortBy('id')->values();
    }

    public function findById(string $id, ?bool $includeFake = null): ?OltProfile
    {
        if (app()->isProduction() && $id === 'demo_fake') {
            throw new ProfileErrorException('Profil fake demo_fake dilarang dimuat pada environment produksi.');
        }

        return $this->all($includeFake)->firstWhere('id', $id);
    }

    /**
     * Resolve best matching profile for an OLT using probe facts (sysObjectID, sysDescr, show_version)
     * or configured vendor/model/firmware fields.
     */
    public function resolve(Olt $olt, array $probeFacts = [], ?bool $includeFake = null): ?OltProfile
    {
        $profiles = $this->all($includeFake);
        if ($profiles->isEmpty()) {
            return null;
        }

        $sysObjectId = trim((string) ($probeFacts['sysObjectID'] ?? $probeFacts['sys_object_id'] ?? ''));
        $sysDescr = (string) ($probeFacts['sysDescr'] ?? $probeFacts['sys_descr'] ?? '');
        $showVersion = (string) ($probeFacts['show_version'] ?? '');
        $firmware = (string) ($probeFacts['firmware'] ?? $olt->firmware_version ?? '');

        // 1) Auto-detect via SNMP sysObjectID / sysDescr / show_version
        if ($sysObjectId !== '' || $sysDescr !== '' || $showVersion !== '') {
            foreach ($profiles as $profile) {
                if ($this->matchesProbeFacts($profile, $sysObjectId, $sysDescr, $showVersion, $firmware)) {
                    return $profile;
                }
            }
        }

        // 2) Match via Olt.vendor + Olt.model + firmware_version
        $vendor = strtoupper(trim((string) ($olt->vendor ?? '')));
        $model = strtoupper(trim((string) ($olt->model ?? '')));

        if ($vendor !== '') {
            foreach ($profiles as $profile) {
                if ($profile->vendor !== $vendor) {
                    continue;
                }

                $modelMatched = $model === ''
                    || in_array($model, $profile->models, true)
                    || in_array('*', $profile->models, true);

                if ($modelMatched && $this->matchesFirmwareRange($firmware, $profile->firmwareRange)) {
                    return $profile;
                }
            }
        }

        return null;
    }

    public function getValidationErrors(): array
    {
        return $this->lastValidationErrors;
    }

    protected function shouldAllowFake(?bool $explicit): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        if ($explicit !== null) {
            return $explicit;
        }

        return (bool) config('olt.load_fake_profiles', false) || app()->runningUnitTests();
    }

    protected function matchesProbeFacts(
        OltProfile $profile,
        string $sysObjectId,
        string $sysDescr,
        string $showVersion,
        string $firmware
    ): bool {
        $match = $profile->match;
        $matchedAnyRule = false;

        $prefix = trim((string) ($match['sys_object_id_prefix'] ?? ''));
        if ($prefix !== '' && $sysObjectId !== '') {
            if (!str_starts_with(ltrim($sysObjectId, '.'), ltrim($prefix, '.'))) {
                return false;
            }
            $matchedAnyRule = true;
        }

        $descrRegex = (string) ($match['sys_descr_regex'] ?? '');
        if ($descrRegex !== '' && $sysDescr !== '') {
            if (@preg_match($descrRegex, $sysDescr) !== 1) {
                return false;
            }
            $matchedAnyRule = true;
        }

        $verRegex = (string) ($match['show_version_regex'] ?? '');
        if ($verRegex !== '' && $showVersion !== '') {
            if (@preg_match($verRegex, $showVersion, $m) !== 1) {
                return false;
            }
            if ($firmware === '' && !empty($m['firmware'])) {
                $firmware = (string) $m['firmware'];
            }
            $matchedAnyRule = true;
        }

        if (!$matchedAnyRule) {
            return false;
        }

        return $this->matchesFirmwareRange($firmware, $profile->firmwareRange);
    }

    public function matchesFirmwareRange(?string $firmware, string $range): bool
    {
        $range = trim($range);
        $firmware = trim((string) $firmware);

        if ($range === '' || $range === '*' || $firmware === '') {
            return true;
        }

        $cleanFw = ltrim($firmware, 'vV');

        if (str_contains($range, ' - ')) {
            [$min, $max] = array_map(fn ($s) => ltrim(trim($s), 'vV'), explode(' - ', $range, 2));
            $minCmp = str_replace(['x', '*'], '0', $min);
            $maxCmp = str_replace(['x', '*'], '9999', $max);

            return version_compare($cleanFw, $minCmp, '>=') && version_compare($cleanFw, $maxCmp, '<=');
        }

        if (str_ends_with($range, '*')) {
            $prefix = ltrim(rtrim($range, '*'), 'vV');
            return str_starts_with($cleanFw, $prefix);
        }

        return strcasecmp($cleanFw, ltrim($range, 'vV')) === 0;
    }
}

<?php

namespace App\Services\Olt\Profiles;

use App\DataTransferObjects\Olt\OltProfile;
use App\Exceptions\Olt\ProfileErrorException;

class OltProfileValidator
{
    public const VALID_ONU_STATUSES = OltProfile::VALID_ONU_STATUSES;
    public const VALID_PON_STATUSES = ['up', 'down', 'unknown'];
    public const VALID_CONFIDENCES = ['high', 'medium', 'low'];
    public const VALID_RX_STRATEGIES = ['linear_0_002_minus_30', 'multi_range'];
    public const VALID_INDEX_SCHEMES = ['zte_1012', 'zte_1082', 'standard'];
    public const WRITE_FEATURES = ['provision_onu', 'reboot_onu', 'unregister_onu', 'apply_service_config'];

    /**
     * Validate parsed OLT profile structure. Returns list of validation error messages.
     *
     * @return list<string>
     */
    public function validate(array $data): array
    {
        $errors = [];
        $isFake = (bool) ($data['is_fake'] ?? false);

        foreach (['id', 'name', 'vendor', 'family'] as $requiredString) {
            if (empty($data[$requiredString]) || !is_string($data[$requiredString])) {
                $errors[] = "Field '{$requiredString}' wajib diisi berupa string.";
            }
        }

        if (!empty($data['id']) && !preg_match('/^[a-z0-9][a-z0-9_-]*$/', (string) $data['id'])) {
            $errors[] = "Field 'id' hanya boleh mengandung huruf kecil, angka, underscore, dan dash.";
        }

        if (empty($data['models']) || !is_array($data['models'])) {
            $errors[] = "Field 'models' wajib berupa array minimal 1 model.";
        }

        if (!array_key_exists('verified', $data) || !is_bool($data['verified'])) {
            $errors[] = "Field 'verified' wajib bertipe boolean (true/false).";
        }

        if (!isset($data['protocols']) || !is_array($data['protocols'])) {
            $errors[] = "Field 'protocols' wajib berupa array.";
        }

        $oids = (array) data_get($data, 'snmp.oids', []);
        $cliCommands = (array) data_get($data, 'cli.commands', []);
        $hasVendorData = !empty($oids) || !empty($cliCommands);

        if ($hasVendorData && trim((string) ($data['source'] ?? '')) === '') {
            $errors[] = "Field 'source' (URL referensi atau 'device-capture:<tanggal>') wajib diisi bila profil memiliki OID atau command CLI.";
        }

        // Validate match regexes
        foreach (['sys_descr_regex', 'show_version_regex'] as $regexKey) {
            $pattern = data_get($data, "match.{$regexKey}");
            if ($pattern !== null && $pattern !== '' && @preg_match((string) $pattern, '') === false) {
                $errors[] = "Regex pada 'match.{$regexKey}' tidak valid.";
            }
        }

        // Validate index_decoder if present
        $decoder = data_get($data, 'index_decoder');
        if (is_array($decoder) && !empty($decoder)) {
            $scheme = (string) ($decoder['scheme'] ?? '');
            if ($scheme !== '' && !in_array($scheme, self::VALID_INDEX_SCHEMES, true)) {
                $errors[] = "Skema index_decoder '{$scheme}' tidak dikenal.";
            }
            $this->validateConfidenceField($decoder, 'index_decoder', $errors);
        }

        // Validate rx_scale if present
        $rxScale = data_get($data, 'rx_scale');
        if (is_array($rxScale) && !empty($rxScale)) {
            $strategy = (string) ($rxScale['strategy'] ?? '');
            if ($strategy !== '' && !in_array($strategy, self::VALID_RX_STRATEGIES, true)) {
                $errors[] = "Strategi rx_scale '{$strategy}' tidak dikenal.";
            }
            $this->validateConfidenceField($rxScale, 'rx_scale', $errors);
        }

        // Validate SNMP OID definitions
        foreach ($oids as $name => $def) {
            if (!is_array($def) || empty($def['oid'])) {
                $errors[] = "Definisi OID '{$name}' wajib memiliki key 'oid'.";
                continue;
            }
            if (!preg_match('/^\.?[0-9]+(\.[0-9]+)+$/', (string) $def['oid'])) {
                $errors[] = "Format OID pada '{$name}' tidak valid: {$def['oid']}.";
            }
            if (!$isFake && trim((string) ($def['source'] ?? '')) === '') {
                $errors[] = "Definisi OID '{$name}' wajib memiliki field 'source'.";
            }
            $this->validateConfidenceField($def, "snmp.oids.{$name}", $errors);
        }

        // Validate CLI prompt & commands
        $promptRegex = data_get($data, 'cli.prompt_regex');
        if ($promptRegex !== null && $promptRegex !== '' && @preg_match((string) $promptRegex, '') === false) {
            $errors[] = "Regex pada 'cli.prompt_regex' tidak valid.";
        }

        $pagination = data_get($data, 'cli.pagination_command');
        if ($pagination !== null && preg_match('/[\r\n\x00]/', (string) $pagination)) {
            $errors[] = "Field 'cli.pagination_command' mengandung karakter kontrol yang dilarang.";
        }

        foreach ($cliCommands as $cmdName => $cmdDef) {
            if (!is_array($cmdDef) || empty($cmdDef['command'])) {
                $errors[] = "Command CLI '{$cmdName}' wajib memiliki key 'command'.";
                continue;
            }
            if (preg_match('/[\r\n\x00]/', (string) $cmdDef['command'])) {
                $errors[] = "Command CLI '{$cmdName}' mengandung karakter kontrol yang dilarang.";
            }
            if (!$isFake && trim((string) ($cmdDef['source'] ?? '')) === '') {
                $errors[] = "Command CLI '{$cmdName}' wajib memiliki field 'source'.";
            }
            $this->validateConfidenceField($cmdDef, "cli.commands.{$cmdName}", $errors);

            $regex = data_get($cmdDef, 'parser.regex');
            if ($regex !== null && $regex !== '') {
                if (@preg_match((string) $regex, '') === false) {
                    $errors[] = "Regex parser pada command '{$cmdName}' tidak valid.";
                } elseif (!str_contains((string) $regex, '(?<') && !str_contains((string) $regex, '(?P<')) {
                    $errors[] = "Regex parser pada command '{$cmdName}' wajib menggunakan named capture group (?<nama>...).";
                }
            }
        }

        // Validate normalized status map values
        foreach ((array) data_get($data, 'status_map.onu', []) as $vendorVal => $mapped) {
            if (!in_array((string) $mapped, self::VALID_ONU_STATUSES, true)) {
                $errors[] = "Mapping status_map.onu['{$vendorVal}'] = '{$mapped}' tidak valid.";
            }
        }

        foreach ((array) data_get($data, 'status_map.pon_port', []) as $vendorVal => $mapped) {
            if (!in_array((string) $mapped, self::VALID_PON_STATUSES, true)) {
                $errors[] = "Mapping status_map.pon_port['{$vendorVal}'] = '{$mapped}' tidak valid.";
            }
        }

        if (is_array(data_get($data, 'status_map'))) {
            $this->validateConfidenceField((array) data_get($data, 'status_map'), 'status_map', $errors);
        }

        // Unverified profiles cannot mark write capabilities enabled
        if (isset($data['verified']) && $data['verified'] === false) {
            foreach (self::WRITE_FEATURES as $writeOp) {
                if (!empty($data['protocols'][$writeOp])) {
                    $errors[] = "Profil dengan verified=false tidak boleh mengaktifkan operasi tulis '{$writeOp}'.";
                }
            }
        }

        return $errors;
    }

    public function validateOrFail(array $data, string $context = 'profile'): void
    {
        $errors = $this->validate($data);
        if (!empty($errors)) {
            throw new ProfileErrorException("Profil {$context} tidak valid: " . implode(' | ', $errors));
        }
    }

    /**
     * @param list<string> $errors
     */
    protected function validateConfidenceField(array $node, string $path, array &$errors): void
    {
        if (!array_key_exists('confidence', $node) || $node['confidence'] === null || $node['confidence'] === '') {
            return;
        }

        $val = strtolower((string) $node['confidence']);
        if (!in_array($val, self::VALID_CONFIDENCES, true)) {
            $errors[] = "Field '{$path}.confidence' tidak valid ('{$val}'); gunakan high, medium, atau low.";
        }
    }
}

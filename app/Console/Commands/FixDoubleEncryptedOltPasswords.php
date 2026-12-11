<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class FixDoubleEncryptedOltPasswords extends Command
{
    protected $signature = 'olt:fix-double-encrypted-passwords {--dry-run : Simulasikan deteksi tanpa mengubah database}';

    protected $description = 'Deteksi dan perbaiki password OLT yang terenkripsi ganda menjadi satu lapis secara aman';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rows = DB::table('olts')->whereNotNull('password')->get(['id', 'kode_olt', 'password']);

        $checked = 0;
        $fixed = 0;
        $alreadyValid = 0;
        $skippedInvalid = 0;

        foreach ($rows as $row) {
            $checked++;
            $raw = $row->password;
            if (!is_string($raw) || $raw === '') {
                $skippedInvalid++;
                continue;
            }

            $layers = [];
            $current = $raw;

            // Maximum 5 layers safety cap to prevent unexpected loops
            for ($i = 0; $i < 5; $i++) {
                $decoded = $this->tryDecryptOneLayer($current);
                if ($decoded === null) {
                    break;
                }
                $layers[] = $decoded;
                $current = $decoded;
            }

            $layerCount = count($layers);

            if ($layerCount === 0) {
                // Not valid Laravel ciphertext (e.g. legacy plaintext or corrupted) -> do NOT overwrite
                $skippedInvalid++;
                $this->warn("SKIP [{$row->kode_olt}] (ID {$row->id}): tidak dapat didekripsi sebagai ciphertext Laravel yang valid; dibiarkan apa adanya.");
                continue;
            }

            if ($layerCount === 1) {
                $alreadyValid++;
                continue;
            }

            // Double or multi-layer encrypted: innermost decoded string is the real plaintext
            $plaintext = $current;

            if ($dryRun) {
                $this->info("[DRY-RUN] [{$row->kode_olt}] (ID {$row->id}): terdeteksi {$layerCount} lapis enkripsi -> akan dinormalisasi menjadi 1 lapis.");
                $fixed++;
                continue;
            }

            DB::table('olts')
                ->where('id', $row->id)
                ->update([
                    'password' => encrypt($plaintext),
                    'updated_at' => now(),
                ]);

            $this->info("FIXED [{$row->kode_olt}] (ID {$row->id}): {$layerCount} lapis enkripsi diperbaiki menjadi 1 lapis.");
            $fixed++;
        }

        $this->newLine();
        $this->info("Ringkasan: total={$checked}, diperbaiki={$fixed}, sudah_valid={$alreadyValid}, dilewati={$skippedInvalid}" . ($dryRun ? ' (DRY-RUN)' : ''));

        return self::SUCCESS;
    }

    /**
     * Try decrypting one layer safely (supports both serialized `encrypt()` and raw `Crypt::encryptString()`).
     */
    private function tryDecryptOneLayer(string $payload): ?string
    {
        try {
            $rawInner = Crypt::decrypt($payload, false);
        } catch (\Throwable $e) {
            return null;
        }

        if (!is_string($rawInner)) {
            return null;
        }

        // If inner data was PHP-serialized by encrypt(), safely unserialize with allowed_classes=false
        $unserialized = @unserialize($rawInner, ['allowed_classes' => false]);
        if ($unserialized !== false || $rawInner === 'b:0;') {
            return is_string($unserialized) ? $unserialized : null;
        }

        return $rawInner;
    }
}

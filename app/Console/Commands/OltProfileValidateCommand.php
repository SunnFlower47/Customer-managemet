<?php

namespace App\Console\Commands;

use App\Services\Olt\Profiles\OltProfileValidator;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Yaml\Yaml;

class OltProfileValidateCommand extends Command
{
    protected $signature = 'olt:profile:validate
        {path? : Path file YAML profil spesifik (opsional; kosongkan untuk scan semua profil)}
        {--include-fake : Sertakan profil di subfolder fake/ saat memvalidasi folder}';

    protected $description = 'Validate OLT YAML profile definitions and enforce source attribution when vendor OIDs/CLI commands exist';

    public function handle(OltProfileValidator $validator): int
    {
        $target = $this->argument('path');
        $files = [];

        if ($target) {
            if (!is_file($target)) {
                $this->error("File profil '{$target}' tidak ditemukan.");
                return self::FAILURE;
            }
            $files[] = $target;
        } else {
            $dir = (string) config('olt.profiles_path', resource_path('olt-profiles'));
            if (!is_dir($dir)) {
                $this->warn("Direktori profil '{$dir}' tidak ditemukan.");
                return self::SUCCESS;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                if (!in_array(strtolower($file->getExtension()), ['yaml', 'yml'], true)) {
                    continue;
                }
                if (str_starts_with($file->getFilename(), '_')) {
                    continue;
                }

                $path = $file->getPathname();
                $inFakeDir = str_contains(str_replace('\\', '/', $path), '/fake/');
                if ($inFakeDir && !$this->option('include-fake')) {
                    continue;
                }

                $files[] = $path;
            }
        }

        if (empty($files)) {
            $this->info('Tidak ada file profil OLT untuk divalidasi.');
            return self::SUCCESS;
        }

        $hasFailures = false;

        foreach ($files as $filePath) {
            try {
                $parsed = Yaml::parseFile($filePath);
                if (!is_array($parsed)) {
                    $this->error("[FAIL] {$filePath}: Isi YAML bukan array/map.");
                    $hasFailures = true;
                    continue;
                }

                $errors = $validator->validate($parsed);
                if (!empty($errors)) {
                    $hasFailures = true;
                    $this->error("[FAIL] {$filePath}");
                    foreach ($errors as $err) {
                        $this->line("   - {$err}");
                    }
                } else {
                    $label = !empty($parsed['is_fake']) ? 'FAKE' : (!empty($parsed['verified']) ? 'VERIFIED' : 'EXPERIMENTAL');
                    $this->info("[OK]   {$filePath} [{$label}]");
                }
            } catch (\Throwable $e) {
                $hasFailures = true;
                $this->error("[FAIL] {$filePath}: {$e->getMessage()}");
            }
        }

        return $hasFailures ? self::FAILURE : self::SUCCESS;
    }
}

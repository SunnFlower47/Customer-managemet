<?php

namespace App\Console\Commands;

use App\Events\AutoIsolirLimitExceeded;
use App\Models\AuditTrail;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Services\BillingSettingService;
use App\Services\IsolirService;
use App\Support\BillingDueDateHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoIsolirCommand extends Command
{
    protected $signature = 'billing:auto-isolir
                            {--dry-run : Simulasikan kandidat tanpa melakukan isolir ke router}
                            {--execute : Jalankan isolir nyata (tetap mematuhi ISOLIR_AUTO_ENABLED kecuali --force)}
                            {--force : Paksa eksekusi meskipun ISOLIR_AUTO_ENABLED=false}';

    protected $description = 'Isolir otomatis pelanggan dengan tagihan belum_bayar melewati jatuh tempo + grace period';

    public function handle(IsolirService $isolirService, BillingSettingService $billingSettings): int
    {
        $effective = $billingSettings->getEffective();
        $autoEnabled = (bool) $effective['auto_isolir_enabled'];
        $configDryRun = (bool) $effective['auto_isolir_dry_run'];
        $graceDays = (int) $effective['auto_isolir_grace_days'];
        $maxPerRun = max(1, (int) $effective['auto_isolir_max_per_run']);

        $isDryRun = $this->option('dry-run')
            || (!$this->option('execute') && $configDryRun)
            || (!$autoEnabled && !$this->option('force'));

        // Find active customers with overdue belum_bayar bills beyond grace period
        $unpaidBills = Pembayaran::with('pelanggan')
            ->where('status', 'belum_bayar')
            ->whereHas('pelanggan', function ($q) {
                $q->whereIn('status', ['aktif', 'bayar double']);
            })
            ->get();

        $candidates = [];
        foreach ($unpaidBills as $bill) {
            $pelanggan = $bill->pelanggan;
            if (!$pelanggan || isset($candidates[$pelanggan->id])) {
                continue;
            }

            if (BillingDueDateHelper::isPastDueWithGrace($bill, $pelanggan, $graceDays)) {
                $candidates[$pelanggan->id] = [
                    'pelanggan' => $pelanggan,
                    'bill' => $bill,
                ];
            }
        }

        $candidateCount = count($candidates);
        $candidateIds = array_keys($candidates);

        $this->info("Kandidat auto-isolir (grace={$graceDays} hari, max={$maxPerRun}): {$candidateCount} pelanggan.");

        if ($candidateCount > $maxPerRun) {
            $msg = "Auto-isolir DIBATALKAN: {$candidateCount} kandidat melebihi batas ISOLIR_MAX_PER_RUN ({$maxPerRun}).";
            $this->error($msg);
            Log::alert($msg, ['candidate_ids' => $candidateIds]);

            AuditTrail::create([
                'user_type' => null,
                'user_id' => null,
                'event' => 'auto_isolir_limit_exceeded',
                'auditable_type' => Pelanggan::class,
                'auditable_id' => $candidateIds[0] ?? 0,
                'old_values' => null,
                'new_values' => [
                    'candidate_count' => $candidateCount,
                    'max_per_run' => $maxPerRun,
                    'candidate_ids' => $candidateIds,
                ],
                'url' => 'cli://billing:auto-isolir',
                'ip_address' => '127.0.0.1',
                'user_agent' => 'artisan',
                'tags' => $msg,
            ]);

            AutoIsolirLimitExceeded::dispatch($candidateCount, $maxPerRun, $candidateIds);

            return self::FAILURE;
        }

        if ($isDryRun) {
            $this->warn("Mode DRY-RUN aktif (ISOLIR_AUTO_ENABLED=" . ($autoEnabled ? 'true' : 'false') . "): tidak ada isolir dieksekusi.");
            foreach ($candidates as $item) {
                $p = $item['pelanggan'];
                $b = $item['bill'];
                $this->line(" - [DRY-RUN] #{$p->id} {$p->nama} ({$p->pppoe}) | Tagihan {$b->kode_pembayaran}");
            }

            return self::SUCCESS;
        }

        $isolated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($candidates as $item) {
            $pelanggan = $item['pelanggan'];
            $bill = $item['bill'];
            $reason = "Auto-isolir tagihan jatuh tempo {$bill->kode_pembayaran} ({$bill->bulan_tagihan}/{$bill->tahun_tagihan})";

            $res = $isolirService->isolate($pelanggan, $reason, 'billing:auto-isolir');

            if ($res['status'] === 'isolated' || $res['status'] === 'already_isolated') {
                $isolated++;
            } elseif ($res['status'] === 'skipped') {
                $skipped++;
            } else {
                $failed++;
            }
        }

        $this->info("Selesai auto-isolir: isolated={$isolated}, skipped={$skipped}, failed={$failed}");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}

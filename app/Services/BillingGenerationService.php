<?php

namespace App\Services;

use App\Models\CompanyProfile;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class BillingGenerationService
{
    public function __construct(
        private readonly BillingSettingService $settingService,
    ) {}

    /**
     * Execute scheduled bill generation according to Billing Settings.
     */
    public function generateForSchedule(?Carbon $asOf = null, bool $force = false): array
    {
        $today = ($asOf ? $asOf->copy() : Carbon::now())->startOfDay();
        $settings = $this->settingService->getEffective();

        if (!$force && !$settings['auto_generate_enabled']) {
            return $this->emptySummary($today->month, $today->year, $settings['generation_mode'], [
                'skipped_reason' => 'auto_generate_disabled',
            ]);
        }

        if ($settings['generation_mode'] === BillingSettingService::MODE_MONTHLY_FIRST) {
            if (!$force && $today->day < $settings['monthly_generate_day']) {
                return $this->emptySummary($today->month, $today->year, $settings['generation_mode'], [
                    'skipped_reason' => 'before_monthly_generate_day',
                ]);
            }

            return $this->generateForPeriod(
                month: $today->month,
                year: $today->year,
                asOf: $today,
                ignoreDueDate: true,
                respectNewCustomerRule: true,
                settings: $settings,
            );
        }

        return $this->generateForPeriod(
            month: $today->month,
            year: $today->year,
            asOf: $today,
            ignoreDueDate: false,
            respectNewCustomerRule: true,
            settings: $settings,
        );
    }

    /**
     * Generate bills idempotently for a specific billing period (month/year).
     */
    public function generateForPeriod(
        int $month,
        int $year,
        ?Carbon $asOf = null,
        bool $ignoreDueDate = true,
        bool $respectNewCustomerRule = true,
        ?array $settings = null,
    ): array {
        $settings = $settings ?? $this->settingService->getEffective();
        $asOfDate = ($asOf ? $asOf->copy() : Carbon::now())->startOfDay();
        $periodStart = Carbon::create($year, $month, 1)->startOfDay();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $summary = $this->emptySummary($month, $year, $settings['generation_mode']);

        $statuses = $settings['include_bayar_double']
            ? ['aktif', 'bayar double']
            : ['aktif'];

        $companyProfile = CompanyProfile::first();
        $prefix = strtoupper((string) ($companyProfile?->payment_code_prefix ?: 'PAY'));

        // Preload all existing bills for this period including soft-deleted rows
        // to avoid N+1 queries and prevent UNIQUE constraint violations.
        $existingCustomerIds = Pembayaran::withTrashed()
            ->where('bulan_tagihan', $month)
            ->where('tahun_tagihan', $year)
            ->pluck('pelanggan_id')
            ->flip()
            ->all();

        Pelanggan::whereIn('status', $statuses)
            ->with(['paket:id,nama_paket,harga', 'penagih:id,nama'])
            ->orderBy('id')
            ->chunkById(200, function ($customers) use (
                $month,
                $year,
                $asOfDate,
                $periodStart,
                $periodEnd,
                $ignoreDueDate,
                $respectNewCustomerRule,
                $settings,
                $prefix,
                &$existingCustomerIds,
                &$summary
            ) {
                foreach ($customers as $customer) {
                    $summary['total_active']++;

                    if (isset($existingCustomerIds[$customer->id])) {
                        $summary['skipped_existing']++;
                        continue;
                    }

                    $startDate = $this->resolveCustomerStartDate($customer);

                    // Do not bill for a period before the customer even started.
                    if ($startDate && $startDate->gt($periodEnd)) {
                        $summary['skipped_not_started']++;
                        continue;
                    }

                    $isNewInPeriod = $startDate
                        && $startDate->month === $month
                        && $startDate->year === $year;

                    if ($isNewInPeriod && $respectNewCustomerRule) {
                        if (!$settings['bill_new_customer_immediately']) {
                            $summary['skipped_new_customer']++;
                            continue;
                        }

                        if (
                            $settings['new_customer_cutoff_day'] !== null
                            && $startDate->day > (int) $settings['new_customer_cutoff_day']
                        ) {
                            $summary['skipped_new_customer']++;
                            continue;
                        }
                    }

                    if (!$ignoreDueDate && !$isNewInPeriod) {
                        $effectiveDueDay = $this->resolveEffectiveDueDay($customer, $periodStart);
                        if ($asOfDate->day < $effectiveDueDay) {
                            $summary['skipped_not_due_yet']++;
                            continue;
                        }
                    }

                    $packageSnapshot = $this->resolvePackageSnapshot($customer, $periodStart);
                    if ($packageSnapshot === null) {
                        $summary['skipped_no_package']++;
                        Log::warning('BillingGenerationService: skipped customer without valid package', [
                            'pelanggan_id' => $customer->id,
                            'bulan' => $month,
                            'tahun' => $year,
                        ]);
                        continue;
                    }

                    $kode = $this->generateUniquePaymentCode($prefix, $asOfDate);
                    $keterangan = $this->buildKeterangan($customer, $month, $year, $isNewInPeriod, $packageSnapshot['nama_paket'], $settings['generation_mode']);

                    Pembayaran::create([
                        'kode_pembayaran' => $kode,
                        'pelanggan_id' => $customer->id,
                        'paket_id' => $packageSnapshot['paket_id'],
                        'nama_paket' => $packageSnapshot['nama_paket'],
                        'harga_paket' => $packageSnapshot['harga_paket'],
                        'bulan_tagihan' => $month,
                        'tahun_tagihan' => $year,
                        'jumlah' => $packageSnapshot['harga_paket'],
                        'status' => 'belum_bayar',
                        'penagih_id' => $customer->penagih_id,
                        'nama_penagih' => $customer->penagih?->nama,
                        'keterangan' => $keterangan,
                    ]);

                    $existingCustomerIds[$customer->id] = true;
                    $summary['generated']++;
                    if ($isNewInPeriod) {
                        $summary['generated_new_customers']++;
                    }
                }
            });

        return $summary;
    }

    private function resolveCustomerStartDate(Pelanggan $customer): ?Carbon
    {
        if ($customer->tanggal_mulai) {
            return $customer->tanggal_mulai->copy()->startOfDay();
        }

        return $customer->created_at?->copy()->startOfDay();
    }

    private function resolveEffectiveDueDay(Pelanggan $customer, Carbon $periodStart): int
    {
        $dueDay = max(1, (int) ($customer->tanggal_pembayaran ?? 1));

        return min($dueDay, $periodStart->daysInMonth);
    }

    private function resolvePackageSnapshot(Pelanggan $customer, Carbon $periodStart): ?array
    {
        $activePackage = $customer->getActivePackageForDate($periodStart);

        if ($activePackage && $activePackage->price !== null) {
            return [
                'paket_id' => $activePackage->package_id,
                'nama_paket' => $activePackage->package?->nama_paket ?? $customer->paket?->nama_paket ?? 'Paket',
                'harga_paket' => $activePackage->price,
            ];
        }

        if ($customer->paket && $customer->paket->harga !== null) {
            return [
                'paket_id' => $customer->paket_id,
                'nama_paket' => $customer->paket->nama_paket,
                'harga_paket' => $customer->paket->harga,
            ];
        }

        return null;
    }

    private function generateUniquePaymentCode(string $prefix, Carbon $date): string
    {
        $datePart = $date->format('Ymd');

        do {
            $kode = $prefix . $datePart . random_int(1000, 9999);
        } while (Pembayaran::withTrashed()->where('kode_pembayaran', $kode)->exists());

        return $kode;
    }

    private function buildKeterangan(
        Pelanggan $customer,
        int $month,
        int $year,
        bool $isNewInPeriod,
        string $packageName,
        string $mode,
    ): string {
        if ($isNewInPeriod) {
            $startFormatted = $this->resolveCustomerStartDate($customer)?->format('d/m/Y') ?? '-';
            return "Tagihan bulan {$month}/{$year} - Pelanggan baru (mulai: {$startFormatted}) (Paket: {$packageName})";
        }

        if ($mode === BillingSettingService::MODE_PER_PAYMENT_DATE) {
            $dueDay = max(1, (int) ($customer->tanggal_pembayaran ?? 1));
            return "Tagihan bulan {$month}/{$year} - Auto generated tanggal bayar {$dueDay} (Paket: {$packageName})";
        }

        return "Tagihan bulan {$month}/{$year} - Auto generated bulanan (Paket: {$packageName})";
    }

    private function emptySummary(int $month, int $year, string $mode, array $overrides = []): array
    {
        return array_merge([
            'month' => $month,
            'year' => $year,
            'mode' => $mode,
            'total_active' => 0,
            'generated' => 0,
            'generated_new_customers' => 0,
            'skipped_existing' => 0,
            'skipped_new_customer' => 0,
            'skipped_not_due_yet' => 0,
            'skipped_not_started' => 0,
            'skipped_no_package' => 0,
            'skipped_reason' => null,
        ], $overrides);
    }
}

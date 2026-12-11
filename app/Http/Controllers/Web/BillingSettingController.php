<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\BillingGenerationService;
use App\Services\BillingSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class BillingSettingController extends Controller
{
    public function update(Request $request, BillingSettingService $settings): RedirectResponse
    {
        if (!Schema::hasTable('billing_settings')) {
            return redirect()
                ->route('settings.index', ['tab' => 'billing'])
                ->with('error', 'Tabel billing_settings belum tersedia di database. Jalankan: php artisan migrate');
        }

        $validated = $request->validate([
            'generation_mode' => 'required|in:monthly_first,per_payment_date',
            'monthly_generate_day' => 'required|integer|min:1|max:28',
            'generate_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'new_customer_cutoff_day' => 'nullable|integer|min:1|max:31',
            'auto_isolir_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'auto_isolir_grace_days' => 'nullable|integer|min:0|max:30',
            'auto_isolir_max_per_run' => 'nullable|integer|min:1|max:500',
        ]);

        $billNewImmediately = $request->boolean('bill_new_customer_immediately');
        $current = $settings->getEffective();

        $payload = [
            'auto_generate_enabled' => $request->boolean('auto_generate_enabled'),
            'generation_mode' => $validated['generation_mode'],
            'monthly_generate_day' => (int) $validated['monthly_generate_day'],
            'generate_time' => $validated['generate_time'],
            'bill_new_customer_immediately' => $billNewImmediately,
            'new_customer_cutoff_day' => $billNewImmediately && isset($validated['new_customer_cutoff_day']) && $validated['new_customer_cutoff_day'] !== ''
                ? (int) $validated['new_customer_cutoff_day']
                : null,
            'include_bayar_double' => $request->boolean('include_bayar_double'),
        ];

        if (Schema::hasColumn('billing_settings', 'auto_isolir_enabled')) {
            $payload['auto_isolir_enabled'] = $request->boolean('auto_isolir_enabled');
            $payload['auto_isolir_dry_run'] = $request->boolean('auto_isolir_dry_run');
            $payload['auto_isolir_time'] = $validated['auto_isolir_time'] ?? $current['auto_isolir_time'];
            $payload['auto_isolir_grace_days'] = isset($validated['auto_isolir_grace_days'])
                ? (int) $validated['auto_isolir_grace_days']
                : $current['auto_isolir_grace_days'];
            $payload['auto_isolir_max_per_run'] = isset($validated['auto_isolir_max_per_run'])
                ? (int) $validated['auto_isolir_max_per_run']
                : $current['auto_isolir_max_per_run'];
        }

        $settings->save($payload);

        return redirect()
            ->route('settings.index', ['tab' => 'billing'])
            ->with('success', 'Pengaturan generate tagihan berhasil disimpan.');
    }

    public function runNow(BillingGenerationService $generator): RedirectResponse
    {
        $summary = $generator->generateForSchedule(force: true);

        $message = sprintf(
            'Generate tagihan periode %d/%d selesai (mode: %s). Dibuat: %d, sudah ada: %d, pelanggan baru ditunda: %d, belum jatuh tempo: %d.',
            $summary['month'],
            $summary['year'],
            $summary['mode'],
            $summary['generated'],
            $summary['skipped_existing'],
            $summary['skipped_new_customer'],
            $summary['skipped_not_due_yet']
        );

        return redirect()
            ->route('settings.index', ['tab' => 'billing'])
            ->with('success', $message);
    }
}

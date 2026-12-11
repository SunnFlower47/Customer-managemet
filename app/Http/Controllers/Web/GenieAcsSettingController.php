<?php

namespace App\Http\Controllers\Web;

use App\Contracts\GenieAcsClientInterface;
use App\Http\Controllers\Controller;
use App\Services\GenieAcs\GenieAcsSettingService;
use App\Services\GenieAcs\GenieAcsSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class GenieAcsSettingController extends Controller
{
    public function update(Request $request, GenieAcsSettingService $settingService): RedirectResponse
    {
        if (!Schema::hasTable('genieacs_settings')) {
            return redirect()
                ->to(route('settings.index') . '#genieacs')
                ->with('error', 'Tabel genieacs_settings belum tersedia. Jalankan php artisan migrate terlebih dahulu.');
        }

        $validated = $request->validate([
            'is_enabled' => 'nullable|boolean',
            'auto_sync_enabled' => 'nullable|boolean',
            'sync_interval_minutes' => 'required|integer|min:1|max:1440',
            'auto_link_by_pppoe' => 'nullable|boolean',
            'use_connection_request' => 'nullable|boolean',
            'online_threshold_minutes' => 'required|integer|min:1|max:1440',
            'allow_pppoe_write' => 'nullable|boolean',
            'default_wlan_24_index' => 'required|integer|min:1|max:16',
            'default_wlan_5_index' => 'required|integer|min:1|max:16',
        ]);

        $settingService->save([
            'is_enabled' => $request->boolean('is_enabled'),
            'auto_sync_enabled' => $request->boolean('auto_sync_enabled'),
            'sync_interval_minutes' => (int) $validated['sync_interval_minutes'],
            'auto_link_by_pppoe' => $request->boolean('auto_link_by_pppoe'),
            'use_connection_request' => $request->boolean('use_connection_request'),
            'online_threshold_minutes' => (int) $validated['online_threshold_minutes'],
            'allow_pppoe_write' => $request->boolean('allow_pppoe_write'),
            'default_wlan_24_index' => (int) $validated['default_wlan_24_index'],
            'default_wlan_5_index' => (int) $validated['default_wlan_5_index'],
        ]);

        return redirect()
            ->to(route('settings.index') . '#genieacs')
            ->with('success', 'Pengaturan GenieACS berhasil disimpan.');
    }

    public function testConnection(GenieAcsClientInterface $client): RedirectResponse
    {
        $result = $client->ping();

        return redirect()
            ->to(route('settings.index') . '#genieacs')
            ->with($result['ok'] ? 'success' : 'error', $result['message'] . " ({$result['latency_ms']} ms)");
    }

    public function syncNow(GenieAcsSyncService $syncService): RedirectResponse
    {
        try {
            $result = $syncService->syncAll(null, true);

            return redirect()
                ->to(route('settings.index') . '#genieacs')
                ->with(($result['success'] ?? false) ? 'success' : 'error', (string) ($result['message'] ?? 'Sinkronisasi selesai.'));
        } catch (\Throwable $e) {
            return redirect()
                ->to(route('settings.index') . '#genieacs')
                ->with('error', 'Gagal sync GenieACS: ' . $e->getMessage());
        }
    }
}

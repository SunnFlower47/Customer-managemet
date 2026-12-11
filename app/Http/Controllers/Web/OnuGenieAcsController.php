<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Onu;
use App\Services\GenieAcs\GenieAcsRemoteService;
use App\Services\GenieAcs\GenieAcsSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OnuGenieAcsController extends Controller
{
    public function syncAll(GenieAcsSyncService $syncService): RedirectResponse
    {
        try {
            $result = $syncService->syncAll(null, false);

            return redirect()
                ->route('onus.index')
                ->with(($result['success'] ?? false) ? 'success' : 'error', (string) ($result['message'] ?? 'Sync GenieACS selesai.'));
        } catch (\Throwable $e) {
            return redirect()
                ->route('onus.index')
                ->with('error', 'Gagal sinkronisasi GenieACS: ' . $e->getMessage());
        }
    }

    public function summon(Request $request, Onu $onu, GenieAcsRemoteService $remoteService): RedirectResponse
    {
        $result = $remoteService->summon($onu, $request->user());

        return redirect()
            ->to(route('onus.show', $onu) . '#tr069')
            ->with($result['success'] ? 'success' : 'error', (string) $result['message']);
    }

    public function updateWifi(Request $request, Onu $onu, GenieAcsRemoteService $remoteService): RedirectResponse
    {
        $validated = $request->validate([
            'wlan_index' => 'required|integer|min:1|max:16',
            'ssid' => 'required|string|min:1|max:32',
            'password' => 'nullable|string|min:8|max:63',
            'enabled' => 'nullable|boolean',
        ]);

        $enabled = $request->has('enabled') ? $request->boolean('enabled') : null;
        $password = isset($validated['password']) && $validated['password'] !== ''
            ? (string) $validated['password']
            : null;

        $result = $remoteService->updateWifi(
            onu: $onu,
            wlanIndex: (int) $validated['wlan_index'],
            ssid: (string) $validated['ssid'],
            password: $password,
            enabled: $enabled,
            actor: $request->user()
        );

        return redirect()
            ->to(route('onus.show', $onu) . '#wifi')
            ->with($result['success'] ? 'success' : 'error', (string) $result['message']);
    }

    public function reboot(Request $request, Onu $onu, GenieAcsRemoteService $remoteService): RedirectResponse
    {
        $result = $remoteService->reboot($onu, $request->user());

        return redirect()
            ->to(route('onus.show', $onu) . '#tr069')
            ->with($result['success'] ? 'success' : 'error', (string) $result['message']);
    }

    public function updatePppoe(Request $request, Onu $onu, GenieAcsRemoteService $remoteService): RedirectResponse
    {
        $validated = $request->validate([
            'pppoe_username' => 'required|string|min:1|max:128',
            'pppoe_password' => 'nullable|string|min:1|max:128',
        ]);

        $password = isset($validated['pppoe_password']) && $validated['pppoe_password'] !== ''
            ? (string) $validated['pppoe_password']
            : null;

        $result = $remoteService->updateWanPppoe(
            onu: $onu,
            username: (string) $validated['pppoe_username'],
            password: $password,
            actor: $request->user()
        );

        return redirect()
            ->to(route('onus.show', $onu) . '#tr069')
            ->with($result['success'] ? 'success' : 'error', (string) $result['message']);
    }
}

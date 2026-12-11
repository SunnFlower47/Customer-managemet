<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Web\BaseController;
use App\Models\Onu;
use App\Models\Pelanggan;
use App\Models\Odp;
use App\Models\Olt;
use App\Services\OnuManagementService;
use App\Services\OltSyncService;
use Illuminate\Http\Request;

class OnuController extends BaseController
{
    protected $onuService;
    protected $syncService;

    public function __construct(OnuManagementService $onuService, OltSyncService $syncService)
    {
        $this->onuService = $onuService;
        $this->syncService = $syncService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Onu::with(['olt', 'ponPort', 'pelanggan', 'odp']);

        $thresholdGood = (float) $request->input('signal_good', -26);
        $thresholdWarning = (float) $request->input('signal_warning', -28);

        if ($thresholdWarning > $thresholdGood) {
            [$thresholdWarning, $thresholdGood] = [$thresholdGood, $thresholdWarning];
        }

        // Filters
        if ($request->filled('olt_id')) {
            $query->where('olt_id', $request->olt_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('card') && $request->filled('port')) {
            $query->where('card', $request->card)
                  ->where('port', $request->port);
        }

        if ($request->filled('rx_power_min') && $request->filled('rx_power_max')) {
            $query->whereBetween('rx_power', [$request->rx_power_min, $request->rx_power_max]);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('serial_number', 'like', "%{$search}%")
                  ->orWhere('nama', 'like', "%{$search}%")
                  ->orWhere('mac_address', 'like', "%{$search}%");
            });
        }

        $onus = $query->orderBy('created_at', 'desc')
            ->paginate(50)
            ->appends($request->query());

        $totalOnus = Onu::count();
        $stats = [
            'total' => $totalOnus,
            'online' => Onu::where('status', 'online')->count(),
            'offline' => Onu::where('status', 'offline')->count(),
            'registered' => Onu::where('is_registered', true)->count(),
        ];

        $signalStats = [
            'good' => Onu::where('rx_power', '>=', $thresholdGood)->count(),
            'warning' => Onu::whereBetween('rx_power', [$thresholdWarning, $thresholdGood])->count(),
            'critical' => Onu::where('rx_power', '<', $thresholdWarning)->count(),
            'los' => Onu::where('status', 'los')->count(),
        ];

        $olts = \App\Models\Olt::active()->get();

        $thresholds = [
            'good' => $thresholdGood,
            'warning' => $thresholdWarning,
        ];

        return view('onus.index', compact('onus', 'stats', 'olts', 'signalStats', 'thresholds', 'totalOnus'));
    }

    /**
     * Display the specified resource.
     */
    public function show(Onu $onu)
    {
        $onu->load(['olt', 'ponPort', 'pelanggan', 'odp', 'services.speedProfile']);

        // Get latest details from OLT
        $details = $this->onuService->getOnuDetails($onu);

        // Get ONU configuration from OLT (service, LAN ports, WiFi) for auto-detect
        $onuConfig = [];
        $driverCapabilities = \App\Services\OltDriverFactory::capabilitiesFor($onu->olt);
        try {
            $driver = \App\Services\OltDriverFactory::create($onu->olt);
            $configResult = $driver->getOnuConfig($onu->serial_number);
            $onuConfig = $configResult->success && is_array($configResult->data) ? $configResult->data : [];
        } catch (\Throwable $e) {
            // Ignore error, use existing data
        }

        // Get bandwidth usage for this ONU
        $bandwidthData = [];
        try {
            $driver = \App\Services\OltDriverFactory::create($onu->olt);
            $bwResult = $driver->getBandwidthUsage($onu->card, $onu->port);
            $bandwidthUsage = $bwResult->success && is_array($bwResult->data) ? $bwResult->data : [];
            if (!empty($bandwidthUsage)) {
                $bandwidthData = $bandwidthUsage[0] ?? [];
            }
        } catch (\Throwable $e) {
            // Use default if error
            $bandwidthData = [
                'download' => 0,
                'upload' => 0,
            ];
        }

        // Get data for service forms
        $speedProfiles = \App\Models\SpeedProfile::active()->get();
        $vlans = \App\Models\VlanDatabase::active()->orderBy('vlan_id')->get();
        $existingServiceIds = $onu->services->pluck('service_id')->toArray();
        $availableServiceIds = array_diff([1, 2, 3, 4], $existingServiceIds);

        // Include all customers (aktif, bayar double, isolir, nonaktif) so Edit Info search always finds them
        $pelanggans = Pelanggan::query()
            ->select('id', 'nama', 'pppoe', 'no_hp', 'odp_id', 'status')
            ->orderBy('nama')
            ->get();
        $odps = Odp::active()->select('id', 'kode_odp', 'nama')->get();
        $pelangganOdpMap = $pelanggans->pluck('odp_id', 'id');

        return view('onus.show', compact(
            'onu',
            'details',
            'bandwidthData',
            'speedProfiles',
            'vlans',
            'availableServiceIds',
            'pelanggans',
            'odps',
            'pelangganOdpMap',
            'onuConfig',
            'driverCapabilities'
        ));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Onu $onu)
    {
        $request->validate([
            'nama' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'pelanggan_id' => 'nullable|exists:pelanggans,id',
            'odp_id' => 'nullable|exists:odps,id',
            'ont_type' => 'nullable|string|max:255',
        ]);

        $onu->update($request->only(['nama', 'description', 'pelanggan_id', 'odp_id', 'ont_type']));

        return $this->redirectToRouteWithParams('onus.show', $request, 'ONU berhasil diperbarui.', ['onu' => $onu->id]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Onu $onu)
    {
        $onu->delete();

        return $this->redirectToRouteWithParams('onus.index', $request, 'ONU berhasil dihapus.');
    }

    /**
     * Reboot ONU
     */
    public function reboot(Request $request, Onu $onu)
    {
        $result = $this->onuService->rebootOnu($onu);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Reset ONU
     */
    public function reset(Request $request, Onu $onu)
    {
        $result = $this->onuService->resetOnu($onu);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Disable ONU
     */
    public function disable(Request $request, Onu $onu)
    {
        $result = $this->onuService->disableOnu($onu);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Enable ONU
     */
    public function enable(Request $request, Onu $onu)
    {
        $result = $this->onuService->enableOnu($onu);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Clear ONU configuration
     */
    public function clearConfig(Request $request, Onu $onu)
    {
        try {
            $driver = \App\Services\OltDriverFactory::create($onu->olt);
            $result = $driver->clearOnuConfig($onu->serial_number)->toArray();

            // Log user action
            if (!empty($result['success'])) {
                $eventService = new \App\Services\OnuEventService();
                $eventService->logUserAction($onu, 'clear_config', "User melakukan clear config pada ONU {$onu->serial_number}");
            }

            if ($request->expectsJson()) {
                return response()->json($result);
            }

            return back()->with($result['success'] ? 'success' : 'error', $result['message']);
        } catch (\Exception $e) {
            $message = 'Error: ' . $e->getMessage();

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 500);
            }

            return back()->with('error', $message);
        }
    }

    /**
     * Change ONU serial number
     */
    public function changeSerialNumber(Request $request, Onu $onu)
    {
        $request->validate([
            'new_serial_number' => [
                'required',
                'string',
                'max:64',
                'regex:' . \App\Support\CliInputValidator::SERIAL_REGEX,
                'unique:onus,serial_number,' . $onu->id,
            ],
        ]);

        try {
            $oldSerial = $onu->serial_number;
            $newSerial = $request->new_serial_number;

            $driver = \App\Services\OltDriverFactory::create($onu->olt);
            $result = $driver->changeOnuSerialNumber($oldSerial, $newSerial)->toArray();

            if (!empty($result['success'])) {
                // Update database
                $onu->update(['serial_number' => $newSerial]);

                // Log user action
                $eventService = new \App\Services\OnuEventService();
                $eventService->logUserAction(
                    $onu,
                    'serial_changed',
                    "User mengubah Serial Number dari {$oldSerial} ke {$newSerial}"
                );
                // Also log as event with old/new value
                $eventService->logEvent(
                    $onu,
                    'serial_changed',
                    'info',
                    $oldSerial,
                    $newSerial,
                    null,
                    "User mengubah Serial Number dari {$oldSerial} ke {$newSerial}"
                );
            }

            if ($request->expectsJson()) {
                return response()->json($result);
            }

            return back()->with($result['success'] ? 'success' : 'error', $result['message']);
        } catch (\Exception $e) {
            $message = 'Error: ' . $e->getMessage();

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 500);
            }

            return back()->with('error', $message);
        }
    }
}



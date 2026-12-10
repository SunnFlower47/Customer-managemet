<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Web\BaseController;
use App\Models\Odc;
use App\Models\Odp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OdcController extends BaseController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Odc::query();

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('kode_odc', 'like', "%{$search}%")
                    ->orWhere('nama', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%");
            });
        }

        $odcs = $query
            ->withCount([
                'odps as total_odps_count',
                'odps as direct_odps_count' => function ($q) {
                    $q->whereNull('parent_odp_id'); // Hanya ODP yang terhubung langsung
                },
            ])
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->appends($request->query());

        // Sync status for all ODCs based on port usage
        foreach ($odcs as $odc) {
            $odc->syncStatusBasedOnPorts();
        }

        return view('odcs.index', compact('odcs'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('odcs.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode_odc' => 'required|string|max:255|unique:odcs,kode_odc',
            'nama' => 'required|string|max:255',
            'kapasitas_port' => 'required|integer|min:0',
            'alamat' => 'nullable|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'status' => 'required|in:aktif,penuh,rusak',
            'keterangan' => 'nullable|string',
        ]);

        Odc::create($validated);

        return $this->redirectToRouteWithParams('odcs.index', $request, 'ODC berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Odc $odc)
    {
        $odc->load(['odps.pelanggans', 'odps.parentOdp:id,kode_odp,nama']);

        // Sync status based on port usage
        $odc->syncStatusBasedOnPorts();
        $odc->refresh();

        // Port terpakai ODC = jumlah ODP yang terhubung LANGSUNG (parent_odp_id IS NULL)
        // Gunakan accessor untuk mendapatkan nilai yang akurat
        $usedPorts = $odc->total_odp_ports_used;

        $availableOdps = Odp::with(['odc:id,kode_odc,nama', 'parentOdp:id,kode_odp,nama'])
            ->where(function ($q) use ($odc) {
                $q->whereNull('odc_id')
                    ->orWhere('odc_id', '!=', $odc->id)
                    ->orWhereNotNull('parent_odp_id');
            })
            ->orderByRaw('CASE WHEN odc_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('kode_odp')
            ->get();

        return view('odcs.show', compact('odc', 'usedPorts', 'availableOdps'));
    }

    /**
     * Hubungkan satu atau beberapa ODP langsung ke ODC ini.
     */
    public function attachOdps(Request $request, Odc $odc)
    {
        $validated = $request->validate([
            'odp_ids' => 'required|array|min:1',
            'odp_ids.*' => 'integer|exists:odps,id',
        ], [
            'odp_ids.required' => 'Pilih minimal satu ODP untuk dihubungkan.',
        ]);

        $odps = Odp::whereIn('id', $validated['odp_ids'])->get();
        $oldParentIds = [];
        $affectedOdcIds = [$odc->id];

        DB::transaction(function () use ($odps, $odc, &$oldParentIds, &$affectedOdcIds) {
            foreach ($odps as $odp) {
                if ($odp->parent_odp_id) {
                    $oldParentIds[] = $odp->parent_odp_id;
                }
                if ($odp->odc_id) {
                    $affectedOdcIds[] = $odp->odc_id;
                }

                $odp->update([
                    'odc_id' => $odc->id,
                    'parent_odp_id' => null,
                ]);
                $odp->propagateOdcToDescendants($odc->id);
            }

            foreach (array_unique($oldParentIds) as $parentId) {
                $parent = Odp::find($parentId);
                if ($parent) {
                    $parent->syncPortTerpakai();
                    $parent->updateParentPortTerpakai();
                }
            }

            Odc::whereIn('id', array_unique($affectedOdcIds))->get()->each(function ($item) {
                $item->syncStatusBasedOnPorts();
            });
        });

        return redirect()->route('odcs.show', $odc)
            ->with('success', $odps->count() . ' ODP berhasil dihubungkan ke ODC ' . $odc->kode_odc . '.');
    }

    /**
     * Lepas hubungan langsung ODP dari ODC ini.
     */
    public function detachOdp(Odc $odc, Odp $odp)
    {
        if ((int) $odp->odc_id !== (int) $odc->id) {
            return redirect()->route('odcs.show', $odc)
                ->with('error', 'ODP tersebut tidak terhubung ke ODC ini.');
        }

        if ($odp->parent_odp_id) {
            $odp->load('parentOdp:id,kode_odp,nama');
            $parentLabel = $odp->parentOdp ? $odp->parentOdp->kode_odp : 'parent ODP';
            return redirect()->route('odcs.show', $odc)
                ->with('error', 'ODP ini terhubung melalui ' . $parentLabel . '. Lepas hubungan dari ODP induknya terlebih dahulu.');
        }

        DB::transaction(function () use ($odc, $odp) {
            $odp->update(['odc_id' => null]);
            $odp->propagateOdcToDescendants(null);
            $odc->syncStatusBasedOnPorts();
        });

        return redirect()->route('odcs.show', $odc)
            ->with('success', 'Koneksi ODP ' . $odp->kode_odp . ' berhasil dilepas dari ODC ' . $odc->kode_odc . '.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Odc $odc)
    {
        return view('odcs.edit', compact('odc'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Odc $odc)
    {
        $validated = $request->validate([
            'kode_odc' => 'required|string|max:255|unique:odcs,kode_odc,' . $odc->id,
            'nama' => 'required|string|max:255',
            'kapasitas_port' => 'required|integer|min:0',
            'alamat' => 'nullable|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'status' => 'required|in:aktif,penuh,rusak',
            'keterangan' => 'nullable|string',
        ]);

        $odc->update($validated);

        return $this->redirectToRouteWithParams('odcs.index', $request, 'ODC berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Odc $odc)
    {
        if ($odc->odps()->count() > 0) {
            return redirect()->route('odcs.index')
                ->with('error', 'ODC tidak dapat dihapus karena masih memiliki ODP terhubung.');
        }

        $odc->delete();

        return $this->redirectToRouteWithParams('odcs.index', $request, 'ODC berhasil dihapus.');
    }
}



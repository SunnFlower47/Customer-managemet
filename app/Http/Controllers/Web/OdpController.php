<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Web\BaseController;
use App\Models\Odp;
use App\Models\Odc;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OdpController extends BaseController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Odp::query();

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('kode_odp', 'like', "%{$search}%")
                  ->orWhere('nama', 'like', "%{$search}%")
                  ->orWhere('alamat', 'like', "%{$search}%");
            });
        }

        $odps = $query->with(['odc:id,kode_odc,nama', 'parentOdp:id,kode_odp,nama'])
            ->withCount([
                'pelanggans as pelanggans_count',                             // semua pelanggan
                'pelanggans as aktif_pelanggans_count' => function($q) {
                    $q->whereIn('status', ['aktif', 'bayar double']);
                },                                                             // hanya aktif
            ])
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->appends($request->query());

        // Sync port_terpakai for all ODPs (ensure data is up to date)
        // Port terpakai = pelanggan aktif + jumlah ODP child
        foreach ($odps as $odp) {
            $odp->syncPortTerpakai();
        }

        return view('odps.index', compact('odps'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $odcs = Odc::orderBy('nama')->get();
        // Get active ODPs with coordinates for "Hubungkan ke ODP Terdekat" dropdown
        $activeOdps = Odp::where('status', 'aktif')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with('odc')
            ->orderBy('nama')
            ->get();
        return view('odps.create', compact('odcs', 'activeOdps'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode_odp' => 'required|string|max:255|unique:odps,kode_odp',
            'nama' => 'required|string|max:255',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'alamat' => 'nullable|string',
            'kapasitas' => 'required|integer|min:0',
            'status' => 'required|in:aktif,nonaktif,penuh',
            'odc_id' => 'nullable|exists:odcs,id',
            'parent_odp_id' => 'nullable|exists:odps,id',
            'foto' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
        ], [
            'parent_odp_id.exists' => 'ODP yang dipilih tidak ditemukan.',
        ]);

        // Validasi mutual exclusive: ODC dan parent_odp tidak bisa dipilih bersamaan
        if ($request->filled('odc_id') && $request->filled('parent_odp_id')) {
            return back()->withErrors([
                'odc_id' => 'Pilih salah satu: Hubungkan ke ODC atau Hubungkan ke ODP terdekat.',
                'parent_odp_id' => 'Pilih salah satu: Hubungkan ke ODC atau Hubungkan ke ODP terdekat.',
            ])->withInput();
        }

        $data = collect($validated)->except(['foto'])->all();

        // Jika pilih parent_odp, set odc_id dari parent (inherit)
        if ($request->filled('parent_odp_id')) {
            $parentOdp = Odp::find($request->parent_odp_id);
            if ($parentOdp) {
                $data['odc_id'] = $parentOdp->odc_id;
            }
        } else {
            // Jika tidak pilih parent_odp, set null
            $data['parent_odp_id'] = null;
        }

        // Handle foto upload
        if ($request->hasFile('foto')) {
            $foto = $request->file('foto');
            $filename = 'odp_' . time() . '.' . $foto->getClientOriginalExtension();
            $path = $foto->storeAs('odps', $filename, 'public');
            $data['foto'] = $path;
        }

        // Set port terpakai awal = 0 (belum ada pelanggan/child)
        $data['port_terpakai'] = 0;

        $odp = Odp::create($data);

        // Update port terpakai parent ODP jika ada
        if ($odp->parentOdp) {
            $odp->parentOdp->syncPortTerpakai();
            $odp->parentOdp->updateParentPortTerpakai();
        }

        if ($odp->odc_id) {
            Odc::find($odp->odc_id)?->syncStatusBasedOnPorts();
        }

        return $this->redirectToRouteWithParams('odps.index', $request, 'ODP berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Odp $odp)
    {
        // Sync port_terpakai before showing (include ODP child)
        $odp->syncPortTerpakai();
        $odp->refresh();

        $odp->load('pelanggans.paket', 'pelanggans.penagih', 'odc', 'parentOdp.odc', 'childOdps');
        $pelanggans = $odp->pelanggans()->with(['paket', 'penagih'])->paginate(10);

        $excludedIds = array_unique(array_merge(
            $odp->getAncestorIds(true),
            $odp->childOdps->pluck('id')->all()
        ));

        $availableChildOdps = Odp::with(['odc:id,kode_odc,nama', 'parentOdp:id,kode_odp,nama'])
            ->whereNotIn('id', $excludedIds)
            ->orderByRaw('CASE WHEN odc_id IS NULL AND parent_odp_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('kode_odp')
            ->get();

        return view('odps.show', compact('odp', 'pelanggans', 'availableChildOdps'));
    }

    /**
     * Hubungkan satu atau beberapa ODP menjadi child dari ODP ini.
     */
    public function attachChildren(Request $request, Odp $odp)
    {
        $validated = $request->validate([
            'child_odp_ids' => 'required|array|min:1',
            'child_odp_ids.*' => 'integer|exists:odps,id',
        ], [
            'child_odp_ids.required' => 'Pilih minimal satu ODP untuk dihubungkan.',
        ]);

        $ancestorIds = $odp->getAncestorIds(true);
        $children = Odp::whereIn('id', $validated['child_odp_ids'])
            ->whereNotIn('id', $ancestorIds)
            ->get();

        if ($children->isEmpty()) {
            return redirect()->route('odps.show', $odp)
                ->with('error', 'ODP yang dipilih tidak valid atau akan menyebabkan siklus parent-child.');
        }

        $oldParentIds = [];
        $affectedOdcIds = array_filter([$odp->odc_id]);

        DB::transaction(function () use ($children, $odp, &$oldParentIds, &$affectedOdcIds) {
            foreach ($children as $child) {
                if ($child->parent_odp_id) {
                    $oldParentIds[] = $child->parent_odp_id;
                }
                if ($child->odc_id) {
                    $affectedOdcIds[] = $child->odc_id;
                }

                $child->update([
                    'parent_odp_id' => $odp->id,
                    'odc_id' => $odp->odc_id,
                ]);
                $child->propagateOdcToDescendants($odp->odc_id);
            }

            foreach (array_unique($oldParentIds) as $parentId) {
                if ((int) $parentId === (int) $odp->id) {
                    continue;
                }
                $oldParent = Odp::find($parentId);
                if ($oldParent) {
                    $oldParent->syncPortTerpakai();
                    $oldParent->updateParentPortTerpakai();
                }
            }

            $odp->syncPortTerpakai();
            $odp->updateParentPortTerpakai();

            if (!empty($affectedOdcIds)) {
                Odc::whereIn('id', array_unique($affectedOdcIds))->get()->each(function ($item) {
                    $item->syncStatusBasedOnPorts();
                });
            }
        });

        return redirect()->route('odps.show', $odp)
            ->with('success', $children->count() . ' ODP child berhasil dihubungkan ke ' . $odp->kode_odp . '.');
    }

    /**
     * Lepas hubungan ODP child dari ODP induk ini.
     */
    public function detachChild(Odp $odp, Odp $childOdp)
    {
        if ((int) $childOdp->parent_odp_id !== (int) $odp->id) {
            return redirect()->route('odps.show', $odp)
                ->with('error', 'ODP tersebut bukan child dari ODP ini.');
        }

        DB::transaction(function () use ($odp, $childOdp) {
            $childOdp->update([
                'parent_odp_id' => null,
                'odc_id' => null,
            ]);
            $childOdp->propagateOdcToDescendants(null);

            $odp->syncPortTerpakai();
            $odp->updateParentPortTerpakai();

            if ($odp->odc_id) {
                Odc::find($odp->odc_id)?->syncStatusBasedOnPorts();
            }
        });

        return redirect()->route('odps.show', $odp)
            ->with('success', 'Koneksi ODP child ' . $childOdp->kode_odp . ' berhasil dilepas.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Odp $odp)
    {
        $odcs = Odc::orderBy('nama')->get();
        // Get active ODPs, exclude the ODP being edited; preserve current parent if penuh
        $activeOdps = Odp::where('id', '!=', $odp->id)
            ->where(function ($q) use ($odp) {
                $q->where(function ($sub) {
                    $sub->where('status', 'aktif')
                        ->whereNotNull('latitude')
                        ->whereNotNull('longitude');
                });
                if ($odp->parent_odp_id) {
                    $q->orWhere('id', $odp->parent_odp_id);
                }
            })
            ->with('odc')
            ->orderBy('nama')
            ->get();
        return view('odps.edit', compact('odp', 'odcs', 'activeOdps'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Odp $odp)
    {
        $validated = $request->validate([
            'kode_odp' => 'required|string|max:255|unique:odps,kode_odp,' . $odp->id,
            'nama' => 'required|string|max:255',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'alamat' => 'nullable|string',
            'kapasitas' => 'required|integer|min:0',
            'status' => 'required|in:aktif,nonaktif,penuh',
            'odc_id' => 'nullable|exists:odcs,id',
            'parent_odp_id' => 'nullable|exists:odps,id',
            'foto' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
        ], [
            'parent_odp_id.exists' => 'ODP yang dipilih tidak ditemukan.',
        ]);

        // Validasi mutual exclusive: ODC dan parent_odp tidak bisa dipilih bersamaan
        if ($request->filled('odc_id') && $request->filled('parent_odp_id')) {
            return back()->withErrors([
                'odc_id' => 'Pilih salah satu: Hubungkan ke ODC atau Hubungkan ke ODP terdekat.',
                'parent_odp_id' => 'Pilih salah satu: Hubungkan ke ODC atau Hubungkan ke ODP terdekat.',
            ])->withInput();
        }

        // Simpan parent_odp_id & odc_id lama untuk update port terpakai dan status
        $oldParentOdpId = $odp->parent_odp_id;
        $oldOdcId = $odp->odc_id;
        $newParentOdpId = $request->filled('parent_odp_id') ? $request->parent_odp_id : null;

        $data = collect($validated)->except(['foto'])->all();

        // Jika pilih parent_odp, set odc_id dari parent (inherit)
        if ($request->filled('parent_odp_id')) {
            $parentOdp = Odp::find($request->parent_odp_id);
            if ($parentOdp) {
                $data['odc_id'] = $parentOdp->odc_id;
            }
        } else {
            // Jika tidak pilih parent_odp, set null
            $data['parent_odp_id'] = null;
        }

        // Handle foto upload
        if ($request->hasFile('foto')) {
            // Delete old foto
            if ($odp->foto) {
                Storage::disk('public')->delete($odp->foto);
            }

            $foto = $request->file('foto');
            $filename = 'odp_' . time() . '.' . $foto->getClientOriginalExtension();
            $path = $foto->storeAs('odps', $filename, 'public');
            $data['foto'] = $path;
        } else {
            // Keep existing foto if not uploading new one
            unset($data['foto']);
        }

        $odp->update($data);
        $odp->propagateOdcToDescendants($odp->odc_id);

        foreach (array_unique(array_filter([$oldOdcId, $odp->odc_id])) as $odcId) {
            Odc::find($odcId)?->syncStatusBasedOnPorts();
        }

        // Handle perubahan parent_odp_id: update port terpakai parent lama dan baru
        if ($oldParentOdpId != $newParentOdpId) {
            // Update parent lama (jika ada)
            if ($oldParentOdpId) {
                $oldParent = Odp::find($oldParentOdpId);
                if ($oldParent) {
                    $oldParent->syncPortTerpakai();
                    $oldParent->updateParentPortTerpakai();
                }
            }
            // Update parent baru (jika ada)
            if ($newParentOdpId) {
                $newParent = Odp::find($newParentOdpId);
                if ($newParent) {
                    $newParent->syncPortTerpakai();
                    $newParent->updateParentPortTerpakai();
                }
            }
        }

        // Sync port terpakai ODP ini
        $odp->syncPortTerpakai();

        return $this->redirectToRouteWithParams('odps.index', $request, 'ODP berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Odp $odp)
    {
        // Check if ODP has pelanggans
        if ($odp->pelanggans()->count() > 0) {
            return redirect()->route('odps.index')
                ->with('error', 'ODP tidak dapat dihapus karena masih memiliki pelanggan terhubung.');
        }

        // Check if ODP has child ODPs
        if ($odp->childOdps()->count() > 0) {
            return redirect()->route('odps.index')
                ->with('error', 'ODP tidak dapat dihapus karena masih memiliki ODP child terhubung.');
        }

        // Simpan parent ODP untuk update port terpakai setelah delete
        $parentOdp = $odp->parentOdp;

        // Delete foto if exists
        if ($odp->foto) {
            Storage::disk('public')->delete($odp->foto);
        }

        $odp->delete();

        // Update port terpakai parent ODP setelah delete
        if ($parentOdp) {
            $parentOdp->syncPortTerpakai();
            $parentOdp->updateParentPortTerpakai();
        }

        return $this->redirectToRouteWithParams('odps.index', $request, 'ODP berhasil dihapus.');
    }
}


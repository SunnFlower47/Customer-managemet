<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Web\BaseController;
use App\Models\Odp;
use App\Models\Odc;
use App\Models\Pelanggan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MappingController extends BaseController
{
    /**
     * Display the mapping page with all ODPs and customers
     */
    public function index(Request $request)
    {
        // Get all ODCs and ODPs
        $odcs = Odc::with('odps')->get();
        $odps = Odp::active()->with(['odc', 'parentOdp.odc', 'childOdps'])->get();

        // Base query pelanggan (mengikuti filter agar rincian sinkron dengan filter)
        $basePelanggansQuery = Pelanggan::query();

        // Filter by ODC
        if ($request->filled('odc_id')) {
            $basePelanggansQuery->whereHas('odp', function ($q) use ($request) {
                $q->where('odc_id', $request->odc_id);
            });
        }

        // Filter by ODP
        if ($request->filled('odp_id')) {
            $basePelanggansQuery->where('odp_id', $request->odp_id);
        }

        // Filter by penagih
        if ($request->filled('penagih_id')) {
            $basePelanggansQuery->where('penagih_id', $request->penagih_id);
        }

        // Filter by status
        if ($request->filled('status')) {
            $basePelanggansQuery->where('status', $request->status);
        }

        // Pelanggan yang tampil di peta (wajib punya koordinat)
        $pelanggans = (clone $basePelanggansQuery)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with(['paket', 'penagih', 'odp.odc'])
            ->get();

        // Rincian jumlah pelanggan per status + status koordinat (termasuk yang belum punya titik koordinat)
        $statusBreakdown = (clone $basePelanggansQuery)
            ->selectRaw("
                status,
                COUNT(*) as total_count,
                SUM(CASE WHEN latitude IS NOT NULL AND longitude IS NOT NULL THEN 1 ELSE 0 END) as mapped_count,
                SUM(CASE WHEN latitude IS NULL OR longitude IS NULL THEN 1 ELSE 0 END) as unmapped_count
            ")
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $getStatusStat = function (string $key) use ($statusBreakdown): array {
            $row = $statusBreakdown->get($key);
            return [
                'total' => (int) ($row->total_count ?? 0),
                'mapped' => (int) ($row->mapped_count ?? 0),
                'unmapped' => (int) ($row->unmapped_count ?? 0),
            ];
        };

        // Get filter options
        $allOdcs = Odc::orderBy('nama')->get();
        $allOdps = Odp::orderBy('nama')->get();
        $penagihs = \App\Models\Penagih::orderBy('nama')->get();

        $totalPelanggan = (int) $statusBreakdown->sum('total_count');
        $denganKoordinat = (int) $statusBreakdown->sum('mapped_count');
        $belumKoordinat = (int) $statusBreakdown->sum('unmapped_count');

        $aktifStat = $getStatusStat('aktif');
        $bayarDoubleStat = $getStatusStat('bayar double');
        $isolirStat = $getStatusStat('isolir');
        $nonaktifStat = $getStatusStat('nonaktif');

        $mappingStats = [
            'total_pelanggan' => $totalPelanggan,
            'dengan_koordinat' => $denganKoordinat,
            'belum_koordinat' => $belumKoordinat,
            'mapped_percent' => $totalPelanggan > 0 ? round(($denganKoordinat / $totalPelanggan) * 100, 1) : 0,
            'aktif_operasional' => $aktifStat['total'] + $bayarDoubleStat['total'],
            'aktif_operasional_mapped' => $aktifStat['mapped'] + $bayarDoubleStat['mapped'],
            'aktif_operasional_unmapped' => $aktifStat['unmapped'] + $bayarDoubleStat['unmapped'],
            'statuses' => [
                'aktif' => $aktifStat,
                'bayar_double' => $bayarDoubleStat,
                'isolir' => $isolirStat,
                'nonaktif' => $nonaktifStat,
            ],
            'total_odc' => $allOdcs->count(),
            'total_odp' => $allOdps->count(),
            'odp_aktif' => $allOdps->where('status', 'aktif')->count(),
            'odp_penuh' => $allOdps->where('status', 'penuh')->count(),
            'odp_nonaktif' => $allOdps->where('status', 'nonaktif')->count(),
        ];

        return view('mapping.index', compact('odcs', 'odps', 'pelanggans', 'allOdcs', 'allOdps', 'penagihs', 'mappingStats'));
    }

    /**
     * Update pelanggan location from mapping page
     */
    public function updatePelangganLocation(Request $request, Pelanggan $pelanggan)
    {
        $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'odp_id' => 'nullable|exists:odps,id',
        ]);

        $oldOdpId = $pelanggan->odp_id;

        $pelanggan->update([
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'odp_id' => $request->odp_id,
        ]);

        foreach (array_unique(array_filter([$oldOdpId, $request->odp_id])) as $odpId) {
            Odp::find($odpId)?->syncPortTerpakai();
        }

        return response()->json([
            'success' => true,
            'message' => 'Koordinat pelanggan berhasil diperbarui.',
            'data' => [
                'id' => $pelanggan->id,
                'nama' => $pelanggan->nama,
                'latitude' => $pelanggan->latitude,
                'longitude' => $pelanggan->longitude,
                'odp_id' => $pelanggan->odp_id,
            ]
        ]);
    }

    /**
     * Halaman khusus batch tambah/ubah koordinat pelanggan.
     */
    public function batchLocation()
    {
        $odps = Odp::orderBy('kode_odp')
            ->orderBy('nama')
            ->get(['id', 'kode_odp', 'nama', 'latitude', 'longitude', 'status', 'kapasitas', 'port_terpakai']);

        $unmappedCount = Pelanggan::where(function ($q) {
            $q->whereNull('latitude')->orWhereNull('longitude');
        })->count();

        return view('mapping.batch', compact('odps', 'unmappedCount'));
    }

    /**
     * Simpan koordinat banyak pelanggan sekaligus (batch).
     */
    public function saveBatchLocations(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.id' => 'required|integer|exists:pelanggans,id',
            'items.*.latitude' => 'required|numeric|between:-90,90',
            'items.*.longitude' => 'required|numeric|between:-180,180',
            'items.*.odp_id' => 'nullable|integer|exists:odps,id',
        ]);

        $savedIds = [];
        $affectedOdpIds = [];

        DB::transaction(function () use ($validated, &$savedIds, &$affectedOdpIds) {
            $ids = collect($validated['items'])->pluck('id')->unique()->all();
            $pelanggans = Pelanggan::whereIn('id', $ids)->get()->keyBy('id');

            foreach ($validated['items'] as $item) {
                $pelanggan = $pelanggans->get($item['id']);
                if (!$pelanggan) {
                    continue;
                }

                $oldOdpId = $pelanggan->odp_id;
                $newOdpId = array_key_exists('odp_id', $item) ? ($item['odp_id'] ?: null) : $oldOdpId;

                $pelanggan->update([
                    'latitude' => $item['latitude'],
                    'longitude' => $item['longitude'],
                    'odp_id' => $newOdpId,
                ]);

                $savedIds[] = $pelanggan->id;
                if ($oldOdpId) {
                    $affectedOdpIds[] = $oldOdpId;
                }
                if ($newOdpId) {
                    $affectedOdpIds[] = $newOdpId;
                }
            }

            foreach (array_unique($affectedOdpIds) as $odpId) {
                Odp::find($odpId)?->syncPortTerpakai();
            }
        });

        $unmappedCount = Pelanggan::where(function ($q) {
            $q->whereNull('latitude')->orWhereNull('longitude');
        })->count();

        return response()->json([
            'success' => true,
            'saved_count' => count($savedIds),
            'saved_ids' => $savedIds,
            'unmapped_count' => $unmappedCount,
            'message' => count($savedIds) . ' koordinat pelanggan berhasil disimpan.',
        ]);
    }

    /**
     * Search pelanggans for mapping (prioritize unmapped customers as recommendations)
     */
    public function searchPelanggans(Request $request)
    {
        $search = trim((string) $request->get('search', ''));
        $onlyUnmapped = $request->boolean('unmapped', false);
        $odpFilter = $request->get('odp_id');

        $query = Pelanggan::with('odp:id,kode_odp,nama,latitude,longitude')
            ->select('id', 'nama', 'pppoe', 'no_hp', 'alamat', 'status', 'latitude', 'longitude', 'odp_id');

        if ($onlyUnmapped) {
            $query->where(function ($q) {
                $q->whereNull('latitude')->orWhereNull('longitude');
            });
        }

        if ($odpFilter === 'unassigned') {
            $query->whereNull('odp_id');
        } elseif (!empty($odpFilter) && is_numeric($odpFilter)) {
            $query->where('odp_id', (int) $odpFilter);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('pppoe', 'like', "%{$search}%")
                    ->orWhere('no_hp', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%");
            });
        }

        $limit = max(1, min(50, (int) $request->get('limit', 20)));

        $pelanggans = $query
            ->orderByRaw('CASE WHEN latitude IS NULL OR longitude IS NULL THEN 0 ELSE 1 END')
            ->orderByRaw("CASE status WHEN 'aktif' THEN 0 WHEN 'bayar double' THEN 1 WHEN 'isolir' THEN 2 ELSE 3 END")
            ->orderBy('nama')
            ->limit($limit)
            ->get();

        $unmappedCount = Pelanggan::where(function ($q) {
            $q->whereNull('latitude')->orWhereNull('longitude');
        })->count();

        return response()->json([
            'success' => true,
            'unmapped_count' => $unmappedCount,
            'data' => $pelanggans
        ]);
    }
}


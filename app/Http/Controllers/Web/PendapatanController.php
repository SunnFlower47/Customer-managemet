<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Web\BaseController;
use App\Models\Pendapatan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;

class PendapatanController extends BaseController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if (!Schema::hasTable('pendapatans')) {
            $kategoriOptions = Pendapatan::getKategoriOptions();
            $statusOptions = Pendapatan::getStatusOptions();
            $metodeOptions = Pendapatan::getMetodePembayaranOptions();
            $allKategoriOptions = array_keys($kategoriOptions);
            $stats = [
                'total_terkonfirmasi' => 0,
                'total_pending'       => 0,
                'total_dibatalkan'    => 0,
                'count_all'           => 0,
            ];
            $pendapatans = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);

            return view('pendapatans.index', compact(
                'pendapatans',
                'stats',
                'kategoriOptions',
                'statusOptions',
                'metodeOptions',
                'allKategoriOptions'
            ))->with('tableNotMigrated', true);
        }

        $query = Pendapatan::with('user');

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('nama_pendapatan', 'like', "%{$search}%")
                  ->orWhere('deskripsi', 'like', "%{$search}%")
                  ->orWhere('kategori', 'like', "%{$search}%");
            });
        }

        // Filter by category
        if ($request->filled('kategori')) {
            $query->where('kategori', $request->kategori);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by payment method
        if ($request->filled('metode_pembayaran')) {
            $query->where('metode_pembayaran', $request->metode_pembayaran);
        }

        // Filter by month
        if ($request->filled('bulan')) {
            $query->whereMonth('tanggal_pendapatan', $request->bulan);
        }

        // Filter by year
        if ($request->filled('tahun')) {
            $query->whereYear('tanggal_pendapatan', $request->tahun);
        }

        // Filter by date range
        if ($request->filled('tanggal_dari')) {
            $query->whereDate('tanggal_pendapatan', '>=', $request->tanggal_dari);
        }
        if ($request->filled('tanggal_sampai')) {
            $query->whereDate('tanggal_pendapatan', '<=', $request->tanggal_sampai);
        }

        // Stats summary calculation before pagination
        $stats = [
            'total_terkonfirmasi' => (clone $query)->where('status', 'terkonfirmasi')->sum('jumlah'),
            'total_pending'       => (clone $query)->where('status', 'pending')->sum('jumlah'),
            'total_dibatalkan'    => (clone $query)->where('status', 'dibatalkan')->sum('jumlah'),
            'count_all'           => (clone $query)->count(),
        ];

        $pendapatans = $query->orderBy('tanggal_pendapatan', 'desc')
                             ->orderBy('created_at', 'desc')
                             ->paginate(20)
                             ->appends($request->query());

        // Get filter options
        $kategoriOptions = Pendapatan::getKategoriOptions();
        $statusOptions = Pendapatan::getStatusOptions();
        $metodeOptions = Pendapatan::getMetodePembayaranOptions();

        // Get all unique categories in database for the filter dropdown
        $dbCategories = Pendapatan::distinct()->pluck('kategori')->filter()->toArray();
        $allKategoriOptions = array_unique(array_merge(array_keys($kategoriOptions), $dbCategories));

        return view('pendapatans.index', compact(
            'pendapatans',
            'stats',
            'kategoriOptions',
            'statusOptions',
            'metodeOptions',
            'allKategoriOptions'
        ));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $kategoriOptions = Pendapatan::getKategoriOptions();
        $metodeOptions = Pendapatan::getMetodePembayaranOptions();
        $statusOptions = Pendapatan::getStatusOptions();

        return view('pendapatans.create', compact('kategoriOptions', 'metodeOptions', 'statusOptions'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'kategori'          => 'required|string|max:100',
            'kategori_lainnya'  => 'nullable|string|max:100',
            'nama_pendapatan'   => 'required|string|max:255',
            'deskripsi'         => 'nullable|string',
            'jumlah'            => 'required|numeric|min:0',
            'tanggal_pendapatan'=> 'required|date',
            'metode_pembayaran' => 'required|string|in:tunai,transfer,kartu,qris',
            'status'            => 'required|string|in:terkonfirmasi,pending,dibatalkan',
            'bukti_pembayaran'  => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:3072'
        ]);

        $data = collect($validated)->except(['kategori_lainnya', 'bukti_pembayaran'])->all();
        $userId = Auth::id() ?? 1;
        $data['user_id'] = $userId;

        // If 'Lainnya' is selected and custom text is provided, use the custom category
        if ($request->kategori === 'Lainnya' && $request->filled('kategori_lainnya')) {
            $data['kategori'] = trim($request->kategori_lainnya);
        }

        // Anti-Race Condition: Atomic lock per user for 5 seconds
        $lockKey = 'pendapatan_store_lock_' . $userId;
        $lock = Cache::lock($lockKey, 5);

        if (!$lock->get()) {
            return $this->redirectToRouteWithParams('pendapatans.index', $request, 'Permintaan sedang diproses, mohon tidak melakukan submit berulang.', 'warning');
        }

        try {
            // Deduplication Check: Prevent identical submission within last 5 seconds
            $isDuplicate = Pendapatan::where('user_id', $userId)
                ->where('nama_pendapatan', $data['nama_pendapatan'])
                ->where('jumlah', $data['jumlah'])
                ->where('tanggal_pendapatan', $data['tanggal_pendapatan'])
                ->where('created_at', '>=', now()->subSeconds(5))
                ->exists();

            if ($isDuplicate) {
                return $this->redirectToRouteWithParams('pendapatans.index', $request, 'Transaksi serupa baru saja disimpan.', 'info');
            }

            // Handle file upload
            if ($request->hasFile('bukti_pembayaran')) {
                $file = $request->file('bukti_pembayaran');
                $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
                $filename = Str::uuid() . '.' . $ext;
                $path = $file->storeAs('bukti_pendapatan', $filename, 'public');
                $data['bukti_pembayaran'] = $path;
            }

            DB::transaction(function () use ($data) {
                Pendapatan::create($data);
            });

            return $this->redirectToRouteWithParams('pendapatans.index', $request, 'Pendapatan berhasil ditambahkan.');
        } finally {
            $lock->release();
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Pendapatan $pendapatan)
    {
        $pendapatan->load('user');
        return view('pendapatans.show', compact('pendapatan'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Pendapatan $pendapatan)
    {
        $kategoriOptions = Pendapatan::getKategoriOptions();
        $metodeOptions = Pendapatan::getMetodePembayaranOptions();
        $statusOptions = Pendapatan::getStatusOptions();

        return view('pendapatans.edit', compact('pendapatan', 'kategoriOptions', 'metodeOptions', 'statusOptions'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Pendapatan $pendapatan)
    {
        $validated = $request->validate([
            'kategori'          => 'required|string|max:100',
            'kategori_lainnya'  => 'nullable|string|max:100',
            'nama_pendapatan'   => 'required|string|max:255',
            'deskripsi'         => 'nullable|string',
            'jumlah'            => 'required|numeric|min:0',
            'tanggal_pendapatan'=> 'required|date',
            'metode_pembayaran' => 'required|string|in:tunai,transfer,kartu,qris',
            'status'            => 'required|string|in:terkonfirmasi,pending,dibatalkan',
            'bukti_pembayaran'  => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:3072'
        ]);

        $data = collect($validated)->except(['kategori_lainnya', 'bukti_pembayaran'])->all();

        // If 'Lainnya' is selected and custom text is provided, use the custom category
        if ($request->kategori === 'Lainnya' && $request->filled('kategori_lainnya')) {
            $data['kategori'] = trim($request->kategori_lainnya);
        }

        // Handle file upload
        if ($request->hasFile('bukti_pembayaran')) {
            // Delete old file if exists
            if ($pendapatan->bukti_pembayaran) {
                Storage::disk('public')->delete($pendapatan->bukti_pembayaran);
            }

            $file = $request->file('bukti_pembayaran');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
            $filename = Str::uuid() . '.' . $ext;
            $path = $file->storeAs('bukti_pendapatan', $filename, 'public');
            $data['bukti_pembayaran'] = $path;
        }

        $pendapatan->update($data);

        return $this->redirectToRouteWithParams('pendapatans.index', $request, 'Pendapatan berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Pendapatan $pendapatan)
    {
        // Delete uploaded file if exists
        if ($pendapatan->bukti_pembayaran) {
            Storage::disk('public')->delete($pendapatan->bukti_pembayaran);
        }

        $pendapatan->delete();

        return $this->redirectToRouteWithParams('pendapatans.index', $request, 'Pendapatan berhasil dihapus.');
    }

    /**
     * Export pendapatans to PDF
     */
    public function export(Request $request)
    {
        $query = Pendapatan::with('user');

        // Apply same filters as index
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('nama_pendapatan', 'like', "%{$search}%")
                  ->orWhere('deskripsi', 'like', "%{$search}%")
                  ->orWhere('kategori', 'like', "%{$search}%");
            });
        }

        if ($request->filled('kategori')) {
            $query->where('kategori', $request->kategori);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('metode_pembayaran')) {
            $query->where('metode_pembayaran', $request->metode_pembayaran);
        }
        if ($request->filled('bulan')) {
            $query->whereMonth('tanggal_pendapatan', $request->bulan);
        }
        if ($request->filled('tahun')) {
            $query->whereYear('tanggal_pendapatan', $request->tahun);
        }
        if ($request->filled('tanggal_dari')) {
            $query->whereDate('tanggal_pendapatan', '>=', $request->tanggal_dari);
        }
        if ($request->filled('tanggal_sampai')) {
            $query->whereDate('tanggal_pendapatan', '<=', $request->tanggal_sampai);
        }

        $pendapatans = $query->orderBy('tanggal_pendapatan', 'desc')->get();
        $totalPendapatan = $pendapatans->where('status', 'terkonfirmasi')->sum('jumlah');

        $filters = [
            'search'           => $request->search,
            'kategori'         => $request->kategori,
            'status'           => $request->status,
            'metode_pembayaran'=> $request->metode_pembayaran,
            'bulan'            => $request->bulan ? Carbon::create(null, $request->bulan, 1)->format('F') : null,
            'tahun'            => $request->tahun,
            'tanggal_dari'     => $request->tanggal_dari,
            'tanggal_sampai'   => $request->tanggal_sampai
        ];

        $pdf = Pdf::loadView('pendapatans.pdf', compact('pendapatans', 'totalPendapatan', 'filters'));
        $pdf->setPaper('a4', 'landscape');

        $filename = 'laporan-pendapatan-' . date('Y-m-d-His') . '.pdf';
        return $pdf->download($filename);
    }
}

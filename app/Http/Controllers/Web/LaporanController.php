<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pembayaran;
use App\Models\Pendapatan;
use App\Models\Pengeluaran;
use App\Services\LargePdfExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class LaporanController extends Controller
{

    /**
     * Display income report
     */
    public function pendapatan(Request $request)
    {
        $user = Auth::user();

        // Get filter parameters
        $bulan = $request->get('bulan');
        $tahun = $request->get('tahun');

        $hasPendapatanTable = Schema::hasTable('pendapatans');

        // Base query for pembayarans
        $pembayaranQuery = Pembayaran::query();

        // If user is penagih, filter by their penagih_id
        if ($user->role === 'penagih') {
            $penagih = \App\Models\Penagih::where('user_id', $user->id)->first();
            if ($penagih) {
                $pembayaranQuery->where('penagih_id', $penagih->id);
            }
        }

        // Filter by month and year (only if specified)
        if ($bulan) {
            $pembayaranQuery->where('bulan_tagihan', $bulan);
        }
        if ($tahun) {
            $pembayaranQuery->where('tahun_tagihan', $tahun);
        }

        // Get income data - use the same query builder as pagination
        $totalPendapatanTagihan = (clone $pembayaranQuery)->where('status', 'lunas')->sum('jumlah');
        $totalPendapatanLain = 0;
        if ($hasPendapatanTable) {
            $pendapatanLainQuery = Pendapatan::query();
            if ($bulan) {
                $pendapatanLainQuery->whereMonth('tanggal_pendapatan', $bulan);
            }
            if ($tahun) {
                $pendapatanLainQuery->whereYear('tanggal_pendapatan', $tahun);
            }
            $totalPendapatanLain = (clone $pendapatanLainQuery)->where('status', 'terkonfirmasi')->sum('jumlah');
        }
        $totalPendapatan = $totalPendapatanTagihan + $totalPendapatanLain;
        $totalTagihan = (clone $pembayaranQuery)->sum('jumlah');
        $belumBayar = (clone $pembayaranQuery)->where('status', 'belum_bayar')->sum('jumlah');

        // Get detailed income by status
        $pendapatanByStatus = (clone $pembayaranQuery)
            ->select('status', DB::raw('SUM(jumlah) as total'))
            ->groupBy('status')
            ->get()
            ->pluck('total', 'status');

        // Get income by penagih
        $pendapatanByPenagih = (clone $pembayaranQuery)
            ->where('status', 'lunas')
            ->with('pelanggan.penagih:id,nama')
            ->select('pelanggan_id', DB::raw('SUM(jumlah) as total'))
            ->groupBy('pelanggan_id')
            ->get();

        // Get daily income for the month
        $pendapatanHarian = (clone $pembayaranQuery)
            ->where('status', 'lunas')
            ->whereNotNull('tanggal_bayar')
            ->select(DB::raw('DATE(tanggal_bayar) as tanggal'), DB::raw('SUM(jumlah) as total'))
            ->groupBy(DB::raw('DATE(tanggal_bayar)'))
            ->orderBy('tanggal')
            ->get();

        // Get recent payments
        $pembayaranTerbaru = (clone $pembayaranQuery)
            ->where('status', 'lunas')
            ->with(['pelanggan:id,nama,pppoe', 'pelanggan.penagih:id,nama'])
            ->orderBy('tanggal_bayar', 'desc')
            ->limit(10)
            ->get();

        // Get monthly comparison (previous month) - only if month and year are specified
        $pendapatanBulanSebelumnya = 0;
        if ($bulan && $tahun) {
            $bulanSebelumnya = Carbon::create($tahun, $bulan, 1)->subMonth();
            $tagihanSebelumnya = Pembayaran::where('bulan_tagihan', $bulanSebelumnya->month)
                ->where('tahun_tagihan', $bulanSebelumnya->year)
                ->where('status', 'lunas')
                ->sum('jumlah');
            $lainSebelumnya = 0;
            if ($hasPendapatanTable) {
                $lainSebelumnya = Pendapatan::whereMonth('tanggal_pendapatan', $bulanSebelumnya->month)
                    ->whereYear('tanggal_pendapatan', $bulanSebelumnya->year)
                    ->where('status', 'terkonfirmasi')
                    ->sum('jumlah');
            }
            $pendapatanBulanSebelumnya = $tagihanSebelumnya + $lainSebelumnya;
        }

        $persentasePerubahan = $pendapatanBulanSebelumnya > 0
            ? (($totalPendapatan - $pendapatanBulanSebelumnya) / $pendapatanBulanSebelumnya) * 100
            : 0;

        // Get pembayarans for table
        $pembayarans = $pembayaranQuery->with(['pelanggan', 'pelanggan.penagih'])
            ->orderBy('tahun_tagihan', 'desc')
            ->orderBy('bulan_tagihan', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->appends($request->query());

        // Prepare summary data - use the same query builder as pagination
        $summary = [
            'total_pendapatan' => $totalPendapatan ?? 0,
            'total_pendapatan_tagihan' => $totalPendapatanTagihan ?? 0,
            'total_pendapatan_lain' => $totalPendapatanLain ?? 0,
            'pembayaran_lunas' => (clone $pembayaranQuery)->where('status', 'lunas')->count(),
            'pembayaran_belum_lunas' => (clone $pembayaranQuery)->where('status', 'belum_bayar')->count(),
            'total_pelanggan' => (clone $pembayaranQuery)->select('pelanggan_id')->distinct()->count('pelanggan_id')
        ];

        // Prepare chart data - use base query with filters
        $chartData = [];
        $maxChartValue = 0;

        for ($i = 1; $i <= 12; $i++) {
            $monthQuery = Pembayaran::query();

            // Apply user filter if penagih
            if ($user->role === 'penagih') {
                $penagih = \App\Models\Penagih::where('user_id', $user->id)->first();
                if ($penagih) {
                    $monthQuery->where('penagih_id', $penagih->id);
                }
            }

            $monthQuery->where('bulan_tagihan', $i);

            // Apply year filter if specified
            if ($tahun) {
                $monthQuery->where('tahun_tagihan', $tahun);
            }

            $monthTagihanTotal = $monthQuery->where('status', 'lunas')->sum('jumlah');

            // Non-billing income for the month (if table exists)
            $monthLainTotal = 0;
            if ($hasPendapatanTable) {
                $monthLainQuery = Pendapatan::query()->whereMonth('tanggal_pendapatan', $i)->where('status', 'terkonfirmasi');
                if ($tahun) {
                    $monthLainQuery->whereYear('tanggal_pendapatan', $tahun);
                }
                $monthLainTotal = $monthLainQuery->sum('jumlah');
            }

            $monthTotal = $monthTagihanTotal + $monthLainTotal;
            $maxChartValue = max($maxChartValue, $monthTotal);

            $chartData[] = [
                'month' => \Carbon\Carbon::create(null, $i, 1)->format('M'),
                'amount' => $monthTotal,
                'height' => 0 // Will be calculated after we know max value
            ];
        }

        // Calculate heights based on max value
        foreach ($chartData as &$data) {
            $data['height'] = $data['amount'] > 0 ? max(20, ($data['amount'] / max($maxChartValue, 1)) * 200) : 0;
        }
        unset($data);

        return view('laporan.pendapatan', compact(
            'summary',
            'chartData',
            'pembayarans',
            'bulan',
            'tahun'
        ));
    }

    /**
     * Display expense report
     */
    public function pengeluaran(Request $request)
    {
        // Get filter parameters
        $bulan = $request->get('bulan');
        $tahun = $request->get('tahun');

        // Base query for pengeluarans
        $pengeluaranQuery = Pengeluaran::query();

        // Filter by month and year (only if specified)
        if ($bulan) {
            $pengeluaranQuery->whereMonth('tanggal_pengeluaran', $bulan);
        }
        if ($tahun) {
            $pengeluaranQuery->whereYear('tanggal_pengeluaran', $tahun);
        }

        // Get expense data - use the same query builder as pagination
        $totalPengeluaran = (clone $pengeluaranQuery)->sum('jumlah');

        // Get expenses by category - use base query with filters
        $pengeluaranByKategori = (clone $pengeluaranQuery)
            ->where('status', 'terkonfirmasi')
            ->select('kategori', DB::raw('SUM(jumlah) as total'))
            ->groupBy('kategori')
            ->get()
            ->pluck('total', 'kategori');

        // Get expenses by status - use base query with filters
        $pengeluaranByStatus = (clone $pengeluaranQuery)
            ->select('status', DB::raw('SUM(jumlah) as total'))
            ->groupBy('status')
            ->get()
            ->pluck('total', 'status');

        // Get recent expenses - use base query with filters
        $pengeluaranTerbaru = (clone $pengeluaranQuery)
            ->with('user:id,name')
            ->orderBy('tanggal_pengeluaran', 'desc')
            ->limit(10)
            ->get();

        // Get monthly comparison - only if month and year are specified
        $pengeluaranBulanSebelumnya = 0;
        $persentasePerubahan = 0;
        if ($bulan && $tahun) {
            $bulanSebelumnya = Carbon::create($tahun, $bulan, 1)->subMonth();
            $pengeluaranBulanSebelumnya = Pengeluaran::whereMonth('tanggal_pengeluaran', $bulanSebelumnya->month)
                ->whereYear('tanggal_pengeluaran', $bulanSebelumnya->year)
                ->where('status', 'terkonfirmasi')
                ->sum('jumlah');

            $persentasePerubahan = $pengeluaranBulanSebelumnya > 0
                ? (($totalPengeluaran - $pengeluaranBulanSebelumnya) / $pengeluaranBulanSebelumnya) * 100
                : 0;
        }

        // Get pengeluarans for table
        $pengeluarans = $pengeluaranQuery->with('user')
            ->orderBy('tanggal_pengeluaran', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->appends($request->query());

        // Prepare summary data - use the same query builder as pagination
        $summary = [
            'total_pengeluaran' => $totalPengeluaran ?? 0,
            'total_transaksi' => (clone $pengeluaranQuery)->count(),
            'rata_rata' => (clone $pengeluaranQuery)->avg('jumlah') ?? 0
        ];

        // Prepare chart data - use base query with filters
        $chartData = [];
        $maxChartValue = 0;

        for ($i = 1; $i <= 12; $i++) {
            $monthQuery = Pengeluaran::query();

            $monthQuery->whereMonth('tanggal_pengeluaran', $i);

            // Apply year filter if specified
            if ($tahun) {
                $monthQuery->whereYear('tanggal_pengeluaran', $tahun);
            }

            $monthTotal = $monthQuery->sum('jumlah');
            $maxChartValue = max($maxChartValue, $monthTotal);

            $chartData[] = [
                'month' => \Carbon\Carbon::create(null, $i, 1)->format('M'),
                'amount' => $monthTotal,
                'height' => 0 // Will be calculated after we know max value
            ];
        }

        // Calculate heights based on max value
        foreach ($chartData as &$data) {
            $data['height'] = $data['amount'] > 0 ? max(20, ($data['amount'] / max($maxChartValue, 1)) * 200) : 0;
        }
        unset($data);

        return view('laporan.pengeluaran', compact(
            'summary',
            'chartData',
            'pengeluarans',
            'bulan',
            'tahun'
        ));
    }

    /**
     * Display comprehensive profit/loss & financial analysis report
     */
    public function labaRugi(Request $request)
    {
        return view('laporan.laba-rugi', $this->buildLabaRugiData($request));
    }

    /**
     * Export Laba Rugi & financial analysis report to PDF with embedded charts
     */
    public function exportLabaRugiPdf(Request $request, LargePdfExportService $pdfExportService)
    {
        $reportData = $this->buildLabaRugiData($request);
        $reportData['companyProfile'] = \App\Models\CompanyProfile::first();
        $reportData['printedBy'] = Auth::user()?->name ?? 'System';

        $comboImg = $request->input('combo_chart_img');
        $compImg = $request->input('comp_chart_img');

        $reportData['comboChartSrc'] = (is_string($comboImg) && str_starts_with($comboImg, 'data:image/png;base64,'))
            ? $comboImg
            : $this->buildMonthlyCashflowSvg($reportData['chartData']);

        $reportData['compChartSrc'] = (is_string($compImg) && str_starts_with($compImg, 'data:image/png;base64,'))
            ? $compImg
            : $this->buildCompositionSvg(
                max(0, (float) ($reportData['summary']['laba_rugi'] ?? 0)),
                $reportData['pengeluaranByKategori']
            );

        $prevMemory = ini_get('memory_limit');
        $prevTimeLimit = ini_get('max_execution_time');
        @set_time_limit(180);
        @ini_set('memory_limit', '256M');

        try {
            $pdfOutput = $pdfExportService->renderPdfOutput(
                'laporan.laba-rugi-pdf',
                $reportData,
                'A4',
                'landscape'
            );

            $suffix = $reportData['tahun'] ? ('_' . $reportData['tahun']) : '';
            if ($reportData['bulan']) {
                $suffix .= '_' . str_pad((string) $reportData['bulan'], 2, '0', STR_PAD_LEFT);
            }
            $filename = 'laporan-laba-rugi' . $suffix . '_' . date('Y-m-d_His') . '.pdf';

            return response($pdfOutput, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        } finally {
            if ($prevMemory !== false) {
                @ini_set('memory_limit', $prevMemory);
            }
            if ($prevTimeLimit !== false && is_numeric($prevTimeLimit)) {
                @set_time_limit((int) $prevTimeLimit);
            }
        }
    }

    /**
     * Build shared financial analysis dataset for both web view and PDF export
     */
    private function buildLabaRugiData(Request $request): array
    {
        $bulan = $request->filled('bulan') ? (int) $request->get('bulan') : null;
        $tahun = $request->filled('tahun') ? (int) $request->get('tahun') : null;

        $hasPendapatanTable = Schema::hasTable('pendapatans');

        // 1. Base Queries with active period filters
        $pembayaranQuery = Pembayaran::query();
        $pengeluaranQuery = Pengeluaran::query()->where(function ($q) {
            $q->whereNull('status')->orWhere('status', '!=', 'dibatalkan');
        });

        if ($bulan) {
            $pembayaranQuery->where('bulan_tagihan', $bulan);
            $pengeluaranQuery->whereMonth('tanggal_pengeluaran', $bulan);
        }
        if ($tahun) {
            $pembayaranQuery->where('tahun_tagihan', $tahun);
            $pengeluaranQuery->whereYear('tanggal_pengeluaran', $tahun);
        }

        // 2. Billing income + receivables (piutang) in one aggregate query
        $billingAgg = (clone $pembayaranQuery)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status = 'lunas' THEN jumlah ELSE 0 END), 0) as total_lunas,
                COALESCE(SUM(CASE WHEN status != 'lunas' THEN jumlah ELSE 0 END), 0) as total_piutang,
                SUM(CASE WHEN status = 'lunas' THEN 1 ELSE 0 END) as count_lunas,
                SUM(CASE WHEN status != 'lunas' THEN 1 ELSE 0 END) as count_piutang
            ")
            ->first();

        $totalTagihanLunas = (float) ($billingAgg->total_lunas ?? 0);
        $totalPiutang = (float) ($billingAgg->total_piutang ?? 0);
        $countLunas = (int) ($billingAgg->count_lunas ?? 0);
        $countPiutang = (int) ($billingAgg->count_piutang ?? 0);
        $totalTagihanGenerated = $totalTagihanLunas + $totalPiutang;
        $collectionRate = $totalTagihanGenerated > 0 ? ($totalTagihanLunas / $totalTagihanGenerated) * 100 : 0;

        // 3. Non-billing income (pendapatans) + breakdown per category
        $totalPendapatanLain = 0.0;
        $pendapatanByKategori = collect();
        if ($hasPendapatanTable) {
            $pendapatanLainQuery = Pendapatan::query()->where('status', 'terkonfirmasi');
            if ($bulan) {
                $pendapatanLainQuery->whereMonth('tanggal_pendapatan', $bulan);
            }
            if ($tahun) {
                $pendapatanLainQuery->whereYear('tanggal_pendapatan', $tahun);
            }

            $totalPendapatanLain = (float) (clone $pendapatanLainQuery)->sum('jumlah');
            $pendapatanByKategori = (clone $pendapatanLainQuery)
                ->selectRaw('kategori, COALESCE(SUM(jumlah), 0) as total, COUNT(*) as transaksi')
                ->groupBy('kategori')
                ->orderByDesc('total')
                ->get();
        }

        // 4. Total revenue, expenses & ratios
        $totalPendapatan = $totalTagihanLunas + $totalPendapatanLain;
        $totalPengeluaran = (float) (clone $pengeluaranQuery)->sum('jumlah');
        $countPengeluaran = (int) (clone $pengeluaranQuery)->count();
        $rataPengeluaran = $countPengeluaran > 0 ? ($totalPengeluaran / $countPengeluaran) : 0;

        $labaRugi = $totalPendapatan - $totalPengeluaran;
        $marginKeuntungan = $totalPendapatan > 0 ? ($labaRugi / $totalPendapatan) * 100 : 0;
        $expenseRatio = $totalPendapatan > 0 ? ($totalPengeluaran / $totalPendapatan) * 100 : 0;

        // 5. Breakdown of expenses by category & top 5 largest expenses
        $pengeluaranByKategori = (clone $pengeluaranQuery)
            ->selectRaw('kategori, COALESCE(SUM(jumlah), 0) as total, COUNT(*) as transaksi')
            ->groupBy('kategori')
            ->orderByDesc('total')
            ->get();

        $topPengeluarans = (clone $pengeluaranQuery)
            ->select(['id', 'nama_pengeluaran', 'kategori', 'jumlah', 'tanggal_pengeluaran', 'metode_pembayaran', 'status'])
            ->orderByDesc('jumlah')
            ->limit(5)
            ->get();

        // 6. Period comparison (MoM if month+year selected, or YoY if only year selected)
        $comparison = [
            'has_comparison'      => false,
            'label'               => '',
            'pendapatan_change'   => null,
            'pengeluaran_change'  => null,
            'laba_change'         => null,
            'prev_pendapatan'     => 0,
            'prev_pengeluaran'    => 0,
            'prev_laba_rugi'      => 0,
        ];

        $persentasePerubahan = 0;

        if ($bulan && $tahun) {
            $prevDate = Carbon::create($tahun, $bulan, 1)->subMonth();
            $prevTagihan = (float) Pembayaran::where('bulan_tagihan', $prevDate->month)
                ->where('tahun_tagihan', $prevDate->year)
                ->where('status', 'lunas')
                ->sum('jumlah');
            $prevLain = $hasPendapatanTable
                ? (float) Pendapatan::whereMonth('tanggal_pendapatan', $prevDate->month)
                    ->whereYear('tanggal_pendapatan', $prevDate->year)
                    ->where('status', 'terkonfirmasi')
                    ->sum('jumlah')
                : 0.0;
            $prevPendapatan = $prevTagihan + $prevLain;
            $prevPengeluaran = (float) Pengeluaran::whereMonth('tanggal_pengeluaran', $prevDate->month)
                ->whereYear('tanggal_pengeluaran', $prevDate->year)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'dibatalkan'))
                ->sum('jumlah');
            $prevLaba = $prevPendapatan - $prevPengeluaran;

            $comparison = [
                'has_comparison'     => true,
                'label'              => 'vs ' . $prevDate->translatedFormat('M Y'),
                'pendapatan_change'  => $prevPendapatan > 0 ? (($totalPendapatan - $prevPendapatan) / $prevPendapatan) * 100 : null,
                'pengeluaran_change' => $prevPengeluaran > 0 ? (($totalPengeluaran - $prevPengeluaran) / $prevPengeluaran) * 100 : null,
                'laba_change'        => $prevLaba != 0 ? (($labaRugi - $prevLaba) / abs($prevLaba)) * 100 : null,
                'prev_pendapatan'    => $prevPendapatan,
                'prev_pengeluaran'   => $prevPengeluaran,
                'prev_laba_rugi'     => $prevLaba,
            ];
            $persentasePerubahan = $comparison['laba_change'] ?? 0;
        } elseif ($tahun && !$bulan) {
            $prevYear = $tahun - 1;
            $prevTagihan = (float) Pembayaran::where('tahun_tagihan', $prevYear)->where('status', 'lunas')->sum('jumlah');
            $prevLain = $hasPendapatanTable
                ? (float) Pendapatan::whereYear('tanggal_pendapatan', $prevYear)->where('status', 'terkonfirmasi')->sum('jumlah')
                : 0.0;
            $prevPendapatan = $prevTagihan + $prevLain;
            $prevPengeluaran = (float) Pengeluaran::whereYear('tanggal_pengeluaran', $prevYear)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'dibatalkan'))
                ->sum('jumlah');
            $prevLaba = $prevPendapatan - $prevPengeluaran;

            if ($prevPendapatan > 0 || $prevPengeluaran > 0) {
                $comparison = [
                    'has_comparison'     => true,
                    'label'              => 'vs Tahun ' . $prevYear,
                    'pendapatan_change'  => $prevPendapatan > 0 ? (($totalPendapatan - $prevPendapatan) / $prevPendapatan) * 100 : null,
                    'pengeluaran_change' => $prevPengeluaran > 0 ? (($totalPengeluaran - $prevPengeluaran) / $prevPengeluaran) * 100 : null,
                    'laba_change'        => $prevLaba != 0 ? (($labaRugi - $prevLaba) / abs($prevLaba)) * 100 : null,
                    'prev_pendapatan'    => $prevPendapatan,
                    'prev_pengeluaran'   => $prevPengeluaran,
                    'prev_laba_rugi'     => $prevLaba,
                ];
                $persentasePerubahan = $comparison['laba_change'] ?? 0;
            }
        }

        $summary = [
            'total_pendapatan'       => $totalPendapatan,
            'total_tagihan_lunas'    => $totalTagihanLunas,
            'total_pendapatan_lain'  => $totalPendapatanLain,
            'total_pengeluaran'      => $totalPengeluaran,
            'count_pengeluaran'      => $countPengeluaran,
            'rata_pengeluaran'       => $rataPengeluaran,
            'laba_rugi'              => $labaRugi,
            'margin_percentage'      => $marginKeuntungan,
            'expense_ratio'          => $expenseRatio,
            'total_piutang'          => $totalPiutang,
            'total_tagihan_all'      => $totalTagihanGenerated,
            'count_lunas'            => $countLunas,
            'count_piutang'          => $countPiutang,
            'collection_rate'        => $collectionRate,
            'potensi_pendapatan'     => $totalPendapatan + $totalPiutang,
        ];

        // 7. Fast 12-month aggregation using 3 grouped SQL queries instead of 108 queries
        $monthlyBillingQuery = Pembayaran::query();
        $monthlyExpenseQuery = Pengeluaran::query()->where(function ($q) {
            $q->whereNull('status')->orWhere('status', '!=', 'dibatalkan');
        });
        if ($tahun) {
            $monthlyBillingQuery->where('tahun_tagihan', $tahun);
            $monthlyExpenseQuery->whereYear('tanggal_pengeluaran', $tahun);
        }

        $billingByMonth = $monthlyBillingQuery
            ->selectRaw("
                bulan_tagihan as bulan,
                COALESCE(SUM(CASE WHEN status = 'lunas' THEN jumlah ELSE 0 END), 0) as lunas,
                COALESCE(SUM(CASE WHEN status != 'lunas' THEN jumlah ELSE 0 END), 0) as piutang
            ")
            ->groupBy('bulan_tagihan')
            ->get()
            ->keyBy('bulan');

        $expenseByMonth = $monthlyExpenseQuery
            ->selectRaw('MONTH(tanggal_pengeluaran) as bulan, COALESCE(SUM(jumlah), 0) as total')
            ->groupByRaw('MONTH(tanggal_pengeluaran)')
            ->get()
            ->keyBy('bulan');

        $otherIncomeByMonth = collect();
        if ($hasPendapatanTable) {
            $monthlyOtherQuery = Pendapatan::query()->where('status', 'terkonfirmasi');
            if ($tahun) {
                $monthlyOtherQuery->whereYear('tanggal_pendapatan', $tahun);
            }
            $otherIncomeByMonth = $monthlyOtherQuery
                ->selectRaw('MONTH(tanggal_pendapatan) as bulan, COALESCE(SUM(jumlah), 0) as total')
                ->groupByRaw('MONTH(tanggal_pendapatan)')
                ->get()
                ->keyBy('bulan');
        }

        $chartData = [];
        $monthlyData = [];
        $globalMax = 1;

        for ($i = 1; $i <= 12; $i++) {
            $mTagihan = (float) ($billingByMonth->get($i)->lunas ?? 0);
            $mPiutang = (float) ($billingByMonth->get($i)->piutang ?? 0);
            $mLain = (float) ($otherIncomeByMonth->get($i)->total ?? 0);
            $mPendapatan = $mTagihan + $mLain;
            $mPengeluaran = (float) ($expenseByMonth->get($i)->total ?? 0);
            $mLabaRugi = $mPendapatan - $mPengeluaran;
            $mMargin = $mPendapatan > 0 ? ($mLabaRugi / $mPendapatan) * 100 : 0;
            $mExpenseRatio = $mPendapatan > 0 ? ($mPengeluaran / $mPendapatan) * 100 : 0;

            $globalMax = max($globalMax, $mPendapatan, $mPengeluaran, abs($mLabaRugi));

            $monthLabel = Carbon::create(null, $i, 1)->translatedFormat('M');

            $chartData[] = [
                'month'      => $monthLabel,
                'pendapatan' => $mPendapatan,
                'pengeluaran'=> $mPengeluaran,
                'laba_rugi'  => $mLabaRugi,
                'piutang'    => $mPiutang,
            ];

            $monthlyData[] = [
                'bulan'              => $i,
                'month_label'        => $monthLabel,
                'tahun'              => $tahun,
                'pendapatan_tagihan' => $mTagihan,
                'pendapatan_lain'    => $mLain,
                'pendapatan'         => $mPendapatan,
                'pengeluaran'        => $mPengeluaran,
                'piutang'            => $mPiutang,
                'laba_rugi'          => $mLabaRugi,
                'margin_percentage'  => $mMargin,
                'expense_ratio'      => $mExpenseRatio,
            ];
        }

        // Insights from active months (months with at least one transaction)
        $activeMonths = collect($monthlyData)->filter(fn ($m) => $m['pendapatan'] > 0 || $m['pengeluaran'] > 0);
        $bestMonth = $activeMonths->sortByDesc('laba_rugi')->first();
        $highestExpenseMonth = $activeMonths->sortByDesc('pengeluaran')->first();
        $insights = [
            'active_months_count'   => $activeMonths->count(),
            'avg_monthly_profit'    => $activeMonths->count() > 0 ? $activeMonths->avg('laba_rugi') : 0,
            'avg_monthly_revenue'   => $activeMonths->count() > 0 ? $activeMonths->avg('pendapatan') : 0,
            'best_month'            => $bestMonth,
            'highest_expense_month' => $highestExpenseMonth,
        ];

        return compact(
            'summary',
            'comparison',
            'insights',
            'pendapatanByKategori',
            'pengeluaranByKategori',
            'topPengeluarans',
            'chartData',
            'monthlyData',
            'bulan',
            'tahun',
            'persentasePerubahan',
            'globalMax'
        );
    }

    /**
     * Server-side SVG fallback for monthly cashflow bar chart (used when accessed via GET)
     */
    private function buildMonthlyCashflowSvg(array $chartData): string
    {
        $w = 680;
        $h = 210;
        $padL = 58;
        $padR = 12;
        $padT = 18;
        $padB = 28;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;

        $maxVal = 1.0;
        foreach ($chartData as $d) {
            $maxVal = max($maxVal, (float) ($d['pendapatan'] ?? 0), (float) ($d['pengeluaran'] ?? 0));
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">';
        $svg .= '<rect width="' . $w . '" height="' . $h . '" fill="#ffffff"/>';

        for ($g = 0; $g <= 4; $g++) {
            $y = $padT + ($plotH / 4) * $g;
            $val = $maxVal * (1 - $g / 4);
            $label = $val >= 1000000 ? round($val / 1000000, 1) . ' Jt' : ($val >= 1000 ? round($val / 1000) . ' Rb' : round($val));
            $svg .= '<line x1="' . $padL . '" y1="' . $y . '" x2="' . ($w - $padR) . '" y2="' . $y . '" stroke="#e5e7eb" stroke-width="1"/>';
            $svg .= '<text x="' . ($padL - 5) . '" y="' . ($y + 3) . '" text-anchor="end" font-family="Helvetica,Arial,sans-serif" font-size="8" fill="#6b7280">' . $label . '</text>';
        }

        $count = max(1, count($chartData));
        $groupW = $plotW / $count;
        $barW = max(6, ($groupW - 10) / 2);

        $linePts = [];
        foreach ($chartData as $idx => $d) {
            $gx = $padL + $idx * $groupW;
            $rev = (float) ($d['pendapatan'] ?? 0);
            $exp = (float) ($d['pengeluaran'] ?? 0);
            $prof = (float) ($d['laba_rugi'] ?? 0);

            $revH = ($rev / $maxVal) * $plotH;
            $expH = ($exp / $maxVal) * $plotH;
            $baseY = $padT + $plotH;

            $svg .= '<rect x="' . round($gx + 4, 1) . '" y="' . round($baseY - $revH, 1) . '" width="' . round($barW, 1) . '" height="' . round($revH, 1) . '" fill="#10b981" rx="2"/>';
            $svg .= '<rect x="' . round($gx + 5 + $barW, 1) . '" y="' . round($baseY - $expH, 1) . '" width="' . round($barW, 1) . '" height="' . round($expH, 1) . '" fill="#f43f5e" rx="2"/>';
            $svg .= '<text x="' . round($gx + $groupW / 2, 1) . '" y="' . ($h - 10) . '" text-anchor="middle" font-family="Helvetica,Arial,sans-serif" font-size="8" fill="#374151">' . htmlspecialchars((string) ($d['month'] ?? '')) . '</text>';

            $profClamped = max(0, $prof);
            $profY = $baseY - (($profClamped / $maxVal) * $plotH);
            $linePts[] = round($gx + $groupW / 2, 1) . ',' . round($profY, 1);
        }

        if (count($linePts) > 1) {
            $svg .= '<polyline fill="none" stroke="#2563eb" stroke-width="2" points="' . implode(' ', $linePts) . '"/>';
        }
        $svg .= '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Server-side SVG fallback for financial composition breakdown
     */
    private function buildCompositionSvg(float $netProfit, $pengeluaranByKategori): string
    {
        $items = [];
        if ($netProfit > 0) {
            $items[] = ['label' => 'Laba Bersih', 'val' => $netProfit, 'color' => '#10b981'];
        }
        $palette = ['#f43f5e', '#f59e0b', '#8b5cf6', '#ec4899', '#06b6d4', '#6366f1'];
        $kategoriMap = Pengeluaran::getKategoriOptions();
        $i = 0;
        foreach ($pengeluaranByKategori as $cat) {
            $val = (float) ($cat->total ?? 0);
            if ($val > 0) {
                $items[] = [
                    'label' => $kategoriMap[$cat->kategori] ?? ucfirst((string) $cat->kategori),
                    'val'   => $val,
                    'color' => $palette[$i % count($palette)],
                ];
                $i++;
            }
        }

        $w = 340;
        $h = 180;
        $total = array_sum(array_column($items, 'val'));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">';
        $svg .= '<rect width="' . $w . '" height="' . $h . '" fill="#ffffff"/>';

        if ($total <= 0) {
            $svg .= '<text x="170" y="95" text-anchor="middle" font-family="Helvetica,Arial,sans-serif" font-size="10" fill="#9ca3af">Belum ada data komposisi</text></svg>';
            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        }

        $cx = 85;
        $cy = 90;
        $r = 62;
        $angle = -M_PI / 2;
        foreach ($items as $item) {
            $slice = ($item['val'] / $total) * 2 * M_PI;
            $x1 = $cx + $r * cos($angle);
            $y1 = $cy + $r * sin($angle);
            $x2 = $cx + $r * cos($angle + $slice);
            $y2 = $cy + $r * sin($angle + $slice);
            $large = $slice > M_PI ? 1 : 0;
            if (count($items) === 1) {
                $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="' . $item['color'] . '"/>';
            } else {
                $svg .= '<path d="M ' . $cx . ' ' . $cy . ' L ' . round($x1, 2) . ' ' . round($y1, 2) . ' A ' . $r . ' ' . $r . ' 0 ' . $large . ' 1 ' . round($x2, 2) . ' ' . round($y2, 2) . ' Z" fill="' . $item['color'] . '"/>';
            }
            $angle += $slice;
        }
        $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="34" fill="#ffffff"/>';

        $ly = 28;
        foreach (array_slice($items, 0, 6) as $item) {
            $pct = round(($item['val'] / $total) * 100, 1);
            $svg .= '<rect x="168" y="' . ($ly - 7) . '" width="8" height="8" rx="2" fill="' . $item['color'] . '"/>';
            $svg .= '<text x="181" y="' . $ly . '" font-family="Helvetica,Arial,sans-serif" font-size="8.5" fill="#374151">' . htmlspecialchars(mb_strimwidth($item['label'], 0, 18, '..')) . ' (' . $pct . '%)</text>';
            $ly += 20;
        }
        $svg .= '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}

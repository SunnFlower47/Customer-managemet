@extends('layouts.app')

@section('title', 'Laporan Laba Rugi - WiFi Billing Management')

@push('styles')
<style>
    @media print {
        #sidebar, header, .no-print {
            display: none !important;
        }
        main {
            margin: 0 !important;
            padding: 0 !important;
        }
        .app-card {
            box-shadow: none !important;
            border: 1px solid #e5e7eb !important;
            break-inside: avoid;
        }
    }
</style>
@endpush

@section('content')
@php
    $summary = $summary ?? [];
    $comparison = $comparison ?? ['has_comparison' => false];
    $insights = $insights ?? [];
    $pendapatanByKategori = $pendapatanByKategori ?? collect();
    $pengeluaranByKategori = $pengeluaranByKategori ?? collect();
    $topPengeluarans = $topPengeluarans ?? collect();
    $chartData = $chartData ?? [];
    $monthlyData = $monthlyData ?? [];

    $totalPendapatan = (float) ($summary['total_pendapatan'] ?? 0);
    $totalTagihanLunas = (float) ($summary['total_tagihan_lunas'] ?? 0);
    $totalPendapatanLain = (float) ($summary['total_pendapatan_lain'] ?? 0);
    $totalPengeluaran = (float) ($summary['total_pengeluaran'] ?? 0);
    $labaRugi = (float) ($summary['laba_rugi'] ?? 0);
    $marginPct = (float) ($summary['margin_percentage'] ?? 0);
    $expenseRatio = (float) ($summary['expense_ratio'] ?? 0);
    $totalPiutang = (float) ($summary['total_piutang'] ?? 0);
    $collectionRate = (float) ($summary['collection_rate'] ?? 0);
    $potensiPendapatan = (float) ($summary['potensi_pendapatan'] ?? $totalPendapatan);

    $periodeLabel = 'Semua Periode';
    if ($bulan && $tahun) {
        $periodeLabel = \Carbon\Carbon::create($tahun, $bulan, 1)->translatedFormat('F Y');
    } elseif ($tahun) {
        $periodeLabel = 'Tahun ' . $tahun;
    } elseif ($bulan) {
        $periodeLabel = 'Bulan ' . \Carbon\Carbon::create(null, $bulan, 1)->translatedFormat('F') . ' (Semua Tahun)';
    }

    $marginStatus = match (true) {
        $totalPendapatan <= 0 => ['label' => 'Belum Ada Pendapatan', 'class' => 'bg-gray-100 text-gray-700'],
        $marginPct >= 30      => ['label' => 'Sangat Sehat', 'class' => 'bg-emerald-100 text-emerald-700'],
        $marginPct >= 15      => ['label' => 'Sehat', 'class' => 'bg-green-100 text-green-700'],
        $marginPct > 0        => ['label' => 'Margin Tipis', 'class' => 'bg-amber-100 text-amber-700'],
        default               => ['label' => 'Defisit / Rugi', 'class' => 'bg-red-100 text-red-700'],
    };

    $kategoriLabelMap = \App\Models\Pengeluaran::getKategoriOptions();
@endphp

<div class="space-y-6 lg:space-y-8">
    <!-- Page Header -->
    <div class="page-header">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-16 sm:h-16 bg-gradient-to-br from-emerald-500 to-teal-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-chart-line"></i>
            </div>
            <div>
                <h1 class="page-header__title text-slate-900">Laporan Laba Rugi & Analisa Keuangan</h1>
                <p class="mt-1 text-xs sm:text-sm text-gray-600">
                    Periode: <span class="font-semibold text-emerald-700">{{ $periodeLabel }}</span>
                </p>
            </div>
        </div>
        <div class="page-header__actions no-print flex flex-wrap items-center gap-2">
            @can('view-pendapatan')
            <a href="{{ route('pendapatans.index') }}"
               class="inline-flex items-center justify-center px-3.5 py-2 text-xs sm:text-sm font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition">
                <i class="fas fa-hand-holding-usd mr-1.5"></i>Pendapatan Lain
            </a>
            @endcan
            @can('view-pengeluaran')
            <a href="{{ route('pengeluarans.index') }}"
               class="inline-flex items-center justify-center px-3.5 py-2 text-xs sm:text-sm font-semibold bg-rose-50 text-rose-700 border border-rose-200 rounded-xl hover:bg-rose-100 transition">
                <i class="fas fa-receipt mr-1.5"></i>Pengeluaran
            </a>
            @endcan
            <button type="button" onclick="exportLabaRugiPdf()"
               class="inline-flex items-center justify-center px-4 py-2 text-xs sm:text-sm font-semibold bg-gradient-to-r from-red-600 to-rose-600 text-white rounded-xl hover:shadow-lg transition">
                <i class="fas fa-file-pdf mr-2"></i>Export PDF
            </button>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="app-card space-y-4 no-print">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <h3 class="text-base font-semibold text-gray-900 flex items-center">
                <i class="fas fa-filter mr-2 text-emerald-500"></i>Filter Periode Analisa
            </h3>
            <p class="text-xs text-gray-500">Pilih bulan & tahun untuk perbandingan periode sebelumnya otomatis</p>
        </div>
        <form method="GET" action="{{ route('laporan.laba-rugi') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label for="tahun" class="block text-xs font-semibold text-gray-700 mb-1.5">
                    <i class="fas fa-calendar mr-1.5 text-emerald-500"></i>Tahun
                </label>
                <select name="tahun" id="tahun" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm font-medium bg-gray-50 focus:bg-white">
                    <option value="">Semua Tahun</option>
                    @for($i = date('Y'); $i >= 2020; $i--)
                        <option value="{{ $i }}" {{ (string)$tahun === (string)$i ? 'selected' : '' }}>{{ $i }}</option>
                    @endfor
                </select>
            </div>

            <div>
                <label for="bulan" class="block text-xs font-semibold text-gray-700 mb-1.5">
                    <i class="fas fa-calendar-alt mr-1.5 text-emerald-500"></i>Bulan
                </label>
                <select name="bulan" id="bulan" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm font-medium bg-gray-50 focus:bg-white">
                    <option value="">Semua Bulan</option>
                    @for($i = 1; $i <= 12; $i++)
                        <option value="{{ $i }}" {{ (string)$bulan === (string)$i ? 'selected' : '' }}>
                            {{ \Carbon\Carbon::create(null, $i, 1)->translatedFormat('F') }}
                        </option>
                    @endfor
                </select>
            </div>

            <div class="flex items-end">
                <button type="submit" class="w-full bg-gradient-to-r from-emerald-600 to-emerald-700 text-white px-5 py-2.5 rounded-xl hover:shadow-lg transition text-sm font-semibold">
                    <i class="fas fa-filter mr-2"></i>Terapkan Filter
                </button>
            </div>

            <div class="flex items-end">
                <a href="{{ route('laporan.laba-rugi') }}" class="w-full text-center border border-gray-200 text-gray-700 px-5 py-2.5 rounded-xl hover:bg-gray-50 transition text-sm font-semibold">
                    <i class="fas fa-redo mr-2"></i>Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Primary KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Pendapatan -->
        <div class="stat-card app-card">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="stat-card__icon bg-emerald-100 text-emerald-600 flex-shrink-0">
                        <i class="fas fa-arrow-up"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total Pendapatan</p>
                        <p class="stat-card__value text-emerald-600 mt-0.5">Rp {{ number_format($totalPendapatan, 0, ',', '.') }}</p>
                    </div>
                </div>
            </div>
            <div class="mt-3 pt-2.5 border-t border-gray-100 flex flex-wrap items-center justify-between gap-1 text-[11px]">
                <span class="text-gray-500">
                    Tagihan: <strong class="text-gray-700">Rp {{ number_format($totalTagihanLunas, 0, ',', '.') }}</strong>
                    @if($totalPendapatanLain > 0)
                        • Lain: <strong class="text-gray-700">Rp {{ number_format($totalPendapatanLain, 0, ',', '.') }}</strong>
                    @endif
                </span>
                @if(!empty($comparison['has_comparison']) && !is_null($comparison['pendapatan_change']))
                    @php $chg = $comparison['pendapatan_change']; @endphp
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full font-semibold {{ $chg >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">
                        {{ $chg >= 0 ? '+' : '' }}{{ number_format($chg, 1) }}% {{ $comparison['label'] }}
                    </span>
                @endif
            </div>
        </div>

        <!-- Total Pengeluaran -->
        <div class="stat-card app-card">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="stat-card__icon bg-rose-100 text-rose-600 flex-shrink-0">
                        <i class="fas fa-arrow-down"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total Pengeluaran</p>
                        <p class="stat-card__value text-rose-600 mt-0.5">Rp {{ number_format($totalPengeluaran, 0, ',', '.') }}</p>
                    </div>
                </div>
            </div>
            <div class="mt-3 pt-2.5 border-t border-gray-100 flex flex-wrap items-center justify-between gap-1 text-[11px]">
                <span class="text-gray-500">
                    Rasio Beban (BOPO): <strong class="text-gray-800">{{ number_format($expenseRatio, 1) }}%</strong>
                </span>
                @if(!empty($comparison['has_comparison']) && !is_null($comparison['pengeluaran_change']))
                    @php $chg = $comparison['pengeluaran_change']; @endphp
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full font-semibold {{ $chg <= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                        {{ $chg >= 0 ? '+' : '' }}{{ number_format($chg, 1) }}% {{ $comparison['label'] }}
                    </span>
                @endif
            </div>
        </div>

        <!-- Laba / Rugi Bersih -->
        <div class="stat-card app-card">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="stat-card__icon {{ $labaRugi >= 0 ? 'bg-blue-100 text-blue-600' : 'bg-red-100 text-red-600' }} flex-shrink-0">
                        <i class="fas fa-wallet"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Laba / Rugi Bersih</p>
                        <p class="stat-card__value {{ $labaRugi >= 0 ? 'text-blue-700' : 'text-red-600' }} mt-0.5">
                            {{ $labaRugi < 0 ? '-' : '' }}Rp {{ number_format(abs($labaRugi), 0, ',', '.') }}
                        </p>
                    </div>
                </div>
            </div>
            <div class="mt-3 pt-2.5 border-t border-gray-100 flex flex-wrap items-center justify-between gap-1 text-[11px]">
                <span class="inline-flex items-center px-2 py-0.5 rounded-full font-bold {{ $labaRugi >= 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' }}">
                    {{ $labaRugi > 0 ? 'SURPLUS / PROFIT' : ($labaRugi < 0 ? 'DEFISIT / RUGI' : 'IMPAS') }}
                </span>
                @if(!empty($comparison['has_comparison']) && !is_null($comparison['laba_change']))
                    @php $chg = $comparison['laba_change']; @endphp
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full font-semibold {{ $chg >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">
                        {{ $chg >= 0 ? '+' : '' }}{{ number_format($chg, 1) }}% {{ $comparison['label'] }}
                    </span>
                @endif
            </div>
        </div>

        <!-- Net Profit Margin -->
        <div class="stat-card app-card">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="stat-card__icon bg-indigo-100 text-indigo-600 flex-shrink-0">
                        <i class="fas fa-percentage"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Net Profit Margin</p>
                        <p class="stat-card__value {{ $marginPct >= 0 ? 'text-indigo-700' : 'text-red-600' }} mt-0.5">{{ number_format($marginPct, 2) }}%</p>
                    </div>
                </div>
            </div>
            <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[11px]">
                <span class="text-gray-500">Kesehatan Margin</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full font-semibold {{ $marginStatus['class'] }}">
                    {{ $marginStatus['label'] }}
                </span>
            </div>
        </div>
    </div>

    <!-- Billing Health & Piutang Analysis -->
    <div class="app-card space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <p class="text-xs uppercase tracking-wide text-blue-600 font-semibold">Kesehatan Penagihan & Piutang</p>
                <h2 class="text-base font-semibold text-gray-900">Efektivitas Penagihan Tagihan WiFi ({{ $periodeLabel }})</h2>
            </div>
            <div class="text-sm font-bold {{ $collectionRate >= 85 ? 'text-emerald-600' : ($collectionRate >= 60 ? 'text-amber-600' : 'text-rose-600') }}">
                Tingkat Tertagih: {{ number_format($collectionRate, 1) }}%
            </div>
        </div>

        <!-- Progress bar -->
        <div class="w-full bg-gray-100 rounded-full h-3 overflow-hidden">
            <div class="h-3 rounded-full transition-all duration-500 {{ $collectionRate >= 85 ? 'bg-emerald-500' : ($collectionRate >= 60 ? 'bg-amber-500' : 'bg-rose-500') }}"
                 style="width: {{ min(100, max(0, $collectionRate)) }}%"></div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-1">
            <div class="bg-emerald-50/70 border border-emerald-100 rounded-xl p-3.5">
                <p class="text-xs font-semibold text-emerald-700">Tagihan Terbayar (Lunas)</p>
                <p class="text-lg font-bold text-emerald-800 mt-1">Rp {{ number_format($totalTagihanLunas, 0, ',', '.') }}</p>
                <p class="text-[11px] text-emerald-600 mt-0.5">{{ number_format($summary['count_lunas'] ?? 0, 0, ',', '.') }} tagihan lunas</p>
            </div>
            <div class="bg-amber-50/70 border border-amber-100 rounded-xl p-3.5">
                <p class="text-xs font-semibold text-amber-700">Piutang / Belum Bayar</p>
                <p class="text-lg font-bold text-amber-800 mt-1">Rp {{ number_format($totalPiutang, 0, ',', '.') }}</p>
                <p class="text-[11px] text-amber-600 mt-0.5">{{ number_format($summary['count_piutang'] ?? 0, 0, ',', '.') }} tagihan belum tertagih</p>
            </div>
            <div class="bg-blue-50/70 border border-blue-100 rounded-xl p-3.5">
                <p class="text-xs font-semibold text-blue-700">Potensi Pendapatan Maksimal</p>
                <p class="text-lg font-bold text-blue-800 mt-1">Rp {{ number_format($potensiPendapatan, 0, ',', '.') }}</p>
                <p class="text-[11px] text-blue-600 mt-0.5">Jika seluruh piutang tertagih</p>
            </div>
        </div>
    </div>

    <!-- Interactive Charts (Chart.js) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Main Trend Chart (2 cols) -->
        <div class="app-card lg:col-span-2 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <p class="text-xs uppercase tracking-wide text-emerald-600 font-semibold">Grafik Arus Kas Bulanan</p>
                    <h2 class="text-base font-semibold text-gray-900">Pendapatan, Pengeluaran & Laba Bersih {{ $tahun ? 'Tahun ' . $tahun : '(Semua Tahun)' }}</h2>
                </div>
            </div>
            <div class="relative h-72 sm:h-80">
                <canvas id="profitLossComboChart"></canvas>
            </div>
        </div>

        <!-- Composition Doughnut + Insights (1 col) -->
        <div class="app-card space-y-4 flex flex-col justify-between">
            <div>
                <p class="text-xs uppercase tracking-wide text-indigo-600 font-semibold">Struktur Keuangan</p>
                <h2 class="text-base font-semibold text-gray-900">Alokasi Pendapatan</h2>
                <p class="text-xs text-gray-500">Proporsi Laba Bersih vs Kategori Pengeluaran</p>
            </div>
            <div class="relative h-56 flex items-center justify-center">
                <canvas id="financialCompositionChart"></canvas>
            </div>
            <div class="grid grid-cols-2 gap-2 pt-2 border-t border-gray-100 text-xs">
                <div class="bg-gray-50 rounded-xl p-2.5">
                    <p class="text-[10px] text-gray-500 font-semibold uppercase">Rata-rata Omzet/Bln</p>
                    <p class="font-bold text-gray-900 mt-0.5">Rp {{ number_format($insights['avg_monthly_revenue'] ?? 0, 0, ',', '.') }}</p>
                </div>
                <div class="bg-gray-50 rounded-xl p-2.5">
                    <p class="text-[10px] text-gray-500 font-semibold uppercase">Rata-rata Laba/Bln</p>
                    <p class="font-bold {{ ($insights['avg_monthly_profit'] ?? 0) >= 0 ? 'text-emerald-600' : 'text-red-600' }} mt-0.5">
                        Rp {{ number_format($insights['avg_monthly_profit'] ?? 0, 0, ',', '.') }}
                    </p>
                </div>
                @if(!empty($insights['best_month']))
                <div class="bg-emerald-50 rounded-xl p-2.5">
                    <p class="text-[10px] text-emerald-700 font-semibold uppercase">Laba Tertinggi</p>
                    <p class="font-bold text-emerald-800 mt-0.5">{{ $insights['best_month']['month_label'] }}: Rp {{ number_format($insights['best_month']['laba_rugi'], 0, ',', '.') }}</p>
                </div>
                @endif
                @if(!empty($insights['highest_expense_month']))
                <div class="bg-rose-50 rounded-xl p-2.5">
                    <p class="text-[10px] text-rose-700 font-semibold uppercase">Biaya Tertinggi</p>
                    <p class="font-bold text-rose-800 mt-0.5">{{ $insights['highest_expense_month']['month_label'] }}: Rp {{ number_format($insights['highest_expense_month']['pengeluaran'], 0, ',', '.') }}</p>
                </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Revenue & Expense Breakdown -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Breakdown Sumber Pendapatan -->
        <div class="app-card space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs uppercase tracking-wide text-emerald-600 font-semibold">Komposisi Pemasukan</p>
                    <h2 class="text-base font-semibold text-gray-900">Rincian Sumber Pendapatan</h2>
                </div>
                <span class="text-xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full">
                    Rp {{ number_format($totalPendapatan, 0, ',', '.') }}
                </span>
            </div>

            <div class="space-y-3">
                @php
                    $tagihanShare = $totalPendapatan > 0 ? ($totalTagihanLunas / $totalPendapatan) * 100 : 0;
                @endphp
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold text-gray-800">
                            <i class="fas fa-wifi text-emerald-500 mr-1.5"></i>Tagihan Langganan WiFi ({{ number_format($summary['count_lunas'] ?? 0) }} trx)
                        </span>
                        <span class="font-bold text-gray-900">Rp {{ number_format($totalTagihanLunas, 0, ',', '.') }} ({{ number_format($tagihanShare, 1) }}%)</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2">
                        <div class="bg-emerald-500 h-2 rounded-full" style="width: {{ min(100, $tagihanShare) }}%"></div>
                    </div>
                </div>

                @forelse($pendapatanByKategori as $item)
                    @php
                        $share = $totalPendapatan > 0 ? ((float)$item->total / $totalPendapatan) * 100 : 0;
                    @endphp
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-gray-700">
                                <i class="fas fa-plus-circle text-teal-500 mr-1.5"></i>{{ $item->kategori }} ({{ $item->transaksi }} trx)
                            </span>
                            <span class="font-bold text-gray-900">Rp {{ number_format((float)$item->total, 0, ',', '.') }} ({{ number_format($share, 1) }}%)</span>
                        </div>
                        <div class="w-full bg-gray-100 rounded-full h-2">
                            <div class="bg-teal-500 h-2 rounded-full" style="width: {{ min(100, $share) }}%"></div>
                        </div>
                    </div>
                @empty
                    @if($totalPendapatanLain == 0)
                        <p class="text-xs text-gray-400 italic pt-2">Belum ada pendapatan non-tagihan terkonfirmasi pada periode ini.</p>
                    @endif
                @endforelse
            </div>
        </div>

        <!-- Breakdown Pengeluaran per Kategori & Top 5 -->
        <div class="app-card space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs uppercase tracking-wide text-rose-600 font-semibold">Komposisi Beban</p>
                    <h2 class="text-base font-semibold text-gray-900">Pengeluaran per Kategori</h2>
                </div>
                <span class="text-xs font-bold text-rose-700 bg-rose-50 px-2.5 py-1 rounded-full">
                    {{ number_format($summary['count_pengeluaran'] ?? 0) }} transaksi
                </span>
            </div>

            <div class="space-y-3">
                @forelse($pengeluaranByKategori as $kat)
                    @php
                        $katName = $kategoriLabelMap[$kat->kategori] ?? ucfirst($kat->kategori);
                        $katShare = $totalPengeluaran > 0 ? ((float)$kat->total / $totalPengeluaran) * 100 : 0;
                    @endphp
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-gray-700">{{ $katName }} ({{ $kat->transaksi }} trx)</span>
                            <span class="font-bold text-gray-900">Rp {{ number_format((float)$kat->total, 0, ',', '.') }} ({{ number_format($katShare, 1) }}%)</span>
                        </div>
                        <div class="w-full bg-gray-100 rounded-full h-2">
                            <div class="bg-rose-500 h-2 rounded-full" style="width: {{ min(100, $katShare) }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-gray-400 italic">Tidak ada data pengeluaran pada periode ini.</p>
                @endforelse
            </div>

            @if($topPengeluarans->count() > 0)
            <div class="pt-4 border-t border-gray-100">
                <h3 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2.5">Top 5 Pengeluaran Terbesar</h3>
                <div class="divide-y divide-gray-100">
                    @foreach($topPengeluarans as $exp)
                        <div class="py-2 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <p class="font-semibold text-gray-800 truncate">{{ $exp->nama_pengeluaran }}</p>
                                <p class="text-[11px] text-gray-500">
                                    {{ $kategoriLabelMap[$exp->kategori] ?? ucfirst($exp->kategori) }} • {{ $exp->tanggal_pengeluaran ? \Carbon\Carbon::parse($exp->tanggal_pengeluaran)->format('d/m/Y') : '-' }}
                                </p>
                            </div>
                            <span class="font-bold text-rose-600 whitespace-nowrap">Rp {{ number_format((float)$exp->jumlah, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>

    <!-- Monthly Breakdown Table -->
    <div class="app-card app-card--soft space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <p class="text-xs uppercase tracking-wide text-emerald-500 font-semibold">Rincian Bulanan</p>
                <h2 class="text-base font-semibold text-gray-900">Rekap Laba Rugi per Bulan {{ $tahun ? '(' . $tahun . ')' : '(Semua Tahun)' }}</h2>
            </div>
        </div>

        <div class="hidden lg:block overflow-x-auto">
            <table class="data-table min-w-full divide-y divide-gray-200">
                <thead class="bg-gradient-to-r from-emerald-500 to-emerald-600">
                    <tr>
                        <th class="px-4 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">Bulan</th>
                        <th class="px-4 py-3 text-right text-[11px] font-bold text-white uppercase tracking-wider">Tagihan Lunas</th>
                        <th class="px-4 py-3 text-right text-[11px] font-bold text-white uppercase tracking-wider">Pendapatan Lain</th>
                        <th class="px-4 py-3 text-right text-[11px] font-bold text-white uppercase tracking-wider">Total Pendapatan</th>
                        <th class="px-4 py-3 text-right text-[11px] font-bold text-white uppercase tracking-wider">Pengeluaran</th>
                        <th class="px-4 py-3 text-right text-[11px] font-bold text-white uppercase tracking-wider">Piutang</th>
                        <th class="px-4 py-3 text-right text-[11px] font-bold text-white uppercase tracking-wider">Laba / Rugi</th>
                        <th class="px-4 py-3 text-right text-[11px] font-bold text-white uppercase tracking-wider">Margin</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @php
                        $sumTagihan = 0; $sumLain = 0; $sumPendapatan = 0; $sumPengeluaran = 0; $sumPiutang = 0; $sumLaba = 0;
                    @endphp
                    @forelse($monthlyData as $data)
                        @php
                            $sumTagihan += $data['pendapatan_tagihan'];
                            $sumLain += $data['pendapatan_lain'];
                            $sumPendapatan += $data['pendapatan'];
                            $sumPengeluaran += $data['pengeluaran'];
                            $sumPiutang += $data['piutang'];
                            $sumLaba += $data['laba_rugi'];
                        @endphp
                        <tr class="hover:bg-emerald-50/60 transition {{ $bulan == $data['bulan'] ? 'bg-emerald-50/70' : '' }}">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="text-xs font-semibold text-gray-900">
                                    {{ \Carbon\Carbon::create(null, $data['bulan'], 1)->translatedFormat('F') }} {{ $data['tahun'] ?? '' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-xs text-gray-700 font-medium">
                                Rp {{ number_format($data['pendapatan_tagihan'], 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-xs text-teal-700 font-medium">
                                Rp {{ number_format($data['pendapatan_lain'], 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-sm font-semibold text-emerald-600">
                                Rp {{ number_format($data['pendapatan'], 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-sm font-semibold text-rose-600">
                                Rp {{ number_format($data['pengeluaran'], 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-xs font-semibold text-amber-600">
                                Rp {{ number_format($data['piutang'], 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-sm font-bold {{ $data['laba_rugi'] >= 0 ? 'text-blue-700' : 'text-red-600' }}">
                                {{ $data['laba_rugi'] < 0 ? '-' : '' }}Rp {{ number_format(abs($data['laba_rugi']), 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-xs font-bold {{ $data['margin_percentage'] >= 0 ? 'text-emerald-600' : 'text-red-600' }}">
                                {{ number_format($data['margin_percentage'], 1) }}%
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-16 text-center text-gray-500">Tidak ada data bulanan</td>
                        </tr>
                    @endforelse
                </tbody>
                @if(count($monthlyData) > 0)
                @php $sumMargin = $sumPendapatan > 0 ? ($sumLaba / $sumPendapatan) * 100 : 0; @endphp
                <tfoot class="bg-gray-50 border-t-2 border-gray-200 font-bold text-xs">
                    <tr>
                        <td class="px-4 py-3 text-gray-900 uppercase">Total {{ $tahun ? $tahun : 'Semua Tahun' }}</td>
                        <td class="px-4 py-3 text-right text-gray-800">Rp {{ number_format($sumTagihan, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right text-teal-700">Rp {{ number_format($sumLain, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right text-emerald-700">Rp {{ number_format($sumPendapatan, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right text-rose-700">Rp {{ number_format($sumPengeluaran, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right text-amber-700">Rp {{ number_format($sumPiutang, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right {{ $sumLaba >= 0 ? 'text-blue-700' : 'text-red-700' }}">
                            {{ $sumLaba < 0 ? '-' : '' }}Rp {{ number_format(abs($sumLaba), 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-right {{ $sumMargin >= 0 ? 'text-emerald-700' : 'text-red-700' }}">
                            {{ number_format($sumMargin, 1) }}%
                        </td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>

        <!-- Mobile Cards -->
        <div class="lg:hidden space-y-2.5">
            @forelse($monthlyData as $data)
            <div class="mobile-card border border-gray-200 rounded-2xl px-4 py-3">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-sm font-semibold text-gray-900">
                        {{ \Carbon\Carbon::create(null, $data['bulan'], 1)->translatedFormat('F') }} {{ $data['tahun'] ?? '' }}
                    </p>
                    <span class="text-xs font-bold {{ $data['laba_rugi'] >= 0 ? 'text-blue-700' : 'text-red-600' }}">
                        {{ $data['laba_rugi'] < 0 ? '-' : '' }}Rp {{ number_format(abs($data['laba_rugi']), 0, ',', '.') }}
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-2 text-xs">
                    <div>
                        <span class="text-gray-500">Pendapatan:</span>
                        <p class="text-emerald-600 font-semibold">Rp {{ number_format($data['pendapatan'], 0, ',', '.') }}</p>
                    </div>
                    <div>
                        <span class="text-gray-500">Pengeluaran:</span>
                        <p class="text-rose-600 font-semibold">Rp {{ number_format($data['pengeluaran'], 0, ',', '.') }}</p>
                    </div>
                    <div>
                        <span class="text-gray-500">Piutang:</span>
                        <p class="text-amber-600 font-semibold">Rp {{ number_format($data['piutang'], 0, ',', '.') }}</p>
                    </div>
                    <div>
                        <span class="text-gray-500">Margin:</span>
                        <p class="font-semibold {{ $data['margin_percentage'] >= 0 ? 'text-emerald-600' : 'text-red-600' }}">
                            {{ number_format($data['margin_percentage'], 1) }}%
                        </p>
                    </div>
                </div>
            </div>
            @empty
            <div class="app-card text-center py-12 text-gray-500">Belum ada data ditemukan.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const whiteCanvasBgPlugin = {
    id: 'whiteCanvasBg',
    beforeDraw: (chart) => {
        const { ctx, width, height } = chart;
        ctx.save();
        ctx.globalCompositeOperation = 'destination-over';
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, width, height);
        ctx.restore();
    }
};

window.exportLabaRugiPdf = async function() {
    Swal.fire({
        title: 'Menyiapkan PDF...',
        text: 'Sedang menyusun grafik dan analisa laporan keuangan.',
        allowOutsideClick: false,
        showConfirmButton: false,
        didOpen: () => Swal.showLoading()
    });

    try {
        const comboCanvas = document.getElementById('profitLossComboChart');
        const compCanvas = document.getElementById('financialCompositionChart');

        const formData = new FormData();
        formData.append('_token', '{{ csrf_token() }}');
        @if($tahun)
        formData.append('tahun', '{{ $tahun }}');
        @endif
        @if($bulan)
        formData.append('bulan', '{{ $bulan }}');
        @endif
        if (comboCanvas) {
            formData.append('combo_chart_img', comboCanvas.toDataURL('image/png', 1.0));
        }
        if (compCanvas) {
            formData.append('comp_chart_img', compCanvas.toDataURL('image/png', 1.0));
        }

        const response = await fetch('{{ route('laporan.laba-rugi.export') }}', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        });

        if (!response.ok) {
            throw new Error('Server mengembalikan status ' + response.status);
        }

        const blob = await response.blob();
        const disposition = response.headers.get('content-disposition') || '';
        let filename = 'laporan-laba-rugi.pdf';
        const match = disposition.match(/filename="?([^";\n]+)"?/i);
        if (match && match[1]) {
            filename = match[1].trim();
        }

        const blobUrl = window.URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.style.display = 'none';
        link.href = blobUrl;
        link.download = filename;
        document.body.appendChild(link);
        link.click();

        setTimeout(() => {
            document.body.removeChild(link);
            window.URL.revokeObjectURL(blobUrl);
        }, 1000);

        Swal.fire({
            icon: 'success',
            title: 'PDF Siap',
            text: 'File ' + filename + ' berhasil diunduh.',
            timer: 2000,
            showConfirmButton: false,
            timerProgressBar: true
        });
    } catch (error) {
        console.error('Export Laba Rugi PDF error:', error);
        Swal.fire({
            icon: 'error',
            title: 'Gagal Export PDF',
            text: 'Terjadi kesalahan saat membuat PDF (' + error.message + ').',
            confirmButtonColor: '#EF4444'
        });
    }
};

document.addEventListener('DOMContentLoaded', function() {
    if (typeof Chart === 'undefined') {
        return;
    }

    const chartData = @json($chartData);
    const expenseCategories = @json($pengeluaranByKategori->map(fn($k) => [
        'label' => $kategoriLabelMap[$k->kategori] ?? ucfirst($k->kategori),
        'total' => (float) $k->total
    ])->values());
    const netProfit = {{ max(0, $labaRugi) }};

    const formatRupiah = (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(val));

    // 1. Combo Chart: Pendapatan, Pengeluaran & Laba Rugi
    const comboCanvas = document.getElementById('profitLossComboChart');
    if (comboCanvas && chartData.length > 0) {
        new Chart(comboCanvas.getContext('2d'), {
            type: 'bar',
            plugins: [whiteCanvasBgPlugin],
            data: {
                labels: chartData.map(d => d.month),
                datasets: [
                    {
                        label: 'Pendapatan',
                        data: chartData.map(d => d.pendapatan),
                        backgroundColor: 'rgba(16, 185, 129, 0.75)',
                        borderColor: '#059669',
                        borderWidth: 1,
                        borderRadius: 6,
                        order: 2
                    },
                    {
                        label: 'Pengeluaran',
                        data: chartData.map(d => d.pengeluaran),
                        backgroundColor: 'rgba(244, 63, 94, 0.75)',
                        borderColor: '#e11d48',
                        borderWidth: 1,
                        borderRadius: 6,
                        order: 3
                    },
                    {
                        label: 'Laba / Rugi Bersih',
                        data: chartData.map(d => d.laba_rugi),
                        type: 'line',
                        borderColor: '#2563eb',
                        backgroundColor: 'rgba(37, 99, 235, 0.15)',
                        borderWidth: 2.5,
                        pointRadius: 3.5,
                        pointBackgroundColor: '#2563eb',
                        tension: 0.3,
                        fill: false,
                        order: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => ctx.dataset.label + ': ' + formatRupiah(ctx.parsed.y)
                        }
                    }
                },
                scales: {
                    y: {
                        ticks: {
                            font: { size: 10 },
                            callback: (val) => {
                                if (Math.abs(val) >= 1000000) return 'Rp ' + (val / 1000000).toFixed(1) + ' Jt';
                                if (Math.abs(val) >= 1000) return 'Rp ' + (val / 1000).toFixed(0) + ' Rb';
                                return 'Rp ' + val;
                            }
                        }
                    },
                    x: { ticks: { font: { size: 11 } } }
                }
            }
        });
    }

    // 2. Doughnut Chart: Alokasi Pendapatan (Laba Bersih + Kategori Pengeluaran)
    const compCanvas = document.getElementById('financialCompositionChart');
    if (compCanvas) {
        const labels = [];
        const values = [];
        const colors = [];
        const palette = ['#f43f5e', '#f59e0b', '#8b5cf6', '#ec4899', '#06b6d4', '#6366f1', '#84cc16', '#f97316'];

        if (netProfit > 0) {
            labels.push('Laba Bersih');
            values.push(netProfit);
            colors.push('#10b981');
        }

        expenseCategories.forEach((cat, idx) => {
            if (cat.total > 0) {
                labels.push(cat.label);
                values.push(cat.total);
                colors.push(palette[idx % palette.length]);
            }
        });

        if (values.length === 0) {
            labels.push('Belum Ada Data');
            values.push(1);
            colors.push('#e5e7eb');
        }

        new Chart(compCanvas.getContext('2d'), {
            type: 'doughnut',
            plugins: [whiteCanvasBgPlugin],
            data: {
                labels,
                datasets: [{
                    data: values,
                    backgroundColor: colors,
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                if (ctx.label === 'Belum Ada Data') return ' Belum ada transaksi';
                                return ' ' + ctx.label + ': ' + formatRupiah(ctx.parsed);
                            }
                        }
                    }
                }
            }
        });
    }
});
</script>
@endpush

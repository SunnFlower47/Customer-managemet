<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Laba Rugi - {{ $companyProfile->display_name ?? 'andri.net' }} WiFi Billing</title>
    <style>
        body {
            font-family: Helvetica, Arial, sans-serif;
            margin: 14px;
            font-size: 9px;
            color: #1f2937;
            line-height: 1.35;
        }
        .header {
            border-bottom: 2px solid #059669;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .header-table {
            width: 100%;
            border-spacing: 0;
        }
        .header h1 {
            margin: 0;
            font-size: 16px;
            color: #065f46;
        }
        .header p {
            margin: 2px 0 0 0;
            font-size: 9px;
            color: #4b5563;
        }
        .period-badge {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            padding: 6px 10px;
            border-radius: 6px;
            text-align: right;
            font-size: 9px;
        }
        .kpi-grid {
            width: 100%;
            border-spacing: 6px 0;
            margin: 0 -6px 10px -6px;
        }
        .kpi-card {
            width: 25%;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 8px 10px;
            vertical-align: top;
        }
        .kpi-label {
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            color: #6b7280;
            margin-bottom: 3px;
        }
        .kpi-value {
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 4px;
        }
        .kpi-sub {
            font-size: 7.5px;
            color: #4b5563;
            border-top: 1px solid #e5e7eb;
            padding-top: 4px;
        }
        .text-green { color: #059669; }
        .text-red { color: #e11d48; }
        .text-blue { color: #1d4ed8; }
        .text-indigo { color: #4338ca; }
        .text-amber { color: #b45309; }
        .text-teal { color: #0f766e; }
        .section-box {
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 10px;
            background: #ffffff;
            page-break-inside: avoid;
        }
        .section-title {
            font-size: 10px;
            font-weight: bold;
            color: #111827;
            margin: 0 0 6px 0;
        }
        .section-eyebrow {
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #059669;
            margin: 0 0 1px 0;
        }
        .progress-track {
            width: 100%;
            height: 7px;
            background: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
            margin: 5px 0 7px 0;
        }
        .progress-fill {
            height: 7px;
            border-radius: 4px;
        }
        .two-col {
            width: 100%;
            border-spacing: 8px 0;
            margin: 0 -8px 10px -8px;
        }
        .col-box {
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 8px 10px;
            vertical-align: top;
            background: #ffffff;
        }
        .data-table {
            width: 100%;
            border-spacing: 0;
            border-top: 1px solid #d1d5db;
            border-left: 1px solid #d1d5db;
        }
        .data-table th {
            background: #059669;
            color: #ffffff;
            font-size: 8px;
            font-weight: bold;
            padding: 5px 6px;
            border-right: 1px solid #047857;
            border-bottom: 1px solid #047857;
            text-align: right;
        }
        .data-table th.left { text-align: left; }
        .data-table td {
            padding: 4px 6px;
            font-size: 8px;
            border-right: 1px solid #e5e7eb;
            border-bottom: 1px solid #e5e7eb;
            text-align: right;
        }
        .data-table td.left { text-align: left; }
        .data-table tr.even td { background: #f9fafb; }
        .data-table tfoot td {
            background: #ecfdf5;
            font-weight: bold;
            border-top: 2px solid #059669;
        }
        .badge {
            display: inline-block;
            padding: 1px 5px;
            border-radius: 4px;
            font-size: 7px;
            font-weight: bold;
        }
        .badge-green { background: #d1fae5; color: #065f46; }
        .badge-red { background: #fee2e2; color: #991b1b; }
        .badge-amber { background: #fef3c7; color: #92400e; }
        .badge-blue { background: #dbeafe; color: #1e40af; }
        .mini-stat {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 4px;
            padding: 5px 7px;
        }
        .footer {
            margin-top: 10px;
            padding-top: 6px;
            border-top: 1px solid #e5e7eb;
            text-align: center;
            font-size: 7.5px;
            color: #6b7280;
        }
    </style>
</head>
<body>
@php
    $cp = $companyProfile ?? \App\Models\CompanyProfile::first();
    $companyName = $cp->official_name ?? $cp->nama_perusahaan ?? 'andri.net WiFi Billing';
    $companyInitials = $cp->initials ?? 'ANDRI';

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
    if (!empty($bulan) && !empty($tahun)) {
        $periodeLabel = \Carbon\Carbon::create($tahun, $bulan, 1)->translatedFormat('F Y');
    } elseif (!empty($tahun)) {
        $periodeLabel = 'Tahun ' . $tahun;
    } elseif (!empty($bulan)) {
        $periodeLabel = 'Bulan ' . \Carbon\Carbon::create(null, $bulan, 1)->translatedFormat('F') . ' (Semua Tahun)';
    }

    $marginStatus = match (true) {
        $totalPendapatan <= 0 => 'Belum Ada Pendapatan',
        $marginPct >= 30      => 'Sangat Sehat',
        $marginPct >= 15      => 'Sehat',
        $marginPct > 0        => 'Margin Tipis',
        default               => 'Defisit / Rugi',
    };

    $kategoriLabelMap = \App\Models\Pengeluaran::getKategoriOptions();
@endphp

<div class="header">
    <table class="header-table">
        <tr>
            <td style="vertical-align: top;">
                <h1>{{ $companyName }}</h1>
                <p><strong>LAPORAN LABA RUGI &amp; ANALISA KEUANGAN</strong></p>
                @if($cp)
                    <p>{{ $cp->alamat ?? '' }} @if($cp->nomor_kontak) | Telp: {{ $cp->nomor_kontak }} @endif @if($cp->email_support) | Email: {{ $cp->email_support }} @endif</p>
                @endif
            </td>
            <td style="width: 240px; vertical-align: top;">
                <div class="period-badge">
                    <div><strong>Periode:</strong> {{ $periodeLabel }}</div>
                    <div><strong>Dicetak:</strong> {{ date('d/m/Y H:i') }}</div>
                    <div><strong>Oleh:</strong> {{ $printedBy ?? 'System' }}</div>
                </div>
            </td>
        </tr>
    </table>
</div>

<!-- 4 Primary KPI Cards -->
<table class="kpi-grid">
    <tr>
        <td class="kpi-card">
            <div class="kpi-label">Total Pendapatan</div>
            <div class="kpi-value text-green">Rp {{ number_format($totalPendapatan, 0, ',', '.') }}</div>
            <div class="kpi-sub">
                Tagihan: Rp {{ number_format($totalTagihanLunas, 0, ',', '.') }}
                @if($totalPendapatanLain > 0)
                    <br>Pendapatan Lain: Rp {{ number_format($totalPendapatanLain, 0, ',', '.') }}
                @endif
                @if(!empty($comparison['has_comparison']) && !is_null($comparison['pendapatan_change']))
                    @php $chg = $comparison['pendapatan_change']; @endphp
                    <br><span class="badge {{ $chg >= 0 ? 'badge-green' : 'badge-red' }}">{{ $chg >= 0 ? '+' : '' }}{{ number_format($chg, 1) }}% {{ $comparison['label'] }}</span>
                @endif
            </div>
        </td>
        <td class="kpi-card">
            <div class="kpi-label">Total Pengeluaran</div>
            <div class="kpi-value text-red">Rp {{ number_format($totalPengeluaran, 0, ',', '.') }}</div>
            <div class="kpi-sub">
                Rasio Beban (BOPO): <strong>{{ number_format($expenseRatio, 1) }}%</strong>
                @if(!empty($comparison['has_comparison']) && !is_null($comparison['pengeluaran_change']))
                    @php $chg = $comparison['pengeluaran_change']; @endphp
                    <br><span class="badge {{ $chg <= 0 ? 'badge-green' : 'badge-red' }}">{{ $chg >= 0 ? '+' : '' }}{{ number_format($chg, 1) }}% {{ $comparison['label'] }}</span>
                @endif
            </div>
        </td>
        <td class="kpi-card">
            <div class="kpi-label">Laba / Rugi Bersih</div>
            <div class="kpi-value {{ $labaRugi >= 0 ? 'text-blue' : 'text-red' }}">
                {{ $labaRugi < 0 ? '-' : '' }}Rp {{ number_format(abs($labaRugi), 0, ',', '.') }}
            </div>
            <div class="kpi-sub">
                <span class="badge {{ $labaRugi >= 0 ? 'badge-green' : 'badge-red' }}">{{ $labaRugi > 0 ? 'SURPLUS / PROFIT' : ($labaRugi < 0 ? 'DEFISIT / RUGI' : 'IMPAS') }}</span>
                @if(!empty($comparison['has_comparison']) && !is_null($comparison['laba_change']))
                    @php $chg = $comparison['laba_change']; @endphp
                    <span class="badge {{ $chg >= 0 ? 'badge-blue' : 'badge-red' }}">{{ $chg >= 0 ? '+' : '' }}{{ number_format($chg, 1) }}% {{ $comparison['label'] }}</span>
                @endif
            </div>
        </td>
        <td class="kpi-card">
            <div class="kpi-label">Net Profit Margin</div>
            <div class="kpi-value {{ $marginPct >= 0 ? 'text-indigo' : 'text-red' }}">{{ number_format($marginPct, 2) }}%</div>
            <div class="kpi-sub">
                Status: <span class="badge {{ $marginPct >= 15 ? 'badge-green' : ($marginPct > 0 ? 'badge-amber' : 'badge-red') }}">{{ $marginStatus }}</span>
            </div>
        </td>
    </tr>
</table>

<!-- Billing Collection & Receivables Health -->
<div class="section-box">
    <table style="width:100%; border-spacing:0;">
        <tr>
            <td>
                <div class="section-eyebrow">Kesehatan Penagihan &amp; Piutang</div>
                <div class="section-title" style="margin-bottom:0;">Efektivitas Penagihan Tagihan WiFi ({{ $periodeLabel }})</div>
            </td>
            <td style="text-align:right; font-size:10px; font-weight:bold;" class="{{ $collectionRate >= 85 ? 'text-green' : ($collectionRate >= 60 ? 'text-amber' : 'text-red') }}">
                Tingkat Tertagih: {{ number_format($collectionRate, 1) }}%
            </td>
        </tr>
    </table>
    <div class="progress-track">
        <div class="progress-fill" style="width: {{ min(100, max(0, $collectionRate)) }}%; background: {{ $collectionRate >= 85 ? '#10b981' : ($collectionRate >= 60 ? '#f59e0b' : '#e11d48') }};"></div>
    </div>
    <table style="width:100%; border-spacing:6px 0; margin:0 -6px;">
        <tr>
            <td style="width:33.33%; background:#ecfdf5; border:1px solid #d1fae5; border-radius:4px; padding:5px 8px;">
                <div style="font-size:7.5px; font-weight:bold; color:#047857;">Tagihan Terbayar (Lunas)</div>
                <div style="font-size:11px; font-weight:bold; color:#065f46;">Rp {{ number_format($totalTagihanLunas, 0, ',', '.') }}</div>
                <div style="font-size:7.5px; color:#059669;">{{ number_format($summary['count_lunas'] ?? 0, 0, ',', '.') }} tagihan lunas</div>
            </td>
            <td style="width:33.33%; background:#fffbeb; border:1px solid #fde68a; border-radius:4px; padding:5px 8px;">
                <div style="font-size:7.5px; font-weight:bold; color:#b45309;">Piutang / Belum Bayar</div>
                <div style="font-size:11px; font-weight:bold; color:#92400e;">Rp {{ number_format($totalPiutang, 0, ',', '.') }}</div>
                <div style="font-size:7.5px; color:#d97706;">{{ number_format($summary['count_piutang'] ?? 0, 0, ',', '.') }} tagihan belum tertagih</div>
            </td>
            <td style="width:33.33%; background:#eff6ff; border:1px solid #bfdbfe; border-radius:4px; padding:5px 8px;">
                <div style="font-size:7.5px; font-weight:bold; color:#1d4ed8;">Potensi Pendapatan Maksimal</div>
                <div style="font-size:11px; font-weight:bold; color:#1e3a8a;">Rp {{ number_format($potensiPendapatan, 0, ',', '.') }}</div>
                <div style="font-size:7.5px; color:#2563eb;">Jika seluruh piutang tertagih</div>
            </td>
        </tr>
    </table>
</div>

<!-- Charts Row (Combo Cashflow + Composition + Highlights) -->
<table class="two-col" style="page-break-inside: avoid;">
    <tr>
        <td class="col-box" style="width: 64%;">
            <div class="section-eyebrow">Grafik Arus Kas Bulanan</div>
            <div class="section-title">Pendapatan, Pengeluaran &amp; Laba Bersih {{ !empty($tahun) ? 'Tahun ' . $tahun : '(Semua Tahun)' }}</div>
            @if(!empty($comboChartSrc))
                <img src="{{ $comboChartSrc }}" alt="Grafik Arus Kas" style="width:100%; max-height:200px; object-fit:contain;">
            @endif
        </td>
        <td class="col-box" style="width: 36%;">
            <div class="section-eyebrow" style="color:#4338ca;">Struktur Keuangan</div>
            <div class="section-title">Alokasi Pendapatan</div>
            @if(!empty($compChartSrc))
                <img src="{{ $compChartSrc }}" alt="Komposisi Keuangan" style="width:100%; max-height:135px; object-fit:contain;">
            @endif
            <table style="width:100%; border-spacing:4px; margin:4px -4px 0 -4px;">
                <tr>
                    <td class="mini-stat" style="width:50%;">
                        <div style="font-size:7px; color:#6b7280; font-weight:bold;">RATA-RATA OMZET/BLN</div>
                        <div style="font-size:9px; font-weight:bold; color:#111827;">Rp {{ number_format($insights['avg_monthly_revenue'] ?? 0, 0, ',', '.') }}</div>
                    </td>
                    <td class="mini-stat" style="width:50%;">
                        <div style="font-size:7px; color:#6b7280; font-weight:bold;">RATA-RATA LABA/BLN</div>
                        <div style="font-size:9px; font-weight:bold;" class="{{ ($insights['avg_monthly_profit'] ?? 0) >= 0 ? 'text-green' : 'text-red' }}">Rp {{ number_format($insights['avg_monthly_profit'] ?? 0, 0, ',', '.') }}</div>
                    </td>
                </tr>
                @if(!empty($insights['best_month']) || !empty($insights['highest_expense_month']))
                <tr>
                    <td class="mini-stat" style="background:#ecfdf5; border-color:#d1fae5;">
                        <div style="font-size:7px; color:#047857; font-weight:bold;">LABA TERTINGGI</div>
                        <div style="font-size:8.5px; font-weight:bold; color:#065f46;">
                            @if(!empty($insights['best_month']))
                                {{ $insights['best_month']['month_label'] }}: Rp {{ number_format($insights['best_month']['laba_rugi'], 0, ',', '.') }}
                            @else - @endif
                        </div>
                    </td>
                    <td class="mini-stat" style="background:#fff1f2; border-color:#ffe4e6;">
                        <div style="font-size:7px; color:#be123c; font-weight:bold;">BIAYA TERTINGGI</div>
                        <div style="font-size:8.5px; font-weight:bold; color:#9f1239;">
                            @if(!empty($insights['highest_expense_month']))
                                {{ $insights['highest_expense_month']['month_label'] }}: Rp {{ number_format($insights['highest_expense_month']['pengeluaran'], 0, ',', '.') }}
                            @else - @endif
                        </div>
                    </td>
                </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<!-- Breakdown Sumber Pendapatan & Pengeluaran + Top 5 -->
<table class="two-col" style="page-break-inside: avoid;">
    <tr>
        <td class="col-box" style="width: 50%;">
            <div class="section-eyebrow">Komposisi Pemasukan</div>
            <div class="section-title">Rincian Sumber Pendapatan</div>
            @php $tagihanShare = $totalPendapatan > 0 ? ($totalTagihanLunas / $totalPendapatan) * 100 : 0; @endphp
            <table style="width:100%; border-spacing:0 4px;">
                <tr>
                    <td style="font-weight:bold;">Tagihan Langganan WiFi ({{ number_format($summary['count_lunas'] ?? 0) }} trx)</td>
                    <td style="text-align:right; font-weight:bold;">Rp {{ number_format($totalTagihanLunas, 0, ',', '.') }} ({{ number_format($tagihanShare, 1) }}%)</td>
                </tr>
                <tr>
                    <td colspan="2">
                        <div class="progress-track" style="height:5px; margin:0 0 4px 0;"><div class="progress-fill" style="height:5px; width:{{ min(100, $tagihanShare) }}%; background:#10b981;"></div></div>
                    </td>
                </tr>
                @foreach($pendapatanByKategori as $item)
                    @php $share = $totalPendapatan > 0 ? ((float)$item->total / $totalPendapatan) * 100 : 0; @endphp
                    <tr>
                        <td>{{ $item->kategori }} ({{ $item->transaksi }} trx)</td>
                        <td style="text-align:right; font-weight:bold;">Rp {{ number_format((float)$item->total, 0, ',', '.') }} ({{ number_format($share, 1) }}%)</td>
                    </tr>
                    <tr>
                        <td colspan="2">
                            <div class="progress-track" style="height:5px; margin:0 0 4px 0;"><div class="progress-fill" style="height:5px; width:{{ min(100, $share) }}%; background:#14b8a6;"></div></div>
                        </td>
                    </tr>
                @endforeach
            </table>
        </td>
        <td class="col-box" style="width: 50%;">
            <div class="section-eyebrow" style="color:#be123c;">Komposisi Beban ({{ number_format($summary['count_pengeluaran'] ?? 0) }} transaksi)</div>
            <div class="section-title">Pengeluaran per Kategori &amp; Top 5 Terbesar</div>
            <table style="width:100%; border-spacing:0 3px;">
                @forelse($pengeluaranByKategori as $kat)
                    @php
                        $katName = $kategoriLabelMap[$kat->kategori] ?? ucfirst($kat->kategori);
                        $katShare = $totalPengeluaran > 0 ? ((float)$kat->total / $totalPengeluaran) * 100 : 0;
                    @endphp
                    <tr>
                        <td>{{ $katName }} ({{ $kat->transaksi }} trx)</td>
                        <td style="text-align:right; font-weight:bold;">Rp {{ number_format((float)$kat->total, 0, ',', '.') }} ({{ number_format($katShare, 1) }}%)</td>
                    </tr>
                    <tr>
                        <td colspan="2">
                            <div class="progress-track" style="height:5px; margin:0 0 3px 0;"><div class="progress-fill" style="height:5px; width:{{ min(100, $katShare) }}%; background:#f43f5e;"></div></div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="2" style="color:#9ca3af; font-style:italic;">Tidak ada data pengeluaran pada periode ini.</td></tr>
                @endforelse
            </table>

            @if($topPengeluarans->count() > 0)
            <div style="margin-top:6px; padding-top:5px; border-top:1px solid #e5e7eb;">
                <div style="font-size:7.5px; font-weight:bold; color:#6b7280; text-transform:uppercase; margin-bottom:3px;">Top 5 Pengeluaran Terbesar</div>
                <table style="width:100%; border-spacing:0 2px;">
                    @foreach($topPengeluarans as $exp)
                        <tr>
                            <td style="font-size:8px;"><strong>{{ $exp->nama_pengeluaran }}</strong> <span style="color:#6b7280;">({{ $kategoriLabelMap[$exp->kategori] ?? ucfirst($exp->kategori) }}, {{ $exp->tanggal_pengeluaran ? \Carbon\Carbon::parse($exp->tanggal_pengeluaran)->format('d/m/Y') : '-' }})</span></td>
                            <td style="text-align:right; font-size:8px; font-weight:bold; color:#e11d48; white-space:nowrap;">Rp {{ number_format((float)$exp->jumlah, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
            @endif
        </td>
    </tr>
</table>

<!-- Monthly Breakdown Table -->
<div class="section-box" style="page-break-inside: auto;">
    <div class="section-eyebrow">Rincian Bulanan</div>
    <div class="section-title">Rekap Laba Rugi per Bulan {{ !empty($tahun) ? '(' . $tahun . ')' : '(Semua Tahun)' }}</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="left">Bulan</th>
                <th>Tagihan Lunas</th>
                <th>Pendapatan Lain</th>
                <th>Total Pendapatan</th>
                <th>Pengeluaran</th>
                <th>Piutang</th>
                <th>Laba / Rugi</th>
                <th>Margin</th>
            </tr>
        </thead>
        <tbody>
            @php
                $sumTagihan = 0; $sumLain = 0; $sumPendapatan = 0; $sumPengeluaran = 0; $sumPiutang = 0; $sumLaba = 0;
            @endphp
            @foreach($monthlyData as $idx => $data)
                @php
                    $sumTagihan += $data['pendapatan_tagihan'];
                    $sumLain += $data['pendapatan_lain'];
                    $sumPendapatan += $data['pendapatan'];
                    $sumPengeluaran += $data['pengeluaran'];
                    $sumPiutang += $data['piutang'];
                    $sumLaba += $data['laba_rugi'];
                @endphp
                <tr class="{{ $idx % 2 === 1 ? 'even' : '' }}">
                    <td class="left"><strong>{{ \Carbon\Carbon::create(null, $data['bulan'], 1)->translatedFormat('F') }} {{ $data['tahun'] ?? '' }}</strong></td>
                    <td>Rp {{ number_format($data['pendapatan_tagihan'], 0, ',', '.') }}</td>
                    <td class="text-teal">Rp {{ number_format($data['pendapatan_lain'], 0, ',', '.') }}</td>
                    <td class="text-green"><strong>Rp {{ number_format($data['pendapatan'], 0, ',', '.') }}</strong></td>
                    <td class="text-red"><strong>Rp {{ number_format($data['pengeluaran'], 0, ',', '.') }}</strong></td>
                    <td class="text-amber">Rp {{ number_format($data['piutang'], 0, ',', '.') }}</td>
                    <td class="{{ $data['laba_rugi'] >= 0 ? 'text-blue' : 'text-red' }}"><strong>{{ $data['laba_rugi'] < 0 ? '-' : '' }}Rp {{ number_format(abs($data['laba_rugi']), 0, ',', '.') }}</strong></td>
                    <td class="{{ $data['margin_percentage'] >= 0 ? 'text-green' : 'text-red' }}"><strong>{{ number_format($data['margin_percentage'], 1) }}%</strong></td>
                </tr>
            @endforeach
        </tbody>
        @php $sumMargin = $sumPendapatan > 0 ? ($sumLaba / $sumPendapatan) * 100 : 0; @endphp
        <tfoot>
            <tr>
                <td class="left">TOTAL {{ !empty($tahun) ? $tahun : 'SEMUA TAHUN' }}</td>
                <td>Rp {{ number_format($sumTagihan, 0, ',', '.') }}</td>
                <td class="text-teal">Rp {{ number_format($sumLain, 0, ',', '.') }}</td>
                <td class="text-green">Rp {{ number_format($sumPendapatan, 0, ',', '.') }}</td>
                <td class="text-red">Rp {{ number_format($sumPengeluaran, 0, ',', '.') }}</td>
                <td class="text-amber">Rp {{ number_format($sumPiutang, 0, ',', '.') }}</td>
                <td class="{{ $sumLaba >= 0 ? 'text-blue' : 'text-red' }}">{{ $sumLaba < 0 ? '-' : '' }}Rp {{ number_format(abs($sumLaba), 0, ',', '.') }}</td>
                <td class="{{ $sumMargin >= 0 ? 'text-green' : 'text-red' }}">{{ number_format($sumMargin, 1) }}%</td>
            </tr>
        </tfoot>
    </table>
</div>

<div class="footer">
    {{ $companyName }} ({{ $companyInitials }}) WiFi Billing Management System &mdash; Dicetak otomatis pada {{ date('d F Y H:i:s') }}
</div>
</body>
</html>

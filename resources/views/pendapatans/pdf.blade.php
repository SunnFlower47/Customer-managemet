<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Pendapatan - {{ \App\Models\CompanyProfile::first()->display_name ?? 'andri.net' }} WiFi Billing</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            font-size: 11px;
            line-height: 1.4;
            color: #333;
        }
        .header {
            text-align: center;
            margin-bottom: 25px;
            border-bottom: 2px solid #059669;
            padding-bottom: 15px;
        }
        .header h1 {
            color: #059669;
            margin: 0;
            font-size: 22px;
        }
        .header p {
            margin: 3px 0 0 0;
            color: #666;
            font-size: 11px;
        }
        .filters {
            background-color: #f0fdf4;
            padding: 10px 15px;
            border-radius: 6px;
            border: 1px solid #bbf7d0;
            margin-bottom: 15px;
        }
        .filters h3 {
            margin: 0 0 5px 0;
            color: #065f46;
            font-size: 12px;
        }
        .filters p {
            margin: 2px 0;
            color: #047857;
            font-size: 10px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        th, td {
            border: 1px solid #d1d5db;
            padding: 6px 8px;
            text-align: left;
        }
        th {
            background-color: #059669;
            color: #ffffff;
            font-weight: bold;
            font-size: 10px;
            text-transform: uppercase;
        }
        tr:nth-child(even) {
            background-color: #f9fafb;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .status-badge {
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 9px;
            font-weight: bold;
            display: inline-block;
        }
        .status-terkonfirmasi {
            background-color: #d1fae5;
            color: #065f46;
        }
        .status-pending {
            background-color: #fef3c7;
            color: #92400e;
        }
        .status-dibatalkan {
            background-color: #fee2e2;
            color: #991b1b;
        }
        .summary {
            background-color: #ecfdf5;
            border: 1px solid #a7f3d0;
            padding: 12px 15px;
            border-radius: 6px;
            margin-top: 15px;
        }
        .summary h3 {
            margin: 0 0 5px 0;
            color: #065f46;
            font-size: 13px;
        }
        .footer {
            margin-top: 25px;
            padding-top: 15px;
            border-top: 1px solid #e5e7eb;
            text-align: center;
            color: #6b7280;
            font-size: 9px;
        }
    </style>
</head>
<body>
    <div class="header">
        @php
            $companyProfile = \App\Models\CompanyProfile::first();
            $companyName = $companyProfile->official_name ?? 'andri.net WiFi';
            $companyInitials = $companyProfile->initials ?? 'ANDRI';
        @endphp
        <h1>{{ $companyName }}</h1>
        <p><strong>Laporan Data Pendapatan Non-Tagihan</strong></p>
        <p>Dicetak pada: {{ date('d F Y H:i:s') }}</p>
        @if($companyProfile)
            <p>{{ $companyProfile->alamat ?? '' }} | Kontak: {{ $companyProfile->nomor_kontak ?? '-' }}</p>
        @endif
    </div>

    @if($filters['search'] || $filters['kategori'] || $filters['status'] || $filters['metode_pembayaran'] || $filters['tahun'] || $filters['bulan'] || $filters['tanggal_dari'] || $filters['tanggal_sampai'])
    <div class="filters">
        <h3>Filter yang Diterapkan:</h3>
        @if($filters['search']) <p><strong>Pencarian:</strong> {{ $filters['search'] }}</p> @endif
        @if($filters['kategori']) <p><strong>Kategori:</strong> {{ $filters['kategori'] }}</p> @endif
        @if($filters['status']) <p><strong>Status:</strong> {{ ucfirst($filters['status']) }}</p> @endif
        @if($filters['metode_pembayaran']) <p><strong>Metode Pembayaran:</strong> {{ ucfirst($filters['metode_pembayaran']) }}</p> @endif
        @if($filters['bulan']) <p><strong>Bulan:</strong> {{ $filters['bulan'] }}</p> @endif
        @if($filters['tahun']) <p><strong>Tahun:</strong> {{ $filters['tahun'] }}</p> @endif
        @if($filters['tanggal_dari'] && $filters['tanggal_sampai'])
            <p><strong>Periode Tanggal:</strong> {{ date('d/m/Y', strtotime($filters['tanggal_dari'])) }} s/d {{ date('d/m/Y', strtotime($filters['tanggal_sampai'])) }}</p>
        @endif
    </div>
    @endif

    <table>
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 25%;">Nama Pendapatan</th>
                <th style="width: 15%;">Kategori</th>
                <th style="width: 15%;">Jumlah (Rp)</th>
                <th style="width: 12%;">Tanggal</th>
                <th style="width: 12%;">Metode</th>
                <th style="width: 16%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($pendapatans as $index => $item)
            <tr>
                <td class="text-center">{{ $index + 1 }}</td>
                <td>
                    <strong>{{ $item->nama_pendapatan }}</strong>
                    @if($item->deskripsi)
                        <br><small style="color: #666;">{{ \Illuminate\Support\Str::limit($item->deskripsi, 60) }}</small>
                    @endif
                </td>
                <td>{{ $item->kategori }}</td>
                <td class="text-right" style="font-weight: bold; color: #047857;">
                    Rp {{ number_format($item->jumlah, 0, ',', '.') }}
                </td>
                <td class="text-center">{{ \Carbon\Carbon::parse($item->tanggal_pendapatan)->format('d/m/Y') }}</td>
                <td class="text-center">{{ ucfirst($item->metode_pembayaran) }}</td>
                <td class="text-center">
                    <span class="status-badge status-{{ $item->status }}">
                        {{ ucfirst($item->status) }}
                    </span>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="text-center" style="padding: 20px; color: #666;">
                    Tidak ada data pendapatan yang ditemukan.
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <div class="summary">
        <h3>Ringkasan Total:</h3>
        <p><strong>Total Pemasukan (Terkonfirmasi):</strong> <span style="font-size: 14px; color: #047857; font-weight: bold;">Rp {{ number_format($totalPendapatan, 0, ',', '.') }}</span></p>
        <p><strong>Total Data Transaksi:</strong> {{ $pendapatans->count() }} transaksi</p>
    </div>

    <div class="footer">
        <p>&copy; {{ date('Y') }} {{ $companyName }} - Sistem Manajemen Billing WiFi. Dokumen ini dicetak otomatis secara elektronik.</p>
    </div>
</body>
</html>

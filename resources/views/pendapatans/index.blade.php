@extends('layouts.app')

@section('title', 'Data Pendapatan - WiFi Billing Management')

@section('content')
<div class="space-y-6 lg:space-y-8">
    <div class="page-header">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-16 sm:h-16 bg-gradient-to-br from-emerald-500 to-green-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl relative">
                <i class="fas fa-hand-holding-usd"></i>
                <div class="absolute -top-1 -right-1 h-5 w-5 bg-emerald-700 rounded-full border-2 border-white flex items-center justify-center">
                    <i class="fas fa-circle text-[6px] text-white"></i>
                </div>
            </div>
            <div>
                <h1 class="page-header__title text-slate-900">Data Pendapatan</h1>
                <p class="mt-1 text-xs sm:text-sm text-gray-600">Kelola pemasukan operasional dan non-tagihan WiFi</p>
            </div>
        </div>
        <div class="page-header__actions flex flex-col sm:flex-row gap-2 sm:gap-3">
            <a href="{{ url()->previous() != url()->current() ? url()->previous() : route('dashboard') }}"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 bg-white hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-2 text-xs sm:text-sm"></i>Kembali
            </a>
            <div class="inline-flex items-center justify-center px-4 py-2 text-xs sm:text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 bg-white">
                <i class="fas fa-info-circle mr-2 text-emerald-600"></i>{{ $pendapatans->total() }} transaksi
            </div>
            @can('export-pendapatan')
            <a href="{{ route('pendapatans.export', request()->query()) }}"
               onclick="return handleExportDownload(event, this, 'PDF')"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl hover:shadow-lg transition">
                <i class="fas fa-file-pdf mr-2 text-xs sm:text-sm"></i>Export PDF
            </a>
            @endcan
            @can('create-pendapatan')
            <a href="{{ route('pendapatans.create') }}"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold bg-emerald-600 text-white rounded-xl hover:bg-emerald-700 hover:shadow-lg transition">
                <i class="fas fa-plus mr-2 text-xs sm:text-sm"></i>Tambah Pendapatan
            </a>
            @endcan
        </div>
    </div>

    @if(!empty($tableNotMigrated))
    <div class="p-4 bg-amber-50 border border-amber-200 rounded-2xl flex items-center gap-3 text-amber-800">
        <i class="fas fa-exclamation-triangle text-amber-600 text-xl flex-shrink-0"></i>
        <div class="text-sm">
            <span class="font-bold">Tabel database belum siap:</span> Silakan jalankan perintah <code class="bg-amber-100 text-amber-900 px-2 py-0.5 rounded font-mono text-xs font-bold">php artisan migrate</code> di terminal server untuk mengaktifkan fitur penyimpanan data pendapatan.
        </div>
    </div>
    @endif

    <!-- Quick Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div class="bg-white border border-emerald-100 rounded-2xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold text-emerald-700 uppercase tracking-wide">Terkonfirmasi</p>
                <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mt-1">Rp {{ number_format($stats['total_terkonfirmasi'], 0, ',', '.') }}</h3>
            </div>
            <div class="w-12 h-12 bg-emerald-50 rounded-xl flex items-center justify-center text-emerald-600 text-xl">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
        <div class="bg-white border border-amber-100 rounded-2xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold text-amber-700 uppercase tracking-wide">Pending</p>
                <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mt-1">Rp {{ number_format($stats['total_pending'], 0, ',', '.') }}</h3>
            </div>
            <div class="w-12 h-12 bg-amber-50 rounded-xl flex items-center justify-center text-amber-600 text-xl">
                <i class="fas fa-clock"></i>
            </div>
        </div>
        <div class="bg-white border border-rose-100 rounded-2xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold text-rose-700 uppercase tracking-wide">Dibatalkan</p>
                <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mt-1">Rp {{ number_format($stats['total_dibatalkan'], 0, ',', '.') }}</h3>
            </div>
            <div class="w-12 h-12 bg-rose-50 rounded-xl flex items-center justify-center text-rose-600 text-xl">
                <i class="fas fa-times-circle"></i>
            </div>
        </div>
    </div>

    <!-- Search & Filter Card -->
    <div class="app-card space-y-6">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <h3 class="text-base font-semibold text-gray-900 flex items-center">
                <i class="fas fa-search mr-2 text-emerald-600"></i>Pencarian & Filter
            </h3>
            <p class="text-xs sm:text-sm text-gray-500 flex items-center gap-2">
                <i class="fas fa-info-circle text-emerald-600"></i>
                Saring data berdasarkan kategori, status, atau periode
            </p>
        </div>
        <form method="GET" action="{{ route('pendapatans.index') }}" class="space-y-6">
            <!-- Search Keyword -->
            <div>
                <label for="search" class="block text-sm font-bold text-gray-700 mb-2">
                    <i class="fas fa-search mr-2 text-emerald-600"></i>Cari Pendapatan
                </label>
                <div class="relative">
                    <input type="text"
                           name="search"
                           id="search"
                           value="{{ request('search') }}"
                           class="w-full px-4 py-3 pl-12 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                           placeholder="Cari berdasarkan nama transaksi, deskripsi, atau kategori...">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <i class="fas fa-search text-gray-400"></i>
                    </div>
                </div>
            </div>

            <!-- Filters Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label for="kategori" class="block text-sm font-bold text-gray-700 mb-2">
                        <i class="fas fa-tags mr-2 text-emerald-600"></i>Kategori
                    </label>
                    <select name="kategori" id="kategori"
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                        <option value="">Semua Kategori</option>
                        @foreach($allKategoriOptions as $kat)
                            @if($kat !== 'Lainnya')
                                <option value="{{ $kat }}" {{ request('kategori') === $kat ? 'selected' : '' }}>
                                    {{ $kategoriOptions[$kat] ?? $kat }}
                                </option>
                            @endif
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="status" class="block text-sm font-bold text-gray-700 mb-2">
                        <i class="fas fa-info-circle mr-2 text-emerald-600"></i>Status
                    </label>
                    <select name="status" id="status"
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                        <option value="">Semua Status</option>
                        @foreach($statusOptions as $key => $label)
                            <option value="{{ $key }}" {{ request('status') === $key ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="metode_pembayaran" class="block text-sm font-bold text-gray-700 mb-2">
                        <i class="fas fa-credit-card mr-2 text-emerald-600"></i>Metode
                    </label>
                    <select name="metode_pembayaran" id="metode_pembayaran"
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                        <option value="">Semua Metode</option>
                        @foreach($metodeOptions as $key => $label)
                            <option value="{{ $key }}" {{ request('metode_pembayaran') === $key ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="bulan" class="block text-sm font-bold text-gray-700 mb-2">
                        <i class="fas fa-calendar mr-2 text-emerald-600"></i>Bulan
                    </label>
                    <select name="bulan" id="bulan"
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                        <option value="">Semua Bulan</option>
                        @for($i = 1; $i <= 12; $i++)
                            <option value="{{ $i }}" {{ request('bulan') == $i ? 'selected' : '' }}>
                                {{ \Carbon\Carbon::create(null, $i, 1)->translatedFormat('F') }}
                            </option>
                        @endfor
                    </select>
                </div>
            </div>

            <!-- Date Range & Action Buttons -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <div>
                    <label for="tahun" class="block text-sm font-bold text-gray-700 mb-2">
                        <i class="fas fa-calendar-alt mr-2 text-emerald-600"></i>Tahun
                    </label>
                    <select name="tahun" id="tahun"
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                        <option value="">Semua Tahun</option>
                        @for($i = date('Y'); $i >= 2020; $i--)
                            <option value="{{ $i }}" {{ request('tahun') == $i ? 'selected' : '' }}>{{ $i }}</option>
                        @endfor
                    </select>
                </div>

                <div>
                    <label for="tanggal_dari" class="block text-sm font-bold text-gray-700 mb-2">
                        <i class="fas fa-calendar-day mr-2 text-emerald-600"></i>Dari Tanggal
                    </label>
                    <input type="date" name="tanggal_dari" id="tanggal_dari" value="{{ request('tanggal_dari') }}"
                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                </div>

                <div class="col-span-1 sm:col-span-2 flex flex-col sm:flex-row gap-3">
                    <button type="submit"
                            class="flex-1 bg-emerald-600 text-white px-5 py-3 rounded-xl hover:bg-emerald-700 hover:shadow-lg transition text-sm font-semibold">
                        <i class="fas fa-filter mr-2"></i>Filter Data
                    </button>
                    <a href="{{ route('pendapatans.index') }}"
                       class="flex-1 border border-gray-200 text-gray-700 px-5 py-3 rounded-xl hover:bg-gray-50 transition text-sm font-semibold text-center">
                        <i class="fas fa-undo mr-2"></i>Reset Filter
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Data Table & Mobile Cards -->
    <div class="app-card app-card--soft overflow-hidden">
        <!-- Desktop Table -->
        <div class="hidden lg:block overflow-x-auto">
            <table class="data-table min-w-full divide-y divide-gray-200">
                <thead class="bg-gradient-to-r from-emerald-600 to-green-600">
                    <tr>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                            <i class="fas fa-file-invoice-dollar mr-2"></i>Pendapatan
                        </th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                            <i class="fas fa-tags mr-2"></i>Kategori
                        </th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                            <i class="fas fa-money-bill-wave mr-2"></i>Jumlah
                        </th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                            <i class="fas fa-calendar mr-2"></i>Tanggal
                        </th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                            <i class="fas fa-credit-card mr-2"></i>Metode
                        </th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                            <i class="fas fa-info-circle mr-2"></i>Status
                        </th>
                        <th class="px-5 py-3 text-center text-[11px] font-bold text-white uppercase tracking-wider">
                            <i class="fas fa-cog mr-2"></i>Aksi
                        </th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-100">
                    @forelse($pendapatans as $pendapatan)
                    <tr class="hover:bg-emerald-50/50 transition">
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 h-10 w-10 rounded-2xl bg-gradient-to-br from-emerald-500 to-green-600 flex items-center justify-center shadow text-white relative">
                                    <i class="fas fa-hand-holding-usd text-sm"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900 truncate">{{ $pendapatan->nama_pendapatan }}</p>
                                    @if($pendapatan->deskripsi)
                                        <p class="text-xs text-gray-500 truncate max-w-xs" title="{{ $pendapatan->deskripsi }}">{{ $pendapatan->deskripsi }}</p>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1.5 rounded-xl text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                <i class="fas fa-tag mr-1 text-[9px] text-emerald-600"></i>{{ $kategoriOptions[$pendapatan->kategori] ?? $pendapatan->kategori }}
                            </span>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <div class="text-sm font-bold text-emerald-700 bg-emerald-50 px-3 py-2 rounded-xl inline-flex items-center border border-emerald-100">
                                <i class="fas fa-plus mr-1.5 text-xs text-emerald-600"></i>{{ $pendapatan->formatted_jumlah }}
                            </div>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <p class="text-xs text-gray-700 bg-gray-50 px-3 py-2 rounded-xl inline-block border border-gray-100">
                                <i class="fas fa-calendar mr-1 text-gray-400"></i>{{ $pendapatan->tanggal_pendapatan->translatedFormat('d M Y') }}
                            </p>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1.5 rounded-xl text-[11px] font-semibold {{ $pendapatan->metode_badge_class }}">
                                <i class="fas fa-credit-card mr-1 text-[9px]"></i>{{ $metodeOptions[$pendapatan->metode_pembayaran] ?? ucfirst($pendapatan->metode_pembayaran) }}
                            </span>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1.5 rounded-xl text-[11px] font-semibold {{ $pendapatan->status_badge_class }}">
                                <i class="fas fa-circle mr-1 text-[8px]"></i>{{ $statusOptions[$pendapatan->status] ?? ucfirst($pendapatan->status) }}
                            </span>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap text-center text-xs font-medium">
                            <div class="inline-flex flex-wrap justify-center gap-2">
                                <a href="{{ route('pendapatans.show', $pendapatan) }}"
                                   class="inline-flex items-center px-3 py-1.5 bg-blue-50 text-blue-700 rounded-xl hover:bg-blue-100 transition font-semibold"
                                   title="Lihat Detail">
                                    <i class="fas fa-eye mr-1"></i>Detail
                                </a>
                                @can('edit-pendapatan')
                                <a href="{{ route('pendapatans.edit', $pendapatan) }}"
                                   class="inline-flex items-center px-3 py-1.5 bg-amber-50 text-amber-700 rounded-xl hover:bg-amber-100 transition font-semibold"
                                   title="Edit Data">
                                    <i class="fas fa-edit mr-1"></i>Edit
                                </a>
                                @endcan
                                @can('delete-pendapatan')
                                <form method="POST" action="{{ route('pendapatans.destroy', $pendapatan) }}"
                                      onsubmit="return confirm('Apakah Anda yakin ingin menghapus data pendapatan ini?')"
                                      class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center px-3 py-1.5 bg-rose-50 text-rose-700 rounded-xl hover:bg-rose-100 transition font-semibold"
                                            title="Hapus Data">
                                        <i class="fas fa-trash mr-1"></i>Hapus
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-5 py-16 text-center">
                            <div class="flex flex-col items-center">
                                <div class="w-20 h-20 bg-gradient-to-br from-emerald-100 to-green-100 rounded-full flex items-center justify-center mb-4 text-emerald-600 text-3xl">
                                    <i class="fas fa-hand-holding-usd"></i>
                                </div>
                                <h3 class="text-lg font-bold text-gray-900 mb-1">Belum Ada Pendapatan</h3>
                                <p class="text-sm text-gray-500 mb-5">Belum ada catatan transaksi pemasukan non-tagihan yang sesuai kriteria.</p>
                                @can('create-pendapatan')
                                <a href="{{ route('pendapatans.create') }}"
                                   class="inline-flex items-center px-5 py-2.5 bg-gradient-to-r from-emerald-600 to-green-600 text-white rounded-xl hover:shadow-lg transition font-semibold text-sm">
                                    <i class="fas fa-plus mr-2"></i>Catat Pendapatan Sekarang
                                </a>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Mobile Cards View -->
        <div class="lg:hidden space-y-3 p-4">
            @forelse($pendapatans as $pendapatan)
            <div class="mobile-card bg-white border border-gray-200 rounded-2xl p-4 hover:shadow-md transition">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-2xl bg-gradient-to-br from-emerald-500 to-green-600 text-white flex items-center justify-center shadow">
                        <i class="fas fa-hand-holding-usd text-sm"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-gray-900 truncate">{{ $pendapatan->nama_pendapatan }}</p>
                        <p class="text-base font-bold text-emerald-600">{{ $pendapatan->formatted_jumlah }}</p>
                    </div>
                    <span class="inline-flex items-center px-2 py-1 rounded-lg text-[10px] font-semibold {{ $pendapatan->status_badge_class }}">
                        {{ $statusOptions[$pendapatan->status] ?? ucfirst($pendapatan->status) }}
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-2 my-3 text-[11px] text-gray-600">
                    <div class="bg-gray-50 px-3 py-2 rounded-xl">
                        <span class="font-semibold text-gray-500 block mb-0.5">Kategori</span>
                        <span class="text-gray-900 font-semibold truncate block">{{ $kategoriOptions[$pendapatan->kategori] ?? $pendapatan->kategori }}</span>
                    </div>
                    <div class="bg-gray-50 px-3 py-2 rounded-xl">
                        <span class="font-semibold text-gray-500 block mb-0.5">Tanggal</span>
                        <span class="text-gray-900 font-semibold">{{ $pendapatan->tanggal_pendapatan->translatedFormat('d M Y') }}</span>
                    </div>
                </div>
                @if($pendapatan->deskripsi)
                <div class="mb-3 bg-gray-50 px-3 py-2 rounded-xl">
                    <p class="text-xs text-gray-600 line-clamp-2">{{ $pendapatan->deskripsi }}</p>
                </div>
                @endif
                <div class="grid grid-cols-3 gap-2 text-[11px] font-semibold">
                    <a href="{{ route('pendapatans.show', $pendapatan) }}" class="inline-flex flex-col items-center justify-center px-3 py-2 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-xl hover:shadow-md transition">
                        <i class="fas fa-eye mb-1"></i>Detail
                    </a>
                    @can('edit-pendapatan')
                    <a href="{{ route('pendapatans.edit', $pendapatan) }}" class="inline-flex flex-col items-center justify-center px-3 py-2 bg-gradient-to-r from-amber-500 to-yellow-600 text-white rounded-xl hover:shadow-md transition">
                        <i class="fas fa-edit mb-1"></i>Edit
                    </a>
                    @endcan
                    @can('delete-pendapatan')
                    <form method="POST" action="{{ route('pendapatans.destroy', $pendapatan) }}"
                          onsubmit="return confirm('Hapus data pendapatan ini?')" class="w-full">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full inline-flex flex-col items-center justify-center px-3 py-2 bg-gradient-to-r from-rose-500 to-rose-600 text-white rounded-xl hover:shadow-md transition">
                            <i class="fas fa-trash mb-1"></i>Hapus
                        </button>
                    </form>
                    @endcan
                </div>
            </div>
            @empty
            <div class="text-center py-12">
                <div class="w-16 h-16 bg-emerald-50 rounded-full flex items-center justify-center mb-3 mx-auto text-emerald-600 text-2xl">
                    <i class="fas fa-hand-holding-usd"></i>
                </div>
                <h3 class="text-base font-bold text-gray-900 mb-1">Tidak ada pendapatan</h3>
                <p class="text-xs text-gray-500 mb-4">Belum ada transaksi pemasukan yang tercatat.</p>
                @can('create-pendapatan')
                <a href="{{ route('pendapatans.create') }}"
                   class="inline-flex items-center px-4 py-2 bg-emerald-600 text-white rounded-xl font-semibold text-xs shadow">
                    <i class="fas fa-plus mr-1.5"></i>Tambah Sekarang
                </a>
                @endcan
            </div>
            @endforelse
        </div>
    </div>

    <!-- Pagination -->
    @if($pendapatans->hasPages())
    <div class="app-card">
        <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="text-xs sm:text-sm text-gray-700">
                Menampilkan
                <span class="font-medium">{{ $pendapatans->firstItem() }}</span>
                sampai
                <span class="font-medium">{{ $pendapatans->lastItem() }}</span>
                dari
                <span class="font-medium">{{ $pendapatans->total() }}</span>
                transaksi
            </div>
            <div>
                {{ $pendapatans->links('vendor.pagination.tailwind') }}
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

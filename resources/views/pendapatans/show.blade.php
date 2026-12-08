@extends('layouts.app')

@section('title', 'Detail Pendapatan - WiFi Billing Management')

@section('content')
<div class="space-y-6 lg:space-y-8">
    <div class="page-header">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-16 sm:h-16 bg-gradient-to-br from-emerald-500 to-green-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
            <div>
                <h1 class="page-header__title text-slate-900">{{ $pendapatan->nama_pendapatan }}</h1>
                <p class="mt-1 text-xs sm:text-sm text-gray-500">Detail catatan pemasukan non-tagihan</p>
            </div>
        </div>
        <div class="page-header__actions flex flex-col sm:flex-row gap-2 sm:gap-3">
            <span class="inline-flex items-center justify-center px-4 py-2 text-xs sm:text-sm font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-xl">
                <i class="fas fa-plus mr-1.5 text-xs"></i>{{ $pendapatan->formatted_jumlah }}
            </span>
            @can('edit-pendapatan')
            <a href="{{ route('pendapatans.edit', $pendapatan) }}"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold bg-gradient-to-r from-amber-500 to-yellow-600 text-white rounded-xl hover:shadow-lg transition">
                <i class="fas fa-edit mr-2 text-xs sm:text-sm"></i>Edit
            </a>
            @endcan
            <a href="{{ route('pendapatans.index') }}"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-2 text-xs sm:text-sm"></i>Kembali
            </a>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Main Details Column -->
        <div class="space-y-6 lg:col-span-2">
            <div class="app-card space-y-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-emerald-600 font-semibold">Informasi Transaksi</p>
                    <h2 class="text-base font-semibold text-gray-900">Rincian Lengkap Pemasukan</h2>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm text-gray-700">
                    <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-3">
                        <dt class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Tanggal Transaksi</dt>
                        <dd class="text-sm font-semibold text-gray-900">{{ $pendapatan->tanggal_pendapatan->translatedFormat('d F Y') }}</dd>
                    </div>

                    <div class="bg-gradient-to-r from-emerald-50 to-green-50 border border-emerald-100 rounded-xl px-4 py-3">
                        <dt class="text-xs font-semibold text-emerald-700 uppercase tracking-wide mb-1">Jumlah Pemasukan</dt>
                        <dd class="text-xl font-bold text-emerald-800">Rp {{ number_format($pendapatan->jumlah, 0, ',', '.') }}</dd>
                    </div>

                    <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-3">
                        <dt class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Kategori</dt>
                        <dd class="text-sm font-semibold text-gray-900">{{ $pendapatan->kategori }}</dd>
                    </div>

                    <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-3">
                        <dt class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Metode Pembayaran</dt>
                        <dd class="text-sm font-semibold text-gray-900">{{ ucfirst($pendapatan->metode_pembayaran) }}</dd>
                    </div>

                    <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-3 sm:col-span-2">
                        <dt class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Status Verifikasi</dt>
                        <dd>
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $pendapatan->status_badge_class }}">
                                <i class="fas fa-circle mr-1 text-[8px]"></i>{{ ucfirst($pendapatan->status) }}
                            </span>
                        </dd>
                    </div>
                </dl>

                <div class="bg-white border border-gray-100 rounded-xl px-4 py-3">
                    <dt class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Deskripsi & Keterangan</dt>
                    <dd class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $pendapatan->deskripsi ?: 'Tidak ada keterangan tambahan.' }}</dd>
                </div>
            </div>

            <!-- Bukti Pembayaran Card -->
            <div class="app-card space-y-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-emerald-600 font-semibold">Bukti Pembayaran / Struk</p>
                    <h2 class="text-base font-semibold text-gray-900">Lampiran Bukti Transaksi</h2>
                </div>

                @if($pendapatan->bukti_pembayaran)
                    @php
                        $extension = pathinfo($pendapatan->bukti_pembayaran, PATHINFO_EXTENSION);
                        $isImage = in_array(strtolower($extension), ['jpg', 'jpeg', 'png', 'webp']);
                        $fileUrl = asset('storage/' . $pendapatan->bukti_pembayaran);
                    @endphp

                    @if($isImage)
                        <div class="border border-gray-200 rounded-2xl p-2 bg-gray-50">
                            <a href="{{ $fileUrl }}" target="_blank" title="Klik untuk memperbesar">
                                <img src="{{ $fileUrl }}" alt="Bukti Pembayaran" class="max-h-96 w-auto mx-auto rounded-xl shadow-sm hover:opacity-95 transition">
                            </a>
                            <div class="text-center mt-2">
                                <a href="{{ $fileUrl }}" target="_blank" class="text-xs font-semibold text-emerald-600 hover:text-emerald-700 inline-flex items-center">
                                    <i class="fas fa-external-link-alt mr-1"></i>Buka gambar ukuran penuh
                                </a>
                            </div>
                        </div>
                    @else
                        <div class="border border-gray-200 rounded-2xl p-6 bg-gray-50 flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div class="w-12 h-12 bg-red-100 text-red-600 rounded-xl flex items-center justify-center text-2xl font-bold">
                                    <i class="fas fa-file-pdf"></i>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">Dokumen Bukti (PDF)</p>
                                    <p class="text-xs text-gray-500">Klik tombol di kanan untuk membuka atau mengunduh</p>
                                </div>
                            </div>
                            <a href="{{ $fileUrl }}" target="_blank"
                               class="inline-flex items-center px-4 py-2 bg-emerald-600 text-white rounded-xl text-xs font-semibold hover:bg-emerald-700 transition">
                                <i class="fas fa-download mr-1.5"></i>Buka File
                            </a>
                        </div>
                    @endif
                @else
                    <div class="border border-dashed border-gray-200 rounded-2xl p-8 text-center bg-gray-50/50">
                        <i class="fas fa-receipt text-gray-300 text-3xl mb-2"></i>
                        <p class="text-xs text-gray-500">Tidak ada lampiran berkas bukti pada transaksi ini.</p>
                    </div>
                @endif
            </div>
        </div>

        <!-- Sidebar Details Column -->
        <div>
            <div class="app-card space-y-4">
                <p class="text-xs uppercase tracking-wide text-emerald-600 font-semibold">Informasi Sistem</p>
                <div class="space-y-3 text-xs">
                    <div class="flex items-center justify-between py-2 border-b border-gray-100">
                        <span class="text-gray-500 font-medium">Dicatat Oleh:</span>
                        <span class="font-semibold text-gray-900">{{ $pendapatan->user->name ?? 'Sistem' }}</span>
                    </div>
                    <div class="flex items-center justify-between py-2 border-b border-gray-100">
                        <span class="text-gray-500 font-medium">Tanggal Dicatat:</span>
                        <span class="font-semibold text-gray-900">{{ $pendapatan->created_at->translatedFormat('d M Y H:i') }}</span>
                    </div>
                    <div class="flex items-center justify-between py-2">
                        <span class="text-gray-500 font-medium">Terakhir Diperbarui:</span>
                        <span class="font-semibold text-gray-900">{{ $pendapatan->updated_at->translatedFormat('d M Y H:i') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Edit Pendapatan - WiFi Billing Management')

@php
    $defaultCategories = ['Biaya Pasang Baru', 'Penjualan Perangkat', 'Jasa Servis', 'Voucher Hotspot', 'Kemitraan/Sewa'];
    $isCustomCategory = !in_array($pendapatan->kategori, $defaultCategories);
    $initialCategory = $isCustomCategory ? 'Lainnya' : $pendapatan->kategori;
    $initialCustomName = $isCustomCategory ? $pendapatan->kategori : '';
@endphp

@section('content')
<div class="space-y-6 lg:space-y-8">
    <div class="page-header">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-16 sm:h-16 bg-gradient-to-br from-amber-500 to-yellow-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-edit"></i>
            </div>
            <div>
                <h1 class="page-header__title text-slate-900">Edit Pendapatan</h1>
                <p class="mt-1 text-xs sm:text-sm text-gray-500">Perbarui data pendapatan: {{ $pendapatan->nama_pendapatan }}</p>
            </div>
        </div>
        <div class="page-header__actions flex flex-col sm:flex-row gap-2 sm:gap-3">
            <a href="{{ route('pendapatans.show', $pendapatan) }}"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold bg-gradient-to-r from-emerald-600 to-green-600 text-white rounded-xl hover:shadow-lg transition">
                <i class="fas fa-eye mr-2 text-xs sm:text-sm"></i>Detail
            </a>
            <a href="{{ route('pendapatans.index') }}"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-2 text-xs sm:text-sm"></i>Kembali
            </a>
        </div>
    </div>

    <form method="POST" action="{{ route('pendapatans.update', $pendapatan) }}" enctype="multipart/form-data" class="space-y-6"
          x-data="{ 
              kategori: '{{ old('kategori', $initialCategory) }}',
              kategoriLainnya: '{{ old('kategori_lainnya', $initialCustomName) }}',
              isSubmitting: false
          }"
          @submit="if (isSubmitting) { $event.preventDefault(); return false; } isSubmitting = true;">
        @csrf
        @method('PUT')

        <div class="app-card space-y-5">
            <div>
                <p class="text-xs uppercase tracking-wide text-amber-600 font-semibold">Informasi Dasar</p>
                <h2 class="text-base font-semibold text-gray-900">Perbarui Data Transaksi</h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="kategori" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fas fa-tags mr-2 text-amber-600"></i>Kategori Pendapatan
                    </label>
                    <select name="kategori" id="kategori" x-model="kategori"
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-medium bg-gray-50 focus:bg-white @error('kategori') border-red-500 @enderror" required>
                        <option value="">Pilih Kategori Pendapatan</option>
                        @foreach($kategoriOptions as $val => $label)
                            <option value="{{ $val }}" {{ old('kategori', $initialCategory) == $val ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                    @error('kategori')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Input Dinamis Kategori Lainnya jika memilih opsi 'Lainnya' -->
                <div x-show="kategori === 'Lainnya'" x-cloak x-transition class="md:col-span-1">
                    <label for="kategori_lainnya" class="block text-sm font-semibold text-amber-700 mb-2">
                        <i class="fas fa-pen mr-2 text-amber-600"></i>Ketik Nama Kategori Baru
                    </label>
                    <input type="text" name="kategori_lainnya" id="kategori_lainnya" x-model="kategoriLainnya"
                           :required="kategori === 'Lainnya'"
                           value="{{ old('kategori_lainnya', $initialCustomName) }}"
                           class="w-full px-4 py-3 border border-amber-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-medium bg-amber-50/50 focus:bg-white @error('kategori_lainnya') border-red-500 @enderror"
                           placeholder="Contoh: Setting Mikrotik, Donasi, dsb...">
                    @error('kategori_lainnya')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="nama_pendapatan" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fas fa-file-invoice-dollar mr-2 text-amber-600"></i>Nama / Judul Pendapatan
                    </label>
                    <input type="text" name="nama_pendapatan" id="nama_pendapatan" value="{{ old('nama_pendapatan', $pendapatan->nama_pendapatan) }}"
                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-medium bg-gray-50 focus:bg-white @error('nama_pendapatan') border-red-500 @enderror"
                           placeholder="Contoh: Pasang Baru Bpk. Ahmad, Jual Router ZTE..." required>
                    @error('nama_pendapatan')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="tanggal_pendapatan" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fas fa-calendar mr-2 text-amber-600"></i>Tanggal Pendapatan
                    </label>
                    <input type="date" name="tanggal_pendapatan" id="tanggal_pendapatan" value="{{ old('tanggal_pendapatan', $pendapatan->tanggal_pendapatan->format('Y-m-d')) }}"
                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-medium bg-gray-50 focus:bg-white @error('tanggal_pendapatan') border-red-500 @enderror" required>
                    @error('tanggal_pendapatan')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="jumlah" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fas fa-money-bill-wave mr-2 text-amber-600"></i>Jumlah Pendapatan (Rp)
                    </label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400 font-semibold">Rp</div>
                        <input type="number" name="jumlah" id="jumlah" value="{{ old('jumlah', $pendapatan->jumlah) }}"
                               class="w-full pl-10 pr-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-semibold bg-gray-50 focus:bg-white @error('jumlah') border-red-500 @enderror"
                               placeholder="0" min="0" step="100" required>
                    </div>
                    @error('jumlah')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="deskripsi" class="block text-sm font-semibold text-gray-700 mb-2">
                    <i class="fas fa-align-left mr-2 text-amber-600"></i>Deskripsi / Catatan Tambahan
                </label>
                <textarea name="deskripsi" id="deskripsi" rows="3"
                          class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-medium bg-gray-50 focus:bg-white resize-none @error('deskripsi') border-red-500 @enderror"
                          placeholder="Masukkan rincian keterangan transaksi...">{{ old('deskripsi', $pendapatan->deskripsi) }}</textarea>
                @error('deskripsi')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="app-card space-y-5">
            <div>
                <p class="text-xs uppercase tracking-wide text-amber-600 font-semibold">Pembayaran & Status</p>
                <h2 class="text-base font-semibold text-gray-900">Metode dan Verifikasi</h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="metode_pembayaran" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fas fa-credit-card mr-2 text-amber-600"></i>Metode Pembayaran
                    </label>
                    <select name="metode_pembayaran" id="metode_pembayaran" class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-medium bg-gray-50 focus:bg-white @error('metode_pembayaran') border-red-500 @enderror" required>
                        <option value="">Pilih Metode Pembayaran</option>
                        @foreach($metodeOptions as $val => $label)
                            <option value="{{ $val }}" {{ old('metode_pembayaran', $pendapatan->metode_pembayaran) == $val ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                    @error('metode_pembayaran')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="status" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fas fa-info-circle mr-2 text-amber-600"></i>Status Transaksi
                    </label>
                    <select name="status" id="status" class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-medium bg-gray-50 focus:bg-white @error('status') border-red-500 @enderror" required>
                        <option value="">Pilih Status</option>
                        @foreach($statusOptions as $val => $label)
                            <option value="{{ $val }}" {{ old('status', $pendapatan->status) == $val ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                    @error('status')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="bukti_pembayaran" class="block text-sm font-semibold text-gray-700 mb-2">
                    <i class="fas fa-paperclip mr-2 text-amber-600"></i>Bukti Pembayaran / Struk (Opsional)
                </label>
                @if($pendapatan->bukti_pembayaran)
                    <div class="mb-3 p-3 bg-gray-50 border border-gray-200 rounded-xl flex items-center justify-between">
                        <div class="flex items-center gap-2 text-xs font-semibold text-gray-700">
                            <i class="fas fa-file-check text-emerald-600 text-base"></i>
                            <span>File bukti saat ini sudah terunggah</span>
                        </div>
                        <a href="{{ asset('storage/' . $pendapatan->bukti_pembayaran) }}" target="_blank"
                           class="inline-flex items-center px-3 py-1 bg-white border border-gray-200 rounded-lg text-xs font-semibold text-emerald-700 hover:bg-emerald-50 transition">
                            <i class="fas fa-external-link-alt mr-1"></i>Lihat File
                        </a>
                    </div>
                @endif
                <input type="file" name="bukti_pembayaran" id="bukti_pembayaran" accept="image/*,.pdf"
                       class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 text-sm font-medium bg-gray-50 focus:bg-white file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100 @error('bukti_pembayaran') border-red-500 @enderror">
                <p class="mt-1 text-xs text-gray-500">
                    <i class="fas fa-info-circle mr-1 text-amber-500"></i>Kosongkan jika tidak ingin mengubah file bukti yang sudah ada.
                </p>
                @error('bukti_pembayaran')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="app-card inline-actions flex gap-3">
            <a href="{{ route('pendapatans.index') }}"
               :class="{ 'pointer-events-none opacity-50': isSubmitting }"
               class="flex-1 border border-gray-200 text-gray-700 px-5 py-3 rounded-xl text-sm font-semibold hover:bg-gray-50 transition text-center">
                <i class="fas fa-times mr-2"></i>Batal
            </a>
            <button type="submit"
                    :disabled="isSubmitting"
                    :class="{ 'opacity-70 cursor-not-allowed': isSubmitting }"
                    class="flex-1 bg-gradient-to-r from-amber-500 to-yellow-600 text-white px-5 py-3 rounded-xl text-sm font-semibold hover:shadow-lg transition flex items-center justify-center">
                <template x-if="!isSubmitting">
                    <span class="inline-flex items-center">
                        <i class="fas fa-save mr-2"></i>Perbarui Pendapatan
                    </span>
                </template>
                <template x-if="isSubmitting">
                    <span class="inline-flex items-center">
                        <i class="fas fa-circle-notch fa-spin mr-2"></i>Memperbarui...
                    </span>
                </template>
            </button>
        </div>
    </form>
</div>
@endsection

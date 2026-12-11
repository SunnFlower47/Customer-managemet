@extends('layouts.app')

@section('title', 'Tambah OLT')

@section('content')
<div class="space-y-6" x-data="{ connectionType: '{{ old('connection_type', 'snmp') }}' }">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-indigo-600 to-purple-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl">
                <i class="fas fa-server"></i>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Tambah Perangkat OLT</h1>
                <p class="mt-0.5 text-xs sm:text-sm text-gray-500">Ikuti 4 langkah mudah di bawah untuk menghubungkan OLT ke sistem monitoring</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" x-on:click="$dispatch('open-guide-olt', { tab: 'basics' })"
                    class="px-4 py-2 bg-indigo-50 border border-indigo-200 rounded-xl text-sm font-semibold text-indigo-700 hover:bg-indigo-100 transition">
                <i class="fas fa-book-open mr-2"></i>Panduan Lengkap
            </button>
            <a href="{{ route('olts.index') }}"
               class="px-4 py-2 bg-white border border-gray-200 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-2"></i>Kembali
            </a>
        </div>
    </div>

    {{-- Banner Mode Aman --}}
    <div class="bg-emerald-50 border border-emerald-200 rounded-2xl px-4 py-3 flex items-center justify-between gap-3 flex-wrap">
        <div class="flex items-center gap-2.5 text-xs text-emerald-900">
            <span class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-shield-alt"></i>
            </span>
            <span>
                <strong>Mode Monitoring Aman (Read-Only):</strong>
                Menambahkan OLT tidak akan mengubah konfigurasi perangkat asli (<code class="font-mono bg-white px-1 rounded border border-emerald-200">OLT_WRITE_ENABLED=false</code>).
            </span>
        </div>
        <button type="button" x-on:click="$dispatch('open-guide-olt', { tab: 'verify' })"
                class="text-xs font-semibold text-emerald-800 hover:underline">
            Lihat cara verifikasi aman &rarr;
        </button>
    </div>

    {{-- Main 2-Column Layout --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        {{-- Left: Form --}}
        <div class="lg:col-span-2">
            <form method="POST" action="{{ route('olts.store') }}" class="space-y-6">
                @csrf

                @if($errors->any())
                <div class="bg-red-50 border border-red-200 rounded-2xl p-4">
                    <div class="flex items-start gap-3">
                        <i class="fas fa-exclamation-circle text-red-600 mt-0.5"></i>
                        <div class="flex-1">
                            <p class="text-sm font-bold text-red-800 mb-1.5">Periksa kembali isian form:</p>
                            <ul class="text-xs text-red-700 space-y-1">
                                @foreach($errors->all() as $error)
                                <li>• {{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
                @endif

                @include('olts.partials.form')

                {{-- Action Bar --}}
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm flex flex-col sm:flex-row items-center justify-between gap-3">
                    <p class="text-xs text-gray-500">
                        <i class="fas fa-bolt text-amber-500 mr-1"></i>
                        Sistem akan otomatis melakukan tes koneksi setelah disimpan.
                    </p>
                    <div class="flex items-center gap-2.5 w-full sm:w-auto">
                        <a href="{{ route('olts.index') }}"
                           class="flex-1 sm:flex-none px-5 py-2.5 text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50 transition text-center">
                            Batal
                        </a>
                        <button type="submit"
                                class="flex-1 sm:flex-none px-5 py-2.5 text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 shadow-sm transition">
                            <i class="fas fa-save mr-2"></i>Simpan &amp; Tes Koneksi
                        </button>
                    </div>
                </div>
            </form>
        </div>

        {{-- Right: Contextual Quick Guide Sidebar --}}
        <aside class="space-y-4 lg:sticky lg:top-6">
            {{-- Info Anti-Bingung OID --}}
            <div class="bg-indigo-50 border border-indigo-200 rounded-2xl p-4 space-y-2 text-xs text-indigo-950">
                <p class="font-bold flex items-center gap-1.5">
                    <i class="fas fa-info-circle text-indigo-600"></i>Tidak Perlu Setting OID di OLT!
                </p>
                <p class="text-indigo-900 leading-relaxed">
                    Semua OID ZTE (C300/C320/C600) sudah tertanam otomatis di profil aplikasi. Kamu cukup <strong>aktifkan SNMPv2c Read-Only</strong> di OLT, isi <strong>IP + Community</strong> di form ini, lalu biarkan Profil = <strong>Auto-detect</strong>.
                </p>
                <button type="button" x-on:click="$dispatch('open-guide-olt', { tab: 'basics' })"
                        class="inline-flex items-center font-bold text-indigo-700 hover:underline">
                    Baca penjelasan lengkap dari nol &rarr;
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-4">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                        <i class="fas fa-lightbulb"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">Checklist Cepat</h2>
                        <p class="text-xs text-gray-500">Sebelum klik Simpan</p>
                    </div>
                </div>

                {{-- Checklist Dinamis SNMP --}}
                <div x-show="connectionType === 'snmp'" class="space-y-2.5 text-xs text-gray-600">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>IP OLT bisa di-ping dari server billing &amp; UDP port <strong>161</strong> terbuka.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>SNMPv2c Read-Only (<code class="font-mono">ro</code>) sudah diaktifkan di OLT.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Biarkan <strong>Profil OLT = Auto-detect</strong> jika belum yakin versi firmware ZTE.</span>
                    </div>
                </div>

                {{-- Checklist Dinamis Telnet/SSH --}}
                <div x-show="connectionType === 'telnet' || connectionType === 'ssh'" x-cloak class="space-y-2.5 text-xs text-gray-600">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Port <strong x-text="connectionType === 'ssh' ? '22 (SSH)' : '23 (Telnet)'"></strong> dapat diakses dari IP server billing.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Gunakan akun CLI khusus monitoring (privilege read-only jika tersedia).</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Password otomatis dienkripsi satu lapis di database.</span>
                    </div>
                </div>

                {{-- Checklist Dinamis API --}}
                <div x-show="connectionType === 'api'" x-cloak class="space-y-2.5 text-xs text-gray-600">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Masukkan URL lengkap API Endpoint beserta protokol (<code class="font-mono">https://</code>).</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Pastikan kredensial API aktif &amp; IP server masuk whitelist.</span>
                    </div>
                </div>

                <div class="pt-3 border-t border-gray-100 space-y-2">
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wide">Butuh contoh perintah ZTE?</p>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" x-on:click="$dispatch('open-guide-olt', { tab: 'zte-c3xx' })"
                                class="px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 hover:bg-gray-50 text-gray-700 transition">
                            ZTE C300/C320
                        </button>
                        <button type="button" x-on:click="$dispatch('open-guide-olt', { tab: 'zte-c600' })"
                                class="px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 hover:bg-gray-50 text-gray-700 transition">
                            ZTE C600 Titan
                        </button>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</div>

@include('olts.partials.guide-modal')
@endsection

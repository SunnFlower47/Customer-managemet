@extends('layouts.app')

@section('title', 'Edit OLT')

@section('content')
<div class="space-y-6" x-data="{ connectionType: '{{ old('connection_type', $olt->connection_type ?? 'snmp') }}' }">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-indigo-600 to-purple-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl">
                <i class="fas fa-edit"></i>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Edit OLT</h1>
                <p class="mt-0.5 text-xs sm:text-sm text-gray-500">
                    <span class="font-mono font-semibold text-gray-700">{{ $olt->kode_olt }}</span> &mdash; {{ $olt->nama }}
                </p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" x-on:click="$dispatch('open-guide-olt', { tab: 'form' })"
                    class="px-4 py-2 bg-indigo-50 border border-indigo-200 rounded-xl text-sm font-semibold text-indigo-700 hover:bg-indigo-100 transition">
                <i class="fas fa-book-open mr-2"></i>Panduan Lengkap
            </button>
            <a href="{{ route('olts.show', $olt) }}"
               class="px-4 py-2 bg-white border border-gray-200 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-2"></i>Kembali ke Detail
            </a>
        </div>
    </div>

    {{-- Main 2-Column Layout --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2">
            <form method="POST" action="{{ route('olts.update', $olt) }}" class="space-y-6">
                @csrf
                @method('PUT')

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

                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm flex flex-col sm:flex-row items-center justify-between gap-3">
                    <p class="text-xs text-gray-500">
                        <i class="fas fa-info-circle text-indigo-500 mr-1"></i>
                        Kosongkan kolom password jika tidak ingin mengganti password tersimpan.
                    </p>
                    <div class="flex items-center gap-2.5 w-full sm:w-auto">
                        <a href="{{ route('olts.show', $olt) }}"
                           class="flex-1 sm:flex-none px-5 py-2.5 text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50 transition text-center">
                            Batal
                        </a>
                        <button type="submit"
                                class="flex-1 sm:flex-none px-5 py-2.5 text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 shadow-sm transition">
                            <i class="fas fa-save mr-2"></i>Simpan Perubahan
                        </button>
                    </div>
                </div>
            </form>
        </div>

        {{-- Right Sidebar: Tips Edit & Verifikasi --}}
        <aside class="space-y-4 lg:sticky lg:top-6">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-3">
                <h2 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                    <i class="fas fa-sliders-h text-indigo-600"></i>Tips Pengaturan Profil
                </h2>
                <p class="text-xs text-gray-600 leading-relaxed">
                    Jika pada halaman detail muncul peringatan <strong>ambigu</strong> (C300/C320 V2.1.0 merespons `.1012` dan `.1082`), pilih satu profil secara manual di <strong>Bagian 3</strong>. Pilihan manual tidak akan pernah ditimpa auto-detect.
                </p>
                <div style="background-color:#0f172a;color:#fde047;" class="rounded-xl p-3 text-[11px] font-mono overflow-x-auto">
                    php artisan olt:profile:verify {{ $olt->kode_olt }} --limit=50
                </div>
                <button type="button" x-on:click="$dispatch('open-guide-olt', { tab: 'verify' })"
                        class="w-full px-3 py-2 text-xs font-semibold rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition">
                    <i class="fas fa-book-open mr-1.5"></i>Buka Panduan Verifikasi
                </button>
            </div>
        </aside>
    </div>
</div>

@include('olts.partials.guide-modal')
@endsection

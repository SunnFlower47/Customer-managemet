@extends('layouts.app')

@section('title', 'Tambah Router MikroTik')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-indigo-600 to-blue-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl">
                <i class="fas fa-plus-circle"></i>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Tambah Router MikroTik</h1>
                <p class="mt-0.5 text-xs sm:text-sm text-gray-500">Hubungkan router MikroTik via API-SSL (8729) atau jaringan lokal/VPN</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'public-ssl' })"
                    class="px-4 py-2 bg-indigo-50 border border-indigo-200 rounded-xl text-sm font-semibold text-indigo-700 hover:bg-indigo-100 transition">
                <i class="fas fa-book-open mr-2"></i>Panduan Lengkap
            </button>
            <a href="{{ route('mikrotik.index') }}"
               class="px-4 py-2 bg-white border border-gray-200 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-2"></i>Kembali
            </a>
        </div>
    </div>

    {{-- 2-Column Layout --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2">
            <form action="{{ route('mikrotik.store') }}" method="POST" class="space-y-6">
                @csrf

                @if($errors->any())
                <div class="bg-red-50 border border-red-200 rounded-2xl p-4 text-xs text-red-700">
                    <p class="font-bold text-red-800 mb-1">Periksa kembali isian form:</p>
                    <ul class="space-y-0.5">
                        @foreach($errors->all() as $error)
                        <li>• {{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                @include('mikrotik.partials.form')

                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm flex flex-col sm:flex-row items-center justify-between gap-3">
                    <p class="text-xs text-gray-500">
                        <i class="fas fa-lock text-emerald-600 mr-1"></i>
                        Password API dienkripsi otomatis di database.
                    </p>
                    <div class="flex items-center gap-2.5 w-full sm:w-auto">
                        <a href="{{ route('mikrotik.index') }}"
                           class="flex-1 sm:flex-none px-5 py-2.5 text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50 text-center">
                            Batal
                        </a>
                        <button type="submit"
                                class="flex-1 sm:flex-none px-5 py-2.5 text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 shadow-sm transition">
                            <i class="fas fa-save mr-2"></i>Simpan Router
                        </button>
                    </div>
                </div>
            </form>
        </div>

        {{-- Right Sidebar: Checklist --}}
        <aside class="space-y-4 lg:sticky lg:top-6">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-3.5">
                <h2 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                    <i class="fas fa-clipboard-check text-indigo-600"></i>Checklist Sebelum Simpan
                </h2>
                <ul class="space-y-2.5 text-xs text-gray-600">
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Jika memakai <strong>IP Publik</strong>, aktifkan <code class="font-mono">api-ssl</code> (8729) &amp; whitelist hanya IP server hosting.</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Gunakan user khusus dengan policy <code class="font-mono">api,read,write</code> (bukan <code class="font-mono">admin</code>).</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                        <span>Pastikan PPP Profile <strong>ISOLIR</strong> sudah ada di MikroTik jika ingin fitur isolir berjalan.</span>
                    </li>
                </ul>
                <div class="pt-2 border-t border-gray-100 grid grid-cols-2 gap-2">
                    <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'public-ssl' })"
                            class="px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 hover:bg-gray-50 text-gray-700">
                        Setup API-SSL
                    </button>
                    <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'user-isolir' })"
                            class="px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 hover:bg-gray-50 text-gray-700">
                        Setup Isolir
                    </button>
                </div>
            </div>
        </aside>
    </div>
</div>

@include('mikrotik.partials.guide-modal')
@endsection

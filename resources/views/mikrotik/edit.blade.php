@extends('layouts.app')

@section('title', 'Edit Router MikroTik')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-indigo-600 to-blue-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl">
                <i class="fas fa-edit"></i>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Edit Router MikroTik</h1>
                <p class="mt-0.5 text-xs sm:text-sm text-gray-500">{{ $mikrotik->nama }} • <span class="font-mono">{{ $mikrotik->ip_address }}:{{ $mikrotik->port }}</span></p>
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

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2">
            <form action="{{ route('mikrotik.update', $mikrotik->id) }}" method="POST" class="space-y-6">
                @csrf
                @method('PUT')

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
                        <i class="fas fa-info-circle text-indigo-500 mr-1"></i>
                        Kosongkan password jika tidak ingin mengganti password tersimpan.
                    </p>
                    <div class="flex items-center gap-2.5 w-full sm:w-auto">
                        <a href="{{ route('mikrotik.index') }}"
                           class="flex-1 sm:flex-none px-5 py-2.5 text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50 text-center">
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

        <aside class="space-y-4 lg:sticky lg:top-6">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-3">
                <h2 class="text-sm font-bold text-gray-900">Status Terakhir Router</h2>
                <div class="text-xs space-y-1.5 text-gray-600">
                    <p>Status: <strong class="uppercase">{{ $mikrotik->connection_status ?? 'Belum dites' }}</strong></p>
                    <p>Terakhir terhubung: <strong>{{ $mikrotik->last_connected_at ? $mikrotik->last_connected_at->diffForHumans() : '-' }}</strong></p>
                    @if($mikrotik->last_error)
                    <p class="text-red-600 bg-red-50 border border-red-200 rounded-lg p-2 font-mono text-[11px]">{{ Str::limit($mikrotik->last_error, 140) }}</p>
                    @endif
                </div>
                <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'troubleshoot' })"
                        class="w-full px-3 py-2 text-xs font-semibold rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100">
                    <i class="fas fa-stethoscope mr-1.5"></i>Buka Troubleshooting
                </button>
            </div>
        </aside>
    </div>
</div>

@include('mikrotik.partials.guide-modal')
@endsection

@extends('layouts.app')

@section('title', 'Dashboard MikroTik')

@section('content')
@php
    $stats = $dashboardStats ?? [
        'total_routers' => $routers->count(),
        'online_routers' => $routers->where('connection_status', 'online')->count(),
        'error_routers' => $routers->where('connection_status', 'error')->count(),
        'untested_routers' => 0,
        'ssl_routers' => 0,
        'total_pppoe' => (int) $routers->sum('pppoe_users_count'),
        'active_pppoe' => 0,
        'offline_pppoe' => 0,
        'mapped_pppoe' => 0,
        'unmapped_pppoe' => 0,
        'pelanggan_isolir' => 0,
        'testing_mode' => (bool) config('mikrotik.testing_mode', false),
        'isolir_mode' => (string) config('mikrotik.isolir.mode', 'profile'),
        'default_isolir_profile' => (string) config('mikrotik.isolir.profile', 'ISOLIR'),
    ];
    $routerHealthPct = $stats['total_routers'] > 0 ? round(($stats['online_routers'] / $stats['total_routers']) * 100, 1) : 0;
    $mappedPct = $stats['total_pppoe'] > 0 ? round(($stats['mapped_pppoe'] / $stats['total_pppoe']) * 100, 1) : 0;
    $activePct = $stats['total_pppoe'] > 0 ? round(($stats['active_pppoe'] / $stats['total_pppoe']) * 100, 1) : 0;
@endphp

<div class="space-y-6 lg:space-y-7">
    {{-- Header Dashboard --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-indigo-600 to-blue-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-network-wired"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Dashboard MikroTik</h1>
                    @if($stats['testing_mode'])
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                        <i class="fas fa-flask mr-1"></i>Mode Simulasi (Testing)
                    </span>
                    @else
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 mr-1.5"></span>Mode Produksi (Live)
                    </span>
                    @endif
                </div>
                <p class="mt-0.5 text-xs sm:text-sm text-gray-500">Ringkasan kesehatan multi-router, sesi PPPoE aktif, pemetaan pelanggan, dan aktivitas isolir</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'public-ssl' })"
                    class="px-4 py-2.5 bg-indigo-50 border border-indigo-200 text-indigo-700 rounded-xl text-xs sm:text-sm font-semibold hover:bg-indigo-100 transition">
                <i class="fas fa-book-open mr-1.5"></i>Panduan Lengkap
            </button>
            @can('manage-mikrotik')
            <a href="{{ route('mikrotik.create') }}"
               class="px-4 py-2.5 bg-indigo-600 text-white rounded-xl text-xs sm:text-sm font-semibold hover:bg-indigo-700 shadow-sm transition">
                <i class="fas fa-plus mr-1.5"></i>Tambah Router
            </a>
            @else
            <a href="{{ route('mikrotik.create') }}"
               class="px-4 py-2.5 bg-indigo-600 text-white rounded-xl text-xs sm:text-sm font-semibold hover:bg-indigo-700 shadow-sm transition">
                <i class="fas fa-plus mr-1.5"></i>Tambah Router
            </a>
            @endcan
        </div>
    </div>

    {{-- Banner Peringatan Testing Mode --}}
    @if($stats['testing_mode'])
    <div class="bg-amber-50 border border-amber-200 rounded-2xl px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-amber-900">
        <div class="flex items-start sm:items-center gap-2.5">
            <i class="fas fa-exclamation-triangle text-amber-600 mt-0.5 sm:mt-0"></i>
            <span>
                <strong>Perhatian:</strong> <code class="font-mono bg-white px-1.5 py-0.5 rounded border border-amber-200">MIKROTIK_TESTING_MODE=true</code> sedang aktif. Koneksi &amp; isolir menggunakan mode simulasi. Ubah ke <code class="font-mono">false</code> di <code class="font-mono">.env</code> untuk menembak MikroTik asli.
            </span>
        </div>
        <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'public-ssl' })"
                class="font-bold text-amber-900 underline whitespace-nowrap">
            Cara sambung IP Publik &rarr;
        </button>
    </div>
    @endif

    {{-- 6 KPI Dashboard Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold text-gray-500 uppercase">Router</span>
                <span class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs"><i class="fas fa-server"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-900">{{ $stats['online_routers'] }}<span class="text-sm font-normal text-gray-400">/{{ $stats['total_routers'] }}</span></p>
            <div class="mt-2">
                <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden">
                    <div class="h-full bg-emerald-500 rounded-full" style="width: {{ $routerHealthPct }}%"></div>
                </div>
                <p class="text-[11px] text-gray-500 mt-1">{{ $stats['error_routers'] }} error • {{ $stats['untested_routers'] }} belum dites</p>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold text-gray-500 uppercase">Secret PPPoE</span>
                <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center text-xs"><i class="fas fa-users"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-900">{{ number_format($stats['total_pppoe']) }}</p>
            <div class="mt-2">
                <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden">
                    <div class="h-full bg-blue-500 rounded-full" style="width: {{ $mappedPct }}%"></div>
                </div>
                <p class="text-[11px] text-gray-500 mt-1">{{ $mappedPct }}% terhubung pelanggan</p>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold text-gray-500 uppercase">Sesi Online</span>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs"><i class="fas fa-wifi"></i></span>
            </div>
            <p class="text-2xl font-bold text-emerald-600">{{ number_format($stats['active_pppoe']) }}</p>
            <p class="text-[11px] text-gray-500 mt-2">
                {{ $activePct }}% aktif • <span class="text-gray-700 font-semibold">{{ number_format($stats['offline_pppoe']) }}</span> offline
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold text-gray-500 uppercase">Belum Mapped</span>
                <span class="w-8 h-8 rounded-lg bg-orange-50 text-orange-600 flex items-center justify-center text-xs"><i class="fas fa-unlink"></i></span>
            </div>
            <p class="text-2xl font-bold {{ $stats['unmapped_pppoe'] > 0 ? 'text-orange-600' : 'text-gray-900' }}">{{ number_format($stats['unmapped_pppoe']) }}</p>
            <p class="text-[11px] text-gray-500 mt-2">Secret belum punya pelanggan</p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold text-gray-500 uppercase">Pelanggan Isolir</span>
                <span class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center text-xs"><i class="fas fa-ban"></i></span>
            </div>
            <p class="text-2xl font-bold text-red-600">{{ number_format($stats['pelanggan_isolir']) }}</p>
            <p class="text-[11px] text-gray-500 mt-2">Mode: <span class="font-mono font-semibold text-gray-700">{{ $stats['isolir_mode'] }}</span></p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold text-gray-500 uppercase">Keamanan TLS</span>
                <span class="w-8 h-8 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center text-xs"><i class="fas fa-shield-alt"></i></span>
            </div>
            <p class="text-2xl font-bold text-purple-700">{{ $stats['ssl_routers'] }}<span class="text-sm font-normal text-gray-400">/{{ $stats['total_routers'] }}</span></p>
            <p class="text-[11px] text-gray-500 mt-2">Router pakai API-SSL 8729</p>
        </div>
    </div>

    {{-- Main Dashboard Grid: Left Routers (2 cols) + Right Insights (1 col) --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
        {{-- Left: Router Table & Cards --}}
        <div class="xl:col-span-2 bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-gray-900">Daftar Router MikroTik</h2>
                    <p class="text-xs text-gray-500">Status koneksi, keamanan API-SSL, profile isolir, dan kesehatan sesi PPPoE per router</p>
                </div>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-gray-100 text-gray-700 self-start sm:self-auto">
                    {{ $routers->count() }} Router
                </span>
            </div>

            {{-- Desktop Table --}}
            <div class="hidden lg:block overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gradient-to-r from-indigo-600 to-blue-600 text-white">
                        <tr>
                            <th class="px-4 py-3 text-left text-[11px] font-bold uppercase tracking-wider">Router &amp; Lokasi</th>
                            <th class="px-4 py-3 text-left text-[11px] font-bold uppercase tracking-wider">Alamat &amp; Keamanan</th>
                            <th class="px-4 py-3 text-left text-[11px] font-bold uppercase tracking-wider">Status</th>
                            <th class="px-4 py-3 text-left text-[11px] font-bold uppercase tracking-wider">PPPoE (Online / Total)</th>
                            <th class="px-4 py-3 text-right text-[11px] font-bold uppercase tracking-wider">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($routers as $router)
                        @php
                            $rTotal = (int) ($router->pppoe_users_count ?? 0);
                            $rActive = (int) ($router->active_pppoe_count ?? 0);
                            $rUnmapped = (int) ($router->unmapped_pppoe_count ?? 0);
                            $rPct = $rTotal > 0 ? round(($rActive / $rTotal) * 100) : 0;
                        @endphp
                        <tr class="hover:bg-indigo-50/40 transition">
                            <td class="px-4 py-3.5">
                                <a href="{{ route('mikrotik.show', $router->id) }}" class="text-sm font-bold text-gray-900 hover:text-indigo-600 transition">
                                    {{ $router->nama }}
                                </a>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    {{ $router->location ?: 'Lokasi belum diisi' }}
                                    @if($router->routeros_version)
                                    • <span class="font-mono text-[11px] text-indigo-700">ROS {{ $router->routeros_version }}</span>
                                    @endif
                                </p>
                                <p class="text-[11px] text-gray-400 mt-0.5">
                                    Profile Isolir: <span class="font-mono text-gray-600">{{ $router->isolir_profile ?: $stats['default_isolir_profile'] }}</span>
                                </p>
                            </td>
                            <td class="px-4 py-3.5">
                                <p class="text-sm font-mono font-semibold text-gray-900">{{ $router->ip_address }}<span class="text-gray-400">:{{ $router->port }}</span></p>
                                <div class="mt-1 flex items-center gap-1.5">
                                    @if($router->shouldUseSsl())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        <i class="fas fa-lock mr-1"></i>API-SSL
                                    </span>
                                    @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200" title="Disarankan beralih ke API-SSL 8729 jika melalui IP Publik">
                                        <i class="fas fa-unlock mr-1"></i>Plain 8728
                                    </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3.5">
                                @if($router->connection_status === 'online')
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                    <span class="w-1.5 h-1.5 mr-1.5 bg-emerald-500 rounded-full"></span>Online
                                </span>
                                @elseif($router->connection_status === 'error')
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-red-100 text-red-800 border border-red-200" title="{{ $router->last_error ?? 'Koneksi gagal' }}">
                                    <span class="w-1.5 h-1.5 mr-1.5 bg-red-500 rounded-full"></span>Error
                                </span>
                                @else
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                    <span class="w-1.5 h-1.5 mr-1.5 bg-amber-500 rounded-full"></span>Belum Dites
                                </span>
                                @endif
                                <p class="text-[11px] text-gray-400 mt-1">
                                    {{ $router->last_connected_at ? $router->last_connected_at->diffForHumans() : 'Belum terhubung' }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="font-bold text-emerald-700">{{ $rActive }} online</span>
                                    <span class="text-gray-500">/ {{ $rTotal }}</span>
                                </div>
                                <div class="w-28 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-emerald-500 rounded-full" style="width: {{ $rPct }}%"></div>
                                </div>
                                @if($rUnmapped > 0)
                                <a href="{{ route('mikrotik.unmapped', $router->id) }}" class="inline-block mt-1 text-[11px] font-semibold text-orange-600 hover:underline">
                                    <i class="fas fa-exclamation-circle mr-0.5"></i>{{ $rUnmapped }} belum mapped
                                </a>
                                @else
                                <p class="mt-1 text-[11px] text-gray-400">Semua terpetakan</p>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <a href="{{ route('mikrotik.show', $router->id) }}" class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition" title="Detail Router">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <button type="button" onclick="testConnection({{ $router->id }})" class="p-2 text-slate-600 hover:bg-slate-100 rounded-lg transition" title="Tes Koneksi API">
                                        <i class="fas fa-plug"></i>
                                    </button>
                                    <form id="sync-form-{{ $router->id }}" action="{{ route('mikrotik.sync', $router->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="button" onclick="confirmSync({{ $router->id }}, @js($router->nama))" class="p-2 text-emerald-600 hover:bg-emerald-50 rounded-lg transition" title="Sync PPPoE Sekarang">
                                            <i class="fas fa-sync"></i>
                                        </button>
                                    </form>
                                    <a href="{{ route('mikrotik.edit', $router->id) }}" class="p-2 text-indigo-600 hover:bg-indigo-50 rounded-lg transition" title="Edit Router">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form id="delete-form-{{ $router->id }}" action="{{ route('mikrotik.destroy', $router->id) }}" method="POST" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" onclick="confirmDelete({{ $router->id }}, @js($router->nama))" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Hapus Router">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-14 text-center">
                                <div class="max-w-md mx-auto">
                                    <div class="w-14 h-14 mx-auto rounded-2xl bg-indigo-50 text-indigo-500 flex items-center justify-center text-2xl mb-3">
                                        <i class="fas fa-network-wired"></i>
                                    </div>
                                    <p class="text-base font-bold text-gray-800">Belum ada router MikroTik terdaftar</p>
                                    <p class="text-xs text-gray-500 mt-1">Tambahkan router MikroTik pertama Anda untuk sinkronisasi PPPoE, monitoring sesi aktif, dan isolir otomatis.</p>
                                    <div class="flex items-center justify-center gap-2 mt-4">
                                        <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'public-ssl' })"
                                                class="px-4 py-2 text-xs font-semibold border border-indigo-200 bg-indigo-50 text-indigo-700 rounded-xl hover:bg-indigo-100">
                                            <i class="fas fa-book-open mr-1.5"></i>Baca Panduan
                                        </button>
                                        <a href="{{ route('mikrotik.create') }}"
                                           class="px-4 py-2 text-xs font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700">
                                            <i class="fas fa-plus mr-1.5"></i>Tambah Router
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Mobile Layout --}}
            <div class="lg:hidden divide-y divide-gray-100">
                @forelse($routers as $router)
                <div class="p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <a href="{{ route('mikrotik.show', $router->id) }}" class="text-sm font-bold text-gray-900">{{ $router->nama }}</a>
                            <p class="text-xs font-mono text-gray-500">{{ $router->ip_address }}:{{ $router->port }}</p>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $router->connection_status === 'online' ? 'bg-emerald-100 text-emerald-800' : ($router->connection_status === 'error' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">
                            {{ $router->connection_status === 'online' ? 'Online' : ($router->connection_status === 'error' ? 'Error' : 'Belum Dites') }}
                        </span>
                    </div>
                    <div class="grid grid-cols-3 gap-2 text-center text-xs">
                        <div class="bg-gray-50 rounded-xl p-2">
                            <p class="font-bold text-emerald-600">{{ $router->active_pppoe_count ?? 0 }}</p>
                            <p class="text-[11px] text-gray-500">Online</p>
                        </div>
                        <div class="bg-gray-50 rounded-xl p-2">
                            <p class="font-bold text-gray-900">{{ $router->pppoe_users_count ?? 0 }}</p>
                            <p class="text-[11px] text-gray-500">Total</p>
                        </div>
                        <div class="bg-gray-50 rounded-xl p-2">
                            <p class="font-bold text-orange-600">{{ $router->unmapped_pppoe_count ?? 0 }}</p>
                            <p class="text-[11px] text-gray-500">Unmapped</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-5 gap-1.5 text-[11px] font-semibold">
                        <a href="{{ route('mikrotik.show', $router->id) }}" class="text-center py-2 rounded-xl bg-blue-50 text-blue-700">Detail</a>
                        <button type="button" onclick="testConnection({{ $router->id }})" class="py-2 rounded-xl bg-gray-100 text-gray-700">Tes</button>
                        <button type="button" onclick="confirmSync({{ $router->id }}, @js($router->nama))" class="py-2 rounded-xl bg-emerald-50 text-emerald-700">Sync</button>
                        <a href="{{ route('mikrotik.edit', $router->id) }}" class="text-center py-2 rounded-xl bg-indigo-50 text-indigo-700">Edit</a>
                        <button type="button" onclick="confirmDelete({{ $router->id }}, @js($router->nama))" class="py-2 rounded-xl bg-red-50 text-red-600">Hapus</button>
                    </div>
                </div>
                @empty
                <div class="p-8 text-center text-sm text-gray-500">Belum ada router MikroTik.</div>
                @endforelse
            </div>
        </div>

        {{-- Right Sidebar: Operational Insights --}}
        <aside class="space-y-6">
            {{-- Distribusi Profile PPPoE --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
                <h2 class="text-sm font-bold text-gray-900 mb-3 flex items-center gap-2">
                    <i class="fas fa-layer-group text-indigo-600"></i>Distribusi Profile PPPoE
                </h2>
                @if(isset($profileBreakdown) && $profileBreakdown->count() > 0)
                <div class="space-y-3">
                    @php($maxProf = max(1, (int) $profileBreakdown->max('total')))
                    @foreach($profileBreakdown as $row)
                    @php($barW = round(($row->total / $maxProf) * 100))
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-mono font-semibold text-gray-800 truncate pr-2">{{ $row->profile }}</span>
                            <span class="font-bold text-indigo-700">{{ number_format($row->total) }}</span>
                        </div>
                        <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full bg-indigo-500 rounded-full" style="width: {{ $barW }}%"></div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <p class="text-xs text-gray-400 py-4 text-center">Belum ada data profile PPPoE tersinkronisasi.</p>
                @endif
            </div>

            {{-- Aktivitas Isolir / Unisolir Terbaru --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                        <i class="fas fa-history text-red-500"></i>Aktivitas Isolir Terbaru
                    </h2>
                    <span class="text-[11px] font-mono text-gray-500">Default: {{ $stats['default_isolir_profile'] }}</span>
                </div>
                @if(isset($recentIsolirLogs) && $recentIsolirLogs->count() > 0)
                <div class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
                    @foreach($recentIsolirLogs as $log)
                    <div class="p-2.5 rounded-xl bg-gray-50 border border-gray-100 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-gray-900 truncate">{{ $log->pelanggan->nama ?? $log->pppoe_username ?? '-' }}</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ $log->action === 'isolate' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">
                                {{ $log->action === 'isolate' ? 'Isolir' : 'Unisolir' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-[11px] text-gray-500 mt-1">
                            <span class="font-mono">{{ $log->pppoe_username }} • {{ $log->status }}</span>
                            <span>{{ $log->created_at?->diffForHumans() }}</span>
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <p class="text-xs text-gray-400 py-4 text-center">Belum ada riwayat isolir/unisolir tercatat.</p>
                @endif
            </div>

            {{-- Kartu Panduan Cepat --}}
            <div style="background:linear-gradient(135deg,#0f172a 0%,#312e81 100%);color:#f8fafc;" class="rounded-2xl p-5 shadow-sm space-y-3">
                <h2 class="text-sm font-bold flex items-center gap-2 text-white">
                    <i class="fas fa-shield-alt" style="color:#4ade80;"></i>Panduan Koneksi Aman (v7 &amp; v6)
                </h2>
                <p class="text-xs leading-relaxed" style="color:#cbd5e1;">
                    Butuh langkah cepat mengaktifkan <strong>API-SSL 8729</strong> di IP Publik, whitelist IP hosting, buat Profile <strong>ISOLIR</strong>, atau setup VPN untuk <strong>RouterOS v7 &amp; v6</strong>?
                </p>
                <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'public-ssl' })"
                        style="background-color:#ffffff;color:#1e1b4b;"
                        class="w-full px-3.5 py-2 text-xs font-bold rounded-xl hover:opacity-95 transition">
                    <i class="fas fa-book-open mr-1.5"></i>Buka Panduan Lengkap (v7 &amp; v6)
                </button>
            </div>
        </aside>
    </div>
</div>

@include('mikrotik.partials.guide-modal')

@push('scripts')
<script>
    function confirmSync(id, name) {
        Swal.fire({
            title: 'Sinkronisasi Data?',
            text: `Tarik data PPPoE dan Sesi Aktif dari router "${name}"?`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Sinkron Sekarang',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#16A34A',
            cancelButtonColor: '#9CA3AF'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Memproses Sinkronisasi...',
                    text: 'Mohon tunggu sejenak.',
                    allowOutsideClick: false,
                    didOpen: () => { Swal.showLoading(); }
                });
                document.getElementById(`sync-form-${id}`).submit();
            }
        });
    }

    function confirmDelete(id, name) {
        Swal.fire({
            title: 'Hapus MikroTik?',
            text: `Apakah Anda yakin ingin menghapus router "${name}"? Semua data PPPoE terkait akan terhapus.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#DC2626',
            cancelButtonColor: '#9CA3AF'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById(`delete-form-${id}`).submit();
            }
        });
    }

    function testConnection(id) {
        Swal.fire({
            title: 'Testing Connection...',
            text: 'Menghubungi router MikroTik via API...',
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading(); }
        });

        fetch(`/mikrotik/${id}/test-connection`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Swal.fire('Berhasil', data.message, 'success').then(() => location.reload());
            } else {
                Swal.fire('Gagal', data.message, 'error').then(() => location.reload());
            }
        })
        .catch(() => {
            Swal.fire('Error', 'Gagal menghubungi server', 'error').then(() => location.reload());
        });
    }
</script>
@endpush
@endsection

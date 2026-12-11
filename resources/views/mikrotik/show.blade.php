@extends('layouts.app')

@section('title', 'Detail MikroTik - ' . $mikrotik->nama)

@section('content')
@php
    $stats = $routerStats ?? [
        'total' => $mikrotik->pppoeUsers->count(),
        'active' => $mikrotik->pppoeUsers->where('is_active', true)->count(),
        'offline' => $mikrotik->pppoeUsers->where('is_active', false)->count(),
        'mapped' => $mikrotik->pppoeUsers->whereNotNull('pelanggan_id')->count(),
        'unmapped' => $mikrotik->pppoeUsers->whereNull('pelanggan_id')->count(),
    ];
@endphp

<div class="space-y-6 lg:space-y-7">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-indigo-600 to-blue-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl">
                <i class="fas fa-server"></i>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">{{ $mikrotik->nama }}</h1>
                <div class="flex flex-wrap items-center gap-2 mt-1">
                    <span class="text-xs sm:text-sm font-mono text-gray-600">{{ $mikrotik->ip_address }}:{{ $mikrotik->port }}</span>
                    @if($mikrotik->connection_status === 'online')
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800">
                        <span class="w-1.5 h-1.5 mr-1.5 bg-emerald-500 rounded-full"></span>Online
                    </span>
                    @elseif($mikrotik->connection_status === 'error')
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-red-100 text-red-800" title="{{ $mikrotik->last_error ?? 'Koneksi gagal' }}">
                        <span class="w-1.5 h-1.5 mr-1.5 bg-red-500 rounded-full"></span>Offline / Error
                    </span>
                    @else
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800">
                        <span class="w-1.5 h-1.5 mr-1.5 bg-amber-500 rounded-full"></span>Belum Dites
                    </span>
                    @endif
                    @if($mikrotik->shouldUseSsl())
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <i class="fas fa-lock mr-1"></i>API-SSL
                    </span>
                    @endif
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-mono bg-gray-100 text-gray-700">
                        Isolir: {{ $mikrotik->isolir_profile ?: config('mikrotik.isolir.profile', 'ISOLIR') }}
                    </span>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="button" x-data x-on:click="$dispatch('open-guide-mikrotik', { tab: 'public-ssl' })"
                    class="px-3.5 py-2 text-xs sm:text-sm font-semibold border border-indigo-200 bg-indigo-50 text-indigo-700 rounded-xl hover:bg-indigo-100 transition">
                <i class="fas fa-book-open mr-1.5"></i>Panduan
            </button>
            <a href="{{ route('mikrotik.index') }}"
               class="px-3.5 py-2 text-xs sm:text-sm font-semibold border border-gray-200 bg-white text-gray-700 rounded-xl hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-1.5"></i>Dashboard
            </a>
            <button type="button" onclick="testConnection({{ $mikrotik->id }})"
                    class="px-3.5 py-2 text-xs sm:text-sm font-semibold border border-gray-200 bg-white text-gray-800 rounded-xl hover:bg-gray-50 transition">
                <i class="fas fa-plug mr-1.5 text-indigo-600"></i>Tes Koneksi
            </button>
            <form action="{{ route('mikrotik.sync', $mikrotik->id) }}" method="POST" class="inline" id="syncForm">
                @csrf
                <button type="button" onclick="confirmSync()"
                        class="px-3.5 py-2 text-xs sm:text-sm font-semibold bg-emerald-600 text-white rounded-xl hover:bg-emerald-700 transition shadow-sm">
                    <i class="fas fa-sync mr-1.5"></i>Sync User
                </button>
            </form>
            <a href="{{ route('mikrotik.edit', $mikrotik->id) }}"
               class="px-3.5 py-2 text-xs sm:text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 transition shadow-sm">
                <i class="fas fa-edit mr-1.5"></i>Edit
            </a>
            <form action="{{ route('mikrotik.destroy', $mikrotik->id) }}" method="POST" class="inline" id="deleteForm">
                @csrf
                @method('DELETE')
                <button type="button" onclick="confirmDelete()"
                        class="px-3.5 py-2 text-xs sm:text-sm font-semibold bg-red-600 text-white rounded-xl hover:bg-red-700 transition shadow-sm">
                    <i class="fas fa-trash mr-1.5"></i>Hapus
                </button>
            </form>
        </div>
    </div>

    @if($mikrotik->last_error && $mikrotik->connection_status === 'error')
    <div class="bg-red-50 border border-red-200 rounded-2xl px-4 py-3 text-xs text-red-800 flex items-start gap-2.5">
        <i class="fas fa-exclamation-circle mt-0.5"></i>
        <div>
            <p class="font-bold">Error Koneksi Terakhir:</p>
            <p class="font-mono mt-0.5">{{ $mikrotik->last_error }}</p>
        </div>
    </div>
    @endif

    {{-- 5 Stats Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-gray-500">Total PPPoE</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-gray-500">Online / Aktif</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">{{ number_format($stats['active']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-gray-500">Offline</p>
            <p class="text-2xl font-bold text-gray-600 mt-1">{{ number_format($stats['offline']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-gray-500">Terhubung Pelanggan</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ number_format($stats['mapped']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-gray-500">Belum Terhubung</p>
            <p class="text-2xl font-bold text-orange-600 mt-1">{{ number_format($stats['unmapped']) }}</p>
        </div>
    </div>

    {{-- Main Grid --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
        {{-- Left: PPPoE Users Table --}}
        <div class="xl:col-span-2 bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-gray-100 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-gray-900">Daftar User PPPoE Tersinkronisasi</h2>
                        <p class="text-xs text-gray-500">Status sesi, profile, alamat IP, dan tautan pelanggan (password PPPoE disembunyikan)</p>
                    </div>
                    <a href="{{ route('mikrotik.unmapped', $mikrotik->id) }}" class="text-xs font-semibold text-orange-600 hover:underline">
                        Mapping yang belum terhubung &rarr;
                    </a>
                </div>

                {{-- Filter & Search --}}
                <form method="GET" action="{{ route('mikrotik.show', $mikrotik->id) }}" class="flex flex-col sm:flex-row gap-2">
                    <input type="text" name="search" value="{{ $search ?? request('search') }}"
                           placeholder="Cari username PPPoE, nama pelanggan, profile, atau IP..."
                           class="flex-1 px-3.5 py-2 text-xs sm:text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500">
                    <select name="filter" class="px-3 py-2 text-xs sm:text-sm border border-gray-200 rounded-xl bg-white">
                        @php($curFilter = $filter ?? request('filter', 'all'))
                        <option value="all" {{ $curFilter === 'all' ? 'selected' : '' }}>Semua User</option>
                        <option value="active" {{ $curFilter === 'active' ? 'selected' : '' }}>Online / Aktif</option>
                        <option value="offline" {{ $curFilter === 'offline' ? 'selected' : '' }}>Offline</option>
                        <option value="unmapped" {{ $curFilter === 'unmapped' ? 'selected' : '' }}>Belum Terhubung</option>
                    </select>
                    <button type="submit" class="px-4 py-2 text-xs sm:text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700">
                        Cari
                    </button>
                </form>
            </div>

            {{-- Desktop Table --}}
            <div class="hidden lg:block overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50 border-b border-gray-100">
                        <tr>
                            <th class="px-4 py-3 text-left text-[11px] font-bold text-gray-600 uppercase">Username</th>
                            <th class="px-4 py-3 text-left text-[11px] font-bold text-gray-600 uppercase">Status</th>
                            <th class="px-4 py-3 text-left text-[11px] font-bold text-gray-600 uppercase">Profile</th>
                            <th class="px-4 py-3 text-left text-[11px] font-bold text-gray-600 uppercase">IP / Last Seen</th>
                            <th class="px-4 py-3 text-left text-[11px] font-bold text-gray-600 uppercase">Pelanggan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        @forelse($users as $user)
                        <tr class="hover:bg-indigo-50/30 transition">
                            <td class="px-4 py-3 font-mono text-xs font-bold text-gray-900">{{ $user->username }}</td>
                            <td class="px-4 py-3">
                                @if($user->is_active)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800">Online</span>
                                @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600">Offline</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-gray-700">{{ $user->profile ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <p class="font-mono text-xs text-gray-700">{{ $user->remote_address ?? '-' }}</p>
                                @if($user->last_seen)
                                <p class="text-[11px] text-gray-400">{{ $user->last_seen->diffForHumans() }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($user->pelanggan)
                                <a href="{{ route('pelanggans.show', $user->pelanggan_id) }}"
                                   class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100">
                                    <i class="fas fa-check-circle mr-1"></i>{{ $user->pelanggan->nama }}
                                </a>
                                @else
                                <div class="inline-flex items-center gap-1.5 flex-wrap">
                                    <button type="button"
                                            x-data
                                            x-on:click="$dispatch('open-link-customer', {
                                                id: {{ $user->id }},
                                                username: @js($user->username),
                                                profile: @js($user->profile ?? ''),
                                                actionUrl: @js(route('mikrotik.link-customer', $user->id))
                                            })"
                                            class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 hover:bg-indigo-100">
                                        <i class="fas fa-link mr-1"></i>Tautkan
                                    </button>
                                    <a href="{{ route('mikrotik.create-customer', $user->id) }}"
                                       class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-orange-50 text-orange-700 hover:bg-orange-100">
                                        <i class="fas fa-plus mr-1"></i>Buat Pelanggan
                                    </a>
                                </div>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-gray-400 text-sm">Tidak ada user PPPoE yang cocok.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Mobile Cards --}}
            <div class="lg:hidden divide-y divide-gray-100">
                @forelse($users as $user)
                <div class="p-4 space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-mono font-bold text-gray-900">{{ $user->username }}</span>
                        <span class="px-2 py-0.5 rounded-full font-semibold {{ $user->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' }}">
                            {{ $user->is_active ? 'Online' : 'Offline' }}
                        </span>
                    </div>
                    <p class="text-gray-500 font-mono">Profile: {{ $user->profile ?? '-' }} • IP: {{ $user->remote_address ?? '-' }}</p>
                    <div>
                        @if($user->pelanggan)
                        <a href="{{ route('pelanggans.show', $user->pelanggan_id) }}" class="text-blue-700 font-semibold">{{ $user->pelanggan->nama }}</a>
                        @else
                        <div class="flex items-center gap-3">
                            <button type="button"
                                    x-data
                                    x-on:click="$dispatch('open-link-customer', {
                                        id: {{ $user->id }},
                                        username: @js($user->username),
                                        profile: @js($user->profile ?? ''),
                                        actionUrl: @js(route('mikrotik.link-customer', $user->id))
                                    })"
                                    class="text-indigo-700 font-semibold">
                                <i class="fas fa-link mr-1"></i>Tautkan
                            </button>
                            <a href="{{ route('mikrotik.create-customer', $user->id) }}" class="text-orange-600 font-semibold">+ Buat Pelanggan</a>
                        </div>
                        @endif
                    </div>
                </div>
                @empty
                <div class="p-6 text-center text-gray-400 text-xs">Tidak ada user PPPoE.</div>
                @endforelse
            </div>

            @if($users->hasPages())
            <div class="px-5 py-3 border-t border-gray-100">
                {{ $users->links() }}
            </div>
            @endif
        </div>

        {{-- Right Sidebar: Info & Recent Isolir Logs --}}
        <aside class="space-y-6">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-3 text-xs">
                <h2 class="text-sm font-bold text-gray-900">Info Teknis Router</h2>
                <div class="space-y-2">
                    <div class="flex justify-between py-1 border-b border-gray-100">
                        <span class="text-gray-500">Lokasi</span>
                        <span class="font-semibold text-gray-900">{{ $mikrotik->location ?: '-' }}</span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-gray-100">
                        <span class="text-gray-500">RouterOS</span>
                        <span class="font-mono font-semibold text-gray-900">{{ $mikrotik->routeros_version ?: '-' }}</span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-gray-100">
                        <span class="text-gray-500">Enkripsi API</span>
                        <span class="font-semibold {{ $mikrotik->shouldUseSsl() ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ $mikrotik->shouldUseSsl() ? 'API-SSL (TLS)' : 'Plain TCP' }}
                        </span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-gray-100">
                        <span class="text-gray-500">Profile Isolir</span>
                        <span class="font-mono font-semibold text-gray-900">{{ $mikrotik->isolir_profile ?: config('mikrotik.isolir.profile', 'ISOLIR') }}</span>
                    </div>
                    <div class="flex justify-between py-1">
                        <span class="text-gray-500">Terakhir Terhubung</span>
                        <span class="font-semibold text-gray-900">{{ $mikrotik->last_connected_at ? $mikrotik->last_connected_at->diffForHumans() : 'Belum pernah' }}</span>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
                <h2 class="text-sm font-bold text-gray-900 mb-3">Riwayat Isolir Router Ini</h2>
                @if(isset($recentIsolirLogs) && $recentIsolirLogs->count() > 0)
                <div class="space-y-2">
                    @foreach($recentIsolirLogs as $log)
                    <div class="p-2.5 rounded-xl bg-gray-50 border border-gray-100 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-gray-900 truncate">{{ $log->pelanggan->nama ?? $log->pppoe_username }}</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $log->action === 'isolate' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">
                                {{ $log->action === 'isolate' ? 'Isolir' : 'Unisolir' }}
                            </span>
                        </div>
                        <p class="text-[11px] text-gray-500 mt-1">{{ $log->status }} • {{ $log->created_at?->diffForHumans() }}</p>
                    </div>
                    @endforeach
                </div>
                @else
                <p class="text-xs text-gray-400 text-center py-4">Belum ada log isolir pada router ini.</p>
                @endif
            </div>
        </aside>
    </div>
</div>

@include('mikrotik.partials.guide-modal')
@include('mikrotik.partials.link-customer-modal')

@push('scripts')
<script>
    function confirmSync() {
        Swal.fire({
            title: 'Sinkronisasi Data?',
            text: 'Tarik data PPPoE dan Sesi Aktif dari router ini?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Sinkron Sekarang',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#16A34A'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('syncForm').submit();
            }
        });
    }

    function confirmDelete() {
        Swal.fire({
            title: 'Hapus MikroTik?',
            text: 'Semua data PPPoE terkait router ini akan terhapus.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#DC2626'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('deleteForm').submit();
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
        .then(r => r.json())
        .then(data => {
            Swal.fire(data.success ? 'Berhasil' : 'Gagal', data.message, data.success ? 'success' : 'error')
                .then(() => location.reload());
        })
        .catch(() => Swal.fire('Error', 'Gagal menghubungi server', 'error'));
    }
</script>
@endpush
@endsection

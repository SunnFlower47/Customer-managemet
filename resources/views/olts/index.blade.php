@extends('layouts.app')

@section('title', 'Daftar OLT')

@section('content')
<div class="space-y-6 lg:space-y-8">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-indigo-600 to-purple-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-server"></i>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Manajemen OLT</h1>
                <p class="mt-0.5 text-xs sm:text-sm text-gray-500">Monitoring perangkat Optical Line Terminal (OLT), profil MIB, dan status PON</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" x-data x-on:click="$dispatch('open-guide-olt', { tab: 'basics' })"
                    class="px-4 py-2.5 bg-indigo-50 border border-indigo-200 text-indigo-700 rounded-xl text-sm font-semibold hover:bg-indigo-100 transition">
                <i class="fas fa-book-open mr-2"></i>Panduan OLT
            </button>
            @can('manage-olt')
            <a href="{{ route('olts.create') }}"
               class="px-4 py-2.5 bg-indigo-600 text-white rounded-xl text-sm font-semibold hover:bg-indigo-700 shadow-sm transition">
                <i class="fas fa-plus mr-2"></i>Tambah OLT
            </a>
            @endcan
        </div>
    </div>

    {{-- Ringkasan Panduan Cepat untuk Pemula --}}
    <div class="bg-gradient-to-r from-indigo-50 via-blue-50 to-purple-50 border border-indigo-200 rounded-2xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center flex-shrink-0 mt-0.5">
                <i class="fas fa-lightbulb"></i>
            </div>
            <div class="text-xs text-indigo-950 leading-relaxed">
                <p class="font-bold text-sm text-indigo-950">Baru pertama kali menyambungkan OLT? Tenang, tidak perlu atur OID!</p>
                <p class="text-indigo-900 mt-0.5">
                    Cukup <strong>3 langkah</strong>: (1) Aktifkan <strong>SNMPv2c Read-Only</strong> di OLT &amp; catat IP + Community → (2) Input lewat tombol <strong>Tambah OLT</strong> (biarkan Profil <em>Auto-detect</em>) → (3) Jalankan verifikasi read-only.
                    <em>Catatan:</em> Untuk baca OLT lokal asli, aplikasi harus 1 jaringan dengan OLT (<strong>VPS + VPN MikroTik</strong> atau <strong>Server Lokal + Cloudflare Tunnel</strong>).
                </p>
            </div>
        </div>
        <button type="button" x-data x-on:click="$dispatch('open-guide-olt', { tab: 'basics' })"
                class="px-3.5 py-2 text-xs font-bold bg-white border border-indigo-200 text-indigo-700 rounded-xl hover:bg-indigo-100 whitespace-nowrap transition self-start md:self-center">
            Buka Panduan Lengkap &rarr;
        </button>
    </div>

    {{-- Statistics Cards --}}
    @php
        $uptimePct = $stats['total'] > 0 ? round(($stats['online'] / $stats['total']) * 100, 1) : 0;
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total OLT</p>
                <div class="w-10 h-10 bg-indigo-50 rounded-xl flex items-center justify-center">
                    <i class="fas fa-server text-indigo-600"></i>
                </div>
            </div>
            <p class="text-3xl font-bold text-gray-900">{{ $stats['total'] }}</p>
            <p class="text-xs text-gray-400 mt-1">Perangkat terdaftar</p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Online</p>
                <div class="w-10 h-10 bg-emerald-50 rounded-xl flex items-center justify-center">
                    <i class="fas fa-check-circle text-emerald-600"></i>
                </div>
            </div>
            <p class="text-3xl font-bold text-emerald-600">{{ $stats['online'] }}</p>
            <div class="mt-2">
                <div class="flex items-center justify-between text-[11px] text-gray-500 mb-1">
                    <span>Ketersediaan</span>
                    <span class="font-semibold text-emerald-700">{{ $uptimePct }}%</span>
                </div>
                <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden">
                    <div class="h-full bg-emerald-500 rounded-full" style="width: {{ $uptimePct }}%"></div>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Offline</p>
                <div class="w-10 h-10 bg-gray-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-power-off text-gray-600"></i>
                </div>
            </div>
            <p class="text-3xl font-bold text-gray-700">{{ $stats['offline'] }}</p>
            <p class="text-xs text-gray-400 mt-1">Perlu pengecekan jalur</p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Error</p>
                <div class="w-10 h-10 bg-red-50 rounded-xl flex items-center justify-center">
                    <i class="fas fa-exclamation-triangle text-red-600"></i>
                </div>
            </div>
            <p class="text-3xl font-bold text-red-600">{{ $stats['error'] }}</p>
            <p class="text-xs text-gray-400 mt-1">Gagal koneksi / timeout</p>
        </div>
    </div>

    {{-- Filters --}}
    <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
        <form method="GET" action="{{ route('olts.index') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                    <i class="fas fa-search mr-1 text-gray-400"></i>Cari OLT
                </label>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Kode, nama, atau IP address..."
                       class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                    <i class="fas fa-signal mr-1 text-gray-400"></i>Status
                </label>
                <select name="status"
                        class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="">Semua Status</option>
                    <option value="online" {{ request('status') === 'online' ? 'selected' : '' }}>Online</option>
                    <option value="offline" {{ request('status') === 'offline' ? 'selected' : '' }}>Offline</option>
                    <option value="error" {{ request('status') === 'error' ? 'selected' : '' }}>Error</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                    <i class="fas fa-tag mr-1 text-gray-400"></i>Vendor
                </label>
                <select name="vendor"
                        class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="">Semua Vendor</option>
                    @foreach($supportedVendors as $vendor => $info)
                    <option value="{{ $vendor }}" {{ request('vendor') === $vendor ? 'selected' : '' }}>{{ strtoupper($vendor) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2.5 text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 transition">
                    <i class="fas fa-filter mr-1.5"></i>Terapkan
                </button>
                <a href="{{ route('olts.index') }}"
                   class="px-4 py-2.5 text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50 transition"
                   title="Reset Filter">
                    <i class="fas fa-redo"></i>
                </a>
            </div>
        </form>
    </div>

    {{-- OLT Table & Mobile Cards --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="hidden lg:block overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gradient-to-r from-indigo-600 to-purple-600 text-white">
                    <tr>
                        <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wider">Perangkat OLT</th>
                        <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wider">Alamat &amp; Protokol</th>
                        <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wider">Vendor / Profil Driver</th>
                        <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wider">Status</th>
                        <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wider">ONU / Port</th>
                        <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wider">Terakhir Dicek</th>
                        <th class="px-4 py-3.5 text-right text-xs font-bold uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($olts as $olt)
                    @php($oltCap = \App\Services\OltDriverFactory::capabilitiesFor($olt))
                    <tr class="hover:bg-indigo-50/40 transition">
                        <td class="px-4 py-3.5">
                            <a href="{{ route('olts.show', $olt) }}" class="text-sm font-bold text-gray-900 hover:text-indigo-600 transition">
                                {{ $olt->nama }}
                            </a>
                            <p class="text-xs font-mono text-gray-500">{{ $olt->kode_olt }}</p>
                            @if($olt->alamat)
                            <p class="text-[11px] text-gray-400 truncate max-w-xs mt-0.5">{{ Str::limit($olt->alamat, 42) }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3.5">
                            <p class="text-sm font-mono font-semibold text-gray-900">{{ $olt->ip_address }}<span class="text-gray-400">:{{ $olt->port ?? 161 }}</span></p>
                            <span class="inline-flex items-center mt-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700 uppercase">
                                {{ $olt->connection_type ?? 'snmp' }}
                                @if(($olt->connection_type ?? 'snmp') === 'snmp') v{{ $olt->snmp_version ?? '2c' }} @endif
                            </span>
                        </td>
                        <td class="px-4 py-3.5">
                            <p class="text-xs font-semibold text-gray-800">{{ $olt->vendor ?? 'Generic' }} / {{ $olt->model ?? '-' }}</p>
                            <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold {{ $oltCap->limited ? 'bg-amber-100 text-amber-800' : ($oltCap->experimental ? 'bg-yellow-100 text-yellow-800' : 'bg-indigo-100 text-indigo-800') }}">
                                    {{ $oltCap->modeLabel() }}
                                </span>
                                @if($oltCap->profileId)
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono bg-blue-50 text-blue-700 border border-blue-100">
                                    {{ $oltCap->profileId }}
                                </span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3.5">
                            @if($olt->status === 'online')
                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 mr-1.5"></span>Online
                            </span>
                            @elseif($olt->status === 'offline')
                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-gray-100 text-gray-700 border border-gray-200">
                                <span class="w-2 h-2 rounded-full bg-gray-400 mr-1.5"></span>Offline
                            </span>
                            @else
                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-red-100 text-red-800 border border-red-200">
                                <span class="w-2 h-2 rounded-full bg-red-500 mr-1.5"></span>Error
                            </span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5">
                            <p class="text-sm font-semibold text-gray-900">{{ $olt->onus_count ?? $olt->onu_terhubung ?? 0 }} ONU</p>
                            <p class="text-xs text-gray-500">{{ $olt->ports_terpakai ?? 0 }}/{{ $olt->total_ports ?? 0 }} Port</p>
                        </td>
                        <td class="px-4 py-3.5">
                            @if($olt->last_checked_at)
                            <p class="text-xs text-gray-600">{{ $olt->last_checked_at->diffForHumans() }}</p>
                            @else
                            <p class="text-xs text-gray-400">Belum pernah</p>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('olts.show', $olt) }}"
                                   class="px-2.5 py-1.5 text-xs font-semibold bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 transition"
                                   title="Detail OLT">
                                    <i class="fas fa-eye mr-1"></i>Detail
                                </a>
                                @can('manage-olt')
                                <a href="{{ route('olts.edit', $olt) }}"
                                   class="px-2.5 py-1.5 text-xs font-semibold bg-amber-50 text-amber-700 rounded-lg hover:bg-amber-100 transition"
                                   title="Edit OLT">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('olts.destroy', $olt) }}" method="POST" class="inline delete-form"
                                      data-message="Yakin ingin menghapus OLT ini? Semua ONU yang terhubung akan terpengaruh.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="px-2.5 py-1.5 text-xs font-semibold bg-red-50 text-red-600 rounded-lg hover:bg-red-100 transition"
                                            title="Hapus OLT">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-14 text-center">
                            <div class="max-w-md mx-auto">
                                <div class="w-16 h-16 mx-auto rounded-2xl bg-indigo-50 text-indigo-500 flex items-center justify-center text-3xl mb-3">
                                    <i class="fas fa-server"></i>
                                </div>
                                <p class="text-base font-bold text-gray-800">Belum ada perangkat OLT terdaftar</p>
                                <p class="text-xs text-gray-500 mt-1">Tambahkan OLT pertama Anda untuk mulai memantau status port PON, sinyal ONU, dan kesehatan perangkat.</p>
                                <div class="flex items-center justify-center gap-2 mt-4">
                                    <button type="button" x-data x-on:click="$dispatch('open-guide-olt', { tab: 'form' })"
                                            class="px-4 py-2 text-xs font-semibold border border-indigo-200 bg-indigo-50 text-indigo-700 rounded-xl hover:bg-indigo-100 transition">
                                        <i class="fas fa-book-open mr-1.5"></i>Baca Panduan
                                    </button>
                                    @can('manage-olt')
                                    <a href="{{ route('olts.create') }}"
                                       class="px-4 py-2 text-xs font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 transition">
                                        <i class="fas fa-plus mr-1.5"></i>Tambah OLT
                                    </a>
                                    @endcan
                                </div>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Mobile Cards --}}
        <div class="lg:hidden divide-y divide-gray-100">
            @forelse($olts as $olt)
            @php($oltCap = \App\Services\OltDriverFactory::capabilitiesFor($olt))
            <div class="p-4 space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <a href="{{ route('olts.show', $olt) }}" class="text-sm font-bold text-gray-900">{{ $olt->nama }}</a>
                        <p class="text-xs font-mono text-gray-500">{{ $olt->kode_olt }} • {{ $olt->ip_address }}:{{ $olt->port ?? 161 }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-semibold {{ $olt->status === 'online' ? 'bg-emerald-100 text-emerald-800' : ($olt->status === 'offline' ? 'bg-gray-100 text-gray-700' : 'bg-red-100 text-red-800') }}">
                        {{ ucfirst($olt->status ?? 'unknown') }}
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-semibold">{{ $olt->vendor ?? 'Generic' }} {{ $olt->model ?? '' }}</span>
                    <span class="px-2 py-0.5 rounded font-semibold {{ $oltCap->limited ? 'bg-amber-100 text-amber-800' : ($oltCap->experimental ? 'bg-yellow-100 text-yellow-800' : 'bg-indigo-100 text-indigo-800') }}">
                        {{ $oltCap->modeLabel() }}
                    </span>
                    <span class="text-gray-500">{{ $olt->onus_count ?? $olt->onu_terhubung ?? 0 }} ONU</span>
                </div>
                <div class="flex items-center gap-2 pt-1">
                    <a href="{{ route('olts.show', $olt) }}" class="flex-1 text-center px-3 py-2 text-xs font-semibold bg-blue-50 text-blue-700 rounded-xl">Detail</a>
                    @can('manage-olt')
                    <a href="{{ route('olts.edit', $olt) }}" class="flex-1 text-center px-3 py-2 text-xs font-semibold bg-amber-50 text-amber-700 rounded-xl">Edit</a>
                    @endcan
                </div>
            </div>
            @empty
            <div class="p-8 text-center text-gray-500 text-sm">Belum ada OLT ditemukan.</div>
            @endforelse
        </div>

        @if(method_exists($olts, 'hasPages') && $olts->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $olts->links() }}
        </div>
        @endif
    </div>
</div>

@include('olts.partials.guide-modal')
@endsection

@extends('layouts.app')

@section('title', 'Daftar ONU')

@section('content')
@php
    $compactControl = 'w-full px-3 py-2 text-xs font-medium border border-gray-200 rounded-xl bg-white text-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500';
    $thresholdGood = $thresholds['good'];
    $thresholdWarning = $thresholds['warning'];
    $baseQuery = request()->except(['page']);
    $hasActiveFilters = request()->filled('source')
        || request()->filled('olt_id')
        || request()->filled('status')
        || request()->filled('mapping')
        || request()->filled('search')
        || request()->filled('card')
        || request()->filled('port');
@endphp

<div class="space-y-5" x-data="{ showThresholdModal: false, showAdvancedFilters: {{ $hasActiveFilters ? 'true' : 'false' }}, warning: {{ $thresholdWarning }}, good: {{ $thresholdGood }} }">
    @if($onus->isEmpty() && !$hasActiveFilters)
    <div class="bg-blue-50 border border-blue-200 px-4 py-3 rounded-2xl flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-start gap-3">
            <i class="fas fa-info-circle text-blue-600 mt-0.5"></i>
            <div class="text-xs text-blue-900">
                <p class="font-semibold">Belum ada data ONU/ONT tersinkronisasi</p>
                <p class="text-blue-700 mt-0.5">Jalankan <strong>Sync GenieACS</strong> (untuk remote ONT/WiFi) atau <strong>Sinkron OLT</strong> dari menu Daftar OLT.</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('olts.index') }}" class="px-3 py-1.5 rounded-xl bg-white border border-blue-200 text-blue-700 text-xs font-semibold hover:bg-blue-100 transition">
                <i class="fas fa-server mr-1"></i>Daftar OLT
            </a>
            <a href="{{ route('settings.index') }}#genieacs" class="px-3 py-1.5 rounded-xl bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700 transition">
                <i class="fas fa-wifi mr-1"></i>Pengaturan GenieACS
            </a>
        </div>
    </div>
    @endif

    <!-- Compact Header -->
    <div class="page-header">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 sm:w-12 sm:h-12 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-2xl flex items-center justify-center shadow text-white text-lg">
                <i class="fas fa-sitemap"></i>
            </div>
            <div>
                <h1 class="page-header__title text-slate-900">All ONUs</h1>
                <p class="text-xs text-gray-500">Monitoring fiber OLT &amp; remote WiFi/ONT via GenieACS dalam satu daftar.</p>
            </div>
        </div>
        <div class="page-header__actions flex flex-wrap gap-2">
            @can('manage-genieacs')
            <form method="POST" action="{{ route('onus.genieacs.sync') }}">
                @csrf
                <button type="submit" class="btn-primary text-xs px-3.5 py-2">
                    <i class="fas fa-sync mr-1.5"></i>Sync GenieACS
                    @if(!empty($genieAcsEnv['mock_mode']))
                        <span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-white/20">MOCK</span>
                    @endif
                </button>
            </form>
            @endcan
            <button type="button" @click="showThresholdModal = true" class="btn-secondary text-xs px-3 py-2">
                <i class="fas fa-wave-square mr-1.5"></i>Batas dBm
            </button>
            @can('manage-onu')
            <a href="{{ route('onus.register') }}" class="btn-secondary text-xs px-3 py-2"><i class="fas fa-plus mr-1.5"></i>Register ONU</a>
            @endcan
        </div>
    </div>

    <!-- Single Compact KPI + Signal Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="app-card !p-3.5">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Total ONU</p>
            <div class="flex items-baseline justify-between mt-1">
                <p class="text-xl font-bold text-gray-900">{{ $stats['total'] }}</p>
                <span class="text-[11px] text-emerald-600 font-semibold">{{ $stats['online'] }} online</span>
            </div>
        </div>
        <div class="app-card !p-3.5">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Offline / LOS</p>
            <div class="flex items-baseline justify-between mt-1">
                <p class="text-xl font-bold text-gray-700">{{ $stats['offline'] }}</p>
                <span class="text-[11px] text-rose-600 font-semibold">{{ $signalStats['los'] }} LOS</span>
            </div>
        </div>
        <div class="app-card !p-3.5">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">GenieACS</p>
            <div class="flex items-baseline justify-between mt-1">
                <p class="text-xl font-bold text-blue-600">{{ $stats['genieacs'] ?? 0 }}</p>
                <span class="text-[11px] text-indigo-600 font-semibold">{{ $stats['hybrid'] ?? 0 }} hybrid</span>
            </div>
        </div>
        <div class="app-card !p-3.5">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Belum Tertaut</p>
            <div class="flex items-baseline justify-between mt-1">
                <p class="text-xl font-bold text-amber-600">{{ $stats['unmapped'] ?? 0 }}</p>
                <a href="{{ route('onus.index', array_merge($baseQuery, ['mapping' => 'unmapped'])) }}" class="text-[11px] text-blue-600 hover:underline font-semibold">Lihat</a>
            </div>
        </div>
        <div class="app-card !p-3.5 col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Kualitas Signal</p>
                <button type="button" @click="showThresholdModal = true" class="text-[10px] text-blue-600 hover:underline font-semibold">Atur</button>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 mt-1.5 text-[11px] font-semibold">
                <span class="px-2 py-0.5 rounded-md bg-green-50 text-green-700" title="≥ {{ $thresholdGood }} dBm">G: {{ $signalStats['good'] }}</span>
                <span class="px-2 py-0.5 rounded-md bg-yellow-50 text-yellow-700" title="{{ $thresholdWarning }} s/d {{ $thresholdGood }} dBm">W: {{ $signalStats['warning'] }}</span>
                <span class="px-2 py-0.5 rounded-md bg-red-50 text-red-700" title="< {{ $thresholdWarning }} dBm">C: {{ $signalStats['critical'] }}</span>
            </div>
        </div>
    </div>

    <!-- Compact Single-Toolbar Filter Card -->
    <div class="app-card !p-3.5 space-y-2.5">
        <form method="GET" action="{{ route('onus.index') }}" class="space-y-2.5">
            <input type="hidden" name="signal_good" value="{{ $thresholdGood }}">
            <input type="hidden" name="signal_warning" value="{{ $thresholdWarning }}">

            <div class="flex flex-col lg:flex-row items-stretch lg:items-center gap-2">
                <div class="relative flex-1 min-w-[200px]">
                    <i class="fas fa-search text-gray-400 text-xs absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text" name="search" value="{{ request('search') }}"
                        class="{{ $compactControl }} pl-8"
                        placeholder="Cari SN, PPPoE, SSID WiFi, atau nama pelanggan...">
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 lg:flex items-center gap-2">
                    <select name="source" class="{{ $compactControl }} lg:w-36" aria-label="Sumber Data">
                        <option value="">Sumber: Semua</option>
                        <option value="hybrid" {{ request('source') === 'hybrid' ? 'selected' : '' }}>Hybrid OLT+ACS</option>
                        <option value="genieacs" {{ request('source') === 'genieacs' ? 'selected' : '' }}>GenieACS Saja</option>
                        <option value="olt" {{ request('source') === 'olt' ? 'selected' : '' }}>OLT Saja</option>
                    </select>

                    <select name="olt_id" class="{{ $compactControl }} lg:w-40" aria-label="OLT">
                        <option value="">OLT: Semua</option>
                        @foreach($olts as $item)
                        <option value="{{ $item->id }}" {{ request('olt_id') == $item->id ? 'selected' : '' }}>{{ $item->nama }}</option>
                        @endforeach
                    </select>

                    <select name="status" class="{{ $compactControl }} lg:w-32" aria-label="Status">
                        <option value="">Status: Semua</option>
                        @foreach(['online','offline','los','dying_gasp'] as $status)
                        <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ ucfirst(str_replace('_',' ', $status)) }}</option>
                        @endforeach
                    </select>

                    <select name="mapping" class="{{ $compactControl }} lg:w-36" aria-label="Tautan Pelanggan">
                        <option value="">Tautan: Semua</option>
                        <option value="mapped" {{ request('mapping') === 'mapped' ? 'selected' : '' }}>Sudah Tertaut</option>
                        <option value="unmapped" {{ request('mapping') === 'unmapped' ? 'selected' : '' }}>Belum Tertaut</option>
                    </select>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition">
                        <i class="fas fa-filter mr-1"></i>Terapkan
                    </button>
                    @if($hasActiveFilters)
                    <a href="{{ route('onus.index', ['signal_good' => $thresholdGood, 'signal_warning' => $thresholdWarning]) }}" class="px-3 py-2 rounded-xl border border-gray-200 text-gray-600 hover:bg-gray-50 text-xs font-semibold transition" title="Reset filter">
                        <i class="fas fa-times"></i>
                    </a>
                    @endif
                </div>
            </div>

            <!-- Inline Quick Pills -->
            <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-gray-100 text-[11px] font-semibold">
                <span class="text-gray-400 mr-1">Cepat:</span>
                <a href="{{ route('onus.index', ['signal_good' => $thresholdGood, 'signal_warning' => $thresholdWarning]) }}"
                    class="px-2.5 py-1 rounded-lg border transition {{ !$hasActiveFilters ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}">
                    Semua
                </a>
                <a href="{{ route('onus.index', array_merge($baseQuery, ['status' => 'online'])) }}"
                    class="px-2.5 py-1 rounded-lg border transition {{ request('status') === 'online' ? 'border-green-500 bg-green-50 text-green-700' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}">
                    <i class="fas fa-circle text-green-500 text-[8px] mr-1"></i>Online
                </a>
                <a href="{{ route('onus.index', array_merge($baseQuery, ['status' => 'offline'])) }}"
                    class="px-2.5 py-1 rounded-lg border transition {{ request('status') === 'offline' ? 'border-gray-500 bg-gray-100 text-gray-700' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}">
                    <i class="fas fa-circle text-gray-400 text-[8px] mr-1"></i>Offline
                </a>
                <a href="{{ route('onus.index', array_merge($baseQuery, ['status' => 'los'])) }}"
                    class="px-2.5 py-1 rounded-lg border transition {{ request('status') === 'los' ? 'border-rose-500 bg-rose-50 text-rose-700' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}">
                    <i class="fas fa-bolt text-rose-500 mr-1"></i>LOS
                </a>
                <a href="{{ route('onus.index', array_merge($baseQuery, ['status' => 'dying_gasp'])) }}"
                    class="px-2.5 py-1 rounded-lg border transition {{ request('status') === 'dying_gasp' ? 'border-yellow-500 bg-yellow-50 text-yellow-700' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}">
                    <i class="fas fa-heartbeat text-yellow-500 mr-1"></i>Dying Gasp
                </a>
                <a href="{{ route('onus.index', array_merge($baseQuery, ['source' => 'genieacs'])) }}"
                    class="px-2.5 py-1 rounded-lg border transition {{ request('source') === 'genieacs' ? 'border-sky-500 bg-sky-50 text-sky-700' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}">
                    <i class="fas fa-wifi text-sky-500 mr-1"></i>GenieACS
                </a>
                <a href="{{ route('onus.index', array_merge($baseQuery, ['mapping' => 'unmapped'])) }}"
                    class="px-2.5 py-1 rounded-lg border transition {{ request('mapping') === 'unmapped' ? 'border-amber-500 bg-amber-50 text-amber-700' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}">
                    <i class="fas fa-unlink text-amber-500 mr-1"></i>Belum Tertaut
                </a>
            </div>
        </form>
    </div>

    <!-- ONU Table -->
    <div class="app-card !p-0 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr class="text-left text-[11px] font-semibold text-gray-500 uppercase tracking-wide">
                        <th class="px-4 py-3">Sumber / OLT</th>
                        <th class="px-4 py-3">Pelanggan &amp; WiFi</th>
                        <th class="px-4 py-3">PPPoE / Serial</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Signal</th>
                        <th class="px-4 py-3">Last Inform</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($onus as $onu)
                    @php
                        $rxVal = $onu->rx_power ?? $onu->acs_rx_power;
                        $signalLabel = 'N/A';
                        $signalClass = 'text-gray-500 bg-gray-50 border border-gray-200';
                        if (!is_null($rxVal)) {
                            if ($rxVal >= $thresholdGood) {
                                $signalLabel = 'Good';
                                $signalClass = 'text-green-700 bg-green-50 border border-green-200';
                            } elseif ($rxVal >= $thresholdWarning) {
                                $signalLabel = 'Warning';
                                $signalClass = 'text-yellow-700 bg-yellow-50 border border-yellow-200';
                            } else {
                                $signalLabel = 'Critical';
                                $signalClass = 'text-red-700 bg-red-50 border border-red-200';
                            }
                        }
                        $acsOnlineRow = $onu->isAcsOnline($genieAcsEffective['online_threshold_minutes'] ?? 15);
                    @endphp
                    <tr class="hover:bg-blue-50/40 transition">
                        <td class="px-4 py-3 text-xs text-gray-600">
                            @if($onu->olt)
                                <p class="font-semibold text-gray-900">{{ $onu->olt->nama }}</p>
                                <p class="text-[11px] text-gray-500">PON {{ $onu->card ?? '-' }}/{{ $onu->port ?? '-' }}</p>
                            @else
                                <p class="font-semibold text-blue-700">Standalone GenieACS</p>
                                <p class="text-[11px] text-gray-400">{{ $onu->acs_product_class ?: ($onu->model ?? 'TR-069 ONT') }}</p>
                            @endif
                            <div class="mt-1">
                                @if($onu->source === 'hybrid')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-800">Hybrid OLT+ACS</span>
                                @elseif($onu->source === 'genieacs')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-sky-100 text-sky-800">GenieACS</span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700">OLT</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @if($onu->pelanggan)
                                <p class="text-sm font-semibold text-gray-900">{{ $onu->pelanggan->nama }}</p>
                                <p class="text-[11px] text-gray-400">{{ $onu->nama && $onu->nama !== $onu->pelanggan->nama ? $onu->nama : ($onu->odp?->nama ?? '') }}</p>
                            @else
                                <p class="text-sm font-semibold text-gray-800">{{ $onu->nama ?? $onu->serial_number }}</p>
                                <p class="text-[11px] text-amber-600 font-medium">Belum tertaut pelanggan</p>
                            @endif
                            @if($onu->acs_ssid_24)
                                <p class="text-[11px] text-gray-500 mt-0.5">
                                    <i class="fas fa-wifi text-blue-500 mr-1"></i>{{ $onu->acs_ssid_24 }}
                                    <span class="text-gray-400">· {{ $onu->acs_connected_hosts_count }} client</span>
                                </p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            <p class="font-medium text-gray-800">{{ $onu->acs_pppoe_username ?? $onu->pelanggan?->pppoe ?? $onu->services->first()?->pppoe_username ?? '-' }}</p>
                            <p class="font-mono text-[11px] text-gray-400">{{ $onu->serial_number }}</p>
                        </td>
                        <td class="px-4 py-3">
                            <span class="badge {{ $onu->status === 'online' ? 'badge-success' : ($onu->status === 'offline' ? 'badge-muted' : 'badge-danger') }}">
                                {{ ucfirst(str_replace('_', ' ', $onu->status)) }}
                            </span>
                            @if($onu->hasGenieAcs())
                                <p class="text-[10px] mt-1 font-semibold {{ $acsOnlineRow ? 'text-emerald-600' : 'text-gray-400' }}">
                                    ACS: {{ $acsOnlineRow ? 'Online' : 'Idle' }}
                                </p>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold {{ $signalClass }}">
                                <span>{{ $rxVal !== null ? $rxVal . ' dBm' : 'N/A' }}</span>
                                @if($rxVal !== null)
                                    <span class="text-[10px] uppercase opacity-80">{{ $signalLabel }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">{{ optional($onu->acs_last_inform_at ?? $onu->last_online_at)->diffForHumans() ?? '-' }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('onus.show', $onu) }}" class="inline-flex items-center px-3 py-1.5 rounded-xl border border-gray-200 bg-white hover:bg-blue-50 hover:border-blue-300 hover:text-blue-700 text-xs font-semibold text-gray-700 transition">
                                <i class="fas fa-sliders-h mr-1.5"></i>Setting
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-sm text-gray-400">Tidak ada data ONU yang sesuai filter.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($onus->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $onus->links() }}
        </div>
        @endif
    </div>

    <!-- Signal Threshold Modal -->
    <div x-show="showThresholdModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4">
        <div class="bg-white rounded-2xl w-full max-w-xl shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <div>
                    <p class="text-xs uppercase tracking-wide text-blue-500 font-semibold">Signal Filter</p>
                    <h3 class="text-base font-semibold text-gray-900">Atur Batas dBm</h3>
                </div>
                <button @click="showThresholdModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <form method="GET" action="{{ route('onus.index') }}" class="px-5 py-4 space-y-5">
                @foreach(request()->except(['signal_good','signal_warning','page']) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="space-y-2">
                    <label class="text-xs font-semibold text-gray-600">Critical / Warning Threshold</label>
                    <input type="range" min="-35" max="-20" step="0.5" x-model="warning" class="w-full">
                    <p class="text-xs text-gray-500">Warning dimulai dari <span class="font-semibold text-yellow-600" x-text="warning + ' dBm'"></span></p>
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold text-gray-600">Warning / Good Threshold</label>
                    <input type="range" min="-30" max="-15" step="0.5" x-model="good" class="w-full">
                    <p class="text-xs text-gray-500">Good dimulai dari <span class="font-semibold text-green-600" x-text="good + ' dBm'"></span></p>
                </div>
                <div class="grid grid-cols-3 gap-3 text-xs">
                    <div class="border rounded-xl p-2.5 text-center">
                        <p class="text-gray-400 uppercase">Good</p>
                        <p class="text-green-600 font-semibold mt-0.5" x-text="'≥ ' + good + ' dBm'"></p>
                    </div>
                    <div class="border rounded-xl p-2.5 text-center">
                        <p class="text-gray-400 uppercase">Warning</p>
                        <p class="text-yellow-600 font-semibold mt-0.5" x-text="warning + ' s/d ' + good + ' dBm'"></p>
                    </div>
                    <div class="border rounded-xl p-2.5 text-center">
                        <p class="text-gray-400 uppercase">Critical</p>
                        <p class="text-red-600 font-semibold mt-0.5" x-text="'< ' + warning + ' dBm'"></p>
                    </div>
                </div>
                <input type="hidden" name="signal_warning" :value="warning">
                <input type="hidden" name="signal_good" :value="good">
                <div class="flex justify-between items-center pt-3 border-t border-gray-100">
                    <button type="button" class="text-xs text-gray-500 hover:text-gray-700" @click="warning = {{ $thresholdWarning }}; good = {{ $thresholdGood }}">Reset Default</button>
                    <div class="flex gap-2">
                        <button type="button" class="btn-secondary text-xs" @click="showThresholdModal = false">Batal</button>
                        <button type="submit" class="btn-primary text-xs">Terapkan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Detail OLT - ' . $olt->nama)

@section('content')
<div class="space-y-6 lg:space-y-8">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-indigo-600 to-purple-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-server"></i>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">{{ $olt->nama }}</h1>
                <p class="mt-0.5 text-xs sm:text-sm text-gray-500 font-mono">
                    {{ $olt->kode_olt }} • {{ $olt->ip_address }}:{{ $olt->port ?? 161 }}
                </p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" x-data x-on:click="$dispatch('open-guide-olt', { tab: 'verify' })"
                    class="px-3.5 py-2 bg-indigo-50 border border-indigo-200 rounded-xl text-xs sm:text-sm font-semibold text-indigo-700 hover:bg-indigo-100 transition">
                <i class="fas fa-book-open mr-1.5"></i>Panduan
            </button>
            <a href="{{ route('olts.index') }}"
               class="px-3.5 py-2 bg-white border border-gray-200 rounded-xl text-xs sm:text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-1.5"></i>Kembali
            </a>
            @can('view-olt')
            <form method="POST" action="{{ route('olts.test-connection', $olt) }}" class="inline">
                @csrf
                <button type="submit"
                        class="px-3.5 py-2 bg-emerald-600 text-white rounded-xl text-xs sm:text-sm font-semibold hover:bg-emerald-700 transition">
                    <i class="fas fa-plug mr-1.5"></i>Tes Koneksi
                </button>
            </form>
            @endcan
            @can('sync-olt')
            <form method="POST" action="{{ route('olts.sync', $olt) }}" class="inline">
                @csrf
                <button type="submit"
                        class="px-3.5 py-2 bg-blue-600 text-white rounded-xl text-xs sm:text-sm font-semibold hover:bg-blue-700 transition">
                    <i class="fas fa-sync mr-1.5"></i>Sync OLT
                </button>
            </form>
            @endcan
            @can('manage-olt')
            <a href="{{ route('olts.edit', $olt) }}"
               class="px-3.5 py-2 bg-amber-500 text-white rounded-xl text-xs sm:text-sm font-semibold hover:bg-amber-600 transition">
                <i class="fas fa-edit mr-1.5"></i>Edit
            </a>
            @endcan
        </div>
    </div>

    {{-- Status & Active Profile Banner --}}
    <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm space-y-3">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Status Perangkat &amp; Profil Aktif</p>
                <div class="flex flex-wrap items-center gap-2.5">
                    @if($olt->status === 'online')
                    <span class="inline-flex items-center px-3 py-1.5 rounded-xl text-sm font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 mr-2"></span>Online
                    </span>
                    @elseif($olt->status === 'offline')
                    <span class="inline-flex items-center px-3 py-1.5 rounded-xl text-sm font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                        <span class="w-2 h-2 rounded-full bg-gray-400 mr-2"></span>Offline
                    </span>
                    @else
                    <span class="inline-flex items-center px-3 py-1.5 rounded-xl text-sm font-semibold bg-red-100 text-red-800 border border-red-200">
                        <span class="w-2 h-2 rounded-full bg-red-500 mr-2"></span>Error
                    </span>
                    @endif

                    @if(isset($capabilities))
                        @if($capabilities->limited)
                        <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                            <i class="fas fa-exclamation-triangle mr-1.5"></i>Terbatas
                        </span>
                        @elseif($capabilities->experimental || !$capabilities->verified)
                        <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-xs font-semibold bg-yellow-100 text-yellow-800 border border-yellow-200">
                            <i class="fas fa-flask mr-1.5"></i>Eksperimental
                        </span>
                        @else
                        <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-xs font-semibold bg-indigo-100 text-indigo-800 border border-indigo-200">
                            <i class="fas fa-check-double mr-1.5"></i>Terverifikasi
                        </span>
                        @endif

                        @if($capabilities->profileId)
                        <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-xs font-semibold bg-blue-50 text-blue-800 border border-blue-200">
                            <i class="fas fa-sliders-h mr-1.5"></i>Profil: {{ $capabilities->profileId }}
                            ({{ $capabilities->selectionMode === 'manual' ? 'Manual' : 'Auto-detect' }})
                        </span>
                        @endif

                        @php
                            $conf = $capabilities->confidenceSummary ?? [];
                            $overallConf = $conf['overall'] ?? 'low';
                            $confClass = $overallConf === 'high'
                                ? 'bg-green-50 text-green-800 border-green-200'
                                : ($overallConf === 'medium'
                                    ? 'bg-blue-50 text-blue-800 border-blue-200'
                                    : 'bg-orange-50 text-orange-800 border-orange-200');
                        @endphp
                        @if(!empty($conf['total']))
                        <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-xs font-semibold border {{ $confClass }}"
                              title="Confidence field: high={{ $conf['high'] ?? 0 }}, medium={{ $conf['medium'] ?? 0 }}, low={{ $conf['low'] ?? 0 }}">
                            <i class="fas fa-shield-alt mr-1.5"></i>Confidence: {{ strtoupper($overallConf) }}
                            (H:{{ $conf['high'] ?? 0 }} / M:{{ $conf['medium'] ?? 0 }} / L:{{ $conf['low'] ?? 0 }})
                        </span>
                        @endif
                    @endif
                </div>
            </div>

            <div class="md:text-right border-t md:border-t-0 pt-3 md:pt-0 border-gray-100">
                <p class="text-xs text-gray-500">Terakhir Dicek</p>
                <p class="text-sm font-bold text-gray-900">
                    {{ $olt->last_checked_at ? $olt->last_checked_at->diffForHumans() : 'Belum pernah' }}
                </p>
            </div>
        </div>

        @if(isset($capabilities) && $capabilities->ambiguityWarning)
        <div class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2.5 flex items-start gap-2">
            <i class="fas fa-exclamation-circle mt-0.5"></i>
            <span>{{ $capabilities->ambiguityWarning }}</span>
        </div>
        @endif
    </div>

    {{-- Quick Metrics Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs text-gray-500 font-medium">ONU Terdaftar</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ $olt->onus->count() }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs text-gray-500 font-medium">ONU Online</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">{{ $olt->onus->where('status', 'online')->count() }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs text-gray-500 font-medium">Port PON</p>
            <p class="text-2xl font-bold text-indigo-600 mt-1">{{ $olt->ports_terpakai ?? $olt->ponPorts->count() }}<span class="text-sm font-normal text-gray-400">/{{ $olt->total_ports ?? 0 }}</span></p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs text-gray-500 font-medium">Protokol</p>
            <p class="text-2xl font-bold text-gray-900 mt-1 uppercase">{{ $olt->connection_type ?? 'SNMP' }}</p>
        </div>
    </div>

    {{-- Main Content Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Left Column --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Informasi OLT --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                <h2 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                    <i class="fas fa-info-circle text-indigo-600"></i>Informasi Teknis OLT
                </h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div class="p-3 rounded-xl bg-gray-50">
                        <p class="text-[11px] font-semibold text-gray-500 uppercase">IP Address &amp; Port</p>
                        <p class="font-mono font-semibold text-gray-900 mt-0.5">{{ $olt->ip_address }}:{{ $olt->port ?? 161 }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-gray-50">
                        <p class="text-[11px] font-semibold text-gray-500 uppercase">Vendor / Model</p>
                        <p class="font-semibold text-gray-900 mt-0.5">{{ $olt->vendor ?? '-' }} / {{ $olt->model ?? '-' }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-gray-50">
                        <p class="text-[11px] font-semibold text-gray-500 uppercase">Tipe Koneksi</p>
                        <p class="font-semibold text-gray-900 uppercase mt-0.5">
                            {{ $olt->connection_type ?? '-' }}
                            @if(($olt->connection_type ?? 'snmp') === 'snmp') (v{{ $olt->snmp_version ?? '2c' }}) @endif
                        </p>
                    </div>
                    <div class="p-3 rounded-xl bg-gray-50">
                        <p class="text-[11px] font-semibold text-gray-500 uppercase">SNMP Community</p>
                        @can('manage-olt')
                        <p class="font-mono font-semibold text-gray-900 mt-0.5">{{ $olt->snmp_community ?? '-' }}</p>
                        @else
                        <p class="font-mono font-semibold text-gray-400 mt-0.5">••••••••</p>
                        @endcan
                    </div>
                </div>

                @if($olt->alamat || $olt->description || ($olt->latitude && $olt->longitude))
                <div class="mt-4 pt-4 border-t border-gray-100 space-y-3 text-sm">
                    @if($olt->alamat)
                    <div>
                        <p class="text-[11px] font-semibold text-gray-500 uppercase">Alamat / Lokasi POP</p>
                        <p class="text-gray-700 mt-0.5">{{ $olt->alamat }}</p>
                    </div>
                    @endif
                    @if($olt->latitude && $olt->longitude)
                    <div>
                        <p class="text-[11px] font-semibold text-gray-500 uppercase">Koordinat GPS</p>
                        <p class="text-gray-700 font-mono text-xs mt-0.5">{{ $olt->latitude }}, {{ $olt->longitude }}</p>
                    </div>
                    @endif
                    @if($olt->description)
                    <div>
                        <p class="text-[11px] font-semibold text-gray-500 uppercase">Catatan / Deskripsi</p>
                        <p class="text-gray-700 mt-0.5">{{ $olt->description }}</p>
                    </div>
                    @endif
                </div>
                @endif
            </div>

            {{-- Port PON --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                        <i class="fas fa-ethernet text-indigo-600"></i>Port PON
                    </h2>
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-gray-100 text-gray-700">{{ $olt->ponPorts->count() }} Port</span>
                </div>
                @if($olt->ponPorts->count() > 0)
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Card/Port</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Status</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700 uppercase">ONU</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Nama Interface</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($olt->ponPorts as $port)
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2 font-mono font-semibold text-gray-900">{{ $port->port_identifier ?? "{$port->card}/{$port->port}" }}</td>
                                <td class="px-3 py-2">
                                    @if($port->status === 'up')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-xs font-semibold bg-emerald-100 text-emerald-800">Up</span>
                                    @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-xs font-semibold bg-gray-100 text-gray-700">Down</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-gray-900">{{ $port->onu_count ?? 0 }} ONU</td>
                                <td class="px-3 py-2 font-mono text-xs text-gray-600">{{ $port->full_port_name ?? '-' }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <div class="text-center py-8 text-gray-400">
                    <i class="fas fa-plug text-3xl mb-2"></i>
                    <p class="text-sm font-medium text-gray-500">Belum ada data port PON</p>
                    <p class="text-xs mt-1">Klik tombol <strong>Sync OLT</strong> atau jalankan verifikasi untuk menarik daftar port.</p>
                </div>
                @endif
            </div>

            {{-- Daftar ONU --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                        <i class="fas fa-sitemap text-indigo-600"></i>Daftar ONU Terbaru
                    </h2>
                    <a href="{{ route('onus.index', ['olt_id' => $olt->id]) }}" class="text-xs text-indigo-600 hover:text-indigo-800 font-semibold">
                        Lihat semua <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
                @if($olt->onus->count() > 0)
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Serial Number</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Nama</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Status</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700 uppercase">RX Power</th>
                                <th class="px-3 py-2 text-right text-xs font-semibold text-gray-700 uppercase">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($olt->onus->take(10) as $onu)
                            @php
                                $onuStatusClass = match($onu->status) {
                                    'online' => 'bg-emerald-100 text-emerald-800',
                                    'offline' => 'bg-gray-100 text-gray-700',
                                    'dying_gasp' => 'bg-amber-100 text-amber-800',
                                    'syncing' => 'bg-blue-100 text-blue-800',
                                    'auth_failed' => 'bg-purple-100 text-purple-800',
                                    default => 'bg-red-100 text-red-800',
                                };
                                $rxColor = $onu->rx_power === null
                                    ? 'text-gray-400'
                                    : ($onu->rx_power >= -24 ? 'text-emerald-700 font-semibold' : ($onu->rx_power >= -27 ? 'text-amber-700 font-semibold' : 'text-red-600 font-bold'));
                            @endphp
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2 font-mono text-xs text-gray-900">{{ $onu->serial_number }}</td>
                                <td class="px-3 py-2 text-gray-900">{{ $onu->nama ?? '-' }}</td>
                                <td class="px-3 py-2">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-xs font-semibold {{ $onuStatusClass }}">
                                        {{ strtoupper(str_replace('_', ' ', $onu->status ?? 'unknown')) }}
                                    </span>
                                </td>
                                <td class="px-3 py-2 font-mono text-xs {{ $rxColor }}">
                                    {{ $onu->rx_power !== null ? number_format($onu->rx_power, 2) . ' dBm' : '-' }}
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <a href="{{ route('onus.show', $onu) }}" class="text-xs text-indigo-600 hover:text-indigo-800 font-semibold">Detail</a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <div class="text-center py-8 text-gray-400">
                    <i class="fas fa-sitemap text-3xl mb-2"></i>
                    <p class="text-sm font-medium text-gray-500">Belum ada ONU terdaftar</p>
                    @can('manage-onu')
                    <a href="{{ route('onus.register', ['olt_id' => $olt->id]) }}"
                       class="inline-block mt-3 px-4 py-2 text-xs font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 transition">
                        <i class="fas fa-plus mr-1.5"></i>Register ONU
                    </a>
                    @endcan
                </div>
                @endif
            </div>
        </div>

        {{-- Right Sidebar --}}
        <div class="space-y-6">
            {{-- Kapabilitas Driver --}}
            @if(isset($capabilities))
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                <div class="flex items-center justify-between mb-2">
                    <h2 class="text-base font-bold text-gray-900">Kapabilitas Driver</h2>
                    <span class="text-[11px] px-2 py-0.5 rounded-md bg-gray-100 text-gray-700 font-semibold">{{ $capabilities->modeLabel() }}</span>
                </div>
                <p class="text-xs text-gray-500 mb-3">Profil: {{ $capabilities->profileName ?? 'Generic Fallback' }}</p>
                <div class="space-y-1.5 text-xs">
                    @php
                        $capLabels = [
                            'system_info' => 'Info Sistem (MIB-II)',
                            'pon_ports' => 'Port PON / Interface',
                            'onu_list' => 'Daftar & Poll ONU',
                            'bandwidth_usage' => 'Traffic / Bandwidth',
                            'alarms' => 'Alarm OLT',
                            'hardware_monitoring' => 'Suhu / Fan / PSU',
                            'discover_unconfigured' => 'Discovery ONU Uncfg',
                            'provision_onu' => 'Registrasi / Provision ONU',
                            'reboot_onu' => 'Reboot / Reset ONU',
                            'apply_service_config' => 'Konfigurasi Service ONU',
                        ];
                    @endphp
                    @foreach($capLabels as $capKey => $capTitle)
                        <div class="flex items-center justify-between py-1.5 border-b border-gray-100 last:border-b-0">
                            <span class="text-gray-700">{{ $capTitle }}</span>
                            @if($capabilities->supports($capKey))
                                <span class="text-emerald-700 font-semibold">Didukung</span>
                            @else
                                <span class="text-gray-400">Tidak didukung perangkat ini</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Perintah Verifikasi Cepat (Read-Only) --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-3"
                 x-data="{ copied: false, cmd: @js("php artisan olt:probe {$olt->kode_olt}\nphp artisan olt:profile:verify {$olt->kode_olt} --limit=50") }">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900 flex items-center gap-1.5">
                        <i class="fas fa-terminal text-indigo-600"></i>Verifikasi CLI (Read-Only)
                    </h2>
                    <button type="button"
                            x-on:click="navigator.clipboard && navigator.clipboard.writeText(cmd); copied = true; setTimeout(() => copied = false, 1800)"
                            class="px-2 py-1 text-[11px] font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 text-gray-700">
                        <i class="fas" :class="copied ? 'fa-check text-emerald-600' : 'fa-copy'"></i>
                        <span x-text="copied ? 'Disalin' : 'Salin'"></span>
                    </button>
                </div>
                <pre style="background-color:#0f172a;color:#fde047;" class="rounded-xl p-3 text-[11px] font-mono overflow-x-auto leading-relaxed">php artisan olt:probe {{ $olt->kode_olt }}
php artisan olt:profile:verify {{ $olt->kode_olt }} --limit=50</pre>
                <p class="text-[11px] text-gray-500">Menghasilkan laporan tersensor di <code class="font-mono">storage/app/olt-verify/</code> tanpa mengubah status <code class="font-mono">verified</code>.</p>
            </div>

            {{-- Monitoring Info --}}
            @if(isset($monitoringData) && !empty($monitoringData))
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                <h2 class="text-base font-bold text-gray-900 mb-3">Ringkasan Monitoring</h2>
                <div class="space-y-3 text-xs">
                    @if(isset($monitoringData['system_info']))
                    <div>
                        <p class="font-semibold text-gray-500 uppercase mb-0.5">System Info</p>
                        <p class="text-gray-800">{{ $monitoringData['system_info']['description'] ?? '-' }}</p>
                    </div>
                    @endif
                    @if(isset($monitoringData['statistics']))
                    <div>
                        <p class="font-semibold text-gray-500 uppercase mb-0.5">Uptime</p>
                        <p class="text-gray-800">{{ $monitoringData['statistics']['uptime'] ?? '-' }}</p>
                    </div>
                    @endif
                    @if(isset($monitoringData['alarms']))
                    <div>
                        <p class="font-semibold text-gray-500 uppercase mb-0.5">Alarms</p>
                        <p class="text-gray-800">{{ count($monitoringData['alarms']) }} alarm</p>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            {{-- Sync Logs --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                <h2 class="text-base font-bold text-gray-900 mb-4">Log Sinkronisasi</h2>
                <div class="space-y-3 max-h-[420px] overflow-y-auto">
                    @forelse($olt->syncLogs->take(10) as $log)
                    <div class="border border-gray-200 rounded-xl p-3 bg-gray-50">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-xs font-semibold text-gray-900">#{{ $log->id }}</span>
                            <span class="text-xs text-gray-500">{{ $log->created_at->diffForHumans() }}</span>
                        </div>
                        <div class="flex items-center gap-2 mb-1.5">
                            <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $log->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : ($log->status === 'failed' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800') }}">
                                {{ ucfirst($log->status) }}
                            </span>
                            <span class="text-xs text-gray-600 uppercase">{{ $log->sync_type }}</span>
                        </div>
                        @if($log->message)
                        <p class="text-xs text-gray-600">{{ Str::limit($log->message, 100) }}</p>
                        @endif
                        @if($log->error_message)
                        <p class="text-xs text-red-600 mt-1">{{ Str::limit($log->error_message, 100) }}</p>
                        @endif
                    </div>
                    @empty
                    <div class="text-center py-6 text-gray-400">
                        <i class="fas fa-history text-3xl mb-2"></i>
                        <p class="text-xs">Belum ada log sinkronisasi</p>
                    </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>

@include('olts.partials.guide-modal')
@endsection

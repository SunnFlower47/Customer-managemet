@extends('layouts.app')

@section('title', 'Detail ONU')

@section('content')
<div x-data="{
    trafficChart: null,
    currentDownload: 0,
    currentUpload: 0,
    loadingTraffic: false,
    showAddServiceModal: false,
    showEditServiceModal: false,
    showRemoteAccessModal: false,
    editingServiceId: null,
    showInfoModal: false,
    pelangganOdpMap: @js($pelangganOdpMap),
    handlePelangganChange(event) {
        const pelangganId = event.target.value;
        const odpId = this.pelangganOdpMap[pelangganId] ?? '';
        if (this.$refs.infoOdpSelect) {
            this.$refs.infoOdpSelect.value = odpId;
        }
    },
    init() {
        @if($onu->olt)
        this.loadTraffic();
        setInterval(() => this.loadTraffic(), 30000); // Refresh every 30 seconds
        @endif
    },
    editService(serviceId) {
        this.editingServiceId = serviceId;
        this.showEditServiceModal = true;
    },
    async loadTraffic() {
        this.loadingTraffic = true;
        try {
            const response = await fetch('/api/onus/{{ $onu->id }}/traffic', {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            });
            const result = await response.json();

            if (result.success && result.data) {
                this.currentDownload = result.data.current.download_mbps || 0;
                this.currentUpload = result.data.current.upload_mbps || 0;
                this.updateChart(result.data.history || []);
            }
        } catch (error) {
            console.error('Error loading traffic:', error);
        } finally {
            this.loadingTraffic = false;
        }
    },
    refreshTraffic() {
        this.loadTraffic();
    },
    updateChart(history) {
        const ctx = this.$refs.trafficChart?.getContext('2d');
        if (!ctx) return;

        const labels = history.map(h => {
            const date = new Date(h.timestamp);
            return date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        });

        const downloadData = history.map(h => (h.download / 1000).toFixed(2));
        const uploadData = history.map(h => (h.upload / 1000).toFixed(2));

        if (this.trafficChart) {
            this.trafficChart.destroy();
        }

        this.trafficChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Download (Mbps)',
                        data: downloadData,
                        borderColor: 'rgb(59, 130, 246)',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        tension: 0.4,
                        fill: true,
                    },
                    {
                        label: 'Upload (Mbps)',
                        data: uploadData,
                        borderColor: 'rgb(34, 197, 94)',
                        backgroundColor: 'rgba(34, 197, 94, 0.1)',
                        tension: 0.4,
                        fill: true,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Mbps'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Waktu'
                        }
                    }
                }
            }
        });
    }
}">
@php
$infoItems = [
    ['label' => 'OLT / Sumber', 'value' => $onu->olt ? $onu->olt->nama : $onu->sourceLabel()],
    ['label' => 'GPON Port', 'value' => $onu->card && $onu->port ? "{$onu->card}/{$onu->port}" : '-'],
    ['label' => 'Serial Number', 'value' => $onu->serial_number],
    ['label' => 'Pelanggan', 'value' => $onu->pelanggan ? $onu->pelanggan->nama . ($onu->pelanggan->pppoe ? ' (' . $onu->pelanggan->pppoe . ')' : '') : 'Belum tertaut'],
    ['label' => 'Vendor/Model', 'value' => trim(($onu->vendor ?? '') . ' ' . ($onu->acs_product_class ?? $onu->model ?? '')) ?: '-'],
];
$acsWlans = is_array($genieAcsSnapshot['wlans'] ?? null) ? $genieAcsSnapshot['wlans'] : [];
$acsHosts = is_array($genieAcsSnapshot['hosts'] ?? null) ? $genieAcsSnapshot['hosts'] : [];
$acsWan = is_array($genieAcsSnapshot['wan'] ?? null) ? $genieAcsSnapshot['wan'] : [];
$acsEnabled = !empty($genieAcsEffective['is_enabled']);
$acsAllowPppoeWrite = !empty($genieAcsEffective['allow_pppoe_write']);
$acsOnline = $onu->isAcsOnline($genieAcsEffective['online_threshold_minutes'] ?? 15);
$defaultOnuTab = $onu->hasGenieAcs() ? 'wifi' : 'service';
$pelangganSearchOptionsModal = $pelanggans->map(function ($pelanggan) {
    return [
        'value' => (string) $pelanggan->id,
        'label' => (string) $pelanggan->nama,
        'subtitle' => (string) ($pelanggan->pppoe ?? '-'),
        'meta' => trim(($pelanggan->no_hp ?? '') . ($pelanggan->status ? ' • ' . strtoupper($pelanggan->status) : '')),
        'odp_id' => $pelanggan->odp_id,
    ];
})->values();
@endphp

<div class="space-y-6 lg:space-y-8">
    <div class="page-header">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-16 sm:h-16 bg-gradient-to-br from-teal-500 to-blue-500 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-boxes"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="page-header__title text-slate-900">{{ $onu->serial_number }}</h1>
                    @if($onu->source === 'hybrid')
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-teal-100 text-teal-800">Hybrid OLT + GenieACS</span>
                    @elseif($onu->source === 'genieacs')
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-100 text-sky-800">GenieACS (TR-069)</span>
                    @else
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700">OLT Monitoring</span>
                    @endif
                </div>
                <p class="mt-1 text-xs sm:text-sm text-gray-500">
                    @if($onu->olt)
                        Terhubung ke {{ $onu->olt->nama }} · Card {{ $onu->card ?? '-' }}/Port {{ $onu->port ?? '-' }}
                    @else
                        Terdaftar via GenieACS · {{ $onu->acs_product_class ?: ($onu->model ?? 'TR-069 ONT') }}
                    @endif
                    @if($onu->acs_wan_ip)
                        · WAN IP {{ $onu->acs_wan_ip }}
                    @endif
                </p>
            </div>
        </div>
        <div class="page-header__actions flex flex-wrap gap-2">
            <button type="button" x-data x-on:click="$dispatch('open-guide-onu-guide')" class="btn-secondary"><i class="fas fa-book mr-2"></i>Panduan</button>
            @if($onu->hasGenieAcs() && $acsEnabled)
                @can('remote-onu')
                <form action="{{ route('onus.genieacs.summon', $onu) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-primary">
                        <i class="fas fa-sync mr-2"></i>Summon / Refresh ACS
                    </button>
                </form>
                <form action="{{ route('onus.genieacs.reboot', $onu) }}" method="POST"
                    class="onu-action-form"
                    data-confirm-title="Reboot ONT via GenieACS"
                    data-confirm-text="Kirim perintah remote reboot TR-069 ke {{ $onu->serial_number }}?"
                    data-confirm-icon="warning"
                    data-confirm-button="Ya, Reboot ONT">
                    @csrf
                    <button type="submit" class="btn-secondary text-rose-600 border-rose-200 hover:bg-rose-50">
                        <i class="fas fa-power-off mr-2"></i>Reboot ONT
                    </button>
                </form>
                @endcan
            @elseif($onu->olt)
                @can('reboot-onu')
                @if(isset($driverCapabilities) && !$driverCapabilities->supports('reboot_onu'))
                    <span class="inline-flex items-center px-3 py-2 rounded-xl bg-gray-100 text-gray-500 text-xs font-medium" title="Operasi tulis OLT nonaktif (OLT_WRITE_ENABLED=false). Gunakan GenieACS untuk remote ONT.">
                        <i class="fas fa-ban mr-1.5"></i>Aksi Reboot/Write OLT: Tidak didukung perangkat ini
                    </span>
                @else
                <form action="{{ route('onus.reboot', $onu) }}" method="POST"
                    class="onu-action-form"
                    data-confirm-title="Reboot ONU"
                    data-confirm-text="Kirim perintah reboot ke {{ $onu->serial_number }}?"
                    data-confirm-icon="warning"
                    data-confirm-button="Ya, Reboot">
                    @csrf
                    <button class="btn-secondary"><i class="fas fa-power-off mr-2"></i>Reboot</button>
                </form>
                @endif
                @endcan
            @endif
            <a href="{{ route('onus.index') }}" class="btn-secondary"><i class="fas fa-arrow-left mr-2"></i>Kembali</a>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="space-y-6 xl:col-span-2">
            <div class="app-card !p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="section-title">Informasi Perangkat</h2>
                        <p class="text-xs text-gray-400">Identitas fiber OLT &amp; data perangkat TR-069</p>
                    </div>
                    @can('manage-onu')
                    <button type="button" class="btn-secondary px-3 py-1.5 text-xs" @click="showInfoModal = true">
                        <i class="fas fa-pen mr-1"></i>Edit Info
                    </button>
                    @endcan
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                    @foreach($infoItems as $item)
                    <div class="rounded-xl bg-gray-50/80 border border-gray-100 px-3 py-2.5">
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{{ $item['label'] }}</p>
                        <p class="text-xs font-semibold text-gray-900 mt-0.5 truncate" title="{{ $item['value'] }}">{{ $item['value'] }}</p>
                    </div>
                    @endforeach
                </div>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 pt-1 text-xs text-gray-500">
                    <div class="rounded-xl border border-gray-100 px-3 py-2">
                        <p class="text-[10px] uppercase tracking-wide text-gray-400">Status Fiber / ACS</p>
                        <div class="flex flex-wrap items-center gap-1.5 mt-1">
                            <span class="badge {{ $onu->status === 'online' ? 'badge-success' : ($onu->status === 'offline' ? 'badge-muted' : 'badge-danger') }}">{{ ucfirst(str_replace('_', ' ', $onu->status)) }}</span>
                            @if($onu->hasGenieAcs())
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $acsOnline ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' }}">
                                    ACS: {{ $acsOnline ? 'Online' : 'Idle' }}
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="rounded-xl border border-gray-100 px-3 py-2">
                        <p class="text-[10px] uppercase tracking-wide text-gray-400">Uptime / Firmware</p>
                        <p class="font-semibold text-gray-900 mt-1">{{ $onu->uptime_seconds > 0 ? $onu->uptime_formatted : gmdate('H\h i\m', $onu->duration_online) }}</p>
                        @if($onu->acs_software_version)
                            <p class="text-[10px] text-gray-400 truncate" title="{{ $onu->acs_software_version }}">FW: {{ $onu->acs_software_version }}</p>
                        @endif
                    </div>
                    <div class="rounded-xl border border-gray-100 px-3 py-2">
                        <p class="text-[10px] uppercase tracking-wide text-gray-400">OLT / ONT RX</p>
                        <p class="font-semibold text-gray-900 mt-1">{{ $onu->olt_rx_power ?? '-' }} / {{ $onu->rx_power ?? $onu->acs_rx_power ?? '-' }} dBm</p>
                    </div>
                    <div class="rounded-xl border border-gray-100 px-3 py-2">
                        <p class="text-[10px] uppercase tracking-wide text-gray-400">Last Inform / Event</p>
                        <p class="font-semibold text-gray-900 mt-1">{{ optional($onu->acs_last_inform_at ?? $onu->last_online_at)->diffForHumans() ?? '-' }}</p>
                    </div>
                </div>
            </div>

            <div class="app-card space-y-6" x-data="{
                activeTab: (['wifi', 'tr069', 'service', 'remote', 'veip'].includes(window.location.hash.replace('#', '')))
                    ? window.location.hash.replace('#', '')
                    : '{{ $defaultOnuTab }}',
                editingWlan: null
            }">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="section-title">Remote ONT, WiFi &amp; Layanan</h2>
                        <p class="text-xs text-gray-500">Kontrol WiFi, perangkat terkoneksi, dan TR-069 melalui GenieACS.</p>
                    </div>
                    <div class="flex flex-wrap border border-gray-200 rounded-xl overflow-hidden text-xs font-semibold">
                        <button type="button" class="px-4 py-2" :class="{ 'bg-blue-600 text-white': activeTab === 'wifi', 'text-gray-500 hover:bg-gray-50': activeTab !== 'wifi' }" @click="activeTab = 'wifi'; window.location.hash = 'wifi'">
                            <i class="fas fa-wifi mr-1.5"></i>WiFi &amp; Client
                        </button>
                        <button type="button" class="px-4 py-2 border-l border-gray-200" :class="{ 'bg-blue-600 text-white': activeTab === 'tr069', 'text-gray-500 hover:bg-gray-50': activeTab !== 'tr069' }" @click="activeTab = 'tr069'; window.location.hash = 'tr069'">
                            <i class="fas fa-satellite-dish mr-1.5"></i>TR-069 / Remote
                        </button>
                        <button type="button" class="px-4 py-2 border-l border-gray-200" :class="{ 'bg-blue-600 text-white': activeTab === 'service', 'text-gray-500 hover:bg-gray-50': activeTab !== 'service' }" @click="activeTab = 'service'; window.location.hash = 'service'">
                            Service (OLT)
                        </button>
                        @if($oltWriteEnabled)
                        <button type="button" class="px-4 py-2 border-l border-gray-200" :class="{ 'bg-blue-600 text-white': activeTab === 'remote', 'text-gray-500 hover:bg-gray-50': activeTab !== 'remote' }" @click="activeTab = 'remote'; window.location.hash = 'remote'">Remote Access</button>
                        <button type="button" class="px-4 py-2 border-l border-gray-200" :class="{ 'bg-blue-600 text-white': activeTab === 'veip', 'text-gray-500 hover:bg-gray-50': activeTab !== 'veip' }" @click="activeTab = 'veip'; window.location.hash = 'veip'">VEIP</button>
                        @endif
                    </div>
                </div>

                <div x-show="activeTab === 'service'" x-cloak class="space-y-4">
                    @if(!$oltWriteEnabled)
                    <div class="rounded-xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs text-amber-800 flex items-start gap-2.5">
                        <i class="fas fa-info-circle text-amber-600 mt-0.5"></i>
                        <div>
                            <p class="font-semibold">Mode OLT Read-Only (<code>OLT_WRITE_ENABLED=false</code>)</p>
                            <p class="mt-0.5">Tab Service ini hanya untuk pencatatan lokal dan tidak mengirim perubahan ke OLT. Untuk remote setting modem pelanggan (ganti WiFi, lihat HP konek, Reboot), gunakan tab <strong>WiFi &amp; Client</strong> atau <strong>TR-069 / Remote</strong> (GenieACS).</p>
                        </div>
                    </div>
                    @endif
                    <div class="flex items-center justify-between">
                        <p class="text-xs text-gray-500">Total: {{ $onu->services->count() }} service</p>
                        @can('manage-onu')
                        @if(!empty($availableServiceIds))
                        <button @click="showAddServiceModal = true" class="text-xs text-blue-600 hover:text-blue-700 font-semibold">
                            <i class="fas fa-plus mr-1"></i>Tambah Service
                        </button>
                        @endif
                        @endcan
                    </div>
                    @forelse($onu->services as $service)
                    <div class="border border-gray-100 rounded-xl p-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Service {{ $service->service_id }}</h3>
                                <p class="text-xs text-gray-500">{{ strtoupper($service->wan_mode) }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                @if($service->is_active)
                                <span class="badge badge-success text-[10px]">Aktif</span>
                                @else
                                <span class="badge badge-muted text-[10px]">Nonaktif</span>
                                @endif
                                @can('manage-onu')
                                <button @click="editService({{ $service->id }})" class="text-xs text-blue-600 hover:underline">
                                    <i class="fas fa-pen mr-1"></i>Edit
                                </button>
                                <form action="{{ route('onus.services.destroy', [$onu, $service]) }}" method="POST" onsubmit="return confirm('Yakin hapus service ini?')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-xs text-red-600 hover:underline">
                                        <i class="fas fa-trash mr-1"></i>Hapus
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </div>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-4 text-xs text-gray-600">
                            <div><p class="uppercase text-gray-400">VLAN</p><p class="font-semibold text-gray-900">{{ $service->vlan_id ?? '-' }}</p></div>
                            <div><p class="uppercase text-gray-400">Download</p><p>{{ $service->download_speed ? number_format($service->download_speed/1000, 1) . ' Mbps' : '-' }}</p></div>
                            <div><p class="uppercase text-gray-400">Upload</p><p>{{ $service->upload_speed ? number_format($service->upload_speed/1000, 1) . ' Mbps' : '-' }}</p></div>
                            <div><p class="uppercase text-gray-400">PPPoE</p><p>{{ $service->pppoe_username ?? '-' }}</p></div>
                        </div>
                        @if($service->wifi_config)
                        <div class="mt-4 border border-blue-100 rounded-xl p-3 bg-blue-50/40 text-xs text-gray-700">
                            <div class="flex items-center justify-between">
                                <span class="font-semibold text-blue-700">WiFi</span>
                                <span class="badge {{ data_get($service->wifi_config, 'enabled', true) ? 'badge-success' : 'badge-muted' }}">
                                    {{ data_get($service->wifi_config, 'enabled', true) ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>
                            <div class="grid grid-cols-2 gap-3 mt-2">
                                <p>SSID: <span class="font-semibold">{{ data_get($service->wifi_config, 'ssid', '-') }}</span></p>
                                <p>Band: {{ data_get($service->wifi_config, 'band', '-') }}</p>
                                <p>Security: {{ data_get($service->wifi_config, 'security', '-') }}</p>
                                <p>Channel: {{ data_get($service->wifi_config, 'channel', '-') }}</p>
                            </div>
                        </div>
                        @endif
                        @if($service->lan_port_config)
                        <div class="mt-4 border border-gray-100 rounded-xl p-3 text-xs text-gray-700">
                            <p class="font-semibold text-gray-900 mb-2">LAN Ports</p>
                            <div class="grid gap-2 md:grid-cols-2">
                                @foreach($service->lan_port_config as $port => $config)
                                <div class="flex items-center justify-between bg-gray-50 rounded-lg px-2 py-1.5">
                                    <div>
                                        <p class="text-[11px] uppercase text-gray-400">{{ strtoupper($port) }}</p>
                                        <p class="font-semibold text-gray-800">{{ ucfirst($config['mode'] ?? '-') }}</p>
                                    </div>
                                    <div class="text-[11px] text-gray-500 text-right">
                                        VLAN: {{ $config['vlan'] ?? '-' }}<br>
                                        {{ $config['description'] ?? '' }}
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                        @endif
                    </div>
                    @empty
                    <div class="border border-gray-100 rounded-xl p-8 text-center">
                        <i class="fas fa-inbox text-4xl text-gray-300 mb-3"></i>
                        <p class="text-sm text-gray-400">Belum ada service.</p>
                        @can('manage-onu')
                        @if(!empty($availableServiceIds))
                        <button @click="showAddServiceModal = true" class="mt-3 text-sm text-blue-600 hover:text-blue-700 font-semibold">
                            <i class="fas fa-plus mr-1"></i>Tambah Service Pertama
                        </button>
                        @endif
                        @endcan
                    </div>
                    @endforelse
                </div>

                <div x-show="activeTab === 'wifi'" x-cloak class="space-y-5">
                    @if(!$onu->hasGenieAcs())
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-6 text-center space-y-2">
                            <i class="fas fa-wifi text-3xl text-slate-300"></i>
                            <p class="text-sm font-semibold text-slate-700">Perangkat Belum Terdaftar di GenieACS</p>
                            <p class="text-xs text-slate-500 max-w-md mx-auto">
                                Pastikan ACS URL TR-069 pada modem pelanggan mengarah ke server GenieACS Anda, lalu jalankan <strong>Sync GenieACS</strong> dari halaman All ONUs (atau aktifkan mode Simulasi di Pengaturan Sistem → GenieACS).
                            </p>
                        </div>
                    @else
                        @if(!$acsEnabled)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                            <i class="fas fa-exclamation-triangle mr-1.5"></i>Integrasi GenieACS sedang nonaktif di <a href="{{ route('settings.index') }}#genieacs" class="underline font-semibold">Pengaturan Sistem → GenieACS</a>. Aktifkan untuk mengubah WiFi dari jarak jauh.
                        </div>
                        @endif

                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Konfigurasi WiFi ONT (Live via GenieACS)</h3>
                                <p class="text-xs text-gray-500">Ubah nama WiFi (SSID) &amp; password pelanggan langsung dari jarak jauh. Password tidak disimpan dalam plaintext di audit log.</p>
                            </div>
                            @if($acsEnabled)
                                @can('remote-onu')
                                <form action="{{ route('onus.genieacs.summon', $onu) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-secondary px-3 py-1.5 text-xs">
                                        <i class="fas fa-sync mr-1"></i>Refresh Data WiFi
                                    </button>
                                </form>
                                @endcan
                            @endif
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @forelse($acsWlans as $wlan)
                            <div class="border border-teal-100 rounded-2xl p-4 bg-gradient-to-br from-white to-teal-50/30 space-y-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-100 text-teal-800">
                                            WLAN #{{ $wlan['index'] }} · {{ $wlan['band'] ?? '2.4GHz' }}
                                        </span>
                                        <h4 class="text-base font-bold text-gray-900 mt-1">{{ $wlan['ssid'] ?: '(SSID Kosong)' }}</h4>
                                        <p class="text-[11px] text-gray-500">
                                            Security: {{ $wlan['security_mode'] ?? 'WPA2' }}
                                            @if(!empty($wlan['channel'])) · Channel {{ $wlan['channel'] }} @endif
                                            · {{ $wlan['total_associations'] ?? 0 }} asosiasi
                                        </p>
                                    </div>
                                    <span class="badge {{ !empty($wlan['enabled']) ? 'badge-success' : 'badge-muted' }}">
                                        {{ !empty($wlan['enabled']) ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </div>

                                @if($acsEnabled)
                                    @can('remote-onu')
                                    <button type="button"
                                        @click="editingWlan = (editingWlan === {{ (int) $wlan['index'] }} ? null : {{ (int) $wlan['index'] }})"
                                        class="w-full py-2 px-3 rounded-xl border border-teal-200 bg-white hover:bg-teal-50 text-teal-700 text-xs font-semibold transition">
                                        <i class="fas fa-pen mr-1.5"></i>Ubah SSID / Password WiFi
                                    </button>

                                    <form x-show="editingWlan === {{ (int) $wlan['index'] }}" x-cloak
                                        action="{{ route('onus.genieacs.wifi', $onu) }}" method="POST"
                                        class="pt-3 border-t border-teal-100 space-y-3">
                                        @csrf
                                        <input type="hidden" name="wlan_index" value="{{ (int) $wlan['index'] }}">
                                        <div>
                                            <label class="block text-[11px] font-semibold text-gray-600 mb-1">Nama WiFi (SSID)</label>
                                            <input type="text" name="ssid" value="{{ $wlan['ssid'] ?? '' }}" maxlength="32" required
                                                class="w-full px-3 py-2 text-xs border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-teal-500">
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-semibold text-gray-600 mb-1">Password Baru (Opsional, 8–63 karakter)</label>
                                            <input type="password" name="password" minlength="8" maxlength="63" autocomplete="new-password"
                                                placeholder="Kosongkan jika tidak ingin mengubah password"
                                                class="w-full px-3 py-2 text-xs border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-teal-500">
                                        </div>
                                        <label class="flex items-center gap-2 text-xs text-gray-700 cursor-pointer">
                                            <input type="hidden" name="enabled" value="0">
                                            <input type="checkbox" name="enabled" value="1" {{ !empty($wlan['enabled']) ? 'checked' : '' }} class="rounded border-gray-300 text-teal-600">
                                            <span>Aktifkan sinyal WiFi ini</span>
                                        </label>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" @click="editingWlan = null" class="px-3 py-1.5 rounded-lg border border-gray-200 text-xs text-gray-600">Batal</button>
                                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">
                                                <i class="fas fa-paper-plane mr-1"></i>Kirim ke ONT
                                            </button>
                                        </div>
                                    </form>
                                    @endcan
                                @endif
                            </div>
                            @empty
                            <div class="md:col-span-2 border border-gray-100 rounded-xl p-6 text-center text-xs text-gray-400">
                                Belum ada parameter WLAN di snapshot GenieACS. Klik <strong>Refresh Data WiFi</strong> untuk menarik data terbaru dari ONT.
                            </div>
                            @endforelse
                        </div>

                        <!-- Connected Clients / Hosts Table -->
                        <div class="pt-2 space-y-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-sm font-semibold text-gray-900">Perangkat Terkoneksi (HP / Laptop / TV)</h3>
                                    <p class="text-xs text-gray-500">Total terdeteksi: <strong>{{ count($acsHosts) }}</strong> perangkat ({{ $onu->acs_connected_hosts_count }} aktif)</p>
                                </div>
                            </div>
                            <div class="overflow-x-auto border border-gray-100 rounded-2xl">
                                <table class="w-full text-xs">
                                    <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                                        <tr>
                                            <th class="px-3 py-2.5 text-left">Nama Perangkat</th>
                                            <th class="px-3 py-2.5 text-left">IP Address</th>
                                            <th class="px-3 py-2.5 text-left">MAC Address</th>
                                            <th class="px-3 py-2.5 text-left">Koneksi</th>
                                            <th class="px-3 py-2.5 text-left">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @forelse($acsHosts as $host)
                                        <tr class="hover:bg-gray-50/70">
                                            <td class="px-3 py-2.5 font-semibold text-gray-900">{{ $host['hostname'] ?? '-' }}</td>
                                            <td class="px-3 py-2.5 font-mono text-gray-700">{{ $host['ip_address'] ?? '-' }}</td>
                                            <td class="px-3 py-2.5 font-mono text-gray-500">{{ $host['mac_address'] ?? '-' }}</td>
                                            <td class="px-3 py-2.5 text-gray-600">{{ $host['interface_type'] ?? '-' }}</td>
                                            <td class="px-3 py-2.5">
                                                <span class="badge {{ !empty($host['active']) ? 'badge-success' : 'badge-muted' }}">
                                                    {{ !empty($host['active']) ? 'Aktif' : 'Idle' }}
                                                </span>
                                            </td>
                                        </tr>
                                        @empty
                                        <tr>
                                            <td colspan="5" class="px-3 py-5 text-center text-gray-400">Tidak ada perangkat klien yang tercatat di snapshot terakhir.</td>
                                        </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>

                @if($oltWriteEnabled)
                <div x-show="activeTab === 'remote'" x-cloak class="space-y-3">
                    @php
                        $primaryService = $onu->services->first();
                        $remoteRules = $primaryService?->remote_access_rules ?? [];
                    @endphp
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">Remote Access Rules</h3>
                            <p class="text-xs text-gray-500">Untuk Service {{ $primaryService?->service_id ?? 1 }}</p>
                        </div>
                        @can('manage-onu')
                        @if($primaryService)
                        <button @click="showRemoteAccessModal = true" class="text-xs text-blue-600 hover:underline">
                            <i class="fas fa-plus mr-1"></i>Tambah Rule
                        </button>
                        @else
                        <p class="text-xs text-gray-400">Buat service terlebih dahulu</p>
                        @endif
                        @endcan
                    </div>
                    @if($primaryService)
                        @forelse($remoteRules as $index => $rule)
                        <div class="border border-gray-100 rounded-xl p-4">
                            <div class="flex items-center justify-between text-sm">
                                <div>
                                    <p class="font-semibold text-gray-900">{{ $rule['name'] ?? "Rule " . ($index + 1) }}</p>
                                    <p class="text-xs text-gray-500">Ingress: {{ $rule['ingress'] ?? 'WAN' }} · Service: {{ $rule['service'] ?? 'web' }}</p>
                                </div>
                                <span class="badge {{ ($rule['action'] ?? 'allow') === 'allow' ? 'badge-success' : 'badge-danger' }}">{{ ucfirst($rule['action'] ?? 'allow') }}</span>
                            </div>
                        </div>
                        @empty
                        <div class="border border-gray-100 rounded-xl p-8 text-center text-sm text-gray-400">Belum ada remote access rule.</div>
                        @endforelse
                    @else
                    <div class="border border-gray-100 rounded-xl p-8 text-center text-sm text-gray-400">Buat service terlebih dahulu untuk mengatur remote access.</div>
                    @endif
                </div>

                <div x-show="activeTab === 'veip'" x-cloak class="space-y-3">
                    <div class="border border-gray-100 rounded-xl p-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">VEIP 1</p>
                                <p class="text-xs text-gray-500">Mode: {{ $onu->veip_mode ?? 'N/A' }}</p>
                            </div>
                            <span class="badge badge-muted">{{ $onu->veip_status ?? 'Down' }}</span>
                        </div>
                    </div>
                </div>
                @endif

                <div x-show="activeTab === 'tr069'" x-cloak class="space-y-5">
                    @if(!$onu->hasGenieAcs())
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-6 text-center space-y-2">
                            <i class="fas fa-satellite-dish text-3xl text-slate-300"></i>
                            <p class="text-sm font-semibold text-slate-700">Belum Terhubung ke GenieACS</p>
                            <p class="text-xs text-slate-500">Perangkat ini belum ditemukan di server GenieACS. Jalankan Sync GenieACS setelah ONT melapor ke ACS URL Anda.</p>
                        </div>
                    @else
                        <!-- ACS Device Summary -->
                        <div class="border border-gray-100 rounded-2xl p-4 bg-gray-50/60 space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">Identitas TR-069 / GenieACS</p>
                                    <p class="text-xs font-mono text-gray-500">{{ $onu->genieacs_device_id }}</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $acsOnline ? 'bg-teal-100 text-teal-800' : 'bg-gray-200 text-gray-700' }}">
                                        {{ $acsOnline ? 'ACS Online' : 'ACS Idle / Offline' }}
                                    </span>
                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-indigo-100 text-indigo-800">
                                        {{ $genieAcsSnapshot['data_model'] ?? 'TR-098' }}
                                    </span>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                                <div>
                                    <p class="text-gray-400 uppercase">Last Inform</p>
                                    <p class="font-semibold text-gray-900 mt-0.5">{{ optional($onu->acs_last_inform_at)->format('d/m/Y H:i') ?? '-' }}</p>
                                </div>
                                <div>
                                    <p class="text-gray-400 uppercase">Firmware</p>
                                    <p class="font-semibold text-gray-900 mt-0.5">{{ $onu->acs_software_version ?? '-' }}</p>
                                </div>
                                <div>
                                    <p class="text-gray-400 uppercase">WAN IP</p>
                                    <p class="font-mono font-semibold text-gray-900 mt-0.5">{{ $onu->acs_wan_ip ?? '-' }}</p>
                                </div>
                                <div>
                                    <p class="text-gray-400 uppercase">ONT RX Power</p>
                                    <p class="font-semibold text-gray-900 mt-0.5">{{ $onu->acs_rx_power !== null ? $onu->acs_rx_power . ' dBm' : '-' }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- WAN PPPoE Info + Optional Write Form -->
                        <div class="border border-gray-100 rounded-2xl p-4 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">WAN PPPoE (Terbaca dari ONT)</p>
                                    <p class="text-xs text-gray-500">Username PPPoE saat ini: <strong class="font-mono text-gray-900">{{ $onu->acs_pppoe_username ?? '-' }}</strong> · Status: {{ $acsWan['connection_status'] ?? '-' }}</p>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-semibold {{ $acsAllowPppoeWrite ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $acsAllowPppoeWrite ? 'Mode Tulis Aktif' : 'Read-Only (Aman)' }}
                                </span>
                            </div>

                            @if($acsAllowPppoeWrite && $acsEnabled)
                                @can('remote-onu')
                                <form action="{{ route('onus.genieacs.pppoe', $onu) }}" method="POST"
                                    class="pt-3 border-t border-amber-100 bg-amber-50/40 rounded-xl p-3 space-y-3 onu-action-form"
                                    data-confirm-title="Ubah Akun PPPoE WAN?"
                                    data-confirm-text="PERINGATAN: Salah mengetik username/password PPPoE dapat memutus internet ONT jika TR-069 tidak memakai VLAN terpisah. Lanjutkan?"
                                    data-confirm-icon="warning"
                                    data-confirm-button="Ya, Ubah PPPoE">
                                    @csrf
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-semibold text-gray-600 mb-1">Username PPPoE WAN</label>
                                            <input type="text" name="pppoe_username" value="{{ $onu->acs_pppoe_username ?? '' }}" required class="w-full px-3 py-2 text-xs border border-gray-200 rounded-xl bg-white">
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-semibold text-gray-600 mb-1">Password PPPoE Baru (Opsional)</label>
                                            <input type="password" name="pppoe_password" autocomplete="new-password" placeholder="Kosongkan jika password tidak berubah" class="w-full px-3 py-2 text-xs border border-gray-200 rounded-xl bg-white">
                                        </div>
                                    </div>
                                    <div class="flex justify-end">
                                        <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold">
                                            <i class="fas fa-key mr-1.5"></i>Kirim Perubahan PPPoE ke ONT
                                        </button>
                                    </div>
                                </form>
                                @endcan
                            @else
                                <p class="text-[11px] text-gray-500">
                                    <i class="fas fa-shield-alt text-teal-600 mr-1"></i>Ubah PPPoE WAN sengaja dikunci dalam mode aman agar ONT tidak putus koneksi karena salah ketik. Anda dapat mengaktifkannya kapan saja di <a href="{{ route('settings.index') }}#genieacs" class="underline text-teal-700 font-semibold">Pengaturan Sistem → GenieACS</a>.
                                </p>
                            @endif
                        </div>

                        <!-- GenieACS Task Logs -->
                        <div class="space-y-2">
                            <h3 class="text-sm font-semibold text-gray-900">Riwayat Perintah Remote GenieACS</h3>
                            <div class="overflow-x-auto border border-gray-100 rounded-2xl">
                                <table class="w-full text-xs">
                                    <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                                        <tr>
                                            <th class="px-3 py-2 text-left">Waktu</th>
                                            <th class="px-3 py-2 text-left">Aksi</th>
                                            <th class="px-3 py-2 text-left">Status</th>
                                            <th class="px-3 py-2 text-left">Ringkasan</th>
                                            <th class="px-3 py-2 text-left">Operator</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @forelse($genieAcsTaskLogs as $log)
                                        <tr>
                                            <td class="px-3 py-2 text-gray-500 whitespace-nowrap">{{ $log->created_at->format('d/m H:i') }}</td>
                                            <td class="px-3 py-2 font-mono text-gray-700">{{ $log->task_type }}</td>
                                            <td class="px-3 py-2">
                                                @if($log->status === 'executed')
                                                    <span class="badge badge-success">Executed</span>
                                                @elseif($log->status === 'queued')
                                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-800">Queued</span>
                                                @else
                                                    <span class="badge badge-danger">Failed</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2 text-gray-700">
                                                {{ $log->summary }}
                                                @if($log->error_message)
                                                    <p class="text-[11px] text-rose-600 mt-0.5">{{ $log->error_message }}</p>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2 text-gray-500">{{ $log->user?->name ?? 'System' }}</td>
                                        </tr>
                                        @empty
                                        <tr>
                                            <td colspan="5" class="px-3 py-4 text-center text-gray-400">Belum ada perintah remote GenieACS untuk perangkat ini.</td>
                                        </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="space-y-5">
            <!-- Ringkasan Pelanggan & Koneksi -->
            <div class="app-card !p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="section-title">Pelanggan &amp; Koneksi</h2>
                    @can('manage-onu')
                    <button type="button" @click="showInfoModal = true" class="text-xs font-semibold text-blue-600 hover:underline">
                        <i class="fas fa-link mr-1"></i>{{ $onu->pelanggan ? 'Ubah' : 'Tautkan' }}
                    </button>
                    @endcan
                </div>

                @if($onu->pelanggan)
                    <div class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-3 space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-bold text-gray-900">{{ $onu->pelanggan->nama }}</p>
                            <span class="badge {{ $onu->pelanggan->status === 'aktif' ? 'badge-success' : 'badge-danger' }}">{{ strtoupper($onu->pelanggan->status) }}</span>
                        </div>
                        <p class="text-xs font-mono text-gray-600">PPPoE: {{ $onu->pelanggan->pppoe ?? '-' }}</p>
                        @if($onu->odp)
                            <p class="text-xs text-gray-500">ODP: {{ $onu->odp->kode_odp }} — {{ $onu->odp->nama }}</p>
                        @endif
                        <div class="pt-1">
                            <a href="{{ route('pelanggans.show', $onu->pelanggan) }}" class="text-xs font-semibold text-blue-600 hover:underline">
                                Lihat Detail Pelanggan <i class="fas fa-arrow-right ml-1 text-[10px]"></i>
                            </a>
                        </div>
                    </div>
                @else
                    <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-3 text-xs text-amber-800 space-y-2">
                        <p class="font-semibold"><i class="fas fa-unlink mr-1"></i>Belum tertaut ke pelanggan</p>
                        <p class="text-[11px]">Tautkan ONT ini ke pelanggan agar muncul di profil pelanggan &amp; perintah <code>/cek</code> Telegram.</p>
                    </div>
                @endif

                <div class="grid grid-cols-2 gap-2.5 text-xs pt-1">
                    <div class="rounded-xl bg-gray-50 border border-gray-100 p-2.5">
                        <p class="text-[10px] uppercase text-gray-400">WAN IP</p>
                        <p class="font-mono font-semibold text-gray-800 mt-0.5 truncate">{{ $onu->acs_wan_ip ?? $onu->ip_address ?? '-' }}</p>
                    </div>
                    <div class="rounded-xl bg-gray-50 border border-gray-100 p-2.5">
                        <p class="text-[10px] uppercase text-gray-400">Client WiFi/LAN</p>
                        <p class="font-semibold text-gray-800 mt-0.5">{{ $onu->acs_connected_hosts_count }} aktif</p>
                    </div>
                    <div class="rounded-xl bg-gray-50 border border-gray-100 p-2.5 col-span-2">
                        <p class="text-[10px] uppercase text-gray-400">SSID Utama</p>
                        <p class="font-semibold text-gray-800 mt-0.5 truncate">
                            {{ $onu->acs_ssid_24 ?? '-' }}
                            @if($onu->acs_ssid_5)
                                <span class="text-gray-400 font-normal"> · 5G: {{ $onu->acs_ssid_5 }}</span>
                            @endif
                        </p>
                    </div>
                </div>
            </div>

            <!-- Riwayat Event ONU (Data Asli) -->
            <div class="app-card !p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="section-title">Riwayat Event ONU</h2>
                    <span class="text-[11px] text-gray-400">{{ $onu->events->count() }} terbaru</span>
                </div>
                <div class="space-y-2 text-xs">
                    @forelse($onu->events as $event)
                    <div class="flex items-start gap-2.5 rounded-xl border border-gray-100 px-3 py-2">
                        <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 {{ in_array($event->event_type, ['online', 'recovered', 'status_online']) ? 'bg-emerald-500' : (in_array($event->event_type, ['los', 'offline', 'dying_gasp']) ? 'bg-rose-500' : 'bg-blue-500') }}"></span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-gray-800">{{ ucfirst(str_replace('_', ' ', $event->event_type)) }}</p>
                            @if($event->description)
                                <p class="text-[11px] text-gray-500 truncate" title="{{ $event->description }}">{{ $event->description }}</p>
                            @endif
                            <p class="text-[10px] text-gray-400 mt-0.5">{{ $event->created_at->format('d/m/Y H:i') }}</p>
                        </div>
                    </div>
                    @empty
                    <p class="text-xs text-gray-400 py-2 text-center">Belum ada riwayat event OLT/ONU.</p>
                    @endforelse
                </div>
            </div>

            <!-- Aksi Cepat (Nyata) -->
            <div class="app-card !p-5 space-y-2.5">
                <h2 class="section-title">Aksi Cepat</h2>
                @can('manage-onu')
                <button type="button" @click="showInfoModal = true" class="btn-secondary w-full text-xs py-2">
                    <i class="fas fa-user-tag mr-1.5"></i>Edit Info / Tautkan Pelanggan
                </button>
                @endcan
                @if($onu->hasGenieAcs() && $acsEnabled)
                    @can('remote-onu')
                    <form action="{{ route('onus.genieacs.summon', $onu) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-secondary w-full text-xs py-2">
                            <i class="fas fa-sync mr-1.5"></i>Summon / Refresh GenieACS
                        </button>
                    </form>
                    @endcan
                @endif
                @can('manage-company-profile')
                <a href="{{ route('settings.index') }}#genieacs" class="btn-secondary w-full text-xs py-2 justify-center inline-flex items-center">
                    <i class="fas fa-cog mr-1.5"></i>Pengaturan GenieACS
                </a>
                @endcan
                @can('manage-onu')
                <form action="{{ route('onus.destroy', $onu) }}" method="POST" onsubmit="return confirm('Yakin hapus ONU ini dari database lokal?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn-danger w-full text-xs py-2">
                        <i class="fas fa-trash mr-1.5"></i>Hapus ONU
                    </button>
                </form>
                @endcan
            </div>

            @if($onu->olt)
            <!-- Traffic Monitoring (hanya bila terhubung OLT) -->
            <div class="app-card !p-5">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h2 class="section-title">Traffic OLT</h2>
                        <p class="text-[11px] text-gray-400">Estimasi bandwidth port PON</p>
                    </div>
                    <button type="button" @click="refreshTraffic()" class="text-xs text-blue-600 hover:text-blue-700 font-semibold">
                        <i class="fas fa-sync" :class="{ 'fa-spin': loadingTraffic }"></i>
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div class="bg-blue-50 rounded-xl p-3 border border-blue-100">
                        <p class="text-[10px] text-blue-600 uppercase font-semibold">Download</p>
                        <p class="text-lg font-bold text-blue-700" x-text="currentDownload + ' Mbps'">0 Mbps</p>
                    </div>
                    <div class="bg-green-50 rounded-xl p-3 border border-green-100">
                        <p class="text-[10px] text-green-600 uppercase font-semibold">Upload</p>
                        <p class="text-lg font-bold text-green-700" x-text="currentUpload + ' Mbps'">0 Mbps</p>
                    </div>
                </div>
                <div class="relative" style="height: 170px;">
                    <canvas id="trafficChart" x-ref="trafficChart"></canvas>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>

<x-guide-panel key="onu-guide">
    <x-slot name="title">Panduan Konfigurasi ONU</x-slot>
    <ol class="list-decimal ml-5 text-sm text-gray-600 space-y-2">
        <li>Pilih OLT dan port GPON sesuai instalasi fisik.</li>
        <li>Isi serial number dan VLAN asli pelanggan.</li>
        <li>Pilih mode WAN (PPPoE NAT atau Bridge) sesuai kebutuhan.</li>
        <li>Masukkan PPPoE username/password atau credential TR-069 bila diperlukan.</li>
        <li>Tekan "Simpan & Provisioning", lalu cek status di panel ini.</li>
    </ol>
</x-guide-panel>

@can('manage-onu')
<!-- Modal Edit Info ONU -->
<div x-show="showInfoModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4">
    <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl overflow-hidden max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <div>
                <p class="text-xs uppercase tracking-wide text-blue-500 font-semibold">Update Informasi</p>
                <h3 class="text-base font-semibold text-gray-900">Hubungkan ke Pelanggan / ODP</h3>
            </div>
            <button @click="showInfoModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('onus.update', $onu) }}" class="px-5 py-4 space-y-4">
            @csrf
            @method('PUT')
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-2">Nama/Internal ID</label>
                    <input type="text" name="nama" value="{{ old('nama', $onu->nama) }}" class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-2">Tipe ONT/ONU</label>
                    <input type="text" name="ont_type" value="{{ old('ont_type', $onu->ont_type) }}" class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div data-select-search
                     data-options-script="#onu-pelanggan-search-options"
                     data-odp-select="#modal-odp-select">
                    <label class="block text-xs font-semibold text-gray-700 mb-2">Pelanggan</label>
                    <div class="relative">
                        <input type="text" class="w-full px-3 py-2.5 pr-16 text-sm border border-gray-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="Ketik nama, PPPoE, atau No. HP..." data-select-search-input autocomplete="off">
                        <button type="button" data-select-search-clear class="hidden absolute inset-y-0 right-8 px-1.5 text-gray-400 hover:text-red-500" title="Lepas pelanggan">
                            <i class="fas fa-times text-xs"></i>
                        </button>
                        <span class="absolute inset-y-0 right-3 flex items-center text-gray-400 pointer-events-none"><i class="fas fa-search text-xs"></i></span>
                    </div>
                    <input type="hidden" name="pelanggan_id" value="{{ old('pelanggan_id', $onu->pelanggan_id) }}" data-select-search-value x-ref="infoPelangganSelect" @change="handlePelangganChange($event)">
                    <div data-select-search-results class="space-y-1.5 max-h-48 overflow-y-auto mt-2 hidden"></div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-2">ODP</label>
                    <select name="odp_id"
                            id="modal-odp-select"
                            data-searchable="true"
                            data-size="sm"
                            data-accent="blue"
                            data-search-placeholder="Cari kode atau nama ODP..."
                            class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            x-ref="infoOdpSelect">
                        <option value="">Tidak dihubungkan</option>
                        @foreach($odps as $odp)
                        <option value="{{ $odp->id }}" {{ old('odp_id', $onu->odp_id) == $odp->id ? 'selected' : '' }}>
                            {{ $odp->kode_odp ?? ('ODP ' . $odp->id) }} - {{ $odp->nama ?? '-' }}
                        </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-2">Catatan</label>
                <textarea name="description" rows="3" class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">{{ old('description', $onu->description) }}</textarea>
            </div>
            <div class="flex justify-end gap-2 pt-4 border-t border-gray-100">
                <button type="button" class="btn-secondary" @click="showInfoModal = false">Batal</button>
                <button type="submit" class="btn-primary"><i class="fas fa-save mr-2"></i>Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
@endcan

<!-- Modal Tambah Service -->
<div x-show="showAddServiceModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4">
    <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl overflow-hidden max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <div>
                <p class="text-xs uppercase tracking-wide text-blue-500 font-semibold">Service Management</p>
                <h3 class="text-base font-semibold text-gray-900">Tambah Service Baru</h3>
            </div>
            <button @click="showAddServiceModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('onus.services.store', $onu) }}" class="px-5 py-4">
            @csrf
            @include('onus.partials.service-form', ['service' => null, 'onuConfig' => $onuConfig ?? [], 'speedProfiles' => $speedProfiles, 'vlans' => $vlans, 'availableServiceIds' => $availableServiceIds])
            <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-gray-100">
                <button type="button" @click="showAddServiceModal = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary"><i class="fas fa-save mr-2"></i>Simpan Service</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Service -->
@foreach($onu->services as $service)
<div x-show="showEditServiceModal && editingServiceId == {{ $service->id }}" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4">
    <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl overflow-hidden max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <div>
                <p class="text-xs uppercase tracking-wide text-blue-500 font-semibold">Service Management</p>
                <h3 class="text-base font-semibold text-gray-900">Edit Service {{ $service->service_id }}</h3>
            </div>
            <button @click="showEditServiceModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('onus.services.update', [$onu, $service]) }}" class="px-5 py-4">
            @csrf @method('PUT')
            @include('onus.partials.service-form', ['service' => $service, 'onuConfig' => $onuConfig ?? [], 'speedProfiles' => $speedProfiles, 'vlans' => $vlans])
            <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-gray-100">
                <button type="button" @click="showEditServiceModal = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary"><i class="fas fa-save mr-2"></i>Update Service</button>
            </div>
        </form>
    </div>
</div>
@endforeach

<!-- Modal Remote Access -->
<div x-show="showRemoteAccessModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4">
    <div class="bg-white rounded-2xl w-full max-w-xl shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <div>
                <p class="text-xs uppercase tracking-wide text-blue-500 font-semibold">Remote Access</p>
                <h3 class="text-base font-semibold text-gray-900">Tambah Remote Access Rule</h3>
            </div>
            <button @click="showRemoteAccessModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        @php
            $primaryService = $onu->services->first();
            $currentRules = $primaryService?->remote_access_rules ?? [];
        @endphp
        @if($primaryService)
        <form method="POST" action="{{ route('onus.services.remote-access', [$onu, $primaryService]) }}"
              class="px-5 py-4 space-y-4"
              x-data="{
                remoteRules: @js($currentRules),
                newRule: { name: '', ingress: 'WAN', service: 'web', action: 'allow', enabled: true, source_ip: '', destination_ip: '' },
                addRule() {
                    if (!this.newRule.name || this.newRule.name.trim() === '') {
                        alert('Nama rule wajib diisi!');
                        return;
                    }
                    // Clone object untuk menghindari reference
                    const ruleToAdd = {
                        name: this.newRule.name.trim(),
                        ingress: this.newRule.ingress,
                        service: this.newRule.service,
                        action: this.newRule.action,
                        enabled: this.newRule.enabled === true || this.newRule.enabled === 'true',
                        source_ip: this.newRule.source_ip || '',
                        destination_ip: this.newRule.destination_ip || ''
                    };
                    this.remoteRules.push(ruleToAdd);
                    // Reset form
                    this.newRule = { name: '', ingress: 'WAN', service: 'web', action: 'allow', enabled: true, source_ip: '', destination_ip: '' };
                }
              }"
              @submit.prevent="
                if (remoteRules.length === 0) {
                    alert('Tambahkan minimal 1 rule sebelum menyimpan');
                    return false;
                }
                // Update hidden input dengan data terbaru
                $refs.rulesInput.value = JSON.stringify(remoteRules);
                console.log('Submitting rules:', remoteRules);
                console.log('JSON string:', $refs.rulesInput.value);
                // Submit form
                $el.submit();
              ">
            @csrf @method('PUT')
            <div>
                <!-- Existing Rules -->
                <div class="space-y-2 mb-4 max-h-40 overflow-y-auto border border-gray-200 rounded-xl p-3">
                    <p class="text-xs font-semibold text-gray-500 mb-2">Rules yang akan disimpan:</p>
                    <template x-if="remoteRules.length === 0">
                        <p class="text-xs text-gray-400 text-center py-2">Belum ada rule. Tambahkan rule baru di bawah.</p>
                    </template>
                    <template x-for="(rule, index) in remoteRules" :key="index">
                        <div class="flex items-center justify-between p-2 bg-gray-50 rounded-lg text-xs mb-1">
                            <div class="flex-1">
                                <span class="font-semibold" x-text="rule.name || ('Rule ' + (index + 1))"></span>
                                <span class="text-gray-500 ml-2" x-text="rule.ingress + ' · ' + rule.service + ' · ' + rule.action"></span>
                            </div>
                            <button type="button" @click="remoteRules.splice(index, 1)" class="text-red-600 hover:text-red-700 ml-2">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </template>
                </div>

                <!-- Form Tambah Rule Baru -->
                <div class="space-y-4 border-t border-gray-200 pt-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-2">Nama Rule</label>
                        <input type="text" x-model="newRule.name" class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl" placeholder="Contoh: Web Access">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-2">Ingress</label>
                            <select x-model="newRule.ingress" class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl">
                                <option value="WAN">WAN</option>
                                <option value="LAN">LAN</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-2">Service</label>
                            <select x-model="newRule.service" class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl">
                                <option value="web">Web</option>
                                <option value="ssh">SSH</option>
                                <option value="telnet">Telnet</option>
                                <option value="http">HTTP</option>
                                <option value="https">HTTPS</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-2">Action</label>
                        <div class="flex gap-3">
                            <label class="inline-flex items-center gap-2 rounded-xl border-2 px-4 py-2 cursor-pointer" :class="newRule.action === 'allow' ? 'border-green-500 bg-green-50' : 'border-gray-200'">
                                <input type="radio" x-model="newRule.action" value="allow" class="sr-only">
                                <span class="text-sm font-semibold">Allow</span>
                            </label>
                            <label class="inline-flex items-center gap-2 rounded-xl border-2 px-4 py-2 cursor-pointer" :class="newRule.action === 'deny' ? 'border-red-500 bg-red-50' : 'border-gray-200'">
                                <input type="radio" x-model="newRule.action" value="deny" class="sr-only">
                                <span class="text-sm font-semibold">Deny</span>
                            </label>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-2">Source IP</label>
                            <input type="text" x-model="newRule.source_ip" class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl" placeholder="0.0.0.0">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-2">Destination IP</label>
                            <input type="text" x-model="newRule.destination_ip" class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl" placeholder="0.0.0.0">
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" x-model="newRule.enabled" id="rule_enabled" class="w-4 h-4 text-blue-600 border-gray-300 rounded">
                        <label for="rule_enabled" class="text-sm text-gray-700">Aktifkan Rule</label>
                    </div>
                    <button type="button" @click="addRule()" class="btn-secondary w-full">
                        <i class="fas fa-plus mr-2"></i>Tambah ke List
                    </button>
                </div>

                <!-- Hidden input untuk rules -->
                <input type="hidden" name="rules" x-ref="rulesInput" :value="JSON.stringify(remoteRules)">

                <!-- Debug info -->
                <div class="text-xs text-gray-400 mb-2" x-show="remoteRules.length > 0">
                    <i class="fas fa-info-circle mr-1"></i>
                    <span x-text="remoteRules.length + ' rule(s) akan disimpan'"></span>
                </div>
                <div class="text-xs text-red-500 mb-2" x-show="remoteRules.length === 0">
                    <i class="fas fa-exclamation-circle mr-1"></i>
                    Tambahkan minimal 1 rule sebelum menyimpan
                </div>

                <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-gray-100">
                    <button type="button" @click="showRemoteAccessModal = false" class="btn-secondary">Batal</button>
                    <button type="submit" class="btn-primary" :disabled="remoteRules.length === 0" :class="{ 'opacity-50 cursor-not-allowed': remoteRules.length === 0 }">
                        <i class="fas fa-save mr-2"></i>Simpan Rules (<span x-text="remoteRules.length"></span>)
                    </button>
                </div>
            </div>
        </form>
        @else
        <div class="px-5 py-4 text-center">
            <p class="text-sm text-gray-400">Buat service terlebih dahulu untuk mengatur remote access.</p>
            <button @click="showRemoteAccessModal = false" class="btn-secondary mt-4">Tutup</button>
        </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script type="application/json" id="onu-pelanggan-search-options">{!! json_encode($pelangganSearchOptionsModal, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const initSelectSearch = (wrapper) => {
            const input = wrapper.querySelector('[data-select-search-input]');
            const hiddenInput = wrapper.querySelector('[data-select-search-value]');
            const resultsContainer = wrapper.querySelector('[data-select-search-results]');
            const clearBtn = wrapper.querySelector('[data-select-search-clear]');

            let optionsData = [];
            try {
                if (wrapper.dataset.optionsScript) {
                    const scriptEl = document.querySelector(wrapper.dataset.optionsScript);
                    optionsData = scriptEl ? JSON.parse(scriptEl.textContent || '[]') : [];
                } else if (wrapper.dataset.options) {
                    optionsData = JSON.parse(wrapper.dataset.options);
                }
            } catch (err) {
                console.error('Gagal parse daftar pelanggan:', err);
                optionsData = [];
            }

            if (!input || !hiddenInput || !resultsContainer || optionsData.length === 0) {
                return;
            }

            resultsContainer.classList.add('hidden');

            const maxItems = parseInt(wrapper.dataset.maxItems || '10', 10);

            const updateClearBtn = () => {
                if (!clearBtn) return;
                if (hiddenInput.value || input.value.trim() !== '') {
                    clearBtn.classList.remove('hidden');
                } else {
                    clearBtn.classList.add('hidden');
                }
            };

            const setDisplayValue = (option) => {
                if (!option) return;
                const subtitle = option.subtitle ? ` • ${option.subtitle}` : '';
                input.value = `${option.label}${subtitle}`;
                updateClearBtn();
            };

            const selectOption = (option) => {
                hiddenInput.value = option.value;
                hiddenInput.dispatchEvent(new Event('change'));
                setDisplayValue(option);
                resultsContainer.innerHTML = '';
                resultsContainer.classList.add('hidden');
            };

            if (clearBtn) {
                clearBtn.addEventListener('click', () => {
                    hiddenInput.value = '';
                    input.value = '';
                    hiddenInput.dispatchEvent(new Event('change'));
                    resultsContainer.innerHTML = '';
                    resultsContainer.classList.add('hidden');
                    updateClearBtn();
                    input.focus();
                });
            }

            const renderResults = (term = '') => {
                const normalized = (term || '').trim().toLowerCase();

                const filtered = (normalized === ''
                    ? optionsData
                    : optionsData.filter(option => {
                        return [option.label, option.subtitle, option.meta]
                            .filter(Boolean)
                            .some(text => String(text).toLowerCase().includes(normalized));
                    })
                ).slice(0, maxItems);

                resultsContainer.innerHTML = '';
                resultsContainer.classList.remove('hidden');

                if (filtered.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'p-2.5 text-xs text-gray-400 bg-gray-50 rounded-lg border border-gray-100';
                    empty.textContent = 'Pelanggan tidak ditemukan';
                    resultsContainer.appendChild(empty);
                    return;
                }

                filtered.forEach(option => {
                    const card = document.createElement('div');
                    card.className = 'p-2.5 text-xs bg-white border border-gray-200 rounded-lg shadow-sm cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition';

                    const title = document.createElement('p');
                    title.className = 'font-semibold text-gray-900';
                    title.textContent = option.label;
                    card.appendChild(title);

                    if (option.subtitle) {
                        const subtitle = document.createElement('p');
                        subtitle.className = 'text-gray-600 font-mono text-[11px]';
                        subtitle.textContent = option.subtitle;
                        card.appendChild(subtitle);
                    }

                    if (option.meta) {
                        const meta = document.createElement('p');
                        meta.className = 'text-gray-400 text-[11px] mt-0.5';
                        meta.textContent = option.meta;
                        card.appendChild(meta);
                    }

                    card.addEventListener('click', () => selectOption(option));
                    resultsContainer.appendChild(card);
                });
            };

            const debounce = (fn, delay = 150) => {
                let timeout;
                return (...args) => {
                    clearTimeout(timeout);
                    timeout = setTimeout(() => fn.apply(null, args), delay);
                };
            };

            input.addEventListener('focus', () => {
                renderResults(input.value.trim());
            });

            input.addEventListener('input', debounce((event) => {
                updateClearBtn();
                renderResults(event.target.value.trim());
            }, 150));

            if (hiddenInput.value) {
                const selectedOption = optionsData.find(option => option.value === hiddenInput.value);
                if (selectedOption) {
                    setDisplayValue(selectedOption);
                }
            } else {
                updateClearBtn();
            }
        };

        document.querySelectorAll('[data-select-search]').forEach(initSelectSearch);

        document.querySelectorAll('.onu-action-form').forEach((form) => {
            const handler = async function(event) {
                event.preventDefault();
                const title = form.dataset.confirmTitle || 'Konfirmasi';
                const text = form.dataset.confirmText || 'Lanjutkan aksi ini?';
                const icon = form.dataset.confirmIcon || 'warning';
                const confirmButtonText = form.dataset.confirmButton || 'Ya, lanjutkan';

                const result = await Swal.fire({
                    title,
                    text,
                    icon,
                    showCancelButton: true,
                    confirmButtonText,
                    cancelButtonText: 'Batal',
                    focusCancel: true,
                });

                if (result.isConfirmed) {
                    form.removeEventListener('submit', handler);
                    form.submit();
                }
            };

            form.addEventListener('submit', handler);
        });
    });
</script>
@endpush


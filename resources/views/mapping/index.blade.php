@extends('layouts.app')

@section('title', 'Mapping - WiFi Billing Management')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />
<style>
    #mapping-map {
        height: calc(100vh - 200px);
        min-height: 600px;
        border-radius: 12px;
        border: 2px solid #e5e7eb;
        z-index: 1;
    }
    .leaflet-container {
        z-index: 1;
    }
    .map-controls {
        position: absolute;
        top: 10px;
        right: 10px;
        z-index: 30;
        background: white;
        padding: 12px;
        border-radius: 12px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        min-width: 200px;
        max-height: 80vh;
        overflow-y: auto;
    }
    .map-legend {
        position: absolute;
        bottom: 10px;
        left: 10px;
        z-index: 30;
        background: white;
        padding: 12px;
        border-radius: 12px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        max-width: 180px;
    }
    .legend-item {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 8px;
        font-size: 12px;
    }
    .legend-icon {
        width: 20px;
        height: 20px;
        border-radius: 50%;
        border: 2px solid white;
        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
    }

    /* Mobile responsive */
    @media (max-width: 640px) {
        .map-controls {
            top: 5px;
            right: 5px;
            padding: 8px;
            min-width: 140px;
            max-width: 150px;
            max-height: 70vh;
            font-size: 10px;
        }
        .map-controls label {
            font-size: 10px !important;
            gap: 4px;
        }
        .map-controls .text-sm {
            font-size: 10px !important;
        }
        .map-controls .space-y-2 > * {
            margin-bottom: 4px;
        }
        .map-controls .space-y-3 > * {
            margin-bottom: 6px;
        }
        .map-controls input[type="checkbox"] {
            width: 12px;
            height: 12px;
        }
        .map-legend {
            bottom: 5px;
            left: 5px;
            padding: 6px 8px;
            max-width: 120px;
            font-size: 10px;
        }
        .map-legend p {
            font-size: 10px !important;
            margin-bottom: 4px !important;
        }
        .legend-item {
            gap: 4px;
            margin-bottom: 4px;
            font-size: 9px;
        }
        .legend-icon {
            width: 14px;
            height: 14px;
        }
        .legend-item span {
            font-size: 9px;
        }
    }
</style>
@endpush

@section('content')
<div class="space-y-6">
    <div class="page-header">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-16 sm:h-16 bg-gradient-to-br from-green-500 to-green-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-map"></i>
            </div>
            <div>
                <h1 class="page-header__title text-slate-900">Mapping ODP & Pelanggan</h1>
                <p class="mt-1 text-xs sm:text-sm text-gray-600">Visualisasi lokasi ODP dan pelanggan di peta</p>
            </div>
        </div>
        <div class="page-header__actions flex flex-col sm:flex-row gap-2 sm:gap-3">
            @if(auth()->user()->can('edit-pelanggan') || auth()->user()->can('manage-mapping'))
            <a href="{{ route('mapping.batch-location') }}"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:shadow-lg transition">
                <i class="fas fa-plus mr-2 text-xs sm:text-sm"></i>Tambah Koordinat Pelanggan
            </a>
            @endif
            <a href="{{ route('odps.index') }}"
               class="inline-flex items-center justify-center px-4 sm:px-5 py-2 text-xs sm:text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 bg-white hover:bg-gray-50 transition">
                <i class="fas fa-list mr-2 text-xs sm:text-sm"></i>Daftar ODP
            </a>
        </div>
    </div>

    <!-- Filters -->
    <div class="app-card app-card--soft">
        <form method="GET" action="{{ route('mapping.index') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-2">
                    <i class="fas fa-project-diagram mr-1"></i>Filter ODC
                </label>
                <select name="odc_id"
                        id="filter-odc"
                        data-searchable="true"
                        data-size="sm"
                        data-accent="green"
                        data-search-placeholder="Cari kode atau nama ODC..."
                        class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">Semua ODC</option>
                    @foreach($allOdcs as $odc)
                    <option value="{{ $odc->id }}" {{ request('odc_id') == $odc->id ? 'selected' : '' }}>{{ $odc->kode_odc }} - {{ $odc->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-2">
                    <i class="fas fa-filter mr-1"></i>Filter ODP
                </label>
                <select name="odp_id"
                        id="filter-odp"
                        data-searchable="true"
                        data-size="sm"
                        data-accent="green"
                        data-search-placeholder="Cari kode atau nama ODP..."
                        class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">Semua ODP</option>
                    @foreach($allOdps as $odp)
                    <option value="{{ $odp->id }}" {{ request('odp_id') == $odp->id ? 'selected' : '' }}>{{ $odp->kode_odp }} - {{ $odp->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-2">
                    <i class="fas fa-user-tie mr-1"></i>Filter Penagih
                </label>
                <select name="penagih_id"
                        id="filter-penagih"
                        class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">Semua Penagih</option>
                    @foreach($penagihs as $penagih)
                    <option value="{{ $penagih->id }}" {{ request('penagih_id') == $penagih->id ? 'selected' : '' }}>{{ $penagih->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-2">
                    <i class="fas fa-info-circle mr-1"></i>Status Pelanggan
                </label>
                <select name="status"
                        id="filter-status"
                        class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">Semua Status</option>
                    <option value="aktif" {{ request('status') === 'aktif' ? 'selected' : '' }}>Aktif</option>
                    <option value="isolir" {{ request('status') === 'isolir' ? 'selected' : '' }}>Isolir</option>
                    <option value="bayar double" {{ request('status') === 'bayar double' ? 'selected' : '' }}>Bayar Double</option>
                    <option value="nonaktif" {{ request('status') === 'nonaktif' ? 'selected' : '' }}>Nonaktif</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2.5 text-sm font-semibold bg-green-600 text-white rounded-xl hover:bg-green-700 transition">
                    <i class="fas fa-filter mr-2"></i>Filter
                </button>
                <a href="{{ route('mapping.index') }}"
                   class="px-4 py-2.5 text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50 transition">
                    <i class="fas fa-redo"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- Map Container -->
    <div class="app-card app-card--soft p-0 relative">
        <div id="mapping-map"></div>

        <!-- Map Controls -->
        <div class="map-controls">
            <div class="space-y-3">
                <div>
                    <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 mb-2">
                        <i class="fas fa-layer-group text-purple-500"></i>Layer
                    </label>
                    <div class="space-y-2">
                        <label class="flex items-center gap-2 text-xs">
                            <input type="checkbox" id="toggle-odc" checked class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span>ODC</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs">
                            <input type="checkbox" id="toggle-odp" checked class="rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                            <span>ODP</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs">
                            <input type="checkbox" id="toggle-pelanggan" checked class="rounded border-gray-300 text-green-600 focus:ring-green-500">
                            <span>Pelanggan</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs">
                            <input type="checkbox" id="toggle-connection" checked class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span>Garis ODC-ODP</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs">
                            <input type="checkbox" id="toggle-pelanggan-connection" checked class="rounded border-gray-300 text-green-600 focus:ring-green-500">
                            <span>Garis Pelanggan-ODP</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs">
                            <input type="checkbox" id="toggle-odp-connection" checked class="rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                            <span>Garis ODP-ODP</span>
                        </label>
                    </div>
                    <div class="mt-3 pt-3 border-t border-gray-200">
                        <label class="flex items-center gap-2 text-xs">
                            <input type="checkbox" id="toggle-satellite" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span>Mode Satelit</span>
                        </label>
                    </div>
                    <div class="mt-3 pt-3 border-t border-gray-200">
                        <label for="map-icon-style" class="block text-xs font-semibold text-gray-700 mb-1.5">
                            <i class="fas fa-map-pin text-orange-500 mr-1"></i>Gaya Ikon Peta
                        </label>
                        <select id="map-icon-style" class="w-full px-2.5 py-1.5 text-xs font-medium border border-gray-200 rounded-lg bg-gray-50 focus:ring-2 focus:ring-blue-500">
                            <option value="ftth">Pin FTTH (Custom)</option>
                            <option value="node">Node Fiber (Pembanding)</option>
                            <option value="classic">Bulat Klasik</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Map Legend -->
        <div class="map-legend">
            <p class="text-xs font-semibold text-gray-700 mb-2">Legenda</p>
            <div class="legend-item">
                <div id="legend-icon-odc" class="flex items-center justify-center w-5 h-5"></div>
                <span>ODC</span>
            </div>
            <div class="legend-item">
                <div id="legend-icon-odp" class="flex items-center justify-center w-5 h-5"></div>
                <span>ODP</span>
            </div>
            <div class="legend-item">
                <div id="legend-icon-pelanggan" class="flex items-center justify-center w-5 h-5"></div>
                <span>Pelanggan Aktif</span>
            </div>
            <div class="legend-item">
                <div id="legend-icon-isolir" class="flex items-center justify-center w-5 h-5"></div>
                <span>Isolir</span>
            </div>
            <div class="legend-item">
                <div id="legend-icon-offline" class="flex items-center justify-center w-5 h-5"></div>
                <span>Nonaktif</span>
            </div>
            <div class="legend-item">
                <div style="width: 20px; height: 3px; background: #6366f1; border-radius: 2px; margin-right: 8px; opacity: 0.7;"></div>
                <span>Garis ODC-ODP</span>
            </div>
            <div class="legend-item">
                <div style="width: 20px; height: 2px; background: #10b981; border-radius: 2px; margin-right: 8px; opacity: 0.6;"></div>
                <span>Garis Pelanggan-ODP</span>
            </div>
            <div class="legend-item">
                <div style="width: 20px; height: 2.5px; background: #f59e0b; border-radius: 2px; margin-right: 8px; opacity: 0.7;"></div>
                <span>Garis ODP-ODP</span>
            </div>
        </div>
    </div>

    <!-- Statistics -->
    @php
        $hasActiveFilter = request()->filled('odc_id') || request()->filled('odp_id') || request()->filled('penagih_id') || request()->filled('status');
        $statusCards = [
            [
                'key' => 'aktif',
                'label' => 'Pelanggan Aktif',
                'icon' => 'fa-user-check',
                'bg' => 'bg-emerald-50 border-emerald-100',
                'iconBg' => 'bg-emerald-100 text-emerald-600',
                'valueColor' => 'text-emerald-700',
            ],
            [
                'key' => 'bayar_double',
                'label' => 'Bayar Double',
                'icon' => 'fa-layer-group',
                'bg' => 'bg-blue-50 border-blue-100',
                'iconBg' => 'bg-blue-100 text-blue-600',
                'valueColor' => 'text-blue-700',
            ],
            [
                'key' => 'isolir',
                'label' => 'Pelanggan Isolir',
                'icon' => 'fa-ban',
                'bg' => 'bg-amber-50 border-amber-100',
                'iconBg' => 'bg-amber-100 text-amber-600',
                'valueColor' => 'text-amber-700',
            ],
            [
                'key' => 'nonaktif',
                'label' => 'Pelanggan Nonaktif',
                'icon' => 'fa-user-slash',
                'bg' => 'bg-slate-50 border-slate-200',
                'iconBg' => 'bg-slate-200 text-slate-600',
                'valueColor' => 'text-slate-700',
            ],
        ];
    @endphp

    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-gray-900">Ringkasan Pelanggan, Koordinat &amp; Infrastruktur</h2>
                <p class="text-xs text-gray-500">
                    Menampilkan total keseluruhan pelanggan termasuk yang sudah maupun belum memiliki titik koordinat di peta.
                </p>
            </div>
            @if($hasActiveFilter)
            <span class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                <i class="fas fa-filter mr-1.5"></i>Angka mengikuti filter aktif
            </span>
            @endif
        </div>

        <!-- Ringkasan Utama -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="app-card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs text-gray-500 font-semibold">Total Pelanggan</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($mappingStats['total_pelanggan']) }}</p>
                        <p class="text-[11px] text-gray-500 mt-1">
                            Aktif + Bayar Double: <span class="font-semibold text-gray-700">{{ number_format($mappingStats['aktif_operasional']) }}</span>
                        </p>
                    </div>
                    <div class="h-12 w-12 bg-indigo-50 rounded-xl flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-users text-indigo-600"></i>
                    </div>
                </div>
            </div>

            <div class="app-card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs text-gray-500 font-semibold">Sudah Punya Koordinat</p>
                        <p class="text-2xl font-bold text-emerald-700 mt-1">{{ number_format($mappingStats['dengan_koordinat']) }}</p>
                        <p class="text-[11px] text-gray-500 mt-1">
                            {{ $mappingStats['mapped_percent'] }}% sudah tampil di peta
                        </p>
                    </div>
                    <div class="h-12 w-12 bg-emerald-50 rounded-xl flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-map-pin text-emerald-600"></i>
                    </div>
                </div>
            </div>

            <div class="app-card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs text-gray-500 font-semibold">Belum Punya Koordinat</p>
                        <p class="text-2xl font-bold text-rose-600 mt-1">{{ number_format($mappingStats['belum_koordinat']) }}</p>
                        <p class="text-[11px] text-gray-500 mt-1">
                            Belum muncul di peta
                            @if(auth()->user()->can('edit-pelanggan') || auth()->user()->can('manage-mapping'))
                                @if($mappingStats['belum_koordinat'] > 0)
                                    &bull; <a href="{{ route('mapping.batch-location') }}" class="text-blue-600 hover:underline font-semibold">Tandai (Batch)</a>
                                @endif
                            @endif
                        </p>
                    </div>
                    <div class="h-12 w-12 bg-rose-50 rounded-xl flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-location-crosshairs text-rose-600"></i>
                    </div>
                </div>
            </div>

            <div class="app-card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs text-gray-500 font-semibold">Total ODP &amp; ODC</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($mappingStats['total_odp']) }} <span class="text-sm font-semibold text-gray-500">ODP</span></p>
                        <p class="text-[11px] text-gray-500 mt-1">
                            Aktif: <span class="font-semibold text-emerald-700">{{ $mappingStats['odp_aktif'] }}</span>
                            &bull; Penuh: <span class="font-semibold text-amber-700">{{ $mappingStats['odp_penuh'] }}</span>
                            &bull; Nonaktif: <span class="font-semibold text-gray-700">{{ $mappingStats['odp_nonaktif'] }}</span>
                            &bull; ODC: <span class="font-semibold text-red-600">{{ $mappingStats['total_odc'] }}</span>
                        </p>
                    </div>
                    <div class="h-12 w-12 bg-purple-50 rounded-xl flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-map-marker-alt text-purple-600"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Rincian Status Pelanggan -->
        <div class="app-card">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <p class="text-xs uppercase tracking-wide text-indigo-600 font-semibold">Rincian Status Pelanggan</p>
                <p class="text-[11px] text-gray-500">
                    Total rincian = Aktif + Bayar Double + Isolir + Nonaktif ({{ number_format($mappingStats['total_pelanggan']) }})
                </p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                @foreach($statusCards as $card)
                    @php
                        $stat = $mappingStats['statuses'][$card['key']];
                    @endphp
                    <div class="rounded-xl border p-3.5 {{ $card['bg'] }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-gray-700">{{ $card['label'] }}</span>
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs {{ $card['iconBg'] }}">
                                <i class="fas {{ $card['icon'] }}"></i>
                            </span>
                        </div>
                        <p class="text-xl font-bold mt-1.5 {{ $card['valueColor'] }}">{{ number_format($stat['total']) }}</p>
                        <div class="mt-2 pt-2 border-t border-black/5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-gray-600">
                            <span><i class="fas fa-map-pin text-emerald-600 mr-1"></i>Di peta: <strong>{{ number_format($stat['mapped']) }}</strong></span>
                            <span><i class="fas fa-circle-question text-rose-500 mr-1"></i>Belum titik: <strong>{{ number_format($stat['unmapped']) }}</strong></span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
@include('partials.leaflet-layers')
<script>
    let map, odcLayer, odpLayer, pelangganLayer, connectionLayer, pelangganConnectionLayer, odpConnectionLayer;
    let currentTileLayer = null;
    let satelliteMode = false;

    // Tile layer helpers
    const createOsmLayer = () => window.createAppOsmLayer();
    const createSatelliteLayer = () => window.createAppSatelliteLayer();

    const mainOsmLayer = createOsmLayer();
    const mainSatelliteLayer = createSatelliteLayer();

    // Initialize main mapping map
    function initMainMap() {
        const defaultLat = -6.49492336972348;
        const defaultLng = 107.53623899978002;

        map = L.map('mapping-map').setView([defaultLat, defaultLng], 13);

        // Add default tile layer
        currentTileLayer = mainOsmLayer;
        currentTileLayer.addTo(map);

        // Create layer groups
        odcLayer = L.layerGroup().addTo(map);
        odpLayer = L.layerGroup().addTo(map);
        pelangganLayer = L.markerClusterGroup({
            chunkedLoading: true,
            maxClusterRadius: 50
        }).addTo(map);
        connectionLayer = L.layerGroup().addTo(map);
        pelangganConnectionLayer = L.layerGroup().addTo(map);
        odpConnectionLayer = L.layerGroup().addTo(map);

        // Load markers and connections
        loadOdcMarkers();
        loadODPMarkers();
        loadPelangganMarkers();
        loadConnectionLines();           // ODC → ODP
        loadPelangganConnectionLines();  // Pelanggan → ODP
        loadOdpConnectionLines();        // ODP child → ODP parent

        // Toggle layers
        document.getElementById('toggle-odc').addEventListener('change', function(e) {
            if (e.target.checked) {
                map.addLayer(odcLayer);
            } else {
                map.removeLayer(odcLayer);
            }
        });

        document.getElementById('toggle-odp').addEventListener('change', function(e) {
            if (e.target.checked) {
                map.addLayer(odpLayer);
            } else {
                map.removeLayer(odpLayer);
            }
        });

        document.getElementById('toggle-pelanggan').addEventListener('change', function(e) {
            if (e.target.checked) {
                map.addLayer(pelangganLayer);
            } else {
                map.removeLayer(pelangganLayer);
            }
        });

        document.getElementById('toggle-connection').addEventListener('change', function(e) {
            if (e.target.checked) {
                map.addLayer(connectionLayer);
            } else {
                map.removeLayer(connectionLayer);
            }
        });

        document.getElementById('toggle-pelanggan-connection').addEventListener('change', function(e) {
            if (e.target.checked) {
                map.addLayer(pelangganConnectionLayer);
            } else {
                map.removeLayer(pelangganConnectionLayer);
            }
        });

        document.getElementById('toggle-odp-connection').addEventListener('change', function(e) {
            if (e.target.checked) {
                map.addLayer(odpConnectionLayer);
            } else {
                map.removeLayer(odpConnectionLayer);
            }
        });

        // Toggle satellite mode
        document.getElementById('toggle-satellite').addEventListener('change', function(e) {
            satelliteMode = e.target.checked;
            map.removeLayer(currentTileLayer);
            currentTileLayer = satelliteMode ? mainSatelliteLayer : mainOsmLayer;
            currentTileLayer.addTo(map);
        });

        // Icon style switcher (Pin FTTH vs Node Fiber vs Klasik)
        function updateLegendIcons(style) {
            const swatches = window.getMapLegendSwatches(style);
            const mapIds = {
                'legend-icon-odc': swatches.odc,
                'legend-icon-odp': swatches.odp,
                'legend-icon-pelanggan': swatches.pelanggan,
                'legend-icon-isolir': swatches.pelangganIsolir,
                'legend-icon-offline': swatches.pelangganOffline
            };
            Object.entries(mapIds).forEach(([elId, html]) => {
                const el = document.getElementById(elId);
                if (el) el.innerHTML = html;
            });
        }

        const iconStyleSelect = document.getElementById('map-icon-style');
        if (iconStyleSelect) {
            const savedStyle = window.getMapIconStyle();
            iconStyleSelect.value = savedStyle;
            updateLegendIcons(savedStyle);

            iconStyleSelect.addEventListener('change', function(e) {
                const chosen = e.target.value;
                window.setMapIconStyle(chosen);
                updateLegendIcons(chosen);
                loadOdcMarkers();
                loadODPMarkers();
                loadPelangganMarkers();
            });
        }
    }

    // Load ODC markers
    function loadOdcMarkers() {
        odcLayer.clearLayers();

        @foreach($odcs as $odc)
        @if($odc->latitude && $odc->longitude)
        const odcIcon{{ $odc->id }} = window.getMapMarkerIcon('odc', @json($odc->status ?? 'aktif'));

        const odcMarker{{ $odc->id }} = L.marker([{{ $odc->latitude }}, {{ $odc->longitude }}], { icon: odcIcon{{ $odc->id }} })
            .addTo(odcLayer)
            .bindPopup(`
                <div class="text-sm">
                    <h3 class="font-bold text-indigo-600 mb-1">{{ $odc->kode_odc }}</h3>
                    <p class="text-gray-700 mb-1">{{ $odc->nama }}</p>
                    <p class="text-xs text-gray-500 mb-2">{{ $odc->alamat ?? 'Tidak ada alamat' }}</p>
                    <p class="text-xs text-gray-600 mb-2">ODP tersambung: {{ $odc->odps->count() }}</p>
                    @if($odc->odps->count())
                    <div class="mb-2 max-h-24 overflow-y-auto">
                        @foreach($odc->odps as $odp)
                        <div class="flex items-center justify-between text-xs text-gray-700 mb-1">
                            <span>{{ $odp->kode_odp }} - {{ $odp->nama }}</span>
                            <a href="{{ route('odps.show', $odp) }}" class="text-blue-600 hover:underline">
                                <i class="fas fa-eye"></i>
                            </a>
                        </div>
                        @endforeach
                    </div>
                    @endif
                    <a href="{{ route('odcs.show', $odc) }}" class="text-indigo-600 hover:underline text-xs mr-3">
                        <i class="fas fa-eye mr-1"></i>Detail ODC
                    </a>
                    @if($odc->latitude && $odc->longitude)
                    <a href="https://www.google.com/maps/search/?api=1&query={{ $odc->latitude }},{{ $odc->longitude }}" target="_blank" class="text-green-600 hover:underline text-xs">
                        <i class="fas fa-external-link-alt mr-1"></i>Google Maps
                    </a>
                    @endif
                </div>
            `);
        @endif
        @endforeach
    }

    // Load ODP markers
    function loadODPMarkers() {
        odpLayer.clearLayers();

        @foreach($odps as $odp)
        const odpIcon{{ $odp->id }} = window.getMapMarkerIcon('odp', @json($odp->status ?? 'aktif'));

        const odpMarker{{ $odp->id }} = L.marker([{{ $odp->latitude }}, {{ $odp->longitude }}], { icon: odpIcon{{ $odp->id }} })
            .addTo(odpLayer)
            .bindPopup(`
                <div class="text-sm">
                    <h3 class="font-bold text-purple-600 mb-1">${@json($odp->kode_odp)}</h3>
                    <p class="text-gray-700 mb-1">${@json($odp->nama)}</p>
                    <p class="text-xs text-gray-500 mb-2">${@json($odp->alamat ?: 'Tidak ada alamat')}</p>
                    <p class="text-xs text-gray-600 mb-2">Port: ${@json($odp->port_terpakai)}/${@json($odp->kapasitas)}</p>
                    @if($odp->parentOdp)
                    <p class="text-xs text-amber-600 mb-1">
                        <i class="fas fa-link mr-1"></i>Terhubung ke ODP: <strong>${@json($odp->parentOdp->kode_odp)}</strong> - ${@json($odp->parentOdp->nama)}
                    </p>
                    @endif
                    @if($odp->odc)
                    <p class="text-xs text-indigo-600 mb-1">
                        <i class="fas fa-project-diagram mr-1"></i>ODC: <strong>${@json($odp->odc->kode_odc)}</strong> - ${@json($odp->odc->nama)}
                    </p>
                    @else
                    <p class="text-xs text-gray-400 mb-1">
                        <i class="fas fa-project-diagram mr-1"></i>Belum terhubung ke ODC
                    </p>
                    @endif
                    @if($odp->childOdps->count() > 0)
                    <p class="text-xs text-purple-600 mb-2">
                        <i class="fas fa-sitemap mr-1"></i>ODP Child: {{ $odp->childOdps->count() }} terhubung
                    </p>
                    @endif
                    <a href="{{ route('odps.show', $odp) }}" class="text-blue-600 hover:underline text-xs mr-3">
                        <i class="fas fa-eye mr-1"></i>Detail
                    </a>
                    <a href="https://www.google.com/maps/search/?api=1&query={{ $odp->latitude }},{{ $odp->longitude }}" target="_blank" class="text-green-600 hover:underline text-xs">
                        <i class="fas fa-external-link-alt mr-1"></i>Google Maps
                    </a>
                </div>
            `);
        @endforeach
    }

    // Load pelanggan markers
    function loadPelangganMarkers() {
        pelangganLayer.clearLayers();

        @foreach($pelanggans as $pelanggan)
        const pelangganIcon{{ $pelanggan->id }} = window.getMapMarkerIcon('pelanggan', @json($pelanggan->status ?? 'aktif'));

        L.marker([{{ $pelanggan->latitude }}, {{ $pelanggan->longitude }}], { icon: pelangganIcon{{ $pelanggan->id }} })
            .addTo(pelangganLayer)
            .bindPopup(`
                <div class="text-sm">
                    <h3 class="font-bold text-green-600 mb-1">${@json($pelanggan->nama)}</h3>
                    <p class="text-xs text-gray-600 mb-1">${@json($pelanggan->pppoe)}</p>
                    <p class="text-xs text-gray-500 mb-2">${@json($pelanggan->alamat ?: 'Tidak ada alamat')}</p>
                    @if($pelanggan->odp)
                    <p class="text-xs text-purple-600 mb-1"><i class="fas fa-map-marker-alt mr-1"></i>ODP: ${@json($pelanggan->odp->kode_odp)}</p>
                    @if($pelanggan->odp->odc)
                    <p class="text-xs text-indigo-600 mb-2"><i class="fas fa-project-diagram mr-1"></i>ODC: ${@json($pelanggan->odp->odc->kode_odc)}</p>
                    @endif
                    @endif
                    <a href="{{ route('pelanggans.show', $pelanggan) }}" class="text-blue-600 hover:underline text-xs mr-3">
                        <i class="fas fa-eye mr-1"></i>Detail
                    </a>
                    <a href="https://www.google.com/maps/search/?api=1&query={{ $pelanggan->latitude }},{{ $pelanggan->longitude }}" target="_blank" class="text-green-600 hover:underline text-xs">
                        <i class="fas fa-external-link-alt mr-1"></i>Google Maps
                    </a>
                </div>
            `);
        @endforeach
    }

    // Load connection lines (ODC to ODP)
    // Hanya untuk ODP yang terhubung langsung ke ODC (tidak punya parent_odp_id)
    function loadConnectionLines() {
        connectionLayer.clearLayers();

        @foreach($odcs as $odc)
        @if($odc->latitude && $odc->longitude && $odc->odps->count() > 0)
        @foreach($odc->odps as $odp)
        @if($odp->latitude && $odp->longitude && !$odp->parent_odp_id)
        // Hanya gambar garis jika ODP terhubung langsung (tidak punya parent ODP)
        // Create polyline from ODC to ODP
        const connectionLine{{ $odc->id }}_{{ $odp->id }} = L.polyline(
            [
                [{{ $odc->latitude }}, {{ $odc->longitude }}],
                [{{ $odp->latitude }}, {{ $odp->longitude }}]
            ],
            {
                color: '#6366f1', // Indigo color
                weight: 3,
                opacity: 0.7,
                dashArray: '5, 5', // Dashed line
                smoothFactor: 1
            }
        ).addTo(connectionLayer);

        // Add popup to line showing connection info
        connectionLine{{ $odc->id }}_{{ $odp->id }}.bindPopup(`
            <div class="text-xs">
                <p class="font-semibold text-indigo-600 mb-1">Koneksi ODC-ODP</p>
                <p class="text-gray-700 mb-1">
                    <strong>ODC:</strong> {{ $odc->kode_odc }} - {{ $odc->nama }}
                </p>
                <p class="text-gray-700">
                    <strong>ODP:</strong> {{ $odp->kode_odp }} - {{ $odp->nama }}
                </p>
            </div>
        `);
        @endif
        @endforeach
        @endif
        @endforeach
    }

    // Load connection lines (Pelanggan to ODP)
    function loadPelangganConnectionLines() {
        pelangganConnectionLayer.clearLayers();

        @foreach($pelanggans as $pelanggan)
        @if($pelanggan->odp && $pelanggan->latitude && $pelanggan->longitude && $pelanggan->odp->latitude && $pelanggan->odp->longitude)
        // Create polyline from Pelanggan to ODP
        const pelangganConnectionLine{{ $pelanggan->id }} = L.polyline(
            [
                [{{ $pelanggan->latitude }}, {{ $pelanggan->longitude }}],
                [{{ $pelanggan->odp->latitude }}, {{ $pelanggan->odp->longitude }}]
            ],
            {
                color: '#10b981', // Green color for pelanggan-ODP connection
                weight: 2,
                opacity: 0.6,
                dashArray: '3, 3', // Smaller dash for pelanggan connections
                smoothFactor: 1
            }
        ).addTo(pelangganConnectionLayer);

        // Add popup to line showing connection info
        pelangganConnectionLine{{ $pelanggan->id }}.bindPopup(`
            <div class="text-xs">
                <p class="font-semibold text-green-600 mb-1">Koneksi Pelanggan-ODP</p>
                <p class="text-gray-700 mb-1">
                    <strong>Pelanggan:</strong> {{ $pelanggan->nama }} ({{ $pelanggan->pppoe }})
                </p>
                <p class="text-gray-700">
                    <strong>ODP:</strong> {{ $pelanggan->odp->kode_odp }} - {{ $pelanggan->odp->nama }}
                </p>
            </div>
        `);
        @endif
        @endforeach
    }

    // Load connection lines (ODP to ODP parent-child)
    function loadOdpConnectionLines() {
        odpConnectionLayer.clearLayers();

        @foreach($odps as $odp)
        @if($odp->parentOdp && $odp->latitude && $odp->longitude && $odp->parentOdp->latitude && $odp->parentOdp->longitude)
        // Create polyline from child ODP to parent ODP
        const odpConnectionLine{{ $odp->id }} = L.polyline(
            [
                [{{ $odp->latitude }}, {{ $odp->longitude }}],
                [{{ $odp->parentOdp->latitude }}, {{ $odp->parentOdp->longitude }}]
            ],
            {
                color: '#f59e0b', // Amber color for ODP-ODP connection
                weight: 2.5,
                opacity: 0.7,
                dashArray: '4, 4', // Dashed line
                smoothFactor: 1
            }
        ).addTo(odpConnectionLayer);

        // Add popup to line showing connection info
        odpConnectionLine{{ $odp->id }}.bindPopup(`
            <div class="text-xs">
                <p class="font-semibold text-amber-600 mb-1">Koneksi ODP Parent-Child</p>
                <p class="text-gray-700 mb-1">
                    <strong>Child:</strong> {{ $odp->kode_odp }} - {{ $odp->nama }}
                </p>
                <p class="text-gray-700">
                    <strong>Parent:</strong> {{ $odp->parentOdp->kode_odp }} - {{ $odp->parentOdp->nama }}
                </p>
            </div>
        `);
        @endif
        @endforeach
    }

    // Initialize main map when page loads
    document.addEventListener('DOMContentLoaded', function() {
        initMainMap();
    });
</script>
@endpush


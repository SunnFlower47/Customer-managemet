@extends('layouts.app')

@section('title', 'Batch Tambah Koordinat Pelanggan - WiFi Billing Management')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<style>
    .page-shell > div {
        max-width: 100% !important;
    }
    .batch-header-bar {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }
    @media (min-width: 1024px) {
        .batch-header-bar {
            flex-direction: row;
            align-items: center;
            justify-content: space-between;
        }
    }
    .batch-workspace-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1.25rem;
        align-items: stretch;
    }
    @media (min-width: 1200px) {
        .batch-workspace-grid {
            grid-template-columns: 320px minmax(0, 1fr) 350px;
            align-items: start;
        }
    }
    @media (min-width: 1536px) {
        .batch-workspace-grid {
            grid-template-columns: 350px minmax(0, 1fr) 380px;
        }
    }
    #batch-picker-map {
        height: 400px;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
    }
    @media (min-width: 1200px) {
        #batch-picker-map {
            height: 540px;
        }
        .batch-sticky-col {
            position: sticky;
            top: 5.25rem;
        }
    }
    .batch-candidate-scroll {
        height: 460px;
        overflow-y: auto;
    }
    @media (min-width: 1200px) {
        .batch-candidate-scroll {
            height: 472px;
        }
    }
    .leaflet-container {
        z-index: 1;
    }
</style>
@endpush

@section('content')
<div class="space-y-5">
    <!-- Header Rapi Sejajar -->
    <div class="app-card batch-header-bar">
        <div class="flex items-center gap-3.5 min-w-0">
            <div class="w-12 h-12 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-2xl flex items-center justify-center shadow text-white text-xl flex-shrink-0">
                <i class="fas fa-map-pin"></i>
            </div>
            <div class="min-w-0">
                <h1 class="text-lg sm:text-xl font-bold text-slate-900 truncate">Batch Tambah Koordinat Pelanggan</h1>
                <p class="text-xs sm:text-sm text-gray-500 mt-0.5">
                    Pilih pelanggan di card kanan ke antrean, klik titik di peta tengah, lalu simpan sekaligus.
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5 flex-shrink-0">
            <span class="inline-flex items-center px-3 py-2 rounded-xl text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                <i class="fas fa-location-crosshairs mr-1.5"></i>Belum Titik: <strong class="ml-1" id="batch-unmapped-total">{{ $unmappedCount }}</strong>
            </span>
            <button type="button"
                    id="batch-save-top-btn"
                    onclick="saveBatchLocations()"
                    disabled
                    class="inline-flex items-center justify-center px-4 py-2 text-xs sm:text-sm font-semibold bg-gradient-to-r from-emerald-600 to-green-600 text-white rounded-xl hover:shadow-lg transition disabled:opacity-50 disabled:cursor-not-allowed">
                <i class="fas fa-save mr-2"></i>Simpan Semua (<span class="batch-ready-count">0</span>)
            </button>
            <a href="{{ route('mapping.index') }}"
               class="inline-flex items-center justify-center px-4 py-2 text-xs sm:text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 bg-white hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-2"></i>Kembali ke Peta
            </a>
        </div>
    </div>

    <!-- Workspace 3 Card Sejajar: Antrean (Kiri) | Peta (Tengah) | Rekomendasi Pelanggan (Pinggir Kanan) -->
    <div class="batch-workspace-grid">
        <!-- Card 1 (Kiri): Antrean Batch -->
        <div class="app-card space-y-3.5">
            <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-gray-100">
                <div>
                    <p class="text-[11px] uppercase tracking-wide text-emerald-600 font-semibold">Langkah 2</p>
                    <h2 class="text-sm sm:text-base font-bold text-gray-900">
                        Antrean Batch (<span id="batch-queue-count">0</span>)
                    </h2>
                </div>
                <button type="button"
                        id="batch-clear-queue-btn"
                        onclick="clearBatchQueue()"
                        class="hidden text-xs font-semibold text-red-600 hover:text-red-700 px-2.5 py-1 rounded-lg hover:bg-red-50 transition">
                    <i class="fas fa-trash-can mr-1"></i>Kosongkan
                </button>
            </div>

            <div id="batch-queue-empty" class="py-10 px-4 text-center border border-dashed border-gray-200 rounded-xl bg-gray-50 space-y-1.5">
                <i class="fas fa-hand-pointer text-2xl text-gray-300"></i>
                <p class="text-xs font-semibold text-gray-600">Antrean masih kosong</p>
                <p class="text-[11px] text-gray-500">Pilih pelanggan dari card <strong>Rekomendasi Pelanggan</strong> di sebelah kanan.</p>
            </div>

            <div id="batch-queue-list" class="space-y-3"></div>
        </div>

        <!-- Card 2 (Tengah): Peta Penentu Titik -->
        <div class="app-card batch-sticky-col space-y-3">
            <div id="active-target-banner" class="rounded-xl border border-gray-200 bg-gray-50 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Target Klik Peta Saat Ini</p>
                    <p id="active-target-label" class="text-sm font-bold text-gray-800 truncate">Belum ada pelanggan aktif dipilih</p>
                </div>
                <span id="active-target-badge" class="hidden px-2.5 py-1 rounded-full text-[11px] font-semibold bg-blue-100 text-blue-700">
                    Klik peta untuk pasang pin
                </span>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 text-xs text-gray-700">
                <div class="flex flex-wrap items-center gap-4">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" id="batch-auto-advance" checked class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span class="font-medium">Auto-lanjut setelah klik peta</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" id="batch-show-odp" checked class="rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                        <span class="font-medium">Tampilkan titik ODP</span>
                    </label>
                </div>
                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                    <input type="checkbox" id="batch-satellite-toggle" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    <span class="font-medium">Mode Satelit</span>
                </label>
            </div>

            <div id="batch-picker-map"></div>

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pt-1">
                <p class="text-xs text-gray-500">
                    <i class="fas fa-info-circle mr-1 text-blue-500"></i>Klik peta untuk menandai, atau geser pin untuk menyesuaikan titik.
                </p>
                <button type="button"
                        id="batch-save-bottom-btn"
                        onclick="saveBatchLocations()"
                        disabled
                        class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-semibold bg-gradient-to-r from-emerald-600 to-green-600 text-white rounded-xl hover:shadow-lg transition disabled:opacity-50 disabled:cursor-not-allowed flex-shrink-0">
                    <i class="fas fa-save mr-2"></i>Simpan Semua (<span class="batch-ready-count">0</span> Siap)
                </button>
            </div>
        </div>

        <!-- Card 3 (Pinggir Kanan): Card Biasa Rekomendasi Pelanggan -->
        <div class="app-card batch-sticky-col space-y-3">
            <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-gray-100">
                <div>
                    <p class="text-[11px] uppercase tracking-wide text-blue-600 font-semibold">Langkah 1</p>
                    <h2 class="text-sm sm:text-base font-bold text-gray-900">Rekomendasi Pelanggan</h2>
                </div>
                <button type="button"
                        onclick="queueAllVisible()"
                        class="text-xs font-semibold text-blue-600 hover:text-blue-800 px-2 py-1 rounded-lg hover:bg-blue-50 transition flex-shrink-0">
                    <i class="fas fa-layer-group mr-1"></i>Antrekan Semua
                </button>
            </div>

            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1 bg-gray-100 p-1 rounded-xl">
                    <button type="button"
                            id="batch-tab-unmapped"
                            onclick="setBatchSearchMode(true)"
                            class="px-2.5 py-1 text-xs font-semibold rounded-lg bg-white text-blue-700 shadow-sm transition">
                        Belum Titik
                    </button>
                    <button type="button"
                            id="batch-tab-all"
                            onclick="setBatchSearchMode(false)"
                            class="px-2.5 py-1 text-xs font-semibold rounded-lg text-gray-600 hover:text-gray-900 transition">
                        Semua
                    </button>
                </div>
                <span id="batch-list-summary" class="text-[11px] text-gray-500">Memuat...</span>
            </div>

            <div class="relative">
                <i class="fas fa-search text-xs text-gray-400" style="position:absolute; left:0.75rem; top:50%; transform:translateY(-50%); pointer-events:none;"></i>
                <input type="text"
                       id="batch-search-input"
                       autocomplete="off"
                       placeholder="Cari nama, PPPoE, HP, alamat..."
                       style="padding-left:2rem; padding-right:2rem;"
                       class="w-full py-2 text-xs sm:text-sm border border-gray-200 rounded-xl bg-gray-50 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <button type="button"
                        id="batch-clear-search"
                        onclick="document.getElementById('batch-search-input').value=''; this.classList.add('hidden'); loadBatchCustomerList();"
                        style="position:absolute; right:0.625rem; top:50%; transform:translateY(-50%);"
                        class="hidden text-gray-400 hover:text-gray-600 text-xs">
                    <i class="fas fa-times-circle"></i>
                </button>
            </div>

            <div>
                <select id="batch-filter-odp"
                        data-searchable="true"
                        data-size="sm"
                        data-accent="blue"
                        data-search-placeholder="Filter berdasarkan ODP..."
                        class="w-full px-3 py-2 text-xs sm:text-sm border border-gray-200 rounded-xl bg-white">
                    <option value="">Semua ODP</option>
                    <option value="unassigned">Belum Punya ODP</option>
                    @foreach($odps as $odp)
                    <option value="{{ $odp->id }}">{{ $odp->kode_odp }} - {{ $odp->nama }}</option>
                    @endforeach
                </select>
            </div>

            <div id="batch-customer-list" class="batch-candidate-scroll border border-gray-200 rounded-xl divide-y divide-gray-100 bg-white"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
@include('partials.leaflet-layers')
<script>
(function() {
    const odpsData = @json($odps);
    const searchUrl = @json(route('mapping.search-pelanggans'));
    const saveUrl = @json(route('mapping.batch-location.store'));
    const csrfToken = @json(csrf_token());

    let batchMap = null;
    let osmLayer = null;
    let satLayer = null;
    let odpOverlayLayer = null;
    let draftMarkersLayer = null;

    let searchUnmappedOnly = true;
    let searchTimer = null;
    let visibleCandidates = [];
    let queueItems = [];
    let activeQueueId = null;

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function initBatchMap() {
        const defaultLat = -6.49492336972348;
        const defaultLng = 107.53623899978002;

        batchMap = L.map('batch-picker-map', { maxZoom: 21 }).setView([defaultLat, defaultLng], 15);
        osmLayer = window.createAppOsmLayer();
        satLayer = window.createAppSatelliteLayer();
        osmLayer.addTo(batchMap);

        odpOverlayLayer = L.layerGroup().addTo(batchMap);
        draftMarkersLayer = L.layerGroup().addTo(batchMap);

        renderOdpMarkers();

        document.getElementById('batch-satellite-toggle')?.addEventListener('change', function(e) {
            if (e.target.checked) {
                batchMap.removeLayer(osmLayer);
                batchMap.addLayer(satLayer);
            } else {
                batchMap.removeLayer(satLayer);
                batchMap.addLayer(osmLayer);
            }
        });

        document.getElementById('batch-show-odp')?.addEventListener('change', function(e) {
            if (e.target.checked) {
                batchMap.addLayer(odpOverlayLayer);
            } else {
                batchMap.removeLayer(odpOverlayLayer);
            }
        });

        batchMap.on('click', function(e) {
            handleMapClick(e.latlng.lat, e.latlng.lng);
        });
    }

    function renderOdpMarkers() {
        if (!odpOverlayLayer) return;
        odpOverlayLayer.clearLayers();
        const bounds = [];

        odpsData.forEach(function(odp) {
            if (!odp.latitude || !odp.longitude) return;
            const lat = parseFloat(odp.latitude);
            const lng = parseFloat(odp.longitude);
            if (isNaN(lat) || isNaN(lng)) return;

            bounds.push([lat, lng]);
            const marker = L.marker([lat, lng], {
                icon: window.getMapMarkerIcon('odp', { status: odp.status })
            }).addTo(odpOverlayLayer);

            marker.bindTooltip(`${odp.kode_odp} - ${odp.nama}`, { direction: 'top', offset: [0, -18] });
            marker.on('click', function() {
                if (activeQueueId) {
                    const qItem = queueItems.find(x => x.id === activeQueueId);
                    if (qItem && !qItem.odp_id) {
                        qItem.odp_id = String(odp.id);
                        renderQueueList();
                    }
                }
            });
        });

        if (bounds.length > 0) {
            batchMap.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });
        }
    }

    function getDraftPinIcon(item, isActive) {
        const bg = isActive ? '#16a34a' : '#2563eb';
        const ring = isActive ? '0 0 0 4px rgba(22,163,74,0.3)' : '0 2px 6px rgba(0,0,0,0.35)';
        return L.divIcon({
            className: 'ftth-pin-marker',
            html: `<div style="width:26px;height:26px;border-radius:9999px;background:${bg};border:3px solid #fff;box-shadow:${ring};display:flex;align-items:center;justify-content:center;color:#fff;font-size:11px;font-weight:700;"><i class="fas fa-house-signal"></i></div>`,
            iconSize: [26, 26],
            iconAnchor: [13, 13]
        });
    }

    function syncDraftMarkers() {
        if (!draftMarkersLayer) return;
        draftMarkersLayer.clearLayers();

        queueItems.forEach(function(item) {
            const lat = parseFloat(item.latitude);
            const lng = parseFloat(item.longitude);
            if (isNaN(lat) || isNaN(lng)) return;

            const isActive = item.id === activeQueueId;
            const marker = L.marker([lat, lng], {
                draggable: true,
                icon: getDraftPinIcon(item, isActive),
                zIndexOffset: isActive ? 500 : 100
            }).addTo(draftMarkersLayer);

            marker.bindTooltip(`${item.nama} (${item.pppoe || '-'})`, {
                permanent: isActive,
                direction: 'top',
                offset: [0, -14]
            });

            marker.on('click', function() {
                setActiveQueueItem(item.id, false);
            });

            marker.on('dragend', function() {
                const pos = marker.getLatLng();
                item.latitude = pos.lat.toFixed(8);
                item.longitude = pos.lng.toFixed(8);
                updateQueueRowInputs(item);
                updateSaveButtons();
            });
        });
    }

    function handleMapClick(lat, lng) {
        if (!activeQueueId) {
            if (queueItems.length > 0) {
                activeQueueId = queueItems[0].id;
            } else {
                Swal.fire({
                    icon: 'info',
                    title: 'Pilih Pelanggan Dulu',
                    text: 'Klik pelanggan dari card Rekomendasi Pelanggan di sebelah kanan untuk memasukkannya ke antrean.',
                    timer: 2400,
                    showConfirmButton: false
                });
                return;
            }
        }

        const item = queueItems.find(x => x.id === activeQueueId);
        if (!item) return;

        item.latitude = Number(lat).toFixed(8);
        item.longitude = Number(lng).toFixed(8);

        updateQueueRowInputs(item);
        syncDraftMarkers();
        updateSaveButtons();

        const autoAdvance = document.getElementById('batch-auto-advance')?.checked;
        if (autoAdvance) {
            const nextPending = queueItems.find(x => x.id !== item.id && (!x.latitude || !x.longitude));
            if (nextPending) {
                setActiveQueueItem(nextPending.id, true);
                return;
            }
        }

        updateActiveBanner();
    }

    window.setBatchSearchMode = function(unmappedOnly) {
        searchUnmappedOnly = !!unmappedOnly;
        const tabUnmapped = document.getElementById('batch-tab-unmapped');
        const tabAll = document.getElementById('batch-tab-all');
        if (tabUnmapped && tabAll) {
            tabUnmapped.className = searchUnmappedOnly
                ? 'px-2.5 py-1 text-xs font-semibold rounded-lg bg-white text-blue-700 shadow-sm transition'
                : 'px-2.5 py-1 text-xs font-semibold rounded-lg text-gray-600 hover:text-gray-900 transition';
            tabAll.className = !searchUnmappedOnly
                ? 'px-2.5 py-1 text-xs font-semibold rounded-lg bg-white text-blue-700 shadow-sm transition'
                : 'px-2.5 py-1 text-xs font-semibold rounded-lg text-gray-600 hover:text-gray-900 transition';
        }
        loadBatchCustomerList();
    };

    window.loadBatchCustomerList = async function() {
        const listEl = document.getElementById('batch-customer-list');
        const summaryEl = document.getElementById('batch-list-summary');
        const query = (document.getElementById('batch-search-input')?.value || '').trim();
        const odpFilter = document.getElementById('batch-filter-odp')?.value || '';
        const totalBadge = document.getElementById('batch-unmapped-total');

        if (!listEl) return;
        listEl.innerHTML = '<div class="p-4 text-center text-xs text-gray-400"><i class="fas fa-spinner fa-spin mr-1.5"></i>Memuat pelanggan...</div>';

        try {
            const url = `${searchUrl}?search=${encodeURIComponent(query)}&unmapped=${searchUnmappedOnly ? 1 : 0}&odp_id=${encodeURIComponent(odpFilter)}&limit=30`;
            const res = await fetch(url);
            const data = await res.json();

            if (totalBadge && typeof data.unmapped_count === 'number') {
                totalBadge.textContent = data.unmapped_count;
            }

            visibleCandidates = data.success ? data.data : [];
            renderCandidateList();

            if (summaryEl) {
                summaryEl.textContent = `${visibleCandidates.length} tampil`;
            }
        } catch (err) {
            console.error(err);
            listEl.innerHTML = '<div class="p-4 text-center text-xs text-red-500">Gagal memuat daftar pelanggan.</div>';
        }
    };

    function renderCandidateList() {
        const listEl = document.getElementById('batch-customer-list');
        if (!listEl) return;
        listEl.innerHTML = '';

        if (visibleCandidates.length === 0) {
            listEl.innerHTML = '<div class="p-5 text-center text-xs text-gray-500">Tidak ada pelanggan ditemukan.</div>';
            return;
        }

        const statusClassMap = {
            'aktif': 'bg-emerald-100 text-emerald-700',
            'bayar double': 'bg-blue-100 text-blue-700',
            'isolir': 'bg-amber-100 text-amber-700',
            'nonaktif': 'bg-gray-200 text-gray-700',
        };

        visibleCandidates.forEach(function(p) {
            const inQueue = queueItems.some(q => q.id === p.id);
            const hasCoords = Boolean(p.latitude && p.longitude);
            const statusClass = statusClassMap[p.status] || 'bg-gray-100 text-gray-700';

            const row = document.createElement('div');
            row.className = `px-3 py-2.5 flex items-center justify-between gap-2 transition ${inQueue ? 'bg-blue-50' : 'hover:bg-gray-50 cursor-pointer'}`;
            row.innerHTML = `
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5">
                        <span class="text-xs font-semibold text-gray-900 truncate">${escHtml(p.nama)}</span>
                        <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold flex-shrink-0 ${statusClass}">${escHtml(p.status || '-')}</span>
                    </div>
                    <p class="text-[11px] text-gray-500 truncate">${escHtml(p.pppoe || '-')} &bull; ${escHtml(p.no_hp || '-')}${p.odp ? ' &bull; ' + escHtml(p.odp.kode_odp) : ''}</p>
                    ${p.alamat ? `<p class="text-[10px] text-gray-400 truncate">${escHtml(p.alamat)}</p>` : ''}
                </div>
                <div class="flex items-center gap-1.5 flex-shrink-0">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold ${hasCoords ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-600'}">
                        ${hasCoords ? 'Ada titik' : 'Belum'}
                    </span>
                    <button type="button"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition ${inQueue ? 'bg-blue-600 text-white' : 'bg-blue-50 text-blue-700 hover:bg-blue-100'}"
                            style="white-space: nowrap;">
                        ${inQueue ? '<i class="fas fa-check mr-1"></i>Antre' : '<i class="fas fa-plus mr-1"></i>Pilih'}
                    </button>
                </div>
            `;

            row.addEventListener('click', function() {
                addToQueue(p, true);
            });

            listEl.appendChild(row);
        });
    }

    function addToQueue(pelanggan, makeActive) {
        let item = queueItems.find(q => q.id === pelanggan.id);
        if (!item) {
            item = {
                id: pelanggan.id,
                nama: pelanggan.nama,
                pppoe: pelanggan.pppoe || '-',
                no_hp: pelanggan.no_hp || '-',
                alamat: pelanggan.alamat || '',
                status: pelanggan.status || '-',
                latitude: pelanggan.latitude ? String(pelanggan.latitude) : '',
                longitude: pelanggan.longitude ? String(pelanggan.longitude) : '',
                odp_id: pelanggan.odp_id ? String(pelanggan.odp_id) : '',
                odp: pelanggan.odp || null
            };
            queueItems.push(item);
            renderQueueList();
            renderCandidateList();
        }
        if (makeActive) {
            setActiveQueueItem(item.id, true);
        }
        syncDraftMarkers();
        updateSaveButtons();
    }

    window.queueAllVisible = function() {
        if (!visibleCandidates.length) return;
        visibleCandidates.forEach(function(p, idx) {
            addToQueue(p, idx === 0 && !activeQueueId);
        });
        if (!activeQueueId && queueItems.length > 0) {
            setActiveQueueItem(queueItems[0].id, true);
        }
    };

    function setActiveQueueItem(id, panMap) {
        activeQueueId = id;
        renderQueueHighlight();
        updateActiveBanner();
        syncDraftMarkers();

        if (panMap && batchMap) {
            const item = queueItems.find(x => x.id === id);
            if (item) {
                const lat = parseFloat(item.latitude);
                const lng = parseFloat(item.longitude);
                if (!isNaN(lat) && !isNaN(lng)) {
                    batchMap.setView([lat, lng], Math.max(batchMap.getZoom(), 17));
                } else if (item.odp && item.odp.latitude && item.odp.longitude) {
                    batchMap.setView([parseFloat(item.odp.latitude), parseFloat(item.odp.longitude)], 17);
                }
            }
        }
    }

    function updateActiveBanner() {
        const banner = document.getElementById('active-target-banner');
        const label = document.getElementById('active-target-label');
        const badge = document.getElementById('active-target-badge');
        const item = queueItems.find(x => x.id === activeQueueId);

        if (!banner || !label || !badge) return;

        if (item) {
            banner.className = 'rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2';
            label.textContent = `${item.nama} (${item.pppoe})`;
            badge.classList.remove('hidden');
            badge.textContent = (item.latitude && item.longitude)
                ? 'Titik terisi (klik/geser pin untuk ubah)'
                : 'Klik lokasi rumah di peta';
            badge.className = (item.latitude && item.longitude)
                ? 'px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700'
                : 'px-2.5 py-1 rounded-full text-[11px] font-semibold bg-blue-100 text-blue-700';
        } else {
            banner.className = 'rounded-xl border border-gray-200 bg-gray-50 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2';
            label.textContent = 'Belum ada pelanggan aktif dipilih';
            badge.classList.add('hidden');
        }
    }

    function renderQueueHighlight() {
        document.querySelectorAll('[data-queue-card]').forEach(function(card) {
            const isAct = Number(card.dataset.queueCard) === activeQueueId;
            card.classList.toggle('border-blue-500', isAct);
            card.classList.toggle('bg-blue-50', isAct);
            card.classList.toggle('ring-2', isAct);
            card.classList.toggle('ring-blue-200', isAct);
            card.classList.toggle('border-gray-200', !isAct);
            card.classList.toggle('bg-white', !isAct);
        });
    }

    function updateQueueRowInputs(item) {
        const card = document.querySelector(`[data-queue-card="${item.id}"]`);
        if (!card) return;
        const latInput = card.querySelector('[data-queue-lat]');
        const lngInput = card.querySelector('[data-queue-lng]');
        const statusBadge = card.querySelector('[data-queue-status]');
        const ready = Boolean(item.latitude && item.longitude);

        if (latInput) latInput.value = item.latitude;
        if (lngInput) lngInput.value = item.longitude;
        if (statusBadge) {
            statusBadge.className = ready
                ? 'px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-700'
                : 'px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-700';
            statusBadge.textContent = ready ? 'Siap Simpan' : 'Klik Peta';
        }
    }

    function buildOdpOptionsHtml(selectedId) {
        let html = '<option value="">Pilih ODP (Opsional)</option>';
        odpsData.forEach(function(odp) {
            const sel = String(odp.id) === String(selectedId || '') ? 'selected' : '';
            html += `<option value="${odp.id}" ${sel}>${escHtml(odp.kode_odp)} - ${escHtml(odp.nama)}</option>`;
        });
        return html;
    }

    function renderQueueList() {
        const listEl = document.getElementById('batch-queue-list');
        const emptyEl = document.getElementById('batch-queue-empty');
        const countEl = document.getElementById('batch-queue-count');
        const clearBtn = document.getElementById('batch-clear-queue-btn');

        if (!listEl) return;
        listEl.innerHTML = '';

        if (countEl) countEl.textContent = queueItems.length;
        if (emptyEl) emptyEl.classList.toggle('hidden', queueItems.length > 0);
        if (clearBtn) clearBtn.classList.toggle('hidden', queueItems.length === 0);

        queueItems.forEach(function(item, index) {
            const isActive = item.id === activeQueueId;
            const ready = Boolean(item.latitude && item.longitude);

            const card = document.createElement('div');
            card.dataset.queueCard = item.id;
            card.className = `rounded-xl border p-3 space-y-2.5 transition ${isActive ? 'border-blue-500 bg-blue-50 ring-2 ring-blue-200' : 'border-gray-200 bg-white'}`;

            card.innerHTML = `
                <div class="flex items-start justify-between gap-2 cursor-pointer" data-queue-focus>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5">
                            <span class="w-5 h-5 rounded-full bg-gray-100 text-gray-700 text-[10px] font-bold inline-flex items-center justify-center flex-shrink-0">${index + 1}</span>
                            <p class="text-xs sm:text-sm font-semibold text-gray-900 truncate">${escHtml(item.nama)}</p>
                        </div>
                        <p class="text-[11px] text-gray-500 truncate mt-0.5 pl-6">${escHtml(item.pppoe)}</p>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <span data-queue-status class="px-2 py-0.5 rounded-full text-[10px] font-semibold ${ready ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'}">
                            ${ready ? 'Siap Simpan' : 'Klik Peta'}
                        </span>
                        <button type="button" data-queue-remove class="text-gray-400 hover:text-red-600 p-1" title="Hapus dari antrean">
                            <i class="fas fa-times text-xs"></i>
                        </button>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="number" step="any" data-queue-lat value="${escHtml(item.latitude)}" placeholder="Latitude"
                           class="w-full px-2.5 py-1.5 text-xs border border-gray-200 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <input type="number" step="any" data-queue-lng value="${escHtml(item.longitude)}" placeholder="Longitude"
                           class="w-full px-2.5 py-1.5 text-xs border border-gray-200 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <select data-queue-odp
                            data-searchable="true"
                            data-size="sm"
                            data-accent="purple"
                            data-search-placeholder="Cari kode/nama ODP..."
                            class="w-full px-2.5 py-1.5 text-xs border border-gray-200 rounded-lg">
                        ${buildOdpOptionsHtml(item.odp_id)}
                    </select>
                </div>
            `;

            card.querySelector('[data-queue-focus]')?.addEventListener('click', function(e) {
                if (e.target.closest('[data-queue-remove]')) return;
                setActiveQueueItem(item.id, true);
            });

            card.querySelector('[data-queue-remove]')?.addEventListener('click', function(e) {
                e.stopPropagation();
                removeFromQueue(item.id);
            });

            const latIn = card.querySelector('[data-queue-lat]');
            const lngIn = card.querySelector('[data-queue-lng]');
            const onCoordInput = function() {
                item.latitude = latIn.value.trim();
                item.longitude = lngIn.value.trim();
                updateQueueRowInputs(item);
                syncDraftMarkers();
                updateSaveButtons();
                updateActiveBanner();
            };
            latIn?.addEventListener('input', onCoordInput);
            lngIn?.addEventListener('input', onCoordInput);

            const odpSel = card.querySelector('[data-queue-odp]');
            odpSel?.addEventListener('change', function() {
                item.odp_id = odpSel.value;
            });

            listEl.appendChild(card);
            window.initSearchableSelects?.(card);
        });

        updateActiveBanner();
        updateSaveButtons();
    }

    function removeFromQueue(id) {
        queueItems = queueItems.filter(x => x.id !== id);
        if (activeQueueId === id) {
            activeQueueId = queueItems.length > 0 ? queueItems[0].id : null;
        }
        renderQueueList();
        renderCandidateList();
        syncDraftMarkers();
        updateSaveButtons();
        updateActiveBanner();
    }

    window.clearBatchQueue = function() {
        queueItems = [];
        activeQueueId = null;
        renderQueueList();
        renderCandidateList();
        syncDraftMarkers();
        updateSaveButtons();
        updateActiveBanner();
    };

    function updateSaveButtons() {
        const readyCount = queueItems.filter(x => {
            const lat = parseFloat(x.latitude);
            const lng = parseFloat(x.longitude);
            return !isNaN(lat) && !isNaN(lng);
        }).length;

        document.querySelectorAll('.batch-ready-count').forEach(el => {
            el.textContent = readyCount;
        });

        ['batch-save-top-btn', 'batch-save-bottom-btn'].forEach(btnId => {
            const btn = document.getElementById(btnId);
            if (btn) btn.disabled = readyCount === 0;
        });
    }

    window.saveBatchLocations = async function() {
        const readyItems = queueItems.filter(x => {
            const lat = parseFloat(x.latitude);
            const lng = parseFloat(x.longitude);
            return !isNaN(lat) && !isNaN(lng);
        }).map(x => ({
            id: x.id,
            latitude: parseFloat(x.latitude),
            longitude: parseFloat(x.longitude),
            odp_id: x.odp_id ? parseInt(x.odp_id, 10) : null
        }));

        if (!readyItems.length) return;

        ['batch-save-top-btn', 'batch-save-bottom-btn'].forEach(btnId => {
            const btn = document.getElementById(btnId);
            if (btn) btn.disabled = true;
        });

        try {
            const response = await fetch(saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ items: readyItems })
            });

            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Gagal menyimpan data batch.');
            }

            const savedIdSet = new Set(data.saved_ids || readyItems.map(i => i.id));
            queueItems = queueItems.filter(x => !savedIdSet.has(x.id));
            activeQueueId = queueItems.length > 0 ? queueItems[0].id : null;

            renderQueueList();
            syncDraftMarkers();
            await loadBatchCustomerList();

            Swal.fire({
                icon: 'success',
                title: 'Berhasil Disimpan!',
                text: data.message || `${readyItems.length} koordinat pelanggan berhasil disimpan.`,
                confirmButtonColor: '#16a34a'
            });
        } catch (err) {
            console.error(err);
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: err.message || 'Terjadi kesalahan saat menyimpan koordinat.',
                confirmButtonColor: '#ef4444'
            });
            updateSaveButtons();
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        initBatchMap();
        loadBatchCustomerList();

        const searchIn = document.getElementById('batch-search-input');
        const clearSearchBtn = document.getElementById('batch-clear-search');
        searchIn?.addEventListener('input', function() {
            clearTimeout(searchTimer);
            if (clearSearchBtn) {
                clearSearchBtn.classList.toggle('hidden', searchIn.value.trim().length === 0);
            }
            searchTimer = setTimeout(loadBatchCustomerList, 250);
        });

        document.getElementById('batch-filter-odp')?.addEventListener('change', loadBatchCustomerList);
    });
})();
</script>
@endpush

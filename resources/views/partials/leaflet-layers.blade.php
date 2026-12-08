@php
    $mapIconPath = public_path('assets/mapicon.js');
    $hasMapIconFile = is_file($mapIconPath);
@endphp
<style>
    .ftth-pin-marker {
        background: transparent !important;
        border: none !important;
    }
</style>
@if($hasMapIconFile)
<script src="{{ asset('assets/mapicon.js') }}?v={{ filemtime($mapIconPath) }}"></script>
@endif
<script>
if (typeof window.getMapMarkerIcon !== 'function') {
    @if($hasMapIconFile)
    {!! str_ireplace('</script', '<\/script', file_get_contents($mapIconPath)) !!}
    @else
    window.getMapIconStyle = function() { return 'classic'; };
    window.setMapIconStyle = function() { return 'classic'; };
    window.getMapLegendSwatches = function() {
        return {
            odc: '<span class="inline-block w-3.5 h-3.5 rounded-full bg-red-600 border border-white shadow"></span>',
            odp: '<span class="inline-block w-3.5 h-3.5 rounded-full bg-blue-600 border border-white shadow"></span>',
            pelanggan: '<span class="inline-block w-3.5 h-3.5 rounded-full bg-emerald-600 border border-white shadow"></span>',
            isolir: '<span class="inline-block w-3.5 h-3.5 rounded-full bg-amber-500 border border-white shadow"></span>',
            offline: '<span class="inline-block w-3.5 h-3.5 rounded-full bg-slate-500 border border-white shadow"></span>'
        };
    };
    window.getMapMarkerIcon = function(type, options) {
        var opts = options || {};
        var isOffline = opts.isOnline === false || opts.isOnline === 0 || opts.isOnline === '0';
        var color = type === 'odc' ? '#dc2626' : (type === 'odp' ? '#2563eb' : (opts.isIsolated ? '#f59e0b' : (isOffline ? '#64748b' : '#10b981')));
        var size = type === 'odc' ? 28 : (type === 'odp' ? 24 : 20);
        return L.divIcon({
            className: 'ftth-pin-marker',
            html: '<div style="width:' + size + 'px;height:' + size + 'px;background:' + color + ';border:2px solid #fff;border-radius:9999px;box-shadow:0 2px 6px rgba(0,0,0,0.35);"></div>',
            iconSize: [size, size],
            iconAnchor: [size / 2, size / 2],
            popupAnchor: [0, -(size / 2)]
        });
    };
    @endif
}
</script>
<script>
if (typeof window.createAppOsmLayer !== 'function') {
    window.createAppOsmLayer = function() {
        const layer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors',
            maxNativeZoom: 19,
            maxZoom: 21
        });

        let tileErrorCount = 0;
        let fallbackApplied = false;
        layer.on('tileerror', function() {
            tileErrorCount++;
            if (!fallbackApplied && tileErrorCount >= 3) {
                fallbackApplied = true;
                layer.options.subdomains = ['0', '1', '2', '3'];
                layer.options.maxNativeZoom = 20;
                layer.setUrl('https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}');
            }
        });

        return layer;
    };

    window.createAppSatelliteLayer = function() {
        const layer = L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
            attribution: '© Google',
            subdomains: ['0', '1', '2', '3'],
            maxNativeZoom: 20,
            maxZoom: 21
        });

        let tileErrorCount = 0;
        let fallbackApplied = false;
        layer.on('tileerror', function() {
            tileErrorCount++;
            if (!fallbackApplied && tileErrorCount >= 3) {
                fallbackApplied = true;
                layer.options.maxNativeZoom = 17;
                layer.setUrl('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}');
            }
        });

        return layer;
    };
}
</script>

(function (global) {
    'use strict';

    var STORAGE_KEY = 'mapping_icon_style';

    function normalizePelangganStatus(status) {
        var s = String(status || 'online').toLowerCase().trim();
        if (s === 'aktif' || s === 'bayar double' || s === 'online') return 'online';
        if (s === 'isolir') return 'isolir';
        if (s === 'nonaktif' || s === 'offline') return 'offline';
        return 'online';
    }

    function normalizeOdpStatus(status) {
        var s = String(status || 'aktif').toLowerCase().trim();
        if (s === 'penuh') return 'penuh';
        if (s === 'nonaktif') return 'nonaktif';
        return 'aktif';
    }

    function buildFtthPinIcon(type, status) {
        // 1. ODC (Pin Oranye + Rak Server + Teks ODC)
        if (type === 'odc') {
            var odcFill = status === 'rusak' ? '#DC2626' : '#EA580C';
            return L.divIcon({
                className: 'ftth-pin-marker',
                html:
                    '<svg width="36" height="44" viewBox="0 0 36 44" fill="none" xmlns="http://www.w3.org/2000/svg" style="filter: drop-shadow(0 3px 4px rgba(0,0,0,0.3));">' +
                        '<path d="M18 0C8.06 0 0 8.06 0 18C0 29.5 18 44 18 44C18 44 36 29.5 36 18C36 8.06 27.94 0 18 0Z" fill="' + odcFill + '"/>' +
                        '<rect x="11" y="7" width="14" height="16" rx="1.5" stroke="white" stroke-width="1.8"/>' +
                        '<line x1="11" y1="12.3" x2="25" y2="12.3" stroke="white" stroke-width="1.5"/>' +
                        '<line x1="11" y1="17.6" x2="25" y2="17.6" stroke="white" stroke-width="1.5"/>' +
                        '<circle cx="14" cy="9.6" r="0.9" fill="white"/>' +
                        '<circle cx="14" cy="15" r="0.9" fill="white"/>' +
                        '<circle cx="14" cy="20.3" r="0.9" fill="white"/>' +
                        '<text x="18" y="30.5" fill="white" font-size="6.5" font-weight="bold" font-family="sans-serif" text-anchor="middle">ODC</text>' +
                    '</svg>',
                iconSize: [36, 44],
                iconAnchor: [18, 44],
                popupAnchor: [0, -40]
            });
        }

        // 2. ODP (Pin Biru + Percabangan + Teks ODP)
        if (type === 'odp') {
            var odpState = normalizeOdpStatus(status);
            var odpBadge = odpState === 'penuh'
                ? '<circle cx="29" cy="7" r="4.5" fill="#EF4444" stroke="white" stroke-width="1.4"/>'
                : (odpState === 'nonaktif' ? '<circle cx="29" cy="7" r="4.5" fill="#64748B" stroke="white" stroke-width="1.4"/>' : '');

            return L.divIcon({
                className: 'ftth-pin-marker',
                html:
                    '<svg width="30" height="38" viewBox="0 0 36 44" fill="none" xmlns="http://www.w3.org/2000/svg" style="filter: drop-shadow(0 2px 3px rgba(0,0,0,0.3));">' +
                        '<path d="M18 0C8.06 0 0 8.06 0 18C0 29.5 18 44 18 44C18 44 36 29.5 36 18C36 8.06 27.94 0 18 0Z" fill="#0284C7"/>' +
                        '<circle cx="11" cy="15" r="2.2" fill="white"/>' +
                        '<circle cx="24" cy="9.5" r="2.2" fill="white"/>' +
                        '<circle cx="24" cy="15" r="2.2" fill="white"/>' +
                        '<circle cx="24" cy="20.5" r="2.2" fill="white"/>' +
                        '<path d="M13 15H22M15.5 15L19 9.5H22M15.5 15L19 20.5H22" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>' +
                        '<text x="18" y="30.5" fill="white" font-size="6.5" font-weight="bold" font-family="sans-serif" text-anchor="middle">ODP</text>' +
                        odpBadge +
                    '</svg>',
                iconSize: [30, 38],
                iconAnchor: [15, 38],
                popupAnchor: [0, -34]
            });
        }

        // 3. Rumah Pelanggan (Pin Hijau/Merah/Abu + Ikon Rumah)
        var pStatus = normalizePelangganStatus(status);
        var colors = {
            online: '#16A34A',
            offline: '#DC2626',
            isolir: '#64748B'
        };
        var pinColor = colors[pStatus] || colors.online;

        return L.divIcon({
            className: 'ftth-pin-marker',
            html:
                '<svg width="24" height="30" viewBox="0 0 36 44" fill="none" xmlns="http://www.w3.org/2000/svg" style="filter: drop-shadow(0 2px 2px rgba(0,0,0,0.28));">' +
                    '<path d="M18 0C8.06 0 0 8.06 0 18C0 29.5 18 44 18 44C18 44 36 29.5 36 18C36 8.06 27.94 0 18 0Z" fill="' + pinColor + '"/>' +
                    '<path d="M18 9L9 16.5H11.5V24.5H16V19.5H20V24.5H24.5V16.5H27L18 9Z" fill="white"/>' +
                '</svg>',
            iconSize: [24, 30],
            iconAnchor: [12, 30],
            popupAnchor: [0, -28]
        });
    }

    function buildNodeTechIcon(type, status) {
        if (type === 'odc') {
            var bg = status === 'rusak' ? '#DC2626' : '#4F46E5';
            return L.divIcon({
                className: 'ftth-pin-marker',
                html:
                    '<svg width="36" height="40" viewBox="0 0 36 40" fill="none" xmlns="http://www.w3.org/2000/svg" style="filter: drop-shadow(0 3px 4px rgba(0,0,0,0.32));">' +
                        '<polygon points="18,1 34,9 34,25 18,33 2,25 2,9" fill="' + bg + '" stroke="white" stroke-width="2"/>' +
                        '<polygon points="14,32 22,32 18,39" fill="' + bg + '"/>' +
                        '<rect x="11" y="10" width="14" height="12" rx="1.5" stroke="white" stroke-width="1.6"/>' +
                        '<line x1="11" y1="14" x2="25" y2="14" stroke="white" stroke-width="1.2"/>' +
                        '<line x1="11" y1="18" x2="25" y2="18" stroke="white" stroke-width="1.2"/>' +
                        '<text x="18" y="29" fill="white" font-size="6" font-weight="bold" font-family="sans-serif" text-anchor="middle">ODC</text>' +
                    '</svg>',
                iconSize: [36, 40],
                iconAnchor: [18, 39],
                popupAnchor: [0, -35]
            });
        }

        if (type === 'odp') {
            var odpState = normalizeOdpStatus(status);
            var odpColor = odpState === 'penuh' ? '#DC2626' : (odpState === 'nonaktif' ? '#64748B' : '#7C3AED');
            return L.divIcon({
                className: 'ftth-pin-marker',
                html:
                    '<svg width="30" height="36" viewBox="0 0 30 36" fill="none" xmlns="http://www.w3.org/2000/svg" style="filter: drop-shadow(0 2px 3px rgba(0,0,0,0.3));">' +
                        '<rect x="2" y="2" width="26" height="26" rx="7" fill="' + odpColor + '" stroke="white" stroke-width="2"/>' +
                        '<polygon points="11,27 19,27 15,35" fill="' + odpColor + '"/>' +
                        '<circle cx="9.5" cy="13" r="1.8" fill="white"/>' +
                        '<circle cx="20.5" cy="9.5" r="1.8" fill="white"/>' +
                        '<circle cx="20.5" cy="16.5" r="1.8" fill="white"/>' +
                        '<path d="M11.3 13H15L18.7 9.5M15 13L18.7 16.5" stroke="white" stroke-width="1.6" stroke-linecap="round"/>' +
                        '<text x="15" y="24" fill="white" font-size="5.5" font-weight="bold" font-family="sans-serif" text-anchor="middle">ODP</text>' +
                    '</svg>',
                iconSize: [30, 36],
                iconAnchor: [15, 35],
                popupAnchor: [0, -31]
            });
        }

        var pStatus = normalizePelangganStatus(status);
        var pColor = pStatus === 'online' ? '#10B981' : (pStatus === 'isolir' ? '#F59E0B' : '#EF4444');
        return L.divIcon({
            className: 'ftth-pin-marker',
            html:
                '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="filter: drop-shadow(0 2px 3px rgba(0,0,0,0.28));">' +
                    '<circle cx="12" cy="12" r="10" fill="' + pColor + '" stroke="white" stroke-width="2"/>' +
                    '<path d="M7.5 10.5C10 8.3 14 8.3 16.5 10.5" stroke="white" stroke-width="1.6" stroke-linecap="round"/>' +
                    '<path d="M9.6 13C11 11.8 13 11.8 14.4 13" stroke="white" stroke-width="1.6" stroke-linecap="round"/>' +
                    '<circle cx="12" cy="15.8" r="1.3" fill="white"/>' +
                '</svg>',
            iconSize: [24, 24],
            iconAnchor: [12, 12],
            popupAnchor: [0, -12]
        });
    }

    function buildClassicIcon(type, status) {
        if (type === 'odc') {
            return L.divIcon({
                className: 'odc-marker',
                html: '<div style="background: #4f46e5; width: 34px; height: 34px; border-radius: 50%; border: 3px solid white; box-shadow: 0 2px 8px rgba(0,0,0,0.3); display: flex; align-items: center; justify-content: center;"><i class="fas fa-project-diagram" style="color: white; font-size: 14px;"></i></div>',
                iconSize: [34, 34],
                iconAnchor: [17, 17]
            });
        }

        if (type === 'odp') {
            return L.divIcon({
                className: 'odp-marker',
                html: '<div style="background: #9333ea; width: 30px; height: 30px; border-radius: 50%; border: 3px solid white; box-shadow: 0 2px 8px rgba(0,0,0,0.3); display: flex; align-items: center; justify-content: center;"><i class="fas fa-map-marker-alt" style="color: white; font-size: 14px;"></i></div>',
                iconSize: [30, 30],
                iconAnchor: [15, 15]
            });
        }

        var pStatus = normalizePelangganStatus(status);
        var pColor = pStatus === 'online' ? '#10b981' : (pStatus === 'isolir' ? '#64748b' : '#dc2626');
        return L.divIcon({
            className: 'pelanggan-marker',
            html: '<div style="background: ' + pColor + '; width: 20px; height: 20px; border-radius: 50%; border: 2px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);"></div>',
            iconSize: [20, 20],
            iconAnchor: [10, 10]
        });
    }

    function getMapIconStyle() {
        try {
            return localStorage.getItem(STORAGE_KEY) || 'ftth';
        } catch (e) {
            return 'ftth';
        }
    }

    function setMapIconStyle(style) {
        try {
            localStorage.setItem(STORAGE_KEY, style);
        } catch (e) {}
    }

    function getFtthMarkerIcon(type, status) {
        return buildFtthPinIcon(type, status || 'online');
    }

    function getMapMarkerIcon(type, status, style) {
        var activeStyle = style || getMapIconStyle();
        if (activeStyle === 'node') {
            return buildNodeTechIcon(type, status);
        }
        if (activeStyle === 'classic') {
            return buildClassicIcon(type, status);
        }
        return buildFtthPinIcon(type, status);
    }

    function getMapLegendSwatches(style) {
        var activeStyle = style || getMapIconStyle();
        if (activeStyle === 'node') {
            return {
                odc: '<svg width="20" height="22" viewBox="0 0 36 40"><polygon points="18,1 34,9 34,25 18,33 2,25 2,9" fill="#4F46E5" stroke="white" stroke-width="2"/><polygon points="14,32 22,32 18,39" fill="#4F46E5"/></svg>',
                odp: '<svg width="18" height="22" viewBox="0 0 30 36"><rect x="2" y="2" width="26" height="26" rx="7" fill="#7C3AED" stroke="white" stroke-width="2"/><polygon points="11,27 19,27 15,35" fill="#7C3AED"/></svg>',
                pelanggan: '<svg width="18" height="18" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="#10B981" stroke="white" stroke-width="2"/><circle cx="12" cy="14" r="1.5" fill="white"/></svg>',
                pelangganIsolir: '<svg width="16" height="16" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="#F59E0B" stroke="white" stroke-width="2"/></svg>',
                pelangganOffline: '<svg width="16" height="16" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="#EF4444" stroke="white" stroke-width="2"/></svg>'
            };
        }
        if (activeStyle === 'classic') {
            return {
                odc: '<div style="width:18px;height:18px;border-radius:50%;background:#4f46e5;border:2px solid #fff;box-shadow:0 1px 3px rgba(0,0,0,0.3);"></div>',
                odp: '<div style="width:18px;height:18px;border-radius:50%;background:#9333ea;border:2px solid #fff;box-shadow:0 1px 3px rgba(0,0,0,0.3);"></div>',
                pelanggan: '<div style="width:16px;height:16px;border-radius:50%;background:#10b981;border:2px solid #fff;box-shadow:0 1px 3px rgba(0,0,0,0.3);"></div>',
                pelangganIsolir: '<div style="width:14px;height:14px;border-radius:50%;background:#64748b;border:2px solid #fff;"></div>',
                pelangganOffline: '<div style="width:14px;height:14px;border-radius:50%;background:#dc2626;border:2px solid #fff;"></div>'
            };
        }
        return {
            odc: '<svg width="18" height="22" viewBox="0 0 36 44"><path d="M18 0C8.06 0 0 8.06 0 18C0 29.5 18 44 18 44C18 44 36 29.5 36 18C36 8.06 27.94 0 18 0Z" fill="#EA580C"/><text x="18" y="25" fill="white" font-size="9" font-weight="bold" text-anchor="middle">ODC</text></svg>',
            odp: '<svg width="18" height="22" viewBox="0 0 36 44"><path d="M18 0C8.06 0 0 8.06 0 18C0 29.5 18 44 18 44C18 44 36 29.5 36 18C36 8.06 27.94 0 18 0Z" fill="#0284C7"/><text x="18" y="25" fill="white" font-size="9" font-weight="bold" text-anchor="middle">ODP</text></svg>',
            pelanggan: '<svg width="16" height="20" viewBox="0 0 36 44"><path d="M18 0C8.06 0 0 8.06 0 18C0 29.5 18 44 18 44C18 44 36 29.5 36 18C36 8.06 27.94 0 18 0Z" fill="#16A34A"/><path d="M18 10L10 17H12V24H24V17H26L18 10Z" fill="white"/></svg>',
            pelangganIsolir: '<svg width="14" height="18" viewBox="0 0 36 44"><path d="M18 0C8.06 0 0 8.06 0 18C0 29.5 18 44 18 44C18 44 36 29.5 36 18C36 8.06 27.94 0 18 0Z" fill="#64748B"/></svg>',
            pelangganOffline: '<svg width="14" height="18" viewBox="0 0 36 44"><path d="M18 0C8.06 0 0 8.06 0 18C0 29.5 18 44 18 44C18 44 36 29.5 36 18C36 8.06 27.94 0 18 0Z" fill="#DC2626"/></svg>'
        };
    }

    global.getFtthMarkerIcon = getFtthMarkerIcon;
    global.getMapMarkerIcon = getMapMarkerIcon;
    global.getMapIconStyle = getMapIconStyle;
    global.setMapIconStyle = setMapIconStyle;
    global.getMapLegendSwatches = getMapLegendSwatches;
})(window);

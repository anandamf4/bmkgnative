document.addEventListener("DOMContentLoaded", function () {
    var mapEl = document.getElementById("hotspot-map");
    if (!mapEl || typeof L === "undefined") {
        return;
    }

    var config = window.HOTSPOT_MAP || { points: [], center: [-1.61, 103.61], zoom: 8 };
    var points = Array.isArray(config.points) ? config.points : [];
    var center = Array.isArray(config.center) ? config.center : [-1.61, 103.61];
    var zoom = typeof config.zoom === "number" ? config.zoom : 8;

    var map = L.map(mapEl, {
        scrollWheelZoom: true
    }).setView(center, zoom);

    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 18,
        attribution: "&copy; OpenStreetMap"
    }).addTo(map);

    var bounds = [];

    points.forEach(function (point) {
        var lat = parseFloat(point.lintang);
        var lng = parseFloat(point.bujur);
        if (!isFinite(lat) || !isFinite(lng)) {
            return;
        }

        var color = point.color || "#eab308";
        var tingkat = point.tingkat || "SEDANG";
        var marker = L.circleMarker([lat, lng], {
            radius: 9,
            color: "#ffffff",
            weight: 2,
            fillColor: color,
            fillOpacity: 0.92
        }).addTo(map);

        var popupHtml =
            '<div class="hsp-popup">' +
            '<div class="hsp-popup-title">' + escapeHtml(point.kecamatan || "Hotspot") + '</div>' +
            '<div class="hsp-popup-row"><span>Bujur</span><strong>' + escapeHtml(String(point.bujur)) + '</strong></div>' +
            '<div class="hsp-popup-row"><span>Lintang</span><strong>' + escapeHtml(String(point.lintang)) + '</strong></div>' +
            (point.tanggal ? '<div class="hsp-popup-row"><span>Tanggal Data</span><strong>' + escapeHtml(point.tanggal) + '</strong></div>' : '') +
            (point.waktu ? '<div class="hsp-popup-row"><span>Waktu</span><strong>' + escapeHtml(point.waktu) + '</strong></div>' : '') +
            '<div class="hsp-popup-row"><span>Tingkat Kepercayaan</span><strong class="hsp-popup-badge" style="background:' + escapeHtml(color) + '">' + escapeHtml(tingkat) + '</strong></div>' +
            '<div class="hsp-popup-row"><span>Kabupaten / Kota</span><strong>' + escapeHtml(point.kabupaten || "-") + '</strong></div>' +
            '<div class="hsp-popup-row"><span>Kecamatan</span><strong>' + escapeHtml(point.kecamatan || "-") + '</strong></div>' +
            '<div class="hsp-popup-row"><span>Keterangan</span><strong>' + escapeHtml(point.keterangan || "-") + '</strong></div>' +
            '</div>';

        marker.bindPopup(popupHtml, { maxWidth: 280, className: "hsp-leaflet-popup" });
        bounds.push([lat, lng]);
    });

    if (bounds.length === 1) {
        map.setView(bounds[0], 11);
    } else if (bounds.length > 1) {
        map.fitBounds(bounds, { padding: [36, 36], maxZoom: 12 });
    }

    setTimeout(function () {
        map.invalidateSize();
    }, 120);

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }
});

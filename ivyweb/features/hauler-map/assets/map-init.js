document.addEventListener('DOMContentLoaded', function () {

    var mapDiv = document.getElementById('map');
    if (!mapDiv || typeof CustomerMapConfig === 'undefined') return;

    var config       = CustomerMapConfig;
    var statusColors = config.statusColors || {};
    var COLOR_LIVE   = statusColors['live']   || '#22c55e';
    var COLOR_ACTIVE = statusColors['active'] || '#3b82f6';

    // ── Zoom thresholds ───────────────────────────────────────
    var ZOOM_STATE = 6;
    var ZOOM_CITY  = 10;

    // ── Map init ─────────────────────────────────────────────
    var map = L.map('map', { minZoom: 4, scrollWheelZoom: false }).setView([39.5, -98.35], 5);
    map.on('click', function () { map.scrollWheelZoom.enable(); });
    mapDiv.addEventListener('mouseleave', function () { map.scrollWheelZoom.disable(); });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        subdomains: 'abc',
        maxZoom: 19
    }).addTo(map);

    var allCustomers = [];
    var activeLayer  = L.layerGroup().addTo(map);

    // ── Fetch ─────────────────────────────────────────────────
    fetch(config.apiUrl, { headers: { 'X-WP-Nonce': config.nonce } })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (!Array.isArray(data) || data.length === 0) {
            mapDiv.innerHTML = '<p style="padding:1rem;text-align:center">No customer data found.</p>';
            return;
        }

        data.forEach(function (c) {
            var lat = parseFloat(c.lat);
            var lng = parseFloat(c.lng);
            if (!isNaN(lat) && !isNaN(lng)) {
                allCustomers.push({
                    lat    : lat,
                    lng    : lng,
                    name   : c.name   || '',
                    city   : c.city   || '',
                    state  : (c.state  || '').trim().toUpperCase(),
                    status : c.status || 'active',
                });
            }
        });

        if (allCustomers.length === 0) {
            mapDiv.innerHTML = '<p style="padding:1rem;text-align:center">No customer data found.</p>';
            return;
        }

        map.fitBounds(
            allCustomers.map(function (c) { return [c.lat, c.lng]; }),
            { padding: [30, 30] }
        );

        render();
    })
    .catch(function (err) { console.error('Ivy Hauler Map error:', err); });

    map.on('zoomend', render);

    // ── Render ────────────────────────────────────────────────
    function render() {
        activeLayer.clearLayers();
        var zoom = map.getZoom();

        if (zoom < ZOOM_STATE) {
            renderStateClusters();
        } else if (zoom < ZOOM_CITY) {
            renderCityClusters();
        } else {
            renderIndividualPins();
        }

        updateLegend(zoom);
    }

    // ── State clusters ────────────────────────────────────────
    function renderStateClusters() {
        var groups = groupBy(allCustomers, 'state');

        Object.keys(groups).forEach(function (state) {
            var members = groups[state];
            var center  = centroid(members);
            var liveCount = members.filter(function (c) { return c.status === 'live'; }).length;
            var color   = liveCount === members.length ? COLOR_LIVE
                        : liveCount === 0              ? COLOR_ACTIVE
                        : mixColor(COLOR_LIVE, COLOR_ACTIVE);

            var label   = (state || '??') + ' ' + members.length;
            var tooltip = state + ': ' + members.length + ' customers (' + liveCount + ' live)';

            var marker = L.marker(center, { icon: clusterIcon(label, members.length, 44, color) });
            marker.bindTooltip(tooltip, { direction: 'top' });
            marker.on('click', function () {
                map.fitBounds(members.map(function (c) { return [c.lat, c.lng]; }), { padding: [40, 40] });
            });
            activeLayer.addLayer(marker);
        });
    }

    // ── City clusters ─────────────────────────────────────────
    function renderCityClusters() {
        var groups = groupBy(allCustomers, function (c) {
            return (c.city || 'Unknown') + '||' + (c.state || '');
        });

        Object.keys(groups).forEach(function (key) {
            var members = groups[key];
            var parts   = key.split('||');
            var city    = parts[0];
            var state   = parts[1];

            if (members.length > 1) {
                var center    = centroid(members);
                var liveCount = members.filter(function (c) { return c.status === 'live'; }).length;
                var color     = liveCount === members.length ? COLOR_LIVE
                              : liveCount === 0              ? COLOR_ACTIVE
                              : mixColor(COLOR_LIVE, COLOR_ACTIVE);

                var label   = city + ' ' + members.length;
                var tooltip = city + ', ' + state + ': ' + members.length + ' customers (' + liveCount + ' live)';

                var marker = L.marker(center, { icon: clusterIcon(label, members.length, 38, color) });
                marker.bindTooltip(tooltip, { direction: 'top' });
                marker.on('click', function () {
                    map.fitBounds(members.map(function (c) { return [c.lat, c.lng]; }), { padding: [60, 60] });
                });
                activeLayer.addLayer(marker);
            } else {
                addPin(members[0]);
            }
        });
    }

    // ── Individual pins ───────────────────────────────────────
    function renderIndividualPins() {
        allCustomers.forEach(function (c) { addPin(c); });
    }

    function addPin(c) {
        var color = c.status === 'live' ? COLOR_LIVE : COLOR_ACTIVE;
        var marker = L.circleMarker([c.lat, c.lng], {
            color:       color,
            fillColor:   color,
            fillOpacity: 0.85,
            radius:      7,
            weight:      2
        });

        var loc = [c.city, c.state].filter(Boolean).join(', ');
        marker.bindPopup(
            '<div class="cm-popup">'
          + '<strong>' + escHtml(c.name || 'Unknown') + '</strong>'
          + (loc ? '<div class="cm-popup-row">📍 ' + escHtml(loc) + '</div>' : '')
          + '<div class="cm-popup-row cm-status" style="color:' + color + '">' + escHtml(c.status) + '</div>'
          + '</div>'
        );

        activeLayer.addLayer(marker);
    }

    // ── Legend ────────────────────────────────────────────────
    function updateLegend(zoom) {
        var wrap = document.getElementById('customer-map-controls');
        if (!wrap) return;

        var liveCount   = allCustomers.filter(function (c) { return c.status === 'live'; }).length;
        var activeCount = allCustomers.length - liveCount;
        var mode = zoom < ZOOM_STATE ? 'Grouped by state'
                 : zoom < ZOOM_CITY  ? 'Grouped by city'
                 : 'Individual pins';

        wrap.innerHTML =
            '<span class="cm-legend-item"><span class="cm-swatch" style="background:' + COLOR_LIVE   + '"></span> Live haulers: '   + liveCount   + '</span>' +
            '<span class="cm-legend-item"><span class="cm-swatch" style="background:' + COLOR_ACTIVE + '"></span> New Haulers: ' + activeCount + '</span>' +
            '<span class="cm-legend-mode">' + mode + '</span>';
    }

    // ── Helpers ───────────────────────────────────────────────
    function groupBy(arr, keyFn) {
        var result = {};
        arr.forEach(function (item) {
            var key = typeof keyFn === 'function' ? keyFn(item) : item[keyFn];
            if (!result[key]) result[key] = [];
            result[key].push(item);
        });
        return result;
    }

    function centroid(members) {
        var lat = 0, lng = 0;
        members.forEach(function (c) { lat += c.lat; lng += c.lng; });
        return [lat / members.length, lng / members.length];
    }

    function clusterIcon(label, count, size, color) {
        var s = Math.min(size + Math.floor(Math.log(count) * 4), 70);
        return L.divIcon({
            html: '<div class="cm-cluster" style="width:' + s + 'px;height:' + s + 'px;line-height:' + s + 'px;background:' + color + '">' + escHtml(label) + '</div>',
            className: '',
            iconSize:   [s, s],
            iconAnchor: [s / 2, s / 2],
        });
    }

    // Mix two hex colors 50/50
    function mixColor(a, b) {
        var ar = parseInt(a.slice(1,3),16), ag = parseInt(a.slice(3,5),16), ab = parseInt(a.slice(5,7),16);
        var br = parseInt(b.slice(1,3),16), bg = parseInt(b.slice(3,5),16), bb = parseInt(b.slice(5,7),16);
        var rr = Math.round((ar+br)/2), rg = Math.round((ag+bg)/2), rb = Math.round((ab+bb)/2);
        return '#' + [rr,rg,rb].map(function(v){ return ('0'+v.toString(16)).slice(-2); }).join('');
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

});
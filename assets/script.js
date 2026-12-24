(function () {
    'use strict';

    var config     = window.wpmr_config || {};
    var AJAX_URL   = config.ajax_url;
    var NONCE      = config.nonce;
    var MAX_BOUNDS = config.maxBounds || null;
    var CENTER     = config.center || [54.8668, 69.1335];
    var MIN_ZOOM   = config.minZoom || 10;
    var SCHOOL_LAT = config.schoolLat || 54.862957;
    var SCHOOL_LNG = config.schoolLng || 69.144873;
    var SCHOOL_LABEL = config.schoolLabel || 'Школа';

    var map;
    var fromPoint = null;
    var toPoint = null;
    var routeLayer = null;

    function initMap() {
        var options = { minZoom: MIN_ZOOM };
        if ( MAX_BOUNDS ) {
            options.maxBounds = MAX_BOUNDS;
            options.maxBoundsViscosity = 1.0;
        }
        map = L.map('map', options).setView(CENTER, 12);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(map);
        map.on('click', onMapClick);
    }

    function onMapClick(e) {
        var modeEl = document.querySelector('input[name="pick-mode"]:checked');
        var mode = modeEl ? modeEl.value : 'from';
        var lat = e.latlng.lat;
        var lng = e.latlng.lng;
        if (mode === 'from') setPoint('from', lat, lng, 'Точка на карте');
        else setPoint('to', lat, lng, 'Точка на карте');
    }

    function setPoint(which, lat, lng, address) {
        var point = which === 'from' ? fromPoint : toPoint;
        if (point && point.marker) map.removeLayer(point.marker);
        var marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        marker.on('dragend', function () {
            var pos = marker.getLatLng();
            updatePointCoords(which, pos.lat, pos.lng);
        });
        var newPoint = { lat: lat, lng: lng, marker: marker, address: address };
        if (which === 'from') {
            fromPoint = newPoint;
            document.getElementById('from-coord').textContent =
                'Координаты: ' + lat.toFixed(6) + ', ' + lng.toFixed(6) +
                (address !== 'Точка на карте' ? ' — ' + address : '');
            document.getElementById('from-search').value =
                address !== 'Точка на карте' ? address : '';
        } else {
            toPoint = newPoint;
            document.getElementById('to-coord').textContent =
                'Координаты: ' + lat.toFixed(6) + ', ' + lng.toFixed(6) +
                (address !== 'Точка на карте' ? ' — ' + address : '');
            document.getElementById('to-search').value =
                address !== 'Точка на карте' ? address : '';
        }
        updateBuildButton();
    }

    function updatePointCoords(which, lat, lng) {
        if (which === 'from' && fromPoint) {
            fromPoint.lat = lat; fromPoint.lng = lng;
            document.getElementById('from-coord').textContent =
                'Координаты: ' + lat.toFixed(6) + ', ' + lng.toFixed(6);
        } else if (which === 'to' && toPoint) {
            toPoint.lat = lat; toPoint.lng = lng;
            document.getElementById('to-coord').textContent =
                'Координаты: ' + lat.toFixed(6) + ', ' + lng.toFixed(6);
        }
    }

    function clearResults(which) {
        document.getElementById(which + '-results').innerHTML = '';
    }

    function searchAddress(query, which) {
        if (!query || query.trim().length < 3) { clearResults(which); return; }
        var resultsDiv = document.getElementById(which + '-results');
        resultsDiv.innerHTML = '<div class="search-item">Поиск...</div>';

        var url = AJAX_URL + '?action=wpmr_geocode&nonce=' + encodeURIComponent(NONCE) +
                  '&q=' + encodeURIComponent(query);

        fetch(url)
            .then(function (res) { if (!res.ok) throw new Error('Ошибка поиска'); return res.json(); })
            .then(function (data) {
                if (!data || data.length === 0) {
                    resultsDiv.innerHTML = '<div class="search-item">Ничего не найдено</div>';
                    return;
                }
                resultsDiv.innerHTML = '';
                data.forEach(function (item) {
                    var div = document.createElement('div');
                    div.className = 'search-item';
                    div.textContent = item.display_name;
                    div.addEventListener('click', function () {
                        var lat = parseFloat(item.lat);
                        var lng = parseFloat(item.lon);
                        setPoint(which, lat, lng, item.display_name);
                        map.setView([lat, lng], 14);
                        clearResults(which);
                    });
                    resultsDiv.appendChild(div);
                });
            })
            .catch(function (err) {
                resultsDiv.innerHTML = '<div class="search-item">Ошибка поиска. Попробуйте позже.</div>';
                console.error(err);
            });
    }

    function buildRoute() {
        if (!fromPoint || !toPoint) return;
        var btn = document.getElementById('build-route');
        btn.disabled = true;
        btn.textContent = 'Построение...';
        if (routeLayer) { map.removeLayer(routeLayer); routeLayer = null; }

        var profileEl = document.querySelector('input[name="route-profile"]:checked');
        var profile = profileEl ? profileEl.value : 'driving';
        var fromStr = fromPoint.lat + ',' + fromPoint.lng;
        var toStr   = toPoint.lat + ',' + toPoint.lng;

        var url = AJAX_URL + '?action=wpmr_route&nonce=' + encodeURIComponent(NONCE) +
                  '&profile=' + encodeURIComponent(profile) +
                  '&from=' + encodeURIComponent(fromStr) +
                  '&to=' + encodeURIComponent(toStr);

        fetch(url)
            .then(function (res) { if (!res.ok) throw new Error('Ошибка маршрутизации'); return res.json(); })
            .then(function (data) {
                if (!data.routes || data.routes.length === 0) throw new Error('Маршрут не найден');
                var route = data.routes[0];
                var latlngs = route.geometry.coordinates.map(function (c) { return [c[1], c[0]]; });
                var lineColor = profile === 'foot' ? '#40c057' : '#4dabf7';
                routeLayer = L.polyline(latlngs, { color: lineColor, weight: 5, opacity: 0.8 }).addTo(map);
                map.fitBounds(routeLayer.getBounds(), { padding: [40, 40] });
                var distanceKm = (route.distance / 1000).toFixed(1);
                var durationMin = Math.round(route.duration / 60);
                document.getElementById('distance').textContent = distanceKm + ' км';
                document.getElementById('duration').textContent =
                    durationMin >= 60
                        ? Math.floor(durationMin / 60) + ' ч ' + (durationMin % 60) + ' мин'
                        : durationMin + ' мин';
                document.getElementById('route-info').classList.remove('hidden');
            })
            .catch(function (err) {
                alert('Не удалось построить маршрут: ' + err.message);
                console.error(err);
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = 'Построить маршрут';
            });
    }

    function updateBuildButton() {
        document.getElementById('build-route').disabled = !(fromPoint && toPoint);
    }

    function initSchoolQR() {
        var qrContainer = document.getElementById('school-qr');
        if (!qrContainer || typeof qrcode === 'undefined') return;
        var mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' +
                      SCHOOL_LAT + ',' + SCHOOL_LNG;
        var qr = qrcode(0, 'M');
        qr.addData(mapsUrl);
        qr.make();
        qrContainer.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 8, scalable: true });
    }

    function initNavigateButton() {
        var btn = document.getElementById('navigate-to-school');
        if (!btn) return;

        // Динамический текст кнопки
        btn.textContent = '🧭 Я здесь → ' + SCHOOL_LABEL + ' (Google Maps)';

        btn.addEventListener('click', function () {
            if (!navigator.geolocation) {
                alert('Ваш браузер не поддерживает определение местоположения');
                return;
            }
            btn.disabled = true;
            btn.textContent = 'Определение местоположения...';

            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    var userLat = pos.coords.latitude;
                    var userLng = pos.coords.longitude;
                    var url = 'https://www.google.com/maps/dir/?api=1' +
                              '&origin=' + userLat + ',' + userLng +
                              '&destination=' + SCHOOL_LAT + ',' + SCHOOL_LNG +
                              '&travelmode=driving';
                    window.open(url, '_blank');
                    btn.disabled = false;
                    btn.textContent = '🧭 Я здесь → ' + SCHOOL_LABEL + ' (Google Maps)';
                },
                function (err) {
                    alert('Не удалось определить местоположение: ' + err.message);
                    btn.disabled = false;
                    btn.textContent = '🧭 Я здесь → ' + SCHOOL_LABEL + ' (Google Maps)';
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        });
    }

    function bindEvents() {
        var fromInput = document.getElementById('from-search');
        document.getElementById('from-search-btn').addEventListener('click', function () {
            searchAddress(fromInput.value, 'from');
        });
        fromInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); searchAddress(fromInput.value, 'from'); }
        });

        var toInput = document.getElementById('to-search');
        document.getElementById('to-search-btn').addEventListener('click', function () {
            searchAddress(toInput.value, 'to');
        });
        toInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); searchAddress(toInput.value, 'to'); }
        });

        document.getElementById('build-route').addEventListener('click', buildRoute);

        document.querySelectorAll('.quick-address-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = this.getAttribute('data-target');
                var address = this.getAttribute('data-address');
                var input = document.getElementById(target + '-search');
                if (input) input.value = address;
                searchAddress(address, target);
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!document.getElementById('map')) return;
        initMap();
        bindEvents();
        initSchoolQR();
        initNavigateButton();
    });
})();
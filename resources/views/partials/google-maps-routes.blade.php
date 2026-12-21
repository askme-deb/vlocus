{{--
    Route drawing for the admin maps, through our own /admin/maps/route
    endpoint (Google Routes API on the server).

    vlocusRoute({origin, destination, intermediates, optimize}) resolves to
    {path: LatLng[], distanceMeters, durationSeconds, legs, optimizedOrder}
    or rejects with Google's error message. Points may be {lat, lng},
    google.maps.LatLng, or {location: ...}.

    VlocusDirectionsService / VlocusDirectionsRenderer are drop-in stand-ins
    for google.maps.DirectionsService / DirectionsRenderer, whose Directions
    API new Google projects can no longer enable.
--}}
@once
<script>
(function () {
    const ROUTE_URL = @json(route('maps.route'));

    function toPoint(p) {
        if (!p) return null;
        if (p.location) return toPoint(p.location);
        if (typeof p.lat === 'function') return { lat: p.lat(), lng: p.lng() };
        const lat = parseFloat(p.lat), lng = parseFloat(p.lng);
        return Number.isFinite(lat) && Number.isFinite(lng) ? { lat, lng } : null;
    }

    window.vlocusRoute = async function (opts) {
        const origin = toPoint(opts.origin);
        const destination = toPoint(opts.destination);
        const intermediates = (opts.intermediates || []).map(toPoint);
        if (!origin || !destination || intermediates.includes(null)) {
            throw new Error('A location on this route has no valid latitude/longitude.');
        }

        const csrf = document.querySelector('meta[name="csrf-token"]');
        const res = await fetch(ROUTE_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf ? csrf.content : '',
            },
            body: JSON.stringify({ origin, destination, intermediates, optimize: !!opts.optimize }),
        });

        let data = {};
        try { data = await res.json(); } catch (e) { /* non-JSON error page */ }
        if (!res.ok || !data.response) {
            throw new Error(data.message || ('Route service error (HTTP ' + res.status + ').'));
        }

        const route = data.route;
        route.path = google.maps.geometry.encoding.decodePath(route.encodedPolyline);
        return route;
    };

    // Non-blocking notice instead of alert().
    window.vlocusRouteError = function (message) {
        console.warn('Route not shown:', message);
        if (typeof round_error_noti === 'function') {
            round_error_noti('Route not shown. ' + message);
        }
    };

    window.VlocusDirectionsService = class {
        route(request, callback) {
            const promise = window.vlocusRoute({
                origin: request.origin,
                destination: request.destination,
                intermediates: (request.waypoints || []).map(w => w.location || w),
                optimize: !!request.optimizeWaypoints,
            }).then(route => {
                const result = {
                    routes: [{
                        overview_path: route.path,
                        legs: (route.legs || []).map(leg => ({
                            distance: { value: leg.distanceMeters, text: (leg.distanceMeters / 1000).toFixed(1) + ' km' },
                            duration: { value: leg.durationSeconds, text: Math.round(leg.durationSeconds / 60) + ' mins' },
                        })),
                    }],
                };
                if (callback) callback(result, 'OK');
                return result;
            }, error => {
                console.error('Route request failed:', error.message);
                if (callback) callback(null, error.message);
                throw error;
            });
            if (callback) promise.catch(() => {});
            return promise;
        }
    };

    window.VlocusDirectionsRenderer = class {
        constructor(options = {}) {
            this.options = options;
            this.map = options.map || null;
            this.line = null;
        }
        setMap(map) {
            this.map = map;
            if (this.line) this.line.setMap(map);
        }
        setDirections(result) {
            if (this.line) { this.line.setMap(null); this.line = null; }
            const path = result && result.routes && result.routes[0] && result.routes[0].overview_path;
            if (!path || !path.length) return;
            this.line = new google.maps.Polyline(Object.assign(
                { strokeColor: '#0d6efd', strokeOpacity: 0.8, strokeWeight: 4 },
                this.options.polylineOptions || {},
                { path: path, map: this.map }
            ));
        }
    };
})();
</script>
@endonce

<?php

namespace App\Services\Maps;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Every server-side call to Google Maps Platform goes through here, using
 * only the APIs a new Google Cloud project can still enable:
 *
 *   - Routes API          (routes, distances; replaces Directions / Distance Matrix)
 *   - Places API (New)    (shop / address search and place photos)
 *   - Geocoding API       (address for a lat/lng)
 *
 * The browser only ever gets the browser key (Maps JavaScript + Static Maps).
 * The server key, which can call the paid web services, never leaves the server.
 */
class GoogleMapsService
{
    private const ROUTES_URL = 'https://routes.googleapis.com/directions/v2:computeRoutes';
    private const PLACES_SEARCH_URL = 'https://places.googleapis.com/v1/places:searchText';
    private const PLACES_MEDIA_URL = 'https://places.googleapis.com/v1/%s/media';
    private const GEOCODE_URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    /** Routes API accepts at most 25 intermediate waypoints. */
    public const MAX_INTERMEDIATES = 25;

    public static function browserKey(): ?string
    {
        return config('services.google_maps.key') ?: null;
    }

    public function serverKey(): ?string
    {
        return config('services.google_maps.server_key') ?: self::browserKey();
    }

    /**
     * Driving route through the given points, in order (or in the best order
     * when $optimize is true). Points are ['lat' => float, 'lng' => float].
     *
     * @return array{ok: bool, message?: string, route?: array}
     */
    public function computeRoute(array $origin, array $destination, array $intermediates = [], bool $optimize = false): array
    {
        $key = $this->serverKey();
        if (! $key) {
            return ['ok' => false, 'message' => 'Google Maps is not configured (GOOGLE_MAPS_API_KEY is empty).'];
        }

        $waypoint = fn (array $p) => ['location' => ['latLng' => ['latitude' => (float) $p['lat'], 'longitude' => (float) $p['lng']]]];

        $body = [
            'origin' => $waypoint($origin),
            'destination' => $waypoint($destination),
            'intermediates' => array_map($waypoint, array_values($intermediates)),
            'travelMode' => 'DRIVE',
            'routingPreference' => 'TRAFFIC_AWARE',
            'computeAlternativeRoutes' => false,
            'polylineEncoding' => 'ENCODED_POLYLINE',
            'languageCode' => 'en-US',
            'units' => 'METRIC',
        ];
        if ($optimize && count($intermediates) > 1) {
            $body['optimizeWaypointOrder'] = true;
        }

        try {
            $response = Http::timeout(10)->withHeaders([
                'X-Goog-Api-Key' => $key,
                'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration,routes.polyline.encodedPolyline,'
                    . 'routes.legs.distanceMeters,routes.legs.duration,routes.optimizedIntermediateWaypointIndex',
            ])->post(self::ROUTES_URL, $body);
        } catch (\Throwable $e) {
            Log::warning('Google Routes request failed', ['error' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'Could not reach Google Maps. Please try again.'];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'message' => $this->googleError($response->json(), $response->status())];
        }

        $route = $response->json('routes.0');
        if (! $route || empty($route['polyline']['encodedPolyline'])) {
            return ['ok' => false, 'message' => 'Google Maps found no driving route between these locations.'];
        }

        return ['ok' => true, 'route' => [
            'encodedPolyline' => $route['polyline']['encodedPolyline'],
            'distanceMeters' => (int) ($route['distanceMeters'] ?? 0),
            'durationSeconds' => (int) rtrim($route['duration'] ?? '0s', 's'),
            'legs' => array_map(fn ($leg) => [
                'distanceMeters' => (int) ($leg['distanceMeters'] ?? 0),
                'durationSeconds' => (int) rtrim($leg['duration'] ?? '0s', 's'),
            ], $route['legs'] ?? []),
            'optimizedOrder' => $route['optimizedIntermediateWaypointIndex'] ?? null,
        ]];
    }

    /**
     * Driving distance between two points, cached for 30 days because report
     * pages ask for the same pairs on every load.
     *
     * @return array{distanceMeters: int, durationSeconds: int}|null
     */
    public function drivingDistance(float $fromLat, float $fromLng, float $toLat, float $toLng): ?array
    {
        $cacheKey = sprintf('gmaps:dist:%.5f,%.5f:%.5f,%.5f', $fromLat, $fromLng, $toLat, $toLng);

        $result = Cache::get($cacheKey);
        if ($result === null) {
            $route = $this->computeRoute(['lat' => $fromLat, 'lng' => $fromLng], ['lat' => $toLat, 'lng' => $toLng]);
            if (! $route['ok']) {
                return null; // don't cache failures, e.g. an expired key
            }
            $result = [
                'distanceMeters' => $route['route']['distanceMeters'],
                'durationSeconds' => $route['route']['durationSeconds'],
            ];
            Cache::put($cacheKey, $result, now()->addDays(30));
        }

        return $result;
    }

    /**
     * Route through an ordered list of points (first = origin, last =
     * destination), cached for 30 days. Null when it can't be computed.
     *
     * @param  array<int, array{lat: float, lng: float}>  $points
     */
    public function cachedRouteThrough(array $points): ?array
    {
        if (count($points) < 2 || count($points) > self::MAX_INTERMEDIATES + 2) {
            return null;
        }

        $cacheKey = 'gmaps:route:' . md5(json_encode(array_map(
            fn ($p) => [round((float) $p['lat'], 5), round((float) $p['lng'], 5)],
            $points
        )));

        $route = Cache::get($cacheKey);
        if ($route === null) {
            $result = $this->computeRoute($points[0], end($points), array_slice($points, 1, -1));
            if (! $result['ok']) {
                return null;
            }
            $route = $result['route'];
            Cache::put($cacheKey, $route, now()->addDays(30));
        }

        return $route;
    }

    /**
     * Decode a Google encoded polyline into [[lat, lng], ...].
     *
     * @return array<int, array{0: float, 1: float}>
     */
    public static function decodePolyline(string $encoded): array
    {
        $points = [];
        $index = $lat = $lng = 0;
        $length = strlen($encoded);

        while ($index < $length) {
            foreach (['lat', 'lng'] as $axis) {
                $shift = $result = 0;
                do {
                    $byte = ord($encoded[$index++]) - 63;
                    $result |= ($byte & 0x1f) << $shift;
                    $shift += 5;
                } while ($byte >= 0x20 && $index < $length);
                $delta = ($result & 1) ? ~($result >> 1) : ($result >> 1);
                $$axis += $delta;
            }
            $points[] = [$lat / 1e5, $lng / 1e5];
        }

        return $points;
    }

    /** "12.3 km" / "850 m", matching Google's own distance text. */
    public static function formatDistance(?int $meters): string
    {
        if ($meters === null) {
            return 'N/A';
        }

        return $meters >= 1000 ? round($meters / 1000, 1) . ' km' : $meters . ' m';
    }

    /** Street address for a point (cached 30 days), or null. */
    public function reverseGeocode(float $lat, float $lng): ?string
    {
        $key = $this->serverKey();
        if (! $key) {
            return null;
        }

        $cacheKey = sprintf('gmaps:revgeo:%.5f,%.5f', $lat, $lng);
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        try {
            $data = Http::timeout(8)->get(self::GEOCODE_URL, ['latlng' => "$lat,$lng", 'key' => $key])->json();
        } catch (\Throwable $e) {
            Log::warning('Google reverse geocode failed', ['error' => $e->getMessage()]);

            return null;
        }

        $address = $data['results'][0]['formatted_address'] ?? null;
        if ($address) {
            Cache::put($cacheKey, $address, now()->addDays(30));
        }

        return $address;
    }

    /**
     * Shop / address search. Results keep the shape of Google's old Text
     * Search (name, formatted_address, geometry.location) so the existing
     * pages can read them unchanged; photo_url points at our own photo proxy.
     *
     * @return array{ok: bool, message?: string, results: array}
     */
    public function searchPlaces(string $query, int $limit = 5): array
    {
        $key = $this->serverKey();
        if (! $key) {
            return ['ok' => false, 'message' => 'Google Maps is not configured.', 'results' => []];
        }

        try {
            $response = Http::timeout(8)->withHeaders([
                'X-Goog-Api-Key' => $key,
                'X-Goog-FieldMask' => 'places.displayName,places.formattedAddress,places.location,places.photos.name',
            ])->post(self::PLACES_SEARCH_URL, [
                'textQuery' => $query,
                'pageSize' => $limit,
                'regionCode' => 'IN',
                'languageCode' => 'en',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Google Places search failed', ['error' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'Could not reach Google Maps.', 'results' => []];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'message' => $this->googleError($response->json(), $response->status()), 'results' => []];
        }

        $results = array_map(function (array $place) {
            $photoName = $place['photos'][0]['name'] ?? null;

            return [
                'name' => $place['displayName']['text'] ?? '',
                'formatted_address' => $place['formattedAddress'] ?? '',
                'geometry' => ['location' => [
                    'lat' => $place['location']['latitude'] ?? null,
                    'lng' => $place['location']['longitude'] ?? null,
                ]],
                'photo_url' => $photoName ? $this->photoUrl($photoName) : null,
            ];
        }, $response->json('places') ?? []);

        return ['ok' => true, 'results' => $results];
    }

    /** A temporary signed link to our photo proxy (no key in the browser). */
    public function photoUrl(string $photoName): string
    {
        return URL::temporarySignedRoute('maps.place-photo', now()->addHours(6), ['name' => $photoName]);
    }

    public static function isValidPhotoName(?string $name): bool
    {
        return is_string($name) && preg_match('#^places/[A-Za-z0-9_-]+/photos/[A-Za-z0-9_-]+$#', $name) === 1;
    }

    /**
     * The photo itself, from Places API (New).
     *
     * @return array{body: string, content_type: string}|null
     */
    public function fetchPhoto(string $photoName, int $maxWidth = 400): ?array
    {
        $key = $this->serverKey();
        if (! $key || ! self::isValidPhotoName($photoName)) {
            return null;
        }

        try {
            $response = Http::timeout(10)->get(sprintf(self::PLACES_MEDIA_URL, $photoName), [
                'maxWidthPx' => max(50, min($maxWidth, 1600)),
                'key' => $key,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Google place photo failed', ['error' => $e->getMessage()]);

            return null;
        }

        $type = (string) $response->header('Content-Type');
        if (! $response->successful() || ! str_starts_with($type, 'image/')) {
            return null;
        }

        return ['body' => $response->body(), 'content_type' => $type];
    }

    /**
     * Bytes of a shop photo picked from the search suggestions. Only our own
     * signed photo links are accepted, so a form can't make the server
     * download an arbitrary URL.
     */
    public function photoFromSignedUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $request = Request::create($url);
        if ($request->path() !== trim(parse_url(route('maps.place-photo'), PHP_URL_PATH), '/')
            || ! URL::hasValidSignature($request)) {
            Log::warning('Ignored a shop photo URL that is not a signed Google photo link.');

            return null;
        }

        return $this->fetchPhoto((string) $request->query('name'), 800)['body'] ?? null;
    }

    /** Google's own error text, e.g. "API key expired. Please renew the API key." */
    private function googleError(?array $json, int $status): string
    {
        $message = $json['error']['message'] ?? $json['error_message'] ?? null;

        return 'Google Maps error: ' . ($message ?: "HTTP $status");
    }
}

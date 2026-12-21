<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Maps\GoogleMapsService;
use Illuminate\Http\Request;

/**
 * Google Maps web services for the admin pages. The browser calls these
 * instead of Google directly, so the server key stays on the server and the
 * Places/Routes APIs (which don't allow browser calls) work.
 */
class MapController extends Controller
{
    public function __construct(private readonly GoogleMapsService $maps)
    {
    }

    /** POST /admin/maps/route: {origin, destination, intermediates[], optimize} -> encoded polyline etc. */
    public function route(Request $request)
    {
        $max = GoogleMapsService::MAX_INTERMEDIATES;
        $validated = $request->validate([
            'origin.lat' => 'required|numeric|between:-90,90',
            'origin.lng' => 'required|numeric|between:-180,180',
            'destination.lat' => 'required|numeric|between:-90,90',
            'destination.lng' => 'required|numeric|between:-180,180',
            'intermediates' => "nullable|array|max:$max",
            'intermediates.*.lat' => 'required|numeric|between:-90,90',
            'intermediates.*.lng' => 'required|numeric|between:-180,180',
            'optimize' => 'nullable|boolean',
        ], [
            'intermediates.max' => "A route can have at most $max stops in between.",
        ]);

        $result = $this->maps->computeRoute(
            $validated['origin'],
            $validated['destination'],
            $validated['intermediates'] ?? [],
            (bool) ($validated['optimize'] ?? false),
        );

        if (! $result['ok']) {
            return response()->json(['response' => false, 'message' => $result['message']], 502);
        }

        return response()->json(['response' => true, 'route' => $result['route']]);
    }

    /** GET /admin/maps/places?query=... -> {status, results[]} in Google's old Text Search shape. */
    public function places(Request $request)
    {
        $query = trim((string) $request->query('query'));
        if (mb_strlen($query) < 3) {
            return response()->json(['status' => 'ZERO_RESULTS', 'results' => []]);
        }

        $result = $this->maps->searchPlaces(mb_substr($query, 0, 200));

        if (! $result['ok']) {
            return response()->json(['status' => 'ERROR', 'error_message' => $result['message'], 'results' => []], 502);
        }

        return response()->json([
            'status' => $result['results'] ? 'OK' : 'ZERO_RESULTS',
            'results' => $result['results'],
        ]);
    }

    /** GET /maps/place-photo?name=...&signature=... (signed link from places()). */
    public function photo(Request $request)
    {
        $photo = $this->maps->fetchPhoto((string) $request->query('name'), (int) $request->query('w', 400));
        abort_unless($photo, 404);

        return response($photo['body'], 200, [
            'Content-Type' => $photo['content_type'],
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}

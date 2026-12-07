<?php

namespace App\Http\Controllers\Location;

use App\Contracts\Location\GeocodingServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationLookupController extends Controller
{
    public function __construct(
        public readonly GeocodingServiceInterface $geocodingService,
    ) {}

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:160'],
        ]);

        $results = $this->geocodingService->search((string) $validated['q']);

        return response()->json([
            'results' => $results,
        ]);
    }

    public function reverse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $location = $this->geocodingService->reverse(
            (float) $validated['latitude'],
            (float) $validated['longitude'],
        );

        return response()->json([
            'location' => $location,
        ]);
    }

    public function resolveLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'url:https', 'max:500'],
        ]);

        $location = $this->geocodingService->resolveMapLink((string) $validated['url']);

        return response()->json([
            'location' => $location,
        ]);
    }
}

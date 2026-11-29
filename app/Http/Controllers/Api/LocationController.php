<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LocationResource;
use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LocationController extends Controller
{
    /**
     * Display a listing of locations (ports, airports, hubs, warehouses).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Location::query();

        if ($request->filled('type')) {
            $query->ofType(strtoupper($request->input('type')));
        }

        if ($request->filled('country')) {
            $query->where('country', strtoupper($request->input('country')));
        }

        if ($request->filled('search')) {
            $search = addcslashes($request->input('search'), '%_');
            $query->where(function ($q) use ($search) {
                $q->whereRaw("name LIKE ? ESCAPE '\\'", ["%{$search}%"])
                  ->orWhereRaw("code LIKE ? ESCAPE '\\'", ["%{$search}%"])
                  ->orWhereRaw("city LIKE ? ESCAPE '\\'", ["%{$search}%"]);
            });
        }

        $perPage = min(100, max(1, $request->integer('per_page', 15)));
        $locations = $query->orderBy('name')->paginate($perPage);

        return LocationResource::collection($locations);
    }

    /**
     * Store a newly created location.
     */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10', 'unique:locations,code'],
            'type' => ['required', 'in:PORT,AIRPORT,HUB,WAREHOUSE'],
            'city' => ['required', 'string', 'max:255'],
            'country' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'currency_code' => ['nullable', 'string', 'max:3'],
            'currency_symbol' => ['nullable', 'string', 'max:10'],
        ]);

        $location = Location::create([
            'name' => $validated['name'],
            'code' => strtoupper($validated['code']),
            'type' => strtoupper($validated['type']),
            'city' => $validated['city'],
            'country' => $validated['country'],
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'currency_code' => isset($validated['currency_code']) ? strtoupper($validated['currency_code']) : null,
            'currency_symbol' => $validated['currency_symbol'] ?? null,
        ]);

        return (new LocationResource($location))
            ->response()
            ->setStatusCode(201);
    }
}

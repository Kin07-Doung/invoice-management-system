<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreZoneRequest;
use App\Http\Resources\ZoneResource;
use App\Models\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ZoneController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Zone::query()->orderBy('route_order')->orderBy('name');

        if ($search = $request->query('search')) {
            $q->where('name', 'like', "%{$search}%");
        }
        if ($request->query('active') !== null) {
            $q->where('active', filter_var($request->query('active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return ZoneResource::collection($q->paginate($perPage))->response();
    }

    public function store(StoreZoneRequest $request): JsonResponse
    {
        $zone = Zone::create($request->validated() + ['created_by' => $request->user()->id]);

        return response()->json(['data' => new ZoneResource($zone)], 201);
    }

    public function show(Zone $zone): JsonResponse
    {
        return response()->json(['data' => new ZoneResource($zone)]);
    }

    public function update(StoreZoneRequest $request, Zone $zone): JsonResponse
    {
        $zone->update($request->validated());

        return response()->json(['data' => new ZoneResource($zone->fresh())]);
    }

    public function destroy(Zone $zone): JsonResponse
    {
        $zone->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}

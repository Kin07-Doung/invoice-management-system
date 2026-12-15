<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTruckRequest;
use App\Http\Resources\TruckResource;
use App\Models\Truck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TruckController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Truck::query()->with('defaultDriver')->orderBy('plate_no');

        if ($search = $request->query('search')) {
            $q->where('plate_no', 'like', "%{$search}%");
        }
        if ($type = $request->query('truck_type')) {
            $q->where('truck_type', $type);
        }
        if ($request->query('active') !== null) {
            $q->where('active', filter_var($request->query('active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return TruckResource::collection($q->paginate($perPage))->response();
    }

    public function store(StoreTruckRequest $request): JsonResponse
    {
        $truck = Truck::create($request->validated() + ['created_by' => $request->user()->id]);

        return response()->json(['data' => new TruckResource($truck->load('defaultDriver'))], 201);
    }

    public function show(Truck $truck): JsonResponse
    {
        return response()->json(['data' => new TruckResource($truck->load('defaultDriver'))]);
    }

    public function update(StoreTruckRequest $request, Truck $truck): JsonResponse
    {
        $truck->update($request->validated());

        return response()->json(['data' => new TruckResource($truck->fresh()->load('defaultDriver'))]);
    }

    public function destroy(Truck $truck): JsonResponse
    {
        $truck->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreHolidayRequest;
use App\Http\Resources\HolidayResource;
use App\Models\Holiday;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HolidayController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Holiday::query()->orderBy('date');

        if ($from = $request->query('from')) {
            $q->whereDate('date', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $q->whereDate('date', '<=', $to);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 50)));

        return HolidayResource::collection($q->paginate($perPage))->response();
    }

    public function store(StoreHolidayRequest $request): JsonResponse
    {
        $holiday = Holiday::create($request->validated() + ['created_by' => $request->user()->id]);

        return response()->json(['data' => new HolidayResource($holiday)], 201);
    }

    public function show(Holiday $holiday): JsonResponse
    {
        return response()->json(['data' => new HolidayResource($holiday)]);
    }

    public function update(StoreHolidayRequest $request, Holiday $holiday): JsonResponse
    {
        $holiday->update($request->validated());

        return response()->json(['data' => new HolidayResource($holiday->fresh())]);
    }

    public function destroy(Holiday $holiday): JsonResponse
    {
        $holiday->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}

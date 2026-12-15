<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreExcelMappingRequest;
use App\Http\Resources\ExcelMappingResource;
use App\Models\ExcelMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExcelMappingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return ExcelMappingResource::collection(
            ExcelMapping::query()->orderByDesc('is_default')->orderBy('name')->paginate($perPage)
        )->response();
    }

    public function store(StoreExcelMappingRequest $request): JsonResponse
    {
        $mapping = DB::transaction(function () use ($request) {
            $data = $request->validated();
            if (! empty($data['is_default'])) {
                ExcelMapping::query()->where('is_default', true)->update(['is_default' => false]);
            } elseif (ExcelMapping::query()->where('is_default', true)->doesntExist()) {
                $data['is_default'] = true;
            }

            return ExcelMapping::create($data + ['created_by' => $request->user()->id]);
        });

        return response()->json(['data' => new ExcelMappingResource($mapping)], 201);
    }

    public function show(ExcelMapping $excelMapping): JsonResponse
    {
        return response()->json(['data' => new ExcelMappingResource($excelMapping)]);
    }

    public function update(StoreExcelMappingRequest $request, ExcelMapping $excelMapping): JsonResponse
    {
        $updated = DB::transaction(function () use ($request, $excelMapping) {
            $data = $request->validated();
            if (! empty($data['is_default'])) {
                ExcelMapping::query()->where('is_default', true)
                    ->where('id', '!=', $excelMapping->id)->update(['is_default' => false]);
            }
            $excelMapping->update($data);

            return $excelMapping;
        });

        return response()->json(['data' => new ExcelMappingResource($updated->fresh())]);
    }

    public function destroy(ExcelMapping $excelMapping): JsonResponse
    {
        $excelMapping->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}

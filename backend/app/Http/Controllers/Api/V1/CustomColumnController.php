<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CustomColumnTable;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCustomColumnRequest;
use App\Http\Requests\Api\V1\UpdateColumnLayoutRequest;
use App\Http\Resources\CustomColumnResource;
use App\Models\CustomColumn;
use App\Services\CustomFields\ColumnLayoutService;
use App\Services\CustomFields\CustomFieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomColumnController extends Controller
{
    public function index(Request $request, CustomFieldService $customFields, ColumnLayoutService $layouts): JsonResponse
    {
        $data = $request->validate(['table' => ['required', Rule::enum(CustomColumnTable::class)]]);

        $table = CustomColumnTable::from($data['table']);
        $layout = $layouts->get($table);

        return CustomColumnResource::collection($customFields->columns($table))
            ->additional(['layout' => [...$layout, 'labels' => (object) $layout['labels']]])
            ->response();
    }

    public function store(StoreCustomColumnRequest $request): JsonResponse
    {
        $data = $request->validated();
        if (CustomColumn::query()->where('table_name', $data['table'])->count() >= CustomColumn::MAX_PER_TABLE) {
            throw new BusinessRuleException(
                'A table can have at most '.CustomColumn::MAX_PER_TABLE.' added columns.', 'TOO_MANY_COLUMNS');
        }

        $column = CustomColumn::create([
            'table_name' => $data['table'],
            'label' => $data['label'],
            'type' => $data['type'],
            'options' => $data['options'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => new CustomColumnResource($column)], 201);
    }

    public function update(StoreCustomColumnRequest $request, CustomColumn $customColumn, CustomFieldService $customFields): JsonResponse
    {
        $customFields->updateColumn($customColumn, $request->validated());

        return response()->json(['data' => new CustomColumnResource($customColumn)]);
    }

    public function updateLayout(UpdateColumnLayoutRequest $request, CustomColumnTable $table, ColumnLayoutService $layouts): JsonResponse
    {
        $layouts->save($table, $request->validated(), $request->user()->id);

        return response()->json(['data' => $layouts->get($table)]);
    }

    /** Hides the column; the values already typed stay in the database. */
    public function destroy(CustomColumn $customColumn): JsonResponse
    {
        $customColumn->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}

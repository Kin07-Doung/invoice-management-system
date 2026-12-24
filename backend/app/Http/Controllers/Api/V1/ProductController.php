<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CustomColumnTable;
use App\Enums\DeliveryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreProductRequest;
use App\Http\Resources\ProductResource;
use App\Imports\ProductRowsImport;
use App\Models\Product;
use App\Services\CustomFields\CustomFieldService;
use App\Services\Upload\ColumnMatcher;
use App\Services\Upload\RowValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;

class ProductController extends Controller
{
    public function __construct(private readonly CustomFieldService $customFields) {}

    public function index(Request $request): JsonResponse
    {
        $q = Product::query()->orderBy('item_code');

        if ($search = $request->query('search')) {
            $q->where(fn ($w) => $w->whereLike('item_code', "%{$search}%")->orWhereLike('name', "%{$search}%"));
        }
        if ($type = $request->query('delivery_type')) {
            $q->where('delivery_type', $type);
        }
        if ($request->query('active') !== null) {
            $q->where('active', filter_var($request->query('active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $paginator = $q->paginate($perPage);

        return ProductResource::collection($paginator)->response();
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($this->customFields->apply(CustomColumnTable::PRODUCTS, $request->validated()) + ['created_by' => $request->user()->id]);

        return response()->json(['data' => new ProductResource($product)], 201);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json(['data' => new ProductResource($product)]);
    }

    public function update(StoreProductRequest $request, Product $product): JsonResponse
    {
        $product->update($this->customFields->apply(CustomColumnTable::PRODUCTS, $request->validated(), $product->custom_fields));

        return response()->json(['data' => new ProductResource($product->fresh())]);
    }

    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Bulk import products from Excel (headers: item_code, name, delivery_type, unit,
     * carton_qty, weight_kg, volume_carton_equiv — labels like "Item Code" also accepted).
     * Columns added by an admin are read when a header has the same name.
     * Upserts by item_code; invalid rows are reported, not fatal.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $aliases = [
            'item_code' => ['item_code', 'item code', 'code'],
            'name' => ['name', 'product name', 'item name'],
            'delivery_type' => ['delivery_type', 'delivery type', 'type'],
            'unit' => ['unit'],
            'carton_qty' => ['carton_qty', 'carton qty', 'qty per carton'],
            'weight_kg' => ['weight_kg', 'weight kg', 'weight'],
            'volume_carton_equiv' => ['volume_carton_equiv', 'volume'],
            'active' => ['active'],
        ];

        $sheet = Excel::toArray(new ProductRowsImport, $request->file('file'))[0] ?? [];
        if ($sheet === []) {
            return response()->json(['data' => ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['File is empty.']]]);
        }

        $headers = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $sheet[0]);
        $columnFor = [];
        foreach ($aliases as $field => $names) {
            foreach ($names as $name) {
                $idx = array_search($name, $headers, true);
                if ($idx !== false) {
                    $columnFor[$field] = $idx;
                    break;
                }
            }
        }

        $customColumns = [];
        $normalizedHeaders = array_map(ColumnMatcher::normalize(...), $headers);
        foreach ($this->customFields->columns(CustomColumnTable::PRODUCTS) as $column) {
            $idx = array_search(ColumnMatcher::normalize($column->label), $normalizedHeaders, true);
            if ($idx !== false && ! in_array($idx, $columnFor, true)) {
                $customColumns[$idx] = $column;
            }
        }
        $cellReader = new RowValidationService;

        $created = 0;
        $updated = 0;
        $errors = [];

        DB::transaction(function () use ($sheet, $columnFor, $customColumns, $cellReader, $request, &$created, &$updated, &$errors) {
            foreach (array_slice($sheet, 1) as $i => $row) {
                $line = $i + 2;
                $get = fn ($f) => isset($columnFor[$f]) ? trim((string) ($row[$columnFor[$f]] ?? '')) : '';

                $itemCode = $get('item_code');
                if ($itemCode === '') {
                    continue; // blank trailing rows
                }
                $name = $get('name');
                $type = strtoupper($get('delivery_type'));
                if ($name === '') {
                    $errors[] = "Row {$line}: the product name is empty.";

                    continue;
                }
                if ($type !== '' && DeliveryType::tryFrom($type) === null) {
                    $errors[] = "Row {$line}: Delivery Type must be F (Frozen), C (Chill) or N (Dry).";

                    continue;
                }

                $customValues = [];
                try {
                    foreach ($customColumns as $idx => $column) {
                        $cell = trim((string) ($row[$idx] ?? ''));
                        if ($cell !== '') {
                            $customValues[$column->key] = $this->customFields->fromCell($column, $cell, $cellReader);
                        }
                    }
                } catch (InvalidArgumentException $e) {
                    $errors[] = "Row {$line}: {$e->getMessage()}";

                    continue;
                }

                $attributes = array_filter([
                    'name' => $name,
                    'delivery_type' => $type !== '' ? $type : null,
                    'unit' => $get('unit') ?: null,
                    'carton_qty' => $get('carton_qty') !== '' ? (float) $get('carton_qty') : null,
                    'weight_kg' => $get('weight_kg') !== '' ? (float) $get('weight_kg') : null,
                    'volume_carton_equiv' => $get('volume_carton_equiv') !== '' ? (float) $get('volume_carton_equiv') : null,
                    'active' => $get('active') === '' ? null : filter_var($get('active'), FILTER_VALIDATE_BOOLEAN),
                ], fn ($v) => $v !== null);

                $existing = Product::withTrashed()->where('item_code', $itemCode)->first();
                if ($customValues !== []) {
                    $attributes['custom_fields'] = [...($existing?->custom_fields ?? []), ...$customValues];
                }
                if ($existing) {
                    $existing->restore();
                    $existing->update($attributes);
                    $updated++;
                } else {
                    Product::create($attributes + [
                        'item_code' => $itemCode,
                        'unit' => $attributes['unit'] ?? 'PCS',
                        'carton_qty' => $attributes['carton_qty'] ?? 1,
                        'created_by' => $request->user()->id,
                    ]);
                    $created++;
                }
            }
        });

        return response()->json(['data' => [
            'created' => $created,
            'updated' => $updated,
            'errors' => $errors,
        ]]);
    }
}

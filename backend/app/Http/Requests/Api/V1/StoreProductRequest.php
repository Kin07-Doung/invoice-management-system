<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CustomColumnTable;
use App\Enums\DeliveryType;
use App\Services\CustomFields\CustomFieldService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.manage') === true;
    }

    public function rules(CustomFieldService $customFields): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $id = $this->route('product')?->id ?? $this->route('product');

        return [
            'item_code' => [$update ? 'sometimes' : 'required', 'string', 'max:50',
                Rule::unique('products', 'item_code')->ignore(is_numeric($id) ? $id : null)],
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:255'],
            'delivery_type' => ['nullable', Rule::enum(DeliveryType::class)],
            'unit' => ['nullable', 'string', 'max:20'],
            'carton_qty' => ['nullable', 'numeric', 'gt:0'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
            'volume_carton_equiv' => ['nullable', 'numeric', 'min:0'],
            'active' => ['nullable', 'boolean'],
            ...$customFields->rules(CustomColumnTable::PRODUCTS, $update ? $this->route('product')?->custom_fields : null),
        ];
    }

    public function attributes(): array
    {
        return app(CustomFieldService::class)->attributes(CustomColumnTable::PRODUCTS);
    }
}

<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TruckType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTruckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.manage') === true;
    }

    public function rules(): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $id = $this->route('truck')?->id ?? $this->route('truck');

        return [
            'plate_no' => [$update ? 'sometimes' : 'required', 'string', 'max:30',
                Rule::unique('trucks', 'plate_no')->ignore(is_numeric($id) ? $id : null)],
            'truck_type' => [$update ? 'sometimes' : 'required', Rule::enum(TruckType::class)],
            'capacity_cartons' => ['nullable', 'numeric', 'min:0'],
            'capacity_kg' => ['nullable', 'numeric', 'min:0'],
            'max_stops' => ['nullable', 'integer', 'min:1', 'max:200'],
            'default_driver_id' => ['nullable', 'integer', 'exists:drivers,id'],
            'active' => ['nullable', 'boolean'],
        ];
    }
}

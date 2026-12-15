<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.manage') === true;
    }

    public function rules(): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $id = $this->route('zone')?->id ?? $this->route('zone');

        return [
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:100',
                Rule::unique('zones', 'name')->ignore(is_numeric($id) ? $id : null)],
            'route_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'active' => ['nullable', 'boolean'],
        ];
    }
}

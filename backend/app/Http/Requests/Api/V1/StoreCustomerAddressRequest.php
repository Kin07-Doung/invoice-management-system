<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('customers.manage') === true;
    }

    public function rules(): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            'branch_name' => ['nullable', 'string', 'max:255'],
            'address_code' => ['nullable', 'string', 'max:50'],
            'address_text' => [$update ? 'sometimes' : 'required', 'string', 'max:1000'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'zone_id' => ['nullable', 'integer', 'exists:zones,id'],
            'receiving_start' => ['nullable', 'date_format:H:i,H:i:s'],
            'receiving_end' => ['nullable', 'date_format:H:i,H:i:s'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}

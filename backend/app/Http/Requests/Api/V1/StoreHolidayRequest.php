<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.manage') === true;
    }

    public function rules(): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $id = $this->route('holiday')?->id ?? $this->route('holiday');

        return [
            'date' => [$update ? 'sometimes' : 'required', 'date_format:Y-m-d',
                Rule::unique('holidays', 'date')->ignore(is_numeric($id) ? $id : null)],
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:255'],
        ];
    }
}

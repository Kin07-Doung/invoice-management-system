<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') === true;
    }

    public function rules(): array
    {
        return [
            'values' => ['required', 'array'],
            'values.*' => ['present'],
        ];
    }
}

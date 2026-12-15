<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ExcelLayout;
use App\Models\ExcelMapping;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExcelMappingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') === true;
    }

    public function rules(): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:255'],
            'layout' => [$update ? 'sometimes' : 'required', Rule::enum(ExcelLayout::class)],
            'sheet_name' => ['nullable', 'string', 'max:100'],
            'header_row' => ['nullable', 'integer', 'min:1', 'max:20'],
            'mapping' => [$update ? 'sometimes' : 'required', 'array'],
            'mapping.*' => ['string', 'max:100'],
            'date_format' => ['nullable', 'string', 'max:30'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $mapping = (array) $this->input('mapping', []);
            foreach (ExcelMapping::REQUIRED_FIELDS as $field) {
                if (($mapping[$field] ?? '') === '' && ! $validator->errors()->has('mapping')) {
                    // Only enforce on create; updates may patch a single field.
                    if ($this->isMethod('POST')) {
                        $validator->errors()->add('mapping', "Required field not mapped: {$field}");
                        break;
                    }
                }
            }
            foreach (array_keys($mapping) as $field) {
                if (! in_array($field, ExcelMapping::allFields(), true) && $field !== 'lines') {
                    $validator->errors()->add('mapping', "Unknown system field: {$field}");
                    break;
                }
            }
        });
    }
}

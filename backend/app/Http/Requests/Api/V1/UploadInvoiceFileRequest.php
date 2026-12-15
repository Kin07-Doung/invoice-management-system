<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UploadInvoiceFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('uploads.manage') === true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'excel_mapping_id' => ['nullable', 'integer', 'exists:excel_mappings,id'],
        ];
    }
}

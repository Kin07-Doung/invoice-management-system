<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CustomColumnTable;
use App\Services\CustomFields\CustomFieldService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateInvoiceCustomFieldsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('uploads.manage') === true;
    }

    public function rules(CustomFieldService $customFields): array
    {
        return [
            ...$customFields->rules(CustomColumnTable::INVOICES, $this->route('invoice')?->custom_fields),
            'custom_fields' => ['required', 'array'],
        ];
    }

    public function attributes(): array
    {
        return app(CustomFieldService::class)->attributes(CustomColumnTable::INVOICES);
    }
}

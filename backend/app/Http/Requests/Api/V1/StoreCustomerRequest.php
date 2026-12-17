<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CustomColumnTable;
use App\Enums\PaymentTerms;
use App\Services\CustomFields\CustomFieldService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('customers.manage') === true;
    }

    public function rules(CustomFieldService $customFields): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $id = $this->route('customer')?->id ?? $this->route('customer');

        return [
            'customer_code' => [$update ? 'sometimes' : 'required', 'string', 'max:50',
                Rule::unique('customers', 'customer_code')->ignore(is_numeric($id) ? $id : null)],
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'telegram_chat_id' => ['nullable', 'string', 'max:50'],
            'payment_terms' => ['nullable', Rule::enum(PaymentTerms::class)],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'default_receiving_start' => ['nullable', 'date_format:H:i,H:i:s'],
            'default_receiving_end' => ['nullable', 'date_format:H:i,H:i:s', 'after_or_equal:default_receiving_start'],
            'delivery_days' => ['nullable', 'array'],
            'delivery_days.*' => ['integer', 'between:1,7'],
            'salesperson_id' => ['nullable', 'integer', 'exists:users,id'],
            'active' => ['nullable', 'boolean'],
            ...$customFields->rules(CustomColumnTable::CUSTOMERS, $update ? $this->route('customer')?->custom_fields : null),
        ];
    }

    public function attributes(): array
    {
        return app(CustomFieldService::class)->attributes(CustomColumnTable::CUSTOMERS);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('delivery_days') === null && $this->has('delivery_days')) {
            $this->merge(['delivery_days' => []]);
        }
    }
}

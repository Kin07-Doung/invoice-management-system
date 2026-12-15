<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Role;
use App\Enums\StopJobResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Driver stop completion (multipart). `results` and `invoice_cash` arrive as JSON strings
 * and are decoded here into arrays.
 */
class DriverCompleteStopRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->hasRole(Role::DRIVER->value)
            || $user->can('driver.app') || $user->can('deliveries.record'));
    }

    protected function prepareForValidation(): void
    {
        foreach (['results', 'invoice_cash'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $this->merge([$field => $decoded]);
                }
            }
        }
    }

    public function rules(): array
    {
        return [
            'receiver_name' => ['nullable', 'string', 'max:255'],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'failure_reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'signature' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['file', 'image', 'max:5120'],
            'results' => ['sometimes', 'array'],
            'results.*.job_id' => ['required', 'integer', 'exists:delivery_jobs,id'],
            'results.*.result' => ['required', Rule::enum(StopJobResult::class)],
            'results.*.return_reason' => ['nullable', 'string', 'max:255'],
            'results.*.accepted_qty' => ['nullable', 'array'],
            'results.*.returned_qty' => ['nullable', 'array'],
            'invoice_cash' => ['sometimes', 'array'],
            'invoice_cash.*.invoice_id' => ['required', 'integer', 'exists:invoices,id'],
            'invoice_cash.*.amount' => ['required', 'numeric', 'min:0'],
            'invoice_cash.*.method' => ['nullable', 'string', 'in:CASH,ABA,BANK,OTHER'],
            'invoice_cash.*.reference' => ['nullable', 'string', 'max:255'],
            'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'cod_method' => ['nullable', 'string', 'in:CASH,ABA,BANK,OTHER'],
            'cod_reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}

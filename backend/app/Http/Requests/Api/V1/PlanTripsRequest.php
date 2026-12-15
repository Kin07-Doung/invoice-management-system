<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\DeliveryType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlanTripsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('planning.manage') === true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::enum(DeliveryType::class)],
        ];
    }
}

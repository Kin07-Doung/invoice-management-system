<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmHandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('handover.manage') === true;
    }

    public function rules(): array
    {
        return [
            'received_amount' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

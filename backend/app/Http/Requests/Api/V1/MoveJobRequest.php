<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class MoveJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('planning.manage') === true;
    }

    public function rules(): array
    {
        return [
            'job_id' => ['required', 'integer', 'exists:delivery_jobs,id'],
            'to_trip_id' => ['required', 'integer', 'exists:trips,id'],
            'to_stop_id' => ['nullable', 'integer', 'exists:trip_stops,id'],
            'stop_id' => ['nullable', 'integer', 'exists:trip_stops,id'],
        ];
    }
}

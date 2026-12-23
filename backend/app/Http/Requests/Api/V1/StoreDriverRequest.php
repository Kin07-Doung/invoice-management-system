<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TruckType;
use App\Models\Driver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDriverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.manage') === true;
    }

    public function rules(): array
    {
        $creatingUser = $this->filled('email') && $this->filled('password');

        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => [$creatingUser ? 'nullable' : 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'driver_type' => ['nullable', Rule::enum(TruckType::class)],
            'telegram_chat_id' => ['nullable', 'string', 'max:50'],
            'active' => ['nullable', 'boolean'],
            // Create a login user together with the driver record:
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:8'],
        ];
    }

    /** A new driver type must match the truck the driver is the default driver of. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = TruckType::tryFrom((string) $this->input('driver_type'));
                $driver = $this->route('driver');
                $truck = $driver instanceof Driver ? $driver->conflictingTruck($type) : null;
                if ($truck !== null) {
                    $validator->errors()->add('driver_type', __('idms.driver_truck_type_conflict', [
                        'type' => $type->label(),
                        'plate' => $truck->plate_no,
                        'truck_type' => $truck->truck_type->label(),
                    ]));
                }
            },
        ];
    }
}

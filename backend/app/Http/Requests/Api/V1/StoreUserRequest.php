<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Role;
use App\Enums\TruckType;
use App\Models\Truck;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') === true;
    }

    public function rules(): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $id = $this->route('user')?->id ?? $this->route('user');

        return [
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:255'],
            'email' => [$update ? 'sometimes' : 'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore(is_numeric($id) ? $id : null)],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => [$update ? 'nullable' : 'required', 'string', 'min:8'],
            'active' => ['nullable', 'boolean'],
            'locale' => ['nullable', 'string', 'max:10'],
            'telegram_chat_id' => ['nullable', 'string', 'max:50'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::in(Role::values())],
            // Driver accounts only: Dry (NORMAL), Frozen (FREEZER) or Chill (CHILL).
            'driver_type' => ['nullable', Rule::enum(TruckType::class)],
            // Driver accounts only: the vehicle (by plate number) this driver normally drives.
            'truck_id' => ['nullable', 'integer', Rule::exists('trucks', 'id')->whereNull('deleted_at')],
        ];
    }

    /** The driver type must match the driver's vehicle: the one chosen now, or the one they already drive. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = TruckType::tryFrom((string) $this->input('driver_type'));
                $user = $this->route('user');
                $driver = $user instanceof User ? $user->driver : null;

                if ($this->has('truck_id')) {
                    $vehicle = $this->filled('truck_id') ? Truck::find($this->integer('truck_id')) : null;
                    $type ??= $driver?->driver_type;
                    if ($vehicle !== null && $type !== null && $vehicle->truck_type !== $type) {
                        $validator->errors()->add('truck_id', __('idms.driver_vehicle_type_mismatch', [
                            'plate' => $vehicle->plate_no,
                            'truck_type' => $vehicle->truck_type->label(),
                            'type' => $type->label(),
                        ]));
                    }

                    return;
                }

                $truck = $driver?->conflictingTruck($type);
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

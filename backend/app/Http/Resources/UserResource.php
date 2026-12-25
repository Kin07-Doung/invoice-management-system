<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'active' => (bool) $this->active,
            'locale' => $this->locale,
            'telegram_chat_id' => $this->telegram_chat_id,
            // ?v= changes with each new photo, so browsers never show an old cached one.
            'avatar_url' => $this->avatar_path
                ? route('users.avatar', ['user' => $this->id, 'v' => $this->updated_at?->timestamp], false)
                : null,
            'driver_id' => $this->whenLoaded('driver', fn () => $this->driver?->id),
            'driver_type' => $this->whenLoaded('driver', fn () => $this->driver?->driver_type?->value),
            'driver_type_label' => $this->whenLoaded('driver', fn () => $this->driver?->driver_type?->label()),
            // The vehicle a driver normally drives; deliveries are known by its plate number.
            'vehicle' => $this->whenLoaded('driver', function () {
                $truck = $this->driver?->relationLoaded('trucks') ? $this->driver->trucks->sortBy('plate_no')->first() : null;

                return $truck ? ['id' => $truck->id, 'plate_no' => $truck->plate_no, 'truck_type' => $truck->truck_type->value] : null;
            }),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')->values())
                ?? $this->getRoleNames()->values(),
            'permissions' => $this->when(
                $request->user()?->is($this->resource),
                fn () => $this->getAllPermissions()->pluck('name')->values()
            ),
        ];
    }
}

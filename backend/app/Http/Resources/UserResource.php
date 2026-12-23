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
            'driver_id' => $this->whenLoaded('driver', fn () => $this->driver?->id),
            'driver_type' => $this->whenLoaded('driver', fn () => $this->driver?->driver_type?->value),
            'driver_type_label' => $this->whenLoaded('driver', fn () => $this->driver?->driver_type?->label()),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')->values())
                ?? $this->getRoleNames()->values(),
            'permissions' => $this->when(
                $request->user()?->is($this->resource),
                fn () => $this->getAllPermissions()->pluck('name')->values()
            ),
        ];
    }
}

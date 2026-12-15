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
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')->values())
                ?? $this->getRoleNames()->values(),
            'permissions' => $this->when(
                $request->user()?->is($this->resource),
                fn () => $this->getAllPermissions()->pluck('name')->values()
            ),
        ];
    }
}

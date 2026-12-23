<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'driver_type' => $this->driver_type?->value,
            'driver_type_label' => $this->driver_type?->label(),
            'telegram_chat_id' => $this->telegram_chat_id,
            'active' => (bool) $this->active,
            'user' => new UserResource($this->whenLoaded('user')),
        ];
    }
}

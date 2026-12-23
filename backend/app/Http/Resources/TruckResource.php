<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TruckResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plate_no' => $this->plate_no,
            'truck_type' => $this->truck_type?->value,
            'truck_type_label' => $this->truck_type?->label(),
            'capacity_cartons' => (float) $this->capacity_cartons,
            'capacity_kg' => (float) $this->capacity_kg,
            'max_stops' => $this->max_stops !== null ? (int) $this->max_stops : null,
            'default_driver_id' => $this->default_driver_id,
            'default_driver' => new DriverResource($this->whenLoaded('defaultDriver')),
            'active' => (bool) $this->active,
        ];
    }
}

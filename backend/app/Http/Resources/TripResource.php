<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TripResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $capacityCartons = $this->relationLoaded('truck') && $this->truck
            ? (float) $this->truck->capacity_cartons : null;
        $capacityKg = $this->relationLoaded('truck') && $this->truck
            ? (float) $this->truck->capacity_kg : null;

        return [
            'id' => $this->id,
            'trip_no' => $this->trip_no,
            'trip_date' => $this->trip_date instanceof \DateTimeInterface ? $this->trip_date->format('Y-m-d') : $this->trip_date,
            'delivery_type' => $this->delivery_type?->value,
            'delivery_type_label' => $this->delivery_type?->label(),
            'truck_id' => $this->truck_id,
            'truck' => new TruckResource($this->whenLoaded('truck')),
            'driver_id' => $this->driver_id,
            'driver' => new DriverResource($this->whenLoaded('driver')),
            'status' => $this->status?->value,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'temp_at_loading' => $this->temp_at_loading !== null ? (float) $this->temp_at_loading : null,
            'planned_cartons' => (float) $this->planned_cartons,
            'planned_kg' => (float) $this->planned_kg,
            'capacity_cartons' => $capacityCartons,
            'capacity_kg' => $capacityKg,
            'cartons_pct' => $capacityCartons && $capacityCartons > 0
                ? round((float) $this->planned_cartons / $capacityCartons * 100, 1) : null,
            'kg_pct' => $capacityKg && $capacityKg > 0
                ? round((float) $this->planned_kg / $capacityKg * 100, 1) : null,
            'stops_count' => $this->stops_count ?? ($this->relationLoaded('stops') ? $this->stops->count() : null),
            'notes' => $this->notes,
            'stops' => TripStopResource::collection($this->whenLoaded('stops')),
            'cash_handover' => $this->whenLoaded('cashHandover', fn () => $this->cashHandover ? [
                'expected_amount' => (float) $this->cashHandover->expected_amount,
                'received_amount' => $this->cashHandover->received_amount !== null ? (float) $this->cashHandover->received_amount : null,
                'difference' => (float) $this->cashHandover->difference,
                'received_by' => $this->cashHandover->received_by,
                'received_at' => $this->cashHandover->received_at,
            ] : null),
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeliveryJobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoice_id,
            'invoice' => new InvoiceResource($this->whenLoaded('invoice')),
            'delivery_type' => $this->delivery_type?->value,
            'delivery_type_label' => $this->delivery_type?->label(),
            'total_cartons' => (float) $this->total_cartons,
            'total_kg' => (float) $this->total_kg,
            'scheduled_date' => $this->scheduled_date instanceof \DateTimeInterface ? $this->scheduled_date->format('Y-m-d') : $this->scheduled_date,
            'status' => $this->status?->value,
            'trip_stop_id' => $this->trip_stop_id,
            'trip' => $this->whenLoaded('stop', fn () => $this->stop?->trip ? [
                'id' => $this->stop->trip->id,
                'trip_no' => $this->stop->trip->trip_no,
                'status' => $this->stop->trip->status?->value,
                'truck' => $this->stop->trip->relationLoaded('truck') && $this->stop->trip->truck ? [
                    'plate_no' => $this->stop->trip->truck->plate_no,
                    'truck_type' => $this->stop->trip->truck->truck_type?->value,
                ] : null,
                'driver' => $this->stop->trip->relationLoaded('driver') && $this->stop->trip->driver ? [
                    'id' => $this->stop->trip->driver->id,
                    'name' => $this->stop->trip->driver->name,
                ] : null,
            ] : null),
            'proof' => $this->whenLoaded('stop', fn () => $this->stop && $this->stop->completed_at ? [
                'stop_id' => $this->stop->id,
                'stop_status' => $this->stop->status?->value,
                'completed_at' => $this->stop->completed_at,
                'receiver_name' => $this->stop->receiver_name,
                'failure_reason' => $this->stop->failure_reason,
                'gps_lat' => $this->stop->gps_lat !== null ? (float) $this->stop->gps_lat : null,
                'gps_lng' => $this->stop->gps_lng !== null ? (float) $this->stop->gps_lng : null,
                'signature_url' => $this->stop->signature_path ? route('proof.signature', ['stop' => $this->stop->id], false) : null,
                'photo_urls' => collect($this->stop->photo_paths ?? [])->keys()
                    ->map(fn (int $index) => route('proof.photo', ['stop' => $this->stop->id, 'index' => $index], false))->values(),
            ] : null),
            'attempt_no' => (int) $this->attempt_no,
            'previous_job_id' => $this->previous_job_id,
            'result' => $this->whenLoaded('result', fn () => $this->result ? [
                'result' => $this->result->result?->value ?? $this->result->result,
                'return_reason' => $this->result->return_reason,
            ] : null),
        ];
    }
}

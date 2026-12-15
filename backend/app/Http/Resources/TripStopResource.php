<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TripStopResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trip_id' => $this->trip_id,
            'stop_sequence' => (int) $this->stop_sequence,
            'customer_id' => $this->customer_id,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'customer_address_id' => $this->customer_address_id,
            'address' => new CustomerAddressResource($this->whenLoaded('address')),
            'status' => $this->status?->value,
            'arrived_at' => $this->arrived_at,
            'completed_at' => $this->completed_at,
            'gps_lat' => $this->gps_lat !== null ? (float) $this->gps_lat : null,
            'gps_lng' => $this->gps_lng !== null ? (float) $this->gps_lng : null,
            'receiver_name' => $this->receiver_name,
            'signature_path' => $this->signature_path,
            'signature_url' => $this->signature_path ? route('proof.signature', ['stop' => $this->id], false) : null,
            'photo_paths' => $this->photo_paths ?? [],
            'photo_urls' => collect($this->photo_paths ?? [])->keys()
                ->map(fn (int $index) => route('proof.photo', ['stop' => $this->id, 'index' => $index], false))->values(),
            'failure_reason' => $this->failure_reason,
            'notes' => $this->notes,
            'jobs' => DeliveryJobResource::collection($this->whenLoaded('jobs')),
            'results' => $this->whenLoaded('results', fn () => $this->results->map(fn ($r) => [
                'id' => $r->id,
                'delivery_job_id' => $r->delivery_job_id,
                'result' => $r->result?->value ?? $r->result,
                'accepted_qty' => $r->accepted_qty_json,
                'returned_qty' => $r->returned_qty_json,
                'return_reason' => $r->return_reason,
            ])->values()),
            'cash_collections' => $this->whenLoaded('cashCollections', fn () => $this->cashCollections->map(fn ($c) => [
                'id' => $c->id,
                'invoice_id' => $c->invoice_id,
                'amount' => (float) $c->amount,
                'method' => $c->method?->value ?? $c->method,
                'reference' => $c->reference,
            ])->values()),
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'invoice_date' => $this->invoice_date instanceof \DateTimeInterface ? $this->invoice_date->format('Y-m-d') : $this->invoice_date,
            'customer_id' => $this->customer_id,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'customer_address_id' => $this->customer_address_id,
            'address' => new CustomerAddressResource($this->whenLoaded('address')),
            'amount' => (float) $this->amount,
            'payment_terms' => $this->payment_terms?->value,
            'status' => $this->status?->value,
            'delivery_date' => $this->delivery_date instanceof \DateTimeInterface ? $this->delivery_date->format('Y-m-d') : $this->delivery_date,
            'due_date' => $this->due_date instanceof \DateTimeInterface ? $this->due_date->format('Y-m-d') : $this->due_date,
            'remarks' => $this->remarks,
            'custom_fields' => (object) ($this->custom_fields ?? []),
            'batch_id' => $this->batch_id,
            'lines' => InvoiceLineResource::collection($this->whenLoaded('lines')),
            'jobs' => DeliveryJobResource::collection($this->whenLoaded('jobs')),
            'invoice_return' => $this->whenLoaded('invoiceReturn', fn () => $this->invoiceReturn ? [
                'id' => $this->invoiceReturn->id,
                'returned_at' => $this->invoiceReturn->returned_at,
                'received_by' => $this->invoiceReturn->received_by,
            ] : null),
            'status_history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(fn ($h) => [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'changed_by' => $h->changed_by,
                'changed_at' => $h->changed_at,
                'note' => $h->note,
            ])->values()),
            'created_at' => $this->created_at,
        ];
    }
}

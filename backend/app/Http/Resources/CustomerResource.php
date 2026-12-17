<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_code' => $this->customer_code,
            'name' => $this->name,
            'phone' => $this->phone,
            'telegram_chat_id' => $this->telegram_chat_id,
            'payment_terms' => $this->payment_terms?->value,
            'credit_days' => (int) $this->credit_days,
            'credit_limit' => (float) $this->credit_limit,
            'default_receiving_start' => $this->default_receiving_start,
            'default_receiving_end' => $this->default_receiving_end,
            'delivery_days' => $this->delivery_days ?? [],
            'salesperson_id' => $this->salesperson_id,
            'active' => (bool) $this->active,
            'custom_fields' => (object) ($this->custom_fields ?? []),
            'addresses' => CustomerAddressResource::collection($this->whenLoaded('addresses')),
            'default_address' => new CustomerAddressResource($this->whenLoaded('defaultAddress')),
        ];
    }
}

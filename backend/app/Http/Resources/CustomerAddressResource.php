<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerAddressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'branch_name' => $this->branch_name,
            'address_code' => $this->address_code,
            'address_text' => $this->address_text,
            'lat' => $this->lat !== null ? (float) $this->lat : null,
            'lng' => $this->lng !== null ? (float) $this->lng : null,
            'zone_id' => $this->zone_id,
            'zone' => new ZoneResource($this->whenLoaded('zone')),
            'receiving_start' => $this->receiving_start,
            'receiving_end' => $this->receiving_end,
            'is_default' => (bool) $this->is_default,
        ];
    }
}

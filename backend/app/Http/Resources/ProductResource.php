<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_code' => $this->item_code,
            'name' => $this->name,
            'delivery_type' => $this->delivery_type?->value,
            'delivery_type_label' => $this->delivery_type?->label(),
            'unit' => $this->unit,
            'carton_qty' => (float) $this->carton_qty,
            'weight_kg' => (float) $this->weight_kg,
            'volume_carton_equiv' => $this->volume_carton_equiv !== null ? (float) $this->volume_carton_equiv : null,
            'active' => (bool) $this->active,
            'custom_fields' => (object) ($this->custom_fields ?? []),
        ];
    }
}

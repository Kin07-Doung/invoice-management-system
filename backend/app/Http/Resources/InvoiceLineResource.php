<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceLineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line_no' => (int) $this->line_no,
            'product_id' => $this->product_id,
            'product' => new ProductResource($this->whenLoaded('product')),
            'qty' => (float) $this->qty,
            'unit' => $this->unit,
            'amount' => (float) $this->amount,
            'delivery_type' => $this->delivery_type?->value,
            'cartons' => (float) $this->cartons,
            'weight_kg' => (float) $this->weight_kg,
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UploadRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'row_number' => (int) $this->row_number,
            'invoice_no' => $this->invoice_no,
            'status' => $this->status?->value,
            'error_messages' => $this->error_messages ?? [],
            'raw' => $this->raw_json,
            'mapped' => $this->mapped_json,
            'invoice_id' => $this->invoice_id,
        ];
    }
}

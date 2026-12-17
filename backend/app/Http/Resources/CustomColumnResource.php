<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomColumnResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'table' => $this->table_name->value,
            'label' => $this->label,
            'type' => $this->type->value,
            'options' => $this->options ?? [],
        ];
    }
}

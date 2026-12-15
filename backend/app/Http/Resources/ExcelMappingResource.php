<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExcelMappingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'layout' => $this->layout?->value,
            'sheet_name' => $this->sheet_name,
            'header_row' => (int) $this->header_row,
            'mapping' => $this->mapping ?? [],
            'date_format' => $this->date_format,
            'is_default' => (bool) $this->is_default,
        ];
    }
}

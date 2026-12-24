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
            'lookup' => $this->when($this->resource->getAttribute('names') !== null, fn () => $this->lookupFor((array) ($this->mapped_json ?? []))),
        ];
    }

    /**
     * Names for the codes used in this row (only the ones it uses).
     *
     * @param  array<string, mixed>  $mapped
     * @return array{customer: ?string, branch: ?string, products: array<string, string>, custom_labels: array<string, string>}
     */
    private function lookupFor(array $mapped): array
    {
        $names = $this->resource->getAttribute('names');
        $itemCodes = collect([$mapped['item_code'] ?? null])
            ->merge(collect(is_array($mapped['lines'] ?? null) ? $mapped['lines'] : [])->pluck('item_code'))
            ->filter(fn ($v) => is_string($v) && $v !== '');

        return [
            'customer' => $names['customers'][$mapped['customer_code'] ?? ''] ?? null,
            'branch' => $names['branches'][$mapped['address_code'] ?? ''] ?? null,
            'products' => $itemCodes->mapWithKeys(fn ($code) => [$code => $names['products'][$code] ?? null])->filter()->all(),
            'custom_labels' => collect(array_keys((array) ($mapped['custom_fields'] ?? [])))
                ->mapWithKeys(fn ($key) => [$key => $names['custom_labels'][$key] ?? $key])->all(),
        ];
    }
}

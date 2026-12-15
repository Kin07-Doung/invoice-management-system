<?php

namespace App\Services\Delivery;

use App\Enums\JobStatus;
use App\Models\DeliveryJob;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Support\Collection;

/**
 * Step A — classify & split: one delivery job per delivery type (F/C/N) present on the invoice,
 * with total cartons and kg of that type's lines.
 */
class ClassifyAndSplitService
{
    /**
     * Idempotent: an invoice that already has jobs is returned unchanged.
     *
     * @return Collection<int, DeliveryJob>
     */
    public function split(Invoice $invoice): Collection
    {
        $existing = $invoice->jobs()->get();
        if ($existing->isNotEmpty()) {
            return $existing;
        }

        $invoice->loadMissing('lines');

        return $invoice->lines
            ->groupBy(fn (InvoiceLine $l) => $l->delivery_type->value)
            ->sortKeys()
            ->map(fn (Collection $lines, string $type) => DeliveryJob::create([
                'invoice_id' => $invoice->id,
                'delivery_type' => $type,
                'total_cartons' => round($lines->sum(fn ($l) => (float) $l->cartons), 3),
                'total_kg' => round($lines->sum(fn ($l) => (float) $l->weight_kg), 3),
                'status' => JobStatus::PENDING,
                'attempt_no' => 1,
            ]))
            ->values();
    }
}

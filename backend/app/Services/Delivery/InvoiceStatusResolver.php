<?php

namespace App\Services\Delivery;

use App\Enums\InvoiceStatus;
use App\Enums\JobStatus;
use App\Models\DeliveryJob;
use App\Models\Invoice;
use Illuminate\Support\Collection;

/**
 * Derives the invoice status from its delivery jobs (brief §6).
 *
 * Only the latest attempt of each delivery type counts (RESCHEDULED / CANCELLED jobs are ignored).
 *   all final:   all DELIVERED → DELIVERED, all FAILED → FAILED, otherwise PARTIAL
 *   any on road  → ON_TRIP
 *   some delivered/partial while others still pending → PARTIAL
 *   any scheduled/assigned/picked/loaded → SCHEDULED
 *   otherwise → UPLOADED
 * Post-delivery statuses (INVOICE_RETURNED, PAID, CLOSED, CANCELLED) are never overwritten here.
 */
class InvoiceStatusResolver
{
    public function resolve(Collection $jobs): InvoiceStatus
    {
        /** @var Collection<int, DeliveryJob> $current */
        $current = $jobs
            ->reject(fn (DeliveryJob $j) => in_array($j->status, [JobStatus::RESCHEDULED, JobStatus::CANCELLED], true))
            ->groupBy(fn (DeliveryJob $j) => $j->delivery_type->value)
            ->map(fn (Collection $g) => $g->sortByDesc('attempt_no')->first())
            ->values();

        if ($current->isEmpty()) {
            return InvoiceStatus::UPLOADED;
        }

        $statuses = $current->map(fn (DeliveryJob $j) => $j->status);
        $count = fn (JobStatus ...$s) => $statuses->filter(fn ($x) => in_array($x, $s, true))->count();

        if ($statuses->every(fn (JobStatus $s) => $s->isFinal())) {
            if ($count(JobStatus::DELIVERED) === $statuses->count()) {
                return InvoiceStatus::DELIVERED;
            }
            if ($count(JobStatus::FAILED) === $statuses->count()) {
                return InvoiceStatus::FAILED;
            }

            return InvoiceStatus::PARTIAL;
        }
        if ($count(JobStatus::OUT_FOR_DELIVERY) > 0) {
            return InvoiceStatus::ON_TRIP;
        }
        if ($count(JobStatus::DELIVERED, JobStatus::PARTIAL) > 0) {
            return InvoiceStatus::PARTIAL;
        }
        if ($count(JobStatus::SCHEDULED, JobStatus::UNASSIGNED, JobStatus::ASSIGNED, JobStatus::PICKED, JobStatus::LOADED, JobStatus::FAILED) > 0) {
            return InvoiceStatus::SCHEDULED;
        }

        return InvoiceStatus::UPLOADED;
    }

    /** Recompute and save. Returns true if the status changed. */
    public function refresh(Invoice $invoice, ?string $note = null): bool
    {
        if ($invoice->status->isPostDelivery()) {
            return false;
        }
        $new = $this->resolve($invoice->jobs()->get());
        $invoice->delivery_date = $invoice->jobs()
            ->whereNotIn('status', [JobStatus::RESCHEDULED->value, JobStatus::CANCELLED->value])
            ->max('scheduled_date') ?? $invoice->delivery_date;
        if ($invoice->status === $new) {
            $invoice->save();

            return false;
        }
        $invoice->status = $new;
        $invoice->withStatusNote($note)->save();

        return true;
    }

    /** @param iterable<int> $invoiceIds */
    public function refreshMany(iterable $invoiceIds, ?string $note = null): void
    {
        foreach (Invoice::whereIn('id', collect($invoiceIds)->unique()->all())->get() as $invoice) {
            $this->refresh($invoice, $note);
        }
    }
}

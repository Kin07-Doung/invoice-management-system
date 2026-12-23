<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CustomColumnTable;
use App\Enums\InvoiceStatus;
use App\Enums\JobStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateInvoiceCustomFieldsRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\DeliveryJob;
use App\Models\Invoice;
use App\Models\Trip;
use App\Services\CustomFields\CustomFieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Invoice::query()
            ->with([
                'customer.defaultAddress.zone',
                'address.zone',
                'jobs:id,invoice_id,delivery_type,scheduled_date,status,trip_stop_id,attempt_no',
            ]);

        $this->applySort($q, $request, [
            'invoice_no' => 'invoice_no',
            'invoice_date' => 'invoice_date',
            'delivery_date' => 'delivery_date',
            'amount' => 'amount',
            'payment_terms' => 'payment_terms',
            'status' => 'status',
        ]);

        if ($search = $request->query('search')) {
            $q->where(function ($w) use ($search) {
                $w->whereLike('invoice_no', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->whereLike('name', "%{$search}%")
                        ->orWhereLike('customer_code', "%{$search}%"));
            });
        }
        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }
        if ($terms = $request->query('payment_terms')) {
            $q->where('payment_terms', $terms);
        }
        if ($customerId = $request->query('customer_id')) {
            $q->where('customer_id', $customerId);
        }
        if ($type = $request->query('delivery_type')) {
            $q->whereHas('jobs', fn ($j) => $j->where('delivery_type', $type)
                ->whereNotIn('status', [JobStatus::RESCHEDULED->value, JobStatus::CANCELLED->value]));
        }
        if ($zoneId = $request->query('zone_id')) {
            $q->whereHas('address', fn ($a) => $a->where('zone_id', $zoneId));
        }
        if ($from = $request->query('date_from')) {
            $q->whereDate('invoice_date', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $q->whereDate('invoice_date', '<=', $to);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return InvoiceResource::collection($q->paginate($perPage))->response();
    }

    public function show(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        return response()->json(['data' => new InvoiceResource(
            $invoice->load([
                'customer.defaultAddress.zone',
                'address.zone',
                'lines.product',
                'jobs.stop.trip.truck',
                'jobs.stop.trip.driver',
                'jobs.result',
                'invoiceReturn',
                'statusHistory',
            ])
        )]);
    }

    /** Fill the columns added by an admin; the rest of an invoice comes from Excel and is not edited here. */
    public function updateCustomFields(UpdateInvoiceCustomFieldsRequest $request, Invoice $invoice, CustomFieldService $customFields): JsonResponse
    {
        $invoice->update($customFields->apply(CustomColumnTable::INVOICES, $request->validated(), $invoice->custom_fields));

        return response()->json(['data' => new InvoiceResource($invoice)]);
    }

    /** Cancel an invoice and its still-open jobs (permission: invoices.cancel). */
    public function cancel(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless($request->user()->can('invoices.cancel'), 403);

        if ($invoice->status->isPostDelivery()) {
            throw new BusinessRuleException(
                "Invoice in status {$invoice->status->value} cannot be cancelled.", 'INVOICE_POST_DELIVERY');
        }

        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        DB::transaction(function () use ($request, $invoice) {
            $goodsHandled = $invoice->jobs()
                ->lockForUpdate()
                ->get()
                ->contains(fn (DeliveryJob $job) => in_array($job->status, [
                    JobStatus::PICKED, JobStatus::LOADED, JobStatus::OUT_FOR_DELIVERY, JobStatus::DELIVERED, JobStatus::PARTIAL,
                ], true));
            if ($goodsHandled) {
                throw new BusinessRuleException(
                    "Invoice {$invoice->invoice_no} cannot be cancelled: its goods are already picked, loaded or delivered.",
                    'INVOICE_GOODS_IN_PROGRESS');
            }

            $affectedTripIds = [];
            foreach ($invoice->jobs()->with('stop')->get() as $job) {
                if ($job->stop?->trip_id) {
                    $affectedTripIds[] = $job->stop->trip_id;
                }
                if (in_array($job->status, [JobStatus::PENDING, JobStatus::SCHEDULED, JobStatus::UNASSIGNED, JobStatus::ASSIGNED], true)) {
                    $job->trip_stop_id = null;
                    $job->status = JobStatus::CANCELLED;
                    $job->save();
                }
            }
            $invoice->withStatusNote($request->input('reason'))->save();
            $invoice->status = InvoiceStatus::CANCELLED;
            $invoice->save();

            foreach (array_unique($affectedTripIds) as $tripId) {
                $trip = Trip::find($tripId);
                $trip?->removeEmptyStops();
                $trip?->refreshTotals();
            }
        });

        return response()->json(['data' => new InvoiceResource($invoice->fresh()->load('jobs'))]);
    }
}

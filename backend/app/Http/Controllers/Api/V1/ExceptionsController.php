<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DeliveryJobResource;
use App\Models\DeliveryJob;
use App\Models\ProductReturn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExceptionsController extends Controller
{
    /**
     * Failed / partial delivery jobs needing follow-up. A failed attempt is immediately superseded by a
     * new one and becomes RESCHEDULED, so those attempts are listed too — otherwise failures would vanish.
     */
    public function jobs(Request $request): JsonResponse
    {
        $q = DeliveryJob::query()
            ->whereIn('status', [JobStatus::FAILED->value, JobStatus::PARTIAL->value, JobStatus::RESCHEDULED->value])
            ->with(['invoice.customer', 'invoice.address.zone', 'stop.trip.driver', 'result.stop.trip.driver', 'returns.product'])
            ->latest('id');

        if ($type = $request->query('type')) {
            $q->where('delivery_type', $type);
        }
        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }
        if ($from = $request->query('date_from')) {
            $q->whereDate('scheduled_date', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $q->whereDate('scheduled_date', '<=', $to);
        }
        if ($search = $request->query('search')) {
            $q->whereHas('invoice', fn ($i) => $i->where('invoice_no', 'like', "%{$search}%"));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $paginator = $q->paginate($perPage);

        // A rescheduled attempt is detached from its stop; show the trip/proof of the stop where it failed.
        $paginator->getCollection()->each(function (DeliveryJob $job): void {
            if ($job->stop === null && $job->result?->stop !== null) {
                $job->setRelation('stop', $job->result->stop);
            }
        });

        return DeliveryJobResource::collection($paginator)->response();
    }

    /** Product returns with reasons (incl. temperature issues). */
    public function returns(Request $request): JsonResponse
    {
        $q = ProductReturn::query()
            ->with(['product', 'job.invoice.customer', 'job.stop.trip.driver'])
            ->latest('id');

        if ($reason = $request->query('reason')) {
            $q->where('reason', $reason);
        }
        if ($productId = $request->query('product_id')) {
            $q->where('product_id', $productId);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $paginator = $q->paginate($perPage);

        $data = $paginator->getCollection()->map(fn ($r) => [
            'id' => $r->id,
            'delivery_job_id' => $r->delivery_job_id,
            'invoice_no' => $r->job?->invoice?->invoice_no,
            'customer_name' => $r->job?->invoice?->customer?->name,
            'product_id' => $r->product_id,
            'product_name' => $r->product?->name,
            'item_code' => $r->product?->item_code,
            'qty' => (float) $r->qty,
            'reason' => $r->reason?->value ?? $r->reason,
            'photo_path' => $r->photo_path,
            'photo_url' => $r->photo_path ? asset('storage/'.$r->photo_path) : null,
            'credit_note_no' => $r->credit_note_no,
            'created_at' => $r->created_at,
        ]);

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}

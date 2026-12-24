<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DeliveryJobResource;
use App\Models\DeliveryJob;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeliveryBoardController extends Controller
{
    /**
     * Board for a date: three lanes (F/C/N), each grouped by job status.
     * Filter by zone_id and/or delivery type.
     */
    public function board(Request $request): JsonResponse
    {
        $date = $request->query('date') ?: BusinessTime::today()->toDateString();

        $q = DeliveryJob::query()
            ->whereDate('scheduled_date', $date)
            ->whereNotIn('status', [JobStatus::CANCELLED->value])
            ->with([
                'invoice.customer',
                'invoice.address.zone',
                'stop.trip.driver',
                'stop.trip.truck',
            ])
            ->orderBy('id');

        if ($type = $request->query('type')) {
            $q->where('delivery_type', $type);
        }
        if ($zoneId = $request->query('zone_id')) {
            $q->whereHas('invoice.address', fn ($a) => $a->where('zone_id', $zoneId));
        }

        $jobs = $q->get();
        $lanes = [];
        foreach (DeliveryType::cases() as $type) {
            $byStatus = [];
            foreach (JobStatus::cases() as $status) {
                $byStatus[$status->value] = DeliveryJobResource::collection(
                    $jobs->where('delivery_type', $type)->where('status', $status)->values()
                )->resolve();
            }
            $lanes[$type->value] = $byStatus;
        }

        return response()->json(['data' => [
            'date' => $date,
            'lanes' => $lanes,
        ]]);
    }

    /** Paginated delivery jobs with filters (date range, type, status, zone, search). */
    public function jobs(Request $request): JsonResponse
    {
        $q = DeliveryJob::query()
            ->with(['invoice.customer', 'invoice.address.zone', 'stop.trip.truck', 'stop.trip.driver'])
            ->latest('id');

        if ($date = $request->query('date')) {
            $q->whereDate('scheduled_date', $date);
        }
        if ($from = $request->query('date_from')) {
            $q->whereDate('scheduled_date', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $q->whereDate('scheduled_date', '<=', $to);
        }
        if ($type = $request->query('type')) {
            $q->where('delivery_type', $type);
        }
        if ($status = $request->query('status')) {
            $q->whereIn('status', explode(',', $status));
        }
        if ($zoneId = $request->query('zone_id')) {
            $q->whereHas('invoice.address', fn ($a) => $a->where('zone_id', $zoneId));
        }
        if ($tripId = $request->query('trip_id')) {
            $q->whereHas('stop', fn ($s) => $s->where('trip_id', $tripId));
        }
        if ($search = $request->query('search')) {
            $q->whereHas('invoice', fn ($i) => $i->whereLike('invoice_no', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->whereLike('name', "%{$search}%")));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return DeliveryJobResource::collection($q->paginate($perPage))->response();
    }
}

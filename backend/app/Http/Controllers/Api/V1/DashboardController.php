<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Enums\JobStatus;
use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\CashCollection;
use App\Models\DeliveryJob;
use App\Models\Invoice;
use App\Models\Trip;
use App\Models\TripStop;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Today's operating picture: jobs by type × status, trips, failures, returns, cash. */
    public function summary(Request $request): JsonResponse
    {
        $date = $request->query('date') ?: BusinessTime::today()->toDateString();

        $jobs = DeliveryJob::query()
            ->whereDate('scheduled_date', $date)
            ->selectRaw('delivery_type, status, COUNT(*) AS c')
            ->groupBy('delivery_type', 'status')
            ->toBase()
            ->get()
            ->groupBy(fn ($r) => $r->delivery_type)
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($r) => [$r->status => (int) $r->c])->all())
            ->all();

        $trips = Trip::query()
            ->whereDate('trip_date', $date)
            ->selectRaw('status, COUNT(*) AS c')
            ->groupBy('status')
            ->pluck('c', 'status')
            ->map(fn ($c) => (int) $c)
            ->all();

        $completedTripIdsWithoutHandover = Trip::query()
            ->where('status', TripStatus::COMPLETED->value)
            ->whereDoesntHave('cashHandover')
            ->pluck('id');

        $cashToReconcile = CashCollection::query()
            ->whereHas('stop.trip', fn ($q) => $q->whereIn('id', $completedTripIdsWithoutHandover))
            ->sum('amount');

        $roles = $request->user()->getRoleNames();

        return response()->json(['data' => [
            'date' => $date,
            'jobs_by_type_status' => $jobs,
            'trips_by_status' => $trips,
            'failed_stops_today' => TripStop::query()
                ->where('status', StopStatus::FAILED->value)
                ->whereHas('trip', fn ($q) => $q->whereDate('trip_date', $date))
                ->count(),
            'unassigned_jobs' => DeliveryJob::query()
                ->where('status', JobStatus::UNASSIGNED->value)
                ->whereDate('scheduled_date', '>=', BusinessTime::today()->toDateString())
                ->count(),
            'unreturned_invoices' => Invoice::query()
                ->whereIn('status', [InvoiceStatus::DELIVERED->value, InvoiceStatus::PARTIAL->value])
                ->whereDoesntHave('invoiceReturn')
                ->count(),
            'trips_on_road' => Trip::query()->where('status', TripStatus::ON_ROAD->value)->count(),
            'cash_to_reconcile' => [
                'trips' => $completedTripIdsWithoutHandover->count(),
                'amount' => (float) $cashToReconcile,
            ],
            'open_alerts_for_me' => Alert::query()
                ->whereNull('resolved_at')
                ->where(function ($q) use ($request, $roles) {
                    $q->where('recipient_user_id', $request->user()->id)
                        ->orWhereIn('recipient_role', $roles);
                })
                ->count(),
        ]]);
    }
}

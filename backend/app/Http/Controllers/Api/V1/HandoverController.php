<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConfirmHandoverRequest;
use App\Http\Resources\TripResource;
use App\Models\CashCollection;
use App\Models\DeliveryJob;
use App\Models\DriverCashHandover;
use App\Models\Invoice;
use App\Models\Trip;
use App\Services\Alerts\AlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HandoverController extends Controller
{
    public function __construct(private readonly AlertService $alerts) {}

    /** Per-trip expected vs received cash and invoice-return progress. */
    public function index(Request $request): JsonResponse
    {
        $q = Trip::query()
            ->whereIn('status', [TripStatus::COMPLETED->value, TripStatus::CLOSED->value])
            ->with(['truck', 'driver.user', 'cashHandover'])
            ->latest('id');

        if ($date = $request->query('date')) {
            $q->whereDate('trip_date', $date);
        }
        if ($driverId = $request->query('driver_id')) {
            $q->where('driver_id', $driverId);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $paginator = $q->paginate($perPage);

        $data = $paginator->getCollection()->map(function (Trip $trip) {
            $expected = (float) CashCollection::query()
                ->whereHas('stop', fn ($s) => $s->where('trip_id', $trip->id))
                ->sum('amount');

            $invoiceIds = DeliveryJob::query()
                ->whereHas('stop', fn ($s) => $s->where('trip_id', $trip->id))
                ->distinct()
                ->pluck('invoice_id');

            $invoicesReturned = Invoice::query()
                ->whereIn('id', $invoiceIds)
                ->whereHas('invoiceReturn')
                ->count();

            return (new TripResource($trip))->resolve() + [
                'expected_cash' => $expected,
                'invoices_expected' => $invoiceIds->count(),
                'invoices_returned' => $invoicesReturned,
            ];
        });

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /** Confirm the cash handed back by a driver; closes the trip. Differences alert management. */
    public function confirm(ConfirmHandoverRequest $request, Trip $trip): JsonResponse
    {
        if ($trip->status !== TripStatus::COMPLETED && $trip->status !== TripStatus::CLOSED) {
            throw new BusinessRuleException(
                "Trip in status {$trip->status->value} cannot be handed over yet.", 'TRIP_NOT_COMPLETED');
        }

        $handover = DB::transaction(function () use ($request, $trip) {
            $expected = (float) CashCollection::query()
                ->whereHas('stop', fn ($s) => $s->where('trip_id', $trip->id))
                ->sum('amount');

            $handover = DriverCashHandover::updateOrCreate(
                ['trip_id' => $trip->id],
                [
                    'expected_amount' => $expected,
                    'received_amount' => (float) $request->validated()['received_amount'],
                    'received_by' => $request->user()->id,
                    'received_at' => now(),
                    'note' => $request->validated()['note'] ?? null,
                ],
            );
            $handover->refresh(); // load the generated "difference" column

            if ((float) $handover->difference !== 0.0) {
                $this->alerts->raise(
                    AlertService::CASH_DIFFERENCE,
                    sprintf('Cash difference on trip %s: expected %s, received %s (difference %s).',
                        $trip->trip_no, $handover->expected_amount, $handover->received_amount, $handover->difference),
                    entity: $trip,
                    roles: [Role::MANAGEMENT, Role::ACCOUNTING],
                );
            }

            $trip->status = TripStatus::CLOSED;
            $trip->save();

            return $handover;
        });

        return response()->json(['data' => [
            'trip' => new TripResource($trip->fresh()->load(['truck', 'driver', 'cashHandover'])),
            'handover' => [
                'expected_amount' => (float) $handover->expected_amount,
                'received_amount' => (float) $handover->received_amount,
                'difference' => (float) $handover->difference,
                'received_by' => $handover->received_by,
                'received_at' => $handover->received_at,
            ],
        ]]);
    }
}

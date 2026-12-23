<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MoveJobRequest;
use App\Http\Requests\Api\V1\PlanTripsRequest;
use App\Http\Resources\TripResource;
use App\Models\DeliveryJob;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\TripStop;
use App\Models\Truck;
use App\Services\Alerts\AlertService;
use App\Services\Delivery\InvoiceStatusResolver;
use App\Services\Delivery\LoadingCompatibility;
use App\Services\Delivery\TripPlanningService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TripController extends Controller
{
    public function __construct(
        private readonly LoadingCompatibility $compatibility,
        private readonly AlertService $alerts,
        private readonly InvoiceStatusResolver $resolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $q = Trip::query()->with(['truck', 'driver'])->withCount('stops')->latest('id');

        if ($date = $request->query('date')) {
            $q->whereDate('trip_date', $date);
        }
        if ($from = $request->query('date_from')) {
            $q->whereDate('trip_date', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $q->whereDate('trip_date', '<=', $to);
        }
        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }
        if ($type = $request->query('type')) {
            $q->where('delivery_type', $type);
        }
        if ($driverId = $request->query('driver_id')) {
            $q->where('driver_id', $driverId);
        }
        if ($truckId = $request->query('truck_id')) {
            $q->where('truck_id', $truckId);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return TripResource::collection($q->paginate($perPage))->response();
    }

    public function show(Trip $trip): JsonResponse
    {
        Gate::authorize('view', $trip);

        return response()->json(['data' => new TripResource($trip->load($this->detailRelations()))]);
    }

    /** Run the planning engine for a date (synchronously, so the dispatcher sees the result). */
    public function plan(PlanTripsRequest $request, TripPlanningService $planner): JsonResponse
    {
        $trips = $planner->planForDate(
            $request->validated()['date'],
            isset($request->validated()['type']) ? DeliveryType::tryFrom($request->validated()['type']) : null,
        );

        foreach ($trips as $trip) {
            $trip->load(['truck', 'driver'])->loadCount('stops');
        }

        return response()->json(['data' => TripResource::collection($trips)], 201);
    }

    /** Change truck/driver/notes on a PLANNED trip. */
    public function update(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('update', $trip);

        $data = $request->validate([
            'truck_id' => ['nullable', 'integer', 'exists:trucks,id'],
            'driver_id' => ['nullable', 'integer', 'exists:drivers,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $trip->status->isEditable()) {
            throw new BusinessRuleException(__('idms.trip_not_editable'), 'TRIP_NOT_EDITABLE');
        }

        if (! empty($data['truck_id']) && (int) $data['truck_id'] !== (int) $trip->truck_id) {
            $truck = Truck::findOrFail($data['truck_id']);
            $this->compatibility->assertCanLoad($trip->delivery_type, $truck->truck_type, "trip {$trip->trip_no}");
            $this->assertCapacity($trip, $truck, 0, 0);
        }

        $this->assertDriverMatchesTruck(
            array_key_exists('driver_id', $data) ? $data['driver_id'] : $trip->driver_id,
            ! empty($data['truck_id']) ? Truck::find($data['truck_id']) : $trip->truck,
        );

        $trip->update($data);

        return response()->json(['data' => new TripResource($trip->fresh()->load(['truck', 'driver']))]);
    }

    /**
     * Move one delivery job from a stop on this trip to another trip (drag-and-drop).
     * Body: job_id, to_trip_id, to_stop_id? (same address stop; created when omitted).
     */
    public function moveJob(MoveJobRequest $request, Trip $trip, TripStop $stop): JsonResponse
    {
        abort_unless((int) $stop->trip_id === $trip->id, 404);

        $job = DeliveryJob::findOrFail($request->validated()['job_id']);
        abort_unless((int) $job->trip_stop_id === $stop->id, 404);
        $this->assertEditable($trip);

        $targetTrip = Trip::findOrFail($request->validated()['to_trip_id']);
        $this->assertEditable($targetTrip);
        $this->assertSameDate($trip, $targetTrip);
        $this->compatibility->assertCanLoad($job->delivery_type, $targetTrip->truck->truck_type, "move job {$job->id}");

        $result = DB::transaction(function () use ($job, $stop, $trip, $targetTrip, $request) {
            $job = DeliveryJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
            $sourceTrip = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $targetTrip = Trip::whereKey($targetTrip->id)->lockForUpdate()->firstOrFail();
            $targetTruck = $targetTrip->truck;

            if ($targetTrip->id !== $sourceTrip->id) {
                $this->assertCapacity($targetTrip, $targetTruck, (float) $job->total_cartons, (float) $job->total_kg);
            }

            $invoice = $job->invoice()->first();
            $addressId = (int) ($invoice?->customer_address_id ?? 0);

            $targetStop = null;
            if (! empty($request->validated()['to_stop_id'])) {
                $targetStop = TripStop::whereKey($request->validated()['to_stop_id'])->firstOrFail();
                abort_unless((int) $targetStop->trip_id === $targetTrip->id, 422,
                );
                if ((int) $targetStop->customer_address_id !== $addressId) {
                    throw new BusinessRuleException('Target stop is a different delivery address.', 'ADDRESS_MISMATCH');
                }
            } else {
                $targetStop = $targetTrip->stops()
                    ->where('customer_address_id', $addressId)
                    ->first();
                if ($targetStop === null) {
                    $targetStop = TripStop::create([
                        'trip_id' => $targetTrip->id,
                        'stop_sequence' => (int) $targetTrip->stops()->max('stop_sequence') + 1,
                        'customer_id' => $invoice->customer_id,
                        'customer_address_id' => $addressId,
                        'status' => StopStatus::PENDING,
                    ]);
                }
            }

            $job->withStatusNote("Moved from trip {$sourceTrip->trip_no} to trip {$targetTrip->trip_no}.");
            $job->trip_stop_id = $targetStop->id;
            $job->save();

            $this->cleanupStopIfEmpty($stop->refresh(), $sourceTrip);
            $sourceTrip->refreshTotals();
            if ($targetTrip->id !== $sourceTrip->id) {
                $targetTrip->refreshTotals();
            }
            if ($invoice) {
                $this->resolver->refresh($invoice);
            }

            return [$sourceTrip, $targetTrip];
        });

        [$source, $target] = $result;

        return response()->json(['data' => [
            'source_trip' => new TripResource($source->fresh()->load($this->detailRelations())),
            'target_trip' => new TripResource($target->fresh()->load($this->detailRelations())),
        ]]);
    }

    /**
     * Move a whole stop (all its jobs) to another PLANNED trip. Body: to_trip_id.
     */
    public function moveStop(Request $request, Trip $trip, TripStop $stop): JsonResponse
    {
        abort_unless((int) $stop->trip_id === $trip->id, 404);
        $this->assertEditable($trip);

        $data = $request->validate([
            'to_trip_id' => ['required', 'integer', 'exists:trips,id'],
        ]);
        $targetTrip = Trip::findOrFail($data['to_trip_id']);
        $this->assertEditable($targetTrip);
        $this->assertSameDate($trip, $targetTrip);

        $cartons = (float) $stop->jobs->sum(fn ($j) => (float) $j->total_cartons);
        $kg = (float) $stop->jobs->sum(fn ($j) => (float) $j->total_kg);
        $this->compatibility->assertCanLoad($trip->delivery_type, $targetTrip->truck->truck_type, "move stop {$stop->id}");
        if ($targetTrip->id !== $trip->id) {
            $this->assertCapacity($targetTrip, $targetTrip->truck, $cartons, $kg);
        }

        $result = DB::transaction(function () use ($stop, $trip, $targetTrip) {
            $stop = TripStop::whereKey($stop->id)->lockForUpdate()->firstOrFail();
            $sourceTrip = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $targetTrip = Trip::whereKey($targetTrip->id)->lockForUpdate()->firstOrFail();

            if ($targetTrip->id === $sourceTrip->id) {
                return [$sourceTrip, $targetTrip];
            }

            $stop->trip_id = $targetTrip->id;
            $stop->stop_sequence = (int) $targetTrip->stops()->max('stop_sequence') + 1;
            $stop->save();

            $sourceTrip->resequenceStops();
            $sourceTrip->refreshTotals();
            $targetTrip->refreshTotals();

            return [$sourceTrip, $targetTrip];
        });

        [$source, $target] = $result;

        return response()->json(['data' => [
            'source_trip' => new TripResource($source->fresh()->load($this->detailRelations())),
            'target_trip' => new TripResource($target->fresh()->load($this->detailRelations())),
        ]]);
    }

    /** Approve a PLANNED trip: generates pick/loading lists (on demand) and notifies the driver. */
    public function approve(Trip $trip): JsonResponse
    {
        Gate::authorize('update', $trip);

        if ($trip->status !== TripStatus::PLANNED) {
            throw new BusinessRuleException(__('idms.trip_not_editable'), 'TRIP_NOT_EDITABLE');
        }

        $trip->withStatusNote('Approved by dispatcher.');
        $trip->status = TripStatus::APPROVED;
        $trip->approved_by = auth()->id();
        $trip->approved_at = now();
        $trip->save();

        $driver = $trip->driver()->with('user')->first();
        $this->alerts->raise(
            AlertService::TRIP_APPROVED,
            sprintf('Trip %s approved for %s (%s): %d stops, %s cartons. Plate %s.',
                $trip->trip_no, $trip->trip_date?->format('Y-m-d'), $trip->delivery_type->value,
                $trip->stops()->count(), rtrim(rtrim(number_format((float) $trip->planned_cartons, 3), '0'), '.'),
                $trip->truck?->plate_no ?? '—'),
            entity: $trip,
            userIds: $driver?->user_id ? [(int) $driver->user_id] : [],
            extraTelegramChatIds: array_filter([$driver?->telegram_chat_id]),
        );

        return response()->json(['data' => new TripResource($trip->fresh()->load($this->detailRelations()))]);
    }

    /** Warehouse: mark all assigned jobs PICKED (trip → LOADING). */
    public function picked(Trip $trip): JsonResponse
    {
        abort_unless(auth()->user()->can('warehouse.manage'), 403);

        if (! in_array($trip->status, [TripStatus::APPROVED, TripStatus::LOADING], true)) {
            throw new BusinessRuleException(
                "Trip in status {$trip->status->value} cannot be picked; it must be approved first.", 'TRIP_NOT_APPROVED');
        }

        DB::transaction(function () use ($trip) {
            foreach ($trip->jobs()->where('delivery_jobs.status', JobStatus::ASSIGNED->value)->get() as $job) {
                $job->status = JobStatus::PICKED;
                $job->save();
            }
            if ($trip->status === TripStatus::APPROVED) {
                $trip->status = TripStatus::LOADING;
                $trip->save();
            }
        });

        return response()->json(['data' => new TripResource($trip->fresh()->load($this->detailRelations()))]);
    }

    /** Warehouse: mark picked jobs LOADED. */
    public function loaded(Trip $trip): JsonResponse
    {
        abort_unless(auth()->user()->can('warehouse.manage'), 403);

        if ($trip->status !== TripStatus::LOADING) {
            throw new BusinessRuleException(
                "Trip in status {$trip->status->value} cannot be loaded; mark it picked first.", 'TRIP_NOT_LOADING');
        }

        $notPicked = $trip->jobs()
            ->whereNotIn('delivery_jobs.status', [JobStatus::PICKED->value, JobStatus::LOADED->value])
            ->exists();
        if ($notPicked) {
            throw new BusinessRuleException('All jobs must be PICKED before loading.', 'NOT_PICKED');
        }

        foreach ($trip->jobs()->where('delivery_jobs.status', JobStatus::PICKED->value)->get() as $job) {
            $job->status = JobStatus::LOADED;
            $job->save();
        }

        return response()->json(['data' => new TripResource($trip->fresh()->load($this->detailRelations()))]);
    }

    /** Cancel a PLANNED/APPROVED trip; its jobs return to the plannable pool. */
    public function cancel(Trip $trip): JsonResponse
    {
        Gate::authorize('update', $trip);

        if (! in_array($trip->status, [TripStatus::PLANNED, TripStatus::APPROVED], true)) {
            throw new BusinessRuleException(__('idms.trip_not_editable'), 'TRIP_NOT_EDITABLE');
        }

        DB::transaction(function () use ($trip) {
            foreach ($trip->jobs()->get() as $job) {
                if (in_array($job->status, [JobStatus::ASSIGNED, JobStatus::PICKED, JobStatus::LOADED], true)) {
                    $job->trip_stop_id = null;
                    $job->status = JobStatus::SCHEDULED;
                    $job->save();
                }
            }
            $trip->stops()->delete();
            $trip->status = TripStatus::CANCELLED;
            $trip->save();
        });

        return response()->json(['data' => new TripResource($trip->fresh())]);
    }

    // ---- Printable documents --------------------------------------------------

    public function pickList(Trip $trip)
    {
        Gate::authorize('view', $trip);
        $trip->load($this->documentRelations());

        return Pdf::loadView('pdf.pick-list', ['trip' => $trip])
            ->download("pick-list-{$trip->trip_no}.pdf");
    }

    public function tripSheet(Trip $trip)
    {
        Gate::authorize('view', $trip);
        $trip->load($this->documentRelations());

        return Pdf::loadView('pdf.trip-sheet', ['trip' => $trip])
            ->download("trip-sheet-{$trip->trip_no}.pdf");
    }

    public function loadingList(Trip $trip)
    {
        Gate::authorize('view', $trip);
        $trip->load($this->documentRelations());

        return Pdf::loadView('pdf.loading-list', ['trip' => $trip])
            ->download("loading-list-{$trip->trip_no}.pdf");
    }

    // ---- Helpers ---------------------------------------------------------------

    /** Jobs keep their scheduled date, so they may only move between trips of the same day. */
    private function assertSameDate(Trip $from, Trip $to): void
    {
        if ($from->trip_date?->toDateString() !== $to->trip_date?->toDateString()) {
            throw new BusinessRuleException(
                "Trip {$to->trip_no} is on a different date; move jobs only between trips of the same day.", 'TRIP_DATE_MISMATCH');
        }
    }

    private function assertEditable(Trip $trip): void
    {
        if (! $trip->status->isEditable()) {
            throw new BusinessRuleException(__('idms.trip_not_editable'), 'TRIP_NOT_EDITABLE');
        }
    }

    /** A typed driver (Dry / Frozen / Chill) may only drive a truck of the same type. */
    private function assertDriverMatchesTruck(?int $driverId, ?Truck $truck): void
    {
        if ($driverId === null || $truck === null) {
            return;
        }
        $driver = Driver::find($driverId);
        if ($driver !== null && ! $driver->canDrive($truck->truck_type)) {
            throw new BusinessRuleException(__('idms.driver_type_mismatch', [
                'driver' => $driver->name,
                'driver_type' => $driver->driver_type->label(),
                'truck_type' => $truck->truck_type->label(),
            ]), 'DRIVER_TYPE_MISMATCH');
        }
    }

    private function assertCapacity(Trip $trip, ?Truck $truck, float $addCartons, float $addKg): void
    {
        if ($truck === null) {
            return;
        }
        $cartons = (float) $trip->planned_cartons + $addCartons;
        $kg = (float) $trip->planned_kg + $addKg;
        if ((float) $truck->capacity_cartons > 0 && $cartons > (float) $truck->capacity_cartons) {
            throw new BusinessRuleException(
                "Trip {$trip->trip_no} would exceed truck capacity ({$cartons} > {$truck->capacity_cartons} cartons).",
                'CAPACITY_EXCEEDED');
        }
        if ((float) $truck->capacity_kg > 0 && $kg > (float) $truck->capacity_kg) {
            throw new BusinessRuleException(
                "Trip {$trip->trip_no} would exceed truck capacity ({$kg} > {$truck->capacity_kg} kg).",
                'CAPACITY_EXCEEDED');
        }
    }

    private function cleanupStopIfEmpty(TripStop $stop, Trip $trip): void
    {
        if ($stop->jobs()->doesntExist()) {
            $stop->delete();
            $trip->resequenceStops();
        }
    }

    private function detailRelations(): array
    {
        return [
            'truck.defaultDriver',
            'driver.user',
            'stops.customer',
            'stops.address.zone',
            'stops.jobs.invoice.customer',
            'stops.jobs.invoice.lines.product',
            'stops.jobs.result',
            'stops.results',
            'stops.cashCollections',
            'cashHandover',
        ];
    }

    private function documentRelations(): array
    {
        return [
            'truck',
            'driver.user',
            'stops.customer',
            'stops.address.zone',
            'stops.jobs.invoice.customer',
            'stops.jobs.invoice.lines.product',
        ];
    }
}

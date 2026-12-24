<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\JobStatus;
use App\Enums\PaymentMethod;
use App\Enums\ReturnReason;
use App\Enums\Role;
use App\Enums\StopJobResult;
use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DriverCompleteStopRequest;
use App\Http\Resources\TripResource;
use App\Http\Resources\TripStopResource;
use App\Models\CashCollection;
use App\Models\DeliveryJob;
use App\Models\Driver;
use App\Models\IdempotencyKey;
use App\Models\ProductReturn;
use App\Models\StopJobResult as StopJobResultModel;
use App\Models\Trip;
use App\Models\TripLocation;
use App\Models\TripStop;
use App\Services\Alerts\AlertService;
use App\Services\Delivery\InvoiceStatusResolver;
use App\Services\Delivery\RescheduleService;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DriverTripController extends Controller
{
    public function __construct(
        private readonly RescheduleService $rescheduler,
        private readonly InvoiceStatusResolver $resolver,
        private readonly AlertService $alerts,
    ) {}

    /** Today's trips for the signed-in driver. */
    public function today(Request $request): JsonResponse
    {
        $driver = $this->driverFor($request);

        $trips = Trip::query()
            ->where('driver_id', $driver->id)
            ->whereDate('trip_date', BusinessTime::today()->toDateString())
            ->with([
                'truck',
                'stops.customer',
                'stops.address.zone',
                'stops.jobs.invoice.customer',
                'stops.jobs.invoice.lines.product',
                'stops.results',
                'stops.cashCollections',
            ])
            ->orderBy('id')
            ->get();

        return TripResource::collection($trips)->response();
    }

    public function show(Request $request, Trip $trip): JsonResponse
    {
        $this->driverFor($request);
        Gate::authorize('view', $trip);

        return response()->json(['data' => new TripResource($trip->load([
            'truck',
            'stops.customer',
            'stops.address.zone',
            'stops.jobs.invoice.customer',
            'stops.jobs.invoice.lines.product',
            'stops.results',
            'stops.cashCollections',
        ]))]);
    }

    /** Start the trip: records temperature at loading (F/C), jobs → OUT_FOR_DELIVERY. */
    public function start(Request $request, Trip $trip): JsonResponse
    {
        $this->driverFor($request);
        Gate::authorize('view', $trip);

        $data = $request->validate([
            'temp_at_loading' => ['nullable', 'numeric', 'between:-40,40'],
        ]);

        if (! in_array($trip->status, [TripStatus::APPROVED, TripStatus::LOADING], true)) {
            throw new BusinessRuleException("Trip in status {$trip->status->value} cannot be started.", 'TRIP_NOT_STARTABLE');
        }

        DB::transaction(function () use ($trip, $data) {
            $trip->temp_at_loading = $data['temp_at_loading'] ?? null;
            $trip->started_at = now();
            $trip->status = TripStatus::ON_ROAD;
            $trip->save();

            foreach ($trip->jobs()->whereIn('delivery_jobs.status', [JobStatus::ASSIGNED->value, JobStatus::PICKED->value, JobStatus::LOADED->value])->get() as $job) {
                $job->status = JobStatus::OUT_FOR_DELIVERY;
                $job->save();
            }
        });

        return response()->json(['data' => new TripResource($trip->fresh()->load(['truck', 'stops.jobs']))]);
    }

    /**
     * Live position from the driver app (sent about once a minute while the trip is on the road).
     * Positions for trips that are not on the road are ignored, so a late send never fails the app.
     */
    public function location(Request $request, Trip $trip): JsonResponse
    {
        $this->driverFor($request);
        Gate::authorize('view', $trip);

        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        if ($trip->status !== TripStatus::ON_ROAD) {
            return response()->json(['data' => ['recorded' => false]]);
        }

        TripLocation::record($trip, (float) $data['lat'], (float) $data['lng'], isset($data['accuracy']) ? (float) $data['accuracy'] : null);

        return response()->json(['data' => ['recorded' => true]]);
    }

    /** Mark a stop arrived, recording GPS + time. */
    public function arrive(Request $request, TripStop $stop): JsonResponse
    {
        Gate::authorize('view', $stop->trip);

        $data = $request->validate([
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $this->assertTripOnRoad($stop->trip);

        if ($stop->status === StopStatus::PENDING) {
            $stop->status = StopStatus::ARRIVED;
            $stop->arrived_at = now();
            $stop->gps_lat = $data['gps_lat'] ?? $stop->gps_lat;
            $stop->gps_lng = $data['gps_lng'] ?? $stop->gps_lng;
            $stop->save();
        }
        if (isset($data['gps_lat'], $data['gps_lng'])) {
            TripLocation::record($stop->trip, (float) $data['gps_lat'], (float) $data['gps_lng']);
        }

        return response()->json(['data' => new TripStopResource($stop->fresh()->load('jobs'))]);
    }

    /**
     * Complete a stop with per-job results, photos, signature and COD cash.
     * Retries with the same Idempotency-Key return the stored response (offline-safe).
     */
    public function complete(DriverCompleteStopRequest $request, TripStop $stop): JsonResponse
    {
        Gate::authorize('view', $stop->trip);
        $user = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');

        if ($idempotencyKey) {
            $existing = IdempotencyKey::query()
                ->where('key', $idempotencyKey)
                ->where('user_id', $user->id)
                ->first();
            if ($existing) {
                return response()->json(json_decode((string) $existing->response_json, true), (int) $existing->response_code);
            }
        }

        $body = DB::transaction(function () use ($request, $stop, $user, $idempotencyKey) {
            $stop = TripStop::whereKey($stop->id)->lockForUpdate()->firstOrFail();
            $trip = Trip::whereKey($stop->trip_id)->lockForUpdate()->firstOrFail();

            if (in_array($stop->status, [StopStatus::DONE, StopStatus::FAILED], true)) {
                return ['data' => new TripStopResource($stop->load(['jobs.invoice.customer', 'results', 'cashCollections']))];
            }

            $this->assertTripOnRoad($trip);

            $resultItems = (array) $request->input('results', []);
            $stopJobIds = $stop->jobs()->pluck('id')->map(fn ($id) => (int) $id);
            $missingJobIds = $stopJobIds->diff(collect($resultItems)->pluck('job_id')->map(fn ($id) => (int) $id));
            if ($missingJobIds->isNotEmpty()) {
                throw new BusinessRuleException(
                    'Record a result for every job on this stop (missing job '.$missingJobIds->implode(', ').').',
                    'STOP_RESULTS_INCOMPLETE');
            }

            $stopInvoiceIds = $stop->jobs()->pluck('invoice_id')->map(fn ($id) => (int) $id);
            foreach ((array) $request->input('invoice_cash', []) as $cash) {
                if (! $stopInvoiceIds->contains((int) ($cash['invoice_id'] ?? 0))) {
                    throw new BusinessRuleException(
                        "Invoice {$cash['invoice_id']} is not delivered on this stop.", 'INVOICE_NOT_ON_STOP');
                }
            }

            $failedJobs = [];
            $invoiceIds = [];

            foreach ($resultItems as $item) {
                $job = DeliveryJob::whereKey($item['job_id'])->firstOrFail();
                if ((int) $job->trip_stop_id !== $stop->id) {
                    throw new BusinessRuleException("Job {$job->id} does not belong to this stop.", 'JOB_NOT_ON_STOP');
                }

                $result = StopJobResult::from((string) $item['result']);
                $accepted = $this->normalizeQtyItems($item['accepted_qty'] ?? null, ['accepted', 'qty', 'quantity']);
                $returned = $this->normalizeQtyItems($item['returned_qty'] ?? null, ['returned', 'qty', 'quantity']);
                $reasonRaw = strtoupper((string) ($item['return_reason'] ?? ''));
                $reason = ReturnReason::tryFrom($reasonRaw) ?? ReturnReason::OTHER;

                StopJobResultModel::create([
                    'trip_stop_id' => $stop->id,
                    'delivery_job_id' => $job->id,
                    'result' => $result,
                    'accepted_qty_json' => $accepted,
                    'returned_qty_json' => $returned,
                    'return_reason' => $returned !== [] || $reasonRaw !== '' ? $reason->value : null,
                    'recorded_by' => $user->id,
                ]);

                $job->withStatusNote("Driver result: {$result->value}.");
                $job->status = $result->toJobStatus();
                $job->save();
                $invoiceIds[] = $job->invoice_id;
                if ($job->status === JobStatus::FAILED) {
                    $failedJobs[] = $job;
                }

                foreach ($returned as $returnedItem) {
                    if ((float) $returnedItem['qty'] <= 0) {
                        continue;
                    }
                    ProductReturn::create([
                        'delivery_job_id' => $job->id,
                        'product_id' => $returnedItem['product_id'],
                        'qty' => $returnedItem['qty'],
                        'reason' => $reason,
                        'created_by' => $user->id,
                    ]);
                    if ($reason->isTemperatureIssue()) {
                        $this->alerts->raise(
                            AlertService::TEMPERATURE_RETURN,
                            sprintf('Temperature return (%s) on invoice job %d: %s unit(s) returned.', $reason->value, $job->id, $returnedItem['qty']),
                            entity: $job,
                            roles: [Role::WAREHOUSE],
                        );
                    }
                }
            }

            // COD cash (per invoice, or single-invoice fallback).
            $cashItems = (array) $request->input('invoice_cash', []);
            if ($cashItems === [] && (float) $request->input('cod_amount', 0) > 0) {
                $uniqueInvoiceIds = collect($invoiceIds)->unique()->values();
                if ($uniqueInvoiceIds->count() === 1) {
                    $cashItems = [[
                        'invoice_id' => $uniqueInvoiceIds->first(),
                        'amount' => (float) $request->input('cod_amount'),
                        'method' => $request->input('cod_method', 'CASH'),
                        'reference' => $request->input('cod_reference'),
                    ]];
                }
            }
            foreach ($cashItems as $cash) {
                CashCollection::create([
                    'trip_stop_id' => $stop->id,
                    'invoice_id' => $cash['invoice_id'],
                    'amount' => $cash['amount'],
                    'method' => PaymentMethod::tryFrom(strtoupper((string) ($cash['method'] ?? 'CASH'))) ?? PaymentMethod::CASH,
                    'reference' => $cash['reference'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $user->id,
                ]);
            }

            // Proof files.
            $photoPaths = (array) ($stop->photo_paths ?? []);
            foreach ((array) $request->file('photos', []) as $photo) {
                $photoPaths[] = $photo->store("proofs/stop-{$stop->id}", 'local');
            }
            $signaturePath = $stop->signature_path;
            if ($request->hasFile('signature')) {
                $signaturePath = $request->file('signature')->store("signatures/stop-{$stop->id}", 'local');
            }

            $stop->receiver_name = $request->input('receiver_name') ?? $stop->receiver_name;
            $stop->gps_lat = $request->input('gps_lat') ?? $stop->gps_lat;
            $stop->gps_lng = $request->input('gps_lng') ?? $stop->gps_lng;
            $stop->failure_reason = $request->input('failure_reason') ?? $stop->failure_reason;
            $stop->notes = $request->input('notes') ?? $stop->notes;
            $stop->photo_paths = $photoPaths;
            $stop->signature_path = $signaturePath;
            $stop->completed_at = now();
            $stop->status = ($failedJobs !== [] && count($failedJobs) === $stop->jobs()->count())
                ? StopStatus::FAILED
                : StopStatus::DONE;
            $stop->save();
            if ($request->filled('gps_lat') && $request->filled('gps_lng')) {
                TripLocation::record($trip, (float) $request->input('gps_lat'), (float) $request->input('gps_lng'));
            }

            // Failed jobs auto-reschedule; invoice statuses follow their jobs.
            foreach ($failedJobs as $failedJob) {
                $this->rescheduler->rescheduleFailed($failedJob);
            }
            $this->resolver->refreshMany($invoiceIds);

            if ($failedJobs !== []) {
                $salespersonId = $stop->customer?->salesperson_id;
                $this->alerts->raise(
                    AlertService::STOP_FAILED,
                    sprintf('Stop %d on trip %s failed (%s).', $stop->stop_sequence, $trip->trip_no,
                        $stop->failure_reason ?? 'see stop details'),
                    entity: $stop,
                    roles: [Role::DISPATCHER],
                    userIds: $salespersonId ? [(int) $salespersonId] : [],
                );
            }

            if ($trip->stops()->whereNotIn('status', [StopStatus::DONE->value, StopStatus::FAILED->value])->doesntExist()) {
                $trip->status = TripStatus::COMPLETED;
                $trip->completed_at = now();
                $trip->save();
            }

            $resource = new TripStopResource($stop->fresh()->load(['jobs.invoice.customer', 'results', 'cashCollections']));
            $payload = ['data' => $resource];

            if ($idempotencyKey) {
                IdempotencyKey::create([
                    'key' => $idempotencyKey,
                    'user_id' => $user->id,
                    'endpoint' => 'driver.stop.complete',
                    'response_code' => 200,
                    'response_json' => json_encode($payload),
                ]);
            }

            return $payload;
        });

        return response()->json($body);
    }

    /** Stops can only be worked once the driver has started the trip. */
    private function assertTripOnRoad(Trip $trip): void
    {
        if ($trip->status !== TripStatus::ON_ROAD) {
            throw new BusinessRuleException(
                "Start trip {$trip->trip_no} before recording stops (status {$trip->status->value}).", 'TRIP_NOT_ON_ROAD');
        }
    }

    private function driverFor(Request $request): Driver
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->first();
        abort_unless($driver !== null, 403, 'No driver profile is linked to this account.');

        return $driver;
    }

    /**
     * Normalize accepted/returned qty payloads.
     * Accepts: [{product_id, qty|accepted|returned}] or {product_id: qty}.
     *
     * @return list<array{product_id: int, qty: float}>
     */
    private function normalizeQtyItems(mixed $value, array $qtyKeys): array
    {
        if (! is_array($value) || $value === []) {
            return [];
        }

        $isList = array_is_list($value);
        if (! $isList) {
            return collect($value)
                ->map(fn ($qty, $productId) => ['product_id' => (int) $productId, 'qty' => (float) $qty])
                ->values()
                ->all();
        }

        $items = [];
        foreach ($value as $item) {
            if (! is_array($item) || ! isset($item['product_id'])) {
                continue;
            }
            $qty = 0.0;
            foreach ($qtyKeys as $key) {
                if (isset($item[$key])) {
                    $qty = (float) $item[$key];
                    break;
                }
            }
            $items[] = ['product_id' => (int) $item['product_id'], 'qty' => $qty];
        }

        return $items;
    }
}

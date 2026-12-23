<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Enums\Role;
use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Models\CustomerAddress;
use App\Models\DeliveryJob;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\TripStop;
use App\Models\Truck;
use App\Models\Zone;
use App\Services\Alerts\AlertService;
use App\Services\Settings\SettingsRepository;
use App\Support\BusinessTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Step C — plan trips for a delivery date (brief §8C).
 *
 *  1. Take all plannable jobs (SCHEDULED / UNASSIGNED) for the date, locked in a transaction.
 *  2. Group by delivery type, then zone (zone route_order).
 *  3. Merge jobs with the same customer address into one stop; order stops by receiving-window
 *     start, then nearest-neighbour distance inside the window (starting from the depot).
 *  4. Fill compatible trucks (LoadingCompatibility preference order) up to cartons / kg / max stops;
 *     overflow goes to the next truck. Leftover jobs become UNASSIGNED + dispatcher alert.
 *
 * The freezer-only rule is enforced here (assertCanLoad), in TripPolicy/move-job validation,
 * and by the PostgreSQL trigger as a final safety net.
 */
class TripPlanningService
{
    public function __construct(
        private readonly LoadingCompatibility $compatibility,
        private readonly SettingsRepository $settings,
        private readonly AlertService $alerts,
    ) {}

    /**
     * @return Collection<int, Trip> trips created (PLANNED)
     */
    public function planForDate(string $date, ?DeliveryType $type = null): Collection
    {
        return DB::transaction(function () use ($date, $type) {
            $jobs = DeliveryJob::query()
                ->whereDate('scheduled_date', $date)
                ->whereIn('status', array_map(fn (JobStatus $s) => $s->value, JobStatus::plannable()))
                ->lockForUpdate()
                ->with([
                    'invoice.customer.defaultAddress.zone',
                    'invoice.address.zone',
                ])
                ->orderBy('id')
                ->get();

            if ($type) {
                $jobs = $jobs->where('delivery_type', $type);
            }

            $created = collect();
            $tripByTruck = $this->existingPlannedTrips($date);
            $unassigned = [];

            foreach ($jobs->groupBy(fn (DeliveryJob $j) => $j->delivery_type->value) as $typeValue => $typeJobs) {
                $deliveryType = DeliveryType::from($typeValue);
                [$stops, $noZone] = $this->buildStops($typeJobs);
                $unassigned = [...$unassigned, ...$noZone];

                $trucks = $this->candidateTrucks($deliveryType);
                $truckIndex = 0;

                // Stops stay in zone route order, but one truck may serve several zones
                // in sequence until it is full; overflow continues on the next truck.
                $flatStops = collect($stops)->flatten(1)->all();
                foreach ($flatStops as $stop) {
                    $truck = $trucks[$truckIndex] ?? null;
                    if ($truck === null) {
                        $unassigned = [...$unassigned, ...$stop['jobs']];

                        continue;
                    }
                    if (! $this->fits($truck, $stop, $tripByTruck[$truck->id] ?? null)) {
                        $truckIndex++;
                        $truck = $trucks[$truckIndex] ?? null;
                        if ($truck === null) {
                            $unassigned = [...$unassigned, ...$stop['jobs']];

                            continue;
                        }
                        // A stop bigger than an empty truck is still loaded (dispatcher sees the
                        // over-capacity bar); a stop never splits across trips.
                    }
                    $this->attachStop($tripByTruck, $created, $deliveryType, $date, $truck, $stop);
                }
            }

            foreach ($unassigned as $job) {
                $job->status = JobStatus::UNASSIGNED;
                $job->trip_stop_id = null;
                $job->save();
            }

            if ($unassigned !== []) {
                $this->alerts->raise(
                    AlertService::JOBS_UNASSIGNED,
                    sprintf('%d delivery job(s) for %s have no truck capacity and are UNASSIGNED.', count($unassigned), $date),
                    roles: [Role::DISPATCHER],
                );
            }

            return $created->values();
        });
    }

    /**
     * Plan every date that currently has plannable jobs (today−3d … today+7d).
     * Used by the scheduler command and the dispatcher's "Plan now" for upcoming dates.
     *
     * @return Collection<int, Trip>
     */
    public function planUpcoming(?DeliveryType $type = null): Collection
    {
        $from = BusinessTime::today()->subDays(3)->toDateString();
        $to = BusinessTime::today()->addDays(7)->toDateString();

        $dates = DeliveryJob::query()
            ->whereBetween('scheduled_date', [$from, $to])
            ->whereIn('status', array_map(fn (JobStatus $s) => $s->value, JobStatus::plannable()))
            ->distinct()
            ->orderBy('scheduled_date')
            ->pluck('scheduled_date')
            ->map(fn ($d) => BusinessTime::date($d)->toDateString())
            ->unique()
            ->values();

        $trips = collect();
        foreach ($dates as $date) {
            $trips = $trips->concat($this->planForDate($date, $type));
        }

        return $trips;
    }

    /**
     * Group jobs into ordered stops per zone.
     *
     * @return array{0: list<list<array>>, 1: list<DeliveryJob>} [stops grouped by zone in route order, jobs without zone/address]
     */
    private function buildStops(Collection $jobs): array
    {
        $zoneOrder = Zone::query()->pluck('route_order', 'id')->all();
        $byZone = [];
        $noZone = [];

        foreach ($jobs as $job) {
            $address = $job->invoice?->address ?? $job->invoice?->customer?->defaultAddress;
            if ($address === null || $address->zone_id === null) {
                $noZone[] = $job;

                continue;
            }

            $zoneId = (int) $address->zone_id;
            $key = (int) $address->id;
            $byZone[$zoneId][$key] ??= [
                'address' => $address,
                'customer' => $job->invoice->customer,
                'jobs' => [],
                'cartons' => 0.0,
                'kg' => 0.0,
                'receiving_start' => $this->receivingStart($address, $job->invoice->customer),
            ];
            $byZone[$zoneId][$key]['jobs'][] = $job;
            $byZone[$zoneId][$key]['cartons'] += (float) $job->total_cartons;
            $byZone[$zoneId][$key]['kg'] += (float) $job->total_kg;
        }

        uksort($byZone, fn ($a, $b) => ($zoneOrder[$a] ?? PHP_INT_MAX) <=> ($zoneOrder[$b] ?? PHP_INT_MAX));

        $grouped = [];
        foreach ($byZone as $stops) {
            $grouped[] = $this->orderStops(array_values($stops));
        }

        return [$grouped, $noZone];
    }

    /** Receiving-window start (HH:MM) of address, else customer default; no window = last. */
    private function receivingStart(CustomerAddress $address, mixed $customer): string
    {
        $value = $address->receiving_start ?? $customer?->default_receiving_start;

        return $value ? substr((string) $value, 0, 5) : '99:99';
    }

    /**
     * Order stops: receiving-window start first; inside one window take the nearest
     * unvisited stop (haversine from the previous stop, depot for the first).
     */
    private function orderStops(array $stops): array
    {
        [$depotLat, $depotLng] = $this->settings->depot();
        $current = [$depotLat, $depotLng];
        $remaining = $stops;
        $ordered = [];

        while ($remaining !== []) {
            usort($remaining, function (array $a, array $b) use ($current) {
                $byWindow = strcmp($a['receiving_start'], $b['receiving_start']);
                if ($byWindow !== 0) {
                    return $byWindow;
                }

                return self::distanceKm($current, $a['address']) <=> self::distanceKm($current, $b['address']);
            });
            $next = array_shift($remaining);
            $ordered[] = $next;
            if ($next['address']->lat !== null && $next['address']->lng !== null) {
                $current = [(float) $next['address']->lat, (float) $next['address']->lng];
            }
        }

        return $ordered;
    }

    /** Compatible active trucks in filling preference order (primary type first, then allowed overflow). */
    private function candidateTrucks(DeliveryType $type): array
    {
        $trucks = [];
        foreach ($this->compatibility->truckTypesFor($type) as $truckType) {
            $trucks = [...$trucks, ...Truck::query()
                ->where('active', true)
                ->where('truck_type', $truckType->value)
                ->orderBy('id')
                ->get()
                ->all()];
        }

        return $trucks;
    }

    /**
     * Driver for a new trip: the truck's default driver when their type matches the truck,
     * otherwise a free active driver of the same type (Dry / Frozen / Chill), spare drivers first.
     * A driver already on another trip that date is not picked. Null = dispatcher assigns.
     */
    private function pickDriver(Truck $truck, string $date): ?Driver
    {
        $busyDriverIds = Trip::query()
            ->whereDate('trip_date', $date)
            ->where('status', '!=', TripStatus::CANCELLED->value)
            ->whereNotNull('driver_id')
            ->pluck('driver_id')
            ->all();

        $default = $truck->defaultDriver;
        if ($default !== null && $default->active && $default->canDrive($truck->truck_type)
            && ! in_array($default->id, $busyDriverIds, true)) {
            return $default;
        }

        $freeOfType = fn () => Driver::query()
            ->where('active', true)
            ->where('driver_type', $truck->truck_type->value)
            ->whereNotIn('id', $busyDriverIds)
            ->orderBy('id');

        // Prefer spare drivers (not anyone's default), so other trucks keep their own driver.
        return $freeOfType()
            ->whereNotIn('id', Truck::query()->whereNotNull('default_driver_id')->select('default_driver_id'))
            ->first()
            ?? $freeOfType()->first();
    }

    /** Whether the stop still fits the truck's trip currently being filled. */
    private function fits(Truck $truck, array $stop, ?Trip $currentTrip): bool
    {
        $stopsSoFar = $currentTrip?->stops->count() ?? 0;
        $maxStops = (int) ($truck->max_stops ?: $this->settings->defaultMaxStops());
        if ($stopsSoFar >= $maxStops) {
            return false;
        }
        if ($stopsSoFar === 0) {
            return true; // empty truck always takes the stop (oversize stops are flagged by the capacity bar)
        }

        $cartons = (float) ($currentTrip->planned_cartons ?? 0) + $stop['cartons'];
        $kg = (float) ($currentTrip->planned_kg ?? 0) + $stop['kg'];

        return ((float) $truck->capacity_cartons <= 0 || $cartons <= (float) $truck->capacity_cartons)
            && ((float) $truck->capacity_kg <= 0 || $kg <= (float) $truck->capacity_kg);
    }

    /** Create (or reuse) the trip for $truck and attach the stop + its jobs. */
    private function attachStop(array &$tripByTruck, Collection $created, DeliveryType $type, string $date, Truck $truck, array $stop): void
    {
        // Hard rule, enforced before any attachment (DB trigger is the safety net).
        $this->compatibility->assertCanLoad($type, $truck->truck_type, "trip planning {$date}");

        $trip = $tripByTruck[$truck->id] ?? null;
        if ($trip === null) {
            $trip = Trip::create([
                'trip_no' => $this->nextTripNo($date, $type),
                'trip_date' => $date,
                'delivery_type' => $type,
                'truck_id' => $truck->id,
                'driver_id' => $this->pickDriver($truck, $date)?->id,
                'status' => TripStatus::PLANNED,
                'planned_cartons' => 0,
                'planned_kg' => 0,
                'created_by' => auth()->id(),
            ]);
            $trip->setRelation('stops', collect());
            $tripByTruck[$truck->id] = $trip;
            $created->push($trip);
        }

        if (! $created->contains(fn (Trip $t) => $t->id === $trip->id)) {
            $created->push($trip); // re-planning: report existing trips that gained stops too
        }

        $seq = $trip->stops->count() + 1;
        $tripStop = TripStop::create([
            'trip_id' => $trip->id,
            'stop_sequence' => $seq,
            'customer_id' => $stop['customer']->id,
            'customer_address_id' => $stop['address']->id,
            'status' => StopStatus::PENDING,
        ]);
        $trip->stops->push($tripStop);

        foreach ($stop['jobs'] as $job) {
            $job->trip_stop_id = $tripStop->id;
            $job->status = JobStatus::ASSIGNED;
            $job->save();
        }

        $trip->planned_cartons = (float) $trip->planned_cartons + $stop['cartons'];
        $trip->planned_kg = (float) $trip->planned_kg + $stop['kg'];
        $trip->save();
    }

    /**
     * PLANNED trips already on the date, keyed by truck, so a second planning run tops up
     * the same trip (and its capacity) instead of giving the truck a second trip.
     *
     * @return array<int, Trip>
     */
    private function existingPlannedTrips(string $date): array
    {
        $trips = [];
        $existing = Trip::query()
            ->whereDate('trip_date', $date)
            ->where('status', TripStatus::PLANNED->value)
            ->whereNotNull('truck_id')
            ->lockForUpdate()
            ->orderBy('id')
            ->get();

        foreach ($existing as $trip) {
            $trip->load('stops');
            $trips[(int) $trip->truck_id] ??= $trip;
        }

        return $trips;
    }

    private function nextTripNo(string $date, DeliveryType $type): string
    {
        $prefix = 'TRP-'.str_replace('-', '', $date).'-'.$type->value.'-';
        $seq = (int) Trip::withTrashed()->where('trip_no', 'like', $prefix.'%')->count() + 1;
        do {
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (Trip::withTrashed()->where('trip_no', $candidate)->exists());

        return $candidate;
    }

    private static function distanceKm(array $from, CustomerAddress $to): float
    {
        if ($to->lat === null || $to->lng === null) {
            return INF;
        }
        $earth = 6371.0;
        $dLat = deg2rad((float) $to->lat - $from[0]);
        $dLng = deg2rad((float) $to->lng - $from[1]);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($from[0])) * cos(deg2rad((float) $to->lat)) * sin($dLng / 2) ** 2;

        return 2 * $earth * asin(min(1.0, sqrt($a)));
    }
}

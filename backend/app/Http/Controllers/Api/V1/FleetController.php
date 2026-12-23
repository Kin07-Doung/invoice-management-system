<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TripStatus;
use App\Enums\TruckType;
use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Truck;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fleet capacity by type (Dry / Frozen / Chill) for one date: how many trucks and drivers
 * each type has, which are on a trip, which are idle, and how full the planned trips are.
 */
class FleetController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->query('date') ?: BusinessTime::today()->toDateString();

        $trucks = Truck::query()->with('defaultDriver')->orderBy('plate_no')->get();
        $drivers = Driver::query()->orderBy('name')->get();
        $trips = Trip::query()
            ->whereDate('trip_date', $date)
            ->where('status', '!=', TripStatus::CANCELLED->value)
            ->with('driver')
            ->withCount('stops')
            ->orderBy('id')
            ->get();

        $tripsByTruck = $trips->whereNotNull('truck_id')->groupBy('truck_id');
        $busyDriverIds = $trips->pluck('driver_id')->filter()->unique()->all();

        $types = [];
        foreach ([TruckType::NORMAL, TruckType::FREEZER, TruckType::CHILL] as $type) {
            $typeTrucks = $trucks->filter(fn (Truck $t) => $t->truck_type === $type)->values();
            $activeTrucks = $typeTrucks->where('active', true);
            $typeDrivers = $drivers->filter(fn (Driver $d) => $d->driver_type === $type && $d->active)->values();
            $typeTrips = $trips->filter(fn (Trip $t) => $typeTrucks->contains('id', $t->truck_id));

            $onTrip = $activeTrucks->filter(fn (Truck $t) => $tripsByTruck->has($t->id))->count();

            $types[] = [
                'truck_type' => $type->value,
                'label' => $type->label(),
                'trucks_total' => $typeTrucks->count(),
                'trucks_active' => $activeTrucks->count(),
                'trucks_on_trip' => $onTrip,
                'trucks_idle' => $activeTrucks->count() - $onTrip,
                'drivers_total' => $typeDrivers->count(),
                'drivers_on_trip' => $typeDrivers->filter(fn (Driver $d) => in_array($d->id, $busyDriverIds, true))->count(),
                'drivers_free' => $typeDrivers->reject(fn (Driver $d) => in_array($d->id, $busyDriverIds, true))->count(),
                'trips' => $typeTrips->count(),
                'stops' => (int) $typeTrips->sum('stops_count'),
                'planned_cartons' => round((float) $typeTrips->sum('planned_cartons'), 3),
                'planned_kg' => round((float) $typeTrips->sum('planned_kg'), 3),
                'capacity_cartons' => round((float) $activeTrucks->sum('capacity_cartons'), 3),
                'capacity_kg' => round((float) $activeTrucks->sum('capacity_kg'), 3),
                'trucks' => $typeTrucks->map(function (Truck $truck) use ($tripsByTruck) {
                    $truckTrips = $tripsByTruck->get($truck->id, collect());

                    return [
                        'id' => $truck->id,
                        'plate_no' => $truck->plate_no,
                        'active' => (bool) $truck->active,
                        'capacity_cartons' => (float) $truck->capacity_cartons,
                        'capacity_kg' => (float) $truck->capacity_kg,
                        'default_driver' => $truck->defaultDriver?->only(['id', 'name']),
                        'status' => ! $truck->active ? 'INACTIVE' : ($truckTrips->isEmpty() ? 'IDLE' : 'ON_TRIP'),
                        'trips' => $truckTrips->map(fn (Trip $trip) => [
                            'id' => $trip->id,
                            'trip_no' => $trip->trip_no,
                            'status' => $trip->status->value,
                            'delivery_type' => $trip->delivery_type->value,
                            'driver' => $trip->driver?->only(['id', 'name']),
                            'stops_count' => (int) $trip->stops_count,
                            'planned_cartons' => (float) $trip->planned_cartons,
                            'planned_kg' => (float) $trip->planned_kg,
                        ])->values(),
                    ];
                })->all(),
            ];
        }

        return response()->json(['data' => [
            'date' => $date,
            'types' => $types,
            'untyped_drivers' => $drivers->where('active', true)->whereNull('driver_type')->count(),
        ]]);
    }
}

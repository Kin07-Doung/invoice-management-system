<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripLocation;
use App\Models\TripStop;
use App\Services\Settings\SettingsRepository;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Delivery map for one date: every trip with its stops (customer positions, in order, with status),
 * the truck's last known position from the driver app, its GPS trail and the next stop.
 */
class DeliveryMapController extends Controller
{
    /** Trail points returned per trip (the most recent ones). */
    private const TRAIL_LIMIT = 300;

    public function __construct(private readonly SettingsRepository $settings) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'truck_type' => ['nullable', 'string'],
        ]);
        $date = $request->query('date') ?: BusinessTime::today()->toDateString();

        $trips = Trip::query()
            ->whereDate('trip_date', $date)
            ->where('status', '!=', TripStatus::CANCELLED->value)
            ->when($request->query('truck_type'), fn ($q, $type) => $q->whereHas('truck', fn ($t) => $t->where('truck_type', $type)))
            ->with(['truck', 'driver', 'stops' => fn ($q) => $q->orderBy('stop_sequence'), 'stops.customer', 'stops.address'])
            ->orderBy('id')
            ->get();

        $trails = TripLocation::query()
            ->whereIn('trip_id', $trips->pluck('id'))
            ->orderBy('recorded_at')
            ->get(['trip_id', 'lat', 'lng'])
            ->groupBy('trip_id');

        [$depotLat, $depotLng] = $this->settings->depot();

        return response()->json(['data' => [
            'date' => $date,
            'depot' => ['lat' => $depotLat, 'lng' => $depotLng],
            'trips' => $trips->map(function (Trip $trip) use ($trails) {
                $stops = $trip->stops;
                $nextStop = $trip->status === TripStatus::ON_ROAD
                    ? $stops->first(fn (TripStop $s) => in_array($s->status, [StopStatus::ARRIVED, StopStatus::PENDING], true))
                    : null;

                return [
                    'id' => $trip->id,
                    'trip_no' => $trip->trip_no,
                    'status' => $trip->status->value,
                    'delivery_type' => $trip->delivery_type->value,
                    'truck' => $trip->truck ? [
                        'plate_no' => $trip->truck->plate_no,
                        'truck_type' => $trip->truck->truck_type->value,
                        'truck_type_label' => $trip->truck->truck_type->label(),
                    ] : null,
                    'driver' => $trip->driver?->only(['id', 'name', 'phone']),
                    'started_at' => $trip->started_at?->toIso8601String(),
                    'completed_at' => $trip->completed_at?->toIso8601String(),
                    'last_location' => $trip->last_lat !== null && $trip->last_lng !== null ? [
                        'lat' => (float) $trip->last_lat,
                        'lng' => (float) $trip->last_lng,
                        'at' => $trip->last_location_at?->toIso8601String(),
                    ] : null,
                    'stops_total' => $stops->count(),
                    'stops_done' => $stops->where('status', StopStatus::DONE)->count(),
                    'stops_failed' => $stops->where('status', StopStatus::FAILED)->count(),
                    'next_stop_id' => $nextStop?->id,
                    'stops' => $stops->map(fn (TripStop $stop) => [
                        'id' => $stop->id,
                        'sequence' => $stop->stop_sequence,
                        'status' => $stop->status->value,
                        'customer_name' => $stop->customer?->name,
                        'branch_name' => $stop->address?->branch_name,
                        'address_text' => $stop->address?->address_text,
                        'lat' => $stop->address?->lat !== null ? (float) $stop->address->lat : null,
                        'lng' => $stop->address?->lng !== null ? (float) $stop->address->lng : null,
                        'arrived_at' => $stop->arrived_at?->toIso8601String(),
                        'completed_at' => $stop->completed_at?->toIso8601String(),
                        'gps_lat' => $stop->gps_lat !== null ? (float) $stop->gps_lat : null,
                        'gps_lng' => $stop->gps_lng !== null ? (float) $stop->gps_lng : null,
                    ])->values(),
                    'trail' => $trails->get($trip->id, collect())
                        ->take(-self::TRAIL_LIMIT)
                        ->map(fn (TripLocation $p) => [(float) $p->lat, (float) $p->lng])
                        ->values(),
                ];
            })->values(),
        ]]);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One GPS point sent by the driver app while a trip is on the road. */
class TripLocation extends Model
{
    public $timestamps = false;

    protected $fillable = ['trip_id', 'lat', 'lng', 'accuracy_m', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'accuracy_m' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** Record a point and move the trip's "last known position" to it. */
    public static function record(Trip $trip, float $lat, float $lng, ?float $accuracy = null): self
    {
        $now = now();
        $point = self::create([
            'trip_id' => $trip->id,
            'lat' => $lat,
            'lng' => $lng,
            'accuracy_m' => $accuracy,
            'recorded_at' => $now,
        ]);

        // Query-builder update: no model events, so status history is not touched.
        Trip::whereKey($trip->id)->update(['last_lat' => $lat, 'last_lng' => $lng, 'last_location_at' => $now]);

        return $point;
    }
}

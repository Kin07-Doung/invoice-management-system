<?php

namespace App\Models;

use App\Enums\DeliveryType;
use App\Enums\TripStatus;
use App\Models\Concerns\HasStatusHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trip extends Model
{
    use HasFactory, HasStatusHistory, SoftDeletes;

    protected $fillable = [
        'trip_no', 'trip_date', 'delivery_type', 'truck_id', 'driver_id', 'status', 'approved_by', 'approved_at',
        'started_at', 'completed_at', 'temp_at_loading', 'planned_cartons', 'planned_kg', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'trip_date' => 'date:Y-m-d',
            'delivery_type' => DeliveryType::class,
            'status' => TripStatus::class,
            'approved_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_location_at' => 'datetime',
            'last_lat' => 'float',
            'last_lng' => 'float',
            'temp_at_loading' => 'decimal:1',
            'planned_cartons' => 'decimal:3',
            'planned_kg' => 'decimal:3',
        ];
    }

    /** GPS trail sent by the driver app while on the road. */
    public function locations(): HasMany
    {
        return $this->hasMany(TripLocation::class);
    }

    public function truck(): BelongsTo
    {
        return $this->belongsTo(Truck::class)->withTrashed();
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(TripStop::class)->orderBy('stop_sequence');
    }

    public function jobs(): HasManyThrough
    {
        return $this->hasManyThrough(DeliveryJob::class, TripStop::class, 'trip_id', 'trip_stop_id');
    }

    public function cashHandover(): HasOne
    {
        return $this->hasOne(DriverCashHandover::class);
    }

    /** Drop stops that no longer have any job and close the gaps in the stop numbers. */
    public function removeEmptyStops(): void
    {
        $this->stops()->whereDoesntHave('jobs')->get()->each->delete();
        $this->resequenceStops();
    }

    public function resequenceStops(): void
    {
        foreach ($this->stops()->get()->values() as $index => $stop) {
            $stop->update(['stop_sequence' => $index + 1]);
        }
    }

    /** Recalculate planned cartons/kg from attached jobs. */
    public function refreshTotals(): void
    {
        $totals = DeliveryJob::query()
            ->join('trip_stops', 'trip_stops.id', '=', 'delivery_jobs.trip_stop_id')
            ->where('trip_stops.trip_id', $this->id)
            ->selectRaw('COALESCE(SUM(total_cartons),0) AS c, COALESCE(SUM(total_kg),0) AS k')
            ->first();
        $this->planned_cartons = $totals->c;
        $this->planned_kg = $totals->k;
        $this->save();
    }
}

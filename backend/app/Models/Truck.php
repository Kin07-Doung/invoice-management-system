<?php

namespace App\Models;

use App\Enums\TruckType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Truck extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['plate_no', 'truck_type', 'capacity_cartons', 'capacity_kg', 'max_stops', 'default_driver_id', 'active', 'created_by'];

    protected function casts(): array
    {
        return [
            'truck_type' => TruckType::class,
            'capacity_cartons' => 'decimal:3',
            'capacity_kg' => 'decimal:3',
            'max_stops' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function defaultDriver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'default_driver_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class, 'truck_id');
    }
}

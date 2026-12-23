<?php

namespace App\Models;

use App\Enums\TruckType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Driver extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['user_id', 'name', 'phone', 'driver_type', 'telegram_chat_id', 'active', 'created_by'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'driver_type' => TruckType::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    /** Trucks this driver is the default driver of. */
    public function trucks(): HasMany
    {
        return $this->hasMany(Truck::class, 'default_driver_id');
    }

    /** A truck this driver is the default driver of whose type differs from $type, if any. */
    public function conflictingTruck(?TruckType $type): ?Truck
    {
        if ($type === null || ! $this->exists) {
            return null;
        }

        return $this->trucks()->where('truck_type', '!=', $type->value)->first();
    }

    /** A driver with no type may drive any truck; otherwise the types must match. */
    public function canDrive(TruckType $truckType): bool
    {
        return $this->driver_type === null || $this->driver_type === $truckType;
    }
}

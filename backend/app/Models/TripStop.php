<?php

namespace App\Models;

use App\Enums\StopStatus;
use App\Models\Concerns\HasStatusHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TripStop extends Model
{
    use HasFactory, HasStatusHistory;

    protected $fillable = [
        'trip_id', 'stop_sequence', 'customer_id', 'customer_address_id', 'status', 'arrived_at', 'completed_at',
        'gps_lat', 'gps_lng', 'receiver_name', 'signature_path', 'photo_paths', 'failure_reason', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => StopStatus::class,
            'arrived_at' => 'datetime',
            'completed_at' => 'datetime',
            'photo_paths' => 'array',
            'gps_lat' => 'float',
            'gps_lng' => 'float',
            'stop_sequence' => 'integer',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'customer_address_id')->withTrashed();
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(DeliveryJob::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(StopJobResult::class);
    }

    public function cashCollections(): HasMany
    {
        return $this->hasMany(CashCollection::class);
    }
}

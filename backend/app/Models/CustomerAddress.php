<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerAddress extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_id', 'branch_name', 'address_code', 'address_text', 'lat', 'lng', 'zone_id',
        'receiving_start', 'receiving_end', 'is_default', 'created_by',
    ];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'is_default' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Receiving window start (address override, else customer default), "HH:MM:SS" or null. */
    public function effectiveReceivingStart(): ?string
    {
        return $this->receiving_start ?? $this->customer?->default_receiving_start;
    }

    public function effectiveReceivingEnd(): ?string
    {
        return $this->receiving_end ?? $this->customer?->default_receiving_end;
    }
}

<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashCollection extends Model
{
    protected $fillable = ['trip_stop_id', 'invoice_id', 'amount', 'method', 'reference', 'idempotency_key', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'method' => PaymentMethod::class];
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(TripStop::class, 'trip_stop_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}

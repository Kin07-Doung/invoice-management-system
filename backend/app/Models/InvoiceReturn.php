<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Accounting confirms the signed invoice copy came back from the driver. */
class InvoiceReturn extends Model
{
    protected $fillable = ['invoice_id', 'returned_at', 'received_by', 'note'];

    protected function casts(): array
    {
        return ['returned_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

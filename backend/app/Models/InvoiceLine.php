<?php

namespace App\Models;

use App\Enums\DeliveryType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    protected $fillable = ['invoice_id', 'line_no', 'product_id', 'qty', 'unit', 'amount', 'delivery_type', 'cartons', 'weight_kg'];

    protected function casts(): array
    {
        return [
            'delivery_type' => DeliveryType::class,
            'qty' => 'decimal:3',
            'amount' => 'decimal:2',
            'cartons' => 'decimal:3',
            'weight_kg' => 'decimal:3',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

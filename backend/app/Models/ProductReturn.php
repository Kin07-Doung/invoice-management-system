<?php

namespace App\Models;

use App\Enums\ReturnReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Row in the `returns` table (returned goods). "Return" is a reserved word in PHP. */
class ProductReturn extends Model
{
    protected $table = 'returns';

    protected $fillable = ['delivery_job_id', 'product_id', 'qty', 'reason', 'photo_path', 'credit_note_no', 'created_by'];

    protected function casts(): array
    {
        return ['reason' => ReturnReason::class, 'qty' => 'decimal:3'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(DeliveryJob::class, 'delivery_job_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}

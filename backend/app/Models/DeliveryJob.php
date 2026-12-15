<?php

namespace App\Models;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Models\Concerns\HasStatusHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * One delivery job per invoice per delivery type (F/C/N) per attempt.
 * Compatibility with the truck is enforced by App\Observers\DeliveryJobObserver and a DB trigger.
 */
class DeliveryJob extends Model
{
    use HasFactory, HasStatusHistory;

    protected $fillable = [
        'invoice_id', 'delivery_type', 'total_cartons', 'total_kg', 'scheduled_date', 'status', 'trip_stop_id',
        'attempt_no', 'previous_job_id',
    ];

    protected function casts(): array
    {
        return [
            'delivery_type' => DeliveryType::class,
            'status' => JobStatus::class,
            'scheduled_date' => 'date:Y-m-d',
            'total_cartons' => 'decimal:3',
            'total_kg' => 'decimal:3',
            'attempt_no' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(TripStop::class, 'trip_stop_id');
    }

    public function previousJob(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_job_id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(StopJobResult::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ProductReturn::class);
    }

    /**
     * Invoice lines that belong to this job's delivery type (uses the loaded invoice.lines when available).
     *
     * @return Collection<int, InvoiceLine>
     */
    public function typeLines(): Collection
    {
        return $this->invoice->lines->filter(fn (InvoiceLine $l) => $l->delivery_type === $this->delivery_type)->values();
    }
}

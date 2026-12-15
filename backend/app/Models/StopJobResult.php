<?php

namespace App\Models;

use App\Enums\ReturnReason;
use App\Enums\StopJobResult as ResultEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StopJobResult extends Model
{
    protected $fillable = ['trip_stop_id', 'delivery_job_id', 'result', 'accepted_qty_json', 'returned_qty_json', 'return_reason', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'result' => ResultEnum::class,
            'return_reason' => ReturnReason::class,
            'accepted_qty_json' => 'array',
            'returned_qty_json' => 'array',
        ];
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(TripStop::class, 'trip_stop_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(DeliveryJob::class, 'delivery_job_id');
    }
}

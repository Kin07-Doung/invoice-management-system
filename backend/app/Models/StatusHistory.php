<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** Append-only audit log of status changes. */
class StatusHistory extends Model
{
    protected $table = 'status_history';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changed_at' => 'immutable_datetime'];
    }

    public static function record(Model $entity, ?string $from, string $to, ?string $note = null): self
    {
        return self::create([
            'entity_type' => method_exists($entity, 'statusEntityType') ? $entity::statusEntityType() : class_basename($entity),
            'entity_id' => $entity->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => Auth::id(),
            'changed_at' => now(),
            'note' => $note,
        ]);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

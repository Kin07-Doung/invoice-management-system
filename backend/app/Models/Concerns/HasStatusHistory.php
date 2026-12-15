<?php

namespace App\Models\Concerns;

use App\Models\StatusHistory;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Writes a status_history row every time the model's `status` changes (and on create).
 *
 * Bulk query-builder updates bypass model events — services must use model saves
 * (or StatusHistory::record()) when they change statuses.
 *
 * A note for the next history row can be attached with $model->withStatusNote('...').
 */
trait HasStatusHistory
{
    protected ?string $pendingStatusNote = null;

    public static function bootHasStatusHistory(): void
    {
        static::created(function (Model $model) {
            StatusHistory::record($model, null, self::statusValue($model->status), $model->pendingStatusNote);
            $model->pendingStatusNote = null;
        });

        static::updated(function (Model $model) {
            if ($model->wasChanged('status')) {
                $from = $model->getOriginal('status');
                StatusHistory::record($model, self::statusValue($from), self::statusValue($model->status), $model->pendingStatusNote);
                $model->pendingStatusNote = null;
            }
        });
    }

    public function withStatusNote(?string $note): static
    {
        $this->pendingStatusNote = $note;

        return $this;
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(StatusHistory::class, 'entity_id')
            ->where('entity_type', static::statusEntityType())
            ->orderBy('changed_at')->orderBy('id');
    }

    public static function statusEntityType(): string
    {
        return class_basename(static::class);
    }

    private static function statusValue(mixed $status): ?string
    {
        return $status instanceof BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }
}

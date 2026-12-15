<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    protected $fillable = [
        'type', 'entity_type', 'entity_id', 'message', 'recipient_role', 'recipient_user_id', 'sent_via', 'sent_at',
        'read_at', 'resolved_at', 'resolved_by',
    ];

    protected function casts(): array
    {
        return ['sent_via' => 'array', 'sent_at' => 'datetime', 'read_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    /** Alerts visible to a user: addressed to them or to one of their roles. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        $roles = $user->getRoleNames()->all();

        return $q->where(function (Builder $w) use ($user, $roles) {
            $w->where('recipient_user_id', $user->id);
            if ($roles) {
                $w->orWhereIn('recipient_role', $roles);
            }
        });
    }
}

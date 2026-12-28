<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum JobStatus: string
{
    use EnumValues;

    case PENDING = 'PENDING';
    case SCHEDULED = 'SCHEDULED';
    case UNASSIGNED = 'UNASSIGNED';   // planner found no truck capacity
    case ASSIGNED = 'ASSIGNED';
    case PICKED = 'PICKED';
    case LOADED = 'LOADED';
    case OUT_FOR_DELIVERY = 'OUT_FOR_DELIVERY';
    case DELIVERED = 'DELIVERED';
    case PARTIAL = 'PARTIAL';
    case FAILED = 'FAILED';
    case RESCHEDULED = 'RESCHEDULED'; // superseded by a new attempt
    case CANCELLED = 'CANCELLED';

    /** Everyday wording for reports, e.g. OUT_FOR_DELIVERY becomes "Out for delivery". */
    public function label(): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', $this->value)));
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::DELIVERED, self::PARTIAL, self::FAILED], true);
    }

    /** Jobs the planner may (re)assign. */
    public static function plannable(): array
    {
        return [self::SCHEDULED, self::UNASSIGNED];
    }

    /** Jobs that are "open" for a date (partial index uses these). */
    public static function open(): array
    {
        return [self::SCHEDULED, self::UNASSIGNED, self::ASSIGNED];
    }
}

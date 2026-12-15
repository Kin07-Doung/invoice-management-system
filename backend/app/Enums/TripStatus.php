<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum TripStatus: string
{
    use EnumValues;

    case PLANNED = 'PLANNED';
    case APPROVED = 'APPROVED';
    case LOADING = 'LOADING';
    case ON_ROAD = 'ON_ROAD';
    case COMPLETED = 'COMPLETED';
    case CLOSED = 'CLOSED';
    case CANCELLED = 'CANCELLED';

    /** Trips whose content the dispatcher may still change. */
    public function isEditable(): bool
    {
        return $this === self::PLANNED;
    }
}

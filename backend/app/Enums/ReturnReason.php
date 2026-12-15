<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum ReturnReason: string
{
    use EnumValues;

    case MELTED = 'MELTED';
    case WARM = 'WARM';
    case DAMAGED = 'DAMAGED';
    case WRONG_ITEM = 'WRONG_ITEM';
    case REFUSED = 'REFUSED';
    case OTHER = 'OTHER';

    /** Temperature-related reasons alert the warehouse manager. */
    public function isTemperatureIssue(): bool
    {
        return in_array($this, [self::MELTED, self::WARM], true);
    }
}

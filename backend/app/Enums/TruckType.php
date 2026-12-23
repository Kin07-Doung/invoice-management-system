<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/** Truck type — also used as the driver type (which kind of truck a driver drives). */
enum TruckType: string
{
    use EnumValues;

    case FREEZER = 'FREEZER';
    case CHILL = 'CHILL';
    case NORMAL = 'NORMAL'; // shown as "Dry"

    public function label(): string
    {
        return match ($this) {
            self::FREEZER => 'Frozen',
            self::CHILL => 'Chill',
            self::NORMAL => 'Dry',
        };
    }
}

<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum TruckType: string
{
    use EnumValues;

    case FREEZER = 'FREEZER';
    case CHILL = 'CHILL';
    case NORMAL = 'NORMAL';
}

<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum StopStatus: string
{
    use EnumValues;

    case PENDING = 'PENDING';
    case ARRIVED = 'ARRIVED';
    case DONE = 'DONE';
    case FAILED = 'FAILED';
}

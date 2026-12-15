<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum UploadRowStatus: string
{
    use EnumValues;

    case OK = 'OK';
    case ERROR = 'ERROR';
    case DUPLICATE = 'DUPLICATE';
    case HOLD = 'HOLD';
}

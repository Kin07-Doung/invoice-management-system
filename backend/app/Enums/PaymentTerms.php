<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum PaymentTerms: string
{
    use EnumValues;

    case COD = 'COD';
    case CREDIT = 'CREDIT';
}

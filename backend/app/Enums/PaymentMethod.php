<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum PaymentMethod: string
{
    use EnumValues;

    case CASH = 'CASH';
    case ABA = 'ABA';
    case BANK = 'BANK';
    case OTHER = 'OTHER';
}

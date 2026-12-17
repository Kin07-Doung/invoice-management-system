<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum CustomColumnType: string
{
    use EnumValues;

    case TEXT = 'TEXT';
    case NUMBER = 'NUMBER';
    case DATE = 'DATE';
    case YES_NO = 'YES_NO';
    case LIST = 'LIST'; // one choice from the column's options
}

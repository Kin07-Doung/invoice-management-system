<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum ExcelLayout: string
{
    use EnumValues;

    case LINE = 'LINE';     // one row per item line, invoice_no repeats (default)
    case HEADER = 'HEADER'; // one row per invoice, items in another sheet (pluggable, not active in Phase 1)
}

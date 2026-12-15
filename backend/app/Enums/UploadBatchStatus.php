<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum UploadBatchStatus: string
{
    use EnumValues;

    case PARSING = 'PARSING';
    case VALIDATED = 'VALIDATED';
    case CONFIRMED = 'CONFIRMED';
    case CANCELLED = 'CANCELLED';
    case FAILED = 'FAILED'; // whole file rejected (e.g. required column missing)
}

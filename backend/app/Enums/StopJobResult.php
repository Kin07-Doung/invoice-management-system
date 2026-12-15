<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum StopJobResult: string
{
    use EnumValues;

    case DELIVERED = 'DELIVERED';
    case PARTIAL = 'PARTIAL';
    case FAILED = 'FAILED';

    public function toJobStatus(): JobStatus
    {
        return JobStatus::from($this->value);
    }
}

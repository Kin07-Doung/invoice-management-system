<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/** spatie/laravel-permission role names. */
enum Role: string
{
    use EnumValues;

    case ADMIN = 'admin';
    case SALES = 'sales';
    case DISPATCHER = 'dispatcher';
    case WAREHOUSE = 'warehouse';
    case DRIVER = 'driver';
    case ACCOUNTING = 'accounting';
    case MANAGEMENT = 'management';
}

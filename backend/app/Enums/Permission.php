<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * spatie/laravel-permission permission names. Role → permission mapping lives in
 * Database\Seeders\RolesAndPermissionsSeeder::MATRIX.
 */
enum Permission: string
{
    use EnumValues;

    case DASHBOARD_VIEW = 'dashboard.view';
    case UPLOADS_MANAGE = 'uploads.manage';
    case INVOICES_VIEW = 'invoices.view';
    case INVOICES_CANCEL = 'invoices.cancel';
    case CUSTOMERS_MANAGE = 'customers.manage';
    case MASTER_MANAGE = 'master.manage';
    case MASTER_VIEW = 'master.view';
    case PLANNING_MANAGE = 'planning.manage';
    case TRIPS_VIEW = 'trips.view';
    case WAREHOUSE_MANAGE = 'warehouse.manage';
    case DELIVERIES_RECORD = 'deliveries.record';
    case HANDOVER_MANAGE = 'handover.manage';
    case EXCEPTIONS_MANAGE = 'exceptions.manage';
    case SETTINGS_MANAGE = 'settings.manage';
    case USERS_MANAGE = 'users.manage';
    case ALERTS_VIEW = 'alerts.view';
    case REPORTS_VIEW = 'reports.view';
    case DRIVER_APP = 'driver.app';
}

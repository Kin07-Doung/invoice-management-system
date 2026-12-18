<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use App\Services\Auth\RolePermissionService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /** Role → permissions matrix (brief §3). Admin receives everything. */
    public const MATRIX = [
        Role::ADMIN->value => null, // null = all permissions
        Role::SALES->value => [
            Permission::DASHBOARD_VIEW, Permission::UPLOADS_MANAGE, Permission::INVOICES_VIEW,
            Permission::CUSTOMERS_MANAGE, Permission::MASTER_VIEW, Permission::ALERTS_VIEW,
        ],
        Role::DISPATCHER->value => [
            Permission::DASHBOARD_VIEW, Permission::PLANNING_MANAGE, Permission::TRIPS_VIEW,
            Permission::INVOICES_VIEW, Permission::MASTER_VIEW, Permission::ALERTS_VIEW, Permission::EXCEPTIONS_MANAGE,
        ],
        Role::WAREHOUSE->value => [
            Permission::DASHBOARD_VIEW, Permission::WAREHOUSE_MANAGE, Permission::TRIPS_VIEW, Permission::MASTER_VIEW,
            Permission::ALERTS_VIEW,
        ],
        Role::DRIVER->value => [
            Permission::DRIVER_APP, Permission::DELIVERIES_RECORD, Permission::TRIPS_VIEW, Permission::ALERTS_VIEW,
        ],
        Role::ACCOUNTING->value => [
            Permission::DASHBOARD_VIEW, Permission::HANDOVER_MANAGE, Permission::INVOICES_VIEW,
            Permission::ALERTS_VIEW, Permission::REPORTS_VIEW,
        ],
        Role::MANAGEMENT->value => [
            Permission::DASHBOARD_VIEW, Permission::REPORTS_VIEW, Permission::INVOICES_VIEW,
            Permission::TRIPS_VIEW, Permission::ALERTS_VIEW,
        ],
    ];

    /** @return list<string> */
    public static function defaultPermissions(Role $role): array
    {
        $permissions = self::MATRIX[$role->value];

        return $permissions === null
            ? Permission::values()
            : array_map(fn (Permission $p) => $p->value, $permissions);
    }

    /** Roles that an admin changed on the Role permissions screen keep their permissions. */
    public function run(): void
    {
        $customized = app(RolePermissionService::class)->customizedRoles();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            SpatiePermission::updateOrCreate(
                ['name' => $permission->value],
                ['guard_name' => 'web'],
            );
        }

        foreach (Role::cases() as $role) {
            $model = SpatieRole::updateOrCreate(
                ['name' => $role->value],
                ['guard_name' => 'web'],
            );

            if ($model->wasRecentlyCreated || ! in_array($role->value, $customized, true)) {
                $model->syncPermissions(self::defaultPermissions($role));
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}

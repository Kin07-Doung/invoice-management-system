<?php

namespace App\Services\Auth;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\StatusHistory;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Lets an admin change what each office role can do. Fixed on purpose: Admin always has everything,
 * Driver has what the driver app needs, and managing users or settings is never given to another role
 * (someone who manages users could make themselves an admin).
 */
class RolePermissionService
{
    public const EDITABLE_ROLES = [Role::SALES, Role::DISPATCHER, Role::WAREHOUSE, Role::ACCOUNTING, Role::MANAGEMENT];

    /** Every office user lands on the dashboard after login. */
    public const ALWAYS = [Permission::DASHBOARD_VIEW->value];

    private const CUSTOMIZED_KEY = 'role_permissions.customized';

    private const HISTORY_STATUS = 'PERMISSIONS';

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Permissions an admin can give, with the other permissions their screens need.
     *
     * @return list<array{name: string, group: string, label: string, opens: string, requires: list<string>}>
     */
    public function catalog(): array
    {
        $item = fn (Permission $p, string $group, string $label, string $opens, Permission ...$requires): array => [
            'name' => $p->value, 'group' => $group, 'label' => $label, 'opens' => $opens,
            'requires' => array_map(fn (Permission $r): string => $r->value, array_values($requires)),
        ];

        return [
            $item(Permission::DASHBOARD_VIEW, 'General', 'See the dashboard', 'Dashboard page (every role has it)'),
            $item(Permission::ALERTS_VIEW, 'General', 'See and resolve alerts', 'Alerts page and the bell'),
            $item(Permission::REPORTS_VIEW, 'General', 'See reports', 'Reports page'),
            $item(Permission::UPLOADS_MANAGE, 'Orders', 'Upload Excel files', 'Excel Upload page, and filling added invoice columns'),
            $item(Permission::INVOICES_VIEW, 'Orders', 'See invoices', 'Invoices and Delivery Board pages'),
            $item(Permission::INVOICES_CANCEL, 'Orders', 'Cancel invoices', 'Cancel button on an invoice', Permission::INVOICES_VIEW),
            $item(Permission::TRIPS_VIEW, 'Delivery', 'See trips', 'Trips, Delivery Board and Returns & Exceptions pages'),
            $item(Permission::PLANNING_MANAGE, 'Delivery', 'Plan and approve trips', 'Trip Planning page; change, approve and cancel trips', Permission::TRIPS_VIEW, Permission::MASTER_VIEW),
            $item(Permission::WAREHOUSE_MANAGE, 'Delivery', 'Load trucks', 'Mark picked and Mark loaded buttons on a trip', Permission::TRIPS_VIEW),
            $item(Permission::EXCEPTIONS_MANAGE, 'Delivery', 'Handle returns and exceptions', 'Returns & Exceptions page'),
            $item(Permission::HANDOVER_MANAGE, 'Finance', 'Confirm handovers', 'Invoice & Cash Handover page: cash and returned invoices'),
            $item(Permission::MASTER_VIEW, 'Master data', 'See master data', 'Master Data page (read only): products, customers, zones, trucks, drivers'),
            $item(Permission::CUSTOMERS_MANAGE, 'Master data', 'Edit customers', 'Add, change and delete on the Customers tab', Permission::MASTER_VIEW),
            $item(Permission::MASTER_MANAGE, 'Master data', 'Edit other master data', 'Add, change and delete products, zones, trucks, drivers and holidays', Permission::MASTER_VIEW),
        ];
    }

    /** @return array<string, list<string>> role => permissions it has now */
    public function current(): array
    {
        $roles = SpatieRole::query()->with('permissions')->get()->keyBy('name');

        return $this->perRole(fn (Role $role): array => $roles->get($role->value)?->permissions->pluck('name')->all() ?? []);
    }

    /** @return array<string, list<string>> role => permissions it has when the system is installed */
    public function defaults(): array
    {
        return $this->perRole(fn (Role $role): array => RolesAndPermissionsSeeder::defaultPermissions($role));
    }

    /**
     * @param  array<string, list<string>>  $changes  role => permissions it must have
     */
    public function save(array $changes, ?int $userId): void
    {
        $labels = array_column($this->catalog(), 'label', 'name');

        DB::transaction(function () use ($changes, $userId, $labels): void {
            // One admin at a time, so the recorded "added/removed" is what really changed.
            SpatieRole::query()->orderBy('id')->lockForUpdate()->get();
            $current = $this->current();
            $defaults = $this->defaults();
            $customized = $this->customizedRoles();

            foreach ($changes as $role => $permissions) {
                $wanted = $this->complete($permissions);
                $added = array_diff($wanted, $current[$role]);
                $removed = array_diff($current[$role], $wanted);

                $customized = array_values(array_diff($customized, [$role]));
                if ($wanted !== $defaults[$role]) {
                    $customized[] = $role;
                }
                if ($added === [] && $removed === []) {
                    continue;
                }

                $model = SpatieRole::findByName($role, 'web');
                $model->syncPermissions($wanted);
                $names = fn (array $list): string => implode(', ', array_map(fn (string $name): string => $labels[$name] ?? $name, $list));
                StatusHistory::record($model, null, self::HISTORY_STATUS, implode("\n", array_filter([
                    $added === [] ? null : 'Added: '.$names($added),
                    $removed === [] ? null : 'Removed: '.$names($removed),
                ])));
            }

            $this->settings->set(self::CUSTOMIZED_KEY, $customized, $userId);
        });
    }

    /** @return list<string> roles an admin changed; the seeder must not put these back to their defaults */
    public function customizedRoles(): array
    {
        return array_values((array) $this->settings->get(self::CUSTOMIZED_KEY, []));
    }

    /** @return list<array{role: ?string, changed_by: ?string, changed_at: mixed, note: ?string}> newest first */
    public function history(int $limit = 20): array
    {
        $roles = SpatieRole::query()->pluck('name', 'id');

        return StatusHistory::query()
            ->with('changedBy')
            ->where('entity_type', 'Role')
            ->where('to_status', self::HISTORY_STATUS)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (StatusHistory $row): array => [
                'role' => $roles->get($row->entity_id),
                'changed_by' => $row->changedBy?->name,
                'changed_at' => $row->changed_at,
                'note' => $row->note,
            ])
            ->all();
    }

    /**
     * Add what the chosen permissions need, in catalog order so lists can be compared.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function complete(array $permissions): array
    {
        $wanted = [...self::ALWAYS, ...$permissions];
        foreach ($this->catalog() as $item) {
            if (in_array($item['name'], $permissions, true)) {
                $wanted = [...$wanted, ...$item['requires']];
            }
        }

        return $this->inOrder($wanted);
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function inOrder(array $permissions): array
    {
        $names = array_column($this->catalog(), 'name');

        return [...array_values(array_intersect($names, $permissions)), ...array_values(array_unique(array_diff($permissions, $names)))];
    }

    /**
     * @param  callable(Role): list<string>  $permissionsOf
     * @return array<string, list<string>>
     */
    private function perRole(callable $permissionsOf): array
    {
        $result = [];
        foreach (self::EDITABLE_ROLES as $role) {
            $result[$role->value] = $this->inOrder($permissionsOf($role));
        }

        return $result;
    }
}

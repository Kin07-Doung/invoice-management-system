<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function actingAsRole(Role $role): void
    {
        $user = User::factory()->create(['name' => ucfirst($role->value).' user']);
        $user->assignRole($role->value);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'sanctum');
    }

    /** @param array<string, list<string>> $roles */
    private function save(array $roles): TestResponse
    {
        return $this->putJson('/api/v1/role-permissions', ['roles' => $roles]);
    }

    public function test_admin_gives_and_removes_access_for_a_role(): void
    {
        $this->actingAsRole(Role::WAREHOUSE);
        $this->getJson('/api/v1/invoices')->assertForbidden();

        $this->actingAsRole(Role::ADMIN);
        $this->save(['warehouse' => ['warehouse.manage', 'trips.view', 'invoices.view']])->assertOk();

        $this->actingAsRole(Role::WAREHOUSE);
        $this->getJson('/api/v1/invoices')->assertOk();
        $this->getJson('/api/v1/products')->assertForbidden();
        $this->getJson('/api/v1/me')->assertJsonPath('data.roles', ['warehouse']);
    }

    public function test_needed_permissions_are_added(): void
    {
        $this->actingAsRole(Role::ADMIN);

        $this->save(['accounting' => ['planning.manage', 'invoices.cancel'], 'sales' => []])->assertOk()
            ->assertJsonPath('data.roles.accounting', ['dashboard.view', 'invoices.view', 'invoices.cancel', 'trips.view', 'planning.manage', 'master.view'])
            ->assertJsonPath('data.roles.sales', ['dashboard.view']);
    }

    public function test_fixed_roles_and_admin_only_permissions_cannot_be_changed(): void
    {
        $this->actingAsRole(Role::ADMIN);

        foreach (['admin', 'driver', 'unknown'] as $role) {
            $this->save([$role => []])->assertUnprocessable()->assertJsonValidationErrors('roles');
        }
        foreach (['users.manage', 'settings.manage', 'driver.app', 'unknown'] as $permission) {
            $this->save(['sales' => [$permission]])->assertUnprocessable()->assertJsonValidationErrors('roles.sales.0');
        }
    }

    public function test_only_admin_can_see_or_change_role_permissions(): void
    {
        $this->actingAsRole(Role::MANAGEMENT);

        $this->getJson('/api/v1/role-permissions')->assertForbidden();
        $this->save(['management' => ['invoices.cancel']])->assertForbidden();
    }

    public function test_each_real_change_is_recorded(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $now = $this->getJson('/api/v1/role-permissions')->json('data.roles');

        $history = $this->save([
            'sales' => $now['sales'],
            'management' => [...array_diff($now['management'], ['alerts.view']), 'invoices.cancel'],
        ])->assertOk()->json('data.history');

        $this->assertCount(1, $history);
        $this->assertSame('management', $history[0]['role']);
        $this->assertSame('Admin user', $history[0]['changed_by']);
        $this->assertSame("Added: Cancel invoices\nRemoved: See and resolve alerts", $history[0]['note']);
    }

    public function test_seeder_keeps_changed_roles_until_they_are_back_to_default(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $read = fn (): array => $this->getJson('/api/v1/role-permissions')->json('data');
        $defaults = $read()['defaults'];
        $this->save(['sales' => ['reports.view']])->assertOk();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->assertSame([...$defaults, 'sales' => ['dashboard.view', 'reports.view']], $read()['roles']);

        $this->save(['sales' => $defaults['sales']])->assertOk();
        \Spatie\Permission\Models\Role::findByName('sales', 'web')->revokePermissionTo('invoices.view');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->assertSame($defaults, $read()['roles']);
    }
}

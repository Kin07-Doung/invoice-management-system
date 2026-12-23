<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class InvoiceListSortTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->assignRole(Role::ADMIN->value);
        $this->actingAs($user, 'sanctum');

        [$customer, $address] = $this->makeCustomer();
        $owner = ['customer_id' => $customer->id, 'customer_address_id' => $address->id];

        Invoice::factory()->create([...$owner, 'invoice_no' => 'INV-B', 'amount' => 300]);
        Invoice::factory()->create([...$owner, 'invoice_no' => 'INV-C', 'amount' => 100]);
        Invoice::factory()->create([...$owner, 'invoice_no' => 'INV-A', 'amount' => 200]);
    }

    /** @return list<string> */
    private function invoiceNumbers(string $query = ''): array
    {
        return $this->getJson('/api/v1/invoices'.$query)
            ->assertOk()
            ->json('data.*.invoice_no');
    }

    public function test_list_defaults_to_newest_first(): void
    {
        $this->assertSame(['INV-A', 'INV-C', 'INV-B'], $this->invoiceNumbers());
    }

    public function test_list_sorts_by_an_allowed_column_in_both_directions(): void
    {
        $this->assertSame(['INV-C', 'INV-A', 'INV-B'], $this->invoiceNumbers('?sort=amount&dir=asc'));
        $this->assertSame(['INV-B', 'INV-A', 'INV-C'], $this->invoiceNumbers('?sort=amount&dir=desc'));
        $this->assertSame(['INV-A', 'INV-B', 'INV-C'], $this->invoiceNumbers('?sort=invoice_no'));
    }

    public function test_unknown_sort_column_falls_back_to_the_default_order(): void
    {
        $this->assertSame(['INV-A', 'INV-C', 'INV-B'], $this->invoiceNumbers('?sort=customer_id;drop&dir=asc'));
    }
}

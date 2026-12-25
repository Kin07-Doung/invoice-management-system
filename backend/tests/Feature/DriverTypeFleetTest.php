<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Enums\Role;
use App\Enums\TruckType;
use App\Models\DeliveryJob;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Truck;
use App\Models\User;
use App\Services\Delivery\TripPlanningService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

/** Driver types (Dry / Frozen / Chill): matching rules, planner driver choice and fleet summary. */
class DriverTypeFleetTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->date = now()->addDay()->toDateString();
    }

    private function actingAsRole(Role $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    private function scheduleJob(DeliveryType $type): DeliveryJob
    {
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        $product = $this->makeProduct($type);
        $invoice = $this->makeInvoice($customer, $address, [['product' => $product, 'qty' => 1, 'amount' => 10]]);

        return DeliveryJob::create([
            'invoice_id' => $invoice->id,
            'delivery_type' => $type,
            'total_cartons' => 1,
            'total_kg' => 1,
            'scheduled_date' => $this->date,
            'status' => JobStatus::SCHEDULED,
            'attempt_no' => 1,
        ]);
    }

    public function test_driver_type_is_saved_and_filterable(): void
    {
        $this->actingAsRole(Role::ADMIN);

        $this->postJson('/api/v1/drivers', ['name' => 'Dry Driver', 'driver_type' => 'NORMAL'])
            ->assertCreated()
            ->assertJsonPath('data.driver_type', 'NORMAL')
            ->assertJsonPath('data.driver_type_label', 'Dry');
        Driver::factory()->ofType(TruckType::FREEZER)->create();

        $this->getJson('/api/v1/drivers?driver_type=NORMAL')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Dry Driver');

        $this->postJson('/api/v1/drivers', ['name' => 'Bad', 'driver_type' => 'TRUCK'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('driver_type');
    }

    public function test_truck_default_driver_must_match_truck_type(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $frozenDriver = Driver::factory()->ofType(TruckType::FREEZER)->create();
        $anyDriver = Driver::factory()->create();

        $this->postJson('/api/v1/trucks', [
            'plate_no' => '2C-9001', 'truck_type' => 'NORMAL', 'capacity_cartons' => 100, 'capacity_kg' => 1000,
            'default_driver_id' => $frozenDriver->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('default_driver_id');

        $this->postJson('/api/v1/trucks', [
            'plate_no' => '2C-9002', 'truck_type' => 'NORMAL', 'capacity_cartons' => 100, 'capacity_kg' => 1000,
            'default_driver_id' => $anyDriver->id,
        ])->assertCreated();
    }

    public function test_trip_driver_must_match_truck_type(): void
    {
        $this->actingAsRole(Role::DISPATCHER);
        $truck = Truck::factory()->normal()->create();
        $trip = Trip::create(['trip_no' => 'TRP-DRY-1', 'trip_date' => $this->date, 'delivery_type' => 'N',
            'truck_id' => $truck->id, 'status' => 'PLANNED']);

        $chillDriver = Driver::factory()->ofType(TruckType::CHILL)->create();
        $this->patchJson("/api/v1/trips/{$trip->id}", ['driver_id' => $chillDriver->id])
            ->assertStatus(422)->assertJsonPath('code', 'DRIVER_TYPE_MISMATCH');

        $dryDriver = Driver::factory()->ofType(TruckType::NORMAL)->create();
        $this->patchJson("/api/v1/trips/{$trip->id}", ['driver_id' => $dryDriver->id])
            ->assertOk()->assertJsonPath('data.driver_id', $dryDriver->id);
    }

    public function test_planner_gives_a_driverless_truck_a_free_driver_of_its_type(): void
    {
        Driver::factory()->ofType(TruckType::CHILL)->create();
        $dryDriver = Driver::factory()->ofType(TruckType::NORMAL)->create();
        Truck::factory()->normal()->create(['default_driver_id' => null]);
        $this->scheduleJob(DeliveryType::NORMAL);

        $trips = app(TripPlanningService::class)->planForDate($this->date);

        $this->assertCount(1, $trips);
        $this->assertSame($dryDriver->id, $trips->first()->driver_id);
    }

    public function test_fleet_summary_counts_trucks_and_drivers_per_type(): void
    {
        $this->actingAsRole(Role::DISPATCHER);
        $dryDrivers = Driver::factory()->ofType(TruckType::NORMAL)->count(2)->create();
        $busyTruck = Truck::factory()->normal(100, 1000)->create(['default_driver_id' => $dryDrivers[0]->id]);
        Truck::factory()->normal(200, 2000)->create();
        Truck::factory()->freezer()->create();
        Trip::create(['trip_no' => 'TRP-DRY-1', 'trip_date' => $this->date, 'delivery_type' => 'N',
            'truck_id' => $busyTruck->id, 'driver_id' => $dryDrivers[0]->id, 'status' => 'PLANNED', 'planned_cartons' => 40]);

        $response = $this->getJson("/api/v1/fleet/summary?date={$this->date}")->assertOk();

        $dry = collect($response->json('data.types'))->firstWhere('truck_type', 'NORMAL');
        $this->assertSame('Dry', $dry['label']);
        $this->assertSame(2, $dry['trucks_total']);
        $this->assertSame(1, $dry['trucks_on_trip']);
        $this->assertSame(1, $dry['trucks_idle']);
        $this->assertSame(1, $dry['drivers_on_trip']);
        $this->assertSame(1, $dry['drivers_free']);
        $this->assertEquals(40, $dry['planned_cartons']);
        $this->assertEquals(300, $dry['capacity_cartons']);

        $frozen = collect($response->json('data.types'))->firstWhere('truck_type', 'FREEZER');
        $this->assertSame(1, $frozen['trucks_idle']);
    }

    public function test_driver_user_gets_a_typed_driver_record_and_can_be_filtered_by_type(): void
    {
        $this->actingAsRole(Role::ADMIN);

        $id = $this->postJson('/api/v1/users', [
            'name' => 'Frozen Driver', 'email' => 'frozen@ckb.test', 'password' => 'password1',
            'roles' => ['driver'], 'driver_type' => 'FREEZER',
        ])->assertCreated()
            ->assertJsonPath('data.driver_type', 'FREEZER')
            ->assertJsonPath('data.driver_type_label', 'Frozen')
            ->json('data.id');

        $driver = Driver::where('user_id', $id)->firstOrFail();
        $this->assertSame(TruckType::FREEZER, $driver->driver_type);
        $this->assertSame('Frozen Driver', $driver->name);

        $this->putJson("/api/v1/users/{$id}", ['driver_type' => 'CHILL'])
            ->assertOk()->assertJsonPath('data.driver_type', 'CHILL');
        $this->assertSame(TruckType::CHILL, $driver->fresh()->driver_type);

        $this->getJson('/api/v1/users?driver_type=CHILL')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/users?driver_type=NORMAL')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_driver_type_cannot_change_away_from_their_default_truck_type(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $user = User::factory()->create();
        $user->assignRole(Role::DRIVER->value);
        $driver = Driver::factory()->ofType(TruckType::NORMAL)->create(['user_id' => $user->id]);
        Truck::factory()->normal()->create(['default_driver_id' => $driver->id]);

        $this->putJson("/api/v1/users/{$user->id}", ['driver_type' => 'FREEZER'])
            ->assertUnprocessable()->assertJsonValidationErrors('driver_type');
        $this->putJson("/api/v1/drivers/{$driver->id}", ['name' => $driver->name, 'driver_type' => 'CHILL'])
            ->assertUnprocessable()->assertJsonValidationErrors('driver_type');
        $this->assertSame(TruckType::NORMAL, $driver->fresh()->driver_type);
    }

    public function test_driver_user_is_given_a_vehicle_by_plate_number(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $chill = Truck::factory()->chill()->create(['plate_no' => '2B-9001']);
        $otherChill = Truck::factory()->chill()->create(['plate_no' => '2B-9002']);

        $id = $this->postJson('/api/v1/users', [
            'name' => 'Chill Driver', 'email' => 'chill@ckb.test', 'password' => 'password1',
            'roles' => ['driver'], 'truck_id' => $chill->id,
        ])->assertCreated()
            ->assertJsonPath('data.vehicle.plate_no', '2B-9001')
            ->assertJsonPath('data.driver_type', 'CHILL') // taken from the vehicle when not chosen
            ->json('data.id');
        $driver = Driver::where('user_id', $id)->firstOrFail();
        $this->assertSame($driver->id, $chill->fresh()->default_driver_id);

        // Moving to another vehicle frees the old one.
        $this->putJson("/api/v1/users/{$id}", ['truck_id' => $otherChill->id])
            ->assertOk()->assertJsonPath('data.vehicle.plate_no', '2B-9002');
        $this->assertNull($chill->fresh()->default_driver_id);
        $this->assertSame($driver->id, $otherChill->fresh()->default_driver_id);

        $this->putJson("/api/v1/users/{$id}", ['truck_id' => null])
            ->assertOk()->assertJsonPath('data.vehicle', null);
        $this->assertNull($otherChill->fresh()->default_driver_id);
    }

    public function test_driver_vehicle_must_match_the_driver_type(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $dry = Truck::factory()->normal()->create(['plate_no' => '2C-9001']);

        $this->postJson('/api/v1/users', [
            'name' => 'Frozen Driver', 'email' => 'frozen2@ckb.test', 'password' => 'password1',
            'roles' => ['driver'], 'driver_type' => 'FREEZER', 'truck_id' => $dry->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('truck_id');
        $this->assertNull($dry->fresh()->default_driver_id);
    }
}

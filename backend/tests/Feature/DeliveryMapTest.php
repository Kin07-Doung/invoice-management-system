<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\TripStop;
use App\Models\Truck;
use App\Models\User;
use App\Support\BusinessTime;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

/** Live delivery map: driver app position updates and the office map data. */
class DeliveryMapTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** @return array{0: User, 1: Trip} */
    private function driverTripOnRoad(string $tripNo, int $stopCount = 2): array
    {
        $user = User::factory()->create();
        $user->assignRole(Role::DRIVER->value);
        $driver = Driver::factory()->create(['user_id' => $user->id, 'name' => $user->name]);

        $trip = Trip::create([
            'trip_no' => $tripNo,
            'trip_date' => BusinessTime::today()->toDateString(),
            'delivery_type' => 'N',
            'truck_id' => Truck::factory()->normal()->create()->id,
            'driver_id' => $driver->id,
            'status' => 'ON_ROAD',
            'started_at' => now(),
        ]);

        $zone = $this->makeZone("Zone {$tripNo}");
        for ($seq = 1; $seq <= $stopCount; $seq++) {
            [$customer, $address] = $this->makeCustomer($zone);
            TripStop::create([
                'trip_id' => $trip->id,
                'stop_sequence' => $seq,
                'customer_id' => $customer->id,
                'customer_address_id' => $address->id,
                'status' => $seq === 1 ? 'DONE' : 'PENDING',
            ]);
        }

        return [$user, $trip];
    }

    public function test_driver_position_moves_the_truck_on_the_office_map(): void
    {
        [$driverUser, $trip] = $this->driverTripOnRoad('TRP-MAP-1');

        $this->actingAs($driverUser, 'sanctum');
        $this->postJson("/api/v1/driver/trips/{$trip->id}/location", ['lat' => 11.55, 'lng' => 104.91, 'accuracy' => 12])
            ->assertOk()->assertJsonPath('data.recorded', true);
        $this->postJson("/api/v1/driver/trips/{$trip->id}/location", ['lat' => 11.56, 'lng' => 104.92])
            ->assertOk();

        $dispatcher = User::factory()->create();
        $dispatcher->assignRole(Role::DISPATCHER->value);
        $this->actingAs($dispatcher, 'sanctum');

        $mapTrip = $this->getJson('/api/v1/delivery-map')->assertOk()->json('data.trips.0');

        $this->assertSame('TRP-MAP-1', $mapTrip['trip_no']);
        $this->assertEquals(11.56, $mapTrip['last_location']['lat']);
        $this->assertEquals(104.92, $mapTrip['last_location']['lng']);
        $this->assertCount(2, $mapTrip['trail']);
        $this->assertSame(2, $mapTrip['stops_total']);
        $this->assertSame(1, $mapTrip['stops_done']);
        $this->assertSame($mapTrip['stops'][1]['id'], $mapTrip['next_stop_id']);
        $this->assertNotNull($mapTrip['stops'][0]['lat']);
    }

    public function test_driver_cannot_send_position_for_another_drivers_trip(): void
    {
        [$driverUser] = $this->driverTripOnRoad('TRP-MAP-OWN');
        [, $otherTrip] = $this->driverTripOnRoad('TRP-MAP-OTHER');

        $this->actingAs($driverUser, 'sanctum')
            ->postJson("/api/v1/driver/trips/{$otherTrip->id}/location", ['lat' => 11.5, 'lng' => 104.9])
            ->assertForbidden();
        $this->assertNull($otherTrip->fresh()->last_lat);
    }

    public function test_position_for_a_trip_not_on_the_road_is_ignored(): void
    {
        [$driverUser, $trip] = $this->driverTripOnRoad('TRP-MAP-DONE');
        $trip->update(['status' => 'COMPLETED']);

        $this->actingAs($driverUser, 'sanctum')
            ->postJson("/api/v1/driver/trips/{$trip->id}/location", ['lat' => 11.5, 'lng' => 104.9])
            ->assertOk()->assertJsonPath('data.recorded', false);
        $this->assertNull($trip->fresh()->last_lat);
    }
}

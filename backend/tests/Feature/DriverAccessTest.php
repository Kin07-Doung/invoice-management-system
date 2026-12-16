<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Truck;
use App\Models\User;
use App\Support\BusinessTime;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class DriverAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** @return array{0: User, 1: Trip, 2: string} user, own trip today, bearer token */
    private function driverWithTrip(string $tripNo): array
    {
        $user = User::factory()->create();
        $user->assignRole(Role::DRIVER->value);

        $driver = Driver::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone ?? '012 000 000',
            'active' => true,
        ]);

        $trip = Trip::create([
            'trip_no' => $tripNo,
            'trip_date' => BusinessTime::today()->toDateString(),
            'delivery_type' => 'N',
            'truck_id' => Truck::factory()->normal()->create()->id,
            'driver_id' => $driver->id,
            'status' => 'PLANNED',
        ]);

        $token = $user->createToken('test-driver', ['driver.app', 'deliveries.record', 'trips.view'])->plainTextToken;

        return [$user, $trip, $token];
    }

    public function test_driver_can_view_own_trip_but_not_another_drivers(): void
    {
        [, $ownTrip, $ownToken] = $this->driverWithTrip('TRP-OWN-1');
        [, $otherTrip] = $this->driverWithTrip('TRP-OTHER-1');

        $this->withHeader('Authorization', 'Bearer '.$ownToken)
            ->getJson("/api/v1/driver/trips/{$ownTrip->id}")
            ->assertOk()
            ->assertJsonPath('data.trip_no', 'TRP-OWN-1');

        $this->withHeader('Authorization', 'Bearer '.$ownToken)
            ->getJson("/api/v1/driver/trips/{$otherTrip->id}")
            ->assertForbidden();
    }

    public function test_today_lists_only_own_trips(): void
    {
        [, , $ownToken] = $this->driverWithTrip('TRP-TODAY-1');
        $this->driverWithTrip('TRP-TODAY-2');

        $this->withHeader('Authorization', 'Bearer '.$ownToken)
            ->getJson('/api/v1/driver/trips/today')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.trip_no', 'TRP-TODAY-1');
    }

    public function test_office_login_and_me(): void
    {
        $user = User::factory()->create(['email' => 'office@ckb.local']); // factory password is "password"

        $this->postJson('/api/v1/login', [
            'identifier' => 'office@ckb.local',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('data.email', 'office@ckb.local');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'office@ckb.local');
    }

    public function test_login_rejects_wrong_password(): void
    {
        User::factory()->create(['email' => 'bad@ckb.local']);

        $this->postJson('/api/v1/login', [
            'identifier' => 'bad@ckb.local',
            'password' => 'wrong-password',
        ])->assertStatus(422);
    }

    public function test_sales_user_cannot_list_trips(): void
    {
        $sales = User::factory()->create();
        $sales->assignRole(Role::SALES->value);

        $this->actingAs($sales, 'sanctum')->getJson('/api/v1/trips')->assertForbidden();
    }

    public function test_driver_token_can_be_revoked_via_logout(): void
    {
        [$user, , $token] = $this->driverWithTrip('TRP-LOGOUT-1');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/logout')
            ->assertOk();

        $this->assertNull(PersonalAccessToken::findToken($token));
        $this->assertNotNull($user); // user still exists; only the token is gone
    }

    public function test_office_session_is_ended_via_logout(): void
    {
        config(['sanctum.stateful' => ['localhost:5173']]);
        User::factory()->create(['email' => 'office@ckb.local']);
        $this->withHeader('Referer', 'http://localhost:5173/');

        $this->postJson('/api/v1/login', [
            'identifier' => 'office@ckb.local',
            'password' => 'password',
        ])->assertOk();
        $this->assertAuthenticated('web');

        $this->postJson('/api/v1/logout')->assertOk();

        $this->assertGuest('web');
    }
}

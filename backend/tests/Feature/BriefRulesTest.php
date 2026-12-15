<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Enums\Role;
use App\Models\DeliveryJob;
use App\Models\Trip;
use App\Models\Truck;
use App\Models\User;
use App\Services\Delivery\TripPlanningService;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

/** Brief §4.2 / §8C / §13 planning rules not covered by TripPlanningTest. */
class BriefRulesTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->date = now()->addDay()->toDateString();
    }

    private function job(DeliveryType $type, mixed $customer, mixed $address, float $cartons = 1): DeliveryJob
    {
        $product = $this->makeProduct($type);
        $invoice = $this->makeInvoice($customer, $address, [['product' => $product, 'qty' => $cartons, 'amount' => 10]]);

        return DeliveryJob::create([
            'invoice_id' => $invoice->id,
            'delivery_type' => $type,
            'total_cartons' => $cartons,
            'total_kg' => $cartons,
            'scheduled_date' => $this->date,
            'status' => JobStatus::SCHEDULED,
            'attempt_no' => 1,
        ]);
    }

    private function plan(): Collection
    {
        return app(TripPlanningService::class)->planForDate($this->date);
    }

    public function test_normal_goods_stay_off_chill_trucks_by_default(): void
    {
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        Truck::factory()->chill(100, 9000)->create();
        $normal = $this->job(DeliveryType::NORMAL, $customer, $address);

        $this->assertCount(0, $this->plan());
        $this->assertSame(JobStatus::UNASSIGNED, $normal->fresh()->status);
    }

    public function test_normal_goods_ride_on_chill_truck_when_setting_allows(): void
    {
        app(SettingsRepository::class)->set('allow_normal_on_chill', true);
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        $chillTruck = Truck::factory()->chill(100, 9000)->create();
        $chill = $this->job(DeliveryType::CHILL, $customer, $address);
        $normal = $this->job(DeliveryType::NORMAL, $customer, $address);

        $this->plan();

        $this->assertSame(JobStatus::ASSIGNED, $normal->fresh()->status);
        $this->assertSame(JobStatus::ASSIGNED, $chill->fresh()->status);
        $this->assertSame($chillTruck->id, (int) $normal->fresh()->stop->trip->truck_id);
    }

    public function test_max_stops_overflows_to_next_truck(): void
    {
        $zone = $this->makeZone();
        Truck::factory()->normal(1000, 90000)->create(['max_stops' => 2]);
        Truck::factory()->normal(1000, 90000)->create(['max_stops' => 2]);
        foreach (range(1, 3) as $i) {
            [$customer, $address] = $this->makeCustomer($zone);
            $this->job(DeliveryType::NORMAL, $customer, $address);
        }

        $trips = $this->plan();

        $this->assertCount(2, $trips);
        $this->assertSame([2, 1], $trips->map(fn (Trip $t) => $t->stops()->count())->all());
    }

    public function test_stops_follow_receiving_window_then_nearest_neighbour(): void
    {
        $zone = $this->makeZone();
        Truck::factory()->normal(1000, 90000)->create();
        // Depot default is 11.5564,104.9282. Same window: near first, then far. Early window beats both.
        [$far, $farAddr] = $this->makeCustomer($zone);
        $farAddr->update(['lat' => 11.70, 'lng' => 104.95, 'receiving_start' => '09:00:00']);
        [$near, $nearAddr] = $this->makeCustomer($zone);
        $nearAddr->update(['lat' => 11.557, 'lng' => 104.929, 'receiving_start' => '09:00:00']);
        [$early, $earlyAddr] = $this->makeCustomer($zone);
        $earlyAddr->update(['lat' => 11.5565, 'lng' => 104.9283, 'receiving_start' => '07:00:00']);
        $this->job(DeliveryType::NORMAL, $far, $farAddr);
        $this->job(DeliveryType::NORMAL, $near, $nearAddr);
        $this->job(DeliveryType::NORMAL, $early, $earlyAddr);

        $trip = $this->plan()->first();

        $this->assertSame(
            [$earlyAddr->id, $nearAddr->id, $farAddr->id],
            $trip->stops()->orderBy('stop_sequence')->pluck('customer_address_id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    public function test_dispatcher_moves_respect_date_and_freezer_rules(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $dispatcher = User::factory()->create();
        $dispatcher->assignRole(Role::DISPATCHER->value);

        $zone = $this->makeZone();
        Truck::factory()->normal(1000, 90000)->count(2)->create(['max_stops' => 1]);
        [$a, $addrA] = $this->makeCustomer($zone);
        [$b, $addrB] = $this->makeCustomer($zone);
        $jobA = $this->job(DeliveryType::NORMAL, $a, $addrA);
        $this->job(DeliveryType::NORMAL, $b, $addrB);
        [$tripOne, $tripTwo] = $this->plan()->all();
        $stopA = $jobA->fresh()->stop;
        $fromTrip = Trip::find($stopA->trip_id);
        $toTrip = $fromTrip->id === $tripOne->id ? $tripTwo : $tripOne;

        // Another day's trip and a freezer trip are rejected.
        $otherDay = Trip::create(['trip_no' => 'TRP-OTHER-DAY', 'trip_date' => now()->addDays(3)->toDateString(),
            'delivery_type' => 'N', 'truck_id' => $toTrip->truck_id, 'status' => 'PLANNED']);
        $freezerTrip = Trip::create(['trip_no' => 'TRP-FREEZER', 'trip_date' => $this->date, 'delivery_type' => 'F',
            'truck_id' => Truck::factory()->freezer()->create()->id, 'status' => 'PLANNED']);

        $this->actingAs($dispatcher, 'sanctum');
        $moveUrl = "/api/v1/trips/{$fromTrip->id}/stops/{$stopA->id}/move-job";
        $this->postJson($moveUrl, ['job_id' => $jobA->id, 'to_trip_id' => $otherDay->id])
            ->assertStatus(422)->assertJsonPath('code', 'TRIP_DATE_MISMATCH');
        $this->postJson($moveUrl, ['job_id' => $jobA->id, 'to_trip_id' => $freezerTrip->id])
            ->assertStatus(422)->assertJsonPath('code', 'LOAD_INCOMPATIBLE');

        // Same day, compatible truck: the job moves and the emptied stop is removed.
        $this->postJson($moveUrl, ['job_id' => $jobA->id, 'to_trip_id' => $toTrip->id])->assertOk();
        $this->assertSame($toTrip->id, (int) $jobA->fresh()->stop->trip_id);
        $this->assertSame(0, $fromTrip->fresh()->stops()->count());
    }

    public function test_planning_again_adds_new_jobs_to_the_existing_planned_trip(): void
    {
        $zone = $this->makeZone();
        Truck::factory()->normal(1000, 90000)->create();
        [$a, $addrA] = $this->makeCustomer($zone);
        $this->job(DeliveryType::NORMAL, $a, $addrA);
        $this->plan();

        // A later upload the same day, then "Plan now" again.
        [$b, $addrB] = $this->makeCustomer($zone);
        $late = $this->job(DeliveryType::NORMAL, $b, $addrB);
        $this->plan();

        $this->assertSame(1, Trip::count(), 'the truck keeps one planned trip for the date');
        $this->assertSame(2, Trip::first()->stops()->count());
        $this->assertSame(JobStatus::ASSIGNED, $late->fresh()->status);
    }
}

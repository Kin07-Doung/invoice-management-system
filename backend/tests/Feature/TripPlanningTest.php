<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Enums\TruckType;
use App\Exceptions\BusinessRuleException;
use App\Models\Alert;
use App\Models\DeliveryJob;
use App\Models\Truck;
use App\Services\Alerts\AlertService;
use App\Services\Delivery\LoadingCompatibility;
use App\Services\Delivery\TripPlanningService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class TripPlanningTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->date = now()->addDay()->toDateString();
    }

    private function makeJob(DeliveryType $type, mixed $customer, mixed $address, float $cartons, float $kg): DeliveryJob
    {
        $product = $this->makeProduct($type, ['carton_qty' => 1, 'weight_kg' => 1]);
        $invoice = $this->makeInvoice($customer, $address, [
            ['product' => $product, 'qty' => $cartons, 'amount' => 10],
        ]);

        return DeliveryJob::create([
            'invoice_id' => $invoice->id,
            'delivery_type' => $type,
            'total_cartons' => $cartons,
            'total_kg' => $kg,
            'scheduled_date' => $this->date,
            'status' => JobStatus::SCHEDULED,
            'attempt_no' => 1,
        ]);
    }

    public function test_zone_route_order_and_assignment_by_type(): void
    {
        $zone1 = $this->makeZone('ZoneOne', 1);
        $zone2 = $this->makeZone('ZoneTwo', 2);
        [$custA, $addrA] = $this->makeCustomer($zone1);
        [$custB, $addrB] = $this->makeCustomer($zone2);

        Truck::factory()->freezer(100, 9000)->create();
        Truck::factory()->chill(100, 9000)->create();

        $frozenB = $this->makeJob(DeliveryType::FROZEN, $custB, $addrB, 5, 50);
        $frozenA = $this->makeJob(DeliveryType::FROZEN, $custA, $addrA, 5, 50);
        $chillA = $this->makeJob(DeliveryType::CHILL, $custA, $addrA, 3, 30);

        $trips = app(TripPlanningService::class)->planForDate($this->date);

        $this->assertCount(2, $trips);
        $freezerTrip = $trips->firstWhere('delivery_type', DeliveryType::FROZEN);
        $chillTrip = $trips->firstWhere('delivery_type', DeliveryType::CHILL);
        $this->assertNotNull($freezerTrip);
        $this->assertNotNull($chillTrip);
        $this->assertSame(TruckType::FREEZER, $freezerTrip->truck->truck_type);
        $this->assertSame(TruckType::CHILL, $chillTrip->truck->truck_type);

        $stops = $freezerTrip->fresh()->stops()->orderBy('stop_sequence')->get();
        $this->assertCount(2, $stops);
        $this->assertSame($addrA->id, $stops[0]->customer_address_id); // zone 1 first
        $this->assertSame($addrB->id, $stops[1]->customer_address_id);

        $this->assertSame(JobStatus::ASSIGNED, $frozenA->fresh()->status);
        $this->assertSame(JobStatus::ASSIGNED, $chillA->fresh()->status);
        $this->assertNotNull($frozenB->fresh()->trip_stop_id);
    }

    public function test_capacity_overflow_becomes_unassigned_with_alert(): void
    {
        $zone = $this->makeZone();
        [$custA, $addrA] = $this->makeCustomer($zone);
        [$custB, $addrB] = $this->makeCustomer($zone);

        Truck::factory()->normal(5, 9000)->create(); // fits 5 cartons only
        Truck::factory()->chill(100, 9000)->create(); // must NOT take Normal (setting defaults false)

        $first = $this->makeJob(DeliveryType::NORMAL, $custA, $addrA, 3, 30);
        $second = $this->makeJob(DeliveryType::NORMAL, $custB, $addrB, 3, 30);

        app(TripPlanningService::class)->planForDate($this->date);

        $this->assertSame(JobStatus::ASSIGNED, $first->fresh()->status);
        $this->assertSame(JobStatus::UNASSIGNED, $second->fresh()->status);
        $this->assertTrue(
            Alert::where('type', AlertService::JOBS_UNASSIGNED)->exists(),
            'Dispatcher alert expected for unassigned jobs'
        );
    }

    public function test_same_address_jobs_merge_into_one_stop(): void
    {
        $zone = $this->makeZone();
        [$customer, $address] = $this->makeCustomer($zone);
        Truck::factory()->freezer(100, 9000)->create();

        $this->makeJob(DeliveryType::FROZEN, $customer, $address, 2, 10);
        $this->makeJob(DeliveryType::FROZEN, $customer, $address, 4, 20);

        $trips = app(TripPlanningService::class)->planForDate($this->date);

        $this->assertCount(1, $trips);
        $this->assertSame(1, $trips[0]->fresh()->stops()->count());
        $this->assertSame(2, $trips[0]->fresh()->jobs()->count());
    }

    public function test_freezer_only_rule_in_service_and_database_trigger(): void
    {
        $zone = $this->makeZone();
        [$customer, $address] = $this->makeCustomer($zone);
        Truck::factory()->freezer(100, 9000)->create();

        $frozen = $this->makeJob(DeliveryType::FROZEN, $customer, $address, 2, 10);
        app(TripPlanningService::class)->planForDate($this->date);
        $freezerStopId = $frozen->fresh()->trip_stop_id;
        $this->assertNotNull($freezerStopId);

        // Service-level rule.
        try {
            app(LoadingCompatibility::class)->assertCanLoad(DeliveryType::CHILL, TruckType::FREEZER);
            $this->fail('Expected BusinessRuleException');
        } catch (BusinessRuleException) {
            // expected
        }

        // Database trigger as final safety net (bypasses Eloquent entirely).
        $chillJob = $this->makeJob(DeliveryType::CHILL, $customer, $address, 1, 5);
        try {
            DB::table('delivery_jobs')->where('id', $chillJob->id)
                ->update(['trip_stop_id' => $freezerStopId]);
            $this->fail('Expected the freezer-only DB trigger to reject the update');
        } catch (QueryException $e) {
            $this->assertStringContainsString('23514', (string) $e->getCode());
        }
    }
}

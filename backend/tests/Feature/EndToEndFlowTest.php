<?php

namespace Tests\Feature;

use App\Enums\ReturnReason;
use App\Models\Customer;
use App\Models\DeliveryJob;
use App\Models\Invoice;
use App\Models\Trip;
use App\Models\UploadBatch;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Walks the README "end-to-end flow" over the HTTP API with seeded master data:
 * upload → confirm → plan → approve → pick/load → driver start/arrive/complete → handover → invoice return.
 */
class EndToEndFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** Upload the generated sample workbook and confirm it; returns created invoices. */
    private function importSample(): Collection
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'idms-e2e-'.uniqid().'.xlsx';
        $this->artisan('idms:make-sample-excel', ['path' => $path])->assertSuccessful();

        $sales = $this->user('sales@ckb.local');
        $batchId = $this->actingAs($sales, 'sanctum')
            ->post('/api/v1/upload-batches', [
                'file' => new UploadedFile($path, 'sample.xlsx', null, null, true),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        $batch = $this->getJson("/api/v1/upload-batches/{$batchId}")->assertOk()->json('data');
        $this->assertSame('VALIDATED', $batch['status'], json_encode($batch));

        $rows = $this->getJson("/api/v1/upload-batches/{$batchId}/rows")->assertOk()->json('data');
        foreach ($rows as $row) {
            $this->assertSame('OK', $row['status'], json_encode($row));
            // The preview shows names next to codes, for staff who do not know the codes.
            $this->assertSame(
                Customer::where('customer_code', $row['mapped']['customer_code'])->value('name'),
                $row['lookup']['customer'],
            );
            $this->assertNotEmpty($row['lookup']['products'], json_encode($row));
        }

        $this->postJson("/api/v1/upload-batches/{$batchId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.invoices_created', 1);

        return Invoice::with('jobs')->get();
    }

    public function test_full_delivery_flow(): void
    {
        $invoices = $this->importSample();
        $invoice = $invoices->first();
        $this->assertSame('SCHEDULED', $invoice->status->value);
        $this->assertCount(3, $invoice->jobs, 'F/C/N split into three jobs');

        // Plan each lane on its scheduled date.
        $dispatcher = $this->user('dispatcher@ckb.local');
        $warehouse = $this->user('warehouse@ckb.local');
        $accounting = $this->user('accounting@ckb.local');

        $date = $invoice->jobs->first()->scheduled_date;
        $date = is_string($date) ? $date : $date->toDateString();
        $this->travelTo(Carbon::parse($date.' 07:00:00', 'Asia/Phnom_Penh'));

        $tripIds = $this->actingAs($dispatcher, 'sanctum')
            ->postJson('/api/v1/trips/plan', ['date' => $date])
            ->assertCreated()
            ->json('data.*.id');
        $this->assertNotEmpty($tripIds);
        $this->assertSame(0, DeliveryJob::whereIn('status', ['SCHEDULED', 'UNASSIGNED'])->count(), 'all jobs assigned');

        foreach ($tripIds as $tripId) {
            $this->getJson("/api/v1/trips/{$tripId}")->assertOk();
            $this->postJson("/api/v1/trips/{$tripId}/approve")->assertOk()->assertJsonPath('data.status', 'APPROVED');

            foreach (['pick-list', 'trip-sheet', 'loading-list'] as $doc) {
                $res = $this->get("/api/v1/trips/{$tripId}/{$doc}.pdf");
                $res->assertOk();
                $this->assertStringStartsWith('%PDF', $res->getContent());
            }

            $this->actingAs($warehouse, 'sanctum')->postJson("/api/v1/trips/{$tripId}/picked")->assertOk()
                ->assertJsonPath('data.status', 'LOADING');
            $this->postJson("/api/v1/trips/{$tripId}/loaded")->assertOk();
            $this->actingAs($dispatcher, 'sanctum');
        }

        // Driver side.
        foreach (Trip::whereIn('id', $tripIds)->with('driver.user', 'stops.jobs.invoice.lines')->get() as $trip) {
            $this->app['auth']->forgetGuards();
            $this->postJson('/api/v1/driver/login', [
                'identifier' => $trip->driver->user->email,
                'password' => 'password',
            ])->assertOk();

            $this->app['auth']->forgetGuards();
            $this->actingAs($trip->driver->user, 'sanctum');
            $auth = ['Accept' => 'application/json'];
            $today = $this->getJson('/api/v1/driver/trips/today')->assertOk()->json('data.*.id');
            $this->assertContains($trip->id, $today);

            $this->withHeaders($auth)->postJson("/api/v1/driver/trips/{$trip->id}/start", [
                'temp_at_loading' => $trip->delivery_type->value === 'N' ? null : -18,
            ])->assertOk()->assertJsonPath('data.status', 'ON_ROAD');

            foreach ($trip->stops as $stop) {
                $this->withHeaders($auth)->postJson("/api/v1/driver/stops/{$stop->id}/arrive", ['gps_lat' => 11.5, 'gps_lng' => 104.9])
                    ->assertOk();

                $results = $stop->jobs->map(fn ($j) => ['job_id' => $j->id, 'result' => 'DELIVERED'])->values()->all();
                $cash = $stop->jobs->map(fn ($j) => $j->invoice)->unique('id')
                    ->map(fn ($inv) => ['invoice_id' => $inv->id, 'amount' => 10, 'method' => 'CASH'])->values()->all();

                $this->withHeaders($auth + ['Idempotency-Key' => 'stop-'.$stop->id])
                    ->post("/api/v1/driver/stops/{$stop->id}/complete", [
                        'receiver_name' => 'Receiver',
                        'results' => json_encode($results),
                        'invoice_cash' => json_encode($cash),
                        'signature' => UploadedFile::fake()->image('sig.png'),
                    ])->assertOk()->assertJsonPath('data.status', 'DONE');

                // Offline retry must not double-record cash.
                $this->withHeaders($auth + ['Idempotency-Key' => 'stop-'.$stop->id])
                    ->post("/api/v1/driver/stops/{$stop->id}/complete", [
                        'results' => json_encode($results),
                        'invoice_cash' => json_encode($cash),
                    ])->assertOk();
            }
            $this->assertSame('COMPLETED', $trip->fresh()->status->value);
        }

        $this->app['auth']->forgetGuards();
        $this->assertSame('DELIVERED', $invoice->fresh()->status->value);

        // Proof-of-delivery files are served from the private disk to authorised users only.
        $signatureUrl = $this->actingAs($dispatcher, 'sanctum')->getJson("/api/v1/trips/{$tripIds[0]}")
            ->assertOk()->json('data.stops.0.signature_url');
        $this->assertNotNull($signatureUrl);
        $this->get($signatureUrl)->assertOk()->assertHeader('Content-Type', 'image/png');

        $otherDriver = User::where('email', 'driver6@ckb.local')->firstOrFail();
        $this->assertNotSame($otherDriver->id, Trip::find($tripIds[0])->driver->user_id);
        $this->app['auth']->forgetGuards();
        $this->actingAs($otherDriver, 'sanctum')->get($signatureUrl)->assertForbidden();
        $this->app['auth']->forgetGuards();

        // Handover + invoice return.
        $handovers = $this->actingAs($accounting, 'sanctum')->getJson('/api/v1/handovers')->assertOk()->json('data');
        $this->assertCount(count($tripIds), $handovers);
        foreach ($handovers as $h) {
            $this->assertEquals(10, $h['expected_cash']);
            $this->postJson("/api/v1/handovers/{$h['id']}/confirm", ['received_amount' => 10])
                ->assertOk()->assertJsonPath('data.handover.difference', 0);
        }

        $this->getJson('/api/v1/invoice-returns')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/invoice-returns', ['invoice_id' => $invoice->id])
            ->assertCreated()->assertJsonPath('data.invoice_status', 'INVOICE_RETURNED');

        // Office screens that read across the flow.
        $admin = $this->user('admin@ckb.local');
        $this->actingAs($admin, 'sanctum');
        foreach (['/api/v1/dashboard/summary', '/api/v1/reports/summary', '/api/v1/delivery-board?date='.$date,
            '/api/v1/delivery-jobs', '/api/v1/exceptions', '/api/v1/exceptions/returns', '/api/v1/alerts',
            '/api/v1/invoices', "/api/v1/invoices/{$invoice->id}", '/api/v1/trips', '/api/v1/settings',
            '/api/v1/users', '/api/v1/customers', '/api/v1/products', '/api/v1/excel-mappings'] as $url) {
            $this->getJson($url)->assertOk();
        }
    }

    public function test_failed_stop_reschedules_and_returns_product(): void
    {
        $invoice = $this->importSample()->first();
        $dispatcher = $this->user('dispatcher@ckb.local');
        $date = $invoice->jobs->first()->scheduled_date;
        $date = is_string($date) ? $date : $date->toDateString();
        $this->travelTo(Carbon::parse($date.' 07:00:00', 'Asia/Phnom_Penh'));

        $tripId = $this->actingAs($dispatcher, 'sanctum')
            ->postJson('/api/v1/trips/plan', ['date' => $date, 'type' => 'N'])->assertCreated()->json('data.0.id');
        $this->postJson("/api/v1/trips/{$tripId}/approve")->assertOk();

        $trip = Trip::with('driver.user', 'stops.jobs.invoice.lines')->find($tripId);
        $driverUser = $trip->driver->user;
        $this->app['auth']->forgetGuards();
        $this->actingAs($driverUser, 'sanctum');
        $this->postJson("/api/v1/driver/trips/{$tripId}/start")->assertOk();

        $stop = $trip->stops->first();
        $job = $stop->jobs->first();
        $line = $job->invoice->lines->firstWhere('delivery_type', $job->delivery_type);

        $this->postJson("/api/v1/driver/stops/{$stop->id}/complete", [
            'failure_reason' => 'Shop closed',
            'results' => [[
                'job_id' => $job->id, 'result' => 'FAILED',
                'returned_qty' => [['product_id' => $line->product_id, 'qty' => 2]], 'return_reason' => 'REFUSED',
            ]],
        ])->assertOk()->assertJsonPath('data.status', 'FAILED');

        $this->assertSame('RESCHEDULED', $job->fresh()->status->value);
        $next = DeliveryJob::where('previous_job_id', $job->id)->firstOrFail();
        $this->assertSame('SCHEDULED', $next->status->value);
        $this->assertSame(2, $next->attempt_no);
        $this->assertSame('COMPLETED', $trip->fresh()->status->value);

        $this->app['auth']->forgetGuards();
        $this->actingAs($dispatcher, 'sanctum')->getJson('/api/v1/exceptions')->assertOk()
            ->assertJsonPath('data.0.id', $job->id)
            ->assertJsonPath('data.0.status', 'RESCHEDULED')
            ->assertJsonPath('data.0.trip.id', $tripId)
            ->assertJsonPath('data.0.trip.driver.name', $trip->driver->name)
            ->assertJsonPath('data.0.proof.failure_reason', 'Shop closed');
        $this->getJson('/api/v1/exceptions/returns')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('admin@ckb.local'), 'sanctum');
        $this->getJson('/api/v1/dashboard/summary')->assertOk();
        $this->getJson('/api/v1/reports/summary')->assertOk()
            ->assertJsonPath('data.returns_by_product.0.qty', 2);
    }

    public function test_failed_job_with_free_text_reason_and_no_returned_qty_is_saved_as_other(): void
    {
        $invoice = $this->importSample()->first();
        $dispatcher = $this->user('dispatcher@ckb.local');
        $date = $invoice->jobs->first()->scheduled_date;
        $date = is_string($date) ? $date : $date->toDateString();
        $this->travelTo(Carbon::parse($date.' 07:00:00', 'Asia/Phnom_Penh'));

        $tripId = $this->actingAs($dispatcher, 'sanctum')
            ->postJson('/api/v1/trips/plan', ['date' => $date, 'type' => 'N'])->assertCreated()->json('data.0.id');
        $this->postJson("/api/v1/trips/{$tripId}/approve")->assertOk();

        $trip = Trip::with('driver.user', 'stops.jobs')->find($tripId);
        $this->app['auth']->forgetGuards();
        $this->actingAs($trip->driver->user, 'sanctum');
        $this->postJson("/api/v1/driver/trips/{$tripId}/start")->assertOk();

        $stop = $trip->stops->first();
        $job = $stop->jobs->first();

        $this->postJson("/api/v1/driver/stops/{$stop->id}/complete", [
            'failure_reason' => 'Shop closed',
            'results' => [['job_id' => $job->id, 'result' => 'FAILED', 'return_reason' => 'Shop closed']],
        ])->assertOk()->assertJsonPath('data.status', 'FAILED');

        $this->assertSame(ReturnReason::OTHER, $stop->results()->where('delivery_job_id', $job->id)->value('return_reason'));
    }

    public function test_state_guards_reject_out_of_order_steps(): void
    {
        $invoice = $this->importSample()->first();
        $dispatcher = $this->user('dispatcher@ckb.local');
        $warehouse = $this->user('warehouse@ckb.local');
        $date = $invoice->jobs->first()->scheduled_date;
        $date = is_string($date) ? $date : $date->toDateString();
        $this->travelTo(Carbon::parse($date.' 07:00:00', 'Asia/Phnom_Penh'));

        $tripId = $this->actingAs($dispatcher, 'sanctum')
            ->postJson('/api/v1/trips/plan', ['date' => $date, 'type' => 'N'])->assertCreated()->json('data.0.id');

        // Warehouse cannot pick/load an unapproved trip.
        $this->app['auth']->forgetGuards();
        $this->actingAs($warehouse, 'sanctum');
        $this->postJson("/api/v1/trips/{$tripId}/picked")->assertStatus(422)->assertJsonPath('code', 'TRIP_NOT_APPROVED');
        $this->postJson("/api/v1/trips/{$tripId}/loaded")->assertStatus(422)->assertJsonPath('code', 'TRIP_NOT_LOADING');

        $this->app['auth']->forgetGuards();
        $this->actingAs($dispatcher, 'sanctum')->postJson("/api/v1/trips/{$tripId}/approve")->assertOk();

        // Driver cannot arrive/complete before starting the trip.
        $trip = Trip::with('driver.user', 'stops.jobs')->find($tripId);
        $stop = $trip->stops->first();
        $this->app['auth']->forgetGuards();
        $this->actingAs($trip->driver->user, 'sanctum');
        $this->postJson("/api/v1/driver/stops/{$stop->id}/arrive")->assertStatus(422)->assertJsonPath('code', 'TRIP_NOT_ON_ROAD');
        $allDelivered = $stop->jobs->map(fn ($j) => ['job_id' => $j->id, 'result' => 'DELIVERED'])->values()->all();
        $this->postJson("/api/v1/driver/stops/{$stop->id}/complete", ['results' => $allDelivered])
            ->assertStatus(422)->assertJsonPath('code', 'TRIP_NOT_ON_ROAD');

        $this->postJson("/api/v1/driver/trips/{$tripId}/start")->assertOk();

        // Every job on the stop needs a result; cash must be for an invoice on the stop.
        $this->postJson("/api/v1/driver/stops/{$stop->id}/complete", ['results' => []])
            ->assertStatus(422)->assertJsonPath('code', 'STOP_RESULTS_INCOMPLETE');
        $this->postJson("/api/v1/driver/stops/{$stop->id}/complete", [
            'results' => $allDelivered,
            'invoice_cash' => [['invoice_id' => $invoice->id + 999, 'amount' => 5]],
        ])->assertStatus(422);
        $this->assertSame('PENDING', $stop->fresh()->status->value);

        $this->postJson("/api/v1/driver/stops/{$stop->id}/complete", ['results' => $allDelivered])
            ->assertOk()->assertJsonPath('data.status', 'DONE');
    }

    public function test_invoice_cannot_be_cancelled_once_its_goods_are_picked(): void
    {
        $invoice = $this->importSample()->first();
        $tripId = $this->planTrips($invoice)[0];
        $this->postJson("/api/v1/trips/{$tripId}/approve")->assertOk();
        $this->actingAs($this->user('warehouse@ckb.local'), 'sanctum')->postJson("/api/v1/trips/{$tripId}/picked")->assertOk();

        $this->actingAs($this->user('admin@ckb.local'), 'sanctum')
            ->postJson("/api/v1/invoices/{$invoice->id}/cancel")
            ->assertUnprocessable()->assertJsonPath('code', 'INVOICE_GOODS_IN_PROGRESS');

        $this->assertSame('SCHEDULED', $invoice->fresh()->status->value);
        $this->assertSame(0, $invoice->jobs()->where('status', 'CANCELLED')->count());
    }

    public function test_cancelling_an_invoice_removes_its_stop_from_the_planned_trip(): void
    {
        $invoice = $this->importSample()->first();
        $tripIds = $this->planTrips($invoice);

        $this->actingAs($this->user('admin@ckb.local'), 'sanctum')
            ->postJson("/api/v1/invoices/{$invoice->id}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'CANCELLED');

        foreach ($tripIds as $tripId) {
            $this->assertCount(0, $this->getJson("/api/v1/trips/{$tripId}")->assertOk()->json('data.stops'));
        }
    }

    public function test_cash_difference_alerts_management(): void
    {
        $tripId = $this->planTrips($this->importSample()->first())[0];
        Trip::findOrFail($tripId)->update(['status' => 'COMPLETED']);

        $this->actingAs($this->user('accounting@ckb.local'), 'sanctum')
            ->postJson("/api/v1/handovers/{$tripId}/confirm", ['received_amount' => 5])
            ->assertOk()->assertJsonPath('data.handover.difference', 5);

        $this->actingAs($this->user('management@ckb.local'), 'sanctum')
            ->getJson('/api/v1/alerts?type=CASH_DIFFERENCE')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_products_are_imported_from_excel_and_bad_rows_are_reported(): void
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'idms-products-'.uniqid().'.xlsx';
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->fromArray([
            ['Item Code', 'Name', 'Delivery Type'],
            ['IMP-1', 'Imported product', 'F'],
            ['IMP-2', 'Wrong type', 'X'],
        ]);
        (new Xlsx($workbook))->save($path);

        $this->actingAs($this->user('admin@ckb.local'), 'sanctum')
            ->post('/api/v1/products/import', ['file' => new UploadedFile($path, 'products.xlsx', null, null, true)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.errors', ['Row 3: Delivery Type must be F (Frozen), C (Chill) or N (Dry).']);

        $this->assertDatabaseHas('products', ['item_code' => 'IMP-1', 'delivery_type' => 'F']);
        $this->assertDatabaseMissing('products', ['item_code' => 'IMP-2']);
    }

    public function test_search_ignores_upper_and_lower_case(): void
    {
        $this->importSample();
        $this->actingAs($this->user('admin@ckb.local'), 'sanctum');

        foreach (['invoices?search=SEOUL garden', 'products?search=KIMCHI', 'customers?search=seoul', 'drivers?search=sok dara', 'users?search=ckb admin'] as $url) {
            $this->assertNotEmpty($this->getJson("/api/v1/{$url}")->assertOk()->json('data'), $url);
        }
    }

    public function test_warehouse_can_read_its_alerts(): void
    {
        $this->actingAs($this->user('warehouse@ckb.local'), 'sanctum')->getJson('/api/v1/alerts')->assertOk();
    }

    public function test_roles_with_the_invoice_list_can_load_its_zone_filter(): void
    {
        foreach (['accounting@ckb.local', 'management@ckb.local'] as $email) {
            $this->actingAs($this->user($email), 'sanctum');
            $this->getJson('/api/v1/zones')->assertOk()->assertJsonCount(5, 'data');
            $this->getJson('/api/v1/products')->assertForbidden();
        }
    }

    /** Plan the invoice's delivery day as the dispatcher; returns the trip ids. */
    private function planTrips(Invoice $invoice): array
    {
        return $this->actingAs($this->user('dispatcher@ckb.local'), 'sanctum')
            ->postJson('/api/v1/trips/plan', ['date' => $invoice->fresh()->delivery_date->toDateString()])
            ->assertCreated()->json('data.*.id');
    }

    public function test_batch_cannot_be_confirmed_before_validation(): void
    {
        $sales = $this->user('sales@ckb.local');
        $batch = UploadBatch::create([
            'file_name' => 'pending.xlsx',
            'storage_path' => 'uploads/pending.xlsx',
            'uploaded_by' => $sales->id,
            'status' => 'PARSING',
            'progress_pct' => 0,
        ]);

        $this->actingAs($sales, 'sanctum')->postJson("/api/v1/upload-batches/{$batch->id}/confirm")
            ->assertStatus(422)->assertJsonPath('code', 'BATCH_NOT_VALIDATED');
        $this->assertSame('PARSING', $batch->fresh()->status->value);
    }
}

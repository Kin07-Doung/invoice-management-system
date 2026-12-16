<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\Role;
use App\Enums\UploadBatchStatus;
use App\Enums\UploadRowStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\ExcelMapping;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\UploadBatch;
use App\Models\User;
use App\Services\Delivery\ProcessInvoiceService;
use App\Services\Upload\ConfirmImportService;
use App\Services\Upload\ExcelParseService;
use App\Services\Upload\RowValidationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class UploadValidationTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    private const HEADERS = ['Invoice No', 'Invoice Date', 'Customer Code', 'Item Code', 'Qty', 'Amount', 'Unit', 'Payment Terms', 'Branch Code', 'Remarks'];

    private function writeXlsx(string $relativePath, array $rows, array $headers = self::HEADERS): string
    {
        $path = Storage::disk('local')->path($relativePath);
        @mkdir(dirname($path), 0777, true);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([$headers], null, 'A1');
        if ($rows !== []) {
            $sheet->fromArray($rows, null, 'A2');
        }
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    private function defaultMapping(): ExcelMapping
    {
        return ExcelMapping::create([
            'name' => 'Test mapping',
            'layout' => 'LINE',
            'header_row' => 1,
            'mapping' => [
                'invoice_no' => 'Invoice No',
                'invoice_date' => 'Invoice Date',
                'customer_code' => 'Customer Code',
                'item_code' => 'Item Code',
                'qty' => 'Qty',
                'amount' => 'Amount',
                'unit' => 'Unit',
                'payment_terms' => 'Payment Terms',
                'address_code' => 'Branch Code',
                'remarks' => 'Remarks',
            ],
            'date_format' => 'Y-m-d',
            'is_default' => true,
        ]);
    }

    public function test_row_validation_statuses(): void
    {
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        [$noZoneCustomer, $noZoneAddress] = $this->makeCustomer($this->makeZone('ZoneNoAddr', 9));
        $noZoneAddress->update(['zone_id' => null]);

        $product = $this->makeProduct(DeliveryType::FROZEN);
        $noTypeProduct = Product::create([
            'item_code' => 'ITM-NOTYPE', 'name' => 'No type', 'delivery_type' => null,
            'unit' => 'PCS', 'carton_qty' => 1, 'weight_kg' => 1, 'active' => true,
        ]);

        Invoice::create([
            'invoice_no' => 'INV-EXISTING', 'invoice_date' => now()->toDateString(),
            'customer_id' => $customer->id, 'customer_address_id' => $address->id,
            'amount' => 1, 'payment_terms' => 'COD', 'status' => 'UPLOADED', 'imported_at' => now(),
        ]);

        $base = [
            'invoice_no' => 'INV-100', 'invoice_date' => '2026-12-15',
            'customer_code' => $customer->customer_code, 'item_code' => $product->item_code,
            'qty' => '10', 'amount' => '120.50',
        ];

        $v = new RowValidationService;

        $ok = $v->validate($base);
        $this->assertSame(UploadRowStatus::OK, $ok['status']);

        $r = $v->validate(array_merge($base, ['invoice_no' => 'INV-101', 'customer_code' => 'CUST-UNKNOWN']));
        $this->assertSame(UploadRowStatus::ERROR, $r['status']);
        $this->assertStringContainsString('Unknown customer', implode(' ', $r['errors']));

        $r = $v->validate(array_merge($base, ['item_code' => 'ITM-UNKNOWN']));
        $this->assertSame(UploadRowStatus::ERROR, $r['status']);
        $this->assertStringContainsString('Unknown item', implode(' ', $r['errors']));

        $r = $v->validate(array_merge($base, ['item_code' => 'ITM-NOTYPE']));
        $this->assertSame(UploadRowStatus::ERROR, $r['status']);
        $this->assertStringContainsString('Set product type', implode(' ', $r['errors']));

        $r = $v->validate(array_merge($base, ['invoice_no' => 'INV-102', 'customer_code' => $noZoneCustomer->customer_code]));
        $this->assertSame(UploadRowStatus::HOLD, $r['status']);

        $r = $v->validate(array_merge($base, ['qty' => '0']));
        $this->assertSame(UploadRowStatus::ERROR, $r['status']);

        $r = $v->validate(array_merge($base, ['invoice_no' => 'INV-103', 'invoice_date' => 'not a date']));
        $this->assertSame(UploadRowStatus::ERROR, $r['status']);
        $this->assertStringContainsString('Invalid invoice_date', implode(' ', $r['errors']));

        $r = $v->validate(array_merge($base, ['invoice_no' => 'INV-104', 'invoice_date' => '46371']));
        $this->assertSame('2026-12-15', $r['data']['invoice_date']);

        $r = $v->validate(array_merge($base, ['invoice_no' => 'INV-EXISTING']));
        $this->assertSame(UploadRowStatus::DUPLICATE, $r['status']);
    }

    public function test_parse_and_confirm_end_to_end(): void
    {
        $mapping = $this->defaultMapping();
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        $frozen = $this->makeProduct(DeliveryType::FROZEN, ['item_code' => 'FRZ-TEST']);
        $normal = $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-TEST']);

        $this->writeXlsx('uploads/test-parse.xlsx', [
            ['INV-T1', '2026-12-15', $customer->customer_code, 'FRZ-TEST', 10, 150, 'PCS', 'COD', 'MAIN', ''],
            ['INV-T1', '2026-12-15', $customer->customer_code, 'NRM-TEST', 24, 288, 'PCS', 'COD', 'MAIN', ''],
            ['INV-T2', '2026-12-15', 'CUST-UNKNOWN', 'NRM-TEST', 1, 10, 'PCS', 'COD', '', ''],
        ]);

        $batch = UploadBatch::create([
            'file_name' => 'test-parse.xlsx',
            'storage_path' => 'uploads/test-parse.xlsx',
            'excel_mapping_id' => $mapping->id,
            'status' => UploadBatchStatus::PARSING,
        ]);

        app(ExcelParseService::class)->parse($batch);

        $batch->refresh();
        $this->assertSame(UploadBatchStatus::VALIDATED, $batch->status);
        $this->assertSame(3, (int) $batch->total_rows);
        $this->assertSame(2, (int) $batch->ok_rows);
        $this->assertSame(1, (int) $batch->error_rows);

        $created = app(ConfirmImportService::class)->confirm($batch);
        $this->assertSame(1, $created);

        $invoice = Invoice::where('invoice_no', 'INV-T1')->firstOrFail();
        $this->assertEqualsWithDelta(438.0, (float) $invoice->amount, 0.001);
        $this->assertSame(2, $invoice->lines()->count());

        // Jobs are dispatched after-commit in production; process directly here.
        app(ProcessInvoiceService::class)->process($invoice);
        $this->assertSame(2, $invoice->fresh()->jobs()->count());
    }

    /** @param list<array<int, mixed>> $rows */
    private function parseRows(string $name, array $rows): UploadBatch
    {
        $mapping = $this->defaultMapping();
        $this->writeXlsx("uploads/{$name}.xlsx", $rows);
        $batch = UploadBatch::create([
            'file_name' => "{$name}.xlsx",
            'storage_path' => "uploads/{$name}.xlsx",
            'excel_mapping_id' => $mapping->id,
            'status' => UploadBatchStatus::PARSING,
        ]);
        app(ExcelParseService::class)->parse($batch);

        return $batch->refresh();
    }

    public function test_invoice_with_one_bad_item_is_not_imported_but_other_invoices_are(): void
    {
        [$customer] = $this->makeCustomer($this->makeZone());
        $this->makeProduct(DeliveryType::FROZEN, ['item_code' => 'FRZ-OK']);
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-OK']);

        $batch = $this->parseRows('test-incomplete', [
            ['INV-BAD', '2026-12-15', $customer->customer_code, 'FRZ-OK', 10, 150, 'PCS', 'COD', 'MAIN', ''],
            ['INV-BAD', '2026-12-15', $customer->customer_code, 'ITM-UNKNOWN', 5, 50, 'PCS', 'COD', 'MAIN', ''],
            ['INV-GOOD', '2026-12-15', $customer->customer_code, 'NRM-OK', 2, 20, 'PCS', 'COD', 'MAIN', ''],
        ]);

        $this->assertSame(1, (int) $batch->ok_rows);
        $this->assertSame(2, (int) $batch->error_rows);
        $blocked = $batch->rows()->where('row_number', 2)->firstOrFail();
        $this->assertSame(
            ['This row is correct, but invoice INV-BAD cannot be imported until row(s) 3 are fixed.'],
            $blocked->error_messages,
        );

        $this->assertSame(1, app(ConfirmImportService::class)->confirm($batch));

        $this->assertDatabaseMissing('invoices', ['invoice_no' => 'INV-BAD']);
        $this->assertDatabaseHas('invoices', ['invoice_no' => 'INV-GOOD']);
    }

    public function test_repeated_line_blocks_the_invoice_instead_of_dropping_the_line(): void
    {
        [$customer] = $this->makeCustomer($this->makeZone());
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-REP']);
        $row = ['INV-REP', '2026-12-15', $customer->customer_code, 'NRM-REP', 5, 50, 'PCS', 'COD', 'MAIN', ''];

        $batch = $this->parseRows('test-repeated', [$row, $row]);

        $this->assertSame(0, app(ConfirmImportService::class)->confirm($batch));
        $this->assertDatabaseMissing('invoices', ['invoice_no' => 'INV-REP']);
    }

    public function test_confirm_skips_incomplete_invoice_from_a_batch_validated_earlier(): void
    {
        [$customer] = $this->makeCustomer($this->makeZone());
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-OLD']);
        $batch = $this->parseRows('test-old', [
            ['INV-OLD', '2026-12-15', $customer->customer_code, 'NRM-OLD', 5, 50, 'PCS', 'COD', 'MAIN', ''],
            ['INV-OLD', '2026-12-15', $customer->customer_code, 'ITM-UNKNOWN', 1, 10, 'PCS', 'COD', 'MAIN', ''],
        ]);
        $batch->rows()->where('row_number', 2)->update(['status' => UploadRowStatus::OK->value]);

        $this->assertSame(0, app(ConfirmImportService::class)->confirm($batch));
        $this->assertDatabaseMissing('invoices', ['invoice_no' => 'INV-OLD']);
    }

    public function test_file_with_customer_missing_zone_is_validated_with_hold_rows(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        $address->update(['zone_id' => null]);
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-HOLD']);

        $batch = $this->parseRows('test-hold', [
            ['INV-HOLD', '2026-12-15', $customer->customer_code, 'NRM-HOLD', 5, 50, 'PCS', 'COD', '', ''],
        ]);

        $this->assertSame(UploadBatchStatus::VALIDATED, $batch->status);
        $this->assertSame(1, (int) $batch->hold_rows);
    }

    public function test_missing_required_column_rejects_whole_file(): void
    {
        $mapping = $this->defaultMapping();
        $headers = ['Invoice No', 'Invoice Date', 'Customer Code', 'Qty', 'Amount']; // no Item Code

        $this->writeXlsx('uploads/test-missing.xlsx', [
            ['INV-T1', '2026-12-15', 'CUST-001', 1, 10],
        ], $headers);

        $batch = UploadBatch::create([
            'file_name' => 'test-missing.xlsx',
            'storage_path' => 'uploads/test-missing.xlsx',
            'excel_mapping_id' => $mapping->id,
            'status' => UploadBatchStatus::PARSING,
        ]);

        try {
            app(ExcelParseService::class)->parse($batch);
            $this->fail('Expected MISSING_COLUMNS BusinessRuleException');
        } catch (BusinessRuleException $e) {
            $this->assertSame('MISSING_COLUMNS', $e->errorCode);
        }
    }

    public function test_columns_are_matched_by_alternative_names_below_a_title_row(): void
    {
        $mapping = $this->defaultMapping();
        [$customer] = $this->makeCustomer($this->makeZone());
        $this->makeProduct(DeliveryType::FROZEN, ['item_code' => 'FRZ-ALT']);

        $path = Storage::disk('local')->path('uploads/test-alt.xlsx');
        @mkdir(dirname($path), 0777, true);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Company Name : CAMKO BROTHERS CO. LTD. / 15/Dec/2026 ~ 15/Dec/2026'],
            ['Date-No.', 'Sales No.', 'Customer Code', 'Customer Name', 'Product Code', 'Quantity', 'Total Pretax Amount', 'Invoice Date:', 'Location Code'],
            ['15/Dec/2026 -22', 'CKBTI2026-019974', $customer->customer_code, 'Korea Town', 'FRZ-ALT', '1,200', '4,072.00', '15/Dec/2026 ', '99310'],
        ], null, 'A1');
        (new Xlsx($spreadsheet))->save($path);

        $batch = UploadBatch::create([
            'file_name' => 'test-alt.xlsx',
            'storage_path' => 'uploads/test-alt.xlsx',
            'excel_mapping_id' => $mapping->id,
            'status' => UploadBatchStatus::PARSING,
        ]);

        app(ExcelParseService::class)->parse($batch);

        $batch->refresh();
        $this->assertSame(UploadBatchStatus::VALIDATED, $batch->status);
        $this->assertSame(1, (int) $batch->ok_rows);
        $this->assertSame(2, $batch->column_matches['header_row']);
        $this->assertSame('Sales No.', $batch->column_matches['matched']['invoice_no']);
        $this->assertSame('Invoice Date:', $batch->column_matches['matched']['invoice_date']);
        $this->assertSame('Total Pretax Amount', $batch->column_matches['matched']['amount']);
        $this->assertEqualsCanonicalizing(['Date-No.', 'Customer Name', 'Location Code'], $batch->column_matches['ignored']);

        $row = $batch->rows()->firstOrFail();
        $this->assertSame('CKBTI2026-019974', $row->mapped_json['invoice_no']);
        $this->assertSame('2026-12-15', $row->mapped_json['invoice_date']);
        $this->assertEquals(1200, $row->mapped_json['qty']);
        $this->assertEquals(4072, $row->mapped_json['amount']);
    }

    public function test_missing_columns_message_names_what_was_found(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $mapping = $this->defaultMapping();

        $path = Storage::disk('local')->path('uploads/test-summary.xlsx');
        @mkdir(dirname($path), 0777, true);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Company Name : CAMKO BROTHERS CO. LTD.'],
            ['Sales No.', 'Customer Code', 'Item Name (Summary)', 'Total Pretax Amount', 'Invoice Date:'],
            ['CKBTI2026-019974', 'G1-73-01', '(F)Binggrae Pangtoa/180ml and 5 more', 79.84, '15/Dec/2026'],
        ], null, 'A1');
        (new Xlsx($spreadsheet))->save($path);

        $sales = User::factory()->create();
        $sales->assignRole(Role::SALES->value);

        $response = $this->actingAs($sales, 'sanctum')->post('/api/v1/upload-batches', [
            'file' => new UploadedFile($path, 'summary.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'excel_mapping_id' => $mapping->id,
        ]);

        $response->assertCreated();
        $batch = UploadBatch::findOrFail($response->json('data.id'));
        $this->assertSame(UploadBatchStatus::FAILED, $batch->status);
        $this->assertStringContainsString('Missing required column(s) in file: Item Code, Qty', $batch->failure_message);
        $this->assertStringContainsString('Invoice No ← "Sales No."', $batch->failure_message);
        $this->assertSame(['item_code', 'qty'], $batch->column_matches['missing']);
        $this->assertSame(0, $batch->rows()->count());
    }

    public function test_unconfirmed_upload_can_be_deleted_but_confirmed_or_parsing_cannot(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $mapping = $this->defaultMapping();
        [$customer] = $this->makeCustomer($this->makeZone());
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-DEL']);
        $sales = User::factory()->create();
        $sales->assignRole(Role::SALES->value);

        $upload = function (string $invoiceNo) use ($customer, $mapping, $sales): UploadBatch {
            $path = $this->writeXlsx("uploads/{$invoiceNo}.xlsx", [
                [$invoiceNo, '2026-12-15', $customer->customer_code, 'NRM-DEL', 5, 50, 'PCS', 'COD', 'MAIN', ''],
            ]);
            $response = $this->actingAs($sales, 'sanctum')->post('/api/v1/upload-batches', [
                'file' => new UploadedFile($path, "{$invoiceNo}.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'excel_mapping_id' => $mapping->id,
            ])->assertCreated();

            return UploadBatch::findOrFail($response->json('data.id'));
        };

        // VALIDATED (never confirmed): rows and the stored file are removed.
        $validated = $upload('INV-DEL-1');
        $this->assertSame(1, $validated->rows()->count());
        $this->assertTrue(Storage::disk('local')->exists($validated->storage_path));

        $this->actingAs($sales, 'sanctum')->deleteJson("/api/v1/upload-batches/{$validated->id}")
            ->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('upload_batches', ['id' => $validated->id]);
        $this->assertDatabaseMissing('upload_rows', ['batch_id' => $validated->id]);
        $this->assertFalse(Storage::disk('local')->exists($validated->storage_path));

        // CONFIRMED: its invoices exist, so it is protected.
        $confirmed = $upload('INV-DEL-2');
        $this->actingAs($sales, 'sanctum')->postJson("/api/v1/upload-batches/{$confirmed->id}/confirm")->assertOk();
        $this->actingAs($sales, 'sanctum')->deleteJson("/api/v1/upload-batches/{$confirmed->id}")
            ->assertStatus(422)->assertJsonPath('code', 'BATCH_ALREADY_CONFIRMED');
        $this->assertDatabaseHas('upload_batches', ['id' => $confirmed->id]);

        // PARSING: blocked while it may still be running, allowed once it looks stuck.
        $parsing = UploadBatch::create(['file_name' => 'stuck.xlsx', 'storage_path' => 'uploads/stuck.xlsx', 'status' => UploadBatchStatus::PARSING]);
        $this->actingAs($sales, 'sanctum')->deleteJson("/api/v1/upload-batches/{$parsing->id}")
            ->assertStatus(422)->assertJsonPath('code', 'BATCH_STILL_PARSING');

        $this->travel(11)->minutes();
        $this->actingAs($sales, 'sanctum')->deleteJson("/api/v1/upload-batches/{$parsing->id}")->assertOk();
        $this->assertDatabaseMissing('upload_batches', ['id' => $parsing->id]);
    }

    public function test_upload_api_flow(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $mapping = $this->defaultMapping();
        [$customer] = $this->makeCustomer($this->makeZone());
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-API']);

        $path = $this->writeXlsx('uploads/api-flow.xlsx', [
            ['INV-API-1', '2026-12-15', $customer->customer_code, 'NRM-API', 5, 50, 'PCS', 'COD', 'MAIN', ''],
        ]);

        $sales = User::factory()->create();
        $sales->assignRole(Role::SALES->value);

        $response = $this->actingAs($sales, 'sanctum')
            ->post('/api/v1/upload-batches', [
                'file' => new UploadedFile($path, 'api-flow.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'excel_mapping_id' => $mapping->id,
            ]);

        $response->assertCreated();
        $this->assertSame('VALIDATED', $response->json('data.status')); // sync queue in tests
        $batchId = $response->json('data.id');

        $this->actingAs($sales, 'sanctum')
            ->postJson("/api/v1/upload-batches/{$batchId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.invoices_created', 1);

        $this->assertDatabaseHas('invoices', ['invoice_no' => 'INV-API-1']);
    }
}

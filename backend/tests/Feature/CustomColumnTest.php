<?php

namespace Tests\Feature;

use App\Enums\CustomColumnTable;
use App\Enums\DeliveryType;
use App\Enums\Role;
use App\Enums\UploadBatchStatus;
use App\Enums\UploadRowStatus;
use App\Models\CustomColumn;
use App\Models\ExcelMapping;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\UploadBatch;
use App\Models\User;
use App\Services\Upload\ColumnMatcher;
use App\Services\Upload\ConfirmImportService;
use App\Services\Upload\ExcelParseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class CustomColumnTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
    }

    private function actingAsRole(Role $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->actingAs($user, 'sanctum');
    }

    /** @param list<string>|null $options */
    private function column(CustomColumnTable $table, string $label, string $type = 'TEXT', ?array $options = null): CustomColumn
    {
        return CustomColumn::create(['table_name' => $table, 'label' => $label, 'type' => $type, 'options' => $options]);
    }

    /** @param list<list<mixed>> $rows */
    private function xlsx(array $rows): string
    {
        Storage::disk('local')->put('test.xlsx', '');
        $path = Storage::disk('local')->path('test.xlsx');
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows, null, 'A1');
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_admin_adds_renames_and_deletes_a_column_without_losing_values(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $key = $this->postJson('/api/v1/custom-columns', ['table' => 'customers', 'label' => 'Contact person', 'type' => 'TEXT'])
            ->assertCreated()->json('data.key');
        $id = $this->postJson('/api/v1/customers', ['customer_code' => 'C-1', 'name' => 'ABC', 'custom_fields' => [$key => 'Dara']])
            ->assertCreated()->assertJsonPath("data.custom_fields.{$key}", 'Dara')->json('data.id');

        $column = CustomColumn::sole();
        $this->putJson("/api/v1/custom-columns/{$column->id}", ['label' => 'Contact name'])
            ->assertOk()->assertJsonPath('data.label', 'Contact name')->assertJsonPath('data.type', 'TEXT');
        $this->putJson("/api/v1/customers/{$id}", ['name' => 'ABC Mart'])->assertOk()->assertJsonPath("data.custom_fields.{$key}", 'Dara');

        $this->deleteJson("/api/v1/custom-columns/{$column->id}")->assertOk();
        $this->getJson('/api/v1/custom-columns?table=customers')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('customers', ['id' => $id, "custom_fields->{$key}" => 'Dara']);
    }

    public function test_column_name_must_be_new_for_that_table(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $this->column(CustomColumnTable::PRODUCTS, 'Brand');

        foreach (['brand ', 'Item Code', '---'] as $label) {
            $this->postJson('/api/v1/custom-columns', ['table' => 'products', 'label' => $label, 'type' => 'TEXT'])
                ->assertUnprocessable()->assertJsonValidationErrors('label');
        }
        $this->postJson('/api/v1/custom-columns', ['table' => 'customers', 'label' => 'Brand', 'type' => 'TEXT'])->assertCreated();
        $this->postJson('/api/v1/custom-columns', ['table' => 'products', 'label' => 'Grade', 'type' => 'LIST'])
            ->assertUnprocessable()->assertJsonValidationErrors('options');
    }

    public function test_only_settings_managers_change_columns_but_sales_can_see_them(): void
    {
        $column = $this->column(CustomColumnTable::CUSTOMERS, 'Area');
        $this->actingAsRole(Role::SALES);

        $this->getJson('/api/v1/custom-columns?table=customers')->assertOk()->assertJsonPath('data.0.label', 'Area');
        $this->postJson('/api/v1/custom-columns', ['table' => 'customers', 'label' => 'X', 'type' => 'TEXT'])->assertForbidden();
        $this->putJson("/api/v1/custom-columns/{$column->id}", ['label' => 'X'])->assertForbidden();
        $this->deleteJson("/api/v1/custom-columns/{$column->id}")->assertForbidden();
    }

    public function test_values_must_fit_the_column_type_and_can_be_cleared(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $number = $this->column(CustomColumnTable::PRODUCTS, 'Shelf life', 'NUMBER')->key;
        $date = $this->column(CustomColumnTable::PRODUCTS, 'Launch', 'DATE')->key;
        $yesNo = $this->column(CustomColumnTable::PRODUCTS, 'Halal', 'YES_NO')->key;
        $list = $this->column(CustomColumnTable::PRODUCTS, 'Grade', 'LIST', ['A', 'B']);
        $url = '/api/v1/products/'.$this->makeProduct(DeliveryType::FROZEN)->id;

        foreach ([[$number, 'abc'], [$number, '1e999'], [$date, '31/12/2026'], [$yesNo, 'maybe'], [$list->key, 'C']] as [$key, $bad]) {
            $this->putJson($url, ['custom_fields' => [$key => $bad]])->assertUnprocessable()->assertJsonValidationErrors("custom_fields.{$key}");
        }

        $this->putJson($url, ['custom_fields' => [$number => '12.5', $date => '2026-12-31', $yesNo => false, $list->key => 'A', 'c999' => 'x']])->assertOk();
        $this->assertEquals([$number => 12.5, $date => '2026-12-31', $yesNo => false, $list->key => 'A'], Product::sole()->custom_fields);

        $list->update(['options' => ['B']]);
        $this->putJson($url, ['custom_fields' => [$list->key => 'A', $number => null]])->assertOk();
        $this->assertEquals([$date => '2026-12-31', $yesNo => false, $list->key => 'A'], Product::sole()->custom_fields);
    }

    public function test_changing_the_type_converts_existing_values(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $column = $this->column(CustomColumnTable::PRODUCTS, 'Info');
        $product = Product::factory()->create(['custom_fields' => [$column->key => '1,200.5', 'c999' => 'other']]);
        $url = "/api/v1/custom-columns/{$column->id}";

        $this->putJson($url, ['label' => 'Info', 'type' => 'NUMBER'])->assertOk()->assertJsonPath('data.type', 'NUMBER');
        $this->assertEquals([$column->key => 1200.5, 'c999' => 'other'], $product->refresh()->custom_fields);

        $this->putJson($url, ['label' => 'Info', 'type' => 'TEXT'])->assertOk();
        $this->assertSame('1200.5', $product->refresh()->custom_fields[$column->key]);
    }

    public function test_type_change_is_refused_when_a_value_does_not_fit(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $column = $this->column(CustomColumnTable::PRODUCTS, 'Info');
        $good = Product::factory()->create(['item_code' => 'P-1', 'custom_fields' => [$column->key => '31/12/2026']]);
        Product::factory()->create(['item_code' => 'P-2', 'custom_fields' => [$column->key => 'May']]);
        $deleted = Product::factory()->create(['custom_fields' => [$column->key => 'old']]);
        $deleted->delete();
        $url = "/api/v1/custom-columns/{$column->id}";

        $message = $this->putJson($url, ['label' => 'New name', 'type' => 'DATE'])->assertUnprocessable()->json('message');
        $this->assertStringContainsString('1 record(s)', $message);
        $this->assertStringContainsString('P-2 has "May"', $message);
        $this->assertSame('Info', $column->refresh()->label);
        $this->assertSame('31/12/2026', $good->refresh()->custom_fields[$column->key]);

        Product::query()->where('item_code', 'P-2')->update(['custom_fields' => null]);
        $this->putJson($url, ['label' => 'New name', 'type' => 'DATE'])->assertOk();
        $this->assertSame('2026-12-31', $good->refresh()->custom_fields[$column->key]);
        $this->assertNull(Product::withTrashed()->find($deleted->id)->custom_fields);
    }

    public function test_admin_renames_hides_and_moves_columns_of_a_table(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $key = $this->column(CustomColumnTable::INVOICES, 'PO number')->key;
        $layout = ['order' => ['invoice_no', $key, 'zone'], 'hidden' => ['zone'], 'labels' => ['payment_terms' => 'Payment']];

        $this->putJson('/api/v1/column-layouts/invoices', $layout)->assertOk();
        $this->getJson('/api/v1/custom-columns?table=invoices')->assertOk()->assertJsonPath('layout', $layout);
        $this->getJson('/api/v1/custom-columns?table=customers')->assertJsonPath('layout.order', []);

        $this->postJson('/api/v1/custom-columns', ['table' => 'invoices', 'label' => 'payment', 'type' => 'TEXT'])
            ->assertJsonValidationErrors('label');
        $this->assertArrayNotHasKey('column_layout.invoices', $this->getJson('/api/v1/settings')->json('data.values'));
    }

    public function test_invalid_column_layouts_are_refused(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $this->column(CustomColumnTable::PRODUCTS, 'Brand');
        $valid = ['order' => [], 'hidden' => [], 'labels' => []];
        $allKeys = [...array_keys(CustomColumnTable::PRODUCTS->builtInColumns()), CustomColumn::sole()->key];

        foreach ([
            'order.0' => ['order' => ['unknown']],
            'hidden' => ['hidden' => $allKeys],
            'labels' => ['labels' => ['unit' => 'BRAND']],
        ] as $error => $change) {
            $this->putJson('/api/v1/column-layouts/products', [...$valid, ...$change])->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->putJson('/api/v1/column-layouts/users', $valid)->assertNotFound();

        $this->actingAsRole(Role::SALES);
        $this->putJson('/api/v1/column-layouts/products', $valid)->assertForbidden();
    }

    public function test_invoice_values_are_edited_by_users_who_manage_uploads(): void
    {
        $key = $this->column(CustomColumnTable::INVOICES, 'PO number')->key;
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        $invoice = Invoice::create([
            'invoice_no' => 'INV-1', 'invoice_date' => '2026-12-17', 'customer_id' => $customer->id, 'customer_address_id' => $address->id,
            'amount' => 1, 'payment_terms' => 'COD', 'status' => 'UPLOADED', 'imported_at' => now(),
        ]);
        $url = "/api/v1/invoices/{$invoice->id}/custom-fields";

        $this->actingAsRole(Role::ACCOUNTING);
        $this->putJson($url, ['custom_fields' => [$key => 'PO-7']])->assertForbidden();

        $this->actingAsRole(Role::SALES);
        $this->putJson($url, ['custom_fields' => [$key => 'PO-7'], 'amount' => 999])->assertOk();
        $this->getJson('/api/v1/invoices')->assertJsonPath("data.0.custom_fields.{$key}", 'PO-7')->assertJsonPath('data.0.amount', 1);
    }

    public function test_product_import_fills_added_columns_and_reports_bad_cells(): void
    {
        $this->actingAsRole(Role::ADMIN);
        $brand = $this->column(CustomColumnTable::PRODUCTS, 'Brand')->key;
        $halal = $this->column(CustomColumnTable::PRODUCTS, 'Halal?', 'YES_NO')->key;
        $launch = $this->column(CustomColumnTable::PRODUCTS, 'Launch', 'DATE')->key;
        Product::factory()->create(['item_code' => 'P-1', 'custom_fields' => [$brand => 'Bingo']]);

        $file = $this->xlsx([
            ['Item Code', 'Name', 'Delivery Type', 'BRAND', 'Halal', 'Launch'],
            ['P-1', 'Kimchi', 'C', null, 'Y', 46371],
            ['P-2', 'Salt', 'N', 'CKB', 'perhaps', null],
        ]);
        $this->postJson('/api/v1/products/import', ['file' => new UploadedFile($file, 'p.xlsx', null, null, true)])
            ->assertOk()->assertJsonPath('data.updated', 1)->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.errors', ['Row 3: Halal? must be Yes or No.']);

        $this->assertEquals([$brand => 'Bingo', $halal => true, $launch => '2026-12-15'], Product::sole()->custom_fields);
    }

    public function test_invoice_upload_fills_added_columns(): void
    {
        Queue::fake();
        $po = $this->column(CustomColumnTable::INVOICES, 'PO number')->key;
        $boxes = $this->column(CustomColumnTable::INVOICES, 'Boxes', 'NUMBER')->key;
        $ref = $this->column(CustomColumnTable::INVOICES, 'Ref');
        [$customer] = $this->makeCustomer($this->makeZone());
        $first = $this->makeProduct(DeliveryType::FROZEN)->item_code;
        $second = $this->makeProduct(DeliveryType::CHILL)->item_code;
        $mapping = ExcelMapping::create(['name' => 'M', 'layout' => 'LINE', 'header_row' => 1, 'mapping' => [], 'is_default' => true]);
        $this->xlsx([
            ['Invoice No', 'Invoice Date', 'Customer Code', 'Item Code', 'Qty', 'Amount', 'PO Number', 'Boxes', 'Ref'],
            ['INV-1', '2026-12-17', $customer->customer_code, $first, 1, 10, null, '1,200', 'abc'],
            ['INV-1', '2026-12-17', $customer->customer_code, $second, 1, 10, 'PO-7', null, null],
            ['INV-2', '2026-12-17', $customer->customer_code, $first, 1, 10, null, 'many', null],
        ]);
        $batch = UploadBatch::create([
            'file_name' => 'test.xlsx', 'storage_path' => 'test.xlsx', 'excel_mapping_id' => $mapping->id,
            'uploaded_by' => User::factory()->create()->id, 'status' => UploadBatchStatus::PARSING,
        ]);

        app(ExcelParseService::class)->parse($batch);
        $bad = $batch->rows()->where('invoice_no', 'INV-2')->sole();
        $this->assertSame(UploadRowStatus::ERROR, $bad->status);
        $this->assertSame(['Boxes must be a number.'], $bad->error_messages);

        // An admin changes a type while the upload waits: the value that no longer fits is left out.
        $ref->update(['type' => 'NUMBER']);
        $this->assertSame(1, app(ConfirmImportService::class)->confirm($batch->refresh()));
        $this->assertEquals([$po => 'PO-7', $boxes => 1200], Invoice::sole()->custom_fields);
    }

    public function test_added_column_takes_its_header_only_after_required_and_mapped_fields(): void
    {
        $required = ['Invoice No', 'Invoice Date', 'Customer Code', 'Barcode', 'Qty', 'Amount'];
        $matcher = new ColumnMatcher;

        $fields = $matcher->match([...$required, 'Note'], [], ['c1' => 'Note', 'c2' => 'Barcode'])['fields'];
        $this->assertSame(6, $fields['c1']);
        $this->assertSame(3, $fields['item_code']);
        $this->assertArrayNotHasKey('remarks', $fields);
        $this->assertArrayNotHasKey('c2', $fields);

        $this->assertSame(6, $matcher->match([...$required, 'Note'], ['remarks' => 'Note'], ['c1' => 'Note'])['fields']['remarks']);
    }
}

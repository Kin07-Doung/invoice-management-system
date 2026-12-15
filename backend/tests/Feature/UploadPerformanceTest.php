<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\UploadBatchStatus;
use App\Models\ExcelMapping;
use App\Models\Invoice;
use App\Models\UploadBatch;
use App\Services\Delivery\ProcessInvoiceService;
use App\Services\Upload\ConfirmImportService;
use App\Services\Upload\ExcelParseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

/** Brief §7.2 step 6: a 5,000-row file must validate (and import) in about 30 seconds. */
class UploadPerformanceTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    public function test_five_thousand_rows_parse_and_confirm_within_thirty_seconds(): void
    {
        Storage::fake('local');
        ExcelMapping::create([
            'name' => 'Perf mapping', 'layout' => 'LINE', 'header_row' => 1, 'date_format' => 'Y-m-d', 'is_default' => true,
            'mapping' => [
                'invoice_no' => 'Invoice No', 'invoice_date' => 'Invoice Date', 'customer_code' => 'Customer Code',
                'item_code' => 'Item Code', 'qty' => 'Qty', 'amount' => 'Amount',
            ],
        ]);

        $zone = $this->makeZone();
        $customers = collect(range(1, 30))->map(fn () => $this->makeCustomer($zone)[0]);
        $products = collect([DeliveryType::FROZEN, DeliveryType::CHILL, DeliveryType::NORMAL])
            ->flatMap(fn ($type) => collect(range(1, 10))->map(fn () => $this->makeProduct($type)));

        $rows = [['Invoice No', 'Invoice Date', 'Customer Code', 'Item Code', 'Qty', 'Amount']];
        for ($i = 0; $i < 5000; $i++) {
            $invoice = intdiv($i, 5); // 1,000 invoices x 5 lines
            $rows[] = ['PERF-'.str_pad((string) $invoice, 5, '0', STR_PAD_LEFT), now()->toDateString(),
                $customers[$invoice % 30]->customer_code, $products[$i % 30]->item_code, 2, 20];
        }
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows);
        $path = Storage::disk('local')->path('uploads/perf.xlsx');
        @mkdir(dirname($path), 0777, true);
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets(); // free the 5,000-row workbook before the timed run
        unset($spreadsheet, $rows);
        gc_collect_cycles();

        $batch = UploadBatch::create(['file_name' => 'perf.xlsx', 'storage_path' => 'uploads/perf.xlsx', 'status' => UploadBatchStatus::PARSING]);

        $start = microtime(true);
        app(ExcelParseService::class)->parse($batch);
        $parseSeconds = microtime(true) - $start;

        $batch->refresh();
        $this->assertSame(5000, (int) $batch->total_rows);
        $this->assertSame(5000, (int) $batch->ok_rows, (string) $batch->failure_message);

        Queue::fake(); // processing runs on the queue worker in production; timed separately below
        $start = microtime(true);
        $created = app(ConfirmImportService::class)->confirm($batch);
        $confirmSeconds = microtime(true) - $start;
        $this->assertSame(1000, $created);

        $start = microtime(true);
        foreach (Invoice::all() as $invoice) {
            app(ProcessInvoiceService::class)->process($invoice);
        }
        $processSeconds = microtime(true) - $start;
        $this->assertSame(0, Invoice::doesntHave('jobs')->count());

        fwrite(STDERR, sprintf("\n[perf] parse+validate 5,000 rows: %.1fs | confirm 1,000 invoices: %.1fs | split+schedule (queue): %.1fs\n",
            $parseSeconds, $confirmSeconds, $processSeconds));
        $this->assertLessThan(30, $parseSeconds, 'parse + validate');
        $this->assertLessThan(30, $confirmSeconds, 'confirm import');
    }
}

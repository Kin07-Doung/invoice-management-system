<?php

namespace App\Console\Commands;

use App\Enums\DeliveryType;
use App\Models\Customer;
use App\Models\ExcelMapping;
use App\Models\Product;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Generates the sample invoice-upload template (.xlsx) matching the default Excel mapping.
 */
class MakeSampleExcelCommand extends Command
{
    protected $signature = 'idms:make-sample-excel {path?}';

    protected $description = 'Generate the sample invoice upload Excel template';

    /** @var array<string, string> fallback system field => Excel header */
    private const FALLBACK_HEADERS = [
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
    ];

    public function handle(): int
    {
        $mapping = ExcelMapping::defaultTemplate();
        $headers = self::FALLBACK_HEADERS;
        if ($mapping) {
            foreach ((array) $mapping->mapping as $field => $label) {
                if (isset($headers[$field]) && trim((string) $label) !== '') {
                    $headers[$field] = (string) $label;
                }
            }
        }

        $customer = Customer::query()->where('active', true)->orderBy('customer_code')->first();
        $customerCode = $customer?->customer_code ?? 'CUST-001';
        $terms = $customer?->payment_terms?->value ?? 'COD';

        $sampleRows = [];
        $today = now()->toDateString();
        $invoiceNo = 'INV-'.now()->format('Ymd').'-0001';
        foreach ([DeliveryType::FROZEN, DeliveryType::CHILL, DeliveryType::NORMAL] as $i => $type) {
            $product = Product::query()
                ->where('active', true)
                ->where('delivery_type', $type->value)
                ->orderBy('item_code')
                ->first();
            if ($product === null) {
                continue;
            }
            $sampleRows[] = [
                'invoice_no' => $invoiceNo,
                'invoice_date' => $today,
                'customer_code' => $customerCode,
                'item_code' => $product->item_code,
                'qty' => $i === 2 ? 24 : 10,
                'amount' => $i === 2 ? 288.00 : 150.00,
                'unit' => $product->unit,
                'payment_terms' => $terms,
                'address_code' => $customer?->defaultAddress?->address_code ?? '',
                'remarks' => 'Sample line — edit or delete before uploading for real.',
            ];
        }

        if ($sampleRows === []) {
            $this->error('No active products with F/C/N types found — seed master data first (php artisan db:seed).');

            return self::FAILURE;
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([array_values($headers)], null, 'A1');
        $sheet->fromArray(array_map(fn ($r) => array_values($r), $sampleRows), null, 'A2');

        $path = $this->argument('path') ?: storage_path('app/sample-invoice-upload.xlsx');
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        (new Xlsx($spreadsheet))->save($path);

        $this->info("Sample template written to {$path}");

        return self::SUCCESS;
    }
}

<?php

namespace App\Services\Upload;

use App\Enums\CustomColumnTable;
use App\Enums\PaymentTerms;
use App\Enums\UploadBatchStatus;
use App\Enums\UploadRowStatus;
use App\Exceptions\BusinessRuleException;
use App\Jobs\ProcessInvoiceJob;
use App\Models\CustomColumn;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Product;
use App\Models\UploadBatch;
use App\Models\UploadRow;
use App\Services\CustomFields\CustomFieldService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Confirm import (brief §7.2 step 5): OK rows become invoices + lines in one transaction,
 * then each invoice is queued for automatic processing (classify → schedule).
 * An invoice with any non-OK row is skipped completely, so it is never created with items missing.
 * Header-layout rows may carry extra items in a `lines` JSON cell.
 */
class ConfirmImportService
{
    /** @var array<string, Customer> per-confirm lookup cache (a batch repeats the same codes) */
    private array $customers = [];

    /** @var array<string, CustomerAddress|null> */
    private array $addresses = [];

    /** @var array<string, Product> */
    private array $products = [];

    /** @var Collection<int, CustomColumn>|null */
    private ?Collection $customColumns = null;

    public function __construct(private readonly CustomFieldService $customFields) {}

    /**
     * @return int number of invoices created
     */
    public function confirm(UploadBatch $batch, ?int $userId = null): int
    {
        return DB::transaction(function () use ($batch, $userId) {
            $batch = UploadBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->status === UploadBatchStatus::CONFIRMED) {
                return (int) $batch->invoices_created;
            }
            if ($batch->status === UploadBatchStatus::CANCELLED) {
                throw new BusinessRuleException('This upload batch was cancelled and cannot be confirmed.', 'BATCH_CANCELLED');
            }
            if ($batch->status !== UploadBatchStatus::VALIDATED) {
                throw new BusinessRuleException(
                    "This upload batch is {$batch->status->value} and cannot be confirmed until validation has finished.",
                    'BATCH_NOT_VALIDATED');
            }

            $rows = $batch->rows()
                ->where('status', UploadRowStatus::OK->value)
                ->whereNotIn('invoice_no', UploadRow::query()
                    ->select('invoice_no')
                    ->where('batch_id', $batch->id)
                    ->where('status', '!=', UploadRowStatus::OK->value)
                    ->whereNotNull('invoice_no'))
                ->orderBy('row_number')
                ->get();

            $created = 0;
            foreach ($rows->groupBy(fn ($r) => (string) data_get($r->mapped_json, 'invoice_no')) as $invoiceNo => $group) {
                $invoice = $this->createInvoice($batch, (string) $invoiceNo, $group, $userId);
                UploadRow::query()->whereIn('id', $group->pluck('id'))->update(['invoice_id' => $invoice->id]);
                ProcessInvoiceJob::dispatch($invoice->id)->afterCommit();
                $created++;
            }

            $batch->update([
                'status' => UploadBatchStatus::CONFIRMED,
                'invoices_created' => $created,
                'confirmed_at' => now(),
                'confirmed_by' => $userId ?? $batch->uploaded_by,
            ]);

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function fittingCustomFields(array $values): array
    {
        if ($values === []) {
            return [];
        }
        $this->customColumns ??= $this->customFields->columns(CustomColumnTable::INVOICES);

        return $this->customFields->fitting($this->customColumns, $values);
    }

    private function createInvoice(UploadBatch $batch, string $invoiceNo, $group, ?int $userId): Invoice
    {
        $first = (array) $group->first()->mapped_json;
        $customerCode = (string) ($first['customer_code'] ?? '');
        $customer = $this->customers[$customerCode] ??= Customer::query()->where('customer_code', $customerCode)->first()
            ?? throw new BusinessRuleException("Unknown customer: {$customerCode}", 'UNKNOWN_CUSTOMER');

        $addressCode = $first['address_code'] ?? null;
        $address = $this->addresses[$customerCode.'|'.$addressCode] ??= $addressCode
            ? $customer->addresses()->where('address_code', $addressCode)->first()
            : $customer->defaultAddress;
        if ($address === null) {
            throw new BusinessRuleException("Customer {$customerCode} has no delivery address.", 'MISSING_ADDRESS');
        }

        $invoiceDate = CarbonImmutable::parse((string) ($first['invoice_date'] ?? now()->toDateString()));
        $terms = isset($first['payment_terms']) && $first['payment_terms'] !== ''
            ? PaymentTerms::from((string) $first['payment_terms'])
            : $customer->payment_terms;

        $linesData = [];
        $customFields = []; // an invoice has one value per added column: the first one filled in on its rows
        foreach ($group as $row) {
            $data = (array) $row->mapped_json;
            $customFields += (array) ($data['custom_fields'] ?? []);
            if (! empty($data['lines']) && is_array($data['lines'])) {
                foreach ($data['lines'] as $item) {
                    $qty = (float) ($item['qty'] ?? 0);
                    $linesData[] = [
                        'item_code' => (string) ($item['item_code'] ?? ''),
                        'qty' => $qty,
                        'amount' => isset($item['amount']) ? (float) $item['amount']
                            : (isset($item['line_amount']) ? (float) $item['line_amount']
                            : round($qty * (float) ($item['unit_price'] ?? 0), 2)),
                        'unit' => $item['unit'] ?? ($data['unit'] ?? null),
                    ];
                }
            } else {
                $linesData[] = [
                    'item_code' => (string) ($data['item_code'] ?? ''),
                    'qty' => (float) ($data['qty'] ?? 0),
                    'amount' => (float) ($data['amount'] ?? ($data['line_amount'] ?? 0)),
                    'unit' => $data['unit'] ?? null,
                ];
            }
        }

        $invoice = Invoice::create([
            'invoice_no' => $invoiceNo,
            'invoice_date' => $invoiceDate->toDateString(),
            'customer_id' => $customer->id,
            'customer_address_id' => $address->id,
            'amount' => 0,
            'payment_terms' => $terms,
            'batch_id' => $batch->id,
            'status' => 'UPLOADED',
            'due_date' => $terms === PaymentTerms::CREDIT
                ? $invoiceDate->addDays((int) $customer->credit_days)->toDateString()
                : $invoiceDate->toDateString(),
            'remarks' => $first['remarks'] ?? null,
            'custom_fields' => $this->fittingCustomFields($customFields) ?: null,
            'imported_at' => now(),
            'created_by' => $userId ?? $batch->uploaded_by,
        ]);

        $total = 0.0;
        $lineNo = 0;
        foreach ($linesData as $line) {
            $product = $this->products[$line['item_code']] ??= Product::query()->where('item_code', $line['item_code'])->first()
                ?? throw new BusinessRuleException("Unknown item: {$line['item_code']}", 'UNKNOWN_ITEM');
            if ($product->delivery_type === null) {
                throw new BusinessRuleException("Set product type F/C/N for item {$line['item_code']}.", 'PRODUCT_TYPE_MISSING');
            }

            $cartonQty = (float) $product->carton_qty;
            $cartons = $cartonQty > 0 ? round((float) $line['qty'] / $cartonQty, 3) : (float) $line['qty'];
            $lineNo++;
            InvoiceLine::create([
                'invoice_id' => $invoice->id,
                'line_no' => $lineNo,
                'product_id' => $product->id,
                'qty' => $line['qty'],
                'unit' => $line['unit'] ?: $product->unit,
                'amount' => $line['amount'],
                'delivery_type' => $product->delivery_type,
                'cartons' => $cartons,
                'weight_kg' => round($cartons * (float) $product->weight_kg, 3),
            ]);
            $total += (float) $line['amount'];
        }

        $invoice->amount = round($total, 2);
        $invoice->save();

        return $invoice;
    }
}

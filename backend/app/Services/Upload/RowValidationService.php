<?php

namespace App\Services\Upload;

use App\Enums\ExcelLayout;
use App\Enums\PaymentTerms;
use App\Enums\UploadRowStatus;
use App\Models\CustomColumn;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\ExcelMapping;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\CustomFields\CustomFieldService;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Validates one mapped Excel row (brief §7.2). Produces OK / ERROR / DUPLICATE / HOLD with messages.
 *
 * Lookups are memoised per parse run so a 5,000-row file stays fast. One instance = one parse run.
 */
class RowValidationService
{
    /** @var array<string, ?Customer> */
    private array $customers = [];

    /** @var array<string, ?Product> */
    private array $products = [];

    /** @var array<string, bool> */
    private array $invoiceExists = [];

    /** @var array<string, true> */
    private array $seenLines = [];

    /** @var array<string, string> invoice_no => customer_code seen in this file */
    private array $invoiceCustomers = [];

    private ?string $dateFormat = null;

    private ExcelLayout $layout = ExcelLayout::LINE;

    /** @var iterable<CustomColumn> invoice columns added by an admin */
    private iterable $customColumns = [];

    public function setDateFormat(?string $format): static
    {
        $this->dateFormat = $format ?: null;

        return $this;
    }

    public function setLayout(ExcelLayout $layout): static
    {
        $this->layout = $layout;

        return $this;
    }

    /** @param iterable<CustomColumn> $columns */
    public function setCustomColumns(iterable $columns): static
    {
        $this->customColumns = $columns;

        return $this;
    }

    public function flush(): void
    {
        $this->customers = [];
        $this->products = [];
        $this->invoiceExists = [];
        $this->seenLines = [];
        $this->invoiceCustomers = [];
    }

    public static function normalizeHeader(string $header): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($header)) ?? '');
    }

    /**
     * @param  array<string, mixed>  $mapped  system field => raw cell value
     * @return array{status: UploadRowStatus, errors: list<string>, data: array<string, mixed>, customer: ?Customer, product: ?Product, address: ?CustomerAddress}
     */
    public function validate(array $mapped): array
    {
        $errors = [];
        $duplicate = false;
        $data = [];

        $str = function (string $field) use ($mapped): string {
            $value = $mapped[$field] ?? null;

            return $value === null ? '' : trim((string) $value);
        };

        // Header-layout rows may carry all items in a `lines` JSON cell instead of item columns.
        $hasLinesJson = $this->layout === ExcelLayout::HEADER && $str('lines') !== '' && $this->decodeLines($str('lines')) !== null;

        $required = ExcelMapping::REQUIRED_FIELDS;
        if ($hasLinesJson) {
            $required = array_values(array_diff($required, ['item_code', 'qty', 'amount']));
        }
        foreach ($required as $field) {
            if ($str($field) === '') {
                $errors[] = "Missing required field: {$field}";
            }
        }

        $data['invoice_no'] = $str('invoice_no');
        $data['customer_code'] = $str('customer_code');
        $data['item_code'] = $str('item_code');
        $data['unit'] = $str('unit') ?: null;
        $data['address_code'] = $str('address_code') ?: null;
        $data['remarks'] = $str('remarks') ?: null;
        $data['lines'] = $hasLinesJson ? $this->decodeLines($str('lines')) : null;

        // qty / amount
        $data['qty'] = null;
        $qtyRaw = self::cleanNumber($str('qty'));
        if ($qtyRaw !== '') {
            if (! is_numeric($qtyRaw) || (float) $qtyRaw <= 0) {
                $errors[] = 'Qty must be a number greater than 0.';
            } else {
                $data['qty'] = (float) $qtyRaw;
            }
        }
        $data['amount'] = null;
        $amountRaw = self::cleanNumber($str('amount') !== '' ? $str('amount') : $str('line_amount'));
        if ($amountRaw !== '') {
            if (! is_numeric($amountRaw) || (float) $amountRaw < 0) {
                $errors[] = 'Amount must be a number ≥ 0.';
            } else {
                $data['amount'] = (float) $amountRaw;
            }
        }
        $data['line_amount'] = $str('line_amount') ?: null;

        // invoice_date
        $data['invoice_date'] = null;
        if ($str('invoice_date') !== '') {
            $data['invoice_date'] = $this->parseDate($str('invoice_date'));
            if ($data['invoice_date'] === null) {
                $errors[] = "Invalid invoice_date: {$str('invoice_date')}";
            }
        }

        // payment terms (optional; defaults to the customer's terms at confirm time)
        $data['payment_terms'] = null;
        if ($str('payment_terms') !== '') {
            $terms = strtoupper($str('payment_terms'));
            if (PaymentTerms::tryFrom($terms) === null) {
                $errors[] = 'Payment terms must be COD or CREDIT.';
            } else {
                $data['payment_terms'] = $terms;
            }
        }

        $data['custom_fields'] = [];
        foreach ($this->customColumns as $column) {
            if ($str($column->key) === '') {
                continue;
            }
            try {
                $data['custom_fields'][$column->key] = app(CustomFieldService::class)->fromCell($column, $str($column->key), $this);
            } catch (InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
            }
        }

        // duplicate invoice already in the system?
        if ($data['invoice_no'] !== '' && $this->invoiceExists($data['invoice_no'])) {
            $duplicate = true;
            $errors[] = "Invoice {$data['invoice_no']} already exists.";
        }

        // same invoice_no with two different customers inside one file?
        if ($data['invoice_no'] !== '' && $data['customer_code'] !== '') {
            $seenCustomer = $this->invoiceCustomers[$data['invoice_no']] ?? null;
            if ($seenCustomer !== null && $seenCustomer !== $data['customer_code']) {
                $errors[] = "Invoice {$data['invoice_no']} has multiple customers in this file.";
            }
            $this->invoiceCustomers[$data['invoice_no']] = $data['customer_code'];
        }

        // exact duplicate line inside the file?
        if (! $hasLinesJson && $data['invoice_no'] !== '' && $data['item_code'] !== '') {
            $key = implode('|', [$data['invoice_no'], $data['item_code'], $qtyRaw, $amountRaw]);
            if (isset($this->seenLines[$key])) {
                $duplicate = true;
                $errors[] = 'Duplicate line in this file.';
            }
            $this->seenLines[$key] = true;
        }

        // customer + address
        $customer = $data['customer_code'] !== '' ? $this->customer($data['customer_code']) : null;
        if ($data['customer_code'] !== '' && $customer === null) {
            $errors[] = FixSuggestionService::UNKNOWN_CUSTOMER;
        } elseif ($customer !== null && ! $customer->active) {
            $errors[] = 'Customer is inactive.';
        }

        $address = null;
        $missingZoneOrAddress = false;
        if ($customer !== null) {
            $address = $data['address_code']
                ? $customer->addresses()->where('address_code', $data['address_code'])->first()
                : $customer->defaultAddress;
            if ($address === null || $address->zone_id === null) {
                $missingZoneOrAddress = true;
            }
        }

        // product (+ its delivery type)
        $product = null;
        if (! $hasLinesJson && $data['item_code'] !== '') {
            $product = $this->product($data['item_code']);
            if ($product === null) {
                $errors[] = FixSuggestionService::UNKNOWN_ITEM;
            } elseif ($product->delivery_type === null) {
                $errors[] = "Set product type F/C/N for item {$data['item_code']}.";
            }
        }

        $status = match (true) {
            $duplicate => UploadRowStatus::DUPLICATE,
            $errors !== [] => UploadRowStatus::ERROR,
            $missingZoneOrAddress => UploadRowStatus::HOLD,
            default => UploadRowStatus::OK,
        };
        if ($status === UploadRowStatus::HOLD) {
            $errors[] = 'Customer missing zone/address.';
        }

        return [
            'status' => $status,
            'errors' => $errors,
            'data' => $data,
            'customer' => $customer,
            'product' => $product,
            'address' => $address,
        ];
    }

    /** @return list<array<string, mixed>>|null */
    private function decodeLines(string $json): ?array
    {
        $decoded = json_decode($json, true);

        return is_array($decoded) && $decoded !== [] ? $decoded : null;
    }

    private function customer(string $code): ?Customer
    {
        if (! array_key_exists($code, $this->customers)) {
            $this->customers[$code] = Customer::query()->where('customer_code', $code)->first();
        }

        return $this->customers[$code];
    }

    private function product(string $code): ?Product
    {
        if (! array_key_exists($code, $this->products)) {
            $this->products[$code] = Product::query()->where('item_code', $code)->first();
        }

        return $this->products[$code];
    }

    private function invoiceExists(string $invoiceNo): bool
    {
        if (! array_key_exists($invoiceNo, $this->invoiceExists)) {
            $this->invoiceExists[$invoiceNo] = Invoice::query()->where('invoice_no', $invoiceNo)->exists();
        }

        return $this->invoiceExists[$invoiceNo];
    }

    /** Remove thousands separators, spaces and currency signs: "$4,072.00" → "4072.00". */
    public static function cleanNumber(string $value): string
    {
        return preg_replace('/[\s,$៛]/u', '', $value) ?? $value;
    }

    /**
     * Parse a cell date to Y-m-d using the mapping format first, then common formats
     * (e.g. 2026-12-15, 15/12/2026, 15/Dec/2026, 15-Dec-2026) and Excel date serial numbers.
     */
    public function parseDate(string $value): ?string
    {
        $value = trim($value);

        // A date cell may arrive as an Excel serial number (days since 1900), e.g. 46371.
        if (preg_match('/^\d{5}(\.\d+)?$/', $value) === 1) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }

        $formats = array_filter([
            $this->dateFormat,
            'Y-m-d', 'Y/m/d', 'd/m/Y', 'm/d/Y', 'd-m-Y', 'Y-m-d H:i:s',
            'd/M/Y', 'd-M-Y', 'd M Y', 'd/M/y', 'd-M-y', 'd.m.Y',
        ]);

        foreach ($formats as $format) {
            // Plain DateTimeImmutable returns false on a mismatch (Carbon throws), so we can try the next format.
            $parsed = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            $problems = \DateTimeImmutable::getLastErrors();
            if ($parsed !== false && ($problems === false || $problems['warning_count'] === 0)) {
                return $parsed->format('Y-m-d');
            }
        }

        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}

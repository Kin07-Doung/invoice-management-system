<?php

namespace App\Services\Upload;

use App\Models\ExcelMapping;

/**
 * Matches the header cells of an uploaded file to system fields.
 *
 * For each field it first tries the header saved in the Excel mapping, then a list of common
 * alternative names (e.g. "Sales No." or "Invoice Number" for invoice_no). Headers are compared
 * case-insensitively, ignoring punctuation and extra spaces. Columns that match nothing are ignored.
 *
 * Columns added by an admin match on their exact name. They come after the required fields and the headers
 * saved in the mapping, but before the alternative names of optional fields (an added "Note" column wins
 * over "Note" as another name for Remarks).
 */
class ColumnMatcher
{
    /** @var array<string, string> system field => label shown to users */
    public const FIELD_LABELS = [
        'invoice_no' => 'Invoice No',
        'invoice_date' => 'Invoice Date',
        'customer_code' => 'Customer Code',
        'item_code' => 'Item Code',
        'qty' => 'Qty',
        'amount' => 'Amount',
        'unit' => 'Unit',
        'payment_terms' => 'Payment Terms',
        'address_code' => 'Branch Code',
        'line_amount' => 'Line Amount',
        'remarks' => 'Remarks',
        'lines' => 'Lines (JSON)',
    ];

    /** @var array<string, list<string>> system field => alternative header names, most specific first */
    public const SYNONYMS = [
        'invoice_no' => [
            'invoice no', 'invoice number', 'invoice num', 'invoice', 'inv no', 'inv number', 'inv',
            'sales no', 'sales invoice no', 'sales invoice number', 'tax invoice no', 'bill no', 'bill number',
            'document no', 'doc no', 'voucher no',
        ],
        'invoice_date' => [
            'invoice date', 'inv date', 'sales date', 'billing date', 'bill date', 'document date', 'doc date',
            'tax invoice date', 'date',
        ],
        'customer_code' => [
            'customer code', 'customer id', 'customer no', 'customer number', 'cust code', 'cust id', 'cust no',
            'client code', 'client id', 'account code', 'account no', 'buyer code', 'customer',
        ],
        'item_code' => [
            'item code', 'item id', 'item no', 'item number', 'product code', 'product id', 'product no',
            'sku', 'sku code', 'material code', 'article code', 'barcode', 'item',
        ],
        'qty' => [
            'qty', 'quantity', 'sales qty', 'sales quantity', 'qty sold', 'quantity sold', 'order qty',
            'invoice qty', 'delivered qty', 'pcs', 'units',
        ],
        'amount' => [
            'amount', 'total amount', 'net amount', 'sales amount', 'invoice amount', 'total pretax amount',
            'pretax amount', 'amount usd', 'total usd', 'grand total', 'total', 'value',
        ],
        'unit' => ['unit', 'uom', 'unit of measure', 'sales unit'],
        'payment_terms' => ['payment terms', 'payment term', 'payment type', 'payment method', 'terms'],
        'address_code' => [
            'branch code', 'address code', 'ship to code', 'delivery address code', 'branch', 'ship to', 'outlet code',
        ],
        'line_amount' => ['line amount', 'line total', 'item amount'],
        'remarks' => ['remarks', 'remark', 'notes', 'note', 'comments', 'comment', 'memo'],
        'lines' => ['lines', 'items json', 'lines json'],
    ];

    /** Lowercase, turn punctuation into spaces and collapse whitespace: "Invoice Date:" → "invoice date". */
    public static function normalize(string $header): string
    {
        $text = mb_strtolower(trim($header));
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';

        return trim($text);
    }

    /**
     * @param  list<mixed>  $headerCells  header row cells by column index
     * @param  array<string, string>  $configured  system field => header saved in the Excel mapping
     * @param  array<string, string>  $custom  key => name of each column added by an admin
     * @return array{fields: array<string, int>, matched: array<string, string>, missing: list<string>, ignored: list<string>}
     */
    public function match(array $headerCells, array $configured = [], array $custom = []): array
    {
        $labels = array_map(fn ($cell) => trim((string) ($cell ?? '')), array_values($headerCells));

        /** @var array<string, int> $indexByName first column for each normalized header */
        $indexByName = [];
        foreach ($labels as $index => $label) {
            $name = self::normalize($label);
            if ($name !== '' && ! isset($indexByName[$name])) {
                $indexByName[$name] = $index;
            }
        }

        $fields = [];
        $used = [];
        $assign = function (string $field, array $candidates) use ($indexByName, &$fields, &$used): void {
            if (isset($fields[$field])) {
                return;
            }
            foreach ($candidates as $candidate) {
                $index = $indexByName[self::normalize((string) $candidate)] ?? null;
                if ($index !== null && ! isset($used[$index])) {
                    $fields[$field] = $index;
                    $used[$index] = true;

                    return;
                }
            }
        };

        $optional = array_diff(array_keys(self::FIELD_LABELS), ExcelMapping::REQUIRED_FIELDS);
        foreach (ExcelMapping::REQUIRED_FIELDS as $field) {
            $assign($field, [$configured[$field] ?? '', ...self::SYNONYMS[$field]]);
        }
        foreach ($optional as $field) {
            $assign($field, [$configured[$field] ?? '']);
        }
        foreach ($custom as $key => $label) {
            $assign($key, [$label]);
        }
        foreach ($optional as $field) {
            $assign($field, self::SYNONYMS[$field]);
        }

        $matched = [];
        foreach ($fields as $field => $index) {
            $matched[$field] = $labels[$index];
        }

        $ignored = [];
        foreach ($labels as $index => $label) {
            if ($label !== '' && ! isset($used[$index])) {
                $ignored[] = $label;
            }
        }

        return [
            'fields' => $fields,
            'matched' => $matched,
            'missing' => array_values(array_diff(ExcelMapping::REQUIRED_FIELDS, array_keys($fields))),
            'ignored' => $ignored,
        ];
    }
}

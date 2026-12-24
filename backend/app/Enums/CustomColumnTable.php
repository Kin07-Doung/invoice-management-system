<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;
use App\Services\Upload\ColumnMatcher;

/** Lists that an admin can add columns to. */
enum CustomColumnTable: string
{
    use EnumValues;

    case CUSTOMERS = 'customers';
    case PRODUCTS = 'products';
    case INVOICES = 'invoices';

    /**
     * Columns the list has from the start, in their original order (same keys as the frontend).
     *
     * @return array<string, string> key => original name
     */
    public function builtInColumns(): array
    {
        return match ($this) {
            self::CUSTOMERS => ['customer_code' => 'Code', 'name' => 'Name', 'phone' => 'Phone', 'payment_terms' => 'Terms',
                'credit_limit' => 'Credit limit', 'delivery_days' => 'Delivery days', 'default_address' => 'Default zone', 'active' => 'Active'],
            self::PRODUCTS => ['item_code' => 'Item code', 'name' => 'Name', 'delivery_type' => 'Type', 'unit' => 'Unit',
                'carton_qty' => 'Cartons / unit', 'weight_kg' => 'Kg / unit', 'active' => 'Active'],
            self::INVOICES => ['invoice_no' => 'Invoice', 'invoice_date' => 'Date', 'delivery_date' => 'Delivery date', 'customer' => 'Customer',
                'address' => 'Address', 'zone' => 'Zone', 'amount' => 'Amount', 'payment_terms' => 'Terms', 'status' => 'Status', 'jobs' => 'Jobs'],
        };
    }

    /**
     * Names the list already uses, on screen or as an Excel header; a new column cannot reuse them.
     *
     * @return list<string>
     */
    public function builtInLabels(): array
    {
        return match ($this) {
            self::CUSTOMERS => ['Code', 'Customer code', 'Name', 'Phone', 'Telegram chat ID', 'Terms', 'Payment terms', 'Credit days',
                'Credit limit', 'Delivery days', 'Default zone', 'Salesperson', 'Active', 'Actions'],
            self::PRODUCTS => ['Item code', 'Code', 'Name', 'Product name', 'Item name', 'Type', 'Delivery type', 'Unit', 'Carton qty',
                'Qty per carton', 'Cartons / unit', 'Kg / unit', 'Weight', 'Weight kg', 'Volume', 'Volume carton equiv', 'Active', 'Actions'],
            self::INVOICES => [...array_values(ColumnMatcher::FIELD_LABELS), 'Invoice', 'Date', 'Delivery date', 'Customer', 'Address', 'Zone', 'Terms', 'Status', 'Jobs'],
        };
    }
}

<?php

namespace Database\Factories;

use App\Models\ExcelMapping;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExcelMapping>
 */
class ExcelMappingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Mapping '.fake()->words(2, true),
            'layout' => 'LINE',
            'sheet_name' => null,
            'header_row' => 1,
            'mapping' => [
                'invoice_no' => 'Invoice No',
                'invoice_date' => 'Invoice Date',
                'customer_code' => 'Customer Code',
                'item_code' => 'Item Code',
                'qty' => 'Qty',
                'amount' => 'Amount',
            ],
            'date_format' => 'Y-m-d',
            'is_default' => false,
        ];
    }
}

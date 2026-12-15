<?php

namespace App\Models;

use App\Enums\ExcelLayout;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Maps Excel column headers to system fields, e.g. {"invoice_no": "Invoice No.", "qty": "Quantity"}.
 */
class ExcelMapping extends Model
{
    use HasFactory, SoftDeletes;

    public const REQUIRED_FIELDS = ['invoice_no', 'invoice_date', 'customer_code', 'item_code', 'qty', 'amount'];

    public const OPTIONAL_FIELDS = ['unit', 'payment_terms', 'address_code', 'line_amount', 'remarks'];

    protected $fillable = ['name', 'layout', 'sheet_name', 'header_row', 'mapping', 'date_format', 'is_default', 'created_by'];

    protected function casts(): array
    {
        return [
            'layout' => ExcelLayout::class,
            'mapping' => 'array',
            'header_row' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    public static function allFields(): array
    {
        return [...self::REQUIRED_FIELDS, ...self::OPTIONAL_FIELDS];
    }

    public static function defaultTemplate(): ?self
    {
        return self::query()->where('is_default', true)->first() ?? self::query()->orderBy('id')->first();
    }
}

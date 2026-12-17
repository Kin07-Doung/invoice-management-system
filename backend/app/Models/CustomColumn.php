<?php

namespace App\Models;

use App\Enums\CustomColumnTable;
use App\Enums\CustomColumnType;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A column added by an admin. Its values are kept in the `custom_fields` JSON of each record under `key`,
 * so renaming a column keeps its values.
 *
 * @property-read string $key
 */
class CustomColumn extends Model
{
    use SoftDeletes;

    public const MAX_PER_TABLE = 20;

    protected $fillable = ['table_name', 'label', 'type', 'options', 'created_by'];

    protected function casts(): array
    {
        return [
            'table_name' => CustomColumnTable::class,
            'type' => CustomColumnType::class,
            'options' => 'array',
        ];
    }

    /** @return Attribute<string, never> */
    protected function key(): Attribute
    {
        return Attribute::get(fn (): string => 'c'.$this->id);
    }
}

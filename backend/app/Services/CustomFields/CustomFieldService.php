<?php

namespace App\Services\CustomFields;

use App\Enums\CustomColumnTable;
use App\Enums\CustomColumnType;
use App\Exceptions\BusinessRuleException;
use App\Models\CustomColumn;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\Upload\RowValidationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Validates and converts the values of columns added by an admin, from forms and from Excel files.
 */
class CustomFieldService
{
    private const MAX_TEXT = 500;

    private const MAX_NUMBER = 999999999999;

    /** @return Collection<int, CustomColumn> */
    public function columns(CustomColumnTable $table): Collection
    {
        return CustomColumn::query()->where('table_name', $table->value)->orderBy('id')->get();
    }

    /**
     * Form rules. A list value that the record already has stays valid after an admin removes that choice.
     *
     * @param  array<string, mixed>|null  $current
     * @return array<string, list<mixed>>
     */
    public function rules(CustomColumnTable $table, ?array $current = null): array
    {
        $rules = ['custom_fields' => ['nullable', 'array']];
        foreach ($this->columns($table) as $column) {
            $rules["custom_fields.{$column->key}"] = ['nullable', ...match ($column->type) {
                CustomColumnType::TEXT => ['string', 'max:'.self::MAX_TEXT],
                CustomColumnType::NUMBER => ['numeric', 'between:-'.self::MAX_NUMBER.','.self::MAX_NUMBER],
                CustomColumnType::DATE => ['date_format:Y-m-d'],
                CustomColumnType::YES_NO => ['boolean'],
                CustomColumnType::LIST => [Rule::in(array_filter([...($column->options ?? []), $current[$column->key] ?? null], is_string(...)))],
            }];
        }

        return $rules;
    }

    /**
     * Column names for validation messages.
     *
     * @return array<string, string>
     */
    public function attributes(CustomColumnTable $table): array
    {
        return $this->columns($table)
            ->mapWithKeys(fn (CustomColumn $column): array => ["custom_fields.{$column->key}" => $column->label])
            ->all();
    }

    /**
     * Put the validated values into the record's data; columns that were not sent keep their value.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>|null  $current
     * @return array<string, mixed>
     */
    public function apply(CustomColumnTable $table, array $validated, ?array $current = null): array
    {
        $input = $validated['custom_fields'] ?? null;
        unset($validated['custom_fields']);
        if (! is_array($input)) {
            return $validated;
        }

        $values = $current ?? [];
        foreach ($this->columns($table) as $column) {
            if (! array_key_exists($column->key, $input)) {
                continue;
            }
            $value = $input[$column->key];
            if ($value === null || $value === '') {
                unset($values[$column->key]);

                continue;
            }
            $values[$column->key] = match ($column->type) {
                CustomColumnType::NUMBER => $value + 0,
                CustomColumnType::YES_NO => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                default => (string) $value,
            };
        }

        return [...$validated, 'custom_fields' => $values === [] ? null : $values];
    }

    /**
     * Save changes to a column. A new type converts the values already typed; when one does not fit,
     * nothing is saved and the message names a record to fix.
     *
     * @param  array{label: string, type?: string, options?: list<string>}  $data
     */
    public function updateColumn(CustomColumn $column, array $data): void
    {
        DB::transaction(function () use ($column, $data): void {
            $oldType = $column->type;
            $column->fill([
                'label' => $data['label'],
                'type' => $data['type'] ?? $oldType->value,
                'options' => $data['options'] ?? null,
            ])->save();
            if ($column->type !== $oldType) {
                $this->convertStoredValues($column);
            }
        });
    }

    /**
     * Keep only the values that fit the columns as they are now. An upload can wait for confirmation
     * while an admin changes a column's type.
     *
     * @param  iterable<CustomColumn>  $columns
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function fitting(iterable $columns, array $values): array
    {
        $fitting = [];
        foreach ($columns as $column) {
            $value = isset($values[$column->key]) ? $this->convert($column, $values[$column->key]) : null;
            if ($value !== null) {
                $fitting[$column->key] = $value;
            }
        }

        return $fitting;
    }

    private function convertStoredValues(CustomColumn $column): void
    {
        [$model, $codeField] = match ($column->table_name) {
            CustomColumnTable::CUSTOMERS => [Customer::class, 'customer_code'],
            CustomColumnTable::PRODUCTS => [Product::class, 'item_code'],
            CustomColumnTable::INVOICES => [Invoice::class, 'invoice_no'],
        };

        $failed = 0;
        $example = '';
        $model::withTrashed()->whereNotNull("custom_fields->{$column->key}")->lockForUpdate()
            ->chunkById(500, function (Collection $records) use ($column, $codeField, &$failed, &$example): void {
                foreach ($records as $record) {
                    $values = $record->custom_fields;
                    $old = $values[$column->key];
                    $new = $this->convert($column, $old);
                    if ($new !== null) {
                        $values[$column->key] = $new;
                    } elseif ($record->trashed()) {
                        unset($values[$column->key]); // a deleted record cannot be opened to fix its value
                    } else {
                        $example = $failed++ === 0 ? "{$record->{$codeField}} has \"{$this->asText($old)}\"" : $example;

                        continue;
                    }
                    $record->custom_fields = $values ?: null;
                    $record->timestamps = false;
                    $record->saveQuietly();
                }
            });

        if ($failed > 0) {
            throw new BusinessRuleException(
                "The type cannot be changed: {$failed} record(s) have a value that does not fit the new type, for example {$example}. Fix or clear them first.",
                'COLUMN_VALUES_DO_NOT_FIT');
        }
    }

    private function convert(CustomColumn $column, mixed $value): string|int|float|bool|null
    {
        $text = $this->asText($value);
        // The Excel date reader also accepts serial numbers and words like "May"; here only a full date is safe.
        if ($column->type === CustomColumnType::DATE
            && preg_match('/^\d{1,4}[\/. -](\d{1,2}|[a-z]{3,9})[\/. -]\d{2,4}$/i', $text) !== 1) {
            return null;
        }
        try {
            return $this->fromCell($column, $text, new RowValidationService);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function asText(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'Yes' : 'No') : trim((string) $value);
    }

    /**
     * Convert one non-empty Excel cell.
     *
     * @throws InvalidArgumentException with a message for the user when the cell does not fit the column
     */
    public function fromCell(CustomColumn $column, string $cell, RowValidationService $reader): string|int|float|bool
    {
        switch ($column->type) {
            case CustomColumnType::NUMBER:
                $number = RowValidationService::cleanNumber($cell);
                if (! is_numeric($number) || abs((float) $number) > self::MAX_NUMBER) {
                    throw new InvalidArgumentException("{$column->label} must be a number.");
                }

                return $number + 0;
            case CustomColumnType::DATE:
                return $reader->parseDate($cell) ?? throw new InvalidArgumentException("{$column->label} must be a date.");
            case CustomColumnType::YES_NO:
                return filter_var(match (mb_strtolower($cell)) {
                    'y' => 'yes', 'n' => 'no', default => $cell,
                }, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                    ?? throw new InvalidArgumentException("{$column->label} must be Yes or No.");
            case CustomColumnType::LIST:
                foreach ($column->options ?? [] as $option) {
                    if (mb_strtolower($option) === mb_strtolower($cell)) {
                        return $option;
                    }
                }
                throw new InvalidArgumentException("{$column->label} must be one of: ".implode(', ', $column->options ?? []).'.');
            default:
                if (mb_strlen($cell) > self::MAX_TEXT) {
                    throw new InvalidArgumentException("{$column->label} must not be longer than ".self::MAX_TEXT.' characters.');
                }

                return $cell;
        }
    }
}

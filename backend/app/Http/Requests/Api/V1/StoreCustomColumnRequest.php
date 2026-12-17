<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CustomColumnTable;
use App\Enums\CustomColumnType;
use App\Models\CustomColumn;
use App\Services\CustomFields\ColumnLayoutService;
use App\Services\Upload\ColumnMatcher;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or edit a column. The table is fixed once the column exists.
 */
class StoreCustomColumnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') === true;
    }

    public function rules(): array
    {
        $column = $this->route('customColumn');
        $isEdit = $column instanceof CustomColumn;
        $isList = $this->input('type', $isEdit ? $column->type->value : null) === CustomColumnType::LIST->value;

        return [
            'table' => $isEdit ? ['exclude'] : ['required', Rule::enum(CustomColumnTable::class)],
            'type' => [$isEdit ? 'sometimes' : 'required', Rule::enum(CustomColumnType::class)],
            'label' => ['required', 'string', 'max:60', $this->uniqueLabel(...)],
            'options' => $isList ? ['required', 'array', 'min:1', 'max:50'] : ['exclude'],
            'options.*' => $isList ? ['required', 'string', 'max:100', 'distinct:ignore_case'] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return ['label' => 'column name', 'options' => 'choices', 'options.*' => 'choice'];
    }

    /** Names are compared the way Excel headers are, so each header can only mean one column. */
    private function uniqueLabel(string $attribute, mixed $value, Closure $fail): void
    {
        $column = $this->route('customColumn');
        $table = $column instanceof CustomColumn ? $column->table_name : CustomColumnTable::tryFrom((string) $this->input('table'));
        if ($table === null) {
            return;
        }

        $name = ColumnMatcher::normalize((string) $value);
        if ($name === '') {
            $fail('The column name must contain letters or numbers.');

            return;
        }

        $taken = collect(app(ColumnLayoutService::class)->shownLabels($table))
            ->except($column instanceof CustomColumn ? [$column->key] : [])
            ->merge($table->builtInLabels())
            ->contains(fn (string $label): bool => ColumnMatcher::normalize($label) === $name);
        if ($taken) {
            $fail('This table already has a column with that name.');
        }
    }
}

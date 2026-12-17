<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CustomColumnTable;
use App\Services\CustomFields\ColumnLayoutService;
use App\Services\Upload\ColumnMatcher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateColumnLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') === true;
    }

    public function rules(ColumnLayoutService $layouts): array
    {
        $keys = array_keys($layouts->shownLabels($this->table()));

        return [
            'order' => ['present', 'array'],
            'order.*' => ['string', 'distinct', Rule::in($keys)],
            'hidden' => ['present', 'array', 'max:'.(count($keys) - 1)],
            'hidden.*' => ['string', 'distinct', Rule::in($keys)],
            'labels' => ['present', 'array:'.implode(',', array_keys($this->table()->builtInColumns()))],
            'labels.*' => ['required', 'string', 'max:60'],
        ];
    }

    public function messages(): array
    {
        return ['hidden.max' => 'At least one column must stay visible.'];
    }

    /** @return list<callable> */
    public function after(ColumnLayoutService $layouts): array
    {
        return [function (Validator $validator) use ($layouts): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $names = array_map(ColumnMatcher::normalize(...), $layouts->shownLabels($this->table(), $this->input('labels')));
            if (in_array('', $names, true)) {
                $validator->errors()->add('labels', 'The column name must contain letters or numbers.');
            } elseif (count(array_unique($names)) < count($names)) {
                $validator->errors()->add('labels', 'This table already has a column with that name.');
            }
        }];
    }

    private function table(): CustomColumnTable
    {
        return $this->route('table');
    }
}

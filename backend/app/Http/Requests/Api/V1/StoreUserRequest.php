<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') === true;
    }

    public function rules(): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $id = $this->route('user')?->id ?? $this->route('user');

        return [
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:255'],
            'email' => [$update ? 'sometimes' : 'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore(is_numeric($id) ? $id : null)],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => [$update ? 'nullable' : 'required', 'string', 'min:8'],
            'active' => ['nullable', 'boolean'],
            'locale' => ['nullable', 'string', 'max:10'],
            'telegram_chat_id' => ['nullable', 'string', 'max:50'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::in(Role::values())],
        ];
    }
}

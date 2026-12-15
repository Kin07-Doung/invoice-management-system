<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreDriverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.manage') === true;
    }

    public function rules(): array
    {
        $creatingUser = $this->filled('email') && $this->filled('password');

        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => [$creatingUser ? 'nullable' : 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'telegram_chat_id' => ['nullable', 'string', 'max:50'],
            'active' => ['nullable', 'boolean'],
            // Create a login user together with the driver record:
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:8'],
        ];
    }
}

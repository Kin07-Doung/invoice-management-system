<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Role;
use App\Services\Auth\RolePermissionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::ADMIN->value) === true;
    }

    public function rules(RolePermissionService $rolePermissions): array
    {
        return [
            'roles' => ['required', 'array:'.implode(',', Role::valuesOf(RolePermissionService::EDITABLE_ROLES))],
            'roles.*' => ['present', 'array'],
            'roles.*.*' => ['string', Rule::in(array_column($rolePermissions->catalog(), 'name'))],
        ];
    }
}

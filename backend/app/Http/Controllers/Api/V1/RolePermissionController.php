<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateRolePermissionsRequest;
use App\Services\Auth\RolePermissionService;
use Illuminate\Http\JsonResponse;

class RolePermissionController extends Controller
{
    public function __construct(private readonly RolePermissionService $rolePermissions) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => [
            'permissions' => $this->rolePermissions->catalog(),
            'always' => RolePermissionService::ALWAYS,
            'roles' => $this->rolePermissions->current(),
            'defaults' => $this->rolePermissions->defaults(),
            'history' => $this->rolePermissions->history(),
        ]]);
    }

    public function update(UpdateRolePermissionsRequest $request): JsonResponse
    {
        $this->rolePermissions->save($request->validated()['roles'], $request->user()->id);

        return $this->index();
    }
}

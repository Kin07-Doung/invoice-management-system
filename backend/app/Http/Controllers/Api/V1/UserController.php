<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = User::query()->with('roles')->orderBy('name');

        if ($search = $request->query('search')) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%"));
        }
        if ($role = $request->query('role')) {
            $q->role($role);
        }
        if ($request->query('active') !== null) {
            $q->where('active', filter_var($request->query('active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return UserResource::collection($q->paginate($perPage))->response();
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request) {
            $data = collect($request->validated())->except('roles')->all();
            $user = User::create($data);
            $user->syncRoles($request->input('roles', []));

            return $user;
        });

        return response()->json(['data' => new UserResource($user->load('roles'))], 201);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json(['data' => new UserResource($user->load('roles'))]);
    }

    public function update(StoreUserRequest $request, User $user): JsonResponse
    {
        $user->update(collect($request->validated())->except(['roles', 'password'])->all()
            + ($request->filled('password') ? ['password' => $request->input('password')] : []));

        if ($request->has('roles')) {
            $user->syncRoles($request->input('roles', []));
        }

        return response()->json(['data' => new UserResource($user->fresh()->load('roles'))]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            throw new BusinessRuleException('You cannot delete your own account.', 'CANNOT_DELETE_SELF');
        }
        $user->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDriverRequest;
use App\Http\Resources\DriverResource;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DriverController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Driver::query()->with('user')->orderBy('name');

        if ($search = $request->query('search')) {
            $q->where(fn ($w) => $w->whereLike('name', "%{$search}%")
                ->orWhereLike('phone', "%{$search}%"));
        }
        if ($type = $request->query('driver_type')) {
            $q->where('driver_type', $type);
        }
        if ($request->query('active') !== null) {
            $q->where('active', filter_var($request->query('active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return DriverResource::collection($q->paginate($perPage))->response();
    }

    public function store(StoreDriverRequest $request): JsonResponse
    {
        $driver = DB::transaction(function () use ($request) {
            $data = $request->validated();
            $userId = $data['user_id'] ?? null;

            if (! $userId && ! empty($data['email']) && ! empty($data['password'])) {
                $user = User::create([
                    'name' => $data['name'] ?? $data['email'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                    'active' => true,
                    'telegram_chat_id' => $data['telegram_chat_id'] ?? null,
                ]);
                $user->assignRole(Role::DRIVER->value);
                $userId = $user->id;
            }

            return Driver::create([
                'user_id' => $userId,
                'name' => $data['name'] ?? '',
                'phone' => $data['phone'] ?? null,
                'driver_type' => $data['driver_type'] ?? null,
                'telegram_chat_id' => $data['telegram_chat_id'] ?? null,
                'active' => $data['active'] ?? true,
                'created_by' => $request->user()->id,
            ]);
        });

        return response()->json(['data' => new DriverResource($driver->load('user'))], 201);
    }

    public function show(Driver $driver): JsonResponse
    {
        return response()->json(['data' => new DriverResource($driver->load('user'))]);
    }

    public function update(StoreDriverRequest $request, Driver $driver): JsonResponse
    {
        $data = collect($request->validated())->except(['email', 'password'])->all();

        if (($data['name'] ?? '') === '') {
            unset($data['name']);
        }

        $driver->update($data);

        if ($driver->user) {
            $driver->user->update(array_filter([
                'name' => $data['name'] ?? null,
                'phone' => $data['phone'] ?? null,
                'telegram_chat_id' => $data['telegram_chat_id'] ?? null,
            ], fn ($v) => $v !== null));
        }

        return response()->json(['data' => new DriverResource($driver->fresh()->load('user'))]);
    }

    public function destroy(Driver $driver): JsonResponse
    {
        $driver->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}

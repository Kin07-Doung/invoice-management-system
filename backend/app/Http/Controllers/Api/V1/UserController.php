<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Driver;
use App\Models\Truck;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = User::query()->with(['roles', 'driver.trucks'])->orderBy('name');

        if ($search = $request->query('search')) {
            $q->where(fn ($w) => $w->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")
                ->orWhereLike('phone', "%{$search}%"));
        }
        if ($role = $request->query('role')) {
            $q->role($role);
        }
        if ($driverType = $request->query('driver_type')) {
            $q->whereHas('driver', fn ($d) => $d->where('driver_type', $driverType));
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
            $data = collect($request->validated())->except(['roles', 'driver_type', 'truck_id'])->all();
            $user = User::create($data);
            $user->syncRoles($request->input('roles', []));
            $this->syncDriverRecord($request, $user);

            return $user;
        });

        return response()->json(['data' => new UserResource($user->load(['roles', 'driver.trucks']))], 201);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json(['data' => new UserResource($user->load(['roles', 'driver.trucks']))]);
    }

    public function update(StoreUserRequest $request, User $user): JsonResponse
    {
        DB::transaction(function () use ($request, $user) {
            $user->update(collect($request->validated())->except(['roles', 'password', 'driver_type', 'truck_id'])->all()
                + ($request->filled('password') ? ['password' => $request->input('password')] : []));

            if ($request->has('roles')) {
                $user->syncRoles($request->input('roles', []));
            }
            $this->syncDriverRecord($request, $user);
        });

        return response()->json(['data' => new UserResource($user->fresh()->load(['roles', 'driver.trucks']))]);
    }

    /**
     * A user with the driver role needs a driver record (trips are assigned to drivers):
     * create it when missing and keep its name, phone and driver type in step with the user.
     */
    private function syncDriverRecord(Request $request, User $user): void
    {
        if (! $user->hasRole(Role::DRIVER->value)) {
            return;
        }

        $driver = Driver::withTrashed()->firstOrNew(['user_id' => $user->id]);
        if ($driver->trashed()) {
            $driver->restore();
        }
        $driver->fill([
            'name' => $user->name,
            'phone' => $user->phone,
            'telegram_chat_id' => $user->telegram_chat_id,
            'active' => $user->active ?? true,
        ]);
        if ($request->has('driver_type')) {
            $driver->driver_type = $request->input('driver_type') ?: null;
        }
        if (! $driver->exists) {
            $driver->created_by = $request->user()->id;
        }
        if ($request->filled('truck_id') && $driver->driver_type === null) {
            $driver->driver_type = Truck::find($request->integer('truck_id'))?->truck_type;
        }
        $driver->save();

        if ($request->has('truck_id')) {
            $this->assignVehicle($driver, $request->filled('truck_id') ? $request->integer('truck_id') : null);
        }
    }

    /** Make $truckId this driver's vehicle (its default driver); the driver leaves any other vehicle. */
    private function assignVehicle(Driver $driver, ?int $truckId): void
    {
        Truck::query()->where('default_driver_id', $driver->id)
            ->when($truckId !== null, fn ($q) => $q->whereKeyNot($truckId))
            ->update(['default_driver_id' => null]);
        if ($truckId !== null) {
            Truck::query()->whereKey($truckId)->update(['default_driver_id' => $driver->id]);
        }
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

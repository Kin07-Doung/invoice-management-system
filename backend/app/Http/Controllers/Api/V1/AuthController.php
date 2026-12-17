<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\LoginGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(private readonly LoginGuard $loginGuard) {}

    /** Office login (Sanctum SPA cookie session). Accepts email or phone + password. */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'identifier' => ['required', 'string'],
            'email' => ['nullable', 'string'],
            'phone' => ['nullable', 'string'],
            'password' => ['required', 'string'],
        ]);

        $identifier = $request->input('identifier') ?? $request->input('email') ?? $request->input('phone');

        $user = User::query()
            ->where('email', $identifier)
            ->orWhere('phone', $identifier)
            ->first();

        $matches = $this->loginGuard->passwordMatches($user, $identifier, $request->input('password'), (string) $request->ip());
        if (! $matches || ! $user->active) {
            throw ValidationException::withMessages([
                'identifier' => ['These credentials do not match our records.'],
            ]);
        }

        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json(['data' => new UserResource($user->load('roles'))]);
    }

    /** Driver PWA login (phone/email + password) → Sanctum API token. */
    public function driverLogin(Request $request): JsonResponse
    {
        $request->validate([
            'identifier' => ['required', 'string'],
            'phone' => ['nullable', 'string'],
            'email' => ['nullable', 'string'],
            'password' => ['required', 'string'],
        ]);

        $identifier = $request->input('identifier') ?? $request->input('phone') ?? $request->input('email');

        $user = User::query()
            ->where('email', $identifier)
            ->orWhere('phone', $identifier)
            ->first();

        $isDriver = $user !== null
            && ($user->hasRole(Role::DRIVER->value) || $user->can(Permission::DRIVER_APP->value));

        $matches = $this->loginGuard->passwordMatches($user, $identifier, $request->input('password'), (string) $request->ip());
        if (! $matches || ! $isDriver || ! $user->active) {
            throw ValidationException::withMessages([
                'identifier' => ['These credentials do not match a driver account.'],
            ]);
        }

        $token = $user->createToken('driver-app', [
            Permission::DRIVER_APP->value,
            Permission::DELIVERIES_RECORD->value,
            Permission::TRIPS_VIEW->value,
        ])->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => new UserResource($user->load('roles')),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $accessToken = $request->user()?->currentAccessToken();
        if ($accessToken instanceof PersonalAccessToken) {
            $accessToken->delete();
        }
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['data' => ['logged_out' => true]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => new UserResource($request->user()->load('roles'))]);
    }
}

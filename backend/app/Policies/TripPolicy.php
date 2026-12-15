<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Trip;
use App\Models\User;

class TripPolicy
{
    /** Drivers see only their own trips; office roles need trips.view. */
    public function view(User $user, Trip $trip): bool
    {
        if ($user->hasRole(Role::DRIVER->value)) {
            return (int) $trip->driver?->user_id === $user->id;
        }

        return $user->can(Permission::TRIPS_VIEW->value);
    }

    /** Only dispatchers (planning.manage) may change trip content. */
    public function update(User $user, Trip $trip): bool
    {
        return $user->can(Permission::PLANNING_MANAGE->value);
    }
}

<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    /** Office roles need invoices.view; a driver may view invoices on their own stops. */
    public function view(User $user, Invoice $invoice): bool
    {
        if ($user->can(Permission::INVOICES_VIEW->value)) {
            return true;
        }

        if ($user->hasRole(Role::DRIVER->value)) {
            return $invoice->jobs()
                ->whereHas('stop.trip', fn ($q) => $q->whereHas('driver', fn ($d) => $d->where('user_id', $user->id)))
                ->exists();
        }

        return false;
    }
}

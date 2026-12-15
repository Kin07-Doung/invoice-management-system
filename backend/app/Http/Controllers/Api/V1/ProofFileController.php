<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\TripStop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves proof-of-delivery files (stop photos, signature) from the private disk.
 * Drivers see only their own trips; office users need trips.view or invoices.view.
 */
class ProofFileController extends Controller
{
    public function signature(Request $request, TripStop $stop): StreamedResponse
    {
        $this->authorizeStop($request, $stop);

        return $this->stream($stop->signature_path);
    }

    public function photo(Request $request, TripStop $stop, int $index): StreamedResponse
    {
        $this->authorizeStop($request, $stop);

        return $this->stream(((array) ($stop->photo_paths ?? []))[$index] ?? null);
    }

    private function authorizeStop(Request $request, TripStop $stop): void
    {
        $user = $request->user();
        $allowed = $user->hasRole(Role::DRIVER->value)
            ? (int) $stop->trip?->driver?->user_id === $user->id
            : $user->can(Permission::TRIPS_VIEW->value) || $user->can(Permission::INVOICES_VIEW->value);

        abort_unless($allowed, 403);
    }

    private function stream(?string $path): StreamedResponse
    {
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=3600']);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    /** Alerts addressed to me (directly or via one of my roles), newest first. */
    public function index(Request $request): JsonResponse
    {
        $roles = $request->user()->getRoleNames();

        $q = Alert::query()
            ->where(function ($w) use ($request, $roles) {
                $w->where('recipient_user_id', $request->user()->id)
                    ->orWhereIn('recipient_role', $roles);
            })
            ->latest('id');

        if ($type = $request->query('type')) {
            $q->where('type', $type);
        }
        if ($request->query('unresolved')) {
            $q->whereNull('resolved_at');
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return AlertResource::collection($q->paginate($perPage))->response();
    }

    public function resolve(Request $request, Alert $alert): JsonResponse
    {
        $mine = (int) $alert->recipient_user_id === $request->user()->id
            || ($alert->recipient_role && $request->user()->hasRole($alert->recipient_role));
        abort_unless($mine, 404);

        $alert->update([
            'resolved_at' => now(),
            'resolved_by' => $request->user()->id,
        ]);

        return response()->json(['data' => new AlertResource($alert->fresh())]);
    }
}

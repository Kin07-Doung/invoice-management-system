<?php

namespace App\Http\Middleware;

use App\Services\Settings\SettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends an office (cookie) session after the number of minutes without user activity chosen in Settings.
 *
 * Open pages poll in the background, so a request alone does not prove somebody is there: the SPA sends
 * X-Idle-Seconds (time since the last click/key/touch). Requests without it count as activity.
 * Driver app tokens are not affected; drivers must be able to keep working without signal.
 */
class EnforceIdleTimeout
{
    private const LAST_ACTIVITY = 'last_activity_at';

    public function __construct(private readonly SettingsRepository $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $session = $request->session();
        $timeoutMinutes = $this->settings->sessionTimeoutMinutes();

        if ($guard->check()) {
            $now = now()->getTimestamp();
            $lastActivity = (int) $session->get(self::LAST_ACTIVITY, $now);
            $idleSeconds = $request->header('X-Idle-Seconds');
            $reportsIdle = is_string($idleSeconds) && ctype_digit($idleSeconds);
            if ($reportsIdle) {
                $lastActivity = max($lastActivity, $now - (int) $idleSeconds);
            }

            if ($now - $lastActivity >= $timeoutMinutes * 60) {
                $guard->logout();
                $session->invalidate();
                $session->regenerateToken();

                if (! $request->bearerToken() && ! $request->is('api/v1/login', 'api/v1/driver/login')) {
                    return response()->json([
                        'message' => 'You were logged out because there was no activity. Please log in again.',
                        'code' => 'SESSION_EXPIRED',
                    ], 401);
                }
            } else {
                $session->put(self::LAST_ACTIVITY, $reportsIdle ? $lastActivity : $now);
            }
        }

        $response = $next($request);

        if ($guard->check()) {
            if (! $session->has(self::LAST_ACTIVITY)) {
                $session->put(self::LAST_ACTIVITY, now()->getTimestamp());
            }
            $response->headers->set('X-Session-Timeout', (string) $this->settings->sessionTimeoutMinutes());
        }

        return $response;
    }
}

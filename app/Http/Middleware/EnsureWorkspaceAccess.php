<?php

namespace App\Http\Middleware;

use App\Models\Station;
use App\Models\User;
use App\Support\UnauthenticatedAccessLimiter;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceAccess
{
    public function __construct(private UnauthenticatedAccessLimiter $guestAccessLimiter) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // TEMPORARY: Set LOCAL_PAGE_ACCESS_BYPASS=false to restore normal login requirements.
        if (app()->environment('local') && config('app.local_page_access_bypass')) {
            if (! Auth::guard('station')->check() && ! Auth::guard('web')->check()) {
                $previewAdmin = User::query()
                    ->whereIn('role', ['superadmin', 'admin'])
                    ->where('is_active', true)
                    ->whereNull('revoked_at')
                    ->orderByRaw("CASE WHEN role = 'superadmin' THEN 0 ELSE 1 END")
                    ->first();

                if ($previewAdmin) {
                    Auth::guard('web')->login($previewAdmin);
                } else {
                    $previewStation = Station::query()
                        ->whereIn('role', ['superadmin', 'admin'])
                        ->where('is_active', true)
                        ->whereNull('revoked_at')
                        ->orderByRaw("CASE WHEN role = 'superadmin' THEN 0 ELSE 1 END")
                        ->first();

                    abort_if(! $previewStation, 503, 'Create an active admin account to use local page preview.');
                    Auth::guard('station')->login($previewStation);
                }
            }

            Auth::shouldUse(Auth::guard('station')->check() ? 'station' : 'web');

            return $next($request);
        }

        $authenticatedAccount = Auth::guard('station')->user() ?? Auth::guard('web')->user();
        $isAdministrator = $authenticatedAccount && in_array($authenticatedAccount->role, ['admin', 'superadmin'], true);

        if (! $isAdministrator && $this->guestAccessLimiter->isDeviceBlacklisted($request)) {
            $this->guestAccessLimiter->logBlacklistedDeviceRequest($request);

            return $this->restricted($request, 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.');
        }

        $stationAccount = Auth::guard('station')->user();
        $user = Auth::guard('web')->user();

        if ($stationAccount) {
            Auth::shouldUse('station');
            $stationSessionExpiresAt = $request->session()->get('login_expires_at');
            if (! $stationSessionExpiresAt || now()->greaterThanOrEqualTo($stationSessionExpiresAt)) {
                Auth::guard('station')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $this->restricted($request, 'Your five-hour login session has expired. Please request a new login code.', 401);
            }
            if (! $stationAccount->is_active || $stationAccount->revoked_at || ! $stationAccount->access_expires_at || now()->greaterThanOrEqualTo($stationAccount->access_expires_at)) {
                Auth::guard('station')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $this->restricted($request, 'Your station account is inactive or expired. Contact a SuperAdmin to restore access.');
            }
            if (in_array($stationAccount->role, ['admin', 'superadmin'], true)) {
                return $next($request);
            }

            $requestedStationId = $request->input('station_id')
                ?? $request->query('station_id')
                ?? $request->route('stationId');
            if ($requestedStationId !== null && (int) $requestedStationId !== (int) $stationAccount->id) {
                return $this->restricted($request, 'This station account cannot access another station or its data.');
            }

            return $next($request);
        }

        if (! $user) {
            $attempt = $this->guestAccessLimiter->recordDeniedRequest($request);
            if ($attempt['cooling_down']) {
                $message = $this->guestAccessLimiter->isDeviceBlacklisted($request)
                    ? 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.'
                    : 'Too many protected page requests. Login is paused for five minutes on this device.';
                $response = $request->expectsJson() || $request->is('api/*')
                    ? response()->json(['message' => $message, 'code' => 'TOO_MANY_REQUESTS'], 429)
                    : redirect()->route('invite.required')->with('status', $message);

                return $this->guestAccessLimiter->withDeviceCookie($response, $request);
            }

            if ($request->is('admin', 'admin/*', 'api/admin/*')) {
                $message = 'This URL requires an authorized station or administrator account.';
                $response = $request->expectsJson() || $request->is('api/*')
                    ? response()->json(['message' => $message, 'code' => 'ACCESS_REVOKED'], 403)
                    : redirect()->route('invite.required')->with('status', $message);

                return $this->guestAccessLimiter->withDeviceCookie($response, $request);
            }

            $response = $request->expectsJson() || $request->is('api/*')
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->guest(route('login'));

            return $this->guestAccessLimiter->withDeviceCookie($response, $request);
        }

        Auth::shouldUse('web');
        $loginExpiresAt = $request->session()->get('login_expires_at');
        $isExpired = ! $user->access_expires_at || now()->greaterThanOrEqualTo($user->access_expires_at);
        $isSessionExpired = ! $loginExpiresAt || now()->greaterThanOrEqualTo($loginExpiresAt);

        if (! $user->is_active || $user->revoked_at || $isExpired || $isSessionExpired) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->restricted($request, 'Your access or five-hour login session has expired. Contact a SuperAdmin to restore access.');
        }

        $assignedStationId = (int) $user->current_station_id;
        $requestedStationId = $request->input('station_id')
            ?? $request->query('station_id')
            ?? $request->route('stationId');

        if (! in_array($user->role, ['admin', 'superadmin'], true) && $requestedStationId !== null && (int) $requestedStationId !== $assignedStationId) {
            return $this->restricted($request, 'This account cannot access another station or its data.');
        }

        return $next($request);
    }

    private function restricted(Request $request, string $message, int $status = 403): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message, 'code' => 'ACCESS_REVOKED'], $status);
        }

        return redirect()->route('invite.required')->with('status', $message);
    }
}

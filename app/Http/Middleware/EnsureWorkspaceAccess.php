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

            return $this->withNoStoreHeaders($next($request));
        }

        $stationAccount = Auth::guard('station')->user();
        $user = Auth::guard('web')->user();

        if ($stationAccount) {
            Auth::shouldUse('station');
            $stationSessionExpiresAt = $request->session()->get('login_expires_at');
            if (! $stationSessionExpiresAt || now()->greaterThanOrEqualTo($stationSessionExpiresAt)) {
                $this->clearAuthSession($request, 'station');

                return $this->restricted($request, 'Your five-hour login session has expired. Please request a new login code.', 401);
            }
            if (! $stationAccount->is_active || $stationAccount->revoked_at || ! $stationAccount->access_expires_at || now()->greaterThanOrEqualTo($stationAccount->access_expires_at)) {
                $this->clearAuthSession($request, 'station');

                return $this->restricted($request, 'Your station account is inactive or expired. Contact a SuperAdmin to restore access.');
            }
            if (in_array($stationAccount->role, ['admin', 'superadmin'], true)) {
                return $this->withNoStoreHeaders($next($request));
            }

            $requestedStationId = $request->input('station_id')
                ?? $request->query('station_id')
                ?? $request->route('stationId');
            if ($requestedStationId !== null && (int) $requestedStationId !== (int) $stationAccount->id) {
                return $this->restricted($request, 'This station account cannot access another station or its data.');
            }

            return $this->withNoStoreHeaders($next($request));
        }

        if (! $user) {
            $this->guestAccessLimiter->recordDeniedRequest($request);

            if ($request->is('admin', 'admin/*', 'api/admin/*')) {
                $message = 'This URL requires an authorized station or administrator account.';
                $response = $request->expectsJson() || $request->is('api/*')
                    ? response()->json(['message' => $message, 'code' => 'ACCESS_REVOKED'], 403)
                    : redirect()->route('invite.required')->with('status', $message);

                return $this->withNoStoreHeaders($this->guestAccessLimiter->withDeviceCookie($response, $request));
            }

            $response = $request->expectsJson() || $request->is('api/*')
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->guest(route('login'));

            return $this->withNoStoreHeaders($this->guestAccessLimiter->withDeviceCookie($response, $request));
        }

        Auth::shouldUse('web');
        $loginExpiresAt = $request->session()->get('login_expires_at');
        $isExpired = ! $user->access_expires_at || now()->greaterThanOrEqualTo($user->access_expires_at);
        $isSessionExpired = ! $loginExpiresAt || now()->greaterThanOrEqualTo($loginExpiresAt);

        if (! $user->is_active || $user->revoked_at || $isExpired || $isSessionExpired) {
            $this->clearAuthSession($request, 'web');

            return $this->restricted($request, 'Your access or five-hour login session has expired. Contact a SuperAdmin to restore access.');
        }

        $assignedStationId = (int) $user->current_station_id;
        $requestedStationId = $request->input('station_id')
            ?? $request->query('station_id')
            ?? $request->route('stationId');

        if (! in_array($user->role, ['admin', 'superadmin'], true) && $requestedStationId !== null && (int) $requestedStationId !== $assignedStationId) {
            return $this->restricted($request, 'This account cannot access another station or its data.');
        }

        return $this->withNoStoreHeaders($next($request));
    }

    private function clearAuthSession(Request $request, string $guard): void
    {
        Auth::guard($guard)->logout();
        $request->session()->forget([
            'pending_login_email',
            'login_expires_at',
            'station_id',
            'station_name',
            'security_blocked_email',
        ]);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function restricted(Request $request, string $message, int $status = 403): Response
    {
        $response = $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => $message, 'code' => 'ACCESS_REVOKED'], $status)
            : redirect()->route('invite.required')->with('status', $message);

        return $this->withNoStoreHeaders($response);
    }

    private function withNoStoreHeaders(Response $response): Response
    {
        if (method_exists($response, 'headers')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
        }

        return $response;
    }
}
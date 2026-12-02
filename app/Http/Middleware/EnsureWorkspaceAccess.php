<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $stationAccount = Auth::guard('station')->user();
        $user = Auth::guard('web')->user();

        if ($stationAccount) {
            Auth::shouldUse('station');
            if (in_array($stationAccount->role, ['admin', 'superadmin'], true)) {
                return $next($request);
            }
        }

        if (!$user) {
            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->route('login');
        }

        Auth::shouldUse('web');
        $loginExpiresAt = $request->session()->get('login_expires_at');
        $isExpired = $user->access_expires_at && now()->greaterThanOrEqualTo($user->access_expires_at);
        $isSessionExpired = !$loginExpiresAt || now()->greaterThanOrEqualTo($loginExpiresAt);

        if (!$user->is_active || $user->revoked_at || $isExpired || $isSessionExpired) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['message' => 'Your access is inactive or expired. Please request a new login link.', 'code' => 'ACCESS_EXPIRED'], 403)
                : redirect()->route('login')->with('status', 'Your access or five-hour login session has expired. Please request a new login link.');
        }

        $assignedStationId = (int) $user->current_station_id;
        $requestedStationId = $request->input('station_id')
            ?? $request->query('station_id')
            ?? $request->route('stationId')
            ?? $request->route('id');

        if ($requestedStationId !== null && (int) $requestedStationId !== $assignedStationId) {
            return response()->json(['message' => 'This account is assigned to one station only.'], 403);
        }

        return $next($request);
    }
}

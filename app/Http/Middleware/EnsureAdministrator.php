<?php

namespace App\Http\Middleware;

use App\Models\Station;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdministrator
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $stationAccount = Auth::guard('station')->user();
        if ($stationAccount && in_array($stationAccount->role, ['admin', 'superadmin'], true)) {
            Auth::shouldUse('station');

            return $next($request);
        }

        if ($stationAccount instanceof Station && $request->isMethod('GET')) {
            $isStationList = $request->is('api/admin/stations');
            $detailsStationId = $request->route('stationId');
            $isOwnStationDetails = $detailsStationId !== null && (int) $detailsStationId === (int) $stationAccount->id;

            if ($isStationList || $isOwnStationDetails) {
                Auth::shouldUse('station');

                return $next($request);
            }
        }

        $user = Auth::guard('web')->user();
        if ($user && in_array($user->role, ['admin', 'superadmin'], true) && $user->is_active && ! $user->revoked_at) {
            Auth::shouldUse('web');

            return $next($request);
        }

        $message = 'This URL is restricted to an administrator role. If you believe you need access, contact a SuperAdmin.';

        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => $message, 'code' => 'ACCESS_REVOKED'], 403)
            : redirect()->route('invite.required')->with('status', $message);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\Station;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdministrator
{
    /**
     * Handle an incoming request.
     *
     * Optional $roles allows route-level enforcement such as `administrator:superadmin`.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowedRoles = $roles !== [] ? $roles : ['admin', 'superadmin'];

        $isBulkReturnPickup = $request->isMethod('POST')
            && $request->is('api/admin/returns/pickup/bulk');

        $stationAccount = Auth::guard('station')->user();
        if ($stationAccount instanceof Station && $this->isStationAccountActive($stationAccount)) {
            if (in_array((string) $stationAccount->role, $allowedRoles, true)) {
                Auth::shouldUse('station');

                return $next($request);
            }

            if ($roles === [] && $isBulkReturnPickup) {
                Auth::shouldUse('station');

                return $next($request);
            }

            if ($roles === [] && $request->isMethod('GET')) {
                $isStationList = $request->is('api/admin/stations');
                $detailsStationId = $request->route('stationId');
                $isOwnStationDetails = $detailsStationId !== null
                    && (int) $detailsStationId === (int) $stationAccount->id;

                if ($isStationList || $isOwnStationDetails) {
                    Auth::shouldUse('station');

                    return $next($request);
                }
            }
        }

        $user = Auth::guard('web')->user();
        if ($user && ($user->is_active ?? true) && empty($user->revoked_at)) {
            if (in_array((string) $user->role, $allowedRoles, true)) {
                Auth::shouldUse('web');

                return $next($request);
            }

            if ($roles === [] && $isBulkReturnPickup && ! empty($user->current_station_id)) {
                Auth::shouldUse('web');

                return $next($request);
            }
        }

        Log::warning('EnsureAdministrator blocked unauthorized request.', [
            'path' => $request->path(),
            'method' => $request->method(),
            'required_roles' => $allowedRoles,
            'station_guard_id' => $stationAccount?->id,
            'station_guard_role' => $stationAccount?->role ?? null,
            'web_guard_id' => $user?->id,
            'web_guard_role' => $user?->role ?? null,
            'web_station_id' => $user?->current_station_id ?? null,
            'ip' => $request->ip(),
        ]);

        $message = $roles === ['superadmin']
            ? 'This action is restricted to a SuperAdmin account.'
            : 'This URL is restricted to an administrator role. If you believe you need access, contact a SuperAdmin.';

        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => $message, 'code' => 'ACCESS_REVOKED'], 403)
            : redirect()->route('invite.required')->with('status', $message);
    }

    private function isStationAccountActive(Station $station): bool
    {
        $attributes = $station->getAttributes();

        if (array_key_exists('is_active', $attributes) && ! $station->is_active) {
            return false;
        }

        if (array_key_exists('revoked_at', $attributes) && ! empty($station->revoked_at)) {
            return false;
        }

        return true;
    }
}
<?php

namespace App\Http\Middleware;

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

        $user = Auth::guard('web')->user();
        if ($user && $user->role === 'admin' && $user->is_active && !$user->revoked_at) {
            Auth::shouldUse('web');
            return $next($request);
        }

        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => 'Administrator access required.'], 403)
            : abort(403, 'Administrator access required.');
    }
}

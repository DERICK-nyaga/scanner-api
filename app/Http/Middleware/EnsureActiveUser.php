<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? Auth::guard('web')->user();

        if ($user) {
            $isDeactivated = !$user->is_active || $user->revoked_at !== null;
            $isExpired = $user->access_expires_at !== null && now()->greaterThan($user->access_expires_at);

            if ($isDeactivated || $isExpired) {
                $reason = $isDeactivated
                    ? 'Your account access has been deactivated.'
                    : 'Your access link has expired.';

                if ($request->hasSession()) {
                    Auth::guard('web')->logout();
                    $request->session()->forget(['user_id', 'user_name', 'user_email', 'user_role', 'station_id', 'station_name']);
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'message' => $reason,
                        'code' => $isDeactivated ? 'ACCESS_DEACTIVATED' : 'ACCESS_EXPIRED',
                    ], 403);
                }

                return redirect()
                    ->route('invite.required')
                    ->with('status', $reason);
            }
        }

        return $next($request);
    }
}
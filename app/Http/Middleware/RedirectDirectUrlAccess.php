<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectDirectUrlAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        // Allow API/JSON/AJAX requests or requests that set an internal navigation marker
        if ($request->expectsJson() || $request->ajax()) {
            return $next($request);
        }

        // If someone types a protected sub-path directly without an active UI session flow
        if (!$request->session()->has('ui_entered') && $request->path() !== 'dashboard') {
            return redirect()->route('dashboard');
        }

        return $next($request);
    }
}
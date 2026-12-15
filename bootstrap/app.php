<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureWorkspaceAccess;
use App\Http\Middleware\LogUserActivity;
use App\Http\Middleware\PreventBackHistory;
// use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');

        // $middleware->prepend(SecurityHeadersMiddleware::class);

        $middleware->alias([
            'active.user' => EnsureActiveUser::class,
            'log.activity' => LogUserActivity::class,
            'workspace' => EnsureWorkspaceAccess::class,
            'administrator' => EnsureAdministrator::class,
            'prevent.back' => PreventBackHistory::class,
            // 'security.headers' => SecurityHeadersMiddleware::class,
        ]);

        $middleware->web(append: [
            LogUserActivity::class,
            PreventBackHistory::class,
        ]);

        $middleware->api(append: [
            LogUserActivity::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Too many requests. Please wait before trying again.',
                    'code' => 'TOO_MANY_REQUESTS',
                ], 429, $exception->getHeaders());
            }

            if ($request->routeIs('login.submit', 'login.verify.form', 'login.verify.submit')) {
                return redirect()
                    ->route('login')
                    ->withErrors(['email' => 'Too many login attempts. Please wait before trying again.']);
            }

            return redirect()
                ->route('invite.required')
                ->with('status', 'Too many requests. Please wait before trying again.');
        });
    })->create();
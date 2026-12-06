<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('returns-send-contact', function (Request $request) {
            $key = $request->user()?->id
                ? 'returns-send-contact:user:' . $request->user()->id
                : 'returns-send-contact:ip:' . $request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('returns-pickup-mutate', function (Request $request) {
            $key = $request->user()?->id
                ? 'returns-pickup-mutate:user:' . $request->user()->id
                : 'returns-pickup-mutate:ip:' . $request->ip();

            return Limit::perMinute(25)->by($key);
        });

        RateLimiter::for('returns-otp-verify', function (Request $request) {
            $actor = $request->user()?->id
                ? 'user:' . $request->user()->id
                : 'ip:' . $request->ip();

            $pickupParam = (string) ($request->route('pickupId') ?? 'unknown');

            return [
                Limit::perMinute(10)->by("returns-otp-verify:{$actor}"),
                Limit::perMinute(6)->by("returns-otp-verify:pickup:{$pickupParam}:{$actor}"),
            ];
        });
    }
}
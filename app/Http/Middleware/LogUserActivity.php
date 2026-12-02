<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ActivityRecorder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class LogUserActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Skip background polling endpoints & station switch (recorded explicitly in AccessTelemetryController)
        if ($request->is(
            'api/admin/telemetry/*',
            'api/station/switch',
            'api/scans',
            'api/admin/stations',
            'api/admin/stations/*/details'
        )) {
            return $response;
        }

        if (in_array($request->method(), ['HEAD', 'OPTIONS'], true)) {
            return $response;
        }

        $user = $this->resolveOperator($request);
        $stationId = $request->input('station_id')
            ?? $request->route('stationId')
            ?? $user?->current_station_id;

        $isGet = $request->isMethod('GET');
        $eventType = $request->input('event_type')
            ?: ($isGet ? 'route_visited' : strtolower($request->method()) . '_action');

        // Deduplicate rapid double-fires within 2 seconds
        $dedupKey = 'act_dedup:' . md5(json_encode([
            $user?->id,
            $eventType,
            $request->path(),
            $stationId,
        ]));

        if (!Cache::add($dedupKey, 1, now()->addSeconds(2))) {
            return $response;
        }

        if ($user) {
            $updates = ['last_seen_at' => now()];
            if ($stationId) {
                $updates['current_station_id'] = (int) $stationId;
            }
            $user->forceFill($updates)->save();
        }

        $cleanPath = '/' . ltrim($request->path(), '/');
        $detail = $request->input('action_summary')
            ?: ($isGet ? "Visited {$cleanPath}" : "{$request->method()} {$cleanPath}");

        ActivityRecorder::record(
            eventType: $eventType,
            user: $user,
            request: $request,
            stationId: $stationId ? (int) $stationId : null,
            meta: [
                'user_name' => $user?->name,
                'detail' => $detail,
            ]
        );

        return $response;
    }

    protected function resolveOperator(Request $request): ?User
    {
        if ($request->user()) {
            return $request->user();
        }

        if (Auth::guard('web')->check()) {
            return Auth::guard('web')->user();
        }

        if ($request->hasSession()) {
            $token = $request->session()->get('scanner_operator_token');
            if ($token && ($userId = Cache::get('operator_session:' . $token))) {
                return User::find($userId);
            }
        }

        return User::query()->where('is_active', true)->orderByDesc('last_seen_at')->orderBy('id')->first();
    }
}
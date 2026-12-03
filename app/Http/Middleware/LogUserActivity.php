<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Models\Station;
use App\Models\User;
use App\Support\ActivityRecorder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class LogUserActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // These endpoints poll repeatedly and do not represent a deliberate page visit or action.
        if ($request->is(
            'api/admin/telemetry/summary',
            'api/scans',
            'api/telemetry/pwa-installed'
        )) {
            return $response;
        }

        if (in_array($request->method(), ['HEAD', 'OPTIONS'], true)) {
            return $response;
        }

        $account = $this->resolveAccount($request);
        if (! $account) {
            return $response;
        }

        $requestedStationId = $request->input('station_id')
            ?? $request->query('station_id')
            ?? $request->route('stationId')
            ?? null;
        $requestedStationId = is_numeric($requestedStationId) ? (int) $requestedStationId : null;
        $stationId = $requestedStationId;
        $isPrivileged = $account && in_array($account->role, ['admin', 'superadmin'], true);
        $assignedStationId = $account instanceof Station
            ? (int) $account->id
            : ($account instanceof User ? (int) $account->current_station_id : null);
        if ($account instanceof Station && ! $isPrivileged) {
            $stationId = $assignedStationId;
        } elseif ($account instanceof User && ! $isPrivileged) {
            $stationId = $assignedStationId;
        } elseif ($stationId === null) {
            $stationId = $account instanceof Station
                ? (int) $account->id
                : ($account instanceof User ? (int) $account->current_station_id : null);
        }

        $isGet = $request->isMethod('GET');
        $eventType = $request->input('event_type');
        $eventType = is_string($eventType) && preg_match('/^[a-z0-9_]{1,80}$/i', $eventType)
            ? $eventType
            : ($isGet ? 'route_visited' : strtolower($request->method()).'_action');

        if ($account instanceof Station) {
            $account->forceFill(['last_seen_at' => now()])->save();
        } elseif ($account instanceof User) {
            $account->forceFill(['last_seen_at' => now()])->save();
        }

        $cleanPath = '/'.ltrim($request->path(), '/');
        if ($request->routeIs('invite.redeem')) {
            $cleanPath = '/invite/[redacted]';
        }
        $detail = $request->input('action_summary')
            ?: ($isGet ? "Visited {$cleanPath}" : "{$request->method()} {$cleanPath}");
        $meta = [
            'user_name' => $account?->name,
            'actor_email' => $account?->email,
            'actor_type' => $account instanceof Station ? 'station' : 'user',
            'detail' => mb_substr((string) $detail, 0, 255),
            'requested_station_id' => $requestedStationId,
            'different_from_assigned' => ! $isPrivileged
                && $assignedStationId !== null
                && $requestedStationId !== null
                && $requestedStationId !== $assignedStationId,
        ];

        if ($account instanceof User) {
            ActivityRecorder::record($eventType, $account, $request, $stationId, $meta);
        } else {
            ActivityLog::create([
                'user_id' => null,
                'station_id' => $stationId,
                'event_type' => $eventType,
                'method' => $request->method(),
                'path' => $cleanPath,
                'is_pwa' => $request->header('X-App-Display-Mode') === 'standalone',
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'meta' => $meta,
                'created_at' => now(),
            ]);
        }

        return $response;
    }

    protected function resolveAccount(Request $request): User|Station|null
    {
        if ($request->user() instanceof User || $request->user() instanceof Station) {
            return $request->user();
        }

        if (Auth::guard('station')->user() instanceof Station) {
            return Auth::guard('station')->user();
        }

        $webAccount = Auth::guard('web')->user();

        return $webAccount instanceof User ? $webAccount : null;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccessInvite;
use App\Models\ActivityLog;
use App\Models\Station;
use App\Models\User;
use App\Support\ActivityRecorder;
use App\Support\IdMasker;
use App\Support\UnauthenticatedAccessLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccessTelemetryController extends Controller
{
    public function switchStation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'station_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $newStationId = (int) $validated['station_id'];
        if ($user instanceof Station) {
            if (! in_array($user->role, ['admin', 'superadmin'], true) && $newStationId !== (int) $user->id) {
                return response()->json(['message' => 'This account is assigned to one station only.'], 403);
            }

            $user->forceFill(['last_seen_at' => now()])->save();

            return response()->json([
                'message' => 'Active station updated.',
                'user_id' => $user->id,
                'user_name' => $user->name,
                'current_station_id' => $newStationId,
            ]);
        }

        if (! $user instanceof User) {
            return response()->json(['message' => 'An operator account is required.'], 401);
        }

        $assignedStationId = (int) $user->current_station_id;
        if (! in_array($user->role, ['admin', 'superadmin'], true) && $newStationId !== $assignedStationId) {
            return response()->json(['message' => 'This account is assigned to one station only.'], 403);
        }
        $user->forceFill(['last_seen_at' => now()])->save();

        return response()->json([
            'message' => 'Active station updated.',
            'user_id' => $user?->id,
            'user_name' => $user?->name,
            'current_station_id' => $newStationId,
        ]);
    }

    public function recordPwaInstall(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['nullable', 'string', 'max:100'],
            'display_mode' => ['nullable', 'string', 'max:50'],
        ]);

        $user = $request->user();
        if ($user instanceof Station) {
            $now = now();
            $user->forceFill(['last_seen_at' => $now])->save();
            ActivityLog::create([
                'station_id' => $user->id,
                'event_type' => 'pwa_installed',
                'method' => $request->method(),
                'path' => '/'.ltrim($request->path(), '/'),
                'is_pwa' => $request->header('X-App-Display-Mode') === 'standalone',
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'meta' => [
                    'user_name' => $user->name,
                    'actor_email' => $user->email,
                    'platform' => $validated['platform'] ?? null,
                    'display_mode' => $validated['display_mode'] ?? 'standalone',
                    'is_pwa' => true,
                ],
                'created_at' => $now,
            ]);

            return response()->json(['message' => 'PWA activity recorded.', 'station_id' => $user->id]);
        }

        if (! $user instanceof User) {
            return response()->json(['message' => 'An operator account is required.'], 401);
        }

        $now = now();

        if ($user) {
            $user->forceFill([
                'pwa_installed_at' => $user->pwa_installed_at ?? $now,
                'last_seen_at' => $now,
            ])->save();
        }

        ActivityRecorder::record(
            eventType: 'pwa_installed',
            user: $user,
            request: $request,
            stationId: $user?->current_station_id,
            meta: [
                'user_name' => $user?->name,
                'platform' => $validated['platform'] ?? null,
                'display_mode' => $validated['display_mode'] ?? 'standalone',
                'is_pwa' => true,
                'detail' => 'PWA installed / launched in standalone mode',
            ]
        );

        return response()->json([
            'message' => 'PWA installation recorded.',
            'user_id' => $user?->id,
            'pwa_installed_at' => $user?->pwa_installed_at ?? $now,
        ]);
    }

    /**
     * Admin monitoring endpoint: current users, active stations, PWA status, and recent logs.
     */
    public function dashboardSummary(UnauthenticatedAccessLimiter $guestAccessLimiter): JsonResponse
    {
        $users = Station::query()
            ->select([
                'id',
                'name',
                'role',
                'is_active',
                'revoked_at',
                'email',
                'email_verified_at',
                'access_expires_at',
                'remaining_access_days',
                'last_seen_at',
                'failed_login_attempts',
                'login_cooloff_count',
                'login_cooloff_until',
            ])
            ->orderBy('id')
            ->get();
        $stationNamesById = $users->pluck('name', 'id');
        $users->each(function (Station $station): void {
            $station->setAttribute('current_station_id', IdMasker::encode($station->id));
            $station->setAttribute('public_id', IdMasker::encode($station->id));
            $station->setAttribute('id', null);
        });

        $invites = AccessInvite::query()
            ->latest('id')
            ->limit(50)
            ->get()
            ->each(function (AccessInvite $invite): void {
                if ($invite->station_id !== null) {
                    $invite->station_id = IdMasker::encode($invite->station_id);
                }
            });

        $recentLogs = ActivityLog::query()
            ->with('user:id,name,current_station_id')
            ->latest('id')
            ->limit(100)
            ->get()
            ->each(function (ActivityLog $log) use ($stationNamesById): void {
                if (preg_match('~/stations/([A-Za-z0-9]+)(?:/|$)~', (string) $log->path, $matches)) {
                    $stationId = ctype_digit($matches[1])
                        ? (int) $matches[1]
                        : IdMasker::decode($matches[1]);
                    if ($stationId !== null && $stationNamesById->has($stationId)) {
                        $log->setAttribute('visited_station_sqid', IdMasker::encode($stationId));
                        $log->setAttribute('visited_station_name', $stationNamesById->get($stationId));
                    }
                }
                $log->path = IdMasker::maskStationIdsInPath($log->path);
                if ($log->station_id !== null) {
                    $log->station_id = IdMasker::encode($log->station_id);
                }
                if ($log->relationLoaded('user') && $log->user) {
                    $log->user->setAttribute('id', null);
                    if ($log->user->current_station_id !== null) {
                        $log->user->setAttribute('current_station_id', IdMasker::encode($log->user->current_station_id));
                    }
                }
                $meta = $log->meta ?? [];
                foreach (['from_station_id', 'to_station_id', 'requested_station_id'] as $key) {
                    if (isset($meta[$key]) && is_numeric($meta[$key])) {
                        $meta[$key === 'requested_station_id' ? 'requested_station_sqid' : str_replace('_id', '_sqid', $key)] = IdMasker::encode($meta[$key]);
                        unset($meta[$key]);
                    }
                }
                if (isset($meta['detail']) && is_string($meta['detail'])) {
                    $meta['detail'] = IdMasker::maskStationIdsInPath($meta['detail']);
                }
                $log->meta = $meta;
            });

        return response()->json([
            'users' => $users,
            'invites' => $invites,
            'recent_logs' => $recentLogs,
            'security_blacklist' => $guestAccessLimiter->blacklistEntries(),
        ]);
    }

    public function revokeSecurityBlacklist(string $type, string $key, UnauthenticatedAccessLimiter $guestAccessLimiter): JsonResponse
    {
        if (! $guestAccessLimiter->revokeBlacklist($type, $key)) {
            return response()->json(['message' => 'The blacklist entry was not found or is invalid.'], 404);
        }

        return response()->json(['message' => ucfirst($type).' security block revoked.']);
    }
}

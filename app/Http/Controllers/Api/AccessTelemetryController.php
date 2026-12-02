<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccessTelemetryController extends Controller
{

    public function switchStation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'station_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $newStationId = (int) $validated['station_id'];
        $assignedStationId = $user instanceof User ? (int) $user->current_station_id : (int) $user->id;
        if ($newStationId !== $assignedStationId && !in_array($user->role ?? null, ['admin', 'superadmin'], true)) {
            return response()->json(['message' => 'This account is assigned to one station only.'], 403);
        }
        $previousStationId = $user?->current_station_id ? (int) $user->current_station_id : null;

        if ($user) {
            $user->forceFill([
                'current_station_id' => $newStationId,
                'last_seen_at' => now(),
            ])->save();
        }

        ActivityRecorder::record(
            eventType: 'station_switched',
            user: $user,
            request: $request,
            stationId: $newStationId,
            meta: [
                'user_name' => $user?->name,
                'from_station_id' => $previousStationId,
                'to_station_id' => $newStationId,
            ]
        );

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
        if (!$user instanceof User) {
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
    public function dashboardSummary(): JsonResponse
    {
        $users = User::query()
            ->select([
                'id',
                'name',
                'is_active',
                'revoked_at',
                'email',
                'current_station_id',
                'access_link',
                'access_expires_at',
                'remaining_access_days',
                'pwa_installed_at',
                'last_seen_at',
            ])
            ->orderBy('id')
            ->get();

        $invites = \App\Models\AccessInvite::query()
            ->latest('id')
            ->limit(50)
            ->get();

        $recentLogs = \App\Models\ActivityLog::query()
            ->with('user:id,name,current_station_id')
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json([
            'users' => $users,
            'invites' => $invites,
            'recent_logs' => $recentLogs,
        ]);
    }
}

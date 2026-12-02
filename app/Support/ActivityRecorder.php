<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

class ActivityRecorder
{
    public static function record(
        string $eventType,
        ?User $user = null,
        ?Request $request = null,
        ?int $stationId = null,
        array $meta = []
    ): ActivityLog {
        $req = $request ?? request();
        $resolvedStationId = $stationId ?? $user?->current_station_id;
        $isPwa = (bool) ($meta['is_pwa'] ?? ($req?->header('X-App-Display-Mode') === 'standalone'));

        return ActivityLog::create([
            'user_id' => $user?->id,
            'station_id' => $resolvedStationId,
            'event_type' => $eventType,
            'method' => $req?->method(),
            'path' => $req ? '/' . ltrim($req->path(), '/') : null,
            'is_pwa' => $isPwa,
            'ip_address' => $req?->ip(),
            'user_agent' => $req ? substr((string) $req->userAgent(), 0, 500) : null,
            'meta' => empty($meta) ? null : $meta,
            'created_at' => now(),
        ]);
    }
}
<?php

namespace App\Http\Controllers;

use App\Models\AccessInvite;
use App\Models\Station;
use App\Models\User;
use App\Support\ActivityRecorder;
use App\Support\IdMasker;
use App\Support\NotificationSimulator;
use App\Support\UnauthenticatedAccessLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class InviteAccessController extends Controller
{
    public function createUser(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'station_id' => ['required', 'integer', 'exists:stations,id'],
        ]);

        $user = new User([
            'name' => $validated['name'],
            'email' => Str::lower($validated['email']),
            'password' => Hash::make(Str::random(48)),
            'is_active' => false,
            'current_station_id' => $validated['station_id'],
        ]);
        $user->forceFill(['role' => 'operator', 'remaining_access_days' => 0])->save();

        $url = $this->issueAccountLink($user, 'activation');
        $simulated = NotificationSimulator::email(
            $user->email,
            'Activate your PickUp Hub account',
            "Hello {$user->name},\n\nAn administrator created your PickUp Hub account for your assigned station. Click the link below to verify your email and activate your account. Your two-month access period starts when you open the link.\n\n{$url}\n\nThis link expires in 72 hours."
        );

        return response()->json([
            'message' => $simulated ? 'Account created. Activation link logged to storage/logs/laravel.log.' : 'Account created and activation link emailed.',
            'user_id' => $user->id,
            'invite_url' => $url,
        ], 201);
    }

    private function issueAccountLink(User $user, string $purpose): string
    {
        AccessInvite::query()
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $code = Str::random(64);
        $expiresAt = now()->addHours(72);
        $url = route('invite.redeem', ['code' => $code]);
        $invite = AccessInvite::create([
            'token_hash' => AccessInvite::hashCode($code),
            'label' => $user->name,
            'station_id' => $user->current_station_id,
            'role' => 'operator',
            'max_uses' => 1,
            'uses_count' => 0,
            'expires_at' => $expiresAt,
            'user_id' => $user->id,
            'invite_url' => $url,
            'purpose' => $purpose,
            'created_by_user_id' => Auth::guard('web')->id(),
        ]);

        $user->forceFill([
            'access_invite_id' => $invite->id,
            'access_link' => $url,
        ])->save();

        return $url;
    }

    protected function inviteLookupColumn(): string
    {
        $columns = Schema::getColumnListing('access_invites');

        foreach (['code', 'invite_code', 'token', 'slug', 'key'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        foreach ($columns as $col) {
            if (! in_array($col, ['id', 'label', 'invite_url', 'created_at', 'updated_at', 'expires_at'], true)) {
                $type = Schema::getColumnType('access_invites', $col);
                if (in_array($type, ['string', 'varchar', 'text'], true)) {
                    return $col;
                }
            }
        }

        return 'id';
    }

    protected function markInviteUsedOnExpiry(AccessInvite $invite, array $columns): void
    {
        $updates = [];

        if (in_array('uses_count', $columns, true)) {
            $targetUses = (! empty($invite->max_uses) && (int) $invite->max_uses > 0)
                ? (int) $invite->max_uses
                : 1;
            $updates['uses_count'] = max((int) ($invite->uses_count ?? 0), $targetUses);
        }

        if (in_array('used_at', $columns, true) && empty($invite->used_at)) {
            $updates['used_at'] = now();
        }

        if (! empty($updates)) {
            $invite->forceFill($updates)->save();
        }
    }

    public function createInvite(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'label' => ['nullable', 'string', 'max:120'],
            'station_id' => ['nullable', 'integer'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:50'],
            'expires_in_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);

        $lookupCol = $this->inviteLookupColumn();
        $columns = Schema::getColumnListing('access_invites');

        $targetUser = ! empty($validated['user_id'])
            ? User::find($validated['user_id'])
            : (! empty($validated['label']) ? User::where('name', $validated['label'])->first() : null);

        $existingQuery = AccessInvite::query()
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });

        if ($targetUser) {
            $existingQuery->where(function ($q) use ($targetUser, $validated, $columns) {
                if (in_array('user_id', $columns, true)) {
                    $q->where('user_id', $targetUser->id);
                }
                if (! empty($validated['label']) && in_array('label', $columns, true)) {
                    $q->orWhere('label', $validated['label']);
                }
            });
        } elseif (! empty($validated['label']) && in_array('label', $columns, true)) {
            $existingQuery->where('label', $validated['label']);
        }

        $existingInvite = $existingQuery->latest('id')->first();

        if ($existingInvite) {
            $existingCode = $existingInvite->{$lookupCol} ?? '';
            $existingUrl = (in_array('invite_url', $columns, true) && $existingInvite->invite_url)
                ? $existingInvite->invite_url
                : url('/invite/'.$existingCode);

            return response()->json([
                'message' => 'This user already has an active access link. A second link cannot be issued.',
                'invite_url' => $existingUrl,
                'expires_at' => $existingInvite->expires_at,
            ], 409);
        }

        $expiresAt = now()->addHours((int) ($validated['expires_in_hours'] ?? 72));
        $generatedCode = Str::random(40);
        $inviteUrl = url('/invite/'.$generatedCode);

        $inviteData = [
            $lookupCol => $generatedCode,
        ];

        $optionalFields = [
            'user_id' => $targetUser?->id,
            'code' => $generatedCode,
            'invite_code' => $generatedCode,
            'token' => $generatedCode,
            'token_hash' => method_exists(AccessInvite::class, 'hashCode') ? AccessInvite::hashCode($generatedCode) : null,
            'invite_url' => $inviteUrl,
            'label' => $validated['label'] ?? $targetUser?->name,
            'station_id' => $validated['station_id'] ?? $targetUser?->current_station_id,
            'max_uses' => (int) ($validated['max_uses'] ?? 1),
            'uses_count' => 0,
            'expires_at' => $expiresAt,
            'created_by_user_id' => $request->user()?->id,
        ];

        foreach ($optionalFields as $col => $val) {
            if ($val !== null && in_array($col, $columns, true)) {
                $inviteData[$col] = $val;
            }
        }

        $invite = AccessInvite::create($inviteData);

        if ($targetUser) {
            $userCols = Schema::getColumnListing('users');
            $userUpdates = [];
            foreach ([
                'access_invite_id' => $invite->id,
                'access_link' => $inviteUrl,
                'access_expires_at' => $expiresAt,
            ] as $col => $val) {
                if (in_array($col, $userCols, true)) {
                    $userUpdates[$col] = $val;
                }
            }
            if (! empty($userUpdates)) {
                $targetUser->forceFill($userUpdates)->save();
            }
        }

        return response()->json([
            'message' => 'Invite URL generated and saved.',
            'invite_url' => $inviteUrl,
            'expires_at' => $expiresAt,
        ], 201);
    }

    public function redeem(Request $request, string $code, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = redirect()->route('invite.required')->with('status', 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.');

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $invite = AccessInvite::query()->where('token_hash', AccessInvite::hashCode($code))->first();
        if (! $invite || $invite->revoked_at || $invite->used_at || $invite->expires_at?->isPast()) {
            return redirect()->route('invite.required')->with('status', 'This login link is invalid, expired, or has already been used.');
        }

        if ($invite->purpose === 'station_reactivation') {
            $station = Station::query()->find($invite->station_id);
            if (! $station) {
                return redirect()->route('invite.required')->with('status', 'The station account for this link no longer exists.');
            }
            if ($guestAccessLimiter->isEmailBlacklisted($station->email)) {
                $request->session()->put('security_blocked_email', $station->email);
                $guestAccessLimiter->logBlacklistedEmailRequest($request, $station->email);

                return redirect()->route('invite.required')->with('status', 'This station email has been blocked after repeated security cooldowns. Contact an administrator to request review.');
            }

            $remainingDays = max(0, (int) $station->remaining_access_days);
            $station->forceFill([
                'is_active' => true,
                'revoked_at' => null,
                'email_verified_at' => now(),
                'access_expires_at' => now()->addMonthsNoOverflow(2)->addDays($remainingDays),
                'remaining_access_days' => 0,
                'failed_login_attempts' => 0,
                'login_cooloff_count' => 0,
                'login_cooloff_until' => null,
                'expiry_warning_sent_at' => null,
                'expiry_notice_sent_at' => null,
            ])->save();

            $invite->forceFill(['used_at' => now(), 'uses_count' => 1])->save();
            Auth::guard('station')->logout();
            Auth::guard('web')->logout();
            $request->session()->forget(['login_expires_at', 'pending_login_email']);
            $request->session()->regenerate();

            return redirect()->route('login')->with('status', 'Your station email is verified and access is active. Request a login code to continue.');
        }

        $user = User::query()->find($invite->user_id);
        if (! $user) {
            return redirect()->route('invite.required')->with('status', 'The account for this link no longer exists.');
        }

        if ($invite->purpose === 'login') {
            $invite->forceFill(['used_at' => now(), 'uses_count' => max(1, (int) $invite->uses_count)])->save();

            return redirect()->route('login')->with('status', 'Login links have been replaced with a one-time code. Request a code to sign in.');
        }

        $remainingDays = max(0, (int) $user->remaining_access_days);
        $user->forceFill([
            'is_active' => true,
            'revoked_at' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'current_station_id' => $invite->station_id,
            'access_expires_at' => now()->addMonthsNoOverflow(2)->addDays($remainingDays),
            'remaining_access_days' => 0,
            'expiry_warning_sent_at' => null,
            'expiry_notice_sent_at' => null,
        ])->save();

        $invite->forceFill(['used_at' => now(), 'uses_count' => 1])->save();
        Auth::guard('station')->logout();
        Auth::guard('web')->logout();
        $request->session()->forget(['login_expires_at', 'pending_login_email']);
        $request->session()->regenerate();

        ActivityRecorder::record(
            eventType: 'account_activated',
            user: $user,
            request: $request,
            stationId: $user->current_station_id,
        );

        return redirect()->route('login')->with('status', 'Your email is verified and your account is active. Request a login code to continue.');

        // Legacy invite redemption retained below for reference; the one-time account link flow above always returns.
        $lookupCol = $this->inviteLookupColumn();
        $columns = Schema::getColumnListing('access_invites');

        $invite = AccessInvite::query()
            ->where($lookupCol, $code)
            ->first();

        if (! $invite) {
            return redirect()
                ->route('invite.required')
                ->with('status', 'Invalid invite link.');
        }

        // Only mark the link as used once its expiration time has passed
        if ($invite->expires_at && now()->greaterThan($invite->expires_at)) {
            $this->markInviteUsedOnExpiry($invite, $columns);

            return redirect()
                ->route('invite.required')
                ->with('status', 'This access link has expired and is now marked as used.');
        }

        $user = (in_array('user_id', $columns, true) && $invite->user_id)
            ? User::find($invite->user_id)
            : null;

        if ($user && (! $user->is_active || $user->revoked_at !== null)) {
            return redirect()
                ->route('invite.required')
                ->with('status', 'This account has been deactivated.');
        }

        if (! $user) {
            $user = new User([
                'name' => $invite->label ?: 'Operator '.Str::upper(Str::random(4)),
                'email' => 'invite_'.Str::lower(Str::random(10)).'@internal.local',
                'password' => Hash::make(Str::random(32)),
            ]);
        }

        $inviteCodeValue = $invite->{$lookupCol} ?? $code;
        $inviteUrl = (in_array('invite_url', $columns, true) && $invite->invite_url)
            ? $invite->invite_url
            : url('/invite/'.$inviteCodeValue);

        $userCols = Schema::getColumnListing('users');
        $userUpdates = [
            'is_active' => true,
            'revoked_at' => null,
            'current_station_id' => $invite->station_id ?? $user->current_station_id,
            'last_seen_at' => now(),
        ];

        foreach ([
            'access_invite_id' => $invite->id,
            'access_link' => $inviteUrl,
            'access_expires_at' => $invite->expires_at,
        ] as $col => $val) {
            if (in_array($col, $userCols, true)) {
                $userUpdates[$col] = $val;
            }
        }

        $user->forceFill($userUpdates)->save();

        // Keep uses_count at 0 while unexpired so the link is only marked used upon expiry
        $inviteUpdates = [];
        if (in_array('uses_count', $columns, true)) {
            $inviteUpdates['uses_count'] = 0;
        }
        if (in_array('user_id', $columns, true)) {
            $inviteUpdates['user_id'] = $user->id;
        }
        if (in_array('invite_url', $columns, true)) {
            $inviteUpdates['invite_url'] = $inviteUrl;
        }
        if (! empty($inviteUpdates)) {
            $invite->forceFill($inviteUpdates)->save();
        }

        Auth::guard('web')->login($user, remember: true);

        if ($request->hasSession()) {
            $request->session()->put([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'station_id' => $user->current_station_id,
            ]);
            $request->session()->regenerate();
        }

        ActivityRecorder::record(
            eventType: 'invite_redeemed',
            user: $user,
            request: $request,
            stationId: $user->current_station_id,
            meta: [
                'user_name' => $user->name,
                'detail' => 'Accessed via invite link',
            ]
        );

        return redirect()
            ->route('dashboard.index')
            ->cookie('invite_device_code', $code, 60 * 24 * 30);
    }

    public function deactivateUser(Request $request, User $targetUser): JsonResponse
    {
        $remainingDays = $targetUser->access_expires_at && now()->lt($targetUser->access_expires_at)
            ? (int) ceil(now()->diffInSeconds($targetUser->access_expires_at) / 86400)
            : 0;

        DB::transaction(function () use ($targetUser, $request) {
            $targetUser->update([
                'is_active' => false,
                'revoked_at' => now(),
            ]);

            if (method_exists($targetUser, 'tokens')) {
                $targetUser->tokens()->delete();
            }

            ActivityRecorder::record('access_revoked', $targetUser, $request, $targetUser->current_station_id, [
                'revoked_by' => $request->user()?->id,
            ]);
        });

        $targetUser->forceFill(['remaining_access_days' => $remainingDays])->save();
        $simulated = NotificationSimulator::email(
            $targetUser->email,
            'Your PickUp Hub account was deactivated',
            "Hello {$targetUser->name},\n\nAn administrator has deactivated your PickUp Hub account. You can no longer sign in. Contact your administrator if you need access restored."
        );

        return response()->json([
            'message' => $simulated ? 'User access deactivated. Notice logged locally.' : 'User access deactivated and notice emailed.',
            'user_id' => $targetUser->id,
        ]);
    }

    public function reactivateUser(Request $request, User $targetUser): JsonResponse
    {
        $targetUser->forceFill(['is_active' => false, 'revoked_at' => now()])->save();
        $url = $this->issueAccountLink($targetUser, 'reactivation');
        $simulated = NotificationSimulator::email(
            $targetUser->email,
            'Your PickUp Hub account is ready to reactivate',
            "Hello {$targetUser->name},\n\nAn administrator has restored your PickUp Hub account. Use this new login link to verify your email and reactivate access. Your two-month access period will include {$targetUser->remaining_access_days} remaining day(s) from your previous period.\n\n{$url}\n\nThis link expires in 72 hours."
        );

        ActivityRecorder::record('access_restored', $targetUser, $request, $targetUser->current_station_id, [
            'restored_by' => $request->user()?->id,
        ]);

        return response()->json([
            'message' => $simulated ? 'Reactivation link logged locally.' : 'A reactivation link has been emailed to the user.',
            'user_id' => $targetUser->id,
            'invite_url' => $url,
        ]);
    }

    public function deactivateStation(Request $request, string $targetStation): JsonResponse
    {
        $targetStation = $this->resolveStationReference($targetStation);
        $remainingDays = $targetStation->access_expires_at && now()->lt($targetStation->access_expires_at)
            ? (int) ceil(now()->diffInSeconds($targetStation->access_expires_at) / 86400)
            : 0;

        $targetStation->forceFill([
            'is_active' => false,
            'revoked_at' => now(),
            'remaining_access_days' => $remainingDays,
        ])->save();

        AccessInvite::query()
            ->whereNull('user_id')
            ->where('station_id', $targetStation->id)
            ->where('purpose', 'station_reactivation')
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $simulated = NotificationSimulator::email(
            $targetStation->email,
            'Your PickUp Hub station account was deactivated',
            "Hello {$targetStation->name},\n\nAn administrator deactivated your station account. You can no longer sign in. Contact your administrator if you need access restored."
        );

        return response()->json([
            'message' => $simulated ? 'Station access deactivated. Notice logged locally.' : 'Station access deactivated and notice emailed.',
            'station_id' => IdMasker::encode($targetStation->id),
        ]);
    }

    public function reactivateStation(Request $request, string $targetStation): JsonResponse
    {
        $targetStation = $this->resolveStationReference($targetStation);
        if ((int) $targetStation->login_cooloff_count >= 3 && $request->user()?->role !== 'superadmin') {
            return response()->json(['message' => 'Only a SuperAdmin can unlock a station account after repeated login cooldowns.'], 403);
        }

        $targetStation->forceFill(['is_active' => false, 'revoked_at' => now()])->save();
        AccessInvite::query()
            ->whereNull('user_id')
            ->where('station_id', $targetStation->id)
            ->where('purpose', 'station_reactivation')
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $code = Str::random(64);
        $url = route('invite.redeem', ['code' => $code]);
        AccessInvite::create([
            'token_hash' => AccessInvite::hashCode($code),
            'label' => $targetStation->name,
            'station_id' => $targetStation->id,
            'role' => $targetStation->role,
            'max_uses' => 1,
            'uses_count' => 0,
            'expires_at' => now()->addHours(72),
            'invite_url' => $url,
            'purpose' => 'station_reactivation',
        ]);

        $simulated = NotificationSimulator::email(
            $targetStation->email,
            'Reactivate your PickUp Hub station account',
            "Hello {$targetStation->name},\n\nAn administrator restored access to your station account. Click this one-time link to verify your station email and reactivate access. Your new two-month access period includes {$targetStation->remaining_access_days} remaining day(s).\n\n{$url}\n\nThis link expires in 72 hours."
        );

        return response()->json([
            'message' => $simulated ? 'Reactivation link logged locally.' : 'Reactivation link emailed.',
            'station_id' => IdMasker::encode($targetStation->id),
            'invite_url' => $url,
        ]);
    }

    private function resolveStationReference(string $reference): Station
    {
        $stationId = ctype_digit($reference) ? (int) $reference : IdMasker::decode($reference);

        abort_if($stationId === null, 404, 'Station not found.');

        return Station::query()->findOrFail($stationId);
    }
}

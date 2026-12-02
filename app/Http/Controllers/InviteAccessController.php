<?php

namespace App\Http\Controllers;

use App\Models\AccessInvite;
use App\Models\User;
use App\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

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
        Mail::raw("Hello {$user->name},\n\nAn administrator created your PickUp Hub account for your assigned station. Click the link below to verify your email and activate your account. Your two-month access period starts when you open the link.\n\n{$url}\n\nThis link expires in 72 hours.", function ($message) use ($user) {
            $message->to($user->email)->subject('Activate your PickUp Hub account');
        });

        return response()->json(['message' => 'Account created and activation link emailed.', 'user_id' => $user->id, 'invite_url' => $url], 201);
    }

    private function issueAccountLink(User $user, string $purpose): string
    {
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
            if (!in_array($col, ['id', 'label', 'invite_url', 'created_at', 'updated_at', 'expires_at'], true)) {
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
            $targetUses = (!empty($invite->max_uses) && (int) $invite->max_uses > 0)
                ? (int) $invite->max_uses
                : 1;
            $updates['uses_count'] = max((int) ($invite->uses_count ?? 0), $targetUses);
        }

        if (in_array('used_at', $columns, true) && empty($invite->used_at)) {
            $updates['used_at'] = now();
        }

        if (!empty($updates)) {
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

        $targetUser = !empty($validated['user_id'])
            ? User::find($validated['user_id'])
            : (!empty($validated['label']) ? User::where('name', $validated['label'])->first() : null);

        $existingQuery = AccessInvite::query()
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });

        if ($targetUser) {
            $existingQuery->where(function ($q) use ($targetUser, $validated, $columns) {
                if (in_array('user_id', $columns, true)) {
                    $q->where('user_id', $targetUser->id);
                }
                if (!empty($validated['label']) && in_array('label', $columns, true)) {
                    $q->orWhere('label', $validated['label']);
                }
            });
        } elseif (!empty($validated['label']) && in_array('label', $columns, true)) {
            $existingQuery->where('label', $validated['label']);
        }

        $existingInvite = $existingQuery->latest('id')->first();

        if ($existingInvite) {
            $existingCode = $existingInvite->{$lookupCol} ?? '';
            $existingUrl = (in_array('invite_url', $columns, true) && $existingInvite->invite_url)
                ? $existingInvite->invite_url
                : url('/invite/' . $existingCode);

            return response()->json([
                'message' => 'This user already has an active access link. A second link cannot be issued.',
                'invite_url' => $existingUrl,
                'expires_at' => $existingInvite->expires_at,
            ], 409);
        }

        $expiresAt = now()->addHours((int) ($validated['expires_in_hours'] ?? 72));
        $generatedCode = Str::random(40);
        $inviteUrl = url('/invite/' . $generatedCode);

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
            if (!empty($userUpdates)) {
                $targetUser->forceFill($userUpdates)->save();
            }
        }

        return response()->json([
            'message' => 'Invite URL generated and saved.',
            'invite_url' => $inviteUrl,
            'expires_at' => $expiresAt,
        ], 201);
    }

    public function redeem(Request $request, string $code)
    {
        $invite = AccessInvite::query()->where('token_hash', AccessInvite::hashCode($code))->first();
        if (!$invite || $invite->revoked_at || $invite->used_at || $invite->expires_at?->isPast()) {
            return redirect()->route('login')->with('status', 'This login link is invalid, expired, or has already been used.');
        }

        $user = User::query()->find($invite->user_id);
        if (!$user) {
            return redirect()->route('login')->with('status', 'The account for this link no longer exists.');
        }

        if ($invite->purpose === 'login') {
            if (!$user->is_active || $user->revoked_at || !$user->access_expires_at || now()->greaterThanOrEqualTo($user->access_expires_at)) {
                return redirect()->route('login')->with('status', 'Your account has expired or is inactive. Contact an administrator to reactivate it.');
            }
        } else {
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
        }

        $invite->forceFill(['used_at' => now(), 'uses_count' => 1])->save();
        Auth::guard('web')->login($user, remember: false);
        $request->session()->regenerate();
        $request->session()->put('login_expires_at', now()->addHours(5));
        $user->forceFill(['last_seen_at' => now()])->save();

        ActivityRecorder::record(
            eventType: $invite->purpose === 'login' ? 'login_link_used' : 'account_activated',
            user: $user,
            request: $request,
            stationId: $user->current_station_id,
        );

        return redirect()->route('dashboard.index');

        // Legacy invite redemption retained below for reference; the one-time account link flow above always returns.
        $lookupCol = $this->inviteLookupColumn();
        $columns = Schema::getColumnListing('access_invites');

        $invite = AccessInvite::query()
            ->where($lookupCol, $code)
            ->first();

        if (!$invite) {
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

        if ($user && (!$user->is_active || $user->revoked_at !== null)) {
            return redirect()
                ->route('invite.required')
                ->with('status', 'This account has been deactivated.');
        }

        if (!$user) {
            $user = new User([
                'name' => $invite->label ?: 'Operator ' . Str::upper(Str::random(4)),
                'email' => 'invite_' . Str::lower(Str::random(10)) . '@internal.local',
                'password' => Hash::make(Str::random(32)),
            ]);
        }

        $inviteCodeValue = $invite->{$lookupCol} ?? $code;
        $inviteUrl = (in_array('invite_url', $columns, true) && $invite->invite_url)
            ? $invite->invite_url
            : url('/invite/' . $inviteCodeValue);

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
        if (!empty($inviteUpdates)) {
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
        Mail::raw("Hello {$targetUser->name},\n\nAn administrator has deactivated your PickUp Hub account. You can no longer sign in. Contact your administrator if you need access restored.", function ($message) use ($targetUser) {
            $message->to($targetUser->email)->subject('Your PickUp Hub account was deactivated');
        });

        return response()->json([
            'message' => 'User access deactivated.',
            'user_id' => $targetUser->id,
        ]);
    }

    public function reactivateUser(Request $request, User $targetUser): JsonResponse
    {
        $targetUser->forceFill(['is_active' => false, 'revoked_at' => now()])->save();
        $url = $this->issueAccountLink($targetUser, 'reactivation');
        Mail::raw("Hello {$targetUser->name},\n\nAn administrator has restored your PickUp Hub account. Use this new login link to verify your email and reactivate access. Your two-month access period will include {$targetUser->remaining_access_days} remaining day(s) from your previous period.\n\n{$url}\n\nThis link expires in 72 hours.", function ($message) use ($targetUser) {
            $message->to($targetUser->email)->subject('Your PickUp Hub account is ready to reactivate');
        });

        ActivityRecorder::record('access_restored', $targetUser, $request, $targetUser->current_station_id, [
            'restored_by' => $request->user()?->id,
        ]);

        return response()->json([
            'message' => 'A reactivation link has been emailed to the user.',
            'user_id' => $targetUser->id,
            'invite_url' => $url,
        ]);
    }
}

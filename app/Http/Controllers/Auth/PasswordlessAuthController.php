<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AccessInvite;
use App\Models\Station;
use App\Support\NotificationSimulator;
use App\Support\UnauthenticatedAccessLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PasswordlessAuthController extends Controller
{
    public function showLoginForm(Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if (Auth::guard('station')->check() || Auth::guard('web')->check()) {
            return redirect()->intended(route('dashboard.index'));
        }

        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = redirect()->route('invite.required')->with('status', 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.');

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $remainingSeconds = $guestAccessLimiter->remainingSeconds($request);
        if ($remainingSeconds > 0) {
            $guestAccessLimiter->logBlockedLoginRequest($request, $remainingSeconds);
            $response = redirect()->route('invite.required')->with('status', 'Too many protected page requests. Login is paused for five minutes on this device.');

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        return view('auth.login');
    }

    public function showOtpForm(Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if (Auth::guard('station')->check() || Auth::guard('web')->check()) {
            return redirect()->intended(route('dashboard.index'));
        }

        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = redirect()->route('invite.required')->with('status', 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.');

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        if (! $request->session()->has('pending_login_email')) {
            return redirect()->route('invite.required')->with('status', 'Request a login code before opening the verification page.');
        }

        $station = Station::query()->whereRaw('LOWER(email) = ?', [$request->session()->get('pending_login_email')])->first();
        if ($station && $station->login_cooloff_until && now()->lt($station->login_cooloff_until)) {
            return $this->accessRevoked($request, $this->cooloffMessage($station));
        }

        return view('auth.verify-login-otp');
    }

    public function authenticateByEmail(Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = $request->expectsJson()
                ? response()->json(['message' => 'This device is blocked pending administrator review.', 'code' => 'ACCESS_REVOKED'], 403)
                : redirect()->route('invite.required')->with('status', 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.');

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $remainingSeconds = $guestAccessLimiter->remainingSeconds($request);
        if ($remainingSeconds > 0) {
            $guestAccessLimiter->logBlockedLoginRequest($request, $remainingSeconds);
            $message = 'Too many protected page requests. Login is paused for five minutes on this device.';
            if ($request->expectsJson()) {
                $response = response()->json(['message' => $message, 'code' => 'TOO_MANY_REQUESTS'], 429);

                return $guestAccessLimiter->withDeviceCookie($response, $request);
            }

            $response = redirect()->route('invite.required')->with('status', $message);

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $email = Str::lower(trim($validated['email']));
        $station = Station::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $station) {
            if ($guestAccessLimiter->isEmailBlacklisted($email)) {
                $request->session()->put('security_blocked_email', $email);
                $guestAccessLimiter->logBlacklistedEmailRequest($request, $email);

                return redirect()->route('invite.required')->with('status', 'This email has been blocked after repeated security cooldowns. Contact an administrator to request review.');
            }

            return $request->expectsJson()
                ? response()->json(['message' => 'This email is not registered to a station account.'], 422)
                : back()->withInput($request->only('email'))->withErrors(['email' => 'This email is not registered to a station account.']);
        }
        $request->session()->forget('security_blocked_email');

        if ($station->login_cooloff_until && now()->lt($station->login_cooloff_until)) {
            return $this->accessRevoked($request, $this->cooloffMessage($station));
        }

        if ((int) $station->login_cooloff_count >= 3 || ! $station->is_active || $station->revoked_at || ! $station->access_expires_at || now()->greaterThanOrEqualTo($station->access_expires_at)) {
            return $this->accessRevoked($request, 'Your station account is inactive or expired. Contact a SuperAdmin to restore access.');
        }

        if ($station->login_cooloff_until && now()->greaterThanOrEqualTo($station->login_cooloff_until)) {
            $station->forceFill(['failed_login_attempts' => 0, 'login_cooloff_until' => null])->save();
        }

        $guestAccessLimiter->rememberStationEmail($request, $station->email);
        $request->session()->forget('security_blocked_email');
        $request->session()->put('pending_login_email', $email);
        $loginLinkSimulated = false;
        if ($station && $station->is_active && ! $station->revoked_at && $station->access_expires_at && now()->lt($station->access_expires_at)) {
            AccessInvite::query()
                ->whereNull('user_id')
                ->where('station_id', $station->id)
                ->where('purpose', 'login_otp')
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $code = sprintf('%06d', random_int(0, 999999));
            $expiresAt = now()->addMinutes(15);
            AccessInvite::create([
                'token_hash' => hash_hmac('sha256', $code, (string) config('app.key')),
                'label' => $station->name,
                'station_id' => $station->id,
                'role' => $station->role,
                'max_uses' => 5,
                'uses_count' => 0,
                'expires_at' => $expiresAt,
                'user_id' => null,
                'purpose' => 'login_otp',
            ]);

            NotificationSimulator::logOtp('PWA login', $station->email, $code);
            $loginLinkSimulated = NotificationSimulator::email(
                $station->email,
                'Your PickUp Hub login code',
                "Hello {$station->name},\n\nYour PickUp Hub login code is: {$code}\n\nEnter this six-digit code on the verification page to complete sign-in. It expires in 15 minutes and your login session lasts five hours. If you did not request this code, you can ignore this email."
            );
        } elseif (NotificationSimulator::isEnabled()) {
            $reason = match (true) {
                ! $station => 'station_email_not_found',
                ! $station->is_active => 'station_account_inactive',
                (bool) $station->revoked_at => 'station_account_revoked',
                ! $station->access_expires_at => 'station_access_period_not_started',
                now()->greaterThanOrEqualTo($station->access_expires_at) => 'station_access_period_expired',
                default => 'station_account_not_eligible',
            };

            Log::channel('single')->notice('LOCAL OTP NOT ISSUED', [
                'recipient' => $email,
                'reason' => $reason,
            ]);
        }

        $message = match (true) {
            $loginLinkSimulated => 'Your login code was written to storage/logs/laravel.log.',
            NotificationSimulator::isEnabled() => 'No login code was created. Check storage/logs/laravel.log for the account eligibility reason, or ask an administrator to activate your account.',
            default => 'If this email belongs to an active account, a login code has been sent.',
        };

        $response = $request->expectsJson()
            ? response()->json(['message' => $message, 'verification_url' => route('login.verify.form')], 202)
            : redirect()->route('login.verify.form')->with('status', $message);

        return $guestAccessLimiter->withDeviceCookie($response, $request);
    }

    public function verifyOtp(Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = redirect()->route('invite.required')->with('status', 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.');

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $submittedOtp = $request->input('otp');
        $hasValidOtpFormat = is_string($submittedOtp) && preg_match('/^\d{6}$/D', $submittedOtp) === 1;
        $email = $request->session()->get('pending_login_email');

        if (! $email) {
            return redirect()->route('invite.required')->with('status', 'Request a login code before submitting a verification code.');
        }

        $station = Station::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $station) {
            $request->session()->forget('pending_login_email');

            return redirect()->route('login')->withErrors(['email' => 'This email is not registered to a station account.']);
        }
        if ($station->login_cooloff_until && now()->lt($station->login_cooloff_until)) {
            return $this->accessRevoked($request, $this->cooloffMessage($station));
        }
        if ((int) $station->login_cooloff_count >= 3 || ! $station->is_active || $station->revoked_at || ! $station->access_expires_at || now()->greaterThanOrEqualTo($station->access_expires_at)) {
            return $this->accessRevoked($request, 'Your station account has been deactivated after repeated failed logins. Contact a SuperAdmin to unlock it.');
        }

        $otpInvite = $station
            ? AccessInvite::query()
                ->whereNull('user_id')
                ->where('station_id', $station->id)
                ->where('purpose', 'login_otp')
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->first()
            : null;

        $submittedOtpHash = $hasValidOtpFormat
            ? hash_hmac('sha256', $submittedOtp, (string) config('app.key'))
            : '';
        if (! $hasValidOtpFormat || ! $otpInvite || ! hash_equals($otpInvite->token_hash, $submittedOtpHash)) {
            $cooloff = $this->recordFailedLoginAttempt($station, $otpInvite);
            if ($cooloff['locked']) {
                $message = $cooloff['deactivated']
                    ? 'Your account has been deactivated after repeated login cooldowns. Only a SuperAdmin can unlock it.'
                    : $this->cooloffMessage($cooloff['station']);
                if ($cooloff['notify']) {
                    NotificationSimulator::email(
                        $cooloff['station']->email,
                        $cooloff['deactivated'] ? 'Your station account has been deactivated' : 'Station account login cooldown',
                        "Hello {$cooloff['station']->name},\n\n{$message}\n\nIf you did not attempt to sign in, contact your administrator immediately."
                    );
                    Log::channel('single')->warning('STATION LOGIN COOLDOWN', [
                        'station_id' => $cooloff['station']->id,
                        'email' => $cooloff['station']->email,
                        'cooloff_count' => $cooloff['station']->login_cooloff_count,
                        'deactivated' => $cooloff['deactivated'],
                        'cooloff_until' => $cooloff['station']->login_cooloff_until?->toDateTimeString(),
                    ]);
                }

                return $this->accessRevoked($request, $message);
            }

            $remainingAttempts = max(0, 5 - (int) $cooloff['station']->failed_login_attempts);
            if ($remainingAttempts === 0) {
                return $this->accessRevoked($request, 'Too many incorrect login codes. Your account is temporarily locked.');
            }

            return back()->withErrors(['otp' => "The code is invalid or expired. {$remainingAttempts} failed attempt(s) remain before a five-minute cooldown."]);
        }

        if (! $station->is_active || $station->revoked_at || ! $station->access_expires_at || now()->greaterThanOrEqualTo($station->access_expires_at)) {
            return $this->accessRevoked($request, 'Your account is inactive or expired. Contact a SuperAdmin to restore access.');
        }

        $otpInvite->forceFill(['used_at' => now()])->save();
        Auth::guard('web')->logout();
        Auth::guard('station')->logout();
        Auth::guard('station')->login($station, remember: false);
        $request->session()->regenerate();
        $request->session()->forget('pending_login_email');
        $request->session()->put('login_expires_at', now()->addHours(5));
        $station->forceFill([
            'email_verified_at' => $station->email_verified_at ?? now(),
            'last_seen_at' => now(),
            'failed_login_attempts' => 0,
            'login_cooloff_count' => 0,
            'login_cooloff_until' => null,
        ])->save();
        Log::channel('single')->info('STATION LOGIN OTP VERIFIED', [
            'station_id' => $station->id,
            'email' => $station->email,
        ]);

        return redirect()->intended(route('dashboard.index'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        Auth::guard('station')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('success', 'You have been successfully signed out.');
    }

    /**
     * Record an incorrect one-time code and start a cooldown after five failures.
     *
     * @return array{locked: bool, deactivated: bool, notify: bool, station: Station}
     */
    private function recordFailedLoginAttempt(Station $station, ?AccessInvite $otpInvite): array
    {
        return DB::transaction(function () use ($station, $otpInvite): array {
            $lockedStation = Station::query()->whereKey($station->getKey())->lockForUpdate()->firstOrFail();
            if ((int) $lockedStation->login_cooloff_count >= 3 || ! $lockedStation->is_active) {
                return ['locked' => true, 'deactivated' => true, 'notify' => false, 'station' => $lockedStation];
            }
            if ($lockedStation->login_cooloff_until && now()->lt($lockedStation->login_cooloff_until)) {
                return ['locked' => true, 'deactivated' => false, 'notify' => false, 'station' => $lockedStation];
            }

            $failedAttempts = $lockedStation->login_cooloff_until ? 1 : (int) $lockedStation->failed_login_attempts + 1;
            $updates = ['failed_login_attempts' => $failedAttempts];
            if ($lockedStation->login_cooloff_until) {
                $updates['login_cooloff_until'] = null;
            }

            if ($otpInvite) {
                $lockedInvite = AccessInvite::query()->whereKey($otpInvite->getKey())->lockForUpdate()->first();
                if ($lockedInvite && ! $lockedInvite->used_at && ! $lockedInvite->revoked_at) {
                    $inviteAttempts = (int) $lockedInvite->uses_count + 1;
                    $lockedInvite->forceFill([
                        'uses_count' => $inviteAttempts,
                        'revoked_at' => $inviteAttempts >= (int) $lockedInvite->max_uses ? now() : null,
                    ])->save();
                }
            }

            $locked = $failedAttempts >= 5;
            $deactivated = false;
            if ($locked) {
                $cooloffCount = (int) $lockedStation->login_cooloff_count + 1;
                $deactivated = $cooloffCount >= 3;
                $updates['failed_login_attempts'] = 0;
                $updates['login_cooloff_count'] = $cooloffCount;
                $updates['login_cooloff_until'] = $deactivated ? null : now()->addMinutes(5);
                if ($deactivated) {
                    $updates['is_active'] = false;
                    $updates['revoked_at'] = now();
                }
            }

            $lockedStation->forceFill($updates)->save();

            return ['locked' => $locked, 'deactivated' => $deactivated, 'notify' => $locked, 'station' => $lockedStation->refresh()];
        });
    }

    private function cooloffMessage(Station $station): string
    {
        $until = $station->login_cooloff_until?->timezone(config('app.timezone'));

        return 'Too many incorrect login codes. Try again after '.$until?->format('H:i T').'.';
    }

    private function accessRevoked(Request $request, string $message): mixed
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message, 'code' => 'ACCESS_REVOKED'], 403)
            : redirect()->route('invite.required')->with('status', $message);
    }
}

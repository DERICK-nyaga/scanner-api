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
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PasswordlessAuthController extends Controller
{
    public function showLoginForm(Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if ($redirect = $this->redirectIfAuthenticated($request)) {
            return $redirect;
        }

        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = response()->view('auth.login', [
                'loginError' => 'This device is blocked after repeated login security violations. Contact an administrator to request review.',
            ]);

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $remainingSeconds = $guestAccessLimiter->remainingSeconds($request);
        if ($remainingSeconds > 0) {
            $guestAccessLimiter->logBlockedLoginRequest($request, $remainingSeconds);
            $response = response()->view('auth.login', [
                'loginError' => 'Login is paused for five minutes on this device. Please wait before trying again.',
            ]);

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        return view('auth.login');
    }

    public function showOtpForm(Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if ($redirect = $this->redirectIfAuthenticated($request)) {
            return $redirect;
        }

        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = response()->view('auth.login', [
                'loginError' => 'This device is blocked after repeated login security violations. Contact an administrator to request review.',
            ]);

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        if (! $request->session()->has('pending_login_email')) {
            return redirect()->route('login')->withErrors(['email' => 'Request a login code before opening the verification page.']);
        }

        $station = Station::query()->whereRaw('LOWER(email) = ?', [$request->session()->get('pending_login_email')])->first();
        if (config('app.temporary_login_cooldowns_enabled', false) && $station && $station->login_cooloff_until && now()->lt($station->login_cooloff_until)) {
            return response()->view('auth.verify-login-otp', ['loginError' => $this->cooloffMessage($station)]);
        }

        return view('auth.verify-login-otp');
    }

    public function authenticateByEmail(Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = $this->loginBlockedResponse(
                $request,
                'This device is blocked after repeated login security violations. Contact an administrator to request review.',
                status: 403,
            );

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $remainingSeconds = $guestAccessLimiter->remainingSeconds($request);
        if ($remainingSeconds > 0) {
            $guestAccessLimiter->logBlockedLoginRequest($request, $remainingSeconds);
            $message = 'Too many protected page requests. Login is paused for five minutes on this device.';
            $response = $this->loginBlockedResponse($request, $message, status: 429);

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

                return $this->loginBlockedResponse(
                    $request,
                    'This email is blocked after repeated login security cooldowns. Contact an administrator to request review.',
                    status: 403,
                );
            }

            return $request->expectsJson()
                ? response()->json(['message' => 'This email is not registered to a station account.'], 422)
                : back()->withInput($request->only('email'))->withErrors(['email' => 'This email is not registered to a station account.']);
        }
        $request->session()->forget('security_blocked_email');

        if (config('app.temporary_login_cooldowns_enabled', false) && $station->login_cooloff_until && now()->lt($station->login_cooloff_until)) {
            return $this->loginBlockedResponse($request, $this->cooloffMessage($station), status: 429);
        }

        if ((config('app.temporary_login_cooldowns_enabled', false) && (int) $station->login_cooloff_count >= 3) || ! $station->is_active || $station->revoked_at || ! $station->access_expires_at || now()->greaterThanOrEqualTo($station->access_expires_at)) {
            return $this->loginBlockedResponse($request, 'Your station account is inactive or expired. Contact a SuperAdmin to restore access.');
        }

        if ($station->login_cooloff_until && now()->greaterThanOrEqualTo($station->login_cooloff_until)) {
            $station->forceFill(['failed_login_attempts' => 0, 'login_cooloff_until' => null])->save();
        }

        $guestAccessLimiter->rememberStationEmail($request, $station->email);
        $request->session()->forget('security_blocked_email');
        $request->session()->put('pending_login_email', $email);
        AccessInvite::query()
            ->whereNull('user_id')
            ->where('station_id', $station->id)
            ->where('purpose', 'login_otp')
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $code = sprintf('%06d', random_int(0, 999999));
        $expiresAt = now()->addMinutes(15);
        $otpInvite = AccessInvite::create([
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

        try {
            Mail::mailer('smtp')->raw(
                "Hello {$station->name},\n\nYour PickUp Hub login code is: {$code}\n\nEnter this six-digit code on the verification page to complete sign-in. It expires in 15 minutes and your login session lasts five hours. If you did not request this code, you can ignore this email.",
                static function ($message) use ($station): void {
                    $message->to($station->email)->subject('Your PickUp Hub login code');
                },
            );
        } catch (\Throwable $exception) {
            $otpInvite->forceFill(['revoked_at' => now()])->save();
            $request->session()->forget('pending_login_email');
            Log::error('PWA login OTP SMTP delivery failed.', [
                'station_id' => $station->id,
                'exception' => $exception::class,
            ]);

            $message = 'The login code could not be sent. Please try again shortly.';
            $response = $request->expectsJson()
                ? response()->json(['message' => $message, 'code' => 'OTP_DELIVERY_FAILED'], 503)
                : back()->withInput($request->only('email'))->withErrors(['email' => $message]);

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $message = 'Your login code was sent to your station email. It expires in 15 minutes.';

        $response = $request->expectsJson()
            ? response()->json(['message' => $message, 'verification_url' => route('login.verify.form')], 202)
            : redirect()->route('login.verify.form')->with('status', $message);

        return $guestAccessLimiter->withDeviceCookie($response, $request);
    }

    public function verifyOtp(Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter)
    {
        if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
            $guestAccessLimiter->logBlacklistedDeviceRequest($request);
            $response = $this->loginBlockedResponse(
                $request,
                'This device is blocked after repeated login security violations. Contact an administrator to request review.',
                field: 'otp',
                status: 403,
            );

            return $guestAccessLimiter->withDeviceCookie($response, $request);
        }

        $submittedOtp = $request->input('otp');
        $hasValidOtpFormat = is_string($submittedOtp) && preg_match('/^\d{6}$/D', $submittedOtp) === 1;
        $email = $request->session()->get('pending_login_email');

        if (! $email) {
            return redirect()->route('login')->withErrors(['email' => 'Request a login code before submitting a verification code.']);
        }

        $station = Station::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $station) {
            $request->session()->forget('pending_login_email');

            return redirect()->route('login')->withErrors(['email' => 'This email is not registered to a station account.']);
        }
        if (config('app.temporary_login_cooldowns_enabled', false) && $station->login_cooloff_until && now()->lt($station->login_cooloff_until)) {
            return $this->loginBlockedResponse($request, $this->cooloffMessage($station), field: 'otp', status: 429);
        }
        if ((config('app.temporary_login_cooldowns_enabled', false) && (int) $station->login_cooloff_count >= 3) || ! $station->is_active || $station->revoked_at || ! $station->access_expires_at || now()->greaterThanOrEqualTo($station->access_expires_at)) {
            return $this->loginBlockedResponse(
                $request,
                'Your station account has been deactivated after repeated failed logins. Contact a SuperAdmin to unlock it.',
                field: 'otp',
            );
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
            $cooloff = config('app.temporary_login_cooldowns_enabled', false)
                ? $this->recordFailedLoginAttempt($station, $otpInvite)
                : ['locked' => false, 'deactivated' => false, 'notify' => false, 'station' => $station];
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

                return $this->loginBlockedResponse($request, $message, field: 'otp', status: 429);
            }

            $remainingAttempts = config('app.temporary_login_cooldowns_enabled', false)
                ? max(0, 5 - (int) $cooloff['station']->failed_login_attempts)
                : 0;
            if ($remainingAttempts === 0) {
                if (! config('app.temporary_login_cooldowns_enabled', false)) {
                    return back()->withErrors(['otp' => 'The code is invalid or expired. Request a new login code and try again.']);
                }

                return $this->loginBlockedResponse(
                    $request,
                    'Too many incorrect login codes. Your account is temporarily locked for five minutes.',
                    field: 'otp',
                    status: 429,
                );
            }

            return back()->withErrors(['otp' => "The code is invalid or expired. {$remainingAttempts} failed attempt(s) remain before a five-minute cooldown."]);
        }

        if (! $station->is_active || $station->revoked_at || ! $station->access_expires_at || now()->greaterThanOrEqualTo($station->access_expires_at)) {
            return $this->loginBlockedResponse(
                $request,
                'Your account is inactive or expired. Contact a SuperAdmin to restore access.',
                field: 'otp',
            );
        }

        $otpInvite->forceFill(['used_at' => now()])->save();
        Auth::guard('web')->logout();
        Auth::guard('station')->logout();
        Auth::guard('station')->login($station, remember: false);
        $request->session()->regenerate();
        $request->session()->forget(['pending_login_email', 'url.intended']);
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
            'role' => $station->role,
        ]);

        return redirect()->to($this->dashboardUrlFor($station));
    }

    public function logout(Request $request)
    {
        $request->session()->forget([
            'pending_login_email',
            'login_expires_at',
            'station_id',
            'station_name',
            'security_blocked_email',
        ]);

        Auth::guard('web')->logout();
        Auth::guard('station')->logout();
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'You have been successfully signed out.',
                'redirect' => route('login'),
            ]);
        }

        return redirect()
            ->route('login')
            ->with('success', 'You have been successfully signed out.');
    }

    private function redirectIfAuthenticated(Request $request)
    {
        $user = Auth::guard('station')->user() ?? Auth::guard('web')->user();
        if (! $user) {
            return null;
        }

        $request->session()->forget('url.intended');

        return redirect()->to($this->dashboardUrlFor($user));
    }

    private function isPrivilegedRole(?string $role): bool
    {
        return in_array(Str::lower(trim((string) $role)), ['admin', 'superadmin'], true);
    }

    private function dashboardUrlFor(?object $account): string
    {
        if ($account && $this->isPrivilegedRole($account->role ?? null)) {
            return url('admin/dashboard');
        }

        return route('dashboard.index');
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

    private function loginBlockedResponse(
        Request $request,
        string $message,
        string $field = 'email',
        int $status = 403,
    ): Response {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'code' => 'LOGIN_BLOCKED'], $status);
        }

        $route = $field === 'otp' ? 'login.verify.form' : 'login';
        $inputName = $field === 'otp' ? 'otp' : 'email';

        return redirect()->route($route)
            ->withInput($request->only($inputName))
            ->withErrors([$field => $message]);
    }
}
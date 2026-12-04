<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class UnauthenticatedAccessLimiter
{
    private const DEVICE_COOKIE = 'guest_access_device';

    private const DEVICE_ATTRIBUTE = 'guest_access_device_token';

    private const WINDOW_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    private const COOLDOWN_MINUTES = 5;

    private const BLACKLIST_REGISTRY = 'guest-access:blacklist-registry';

    private function cache(): Repository
    {
        return Cache::store('guest_access');
    }

    /**
     * Count a denied protected page request and establish a short cooldown at the threshold.
     *
     * @return array{cooling_down: bool, attempts: int, remaining_seconds: int}
     */
    public function recordDeniedRequest(Request $request): array
    {
        $key = $this->identityKey($request);
        if (! config('app.temporary_login_cooldowns_enabled', false)) {
            Log::channel('single')->notice('UNAUTHENTICATED PROTECTED PAGE REQUEST', [
                'path' => Str::limit($request->path(), 300, ''),
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 300, ''),
                'device_key' => $key,
            ]);

            return ['cooling_down' => false, 'attempts' => 1, 'remaining_seconds' => 0];
        }
        $cache = $this->cache();

        return $cache->lock("guest-access:{$key}:counter-lock", 5)->block(3, function () use ($request, $key, $cache): array {
            $cooldownKey = "guest-access:{$key}:cooldown";
            $untilTimestamp = $cache->get($cooldownKey);

            if (is_numeric($untilTimestamp) && (int) $untilTimestamp > now()->timestamp) {
                return [
                    'cooling_down' => true,
                    'attempts' => self::MAX_ATTEMPTS,
                    'remaining_seconds' => (int) $untilTimestamp - now()->timestamp,
                ];
            }

            $attemptsKey = "guest-access:{$key}:attempts";
            $cache->add($attemptsKey, 0, now()->addMinutes(self::WINDOW_MINUTES));
            $attempts = (int) $cache->increment($attemptsKey);

            Log::channel('single')->notice('UNAUTHENTICATED PROTECTED PAGE REQUEST', [
                'path' => Str::limit($request->path(), 300, ''),
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 300, ''),
                'device_key' => $key,
                'attempt' => $attempts,
            ]);

            if ($attempts >= self::MAX_ATTEMPTS) {
                $untilTimestamp = now()->addMinutes(self::COOLDOWN_MINUTES)->timestamp;
                $cache->put($cooldownKey, $untilTimestamp, now()->addMinutes(self::COOLDOWN_MINUTES));
                $cache->forget($attemptsKey);
                $deviceKey = $this->deviceFingerprint($request);
                $cooldownCountKey = "guest-access:device:{$deviceKey}:cooldown-count";
                $cooldownCount = $cache->lock("guest-access:device:{$deviceKey}:cooldown-lock", 5)->block(3, function () use ($cache, $cooldownCountKey): int {
                    $count = (int) $cache->get($cooldownCountKey, 0) + 1;
                    $cache->forever($cooldownCountKey, $count);

                    return $count;
                });
                $deviceBlocked = $cooldownCount > 1;

                if ($deviceBlocked) {
                    $this->blacklistDevice($request, 'Repeatedly triggered protected-page cooldowns.', $cooldownCount);
                }

                Log::channel('single')->warning('UNAUTHENTICATED ACCESS COOLDOWN STARTED', [
                    'path' => Str::limit($request->path(), 300, ''),
                    'ip' => $request->ip(),
                    'device_key' => $deviceKey,
                    'cooldown_count' => $cooldownCount,
                    'device_blacklisted' => $deviceBlocked,
                    'cooldown_until' => CarbonImmutable::createFromTimestamp($untilTimestamp)->toDateTimeString(),
                ]);

                return [
                    'cooling_down' => true,
                    'attempts' => $attempts,
                    'remaining_seconds' => self::COOLDOWN_MINUTES * 60,
                    'device_blacklisted' => $deviceBlocked,
                ];
            }

            return ['cooling_down' => false, 'attempts' => $attempts, 'remaining_seconds' => 0];
        });
    }

    public function remainingSeconds(Request $request): int
    {
        if (! config('app.temporary_login_cooldowns_enabled', false)) {
            return 0;
        }
        $key = $this->identityKey($request);
        $untilTimestamp = $this->cache()->get("guest-access:{$key}:cooldown");

        if (! is_numeric($untilTimestamp)) {
            return 0;
        }

        $remaining = (int) $untilTimestamp - now()->timestamp;
        if ($remaining <= 0) {
            $this->cache()->forget("guest-access:{$key}:cooldown");

            return 0;
        }

        return $remaining;
    }

    public function isDeviceBlacklisted(Request $request): bool
    {
        if (! config('app.temporary_device_blocking_enabled', false)) {
            return false;
        }

        return $this->cache()->has('guest-access:blacklisted:device:'.$this->deviceFingerprint($request));
    }

    public function isEmailBlacklisted(string $email): bool
    {
        if (! config('app.temporary_device_blocking_enabled', false)) {
            return false;
        }

        $emailKey = $this->emailKey($email);

        return $this->cache()->has("guest-access:blacklisted:email:{$emailKey}");
    }

    public function currentEmailIsBlacklisted(Request $request): bool
    {
        $email = $this->associatedEmail($request);

        return $email !== null && $this->isEmailBlacklisted($email);
    }

    public function rememberStationEmail(Request $request, string $email): void
    {
        $normalizedEmail = Str::lower(trim($email));
        $deviceKey = $this->deviceFingerprint($request);
        $this->cache()->forever("guest-access:device:{$deviceKey}:email", $normalizedEmail);
    }

    public function blacklistEmailForRequest(Request $request, string $email, string $reason, int $cooldownCount): void
    {
        $this->rememberStationEmail($request, $email);
        $this->blacklistEmail($email, $reason, $cooldownCount, $this->deviceFingerprint($request));
    }

    /**
     * @return array{emails: array<int, array<string, mixed>>, devices: array<int, array<string, mixed>>}
     */
    public function blacklistEntries(): array
    {
        $registry = $this->cache()->get(self::BLACKLIST_REGISTRY, ['emails' => [], 'devices' => []]);

        return [
            'emails' => array_values($registry['emails'] ?? []),
            'devices' => array_values($registry['devices'] ?? []),
        ];
    }

    public function revokeBlacklist(string $type, string $key): bool
    {
        if (! in_array($type, ['email', 'device'], true) || preg_match('/^[a-f0-9]{64}$/D', $key) !== 1) {
            return false;
        }

        $cache = $this->cache();
        $cacheKey = "guest-access:blacklisted:{$type}:{$key}";
        $entry = $cache->get($cacheKey);
        if (! is_array($entry)) {
            return false;
        }

        $cache->forget($cacheKey);
        if ($type === 'device') {
            $cache->forget("guest-access:device:{$key}:cooldown-count");
            if (! empty($entry['identity_key'])) {
                $cache->forget("guest-access:{$entry['identity_key']}:cooldown");
                $cache->forget("guest-access:{$entry['identity_key']}:attempts");
            }
        }

        $this->updateBlacklistRegistry(function (array &$registry) use ($type, $key): void {
            unset($registry[$type === 'email' ? 'emails' : 'devices'][$key]);
        });

        Log::channel('single')->info('ACCESS SECURITY BLACKLIST REVOKED', [
            'type' => $type,
            'key' => $key,
        ]);

        return true;
    }

    public function logBlacklistedDeviceRequest(Request $request): void
    {
        $deviceKey = $this->deviceFingerprint($request);
        $cacheKey = "guest-access:{$deviceKey}:blocked-log";
        if (! $this->cache()->add($cacheKey, true, now()->addMinute())) {
            return;
        }

        Log::channel('single')->warning('BLACKLISTED DEVICE ACCESS ATTEMPT', [
            'path' => Str::limit($request->path(), 300, ''),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 300, ''),
            'device_key' => $deviceKey,
        ]);
    }

    public function blacklistDevice(Request $request, string $reason, int $cooldownCount): void
    {
        $cache = $this->cache();
        $deviceKey = $this->deviceFingerprint($request);
        $entry = [
            'key' => $deviceKey,
            'identity_key' => $this->identityKey($request),
            'email' => $this->associatedEmail($request),
            'ip' => $request->ip(),
            'reason' => $reason,
            'cooldown_count' => $cooldownCount,
            'blocked_at' => now()->toIso8601String(),
        ];
        $cache->forever("guest-access:blacklisted:device:{$deviceKey}", $entry);
        $this->updateBlacklistRegistry(function (array &$registry) use ($deviceKey, $entry): void {
            $registry['devices'][$deviceKey] = $entry;
        });
    }

    private function blacklistEmail(string $email, string $reason, int $cooldownCount, ?string $deviceKey = null): void
    {
        $normalizedEmail = Str::lower(trim($email));
        $emailKey = $this->emailKey($normalizedEmail);
        $entry = [
            'key' => $emailKey,
            'email' => $normalizedEmail,
            'device_key' => $deviceKey,
            'reason' => $reason,
            'cooldown_count' => $cooldownCount,
            'blocked_at' => now()->toIso8601String(),
        ];
        $this->cache()->forever("guest-access:blacklisted:email:{$emailKey}", $entry);
        $this->updateBlacklistRegistry(function (array &$registry) use ($emailKey, $entry): void {
            $registry['emails'][$emailKey] = $entry;
        });

        Log::channel('single')->warning('STATION EMAIL BLACKLISTED AFTER REPEATED COOLDOWNS', [
            'email' => $normalizedEmail,
            'device_key' => $deviceKey,
            'cooldown_count' => $cooldownCount,
        ]);
    }

    private function updateBlacklistRegistry(\Closure $callback): void
    {
        $cache = $this->cache();
        $cache->lock('guest-access:blacklist-registry-lock', 10)->block(3, function () use ($cache, $callback): void {
            $registry = $cache->get(self::BLACKLIST_REGISTRY, ['emails' => [], 'devices' => []]);
            $callback($registry);
            $cache->forever(self::BLACKLIST_REGISTRY, $registry);
        });
    }

    private function associatedEmail(Request $request): ?string
    {
        $email = $request->session()->get('security_blocked_email')
            ?? $request->session()->get('pending_login_email')
            ?? $this->cache()->get('guest-access:device:'.$this->deviceFingerprint($request).':email');

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)
            ? Str::lower(trim($email))
            : null;
    }

    private function emailKey(string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'));
    }

    private function deviceFingerprint(Request $request): string
    {
        return hash_hmac('sha256', $this->deviceToken($request), (string) config('app.key'));
    }

    public function logBlockedLoginRequest(Request $request, int $remainingSeconds): void
    {
        $key = $this->identityKey($request);
        if (! $this->cache()->add("guest-access:{$key}:login-redirect-log", true, now()->addMinute())) {
            return;
        }

        Log::channel('single')->notice('GUEST LOGIN REDIRECT BLOCKED DURING COOLDOWN', [
            'path' => $request->path(),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 300, ''),
            'device_key' => $key,
            'remaining_seconds' => $remainingSeconds,
        ]);
    }

    public function logBlacklistedEmailRequest(Request $request, string $email): void
    {
        $key = $this->emailKey($email);
        if (! $this->cache()->add("guest-access:{$key}:blocked-email-log", true, now()->addMinute())) {
            return;
        }

        Log::channel('single')->warning('BLACKLISTED STATION EMAIL LOGIN ATTEMPT', [
            'email' => Str::lower(trim($email)),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 300, ''),
            'path' => $request->path(),
        ]);
    }

    public function withDeviceCookie(Response $response, Request $request): Response
    {
        return $response->withCookie(cookie(
            self::DEVICE_COOKIE,
            $this->deviceToken($request),
            60 * 24 * 365,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        ));
    }

    private function identityKey(Request $request): string
    {
        return hash_hmac('sha256', (string) $request->ip().'|'.$this->deviceToken($request), (string) config('app.key'));
    }

    private function deviceToken(Request $request): string
    {
        $token = $request->attributes->get(self::DEVICE_ATTRIBUTE) ?? $request->cookie(self::DEVICE_COOKIE);
        if (! is_string($token) || preg_match('/^[A-Za-z0-9]{64}$/D', $token) !== 1) {
            $token = Str::random(64);
        }

        $request->attributes->set(self::DEVICE_ATTRIBUTE, $token);

        return $token;
    }
}

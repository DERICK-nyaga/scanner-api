<?php

namespace App\Support;

use Sqids\Sqids;

class IdMasker
{
    private static ?Sqids $instance = null;

    private static function client(): Sqids
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        // Customize alphabet/minLength via config or .env; defaults to Sqids' standard alphabet
        $alphabet = config('services.sqids.alphabet')
            ?: 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $minLength = (int) config('services.sqids.min_length', 6);

        return self::$instance = new Sqids(
            alphabet: $alphabet,
            minLength: max(0, $minLength),
        );
    }

    public static function encode(int|string $id): string
    {
        if (! is_numeric($id) || (int) $id < 0) {
            throw new \InvalidArgumentException('IdMasker::encode expects a non-negative integer ID.');
        }

        return self::client()->encode([(int) $id]);
    }

    public static function decode(string $hash): ?int
    {
        $trimmed = trim($hash);
        if ($trimmed === '') {
            return null;
        }

        $decoded = self::client()->decode($trimmed);
        if (count($decoded) !== 1) {
            return null;
        }

        // Canonical check prevents non-canonical strings from decoding silently
        if (self::client()->encode($decoded) !== $trimmed) {
            return null;
        }

        return $decoded[0];
    }

    public static function decodeOrFail(string $hash): int
    {
        $id = self::decode($hash);
        if ($id === null) {
            throw new \InvalidArgumentException("Invalid masked ID: {$hash}");
        }

        return $id;
    }

    public static function maskStationIdsInPath(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return $path;
        }

        return preg_replace_callback(
            '~(?<=/stations/)([0-9]+)(?=/|$)~',
            static fn (array $matches): string => self::encode($matches[1]),
            $path,
        );
    }
}

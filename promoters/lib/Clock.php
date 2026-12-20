<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

use DateTimeImmutable;
use DateTimeZone;

/**
 * UTC time for the whole module. Tests freeze it to exercise windows and
 * expiries without sleeping. Stored DATETIMEs are UTC (the DB session runs
 * +00:00); only display converts to the programme timezone.
 */
final class Clock
{
    private static ?int $frozen = null;

    public static function freeze(?int $unix): void { self::$frozen = $unix; }
    public static function time(): int { return self::$frozen ?? time(); }

    public static function now(): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . self::time()))->setTimezone(new DateTimeZone('UTC'));
    }

    /** SQL DATETIME string (UTC) for now + $seconds. */
    public static function sql(int $seconds = 0): string
    {
        return gmdate('Y-m-d H:i:s', self::time() + $seconds);
    }

    /** Unix time of a stored UTC DATETIME string; 0 for null/empty. */
    public static function ts(?string $stamp): int
    {
        if ($stamp === null || $stamp === '') return 0;
        $t = strtotime($stamp . ' UTC');
        return $t === false ? 0 : $t;
    }

    public static function iso(?string $stamp): ?string
    {
        return ($stamp === null || $stamp === '') ? null : gmdate('Y-m-d\TH:i:s\Z', self::ts($stamp));
    }

    public static function past(?string $stamp): bool
    {
        return $stamp !== null && $stamp !== '' && self::ts($stamp) <= self::time();
    }
}

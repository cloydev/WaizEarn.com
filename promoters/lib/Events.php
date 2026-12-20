<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * After-commit callbacks.
 *
 * Durable side effects (notifications, payouts, metric refreshes) are JOBS,
 * inserted inside the business transaction. This queue is only for cheap
 * in-process work that must not run if the transaction rolls back, such as
 * nudging the worker or clearing a cached public summary.
 */
final class Events
{
    /** @var list<callable> */
    private static array $pending = [];

    public static function afterCommit(callable $fn): void
    {
        if (!Db::inTransaction()) { $fn(); return; }
        self::$pending[] = $fn;
    }

    public static function flush(): void
    {
        $queue = self::$pending;
        self::$pending = [];
        foreach ($queue as $fn) {
            try { $fn(); } catch (\Throwable $e) { error_log('Promoters afterCommit: ' . $e->getMessage()); }
        }
    }

    public static function discard(): void { self::$pending = []; }
}

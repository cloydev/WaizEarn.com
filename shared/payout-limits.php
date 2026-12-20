<?php
declare(strict_types=1);

/** Gross amount per withdrawal, before the app's existing payout fees. */
final class WaizWithdrawalLimits
{
    public const PHP = 100000;
    public const USD = 2000;
    public const DESCRIPTION = 'Maximum per withdrawal: ₱100,000 for PHP payouts or US$2,000 for USD payouts. Other currencies use the peso equivalent.';

    public static function maximumPhp(string $currency): float
    {
        if (strtoupper($currency) !== 'USD') return (float) self::PHP;
        require_once dirname(__DIR__) . '/waiz-locale.php';
        return waizConvertToPhp((float) self::USD, 'USD');
    }
}

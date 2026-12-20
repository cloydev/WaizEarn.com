<?php
declare(strict_types=1);
/**
 * PaldEarn payout policy for SAVED settings (2026-12-16): $1 cash option and the ₱120 weekly base.
 *   php bin/payout-policy.php                       dry run (default): what would change, conflicts to decide
 *   php bin/payout-policy.php --apply --reason="…"  apply the reviewed plan (refuses if settings moved since the dry run
 *                                                   when --expect-allowance=ID / --expect-catalog=ID are given)
 *   php bin/payout-policy.php --rollback --reason="…"
 * Run on staging first. Never part of a web request. Prints settings only, never credentials or player data.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use PaldEarn\{DB, PayoutPolicy};

$GLOBALS['pald_config']['auto_migrate'] = false;   // never initialize a database from this tool
$args = [];
foreach (array_slice($argv, 1) as $a) { if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) $args[$m[1]] = $m[2] ?? true; }
$actor = 'cli:' . (get_current_user() ?: 'operator');
$reason = trim((string) ($args['reason'] ?? ''));
try {
    if (isset($args['apply'])) {
        $expect = null;
        foreach (['allowance', 'catalog'] as $k) if (isset($args['expect-' . $k])) $expect[$k] = $args['expect-' . $k] === 'none' ? null : (int) $args['expect-' . $k];
        $out = PayoutPolicy::apply($actor, $reason, $expect);
    } elseif (isset($args['rollback'])) {
        $out = PayoutPolicy::rollback($actor, $reason);
    } else {
        $out = ['mode' => 'dry-run', 'database' => DB::one('SELECT DATABASE() db')['db'] ?? ''] + PayoutPolicy::plan();
    }
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

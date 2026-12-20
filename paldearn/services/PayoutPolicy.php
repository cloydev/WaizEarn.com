<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * PaldEarn payout repair (owner, 2026-12-16): carries the approved payout policy into SAVED settings.
 *
 * Fresh installs need nothing: WalletService::ALLOWANCE_DEFAULT (₱120 base) and RedeemService::CASH_USD (from $1) are the
 * defaults. A database that already saved 'weekly_allowance' or 'redeem_catalog' keeps its own row until this runs:
 *
 *   plan()     dry run — what would change and every conflict that needs the owner's decision. Writes nothing.
 *   apply()    one versioned settings row per scope that needs it (pe_config_v2 is append-only, so the previous row stays
 *              as the backup), audited, under a named lock and a row lock, refusing when settings moved since the plan.
 *              Running it again changes nothing.
 *   rollback() restores the exact payload that was live before apply() as a new version, only where the migration's
 *              row is still the live one.
 *
 * It never removes a pause, lowers a higher allowance, rewrites a damaged or customized catalog, or touches Learnify,
 * Hearnify, balances, holds or withdrawals.
 */
final class PayoutPolicy
{
    public const VERSION = 'paldearn-payout-2026-12-16';
    private const LOCK = 'pald_payout_policy';

    /** The dry run. Each scope: state, the live row id, and the proposed payload when it would change. */
    public static function plan(): array
    {
        return ['version' => self::VERSION, 'allowance' => self::planAllowance(self::live('weekly_allowance')),
                'catalog' => self::planCatalog(self::live('redeem_catalog'))];
    }

    /**
     * Apply what plan() proposes. $expect = ['allowance' => live row id or null, 'catalog' => …] from the reviewed plan:
     * when given, a scope whose live row changed since is refused instead of applied.
     */
    public static function apply(string $actor, string $reason, ?array $expect = null): array
    {
        if (mb_strlen(trim($reason)) < 5) throw new \DomainException('Enter an audit reason.');
        return self::locked(function () use ($actor, $reason, $expect): array {
            return DB::tx(function () use ($actor, $reason, $expect): array {
                $out = ['version' => self::VERSION];
                foreach (['allowance' => 'weekly_allowance', 'catalog' => 'redeem_catalog'] as $name => $scope) {
                    $live = self::live($scope, true);
                    if ($expect !== null && array_key_exists($name, $expect) && ($expect[$name] ?? null) !== ($live['id'] ?? null)) {
                        $out[$name] = ['state' => 'changed_since_plan', 'live_id' => $live['id'] ?? null, 'changed' => false];
                        continue;
                    }
                    $plan = $name === 'allowance' ? self::planAllowance($live) : self::planCatalog($live);
                    if (($plan['action'] ?? '') !== 'update') { $out[$name] = $plan + ['changed' => false]; continue; }
                    ProductService::set($scope, $plan['proposed'], $actor, self::VERSION . ' apply · ' . $reason);
                    // ProductService::set() audits after its insert, so the new settings row id is read back, not lastInsertId().
                    $id = (int) (DB::one('SELECT id FROM pe_config_v2 WHERE scope=? ORDER BY id DESC LIMIT 1', [$scope])['id'] ?? 0);
                    ProductService::audit($actor, 'payout-policy:apply', $reason, ['version' => self::VERSION, 'scope' => $scope,
                        'previous_id' => $live['id'], 'new_id' => $id, 'previous_sha256' => hash('sha256', (string) $live['payload'])]);
                    $out[$name] = ['state' => 'applied', 'previous_id' => $live['id'], 'new_id' => $id, 'changed' => true];
                }
                RedeemService::forget();
                return $out;
            });
        });
    }

    /** Put back the payload that was live before apply(), where this migration's row is still the live one. */
    public static function rollback(string $actor, string $reason): array
    {
        if (mb_strlen(trim($reason)) < 5) throw new \DomainException('Enter an audit reason.');
        return self::locked(function () use ($actor, $reason): array {
            return DB::tx(function () use ($actor, $reason): array {
                $out = ['version' => self::VERSION];
                foreach (['allowance' => 'weekly_allowance', 'catalog' => 'redeem_catalog'] as $name => $scope) {
                    $live = self::live($scope, true);
                    $mine = $live ? str_starts_with((string) $live['reason'], self::VERSION . ' apply') : false;
                    if (!$mine) { $out[$name] = ['state' => 'nothing_to_roll_back', 'changed' => false]; continue; }
                    $prev = DB::one('SELECT id,payload FROM pe_config_v2 WHERE scope=? AND id<? ORDER BY id DESC LIMIT 1', [$scope, (int) $live['id']]);
                    if (!$prev) { $out[$name] = ['state' => 'no_previous_row', 'changed' => false]; continue; }
                    // The exact previous JSON text goes back, not a re-encoded copy.
                    DB::run('INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',
                        [$scope, (string) $prev['payload'], $actor, self::VERSION . ' rollback · ' . $reason]);
                    ProductService::audit($actor, 'payout-policy:rollback', $reason, ['version' => self::VERSION, 'scope' => $scope,
                        'restored_from_id' => (int) $prev['id'], 'replaced_id' => (int) $live['id']]);
                    $out[$name] = ['state' => 'rolled_back', 'restored_from_id' => (int) $prev['id'], 'changed' => true];
                }
                RedeemService::forget();
                return $out;
            });
        });
    }

    // ------------------------------------------------------------------------------------------------------- planning

    /** The live (latest) row of one settings scope, or null. */
    private static function live(string $scope, bool $lock = false): ?array
    {
        $r = DB::one('SELECT id,payload,actor,reason,created_at FROM pe_config_v2 WHERE scope=? ORDER BY id DESC LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), [$scope]);
        return $r ? ['id' => (int) $r['id']] + $r : null;
    }

    private static function planAllowance(?array $live): array
    {
        $target = WalletService::ALLOWANCE_DEFAULT['base_php'];
        if (!$live) return ['state' => 'default_applies', 'action' => 'none', 'live_id' => null, 'effective_base_php' => $target];
        $raw = json_decode((string) $live['payload'], true);
        if (!is_array($raw)) return ['state' => 'conflict', 'conflict' => 'invalid_saved_allowance', 'action' => 'none', 'live_id' => $live['id'],
            'note' => 'The saved weekly_allowance is not a JSON object. Decide its values in the admin before applying.'];
        $base = $raw['base_php'] ?? null;
        $max = is_numeric($raw['max_php'] ?? null) ? (float) $raw['max_php'] : null;
        $view = ['live_id' => $live['id'], 'saved' => $raw];
        if (!is_numeric($base)) return $view + ['state' => 'default_applies', 'action' => 'none', 'effective_base_php' => $target,
            'note' => 'base_php is not saved; the PaldEarn default of ₱' . $target . ' applies.'];
        $base = (float) $base;
        if ($base == $target) return $view + ['state' => 'already_applied', 'action' => 'none'];
        if ($base <= 0) return $view + ['state' => 'kept_no_limit', 'action' => 'none',
            'note' => 'base_php 0 means no weekly limit. Left unchanged; set it explicitly if a limit is wanted.'];
        if ($base > $target) return $view + ['state' => 'kept_higher', 'action' => 'none', 'note' => 'A higher saved base is never lowered.'];
        if ($max !== null && $max > 0 && $max < $target) return $view + ['state' => 'conflict', 'conflict' => 'cap_below_new_base', 'action' => 'none',
            'note' => 'max_php ' . $max . ' is below ₱' . $target . '. Raising the base would raise this cap; the owner must decide.'];
        if ($base != 60.0) return $view + ['state' => 'conflict', 'conflict' => 'custom_base', 'action' => 'none',
            'note' => 'base_php ' . $base . ' is a custom value, not the old ₱60 default. Not changed automatically.'];
        $proposed = $raw;
        $proposed['base_php'] = $target;
        return $view + ['state' => 'update', 'action' => 'update', 'proposed' => $proposed, 'from_base_php' => $base, 'to_base_php' => $target];
    }

    private static function planCatalog(?array $live): array
    {
        if (!$live) return ['state' => 'default_applies', 'action' => 'none', 'live_id' => null, 'note' => 'No saved catalog: the defaults (from $1) apply.'];
        $raw = json_decode((string) $live['payload'], true);
        $view = ['live_id' => $live['id']];
        if (!is_array($raw) || !$raw) return $view + ['state' => 'conflict', 'conflict' => 'invalid_saved_catalog', 'action' => 'none',
            'note' => 'The saved redeem_catalog is empty or not JSON. The app currently falls back to the defaults; fix or remove the row deliberately.'];
        try { RedeemService::normalize($raw); }
        catch (\DomainException $e) { return $view + ['state' => 'conflict', 'conflict' => 'invalid_saved_catalog', 'action' => 'none',
            'note' => 'The saved catalog does not validate (' . $e->getMessage() . '). It is never overwritten with defaults.']; }
        $one = RedeemService::cashOne();
        foreach ((array) ($raw['categories'] ?? []) as $c) {
            if ((string) ($c['id'] ?? '') === 'cash' && empty($c['active'])) return $view + ['state' => 'conflict', 'conflict' => 'cash_paused', 'action' => 'none',
                'note' => 'The Cash category is paused. A pause is never lifted by this migration; resume it in the admin, then run again.'];
        }
        $firstCash = null;
        foreach ((array) $raw['options'] as $i => $o) {
            $id = strtolower(trim((string) ($o['id'] ?? '')));
            $cash = (string) ($o['cat'] ?? '') === 'cash';
            if ($cash && $firstCash === null) $firstCash = $i;
            if ($id === 'cash-1') {
                $same = $cash && (int) ($o['blue'] ?? 0) === 100 && (int) ($o['usd'] ?? 1) === 1 && !empty($o['active']);
                return $view + ($same ? ['state' => 'already_applied', 'action' => 'none']
                    : ['state' => 'conflict', 'conflict' => 'cash_1_customized', 'action' => 'none', 'existing' => $o,
                       'note' => 'An option with the id cash-1 exists but is disabled or differs. Resolve it in the admin; it is not duplicated.']);
            }
            if ($cash && (int) ($o['blue'] ?? 0) === 100) return $view + ['state' => 'conflict', 'conflict' => 'one_dollar_other_id', 'action' => 'none', 'existing' => $o,
                'note' => 'A $1 cash option already exists under another id (' . $id . '). Not duplicated.'];
        }
        $proposed = $raw;
        $options = array_values((array) $raw['options']);
        array_splice($options, $firstCash ?? count($options), 0, [$one]);   // before the first cash amount, every other row in place
        $proposed['options'] = $options;
        RedeemService::normalize($proposed);   // the result must validate exactly like an admin save
        return $view + ['state' => 'update', 'action' => 'update', 'proposed' => $proposed, 'adds' => $one];
    }

    private static function locked(callable $fn): array
    {
        $db = DB::get();
        $q = $db->prepare('SELECT GET_LOCK(?,10)');
        $q->execute([self::LOCK]);
        if ((int) $q->fetchColumn() !== 1) throw new \RuntimeException('Another payout policy run is in progress. Try again shortly.', 503);
        try { return $fn(); }
        finally { $db->prepare('SELECT RELEASE_LOCK(?)')->execute([self::LOCK]); }
    }
}

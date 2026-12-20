<?php
declare(strict_types=1);
/**
 * Sustainability report (2026-10-21) — for the operator, never shown to players.
 *
 * Can the platform pay what it owes? For each app it puts side by side:
 *   owed now       what real players hold that they could withdraw (managed/dummy accounts excluded):
 *                  Learnify Points (1,000 = ₱1) + Waiz Cash (2 = ₱1); Hearnify Hearn Cash (₱); Pald Earn's ledger
 *                  liabilities (Points, Gold, Blue, Iron and payout holds at their published values);
 *   waiting        withdrawal requests not yet sent;
 *   sent           withdrawals sent (last 30 days and in total), from shared/payout-transparency.php;
 *   est. revenue   what the ad networks ESTIMATED for valued impressions in the last 30 days (Monetag's
 *                  estimated_price; RichAds/Adsgram report no price here). An estimate, not money received.
 * Collected revenue (what the networks actually paid) is not recorded in Learnify or Hearnify — it lives in the
 * operator's network dashboards and bookkeeping. Pald Earn records cleared deposits, so its cash is shown.
 * Money is shown in pesos; US dollars convert at the platform's ₱60 = $1.
 */

require_once __DIR__ . '/app-dbs.php';
require_once __DIR__ . '/payout-transparency.php';

if (!defined('WAIZ_SUS_PHP_PER_USD')) define('WAIZ_SUS_PHP_PER_USD', 60);

if (!function_exists('waizSustainabilityReport')) {

    function waizSusHasColumn(PDO $db, string $table, string $col): bool
    {
        $q = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $q->execute([$table, $col]);
        return (bool) $q->fetchColumn();
    }

    /** Monetag's estimated revenue (USD) for valued impressions in the last $days, or null when not recorded. */
    function waizSusAdEstimate(?PDO $db, string $table, string $at, int $days): ?float
    {
        if (!$db) return null;
        try {
            if (!waizSusHasColumn($db, $table, 'ad_price') || !waizSusHasColumn($db, $table, 'ad_value')) return null;
            $q = $db->prepare("SELECT COALESCE(SUM(IF(ad_value = 'valued', ad_price, 0)), 0) FROM {$table} WHERE status = 'consumed' AND {$at} >= NOW() - INTERVAL ? DAY");
            $q->execute([$days]);
            return round((float) $q->fetchColumn(), 4);
        } catch (Throwable $e) { return null; }
    }

    function waizSustainabilityReport(int $days = 30): array
    {
        $pt = null;
        try { $pt = waizPayoutTransparency($days); } catch (Throwable $e) { error_log('sustainability payouts: ' . $e->getMessage()); }
        $apps = [];
        // Learnify (main database).
        $l = ['name' => 'Learnify', 'available' => false, 'owed_php' => null, 'owed_detail' => '', 'est_revenue_usd' => null, 'cash_php' => null, 'notes' => []];
        try {
            $db = function_exists('getDB') ? getDB() : waizMainPdo();
            if ($db) {
                $real = waizSusHasColumn($db, 'users', 'is_dummy') ? 'COALESCE(is_dummy, 0) = 0' : '1';
                $real .= waizSusHasColumn($db, 'users', 'merged_into') ? ' AND merged_into IS NULL' : '';
                $wc = waizSusHasColumn($db, 'users', 'waiz_cash') ? 'COALESCE(SUM(waiz_cash), 0)' : '0';
                $r = $db->query("SELECT COALESCE(SUM(points), 0) pts, {$wc} wc, COUNT(*) n FROM users WHERE {$real} AND COALESCE(status, 'active') <> 'merged'")->fetch(PDO::FETCH_ASSOC) ?: [];
                $held = 0.0;
                try { $held = (float) $db->query("SELECT COALESCE(SUM(points_pending), 0) FROM waiz_conversion_journey WHERE status = 'active'")->fetchColumn(); } catch (Throwable $e) {}
                $l['available'] = true;
                $l['owed_php'] = round((float) $r['pts'] / 1000 + (float) $r['wc'] / 2 + $held / 1000, 2);
                $l['owed_detail'] = number_format((float) $r['pts']) . ' Points + ' . number_format((float) $r['wc'], 2) . ' Waiz Cash' . ($held > 0 ? ' + ' . number_format($held) . ' Points owed by active Waiz Cash conversions' : '') . ' across ' . number_format((int) $r['n']) . ' real accounts';
                $l['est_revenue_usd'] = waizSusAdEstimate($db, 'monetag_app_claims', 'consumed_at', $days);
            }
        } catch (Throwable $e) { $l['notes'][] = 'Learnify balances could not be read.'; }
        $l['notes'][] = 'Ad money actually received is not recorded in Learnify — compare with your network dashboards.';
        $apps['learnify'] = $l;
        // Hearnify.
        $h = ['name' => 'Hearnify', 'available' => false, 'owed_php' => null, 'owed_detail' => '', 'est_revenue_usd' => null, 'cash_php' => null, 'notes' => []];
        try {
            $hd = waizHearnifyPdo();
            if ($hd) {
                $real = waizSusHasColumn($hd, 'hf_users', 'is_dummy') ? 'COALESCE(is_dummy, 0) = 0' : '1';
                $r = $hd->query("SELECT COALESCE(SUM(cash_balance), 0) cash, COUNT(*) n FROM hf_users WHERE {$real}")->fetch(PDO::FETCH_ASSOC) ?: [];
                $h['available'] = true;
                $h['owed_php'] = round((float) $r['cash'], 2);
                $h['owed_detail'] = 'Hearn Cash of ' . number_format((int) $r['n']) . ' real accounts (Hearn Coin is not money and is not counted)';
                $h['est_revenue_usd'] = waizSusAdEstimate($hd, 'hf_ad_claims', 'consumed_at', $days);
            }
        } catch (Throwable $e) { $h['notes'][] = 'Hearnify balances could not be read.'; }
        $h['notes'][] = 'Ad money actually received is not recorded in Hearnify — compare with your network dashboards.';
        $apps['hearnify'] = $h;
        // Pald Earn (its own ledger).
        $p = ['name' => 'Pald Earn', 'available' => false, 'owed_php' => null, 'owed_detail' => '', 'est_revenue_usd' => null, 'cash_php' => null, 'notes' => []];
        try {
            if (waizPaldearnPdo()) {
                $rc = \PaldEarn\LedgerService::reconcile();
                $usd = static fn(int $nano): float => $nano / 1e9;
                $p['available'] = true;
                $p['owed_php'] = round($usd((int) $rc['liability_nano']) * WAIZ_SUS_PHP_PER_USD, 2);
                $p['cash_php'] = round($usd((int) $rc['cash_nano']) * WAIZ_SUS_PHP_PER_USD, 2);
                $p['owed_detail'] = 'Ledger liabilities $' . number_format($usd((int) $rc['liability_nano']), 2) . ' · cleared cash $' . number_format($usd((int) $rc['cash_nano']), 2)
                    . ' · reserved $' . number_format($usd((int) $rc['reserved_nano']), 2) . ' · uncommitted pools $' . number_format($usd((int) $rc['uncommitted_pools_nano']), 2)
                    . ' · safety margin $' . number_format($usd((int) $rc['coverage_nano']), 2);
                if ((int) $rc['coverage_nano'] < 0) $p['notes'][] = 'Recorded cash does not cover what players hold plus reserved prizes and pools. New funded prizes are refused until cleared deposits close the gap.';
                if ($rc['ledger_differences']) $p['notes'][] = count($rc['ledger_differences']) . ' ledger difference(s) need review in Pald Earn › Funding.';
                $m = \PaldEarn\DB::one("SELECT COALESCE(SUM(estimate_nano), 0) n FROM pe_ad_attempts_v2 WHERE status = 'credited' AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)", [$days]);
                $p['est_revenue_usd'] = round(((int) ($m['n'] ?? 0)) / 1e9, 4);
            }
        } catch (Throwable $e) { $p['notes'][] = 'Pald Earn ledger could not be read.'; }
        $apps['paldearn'] = $p;
        // Payout figures from the transparency module.
        foreach ($apps as $slug => &$a) {
            $t = $pt['apps'][$slug] ?? null;
            $a['pending_php'] = $t ? (float) $t['pending_php'] : null;
            $a['pending_count'] = $t ? (int) $t['pending_count'] : null;
            $a['sent_recent_php'] = $t ? (float) $t['recent_php'] : null;
            $a['sent_total_php'] = $t ? (float) $t['sent_php'] : null;
            $a['est_revenue_php'] = $a['est_revenue_usd'] === null ? null : round($a['est_revenue_usd'] * WAIZ_SUS_PHP_PER_USD, 2);
            // A plain ratio the operator can act on: months of estimated revenue needed to pay what is owed.
            $a['months_to_cover'] = ($a['owed_php'] !== null && $a['est_revenue_php']) ? round(($a['owed_php'] + (float) $a['pending_php']) / $a['est_revenue_php'] * ($days / 30), 1) : null;
            if ($a['months_to_cover'] !== null && $a['months_to_cover'] > 3) $a['notes'][] = 'What players hold and are waiting for equals about ' . $a['months_to_cover'] . ' months of estimated ad revenue — check that funds will be there before promising more.';
            if ((float) $a['pending_php'] > 0 && $a['sent_recent_php'] !== null && (float) $a['sent_recent_php'] === 0.0) $a['notes'][] = 'Withdrawals are waiting but none were sent in the last ' . $days . ' days.';
        }
        unset($a);
        $sum = static fn(string $k): float => array_sum(array_map(static fn($a) => (float) ($a[$k] ?? 0), $apps));
        return ['days' => $days, 'generated_at' => gmdate('c'), 'php_per_usd' => WAIZ_SUS_PHP_PER_USD, 'apps' => $apps,
            'totals' => ['owed_php' => $sum('owed_php'), 'pending_php' => $sum('pending_php'), 'sent_recent_php' => $sum('sent_recent_php'), 'sent_total_php' => $sum('sent_total_php'), 'est_revenue_php' => $sum('est_revenue_php')]];
    }
}

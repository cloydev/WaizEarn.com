<?php
declare(strict_types=1);

/**
 * Public payout figures (2026-10-21) — counted from Waiz Earn's own records, never estimated or seeded.
 *
 * What counts as SENT, per app:
 *   Learnify  redeem_transactions approved in the dashboard. Approving means the operator already sent the money
 *             ("Mark it approved only after the money has actually left your account"); since 2026-10-21 every
 *             approval also records the transfer's payment reference (paid_reference). Earlier approvals have none.
 *   Hearnify  hf_redemptions with status 'paid' and a paid time (an approval alone is not counted).
 *   Pald Earn pe_withdrawals_v2 with status 'paid' (with its payment reference), plus withdrawals the earlier
 *             Pald Earn marked successful (pe_redeem 'success', no reference recorded).
 *   Tracearn  not launched — not counted.
 * Always left out: managed (dummy) accounts, rows seeded for them, staff/admin and local demo accounts.
 * Pending requests are never added to "sent"; they are shown separately with their age.
 * Money is reported in pesos; other currencies use the platform's own fixed rates (waiz-locale.php).
 */

require_once __DIR__ . '/app-dbs.php';

if (!function_exists('waizPayoutTransparency')) {
    function waizPtHasColumn(PDO $db, string $table, string $column): bool
    {
        static $cache = [];
        $key = spl_object_id($db) . ":$table.$column";
        if (!array_key_exists($key, $cache)) {
            try {
                $st = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
                $st->execute([$table, $column]);
                $cache[$key] = (bool) $st->fetchColumn();
            } catch (Throwable $e) { $cache[$key] = false; }
        }
        return $cache[$key];
    }

    /** Sum amounts recorded per currency into pesos at the platform's rates. */
    function waizPtPhp(array $byCurrency): float
    {
        require_once dirname(__DIR__) . '/waiz-locale.php';
        $php = 0.0;
        foreach ($byCurrency as $cur => $amount) {
            $cur = strtoupper(trim((string) $cur)) ?: 'PHP';
            $php += $cur === 'PHP' ? (float) $amount : (float) (waizMoneyDisplay((float) $amount, $cur, 'PHP')['amount'] ?? 0);
        }
        return round($php, 2);
    }

    function waizPtMedianHours(array $minutes): ?float
    {
        $minutes = array_values(array_filter(array_map('floatval', $minutes), static fn(float $m): bool => $m >= 0));
        if (!$minutes) return null;
        sort($minutes);
        $n = count($minutes);
        $mid = intdiv($n, 2);
        $median = $n % 2 ? $minutes[$mid] : ($minutes[$mid - 1] + $minutes[$mid]) / 2;
        return round($median / 60, 1);
    }

    /** An empty result for one app (shown honestly as "no records" rather than hidden). */
    function waizPtBlank(string $name): array
    {
        return ['name' => $name, 'available' => false, 'sent_count' => 0, 'sent_php' => 0.0, 'with_reference_count' => 0, 'with_reference_php' => 0.0,
                'recent_count' => 0, 'recent_php' => 0.0, 'pending_count' => 0, 'pending_php' => 0.0, 'oldest_pending_days' => null,
                'median_hours' => null, 'median_sample' => 0, 'first_sent_at' => null];
    }

    /**
     * @param int $days length of the "recent" window (sent in the last N days; median measured over it too)
     */
    function waizPayoutTransparency(int $days = 30): array
    {
        static $cache = [];
        if (isset($cache[$days])) return $cache[$days];
        $days = max(1, min(365, $days));
        $apps = ['learnify' => waizPtBlank('Learnify'), 'hearnify' => waizPtBlank('Hearnify'), 'paldearn' => waizPtBlank('Pald Earn')];

        /* --- Learnify -------------------------------------------------------------------------------- */
        try {
            $db = waizMainPdo();
            if ($db) {
                $ref = waizPtHasColumn($db, 'redeem_transactions', 'paid_reference') ? "COALESCE(rt.paid_reference,'')" : "''";
                $paidAt = waizPtHasColumn($db, 'redeem_transactions', 'paid_at') ? 'COALESCE(rt.paid_at, rt.updated_at, rt.created_at)' : 'COALESCE(rt.updated_at, rt.created_at)';
                $dummy = waizPtHasColumn($db, 'users', 'is_dummy') ? 'COALESCE(u.is_dummy,0) = 0' : '1=1';
                $real = "JOIN users u ON u.id = rt.user_id AND {$dummy} AND COALESCE(u.is_admin,0) = 0
                         AND LOWER(COALESCE(u.dashboard_role,'user')) NOT IN ('admin','manager')";
                $a = waizPtBlank('Learnify'); $a['available'] = true; $by = $byRef = $byRecent = [];
                $st = $db->prepare("SELECT UPPER(COALESCE(NULLIF(rt.currency,''),'PHP')) cur, COUNT(*) n, COALESCE(SUM(rt.pesos),0) amt,
                                           SUM({$ref} <> '') nref, COALESCE(SUM(CASE WHEN {$ref} <> '' THEN rt.pesos END),0) amtref,
                                           SUM({$paidAt} >= DATE_SUB(NOW(), INTERVAL ? DAY)) nrec,
                                           COALESCE(SUM(CASE WHEN {$paidAt} >= DATE_SUB(NOW(), INTERVAL ? DAY) THEN rt.pesos END),0) amtrec,
                                           MIN({$paidAt}) first_at
                                      FROM redeem_transactions rt {$real}
                                     WHERE LOWER(COALESCE(rt.status,'')) IN ('success','approved','paid','completed')
                                     GROUP BY cur");
                $st->execute([$days, $days]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $a['sent_count'] += (int) $r['n']; $a['with_reference_count'] += (int) $r['nref']; $a['recent_count'] += (int) $r['nrec'];
                    $by[$r['cur']] = (float) $r['amt']; $byRef[$r['cur']] = (float) $r['amtref']; $byRecent[$r['cur']] = (float) $r['amtrec'];
                    if ($r['first_at'] && ($a['first_sent_at'] === null || $r['first_at'] < $a['first_sent_at'])) $a['first_sent_at'] = (string) $r['first_at'];
                }
                $a['sent_php'] = waizPtPhp($by); $a['with_reference_php'] = waizPtPhp($byRef); $a['recent_php'] = waizPtPhp($byRecent);
                $p = $db->query("SELECT UPPER(COALESCE(NULLIF(rt.currency,''),'PHP')) cur, COUNT(*) n, COALESCE(SUM(rt.pesos),0) amt,
                                        MAX(TIMESTAMPDIFF(DAY, rt.created_at, NOW())) oldest
                                   FROM redeem_transactions rt {$real} WHERE LOWER(COALESCE(rt.status,'')) = 'pending' GROUP BY cur")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $pb = [];
                foreach ($p as $r) { $a['pending_count'] += (int) $r['n']; $pb[$r['cur']] = (float) $r['amt']; $a['oldest_pending_days'] = max((int) $a['oldest_pending_days'], (int) $r['oldest']); }
                $a['pending_php'] = waizPtPhp($pb);
                if (!$a['pending_count']) $a['oldest_pending_days'] = null;
                $m = $db->prepare("SELECT TIMESTAMPDIFF(MINUTE, rt.created_at, {$paidAt}) FROM redeem_transactions rt {$real}
                                    WHERE LOWER(COALESCE(rt.status,'')) IN ('success','approved','paid','completed')
                                      AND {$paidAt} >= DATE_SUB(NOW(), INTERVAL ? DAY) LIMIT 5000");
                $m->execute([$days]);
                $mins = $m->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $a['median_hours'] = waizPtMedianHours($mins); $a['median_sample'] = count($mins);
                $apps['learnify'] = $a;
            }
        } catch (Throwable $e) { error_log('waizPayoutTransparency(learnify): ' . $e->getMessage()); }

        /* --- Hearnify -------------------------------------------------------------------------------- */
        try {
            $h = waizHearnifyPdo();
            if ($h && waizPtHasColumn($h, 'hf_redemptions', 'paid_at')) {
                $dummy = waizPtHasColumn($h, 'hf_users', 'is_dummy') ? 'COALESCE(u.is_dummy,0) = 0' : '1=1';
                $ref = waizPtHasColumn($h, 'hf_redemptions', 'payment_reference') ? "COALESCE(r.payment_reference,'')" : "''";
                $amt = waizPtHasColumn($h, 'hf_redemptions', 'net_amount') ? 'COALESCE(NULLIF(r.net_amount,0), r.cash_amount)' : 'r.cash_amount';
                $real = "JOIN hf_users u ON u.id = r.user_id AND {$dummy} AND r.request_uuid NOT LIKE 'HF-SEED-%'";
                $a = waizPtBlank('Hearnify'); $a['available'] = true; $by = $byRef = $byRecent = [];
                $st = $h->prepare("SELECT UPPER(COALESCE(NULLIF(r.currency_code,''),'PHP')) cur, COUNT(*) n, COALESCE(SUM({$amt}),0) amt,
                                          SUM({$ref} <> '') nref, COALESCE(SUM(CASE WHEN {$ref} <> '' THEN {$amt} END),0) amtref,
                                          SUM(r.paid_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) nrec,
                                          COALESCE(SUM(CASE WHEN r.paid_at >= DATE_SUB(NOW(), INTERVAL ? DAY) THEN {$amt} END),0) amtrec, MIN(r.paid_at) first_at
                                     FROM hf_redemptions r {$real}
                                    WHERE r.status = 'paid' AND r.paid_at IS NOT NULL GROUP BY cur");
                $st->execute([$days, $days]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $a['sent_count'] += (int) $r['n']; $a['with_reference_count'] += (int) $r['nref']; $a['recent_count'] += (int) $r['nrec'];
                    $by[$r['cur']] = (float) $r['amt']; $byRef[$r['cur']] = (float) $r['amtref']; $byRecent[$r['cur']] = (float) $r['amtrec'];
                    if ($r['first_at'] && ($a['first_sent_at'] === null || $r['first_at'] < $a['first_sent_at'])) $a['first_sent_at'] = (string) $r['first_at'];
                }
                $a['sent_php'] = waizPtPhp($by); $a['with_reference_php'] = waizPtPhp($byRef); $a['recent_php'] = waizPtPhp($byRecent);
                $pb = [];
                foreach ($h->query("SELECT UPPER(COALESCE(NULLIF(r.currency_code,''),'PHP')) cur, COUNT(*) n, COALESCE(SUM(r.cash_amount),0) amt,
                                           MAX(TIMESTAMPDIFF(DAY, r.created_at, NOW())) oldest
                                      FROM hf_redemptions r {$real} WHERE r.status IN ('pending','reviewing','approved') GROUP BY cur")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $a['pending_count'] += (int) $r['n']; $pb[$r['cur']] = (float) $r['amt']; $a['oldest_pending_days'] = max((int) $a['oldest_pending_days'], (int) $r['oldest']);
                }
                $a['pending_php'] = waizPtPhp($pb);
                if (!$a['pending_count']) $a['oldest_pending_days'] = null;
                $m = $h->prepare("SELECT TIMESTAMPDIFF(MINUTE, r.created_at, r.paid_at) FROM hf_redemptions r {$real}
                                   WHERE r.status = 'paid' AND r.paid_at >= DATE_SUB(NOW(), INTERVAL ? DAY) LIMIT 5000");
                $m->execute([$days]);
                $mins = $m->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $a['median_hours'] = waizPtMedianHours($mins); $a['median_sample'] = count($mins);
                $apps['hearnify'] = $a;
            }
        } catch (Throwable $e) { error_log('waizPayoutTransparency(hearnify): ' . $e->getMessage()); }

        /* --- Pald Earn ------------------------------------------------------------------------------- */
        try {
            $pd = waizPaldearnPdo();
            if ($pd) {
                $a = waizPtBlank('Pald Earn'); $a['available'] = true; $by = $byRef = $byRecent = []; $mins = []; $pb = [];
                $dummy = waizPtHasColumn($pd, 'pe_users', 'is_dummy') ? 'COALESCE(u.is_dummy,0) = 0' : '1=1';
                $excl = waizPtHasColumn($pd, 'pe_competition_exclusions_v2', 'user_id')
                    ? 'NOT EXISTS (SELECT 1 FROM pe_competition_exclusions_v2 ex WHERE ex.user_id = u.id)' : '1=1';
                if (waizPtHasColumn($pd, 'pe_withdrawals_v2', 'payment_ref')) {
                    $real = "JOIN pe_users u ON u.id = w.user_id AND {$dummy} AND {$excl}";
                    $st = $pd->prepare("SELECT UPPER(w.currency) cur, COUNT(*) n, COALESCE(SUM(w.payout_minor),0)/100 amt,
                                               SUM(COALESCE(w.payment_ref,'') <> '') nref, COALESCE(SUM(CASE WHEN COALESCE(w.payment_ref,'') <> '' THEN w.payout_minor END),0)/100 amtref,
                                               SUM(w.updated_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)) nrec,
                                               COALESCE(SUM(CASE WHEN w.updated_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY) THEN w.payout_minor END),0)/100 amtrec, MIN(w.updated_at) first_at
                                          FROM pe_withdrawals_v2 w {$real} WHERE w.status = 'paid' GROUP BY cur");
                    $st->execute([$days, $days]);
                    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                        $a['sent_count'] += (int) $r['n']; $a['with_reference_count'] += (int) $r['nref']; $a['recent_count'] += (int) $r['nrec'];
                        $by[$r['cur']] = ($by[$r['cur']] ?? 0) + (float) $r['amt']; $byRef[$r['cur']] = ($byRef[$r['cur']] ?? 0) + (float) $r['amtref'];
                        $byRecent[$r['cur']] = ($byRecent[$r['cur']] ?? 0) + (float) $r['amtrec'];
                        if ($r['first_at'] && ($a['first_sent_at'] === null || $r['first_at'] < $a['first_sent_at'])) $a['first_sent_at'] = (string) $r['first_at'];
                    }
                    foreach ($pd->query("SELECT UPPER(w.currency) cur, COUNT(*) n, COALESCE(SUM(w.payout_minor),0)/100 amt, MAX(TIMESTAMPDIFF(DAY, w.created_at, UTC_TIMESTAMP())) oldest
                                           FROM pe_withdrawals_v2 w {$real} WHERE w.status IN ('requested','approved','processing') GROUP BY cur")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                        $a['pending_count'] += (int) $r['n']; $pb[$r['cur']] = ($pb[$r['cur']] ?? 0) + (float) $r['amt']; $a['oldest_pending_days'] = max((int) $a['oldest_pending_days'], (int) $r['oldest']);
                    }
                    $m = $pd->prepare("SELECT TIMESTAMPDIFF(MINUTE, w.created_at, w.updated_at) FROM pe_withdrawals_v2 w {$real}
                                        WHERE w.status = 'paid' AND w.updated_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY) LIMIT 5000");
                    $m->execute([$days]);
                    $mins = $m->fetchAll(PDO::FETCH_COLUMN) ?: [];
                }
                if (waizPtHasColumn($pd, 'pe_redeem', 'status')) {
                    // The earlier Pald Earn: successful withdrawals, no payment reference recorded.
                    $real = "JOIN pe_users u ON u.id = r.user_id AND {$dummy} AND {$excl}";
                    $st = $pd->prepare("SELECT COUNT(*) n, COALESCE(SUM(r.pesos),0) amt,
                                               SUM(COALESCE(r.updated_at, r.created_at) >= DATE_SUB(NOW(), INTERVAL ? DAY)) nrec,
                                               COALESCE(SUM(CASE WHEN COALESCE(r.updated_at, r.created_at) >= DATE_SUB(NOW(), INTERVAL ? DAY) THEN r.pesos END),0) amtrec,
                                               MIN(COALESCE(r.updated_at, r.created_at)) first_at
                                          FROM pe_redeem r {$real}
                                         WHERE LOWER(COALESCE(r.status,'')) IN ('success','approved','paid','completed')
                                           AND COALESCE(r.acc_number,'') NOT LIKE 'Managed%'");
                    $st->execute([$days, $days]);
                    if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $a['sent_count'] += (int) $r['n']; $a['recent_count'] += (int) $r['nrec'];
                        $by['PHP'] = ($by['PHP'] ?? 0) + (float) $r['amt']; $byRecent['PHP'] = ($byRecent['PHP'] ?? 0) + (float) $r['amtrec'];
                        if ($r['first_at'] && ($a['first_sent_at'] === null || $r['first_at'] < $a['first_sent_at'])) $a['first_sent_at'] = (string) $r['first_at'];
                    }
                }
                $a['sent_php'] = waizPtPhp($by); $a['with_reference_php'] = waizPtPhp($byRef); $a['recent_php'] = waizPtPhp($byRecent);
                $a['pending_php'] = waizPtPhp($pb);
                if (!$a['pending_count']) $a['oldest_pending_days'] = null;
                $a['median_hours'] = waizPtMedianHours($mins); $a['median_sample'] = count($mins);
                $apps['paldearn'] = $a;
            }
        } catch (Throwable $e) { error_log('waizPayoutTransparency(paldearn): ' . $e->getMessage()); }

        $total = ['sent_count' => 0, 'sent_php' => 0.0, 'with_reference_count' => 0, 'with_reference_php' => 0.0,
                  'recent_count' => 0, 'recent_php' => 0.0, 'pending_count' => 0, 'pending_php' => 0.0];
        foreach ($apps as $a) foreach (array_keys($total) as $k) $total[$k] += $a[$k];
        foreach (['sent_php', 'with_reference_php', 'recent_php', 'pending_php'] as $k) $total[$k] = round($total[$k], 2);

        return $cache[$days] = [
            'generated_at' => gmdate('c'),
            'recent_days'  => $days,
            'apps'         => $apps,
            'total'        => $total,
            'source'       => 'Waiz Earn\'s own records. Not independently audited.',
        ];
    }

    /**
     * Recent sent withdrawals for public lists — anonymous by design: the app, the amount in pesos, the method
     * and the day. No name, photo, account, reference or exact time. Same counting rules as the figures above.
     */
    function waizPayoutRecentItems(int $limit = 12): array
    {
        $limit = max(1, min(30, $limit));
        require_once dirname(__DIR__) . '/waiz-locale.php';
        $items = [];
        $push = static function (string $app, string $method, float $amount, string $cur, ?string $at) use (&$items): void {
            if (!$at) return;
            $php = strtoupper($cur) === 'PHP' ? $amount : (float) (waizMoneyDisplay($amount, strtoupper($cur), 'PHP')['amount'] ?? 0);
            if ($php < 1) return;
            $items[] = ['app' => $app, 'method' => $method !== '' ? $method : 'Wallet', 'amount' => round($php, 2), 'day' => substr($at, 0, 10)];
        };
        try {
            if ($db = waizMainPdo()) {
                $dummy = waizPtHasColumn($db, 'users', 'is_dummy') ? 'COALESCE(u.is_dummy,0) = 0' : '1=1';
                $st = $db->prepare("SELECT rt.method, rt.pesos, COALESCE(NULLIF(rt.currency,''),'PHP') cur, COALESCE(rt.updated_at, rt.created_at) at
                                      FROM redeem_transactions rt JOIN users u ON u.id = rt.user_id AND {$dummy} AND COALESCE(u.is_admin,0) = 0
                                       AND LOWER(COALESCE(u.dashboard_role,'user')) NOT IN ('admin','manager')
                                     WHERE LOWER(COALESCE(rt.status,'')) IN ('success','approved','paid','completed')
                                     ORDER BY at DESC LIMIT ?");
                $st->bindValue(1, $limit, PDO::PARAM_INT); $st->execute();
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $push('learnify', (string) $r['method'], (float) $r['pesos'], (string) $r['cur'], $r['at']);
            }
        } catch (Throwable $e) { error_log('waizPayoutRecentItems(learnify): ' . $e->getMessage()); }
        try {
            $h = waizHearnifyPdo();
            if ($h && waizPtHasColumn($h, 'hf_redemptions', 'paid_at')) {
                $dummy = waizPtHasColumn($h, 'hf_users', 'is_dummy') ? 'COALESCE(u.is_dummy,0) = 0' : '1=1';
                $amt = waizPtHasColumn($h, 'hf_redemptions', 'net_amount') ? 'COALESCE(NULLIF(r.net_amount,0), r.cash_amount)' : 'r.cash_amount';
                $st = $h->prepare("SELECT r.method, {$amt} amt, COALESCE(NULLIF(r.currency_code,''),'PHP') cur, r.paid_at at
                                     FROM hf_redemptions r JOIN hf_users u ON u.id = r.user_id AND {$dummy}
                                    WHERE r.status = 'paid' AND r.paid_at IS NOT NULL AND r.request_uuid NOT LIKE 'HF-SEED-%'
                                    ORDER BY r.paid_at DESC LIMIT ?");
                $st->bindValue(1, $limit, PDO::PARAM_INT); $st->execute();
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $push('hearnify', (string) $r['method'], (float) $r['amt'], (string) $r['cur'], $r['at']);
            }
        } catch (Throwable $e) { error_log('waizPayoutRecentItems(hearnify): ' . $e->getMessage()); }
        try {
            if ($pd = waizPaldearnPdo()) {
                $dummy = waizPtHasColumn($pd, 'pe_users', 'is_dummy') ? 'COALESCE(u.is_dummy,0) = 0' : '1=1';
                if (waizPtHasColumn($pd, 'pe_withdrawals_v2', 'payment_ref')) {
                    $st = $pd->prepare("SELECT w.method, w.payout_minor/100 amt, w.currency cur, w.updated_at at FROM pe_withdrawals_v2 w
                                          JOIN pe_users u ON u.id = w.user_id AND {$dummy} WHERE w.status = 'paid' ORDER BY w.updated_at DESC LIMIT ?");
                    $st->bindValue(1, $limit, PDO::PARAM_INT); $st->execute();
                    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $push('paldearn', (string) $r['method'], (float) $r['amt'], (string) $r['cur'], $r['at']);
                }
            }
        } catch (Throwable $e) { error_log('waizPayoutRecentItems(paldearn): ' . $e->getMessage()); }
        usort($items, static fn(array $a, array $b): int => strcmp($b['day'], $a['day']));
        return array_slice($items, 0, $limit);
    }

    /** Pesos sent to real players across the launched apps (the hub's "paid out" line). */
    function waizPayoutSentPhp(?array $slugs = null): float
    {
        $t = waizPayoutTransparency();
        $sum = 0.0;
        foreach ($t['apps'] as $slug => $a) if ($slugs === null || in_array($slug, $slugs, true)) $sum += (float) $a['sent_php'];
        return floor($sum * 100) / 100;
    }
}

<?php
declare(strict_types=1);
/**
 * Waiz Earn — cross-app public earnings.
 *
 * The old activity panel listed approved withdrawals from one app. That was a
 * narrow and slightly misleading picture: it showed what a handful of people had
 * cashed out, not what the platform actually pays.
 *
 * This builds the real number. Every app is a separate database joined only by
 * Telegram ID, so a person is assembled across them and each app's points and
 * cash are converted to pesos at that app's OWN rate, taken from wh_apps:
 *
 *     peso = points / points_per_peso  +  cash / cash_per_peso
 *
 * Worked example with the live rates — Learnify 1,000 pts = ₱1 and 2 WC = ₱1,
 * Hearnify 1,500 pts = ₱1 and 1 HC = ₱1:
 *
 *     500 Waiz Cash      → ₱250.00
 *     150,000 Waiz points→ ₱150.00
 *     500 Hearn Cash     → ₱500.00
 *     1,500 Hearn points → ₱  1.00
 *                          ────────
 *                          ₱901.00
 *
 * The peso total is then converted once into the VIEWER's currency, so a visitor
 * in Japan sees the same earning as $15 and one in Manila sees ₱901.
 *
 * PRIVACY. Everything leaves this file already masked. No user id, no Telegram
 * id, no wallet number and no email is ever returned — masking in the template
 * or in JavaScript would still have put the secret on the wire.
 */

if (!function_exists('waizAppRates')) {
    /** slug => [points_per_peso, cash_per_peso], from the registry. */
    function waizAppRates(): array
    {
        static $rates = null;
        if ($rates !== null) return $rates;
        $rates = [];
        try {
            // The registry has to exist before it can be read. On a fresh
            // deployment none of the wh_* tables are there — the production
            // dump has not one of them — and without this every rate below
            // silently became the hard-coded fallback, which is precisely how
            // the public page ended up showing money that matched no database.
            if (function_exists('whEnsureSchema')) whEnsureSchema();

            if (function_exists('getDB') && ($db = getDB())) {
                $sql = 'SELECT slug, points_per_peso, cash_per_peso, is_active, status FROM wh_apps';
                foreach ($db->query($sql) as $r) {
                    $rates[(string) $r['slug']] = [
                        'points' => max(0.0001, (float) $r['points_per_peso']),
                        'cash'   => max(0.0001, (float) $r['cash_per_peso']),
                        // An app that is hidden or not yet launched must not
                        // contribute money to a public total.
                        'live'   => ((int) $r['is_active'] === 1
                                     && in_array((string) $r['status'], ['active', 'maintenance'], true)),
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('waizAppRates: ' . $e->getMessage());
        }

        // Conservative fallback if the registry is genuinely unreachable. These
        // are the rates the apps actually run on, not invented numbers:
        // Learnify 1,000 pts = P1 and 2 WC = P1; Hearnify 1,500 pts = P1 and
        // 1 HC = P1; PaldEarn 1,000 pts = P1 (PE_POINTS_PER_PESO) with no cash.
        return $rates ?: [
            'learnify' => ['points' => 1000, 'cash' => 2, 'live' => true],
            'hearnify' => ['points' => 1500, 'cash' => 1, 'live' => true],
            'paldearn' => ['points' => 1000, 'cash' => 1, 'live' => true],
        ];
    }
}

require_once WAIZ_ROOT . '/shared/app-dbs.php';
require_once WAIZ_ROOT . '/shared/earned.php';

if (!function_exists('waizWalletIconFor')) {
    /**
     * The wallet mark to show beside an earner.
     *
     * Region-appropriate: a Philippine earner shows GCash or Maya, everyone else
     * shows PayPal. We show the method they actually use where we know it and
     * fall back to the region default, never inventing a provider relationship —
     * this is "paid via", not a partnership badge.
     */
    function waizWalletIconFor(string $method, string $country): array
    {
        $m = strtolower(trim($method));
        $map = [
            'gcash'  => ['images/wallet-methods/gcash.ico',  'GCash'],
            'maya'   => ['images/wallet-methods/maya.ico',   'Maya'],
            'paymaya'=> ['images/wallet-methods/maya.ico',   'Maya'],
            'paypal' => ['images/wallet-methods/paypal.ico', 'PayPal'],
            'bank'   => ['images/wallet-methods/bank.svg',   'Bank'],
            'gotyme' => ['images/wallet-methods/bank.svg',   'GoTyme'],
        ];
        foreach ($map as $key => $pair) {
            if ($m !== '' && str_contains($m, $key)) return ['icon' => $pair[0], 'label' => $pair[1]];
        }
        // No stored method: fall back to what that region can actually use.
        // An UNKNOWN country is not an international one. PaldEarn stores no
        // country at all, so reading blank as "abroad" drew a PayPal mark
        // beside a peso amount in the very same row. Take the platform
        // default instead — the same one the currency already uses.
        $cc = strtoupper(trim($country));
        if ($cc === '' && function_exists('waizFallbackCountry')) $cc = waizFallbackCountry();
        if ($cc === '') $cc = 'PH';

        return $cc === 'PH'
            ? ['icon' => 'images/wallet-methods/gcash.ico',  'label' => 'GCash']
            : ['icon' => 'images/wallet-methods/paypal.ico', 'label' => 'PayPal'];
    }
}

if (!function_exists('waizCrossAppEarners')) {
    /**
     * Earners assembled across every app, in pesos.
     *
     * @param string $scope 'month' — earned in the last 30 days, from the
     *                      per-app ledgers (this is the "recent rewards" tab).
     *                      'total' — everything the account holds now, from the
     *                      balances (the "top users" tab).
     * @return array<int,array<string,mixed>> already masked, ready to render.
     */
    function waizCrossAppEarners(string $scope = 'total', int $limit = 8): array
    {
        static $cache = [];
        $key = $scope . ':' . $limit;
        if (isset($cache[$key])) return $cache[$key];

        $limit  = max(1, min(25, $limit));
        $rates  = waizAppRates();
        $lr     = $rates['learnify'] ?? ['points' => 1000, 'cash' => 2];
        $hr     = $rates['hearnify'] ?? ['points' => 1500, 'cash' => 1];
        $people = [];   // positive Telegram identity or app-local account key

        /* ---- Learnify / Waiz Earn (main database) ------------------------ */
        try {
            if (function_exists('getDB') && ($db = getDB())) {
                $rf = waizEarnHasManagedFlag($db, 'users') ? 'COALESCE(u.is_dummy, 0) = 0 AND ' : ''; // real players only (2026-10-21)
                if ($scope === 'month') {
                    // Time-scoped: what the ledger credited in the last 30 days.
                    $sql = 'SELECT u.id, u.telegram_id, u.tg_user_id, u.username, u.wallet_name, u.avatar,
                                   u.wallet_method, u.geo_country,
                                   COALESCE(SUM(ph.points), 0) AS pts, 0 AS cash
                              FROM points_history ph
                              JOIN users u ON u.id = ph.user_id
                             WHERE ' . $rf . 'ph.created_at >= (NOW() - INTERVAL 30 DAY)
                               AND COALESCE(ph.status, "approved") IN ("approved","success","completed")
                               AND COALESCE(u.is_admin, 0) = 0
                               AND LOWER(COALESCE(u.dashboard_role, "user")) NOT IN ("admin","manager")
                               AND LOWER(COALESCE(u.status, "active")) NOT IN ("suspended","merged")
                             GROUP BY u.id
                            HAVING pts > 0';
                } else {
                    $sql = 'SELECT u.id, u.telegram_id, u.tg_user_id, u.username, u.wallet_name, u.avatar,
                                   u.wallet_method, u.geo_country,
                                   COALESCE(u.points, 0) AS pts, COALESCE(u.waiz_cash, 0) AS cash
                              FROM users u
                             WHERE ' . $rf . 'COALESCE(u.is_admin, 0) = 0
                               AND LOWER(COALESCE(u.dashboard_role, "user")) NOT IN ("admin","manager")
                               AND LOWER(COALESCE(u.status, "active")) NOT IN ("suspended","merged")
                               AND (COALESCE(u.points,0) > 0 OR COALESCE(u.waiz_cash,0) > 0)';
                }
                foreach ($db->query($sql) as $r) {
                    $id = waizEarnerKey('learnify', (int) $r['id'], (int) ($r['telegram_id'] ?: ($r['tg_user_id'] ?: 0)));
                    $peso = ((float) $r['pts']) / $lr['points'] + ((float) $r['cash']) / $lr['cash'];
                    $people[$id] ??= ['peso' => 0.0, 'name' => '', 'avatar' => '', 'method' => '', 'country' => '', 'apps' => []];
                    $people[$id]['peso']   += $peso;
                    $people[$id]['name']    = (string) ($r['wallet_name'] ?: $r['username'] ?: 'Waiz member');
                    $people[$id]['avatar']  = (string) ($r['avatar'] ?? '');
                    $people[$id]['method']  = (string) ($r['wallet_method'] ?? '');
                    $people[$id]['country'] = (string) ($r['geo_country'] ?? '');
                    if ($peso > 0) $people[$id]['apps']['learnify'] = ($people[$id]['apps']['learnify'] ?? 0) + $peso;
                }
            }
        } catch (Throwable $e) { error_log('waizCrossAppEarners(learnify): ' . $e->getMessage()); }

        /* ---- Hearnify (separate database, joined by Telegram ID) --------- */
        try {
            if ($h = waizHearnifyPdo()) {
                $rf = waizEarnHasManagedFlag($h, 'hf_users') ? 'COALESCE(u.is_dummy, 0) = 0 AND ' : ''; // real players only (2026-10-21)
                if ($scope === 'month') {
                    $sql = 'SELECT u.id, u.telegram_id, u.username, u.first_name, u.photo_url, u.country_code,
                                   COALESCE(SUM(l.points), 0) AS pts, 0 AS cash
                              FROM hf_point_ledger l
                              JOIN hf_users u ON u.id = l.user_id
                             WHERE ' . $rf . 'l.created_at >= (NOW() - INTERVAL 30 DAY)
                               AND LOWER(COALESCE(u.status, "active")) NOT IN ("banned","suspended","blocked")
                             GROUP BY u.id
                            HAVING pts > 0';
                } else {
                    $sql = 'SELECT u.id, u.telegram_id, u.username, u.first_name, u.photo_url, u.country_code,
                                   COALESCE(u.points_balance, 0) AS pts,
                                   COALESCE(u.cash_balance, 0) AS cash
                              FROM hf_users u
                             WHERE ' . $rf . '(COALESCE(u.points_balance,0) > 0 OR COALESCE(u.cash_balance,0) > 0)
                               AND LOWER(COALESCE(u.status, "active")) NOT IN ("banned","suspended","blocked")';
                }
                foreach ($h->query($sql) as $r) {
                    $tg = waizEarnerKey('hearnify', (int) $r['id'], (int) ($r['telegram_id'] ?? 0));
                    $peso = ((float) $r['pts']) / $hr['points'] + ((float) $r['cash']) / $hr['cash'];
                    $people[$tg] ??= ['peso' => 0.0, 'name' => '', 'avatar' => '', 'method' => '', 'country' => '', 'apps' => []];
                    $people[$tg]['peso'] += $peso;
                    if ($people[$tg]['name'] === '') $people[$tg]['name'] = (string) ($r['username'] ?: $r['first_name'] ?: 'Waiz member');
                    if ($people[$tg]['avatar'] === '') $people[$tg]['avatar'] = (string) ($r['photo_url'] ?? '');
                    if ($people[$tg]['country'] === '') $people[$tg]['country'] = (string) ($r['country_code'] ?? '');
                    if ($peso > 0) $people[$tg]['apps']['hearnify'] = ($people[$tg]['apps']['hearnify'] ?? 0) + $peso;
                }
            }
        } catch (Throwable $e) { error_log('waizCrossAppEarners(hearnify): ' . $e->getMessage()); }

        /* ---- PaldEarn (separate database, joined by Telegram ID) --------- */
        // Was missing entirely. PaldEarn players earned real points that the
        // public total simply did not count, which is one half of the money on
        // that panel being wrong. 1,000 points = P1 (PE_POINTS_PER_PESO) and
        // there is no cash currency in PaldEarn, so the cash term is zero.
        if (!empty($rates['paldearn']['live'] ?? true)) {
            try {
                if ($pd = waizPaldearnPdo()) {
                    $rf = waizEarnHasManagedFlag($pd, 'pe_users') ? 'COALESCE(u.is_dummy, 0) = 0 AND ' : ''; // real players only (2026-10-21)
                    $pr = $rates['paldearn'] ?? ['points' => 1000, 'cash' => 1];
                    if ($scope === 'month') {
                        $sql = 'SELECT u.id, u.tg_id, u.username, u.avatar, u.geo_country,
                                       COALESCE(SUM(GREATEST(l.points,0)),0) AS pts
                                  FROM pe_log l
                                  JOIN pe_users u ON u.id = l.user_id
                                 WHERE ' . $rf . 'l.created_at >= (NOW() - INTERVAL 30 DAY)
                                 GROUP BY u.id
                                HAVING pts > 0';
                    } else {
                        $sql = 'SELECT u.id, u.tg_id, u.username, u.avatar, u.geo_country,
                                       COALESCE(u.points,0) AS pts
                                  FROM pe_users u
                                 WHERE ' . $rf . 'COALESCE(u.points,0) > 0';
                    }
                    foreach ($pd->query($sql) as $r) {
                        $tg = waizEarnerKey('paldearn', (int) $r['id'], (int) ($r['tg_id'] ?? 0));
                        $peso = ((float) $r['pts']) / max(0.0001, (float) $pr['points']);
                        $people[$tg] ??= ['peso' => 0.0, 'name' => '', 'avatar' => '', 'method' => '', 'country' => '', 'apps' => []];
                        $people[$tg]['peso'] += $peso;
                        // Only fill identity the main database did not supply, so
                        // a Learnify profile always wins over a PaldEarn one.
                        if ($people[$tg]['name'] === '')    $people[$tg]['name']    = (string) ($r['username'] ?: 'Waiz member');
                        if ($people[$tg]['avatar'] === '')  $people[$tg]['avatar']  = (string) ($r['avatar'] ?? '');
                        if ($people[$tg]['country'] === '') $people[$tg]['country'] = (string) ($r['geo_country'] ?? '');
                        if ($peso > 0) $people[$tg]['apps']['paldearn'] = ($people[$tg]['apps']['paldearn'] ?? 0) + $peso;
                    }
                }
            } catch (Throwable $e) { error_log('waizCrossAppEarners(paldearn): ' . $e->getMessage()); }
        }

        /* ---- Tracearn (separate database, joined by Telegram ID) --------- */
        // Gated on the registry: Tracearn is still coming_soon, so it adds
        // nothing today and starts counting by itself the day it goes live —
        // no code change needed at launch.
        if (!empty($rates['tracearn']['live'] ?? false)) {
            try {
                if ($tr = waizTracearnPdo()) {
                    $rf = waizEarnHasManagedFlag($tr, 'tr_users') ? 'COALESCE(u.is_dummy, 0) = 0 AND ' : ''; // real players only (2026-10-21)
                    $trr = $rates['tracearn'] ?? ['points' => 1000, 'cash' => 1];
                    if ($scope === 'month') {
                        $sql = 'SELECT u.id, u.telegram_id, u.username, u.avatar_url, u.country,
                                       COALESCE(SUM(GREATEST(l.amount,0)),0) AS pts, 0 AS cash
                                  FROM tr_point_ledger l
                                  JOIN tr_users u ON u.id = l.user_id
                                 WHERE ' . $rf . 'l.created_at >= (NOW() - INTERVAL 30 DAY)
                                   AND LOWER(COALESCE(u.status, "active")) NOT IN ("banned","suspended")
                                 GROUP BY u.id
                                HAVING pts > 0';
                    } else {
                        $sql = 'SELECT u.id, u.telegram_id, u.username, u.avatar_url, u.country,
                                       COALESCE(u.points,0) AS pts, COALESCE(u.trace_cash,0) AS cash
                                  FROM tr_users u
                                 WHERE ' . $rf . '(COALESCE(u.points,0) > 0 OR COALESCE(u.trace_cash,0) > 0)
                                   AND LOWER(COALESCE(u.status, "active")) NOT IN ("banned","suspended")';
                    }
                    foreach ($tr->query($sql) as $r) {
                        $tg = waizEarnerKey('tracearn', (int) $r['id'], (int) ($r['telegram_id'] ?? 0));
                        $peso = ((float) $r['pts']) / max(0.0001, (float) $trr['points'])
                              + ((float) $r['cash']) / max(0.0001, (float) $trr['cash']);
                        $people[$tg] ??= ['peso' => 0.0, 'name' => '', 'avatar' => '', 'method' => '', 'country' => '', 'apps' => []];
                        $people[$tg]['peso'] += $peso;
                        if ($people[$tg]['name'] === '')    $people[$tg]['name']    = (string) ($r['username'] ?: 'Waiz member');
                        if ($people[$tg]['avatar'] === '')  $people[$tg]['avatar']  = (string) ($r['avatar_url'] ?? '');
                        if ($people[$tg]['country'] === '') $people[$tg]['country'] = (string) ($r['country'] ?? '');
                        if ($peso > 0) $people[$tg]['apps']['tracearn'] = ($people[$tg]['apps']['tracearn'] ?? 0) + $peso;
                    }
                }
            } catch (Throwable $e) { error_log('waizCrossAppEarners(tracearn): ' . $e->getMessage()); }
        }
        /* ---- rank, mask, and hand back ---------------------------------- */
        uasort($people, static fn($a, $b) => $b['peso'] <=> $a['peso']);
        $out = []; $rank = 1;
        foreach ($people as $p) {
            if ($p['peso'] <= 0) continue;
            $name = (string) ($p['name'] !== '' ? $p['name'] : 'Waiz member');
            $w    = waizWalletIconFor((string) $p['method'], (string) $p['country']);
            $out[] = [
                'rank'    => $rank++,
                // Masked here, on the server. The full name never leaves.
                'name'    => function_exists('waizLandingMaskName') ? waizLandingMaskName($name) : '••••',
                'initial' => function_exists('waizLandingInitial') ? waizLandingInitial($name) : '?',
                // Only an avatar the account already publishes inside the apps.
                'avatar'  => function_exists('waizLandingAvatar') ? waizLandingAvatar($p['avatar']) : '',
                'peso'    => round((float) $p['peso'], 2),
                'wallet'  => $w['icon'],
                'wallet_label' => $w['label'],
                'apps'    => array_keys($p['apps']),
                // Each app's share in pesos, for the per-app breakdown beside the total.
                'app_values' => array_map(static fn($v): float => is_array($v) ? round((float) ($v['peso'] ?? 0), 2) : round((float) $v, 2), $p['apps']),
            ];
            if (count($out) >= $limit) break;
        }
        return $cache[$key] = $out;
    }
}

if (!function_exists('waizActivityWindow')) {
    /**
     * Same completed Monday–Sunday week as the Mini App Hub.
     */
    function waizActivityWindow(): string
    {
        return 'last_week';
    }
}

if (!function_exists('waizCrossAppTopEarned')) {
    /**
     * The people who EARNED the most inside the window, across every app, in
     * pesos — shared/earned.php, the same function the Mini App Hub rail uses.
     * Already masked, ready to render, same shape as waizCrossAppEarners().
     */
    function waizCrossAppTopEarned(string $window, int $limit = 8): array
    {
        $start = waizEarnWindowStart($window) ?? waizEarnWindowStart('last_week');
        $out = [];
        $rank = 1;
        foreach (waizCrossAppEarned($start, waizAppRates(), max(1, min(25, $limit)), waizEarnWindowEnd($window)) as $p) {
            $name = (string) ($p['name'] !== '' ? $p['name'] : 'Waiz member');
            $w    = waizWalletIconFor((string) $p['method'], (string) $p['country']);
            $out[] = [
                'rank'    => $rank++,
                // Masked here, on the server. The full name never leaves.
                'name'    => function_exists('waizLandingMaskName') ? waizLandingMaskName($name) : '••••',
                'initial' => function_exists('waizLandingInitial') ? waizLandingInitial($name) : '?',
                'avatar'  => function_exists('waizLandingAvatar') ? waizLandingAvatar($p['avatar']) : '',
                'peso'    => round((float) $p['peso'], 2),
                'points'  => (int) $p['points'],
                'cash'    => round((float) $p['cash'], 2),
                'wallet'  => $w['icon'],
                'wallet_label' => $w['label'],
                'apps'    => array_keys($p['apps']),
                // Each app's share in pesos, for the per-app breakdown beside the total.
                'app_values' => array_map(static fn($v): float => is_array($v) ? round((float) ($v['peso'] ?? 0), 2) : round((float) $v, 2), $p['apps']),
            ];
        }
        return $out;
    }
}

if (!function_exists('waizPromoLines')) {
    /**
     * The Mini App Hub's ticker lines, for the public page.
     *
     * Same rows (Dashboard → Mini App Hub → Ticker), same figures
     * (app/lib/hub.php whTickerItems), shown in THIS visitor's currency and —
     * for the two stock lines — in their language. A line the operator wrote
     * themselves is shown exactly as written.
     *
     * @return list<array{text:string, amounts:list<string>}> amounts = the
     *         formatted figures inside text, for the template to emphasise
     */
    function waizPromoLines(string $currency, string $appName = 'Waiz Earn'): array
    {
        if (!function_exists('whTickerItems') || !function_exists('waizFormatMoney')) return [];
        try {
            $items = whTickerItems();
        } catch (Throwable $e) {
            error_log('waizPromoLines: ' . $e->getMessage());
            return [];
        }

        // 'payout' rounds down: a public figure never reads higher than it is.
        $money = static fn(float $php): string =>
            waizFormatMoney(waizConvertFromPhp($php, $currency, 'payout'), $currency);

        // Stock lines become a translated sentence. Keyed on the template with its
        // whitespace collapsed, so a stray double space still matches.
        $stock = [
            'Earn up to {peso} / month {local}'       => ['promo.earn_up_to', '{peso}'],
            'Earn up to {peso} / month'               => ['promo.earn_up_to', '{peso}'],
            '{paid_total} paid out to members so far' => ['promo.paid_total', '{paid_total}'],
        ];

        $out = [];
        foreach ($items as $item) {
            $key = trim((string) preg_replace('/\s+/', ' ', $item['template']));
            if (isset($stock[$key]) && function_exists('t')) {
                [$tKey, $token] = $stock[$key];
                $amount = $money((float) ($item['figures'][$token] ?? 0));
                $out[] = ['text' => t($tKey, ['amount' => $amount]), 'amounts' => [$amount]];
                continue;
            }
            $vars = ['{app}' => $appName, '{local}' => ''];
            $amounts = [];
            foreach ($item['figures'] as $token => $php) {
                $vars[$token] = $amounts[] = $money((float) $php);
            }
            $text = trim((string) preg_replace('/\s{2,}/', ' ', strtr($item['template'], $vars)));
            if ($text !== '') $out[] = ['text' => $text, 'amounts' => $amounts];
        }
        return $out;
    }
}

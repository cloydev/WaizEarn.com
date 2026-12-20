<?php
declare(strict_types=1);

/**
 * Demo balances — one tool for all three apps.
 *
 * ── WHY THIS EXISTS ───────────────────────────────────────────────────────
 * There were two half-tools. `api/demo-balance.php` handled Learnify and
 * PaldEarn; Hearnify had a separate endpoint on a different page, so the Demo
 * Center simply had no Hearnify at all. Two implementations of the same idea
 * meant two sets of bugs: the Learnify one called insertWaizCashTransaction()
 * with the wrong signature and had never once written a Waiz Cash ledger row.
 *
 * Everything now goes through ONE registry and ONE apply path.
 *
 * ── THE REGISTRY IS THE POINT ─────────────────────────────────────────────
 * Each app declares its balances once: the column, the ledger, the decimals,
 * the withdrawal minimum. That single declaration drives server validation AND
 * the client's dropdowns, so the "Balance" list can never offer a type the
 * server will reject — which is exactly what happened when PaldEarn was offered
 * a Waiz Cash option it does not have.
 *
 * ── ADD, NEVER SET ────────────────────────────────────────────────────────
 * Every operation is a delta. An absolute "set" is the operation that silently
 * wipes a real balance the first time it is pointed at the wrong account.
 * Balances clamp at zero, and the caller is told what ACTUALLY moved rather
 * than what was asked for.
 */
final class DemoBalanceService
{
    /** A slipped keypress must not be able to mint a fortune. */
    private const MAX_ABS = 10000000;

    /**
     * Every app and every balance it owns.
     *
     * `min` is the withdrawal threshold in that balance's own units, resolved
     * live so the panel always states the real, currently-configured figure.
     */
    public static function registry(): array
    {
        $traceSize=0;
        require_once dirname(__DIR__,2).'/shared/local-demo.php';
        if (waizLocalDemoRequest()) {
            try {
                self::db('tracearn');
                $traceSize=(int)\Tracearn\Settings::get('ticket_size');
            }catch(Throwable $e){ /* Demo Center reports connection state separately. */ }
        }
        return [
            'learnify' => [
                'label'    => 'Learnify',
                'currency' => '₱',
                'balances' => [
                    'points' => [
                        'label' => 'Points', 'dp' => 0, 'column' => 'points',
                        'min'   => function_exists('getMinRedeemPoints') ? (int) getMinRedeemPoints() : 200000,
                        'note'  => 'Withdrawable balance. 1,000 Points = ₱1.',
                    ],
                    'cash' => [
                        'label' => 'Waiz Cash', 'dp' => 2, 'column' => 'waiz_cash',
                        'min'   => 0,
                        'note'  => 'Only becomes Points through the Conversion Journey.',
                    ],
                ],
            ],
            'paldearn' => [
                'label'    => 'Pald Earn',
                'currency' => '$',
                'balances' => [
                    'points' => [
                        'label' => 'Points', 'dp' => 0, 'scale' => 1, 'min' => 0,
                        'note' => 'Current app Points. Positive changes use the funded reward ledger; convert Points to Gold in the app.',
                    ],
                    'gold' => [
                        'label' => 'Gold Diamonds', 'dp' => 3, 'scale' => 1000, 'min' => 0,
                        'note' => 'Enter whole Gold Diamonds, up to 3 decimals. Stored as integer milli-diamonds; convertible to Blue Diamonds.',
                    ],
                    'blue' => [
                        'label' => 'Blue Diamonds', 'dp' => 6, 'scale' => 1000000, 'min' => 500,
                        'note' => 'Enter whole Blue Diamonds, up to 6 decimals. 500 Blue = US$5 withdrawal minimum; a dated payout rate is also required.',
                    ],
                    'iron' => [
                        'label' => 'Irons', 'dp' => 0, 'scale' => 1, 'min' => 0,
                        'note' => 'Current app Irons for the shop. Not directly withdrawable.',
                    ],
                    'legacy_points' => [
                        'label' => 'Legacy Points', 'dp' => 0, 'column' => 'points', 'scale' => 1,
                        'min' => 100000,
                        'note' => 'Old app balance only: 1,000 legacy Points = ₱1. Kept separate from all current app assets.',
                    ],
                ],
            ],
            'hearnify' => [
                'label'    => 'Hearnify',
                'currency' => '₱',
                'balances' => [
                    'coin' => [
                        'label' => 'Hearn Coin', 'dp' => 0, 'column' => 'points_balance',
                        'min'   => self::hfSetting('minimum_redeem_points', 450000),
                        'note'  => 'Withdrawable. Cashing out takes the WHOLE balance at once.',
                    ],
                    'cash' => [
                        'label' => 'Hearn Cash', 'dp' => 2, 'column' => 'cash_balance',
                        // Hearn Cash is already denominated in pesos and leaves
                        // only through fixed tiers; the first tier is the bar.
                        'min'   => 720,
                        'note'  => 'Peso-denominated. Withdraws in fixed tiers, the first at ₱720.',
                    ],
                    'tickets' => [
                        'label' => 'Tickets', 'dp' => 0, 'column' => 'tickets_balance',
                        'min'   => 0,
                        'note'  => 'Spent on Encore Drop spins. Not withdrawable.',
                    ],
                ],
            ],
            'tracearn' => [
                'label' => 'Tracearn · Local demo', 'currency' => 'Points',
                'balances' => [
                    'points' => ['label' => 'Points', 'dp' => 0, 'column' => 'points', 'min' => $traceSize, 'note' => 'Points for local redemption tests only.'],
                    'cash' => ['label' => 'Trace Cash', 'dp' => 2, 'column' => 'trace_cash', 'min' => 0, 'note' => 'Separate game balance. No real cash value.'],
                ],
            ],
            'promoters' => [
                'label' => 'Promoters', 'currency' => '$',
                'balances' => [
                    'cash' => ['label' => 'Available wallet (USD)', 'dp' => 2, 'column' => 'balance', 'min' => 0,
                        'note' => 'Enter USD. The app displays its equivalent in the player’s currency.'],
                ],
            ],
        ];
    }

    private static function hfSetting(string $key, int $fallback): int
    {
        try {
            if (function_exists('hfSettings')) {
                $s = hfSettings();
                if (isset($s[$key]) && is_numeric($s[$key])) return (int) $s[$key];
            }
        } catch (Throwable $e) { /* fall through */ }
        return $fallback;
    }

    /** The connection each app really uses. */
    public static function db(string $app): PDO
    {
        switch ($app) {
            case 'learnify': return getDB();
            case 'paldearn': return BotManagementService::paldDb();
            case 'hearnify': return getHearnifyDB();
            case 'tracearn':
                if (!is_file(dirname(__DIR__, 2) . '/tracearn/bootstrap.php')) throw new DomainException('Tracearn is not installed on this server.');
                require_once dirname(__DIR__, 2) . '/tracearn/bootstrap.php';
                return \Tracearn\DB::connection();
            case 'promoters':
                require_once dirname(__DIR__, 2) . '/promoters/bootstrap.php';
                return \Waiz\Promoters\Lib\Db::pdo();
        }
        throw new InvalidArgumentException('Unknown app: ' . $app);
    }

    /** Validate an app/balance pair, returning the balance definition. */
    public static function resolve(string $app, string $kind): array
    {
        $reg = self::registry();
        if (!isset($reg[$app]))                    throw new DomainException('Unknown app.');
        if (!isset($reg[$app]['balances'][$kind])) throw new DomainException(
            $reg[$app]['label'] . ' has no "' . $kind . '" balance.');
        return $reg[$app]['balances'][$kind] + ['app' => $app, 'kind' => $kind];
    }

    /**
     * Recent players for one app, with every balance that app owns.
     *
     * `$q` filters by name or id so the picker stays usable past the first
     * 25 accounts — the old fixed LIMIT 25 made a large install unworkable.
     */
    public static function players(string $app, string $q = '', int $limit = 25): array
    {
        $reg = self::registry();
        if (!isset($reg[$app])) return [];
        $limit = max(1, min(50, $limit));
        $q = trim($q);

        try {
            $db = self::db($app);
            if ($app === 'paldearn') return self::paldPlayers($db, $q, $limit);
            if ($app === 'promoters') {
                // Promoters (rebuilt 2026-11-19): the available balance of the micro-dollar ledger.
                $st = $db->prepare('SELECT m.id, COALESCE(NULLIF(m.tg_username,""), NULLIF(m.first_name,""), CONCAT("member#",m.id)) AS name,
                    COALESCE((SELECT SUM(l.amount_micro) FROM pm_ledger l WHERE l.member_id=m.id AND l.state="available"),0)/1000000 AS bal_cash FROM pm_members m
                    WHERE m.tg_username LIKE ? OR m.first_name LIKE ? OR m.id=? ORDER BY m.id DESC LIMIT ' . $limit);
                $st->execute(['%' . $q . '%', '%' . $q . '%', ctype_digit($q) ? (int) $q : -1]);
                return array_map(static fn($row) => ['id' => (int) $row['id'], 'name' => $row['name'],
                    'balances' => ['cash' => (float) $row['bal_cash']]], $st->fetchAll(PDO::FETCH_ASSOC));
            }
            [$table, $nameSql, $idCol] = match ($app) {
                'learnify' => ['users',    'COALESCE(NULLIF(username, ""), CONCAT("user#", id))', 'id'],
                'paldearn' => ['pe_users', 'COALESCE(NULLIF(username, ""), CONCAT("player#", id))', 'id'],
                'hearnify' => ['hf_users', 'COALESCE(NULLIF(username, ""), NULLIF(first_name, ""), CONCAT("listener#", id))', 'id'],
                'tracearn' => ['tr_users', "CONCAT(display_name, ' · @', username)", 'id'],
            };
            $cols = [];
            foreach ($reg[$app]['balances'] as $kind => $def) $cols[] = "`{$def['column']}` AS `bal_{$kind}`";

            $where = '';
            $args  = [];
            if ($q !== '') {
                // Numeric input is almost always an id, so match it as one AND
                // as a name fragment rather than guessing.
                $where = "WHERE {$nameSql} LIKE ? OR {$idCol} = ?";
                $args  = ['%' . $q . '%', ctype_digit($q) ? (int) $q : -1];
            }
            $sql = "SELECT {$idCol} AS id, {$nameSql} AS name, " . implode(', ', $cols)
                 . " FROM {$table} {$where} ORDER BY {$idCol} DESC LIMIT {$limit}";
            $st = $db->prepare($sql);
            $st->execute($args);

            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $balances = [];
                foreach ($reg[$app]['balances'] as $kind => $def) {
                    $balances[$kind] = $def['dp'] > 0
                        ? round((float) ($row['bal_' . $kind] ?? 0), $def['dp'])
                        : (int) ($row['bal_' . $kind] ?? 0);
                }
                $out[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'balances' => $balances];
            }
            return $out;
        } catch (Throwable $e) {
            error_log("DemoBalanceService::players({$app}): " . $e->getMessage());
            return [];
        }
    }

    /**
     * Apply a delta and write the app's own ledger row.
     *
     * Runs in a transaction with the player row locked, so the reported "before"
     * and "after" describe this change and not a reward that happened to land
     * in between.
     *
     * @return array{name:string,applied:float,balance:float,clamped:bool}
     */
    public static function apply(string $app, int $userId, string $kind, float $amount): array
    {
        $def = self::resolve($app, $kind);
        if (!is_finite($amount)) throw new DomainException('Enter a finite amount.');
        if ($userId <= 0)               throw new DomainException('Choose a player.');
        if ($amount == 0.0)             throw new DomainException('Enter an amount.');
        if (abs($amount) > self::MAX_ABS) throw new DomainException('That amount is too large.');

        $amount = $def['dp'] > 0 ? round($amount, $def['dp']) : (float) (int) round($amount);
        if ($amount == 0.0) throw new DomainException('The amount rounds to zero for this balance.');
        $db     = self::db($app);
        if ($app === 'paldearn') return self::paldDelta($db, $userId, $kind, $amount, $def);
        if ($app === 'promoters') return self::promotersDelta($userId, $amount);
        $col    = $def['column'];

        [$table, $nameSql] = match ($app) {
            'learnify' => ['users',    'COALESCE(NULLIF(username, ""), CONCAT("user#", id))'],
            'paldearn' => ['pe_users', 'COALESCE(NULLIF(username, ""), CONCAT("player#", id))'],
            'hearnify' => ['hf_users', 'COALESCE(NULLIF(username, ""), NULLIF(first_name, ""), CONCAT("listener#", id))'],
            'tracearn' => ['tr_users', 'COALESCE(NULLIF(username, ""), CONCAT("tracer#", id))'],
        };

        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT id, {$nameSql} AS name, `{$col}` AS bal FROM {$table} WHERE id = ? FOR UPDATE");
            $st->execute([$userId]);
            $player = $st->fetch(PDO::FETCH_ASSOC);
            if (!$player) throw new DomainException('That player does not exist.');

            $before = (float) $player['bal'];
            // GREATEST(0, …) is required, not just tidy: the Hearnify balance
            // columns are UNSIGNED, so a negative result is a hard SQL error
            // rather than a clamp.
            $db->prepare("UPDATE {$table} SET `{$col}` = GREATEST(0, `{$col}` + ?) WHERE id = ?")
               ->execute([$amount, $userId]);
            $after = (float) $db->query("SELECT `{$col}` FROM {$table} WHERE id = " . (int) $userId)->fetchColumn();
            $applied = $def['dp'] > 0 ? round($after - $before, $def['dp']) : (float) (int) ($after - $before);

            if ($applied != 0.0) {
                self::ledger($db, $app, $kind, $userId, $applied, $after);
                if ($app === 'tracearn') \Tracearn\AdminService::log((string)($_SESSION['dashboard_user']??'admin'), 'demo_balance',
                    ['id'=>$userId,'balance'=>$before],['kind'=>$kind,'delta'=>$applied,'balance'=>$after]);
            }

            $db->commit();
            return [
                'name'    => (string) $player['name'],
                'applied' => $applied,
                'balance' => $def['dp'] > 0 ? round($after, $def['dp']) : (float) (int) $after,
                'clamped' => abs($applied) < abs($amount),
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) { try { $db->rollBack(); } catch (Throwable $ignored) {} }
            throw $e;
        }
    }

    /** Pald Earn's new assets live in the balanced journal, not pe_users.points. */
    private static function paldPlayers(PDO $db, string $q, int $limit): array
    {
        $name = 'COALESCE(NULLIF(u.username,""), CONCAT("player#",u.id))';
        $st = $db->prepare('SELECT u.id, ' . $name . ' AS name, u.points AS legacy_points,
            COALESCE(SUM(CASE WHEN a.asset="points" THEN a.balance ELSE 0 END),0) AS points,
            COALESCE(SUM(CASE WHEN a.asset="gold" THEN a.balance ELSE 0 END),0) AS gold,
            COALESCE(SUM(CASE WHEN a.asset="blue" THEN a.balance ELSE 0 END),0) AS blue,
            COALESCE(SUM(CASE WHEN a.asset="iron" THEN a.balance ELSE 0 END),0) AS iron
            FROM pe_users u LEFT JOIN pe_accounts a ON a.owner=CONCAT("user:",u.id)
            WHERE ' . $name . ' LIKE ? OR u.id=? GROUP BY u.id,u.username,u.points ORDER BY u.id DESC LIMIT ' . $limit);
        $st->execute(['%' . $q . '%', ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : -1]);
        $rows = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $balances = [];
            foreach (self::registry()['paldearn']['balances'] as $asset => $definition) {
                $balances[$asset] = (int) $row[$asset] / $definition['scale'];
            }
            $rows[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'balances' => $balances];
        }
        return $rows;
    }

    /** No synthetic funding: credits consume the same explicitly funded pool as app rewards. */
    private static function paldDelta(PDO $db, int $userId, string $kind, float $amount, array $def): array
    {
        require_once dirname(__DIR__, 2) . '/shared/local-demo.php';
        if (!waizLocalDemoRequest() || !waizLocalDemoDatabase($db)) {
            throw new DomainException('Pald Earn demo balances require a local browser and database.');
        }
        return \PaldEarn\DB::tx(static function () use ($db, $userId, $kind, $amount, $def): array {
            $st = $db->prepare('SELECT id,username,points FROM pe_users WHERE id=? FOR UPDATE');
            $st->execute([$userId]);
            $player = $st->fetch(PDO::FETCH_ASSOC);
            if (!$player) throw new DomainException('That player does not exist.');
            $requested = (int) round($amount * $def['scale']);
            $reference = 'demo-balance:' . \PaldEarn\DB::id();
            if ($kind === 'legacy_points') {
                $before = (int) $player['points'];
                $delta = max(-$before, $requested);
                $db->prepare('UPDATE pe_users SET points=points+? WHERE id=?')->execute([$delta, $userId]);
                if ($delta !== 0) $db->prepare('INSERT INTO pe_log(user_id,type,points,note) VALUES(?,?,?,?)')
                    ->execute([$userId, 'admin_topup', $delta, 'Local Demo Center: legacy Points adjustment']);
            } else {
                if (!\PaldEarn\DB::one('SELECT user_id FROM pe_profiles WHERE user_id=?', [$userId])) {
                    throw new DomainException('Open Pald Earn as this local player first to initialize the current app profile.');
                }
                \PaldEarn\DB::profile($userId, true);
                $before = \PaldEarn\LedgerService::balances($userId)[$kind];
                $delta = max(-$before, $requested);
                $details = ['actor' => 'dashboard-local-demo', 'reason' => 'Local Demo Center balance adjustment', 'demo' => true];
                if ($delta > 0) \PaldEarn\LedgerService::reward($userId, $reference, 'admin_adjustment', [$kind => $delta], $details);
                elseif ($delta < 0) \PaldEarn\LedgerService::post($reference, $userId, 'admin_adjustment', [
                    ['user:' . $userId, $kind, $delta], ['system:demo-adjustment', $kind, -$delta],
                ], $details + ['amounts' => [$kind => $delta]]);
            }
            \PaldEarn\ProductService::audit('dashboard-local-demo', 'demo_balance', 'Local Demo Center balance adjustment', [
                'user_id' => $userId, 'asset' => $kind, 'requested_units' => $requested, 'applied_units' => $delta,
            ]);
            return ['name' => (string) ($player['username'] ?: 'player#' . $userId),
                'applied' => $delta / $def['scale'], 'balance' => ($before + $delta) / $def['scale'],
                'clamped' => abs($delta) < abs($requested)];
        });
    }

    /**
     * Write the movement to the ledger the app itself uses.
     *
     * A test top-up that skips this is invisible in the player's own history —
     * which breaks the very reconciliation you use this tool to test.
     */
    private static function ledger(PDO $db, string $app, string $kind, int $userId, float $applied, float $after): void
    {
        $note = 'Dashboard demo balance (testing)';
        $ref  = 'admin-topup-' . bin2hex(random_bytes(8));
        $dir  = $applied >= 0 ? 'credit' : 'debit';

        try {
            if ($app === 'learnify' && $kind === 'points') {
                if (function_exists('insertPointsHistory')) {
                    insertPointsHistory($db, [
                        'user_id' => $userId, 'source' => 'Dashboard demo balance',
                        'points' => (int) $applied, 'status' => 'success',
                        'reason_detail' => $note, 'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            } elseif ($app === 'learnify' && $kind === 'cash') {
                // Signature is (PDO, int, float, string type, string desc).
                // The old caller omitted the PDO and threw a TypeError on every
                // call, swallowed by an empty catch — no Waiz Cash movement from
                // this tool was ever recorded.
                if (function_exists('insertWaizCashTransaction')) {
                    insertWaizCashTransaction($db, $userId, abs($applied), $dir, $note);
                }
            } elseif ($app === 'paldearn') {
                $db->prepare('INSERT INTO pe_log (user_id, type, points, note) VALUES (?,?,?,?)')
                   ->execute([$userId, 'admin_topup', (int) $applied, $note]);
            } elseif ($app === 'tracearn') {
                $tbl = $kind === 'cash' ? 'tr_cash_ledger' : 'tr_point_ledger';
                $db->prepare("INSERT INTO {$tbl}(user_id,amount,balance_after,event_type,reference,created_at) VALUES(?,?,?,'admin_topup',?,NOW())")
                    ->execute([$userId, $applied, $after, $ref]);
            } elseif ($app === 'hearnify') {
                [$tbl, $amtCol] = match ($kind) {
                    'coin'    => ['hf_point_ledger',  'points'],
                    'cash'    => ['hf_cash_ledger',   'amount'],
                    'tickets' => ['hf_ticket_ledger', 'tickets'],
                };
                $db->prepare("INSERT INTO {$tbl} (user_id, direction, {$amtCol}, balance_after, event_type, reference_id, created_at)
                              VALUES (?,?,?,?,'admin_topup',?,NOW())")
                   ->execute([$userId, $dir, abs($applied), $after, $ref]);
            }
        } catch (Throwable $e) {
            error_log("DemoBalanceService::ledger({$app}/{$kind}): " . $e->getMessage());
            throw $e;
        }
    }

    /** Local test funding: an 'adjust' row in the rebuilt Promoters ledger (available at once; never below zero). */
    private static function promotersDelta(int $memberId, float $usd): array
    {
        require_once dirname(__DIR__, 2) . '/shared/local-demo.php';
        if (!waizLocalDemoRequest() || !waizLocalDemoDatabase(self::db('promoters'))) {
            throw new DomainException('Promoters demo funding requires a local browser and database.');
        }
        return \Waiz\Promoters\Lib\Db::transaction(static function () use ($memberId, $usd): array {
            $m = \Waiz\Promoters\Lib\Db::one('SELECT id, tg_username, first_name FROM pm_members WHERE id = ? FOR UPDATE', [$memberId]);
            if (!$m) throw new DomainException('That member does not exist.');
            $before = \Waiz\Promoters\App\Ledger::balances($memberId)['available'];
            $requested = (int) round($usd * 1000000);
            $delta = max(-$before, $requested);
            if ($delta !== 0) \Waiz\Promoters\App\Ledger::add($memberId, 'adjust', 'demo:' . bin2hex(random_bytes(12)), $delta, 'available', null, 'Local test wallet adjustment');
            return ['name' => (string) ($m['tg_username'] ?: $m['first_name']), 'applied' => $delta / 1000000, 'balance' => ($before + $delta) / 1000000,
                'clamped' => $delta !== $requested];
        });
    }
}

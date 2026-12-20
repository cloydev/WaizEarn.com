<?php
declare(strict_types=1);

/**
 * One balance desk for all three apps.
 *
 * Every app keeps its own currencies in its own database, so the modal that
 * edits them used to be written three times and drifted three ways. This class
 * holds the whole map — which currencies an app has, where each one is stored,
 * and which ledger records a change — so the dashboard only ever asks for
 * "the balances of user N in app X" and posts back "move currency C by amount A".
 *
 * A change is never silent: each currency names the ledger its adjustment is
 * written to, and a reason is mandatory at the API boundary.
 */
final class DashboardBalanceService
{
    /**
     * app => currency key => definition.
     *  col      the column on the app's user row, or null when the balance
     *           lives in its own table (easy tickets)
     *  decimals 2 for money, 0 for counters — drives both display and input step
     *  icon     path relative to the dashboard directory
     */
    public const MAP = [
        'learnify' => [
            'points'     => ['label' => 'Points',       'col' => 'points',     'decimals' => 0, 'icon' => '../learnify/images/icons/point.ico'],
            'waiz_cash'  => ['label' => 'Waiz Cash',    'col' => 'waiz_cash',  'decimals' => 2, 'icon' => '../learnify/images/icons/waizcash.ico'],
            'xp'         => ['label' => 'XP',           'col' => 'xp',         'decimals' => 0, 'icon' => '../learnify/images/icons/Achievements.ico'],
        ],
        'hearnify' => [
            'points'     => ['label' => 'Hearn Coin',   'col' => 'points_balance',  'decimals' => 0, 'icon' => '../hearnify/images/icons/points.ico'],
            'cash'       => ['label' => 'Hearn Cash (₱)', 'col' => 'cash_balance',    'decimals' => 2, 'icon' => '../hearnify/images/icons/hearncash.ico'],
            'tickets'    => ['label' => 'Tickets',      'col' => 'tickets_balance', 'decimals' => 0, 'icon' => '../hearnify/images/icons/drop.ico'],
        ],
        'paldearn' => [
            // The app's own art (paldearn/images/icons): stone = Points, the two diamonds = Gold and Blue, the ingot = Irons.
            'points' => ['label' => 'Points', 'col' => null, 'decimals' => 0, 'icon' => '../paldearn/images/icons/stone.webp'],
            'gold' => ['label' => 'Gold', 'col' => null, 'decimals' => 3, 'icon' => '../paldearn/images/icons/golddiamond.webp'],
            'blue' => ['label' => 'Blue', 'col' => null, 'decimals' => 6, 'icon' => '../paldearn/images/icons/bluediamond.webp'],
            'iron' => ['label' => 'Irons', 'col' => null, 'decimals' => 0, 'icon' => '../paldearn/images/icons/iron.webp'],
        ],
        // Added 2026-09-23 with the shared user directory. Both currencies are
        // moved by TracearnAdminService, which ledgers and logs the change —
        // this map only says they exist and how to show them.
        'tracearn' => [
            'points'     => ['label' => 'Points',       'col' => 'points',     'decimals' => 0, 'icon' => '../tracearn/assets/points.webp'],
            'trace_cash' => ['label' => 'Trace Cash',   'col' => 'trace_cash', 'decimals' => 2, 'icon' => '../tracearn/assets/cash.webp'],
        ],
    ];

    public static function currencies(string $app): array
    {
        return self::MAP[$app] ?? [];
    }

    /** The currency list the UI renders as tabs, already carrying live balances. */
    public static function snapshot(string $app, int $userId): array
    {
        $defs = self::currencies($app);
        if (!$defs) throw new DomainException('Unknown app.');
        $row = self::userRow($app, $userId);
        $pald = $app === 'paldearn' ? \PaldEarn\LedgerService::balances($userId) : [];
        $out = [];
        foreach ($defs as $key => $def) {
            $balance = $app === 'paldearn' ? $pald[$key] / (10 ** $def['decimals']) : ($def['col'] !== null
                ? (float) ($row[$def['col']] ?? 0)
                : self::sideBalance($app, $userId, $key));
            $out[] = [
                'key'      => $key,
                'label'    => $def['label'],
                'icon'     => $def['icon'],
                'decimals' => $def['decimals'],
                'balance'  => $def['decimals'] ? round($balance, $def['decimals']) : (int) $balance,
            ];
        }
        return $out;
    }

    /**
     * Move one currency. Returns the fresh snapshot so the modal repaints from
     * the database rather than from arithmetic it did locally.
     */
    public static function adjust(string $app, int $userId, string $currency, float $amount, string $reason, ?string $requestId = null): array
    {
        $defs = self::currencies($app);
        if (!isset($defs[$currency])) throw new DomainException('Choose a currency this app uses.');
        if ($userId <= 0) throw new DomainException('Choose a user.');
        $reason = trim($reason);
        if ($reason === '') throw new DomainException('A reason is required — it is written to the ledger.');
        if ($app === 'paldearn') {
            self::db($app);
            // A first admin change after an upload may come before any app request ran the new migrations.
            \PaldEarn\Schema::ensure();
            $decimals = $defs[$currency]['decimals'];
            $scaled = $amount * (10 ** $decimals);
            if (!is_finite($scaled) || abs($amount) > 100000000 || abs($scaled) > 1000000000000 || round($amount, $decimals) !== $amount) {
                throw new DomainException('Enter an amount with at most ' . $decimals . ' decimal places within the supported range.');
            }
            \PaldEarn\AdminBalanceService::adjust($userId, $currency, (int) round($scaled),
                'admin:' . (string) ($_SESSION['admin_id'] ?? $_SESSION['dashboard_user'] ?? $_SESSION['admin_username'] ?? 'admin'), $reason, $requestId);
            return self::snapshot($app, $userId);
        }
        if (abs($amount) < 0.005) throw new DomainException('Enter a non-zero amount.');
        if (abs($amount) > 100000000) throw new DomainException('That amount is out of range.');

        $def = $defs[$currency];
        if (!$def['decimals']) $amount = (float) (int) round($amount);

        // Tracearn has its own audited desk (it writes tr_ledger and the admin
        // log in one call), so the column is never touched from here.
        if ($app === 'tracearn') {
            require_once __DIR__ . '/TracearnAdminService.php';
            TracearnAdminService::adjust(
                $userId,
                $currency === 'points' ? (int) $amount : 0,
                $currency === 'trace_cash' ? (float) $amount : 0.0,
                (string) ($_SESSION['dashboard_user'] ?? $_SESSION['admin_username'] ?? 'admin'),
                $reason,
                $requestId
            );
            return self::snapshot($app, $userId);
        }

        // Learnify points already have an audited helper; use it rather than
        // writing the column behind its back.
        if ($app === 'learnify' && $currency === 'points') {
            $r = updateUserPoints($userId, (int) $amount, $reason);
            if (empty($r['success'])) throw new DomainException((string) ($r['message'] ?? 'Balance update failed.'));
            return self::snapshot($app, $userId);
        }

        $db = self::db($app);
        if ($def['col'] === null) {
            self::adjustSide($app, $userId, $currency, (int) $amount);
        } else {
            $table = self::table($app);
            $col = $def['col'];
            // GREATEST keeps a balance from going negative on an over-deduction.
            $db->prepare("UPDATE `{$table}` SET `{$col}` = GREATEST(0, `{$col}` + ?) WHERE id = ?")
               ->execute([$amount, $userId]);
        }
        self::ledger($app, $userId, $currency, $amount, $reason);
        return self::snapshot($app, $userId);
    }

    /* ---------------------------------------------------------------- */

    private static function db(string $app): PDO
    {
        if ($app === 'hearnify') return getHearnifyDB();
        if ($app === 'paldearn') {
            require_once dirname(__DIR__) . '/services/BotManagementService.php';
            return BotManagementService::paldDb();
        }
        if ($app === 'tracearn') {
            require_once __DIR__ . '/TracearnAdminService.php';
            $db = TracearnAdminService::db();
            if (!$db) throw new DomainException('The Tracearn database is not reachable.');
            return $db;
        }
        return getDB();
    }

    private static function table(string $app): string
    {
        return match ($app) {
            'hearnify' => 'hf_users',
            'paldearn' => 'pe_users',
            'tracearn' => 'tr_users',
            default    => 'users',
        };
    }

    private static function userRow(string $app, int $userId): array
    {
        $db = self::db($app);
        $stmt = $db->prepare('SELECT * FROM `' . self::table($app) . '` WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('User not found.');
        return $row;
    }

    /** Balances that live in their own table instead of on the user row. */
    private static function sideBalance(string $app, int $userId, string $currency): float
    {
        if ($app === 'learnify' && $currency === 'tickets') {
            try {
                $db = getDB();
                if (!dashTableExists($db, 'waiz_easy_tickets')) return 0;
                $s = $db->prepare('SELECT balance FROM waiz_easy_tickets WHERE user_id = ?');
                $s->execute([$userId]);
                return (float) $s->fetchColumn();
            } catch (Throwable $e) { return 0; }
        }
        return 0;
    }

    /** One currency's live value, for a ledger row that records the balance after. */
    private static function snapshotValue(string $app, int $userId, string $currency): float
    {
        foreach (self::snapshot($app, $userId) as $row) if ($row['key'] === $currency) return (float) $row['balance'];
        return 0;
    }

    private static function adjustSide(string $app, int $userId, string $currency, int $amount): void
    {
        if ($app === 'learnify' && $currency === 'tickets') {
            $db = getDB();
            $db->exec('CREATE TABLE IF NOT EXISTS waiz_easy_tickets (
                user_id INT(11) NOT NULL PRIMARY KEY,
                balance INT(11) NOT NULL DEFAULT 0,
                active_until DATETIME NULL,
                updated_at DATETIME NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            if ($amount >= 0) {
                $db->prepare('INSERT INTO waiz_easy_tickets (user_id, balance, updated_at) VALUES (?, ?, NOW())
                              ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance), updated_at = NOW()')
                   ->execute([$userId, $amount]);
            } else {
                $db->prepare('UPDATE waiz_easy_tickets SET balance = GREATEST(0, balance + ?), updated_at = NOW() WHERE user_id = ?')
                   ->execute([$amount, $userId]);
            }
        }
    }

    /**
     * Record the change where that app's user can see it. Best-effort by design:
     * the balance move already succeeded, and a missing history table must not
     * roll it back or surface as a failure to the admin.
     */
    private static function ledger(string $app, int $userId, string $currency, float $amount, string $reason): void
    {
        try {
            $db = self::db($app);
            $note = mb_substr('Admin: ' . $reason, 0, 160);
            if ($app === 'learnify') {
                if ($currency === 'waiz_cash' && function_exists('insertWaizCashTransaction')) {
                    insertWaizCashTransaction($db, $userId, $amount, $amount >= 0 ? 'admin_credit' : 'admin_debit', $note);
                } elseif ($currency === 'xp' && dashTableExists($db, 'waiz_xp_history') && $amount > 0) {
                    $db->prepare('INSERT INTO waiz_xp_history (user_id, amount, source, created_at) VALUES (?, ?, ?, NOW())')
                       ->execute([$userId, (int) $amount, $note]);
                }
            } elseif ($app === 'hearnify') {
                // Each Hearnify currency has its own ledger, and every one of
                // them stores an unsigned magnitude with the sign in `direction`.
                $led = ['points' => ['hf_point_ledger', 'points'], 'cash' => ['hf_cash_ledger', 'amount'], 'tickets' => ['hf_ticket_ledger', 'tickets']][$currency] ?? null;
                if ($led && dashTableExists($db, $led[0])) {
                    $after = self::snapshotValue($app, $userId, $currency);
                    $db->prepare("INSERT INTO {$led[0]} (user_id, direction, {$led[1]}, balance_after, event_type, reference_id, created_at)
                                  VALUES (?, ?, ?, ?, 'admin_adjust', ?, NOW())")
                       ->execute([$userId, $amount >= 0 ? 'credit' : 'debit', abs($amount), $after, mb_substr($reason, 0, 80)]);
                }
            }
        } catch (Throwable $e) {
            error_log('Balance ledger (' . $app . '/' . $currency . '): ' . $e->getMessage());
        }
        if (function_exists('logDashboardActivity')) {
            try {
                logDashboardActivity('balance_adjust', $app, $userId,
                    self::MAP[$app][$currency]['label'] . ' ' . ($amount >= 0 ? '+' : '') . $amount . ' — ' . $reason);
            } catch (Throwable $e) {}
        }
    }
}

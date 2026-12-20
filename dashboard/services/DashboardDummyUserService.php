<?php
declare(strict_types=1);

require_once __DIR__ . '/BotManagementService.php';
require_once dirname(__DIR__,2).'/shared/managed-ranking-autobot.php';

/**
 * Operator-created accounts that behave like real players but belong to nobody.
 *
 * WHY THESE EXIST
 * ---------------
 * A brand-new app looks abandoned: an empty live-withdrawals ticker and an empty
 * leaderboard tell a first visitor that nothing here pays. These accounts let the
 * operator seed that surface with activity they control, in any of the four apps.
 *
 * WHAT THEY ARE NOT
 * -----------------
 * They are NOT a way to fake a payout that never happened to a real person, and
 * they are NOT hidden admin accounts. A dummy has:
 *   - no Telegram identity, so nothing can ever sign in as one;
 *   - an unusable password (random bytes, hashed, never shown or stored plainly);
 *   - is_admin = 0 and the ordinary player role, so it can never reach an
 *     administrative surface even if something later tried to authenticate it.
 *
 * THE FLAG IS PRIVATE
 * -------------------
 * `is_dummy` exists so the DASHBOARD can tell these apart. It must never appear
 * in a payload sent to an app, which is why nothing here returns it to a player
 * surface and why the column is added rather than encoded into the username. The
 * apps keep treating these rows as ordinary accounts — that is the entire point.
 *
 * IDENTITY
 * --------
 * Telegram ids are positive integers. Every dummy is given a NEGATIVE synthetic
 * id, so a dummy can never collide with a real account, and a real Telegram login
 * can never land on one. Hearnify and PaldEarn require that column to be NOT NULL
 * and UNIQUE, which is why a synthetic value is used rather than NULL.
 */
final class DashboardDummyUserService
{
    /** app => [pdo factory, table, id column, name column, points column] */
    private const APPS = [
        'learnify' => ['table' => 'users',    'tg' => 'telegram_id', 'name' => 'username',  'points' => 'points'],
        'hearnify' => ['table' => 'hf_users', 'tg' => 'telegram_id', 'name' => 'username',  'points' => 'points_balance'],
        'paldearn' => ['table' => 'pe_users', 'tg' => 'tg_id',       'name' => 'username',  'points' => 'points'],
        'tracearn' => ['table' => 'tr_users', 'tg' => 'telegram_id', 'name' => 'username',  'points' => 'points'],
    ];

    /** Synthetic Telegram ids start here and count DOWN, so they stay negative. */
    private const SYNTHETIC_TG_BASE = -900000000;

    public static function apps(): array { return array_keys(self::APPS); }

    /* ===================================================================== */
    /*  CONNECTIONS + SCHEMA                                                  */
    /* ===================================================================== */

    public static function db(string $app): PDO
    {
        return match ($app) {
            'learnify' => getDB(),
            'hearnify' => self::hearnifyDb(),
            'paldearn' => BotManagementService::paldDb(),
            'tracearn' => self::tracearnDb(),
            default    => throw new DomainException('Unknown app.'),
        };
    }

    private static function hearnifyDb(): PDO
    {
        if (!function_exists('hfHasDatabase') || !hfHasDatabase()) throw new DomainException('The Hearnify database is not reachable.');
        return getHearnifyDB();
    }

    private static function tracearnDb(): PDO
    {
        require_once __DIR__ . '/TracearnAdminService.php';
        if (!TracearnAdminService::available()) throw new DomainException('The Tracearn database is not reachable.');
        return \Tracearn\DB::connection();
    }

    /**
     * Add the private flag. Additive and idempotent, and never run inside a
     * caller's transaction — DDL commits implicitly in MySQL and would settle a
     * half-finished payout.
     */
    public static function ensureSchema(string $app): void
    {
        $meta = self::APPS[$app] ?? null;
        if (!$meta) throw new DomainException('Unknown app.');
        $db = self::db($app);
        if ($db->inTransaction()) return;
        if (!self::hasFlag($db, $meta['table'])) {
            $db->exec("ALTER TABLE `{$meta['table']}` ADD COLUMN is_dummy TINYINT(1) NOT NULL DEFAULT 0");
        }
    }

    private static function hasFlag(PDO $db, string $table): bool
    {
        try {
            $s = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS
                                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $s->execute([$table, 'is_dummy']);
            return (bool) $s->fetchColumn();
        } catch (Throwable $e) { return false; }
    }

    /* ===================================================================== */
    /*  CREATE                                                                */
    /* ===================================================================== */

    /**
     * Create one account that reads as a real player in that app's directory.
     *
     * @param array $input username, points, avatar (a relative path already
     *                     uploaded), country
     */
    /**
     * 2026-10-21: managed accounts exist only for local demos. On the live site they would add players who
     * belong to nobody, and every ranking, feed and total now leaves them out anyway.
     */
    private static function assertLocalDemo(): void
    {
        require_once dirname(__DIR__, 2) . '/shared/local-demo.php';
        if (!waizLocalDemoRequest()) {
            throw new DomainException('Managed accounts can only be created on the local demo computer. Rankings, live feeds and totals show real players only.');
        }
    }

    public static function create(string $app, array $input): array
    {
        // Removed 2026-10-23 (operator): no account that belongs to nobody is ever created again, and the existing
        // ones were cleaned out with their records (shared/managed-cleanup.php).
        throw new DomainException('Managed accounts were removed — the apps hold real players only.');
        if (function_exists('isMainAdmin') && !isMainAdmin()) {
            throw new DomainException('Only an admin can create these accounts.');
        }
        self::assertLocalDemo();
        $meta = self::APPS[$app] ?? null;
        if (!$meta) throw new DomainException('Unknown app.');
        self::ensureSchema($app);
        $db = self::db($app);

        $name = trim((string) ($input['username'] ?? ''));
        if ($name === '' || mb_strlen($name) < 3 || mb_strlen($name) > 40) {
            throw new DomainException('Use a display name between 3 and 40 characters.');
        }
        if (!preg_match('/^[\p{L}\p{N}_. -]+$/u', $name)) {
            throw new DomainException('Use letters, numbers, spaces, dots, dashes or underscores.');
        }
        $rawPoints = (string) ($input['points'] ?? '0');
        if (!preg_match('/^(0|[1-9][0-9]*)$/', $rawPoints) || strlen($rawPoints) > 10 || (float) $rawPoints > 1000000000) {
            throw new DomainException('Starting points must be a whole number from 0 to 1,000,000,000.');
        }
        $points = (int) $rawPoints;
        $avatar  = trim((string) ($input['avatar'] ?? ''));
        $country = strtoupper(trim((string) ($input['country'] ?? 'PH')));
        if (!preg_match('/^[A-Z]{2}$/', $country)) throw new DomainException('Enter a two-letter country code.');

        $exists = $db->prepare("SELECT COUNT(*) FROM `{$meta['table']}` WHERE `{$meta['name']}` = ?");
        $exists->execute([$name]);
        if ((int) $exists->fetchColumn() > 0) throw new DomainException('That name is already taken in this app.');

        $tg = self::nextSyntheticTelegramId($db, $meta['table'], $meta['tg']);

        $db->beginTransaction();
        try {
            $id = match ($app) {
                'learnify' => self::createLearnify($db, $name, $points, $avatar, $country, $tg),
                'hearnify' => self::createHearnify($db, $name, $points, $avatar, $country, $tg),
                'paldearn' => self::createPaldearn($db, $name, $points, $avatar, $country, $tg),
                'tracearn' => self::createTracearn($db, $name, $points, $avatar, $country, $tg),
            };
            self::recordOpeningPoints($db, $app, $id, $points);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        if (function_exists('logDashboardActivity')) {
            try { logDashboardActivity('dummy_user_created', $app, $id, 'Created managed account "' . $name . '".'); } catch (Throwable $e) {}
        }
        return ['success' => true, 'id' => $id, 'app' => $app,
                'message' => $name . ' created in ' . ucfirst($app) . '.'];
    }

    /**
     * One below the lowest synthetic id in use. Reading MIN() rather than
     * counting rows means a deleted dummy never hands its id to the next one.
     */
    private static function nextSyntheticTelegramId(PDO $db, string $table, string $column): int
    {
        try {
            $low = $db->query("SELECT MIN(`{$column}`) FROM `{$table}` WHERE `{$column}` < 0")->fetchColumn();
            $low = ($low === null || $low === false) ? self::SYNTHETIC_TG_BASE : (int) $low;
            return min(self::SYNTHETIC_TG_BASE, $low) - 1;
        } catch (Throwable $e) {
            return self::SYNTHETIC_TG_BASE - random_int(1, 100000);
        }
    }

    /** An unusable credential: random, hashed, never returned, never reused. */
    private static function deadPassword(): string
    {
        return password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    }

    /** Starting balances are credits too. Keep the journal and account creation
     * in one transaction, so a failed history write cannot leave an invisible seed. */
    private static function recordOpeningPoints(PDO $db, string $app, int $id, int $points): void
    {
        if ($points <= 0) return;
        if ($app === 'learnify') {
            $db->prepare("INSERT INTO points_history (user_id, source, points, status, created_at)
                VALUES (?, 'Managed account opening', ?, 'success', NOW())")->execute([$id, $points]);
        } elseif ($app === 'hearnify') {
            $db->prepare("INSERT INTO hf_point_ledger
                (user_id, direction, points, balance_after, event_type, reference_id, created_at)
                VALUES (?, 'credit', ?, ?, 'managed_opening', ?, NOW())")
                ->execute([$id, $points, $points, 'managed-opening-' . $id]);
        } elseif ($app === 'paldearn') {
            $db->prepare("INSERT INTO pe_log (user_id, type, points, note, created_at)
                VALUES (?, 'managed_opening', ?, 'Managed account opening', NOW())")->execute([$id, $points]);
        } else {
            $db->prepare("INSERT INTO tr_point_ledger
                (user_id, amount, balance_after, event_type, reference, created_at)
                VALUES (?, ?, ?, 'managed_opening', ?, NOW())")
                ->execute([$id, $points, $points, 'managed-opening-' . $id]);
        }
    }

    private static function createLearnify(PDO $db, string $name, int $points, string $avatar, string $country, int $tg): int
    {
        // user_code is NOT NULL with no default and 8 characters wide.
        $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name) . bin2hex(random_bytes(4)), 0, 8));
        $db->prepare("INSERT INTO users (user_code, username, password, avatar, points, status, dashboard_role, is_admin, geo_country, telegram_id, is_dummy, created_at, last_seen)
                      VALUES (?,?,?,?,?, 'active', 'user', 0, ?, ?, 1, NOW(), NOW())")
           ->execute([$code, $name, self::deadPassword(), $avatar !== '' ? $avatar : 'default', $points, $country, $tg]);
        return (int) $db->lastInsertId();
    }

    private static function createHearnify(PDO $db, string $name, int $points, string $avatar, string $country, int $tg): int
    {
        // first_name is NOT NULL with no default.
        $db->prepare("INSERT INTO hf_users (telegram_id, username, first_name, photo_url, country_code, currency_code, points_balance, status, is_dummy, created_at, last_seen_at)
                      VALUES (?,?,?,?,?,?,?, 'active', 1, NOW(), NOW())")
           ->execute([$tg, $name, $name, $avatar !== '' ? $avatar : null, $country,
                      function_exists('waizCurrencyForCountry') ? waizCurrencyForCountry($country) : 'PHP', $points]);
        return (int) $db->lastInsertId();
    }

    private static function createPaldearn(PDO $db, string $name, int $points, string $avatar, string $country, int $tg): int
    {
        $db->prepare("INSERT INTO pe_users (tg_id, username, avatar, points, total_earned, geo_country, is_dummy, created_at, last_seen)
                      VALUES (?,?,?,?,?,?,1,NOW(),NOW())")
           ->execute([$tg, $name, $avatar !== '' ? $avatar : null, $points, $points, $country]);
        return (int) $db->lastInsertId();
    }

    private static function createTracearn(PDO $db, string $name, int $points, string $avatar, string $country, int $tg): int
    {
        /* Tracearn names this column `country`, not `country_code` like Hearnify
           — the four apps were built at different times and never agreed. And
           avatar_url is NOT NULL defaulting to '', so it must never take null. */
        $db->prepare("INSERT INTO tr_users (telegram_id, username, avatar_url, points, country, status, is_dummy, created_at)
                      VALUES (?,?,?,?,?, 'active', 1, NOW())")
           ->execute([$tg, $name, $avatar, $points, $country]);
        return (int) $db->lastInsertId();
    }

    /* ===================================================================== */
    /*  LIST + REMOVE                                                          */
    /* ===================================================================== */

    /** The managed accounts in one app, for the dashboard only. */
    public static function listFor(string $app): array
    {
        $meta = self::APPS[$app] ?? null;
        if (!$meta) throw new DomainException('Unknown app.');
        try {
            $db = self::db($app);
            if (!self::hasFlag($db, $meta['table'])) return [];
            $picture = match ($app) { 'learnify', 'paldearn' => 'avatar', 'hearnify' => 'photo_url', 'tracearn' => 'avatar_url' };
            $rows = $db->query("SELECT id, `{$meta['name']}` AS username, `{$meta['points']}` AS points, `{$picture}` AS avatar
                                  FROM `{$meta['table']}` WHERE is_dummy = 1 ORDER BY id DESC")
                       ->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$r) { $r['app'] = $app; $r['points'] = (float) $r['points']; }
            return $rows;
        } catch (Throwable $e) {
            error_log('Dummy list (' . $app . '): ' . $e->getMessage());
            return [];
        }
    }

    /* ===================================================================== */
    /*  MANAGER VIEW (2026-09-24)                                             */
    /* ===================================================================== */

    /**
     * The figures on top of the Managed accounts page, per app: how many exist,
     * how many have an Auto Bot climbing a ranking, and what was seeded into the
     * live withdrawals in the last 30 days. Unreachable apps say so instead of
     * reading as zero.
     */
    public static function overview(): array
    {
        $out = [];
        foreach (array_keys(self::APPS) as $app) {
            $row = ['app' => $app, 'available' => false, 'count' => 0, 'archived' => 0, 'autobot' => 0, 'payouts_30d' => 0, 'paid_30d' => 0.0];
            try {
                $db = self::db($app);
                $row['available'] = true;
                $meta = self::APPS[$app];
                if (!self::hasFlag($db, $meta['table'])) { $out[$app] = $row; continue; }
                $row['count'] = (int) $db->query("SELECT COUNT(*) FROM `{$meta['table']}` WHERE is_dummy = 1")->fetchColumn();
                $row['archived'] = (int) $db->query("SELECT COUNT(*) FROM `{$meta['table']}` WHERE is_dummy = 2")->fetchColumn();
                $bot = ['learnify' => 'waiz_user_autobot', 'hearnify' => 'hf_user_autobot'][$app] ?? '';
                if ($bot !== '' && self::tableExists($db, $bot)) {
                    $row['autobot'] = (int) $db->query("SELECT COUNT(*) FROM `{$bot}` b JOIN `{$meta['table']}` u ON u.id = b.user_id WHERE b.active = 1 AND u.is_dummy = 1")->fetchColumn();
                }
                if(in_array($app,['learnify','hearnify'],true)) {
                    $bulk=ManagedRankingAutobot::selectedIds($db,$app);
                    if($bulk) {
                        $ids=implode(',',array_map('intval',$bulk));
                        $manual=$bot!==''&&self::tableExists($db,$bot)?" AND NOT EXISTS(SELECT 1 FROM {$bot} b WHERE b.user_id=u.id AND b.active=1)":'';
                        $row['autobot']+=(int)$db->query("SELECT COUNT(*) FROM {$meta['table']} u WHERE u.is_dummy=1 AND u.status='active' AND u.id IN({$ids}) {$manual}")->fetchColumn();
                    }
                }
                [$ptable, $amount, $ok] = self::payoutSource($app);
                if (self::tableExists($db, $ptable)) {
                    $p = $db->query("SELECT COUNT(*) n, COALESCE(SUM({$amount}),0) s FROM `{$ptable}` r JOIN `{$meta['table']}` u ON u.id = r.user_id
                                      WHERE u.is_dummy >= 1 AND r.status IN ({$ok}) AND r.created_at >= NOW() - INTERVAL 30 DAY")->fetch(PDO::FETCH_ASSOC) ?: [];
                    $row['payouts_30d'] = (int) ($p['n'] ?? 0);
                    $row['paid_30d'] = round((float) ($p['s'] ?? 0), 2);
                }
            } catch (Throwable $e) {
                error_log('Managed overview (' . $app . '): ' . $e->getMessage());
            }
            $out[$app] = $row;
        }
        return $out;
    }

    /** Where each app records a payout, the peso column and the settled statuses. */
    private static function payoutSource(string $app): array
    {
        return match ($app) {
            'learnify' => ['redeem_transactions', 'r.pesos', "'success','completed','approved'"],
            'hearnify' => ['hf_redemptions', 'COALESCE(r.cash_amount,0)', "'approved','paid'"],
            'paldearn' => ['pe_redeem', 'r.pesos', "'success'"],
            'tracearn' => ['tr_redemptions', 'r.net_php', "'paid','approved','success'"],
        };
    }

    /**
     * Every managed account of one app (or all of them) with what the manager
     * shows: picture, balances, Auto Bot, the last seeded payout.
     */
    public static function rows(string $app = 'all', string $q = ''): array
    {
        $apps = $app === 'all' ? array_keys(self::APPS) : [$app];
        $all = [];
        foreach ($apps as $slug) {
            $meta = self::APPS[$slug] ?? null;
            if (!$meta) continue;
            try {
                $db = self::db($slug);
                if (!self::hasFlag($db, $meta['table'])) continue;
                $picture = match ($slug) { 'learnify', 'paldearn' => 'avatar', 'hearnify' => 'photo_url', 'tracearn' => 'avatar_url' };
                $cash = match ($slug) { 'learnify' => 'waiz_cash', 'hearnify' => 'cash_balance', 'tracearn' => 'trace_cash', default => '0' };
                $seen = match ($slug) { 'hearnify' => 'last_seen_at', default => 'last_seen' };
                $sql = "SELECT id, `{$meta['name']}` AS username, `{$meta['points']}` AS points, {$cash} AS cash, `{$picture}` AS avatar,
                               is_dummy, created_at, `{$seen}` AS last_seen
                          FROM `{$meta['table']}` WHERE is_dummy >= 1";
                $args = [];
                if ($q !== '') { $sql .= " AND `{$meta['name']}` LIKE ?"; $args[] = '%' . $q . '%'; }
                $s = $db->prepare($sql . ' ORDER BY is_dummy ASC, id DESC LIMIT 500');
                $s->execute($args);
                $rows = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
                if (!$rows) continue;
                $ids = array_map(static fn(array $r): int => (int) $r['id'], $rows);
                $marks = implode(',', array_fill(0, count($ids), '?'));

                $bots = [];
                $botTable = ['learnify' => 'waiz_user_autobot', 'hearnify' => 'hf_user_autobot'][$slug] ?? '';
                if ($botTable !== '' && self::tableExists($db, $botTable)) {
                    $b = $db->prepare("SELECT user_id FROM `{$botTable}` WHERE active = 1 AND user_id IN ({$marks})");
                    $b->execute($ids);
                    $bots = array_flip(array_map('intval', $b->fetchAll(PDO::FETCH_COLUMN) ?: []));
                }
                $last = [];
                $bulkBots=in_array($slug,['learnify','hearnify'],true)?array_flip(ManagedRankingAutobot::selectedIds($db,$slug)):[];
                $bots += $bulkBots;
                [$ptable, $amount, $ok] = self::payoutSource($slug);
                if (self::tableExists($db, $ptable)) {
                    $p = $db->prepare("SELECT r.user_id, {$amount} AS amount, r.method, r.created_at FROM `{$ptable}` r
                                        JOIN (SELECT user_id, MAX(id) mid FROM `{$ptable}` WHERE user_id IN ({$marks}) AND status IN ({$ok}) GROUP BY user_id) m ON m.mid = r.id");
                    $p->execute($ids);
                    foreach ($p->fetchAll(PDO::FETCH_ASSOC) ?: [] as $x) $last[(int) $x['user_id']] = ['amount' => round((float) $x['amount'], 2), 'method' => (string) $x['method'], 'at' => (string) $x['created_at']];
                }
                foreach ($rows as $r) {
                    $id = (int) $r['id'];
                    $all[] = [
                        'app' => $slug, 'id' => $id, 'username' => (string) $r['username'],
                        'avatar' => self::avatarPath($slug, (string) ($r['avatar'] ?? '')),
                        'points' => (float) $r['points'], 'cash' => (float) $r['cash'],
                        'archived' => (int) $r['is_dummy'] === 2, 'autobot' => isset($bots[$id]),'bulk_autobot'=>isset($bulkBots[$id]),
                        'last_payout' => $last[$id] ?? null, 'created_at' => (string) $r['created_at'],
                    ];
                }
            } catch (Throwable $e) {
                error_log('Managed rows (' . $slug . '): ' . $e->getMessage());
            }
        }
        usort($all, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']) ?: $b['id'] <=> $a['id']);
        return $all;
    }

    private static function avatarPath(string $app, string $avatar): string
    {
        $avatar = trim($avatar);
        if ($avatar === '' || $avatar === 'default') return '';
        if (preg_match('#^(?:https?:)?//#i', $avatar) || str_starts_with($avatar, '/')) return $avatar;
        return '../' . ltrim($avatar, './');
    }

    /**
     * A believable, unused player name for that app. Built from common first
     * names, surnames and the suffixes real Telegram users pick, so a seeded
     * board does not read as "user1, user2, user3".
     */
    public static function suggestName(string $app, array $avoid = []): string
    {
        $meta = self::APPS[$app] ?? null;
        if (!$meta) throw new DomainException('Unknown app.');
        $first = ['juan', 'maria', 'angel', 'mark', 'john', 'kyle', 'princess', 'jhon', 'rica', 'joy', 'carlo', 'bea', 'paolo', 'nicole', 'jerome',
                  'kim', 'aira', 'miguel', 'andrea', 'renz', 'lovely', 'jomar', 'cheska', 'ken', 'ella', 'vince', 'hazel', 'jayson', 'mika', 'aldrin',
                  'trisha', 'rafael', 'shane', 'ivy', 'christian', 'jasmine', 'noel', 'grace', 'arvin', 'claire', 'dan', 'mae', 'rj', 'lea', 'josh'];
        $last = ['delacruz', 'santos', 'reyes', 'garcia', 'mendoza', 'torres', 'ramos', 'flores', 'rivera', 'castro', 'bautista', 'villanueva', 'aquino', 'navarro', 'cruz', 'lim', 'tan', 'gomez'];
        $db = self::db($app);
        $check = $db->prepare("SELECT COUNT(*) FROM `{$meta['table']}` WHERE `{$meta['name']}` = ?");
        for ($i = 0; $i < 40; $i++) {
            $f = $first[random_int(0, count($first) - 1)];
            $l = $last[random_int(0, count($last) - 1)];
            $n = (string) random_int(1, 99);
            $name = match (random_int(0, 6)) {
                0 => $f . '_' . $l,
                1 => $f . $n,
                2 => $f . '.' . substr($l, 0, 2),
                3 => $f . '_' . $n,
                4 => $f . substr($l, 0, 1) . (string) random_int(90, 2009),
                5 => ucfirst($f) . ' ' . ucfirst($l),
                default => $f . $l,
            };
            if (mb_strlen($name) < 3 || in_array($name, $avoid, true)) continue;
            $check->execute([$name]);
            if ((int) $check->fetchColumn() === 0) return $name;
        }
        return 'player' . random_int(10000, 99999);
    }

    /**
     * Create several managed accounts in one go — each through create(), so
     * every guard (admin only, name rules, negative synthetic Telegram id,
     * dead password, never an admin) applies to each one exactly as it does to
     * a single account.
     */
    public static function createBatch(string $app, int $count, int $minPoints, int $maxPoints, string $country): array
    {
        throw new DomainException('Managed accounts were removed — the apps hold real players only.');
        self::assertLocalDemo();
        if (!isset(self::APPS[$app])) throw new DomainException('Unknown app.');
        if ($count < 1 || $count > 25) throw new DomainException('Create between 1 and 25 accounts at a time.');
        if ($minPoints < 0 || $maxPoints < $minPoints || $maxPoints > 1000000000) throw new DomainException('Use a starting range from 0 upwards, with the lowest first.');
        $made = [];
        $errors = [];
        $names = [];
        for ($i = 0; $i < $count; $i++) {
            $name = self::suggestName($app, $names);
            $names[] = $name;
            try {
                $r = self::create($app, ['username' => $name, 'points' => (string) random_int($minPoints, $maxPoints), 'country' => $country]);
                $made[] = ['id' => (int) $r['id'], 'username' => $name];
            } catch (Throwable $e) {
                $errors[] = $name . ': ' . $e->getMessage();
                if (count($errors) >= 3 && !$made) break;   // the same failure three times is not worth repeating
            }
        }
        if (!$made) throw new DomainException('No account was created. ' . ($errors[0] ?? ''));
        return ['success' => true, 'created' => $made, 'errors' => $errors,
                'message' => count($made) . ' managed ' . (count($made) === 1 ? 'account' : 'accounts') . ' created in ' . ucfirst($app) . ($errors ? ' · ' . count($errors) . ' skipped' : '') . '.'];
    }

    private static function tableExists(PDO $db, string $table): bool
    {
        try {
            $s = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
            $s->execute([$table]);
            return (bool) $s->fetchColumn();
        } catch (Throwable $e) { return false; }
    }

    /** Refuses outright on anything that is not a managed account. */
    public static function assertDummy(string $app, int $id): array
    {
        $meta = self::APPS[$app] ?? null;
        if (!$meta) throw new DomainException('Unknown app.');
        $db = self::db($app);
        if (!self::hasFlag($db, $meta['table'])) throw new DomainException('This app has no managed accounts yet.');
        $s = $db->prepare("SELECT id, `{$meta['name']}` AS username, `{$meta['points']}` AS points, is_dummy
                             FROM `{$meta['table']}` WHERE id = ?");
        $s->execute([$id]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Account not found.');
        if ((int) $row['is_dummy'] !== 1) {
            throw new DomainException('That is a real player account. This action only applies to managed accounts.');
        }
        return $row;
    }

    /* ===================================================================== */
    /*  PAYOUT                                                                */
    /* ===================================================================== */

    /**
     * Record a settled payout for a managed account so it appears in that app's
     * live withdrawals ticker.
     *
     * REFUSES on anything that is not a managed account — assertDummy() is the
     * first thing this does. A real player's payout goes through
     * CompanyUserAdminService::approvedWithdrawal(), which debits a real balance
     * and writes a real audit row. This one is seeding a display surface, and
     * keeping the two apart is what stops it ever being used on someone's money.
     *
     * The balance is reduced where there is one to reduce, but a managed account
     * with no balance still records the payout: there is no real money here, and
     * the point of the row is the ticker.
     *
     * @param float $php the payout amount in pesos
     */
    public static function payout(string $app, int $id, float $php, string $method = 'GCash'): array
    {
        // Removed 2026-10-21: this wrote withdrawals that never happened into the live withdrawal feeds.
        throw new DomainException('Seeded withdrawals were removed. Live feeds and totals show real players\' sent withdrawals only.');
        if (function_exists('isMainAdmin') && !isMainAdmin()) throw new DomainException('Only an admin can do this.');
        $row = self::assertDummy($app, $id);
        if (!is_finite($php)) throw new DomainException('Enter a valid amount.');
        $php = round($php, 2);
        if ($php <= 0) throw new DomainException('Enter an amount above zero.');
        if ($php > 1000000) throw new DomainException('That amount is not believable in a live ticker.');
        if (!in_array($method, ['GCash', 'Maya', 'PayPal', 'Bank'], true)) {
            throw new DomainException('Choose a supported withdrawal method.');
        }
        $name = (string) $row['username'];
        $db = self::db($app);

        $db->beginTransaction();
        try {
            $ref = match ($app) {
                'learnify' => self::payoutLearnify($db, $id, $name, $php, $method),
                'hearnify' => self::payoutHearnify($db, $id, $php, $method),
                'paldearn' => self::payoutPaldearn($db, $id, $name, $php, $method),
                'tracearn' => self::payoutTracearn($db, $id, $php, $method),
            };
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        if (function_exists('logDashboardActivity')) {
            try {
                logDashboardActivity('dummy_payout', $app, $id,
                    sprintf('Seeded a %s payout of PHP %s for managed account "%s".', ucfirst($app), number_format($php, 2), $name));
            } catch (Throwable $e) {}
        }
        return ['success' => true, 'reference' => $ref,
                // The cross-app feed on the public website only lists payouts of
                // ₱100 or more; the in-app tickers show this one either way.
                'public_feed' => $php >= 100,
                'message' => sprintf('%s · PHP %s now shows in the live withdrawals.', $name, number_format($php, 2))];
    }

    private static function payoutLearnify(PDO $db, int $id, string $name, float $php, string $method): string
    {
        $points = (int) round($php * 1000);
        $db->prepare('UPDATE users SET points = GREATEST(0, points - ?) WHERE id = ? AND is_dummy = 1')->execute([$points, $id]);
        /* The exact marker get_live_withdrawals() filters on. It is what lets a
           payout under ₱100 appear in the ticker at all — do not reword it.
           acc_number is only VARCHAR(20), so the value is clamped. */
        $db->prepare("INSERT INTO redeem_transactions (user_id, points, pesos, currency, method, status, admin_comment, acc_name, acc_number, created_at, updated_at)
                      VALUES (?,?,?, 'PHP', ?, 'success', 'Dashboard manual approved withdrawal', ?, ?, NOW(), NOW())")
           ->execute([$id, $points, $php, $method, mb_substr($name, 0, 100), mb_substr('Managed · ' . $method, 0, 20)]);
        return 'learnify-' . $db->lastInsertId();
    }

    private static function payoutHearnify(PDO $db, int $id, float $php, string $method): string
    {
        $ref = 'HF-SEED-' . strtoupper(bin2hex(random_bytes(5)));
        $points = (int) round($php * 1500); // 1,500 Hearn Coin = ₱1
        $db->prepare('UPDATE hf_users SET points_balance = GREATEST(0, points_balance - ?) WHERE id = ? AND is_dummy = 1')->execute([$points, $id]);
        // status 'paid' and net_amount set: withdrawFeed() lists approved+paid,
        // and the public feed reads COALESCE(net_amount, cash_amount).
        // fee_amount / net_amount arrive with the 2026-09-06 migration; an older
        // install without them still gets its ticker row (the feed then reads
        // cash_amount).
        $hasNet = (bool) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hf_redemptions' AND COLUMN_NAME = 'net_amount'")->fetchColumn();
        if ($hasNet) {
            $db->prepare("INSERT INTO hf_redemptions (request_uuid, app_key, user_id, points, currency_code, cash_amount, fee_amount, net_amount, method, payout_encrypted, payout_masked, status, admin_note, created_at, updated_at, paid_at)
                          VALUES (?, 'hearnify', ?, ?, 'PHP', ?, 0, ?, ?, '', ?, 'paid', 'Managed account', NOW(), NOW(), NOW())")
               ->execute([$ref, $id, $points, $php, $php, $method, 'Managed · ' . $method]);
        } else {
            $db->prepare("INSERT INTO hf_redemptions (request_uuid, app_key, user_id, points, currency_code, cash_amount, method, payout_encrypted, payout_masked, status, admin_note, created_at, updated_at, paid_at)
                          VALUES (?, 'hearnify', ?, ?, 'PHP', ?, ?, '', ?, 'paid', 'Managed account', NOW(), NOW(), NOW())")
               ->execute([$ref, $id, $points, $php, $method, 'Managed · ' . $method]);
        }
        return $ref;
    }

    private static function payoutPaldearn(PDO $db, int $id, string $name, float $php, string $method): string
    {
        $points = (int) round($php * 1000);
        $db->prepare('UPDATE pe_users SET points = GREATEST(0, points - ?) WHERE id = ? AND is_dummy = 1')->execute([$points, $id]);
        // pePayoutsFeed() reads status='success' exactly.
        $db->prepare("INSERT INTO pe_redeem (user_id, points, pesos, method, acc_name, acc_number, status, created_at, updated_at)
                      VALUES (?,?,?,?,?,?, 'success', NOW(), NOW())")
           ->execute([$id, $points, $php, $method, mb_substr($name, 0, 120), 'Managed · ' . $method]);
        return 'paldearn-' . $db->lastInsertId();
    }

    private static function payoutTracearn(PDO $db, int $id, float $php, string $method): string
    {
        // Tracearn allows one redemption per player per day; reuse the same
        // guard rather than letting a duplicate key surface as a 500.
        $day = date('Y-m-d');
        $dupe = $db->prepare('SELECT id FROM tr_redemptions WHERE user_id = ? AND day = ?');
        $dupe->execute([$id, $day]);
        if ($dupe->fetchColumn()) throw new DomainException('Tracearn already has a withdrawal for this account today.');
        $ref = 'TR-SEED-' . strtoupper(bin2hex(random_bytes(5)));
        $points = (int) round($php * 1000);
        $db->prepare('UPDATE tr_users SET points = GREATEST(0, points - ?) WHERE id = ? AND is_dummy = 1')->execute([$points, $id]);
        $db->prepare("INSERT INTO tr_redemptions (user_id, request_key, day, points, gross_php, fee_php, net_php, method, payout_encrypted, payout_masked, status, created_at)
                      VALUES (?,?,?,?,?,0,?,?,'', ?, 'paid', NOW())")
           ->execute([$id, $ref, $day, $points, $php, $php, $method, 'Managed · ' . $method]);
        return $ref;
    }

    public static function remove(string $app, int $id): array
    {
        if (function_exists('isMainAdmin') && !isMainAdmin()) throw new DomainException('Only an admin can remove these accounts.');
        $meta = self::APPS[$app] ?? null;
        if (!$meta) throw new DomainException('Unknown app.');
        $row = self::assertDummy($app, $id);
        $db  = self::db($app);
        if ($app === 'hearnify') {
            // Hearnify redemption history has a foreign key to hf_users. Keep
            // that history intact while removing the account from this manager.
            $archive=$db->prepare("UPDATE hf_users SET is_dummy = 2, status = 'suspended' WHERE id = ? AND is_dummy = 1");
            $archive->execute([$id]);
            if ($archive->rowCount() !== 1) throw new DomainException('That account was already removed.');
            try { $db->prepare('UPDATE hf_user_autobot SET active=0 WHERE user_id=?')->execute([$id]); } catch (Throwable $e) {}
            if (function_exists('logDashboardActivity')) {
                try { logDashboardActivity('dummy_user_archived', $app, $id, 'Archived managed account "' . $row['username'] . '".'); } catch (Throwable $e) {}
            }
            return ['success' => true, 'message' => $row['username'] . ' archived; payout history retained.'];
        }
        $delete=$db->prepare("DELETE FROM `{$meta['table']}` WHERE id = ? AND is_dummy = 1");
        $delete->execute([$id]);
        if ($delete->rowCount() !== 1) throw new DomainException('That account was already removed.');
        if ($app === 'learnify') {
            try { $db->prepare('DELETE FROM waiz_user_autobot WHERE user_id=?')->execute([$id]); } catch (Throwable $e) {}
        }
        if (function_exists('logDashboardActivity')) {
            try { logDashboardActivity('dummy_user_removed', $app, $id, 'Removed managed account "' . $row['username'] . '".'); } catch (Throwable $e) {}
        }
        return ['success' => true, 'message' => $row['username'] . ' removed.'];
    }
}

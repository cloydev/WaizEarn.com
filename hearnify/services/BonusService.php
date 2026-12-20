<?php
declare(strict_types=1);

/**
 * THE BONUS BOARD — what replaced the Drop wheel.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  WHY THE WHEEL WENT
 * ─────────────────────────────────────────────────────────────────────────────
 * A spin is a slot machine: it costs a ticket, it pays at random, and there is
 * nothing a listener can do to make it go better. Nobody plans around it, so it
 * does not bring anyone back. A card states an objective in plain words, shows
 * real progress toward it, and pays a fixed amount the moment the objective is
 * genuinely met. That is something a person can decide to go and do.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  PROGRESS IS MEASURED, NEVER STORED
 * ─────────────────────────────────────────────────────────────────────────────
 * No card keeps a counter of its own. Progress is read from the ledgers the
 * apps already write, so a card can be added, retired or re-tuned in the
 * dashboard without migrating anybody's progress — and a card can never drift
 * out of step with the thing it claims to be counting.
 *
 * Only the CLAIM is stored (hf_bonus_claims), under a unique key, which is what
 * makes paying twice impossible even if two taps land together.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  CROSS-APP CARDS
 * ─────────────────────────────────────────────────────────────────────────────
 * "Answer 300 questions correctly in Learnify" needs Learnify's database.
 * Telegram ID is the only join key between these apps, and every cross-app read
 * is wrapped so that an unreachable sibling database degrades the card to
 * "progress unavailable" instead of breaking the whole board. Hearnify must
 * keep working as a standalone app on its own domain — which is exactly what
 * the operator asked about — so a missing sibling can never be fatal here.
 */
final class BonusService
{
    /* ===================================================================== */
    /*  SIBLING DATABASES                                                     */
    /* ===================================================================== */

    /**
     * A read-only handle to a sibling app's database, or null.
     *
     * Defaults to the same host/credentials as Hearnify with a different schema
     * name, which is how these apps are laid out on the current host. Override
     * per app in protected/hearnify.local.php when they move apart.
     */
    private static function sibling(string $app): ?PDO
    {
        static $cache = [];
        if (array_key_exists($app, $cache)) return $cache[$app];
        $cache[$app] = null;

        // The platform knows where each app actually lives — including that
        // PaldEarn has its own database user, which Hearnify's credentials do
        // not cover. Ask it first; the hand-rolled connection below is only for
        // a host laid out differently from either of ours.
        $shared = dirname(__DIR__, 2) . '/shared/app-dbs.php';
        if (is_file($shared)) {
            require_once $shared;
            $viaPlatform = null;
            try {
                if ($app === 'paldearn' && function_exists('waizPaldearnPdo')) $viaPlatform = waizPaldearnPdo();
                if ($app === 'learnify' && function_exists('waizMainPdo'))     $viaPlatform = waizMainPdo();
                if ($app === 'tracearn' && function_exists('waizTracearnPdo')) $viaPlatform = waizTracearnPdo();
            } catch (Throwable $e) {
                error_log('Bonus sibling ' . $app . ' (platform): ' . $e->getMessage());
            }
            if ($viaPlatform instanceof PDO) return $cache[$app] = $viaPlatform;
        }

        // Last resort. These are the LOCAL development names — they exist on a
        // developer machine and on no live host — so this only ever succeeds
        // when an operator has named the databases explicitly in
        // protected/hearnify.local.php.
        $names = ['learnify' => 'demo_db', 'paldearn' => 'paldearn_db'];
        $name  = (string) (hfConfig($app . '_db_name') ?: ($names[$app] ?? ''));
        if ($name === '') return null;

        try {
            $dsn = 'mysql:host=' . (string) (hfConfig($app . '_db_host') ?: hfConfig('db_host'))
                 . ';dbname=' . $name . ';charset=utf8mb4';
            $pdo = new PDO(
                $dsn,
                (string) (hfConfig($app . '_db_user') ?: hfConfig('db_user')),
                (string) (hfConfig($app . '_db_pass') ?? hfConfig('db_pass')),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                 PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                 PDO::ATTR_TIMEOUT => 3]
            );
            $cache[$app] = $pdo;
        } catch (Throwable $e) {
            error_log('Bonus sibling ' . $app . ': ' . $e->getMessage());
        }
        return $cache[$app];
    }

    /* ===================================================================== */
    /*  MEASURING PROGRESS                                                    */
    /* ===================================================================== */

    /**
     * How far along is this listener on one metric?
     * Returns null when the number genuinely cannot be read right now — which
     * is different from zero, and is shown differently.
     */
    private static function progress(array $user, string $metric): ?int
    {
        $uid = (int) ($user['id'] ?? 0);
        $tg  = (int) ($user['telegram_id'] ?? 0);

        try {
            switch ($metric) {
                // ---- Hearnify's own ledgers ---------------------------------
                case 'listen_cycles': {
                    $q = getHearnifyDB()->prepare(
                        "SELECT COUNT(*) FROM hf_point_ledger WHERE user_id = ? AND event_type = 'listen_cycle'");
                    $q->execute([$uid]);
                    return (int) $q->fetchColumn();
                }
                case 'qualified_invites': {
                    // Only invites that turned into real listening count. An
                    // invite that never played anything funds nothing.
                    $q = getHearnifyDB()->prepare(
                        'SELECT COUNT(*) FROM hf_referrals WHERE inviter_user_id = ? AND qualified_at IS NOT NULL');
                    $q->execute([$uid]);
                    return (int) $q->fetchColumn();
                }
                case 'login_streak': {
                    $q = getHearnifyDB()->prepare('SELECT login_streak FROM hf_users WHERE id = ?');
                    $q->execute([$uid]);
                    return (int) ($q->fetchColumn() ?: 0);
                }
                case 'ads_watched': {
                    $q = getHearnifyDB()->prepare(
                        "SELECT COUNT(*) FROM hf_ad_events WHERE user_id = ? AND event_type = 'completed' AND verified = 1");
                    $q->execute([$uid]);
                    return (int) $q->fetchColumn();
                }

                // ---- Learnify, joined on Telegram ID ------------------------
                case 'learnify_correct': {
                    if ($tg <= 0) return null;
                    $db = self::sibling('learnify');
                    if (!$db) return null;
                    $q = $db->prepare(
                        'SELECT COALESCE(SUM(s.correct_count), 0)
                           FROM user_quiz_sessions s
                           JOIN users u ON u.id = s.user_id
                          WHERE u.telegram_id = ? OR u.tg_user_id = ?');
                    $q->execute([$tg, $tg]);
                    return (int) $q->fetchColumn();
                }

                // ---- PaldEarn, joined on Telegram ID ------------------------
                case 'paldearn_points': {
                    if ($tg <= 0) return null;
                    $db = self::sibling('paldearn');
                    if (!$db) return null;
                    $q = $db->prepare('SELECT points FROM pe_users WHERE tg_id = ?');
                    $q->execute([$tg]);
                    $row = $q->fetchColumn();
                    return $row === false ? 0 : (int) $row;
                }
            }
        } catch (Throwable $e) {
            error_log('Bonus progress ' . $metric . ': ' . $e->getMessage());
            return null;
        }
        return null;
    }

    /* ===================================================================== */
    /*  THE BOARD                                                             */
    /* ===================================================================== */

    /** The cards an operator has switched on, newest tuning first. */
    private static function cards(): array
    {
        if (!hfHasDatabase()) return [];
        try {
            return getHearnifyDB()
                ->query("SELECT * FROM hf_bonus_cards WHERE is_active = 1 AND app = 'learnify' AND metric = 'learnify_correct' AND (starts_at IS NULL OR starts_at <= NOW()) AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY sort_order, id")
                ->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('Bonus cards: ' . $e->getMessage());
            return [];
        }
    }

    /** Which cards this listener has already been paid for. */
    private static function claimed(int $uid): array
    {
        try {
            $q = getHearnifyDB()->prepare('SELECT card_key, claimed_at FROM hf_bonus_claims WHERE user_id = ?');
            $q->execute([$uid]);
            $out = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string) $r['card_key']] = (string) $r['claimed_at'];
            return $out;
        } catch (Throwable $e) { return []; }
    }

    /**
     * What each counter read when this listener STARTED each card.
     *
     * Without this, someone who already answered 5,000 questions in Learnify
     * opens Hearnify and instantly claims a card meant to take weeks. The card
     * asks for a thousand NEW correct answers, and the snapshot is what makes
     * "new" mean anything.
     */
    private static function baselines(int $uid): array
    {
        try {
            $q = getHearnifyDB()->prepare('SELECT card_key, baseline, started_at FROM hf_bonus_starts WHERE user_id = ?');
            $q->execute([$uid]);
            $out = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[(string) $r['card_key']] = ['baseline' => (int) $r['baseline'], 'at' => (string) $r['started_at']];
            }
            return $out;
        } catch (Throwable $e) { return []; }
    }

    /**
     * Start a card: snapshot the counter now, so everything after this moment
     * counts and everything before it does not.
     *
     * Idempotent — starting twice keeps the FIRST snapshot, or a listener could
     * reset their own progress by tapping start again (and, worse, could rebase
     * to a higher number and lose everything they had built).
     */
    public static function start(array $user, string $cardKey): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');

        $db = getHearnifyDB();
        $q  = $db->prepare('SELECT * FROM hf_bonus_cards WHERE card_key = ? AND is_active = 1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (expires_at IS NULL OR expires_at > NOW())');
        $q->execute([$cardKey]);
        $card = $q->fetch(PDO::FETCH_ASSOC);
        if (!$card || $card['app'] !== 'learnify' || $card['metric'] !== 'learnify_correct') throw new DomainException('REWARD_NOT_FOUND');

        $now = self::progress($user, (string) $card['metric']);
        if ($now === null) throw new DomainException('PROGRESS_UNAVAILABLE');

        $db->prepare('INSERT IGNORE INTO hf_bonus_starts(user_id,card_key,baseline,started_at)
                      VALUES(?,?,?,NOW())')->execute([$uid, $cardKey, $now]);

        return ['started' => true, 'card' => $cardKey, 'board' => self::board($user)];
    }

    public static function board(array $user): array
    {
        $uid   = (int) ($user['id'] ?? 0);
        $cards = self::cards();
        if (!$cards) return ['cards' => [], 'ready' => 0];

        $claimed = self::claimed($uid);
        $starts  = self::baselines($uid);
        $out = [];
        $ready = 0;

        foreach ($cards as $c) {
            $key       = (string) $c['card_key'];
            $threshold = max(1, (int) $c['threshold']);
            $raw       = self::progress($user, (string) $c['metric']);
            $isClaimed = isset($claimed[$key]);
            $fromStart = (int) ($c['from_start'] ?? 1) === 1;
            $started   = $starts[$key] ?? null;
            /*
             * A from_start card counts only what happened after it was
             * started, and shows no progress at all until it is — otherwise
             * the bar would move for work the card never asked for.
             */
            $done = $raw === null ? null
                  : ($fromStart ? ($started ? max(0, $raw - (int) $started['baseline']) : 0) : $raw);
            // null progress means "we could not read it", which must not look
            // like zero progress — the card says so rather than lying.
            $known     = $done !== null;
            $have      = (int) ($done ?? 0);
            // A from_start card cannot be claimed before it is started.
            $canClaim  = $known && !$isClaimed && $have >= $threshold && (!$fromStart || $started);
            if ($canClaim) $ready++;

            $out[] = [
                'key'        => $key,
                'title'      => (string) $c['title'],
                'subtitle'   => (string) $c['subtitle'],
                'app'        => (string) $c['app'],
                'accent'     => (string) $c['accent'],
                'icon'       => (string) $c['icon'],
                'metric'     => (string) $c['metric'],
                'threshold'  => $threshold,
                'progress'   => $have,
                'known'      => $known,
                'percent'    => $known ? (int) min(100, floor($have / $threshold * 100)) : 0,
                // Hearn Cash v2 (owner, 2026-11-20): a cash card pays running minutes, never pesos.
                'reward'     => ((string) $c['reward_type'] === 'cash' && class_exists('HearnRunService') && HearnRunService::on())
                    ? ['type' => 'hc_minutes', 'amount' => HearnRunService::minutesFor('other')]
                    : ['type' => (string) $c['reward_type'], 'amount' => (int) $c['reward_amount']],
                'claimed'    => $isClaimed,
                'claimed_at' => $claimed[$key] ?? null,
                'can_claim'  => $canClaim,
                'description'=> (string) ($c['description'] ?? ''),
                'steps'      => array_values(array_filter(array_map('trim',
                                  explode("\n", (string) ($c['steps_json'] ?? ''))))),
                'cta_label'  => (string) ($c['cta_label'] ?? ''),
                'cta_url'    => (string) ($c['cta_url'] ?? ''),
                'from_start' => $fromStart,
                'started'    => $started !== null,
                'started_at' => $started['at'] ?? null,
            ];
        }
        return ['cards' => $out, 'ready' => $ready];
    }

    /* ===================================================================== */
    /*  CLAIMING                                                              */
    /* ===================================================================== */

    /**
     * Pay a card out.
     *
     * The threshold is re-measured HERE, server-side, under the transaction —
     * the board the client is looking at is a picture of a moment that has
     * already passed. The unique key on (user, card, cycle) is what makes a
     * double tap land once.
     */
    public static function claim(array $user, string $cardKey): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');

        $db = getHearnifyDB();
        $q  = $db->prepare('SELECT * FROM hf_bonus_cards WHERE card_key = ? AND is_active = 1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (expires_at IS NULL OR expires_at > NOW())');
        $q->execute([$cardKey]);
        $card = $q->fetch(PDO::FETCH_ASSOC);
        if (!$card || $card['app'] !== 'learnify' || $card['metric'] !== 'learnify_correct') throw new DomainException('REWARD_NOT_FOUND');

        $threshold = max(1, (int) $card['threshold']);
        $raw       = self::progress($user, (string) $card['metric']);
        if ($raw === null) throw new DomainException('PROGRESS_UNAVAILABLE');

        // Re-measured here, from the stored baseline — the board the client is
        // looking at is a picture of a moment that has already passed.
        if ((int) ($card['from_start'] ?? 1) === 1) {
            $b = self::baselines($uid)[$cardKey] ?? null;
            if (!$b) throw new DomainException('CARD_NOT_STARTED');
            $have = max(0, $raw - (int) $b['baseline']);
        } else {
            $have = $raw;
        }
        if ($have < $threshold) throw new DomainException('REWARD_NOT_READY');

        $type   = (string) $card['reward_type'];
        $amount = max(0, (int) $card['reward_amount']);
        // Hearn Cash v2: a cash card pays running minutes (the claim row keeps the card exactly once either way).
        if ($type === 'cash' && class_exists('HearnRunService') && HearnRunService::on()) { $type = 'hc_minutes'; $amount = HearnRunService::minutesFor('other'); }

        $db->beginTransaction();
        try {
            // Claim first. If this row already exists the unique key throws and
            // nothing is paid — which is the whole point of doing it first.
            $ins = $db->prepare('INSERT INTO hf_bonus_claims(user_id,card_key,cycle,reward_type,amount)
                                 VALUES(?,?,?,?,?)');
            try {
                $ins->execute([$uid, $cardKey, 'once', $type, $amount]);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') throw new DomainException('REWARD_ALREADY_CLAIMED');
                throw $e;
            }

            $balance = 0;
            if ($type === 'tickets') {
                $db->prepare('UPDATE hf_users SET tickets_balance = tickets_balance + ? WHERE id = ?')
                   ->execute([$amount, $uid]);
                $balance = (int) $db->query('SELECT tickets_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
                $db->prepare("INSERT INTO hf_ticket_ledger(user_id,direction,tickets,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'bonus_card',?,NOW())")
                   ->execute([$uid, $amount, $balance, 'bonus-' . $cardKey . '-' . $uid]);
                $_SESSION['hf_user']['tickets'] = $balance;
            } elseif ($type === 'hc_minutes') {
                HearnRunService::rewardMinutes($db, $uid, 'bonus-' . $cardKey . '-' . $uid, $amount);
            } elseif ($type === 'cash') {
                $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')
                   ->execute([$amount, $uid]);
                $balance = (int) $db->query('SELECT cash_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
                $_SESSION['hf_user']['cash_balance'] = $balance;
            } else {
                $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?')
                   ->execute([$amount, $uid]);
                $balance = (int) $db->query('SELECT points_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
                $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'bonus_card',?,NOW())")
                   ->execute([$uid, $amount, $balance, 'bonus-' . $cardKey . '-' . $uid]);
                $_SESSION['hf_user']['points'] = $balance;
            }

            $db->commit();
            return ['claimed' => true, 'card' => $cardKey, 'reward_type' => $type,
                    'points_awarded' => $amount, 'amount' => $amount, 'balance' => $balance,
                    'board' => self::board($user)];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}

<?php
declare(strict_types=1);
// A library: requested directly over HTTP it answers 404 and runs nothing.
if (PHP_SAPI !== 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }
/**
 * Browser earning (2026-12-16): the one engine behind every reward button on learnify., hearnify. and paldearn.waizearn.com.
 *
 * The browser has no rewarded video, task ads or RichAds (those stay in the Telegram Mini Apps, untouched). Every reward
 * here is claimed through a Monetag Direct Link: the button opens the sponsor page (a real link the person taps), the
 * server notes the moment it opened, and "Claim reward" pays once the page has been open for the dashboard's dwell time.
 *
 *   • Exactly once: the claim row (UNIQUE app + ref), the player's credit and the ticket's use commit in ONE transaction of
 *     the app's own database, under the player's row lock. A replay, a second tab or a retry pays nothing more.
 *   • Same economy, 2× rewards (owner 2026-12-17): one claim is one ad. It pays the Telegram app's per-ad reward ×
 *     reward_percent (200 = 2×) and is booked at the app's Watch Value (1,000 ads = the dashboard's ad value) ×
 *     funding_percent (110 = +10 %). The two are separate settings: a bigger reward never books money Monetag did not
 *     pay. A round's or mission's own bonus (browser-only amounts, nothing in the Mini App to double) grows with the
 *     funding instead (+10 %), so every bonus stays paid for by its own claims: at 2× the Learnify and Hearnify
 *     missions would cost more than those claims bring (earn-test, 2026-12-17). Fractions carry to the next claim
 *     (Waiz Cash cents, Hearn Cash units), so nothing is rounded away or invented.
 *   • Same limits: the Manila day of Ad Management (Telegram ads + browser claims share the daily ad limit), the
 *     per-player slowdown, a browser daily limit, a cooldown and a signed-in ad-blocker check.
 *   • Missions: each app's own daily and weekly missions, counted from the claims ledger (nothing a browser can post).
 *     A finished activity round or a completed mission is itself claimed through a sponsor, so each is ad-funded.
 *
 * Monetag Direct Links send no reward postback, so a visit cannot be proven; the dwell time, single-use tickets, caps and
 * the guard are what this can honestly enforce (see the dashboard's Browser Play page).
 */

require_once __DIR__ . '/identity.php';
require_once __DIR__ . '/config.php';

/** Browser-only players of apps whose Telegram column is NOT NULL carry this reserved, never-valid Telegram ID. */
const WAIZ_WEB_TG_BASE = 7000000000000;
const WAIZ_WEB_INTENT_TTL = 7200;       // a ticket stays claimable for two hours
const WAIZ_WEB_GUARD_TTL = 1800;        // an ad-blocker check is good for 30 minutes
const WAIZ_WEB_MISSION_GRACE = 1800;    // a mission finished just before midnight can still be claimed for 30 minutes
const WAIZ_WEB_CYCLE = 1000;            // the funding cycle: 1,000 ads, like the Mini Apps

function waizWebSentinel(int $principalId): int { return -(WAIZ_WEB_TG_BASE + $principalId); }
/** Milliseconds for round timing (tests set $GLOBALS['waiz_web_now_ms']). */
function waizWebNowMs(): int { return isset($GLOBALS['waiz_web_now_ms']) ? (int) $GLOBALS['waiz_web_now_ms'] : (int) floor(microtime(true) * 1000); }
function waizWebIsSentinel(int $tgId): bool { return $tgId <= -WAIZ_WEB_TG_BASE; }

/** An app's own activity (Learnify quiz, Hearnify pulse session, Pald Earn memory round). */
interface WaizWebActivity
{
    public function kind(): string;
    /** Starts a round; returns what the browser may see (never the answers). */
    public function start(WaizWebEarn $e, int $player): array;
    /** One move of a round (an answer, a flip, a tap list); returns its result. */
    public function step(WaizWebEarn $e, int $player, string $run, array $in): array;
    /** The bonus of a finished round, before the browser boost (asset => units). */
    public function reward(int $score, int $perfect, array $override): array;
    /** Highest score one round can reach (mission funding checks). */
    public function maxScore(): int;
}

abstract class WaizWebEarn
{
    private static array $schemaDone = [];

    abstract public function app(): string;
    /** The app's own database: claims are written there, in the same transaction as the credit. */
    abstract public function db(): PDO;
    /** Locks the player's row inside the transaction; throws if the player may not earn. */
    abstract protected function lockPlayer(int $player): void;
    /** Ads the Telegram Mini App counted for this player today (shares the daily ad limit and the slowdown). */
    abstract protected function telegramAdsToday(int $player): int;
    /** One ad's value to the platform in nano-dollars (the app's Watch Value), before the boost. */
    abstract public function adValueNano(): int;
    /** The Telegram app's per-ad reward in the smallest unit of cashAsset(), exact, before the boost ($preview: the expected value). */
    abstract protected function adRewardExact(int $player, int $adsToday, bool $preview = false): float;
    /** The asset one ad pays in, e.g. 'points' (Pald Earn), 'wc' (Learnify, cents) or 'cash' (Hearnify, ₱0.0001). */
    abstract public function cashAsset(): string;
    /** Credits whole units (asset => n) inside the transaction, ledgered under $ref. Returns what was really paid. */
    abstract protected function pay(int $player, array $amounts, string $ref, string $label): array;
    /** Nano-dollars per unit of each asset (0 for XP). */
    abstract public function valuation(): array;
    /** asset => [label, divisor, decimals] for display. */
    abstract public function assets(): array;
    abstract public function activity(): WaizWebActivity;
    /** key => [period day|week, metric, target, reward [asset => n], title, text] */
    abstract public function missionDefaults(): array;
    /** Balances for the header, already in display units. */
    abstract public function balances(int $player): array;

    /** Pald Earn routes each claim's value into its budgets; the other apps keep the value on the claim row. */
    protected function fund(int $player, int $valueNano, string $ref): void {}
    /** After the commit (Learnify's level recompute). */
    protected function afterPay(int $player, array $paid): void {}
    /** The Ad Management daily limit of this app (Telegram ads + browser claims). */
    protected function dayCap(): int
    {
        try {
            require_once dirname(__DIR__) . '/ad-management.php';
            return function_exists('waizAdUserDayCap') ? waizAdUserDayCap($this->app()) : 120;
        } catch (Throwable $e) { return 120; }
    }

    public function settings(): array { return waizWebSettings($this->app()); }
    public function tx(callable $fn): mixed { return waizWebTx($this->db(), $fn); }
    /** Every browser reward as a % of the Telegram app's (owner 2026-12-17: 200 = 2×). */
    public function rewardPercent(): int { return (int) $this->settings()['reward_percent']; }
    /** What one claim is booked as, as a % of the Watch Value (+10 %); never raised with the rewards. */
    public function fundingPercent(): int { return (int) $this->settings()['funding_percent']; }
    /** The extra over the Telegram app, in % (200 → 100), for the screens. */
    public function boost(): int { return $this->rewardPercent() - 100; }

    public static function manila(int $t): DateTimeImmutable { return (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('Asia/Manila')); }
    public static function dayOf(int $t): string { return self::manila($t)->format('Y-m-d'); }
    public static function weekOf(int $t): string { $d = self::manila($t); return $d->modify('-' . ((int) $d->format('N') - 1) . ' days')->format('Y-m-d'); }
    /** Unix time at which a Manila day or week (given by its first day) ends. */
    public static function periodEnd(string $period, string $start): int
    {
        $d = new DateTimeImmutable($start . ' 00:00:00', new DateTimeZone('Asia/Manila'));
        return $d->modify($period === 'week' ? '+7 days' : '+1 day')->getTimestamp();
    }

    /** Tables in the app's own database (DDL: never inside a transaction). */
    public function schema(): void
    {
        $db = $this->db();
        $k = spl_object_id($db);
        if (isset(self::$schemaDone[$k]) || $db->inTransaction()) return;
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_intents (
            id CHAR(32) NOT NULL PRIMARY KEY, app VARCHAR(16) NOT NULL, player_id BIGINT NOT NULL, slot VARCHAR(80) NOT NULL,
            link_idx SMALLINT NOT NULL DEFAULT 0, created_at INT NOT NULL, opened_at INT NULL, claimed_at INT NULL, claim_id BIGINT NULL, expires_at INT NOT NULL,
            KEY ix_web_intents_slot (app, player_id, slot), KEY ix_web_intents_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_claims (
            id BIGINT AUTO_INCREMENT PRIMARY KEY, app VARCHAR(16) NOT NULL, player_id BIGINT NOT NULL, ref VARCHAR(100) NOT NULL,
            kind VARCHAR(12) NOT NULL, label VARCHAR(80) NOT NULL DEFAULT '', day CHAR(10) NOT NULL, week CHAR(10) NOT NULL,
            score INT NOT NULL DEFAULT 0, perfect TINYINT NOT NULL DEFAULT 0, paid_json VARCHAR(500) NOT NULL DEFAULT '{}',
            value_nano BIGINT NOT NULL DEFAULT 0, created_at INT NOT NULL,
            UNIQUE KEY uq_web_claims_ref (app, ref), KEY ix_web_claims_day (app, player_id, day), KEY ix_web_claims_week (app, player_id, week),
            KEY ix_web_claims_all (app, day)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_state (
            app VARCHAR(16) NOT NULL, player_id BIGINT NOT NULL, carry_json VARCHAR(500) NOT NULL DEFAULT '{}', claims_total BIGINT NOT NULL DEFAULT 0,
            value_total BIGINT NOT NULL DEFAULT 0, guard_ok_at INT NULL, guard_fail_at INT NULL, guard_reason VARCHAR(24) NULL, last_claim_at INT NULL,
            PRIMARY KEY (app, player_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_runs (
            id CHAR(32) NOT NULL PRIMARY KEY, app VARCHAR(16) NOT NULL, player_id BIGINT NOT NULL, kind VARCHAR(12) NOT NULL, day CHAR(10) NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'open', score INT NOT NULL DEFAULT 0, perfect TINYINT NOT NULL DEFAULT 0, secret_json TEXT NOT NULL,
            started_at INT NOT NULL, finished_at INT NULL, KEY ix_web_runs_player (app, player_id, day, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$schemaDone[$k] = true;
    }

    // ------------------------------------------------------------------------------------------------------ dispatch

    /** The earning actions every app shares; null when $action is not one of them. */
    public function dispatch(int $player, string $action, array $in): ?array
    {
        if (!str_starts_with($action, 'earn.') && !str_starts_with($action, 'run.')) return null;
        $this->schema();
        return match ($action) {
            'earn.state' => $this->state($player),
            'earn.opened' => $this->opened($player, (string) ($in['ticket'] ?? '')),
            'earn.claim' => $this->claim($player, (string) ($in['ticket'] ?? '')),
            'earn.guard' => $this->guardReport($player, ($in['ok'] ?? false) === true, (string) ($in['reason'] ?? '')),
            'earn.history' => $this->history($player, (int) ($in['before'] ?? 0)),
            'run.start' => $this->runStart($player),
            'run.step' => $this->activity()->step($this, $player, (string) ($in['run'] ?? ''), is_array($in['data'] ?? null) ? $in['data'] : []),
            default => throw new WaizWebError('NOT_FOUND', 'Unknown action.', 404),
        };
    }

    // --------------------------------------------------------------------------------------------------- the screen

    /** Everything the Earn and Missions screens show, with a ready ticket for each claimable button. */
    public function state(int $player): array
    {
        $this->schema();
        $s = $this->settings();
        $db = $this->db();
        $now = waizWebNow();
        $st = $this->stateRow($player);
        $day = $this->metrics($player, 'day', self::dayOf($now));
        $tg = $this->telegramAdsToday($player);
        $cap = $this->dayCap();
        $left = max(0, $s['daily_claims'] - $day['claims']);
        if ($cap > 0) $left = min($left, max(0, $cap - $tg - $day['claims']));
        $guardOk = !$s['guard_adblock'] || (int) ($st['guard_ok_at'] ?? 0) >= $now - WAIZ_WEB_GUARD_TTL;
        $open = (bool) $s['direct_links'] && $guardOk && $left > 0;
        $runs = [];
        $q = $db->prepare("SELECT id, kind, status, score, perfect, started_at FROM waiz_web_runs WHERE app = ? AND player_id = ? AND status IN ('open', 'done') AND started_at > ? ORDER BY started_at DESC LIMIT 5");
        $q->execute([$this->app(), $player, $now - 86400]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $runs[] = ['id' => $r['id'], 'status' => $r['status'], 'score' => (int) $r['score'], 'perfect' => (int) $r['perfect'],
                       'reward' => $this->boosted($this->activity()->reward((int) $r['score'], (int) $r['perfect'], $s['activity'])),
                       'ticket' => $r['status'] === 'done' && $open ? $this->ticket($player, 'run:' . $r['id']) : null];
        }
        $total = (int) ($st['claims_total'] ?? 0);
        return [
            'available' => (bool) $s['direct_links'], 'guard' => ['ok' => $guardOk, 'adblock' => $s['guard_adblock'], 'brave' => $s['guard_brave']],
            'boost' => $this->boost(), 'reward_pct' => $this->rewardPercent(), 'dwell' => $s['dwell_seconds'],
            'today' => ['claims' => $day['claims'], 'left' => $left, 'limit' => $day['claims'] + $left,
                        'cooldown' => max(0, (int) ($st['last_claim_at'] ?? 0) + $s['cooldown_seconds'] - $now)],
            'per_claim' => [$this->cashAsset() => round($this->adRewardExact($player, $tg + $day['claims'], true) * $this->rewardPercent() / 100, 4)],
            'sponsor' => $open ? $this->ticket($player, 'sponsor') : null,
            'runs' => $runs,
            'activity' => ['kind' => $this->activity()->kind(), 'today' => $this->runsToday($player), 'limit' => $this->runLimit(),
                           'max_reward' => $this->boosted($this->activity()->reward($this->activity()->maxScore(), 1, $s['activity']))],
            'missions' => $this->missionView($player, $open),
            'cycle' => ['size' => WAIZ_WEB_CYCLE, 'number' => intdiv($total, WAIZ_WEB_CYCLE) + 1, 'done' => $total % WAIZ_WEB_CYCLE, 'total' => $total,
                        'funded_usd' => round((int) ($st['value_total'] ?? 0) / 1e9, 6), 'per_ad_usd' => round($this->adValueNano() * $this->fundingPercent() / 100 / 1e9, 8)],
            'balances' => $this->balances($player), 'assets' => $this->assets(),
            'server_time' => $now,
        ];
    }

    /** A round's or mission's bonus before claim, × the funding like the claim pays it (display only; the claim computes the real amount with its carry). */
    protected function boosted(array $reward): array
    {
        $out = [];
        foreach ($reward as $asset => $n) if ($n > 0) $out[$asset] = round($n * $this->fundingPercent() / 100, 2);
        return $out;
    }

    private function stateRow(int $player): array
    {
        $q = $this->db()->prepare('SELECT * FROM waiz_web_state WHERE app = ? AND player_id = ?');
        $q->execute([$this->app(), $player]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function lockState(int $player): array
    {
        $db = $this->db();
        $db->prepare('INSERT IGNORE INTO waiz_web_state (app, player_id) VALUES (?, ?)')->execute([$this->app(), $player]);
        $q = $db->prepare('SELECT * FROM waiz_web_state WHERE app = ? AND player_id = ? FOR UPDATE');
        $q->execute([$this->app(), $player]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    // ------------------------------------------------------------------------------------------------------ tickets

    /** The open ticket of a button (reused until claimed or expired). */
    public function ticket(int $player, string $slot): array
    {
        $links = $this->settings()['direct_links'];
        if (!$links) throw new WaizWebError('NO_SPONSOR', 'Sponsored rewards are not set up yet. Check back soon.', 503);
        $db = $this->db();
        $now = waizWebNow();
        $q = $db->prepare('SELECT id, link_idx, opened_at FROM waiz_web_intents WHERE app = ? AND player_id = ? AND slot = ? AND claimed_at IS NULL AND expires_at > ? ORDER BY created_at DESC LIMIT 1');
        $q->execute([$this->app(), $player, $slot, $now + 120]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            $r = ['id' => bin2hex(random_bytes(16)), 'link_idx' => random_int(0, count($links) - 1), 'opened_at' => null];
            $db->prepare('INSERT INTO waiz_web_intents (id, app, player_id, slot, link_idx, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$r['id'], $this->app(), $player, $slot, $r['link_idx'], $now, $now + WAIZ_WEB_INTENT_TTL]);
            if (random_int(1, 50) === 1) $db->prepare('DELETE FROM waiz_web_intents WHERE expires_at < ?')->execute([$now - 2 * 86400]);
        }
        $dwell = $this->settings()['dwell_seconds'];
        return ['id' => $r['id'], 'url' => $links[(int) $r['link_idx'] % count($links)], 'opened' => $r['opened_at'] !== null,
                'ready_in' => $r['opened_at'] === null ? $dwell : max(0, (int) $r['opened_at'] + $dwell - $now)];
    }

    /** The browser reports that the person tapped the sponsor link: the dwell time starts now (server clock). */
    public function opened(int $player, string $id): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new WaizWebError('TICKET_EXPIRED', 'This reward expired. Refresh and try again.', 409);
        $db = $this->db();
        $now = waizWebNow();
        $db->prepare('UPDATE waiz_web_intents SET opened_at = ? WHERE id = ? AND app = ? AND player_id = ? AND opened_at IS NULL AND claimed_at IS NULL AND expires_at > ?')
           ->execute([$now, $id, $this->app(), $player, $now]);
        $q = $db->prepare('SELECT opened_at, claimed_at, expires_at FROM waiz_web_intents WHERE id = ? AND app = ? AND player_id = ?');
        $q->execute([$id, $this->app(), $player]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['claimed_at'] !== null || (int) $r['expires_at'] <= $now || $r['opened_at'] === null) throw new WaizWebError('TICKET_EXPIRED', 'This reward expired. Refresh and try again.', 409);
        return ['ready_in' => max(0, (int) $r['opened_at'] + $this->settings()['dwell_seconds'] - $now)];
    }

    /** The signed-in browser's ad-blocker check result (a ticket is only handed out after a recent pass). */
    public function guardReport(int $player, bool $ok, string $reason): array
    {
        $now = waizWebNow();
        $reason = preg_match('/^[a-z_]{1,24}$/D', $reason) ? $reason : ($ok ? 'ok' : 'blocked');
        $this->db()->prepare('INSERT INTO waiz_web_state (app, player_id, guard_ok_at, guard_fail_at, guard_reason) VALUES (?, ?, ?, ?, ?)
                              ON DUPLICATE KEY UPDATE guard_ok_at = COALESCE(VALUES(guard_ok_at), guard_ok_at), guard_fail_at = COALESCE(VALUES(guard_fail_at), guard_fail_at), guard_reason = VALUES(guard_reason)')
            ->execute([$this->app(), $player, $ok ? $now : null, $ok ? null : $now, $reason]);
        return ['ok' => $ok];
    }

    // ------------------------------------------------------------------------------------------------------- claims

    /**
     * Pays one opened ticket, once. Everything below runs in one transaction of the app's database under the player's
     * row lock and the browser state row lock: the claim row's UNIQUE ref makes a second payment impossible.
     */
    public function claim(int $player, string $id): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new WaizWebError('TICKET_EXPIRED', 'This reward expired. Refresh and try again.', 409);
        $this->schema();
        // Read BEFORE the transaction: Ad Management creates its settings table on first use, and that DDL would commit
        // the claim's transaction halfway (Learnify shares the connection). Found by the concurrent-claim test.
        $cap = $this->dayCap();
        $this->settings();
        $out = $this->tx(function () use ($player, $id, $cap): array {
            $s = $this->settings();
            $db = $this->db();
            $app = $this->app();
            $now = waizWebNow();
            $this->lockPlayer($player);
            $st = $this->lockState($player);
            $q = $db->prepare('SELECT * FROM waiz_web_intents WHERE id = ? AND app = ? AND player_id = ? FOR UPDATE');
            $q->execute([$id, $app, $player]);
            $it = $q->fetch(PDO::FETCH_ASSOC);
            if (!$it) throw new WaizWebError('TICKET_EXPIRED', 'This reward expired. Refresh and try again.', 409);
            if ($it['claimed_at'] !== null) {
                $p = $db->prepare('SELECT id, kind, paid_json FROM waiz_web_claims WHERE id = ? AND app = ? AND player_id = ?');
                $p->execute([(int) $it['claim_id'], $app, $player]);
                $prev = $p->fetch(PDO::FETCH_ASSOC) ?: [];
                return ['claim_id' => (int) ($prev['id'] ?? 0), 'kind' => (string) ($prev['kind'] ?? ''), 'paid' => json_decode((string) ($prev['paid_json'] ?? '{}'), true) ?: [], 'repeat' => true];
            }
            if ((int) $it['expires_at'] <= $now) throw new WaizWebError('TICKET_EXPIRED', 'This reward expired. Refresh and try again.', 409);
            if ($it['opened_at'] === null) throw new WaizWebError('NOT_OPENED', 'Open the sponsor first, then come back here to claim.', 409);
            $wait = (int) $it['opened_at'] + $s['dwell_seconds'] - $now;
            if ($wait > 0) throw new WaizWebError('TOO_SOON', 'Keep the sponsor page open a little longer (' . $wait . ' s).', 409, ['ready_in' => $wait]);
            if ($s['guard_adblock'] && (int) ($st['guard_ok_at'] ?? 0) < $now - WAIZ_WEB_GUARD_TTL) throw new WaizWebError('GUARD_REQUIRED', 'Checking your connection. Try again in a moment.', 409);
            $cool = (int) ($st['last_claim_at'] ?? 0) + $s['cooldown_seconds'] - $now;
            if ($cool > 0) throw new WaizWebError('COOLDOWN', 'Your next reward opens in ' . $cool . ' s.', 409, ['ready_in' => $cool]);
            $today = $this->metrics($player, 'day', self::dayOf($now))['claims'];
            if ($today >= $s['daily_claims']) throw new WaizWebError('DAILY_LIMIT', 'You have claimed ' . number_format($today) . ' rewards today, the daily limit. New rewards unlock at midnight (Manila time).', 409);
            $tg = $this->telegramAdsToday($player);
            if ($cap > 0 && $tg + $today >= $cap) throw new WaizWebError('DAILY_LIMIT', 'You have reached today\'s limit of ' . number_format($cap) . ' ads and rewards (Telegram and browser together). New rewards unlock at midnight (Manila time).', 409);

            [$kind, $ref, $bonus, $score, $perfect, $label] = $this->resolveSlot($player, (string) $it['slot'], $id, $now);
            $mult = $s['reward_percent'] / 100;         // the per-ad reward: 2× the Telegram app
            $bonusMult = $s['funding_percent'] / 100;   // a round's or mission's bonus grows with the funding, so it stays paid for
            $carry = json_decode((string) ($st['carry_json'] ?? '{}'), true) ?: [];
            $exact = [$this->cashAsset() => $this->adRewardExact($player, $tg + $today) * $mult];
            foreach ($bonus as $asset => $n) $exact[$asset] = ($exact[$asset] ?? 0.0) + max(0, (int) $n) * $bonusMult;
            $amounts = [];
            foreach ($exact as $asset => $x) {
                $t = max(0.0, (float) $x) + max(0.0, (float) ($carry[$asset] ?? 0));
                $n = (int) floor($t + 1e-9);
                $carry[$asset] = round(max(0.0, $t - $n), 6);
                if ($n > 0) $amounts[$asset] = $n;
            }
            $value = intdiv($this->adValueNano() * $s['funding_percent'], 100);
            try {
                $db->prepare('INSERT INTO waiz_web_claims (app, player_id, ref, kind, label, day, week, score, perfect, value_nano, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([$app, $player, $ref, $kind, mb_substr($label, 0, 80), self::dayOf($now), self::weekOf($now), $score, $perfect, $value, $now]);
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) throw new WaizWebError('ALREADY_CLAIMED', 'This reward was already claimed.', 409);
                throw $e;
            }
            $claimId = (int) $db->lastInsertId();
            $this->fund($player, $value, 'web:' . $claimId);
            $paid = $amounts ? $this->pay($player, $amounts, 'web:' . $claimId, $label) : [];
            $db->prepare('UPDATE waiz_web_claims SET paid_json = ? WHERE id = ?')->execute([json_encode((object) $paid), $claimId]);
            $db->prepare('UPDATE waiz_web_intents SET claimed_at = ?, claim_id = ? WHERE id = ?')->execute([$now, $claimId, $id]);
            $db->prepare('UPDATE waiz_web_state SET carry_json = ?, claims_total = claims_total + 1, value_total = value_total + ?, last_claim_at = ? WHERE app = ? AND player_id = ?')
               ->execute([json_encode((object) $carry), $value, $now, $app, $player]);
            if ($kind === 'run') $db->prepare("UPDATE waiz_web_runs SET status = 'claimed' WHERE id = ?")->execute([substr($ref, 4)]);
            return ['claim_id' => $claimId, 'kind' => $kind, 'label' => $label, 'paid' => $paid, 'value_nano' => $value, 'repeat' => false];
        });
        if (empty($out['repeat'])) { try { $this->afterPay($player, $out['paid']); } catch (Throwable $e) { error_log('web afterPay: ' . $e->getMessage()); } }
        return $out;
    }

    /** What a ticket's button pays for: [kind, ref, bonus, score, perfect, label]. */
    private function resolveSlot(int $player, string $slot, string $ticket, int $now): array
    {
        if ($slot === 'sponsor') return ['sponsor', 'sponsor:' . $ticket, [], 0, 0, 'Sponsored reward'];
        if (preg_match('/^run:([a-f0-9]{32})$/D', $slot, $m)) {
            $q = $this->db()->prepare('SELECT * FROM waiz_web_runs WHERE id = ? AND app = ? AND player_id = ? FOR UPDATE');
            $q->execute([$m[1], $this->app(), $player]);
            $r = $q->fetch(PDO::FETCH_ASSOC);
            if (!$r || $r['status'] === 'claimed') throw new WaizWebError('ALREADY_CLAIMED', 'This round was already claimed.', 409);
            if ($r['status'] !== 'done') throw new WaizWebError('NOT_FINISHED', 'Finish the round first.', 409);
            return ['run', 'run:' . $r['id'], $this->activity()->reward((int) $r['score'], (int) $r['perfect'], $this->settings()['activity']),
                    (int) $r['score'], (int) $r['perfect'], 'Round reward'];
        }
        if (preg_match('/^mission:([a-z0-9_]{1,30}):(\d{4}-\d{2}-\d{2})$/D', $slot, $m)) {
            $mission = $this->missions()[$m[1]] ?? null;
            if (!$mission) throw new WaizWebError('NOT_FOUND', 'This mission is no longer available.', 409);
            // The current day or week, or the one that ended less than WAIZ_WEB_MISSION_GRACE ago (finished at 23:59).
            $week = $mission['period'] === 'week';
            $cur = $week ? self::weekOf($now) : self::dayOf($now);
            $prev = $week ? self::weekOf($now - WAIZ_WEB_MISSION_GRACE) : self::dayOf($now - WAIZ_WEB_MISSION_GRACE);
            if ($m[2] !== $cur && $m[2] !== $prev) throw new WaizWebError('MISSION_ENDED', 'This mission ended. A new one is waiting.', 409);
            $have = $this->metrics($player, $mission['period'], $m[2])[$mission['metric']] ?? 0;
            if ($have < $mission['target']) throw new WaizWebError('NOT_FINISHED', 'Finish the mission first.', 409);
            return ['mission', 'mission:' . $m[1] . ':' . $m[2], $mission['reward'], 0, 0, $mission['title']];
        }
        throw new WaizWebError('TICKET_EXPIRED', 'This reward expired. Refresh and try again.', 409);
    }

    // ----------------------------------------------------------------------------------------------------- missions

    /** The live missions: the app's own list with the dashboard's targets, rewards and switches. */
    public function missions(): array
    {
        $over = $this->settings()['missions'];
        $out = [];
        foreach ($this->missionDefaults() as $key => $m) {
            $o = is_array($over[$key] ?? null) ? $over[$key] : [];
            if (array_key_exists('on', $o) && !$o['on']) continue;
            if (is_numeric($o['target'] ?? null)) $m['target'] = max(1, min(100000, (int) $o['target']));
            foreach ($m['reward'] as $asset => $n) if (is_numeric($o['reward'][$asset] ?? null)) $m['reward'][$asset] = max(0, min(10000000, (int) $o['reward'][$asset]));
            $out[$key] = $m + ['key' => $key];
        }
        return $out;
    }

    /** Progress numbers of one Manila day or week, from the claims ledger only. */
    public function metrics(int $player, string $period, string $start): array
    {
        $col = $period === 'week' ? 'week' : 'day';
        $q = $this->db()->prepare("SELECT COUNT(*) claims, COALESCE(SUM(kind = 'sponsor'), 0) sponsor, COALESCE(SUM(kind = 'run'), 0) runs,
                COALESCE(SUM(score), 0) score, COALESCE(SUM(perfect), 0) perfect, COUNT(DISTINCT CASE WHEN kind = 'run' THEN day END) days,
                COALESCE(SUM(kind = 'mission'), 0) missions FROM waiz_web_claims WHERE app = ? AND player_id = ? AND $col = ?");
        $q->execute([$this->app(), $player, $start]);
        return array_map('intval', $q->fetch(PDO::FETCH_ASSOC) ?: ['claims' => 0, 'sponsor' => 0, 'runs' => 0, 'score' => 0, 'perfect' => 0, 'days' => 0, 'missions' => 0]);
    }

    private function missionView(int $player, bool $open): array
    {
        $now = waizWebNow();
        $starts = ['day' => self::dayOf($now), 'week' => self::weekOf($now)];
        $m = ['day' => $this->metrics($player, 'day', $starts['day']), 'week' => $this->metrics($player, 'week', $starts['week'])];
        $q = $this->db()->prepare("SELECT ref FROM waiz_web_claims WHERE app = ? AND player_id = ? AND kind = 'mission' AND (day = ? OR week = ?)");
        $q->execute([$this->app(), $player, $starts['day'], $starts['week']]);
        $claimed = array_flip($q->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $out = ['day' => [], 'week' => [], 'resets' => ['day' => self::periodEnd('day', $starts['day']) - $now, 'week' => self::periodEnd('week', $starts['week']) - $now]];
        foreach ($this->missions() as $key => $x) {
            $start = $starts[$x['period']];
            $have = min($x['target'], $m[$x['period']][$x['metric']] ?? 0);
            $done = $have >= $x['target'];
            $isClaimed = isset($claimed['mission:' . $key . ':' . $start]);
            $out[$x['period']][] = ['key' => $key, 'title' => $x['title'], 'text' => $x['text'], 'metric' => $x['metric'], 'target' => $x['target'], 'progress' => $have,
                'done' => $done, 'claimed' => $isClaimed, 'reward' => $this->boosted($x['reward']),
                'ticket' => $done && !$isClaimed && $open ? $this->ticket($player, 'mission:' . $key . ':' . $start) : null];
        }
        return $out;
    }

    // ------------------------------------------------------------------------------------------------------- rounds

    public function runLimit(): int { return max(1, min(500, (int) ($this->settings()['activity']['daily_runs'] ?? 40))); }

    public function runsToday(int $player): int
    {
        $q = $this->db()->prepare("SELECT COUNT(*) FROM waiz_web_runs WHERE app = ? AND player_id = ? AND day = ? AND status <> 'expired'");
        $q->execute([$this->app(), $player, self::dayOf(waizWebNow())]);
        return (int) $q->fetchColumn();
    }

    /** Starts a round (one open round at a time; an unfinished one is closed without a reward). */
    public function runStart(int $player): array
    {
        $this->schema();
        if ($this->runsToday($player) >= $this->runLimit()) throw new WaizWebError('DAILY_LIMIT', 'You have played every round for today. New rounds unlock at midnight (Manila time).', 409);
        $this->db()->prepare("UPDATE waiz_web_runs SET status = 'expired' WHERE app = ? AND player_id = ? AND status = 'open'")->execute([$this->app(), $player]);
        return $this->activity()->start($this, $player);
    }

    /** Creates a round row; $secret never leaves the server. Returns its ID. */
    public function runCreate(int $player, array $secret): string
    {
        $id = bin2hex(random_bytes(16));
        $now = waizWebNow();
        $this->db()->prepare('INSERT INTO waiz_web_runs (id, app, player_id, kind, day, secret_json, started_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $this->app(), $player, $this->activity()->kind(), self::dayOf($now), json_encode($secret, JSON_UNESCAPED_UNICODE), $now]);
        return $id;
    }

    /** The player's OPEN round, locked (call inside tx()). */
    public function runLoad(int $player, string $id): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new WaizWebError('ROUND_ENDED', 'This round has ended. Start a new one.', 409);
        $q = $this->db()->prepare('SELECT * FROM waiz_web_runs WHERE id = ? AND app = ? AND player_id = ? FOR UPDATE');
        $q->execute([$id, $this->app(), $player]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['status'] !== 'open' || (int) $r['started_at'] < waizWebNow() - 1800) throw new WaizWebError('ROUND_ENDED', 'This round has ended. Start a new one.', 409);
        $r['secret'] = json_decode((string) $r['secret_json'], true) ?: [];
        return $r;
    }

    public function runSave(string $id, array $secret, bool $finished = false, int $score = 0, int $perfect = 0): void
    {
        if ($finished) {
            $this->db()->prepare("UPDATE waiz_web_runs SET secret_json = ?, status = 'done', score = ?, perfect = ?, finished_at = ? WHERE id = ?")
                ->execute([json_encode($secret, JSON_UNESCAPED_UNICODE), $score, $perfect, waizWebNow(), $id]);
        } else {
            $this->db()->prepare('UPDATE waiz_web_runs SET secret_json = ? WHERE id = ?')->execute([json_encode($secret, JSON_UNESCAPED_UNICODE), $id]);
        }
    }

    /** The finished round's claim button, for the result screen. */
    public function runResult(int $player, string $id, int $score, int $perfect): array
    {
        $st = $this->state($player);
        $run = null;
        foreach ($st['runs'] as $r) if ($r['id'] === $id) $run = $r;
        return ['finished' => true, 'score' => $score, 'perfect' => $perfect, 'reward' => $this->boosted($this->activity()->reward($score, $perfect, $this->settings()['activity'])),
                'ticket' => $run['ticket'] ?? null, 'state' => $st];
    }

    // ------------------------------------------------------------------------------------------------------ history

    public function history(int $player, int $before): array
    {
        $q = $this->db()->prepare('SELECT id, kind, label, paid_json, created_at FROM waiz_web_claims WHERE app = ? AND player_id = ? AND id < ? ORDER BY id DESC LIMIT 30');
        $q->execute([$this->app(), $player, $before > 0 ? $before : PHP_INT_MAX]);
        $rows = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = ['id' => (int) $r['id'], 'kind' => $r['kind'], 'label' => $r['label'], 'paid' => json_decode((string) $r['paid_json'], true) ?: [], 'at' => (int) $r['created_at']];
        }
        return ['rows' => $rows, 'assets' => $this->assets(), 'more' => count($rows) === 30];
    }

    // ---------------------------------------------------------------------------------------------- dashboard views

    /** Is each mission paid for by the ads its own claims bring? (its value ≤ the mission share of those ads) */
    public function fundingCheck(): array
    {
        $mult = $this->fundingPercent() / 100;                         // what the mission's bonus pays (+10 %, as claim())
        $ad = $this->adValueNano() * $this->fundingPercent() / 100;    // what each claim brings (+10 %)
        $val = $this->valuation();
        $max = max(1, $this->activity()->maxScore());
        $out = [];
        foreach ($this->missions() as $key => $m) {
            $t = $m['target'];
            $need = ($m['metric'] === 'score' ? (int) ceil($t / $max) : $t) + 1;   // + the mission's own claim
            $cost = 0.0;
            foreach ($m['reward'] as $asset => $n) $cost += $n * $mult * ($val[$asset] ?? 0);
            $share = $m['period'] === 'week' ? 0.10 : 0.15;
            $budget = $need * $ad * $share;
            $out[$key] = ['period' => $m['period'], 'claims_needed' => $need, 'cost_usd' => round($cost / 1e9, 6), 'funded_usd' => round($budget / 1e9, 6), 'funded' => $cost <= $budget + 1];
        }
        return $out;
    }
}

/** Browser funding and claims of one app, for the dashboard (counts from the claims ledger of the app's database). */
function waizWebFundingReport(WaizWebEarn $e, int $days = 14): array
{
    $e->schema();
    $db = $e->db();
    $now = waizWebNow();
    $today = WaizWebEarn::dayOf($now);
    $from = WaizWebEarn::dayOf($now - ($days - 1) * 86400);
    $q = $db->prepare("SELECT day, COUNT(*) claims, COUNT(DISTINCT player_id) players, COALESCE(SUM(value_nano), 0) value, COALESCE(SUM(kind = 'sponsor'), 0) sponsor,
                              COALESCE(SUM(kind = 'run'), 0) runs, COALESCE(SUM(kind = 'mission'), 0) missions FROM waiz_web_claims WHERE app = ? AND day >= ? GROUP BY day ORDER BY day");
    $q->execute([$e->app(), $from]);
    $series = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $series[$r['day']] = array_map(static fn($v) => is_numeric($v) ? (int) $v : $v, $r);
    $t = $db->prepare('SELECT COUNT(*) claims, COUNT(DISTINCT player_id) players, COALESCE(SUM(value_nano), 0) value FROM waiz_web_claims WHERE app = ?');
    $t->execute([$e->app()]);
    $all = array_map('intval', $t->fetch(PDO::FETCH_ASSOC) ?: []);
    $paid = [];
    $p = $db->prepare('SELECT paid_json FROM waiz_web_claims WHERE app = ? AND day = ?');
    $p->execute([$e->app(), $today]);
    foreach ($p->fetchAll(PDO::FETCH_COLUMN) as $j) foreach ((json_decode((string) $j, true) ?: []) as $asset => $n) $paid[$asset] = ($paid[$asset] ?? 0) + (int) $n;
    return ['app' => $e->app(), 'today' => $series[$today] ?? ['claims' => 0, 'players' => 0, 'value' => 0], 'series' => array_values($series), 'all' => $all,
            'cycle' => ['size' => WAIZ_WEB_CYCLE, 'number' => intdiv($all['claims'] ?? 0, WAIZ_WEB_CYCLE) + 1, 'done' => ($all['claims'] ?? 0) % WAIZ_WEB_CYCLE],
            'paid_today' => $paid, 'assets' => $e->assets(), 'per_ad_usd' => round($e->adValueNano() * $e->fundingPercent() / 100 / 1e9, 8),
            'reward_pct' => $e->rewardPercent(), 'funding_pct' => $e->fundingPercent(), 'missions' => $e->fundingCheck()];
}

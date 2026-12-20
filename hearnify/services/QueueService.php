<?php
declare(strict_types=1);

require_once __DIR__ . '/PayoutTaskService.php';

/**
 * Every Hearn Cash request is a row here. Since 2026-10-24 a NEW request is
 * released by one of two rules, chosen in the dashboard and kept by the request
 * for its whole life (hf_cash_queue.model):
 *
 *   'tasks' (default) — four stages of Hearnify activity (PayoutTaskService);
 *                        when the fourth is done the request goes to review.
 *   'fund'            — the payout line below.
 *
 * HEARN CASH PAYOUT LINE (2026-10-23, operator)
 *
 * The problem this solves, in the operator's words: many listeners ask for
 * ₱600 at once, but the ads everyone watched only fund one ₱600 at a time. The
 * answer is NOT a draw and NOT a hidden gate — it is a public line:
 *
 *   - Every request joins ONE line, in the order it was made (first come, first
 *     served). Its position, the money ahead of it and the fund are real
 *     numbers, read from the table — nothing is scripted or seeded.
 *   - A PAYOUT FUND grows with every confirmed rewarded ad watched in Hearnify
 *     (by anyone): queue_fund_ads_per_php ads add ₱1 (the operator's figure:
 *     20,000 ads fund ₱600), plus any top-up the operator adds and records in
 *     the dashboard.
 *   - When the fund covers the request at the FRONT of the line, that request
 *     moves to manual payout review (its Hearn Cash is debited then), and the
 *     next one becomes the front. The fund never pays more than it holds, so the
 *     app cannot promise money it does not have.
 *   - Waiting costs nothing: the balance is not touched until review, and a
 *     waiting request can be cancelled at any time.
 *
 * Every rule here is the one the app shows before a request is made
 * (HearnCashService::rules / state['fund']).
 */
final class QueueService
{
    private static function ddl(PDO $db, string $sql): void { try { $db->exec($sql); } catch (Throwable $e) {} }

    /** The fund's settings: ads per ₱1, when it started, and the operator's recorded top-ups (₱). */
    public static function fundSettings(): array
    {
        $s = hfSettings();
        $ads = is_numeric($s['queue_fund_ads_per_php'] ?? null) ? (float) $s['queue_fund_ads_per_php'] : 20000 / 600;
        return [
            'ads_per_php' => max(0.01, min(100000.0, $ads)),
            'start'       => (string) ($s['queue_fund_start'] ?? ''),
            'topup_php'   => max(0.0, round((float) ($s['queue_fund_topup_php'] ?? 0), 2)),
        ];
    }

    /** DDL is never run inside a transaction — MySQL commits one implicitly. */
    public static function ensureSchema(): void
    {
        static $done = false;
        if ($done || !hfHasDatabase()) return;
        $db = getHearnifyDB();
        if ($db->inTransaction()) return;
        $done = true;
        self::ddl($db, "CREATE TABLE IF NOT EXISTS hf_cash_queue (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_uuid CHAR(32) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            tier_php DECIMAL(12,2) NOT NULL DEFAULT 0,
            currency_code VARCHAR(8) NOT NULL DEFAULT 'PHP',
            cash_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
            method VARCHAR(40) NOT NULL DEFAULT '',
            payout_encrypted TEXT NULL,
            payout_masked VARCHAR(64) NOT NULL DEFAULT '',
            seed INT UNSIGNED NOT NULL DEFAULT 0,
            jumps INT UNSIGNED NOT NULL DEFAULT 0,
            bonus_php DECIMAL(12,2) NOT NULL DEFAULT 0,
            status ENUM('queued','released','cancelled') NOT NULL DEFAULT 'queued',
            redemption_uuid CHAR(32) NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            released_at DATETIME NULL DEFAULT NULL,
            UNIQUE KEY uq_hfcq_uuid (request_uuid),
            KEY idx_hfcq_user (user_id, status)) ENGINE=InnoDB");
        // release_source: which money released a request — 'fund' (the line), 'tasks' (its four stages) or
        // 'operator' (paid outside the fund from the dashboard). model / plan_json / stage…: a task request's
        // rule, its stages as copied when it was made, the stage it is on and how each finished (2026-10-24).
        try {
            $have = array_flip($db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                            AND TABLE_NAME = 'hf_cash_queue'")->fetchAll(PDO::FETCH_COLUMN) ?: []);
            foreach ([
                'release_source'   => "ADD COLUMN release_source VARCHAR(12) NULL DEFAULT NULL AFTER released_at",
                'model'            => "ADD COLUMN model VARCHAR(10) NOT NULL DEFAULT 'fund' AFTER status",
                'plan_json'        => "ADD COLUMN plan_json TEXT NULL AFTER model",
                'stage'            => "ADD COLUMN stage TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER plan_json",
                'stage_started_at' => "ADD COLUMN stage_started_at DATETIME NULL AFTER stage",
                'stages_json'      => "ADD COLUMN stages_json TEXT NULL AFTER stage_started_at",
                'checked_at'       => "ADD COLUMN checked_at DATETIME NULL AFTER stages_json",
                // 2026-11-12: Withdraw now — its pending quote (accepted only after the countdown) and what it paid.
                'now_quote'        => "ADD COLUMN now_quote VARCHAR(400) NULL AFTER checked_at",
                'now_quoted_at'    => "ADD COLUMN now_quoted_at DATETIME NULL AFTER now_quote",
                'released_php'     => "ADD COLUMN released_php DECIMAL(12,2) NULL AFTER now_quoted_at",
                // The funding record of a released request: ads counted since funding began, their value, the payout's
                // value and the system & charity contribution (funded − payout; negative = the platform covered it).
                'funded_videos'    => "ADD COLUMN funded_videos INT NULL AFTER released_php",
                'funded_usd'       => "ADD COLUMN funded_usd DECIMAL(12,4) NULL AFTER funded_videos",
                'payout_usd'       => "ADD COLUMN payout_usd DECIMAL(12,4) NULL AFTER funded_usd",
                'contribution_usd' => "ADD COLUMN contribution_usd DECIMAL(12,4) NULL AFTER payout_usd",
                // Withdraw now in ₱20 steps (owner, 2026-11-14): what the request has already paid out early, and when its
                // funding meter last started again from zero. The request keeps going for the rest.
                'now_paid_php'     => "ADD COLUMN now_paid_php DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER contribution_usd",
                'funding_reset_at' => "ADD COLUMN funding_reset_at DATETIME NULL AFTER now_paid_php",
            ] as $col => $ddl) if (!isset($have[$col])) self::ddl($db, "ALTER TABLE hf_cash_queue {$ddl}");
        } catch (Throwable $e) {}
        self::ddl($db, "CREATE INDEX idx_hfcq_line ON hf_cash_queue (status, id)");
        // The fund starts counting ads the first time this runs (the deploy) — earlier ads already paid what they paid.
        self::ddl($db, "INSERT IGNORE INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at)
                         VALUES ('queue_fund_start', DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s'), 'string', NOW())");
    }

    /* ===================================================================== */
    /*  THE FUND                                                              */
    /* ===================================================================== */

    /**
     * What the fund holds right now: confirmed ads since it started × ₱ per ad, plus top-ups, minus what the
     * line has already released. All on the database clock.
     */
    public static function fund(PDO $db): array
    {
        self::ensureSchema();
        $cfg = self::fundSettings();
        $start = $cfg['start'];
        if ($start === '') {
            try { $start = (string) $db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'queue_fund_start'")->fetchColumn(); }
            catch (Throwable $e) { $start = ''; }
        }
        if ($start === '') $start = date('Y-m-d H:i:s');
        $ads = 0;
        try {
            $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE status = 'consumed' AND consumed_at >= ? AND created_at >= ? - INTERVAL 1 DAY");
            $q->execute([$start, $start]);
            $ads = (int) $q->fetchColumn();
        } catch (Throwable $e) {}
        $spent = 0.0;
        try {
            $q = $db->prepare("SELECT COALESCE(SUM(tier_php), 0) FROM hf_cash_queue WHERE status = 'released' AND release_source = 'fund'");
            $q->execute();
            $spent = (float) $q->fetchColumn();
        } catch (Throwable $e) {}
        $earned = round($ads / $cfg['ads_per_php'], 2);
        return [
            'start'         => $start,
            'ads'           => $ads,
            'ads_per_php'   => $cfg['ads_per_php'],
            'earned_php'    => $earned,
            'topup_php'     => $cfg['topup_php'],
            'spent_php'     => round($spent, 2),
            'available_php' => max(0.0, round($earned + $cfg['topup_php'] - $spent, 2)),
        ];
    }

    /** The waiting line, front first: [id, user_id, tier_php]. Task requests are not in it — their stages release them. */
    public static function line(PDO $db): array
    {
        self::ensureSchema();
        try {
            return $db->query("SELECT id, user_id, tier_php FROM hf_cash_queue WHERE status = 'queued' AND model = 'fund' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { return []; }
    }

    /**
     * Where one request stands: its real position, the requests and pesos ahead of it, and how much more the
     * fund needs (in pesos and in ads) before it reaches review.
     */
    public static function standing(PDO $db, array $row, ?array $fund = null, ?array $line = null): array
    {
        $fund = $fund ?? self::fund($db);
        $line = $line ?? self::line($db);
        $ahead = 0; $aheadPhp = 0.0; $position = 0;
        foreach ($line as $i => $r) {
            if ((int) $r['id'] === (int) $row['id']) { $position = $i + 1; break; }
            $ahead++; $aheadPhp += (float) $r['tier_php'];
        }
        $own = (float) $row['tier_php'];
        $needed = max(0.0, round($aheadPhp + $own - $fund['available_php'], 2));
        $target = $aheadPhp + $own;
        return [
            'position'      => $position,
            'ahead'         => $ahead,
            'ahead_php'     => round($aheadPhp, 2),
            'waiting'       => count($line),
            'fund_php'      => $fund['available_php'],
            'needed_php'    => $needed,
            'ads_needed'    => (int) ceil(round($needed * $fund['ads_per_php'], 1)),
            'ads_per_php'   => $fund['ads_per_php'],
            'percent'       => $target > 0 ? round(min(1, $fund['available_php'] / $target) * 100, 1) : 100,
        ];
    }

    /** For the amount picker: what a request of each amount made now would wait for. */
    public static function preview(PDO $db, array $tiersPhp): array
    {
        $fund = self::fund($db);
        $waitingPhp = 0.0;
        foreach (self::line($db) as $r) $waitingPhp += (float) $r['tier_php'];
        $out = [];
        foreach ($tiersPhp as $php) {
            $needed = max(0.0, round($waitingPhp + (float) $php - $fund['available_php'], 2));
            $out[] = ['tier_php' => $php, 'needed_php' => $needed, 'ads_needed' => (int) ceil(round($needed * $fund['ads_per_php'], 1))];
        }
        return ['fund_php' => $fund['available_php'], 'waiting' => count(self::line($db)), 'waiting_php' => round($waitingPhp, 2),
                'ads_per_php' => $fund['ads_per_php'], 'tiers' => $out];
    }

    /* ===================================================================== */
    /*  THE QUEUE ROW                                                         */
    /* ===================================================================== */

    public static function open(PDO $db, int $uid): ?array
    {
        self::ensureSchema();
        $q = $db->prepare("SELECT *, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_seconds FROM hf_cash_queue WHERE user_id = ? AND status = 'queued' ORDER BY id DESC LIMIT 1");
        $q->execute([$uid]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Open a request. Nothing is debited here; the balance stays the player's. $model 'tasks' copies the
     * stages ($stages, already scaled to the amount) into the row so later dashboard edits never touch it.
     */
    public static function enqueue(
        PDO $db, int $uid, float $tierPhp, string $currency, float $cash,
        string $method, string $encrypted, string $masked, string $qrPath = '',
        string $model = 'fund', ?array $stages = null
    ): array {
        self::ensureSchema();
        if (self::open($db, $uid)) throw new DomainException('QUEUE_ALREADY_OPEN');
        $uuid = bin2hex(random_bytes(16));
        $tasks = $model === 'tasks' && $stages;
        $db->prepare('INSERT INTO hf_cash_queue
                        (request_uuid,user_id,tier_php,currency_code,cash_amount,method,
                         payout_encrypted,payout_masked,seed,jumps,bonus_php,status,model,plan_json,stage,stage_started_at,created_at)
                      VALUES (?,?,?,?,?,?,?,?,0,0,0,"queued",?,?,1,NOW(),NOW())')
           ->execute([$uuid, $uid, $tierPhp, $currency, $cash, $method, $encrypted, $masked,
                      $tasks ? 'tasks' : 'fund', $tasks ? json_encode(['v' => PayoutTaskService::PLAN_VERSION, 'stages' => $stages]) : null]);
        if ($qrPath !== '') $db->prepare('UPDATE hf_cash_queue SET payout_qr = ? WHERE request_uuid = ?')->execute([$qrPath, $uuid]);
        $row = self::open($db, $uid);
        if (!$row) throw new DomainException('QUEUE_UNAVAILABLE');
        return $row;
    }

    /**
     * Everything the client is allowed to know about a request.
     * Built key by key so private payout credentials never enter the app API.
     */
    public static function present(array $row, ?array $viewer = null): array
    {
        $cur = (string) $row['currency_code'];
        $amount = (float) $row['cash_amount'];
        hfLocaleEngine();
        $displayCurrency = $viewer !== null ? hfLocalePayload($viewer)['currency'] : $cur;
        $display = waizMoneyDisplay($amount, $cur, $displayCurrency);
        $queued = (string) $row['status'] === 'queued';
        $tasks = (string) ($row['model'] ?? 'fund') === 'tasks';
        $standing = null;
        if ($queued && !$tasks) {
            $standing = self::standing(getHearnifyDB(), $row);
            $standing['fund_label'] = waizMoneyDisplay($standing['fund_php'], 'PHP', $displayCurrency)['label'];
            $standing['ahead_label'] = waizMoneyDisplay($standing['ahead_php'], 'PHP', $displayCurrency)['label'];
            $standing['needed_label'] = waizMoneyDisplay($standing['needed_php'], 'PHP', $displayCurrency)['label'];
        }
        return [
            'id'        => (int) $row['id'],
            'request'   => substr((string) $row['request_uuid'], 0, 8),
            'amount'      => $amount,
            'amount_label'=> $display['label'],
            'display_currency'=> $display['currency'],
            'source_amount_label'=> $display['source_label'],
            'currency'    => $cur,
            'method'      => (string) $row['method'],
            'masked'      => (string) $row['payout_masked'],
            'opened_at'   => (string) $row['created_at'],
            'status'      => (string) $row['status'],
            'review_pending' => (string) $row['status'] === 'released',
            'model'       => $tasks ? 'tasks' : 'fund',
            'standing'    => $standing,
            // Only the active step's tasks and live counts go to the app.
            'tasks'       => $tasks ? PayoutTaskService::present(getHearnifyDB(), $row, true) : null,
            // 2026-11-12: what the listener's ads have funded (Withdraw now) and the invite fast-track, in their currency.
            'funding'     => $queued && $tasks ? self::fundingView(getHearnifyDB(), $row, $displayCurrency) : null,
            'release_source' => (string) ($row['release_source'] ?? ''),
            'released_label' => isset($row['released_php']) && $row['released_php'] !== null
                ? waizMoneyDisplay((float) waizConvertFromPhp((float) $row['released_php'], $cur, 'payout'), $cur, $displayCurrency)['label'] : null,
            // Withdraw now sent by the system TON wallet (2026-11-13): {auto, status, tx} — no review.
            'payout'      => (string) ($row['release_source'] ?? '') === 'funded' && !empty($row['redemption_uuid'])
                ? HearnTonPayout::view((string) $row['redemption_uuid']) : null,
        ];
    }

    /** The funding meter with its amounts in the listener's display currency. */
    private static function fundingView(PDO $db, array $row, string $displayCurrency): array
    {
        $f = PayoutTaskService::funding($db, $row);
        $cur = (string) $row['currency_code'];
        $money = static fn(float $php): string => waizMoneyDisplay((float) waizConvertFromPhp($php, $cur, 'payout'), $cur, $displayCurrency)['label'];
        $kept = (float) $f['rest_php'];
        // ₱20 steps (2026-11-14): step_label = what one Withdraw now pays, funded_label = funded toward it, paid_label = taken
        // so far, remaining_label = what the request still owes; rest_label = what stays in the request after this step
        // (it is NOT lost — the progress continues for it). kept_label is the same number for older screens.
        return $f + ['now_label' => $money((float) $f['now_php']), 'step_label' => $money((float) $f['step_php']), 'funded_label' => $money((float) $f['funded_php']),
                     'paid_label' => $money((float) $f['paid_php']), 'remaining_label' => $money((float) $f['remaining_php']),
                     'min_label' => $money((float) $f['min_php']), 'kept_label' => $money($kept), 'rest_label' => $money($kept),
                     'method_is_ton' => (string) $row['method'] === 'TON', 'masked' => (string) $row['method'] === 'TON' ? (string) $row['payout_masked'] : ''];
    }

    /**
     * The request as the player sees it right now. The line moves first, so a request the fund now covers is
     * already in review when it is shown.
     */
    public static function state(array $user): ?array
    {
        if (!hfHasDatabase()) return null;
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) return null;
        try {
            $db = getHearnifyDB();
            $mine = self::open($db, $uid);
            if (!$mine) return null;
            $short = false;
            if ((string) ($mine['model'] ?? 'fund') === 'tasks') {
                // A task request moves on its own stages (and may reach review right here).
                $ev = PayoutTaskService::evaluate($db, $mine);
                $moved = ['released' => $ev['released'] !== null ? [$uid => $ev['released']] : []];
                $short = $ev['short'];
                $review = !empty($ev['review']);   // money guard (2026-11-13): the balance is waiting for support
            } else {
                $moved = self::releaseFunded(20);
            }
            $row = self::open($db, $uid);
            if (!$row) {
                // Released (or cancelled for want of balance) in this pass: show its new status once.
                $q = $db->prepare("SELECT * FROM hf_cash_queue WHERE user_id = ? ORDER BY id DESC LIMIT 1");
                $q->execute([$uid]);
                $last = $q->fetch(PDO::FETCH_ASSOC);
                if (!$last) return null;
                return self::present($last, $user) + ['released' => $moved['released'][$uid] ?? null];
            }
            // Every stage done but the balance no longer covers the amount: it waits, and says why.
            return self::present($row, $user) + ($short ? ['balance_short' => true] : []) + (!empty($review) ? ['balance_review' => true] : []);
        } catch (Throwable $e) {
            error_log('Queue state: ' . $e->getMessage());
            return null;
        }
    }

    /** Streak cannot be spent to jump a payout request. */
    public static function jump(array $user): array
    {
        throw new DomainException('QUEUE_JUMPS_DISABLED');
    }

    /**
     * Move the line: while the fund covers the request at the front, send it to payout review. One process at a
     * time (a named lock), front first, so the fund can never be spent twice. A front request whose balance no
     * longer covers its amount leaves the line (cancelled, nothing debited) and the next moves up.
     * Returns ['count' => n, 'released' => [user_id => payout]].
     */
    public static function releaseFunded(int $max = 50): array
    {
        $out = ['count' => 0, 'released' => []];
        if (!hfHasDatabase()) return $out;
        self::ensureSchema();
        $db = getHearnifyDB();
        if ($db->inTransaction()) return $out;
        try {
            if ((int) $db->query("SELECT GET_LOCK('hf_payout_line', 3)")->fetchColumn() !== 1) return $out;
        } catch (Throwable $e) { return $out; }
        try {
            for ($i = 0; $i < max(1, $max); $i++) {
                $head = $db->query("SELECT q.*, u.telegram_id, u.first_name, u.username FROM hf_cash_queue q JOIN hf_users u ON u.id = q.user_id
                                     WHERE q.status = 'queued' AND q.model = 'fund' ORDER BY q.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                if (!$head) break;
                $fund = self::fund($db);
                if ($fund['available_php'] + 0.000001 < (float) $head['tier_php']) break;
                $uid = (int) $head['user_id'];
                try {
                    $paid = HearnCashService::releaseQueued(['id' => $uid], $head, 'fund');
                } catch (DomainException $e) {
                    if (in_array($e->getMessage(), ['TIER_NOT_REACHED', 'NO_OPEN_QUEUE'], true)) {
                        // The balance no longer covers it (or it was just cancelled): it leaves the line, nothing taken.
                        $db->prepare("UPDATE hf_cash_queue SET status = 'cancelled' WHERE id = ? AND status = 'queued'")->execute([(int) $head['id']]);
                        continue;
                    }
                    error_log('Payout line release: ' . $e->getMessage());
                    break;
                }
                $out['count']++;
                $out['released'][$uid] = $paid;
                try {
                    $name = trim((string) ($head['first_name'] ?: $head['username'] ?: 'Listener'));
                    $amount = HearnCashService::money((float) $head['cash_amount'], (string) $head['currency_code']);
                    StreakService::notify((int) $head['telegram_id'], $uid, 'queuerelease',
                        '✅ <b>' . hfEscape($name) . ", your cash-out reached the front of the line</b>\n\n"
                        . hfEscape($amount) . ' is now in payout review. The transfer is complete only after it is marked paid.' . "\n\nOpen Hearnify to see its status.");
                } catch (Throwable $e) { error_log('Payout line notice: ' . $e->getMessage()); }
            }
        } finally {
            try { $db->query("SELECT RELEASE_LOCK('hf_payout_line')"); } catch (Throwable $e) {}
        }
        return $out;
    }

    /** The scheduler's pass (telegram_schedule.php): move the line and the task requests. Returns how many reached review. */
    public static function sweep(int $limit = 100): int
    {
        $n = 0;
        try { $n += self::releaseFunded(max(1, min(500, $limit)))['count']; }
        catch (Throwable $e) { error_log('Queue sweep: ' . $e->getMessage()); }
        $n += PayoutTaskService::sweep(40);
        // Automatic TON payouts of Withdraw now (2026-11-13): settle what the system sender finished, for everyone.
        try { HearnTonPayout::sync(0); } catch (Throwable $e) { error_log('Queue sweep TON: ' . $e->getMessage()); }
        return $n;
    }

    /** Leave the line. Nothing was taken, so nothing is returned. */
    public static function cancel(int $uid): bool
    {
        if (!hfHasDatabase() || $uid <= 0) return false;
        self::ensureSchema();
        $q = getHearnifyDB()->prepare("UPDATE hf_cash_queue SET status = 'cancelled' WHERE user_id = ? AND status = 'queued'");
        $q->execute([$uid]);
        return $q->rowCount() > 0;
    }

    /** Mark a row released. Called from inside HearnCashService's release transaction. */
    public static function markReleased(PDO $db, int $id, string $redemptionUuid, string $source = 'fund'): void
    {
        // Exactly once (money guard, 2026-11-13): only a request that is still queued can be released. Every caller
        // runs this inside the transaction that debited the balance, so a refusal here rolls the payout back too.
        $upd = $db->prepare("UPDATE hf_cash_queue SET status = 'released', released_at = NOW(), redemption_uuid = ?, release_source = ? WHERE id = ? AND status = 'queued'");
        $upd->execute([$redemptionUuid, in_array($source, ['fund', 'tasks', 'operator', 'friends', 'funded'], true) ? $source : 'fund', $id]);
        if ($upd->rowCount() !== 1) throw new DomainException('NO_OPEN_QUEUE');
    }
}

<?php
declare(strict_types=1);
// A library: requested directly over HTTP it answers 404 and runs nothing.
if (PHP_SAPI !== 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }
/**
 * Hearnify in the browser (2026-12-16): hearnify.waizearn.com/play. Returns the app array router.php expects.
 *
 *  • Accounts: a browser-only listener is an ordinary hf_users row whose telegram_id is the reserved value
 *    -(7,000,000,000,000 + principal ID) (waizWebSentinel: the column stays NOT NULL UNIQUE, Telegram IDs are positive).
 *    "Connect Telegram" replaces it with the verified ID, or maps to the existing Telegram listener.
 *  • Earning (shared/web-play/earn.php): every claim pays the Mini App's per-ad Hearn Cash (the Watch Value share × the
 *    same random 60–100 %, busy-day rate and slowdown) × 2 (reward_percent), stored in pesos like every Hearn Cash amount
 *    (hf_users.cash_balance + hf_cash_ledger, reference web:<claim>); Points through hf_point_ledger.
 *  • Activity: Pulse Session, 8 beats in 42 seconds, scored on the server against its own schedule and clock.
 *  • Money out: HearnCashService::withdrawDirect() with the same receipt-email rule as the Mini App.
 * The Mini App never loads this file; Hearnify's bootstrap runs in read-only mode (no session, no schema step).
 */

require_once dirname(__DIR__) . '/earn.php';

function waizWebHearnifyBoot(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!defined('HEARNIFY_DASHBOARD_READ_ONLY')) define('HEARNIFY_DASHBOARD_READ_ONLY', true);
    require_once dirname(__DIR__, 3) . '/hearnify/bootstrap.php';
    require_once dirname(__DIR__, 2) . '/account-recovery.php';
    if (!hfHasDatabase()) throw new WaizWebError('UNAVAILABLE', 'Hearnify is temporarily unavailable. Try again shortly.', 503);
}

/** The listener array Hearnify's services expect (the same columns as hfAuthenticateTelegramUser()). */
function waizWebHearnifyUser(int $uid): array
{
    waizWebHearnifyBoot();
    $q = getHearnifyDB()->prepare('SELECT id, telegram_id, username, first_name, last_name, photo_url, language_code AS language, country_code, currency_code,
                                          points_balance AS points, tickets_balance AS tickets, cash_balance, status FROM hf_users WHERE id = ?');
    $q->execute([$uid]);
    $u = $q->fetch(PDO::FETCH_ASSOC);
    if (!$u) throw new WaizWebError('ACCOUNT_RESTRICTED', 'This account is restricted. Contact support.', 403);
    return $u + ['cycles_today' => 0, 'streak' => 0, 'fragments' => 0];
}

final class WaizWebHearnifyPlayer implements WaizWebAdapter
{
    public function app(): string { return 'hearnify'; }

    public function createBrowserPlayer(int $principalId, string $displayName): int
    {
        waizWebHearnifyBoot();
        $db = getHearnifyDB();
        $sentinel = waizWebSentinel($principalId);
        return waizWebTx($db, static function () use ($db, $sentinel, $displayName): int {
            $q = $db->prepare('SELECT id FROM hf_users WHERE telegram_id = ? FOR UPDATE');
            $q->execute([$sentinel]);
            if ($id = $q->fetchColumn()) return (int) $id;
            $first = mb_substr(preg_split('/\s+/u', trim($displayName))[0] ?? '', 0, 24) ?: 'Listener';
            $db->prepare("INSERT INTO hf_users (telegram_id, username, first_name, language_code, created_at, last_seen_at) VALUES (?, NULL, ?, 'english', NOW(), NOW())")
               ->execute([$sentinel, $first]);
            return (int) $db->lastInsertId();
        });
    }

    public function findTelegramPlayer(int $telegramId): ?int
    {
        if ($telegramId <= 0) return null;
        waizWebHearnifyBoot();
        $q = getHearnifyDB()->prepare('SELECT id FROM hf_users WHERE telegram_id = ?');
        $q->execute([$telegramId]);
        $id = $q->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    public function attachTelegram(int $playerId, int $telegramId): void
    {
        if ($telegramId <= 0) throw new WaizWebError('TELEGRAM_INVALID', 'The Telegram confirmation could not be verified.', 401);
        waizWebHearnifyBoot();
        try {
            $n = getHearnifyDB()->prepare('UPDATE hf_users SET telegram_id = ? WHERE id = ? AND telegram_id <= ?');
            $n->execute([$telegramId, $playerId, -WAIZ_WEB_TG_BASE]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) throw new WaizWebError('TELEGRAM_TAKEN', 'This Telegram account already has its own Hearnify listener.', 409);
            throw $e;
        }
        if ($n->rowCount() !== 1 && $this->findTelegramPlayer($telegramId) !== $playerId) throw new WaizWebError('ALREADY_LINKED', 'This listener already has a Telegram account.', 409);
    }

    public function hasProgress(int $playerId): bool
    {
        waizWebHearnifyBoot();
        $db = getHearnifyDB();
        $q = $db->prepare('SELECT points_balance, cash_balance, tickets_balance FROM hf_users WHERE id = ?');
        $q->execute([$playerId]);
        $u = $q->fetch(PDO::FETCH_ASSOC);
        if (!$u) return false;
        if ((int) $u['points_balance'] > 0 || (float) $u['cash_balance'] > 0 || (int) $u['tickets_balance'] > 0) return true;
        foreach (['SELECT 1 FROM hf_point_ledger WHERE user_id = ? LIMIT 1', 'SELECT 1 FROM hf_cash_ledger WHERE user_id = ? LIMIT 1', 'SELECT 1 FROM hf_redemptions WHERE user_id = ? LIMIT 1'] as $sql) {
            try { $s = $db->prepare($sql); $s->execute([$playerId]); if ($s->fetchColumn()) return true; }
            catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1146) throw $e; }
        }
        return false;
    }

    public function summary(int $playerId): array
    {
        $u = waizWebHearnifyUser($playerId);
        $name = (string) ($u['first_name'] ?: ($u['username'] ?: 'Listener'));
        return ['name' => mb_substr($name, 0, 1) . '•••' . (mb_strlen($name) > 3 ? mb_substr($name, -1) : ''), 'joined' => '', 'has_progress' => $this->hasProgress($playerId)];
    }
}

final class WaizWebHearnifyEarn extends WaizWebEarn
{
    public function app(): string { return 'hearnify'; }
    public function db(): PDO { waizWebHearnifyBoot(); return getHearnifyDB(); }

    protected function lockPlayer(int $player): void
    {
        $q = $this->db()->prepare('SELECT status FROM hf_users WHERE id = ? FOR UPDATE');
        $q->execute([$player]);
        if ((string) $q->fetchColumn() !== 'active') throw new WaizWebError('ACCOUNT_RESTRICTED', 'Rewards are paused on this account. Contact support.', 403);
    }

    protected function telegramAdsToday(int $player): int { return HearnRunService::adsToday($this->db(), $player); }
    public function adValueNano(): int { return (int) round(max(0.0, (float) HearnRunService::settings()['ad_usd']) * 1000000); }

    /** ₱0.0001 units of one ad's Hearn Cash: per-ad units × random 60–100 % × busy-day rate × slowdown, at ₱0.06 per Hearn Cash. */
    protected function adRewardExact(int $player, int $adsToday, bool $preview = false): float
    {
        $s = HearnRunService::settings();
        $share = $preview ? ((float) $s['lo'] + (float) $s['hi']) / 200 : waizCashRandomShare((float) $s['lo'], (float) $s['hi']);
        $busy = (float) HearnRunService::busy()['rate'];
        $hc = waizCashAdUnits($s) * $share * $busy * waizCashPlayerDecay($adsToday, $s, HearnRunService::joined($this->db(), $player));
        return HearnRunService::phpForHc($hc) * 10000;
    }

    public function cashAsset(): string { return 'cash'; }
    public function valuation(): array { return ['cash' => 1667, 'points' => 11111]; }
    public function assets(): array
    {
        // Hearn Cash is shown as Hearn Cash (1 HC = ₱0.06), stored in ₱0.0001 units: ÷ 600 gives Hearn Cash.
        return ['cash' => ['label' => 'Hearn Cash', 'div' => 600, 'dec' => 2], 'points' => ['label' => 'Points', 'div' => 1, 'dec' => 0]];
    }

    protected function pay(int $player, array $amounts, string $ref, string $label): array
    {
        $db = $this->db();
        $paid = [];
        $units = (int) ($amounts['cash'] ?? 0);
        if ($units > 0) {
            $php = round($units / 10000, 4);
            $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$php, $player]);
            $bal = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ?');
            $bal->execute([$player]);
            $db->prepare("INSERT INTO hf_cash_ledger (user_id, direction, amount, balance_after, event_type, reference_id, created_at) VALUES (?, 'credit', ?, ?, 'web_reward', ?, NOW())")
               ->execute([$player, $php, (string) $bal->fetchColumn(), $ref]);
            $paid['cash'] = $units;
        }
        $pts = (int) ($amounts['points'] ?? 0);
        if ($pts > 0) {
            $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?')->execute([$pts, $player]);
            $bal = $db->prepare('SELECT points_balance FROM hf_users WHERE id = ?');
            $bal->execute([$player]);
            $db->prepare("INSERT INTO hf_point_ledger (user_id, direction, points, balance_after, event_type, reference_id, metadata_json, created_at) VALUES (?, 'credit', ?, ?, 'web_reward', ?, ?, NOW())")
               ->execute([$player, $pts, (int) $bal->fetchColumn(), $ref . ':p', json_encode(['label' => $label, 'source' => 'browser'])]);
            $paid['points'] = $pts;
        }
        return $paid;
    }

    public function balances(int $player): array
    {
        $q = $this->db()->prepare('SELECT points_balance, cash_balance, tickets_balance FROM hf_users WHERE id = ?');
        $q->execute([$player]);
        $u = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['cash' => round(HearnRunService::hcForPhp((float) ($u['cash_balance'] ?? 0)), 2), 'cash_php' => round((float) ($u['cash_balance'] ?? 0), 2),
                'points' => (int) ($u['points_balance'] ?? 0), 'tickets' => (int) ($u['tickets_balance'] ?? 0)];
    }

    public function activity(): WaizWebActivity { return new WaizWebHearnifyPulse(); }

    public function missionDefaults(): array
    {
        return [
            'tune_in' => ['period' => 'day', 'metric' => 'runs', 'target' => 2, 'reward' => ['points' => 4], 'title' => 'Tune in', 'text' => 'Finish and claim 2 Pulse Sessions'],
            'on_beat' => ['period' => 'day', 'metric' => 'score', 'target' => 15, 'reward' => ['points' => 4], 'title' => 'On the beat', 'text' => 'Catch 15 beats today'],
            'sponsor_day' => ['period' => 'day', 'metric' => 'sponsor', 'target' => 5, 'reward' => ['points' => 8], 'title' => 'Sponsor support', 'text' => 'Claim 5 sponsored rewards'],
            'regular_listener' => ['period' => 'week', 'metric' => 'days', 'target' => 4, 'reward' => ['points' => 4], 'title' => 'Regular listener', 'text' => 'Play a Pulse Session on 4 different days'],
            'rhythm_master' => ['period' => 'week', 'metric' => 'score', 'target' => 100, 'reward' => ['points' => 12], 'title' => 'Rhythm master', 'text' => 'Catch 100 beats this week'],
            'in_the_groove' => ['period' => 'week', 'metric' => 'perfect', 'target' => 5, 'reward' => ['points' => 5], 'title' => 'In the groove', 'text' => 'Catch all 8 beats in 5 sessions'],
        ];
    }
}

/**
 * Pulse Session: 8 beats at random moments of a 42-second session. The browser shows each beat as it comes and sends its
 * taps once at the end; the server scores them against the schedule it kept and its own clock (a session sent back
 * early, or with more than 16 taps, scores what it can prove, never more): a beat counts once, tapped within ±0.6 s.
 */
final class WaizWebHearnifyPulse implements WaizWebActivity
{
    private const LENGTH_MS = 42000, BEATS = 8, WINDOW_MS = 600, MAX_TAPS = 16;

    public function kind(): string { return 'pulse'; }
    public function maxScore(): int { return self::BEATS; }

    public function reward(int $score, int $perfect, array $override): array
    {
        $per = is_numeric($override['points_per_perfect'] ?? null) ? max(0, min(1000, (int) $override['points_per_perfect'])) : 0;
        return $perfect && $per > 0 ? ['points' => $per] : [];
    }

    public function start(WaizWebEarn $e, int $player): array
    {
        $beats = [];
        for ($i = 0; $i < self::BEATS; $i++) $beats[] = 3500 + $i * 4600 + random_int(-1200, 1200);
        $id = $e->runCreate($player, ['beats' => $beats, 't0' => waizWebNowMs()]);
        return ['run' => $id, 'kind' => 'pulse', 'length_ms' => self::LENGTH_MS, 'beats' => $beats, 'window_ms' => self::WINDOW_MS, 'max_taps' => self::MAX_TAPS];
    }

    public function step(WaizWebEarn $e, int $player, string $run, array $in): array
    {
        $taps = $in['taps'] ?? null;
        if (!is_array($taps) || count($taps) > 64) throw new WaizWebError('BAD_REQUEST', 'Send your taps.', 400);
        $out = $e->tx(function () use ($e, $player, $run, $taps): array {
            $r = $e->runLoad($player, $run);
            $s = $r['secret'];
            $elapsed = waizWebNowMs() - (int) $s['t0'];
            if ($elapsed < self::LENGTH_MS - 1500) throw new WaizWebError('TOO_SOON', 'The session is still playing.', 409, ['wait_ms' => self::LENGTH_MS - $elapsed]);
            $clean = [];
            foreach ($taps as $t) if (is_int($t) && $t >= 0 && $t <= min($elapsed, self::LENGTH_MS + 1000)) $clean[] = $t;
            sort($clean);
            $clean = array_slice($clean, 0, self::MAX_TAPS);
            $caught = 0;
            $used = [];
            foreach ($s['beats'] as $b) {
                foreach ($clean as $k => $t) {
                    if (!isset($used[$k]) && abs($t - $b) <= self::WINDOW_MS) { $used[$k] = true; $caught++; break; }
                }
            }
            $perfect = $caught === self::BEATS && count($clean) <= self::BEATS + 1 ? 1 : 0;
            $e->runSave($r['id'], $s + ['taps' => $clean], true, $caught, $perfect);
            return ['finished' => true, 'caught' => $caught, 'beats' => $s['beats'], 'perfect' => $perfect];
        });
        return $out + $e->runResult($player, $run, $out['caught'], $out['perfect']);
    }
}

/** The Hearnify controller of the browser: home, Hearn Cash wallet, withdrawal and history. */
final class WaizWebHearnifyController
{
    private const CODES = [
        'HC_WITHDRAW_PAUSED' => 'Withdrawals are paused for a moment. Please try again later.', 'ALREADY_WITHDREW_TODAY' => 'You can withdraw once a day. Try again tomorrow.',
        'BALANCE_REVIEW' => 'Your Hearn Cash needs a quick check by support before it can be withdrawn. Please contact support.',
        'TIER_NOT_REACHED' => 'You need more Hearn Cash for that amount.', 'INVALID_TIER' => 'Pick one of the amounts shown.', 'INVALID_PAYOUT_DETAILS' => 'Choose a valid payout method.',
        'QR_REQUIRED' => 'Upload the QR code of your wallet in the Telegram app, or choose another method.', 'QR_INVALID' => 'That QR image could not be used.',
        'QR_UNAVAILABLE' => 'QR payouts are not available right now. Enter your account details.', 'ACCOUNT_TON_INVALID' => 'Enter a valid TON wallet address.',
        'ACCOUNT_REQUIRED' => 'Enter the account we should pay.', 'ACCOUNT_NAME_REQUIRED' => 'Enter the account owner name.', 'ACCOUNT_EMAIL_INVALID' => 'Enter a valid PayPal email.',
        'ACCOUNT_NUMBER_INVALID' => 'Check the wallet account number.', 'DATABASE_REQUIRED' => 'Hearnify is temporarily unavailable.', 'AUTH_REQUIRED' => 'Sign in again.',
    ];

    public static function player(int $uid): array
    {
        $u = waizWebHearnifyUser($uid);
        if (!in_array($u['status'], ['active', 'restricted'], true)) throw new WaizWebError('ACCOUNT_RESTRICTED', 'This account is restricted. Contact support.', 403);
        return $u;
    }

    public static function dispatch(WaizWebHearnifyEarn $earn, int $uid, string $action, array $in): array
    {
        waizWebHearnifyBoot();
        $out = $earn->dispatch($uid, $action, $in);
        if ($out !== null) return $out;
        return match ($action) {
            'home' => self::home($earn, $uid),
            'wallet' => self::wallet($uid),
            'withdraw' => self::withdraw($uid, $in),
            'cash.history' => self::cashHistory($uid),
            default => throw new WaizWebError('NOT_FOUND', 'Unknown action.', 404),
        };
    }

    private static function home(WaizWebHearnifyEarn $earn, int $uid): array
    {
        $u = self::player($uid);
        return ['name' => (string) ($u['first_name'] ?: ($u['username'] ?: 'Listener')), 'status' => (string) $u['status'], 'telegram_linked' => (int) $u['telegram_id'] > 0,
                'balances' => $earn->balances($uid), 'assets' => $earn->assets()];
    }

    private static function wallet(int $uid): array
    {
        $s = HearnRunService::state(self::player($uid));
        $keep = ['open', 'balance', 'balance_php', 'money', 'currency', 'unit', 'options', 'per_day', 'withdrawn_today', 'withdrawals', 'notice', 'fees'];
        $methods = [];
        foreach (['GCash', 'Maya', 'PayPal', 'TON'] as $m) $methods[] = ['key' => $m, 'label' => $m === 'TON' ? 'USDT on TON' : $m, 'type' => $m === 'PayPal' ? 'email' : ($m === 'TON' ? 'ton' : 'mobile')];
        return array_intersect_key($s, array_flip($keep)) + ['methods' => $methods];
    }

    /** Same as the Mini App's hearn-run withdraw: the receipt email first, then withdrawDirect(), then the receipt. */
    private static function withdraw(int $uid, array $in): array
    {
        $user = self::player($uid);
        if ($user['status'] !== 'active') throw new WaizWebError('ACCOUNT_RESTRICTED', 'Withdrawals are paused on this account. Contact support.', 403);
        require_once HEARNIFY_ROOT . '/services/AccountRecoveryService.php';
        $email = AccountRecoveryService::receiptEmail($user, ['receipt_email' => (string) ($in['receipt_email'] ?? ''), 'receipt_email_ok' => ($in['receipt_email_ok'] ?? false) === true]);
        try {
            $out = HearnCashService::withdrawDirect($user, (int) round((float) ($in['php'] ?? 0)), (string) ($in['method'] ?? ''), (string) ($in['account_name'] ?? ''), (string) ($in['account'] ?? ''), '');
        } catch (DomainException $e) {
            if (class_exists('WaizWeeklyLimitException', false) && $e instanceof WaizWeeklyLimitException) throw new DomainException($e->text);
            throw new DomainException(self::CODES[$e->getMessage()] ?? 'That did not work. Please try again.');
        }
        try { $out['receipt'] = AccountRecoveryService::queueReceipt($user, $email, (string) ($out['id'] ?? ''), $out + ['spent' => number_format((float) ($out['hc'] ?? 0)) . ' Hearn Cash']); }
        catch (Throwable $e) { error_log('hearnify web receipt: ' . $e->getMessage()); }
        return $out + ['wallet' => self::wallet($uid)];
    }

    private static function cashHistory(int $uid): array
    {
        $q = getHearnifyDB()->prepare('SELECT direction, amount, event_type, created_at FROM hf_cash_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 30');
        $q->execute([$uid]);
        return ['rows' => array_map(static fn($r) => ['hc' => ($r['direction'] === 'debit' ? -1 : 1) * round(HearnRunService::hcForPhp((float) $r['amount']), 2),
                                                      'what' => ucfirst(str_replace('_', ' ', (string) $r['event_type'])), 'at' => (string) $r['created_at']], $q->fetchAll(PDO::FETCH_ASSOC))];
    }
}

waizWebHearnifyBoot();
$hearnifyEarn = new WaizWebHearnifyEarn();
return ['adapter' => new WaizWebHearnifyPlayer(), 'start' => true, 'name' => 'Hearnify', 'earn' => $hearnifyEarn,
        'dispatch' => static fn(int $player, string $action, array $in): array => WaizWebHearnifyController::dispatch($hearnifyEarn, $player, $action, $in),
        'player' => static fn(int $player): array => WaizWebHearnifyController::player($player),
        'bot_token' => static fn(): string => (string) (hfConfig('telegram_bot_token') ?? '')];

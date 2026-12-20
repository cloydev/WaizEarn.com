<?php
declare(strict_types=1);
// A library: requested directly over HTTP it answers 404 and runs nothing.
if (PHP_SAPI !== 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }
/**
 * Learnify in the browser (2026-12-16): learnify.waizearn.com/play. Returns the app array router.php expects.
 *
 *  • Accounts: a browser player is an ordinary Learnify `users` row. "Start in browser" uses the Learnify account that
 *    already carries this Google account's subject (google_id), or creates one exactly like Learnify's own Google
 *    sign-up (telegram_id NULL). Never chosen by email. "Connect Telegram" maps to the Telegram player.
 *  • Earning (shared/web-play/earn.php): every claim pays the Mini App's per-ad Waiz Cash (the Watch Value share, the
 *    same random 60–100 %, busy-day rate and slowdown) × 2 (reward_percent), written like a quiz ad (users.waiz_cash +
 *    waiz_cash_transactions). Points go through waizCreditUserReward (daily cap, slowdown, points history); XP is free.
 *  • Activity: Quick Quiz, five questions from Learnify's own bank, checked on the server one answer at a time.
 *  • Money out: lwcWithdraw() with the same receipt-email rule as the Mini App.
 * Nothing here changes a Learnify file; the Mini App never loads it.
 */

require_once dirname(__DIR__) . '/earn.php';

function waizWebLearnifyBoot(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    require_once dirname(__DIR__, 3) . '/learnify/functions.php';
    require_once dirname(__DIR__, 2) . '/learnify-wc-cash.php';
    require_once dirname(__DIR__, 2) . '/account-recovery.php';
    require_once dirname(__DIR__, 2) . '/learnify-recovery.php';
}

final class WaizWebLearnifyPlayer implements WaizWebAdapter
{
    public function app(): string { return 'learnify'; }

    public function createBrowserPlayer(int $principalId, string $displayName): int
    {
        waizWebLearnifyBoot();
        $p = waizWebDb()->prepare('SELECT subject, email, email_verified FROM waiz_web_principals WHERE id = ?');
        $p->execute([$principalId]);
        $pr = $p->fetch(PDO::FETCH_ASSOC);
        if (!$pr) throw new WaizWebError('ACCOUNT_RESTRICTED', 'This account cannot continue. Contact support.', 403);
        $db = getDB();
        return waizWebTx($db, static function () use ($db, $pr, $displayName): int {
            $q = $db->prepare('SELECT id, status FROM users WHERE google_id = ? FOR UPDATE');
            $q->execute([(string) $pr['subject']]);
            if ($u = $q->fetch(PDO::FETCH_ASSOC)) {
                if (($u['status'] ?? 'active') === 'merged') throw new WaizWebError('ACCOUNT_RESTRICTED', 'This Learnify account was merged into another one. Connect your Telegram account instead.', 409);
                return (int) $u['id'];
            }
            $email = strtolower(trim((string) ($pr['email'] ?? '')));
            if ($email !== '') {
                $e = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $e->execute([$email]);
                if ($e->fetchColumn()) $email = '';   // that address belongs to another account: never attached by email
            }
            $first = preg_split('/\s+/u', trim($displayName))[0] ?? '';
            do {
                $code = str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
                $c = $db->prepare('SELECT id FROM users WHERE user_code = ? LIMIT 1');
                $c->execute([$code]);
            } while ($c->fetchColumn());
            return insertUserRowReturningId($db, [
                'username' => generateUniqueUsername($db, $first !== '' ? $first : 'waizuser'), 'email' => $email !== '' ? $email : null,
                'google_id' => (string) $pr['subject'], 'auth_provider' => 'google', 'email_verified' => $email !== '' && (int) $pr['email_verified'] === 1 ? 1 : 0,
                'password_needs_setup' => 1, 'username_needs_setup' => 1, 'phone' => null, 'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'user_code' => $code, 'points' => 0, 'tokens' => 0, 'avatar' => 'default', 'wallet_name' => null, 'wallet_number' => null,
                'username_changed' => 0, 'telegram_claimed' => 0, 'ref_entered' => 0, 'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'), 'last_seen' => date('Y-m-d H:i:s'), 'language' => 'english',
            ]);
        });
    }

    public function findTelegramPlayer(int $telegramId): ?int
    {
        if ($telegramId <= 0) return null;
        waizWebLearnifyBoot();
        $q = getDB()->prepare("SELECT id FROM users WHERE telegram_id = ? AND status <> 'merged' ORDER BY id LIMIT 1");
        $q->execute([$telegramId]);
        $id = $q->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    public function attachTelegram(int $playerId, int $telegramId): void
    {
        if ($telegramId <= 0) throw new WaizWebError('TELEGRAM_INVALID', 'The Telegram confirmation could not be verified.', 401);
        waizWebLearnifyBoot();
        $db = getDB();
        $other = $db->prepare('SELECT id FROM users WHERE telegram_id = ? AND id <> ? LIMIT 1');
        $other->execute([$telegramId, $playerId]);
        if ($other->fetchColumn()) throw new WaizWebError('TELEGRAM_TAKEN', 'This Telegram account already has its own Learnify player.', 409);
        $n = $db->prepare('UPDATE users SET telegram_id = ? WHERE id = ? AND telegram_id IS NULL');
        $n->execute([$telegramId, $playerId]);
        if ($n->rowCount() !== 1 && $this->findTelegramPlayer($telegramId) !== $playerId) throw new WaizWebError('ALREADY_LINKED', 'This player already has a Telegram account.', 409);
    }

    public function hasProgress(int $playerId): bool
    {
        waizWebLearnifyBoot();
        $db = getDB();
        $q = $db->prepare('SELECT points, waiz_cash, xp FROM users WHERE id = ?');
        $q->execute([$playerId]);
        $u = $q->fetch(PDO::FETCH_ASSOC);
        if (!$u) return false;
        if ((int) $u['points'] > 0 || (float) $u['waiz_cash'] > 0 || (int) $u['xp'] > 0) return true;
        foreach (['SELECT 1 FROM waiz_cash_transactions WHERE user_id = ? LIMIT 1', 'SELECT 1 FROM points_history WHERE user_id = ? LIMIT 1',
                  'SELECT 1 FROM redeem_transactions WHERE user_id = ? LIMIT 1', 'SELECT 1 FROM users WHERE referred_by = ? LIMIT 1'] as $sql) {
            try { $s = $db->prepare($sql); $s->execute([$playerId]); if ($s->fetchColumn()) return true; }
            catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1146 && (int) ($e->errorInfo[1] ?? 0) !== 1054) throw $e; }
        }
        return false;
    }

    public function summary(int $playerId): array
    {
        waizWebLearnifyBoot();
        $q = getDB()->prepare('SELECT username, created_at FROM users WHERE id = ?');
        $q->execute([$playerId]);
        $u = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        $name = (string) ($u['username'] ?? 'Player');
        return ['name' => mb_substr($name, 0, 1) . '•••' . (mb_strlen($name) > 3 ? mb_substr($name, -1) : ''), 'joined' => substr((string) ($u['created_at'] ?? ''), 0, 7),
                'has_progress' => $this->hasProgress($playerId)];
    }
}

final class WaizWebLearnifyEarn extends WaizWebEarn
{
    public function app(): string { return 'learnify'; }
    public function db(): PDO { waizWebLearnifyBoot(); return getDB(); }

    protected function lockPlayer(int $player): void
    {
        $q = $this->db()->prepare('SELECT status FROM users WHERE id = ? FOR UPDATE');
        $q->execute([$player]);
        if ((string) $q->fetchColumn() !== 'active') throw new WaizWebError('ACCOUNT_RESTRICTED', 'Rewards are paused on this account. Contact support.', 403);
    }

    protected function telegramAdsToday(int $player): int { return lwcAdsToday($this->db(), $player); }

    private function joined(int $player): string
    {
        $q = $this->db()->prepare('SELECT created_at FROM users WHERE id = ?');
        $q->execute([$player]);
        return (string) ($q->fetchColumn() ?: '');
    }

    public function adValueNano(): int { return (int) round(max(0.0, (float) lwcSettings()['ad_usd']) * 1000000); }

    /** Waiz Cash cents of one quiz ad: per-ad units × random 60–100 % × busy-day rate × the player's slowdown. */
    protected function adRewardExact(int $player, int $adsToday, bool $preview = false): float
    {
        $s = lwcSettings();
        if (!$s['ad_wc']) return 0.0;
        $share = $preview ? ((float) $s['ad_lo'] + (float) $s['ad_hi']) / 200 : waizCashRandomShare((float) $s['ad_lo'], (float) $s['ad_hi']);
        $busy = $s['busy'] ? (float) waizCashBusyRate(lwcWatchValue())['rate'] : 1.0;
        return waizCashAdUnits($s) * $share * $busy * waizCashPlayerDecay($adsToday, $s, $this->joined($player)) * 100;
    }

    public function cashAsset(): string { return 'wc'; }
    public function valuation(): array { return ['wc' => 10000, 'points' => 16667, 'xp' => 0]; }
    public function assets(): array
    {
        return ['wc' => ['label' => 'Waiz Cash', 'div' => 100, 'dec' => 2], 'points' => ['label' => 'Points', 'div' => 1, 'dec' => 0], 'xp' => ['label' => 'XP', 'div' => 1, 'dec' => 0]];
    }

    protected function pay(int $player, array $amounts, string $ref, string $label): array
    {
        $db = $this->db();
        $paid = [];
        $cents = (int) ($amounts['wc'] ?? 0);
        if ($cents > 0) {
            $wc = round($cents / 100, 2);
            $db->prepare('UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?')->execute([$wc, $player]);
            // The helper swallows its own errors: a credit without its ledger row rolls the whole claim back.
            if (!insertWaizCashTransaction($db, $player, $wc, 'credit', 'Browser: ' . $label)) throw new RuntimeException('Learnify Waiz Cash ledger write failed.');
            $paid['wc'] = $cents;
        }
        $pts = (int) ($amounts['points'] ?? 0);
        if ($pts > 0) {
            $r = waizCreditUserReward($player, ['points' => $pts], 'web_reward', ['reason_detail' => 'Browser: ' . $label, 'recompute_level' => false]);
            if (empty($r['ok'])) throw new RuntimeException('Learnify points credit failed: ' . (string) ($r['msg'] ?? ''));
            if ((int) $r['points'] > 0) $paid['points'] = (int) $r['points'];
        }
        $xp = (int) ($amounts['xp'] ?? 0);
        if ($xp > 0) {
            $db->prepare('UPDATE users SET xp = xp + ? WHERE id = ?')->execute([$xp, $player]);
            insertXpHistory($db, $player, $xp, 'web_reward');
            $paid['xp'] = $xp;
        }
        return $paid;
    }

    protected function afterPay(int $player, array $paid): void
    {
        if (!empty($paid['xp']) && function_exists('updateUserLevel')) updateUserLevel($player);
    }

    public function balances(int $player): array
    {
        $q = $this->db()->prepare('SELECT points, waiz_cash, xp, level FROM users WHERE id = ?');
        $q->execute([$player]);
        $u = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['wc' => round((float) ($u['waiz_cash'] ?? 0), 2), 'points' => (int) ($u['points'] ?? 0), 'xp' => (int) ($u['xp'] ?? 0), 'level' => (int) ($u['level'] ?? 0)];
    }

    public function activity(): WaizWebActivity { return new WaizWebLearnifyQuiz(); }

    public function missionDefaults(): array
    {
        return [
            'quiz_warmup' => ['period' => 'day', 'metric' => 'runs', 'target' => 2, 'reward' => ['points' => 2, 'xp' => 20], 'title' => 'Warm-up', 'text' => 'Finish and claim 2 Quick Quiz rounds'],
            'sharp_mind' => ['period' => 'day', 'metric' => 'score', 'target' => 12, 'reward' => ['points' => 3, 'xp' => 30], 'title' => 'Sharp mind', 'text' => 'Answer 12 questions correctly'],
            'sponsor_day' => ['period' => 'day', 'metric' => 'sponsor', 'target' => 5, 'reward' => ['points' => 3, 'xp' => 20], 'title' => 'Sponsor support', 'text' => 'Claim 5 sponsored rewards'],
            'study_streak' => ['period' => 'week', 'metric' => 'days', 'target' => 4, 'reward' => ['points' => 2, 'xp' => 80], 'title' => 'Study streak', 'text' => 'Play Quick Quiz on 4 different days'],
            'quiz_marathon' => ['period' => 'week', 'metric' => 'runs', 'target' => 20, 'reward' => ['points' => 10, 'xp' => 150], 'title' => 'Quiz marathon', 'text' => 'Finish and claim 20 rounds this week'],
            'perfect_rounds' => ['period' => 'week', 'metric' => 'perfect', 'target' => 5, 'reward' => ['points' => 3, 'xp' => 100], 'title' => 'Perfect rounds', 'text' => 'Score 5 out of 5 in 5 rounds'],
        ];
    }
}

/**
 * Quick Quiz: five questions (two starter, two easy, one hard) from Learnify's bank, in the player's language when the
 * bank has it. The answers stay on the server; each answer is checked when it arrives (at least 1.2 s after its question
 * was shown, at most 45 s), so the score is what the person really answered.
 */
final class WaizWebLearnifyQuiz implements WaizWebActivity
{
    public function kind(): string { return 'quiz'; }
    public function maxScore(): int { return 5; }

    public function reward(int $score, int $perfect, array $override): array
    {
        $xp = is_numeric($override['xp_per_correct'] ?? null) ? max(0, min(1000, (int) $override['xp_per_correct'])) : 4;
        $pts = is_numeric($override['points_per_perfect'] ?? null) ? max(0, min(1000, (int) $override['points_per_perfect'])) : 0;
        return array_filter(['xp' => max(0, min(5, $score)) * $xp, 'points' => $perfect ? $pts : 0]);
    }

    public function start(WaizWebEarn $e, int $player): array
    {
        $db = $e->db();
        $lang = 'english';
        try { $l = $db->prepare('SELECT language FROM users WHERE id = ?'); $l->execute([$player]); $lang = strtolower((string) ($l->fetchColumn() ?: 'english')); } catch (Throwable $x) {}
        $pick = [];
        foreach (['global_starter' => 2, 'global_easy' => 2, 'global_hard' => 1] as $bank => $n) {
            $q = $db->prepare("SELECT id, category, question, choices_json, answer, i18n_json FROM quiz_questions WHERE active = 1 AND type = 'multiple_choice' AND bank = ? ORDER BY RAND() LIMIT " . (int) $n);
            $q->execute([$bank]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $pick[] = $r;
        }
        if (count($pick) < 3) throw new WaizWebError('NOT_AVAILABLE', 'Quick Quiz is getting new questions. Try again soon.', 503);
        $items = [];
        foreach ($pick as $r) {
            $choices = json_decode((string) $r['choices_json'], true) ?: [];
            $letters = array_keys($choices);
            $text = (string) $r['question'];
            $opts = array_values(array_map('strval', $choices));
            $cat = (string) $r['category'];
            $i18n = json_decode((string) ($r['i18n_json'] ?? ''), true);
            if (is_array($i18n[$lang] ?? null) && !empty($i18n[$lang]['q']) && is_array($i18n[$lang]['c'] ?? null) && count($i18n[$lang]['c']) === count($opts)) {
                $text = (string) $i18n[$lang]['q'];
                $opts = array_map('strval', $i18n[$lang]['c']);
                $cat = (string) ($i18n[$lang]['k'] ?? $cat);
            }
            $answer = array_search((string) $r['answer'], $letters, true);
            if ($answer === false || count($opts) < 2) continue;
            $items[] = ['id' => (int) $r['id'], 'answer' => (int) $answer, 'show' => ['q' => $text, 'choices' => $opts, 'category' => $cat]];
        }
        if (!$items) throw new WaizWebError('NOT_AVAILABLE', 'Quick Quiz is getting new questions. Try again soon.', 503);
        // One question at a time: the next one is sent only with the answer to the current one.
        $id = $e->runCreate($player, ['items' => $items, 'at' => 0, 'shown' => waizWebNowMs() / 1000, 'correct' => 0]);
        return ['run' => $id, 'kind' => 'quiz', 'total' => count($items), 'index' => 0, 'question' => $items[0]['show'], 'limit_seconds' => 45];
    }

    public function step(WaizWebEarn $e, int $player, string $run, array $in): array
    {
        $answer = $in['answer'] ?? null;
        if (!is_int($answer) || $answer < -1 || $answer > 9) throw new WaizWebError('BAD_REQUEST', 'Choose an answer.', 400);
        $out = $e->tx(function () use ($e, $player, $run, $answer): array {
            $r = $e->runLoad($player, $run);
            $s = $r['secret'];
            $i = (int) $s['at'];
            if (!isset($s['items'][$i])) throw new WaizWebError('ROUND_ENDED', 'This round has ended. Start a new one.', 409);
            $took = waizWebNowMs() / 1000 - (float) $s['shown'];
            if ($took < 1.2) throw new WaizWebError('TOO_FAST', 'Read the question first.', 429);
            $right = (int) $s['items'][$i]['answer'];
            $ok = $answer === $right && $took <= 47;
            if ($ok) $s['correct']++;
            $s['at'] = $i + 1;
            $s['shown'] = waizWebNowMs() / 1000;
            $done = $s['at'] >= count($s['items']);
            $score = (int) $s['correct'];
            $e->runSave($r['id'], $s, $done, $done ? $score : 0, $done && $score === count($s['items']) ? 1 : 0);
            return ['correct' => $ok, 'answer' => $right, 'index' => $s['at'], 'score' => $score, 'finished' => $done, 'late' => $took > 47, 'total' => count($s['items']),
                    'question' => $done ? null : $s['items'][$s['at']]['show']];
        });
        if ($out['finished']) $out += $e->runResult($player, $run, $out['score'], $out['score'] === $out['total'] ? 1 : 0);
        return $out;
    }
}

/** The Learnify controller of the browser: home, wallet, withdrawal and history. */
final class WaizWebLearnifyController
{
    public static function player(int $uid): array
    {
        waizWebLearnifyBoot();
        $q = getDB()->prepare('SELECT id, username, status, telegram_id FROM users WHERE id = ?');
        $q->execute([$uid]);
        $u = $q->fetch(PDO::FETCH_ASSOC);
        if (!$u || !in_array($u['status'], ['active', 'suspended'], true)) throw new WaizWebError('ACCOUNT_RESTRICTED', 'This account is restricted. Contact support.', 403);
        return $u;
    }

    public static function dispatch(WaizWebLearnifyEarn $earn, int $uid, string $action, array $in): array
    {
        waizWebLearnifyBoot();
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

    private static function home(WaizWebLearnifyEarn $earn, int $uid): array
    {
        $u = self::player($uid);
        return ['name' => (string) $u['username'], 'status' => (string) $u['status'], 'telegram_linked' => (int) ($u['telegram_id'] ?? 0) > 0,
                'balances' => $earn->balances($uid), 'assets' => $earn->assets()];
    }

    private static function wallet(int $uid): array
    {
        $s = lwcState($uid);
        $keep = ['open', 'balance', 'money', 'currency', 'unit', 'options', 'fee_percent', 'per_day', 'left_today', 'methods', 'wallet', 'withdrawals', 'notice'];
        return array_intersect_key($s, array_flip($keep)) + ['email' => self::accountEmail($uid)];
    }

    private static function accountEmail(int $uid): string
    {
        $q = getDB()->prepare('SELECT email FROM users WHERE id = ?');
        $q->execute([$uid]);
        return waizWebMaskEmail((string) ($q->fetchColumn() ?: ''));
    }

    /** Same as the Mini App's wc2_withdraw: the receipt email first, then lwcWithdraw(), then the receipt. */
    private static function withdraw(int $uid, array $in): array
    {
        $p = self::player($uid);
        if ($p['status'] !== 'active') throw new WaizWebError('ACCOUNT_RESTRICTED', 'Withdrawals are paused on this account. Contact support.', 403);
        $q = getDB()->prepare('SELECT email FROM users WHERE id = ?');
        $q->execute([$uid]);
        $email = wzrReceiptEmail('learnify', $uid, (string) ($in['receipt_email'] ?? ''), ($in['receipt_email_ok'] ?? false) === true, (string) ($q->fetchColumn() ?: ''));
        $out = lwcWithdraw($uid, ['php' => $in['php'] ?? 0, 'method' => (string) ($in['method'] ?? ''), 'acc_name' => (string) ($in['acc_name'] ?? ''),
                                  'acc_number' => (string) ($in['acc_number'] ?? ''), 'save_wallet' => ($in['save_wallet'] ?? false) === true, 'use_saved' => ($in['use_saved'] ?? false) === true]);
        if (empty($out['ok'])) throw new DomainException((string) ($out['msg'] ?? 'This withdrawal could not be requested.'));
        if ((int) ($out['tx'] ?? 0) > 0) {
            try { $out['receipt'] = lrcQueueReceipt($uid, $email, (int) $out['tx'], ['kind' => 'withdraw', 'gross' => (string) ($out['amount'] ?? '')]); }
            catch (Throwable $e) { error_log('learnify web receipt: ' . $e->getMessage()); }
        }
        return $out + ['wallet' => self::wallet($uid)];
    }

    private static function cashHistory(int $uid): array
    {
        $q = getDB()->prepare('SELECT amount, type, description, created_at FROM waiz_cash_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 30');
        $q->execute([$uid]);
        return ['rows' => array_map(static fn($r) => ['wc' => ($r['type'] === 'debit' ? -1 : 1) * (float) $r['amount'], 'what' => (string) ($r['description'] ?: 'Waiz Cash'), 'at' => (string) $r['created_at']],
                                    $q->fetchAll(PDO::FETCH_ASSOC))];
    }
}

waizWebLearnifyBoot();
$learnifyEarn = new WaizWebLearnifyEarn();
return ['adapter' => new WaizWebLearnifyPlayer(), 'start' => true, 'name' => 'Learnify', 'earn' => $learnifyEarn,
        'dispatch' => static fn(int $player, string $action, array $in): array => WaizWebLearnifyController::dispatch($learnifyEarn, $player, $action, $in),
        'player' => static fn(int $player): array => WaizWebLearnifyController::player($player),
        'bot_token' => static function (): string {
            if ((!defined('LEARNIFY_BOT_TOKEN') || LEARNIFY_BOT_TOKEN === '') && (!defined('TELEGRAM_BOT_TOKEN') || TELEGRAM_BOT_TOKEN === '')) {
                @include_once dirname(__DIR__, 3) . '/learnify/protected/config.local.php';
            }
            return defined('LEARNIFY_BOT_TOKEN') && LEARNIFY_BOT_TOKEN !== '' ? (string) LEARNIFY_BOT_TOKEN : (defined('TELEGRAM_BOT_TOKEN') ? (string) TELEGRAM_BOT_TOKEN : '');
        }];

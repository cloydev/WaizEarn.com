<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use DomainException;
use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Db;
use Waiz\Promoters\Lib\Request;
use Waiz\Promoters\Lib\Response;

/**
 * The manager desk (owner, 2026-11-27): "a feature for managers only but i can select a manager … manager can Decline or
 * approved a withdrawal … only put a last 4 digit of the ref … selected manager can create his 4 digit pin … like a real
 * dashboard … manager only monitor users … manager earned 0.2 every $1 … in available balance … a total of withdrawal a
 * week … when he withdraw his own earnings … it will not record".
 *
 *  - Access: an active manager (Members::isManager) for whom the team ALSO switched the desk on (Dashboard › Promoters ›
 *    Members › Manager desk). Removing the manager role turns the desk off.
 *  - PIN: 4 digits the manager creates the first time (password_hash). 5 wrong PINs in a row lock the desk for 15
 *    minutes; the team can reset a PIN. An unlocked desk is a token (X-Desk-Token) the app keeps in memory only, one per
 *    manager, closed after 20 idle minutes (8 hours at most).
 *  - Withdrawals: open Learnify, Hearnify and Pald Earn requests that are paid by hand. Never listed: TON payouts (the
 *    system wallet sends those) and the requests of ANY manager (their own Telegram accounts). Paid needs the last 4
 *    digits of the transfer reference (stored as ****1234); Decline needs a reason and refunds as the dashboard does —
 *    both run through the dashboard's own settle function (ManagerDeskService, dashboard/services).
 *  - Earnings: a request this manager marks paid credits desk_pay_usd per US$1 (default $0.20) to their AVAILABLE
 *    balance, exactly once: pm_desk_actions (UNIQUE app + ref) claims the request before it is settled, and the ledger
 *    row's ref is desk:<app>:<ref>.
 *  - Players: read-only search and history (points, cash, withdrawals) in the three apps.
 *
 * Front controller: promoters/desk/index.php — it loads the platform services the decisions need.
 */
final class Desk
{
    public const HEADER = 'X-Desk-Token';
    public const APPS = ['waiz' => 'Learnify', 'hear' => 'Hearnify', 'pald' => 'Pald Earn'];
    private const IDLE = 1200;       // an unlocked desk locks itself after 20 minutes without a request
    private const LONGEST = 28800;   // and 8 hours after the PIN at the latest
    private const MAX_FAILS = 5;
    private const LOCKOUT = 900;
    private const WEAK = ['0123', '1234', '2345', '3456', '4567', '5678', '6789', '3210', '4321', '5432', '6543', '7654', '8765', '9876'];

    public static function run(): never
    {
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        try {
            Schema::ensure();
            $route = trim((string) ($_GET['r'] ?? ''), '/');
            $method = Request::method();
            if ($method !== 'GET') Request::assertSameOrigin();
            $in = $method === 'GET' ? $_GET : Request::json();
            Response::json(self::route($route, $method, $in));
        } catch (ApiError $e) {
            Response::error($e);
        } catch (DomainException $e) {
            Response::error(new ApiError('DESK_REFUSED', $e->getMessage(), 409));
        } catch (Throwable $e) {
            error_log('Promoters desk: ' . get_class($e) . ' ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            Response::error(new ApiError('SERVER_ERROR', 'Something went wrong. Please try again.', 500, true));
        }
    }

    public static function route(string $route, string $method, array $in): array
    {
        $m = Auth::require();
        $mid = (int) $m['id'];
        if (!Members::isDesk($m)) throw new ApiError('DESK_OFF', 'The manager desk is only for managers the Waiz Earn team selects.', 403);
        $post = static fn() => $method === 'POST' || throw new ApiError('METHOD_NOT_ALLOWED', 'Use POST.', 405);
        switch ($route) {
            case 'state': return self::state($m, self::tokenOk($m));
            case 'pin': $post(); self::limit('dpin:' . $mid, 8, 600); return self::setPin($m, (string) ($in['pin'] ?? ''), (string) ($in['confirm'] ?? ''));
            case 'unlock': $post(); self::limit('dunlock:' . $mid, 15, 600); return self::unlock($m, (string) ($in['pin'] ?? ''));
            case 'lock': $post(); Db::run('DELETE FROM pm_desk_sessions WHERE member_id = ?', [$mid]); return ['ok' => true];
        }
        if (!self::tokenOk($m, true)) throw new ApiError('DESK_PIN', 'The desk locked itself. Enter your PIN to continue.', 401);
        if (!class_exists('\ManagerDeskService')) throw new ApiError('SERVICE_UNAVAILABLE', 'The desk is not available right now.', 503, true);
        self::recover();
        $skip = self::managerTelegrams();
        switch ($route) {
            case 'summary': return self::summary($m, $skip);
            case 'queue': return \ManagerDeskService::queue((string) ($in['app'] ?? 'all'), self::text($in['q'] ?? '', 60), $skip) + ['pay_usd' => self::payUsd()];
            case 'reveal': $post(); self::limit('dreveal:' . $mid, 40, 600);
                $app = self::app($in['app'] ?? ''); $ref = self::ref($in['ref'] ?? '');
                $d = \ManagerDeskService::destination($app, $ref, $skip, 'manager:' . $mid);
                Log::event('manager:' . $mid, 'desk.reveal', $app . ':' . $ref);
                return $d;
            case 'decide': $post(); self::limit('ddecide:' . $mid, 20); return self::decide($m, $in, $skip);
            case 'users': self::limit('dusers:' . $mid, 40); return \ManagerDeskService::users((string) ($in['app'] ?? 'all'), self::text($in['q'] ?? '', 60));
            case 'user': self::limit('duser:' . $mid, 60); return \ManagerDeskService::user(self::app($in['app'] ?? ''), (int) ($in['id'] ?? 0));
            case 'log': return ['rows' => self::log($mid, 80)];
        }
        throw ApiError::notFound('That screen');
    }

    // ------------------------------------------------------------------ PIN and the desk token
    public static function state(array $m, bool $unlocked = false): array
    {
        $until = (string) ($m['desk_locked_until'] ?? '');
        $locked = $until !== '' && strtotime($until . ' UTC') > time();
        return ['pin_set' => (string) ($m['desk_pin'] ?? '') !== '', 'unlocked' => $unlocked, 'locked_until' => $locked ? $until : null,
            'retry_after' => $locked ? strtotime($until . ' UTC') - time() : 0, 'pay_usd' => self::payUsd(), 'apps' => self::APPS, 'idle' => self::IDLE];
    }

    private static function setPin(array $m, string $pin, string $confirm): array
    {
        if ((string) $m['desk_pin'] !== '') throw ApiError::conflict('Your PIN is already set. Enter it to open the desk.');
        self::checkPin($pin);
        if (!hash_equals($pin, $confirm)) throw ApiError::validation(['confirm' => 'The two PINs are not the same. Try again.']);
        $ok = Db::run("UPDATE pm_members SET desk_pin = ?, desk_fails = 0, desk_locked_until = NULL WHERE id = ? AND desk_pin = ''",
            [password_hash($pin, PASSWORD_DEFAULT), $m['id']])->rowCount() === 1;
        if (!$ok) throw ApiError::conflict('Your PIN is already set. Enter it to open the desk.');
        Log::event('member:' . $m['id'], 'desk.pin_set', 'member:' . $m['id']);
        return self::open(Members::byId((int) $m['id']));
    }

    private static function checkPin(string $pin): void
    {
        if (!preg_match('/^\d{4}$/D', $pin)) throw ApiError::validation(['pin' => 'Use exactly 4 digits.']);
        if (preg_match('/^(\d)\1{3}$/D', $pin) || in_array($pin, self::WEAK, true))
            throw ApiError::validation(['pin' => 'Too easy to guess. Avoid 4 of the same digit or a straight run like 1234.']);
    }

    private static function unlock(array $m, string $pin): array
    {
        $m = Members::byId((int) $m['id']) ?? throw ApiError::notFound('Your account');
        if ((string) $m['desk_pin'] === '') throw new ApiError('DESK_NO_PIN', 'Create your PIN first.', 409);
        $until = (string) ($m['desk_locked_until'] ?? '');
        $left = $until !== '' ? strtotime($until . ' UTC') - time() : 0;
        if ($left > 0) throw new ApiError('DESK_LOCKED_OUT', 'Too many wrong PINs. Try again in ' . max(1, (int) ceil($left / 60)) . ' min.', 429, false, [], ['retry_after' => $left]);
        if (!preg_match('/^\d{4}$/D', $pin) || !password_verify($pin, (string) $m['desk_pin'])) {
            Db::run('UPDATE pm_members SET desk_fails = desk_fails + 1 WHERE id = ?', [$m['id']]);
            $fails = (int) Db::value('SELECT desk_fails FROM pm_members WHERE id = ?', [$m['id']]);
            if ($fails >= self::MAX_FAILS) {
                Db::run('UPDATE pm_members SET desk_fails = 0, desk_locked_until = ? WHERE id = ?', [Day::utcPlus(self::LOCKOUT), $m['id']]);
                Db::run('DELETE FROM pm_desk_sessions WHERE member_id = ?', [$m['id']]);
                Log::event('member:' . $m['id'], 'desk.locked', 'member:' . $m['id']);
                throw new ApiError('DESK_LOCKED_OUT', 'Too many wrong PINs. The desk is locked for 15 minutes.', 429, false, [], ['retry_after' => self::LOCKOUT]);
            }
            throw new ApiError('DESK_WRONG_PIN', 'Wrong PIN. ' . (self::MAX_FAILS - $fails) . ' ' . (self::MAX_FAILS - $fails === 1 ? 'try' : 'tries') . ' left.', 401, false, [], ['left' => self::MAX_FAILS - $fails]);
        }
        if (password_needs_rehash((string) $m['desk_pin'], PASSWORD_DEFAULT)) Db::run('UPDATE pm_members SET desk_pin = ? WHERE id = ?', [password_hash($pin, PASSWORD_DEFAULT), $m['id']]);
        Db::run('UPDATE pm_members SET desk_fails = 0, desk_locked_until = NULL WHERE id = ?', [$m['id']]);
        return self::open($m);
    }

    /** One open desk per manager: unlocking on another phone closes the first. */
    private static function open(array $m): array
    {
        $token = bin2hex(random_bytes(32));
        Db::run('DELETE FROM pm_desk_sessions WHERE member_id = ? OR expires_at < UTC_TIMESTAMP()', [$m['id']]);
        Db::run('INSERT INTO pm_desk_sessions (token_hash, member_id, created_at, expires_at) VALUES (?, ?, UTC_TIMESTAMP(), ?)', [hash('sha256', $token), $m['id'], Day::utcPlus(self::IDLE)]);
        Log::event('member:' . $m['id'], 'desk.unlock', 'member:' . $m['id']);
        return ['token' => $token] + self::state(Members::byId((int) $m['id']) ?? $m, true);
    }

    private static function tokenOk(array $m, bool $touch = false): bool
    {
        $raw = Request::header(self::HEADER);
        if (!preg_match('/^[a-f0-9]{64}$/D', $raw)) return false;
        $hash = hash('sha256', $raw);
        $row = Db::one('SELECT member_id, created_at FROM pm_desk_sessions WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP()', [$hash]);
        if (!$row || (int) $row['member_id'] !== (int) $m['id']) return false;
        if (strtotime($row['created_at'] . ' UTC') < time() - self::LONGEST) { Db::run('DELETE FROM pm_desk_sessions WHERE token_hash = ?', [$hash]); return false; }
        if ($touch) Db::run('UPDATE pm_desk_sessions SET expires_at = ? WHERE token_hash = ?', [Day::utcPlus(self::IDLE), $hash]);
        return true;
    }

    // ------------------------------------------------------------------ the decision
    private static function decide(array $m, array $in, array $skip): array
    {
        $mid = (int) $m['id'];
        $app = self::app($in['app'] ?? '');
        $ref = self::ref($in['ref'] ?? '');
        $action = (string) ($in['action'] ?? '');
        if (!in_array($action, ['paid', 'declined'], true)) throw ApiError::validation(['action' => 'Choose Paid or Decline.']);
        $last4 = preg_replace('/\D+/', '', (string) ($in['last4'] ?? '')) ?? '';
        $note = self::text($in['note'] ?? '', 200);
        if ($action === 'paid' && !preg_match('/^\d{4}$/D', $last4)) throw ApiError::validation(['last4' => 'Enter the last 4 digits of the transfer reference.']);
        if ($action === 'declined' && mb_strlen($note) < 5) throw ApiError::validation(['note' => 'Write the reason (at least 5 characters) — the player reads it.']);
        // The request exactly as the desk may see it: open, paid by hand, not a manager's own (else DomainException).
        $item = \ManagerDeskService::item($app, $ref, $skip);
        if ($action === 'declined' && !\ManagerDeskService::canDecline($app, $item))
            throw new ApiError('DESK_REFUSED', 'Pald Earn already approved this payout, so it can only be paid now. Ask the Waiz Earn team if it must be stopped.', 409);
        $usd = Cash::micro((float) $item['usd']);
        try {
            Db::run("INSERT INTO pm_desk_actions (member_id, app, ref, action, state, user_id, telegram_id, user_name, method, amount, currency, usd_micro, earn_micro, ref4, note, created_at)
                     VALUES (?, ?, ?, ?, 'working', ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, UTC_TIMESTAMP())",
                [$mid, $app, $ref, $action, (int) $item['user_id'], (int) $item['telegram_id'], mb_substr((string) $item['user'], 0, 80), mb_substr((string) $item['method'], 0, 40),
                    round((float) $item['amount'], 2), mb_substr((string) $item['currency'], 0, 8), $usd, $action === 'paid' ? $last4 : '', $note]);
        } catch (Throwable $e) {
            if (Db::isDuplicate($e)) throw ApiError::conflict('This withdrawal is already being settled. Refresh the list.');
            throw $e;
        }
        $claim = (int) Db::value('SELECT id FROM pm_desk_actions WHERE app = ? AND ref = ?', [$app, $ref]);
        $release = static fn() => Db::run("DELETE FROM pm_desk_actions WHERE id = ? AND state = 'working'", [$claim]);
        $payRef = $action === 'paid' ? \ManagerDeskService::reference($app, $item, $last4) : '';
        try {
            $res = \ManagerDeskService::settle($app, $item, $action, $payRef, $note, 'manager:' . $mid);
        } catch (Throwable $e) {
            // Nothing is half-done here: each app's settle function rolls its own transaction back. The claim goes, so the
            // request can be settled again — unless the app already shows it settled (recover() finishes those).
            $now = \ManagerDeskService::status($app, $ref);
            if ($now['bucket'] === 'open') $release();
            if ($e instanceof DomainException) throw new ApiError('DESK_REFUSED', $e->getMessage(), 409);
            throw $e;
        }
        if (empty($res['ok']) || empty($res['by_us'])) {
            $release();
            throw new ApiError('DESK_REFUSED', (string) ($res['message'] ?? 'This withdrawal could not be settled.'), 409);
        }
        $earn = $action === 'paid' ? self::finish($claim) : 0;
        if ($action !== 'paid') Db::run("UPDATE pm_desk_actions SET state = 'done', done_at = UTC_TIMESTAMP() WHERE id = ?", [$claim]);
        Log::event('manager:' . $mid, 'desk.' . $action, $app . ':' . $ref, ['usd' => Cash::usd($usd), 'earn' => Cash::usd($earn)]);
        return ['ok' => true, 'action' => $action, 'earn_micro' => $earn, 'message' => (string) ($res['message'] ?? ''), 'balances' => Ledger::balances($mid)];
    }

    /** Close a paid claim and credit its earnings once (pm_ledger UNIQUE ref). Returns the credited micro-USD. */
    private static function finish(int $claim): int
    {
        $a = Db::one('SELECT * FROM pm_desk_actions WHERE id = ?', [$claim]);
        if (!$a) return 0;
        $earn = (int) round((int) $a['usd_micro'] * self::payUsd());
        if ($earn > 0) Ledger::credit((int) $a['member_id'], 'desk', 'desk:' . $a['app'] . ':' . $a['ref'], $earn, 0,
            'Manager desk · paid ' . (self::APPS[$a['app']] ?? $a['app']) . ' withdrawal of ' . trim($a['user_name']) . ' ($' . number_format(Cash::usd((int) $a['usd_micro']), 2) . ')');
        Db::run("UPDATE pm_desk_actions SET state = 'done', earn_micro = ?, done_at = UTC_TIMESTAMP() WHERE id = ?", [$earn, $claim]);
        return $earn;
    }

    /**
     * A claim still 'working' two minutes later (the request ended mid-way): still open in its app → the claim goes; paid
     * with this desk's reference → finished and credited once; settled any other way → closed without earnings.
     */
    private static function recover(): void
    {
        try {
            foreach (Db::all("SELECT * FROM pm_desk_actions WHERE state = 'working' AND created_at < UTC_TIMESTAMP() - INTERVAL 2 MINUTE ORDER BY id LIMIT 5") as $a) {
                $now = \ManagerDeskService::status((string) $a['app'], (string) $a['ref']);
                if ($now['bucket'] === 'open' || $now['bucket'] === 'gone') { Db::run("DELETE FROM pm_desk_actions WHERE id = ? AND state = 'working'", [$a['id']]); continue; }
                $ours = $a['action'] === 'paid' && $now['bucket'] === 'paid' && $a['ref4'] !== '' && str_starts_with((string) $now['ref'], '****' . $a['ref4']);
                if ($ours) { self::finish((int) $a['id']); continue; }
                $declined = $a['action'] === 'declined' && $now['bucket'] === 'declined';
                Db::run("UPDATE pm_desk_actions SET state = ?, done_at = UTC_TIMESTAMP() WHERE id = ? AND state = 'working'", [$declined ? 'done' : 'other', $a['id']]);
            }
        } catch (Throwable $e) { error_log('Promoters desk recover: ' . $e->getMessage()); }
    }

    // ------------------------------------------------------------------ numbers
    private static function summary(array $m, array $skip): array
    {
        $mid = (int) $m['id'];
        [$from, $to] = Day::weekRange();
        [$fromUtc] = Day::utcRange($from);
        [, $toUtc] = Day::utcRange($to);
        $me = Db::one("SELECT COUNT(*) AS n, COALESCE(SUM(usd_micro), 0) AS usd, COALESCE(SUM(earn_micro), 0) AS earn FROM pm_desk_actions
                       WHERE member_id = ? AND action = 'paid' AND state = 'done' AND done_at >= ? AND done_at < ?", [$mid, $fromUtc, $toUtc]) ?? [];
        $declined = (int) Db::value("SELECT COUNT(*) FROM pm_desk_actions WHERE member_id = ? AND action = 'declined' AND state = 'done' AND done_at >= ? AND done_at < ?", [$mid, $fromUtc, $toUtc]);
        $all = Db::one("SELECT COUNT(*) AS n, COALESCE(SUM(earn_micro), 0) AS earn FROM pm_desk_actions WHERE member_id = ? AND action = 'paid' AND state = 'done'", [$mid]) ?? [];
        return ['week' => ['from' => $from, 'to' => $to] + \ManagerDeskService::week($from, $to, $skip),
            'open' => \ManagerDeskService::openTotals($skip),
            'me' => ['paid' => (int) ($me['n'] ?? 0), 'paid_usd_micro' => (int) ($me['usd'] ?? 0), 'earn_micro' => (int) ($me['earn'] ?? 0), 'declined' => $declined,
                'paid_all' => (int) ($all['n'] ?? 0), 'earn_all_micro' => (int) ($all['earn'] ?? 0)],
            'balances' => Ledger::balances($mid), 'pay_usd' => self::payUsd()];
    }

    public static function log(int $memberId, int $limit = 80): array
    {
        return array_map(static fn(array $r): array => ['app' => $r['app'], 'ref' => $r['ref'], 'action' => $r['action'], 'user' => $r['user_name'], 'method' => $r['method'],
            'amount' => (float) $r['amount'], 'currency' => $r['currency'], 'usd_micro' => (int) $r['usd_micro'], 'earn_micro' => (int) $r['earn_micro'],
            'ref4' => $r['ref4'], 'note' => $r['note'], 'at' => $r['done_at'] ?: $r['created_at'], 'member_id' => (int) $r['member_id']],
            Db::all("SELECT * FROM pm_desk_actions WHERE member_id = ? AND state = 'done' ORDER BY id DESC LIMIT " . max(1, min(200, $limit)), [$memberId]));
    }

    /** US$ earned per US$1 a manager pays out (Settings › desk_pay_usd). */
    public static function payUsd(): float { return (float) Cfg::get('desk_pay_usd'); }

    /** Every manager's Telegram account (Telegram id => true): their own withdrawals never reach a desk or its totals. */
    public static function managerTelegrams(): array
    {
        $out = [];
        foreach (Db::all('SELECT telegram_id FROM pm_members WHERE manager = 1 OR desk = 1') as $r) $out[(int) $r['telegram_id']] = true;
        return $out;
    }

    // ------------------------------------------------------------------ the team (Dashboard › Promoters)
    public static function setAccess(int $memberId, bool $on, bool $notify, string $actor): array
    {
        $m = Members::byId($memberId) ?? throw ApiError::notFound('That member');
        $was = (int) ($m['desk'] ?? 0) === 1;
        if ($on) {
            if (!Members::isManager($m)) throw ApiError::conflict('Only an active manager can use the desk. Make them a manager first.');
            Db::run('UPDATE pm_members SET desk_since = IF(desk = 1 AND desk_since IS NOT NULL, desk_since, UTC_TIMESTAMP()), desk = 1, desk_by = ? WHERE id = ?', [mb_substr($actor, 0, 64), $memberId]);
            if (!$was && $notify) Bot::notify(Members::byId($memberId), 'desk_on', ['rate' => '$' . number_format(self::payUsd(), 2)]);
            if (!$was) Log::event($actor, 'desk.on', 'member:' . $memberId);
        } else {
            Db::run('UPDATE pm_members SET desk = 0, desk_since = NULL WHERE id = ?', [$memberId]);
            Db::run('DELETE FROM pm_desk_sessions WHERE member_id = ?', [$memberId]);
            if ($was) Log::event($actor, 'desk.off', 'member:' . $memberId);
        }
        return ['ok' => true, 'desk' => self::adminView(Members::byId($memberId) ?? $m)];
    }

    public static function resetPin(int $memberId, string $actor): array
    {
        $m = Members::byId($memberId) ?? throw ApiError::notFound('That member');
        Db::run("UPDATE pm_members SET desk_pin = '', desk_fails = 0, desk_locked_until = NULL WHERE id = ?", [$memberId]);
        Db::run('DELETE FROM pm_desk_sessions WHERE member_id = ?', [$memberId]);
        Log::event($actor, 'desk.pin_reset', 'member:' . $memberId);
        return ['ok' => true, 'desk' => self::adminView(Members::byId($memberId) ?? $m)];
    }

    /** What the member drawer shows. Never the PIN or its hash. */
    public static function adminView(array $m): array
    {
        $s = Db::one("SELECT COALESCE(SUM(action = 'paid'), 0) AS paid, COALESCE(SUM(action = 'declined'), 0) AS declined, COALESCE(SUM(IF(action = 'paid', usd_micro, 0)), 0) AS usd,
                             COALESCE(SUM(earn_micro), 0) AS earn, MAX(done_at) AS last FROM pm_desk_actions WHERE member_id = ? AND state = 'done'", [$m['id']]) ?? [];
        $until = (string) ($m['desk_locked_until'] ?? '');
        return ['on' => (int) ($m['desk'] ?? 0) === 1, 'allowed' => Members::isDesk($m), 'since' => $m['desk_since'] ?? null, 'pin_set' => (string) ($m['desk_pin'] ?? '') !== '',
            'locked_until' => $until !== '' && strtotime($until . ' UTC') > time() ? $until : null, 'paid' => (int) ($s['paid'] ?? 0), 'declined' => (int) ($s['declined'] ?? 0),
            'paid_usd_micro' => (int) ($s['usd'] ?? 0), 'earn_micro' => (int) ($s['earn'] ?? 0), 'last' => $s['last'] ?? null];
    }

    /** Every desk decision, newest first (one manager, or all of them). */
    public static function adminLog(int $memberId = 0, int $limit = 200): array
    {
        $where = $memberId > 0 ? 'a.member_id = ? AND ' : '';
        $rows = Db::all("SELECT a.*, m.first_name, m.last_name, m.tg_username FROM pm_desk_actions a LEFT JOIN pm_members m ON m.id = a.member_id
                         WHERE {$where}a.state IN ('done','other') ORDER BY a.id DESC LIMIT " . max(1, min(500, $limit)), $memberId > 0 ? [$memberId] : []);
        return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'member_id' => (int) $r['member_id'],
            'manager' => trim($r['first_name'] . ' ' . $r['last_name']) ?: ($r['tg_username'] ? '@' . $r['tg_username'] : 'Member #' . $r['member_id']),
            'app' => $r['app'], 'app_name' => self::APPS[$r['app']] ?? $r['app'], 'ref' => $r['ref'], 'action' => $r['state'] === 'other' ? 'other' : $r['action'],
            'user' => $r['user_name'], 'telegram_id' => (string) $r['telegram_id'], 'method' => $r['method'], 'amount' => (float) $r['amount'], 'currency' => $r['currency'],
            'usd_micro' => (int) $r['usd_micro'], 'earn_micro' => (int) $r['earn_micro'], 'ref4' => $r['ref4'], 'note' => $r['note'], 'at' => $r['done_at'] ?: $r['created_at']], $rows);
    }

    // ------------------------------------------------------------------ input
    private static function app(mixed $v): string
    {
        $v = (string) $v;
        if (!isset(self::APPS[$v])) throw ApiError::validation(['app' => 'Choose Learnify, Hearnify or Pald Earn.']);
        return $v;
    }

    private static function ref(mixed $v): string
    {
        $v = trim((string) $v);
        if (!preg_match('/^[A-Za-z0-9-]{1,64}$/D', $v)) throw ApiError::validation(['ref' => 'That withdrawal was not found.']);
        return $v;
    }

    private static function text(mixed $v, int $max): string
    {
        return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+|\s+/u', ' ', (string) $v) ?? ''), 0, $max);
    }

    private static function limit(string $bucket, int $n, int $window = 60): void
    {
        require_once WAIZ_ROOT . '/shared/ratelimit.php';
        if (!waizRateLimitHit('pm:' . $bucket, $n, $window)) throw new ApiError('RATE_LIMITED', 'Too many requests. Wait a moment.', 429, true, [], ['retry_after' => $window]);
    }
}

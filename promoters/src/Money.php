<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Crypto;
use Waiz\Promoters\Lib\Db;

/**
 * The money journal (pm_ledger), in USD micro-units. Every credit carries a unique `ref`, so a retried job or a double
 * click can never pay twice. States: hold (released to available on release_at), available, void (reversed before it
 * was released). A payout debits the available balance with a negative row; a returned payout credits it back.
 *
 *   total earned = credits (ads, clip, mission, legacy, adjust, desk) not void — desk: withdrawals a manager paid (Desk)
 *   available    = sum of state 'available'          hold = sum of state 'hold'
 *   withdrawn    = paid payouts                       in payout = scheduled / review / processing payouts
 */
final class Ledger
{
    public const EARN_KINDS = ['ads', 'clip', 'mission', 'legacy', 'adjust', 'desk'];

    /** Add one row; false when the ref already exists (already paid). */
    public static function add(int $memberId, string $kind, string $ref, int $micro, string $state, ?string $releaseAt = null, string $note = ''): bool
    {
        if ($micro === 0) return false;
        return Db::run('INSERT IGNORE INTO pm_ledger (member_id, kind, ref, amount_micro, state, release_at, note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [$memberId, $kind, mb_substr($ref, 0, 96), $micro, $state, $releaseAt, mb_substr($note, 0, 255)])->rowCount() === 1;
    }

    /** A credit that waits $holdDays before it can be withdrawn (0 = available now). */
    public static function credit(int $memberId, string $kind, string $ref, int $micro, int $holdDays, string $note = ''): bool
    {
        if ($micro <= 0) return false;
        return $holdDays > 0
            ? self::add($memberId, $kind, $ref, $micro, 'hold', Day::utcPlus($holdDays * 86400), $note)
            : self::add($memberId, $kind, $ref, $micro, 'available', null, $note);
    }

    public static function balances(int $memberId): array
    {
        $r = Db::one("SELECT COALESCE(SUM(CASE WHEN state = 'available' THEN amount_micro END), 0) AS available,
                             COALESCE(SUM(CASE WHEN state = 'hold' THEN amount_micro END), 0) AS hold,
                             COALESCE(SUM(CASE WHEN state <> 'void' AND kind IN ('ads','clip','mission','legacy','adjust','desk') THEN amount_micro END), 0) AS earned,
                             MIN(CASE WHEN state = 'hold' THEN release_at END) AS next_release
                        FROM pm_ledger WHERE member_id = ?", [$memberId]) ?? [];
        $p = Db::one("SELECT COALESCE(SUM(CASE WHEN status = 'paid' THEN amount_micro END), 0) AS paid,
                             COALESCE(SUM(CASE WHEN status IN ('scheduled','review','processing') THEN amount_micro END), 0) AS open
                        FROM pm_payouts WHERE member_id = ?", [$memberId]) ?? [];
        return ['available' => (int) $r['available'], 'hold' => (int) $r['hold'], 'earned' => (int) $r['earned'],
            'withdrawn' => (int) $p['paid'], 'in_payout' => (int) $p['open'], 'next_release' => $r['next_release'] ?? null];
    }

    /** Hold → available for everything due (worker). */
    public static function releaseDue(): int
    {
        return Db::run("UPDATE pm_ledger SET state = 'available' WHERE state = 'hold' AND release_at <= UTC_TIMESTAMP() LIMIT 5000")->rowCount();
    }

    /** Reverse a credit that is still on hold (fraud found during the hold). */
    public static function void(string $ref, string $actor, string $why): bool
    {
        $ok = Db::run("UPDATE pm_ledger SET state = 'void', note = LEFT(CONCAT(note, ' · void: ', ?), 255) WHERE ref = ? AND state = 'hold'", [$why, $ref])->rowCount() === 1;
        if ($ok) Log::event($actor, 'ledger.void', $ref, ['why' => $why]);
        return $ok;
    }

    public static function history(int $memberId, int $limit = 40): array
    {
        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'kind' => $r['kind'], 'amount_micro' => (int) $r['amount_micro'], 'state' => $r['state'],
            'release_at' => $r['release_at'], 'note' => $r['note'], 'at' => $r['created_at'],
        ], Db::all('SELECT id, kind, amount_micro, state, release_at, note, created_at FROM pm_ledger WHERE member_id = ? ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)), [$memberId]));
    }
}

/** Payout wallets, the twice-monthly automatic withdrawal and the manager's payout desk. */
final class Payouts
{
    public const METHODS = [
        'paypal' => ['label' => 'PayPal', 'field' => 'email'],
        'gcash'  => ['label' => 'GCash', 'field' => 'mobile'],
        'maya'   => ['label' => 'Maya', 'field' => 'mobile'],
        'ton'    => ['label' => 'USDT on TON', 'field' => 'address'],
    ];

    // ------------------------------------------------------------------ wallet
    public static function wallet(int $memberId): ?array
    {
        $w = Db::one('SELECT method, account_mask, account_name, changed_at FROM pm_wallets WHERE member_id = ?', [$memberId]);
        return $w ? ['method' => $w['method'], 'label' => self::METHODS[$w['method']]['label'] ?? $w['method'], 'mask' => $w['account_mask'],
            'name' => $w['account_name'], 'changed_at' => $w['changed_at']] : null;
    }

    /** Validate, encrypt and save the member's payout method. */
    public static function saveWallet(array $member, string $method, string $account, string $name): array
    {
        if (!in_array($method, (array) Cfg::get('methods'), true) || !isset(self::METHODS[$method])) throw ApiError::validation(['method' => 'Choose a payout method.']);
        [$value, $mask] = self::normalize($method, $account);
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($method !== 'ton' && (mb_strlen($name) < 2 || mb_strlen($name) > 80)) throw ApiError::validation(['name' => 'Enter the account name exactly as the wallet shows it.']);
        $fp = self::fingerprint($method, $value);
        Db::run('INSERT INTO pm_wallets (member_id, method, account_enc, account_mask, account_name, account_fp, changed_at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE method = VALUES(method), account_enc = VALUES(account_enc), account_mask = VALUES(account_mask),
                 account_name = VALUES(account_name), account_fp = VALUES(account_fp), changed_at = VALUES(changed_at)',
            [(int) $member['id'], $method, self::seal($value), $mask, $method === 'ton' ? '' : mb_substr($name, 0, 80), $fp]);
        Log::event('member:' . $member['id'], 'wallet.save', 'member:' . $member['id'], ['method' => $method, 'mask' => $mask]);
        return self::wallet((int) $member['id']) ?? [];
    }

    /** [stored value, masked display] or a field error. */
    public static function normalize(string $method, string $account): array
    {
        $a = trim($account);
        if ($method === 'paypal') {
            $a = strtolower($a);
            if (strlen($a) > 120 || !filter_var($a, FILTER_VALIDATE_EMAIL)) throw ApiError::validation(['account' => 'Enter your PayPal email address.']);
            [$user, $host] = explode('@', $a, 2);
            return [$a, mb_substr($user, 0, 2) . str_repeat('•', max(2, min(6, strlen($user) - 2))) . '@' . $host];
        }
        if ($method === 'gcash' || $method === 'maya') {
            $d = preg_replace('/\D+/', '', $a) ?? '';
            if (str_starts_with($d, '63') && strlen($d) === 12) $d = '0' . substr($d, 2);
            if (strlen($d) === 10 && $d[0] === '9') $d = '0' . $d;
            if (!preg_match('/^09\d{9}$/D', $d)) throw ApiError::validation(['account' => 'Enter your 11-digit mobile number (09XX XXX XXXX).']);
            return [$d, substr($d, 0, 4) . ' ••• ' . substr($d, -4)];
        }
        if ($method === 'ton') return [self::tonAddress($a), mb_substr($a, 0, 6) . '…' . mb_substr($a, -6)];
        throw ApiError::validation(['method' => 'Choose a payout method.']);
    }

    /** A user-friendly (EQ…/UQ…) or raw (0:…) mainnet basechain TON address with a valid checksum. */
    public static function tonAddress(string $v): string
    {
        $v = trim($v);
        if (preg_match('/^0:[a-fA-F0-9]{64}$/D', $v)) return strtolower($v);
        $raw = base64_decode(strtr($v, '-_', '+/'), true);
        if (!$raw || strlen($raw) !== 36) throw ApiError::validation(['account' => 'Enter a valid TON wallet address.']);
        if (ord($raw[0]) & 0x80) throw ApiError::validation(['account' => 'That is a testnet address. Use your mainnet TON address.']);
        if (!in_array(ord($raw[0]) & 0x7f, [0x11, 0x51], true) || ord($raw[1]) !== 0) throw ApiError::validation(['account' => 'Use a TON wallet address on the basechain.']);
        $crc = 0;
        for ($i = 0; $i < 34; $i++) { $crc ^= ord($raw[$i]) << 8; for ($j = 0; $j < 8; $j++) $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xffff : ($crc << 1) & 0xffff; }
        if (substr($raw, 34) !== pack('n', $crc)) throw ApiError::validation(['account' => 'That TON address has a typo (checksum error).']);
        return $v;
    }

    private static function fingerprint(string $method, string $value): string
    {
        $norm = $method === 'ton' ? (preg_match('/^0:/', $value) ? $value : '0:' . bin2hex(substr((string) base64_decode(strtr($value, '-_', '+/'), true), 2, 32))) : $value;
        return hash_hmac('sha256', $method . '|' . $norm, 'pm-wallet|' . (string) \Waiz\Promoters\Lib\Config::get('webhook_secret', 'pm'));
    }

    private static function seal(string $plain): string
    {
        try { if (Crypto::ready()) return Crypto::encrypt($plain, 'pm-wallet'); } catch (Throwable $e) { error_log('Promoters wallet seal: ' . $e->getMessage()); }
        return 'plain:' . base64_encode($plain);
    }

    public static function unseal(string $enc): string
    {
        if (str_starts_with($enc, 'plain:')) return (string) base64_decode(substr($enc, 6), true);
        try { return Crypto::decrypt($enc, 'pm-wallet'); } catch (Throwable $e) { return ''; }
    }

    // ------------------------------------------------------------------ schedule (what the app shows)
    public static function schedule(int $memberId, int $available): array
    {
        $c = Day::cycle();
        $min = Cash::micro((float) Cfg::get('min_payout_usd'));
        return ['period_start' => $c['start'], 'period_end' => $c['end'], 'run' => $c['run'], 'arrive' => $c['arrive'], 'min_micro' => $min,
            'progress' => $min > 0 ? min(1, max(0, $available / $min)) : 1, 'ready' => $available >= $min, 'wallet' => self::wallet($memberId) !== null,
            'business_days' => (int) Cfg::get('business_days')];
    }

    public static function memberPayouts(int $memberId, int $limit = 20): array
    {
        return array_map(static fn(array $p): array => ['id' => (int) $p['id'], 'cycle' => $p['cycle'], 'amount_micro' => (int) $p['amount_micro'],
            'method' => $p['method'], 'mask' => $p['account_mask'], 'status' => $p['status'], 'due_by' => $p['due_by'], 'created_at' => $p['created_at'],
            'paid_at' => $p['paid_at'], 'reference' => $p['status'] === 'paid' ? $p['reference'] : ''],
            Db::all('SELECT * FROM pm_payouts WHERE member_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)), [$memberId]));
    }

    // ------------------------------------------------------------------ the automatic cycle
    /**
     * On the 16th (cycle 1–15) and the 1st (cycle 16–end), each member whose AVAILABLE balance reached the minimum and
     * who saved a wallet gets one payout for the whole available balance. Idempotent per member and cycle; a missed run
     * date catches up. Below the minimum, the balance simply carries on to the next cycle.
     */
    public static function runCycle(?string $today = null, string $actor = 'system', bool $force = false): array
    {
        $today ??= Day::today();
        $c = Day::lastEndedCycle($today);
        $done = (array) Cfg::state('cycles_done', []);
        if (!$force && in_array($c['key'], $done, true)) return ['cycle' => $c['key'], 'skipped' => 'done'];
        $min = Cash::micro((float) Cfg::get('min_payout_usd'));
        $reviewHours = (int) Cfg::get('wallet_review_hours');
        $made = 0; $noWallet = 0; $flagged = 0;
        foreach (Db::all("SELECT member_id, SUM(amount_micro) AS a FROM pm_ledger WHERE state = 'available' GROUP BY member_id HAVING a >= ?", [$min]) as $row) {
            $mid = (int) $row['member_id'];
            $w = Db::one('SELECT * FROM pm_wallets WHERE member_id = ?', [$mid]);
            $member = Members::byId($mid);
            if (!$member || $member['status'] !== 'active') continue;
            if (!$w) {
                $noWallet++;
                Bot::notify($member, 'need_wallet', ['amount' => Cash::usd((int) $row['a'])], 'need_wallet:' . $c['key']);
                continue;
            }
            $payout = Db::transaction(static function () use ($mid, $c, $w, $min, $reviewHours): ?array {
                Db::one('SELECT id FROM pm_members WHERE id = ? FOR UPDATE', [$mid]);
                if (Db::one('SELECT id FROM pm_payouts WHERE member_id = ? AND cycle = ?', [$mid, $c['key']])) return null;
                $avail = (int) Db::value("SELECT COALESCE(SUM(amount_micro), 0) FROM pm_ledger WHERE member_id = ? AND state = 'available'", [$mid]);
                if ($avail < $min) return null;
                $flags = [];
                if ($reviewHours > 0 && strtotime($w['changed_at'] . ' UTC') > time() - $reviewHours * 3600) $flags[] = 'wallet_changed';
                if ($w['account_fp'] !== '' && Db::value('SELECT member_id FROM pm_wallets WHERE account_fp = ? AND member_id <> ? LIMIT 1', [$w['account_fp'], $mid])) $flags[] = 'shared_wallet';
                $status = $flags ? 'review' : 'scheduled';
                $id = (int) Db::insert('pm_payouts', ['member_id' => $mid, 'cycle' => $c['key'], 'amount_micro' => $avail, 'method' => $w['method'],
                    'account_enc' => $w['account_enc'], 'account_mask' => $w['account_mask'], 'account_name' => $w['account_name'], 'status' => $status,
                    'flags' => implode(',', $flags), 'due_by' => $c['arrive'], 'created_at' => Day::utcNow()]);
                Ledger::add($mid, 'payout', 'payout:' . $id, -$avail, 'available', null, 'Payout ' . $c['start'] . '–' . $c['end']);
                return ['id' => $id, 'amount' => $avail, 'status' => $status];
            });
            if ($payout) {
                $made++;
                if ($payout['status'] === 'review') $flagged++;
                Bot::notify($member, 'payout_scheduled', ['amount' => Cash::usd($payout['amount']), 'arrive' => $c['arrive'], 'method' => self::METHODS[$w['method']]['label'] ?? $w['method']]);
            }
        }
        if (!in_array($c['key'], $done, true)) { $done[] = $c['key']; Cfg::setState('cycles_done', array_slice($done, -48)); }
        Log::event($actor, 'payouts.cycle', $c['key'], ['made' => $made, 'no_wallet' => $noWallet, 'flagged' => $flagged]);
        return ['cycle' => $c['key'], 'made' => $made, 'no_wallet' => $noWallet, 'flagged' => $flagged];
    }

    // ------------------------------------------------------------------ the manager's desk
    public static function adminList(string $status = 'open', int $limit = 100): array
    {
        $where = match ($status) {
            'open' => "p.status IN ('scheduled','review','processing')",
            'paid' => "p.status = 'paid'",
            'returned' => "p.status = 'returned'",
            default => '1=1',
        };
        $rows = Db::all("SELECT p.*, m.first_name, m.last_name, m.tg_username, m.telegram_id, m.tiktok_handle, m.agent_handle
                           FROM pm_payouts p JOIN pm_members m ON m.id = p.member_id WHERE $where ORDER BY p.status = 'review' DESC, p.due_by ASC, p.id ASC LIMIT " . max(1, min(500, $limit)));
        return array_map(static fn(array $p): array => [
            'id' => (int) $p['id'], 'member_id' => (int) $p['member_id'], 'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'tg_username' => $p['tg_username'],
            'telegram_id' => (string) $p['telegram_id'], 'tiktok' => $p['tiktok_handle'], 'cycle' => $p['cycle'], 'amount_micro' => (int) $p['amount_micro'],
            'php' => round(Cash::usd((int) $p['amount_micro']) / Cash::usdPerPhp(), 2), 'method' => $p['method'], 'mask' => $p['account_mask'],
            'account' => self::unseal((string) $p['account_enc']), 'account_name' => $p['account_name'], 'status' => $p['status'],
            'flags' => $p['flags'] === '' ? [] : explode(',', $p['flags']), 'due_by' => $p['due_by'], 'created_at' => $p['created_at'],
            'paid_at' => $p['paid_at'], 'reference' => $p['reference'], 'note' => $p['note'], 'handled_by' => $p['handled_by'],
        ], $rows);
    }

    /** paid (with the transfer reference), processing, or returned (the amount goes back to the member's available balance). */
    public static function adminMark(int $id, string $status, string $reference, string $note, string $actor): array
    {
        if (!in_array($status, ['processing', 'paid', 'returned'], true)) throw ApiError::validation(['status' => 'Choose paid, processing or returned.']);
        $reference = mb_substr(trim($reference), 0, 160);
        if ($status === 'paid' && $reference === '') throw ApiError::validation(['reference' => 'Enter the transfer reference (transaction ID or hash).']);
        $p = Db::transaction(static function () use ($id, $status, $reference, $note, $actor): array {
            $p = Db::one('SELECT * FROM pm_payouts WHERE id = ? FOR UPDATE', [$id]);
            if (!$p) throw ApiError::notFound('That payout');
            if (in_array($p['status'], ['paid', 'returned'], true)) throw ApiError::conflict('This payout is already ' . $p['status'] . '.');
            Db::run('UPDATE pm_payouts SET status = ?, reference = ?, note = ?, handled_by = ?, paid_at = IF(? = \'paid\', UTC_TIMESTAMP(), paid_at) WHERE id = ?',
                [$status, $reference !== '' ? $reference : $p['reference'], mb_substr($note, 0, 255), mb_substr($actor, 0, 64), $status, $id]);
            if ($status === 'returned') Ledger::add((int) $p['member_id'], 'payout_ret', 'return:' . $id, (int) $p['amount_micro'], 'available', null, 'Payout returned' . ($note !== '' ? ': ' . $note : ''));
            return $p;
        });
        Log::event($actor, 'payout.' . $status, 'payout:' . $id, ['reference' => $reference, 'note' => $note]);
        $member = Members::byId((int) $p['member_id']);
        if ($member && $status === 'paid') Bot::notify($member, 'payout_paid', ['amount' => Cash::usd((int) $p['amount_micro']), 'method' => self::METHODS[$p['method']]['label'] ?? $p['method'], 'reference' => $reference]);
        if ($member && $status === 'returned') Bot::notify($member, 'payout_returned', ['amount' => Cash::usd((int) $p['amount_micro']), 'note' => $note]);
        return ['ok' => true];
    }

}

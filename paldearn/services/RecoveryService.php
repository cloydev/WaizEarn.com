<?php
declare(strict_types=1);
namespace PaldEarn;
/**
 * Pald Earn's side of receipt emails + account recovery (owner, 2026-11-28). Shared rules and the code flow:
 * shared/account-recovery.php. Everything here reads and writes Pald Earn's own database.
 *
 * Restoring: the OLD player row takes the new Telegram id (pe_users.tg_id is UNIQUE; IdentityService::open signs in
 * by it) and the new Telegram name and photo. Every asset the fresh player holds (Points, Iron, Gold, Blue, Obsidian)
 * moves through LedgerService::post — a balanced double entry per asset with its own business key, so a repeat can
 * never move it twice and LedgerService::reconcile stays exact. Legacy points, the referral remainder, saved payout
 * destinations and the Obsidian TON wallet move too (a TON address left on the closed player would trip the
 * "shared address" payout hold). The fresh player closes: tg_id = -id, status merged, sessions removed, excluded from
 * competitions.
 *
 * Cash-outs: RecoveryService::needEmail() runs before a withdrawal quote / redeem / legacy withdrawal changes anything;
 * afterCashout() queues the receipt of the request that was saved.
 */

require_once dirname(__DIR__, 2) . '/shared/account-recovery.php';

final class RecoveryService implements \WzrAdapter
{
    public function app(): string { return 'paldearn'; }

    private const DEMO_TG = 777000111;

    private static function ts($v): int { $t = $v ? strtotime((string) $v . ' UTC') : false; return $t ? (int) $t : 0; }

    /** What the player reads: Points / Iron whole, Gold in thousandths, Blue in millionths, Obsidian per 10,000,000 units. */
    private static function label(string $asset): string
    {
        return ['points' => 'Points', 'iron' => 'Iron', 'gold' => 'Gold', 'blue' => 'Blue', 'obsidian' => 'Obsidian'][$asset] ?? ucfirst($asset);
    }

    private static function text(string $asset, int $n): string
    {
        $trim = static fn(string $s): string => str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
        return match ($asset) {
            'gold' => $trim(number_format($n / 1000, 3)),
            'blue' => $trim(number_format($n / 1000000, 2)),
            'obsidian' => $trim(number_format($n / 10000000, 4)),
            default => number_format($n),
        };
    }

    public function account(int $id): ?array
    {
        if ($id <= 0) return null;
        $u = DB::one('SELECT u.*, p.status pstatus, p.referral_remainder FROM pe_users u LEFT JOIN pe_profiles p ON p.user_id = u.id WHERE u.id = ?', [$id]);
        if (!$u) return null;
        $status = (string) ($u['pstatus'] ?? 'active');
        $state = 'active';
        if ((int) $u['tg_id'] <= 0 || $status === 'merged') $state = 'merged';
        elseif ((int) ($u['is_dummy'] ?? 0) > 0 || (int) $u['tg_id'] === self::DEMO_TG) $state = 'dummy';
        elseif ($status !== 'active') $state = 'suspended';
        $bal = [];
        foreach (LedgerService::balances($id) as $asset => $n) {
            if ((int) $n > 0) $bal[] = ['key' => $asset, 'label' => self::label($asset), 'amount' => (int) $n, 'text' => self::text($asset, (int) $n)];
        }
        if ((int) ($u['points'] ?? 0) > 0) $bal[] = ['key' => 'legacy', 'label' => 'Legacy points', 'amount' => (int) $u['points'], 'text' => number_format((int) $u['points'])];
        return ['id' => (int) $u['id'], 'tg_id' => max(0, (int) $u['tg_id']), 'name' => (string) ($u['username'] ?: 'Player'), 'username' => '',
                'created' => self::ts($u['created_at'] ?? null), 'seen' => self::ts($u['last_seen'] ?? null), 'state' => $state, 'balances' => $bal];
    }

    /** Double-entry balances are always explained: everything listed moves. */
    public function movable(int $id): array { return $this->account($id)['balances'] ?? []; }

    public function accountsWithEmail(string $email): array { return []; }

    public function openCashouts(int $id): int
    {
        $n = (int) (DB::one("SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE user_id = ? AND status IN ('requested','under_review','approved','processing')", [$id])['n'] ?? 0);
        $n += (int) (DB::one("SELECT COUNT(*) n FROM pe_redeem WHERE user_id = ? AND status = 'pending'", [$id])['n'] ?? 0);
        try { $n += (int) (DB::one("SELECT COUNT(*) n FROM pe_obs_payouts WHERE user_id = ? AND status NOT IN ('paid','rejected','cancelled','refunded','expired','failed','declined','returned')", [$id])['n'] ?? 0); }
        catch (\PDOException $e) { if ($e->getCode() !== '42S02') throw $e; }
        return $n;
    }

    public function telegramAccount(int $tgId): int
    {
        return $tgId > 0 ? (int) (DB::one('SELECT id FROM pe_users WHERE tg_id = ?', [$tgId])['id'] ?? 0) : 0;
    }

    public function merge(int $oldId, int $freshId, array $ctx): array
    {
        $tg = (int) $ctx['tg_id'];
        if ($tg <= 0 || $oldId <= 0 || $freshId <= 0 || $oldId === $freshId) throw new \WzrError('RECOVERY_FAILED');
        return DB::tx(function () use ($oldId, $freshId, $tg) {
            $rows = [];
            foreach (DB::all('SELECT * FROM pe_users WHERE id IN (?, ?) ORDER BY id FOR UPDATE', [min($oldId, $freshId), max($oldId, $freshId)]) as $r) $rows[(int) $r['id']] = $r;
            $old = $rows[$oldId] ?? null; $fresh = $rows[$freshId] ?? null;
            if (!$old || !$fresh) throw new \WzrError('RECOVERY_NO_REQUEST');
            $po = DB::profile($oldId, true); $pf = DB::profile($freshId, true);
            if ((int) $old['tg_id'] === $tg && (int) $fresh['tg_id'] === -$freshId) return ['moved' => [], 'already' => true];
            if ((int) $old['tg_id'] <= 0 || $po['status'] === 'merged') throw new \WzrError('RECOVERY_OLD_MERGED');
            if ($po['status'] !== 'active' || (int) ($old['is_dummy'] ?? 0) > 0) throw new \WzrError('RECOVERY_OLD_SUSPENDED');
            if ((int) $fresh['tg_id'] !== $tg || $pf['status'] !== 'active') throw new \WzrError('RECOVERY_TARGET_BLOCKED');

            $moved = [];
            foreach (LedgerService::balances($freshId) as $asset => $n) {
                $n = (int) $n;
                if ($n <= 0) continue;
                LedgerService::post('recovery:' . $freshId . ':' . $oldId . ':' . $asset, $oldId, 'account_recovery',
                    [['user:' . $freshId, $asset, -$n], ['user:' . $oldId, $asset, $n]], ['from' => $freshId, 'to' => $oldId, 'asset' => $asset, 'amount' => $n]);
                $moved[] = ['key' => $asset, 'label' => self::label($asset), 'amount' => $n, 'text' => self::text($asset, $n)];
            }
            $legacy = (int) $fresh['points'];
            if ($legacy > 0) {
                $d = DB::get()->prepare('UPDATE pe_users SET points = points - ? WHERE id = ? AND points >= ?');
                $d->execute([$legacy, $freshId, $legacy]);
                if ($d->rowCount() !== 1) throw new \RuntimeException('fresh legacy points changed');
                DB::run('UPDATE pe_users SET points = points + ? WHERE id = ?', [$legacy, $oldId]);
                $moved[] = ['key' => 'legacy', 'label' => 'Legacy points', 'amount' => $legacy, 'text' => number_format($legacy)];
            }
            $rem = (int) ($pf['referral_remainder'] ?? 0);
            if ($rem > 0) {
                DB::run('UPDATE pe_profiles SET referral_remainder = referral_remainder - ? WHERE user_id = ?', [$rem, $freshId]);
                DB::run('UPDATE pe_profiles SET referral_remainder = referral_remainder + ? WHERE user_id = ?', [$rem, $oldId]);
            }
            // Payout destinations and the Obsidian TON wallet follow the player.
            DB::run('UPDATE IGNORE pe_wallets_v2 SET user_id = ? WHERE user_id = ?', [$oldId, $freshId]);
            DB::run('DELETE FROM pe_wallets_v2 WHERE user_id = ?', [$freshId]);
            try {
                if (!DB::one('SELECT user_id FROM pe_obs_wallets WHERE user_id = ?', [$oldId])) DB::run('UPDATE pe_obs_wallets SET user_id = ? WHERE user_id = ?', [$oldId, $freshId]);
                DB::run('DELETE FROM pe_obs_wallets WHERE user_id = ?', [$freshId]);
            } catch (\PDOException $e) { if ($e->getCode() !== '42S02') throw $e; }
            // The channels this Telegram account already joined (and the social rewards it claimed) carry over.
            \wzrCarrySocial(DB::get(), $freshId, $oldId, $tg);
            // The fresh player closes for good.
            DB::run('DELETE FROM pe_sessions WHERE user_id = ?', [$freshId]);
            DB::run('UPDATE pe_users SET tg_id = ?, last_seen = UTC_TIMESTAMP() WHERE id = ?', [-$freshId, $freshId]);
            DB::run("UPDATE pe_profiles SET status = 'merged' WHERE user_id = ?", [$freshId]);
            DB::run('INSERT IGNORE INTO pe_competition_exclusions_v2 (user_id, reason, actor, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())',
                [$freshId, 'Account recovery: merged into #' . $oldId, 'recovery']);
            // The new Telegram account (its name and photo) now opens the old player.
            DB::run('UPDATE pe_users SET tg_id = ?, username = ?, last_seen = UTC_TIMESTAMP() WHERE id = ?', [$tg, (string) ($fresh['username'] ?: $old['username']), $oldId]);
            if (($pf['telegram_photo_url'] ?? '') !== '') DB::run('UPDATE pe_profiles SET telegram_photo_url = ? WHERE user_id = ?', [$pf['telegram_photo_url'], $oldId]);
            return ['moved' => $moved, 'already' => false, 'old_tg' => (int) $old['tg_id']];
        });
    }

    /** Pald Earn signs in with a launch token: the restart signs the restored player in (the fresh one's sessions are gone). */
    public function signIn(int $oldId, array $ctx): void {}

    /* ------------------------------------------------------------ api helpers */

    public static function context(int $uid, array $in): array
    {
        $p = DB::profile($uid);
        $tg = (int) $p['tg_id'];
        $name = (string) ($p['username'] ?? '');
        $init = (string) ($in['init_data'] ?? '');
        if ($init !== '') {
            try {
                $v = IdentityService::verify($init);
                if ((int) ($v['user']['id'] ?? 0) !== $tg) throw new \WzrError('RECOVERY_NO_REQUEST');
                $u = $v['user'];
                $name = trim(trim((string) ($u['first_name'] ?? '') . ' ' . (string) ($u['last_name'] ?? '')) . (($u['username'] ?? '') !== '' ? ' (@' . $u['username'] . ')' : '')) ?: $name;
            } catch (\WzrError $e) { throw $e; } catch (\Throwable $e) { /* an old launch: the session is the identity */ }
        }
        return ['tg_id' => $tg, 'tg_name' => $name, 'user_id' => $uid];
    }

    /** route 'recovery': operation state | start | verify | merge | email */
    public static function dispatch(int $uid, array $in): array
    {
        DB::rate('recovery:' . $uid, 30);
        $op = (string) ($in['operation'] ?? 'state');
        if ($op === 'email') return \wzrSaveEmail('paldearn', $uid, (string) ($in['email'] ?? ''), !empty($in['confirmed']));
        $a = new self();
        $ctx = self::context($uid, $in);
        return match ($op) {
            'state' => \wzrState($a, $ctx),
            'start' => \wzrStart($a, $ctx, (string) ($in['email'] ?? ''), !empty($in['confirmed'])),
            'verify' => \wzrVerify($a, $ctx, (int) ($in['request'] ?? 0), (string) ($in['code'] ?? '')),
            'merge' => \wzrMerge($a, $ctx, (int) ($in['request'] ?? 0), (int) ($in['account'] ?? 0)),
            default => throw new \WzrError('RECOVERY_UNAVAILABLE'),
        };
    }

    /** Routes that start a cash-out — the receipt email is required before they change anything. */
    public static function startsCashout(string $route, array $in): bool
    {
        return in_array($route, ['redeem.request', 'obs.withdraw.quote', 'legacy.withdraw'], true)
            || ($route === 'quote' && (string) ($in['kind'] ?? '') === 'withdraw');
    }

    /** Throws WzrError RECEIPT_EMAIL_REQUIRED (the screen asks for it and sends the same request again). */
    public static function needEmail(int $uid, array $in): string
    {
        return \wzrReceiptEmail('paldearn', $uid, (string) ($in['receipt_email'] ?? ''), !empty($in['receipt_email_ok']));
    }

    /** After a cash-out route answered: queue the receipt of the request it saved. Never throws. */
    public static function afterCashout(int $uid, string $route, array $out): array
    {
        try {
            $isWithdraw = ($route === 'quote.confirm' && ($out['kind'] ?? '') === 'withdraw') || in_array($route, ['redeem.request', 'obs.withdraw.confirm', 'legacy.withdraw'], true);
            if (!$isWithdraw) return $out;
            $email = \wzrSavedEmail('paldearn', $uid);
            if ($email === '') return $out;
            $money = static function (int $minor, string $cur): string {
                if (!function_exists('waizDisplayMoney') && is_file(dirname(__DIR__, 2) . '/waiz-locale.php')) require_once dirname(__DIR__, 2) . '/waiz-locale.php';
                $v = $minor / 100;
                return function_exists('waizDisplayMoney') ? \waizDisplayMoney($v, $cur ?: 'PHP') : '₱' . number_format($v, 2);
            };
            $method = static fn(string $m): string => $m === 'TON' ? 'USDT on TON' : $m;
            $d = null;
            if ($route === 'obs.withdraw.confirm') {
                $pid = (string) ($out['public_id'] ?? $out['payout']['public_id'] ?? '');
                $r = $pid !== '' ? DB::one('SELECT * FROM pe_obs_payouts WHERE public_id = ? AND user_id = ?', [$pid, $uid])
                                 : DB::one('SELECT * FROM pe_obs_payouts WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
                if ($r && strtotime($r['created_at'] . ' UTC') >= time() - 900) {
                    $ton = (string) $r['method'] === 'TON' || (string) $r['method'] === '';
                    $d = ['ref' => (string) $r['public_id'], 'kind' => 'withdraw', 'method' => $ton ? 'USDT on TON' : $method((string) $r['method']),
                          'receive' => $ton ? number_format((int) $r['net_micro'] / 1e6, 2) . ' USDT' : $money((int) $r['payout_minor'], (string) $r['currency']),
                          'spent' => self::text('obsidian', (int) $r['units']) . ' Obsidian', 'to' => (string) $r['address_masked'], 'auto' => $ton];
                }
            } elseif ($route === 'legacy.withdraw') {
                $r = DB::one('SELECT * FROM pe_redeem WHERE id = ? AND user_id = ?', [(int) ($out['id'] ?? 0), $uid]);
                if ($r) $d = ['ref' => 'PR-' . (int) $r['id'], 'kind' => 'redeem', 'method' => $method((string) $r['method']), 'receive' => '₱' . number_format((float) $r['pesos'], 2),
                              'spent' => number_format((int) $r['points']) . ' legacy points', 'to' => (string) $r['acc_number'], 'holder' => (string) $r['acc_name']];
            } else {
                $pid = (string) ($out['withdrawal'] ?? $out['public_id'] ?? '');
                $r = $pid !== '' ? DB::one('SELECT * FROM pe_withdrawals_v2 WHERE public_id = ? AND user_id = ?', [$pid, $uid])
                                 : DB::one('SELECT * FROM pe_withdrawals_v2 WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
                if ($r && strtotime($r['created_at'] . ' UTC') >= time() - 900) {
                    $d = ['ref' => (string) $r['public_id'], 'kind' => $route === 'redeem.request' ? 'redeem' : 'withdraw', 'method' => $method((string) $r['method']),
                          'receive' => $money((int) $r['payout_minor'], (string) ($r['currency'] ?: 'PHP')),
                          'spent' => self::text('blue', (int) $r['blue_micro']) . ' Blue', 'to' => (string) $r['destination_masked']];
                }
            }
            if ($d) $out['receipt'] = \wzrQueueReceipt('paldearn', $uid, $email, $d);
        } catch (\Throwable $e) { error_log('Pald Earn receipt: ' . $e->getMessage()); }
        return $out;
    }
}

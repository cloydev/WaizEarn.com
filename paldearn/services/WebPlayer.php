<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Browser play (2026-12-16): how a verified Google person maps to a Pald Earn player (shared/web-play/identity.php).
 *
 * A browser-only player is an ordinary pe_users row whose tg_id is the reserved value -(7,000,000,000,000 + principal ID)
 * (waizWebSentinel). No schema change is needed: tg_id stays NOT NULL and UNIQUE, the value can never be a Telegram
 * account (Telegram user IDs are positive) and never collides with a merged account's -id. Every Telegram-only path
 * already skips it: broadcasts and raffle messages filter tg_id>0, BotService::queue returns early, withdrawal receipts
 * check tg_id>0, the recovery screen treats tg_id<=0 as not restorable, and Telegram sign-in looks up a positive ID.
 * Connecting Telegram later replaces the reserved value with the verified ID (attachTelegram).
 */
final class WebPlayer implements \WaizWebAdapter
{
    public function app(): string { return 'paldearn'; }

    /** Browser-only players need no schema step (the reserved tg_id above). */
    public static function ready(): bool { return true; }

    public function createBrowserPlayer(int $principalId, string $displayName): int
    {
        require_once dirname(__DIR__, 2) . '/shared/web-play/earn.php';
        $sentinel = \waizWebSentinel($principalId);
        return DB::tx(function () use ($sentinel, $displayName): int {
            $have = DB::one('SELECT id FROM pe_users WHERE tg_id = ? FOR UPDATE', [$sentinel]);
            if ($have) return (int) $have['id'];
            // A first name only (rankings and the support desk show it), never the whole Google name or the email.
            $name = mb_substr(preg_split('/\s+/u', trim($displayName))[0] ?? '', 0, 24) ?: 'Player';
            DB::run('INSERT INTO pe_users (tg_id, username, points, total_earned, created_at, last_seen) VALUES (?, ?, 0, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [$sentinel, $name]);
            $uid = (int) DB::get()->lastInsertId();
            DB::run('INSERT INTO pe_profiles (user_id, ref_code, new_account, created_at) VALUES (?, ?, 1, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE user_id = user_id', [$uid, DB::id()]);
            try { ProductService::initLocale($uid, ''); } catch (\Throwable $e) { ErrorLog::record($e, 'web:locale', '', null, 'soft'); }
            return $uid;
        });
    }

    public function findTelegramPlayer(int $telegramId): ?int
    {
        if ($telegramId <= 0) return null;
        $r = DB::one('SELECT id FROM pe_users WHERE tg_id = ?', [$telegramId]);
        return $r ? (int) $r['id'] : null;
    }

    public function attachTelegram(int $playerId, int $telegramId): void
    {
        require_once dirname(__DIR__, 2) . '/shared/web-play/earn.php';
        if ($telegramId <= 0) throw new \WaizWebError('TELEGRAM_INVALID', 'The Telegram confirmation could not be verified.', 401);
        try {
            $n = DB::run('UPDATE pe_users SET tg_id = ? WHERE id = ? AND tg_id <= ?', [$telegramId, $playerId, -\WAIZ_WEB_TG_BASE])->rowCount();
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) throw new \WaizWebError('TELEGRAM_TAKEN', 'This Telegram account already has its own Pald Earn player.', 409);
            throw $e;
        }
        if ($n !== 1 && $this->findTelegramPlayer($telegramId) !== $playerId) throw new \WaizWebError('ALREADY_LINKED', 'This player already has a Telegram account.', 409);
    }

    /** Anything a link must never throw away: balances, ledger history, cash-outs, redeem requests, invites, old points. */
    public function hasProgress(int $playerId): bool
    {
        $u = DB::one('SELECT points, total_earned FROM pe_users WHERE id = ?', [$playerId]);
        if (!$u) return false;
        if ((int) $u['points'] > 0 || (int) $u['total_earned'] > 0) return true;
        foreach (LedgerService::balances($playerId) as $n) if ((int) $n !== 0) return true;
        foreach (['SELECT 1 FROM pe_ledger WHERE user_id = ? LIMIT 1', 'SELECT 1 FROM pe_withdrawals_v2 WHERE user_id = ? LIMIT 1',
                  'SELECT 1 FROM pe_redeem WHERE user_id = ? LIMIT 1', 'SELECT 1 FROM pe_referrals WHERE inviter_id = ? OR invitee_id = ? LIMIT 1'] as $sql) {
            $args = substr_count($sql, '?') === 2 ? [$playerId, $playerId] : [$playerId];
            try { if (DB::one($sql, $args)) return true; } catch (\PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1146) throw $e; }
        }
        return false;
    }

    public function summary(int $playerId): array
    {
        $u = DB::one('SELECT username, created_at FROM pe_users WHERE id = ?', [$playerId]) ?? [];
        $name = (string) ($u['username'] ?? 'Player');
        $masked = mb_substr($name, 0, 1) . '•••' . (mb_strlen($name) > 3 ? mb_substr($name, -1) : '');
        return ['name' => $masked, 'joined' => substr((string) ($u['created_at'] ?? ''), 0, 7), 'has_progress' => $this->hasProgress($playerId)];
    }
}

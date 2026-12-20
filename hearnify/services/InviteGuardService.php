<?php
declare(strict_types=1);

/**
 * INVITE GUARD for Hearnify (owner, 2026-11-13) — see shared/invite-guard.php for the rule.
 *
 *  - every signed-in request records the listener's device (hf_device_links), once per session per device;
 *  - a referral is judged when the friend would qualify (ProgressionService::qualifyReferral): a friend on the
 *    inviter's phone, a second account on a phone, or an emulator never qualifies, so it counts nowhere (boosts,
 *    the invite fast-track, ladders, the invite league, weekly tasks). hf_referrals.guard keeps the reason
 *    ('ok' when it counts);
 *  - only a NEW account can be attached to an invite link (functions.php hfAttachReferral) — an old account opening
 *    someone's link is not a new friend.
 * Nothing is banned or announced.
 */
final class InviteGuardService
{
    private const TABLE = 'hf_device_links';

    /** Tables and columns, created on first use — never inside a transaction (DDL would commit it). */
    public static function ensureSchema(PDO $db): bool
    {
        static $done = null;
        if ($done !== null) return $done;
        if (!empty($_SESSION['hf_ig_schema'])) return $done = true;
        if ($db->inTransaction()) return false;
        try {
            // Already there? (two empty reads — no DDL on a normal request)
            $db->query('SELECT guard FROM hf_referrals LIMIT 0');
            $db->query('SELECT flags FROM hf_device_links LIMIT 0');
            $_SESSION['hf_ig_schema'] = 1;
            return $done = true;
        } catch (Throwable $e) { /* create below */ }
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS hf_device_links (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                device_key CHAR(32) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                hw CHAR(32) NOT NULL DEFAULT '',
                net VARCHAR(48) NOT NULL DEFAULT '',
                flags VARCHAR(8) NOT NULL DEFAULT '',
                first_seen DATETIME NOT NULL,
                last_seen DATETIME NOT NULL,
                UNIQUE KEY uq_hfdl_key_user (device_key, user_id),
                KEY idx_hfdl_user (user_id),
                KEY idx_hfdl_hw (hw, net)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->exec('ALTER TABLE hf_referrals ADD COLUMN IF NOT EXISTS guard VARCHAR(24) NULL DEFAULT NULL');
            return $done = true;
        } catch (Throwable $e) {
            error_log('InviteGuardService schema: ' . $e->getMessage());
            return $done = false;
        }
    }

    /** Record this request's device for the signed-in listener (at most once per session per device). */
    public static function seen(array $user): void
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0 || !hfHasDatabase()) return;
        require_once dirname(__DIR__, 2) . '/shared/invite-guard.php';
        $dev = waizInviteDevice();
        if (!$dev) return;
        $mark = $dev['key'] . '|' . $dev['net'];
        if (($_SESSION['hf_dev_seen'][$uid] ?? '') === $mark) return;
        try {
            $db = getHearnifyDB();
            if (!self::ensureSchema($db)) return;
            // A closed session may not keep the mark above: a row refreshed in the last six hours from the same network stays.
            $q = $db->prepare('SELECT net, last_seen >= NOW() - INTERVAL 6 HOUR AS fresh FROM hf_device_links WHERE device_key = ? AND user_id = ?');
            $q->execute([$dev['key'], $uid]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if ($row && (int) $row['fresh'] === 1 && ($dev['net'] === '' || $dev['net'] === (string) $row['net'])) { $_SESSION['hf_dev_seen'][$uid] = $mark; return; }
            waizInviteRecord($db, self::TABLE, 'device_key', $uid, $dev);
            $_SESSION['hf_dev_seen'][$uid] = $mark;
        } catch (Throwable $e) { error_log('InviteGuardService seen: ' . $e->getMessage()); }
    }

    /**
     * Whether a referral may qualify: '' yes, 'wait' not yet (the friend has no device on record), otherwise why not.
     * The answer is kept on the referral, so a referral is judged once.
     */
    public static function check(PDO $db, array $ref): string
    {
        $stored = (string) ($ref['guard'] ?? '');
        if ($stored === 'ok') return '';
        if ($stored !== '') return $stored;
        require_once dirname(__DIR__, 2) . '/shared/invite-guard.php';
        try {
            $v = waizInviteVerdict($db, self::TABLE, 'device_key', (int) $ref['invited_user_id'], (int) $ref['inviter_user_id']);
        } catch (Throwable $e) {
            error_log('InviteGuardService check: ' . $e->getMessage());
            return 'wait';
        }
        if ($v === 'wait') return 'wait';
        try { $db->prepare('UPDATE hf_referrals SET guard = ? WHERE id = ?')->execute([$v === '' ? 'ok' : $v, (int) $ref['id']]); }
        catch (Throwable $e) { error_log('InviteGuardService store: ' . $e->getMessage()); }
        return $v;
    }

    /** May this account still be attached to an invite link? Only a new one (made in the last day). */
    public static function isNewAccount(PDO $db, int $uid): bool
    {
        try {
            $q = $db->prepare('SELECT created_at >= NOW() - INTERVAL 1 DAY FROM hf_users WHERE id = ?');
            $q->execute([$uid]);
            return (int) $q->fetchColumn() === 1;
        } catch (Throwable $e) { return false; }
    }
}

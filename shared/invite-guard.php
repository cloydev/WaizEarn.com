<?php
declare(strict_types=1);
/**
 * INVITE GUARD (owner, 2026-11-13: "make sure our invite functions in every app work accurately, but avoid cheaters
 * for inviting — same device, different accounts, dummy invites").
 *
 * Every app (Learnify, Hearnify, Pald Earn) records, for each signed-in account, the device it opens on. The page sends
 * it with every request as the X-Waiz-Device header (shared/device-key.js):
 *   key    a random id the app keeps in the phone's web storage — the same for every Telegram account opened in that
 *          Telegram app on that phone;
 *   hw     a print of the hardware the page can see (screen, pixel ratio, cores, memory, GPU, platform, time zone);
 *   flags  'g' = the GPU was readable (a print without it is too common to compare), 'e' = a software GPU (an
 *          emulator or a cloud-phone farm).
 * The server adds the network: the client address the CDN forwards (IPv4 exact, IPv6 /64). REMOTE_ADDR alone is the
 * CDN's edge on waizearn.com, shared by many players, so it is never used for this.
 *
 * A new friend counts for invite rewards (boosts, fast-track, ladders, rankings, commissions) only when the friend is NOT:
 *   same_device    on a device key the inviter uses (switching accounts in one Telegram app);
 *   same_phone     on the inviter's hardware print AND network (another Telegram app on the same phone);
 *   multi_account  a second account on a phone — its device key, or its hardware print on the same network, was used
 *                  by another account first (one phone counts once, for nobody twice);
 *   emulator       on a software GPU.
 * Nothing is banned or announced (moderation policy: never ban for this) — the invite simply does not count, and the
 * reason is kept on the referral for review (Learnify: users.ref_guard / ref_guard_by; Hearnify: hf_referrals.guard;
 * Pald Earn: pe_referrals.guard). The usual activity checks (verified listens, correct answers,
 * games, a rewarded ad of their own) still apply on top.
 *
 * Each app keeps its own table (the databases are separate) with the same columns:
 *   <key column> CHAR/VARCHAR, user_id, hw CHAR(32), net VARCHAR(48), flags VARCHAR(8), first_seen, last_seen,
 *   UNIQUE(<key column>, user_id).
 */

if (!function_exists('waizInviteDevice')) {

    /** This request's device (from the X-Waiz-Device header), or null when the page did not send one. */
    function waizInviteDevice(): ?array
    {
        $raw = trim((string) ($_SERVER['HTTP_X_WAIZ_DEVICE'] ?? ''));
        if (!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{16,32})(?:\.([a-z]{0,6}))?$/D', $raw, $m)) return null;
        $flags = '';
        foreach (['g', 'e'] as $f) if (str_contains((string) ($m[3] ?? ''), $f)) $flags .= $f;
        return ['key' => $m[1], 'hw' => $m[2], 'flags' => $flags, 'net' => waizInviteNet()];
    }

    /**
     * The client's network as the CDN forwards it: CF-Connecting-IP, then the first X-Forwarded-For address, then
     * X-Real-IP. '' when none is present (REMOTE_ADDR is the CDN edge and would match unrelated players).
     */
    function waizInviteNet(): string
    {
        $ip = '';
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $h) {
            $v = trim(explode(',', (string) ($_SERVER[$h] ?? ''))[0]);
            if ($v !== '' && filter_var($v, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { $ip = $v; break; }
        }
        if ($ip === '') return '';
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return $ip;
        $bin = @inet_pton($ip);
        return $bin === false ? '' : bin2hex(substr($bin, 0, 8)) . '::/64';
    }

    /** Record (device, account) — once per key; later visits refresh the print, network and time. */
    function waizInviteRecord(PDO $db, string $table, string $keyCol, int $uid, array $dev): void
    {
        if ($uid <= 0 || empty($dev['key'])) return;
        $db->prepare("INSERT INTO {$table} ({$keyCol}, user_id, hw, net, flags, first_seen, last_seen) VALUES (?, ?, ?, ?, ?, NOW(), NOW())
                      ON DUPLICATE KEY UPDATE hw = VALUES(hw), net = IF(VALUES(net) <> '', VALUES(net), net), flags = VALUES(flags), last_seen = NOW()")
           ->execute([$dev['key'], $uid, (string) $dev['hw'], (string) $dev['net'], (string) $dev['flags']]);
    }

    /**
     * Whether $friendId's invite by $inviterId counts: '' = it counts, 'wait' = the friend has not opened the app with
     * a device yet (decide later), otherwise the reason it does not count (see the header).
     */
    function waizInviteVerdict(PDO $db, string $table, string $keyCol, int $friendId, int $inviterId): string
    {
        if ($friendId <= 0 || $inviterId <= 0 || $friendId === $inviterId) return 'same_device';
        $q = $db->prepare("SELECT {$keyCol} AS k, hw, net, flags, first_seen FROM {$table} WHERE user_id = ?");
        $q->execute([$friendId]);
        $friend = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$friend) return 'wait';
        $q->execute([$inviterId]);
        $inviter = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $inviterKeys = array_column($inviter, 'k');
        foreach ($friend as $f) if (in_array($f['k'], $inviterKeys, true)) return 'same_device';
        foreach ($friend as $f) {
            if (!str_contains((string) $f['flags'], 'g') || (string) $f['net'] === '') continue;
            foreach ($inviter as $i) {
                if (str_contains((string) $i['flags'], 'g') && $i['hw'] === $f['hw'] && $i['net'] === $f['net']) return 'same_phone';
            }
        }
        // A second account on a phone: another account used one of the friend's device keys first, or the friend's
        // hardware print on the same network within the last 30 days.
        $byKey = $db->prepare("SELECT 1 FROM {$table} WHERE {$keyCol} = ? AND user_id <> ? AND first_seen <= ? LIMIT 1");
        $byHw = $db->prepare("SELECT 1 FROM {$table} WHERE hw = ? AND net = ? AND user_id NOT IN (?, ?) AND flags LIKE '%g%'
                                AND first_seen <= ? AND first_seen >= ? - INTERVAL 30 DAY LIMIT 1");
        foreach ($friend as $f) {
            $byKey->execute([$f['k'], $friendId, $f['first_seen']]);
            if ($byKey->fetchColumn()) return 'multi_account';
            if (str_contains((string) $f['flags'], 'g') && (string) $f['net'] !== '') {
                $byHw->execute([$f['hw'], $f['net'], $friendId, $inviterId, $f['first_seen'], $f['first_seen']]);
                if ($byHw->fetchColumn()) return 'multi_account';
            }
        }
        foreach ($friend as $f) if (str_contains((string) $f['flags'], 'e')) return 'emulator';
        return '';
    }

    /** The reasons in words (for an operator reading the guard columns). */
    function waizInviteReasonText(string $reason): string
    {
        return match ($reason) {
            'same_device'   => "Joined on the inviter's own device",
            'same_phone'    => "Joined from the inviter's phone (another Telegram app)",
            'multi_account' => 'A second account on a phone that another account used first',
            'emulator'      => 'Opened on an emulator',
            ''              => 'Counted',
            default         => $reason,
        };
    }
}

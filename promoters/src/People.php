<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Config;
use Waiz\Promoters\Lib\Db;
use Waiz\Promoters\Lib\Request;
use Waiz\Promoters\Lib\TelegramInitData;

/** Promoters members: one row per Telegram account (pm_members). */
final class Members
{
    private const CODE_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function byId(int $id): ?array { return $id > 0 ? Db::one('SELECT * FROM pm_members WHERE id = ?', [$id]) : null; }
    public static function byTelegram(int|string $tg): ?array { return Db::one('SELECT * FROM pm_members WHERE telegram_id = ?', [(string) $tg]); }
    public static function byCode(string $code): ?array { return Db::one('SELECT * FROM pm_members WHERE invite_code = ?', [strtolower($code)]); }

    /** A manager (owner, 2026-11-26): an active member the team selected in Dashboard › Promoters › Members, agent or not. */
    public static function isManager(?array $m): bool
    {
        return $m !== null && (int) ($m['manager'] ?? 0) === 1 && ($m['status'] ?? '') === 'active';
    }

    /** The manager desk (owner, 2026-11-27): a manager the team ALSO switched the desk on for (Desk). */
    public static function isDesk(?array $m): bool
    {
        return self::isManager($m) && (int) ($m['desk'] ?? 0) === 1;
    }

    public static function newCode(): string
    {
        for ($i = 0; $i < 20; $i++) {
            $c = '';
            for ($j = 0; $j < 8; $j++) $c .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            if (!Db::value('SELECT 1 FROM pm_members WHERE invite_code = ?', [$c])) return $c;
        }
        throw new ApiError('SERVICE_UNAVAILABLE', 'Could not create an invite code. Try again.', 503, true);
    }

    /** Create or refresh the member for a verified Telegram user. */
    public static function fromTelegram(array $u): array
    {
        $tg = (string) $u['id'];
        $first = mb_substr(trim((string) ($u['first_name'] ?? '')), 0, 64);
        $last = mb_substr(trim((string) ($u['last_name'] ?? '')), 0, 64);
        $uname = mb_substr(preg_replace('/[^A-Za-z0-9_]/', '', (string) ($u['username'] ?? '')) ?? '', 0, 64);
        $photo = (string) ($u['photo_url'] ?? '');
        if (strlen($photo) > 512 || !preg_match('#^https://#', $photo)) $photo = '';
        $m = self::byTelegram($tg);
        if ($m) {
            Db::run('UPDATE pm_members SET first_name = ?, last_name = ?, tg_username = ?, photo_url = IF(? <> \'\', ?, photo_url), last_seen_at = UTC_TIMESTAMP() WHERE id = ?',
                [$first, $last, $uname, $photo, $photo, $m['id']]);
            return self::byId((int) $m['id']);
        }
        $lang = strtolower((string) ($u['language_code'] ?? ''));
        $locale = in_array(substr($lang, 0, 3), ['fil', 'tl'], true) || str_starts_with($lang, 'tl') ? 'fil' : 'en';
        $country = self::country($lang);
        try {
            Db::run('INSERT INTO pm_members (telegram_id, first_name, last_name, tg_username, photo_url, locale, country, currency, invite_code, created_at, last_seen_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
                [$tg, $first, $last, $uname, $photo, $locale, $country, $country === 'PH' || $country === '' ? 'PHP' : 'USD', self::newCode()]);
            Log::event('member:new', 'member.join', 'tg:' . $tg);
        } catch (Throwable $e) {
            if (!Db::isDuplicate($e)) throw $e;
        }
        return self::byTelegram($tg) ?? throw new ApiError('SERVICE_UNAVAILABLE', 'Your account could not be opened. Try again.', 503, true);
    }


    /** The CDN's country header first, then Telegram's language. */
    private static function country(string $lang): string
    {
        foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_VERCEL_IP_COUNTRY'] as $h) {
            $c = strtoupper(trim((string) ($_SERVER[$h] ?? '')));
            if (preg_match('/^[A-Z]{2}$/', $c) && $c !== 'XX' && $c !== 'T1') return $c;
        }
        return in_array(substr($lang, 0, 3), ['fil', 'tl'], true) || str_starts_with($lang, 'tl') ? 'PH' : '';
    }

    public static function displayName(array $m): string
    {
        $n = trim($m['first_name'] . ' ' . $m['last_name']);
        return $n !== '' ? $n : ($m['tg_username'] !== '' ? '@' . $m['tg_username'] : 'Promoter');
    }

    public static function setPreferences(array $m, array $in): array
    {
        $set = [];
        if (isset($in['locale']) && in_array($in['locale'], ['en', 'fil'], true)) $set['locale'] = $in['locale'];
        if (isset($in['notify'])) $set['notify'] = $in['notify'] ? 1 : 0;
        if (isset($in['currency']) && in_array($in['currency'], ['PHP', 'USD'], true)) $set['currency'] = $in['currency'];
        if ($set) Db::update('pm_members', $set, 'id = ?', [$m['id']]);
        return self::byId((int) $m['id']);
    }
}

/** Mini App sign-in: verified Telegram launch data → a short session (X-Pm-Session). */
final class Auth
{
    public const HEADER = 'X-Pm-Session';
    /** The loopback demo account (Auth::demo): never allowed to change anything in Telegram. */
    public const DEMO_TG = '777000222';
    private const TTL = 43200;   // 12 h; every app open signs in again with fresh launch data

    public static function signIn(string $initData): array
    {
        $v = TelegramInitData::verify($initData, (string) Config::get('bot_token', ''), 86400);
        $member = Members::fromTelegram($v['user']);
        if ($member['status'] === 'banned') throw new ApiError('ACCOUNT_RESTRICTED', 'This account cannot use Promoters.', 403);
        return self::open($member, (string) $v['start_param'], 'tg', (int) ($v['auth_date'] ?? 0));
    }

    /** Loopback-only demo sign-in for the local machine and its own database (never a hosted database). */
    public static function demo(): array
    {
        require_once WAIZ_ROOT . '/shared/local-demo.php';
        if (!waizLocalDemoRequest() || !waizLocalDemoDatabase(Db::pdo())) throw new ApiError('NOT_FOUND', 'Not found.', 404);
        $member = Members::fromTelegram(['id' => self::DEMO_TG, 'first_name' => 'Demo', 'last_name' => 'Promoter', 'username' => 'demo_promoter', 'language_code' => 'en']);
        return self::open($member, '', 'demo');
    }

    /** $kind: how the session was made ('tg' = verified Telegram launch data, 'demo'); $authDate: when Telegram signed it. */
    private static function open(array $member, string $startParam, string $kind = 'tg', int $authDate = 0): array
    {
        $token = bin2hex(random_bytes(32));
        $authAt = $authDate > 0 ? gmdate('Y-m-d H:i:s', min($authDate, time())) : null;
        try {
            Db::run('INSERT INTO pm_sessions (token_hash, member_id, created_at, expires_at, kind, auth_at) VALUES (?, ?, UTC_TIMESTAMP(), ?, ?, ?)',
                [hash('sha256', $token), $member['id'], Day::utcPlus(self::TTL), $kind, $authAt]);
        } catch (\PDOException $e) {
            // A database whose schema marker is ahead of its tables (restored copy): the session still opens, without the
            // two columns — the anonymity switch then reads it as "not recent" and asks to reopen from Telegram.
            if ((int) ($e->errorInfo[1] ?? 0) !== 1054) throw $e;
            Db::run('INSERT INTO pm_sessions (token_hash, member_id, created_at, expires_at) VALUES (?, ?, UTC_TIMESTAMP(), ?)',
                [hash('sha256', $token), $member['id'], Day::utcPlus(self::TTL)]);
        }
        self::seen($member);
        return ['token' => $token, 'member_id' => (int) $member['id'], 'start' => preg_replace('/[^A-Za-z0-9_-]/', '', $startParam)];
    }

    /** The signed-in member, or 401. */
    public static function require(): array
    {
        $raw = Request::header(self::HEADER);
        if (!preg_match('/^[a-f0-9]{64}$/D', $raw)) throw new ApiError('AUTH_REQUIRED', 'Open Promoters from Telegram to continue.', 401);
        $row = Db::one('SELECT m.* FROM pm_sessions s JOIN pm_members m ON m.id = s.member_id WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP()', [hash('sha256', $raw)]);
        if (!$row) throw new ApiError('AUTH_EXPIRED', 'Your session ended. Reopen Promoters from Telegram.', 401);
        if ($row['status'] === 'banned') throw new ApiError('ACCOUNT_RESTRICTED', 'This account cannot use Promoters.', 403);
        if (strtotime($row['last_seen_at'] . ' UTC') < time() - 300) {
            Db::run('UPDATE pm_members SET last_seen_at = UTC_TIMESTAMP() WHERE id = ?', [$row['id']]);
            self::seen($row);
        }
        return $row;
    }

    /** The device and network this member uses (self-invite checks compare invitees against them). */
    public static function seen(array $member): void
    {
        try {
            require_once WAIZ_ROOT . '/shared/invite-guard.php';
            $net = waizInviteNet();
            $dev = waizInviteDevice();
            if ($dev) {
                Db::run('INSERT INTO pm_devices (device_key, member_id, hw, net, flags, first_seen, last_seen) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
                         ON DUPLICATE KEY UPDATE hw = VALUES(hw), net = IF(VALUES(net) <> \'\', VALUES(net), net), flags = VALUES(flags), last_seen = VALUES(last_seen)',
                    [$dev['key'], $member['id'], (string) $dev['hw'], (string) $dev['net'], (string) $dev['flags']]);
            }
            if ($net !== '') {
                Db::run('INSERT INTO pm_nets (member_id, net, first_seen, last_seen) VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
                         ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)', [$member['id'], $net]);
            }
        } catch (Throwable $e) { error_log('Promoters device record: ' . $e->getMessage()); }
    }

    public static function purge(): int
    {
        return Db::run('DELETE FROM pm_sessions WHERE expires_at < UTC_TIMESTAMP() LIMIT 5000')->rowCount();
    }
}

<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use PDO;
use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Db;
use Waiz\Promoters\Lib\HttpClient;
use Waiz\Promoters\Lib\TikTokUrl;

/**
 * Reads public TikTok pages the way a logged-out visitor sees them (no TikTok API exists for this without an approved
 * developer app). Profiles and videos carry their data as JSON in <script id="__UNIVERSAL_DATA_FOR_REHYDRATION__">
 * (__DEFAULT_SCOPE__["webapp.user-detail" | "webapp.video-detail"]); older pages use SIGI_STATE and the phone layout
 * api-data. TikTok sometimes shows our server a challenge page instead — then the caller falls back to a person
 * (the reviewer), never to a guess. oEmbed (https://www.tiktok.com/oembed) proves a video's author.
 */
final class TikTokReader
{
    private const BASE = 'https://www.tiktok.com';
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    private const UA_PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
    private const NO_USER = [10221, 10202, 10223];
    private const NO_VIDEO = [10204];

    public static function validHandle(string $h): bool { return (bool) preg_match('/^[a-z0-9._]{2,24}$/D', $h) && !str_ends_with($h, '.'); }

    /** "@Name", "name", a profile or video link, or a short share link → the lowercase handle. */
    public static function handleFrom(string $input): string
    {
        $in = trim($input);
        if (preg_match('#^https?://(?:vm|vt)\.tiktok\.com/#i', $in) || preg_match('#tiktok\.com/t/#i', $in)) {
            $r = TikTokUrl::resolveShort($in);
            if (!empty($r['ok']) && !empty($r['username'])) return strtolower((string) $r['username']);
            $res = HttpClient::request('GET', $in, ['User-Agent' => self::UA], null, ['timeout' => 6, 'max_bytes' => 65536]);
            if (preg_match('#tiktok\.com/@([A-Za-z0-9._]{2,24})#', (string) ($res['headers']['location'] ?? ''), $m)) return strtolower($m[1]);
            throw ApiError::validation(['handle' => 'That link did not open a TikTok profile. Type your @username instead.']);
        }
        if (preg_match('#tiktok\.com/@([A-Za-z0-9._]{2,24})#i', $in, $m)) return strtolower($m[1]);
        $h = strtolower(ltrim($in, '@ '));
        if (!self::validHandle($h)) throw ApiError::validation(['handle' => 'Enter your TikTok username, for example @yourname.']);
        return $h;
    }

    /** @return array{handle:string,id:string,bio:string,nickname:string,avatar:string,followers:?int} */
    public static function profile(string $handle, bool $quick = false): array
    {
        $handle = strtolower($handle);
        if (!self::validHandle($handle)) throw ApiError::validation(['handle' => 'Check the TikTok username.']);
        foreach ($quick ? [self::UA] : [self::UA, self::UA_PHONE] as $ua) {
            try {
                $html = self::fetch(self::BASE . '/@' . $handle . '?lang=en&_r=' . bin2hex(random_bytes(6)), $ua, $quick ? 8 : 14);
                $p = self::parseProfile($html, $handle);
                self::health(true);
                return $p;
            } catch (ApiError $e) {
                if ($e->errorCode === 'TIKTOK_NOT_FOUND') { self::health(true); throw $e; }
            }
        }
        self::health(false);
        throw new ApiError('TIKTOK_UNREADABLE', 'TikTok did not show us that profile just now.', 503, true);
    }

    public static function parseProfile(string $html, string $handle): array
    {
        $data = self::json($html, '__UNIVERSAL_DATA_FOR_REHYDRATION__');
        $d = $data['__DEFAULT_SCOPE__']['webapp.user-detail'] ?? null;
        if (is_array($d)) {
            if (in_array((int) ($d['statusCode'] ?? -1), self::NO_USER, true)) throw new ApiError('TIKTOK_NOT_FOUND', 'TikTok has no account @' . $handle . '.', 404);
            if (isset($d['statusCode']) && (int) $d['statusCode'] !== 0) throw self::unreadable();
            return self::profileDto($d['userInfo']['user'] ?? null, $d['userInfo']['stats'] ?? [], $d['userInfo']['statsV2'] ?? [], $handle);
        }
        $sigi = self::json($html, 'SIGI_STATE');
        foreach (($sigi['UserModule']['users'] ?? []) as $k => $u) {
            if (is_array($u) && strtolower((string) ($u['uniqueId'] ?? '')) === $handle) return self::profileDto($u, $sigi['UserModule']['stats'][$k] ?? [], [], $handle);
        }
        throw self::unreadable();
    }

    private static function profileDto(mixed $u, mixed $stats, mixed $stats2, string $handle): array
    {
        if (!is_array($u) || strtolower((string) ($u['uniqueId'] ?? '')) !== $handle || empty($u['id']) || !is_string($u['signature'] ?? null)) throw self::unreadable();
        $followers = null;
        foreach ([(array) $stats2, (array) $stats] as $s) {
            $v = $s['followerCount'] ?? null;
            if ((is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v >= 0) { $followers = (int) $v; break; }
        }
        return ['handle' => $handle, 'id' => (string) $u['id'], 'bio' => mb_substr((string) $u['signature'], 0, 255),
            'nickname' => mb_substr((string) ($u['nickname'] ?? ''), 0, 80), 'avatar' => self::cdn((string) ($u['avatarThumb'] ?? '')), 'followers' => $followers];
    }

    /** A public video's numbers (views when TikTok shows them). */
    public static function video(string $videoId, string $handle = ''): array
    {
        $page = self::BASE . '/@' . ($handle !== '' ? $handle : 'i') . '/video/' . $videoId . '?lang=en';
        foreach ([self::UA, self::UA_PHONE] as $ua) {
            try {
                $v = self::parseVideo(self::fetch($page, $ua, 12), $videoId);
                self::health(true);
                return $v;
            } catch (ApiError $e) {
                if ($e->errorCode === 'VIDEO_NOT_PUBLIC') throw $e;
            }
        }
        self::health(false);
        throw self::unreadable();
    }

    public static function parseVideo(string $html, string $id): array
    {
        $data = self::json($html, '__UNIVERSAL_DATA_FOR_REHYDRATION__');
        $d = $data['__DEFAULT_SCOPE__']['webapp.video-detail'] ?? null;
        if (!is_array($d)) { $api = self::json($html, 'api-data'); $d = is_array($api['videoDetail'] ?? null) ? $api['videoDetail'] : null; }
        if (is_array($d)) {
            $it = $d['itemInfo']['itemStruct'] ?? null;
            if (is_array($it) && (string) ($it['id'] ?? '') === $id) return self::videoDto($it);
            if (in_array((int) ($d['statusCode'] ?? -1), self::NO_VIDEO, true)) throw new ApiError('VIDEO_NOT_PUBLIC', 'That video is not public or was removed.', 409);
        }
        $sigi = self::json($html, 'SIGI_STATE');
        if (is_array($sigi['ItemModule'][$id] ?? null)) return self::videoDto($sigi['ItemModule'][$id] + ['id' => $id]);
        throw self::unreadable();
    }

    private static function videoDto(array $it): array
    {
        $views = null;
        foreach ([$it['statsV2']['playCount'] ?? null, $it['stats']['playCount'] ?? null] as $v) {
            if ((is_int($v) || (is_string($v) && ctype_digit($v))) && strlen((string) $v) < 19) { $views = (int) $v; break; }
        }
        $author = $it['author'] ?? '';
        $author = is_array($author) ? (string) ($author['uniqueId'] ?? '') : (string) $author;
        return ['id' => (string) $it['id'], 'author' => strtolower(ltrim($author, '@')), 'caption' => mb_substr((string) ($it['desc'] ?? ''), 0, 500),
            'created_at' => is_numeric($it['createTime'] ?? null) ? (int) $it['createTime'] : 0, 'views' => $views,
            'cover' => self::cdn((string) ($it['video']['cover'] ?? $it['video']['originCover'] ?? ''))];
    }

    /** TikTok's official oEmbed: the video's author handle, caption and thumbnail. */
    public static function oembed(string $canonical): array
    {
        $res = HttpClient::request('GET', self::BASE . '/oembed?url=' . rawurlencode($canonical), ['User-Agent' => self::UA, 'Accept' => 'application/json'], null, ['timeout' => 8, 'max_bytes' => 300000]);
        $j = (int) $res['status'] === 200 ? json_decode((string) $res['body'], true) : null;
        if (!is_array($j)) {
            if (in_array((int) $res['status'], [400, 404], true)) throw new ApiError('VIDEO_NOT_PUBLIC', 'That video is not public or was removed.', 409);
            throw self::unreadable();
        }
        $author = strtolower((string) ($j['author_unique_id'] ?? ''));
        if ($author === '' && preg_match('#tiktok\.com/@([A-Za-z0-9._]{2,24})#', (string) ($j['author_url'] ?? ''), $m)) $author = strtolower($m[1]);
        return ['author' => $author, 'title' => mb_substr((string) ($j['title'] ?? ''), 0, 500), 'thumbnail' => self::cdn((string) ($j['thumbnail_url'] ?? '')),
            'video_id' => (string) ($j['embed_product_id'] ?? '')];
    }

    /** A TikTok video id carries its posting time in its top 32 bits. */
    public static function postedAt(string $videoId): ?int
    {
        if (!preg_match('/^\d{15,19}$/D', $videoId) || strlen($videoId) === 19 && strcmp($videoId, '9223372036854775807') > 0) return null;
        $t = intdiv((int) $videoId, 4294967296);
        return $t > 1420070400 && $t < time() + 86400 ? $t : null;
    }

    private static function fetch(string $url, string $ua, int $timeout): string
    {
        $headers = ['User-Agent' => $ua, 'Accept' => 'text/html,application/xhtml+xml', 'Accept-Language' => 'en-US,en;q=0.9', 'Cache-Control' => 'no-cache'];
        for ($hop = 0; $hop < 3; $hop++) {
            $res = HttpClient::request('GET', $url, $headers, null, ['timeout' => $timeout, 'max_bytes' => 3_000_000]);
            $st = (int) $res['status'];
            if (in_array($st, [301, 302, 303, 307, 308], true)) {
                $loc = (string) ($res['headers']['location'] ?? '');
                if ($loc !== '' && $loc[0] === '/') $loc = self::BASE . $loc;
                if (!str_starts_with($loc, self::BASE . '/@')) break;
                $url = $loc;
                continue;
            }
            if ($st === 200 && empty($res['error']) && (string) $res['body'] !== '') return (string) $res['body'];
            break;
        }
        throw self::unreadable();
    }

    private static function json(string $html, string $id): ?array
    {
        if (!preg_match('~<script\b[^>]*\bid\s*=\s*([\x27"])' . preg_quote($id, '~') . '\1[^>]*>(.*?)</script\s*>~si', $html, $m)) return null;
        $j = json_decode($m[2], true, 512, JSON_BIGINT_AS_STRING);
        return is_array($j) ? $j : null;
    }

    private static function cdn(string $url): string
    {
        $url = trim($url);
        return preg_match('~^https://[a-z0-9.-]+\.(?:tiktokcdn(?:-[a-z]+)?\.com|ibytedtos\.com|byteimg\.com|tiktok\.com)/~i', $url) ? mb_substr($url, 0, 600) : '';
    }

    private static function unreadable(): ApiError { return new ApiError('TIKTOK_UNREADABLE', 'TikTok did not show us this just now.', 503, true); }

    private static function health(bool $ok): void
    {
        try { Cfg::setState($ok ? 'tiktok_ok_at' : 'tiktok_fail_at', Day::utcNow()); } catch (Throwable $e) {}
    }
}

/**
 * TikTok profile ownership: the member puts a one-time code (WAIZ-123456) in their bio, we read the bio until we see it
 * (TikTok can take ~3 minutes to show a new bio), and approve automatically. If we cannot see it by the end of the
 * schedule — or TikTok will not show the profile to our server — a reviewer approves or declines (Dashboard ›
 * Promoters › Reviews). The check keeps running while the member is offline (the worker).
 */
final class Tiktok
{
    public static function state(array $m): array
    {
        $c = Db::one("SELECT * FROM pm_tiktok_checks WHERE member_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$m['id']]);
        $sched = (array) Cfg::get('check_schedule');
        return [
            'status' => $m['tiktok_status'], 'handle' => $m['tiktok_handle'], 'followers' => $m['tiktok_followers'] !== null ? (int) $m['tiktok_followers'] : null,
            'nickname' => $m['tiktok_nickname'], 'avatar' => $m['tiktok_avatar'], 'verified_at' => $m['tiktok_verified_at'],
            'check' => $c ? ['id' => (int) $c['id'], 'status' => $c['status'], 'code' => $c['code'], 'handle' => $c['handle'], 'attempts' => (int) $c['attempts'],
                'next_check_at' => $c['next_check_at'], 'last_checked_at' => $c['last_checked_at'], 'last_result' => $c['last_result'],
                'submitted_at' => $c['submitted_at'], 'window_s' => (int) end($sched), 'reason' => $c['reason']] : null,
            'bio_text' => (string) Cfg::get('bio_text'),
        ];
    }

    /** The member's current code (a fresh draft when none is open). */
    public static function code(array $m, bool $fresh = false): array
    {
        if ($m['tiktok_status'] === 'approved') throw ApiError::conflict('Your TikTok profile is already approved.');
        $open = Db::one("SELECT * FROM pm_tiktok_checks WHERE member_id = ? AND status IN ('draft','checking','admin') ORDER BY id DESC LIMIT 1", [$m['id']]);
        if ($open && !$fresh) return self::state($m);
        if ($open && $open['status'] !== 'draft') throw ApiError::conflict('Your profile is being reviewed. Keep the code in your bio.');
        if ($open) Db::run("UPDATE pm_tiktok_checks SET status = 'cancelled' WHERE id = ?", [$open['id']]);
        Db::insert('pm_tiktok_checks', ['member_id' => $m['id'], 'code' => 'WAIZ-' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
            'status' => 'draft', 'created_at' => Day::utcNow()]);
        return self::state(Members::byId((int) $m['id']));
    }

    /** The member pasted their @username or profile link and tapped "Check my bio". */
    public static function submit(array $m, string $input): array
    {
        if ($m['tiktok_status'] === 'approved') throw ApiError::conflict('Your TikTok profile is already approved.');
        $handle = TikTokReader::handleFrom($input);
        $owner = Db::value('SELECT id FROM pm_members WHERE tiktok_handle = ? AND id <> ?', [$handle, $m['id']]);
        if ($owner) throw ApiError::validation(['handle' => 'This TikTok account is already verified by another member.']);
        $c = Db::one("SELECT * FROM pm_tiktok_checks WHERE member_id = ? AND status IN ('draft','checking','admin') ORDER BY id DESC LIMIT 1", [$m['id']]);
        if (!$c) { self::code($m); $c = Db::one("SELECT * FROM pm_tiktok_checks WHERE member_id = ? AND status = 'draft' ORDER BY id DESC LIMIT 1", [$m['id']]); }
        Db::run("UPDATE pm_tiktok_checks SET handle = ?, status = 'checking', attempts = 0, submitted_at = UTC_TIMESTAMP(), next_check_at = UTC_TIMESTAMP(), last_result = '' WHERE id = ?", [$handle, $c['id']]);
        Db::run("UPDATE pm_members SET tiktok_status = 'reviewing' WHERE id = ?", [$m['id']]);
        Log::event('member:' . $m['id'], 'tiktok.submit', 'check:' . $c['id'], ['handle' => $handle]);
        self::attempt((int) $c['id'], true);   // most bios are already visible: answer at once when we can
        return self::state(Members::byId((int) $m['id']));
    }

    /** "Check again" from the app (rate limited by the caller): pull the next check forward. */
    public static function nudge(array $m): array
    {
        $c = Db::one("SELECT * FROM pm_tiktok_checks WHERE member_id = ? AND status = 'checking' ORDER BY id DESC LIMIT 1", [$m['id']]);
        if ($c && (!$c['last_checked_at'] || strtotime($c['last_checked_at'] . ' UTC') < time() - 20)) self::attempt((int) $c['id'], true);
        return self::state(Members::byId((int) $m['id']));
    }

    public static function cancel(array $m): array
    {
        Db::run("UPDATE pm_tiktok_checks SET status = 'cancelled' WHERE member_id = ? AND status IN ('draft','checking','admin')", [$m['id']]);
        if ($m['tiktok_status'] !== 'approved') Db::run("UPDATE pm_members SET tiktok_status = 'none' WHERE id = ?", [$m['id']]);
        return self::state(Members::byId((int) $m['id']));
    }

    /** Keep the old handle reserved, but require the replacement account to pass the normal ownership check. */
    public static function enableAccountChange(int $memberId, string $actor): void
    {
        $db = Db::pdo();
        $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT id, tiktok_status FROM pm_members WHERE id = ? FOR UPDATE');
            $q->execute([$memberId]);
            $m = $q->fetch(PDO::FETCH_ASSOC);
            if (!$m) throw ApiError::notFound('That member');
            if ($m['tiktok_status'] !== 'approved') throw ApiError::conflict('This TikTok account is no longer approved. Refresh the support conversation.');
            $db->prepare("UPDATE pm_tiktok_checks SET status = 'cancelled' WHERE member_id = ? AND status IN ('approved','draft','checking','admin')")
               ->execute([$memberId]);
            $update = $db->prepare("UPDATE pm_members SET tiktok_status = 'none' WHERE id = ? AND tiktok_status = 'approved'");
            $update->execute([$memberId]);
            if ($update->rowCount() !== 1) throw ApiError::conflict('The TikTok account changed while this request was open.');
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        Log::event($actor, 'tiktok.change_enabled', 'member:' . $memberId);
    }

    /** Worker: every check whose next read is due. */
    public static function processDue(int $limit = 4, float $deadline = 0): int
    {
        $n = 0;
        foreach (Db::all("SELECT id FROM pm_tiktok_checks WHERE status = 'checking' AND next_check_at <= UTC_TIMESTAMP() ORDER BY next_check_at LIMIT " . max(1, $limit)) as $r) {
            if ($deadline > 0 && microtime(true) > $deadline) break;
            self::attempt((int) $r['id'], false);
            $n++;
        }
        return $n;
    }

    /** One read of the bio. Found → approved; not yet → the next slot of the schedule; schedule over → a reviewer. */
    private static function attempt(int $checkId, bool $quick): void
    {
        $c = Db::one('SELECT * FROM pm_tiktok_checks WHERE id = ?', [$checkId]);
        if (!$c || $c['status'] !== 'checking') return;
        // Claim the slot first, so two workers never read the same profile at once.
        if (Db::run("UPDATE pm_tiktok_checks SET next_check_at = ? WHERE id = ? AND status = 'checking' AND (next_check_at IS NULL OR next_check_at <= UTC_TIMESTAMP() OR ?)",
            [Day::utcPlus(90), $checkId, $quick ? 1 : 0])->rowCount() !== 1) return;
        $result = ''; $profile = null;
        try {
            $profile = TikTokReader::profile((string) $c['handle'], $quick);
            $found = self::bioHasCode((string) $profile['bio'], (string) $c['code']);
            $result = $found ? 'found' : 'code_missing';
        } catch (ApiError $e) {
            $result = $e->errorCode === 'TIKTOK_NOT_FOUND' ? 'no_account' : 'unreadable';
        } catch (Throwable $e) {
            $result = 'unreadable';
        }
        $attempts = (int) $c['attempts'] + 1;
        Db::run('UPDATE pm_tiktok_checks SET attempts = ?, last_checked_at = UTC_TIMESTAMP(), last_result = ?, bio = ?, followers = ?, nickname = ?, avatar = ? WHERE id = ?',
            [$attempts, $result, mb_substr((string) ($profile['bio'] ?? $c['bio']), 0, 255), $profile['followers'] ?? $c['followers'],
                mb_substr((string) ($profile['nickname'] ?? $c['nickname']), 0, 80), (string) ($profile['avatar'] ?? $c['avatar']), $checkId]);
        if ($result === 'found') { self::approve($checkId, 'system', null); return; }
        if ($result === 'no_account') {
            Db::run("UPDATE pm_tiktok_checks SET status = 'declined', decided_at = UTC_TIMESTAMP(), decided_by = 'system', reason = ? WHERE id = ?", ['No TikTok account @' . $c['handle'] . '.', $checkId]);
            Db::run("UPDATE pm_members SET tiktok_status = 'declined' WHERE id = ?", [$c['member_id']]);
            if ($m = Members::byId((int) $c['member_id'])) Bot::notify($m, 'tiktok_declined', ['reason' => 'No TikTok account @' . $c['handle']]);
            return;
        }
        $sched = (array) Cfg::get('check_schedule');
        $elapsed = time() - strtotime((string) $c['submitted_at'] . ' UTC');
        $next = null;
        foreach ($sched as $s) if ((int) $s > $elapsed + 5) { $next = (int) $s; break; }
        if ($next === null) {
            Db::run("UPDATE pm_tiktok_checks SET status = 'admin', next_check_at = NULL WHERE id = ?", [$checkId]);
            Log::event('system', 'tiktok.to_admin', 'check:' . $checkId, ['last' => $result]);
            return;
        }
        Db::run('UPDATE pm_tiktok_checks SET next_check_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', strtotime((string) $c['submitted_at'] . ' UTC') + $next), $checkId]);
    }

    /** "WAIZ-094944", "waiz 094944", "WAIZ094944" all match; the six digits must be exact. */
    public static function bioHasCode(string $bio, string $code): bool
    {
        $digits = preg_replace('/\D/', '', $code);
        $flat = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bio) ?? '');
        return $digits !== '' && str_contains($flat, 'WAIZ' . $digits);
    }

    /** Approve (system or reviewer). The handle is unique across members. */
    public static function approve(int $checkId, string $actor, ?int $followers): array
    {
        $c = Db::one('SELECT * FROM pm_tiktok_checks WHERE id = ?', [$checkId]);
        if (!$c || !in_array($c['status'], ['checking', 'admin', 'declined'], true)) throw ApiError::conflict('This check is no longer open.');
        $taken = Db::value('SELECT id FROM pm_members WHERE tiktok_handle = ? AND id <> ?', [$c['handle'], $c['member_id']]);
        if ($taken) return self::decline($checkId, $actor, 'This TikTok account is already verified by another member.');
        $f = $followers ?? ($c['followers'] !== null ? (int) $c['followers'] : null);
        Db::transaction(static function () use ($c, $actor, $f, $checkId): void {
            Db::run("UPDATE pm_tiktok_checks SET status = 'approved', decided_at = UTC_TIMESTAMP(), decided_by = ?, followers = ? WHERE id = ?", [mb_substr($actor, 0, 64), $f, $checkId]);
            Db::run("UPDATE pm_members SET tiktok_handle = ?, tiktok_status = 'approved', tiktok_followers = ?, tiktok_nickname = ?, tiktok_avatar = ?, tiktok_verified_at = UTC_TIMESTAMP(),
                     agent_handle = COALESCE(agent_handle, ?) WHERE id = ?", [$c['handle'], $f, $c['nickname'], $c['avatar'], Agents::freeHandle((string) $c['handle'], (int) $c['member_id']), $c['member_id']]);
        });
        Log::event($actor, 'tiktok.approve', 'check:' . $checkId, ['handle' => $c['handle'], 'followers' => $f]);
        if ($m = Members::byId((int) $c['member_id'])) Bot::notify($m, 'tiktok_approved', ['handle' => $c['handle']]);
        return ['ok' => true];
    }

    public static function decline(int $checkId, string $actor, string $reason): array
    {
        $c = Db::one('SELECT * FROM pm_tiktok_checks WHERE id = ?', [$checkId]);
        if (!$c || !in_array($c['status'], ['checking', 'admin'], true)) throw ApiError::conflict('This check is no longer open.');
        $reason = mb_substr(trim($reason) ?: 'We could not confirm that this TikTok account is yours.', 0, 255);
        Db::run("UPDATE pm_tiktok_checks SET status = 'declined', decided_at = UTC_TIMESTAMP(), decided_by = ?, reason = ? WHERE id = ?", [mb_substr($actor, 0, 64), $reason, $checkId]);
        Db::run("UPDATE pm_members SET tiktok_status = 'declined' WHERE id = ? AND tiktok_status <> 'approved'", [$c['member_id']]);
        Log::event($actor, 'tiktok.decline', 'check:' . $checkId, ['reason' => $reason]);
        if ($m = Members::byId((int) $c['member_id'])) Bot::notify($m, 'tiktok_declined', ['reason' => $reason]);
        return ['ok' => true];
    }

    /** The reviewer's queue (and recent decisions). */
    public static function adminList(string $status = 'open', int $limit = 100): array
    {
        $where = $status === 'open' ? "c.status IN ('admin','checking')" : ($status === 'all' ? '1=1' : 'c.status = ' . Db::pdo()->quote($status));
        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'member_id' => (int) $r['member_id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'tg_username' => $r['tg_username'],
            'handle' => $r['handle'], 'url' => 'https://www.tiktok.com/@' . $r['handle'], 'code' => $r['code'], 'status' => $r['status'], 'attempts' => (int) $r['attempts'],
            'last_result' => $r['last_result'], 'last_checked_at' => $r['last_checked_at'], 'bio' => $r['bio'], 'followers' => $r['followers'] !== null ? (int) $r['followers'] : null,
            'nickname' => $r['nickname'], 'avatar' => $r['avatar'], 'submitted_at' => $r['submitted_at'], 'decided_at' => $r['decided_at'], 'decided_by' => $r['decided_by'],
            'reason' => $r['reason'], 'agent_status' => $r['agent_status'],
        ], Db::all("SELECT c.*, m.first_name, m.last_name, m.tg_username, m.agent_status FROM pm_tiktok_checks c JOIN pm_members m ON m.id = c.member_id
                      WHERE $where AND c.status <> 'draft' ORDER BY c.status = 'admin' DESC, c.submitted_at DESC LIMIT " . max(1, min(500, $limit))));
    }

    /** Reviewer: set a verified member's follower count (it decides the agent rate tier). */
    public static function setFollowers(int $memberId, int $followers, string $actor): array
    {
        Db::run("UPDATE pm_members SET tiktok_followers = ? WHERE id = ? AND tiktok_status = 'approved'", [max(0, $followers), $memberId]);
        Log::event($actor, 'tiktok.followers', 'member:' . $memberId, ['followers' => $followers]);
        return ['ok' => true];
    }
}

/** TikTok campaigns (what a clip is for, its rules and its rate). */
final class Campaigns
{
    public static function seed(): void
    {
        if (Db::value('SELECT COUNT(*) FROM pm_campaigns')) return;
        Db::insert('pm_campaigns', ['title' => 'Promote Waiz Earn apps on TikTok', 'brief' => 'Show how you earn with Waiz Earn apps — Pald Earn, Learnify and Hearnify. Real screens, your own voice, one clear call to action.',
            'rules' => json_encode(['Your own TikTok account (verified in Promoters)', 'Apps.WaizEarn.com in your bio', 'Public video, posted in the last 14 days',
                'Show the real app — no fake earnings or edited balances', 'Say how to start: open the link in your bio'], JSON_UNESCAPED_UNICODE),
            'views_per_usd' => 5000, 'min_views' => 5000, 'max_usd' => 50, 'status' => 'active', 'sort' => 0, 'created_at' => Day::utcNow(), 'updated_at' => Day::utcNow()]);
    }

    /** Open campaigns — a campaign whose total budget is used up takes no new clips. */
    public static function active(): array
    {
        $open = array_filter(Db::all("SELECT * FROM pm_campaigns WHERE status = 'active' ORDER BY sort, id"), [self::class, 'hasBudget']);
        return array_values(array_map([self::class, 'view'], $open));
    }

    public static function hasBudget(array $c): bool
    {
        return $c['budget_usd'] === null || self::spent((int) $c['id']) < Cash::micro((float) $c['budget_usd']);
    }

    public static function all(): array { return array_map([self::class, 'view'], Db::all('SELECT * FROM pm_campaigns ORDER BY sort, id')); }

    public static function view(array $c): array
    {
        return ['id' => (int) $c['id'], 'title' => $c['title'], 'brief' => $c['brief'], 'rules' => json_decode((string) $c['rules'], true) ?: [],
            'views_per_usd' => (int) $c['views_per_usd'], 'min_views' => (int) $c['min_views'], 'max_usd' => (float) $c['max_usd'], 'status' => $c['status'],
            'budget_usd' => $c['budget_usd'] !== null ? (float) $c['budget_usd'] : null, 'sort' => (int) $c['sort']];
    }

    public static function save(array $in, string $actor): array
    {
        $row = ['title' => mb_substr(trim((string) ($in['title'] ?? '')), 0, 120), 'brief' => mb_substr(trim((string) ($in['brief'] ?? '')), 0, 2000),
            'rules' => json_encode(array_values(array_filter(array_map(static fn($r) => mb_substr(trim((string) $r), 0, 160), (array) ($in['rules'] ?? [])))), JSON_UNESCAPED_UNICODE),
            'views_per_usd' => max(100, min(1_000_000, (int) ($in['views_per_usd'] ?? 5000))), 'min_views' => max(0, (int) ($in['min_views'] ?? 5000)),
            'max_usd' => max(0, min(10000, round((float) ($in['max_usd'] ?? 50), 2))), 'status' => in_array($in['status'] ?? '', ['active', 'paused', 'ended'], true) ? $in['status'] : 'active',
            'budget_usd' => isset($in['budget_usd']) && $in['budget_usd'] !== '' && $in['budget_usd'] !== null ? max(0, round((float) $in['budget_usd'], 2)) : null,
            'sort' => (int) ($in['sort'] ?? 0), 'updated_at' => Day::utcNow()];
        if ($row['title'] === '') throw ApiError::validation(['title' => 'Give the campaign a title.']);
        $id = (int) ($in['id'] ?? 0);
        if ($id > 0) Db::update('pm_campaigns', $row, 'id = ?', [$id]);
        else $id = (int) Db::insert('pm_campaigns', $row + ['created_at' => Day::utcNow()]);
        Log::event($actor, 'campaign.save', 'campaign:' . $id, ['title' => $row['title']]);
        return self::view(Db::one('SELECT * FROM pm_campaigns WHERE id = ?', [$id]));
    }

    public static function spent(int $id): int
    {
        return (int) Db::value("SELECT COALESCE(SUM(reward_micro), 0) FROM pm_clips WHERE campaign_id = ? AND status IN ('approved','recount')", [$id]);
    }
}

/** Clip submissions: the member's own TikTok post, reviewed by a person who enters the views. */
final class Clips
{
    /** Pending clips a member may have at once, and new clips per Manila day. */
    private const MAX_PENDING = 5;
    private const MAX_PER_DAY = 5;

    public static function submit(array $m, string $url, int $campaignId): array
    {
        if ($m['tiktok_status'] !== 'approved' || !$m['tiktok_handle']) throw new ApiError('TIKTOK_REQUIRED', 'Verify your TikTok profile first.', 409);
        $camp = $campaignId > 0 ? Db::one("SELECT * FROM pm_campaigns WHERE id = ? AND status = 'active'", [$campaignId]) : Db::one("SELECT * FROM pm_campaigns WHERE status = 'active' ORDER BY sort, id LIMIT 1");
        if (!$camp) throw ApiError::conflict('No campaign is open right now.');
        if (!Campaigns::hasBudget($camp)) throw ApiError::conflict('This campaign’s budget is used up. Pick another campaign.');
        if ((int) Db::value("SELECT COUNT(*) FROM pm_clips WHERE member_id = ? AND status IN ('review','recount')", [$m['id']]) >= self::MAX_PENDING)
            throw new ApiError('RATE_LIMITED', 'You have ' . self::MAX_PENDING . ' clips waiting for review. Wait for a decision first.', 429);
        [$from] = Day::utcRange(Day::today());
        if ((int) Db::value('SELECT COUNT(*) FROM pm_clips WHERE member_id = ? AND created_at >= ?', [$m['id'], $from]) >= self::MAX_PER_DAY)
            throw new ApiError('RATE_LIMITED', 'You can submit ' . self::MAX_PER_DAY . ' clips a day. Try again tomorrow.', 429);
        $p = TikTokUrl::parse(trim($url));
        if ($p['kind'] === 'short') {
            $r = TikTokUrl::resolveShort((string) $p['canonical']);
            if (empty($r['ok'])) throw ApiError::validation(['url' => 'That link did not open a TikTok video. Copy the link from the video’s Share button.']);
            $p = ['kind' => 'video', 'video_id' => $r['video_id'], 'username' => $r['username'], 'canonical' => $r['canonical']];
        }
        if ($p['kind'] !== 'video' || empty($p['video_id'])) throw ApiError::validation(['url' => 'Paste the link of one TikTok video.']);
        $vid = (string) $p['video_id'];
        if (Db::value('SELECT id FROM pm_clips WHERE video_id = ?', [$vid])) throw ApiError::validation(['url' => 'This video was already submitted.']);
        $posted = TikTokReader::postedAt($vid);
        $maxAge = (int) Cfg::get('clip_max_age_days');
        if ($posted !== null && $posted < time() - $maxAge * 86400) throw ApiError::validation(['url' => 'Submit videos posted in the last ' . $maxAge . ' days.']);
        $handle = (string) $m['tiktok_handle'];
        $author = strtolower((string) ($p['username'] ?? ''));
        $caption = ''; $thumb = ''; $autoViews = null;
        // The video page carries the author, caption, cover and TikTok's own view count (2026: oEmbed no longer returns
        // the author). When TikTok will not show it to us, oEmbed still proves the video exists and is public, and the
        // reviewer confirms the author from the embedded player.
        try {
            $v = TikTokReader::video($vid, $author ?: $handle);
            if ($v['author'] !== '') $author = $v['author'];
            $caption = $v['caption']; $thumb = $v['cover']; $autoViews = $v['views'];
            if (!$posted && $v['created_at'] > 0) $posted = $v['created_at'];
        } catch (ApiError $e) {
            if ($e->errorCode === 'VIDEO_NOT_PUBLIC') throw ApiError::validation(['url' => 'That video is not public. Make it public, then submit again.']);
            try { TikTokReader::oembed('https://www.tiktok.com/@' . ($author ?: $handle) . '/video/' . $vid); }
            catch (ApiError $e2) { if ($e2->errorCode === 'VIDEO_NOT_PUBLIC') throw ApiError::validation(['url' => 'That video is not public. Make it public, then submit again.']); }
        }
        if ($author !== '' && $author !== $handle) throw ApiError::validation(['url' => 'This video is from @' . $author . '. Submit videos from your verified account @' . $handle . '.']);
        if ($posted !== null && $posted < time() - $maxAge * 86400) throw ApiError::validation(['url' => 'Submit videos posted in the last ' . $maxAge . ' days.']);
        $bioOk = null;
        if (Cfg::get('bio_required')) {
            try { $bioOk = self::bioShowsLink(TikTokReader::profile($handle, true)['bio'], (string) $m['agent_handle']) ? 1 : 0; } catch (Throwable $e) { $bioOk = null; }
            if ($bioOk === 0) throw ApiError::validation(['url' => 'Add “' . Cfg::get('bio_text') . '” to your TikTok bio first — then submit again.']);
        }
        $id = (int) Db::insert('pm_clips', ['member_id' => $m['id'], 'campaign_id' => $camp['id'], 'video_id' => $vid, 'url' => 'https://www.tiktok.com/@' . $handle . '/video/' . $vid,
            'author' => $author ?: $handle, 'caption' => mb_substr($caption, 0, 500), 'thumb' => $thumb, 'posted_at' => $posted ? gmdate('Y-m-d H:i:s', $posted) : null,
            'status' => 'review', 'bio_ok' => $bioOk, 'auto_views' => $autoViews, 'auto_read_at' => $autoViews !== null ? Day::utcNow() : null,
            'created_at' => Day::utcNow(), 'updated_at' => Day::utcNow()]);
        Log::event('member:' . $m['id'], 'clip.submit', 'clip:' . $id, ['video' => $vid]);
        return self::view(Db::one('SELECT * FROM pm_clips WHERE id = ?', [$id]));
    }

    /** "apps.waizearn.com" (any case, with or without https:// or www.) — the member's own link counts too. */
    public static function bioShowsLink(string $bio, string $agentHandle = ''): bool
    {
        $b = strtolower(preg_replace('/\s+/', '', $bio) ?? '');
        $need = strtolower(preg_replace('/\s+/', '', (string) Cfg::get('bio_text')) ?? '');
        return $need !== '' && str_contains($b, $need);
    }

    public static function reward(int $views, array $camp): int
    {
        if ($views < (int) $camp['min_views'] || (int) $camp['views_per_usd'] <= 0) return 0;
        $micro = intdiv($views * Cash::MICRO, (int) $camp['views_per_usd']);
        return (int) min($micro, Cash::micro((float) $camp['max_usd']));
    }

    public static function view(array $c, bool $public = false): array
    {
        $v = ['id' => (int) $c['id'], 'video_id' => $c['video_id'], 'url' => $c['url'], 'author' => $c['author'], 'caption' => $c['caption'], 'thumb' => $c['thumb'],
            'status' => $c['status'], 'views' => (int) $c['views'], 'reward_micro' => (int) $c['reward_micro'], 'posted_at' => $c['posted_at'], 'reviewed_at' => $c['reviewed_at'],
            'featured' => (bool) $c['featured']];
        if ($public) { unset($v['reward_micro']); return $v; } // what a member earned stays private
        $recountAfter = (int) Cfg::get('recount_after_days');
        $v += ['reason' => $c['reason'], 'created_at' => $c['created_at'], 'recounts' => (int) $c['recounts'],
            'can_recount' => $c['status'] === 'approved' && (int) $c['recounts'] < (int) Cfg::get('recounts') && $c['reviewed_at'] && strtotime($c['reviewed_at'] . ' UTC') <= time() - $recountAfter * 86400,
            'recount_from' => $c['reviewed_at'] ? gmdate('Y-m-d H:i:s', strtotime($c['reviewed_at'] . ' UTC') + $recountAfter * 86400) : null];
        return $v;
    }

    public static function mine(array $m): array
    {
        return array_map([self::class, 'view'], Db::all('SELECT * FROM pm_clips WHERE member_id = ? ORDER BY id DESC LIMIT 50', [$m['id']]));
    }

    /** Approved, public clips for everyone to watch and learn from (newest first; featured first). */
    public static function gallery(int $limit = 24, int $before = 0): array
    {
        $rows = Db::all("SELECT c.*, m.tiktok_nickname FROM pm_clips c JOIN pm_members m ON m.id = c.member_id
                          WHERE c.status IN ('approved','recount') AND c.is_public = 1" . ($before > 0 ? ' AND c.id < ' . $before : '') . '
                          ORDER BY ' . ($before > 0 ? '' : 'c.featured DESC, ') . 'c.id DESC LIMIT ' . max(1, min(60, $limit)));
        return array_map(static fn(array $c): array => self::view($c, true) + ['nickname' => $c['tiktok_nickname']], $rows);
    }

    public static function requestRecount(array $m, int $id): array
    {
        $c = Db::one('SELECT * FROM pm_clips WHERE id = ? AND member_id = ?', [$id, $m['id']]);
        if (!$c) throw ApiError::notFound('That clip');
        if (!self::view($c)['can_recount']) throw ApiError::conflict('A recount is not available for this clip yet.');
        Db::run("UPDATE pm_clips SET status = 'recount', recount_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = ?", [$id]);
        Log::event('member:' . $m['id'], 'clip.recount', 'clip:' . $id);
        return self::view(Db::one('SELECT * FROM pm_clips WHERE id = ?', [$id]));
    }

    /** Worker: read TikTok's own view count for clips in review — a suggestion for the reviewer, never the decision. */
    public static function autoRead(int $limit = 3, float $deadline = 0): int
    {
        $n = 0;
        foreach (Db::all("SELECT * FROM pm_clips WHERE status IN ('review','recount') AND (auto_read_at IS NULL OR auto_read_at < UTC_TIMESTAMP() - INTERVAL 6 HOUR) ORDER BY id LIMIT " . max(1, $limit)) as $c) {
            if ($deadline > 0 && microtime(true) > $deadline) break;
            $views = null; $thumb = $c['thumb'];
            try { $v = TikTokReader::video((string) $c['video_id'], (string) $c['author']); $views = $v['views']; if ($thumb === '' && $v['cover'] !== '') $thumb = $v['cover']; } catch (Throwable $e) {}
            Db::run('UPDATE pm_clips SET auto_views = COALESCE(?, auto_views), thumb = ?, auto_read_at = UTC_TIMESTAMP() WHERE id = ?', [$views, $thumb, $c['id']]);
            $n++;
        }
        return $n;
    }

    public static function adminList(string $status = 'open', int $limit = 100): array
    {
        $where = $status === 'open' ? "c.status IN ('review','recount')" : ($status === 'all' ? '1=1' : 'c.status = ' . Db::pdo()->quote($status));
        $rows = Db::all("SELECT c.*, m.first_name, m.last_name, m.tg_username, m.tiktok_handle, m.tiktok_followers, p.title AS campaign, p.views_per_usd, p.min_views, p.max_usd
                           FROM pm_clips c JOIN pm_members m ON m.id = c.member_id LEFT JOIN pm_campaigns p ON p.id = c.campaign_id
                          WHERE $where ORDER BY c.status = 'review' DESC, c.created_at ASC LIMIT " . max(1, min(500, $limit)));
        return array_map(static fn(array $c): array => self::view($c) + ['member_id' => (int) $c['member_id'], 'name' => trim($c['first_name'] . ' ' . $c['last_name']),
            'tg_username' => $c['tg_username'], 'handle' => $c['tiktok_handle'], 'followers' => $c['tiktok_followers'] !== null ? (int) $c['tiktok_followers'] : null,
            'campaign' => $c['campaign'], 'views_per_usd' => (int) ($c['views_per_usd'] ?? 5000), 'min_views' => (int) ($c['min_views'] ?? 5000), 'max_usd' => (float) ($c['max_usd'] ?? 50),
            'auto_views' => $c['auto_views'] !== null ? (int) $c['auto_views'] : null, 'auto_read_at' => $c['auto_read_at'], 'bio_ok' => $c['bio_ok'] !== null ? (int) $c['bio_ok'] : null,
            'paid_views' => (int) $c['paid_views'], 'is_public' => (bool) $c['is_public'], 'embed' => 'https://www.tiktok.com/player/v1/' . $c['video_id'] . '?description=1&music_info=1&rel=0'], $rows);
    }

    /** approve (views typed by the reviewer → reward, only the increase on a recount) or decline. */
    public static function decide(int $id, string $decision, int $views, bool $public, string $reason, string $actor): array
    {
        $out = Db::transaction(static function () use ($id, $decision, $views, $public, $reason, $actor): array {
            $c = Db::one('SELECT * FROM pm_clips WHERE id = ? FOR UPDATE', [$id]);
            if (!$c) throw ApiError::notFound('That clip');
            if (!in_array($c['status'], ['review', 'recount'], true)) throw ApiError::conflict('This clip was already decided.');
            if ($decision === 'decline') {
                $reason = mb_substr(trim($reason) ?: 'This clip does not meet the campaign rules.', 0, 255);
                // A declined recount keeps the reward already given; only the new count is refused.
                Db::run('UPDATE pm_clips SET status = ?, reason = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = ?',
                    [$c['status'] === 'recount' ? 'approved' : 'declined', $reason, mb_substr($actor, 0, 64), $id]);
                return ['clip' => $c, 'paid' => 0, 'declined' => true, 'reason' => $reason];
            }
            // The campaign row is locked so two approvals at once cannot both spend the last of its budget.
            $camp = Db::one('SELECT * FROM pm_campaigns WHERE id = ? FOR UPDATE', [$c['campaign_id']]) ?: ['views_per_usd' => Cfg::get('views_per_usd'), 'min_views' => Cfg::get('clip_min_views'), 'max_usd' => Cfg::get('clip_max_usd')];
            $views = max($views, (int) $c['paid_views']);
            $total = self::reward($views, $camp);
            $delta = max(0, $total - (int) $c['reward_micro']);
            // "Total budget" (Dashboard › Promoters › Campaigns): what the campaign's clips can still earn, all together.
            $capped = false;
            if (isset($camp['id']) && ($camp['budget_usd'] ?? null) !== null) {
                $left = max(0, Cash::micro((float) $camp['budget_usd']) - Campaigns::spent((int) $camp['id']));
                if ($delta > $left) { $delta = $left; $capped = true; }
            }
            $n = (int) $c['recounts'] + ($c['status'] === 'recount' ? 1 : 0);
            if ($delta > 0) Ledger::credit((int) $c['member_id'], 'clip', 'clip:' . $id . ':' . $n, $delta, (int) Cfg::get('clip_hold_days'), 'TikTok clip · ' . number_format($views) . ' views');
            Db::run('UPDATE pm_clips SET status = \'approved\', views = ?, paid_views = ?, reward_micro = ?, is_public = ?, recounts = ?, reason = \'\', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = ?',
                [$views, $views, (int) $c['reward_micro'] + $delta, $public ? 1 : 0, $n, mb_substr($actor, 0, 64), $id]);
            if ($delta > 0) Db::run('INSERT INTO pm_daily (member_id, day, clip_micro) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE clip_micro = clip_micro + VALUES(clip_micro)', [$c['member_id'], Day::today(), $delta]);
            return ['clip' => $c, 'paid' => $delta, 'views' => $views, 'declined' => false, 'capped' => $capped];
        });
        Log::event($actor, 'clip.' . ($out['declined'] ? 'decline' : 'approve'), 'clip:' . $id, ['views' => $out['views'] ?? null, 'paid_micro' => $out['paid'], 'reason' => $out['reason'] ?? '']);
        if ($m = Members::byId((int) $out['clip']['member_id'])) {
            if ($out['declined']) Bot::notify($m, 'clip_declined', ['reason' => $out['reason']]);
            else Bot::notify($m, 'clip_approved', ['views' => $out['views'], 'amount' => Cash::usd($out['paid']), 'hold' => (int) Cfg::get('clip_hold_days')]);
        }
        return ['ok' => true, 'paid_micro' => $out['paid'], 'capped' => !empty($out['capped'])];
    }

    public static function setFlags(int $id, ?bool $public, ?bool $featured, string $actor): array
    {
        $set = [];
        if ($public !== null) $set['is_public'] = $public ? 1 : 0;
        if ($featured !== null) $set['featured'] = $featured ? 1 : 0;
        if ($set) Db::update('pm_clips', $set + ['updated_at' => Day::utcNow()], 'id = ?', [$id]);
        Log::event($actor, 'clip.flags', 'clip:' . $id, $set);
        return ['ok' => true];
    }
}

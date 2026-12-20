<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use PDO;
use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Config;
use Waiz\Promoters\Lib\Db;
use Waiz\Promoters\Lib\Request;

/**
 * My admin anonymity (01-WaizEarn kit, part 4 — 2026-12-19).
 *
 * A verified Telegram administrator of a group connected to @waizearn_bot turns their OWN "Remain anonymous" on or off
 * in Promoters › Settings › My communities. @waizearn_bot is the actor that applies the change, never its target.
 * Nothing else changes: not the bot's own visibility, channel signatures, posting identity, privacy mode, broadcast
 * subscriptions or any other administrator. Release flag: Cfg admin_anon (Dashboard › Promoters › Settings), off by default.
 *
 * Every write:
 *  - a real, active, recent Telegram session (never the demo account);
 *  - the chat is re-resolved from the active company rows of waiz_bot_broadcast_chats (candidates, never authorization),
 *    its type checked with getChat, the member and the bot re-read with getChatMember right before acting;
 *  - one write per chat and member at a time (GET_LOCK), an idempotency key, and a signed, expiring version of the rights
 *    the member saw: any change in between asks for a refresh;
 *  - the complete allowlisted rights snapshot goes back unchanged and only is_anonymous differs. An unknown right, a
 *    missing field or an all-false payload refuses the change (Telegram reads all-false as "demote");
 *  - promoteChatMember once, then a read-back: success only when the same administrator shows the new state with every
 *    other right and the title unchanged. Drift freezes further writes for that chat and member and alerts the team
 *    privately (Dashboard › Promoters › Settings);
 *  - private audit rows with opaque references only, kept 30 days. Nothing is ever posted in the group.
 */
final class Anonymity
{
    /** Rights of a supergroup administrator, sent back exactly as read (Bot API promoteChatMember). */
    public const SUPERGROUP_RIGHTS = ['can_manage_chat', 'can_delete_messages', 'can_manage_video_chats', 'can_restrict_members', 'can_promote_members',
        'can_change_info', 'can_invite_users', 'can_post_stories', 'can_edit_stories', 'can_delete_stories', 'can_pin_messages', 'can_manage_topics'];
    /** Rights Telegram reports for channels only: true on a supergroup administrator is an incompatible snapshot. */
    private const CHANNEL_ONLY = ['can_post_messages', 'can_edit_messages', 'can_manage_direct_messages'];
    /** Fields of a chat member that are read, never forwarded. */
    private const READ_ONLY = ['status', 'user', 'can_be_edited', 'is_anonymous', 'custom_title', 'until_date'];
    public const BOT_USERNAME = 'waizearn_bot';
    private const PAGE = 10;
    private const MAX_CANDIDATES = 60;
    private const VERSION_TTL = 600;     // a list is good for 10 minutes; after that the member refreshes
    private const FRESH_AUTH = 3600;     // a write needs Telegram launch data from the last hour
    private const AUDIT_DAYS = 30;
    /** Outcomes kept for an idempotency key (a retry gets the same answer); the retryable ones run again. */
    private const FINAL = ['verified', 'already', 'refused', 'conflict'];

    /** Tests: the main database (waiz_bot_broadcast_chats) to read instead of waizMainPdo(). */
    public static ?PDO $main = null;

    public static function enabled(): bool { return (bool) Cfg::get('admin_anon'); }

    // ------------------------------------------------------------------ read
    /** The member's own communities: only chats where Telegram confirms they are an administrator (or the owner). */
    public static function list(array $m, int $cursor = 0): array
    {
        $session = self::gate($m, false);
        $bot = AnonBot::identity();
        $tg = (int) $m['telegram_id'];
        $rows = self::candidates();
        $cursor = max(0, min($cursor, count($rows)));
        $chats = []; $next = null; $retry = 0; $unchecked = 0;
        foreach (array_slice($rows, $cursor, self::PAGE) as $i => $row) {
            $seen = self::inspect($row, $tg, (int) $m['id'], $bot);
            if ($seen['retry_after'] > 0) { $retry = $seen['retry_after']; $next = $cursor + $i; break; }
            if ($seen['unchecked']) $unchecked++;
            if ($seen['view'] !== null) $chats[] = $seen['view'];
        }
        if ($next === null && $cursor + self::PAGE < count($rows)) $next = $cursor + self::PAGE;
        return ['chats' => $chats, 'next' => $next, 'retry_after' => $retry, 'unchecked' => $unchecked, 'fresh' => $session['fresh'], 'bot' => '@' . $bot['username']];
    }

    /** One candidate. A chat the member is not an administrator of is never shown, not even as "locked". */
    private static function inspect(array $row, int $tg, int $mid, array $bot): array
    {
        $chatId = (int) $row['chat_id'];
        $out = ['view' => null, 'retry_after' => 0, 'unchecked' => false];
        $a = AnonBot::call('getChatMember', ['chat_id' => $chatId, 'user_id' => $tg]);
        if (!$a['ok']) {
            if ($a['code'] === 429) $out['retry_after'] = max(1, $a['retry_after']);
            elseif ($a['timeout'] || $a['code'] === 0) $out['unchecked'] = true;
            return $out;   // 400 / 403: not a member, the bot left or the group moved — nothing is confirmed
        }
        $actor = is_array($a['result']) ? $a['result'] : [];
        $status = (string) ($actor['status'] ?? '');
        if (($status !== 'administrator' && $status !== 'creator') || (int) ($actor['user']['id'] ?? 0) !== $tg) return $out;
        $type = (string) ($row['chat_type'] ?? '');
        $reason = self::typeReason($type);
        $version = null;
        if ($reason === '') {
            // The member's own answer decides first (owner, not editable by the bot …); the bot is read only when it matters.
            $own = self::evaluate($actor, [], $tg)['reason'];
            if ($own !== 'bot_not_admin') $reason = $own;
            else {
                $b = AnonBot::call('getChatMember', ['chat_id' => $chatId, 'user_id' => $bot['id']]);
                if (!$b['ok'] && $b['code'] === 429) { $out['retry_after'] = max(1, $b['retry_after']); return $out; }
                if (!$b['ok']) $reason = $b['code'] === 403 ? 'bot_not_in_chat' : 'telegram_unreachable';
                else {
                    $ev = self::evaluate($actor, is_array($b['result']) ? $b['result'] : [], $tg);
                    $reason = $ev['reason'];
                    if ($reason === '' && self::frozen($chatId, $mid)) $reason = 'frozen';
                    if ($reason === '') $version = self::version($chatId, $tg, (bool) $actor['is_anonymous'], self::digest($actor, $ev['snapshot']));
                }
            }
        }
        $out['view'] = self::view($row, $actor, $type, $reason, $version);
        return $out;
    }

    // ------------------------------------------------------------------ write
    /** POST {chat, anonymous, expect, version, key}: set the member's own switch to an explicit state (never a toggle). */
    public static function set(array $m, array $in): array
    {
        self::gate($m, true);
        $extra = array_diff(array_keys($in), ['chat', 'anonymous', 'expect', 'version', 'key']);
        if ($extra) throw ApiError::validation(['request' => 'Only your own "Remain anonymous" switch can be changed here.'], 'This request carries fields that are not accepted.');
        $ref = (string) ($in['chat'] ?? '');
        $key = (string) ($in['key'] ?? '');
        $version = (string) ($in['version'] ?? '');
        $errors = [];
        if (!preg_match('/^[A-Za-z0-9_-]{22}$/D', $ref)) $errors['chat'] = 'Choose a community from the list.';
        if (!is_bool($in['anonymous'] ?? null)) $errors['anonymous'] = 'Choose on or off.';
        if (!is_bool($in['expect'] ?? null)) $errors['expect'] = 'Refresh the list and try again.';
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $key)) $errors['key'] = 'Refresh the list and try again.';
        if (!preg_match('/^\d{10}\.[A-Za-z0-9_-]{32}$/D', $version)) $errors['version'] = 'Refresh the list and try again.';
        if ($errors) throw ApiError::validation($errors);
        $mid = (int) $m['id'];
        $tg = (int) $m['telegram_id'];
        $desired = (bool) $in['anonymous'];
        $idem = hash('sha256', 'anon|' . $mid . '|' . $key);
        if (($old = self::stored($idem, $ref, $desired)) !== null) return $old;
        $row = self::resolve($ref);
        if (!$row) throw new ApiError('NOT_FOUND', 'That community is not connected to @' . self::BOT_USERNAME . '.', 404);
        $chatId = (int) $row['chat_id'];
        $lock = 'pm_anon:' . $chatId . ':' . $tg;
        if ((int) Db::value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            throw new ApiError('BUSY', 'A change for this community is still being checked. Try again in a moment.', 409, true);
        }
        try {
            if (($old = self::stored($idem, $ref, $desired)) !== null) return $old;   // a twin request finished first
            $result = self::apply($m, $row, $desired, (bool) $in['expect'], $version, $ref);
            if (in_array($result['outcome'], self::FINAL, true) && empty($result['retry'])) {
                Db::run('INSERT IGNORE INTO pm_anon_requests (idem, member_id, chat_ref, desired, result, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                    [$idem, $mid, $ref, $desired ? 1 : 0, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
            }
            self::prune();
            return $result;
        } finally {
            try { Db::value('SELECT RELEASE_LOCK(?)', [$lock]); } catch (Throwable $e) {}
        }
    }

    private static function apply(array $m, array $row, bool $desired, bool $expect, string $version, string $ref): array
    {
        $chatId = (int) $row['chat_id'];
        $tg = (int) $m['telegram_id'];
        $mid = (int) $m['id'];
        $type = (string) ($row['chat_type'] ?? '');
        $done = static fn(string $outcome, string $reason = '', ?array $view = null, array $extra = []): array
            => ['outcome' => $outcome, 'ok' => $outcome === 'verified' || $outcome === 'already', 'reason' => $reason, 'chat' => $view, 'ref' => $ref] + $extra;
        if (self::frozen($chatId, $mid)) return $done('refused', 'frozen');
        try { $bot = AnonBot::identity(); }
        catch (ApiError $e) {
            $why = match ($e->errorCode) { 'WRONG_BOT' => 'wrong_bot', 'SERVICE_NOT_CONFIGURED' => 'not_configured', default => 'telegram_unreachable' };
            return $done('refused', $why, null, $why === 'telegram_unreachable' ? ['retry' => true] : []);
        }
        if ($tg === $bot['id']) return $done('refused', 'bot_target');
        $c = AnonBot::call('getChat', ['chat_id' => $chatId]);
        if (!$c['ok']) return self::failure($c, $done, false);
        $type = (string) ($c['result']['type'] ?? '');
        if (($tr = self::typeReason($type)) !== '') return $done('refused', $tr);
        $a = AnonBot::call('getChatMember', ['chat_id' => $chatId, 'user_id' => $tg]);
        if (!$a['ok']) return self::failure($a, $done, true);
        $actor = is_array($a['result']) ? $a['result'] : [];
        $b = AnonBot::call('getChatMember', ['chat_id' => $chatId, 'user_id' => $bot['id']]);
        if (!$b['ok']) return self::failure($b, $done, false);
        $ev = self::evaluate($actor, is_array($b['result']) ? $b['result'] : [], $tg);
        if ($ev['reason'] !== '') {
            self::audit($mid, $chatId, is_bool($actor['is_anonymous'] ?? null) ? $actor['is_anonymous'] : null, null, $desired, 'refused:' . $ev['reason'], '');
            $listed = in_array((string) ($actor['status'] ?? ''), ['administrator', 'creator'], true) && (int) ($actor['user']['id'] ?? 0) === $tg;
            return $done('refused', $ev['reason'], $listed ? self::view($row, $actor, $type, $ev['reason'], null) : null, $ev['missing'] ? ['missing' => $ev['missing']] : []);
        }
        $before = (bool) $actor['is_anonymous'];
        $digest = self::digest($actor, $ev['snapshot']);
        $fresh = self::view($row, $actor, $type, '', self::version($chatId, $tg, $before, $digest));
        // Already in the requested state (a retry after a lost answer, another device): verified, and Telegram is not called.
        if ($before === $desired) {
            self::audit($mid, $chatId, $before, $before, $desired, 'already', $digest);
            return $done('already', '', $fresh);
        }
        // The member decided on what they saw: the same state and the same rights, inside the version's lifetime.
        if ($before !== $expect || !self::versionOk($version, $chatId, $tg, $expect, $digest)) return $done('stale', 'stale', $fresh, ['retry' => true]);
        $payload = ['chat_id' => $chatId, 'user_id' => $tg, 'is_anonymous' => $desired] + $ev['snapshot'];
        self::assertPayload($payload, $ev['snapshot']);
        self::audit($mid, $chatId, $before, null, $desired, 'attempt', $digest);
        $res = AnonBot::call('promoteChatMember', $payload, 12);
        // Read back whatever Telegram answered: a timeout can hide a write that happened, and an "ok" alone proves nothing.
        $r = AnonBot::call('getChatMember', ['chat_id' => $chatId, 'user_id' => $tg]);
        if (!$r['ok']) {
            self::audit($mid, $chatId, $before, null, $desired, 'pending', $digest);
            return $done('pending', 'readback_failed', null, ['retry' => true]);
        }
        $after = is_array($r['result']) ? $r['result'] : [];
        $drift = self::drift($actor, $after, $ev['snapshot'], $tg);
        if ($drift) {
            // Someone else changed this administrator at the same moment (Telegram has no compare-and-swap): stop here.
            self::freeze($chatId, $mid, 'drift', implode(', ', $drift));
            self::audit($mid, $chatId, $before, is_bool($after['is_anonymous'] ?? null) ? $after['is_anonymous'] : null, $desired, 'conflict', $digest);
            Log::event('system', 'anon.frozen', 'member:' . $mid, ['chat' => self::ref($chatId), 'changed' => $drift]);
            $still = in_array((string) ($after['status'] ?? ''), ['administrator', 'creator'], true) && (int) ($after['user']['id'] ?? 0) === $tg;
            return $done('conflict', 'frozen', $still ? self::view($row, $after, $type, 'frozen', null) : null);
        }
        $now = (bool) ($after['is_anonymous'] ?? false);
        $view = self::view($row, $after, $type, '', self::version($chatId, $tg, $now, self::digest($after, $ev['snapshot'])));
        if ($now === $desired) {
            self::audit($mid, $chatId, $before, $now, $desired, 'verified', $digest);
            return $done('verified', '', $view);
        }
        if (!$res['ok'] && !$res['timeout'] && $res['code'] !== 429 && $res['code'] !== 0) {
            self::audit($mid, $chatId, $before, $now, $desired, 'refused:telegram', $digest);
            return $done('refused', 'telegram_refused', $view);
        }
        self::audit($mid, $chatId, $before, $now, $desired, 'pending', $digest);
        return $done('pending', $res['code'] === 429 ? 'rate_limited' : 'not_applied', $view, ['retry' => true] + ($res['code'] === 429 ? ['retry_after' => max(1, $res['retry_after'])] : []));
    }

    /** A Telegram failure before anything was changed: a specific reason, no mutation. */
    private static function failure(array $r, \Closure $done, bool $actorRead): array
    {
        if ($r['code'] === 429) return $done('rate_limited', 'rate_limited', null, ['retry' => true, 'retry_after' => max(1, $r['retry_after'])]);
        if ($r['timeout'] || $r['code'] === 0) return $done('refused', 'telegram_unreachable', null, ['retry' => true]);
        if ($r['migrate_to'] !== 0) return $done('refused', 'migrated');
        if ($r['code'] === 403) return $done('refused', 'bot_not_in_chat');
        $d = strtolower($r['description']);
        if (str_contains($d, 'chat not found')) return $done('refused', 'chat_not_found');
        if ($actorRead && (str_contains($d, 'user not found') || str_contains($d, 'member not found') || str_contains($d, 'participant'))) return $done('refused', 'not_admin');
        return $done('refused', 'telegram_error');
    }

    /**
     * Who may change what, from Telegram's own answers.
     * @return array{reason:string, snapshot:array<string,bool>, missing:list<string>}
     */
    private static function evaluate(array $actor, array $botm, int $tg): array
    {
        $no = static fn(string $r, array $missing = []): array => ['reason' => $r, 'snapshot' => [], 'missing' => $missing];
        if ((int) ($actor['user']['id'] ?? 0) !== $tg) return $no('not_admin');
        if (!empty($actor['user']['is_bot'])) return $no('bot_target');
        $status = (string) ($actor['status'] ?? '');
        if ($status === 'creator') return $no('owner');
        if ($status !== 'administrator') return $no('not_admin');
        if (($actor['can_be_edited'] ?? null) !== true) return $no('not_editable');
        if (($botm['status'] ?? '') !== 'administrator') return $no('bot_not_admin');
        if (($botm['can_promote_members'] ?? null) !== true) return $no('bot_cannot_promote');
        if (!is_bool($actor['is_anonymous'] ?? null)) return $no('incompatible');
        foreach ($actor as $k => $v) {
            if (!is_string($k) || !str_starts_with($k, 'can_') || in_array($k, self::READ_ONLY, true) || in_array($k, self::SUPERGROUP_RIGHTS, true)) continue;
            if (in_array($k, self::CHANNEL_ONLY, true)) { if ($v === false) continue; return $no('incompatible'); }
            return $no('unknown_right');   // a right Telegram added after this code: sending the rest without it would remove it
        }
        $snap = [];
        foreach (self::SUPERGROUP_RIGHTS as $r) {
            if (!array_key_exists($r, $actor) || !is_bool($actor[$r])) return $no('incompatible');
            $snap[$r] = $actor[$r];
        }
        if (!in_array(true, $snap, true)) return $no('no_rights');
        $missing = [];
        foreach ($snap as $r => $v) if ($v && ($botm[$r] ?? null) !== true) $missing[] = $r;
        if ($missing) return $no('bot_missing_rights', $missing);
        return ['reason' => '', 'snapshot' => $snap, 'missing' => []];
    }

    /** Everything that changed besides is_anonymous between the pre-read and the read-back. */
    private static function drift(array $before, array $after, array $snap, int $tg): array
    {
        $out = [];
        if (($after['status'] ?? '') !== 'administrator') $out[] = 'status:' . preg_replace('/[^a-z]/', '', (string) ($after['status'] ?? 'unknown'));
        if ((int) ($after['user']['id'] ?? 0) !== $tg) $out[] = 'user';
        if ((string) ($after['custom_title'] ?? '') !== (string) ($before['custom_title'] ?? '')) $out[] = 'title';
        foreach ($snap as $r => $v) if (($after[$r] ?? null) !== $v) $out[] = $r;
        foreach ($after as $k => $v) {
            if (is_string($k) && str_starts_with($k, 'can_') && $v === true && !isset($snap[$k]) && !in_array($k, self::READ_ONLY, true)) $out[] = $k;
        }
        return array_values(array_unique($out));
    }

    /** The outgoing call carries the snapshot unchanged plus is_anonymous — never another field, never all-false. */
    private static function assertPayload(array $payload, array $snap): void
    {
        $allowed = array_merge(['chat_id', 'user_id', 'is_anonymous'], self::SUPERGROUP_RIGHTS);
        if (array_diff(array_keys($payload), $allowed) || count($snap) !== count(self::SUPERGROUP_RIGHTS) || !is_bool($payload['is_anonymous'] ?? null)) {
            throw new \LogicException('Anonymity: unexpected field in the outgoing rights');
        }
        foreach ($snap as $r => $v) if (($payload[$r] ?? null) !== $v) throw new \LogicException('Anonymity: a right differs from the snapshot');
        if (!in_array(true, array_intersect_key($payload, $snap), true)) throw new \LogicException('Anonymity: all-false rights');
    }

    // ------------------------------------------------------------------ helpers
    /** Real, active Telegram sessions only — never the demo account; a write also needs launch data from the last hour. */
    private static function gate(array $m, bool $write): array
    {
        if (!self::enabled()) throw ApiError::notFound('That screen');
        if (($m['status'] ?? '') !== 'active') throw new ApiError('ACCOUNT_RESTRICTED', 'This account cannot change community settings.', 403);
        $s = Db::one('SELECT kind, auth_at FROM pm_sessions WHERE token_hash = ?', [hash('sha256', Request::header(Auth::HEADER))]);
        if (!$s) throw new ApiError('AUTH_EXPIRED', 'Your session ended. Reopen Promoters from Telegram.', 401);
        if ((string) $s['kind'] !== 'tg' || (string) $m['telegram_id'] === Auth::DEMO_TG) {
            throw new ApiError('DEMO_NOT_ALLOWED', 'The demo account cannot change Telegram settings.', 403);
        }
        $fresh = !empty($s['auth_at']) && strtotime($s['auth_at'] . ' UTC') >= time() - self::FRESH_AUTH;
        if ($write && !$fresh) throw new ApiError('RECENT_AUTH_REQUIRED', 'For your safety, close Promoters and open it again from Telegram, then try again.', 401);
        return ['fresh' => $fresh];
    }

    private static function typeReason(string $type): string
    {
        return match ($type) { 'supergroup' => '', 'channel' => 'channel', 'group' => 'basic_group', default => 'unsupported' };
    }

    /** The minimal per-chat view: no chat id, no other member, no rights object. */
    private static function view(array $row, ?array $actor, string $type, string $reason, ?string $version): array
    {
        $u = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($row['username'] ?? '')) ?? '';
        $title = mb_substr(trim((string) ($row['title'] ?? '')), 0, 120);
        return ['ref' => self::ref((int) $row['chat_id']), 'title' => $title !== '' ? $title : 'Community',
            'type' => in_array($type, ['supergroup', 'channel', 'group'], true) ? $type : 'other',
            'anonymous' => (bool) ($actor['is_anonymous'] ?? false), 'owner' => ($actor['status'] ?? '') === 'creator',
            'editable' => $reason === '' && $version !== null, 'reason' => $reason, 'version' => $reason === '' ? $version : null,
            'link' => $u !== '' ? 'https://t.me/' . $u : null];
    }

    private static function mainPdo(): ?PDO
    {
        if (self::$main) return self::$main;
        require_once WAIZ_ROOT . '/shared/app-dbs.php';
        try { return function_exists('waizMainPdo') ? waizMainPdo() : null; } catch (Throwable $e) { return null; }
    }

    /** Active connections of the company bot (@waizearn_bot): candidates only, Telegram decides who is an admin. */
    private static function candidates(): array
    {
        $pdo = self::mainPdo();
        if (!$pdo) throw new ApiError('SERVICE_UNAVAILABLE', 'The community list could not be read. Try again in a moment.', 503, true);
        return $pdo->query("SELECT chat_id, chat_type, title, username FROM waiz_bot_broadcast_chats WHERE bot = 'company' AND active = 1 AND chat_id < 0
                            ORDER BY chat_id LIMIT " . self::MAX_CANDIDATES)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private static function resolve(string $ref): ?array
    {
        foreach (self::candidates() as $row) if (hash_equals(self::ref((int) $row['chat_id']), $ref)) return $row;
        return null;
    }

    private static function stored(string $idem, string $ref, bool $desired): ?array
    {
        $r = Db::one('SELECT chat_ref, desired, result FROM pm_anon_requests WHERE idem = ?', [$idem]);
        if (!$r) return null;
        if (!hash_equals((string) $r['chat_ref'], $ref) || (bool) $r['desired'] !== $desired) {
            throw new ApiError('IDEMPOTENCY_CONFLICT', 'This request was already used for another change. Refresh and try again.', 409);
        }
        $out = json_decode((string) $r['result'], true);
        return is_array($out) ? ['replayed' => true] + $out : null;
    }

    private static function key(): string
    {
        static $k = null;
        if ($k !== null) return $k;
        $secret = (string) Config::get('webhook_secret', '') . '|' . implode(',', array_values((array) Config::get('encryption_keys', []))) . '|' . AnonBot::token();
        if (strlen($secret) < 24) throw new ApiError('SERVICE_NOT_CONFIGURED', 'This feature is not configured on this server.', 503);
        return $k = hash_hmac('sha256', 'pm-anon-v1', $secret, true);
    }

    private static function mac(string $msg): string { return rtrim(strtr(base64_encode(hash_hmac('sha256', $msg, self::key(), true)), '+/', '-_'), '='); }
    /** The opaque chat reference the app sees instead of a chat id. */
    public static function ref(int $chatId): string { return substr(self::mac('chat|' . $chatId), 0, 22); }
    private static function actorRef(int $mid): string { return substr(self::mac('actor|' . $mid), 0, 22); }

    private static function digest(array $actor, array $snap): string
    {
        ksort($snap);
        return substr(hash('sha256', (string) json_encode(['s' => (string) ($actor['status'] ?? ''), 'e' => ($actor['can_be_edited'] ?? null) === true,
            't' => (string) ($actor['custom_title'] ?? ''), 'r' => $snap])), 0, 32);
    }

    private static function version(int $chatId, int $tg, bool $anon, string $digest): string
    {
        $exp = time() + self::VERSION_TTL;
        return $exp . '.' . substr(self::mac("v|$chatId|$tg|" . ($anon ? 1 : 0) . "|$digest|$exp"), 0, 32);
    }

    private static function versionOk(string $v, int $chatId, int $tg, bool $anon, string $digest): bool
    {
        if (!preg_match('/^(\d{10})\.([A-Za-z0-9_-]{32})$/D', $v, $p) || (int) $p[1] < time()) return false;
        return hash_equals(substr(self::mac("v|$chatId|$tg|" . ($anon ? 1 : 0) . "|$digest|{$p[1]}"), 0, 32), $p[2]);
    }

    private static function audit(int $mid, int $chatId, ?bool $before, ?bool $after, bool $desired, string $outcome, string $digest): void
    {
        try {
            Db::run('INSERT INTO pm_anon_audit (actor_ref, chat_ref, request_id, before_anon, after_anon, desired, outcome, digest, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                [self::actorRef($mid), self::ref($chatId), substr(Request::id(), 0, 16), $before === null ? null : (int) $before,
                    $after === null ? null : (int) $after, $desired ? 1 : 0, mb_substr($outcome, 0, 24), substr($digest, 0, 16)]);
        } catch (Throwable $e) { error_log('Promoters anonymity audit: ' . $e->getMessage()); }
    }

    private static function prune(): void
    {
        try {
            Db::run('DELETE FROM pm_anon_requests WHERE created_at < UTC_TIMESTAMP() - INTERVAL 2 DAY LIMIT 500');
            Db::run('DELETE FROM pm_anon_audit WHERE created_at < UTC_TIMESTAMP() - INTERVAL ' . self::AUDIT_DAYS . ' DAY LIMIT 500');
        } catch (Throwable $e) {}
    }

    // ------------------------------------------------------------------ freezes (the team's private alerts)
    private static function frozen(int $chatId, int $mid): bool
    {
        return (bool) Db::value('SELECT 1 FROM pm_anon_freeze WHERE chat_id = ? AND member_id = ? AND cleared_at IS NULL', [$chatId, $mid]);
    }

    private static function freeze(int $chatId, int $mid, string $reason, string $detail): void
    {
        Db::run("INSERT INTO pm_anon_freeze (chat_id, member_id, reason, detail, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE reason = VALUES(reason), detail = VALUES(detail), created_at = VALUES(created_at), cleared_at = NULL, cleared_by = ''",
            [$chatId, $mid, mb_substr($reason, 0, 24), mb_substr($detail, 0, 255)]);
    }

    public static function frozenCount(): int
    {
        try { return (int) Db::value('SELECT COUNT(*) FROM pm_anon_freeze WHERE cleared_at IS NULL'); } catch (Throwable $e) { return 0; }
    }

    /** Dashboard › Promoters › Settings: switches paused because rights changed during a write. */
    public static function staffAlerts(): array
    {
        try {
            $rows = Db::all('SELECT f.chat_id, f.member_id, f.reason, f.detail, f.created_at, m.first_name, m.last_name, m.tg_username
                             FROM pm_anon_freeze f LEFT JOIN pm_members m ON m.id = f.member_id WHERE f.cleared_at IS NULL ORDER BY f.created_at DESC LIMIT 50');
        } catch (Throwable $e) { return []; }
        $titles = [];
        if ($rows && ($pdo = self::mainPdo())) {
            try {
                $ids = array_map(static fn(array $r): int => (int) $r['chat_id'], $rows);
                $q = $pdo->prepare("SELECT chat_id, title FROM waiz_bot_broadcast_chats WHERE bot = 'company' AND chat_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')');
                $q->execute($ids);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $t) $titles[(string) $t['chat_id']] = (string) $t['title'];
            } catch (Throwable $e) {}
        }
        return array_map(static function (array $r) use ($titles): array {
            $name = trim((string) ($r['first_name'] ?? '') . ' ' . (string) ($r['last_name'] ?? ''));
            if ($name === '') $name = (string) ($r['tg_username'] ?? '') !== '' ? '@' . $r['tg_username'] : 'Member #' . (int) $r['member_id'];
            return ['chat_id' => (string) $r['chat_id'], 'chat' => $titles[(string) $r['chat_id']] ?? ('Chat ' . $r['chat_id']), 'member_id' => (int) $r['member_id'],
                'member' => $name, 'reason' => (string) $r['reason'], 'detail' => (string) $r['detail'], 'since' => (string) $r['created_at']];
        }, $rows);
    }

    public static function unfreeze(int $chatId, int $memberId, string $actor): array
    {
        if ($chatId >= 0 || $memberId <= 0) throw ApiError::validation(['chat_id' => 'Choose an alert from the list.']);
        $n = Db::run('UPDATE pm_anon_freeze SET cleared_at = UTC_TIMESTAMP(), cleared_by = ? WHERE chat_id = ? AND member_id = ? AND cleared_at IS NULL',
            [mb_substr($actor, 0, 64), $chatId, $memberId])->rowCount();
        if ($n > 0) Log::event($actor, 'anon.unfreeze', 'member:' . $memberId, ['chat' => self::ref($chatId)]);
        return ['ok' => $n > 0, 'rows' => self::staffAlerts()];
    }
}

/**
 * The narrow server adapter to the company bot (@waizearn_bot) for this feature only: four read/promote methods, its
 * identity checked with getMe, its token never in a message or log. Tests set $transport; this Windows development copy
 * never calls Telegram unless WAIZ_TELEGRAM_API_BASE points at a local fake.
 */
final class AnonBot
{
    /** Tests: fn(string $method, array $params, int $timeout): ?array — the decoded Bot API answer; null = timeout. */
    public static $transport = null;
    private const METHODS = ['getMe', 'getChat', 'getChatMember', 'promoteChatMember'];
    private static ?array $me = null;
    private static ?int $floodUntil = null;

    public static function token(): string
    {
        if (!defined('TELEGRAM_BOT_TOKEN')) {
            $file = WAIZ_ROOT . '/learnify/protected/config.local.php';
            if (is_file($file)) { try { require_once $file; } catch (Throwable $e) {} }
        }
        $t = defined('TELEGRAM_BOT_TOKEN') ? (string) constant('TELEGRAM_BOT_TOKEN') : '';
        return preg_match('/^\d{5,20}:[A-Za-z0-9_-]{30,100}$/D', $t) ? $t : '';
    }

    /** getMe once per request: the configured token must be @waizearn_bot itself, or nothing is read or changed. */
    public static function identity(): array
    {
        if (self::$me !== null) return self::$me;
        $token = self::token();
        if ($token === '') throw new ApiError('SERVICE_NOT_CONFIGURED', '@' . Anonymity::BOT_USERNAME . ' is not configured on this server.', 503);
        $r = self::call('getMe', []);
        if (!$r['ok']) {
            throw new ApiError('SERVICE_UNAVAILABLE', 'Telegram could not be reached. Try again in a moment.', 503, true, [], $r['retry_after'] > 0 ? ['retry_after' => $r['retry_after']] : []);
        }
        $me = is_array($r['result']) ? $r['result'] : [];
        $id = (int) ($me['id'] ?? 0);
        if ($id <= 0 || $id !== (int) strstr($token, ':', true) || empty($me['is_bot']) || strcasecmp((string) ($me['username'] ?? ''), Anonymity::BOT_USERNAME) !== 0) {
            error_log('Promoters anonymity: the configured company bot is not @' . Anonymity::BOT_USERNAME . '; nothing is changed.');
            throw new ApiError('WRONG_BOT', 'This server is not connected to @' . Anonymity::BOT_USERNAME . ', so nothing can be changed.', 503);
        }
        return self::$me = ['id' => $id, 'username' => (string) $me['username']];
    }

    /** @return array{ok:bool, result:mixed, code:int, description:string, retry_after:int, migrate_to:int, timeout:bool} */
    public static function call(string $method, array $params, int $timeout = 8): array
    {
        if (!in_array($method, self::METHODS, true)) throw new \LogicException('AnonBot: ' . $method . ' is not allowed');
        $wait = self::waitLeft();
        if ($wait > 0) return ['ok' => false, 'result' => null, 'code' => 429, 'description' => 'Too Many Requests', 'retry_after' => $wait, 'migrate_to' => 0, 'timeout' => false];
        $raw = is_callable(self::$transport) ? (self::$transport)($method, $params, $timeout) : self::http($method, $params, $timeout);
        if (!is_array($raw)) return ['ok' => false, 'result' => null, 'code' => 0, 'description' => 'timeout', 'retry_after' => 0, 'migrate_to' => 0, 'timeout' => true];
        $ok = !empty($raw['ok']);
        $code = $ok ? 0 : (int) ($raw['error_code'] ?? 0);
        $retry = (int) ($raw['parameters']['retry_after'] ?? 0);
        if ($code === 429) self::setWait(max(1, $retry));
        return ['ok' => $ok, 'result' => $ok ? ($raw['result'] ?? null) : null, 'code' => $code, 'description' => self::clean((string) ($raw['description'] ?? '')),
            'retry_after' => $retry, 'migrate_to' => (int) ($raw['parameters']['migrate_to_chat_id'] ?? 0), 'timeout' => false];
    }

    /** Tests: forget the identity and any flood wait. */
    public static function reset(): void
    {
        self::$me = null;
        self::$floodUntil = 0;
        try { Cfg::setState('anon_flood_until', 0); } catch (Throwable $e) {}
    }

    private static function http(string $method, array $params, int $timeout): ?array
    {
        $local = !defined('WAIZ_TELEGRAM_API_BASE');
        if ($local && PHP_OS_FAMILY === 'Windows') {
            return ['ok' => false, 'error_code' => 0, 'description' => 'The development copy never calls Telegram for this feature.'];
        }
        $token = self::token();
        if ($token === '' || !function_exists('curl_init')) return null;
        $base = $local ? 'https://api.telegram.org' : rtrim((string) constant('WAIZ_TELEGRAM_API_BASE'), '/');
        $ch = curl_init($base . '/bot' . $token . '/' . $method);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => (string) json_encode($params), CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_PROTOCOLS => $local ? CURLPROTO_HTTPS : (CURLPROTO_HTTPS | CURLPROTO_HTTP)]);
        $body = curl_exec($ch);
        $failed = $body === false || curl_errno($ch) !== 0;
        curl_close($ch);
        if ($failed) return null;   // never logged: the address holds the token
        $j = json_decode((string) $body, true);
        return is_array($j) ? $j : null;
    }

    /** Telegram's words without the token or any address. */
    private static function clean(string $s): string
    {
        $t = self::token();
        if ($t !== '') $s = str_replace($t, '[token]', $s);
        return mb_substr((string) preg_replace('#https?://\S+#', '[address]', $s), 0, 160);
    }

    /** A flood wait from Telegram applies to the whole bot: every member waits it out (no retry storm). */
    private static function waitLeft(): int
    {
        if (self::$floodUntil === null) {
            try { self::$floodUntil = (int) Cfg::state('anon_flood_until', 0); } catch (Throwable $e) { self::$floodUntil = 0; }
        }
        return max(0, self::$floodUntil - time());
    }

    private static function setWait(int $seconds): void
    {
        self::$floodUntil = time() + min(3600, $seconds);
        try { Cfg::setState('anon_flood_until', self::$floodUntil); } catch (Throwable $e) {}
    }
}

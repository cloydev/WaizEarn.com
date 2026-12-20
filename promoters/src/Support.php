<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Db;

/**
 * Support (2026-11-19): one conversation per member with the team, inside the app. The team answers in Dashboard ›
 * Promoters › Support and can make the member an agent at once there — no 10-invite requirement — when it is satisfied.
 * Replies reach the member in the app and as a bot message.
 */
final class Support
{
    public const TOPICS = ['general', 'agent', 'tiktok', 'tiktok_change', 'clip', 'payout', 'promote'];

    /** The member's conversation, oldest first (opening it marks the team's replies as read). */
    public static function thread(array $m): array
    {
        $rows = array_reverse(Db::all('SELECT id, author, topic, body, created_at FROM pm_support WHERE member_id = ? ORDER BY id DESC LIMIT 60', [$m['id']]));
        $t = Db::one('SELECT * FROM pm_support_threads WHERE member_id = ?', [$m['id']]);
        $lastTeam = 0;
        foreach ($rows as $r) if ($r['author'] === 'team') $lastTeam = max($lastTeam, (int) $r['id']);
        if ($t && $lastTeam > (int) $t['member_seen_id']) Db::run('UPDATE pm_support_threads SET member_seen_id = ? WHERE member_id = ?', [$lastTeam, $m['id']]);
        return ['status' => $t['status'] ?? null, 'topic' => $t['topic'] ?? 'general',
            'messages' => array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'author' => $r['author'], 'body' => $r['body'], 'at' => $r['created_at']], $rows)];
    }

    /** Team replies the member has not opened yet. */
    public static function unread(int $memberId): int
    {
        return (int) Db::value("SELECT COUNT(*) FROM pm_support s JOIN pm_support_threads t ON t.member_id = s.member_id
                                 WHERE s.member_id = ? AND s.author = 'team' AND s.id > t.member_seen_id", [$memberId]);
    }

    public static function send(array $m, string $body, string $topic): array
    {
        $body = self::clean($body);
        if (mb_strlen($body) < 3) throw ApiError::validation(['body' => 'Write a few words for the team.']);
        $topic = in_array($topic, self::TOPICS, true) ? $topic : 'general';
        // No flooding: five messages in a row at most, then the team answers first.
        $streak = (int) Db::value("SELECT COUNT(*) FROM pm_support WHERE member_id = ? AND author = 'member'
                                    AND id > COALESCE((SELECT MAX(id) FROM pm_support WHERE member_id = ? AND author = 'team'), 0)", [$m['id'], $m['id']]);
        if ($streak >= 5) throw new ApiError('RATE_LIMITED', 'The team will answer your messages first. You will also get their reply in the bot.', 429);
        Db::insert('pm_support', ['member_id' => $m['id'], 'author' => 'member', 'topic' => $topic, 'body' => $body, 'created_at' => Day::utcNow()]);
        Db::run("INSERT INTO pm_support_threads (member_id, status, topic, last_author, last_at) VALUES (?, 'open', ?, 'member', UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE status = 'open', topic = VALUES(topic), last_author = 'member', last_at = VALUES(last_at)", [$m['id'], $topic]);
        Log::event('member:' . $m['id'], 'support.message', 'member:' . $m['id'], ['topic' => $topic]);
        return self::thread($m);
    }

    // ------------------------------------------------------------------ the team (Dashboard › Promoters › Support)
    public static function adminList(string $status = 'open'): array
    {
        $where = match ($status) { 'open' => "t.status = 'open'", 'answered' => "t.status = 'answered'", 'closed' => "t.status = 'closed'", default => '1=1' };
        $rows = Db::all("SELECT t.*, m.first_name, m.last_name, m.tg_username, m.telegram_id, m.agent_status, m.tiktok_handle, m.tiktok_status,
                                (SELECT s.body FROM pm_support s WHERE s.member_id = t.member_id ORDER BY s.id DESC LIMIT 1) AS last_body,
                                (SELECT COUNT(*) FROM pm_support s WHERE s.member_id = t.member_id AND s.author = 'member' AND s.id > t.team_seen_id) AS unread
                           FROM pm_support_threads t JOIN pm_members m ON m.id = t.member_id
                          WHERE $where ORDER BY t.status = 'open' DESC, t.last_at DESC LIMIT 200");
        return array_map(static fn(array $r): array => ['member_id' => (int) $r['member_id'], 'name' => Members::displayName($r), 'tg_username' => $r['tg_username'],
            'telegram_id' => (string) $r['telegram_id'], 'status' => $r['status'], 'topic' => $r['topic'], 'last_author' => $r['last_author'], 'last_at' => $r['last_at'],
            'last_body' => mb_strimwidth((string) $r['last_body'], 0, 160, '…'), 'unread' => (int) $r['unread'], 'agent_status' => $r['agent_status'],
            'tiktok' => $r['tiktok_status'] === 'approved' ? $r['tiktok_handle'] : null], $rows);
    }

    /** One conversation with what the team needs to decide (opening it marks the member's messages as read). */
    public static function adminThread(int $memberId): array
    {
        $m = Members::byId($memberId);
        if (!$m) throw ApiError::notFound('That member');
        $rows = Db::all('SELECT id, author, topic, body, actor, created_at FROM pm_support WHERE member_id = ? ORDER BY id ASC LIMIT 300', [$memberId]);
        $lastMember = 0;
        foreach ($rows as $r) if ($r['author'] === 'member') $lastMember = max($lastMember, (int) $r['id']);
        Db::run('UPDATE pm_support_threads SET team_seen_id = GREATEST(team_seen_id, ?) WHERE member_id = ?', [$lastMember, $memberId]);
        $t = Db::one('SELECT status, topic FROM pm_support_threads WHERE member_id = ?', [$memberId]);
        $agent = Agents::view($m);
        return ['member' => ['id' => (int) $m['id'], 'name' => Members::displayName($m), 'tg_username' => $m['tg_username'], 'telegram_id' => (string) $m['telegram_id'],
                'country' => $m['country'], 'since' => $m['created_at'], 'status' => $m['status']],
            'thread' => ['status' => $t['status'] ?? null, 'topic' => $t['topic'] ?? 'general'],
            'agent' => ['status' => $agent['status'], 'need' => $agent['need'], 'invites' => $agent['invites'], 'rate_micro' => $agent['rate_micro'], 'application' => $agent['application']],
            'tiktok' => ['status' => $m['tiktok_status'], 'handle' => $m['tiktok_handle'], 'followers' => $m['tiktok_followers'] !== null ? (int) $m['tiktok_followers'] : null],
            'balances' => Ledger::balances($memberId),
            'messages' => array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'author' => $r['author'], 'topic' => $r['topic'], 'body' => $r['body'],
                'actor' => $r['actor'], 'at' => $r['created_at']], $rows)];
    }

    public static function reply(int $memberId, string $body, bool $close, string $actor, bool $notify = true): array
    {
        $m = Members::byId($memberId);
        if (!$m) throw ApiError::notFound('That member');
        $body = self::clean($body);
        if ($body === '') throw ApiError::validation(['body' => 'Write the reply.']);
        $topic = (string) (Db::value('SELECT topic FROM pm_support_threads WHERE member_id = ?', [$memberId]) ?: 'general');
        Db::insert('pm_support', ['member_id' => $memberId, 'author' => 'team', 'topic' => $topic, 'body' => $body, 'actor' => mb_substr($actor, 0, 64), 'created_at' => Day::utcNow()]);
        Db::run("INSERT INTO pm_support_threads (member_id, status, topic, last_author, last_at) VALUES (?, ?, ?, 'team', UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE status = VALUES(status), last_author = 'team', last_at = VALUES(last_at)", [$memberId, $close ? 'closed' : 'answered', $topic]);
        Log::event($actor, 'support.reply', 'member:' . $memberId, ['close' => $close]);
        if ($notify) Bot::notify($m, 'support_reply', ['text' => mb_strimwidth($body, 0, 400, '…')]);
        return ['ok' => true];
    }

    public static function setStatus(int $memberId, string $status, string $actor): array
    {
        if (!in_array($status, ['open', 'closed'], true)) throw ApiError::validation(['status' => 'Choose open or closed.']);
        Db::run('UPDATE pm_support_threads SET status = ? WHERE member_id = ?', [$status, $memberId]);
        Log::event($actor, 'support.' . $status, 'member:' . $memberId);
        return ['ok' => true];
    }

    /** Support may unlock a new ownership check only for an approved account-change request. */
    public static function enableTikTokChange(int $memberId, string $actor): array
    {
        $m = Members::byId($memberId);
        if (!$m) throw ApiError::notFound('That member');
        $topic = (string) (Db::value('SELECT topic FROM pm_support_threads WHERE member_id = ?', [$memberId]) ?: '');
        if ($topic !== 'tiktok_change') throw ApiError::conflict('This conversation is not a TikTok account-change request.');
        Tiktok::enableAccountChange($memberId, $actor);
        self::reply($memberId, 'You can now connect a different TikTok account. Open Clips, verify the new account with the bio code, and wait for approval before submitting clips from it.', false, $actor);
        return ['ok' => true];
    }

    /**
     * The quick decision from support: make this member an agent now — no 10-invite requirement. The bot tells them
     * (agent_approved); with $reply the conversation also gets a short note so they see it in the app.
     */
    public static function makeAgent(int $memberId, string $actor, bool $reply): array
    {
        $m = Members::byId($memberId);
        if (!$m) throw ApiError::notFound('That member');
        if ($m['agent_status'] === 'approved') throw ApiError::conflict('This member is already an agent.');
        Agents::adminUpdate($memberId, ['status' => 'approved'], $actor);
        Log::event($actor, 'agent.waived', 'member:' . $memberId, ['invites' => Invites::counts($memberId)['counted']]);
        if ($reply) self::reply($memberId, "You're a Waiz agent now! Your links are ready in the Invite tab — every 1,000 ads your friends watch adds to your balance.", false, $actor, false);
        return ['ok' => true];
    }

    private static function clean(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $body);   // control characters out; line breaks and emoji kept
        $body = trim((string) preg_replace("/\n{3,}/", "\n\n", $body));
        if (mb_strlen($body) > 1000) throw ApiError::validation(['body' => 'Keep it under 1,000 characters.']);
        return $body;
    }
}

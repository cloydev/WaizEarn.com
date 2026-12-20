<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use PDO;
use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Db;

/**
 * Agents: every member has an invite code and links; an agent (approved after 10 counted invites) also earns from the
 * confirmed rewarded ads their invited friends watch in Pald Earn, Learnify and Hearnify. So does a manager (owner,
 * 2026-11-26): a member the team selects in Dashboard › Promoters › Members — agent or not — who is also the only one
 * allowed to use /myinvite and /editinvite (InviteCard::allowed).
 *
 *   invite link https://t.me/waizearn_bot?start=wpa_<code>     (owner, 2026-11-27: the friend taps START, @waizearn_bot
 *                                                              records the invite and answers with Choose App + Community —
 *                                                              shared/promoter-agents.php waizAgentBotStart)
 *   hub link    https://t.me/waizearn_bot?startapp=wpa_<code>  (the link before 2026-11-27: the hub opens with the code; still
 *                                                              recorded, now as soon as the hub opens — app/api/agent-link.php)
 *   bio page    https://apps.waizearn.com/<handle>             (the Waiz apps page; every app link carries the code)
 */
final class Agents
{
    /** The hub's bot before 2026-12-19. Use hubBot(): it follows the move to @ChooseWaizEarn_Bot (shared/hub-bot.php). */
    public const HUB_BOT = 'waizearn_bot';

    /** The bot that opens the hub now: @waizearn_bot, or @ChooseWaizEarn_Bot once the hub has moved. */
    public static function hubBot(): string
    {
        require_once WAIZ_ROOT . '/shared/hub-bot.php';
        return waizHubUsername();
    }
    /** The team's per-member rate (US$ per 1,000 confirmed friend ads); owner 2026-11-26: "like $2 per 1,000". */
    public const RATE_MIN_USD = 0.50;
    public const RATE_MAX_USD = 5.00;
    public const RESERVED = ['apps', 'app', 'assets', 'lib', 'f', 'index', 'admin', 'api', 'www', 'waiz', 'waizearn', 'promoters', 'promoter', 'learnify',
        'hearnify', 'paldearn', 'tracearn', 'linktree', 'help', 'privacy', 'terms', 'about', 'login', 'join', 'agent', 'agents', 'static', 'img', 'images',
        'css', 'js', 'fonts', 'favicon', 'robots', 'sitemap', 'support', 'contact', 'news', 'blog', 'shop', 'store', 'pay', 'payout', 'payouts', 'wallet',
        'go', 'link', 'links', 'home', 'official', 'team', 'staff', 'moderator', 'telegram', 'tiktok', 'facebook', 'youtube', 'instagram'];

    public static function param(array $m): string { return 'wpa_' . $m['invite_code']; }

    public static function siteOrigin(): string
    {
        require_once WAIZ_ROOT . '/shared/local-demo.php';
        if (waizLocalDemoRequest()) {
            $base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/_public_html/promoters/api/index.php'), 3)), '/');
            return 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base . '/apps';
        }
        return 'https://apps.waizearn.com';
    }

    public static function links(array $m): array
    {
        $param = self::param($m);
        $handle = (string) ($m['agent_handle'] ?? '');
        // 'bot' is the invite link members share (2026-11-27: @waizearn_bot /start, recorded on the server the moment the
        // friend taps START); 'app' opens the hub directly with the code, as the link did before. Both name the hub's bot
        // as it is now (2026-12-19: @ChooseWaizEarn_Bot after the move); links shared before keep counting.
        $hub = self::hubBot();
        return ['code' => (string) $m['invite_code'], 'param' => $param, 'bot' => 'https://t.me/' . $hub . '?start=' . $param,
            'app' => 'https://t.me/' . $hub . '?startapp=' . $param,
            'page' => $handle !== '' ? self::siteOrigin() . '/' . $handle : '', 'bio' => $handle !== '' ? 'Apps.WaizEarn.com/' . $handle : 'Apps.WaizEarn.com', 'handle' => $handle];
    }

    public static function cleanHandle(string $h): string
    {
        return mb_substr(strtolower(preg_replace('/[^a-z0-9_.]/i', '', ltrim(trim($h), '@')) ?? ''), 0, 24);
    }

    public static function handleOk(string $h): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9_.]{2,23}$/D', $h) && !str_ends_with($h, '.') && !in_array($h, self::RESERVED, true) && !str_contains($h, '..');
    }

    /** A free handle near $want (or null). */
    public static function freeHandle(string $want, int $memberId): ?string
    {
        $base = self::cleanHandle($want);
        if (strlen($base) < 3) $base = 'waiz' . $memberId;
        for ($i = 0; $i < 30; $i++) {
            $h = $i === 0 ? $base : mb_substr($base, 0, 20) . random_int(10, 9999);
            if (!self::handleOk($h)) continue;
            $owner = Db::value('SELECT id FROM pm_members WHERE agent_handle = ?', [$h]);
            if (!$owner || (int) $owner === $memberId) return $h;
        }
        return null;
    }

    public static function setHandle(array $m, string $handle): array
    {
        $h = self::cleanHandle($handle);
        if (!self::handleOk($h)) throw ApiError::validation(['handle' => 'Use 3–24 letters, numbers, dots or underscores.']);
        if ($h === $m['agent_handle']) return Members::byId((int) $m['id']);
        if ($m['handle_changed_at'] && strtotime($m['handle_changed_at'] . ' UTC') > time() - 7 * 86400) throw new ApiError('RATE_LIMITED', 'You can change your link once a week.', 429);
        if (Db::value('SELECT id FROM pm_members WHERE agent_handle = ? AND id <> ?', [$h, $m['id']])) throw ApiError::validation(['handle' => 'That name is taken. Try another.']);
        Db::run('UPDATE pm_members SET agent_handle = ?, handle_changed_at = UTC_TIMESTAMP() WHERE id = ?', [$h, $m['id']]);
        Log::event('member:' . $m['id'], 'agent.handle', 'member:' . $m['id'], ['handle' => $h]);
        return Members::byId((int) $m['id']);
    }

    /** USD micro-units per 1,000 counted ads: the reviewer's override, else the follower tier, else the base rate. */
    public static function rateMicro(array $m): int
    {
        if ($m['agent_rate_micro'] !== null) return (int) $m['agent_rate_micro'];
        $usd = (float) Cfg::get('agent_rate_usd');
        $f = $m['tiktok_status'] === 'approved' ? (int) ($m['tiktok_followers'] ?? 0) : 0;
        foreach ((array) Cfg::get('agent_tiers') as [$min, $rate]) if ($f >= (int) $min) $usd = max($usd, (float) $rate);
        return Cash::micro($usd);
    }

    /** Earns from invited friends' ads: an approved agent, or a manager whose agent access is not paused. */
    public static function earns(array $m): bool
    {
        return ($m['agent_status'] ?? '') === 'approved' || (Members::isManager($m) && ($m['agent_status'] ?? '') !== 'suspended');
    }

    public static function view(array $m): array
    {
        $c = Invites::counts((int) $m['id']);
        $need = (int) Cfg::get('agent_min_invites');
        $app = Db::one('SELECT status, created_at, note FROM pm_agent_apps WHERE member_id = ? ORDER BY id DESC LIMIT 1', [$m['id']]);
        $tiers = [];
        foreach ((array) Cfg::get('agent_tiers') as [$min, $rate]) $tiers[] = ['followers' => (int) $min, 'usd' => (float) $rate];
        return ['status' => $m['agent_status'], 'since' => $m['agent_since'], 'links' => self::links($m), 'rate_micro' => self::rateMicro($m),
            'base_usd' => (float) Cfg::get('agent_rate_usd'), 'tiers' => $tiers, 'invites' => $c, 'need' => $need,
            'eligible' => $c['counted'] >= $need, 'application' => $app ? ['status' => $app['status'], 'at' => $app['created_at'], 'note' => $app['note']] : null,
            'qualify_min_ads' => (int) Cfg::get('qualify_min_ads'),
            // Managers (2026-11-26): the invite card (/myinvite, /editinvite) and ad earnings follow these, not the agent status alone.
            'manager' => Members::isManager($m), 'manager_since' => $m['manager_since'] ?? null, 'card' => InviteCard::allowed($m), 'earns' => self::earns($m),
            'rate_override' => $m['agent_rate_micro'] !== null,
            // The manager desk (2026-11-27): only managers the team also switched the desk on for.
            'desk' => Members::isDesk($m)];
    }

    /** The team's rate field: '' or null = automatic (tier or base rate), else US$ RATE_MIN_USD–RATE_MAX_USD; an unchanged
     *  stored value is always accepted. Returns micro-units or null (automatic). */
    private static function overrideRate(array $m, mixed $value): ?int
    {
        if ($value === null || $value === '') return null;
        $msg = ['rate_usd' => 'Choose a rate from US$' . number_format(self::RATE_MIN_USD, 2) . ' to US$' . number_format(self::RATE_MAX_USD, 2) . ' per 1,000 confirmed ads, or leave it empty.'];
        if (!is_numeric($value)) throw ApiError::validation($msg);
        $rate = Cash::micro((float) $value);
        if (($rate < Cash::micro(self::RATE_MIN_USD) || $rate > Cash::micro(self::RATE_MAX_USD)) && (int) $m['agent_rate_micro'] !== $rate) throw ApiError::validation($msg);
        return $rate;
    }

    /**
     * Make a member a manager or remove the role (Dashboard › Promoters › Members). in: manager (bool), rate_usd ('' =
     * automatic; omitted = unchanged), notify (bool: the bot tells a new manager). A manager earns from the next settled day.
     */
    public static function setManager(int $memberId, array $in, string $actor): array
    {
        $m = Members::byId($memberId);
        if (!$m) throw ApiError::notFound('That member');
        $on = filter_var($in['manager'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $rate = array_key_exists('rate_usd', $in) ? ['micro' => self::overrideRate($m, $in['rate_usd'])] : null;
        $was = (int) ($m['manager'] ?? 0) === 1;
        if ($on) {
            if ($m['status'] !== 'active') throw ApiError::conflict('Only an active member can be a manager. Set their status to Active first.');
            // manager_since is read before manager changes (assignments run left to right): a new manager starts now.
            Db::run('UPDATE pm_members SET manager_since = IF(manager = 1 AND manager_since IS NOT NULL, manager_since, UTC_TIMESTAMP()), manager = 1, manager_by = ? WHERE id = ?',
                [mb_substr($actor, 0, 64), $memberId]);
            if ($rate !== null) Db::run('UPDATE pm_members SET agent_rate_micro = ? WHERE id = ?', [$rate['micro'], $memberId]);
            $fresh = Members::byId($memberId);
            if (!$was && !empty($in['notify'])) Bot::notify($fresh, 'manager_on', ['rate' => '$' . number_format(Cash::usd(self::rateMicro($fresh)), 2)]);
            Log::event($actor, $was ? 'manager.update' : 'manager.on', 'member:' . $memberId, ['rate_usd' => $rate !== null ? ($rate['micro'] === null ? 'auto' : Cash::usd($rate['micro'])) : 'unchanged']);
        } else {
            // The manager desk goes with the role (2026-11-27): no desk without being a manager.
            Db::run('UPDATE pm_members SET manager = 0, manager_since = NULL, desk = 0, desk_since = NULL WHERE id = ?', [$memberId]);
            Db::run('DELETE FROM pm_desk_sessions WHERE member_id = ?', [$memberId]);
            if ($was) Log::event($actor, 'manager.off', 'member:' . $memberId);
        }
        return ['ok' => true, 'agent' => self::view(Members::byId($memberId))];
    }

    public static function apply(array $m, array $answers): array
    {
        if ($m['agent_status'] === 'approved') throw ApiError::conflict('You are already an agent.');
        if ($m['agent_status'] === 'suspended') throw new ApiError('FORBIDDEN', 'Your agent access is paused. Contact support.', 403);
        if (Db::value("SELECT id FROM pm_agent_apps WHERE member_id = ? AND status = 'pending'", [$m['id']])) throw ApiError::conflict('Your application is being reviewed.');
        $last = Db::one("SELECT decided_at FROM pm_agent_apps WHERE member_id = ? AND status = 'declined' ORDER BY id DESC LIMIT 1", [$m['id']]);
        if ($last && strtotime($last['decided_at'] . ' UTC') > time() - 7 * 86400) throw new ApiError('RATE_LIMITED', 'You can apply again 7 days after the last decision.', 429);
        $c = Invites::counts((int) $m['id']);
        $need = (int) Cfg::get('agent_min_invites');
        if ($c['counted'] < $need) throw new ApiError('NOT_ELIGIBLE', 'Invite ' . ($need - $c['counted']) . ' more friends to apply.', 409);
        $clean = ['where' => mb_substr(trim((string) ($answers['where'] ?? '')), 0, 120), 'plan' => mb_substr(trim((string) ($answers['plan'] ?? '')), 0, 600),
            'region' => mb_substr(trim((string) ($answers['region'] ?? '')), 0, 80), 'agree' => !empty($answers['agree'])];
        if (!$clean['agree']) throw ApiError::validation(['agree' => 'Please accept the agent rules.']);
        if (mb_strlen($clean['plan']) < 10) throw ApiError::validation(['plan' => 'Tell us in a sentence how you will invite people.']);
        Db::insert('pm_agent_apps', ['member_id' => $m['id'], 'status' => 'pending', 'answers' => json_encode($clean, JSON_UNESCAPED_UNICODE), 'invites' => $c['counted'], 'created_at' => Day::utcNow()]);
        Db::run("UPDATE pm_members SET agent_status = 'applied' WHERE id = ?", [$m['id']]);
        Log::event('member:' . $m['id'], 'agent.apply', 'member:' . $m['id'], ['invites' => $c['counted']]);
        return self::view(Members::byId((int) $m['id']));
    }

    public static function decide(int $appId, string $decision, string $note, string $actor): array
    {
        $a = Db::one('SELECT * FROM pm_agent_apps WHERE id = ?', [$appId]);
        if (!$a || $a['status'] !== 'pending') throw ApiError::conflict('This application was already decided.');
        $ok = $decision === 'approve';
        // Only the first of two simultaneous decisions applies (and notifies the member).
        if (Db::run("UPDATE pm_agent_apps SET status = ?, decided_at = UTC_TIMESTAMP(), decided_by = ?, note = ? WHERE id = ? AND status = 'pending'",
            [$ok ? 'approved' : 'declined', mb_substr($actor, 0, 64), mb_substr($note, 0, 255), $appId])->rowCount() !== 1) throw ApiError::conflict('This application was already decided.');
        $m = Members::byId((int) $a['member_id']);
        if ($ok) self::makeAgent($m, $actor);
        else Db::run("UPDATE pm_members SET agent_status = 'declined' WHERE id = ? AND agent_status = 'applied'", [$m['id']]);
        Log::event($actor, 'agent.' . ($ok ? 'approve' : 'decline'), 'member:' . $m['id'], ['note' => $note]);
        Bot::notify(Members::byId((int) $m['id']), $ok ? 'agent_approved' : 'agent_declined', ['note' => $note]);
        return ['ok' => true];
    }

    private static function makeAgent(array $m, string $actor): void
    {
        $handle = $m['agent_handle'] ?: self::freeHandle((string) ($m['tiktok_handle'] ?: $m['tg_username'] ?: 'waiz' . $m['id']), (int) $m['id']);
        Db::run("UPDATE pm_members SET agent_status = 'approved', agent_since = COALESCE(agent_since, UTC_TIMESTAMP()), agent_handle = COALESCE(agent_handle, ?) WHERE id = ?", [$handle, $m['id']]);
    }

    /** Manager: suspend / reinstate / make an agent directly, and the per-agent rate override (null = tier). */
    public static function adminUpdate(int $memberId, array $in, string $actor): array
    {
        $m = Members::byId($memberId);
        if (!$m) throw ApiError::notFound('That member');
        // Validate every supplied field before changing status or the member's public invite link.
        // The rate goes up to US$5.00 per 1,000 since 2026-11-26 (owner: "I can increase their income … like $2").
        $rate = array_key_exists('rate_usd', $in) ? self::overrideRate($m, $in['rate_usd']) : null;
        $handle = null;
        if (isset($in['handle']) && $in['handle'] !== '') {
            $handle = self::cleanHandle((string) $in['handle']);
            if (!self::handleOk($handle) || Db::value('SELECT id FROM pm_members WHERE agent_handle = ? AND id <> ?', [$handle, $memberId])) {
                throw ApiError::validation(['handle' => 'That link name is not available.']);
            }
        }
        if (isset($in['status'])) {
            $s = (string) $in['status'];
            if ($s === 'approved') {
                self::makeAgent($m, $actor);
                // The team's decision also answers a pending application, and a new agent is told in the bot.
                Db::run("UPDATE pm_agent_apps SET status = 'approved', decided_at = UTC_TIMESTAMP(), decided_by = ?, note = 'Approved by the team' WHERE member_id = ? AND status = 'pending'",
                    [mb_substr($actor, 0, 64), $memberId]);
                if ($m['agent_status'] !== 'approved') Bot::notify(Members::byId($memberId), 'agent_approved', ['note' => '']);
            } elseif (in_array($s, ['suspended', 'none'], true)) Db::run('UPDATE pm_members SET agent_status = ? WHERE id = ?', [$s, $memberId]);
        }
        if (array_key_exists('rate_usd', $in)) {
            if ($in['rate_usd'] === null || $in['rate_usd'] === '') {
                Db::run('UPDATE pm_members SET agent_rate_micro = NULL WHERE id = ?', [$memberId]);
            } else {
                Db::run('UPDATE pm_members SET agent_rate_micro = ? WHERE id = ?', [$rate, $memberId]);
            }
        }
        if ($handle !== null) {
            Db::run('UPDATE pm_members SET agent_handle = ? WHERE id = ?', [$handle, $memberId]);
        }
        Log::event($actor, 'agent.update', 'member:' . $memberId, $in);
        return ['ok' => true];
    }

    public static function adminApps(string $status = 'pending'): array
    {
        return array_map(static fn(array $a): array => ['id' => (int) $a['id'], 'member_id' => (int) $a['member_id'], 'name' => trim($a['first_name'] . ' ' . $a['last_name']),
            'tg_username' => $a['tg_username'], 'tiktok' => $a['tiktok_handle'], 'followers' => $a['tiktok_followers'] !== null ? (int) $a['tiktok_followers'] : null,
            'status' => $a['status'], 'answers' => json_decode((string) $a['answers'], true) ?: [], 'invites' => Invites::counts((int) $a['member_id']),
            'created_at' => $a['created_at'], 'decided_at' => $a['decided_at'], 'decided_by' => $a['decided_by'], 'note' => $a['note']],
            Db::all('SELECT a.*, m.first_name, m.last_name, m.tg_username, m.tiktok_handle, m.tiktok_followers FROM pm_agent_apps a JOIN pm_members m ON m.id = a.member_id'
                . ($status === 'all' ? '' : ' WHERE a.status = ' . Db::pdo()->quote($status)) . ' ORDER BY a.id DESC LIMIT 200'));
    }

    public static function adminAgents(string $q = ''): array
    {
        $args = [];
        $where = "(m.agent_status IN ('approved','suspended') OR m.manager = 1)";
        if ($q !== '') { $where .= ' AND (m.first_name LIKE ? OR m.tg_username LIKE ? OR m.agent_handle LIKE ? OR m.tiktok_handle LIKE ? OR m.telegram_id = ?)'; $like = '%' . $q . '%'; $args = [$like, $like, $like, $like, $q]; }
        return array_map(static function (array $m): array {
            $b = Ledger::balances((int) $m['id']);
            return ['member_id' => (int) $m['id'], 'name' => Members::displayName($m), 'tg_username' => $m['tg_username'], 'handle' => $m['agent_handle'], 'tiktok' => $m['tiktok_handle'],
                'followers' => $m['tiktok_followers'] !== null ? (int) $m['tiktok_followers'] : null, 'status' => $m['agent_status'], 'since' => $m['agent_since'],
                'rate_micro' => self::rateMicro($m), 'rate_override' => $m['agent_rate_micro'] !== null, 'invites' => Invites::counts((int) $m['id']),
                'manager' => Members::isManager($m), 'earns' => self::earns($m),
                'earned_micro' => (int) Db::value("SELECT COALESCE(SUM(amount_micro), 0) FROM pm_ledger WHERE member_id = ? AND kind = 'ads' AND state <> 'void'", [$m['id']]), 'balances' => $b];
        }, Db::all("SELECT m.* FROM pm_members m WHERE $where ORDER BY COALESCE(m.agent_since, m.manager_since) DESC LIMIT 300", $args));
    }

    /** apps.waizearn.com/<handle> → the member behind it (active members with a link name). */
    public static function resolve(string $handle): ?array
    {
        $h = self::cleanHandle($handle);
        if (!self::handleOk($h)) return null;
        $m = Db::one("SELECT * FROM pm_members WHERE agent_handle = ? AND status = 'active' AND agent_status <> 'suspended'", [$h]);
        return $m ? ['code' => $m['invite_code'], 'param' => self::param($m), 'handle' => $h, 'name' => Members::displayName($m),
            'tiktok' => $m['tiktok_status'] === 'approved' ? $m['tiktok_handle'] : null, 'photo' => $m['photo_url']] : null;
    }
}

/**
 * Invites. A person reached through a member's link is attributed once, to the FIRST link they opened (pm_invites,
 * unique per Telegram account) — however many Waiz apps they open, they count once. A link is recorded by @waizearn_bot
 * at START (source "bot", the invite link since 2026-11-27), by the hub as soon as it opens ("hub"), or by the app it
 * opens. They count only when they are new to Waiz (no account in any app from more than `late_join_days` days before
 * the link — owner, 2026-11-27: a friend whose first link lost its code can open the agent's link again, or send the
 * code to @waizearn_bot), opened an app, watched `qualify_min_ads` confirmed ads, and are not the inviter in disguise:
 *   same_device    a device key the inviter uses (another account in the same Telegram app)
 *   same_phone     the inviter's hardware print on the same network
 *   multi_account  a phone another Waiz account used first
 *   emulator       a software GPU (emulators, cloud-phone farms)
 *   existing_user  already had a Waiz account before the link
 * The network alone never blocks (owner, 2026-11-27: "agent or manager can invite their family … inside the 1 internet
 * connection") — "same_network" was removed and every invite it had flagged was judged again (Schema v8).
 * Nothing is banned or announced; the invite just does not count. The manager can override a verdict.
 */
final class Invites
{
    public const APPS = ['paldearn', 'learnify', 'hearnify'];

    /** Record a link open (called from the apps, the hub and the agent page). First touch wins. */
    public static function touch(string $source, int $tg, string $code, ?array $dev, string $net, string $firstName = ''): bool
    {
        $agent = Members::byCode($code);
        if (!$agent || $agent['status'] !== 'active' || (string) $agent['telegram_id'] === (string) $tg) return false;
        $isApp = in_array($source, self::APPS, true);
        $ins = Db::run('INSERT IGNORE INTO pm_invites (agent_id, telegram_id, first_name, source, apps, device_key, hw, net, flags, created_at, opened_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ' . ($isApp ? 'UTC_TIMESTAMP()' : 'NULL') . ')',
            [$agent['id'], $tg, mb_substr($firstName, 0, 64), $source, $isApp ? $source : '', $dev['key'] ?? null, (string) ($dev['hw'] ?? ''), $net, (string) ($dev['flags'] ?? '')])->rowCount() === 1;
        if (!$ins && $isApp) {
            // The same friend opened another app through the same inviter: remember it (still one invite).
            Db::run("UPDATE pm_invites SET apps = IF(FIND_IN_SET(?, apps), apps, TRIM(BOTH ',' FROM CONCAT(apps, ',', ?))), opened_at = COALESCE(opened_at, UTC_TIMESTAMP()),
                     device_key = COALESCE(device_key, ?), hw = IF(hw = '', ?, hw), net = IF(net = '', ?, net) WHERE telegram_id = ? AND agent_id = ?",
                [$source, $source, $dev['key'] ?? null, (string) ($dev['hw'] ?? ''), $net, $tg, $agent['id']]);
        }
        return $ins;
    }

    public static function counts(int $agentId): array
    {
        $r = Db::one("SELECT COUNT(*) AS total,
                SUM(qualified_at IS NOT NULL AND (verdict = '' OR override = 'allow') AND COALESCE(override, '') <> 'deny') AS counted,
                SUM(qualified_at IS NULL AND opened_at IS NOT NULL AND (verdict IS NULL OR verdict = '' OR override = 'allow') AND COALESCE(override, '') <> 'deny') AS pending,
                SUM((verdict IS NOT NULL AND verdict <> '' AND COALESCE(override, '') <> 'allow') OR override = 'deny') AS flagged,
                SUM(opened_at IS NULL AND verdict IS NULL) AS waiting
              FROM pm_invites WHERE agent_id = ?", [$agentId]) ?? [];
        return ['total' => (int) $r['total'], 'counted' => (int) $r['counted'], 'pending' => (int) $r['pending'], 'flagged' => (int) $r['flagged'], 'waiting' => (int) $r['waiting']];
    }

    /** The member's latest invites, names shortened. */
    public static function list(int $agentId, int $limit = 30): array
    {
        return array_map(static function (array $i): array {
            $name = trim((string) $i['first_name']);
            $state = ($i['override'] ?? '') === 'deny' ? 'flagged' : ($i['qualified_at'] && ($i['verdict'] === '' || $i['override'] === 'allow') ? 'counted'
                : (($i['verdict'] !== null && $i['verdict'] !== '' && $i['override'] !== 'allow') ? 'flagged' : ($i['opened_at'] ? 'pending' : 'waiting')));
            return ['id' => (int) $i['id'], 'name' => $name !== '' ? mb_substr($name, 0, 1) . str_repeat('•', max(2, min(5, mb_strlen($name) - 1))) : 'Friend',
                'apps' => $i['apps'] === '' ? [] : explode(',', $i['apps']), 'state' => $state, 'reason' => $state === 'flagged' ? (string) ($i['verdict'] ?: 'admin') : '',
                'ads' => (int) $i['ads_total'], 'at' => $i['created_at']];
        }, Db::all('SELECT * FROM pm_invites WHERE agent_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)), [$agentId]));
    }

    // ------------------------------------------------------------------ the apps' own data
    /** @return array<string, ?PDO> */
    private static function pdos(): array
    {
        static $p = null;
        if ($p !== null) return $p;
        require_once WAIZ_ROOT . '/shared/app-dbs.php';
        $p = [];
        foreach (['learnify' => 'waizMainPdo', 'hearnify' => 'waizHearnifyPdo', 'paldearn' => 'waizPaldearnPdo'] as $app => $fn) {
            try { $p[$app] = function_exists($fn) ? $fn() : null; } catch (Throwable $e) { $p[$app] = null; }
        }
        return $p;
    }

    private static function offset(PDO $db): int
    {
        static $o = [];
        $k = spl_object_id($db);
        if (!isset($o[$k])) { try { $o[$k] = (int) $db->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())')->fetchColumn(); } catch (Throwable $e) { $o[$k] = 0; } }
        return $o[$k];
    }

    private static function in(array $ids): string { return implode(',', array_fill(0, count($ids), '?')); }

    /** Each app's account for these Telegram ids: [app][tg] = ['id' => app user id, 'created' => unix UTC]. */
    public static function appUsers(array $tgIds): array
    {
        $out = array_fill_keys(self::APPS, []);
        $tgIds = array_values(array_unique(array_map('strval', $tgIds)));
        if (!$tgIds) return $out;
        $sql = ['learnify' => 'SELECT id, COALESCE(NULLIF(telegram_id, 0), tg_user_id) AS tg, created_at FROM users WHERE telegram_id IN (%1$s) OR tg_user_id IN (%1$s)',
            'hearnify' => 'SELECT id, telegram_id AS tg, created_at FROM hf_users WHERE telegram_id IN (%1$s)',
            'paldearn' => 'SELECT id, tg_id AS tg, created_at FROM pe_users WHERE tg_id IN (%1$s)'];
        foreach (self::pdos() as $app => $db) {
            if (!$db) continue;
            try {
                $off = self::offset($db);
                foreach (array_chunk($tgIds, 300) as $chunk) {
                    $q = $db->prepare(sprintf($sql[$app], self::in($chunk)));
                    $q->execute($app === 'learnify' ? array_merge($chunk, $chunk) : $chunk);
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $created = strtotime((string) $r['created_at'] . ' UTC') - $off;
                        $tg = (string) $r['tg'];
                        if (!isset($out[$app][$tg]) || $created < $out[$app][$tg]['created']) $out[$app][$tg] = ['id' => (int) $r['id'], 'created' => $created];
                    }
                }
            } catch (Throwable $e) { error_log('Promoters appUsers ' . $app . ': ' . $e->getMessage()); }
        }
        return $out;
    }

    /** Device records of these app accounts: [app][userId] = list of [k, hw, net, flags, first]. */
    private static function appDevices(array $usersByApp): array
    {
        $out = [];
        $sql = ['learnify' => 'SELECT user_id, device_id AS k, hw, net, flags, first_seen FROM waiz_device_links WHERE user_id IN (%s)',
            'hearnify' => 'SELECT user_id, device_key AS k, hw, net, flags, first_seen FROM hf_device_links WHERE user_id IN (%s)',
            'paldearn' => 'SELECT user_id, device_key AS k, hw, net, flags, first_seen FROM pe_device_links WHERE user_id IN (%s)'];
        foreach (self::pdos() as $app => $db) {
            $ids = array_values(array_unique(array_map('intval', $usersByApp[$app] ?? [])));
            if (!$db || !$ids) continue;
            try {
                $off = self::offset($db);
                $q = $db->prepare(sprintf($sql[$app], self::in($ids)));
                $q->execute($ids);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $out[$app][(int) $r['user_id']][] = ['k' => (string) $r['k'], 'hw' => (string) ($r['hw'] ?? ''), 'net' => (string) ($r['net'] ?? ''),
                        'flags' => (string) ($r['flags'] ?? ''), 'first' => strtotime((string) $r['first_seen'] . ' UTC') - $off];
                }
            } catch (Throwable $e) { error_log('Promoters appDevices ' . $app . ': ' . $e->getMessage()); }
        }
        return $out;
    }

    /** Was this device key used by ANOTHER account of that app before $since? (one phone counts once) */
    private static function keyUsedBefore(string $app, string $key, int $userId, int $since): bool
    {
        $db = self::pdos()[$app] ?? null;
        if (!$db || $key === '') return false;
        $tbl = ['learnify' => ['waiz_device_links', 'device_id'], 'hearnify' => ['hf_device_links', 'device_key'], 'paldearn' => ['pe_device_links', 'device_key']][$app];
        try {
            $q = $db->prepare("SELECT 1 FROM {$tbl[0]} WHERE {$tbl[1]} = ? AND user_id <> ? AND first_seen < ? LIMIT 1");
            $q->execute([$key, $userId, gmdate('Y-m-d H:i:s', $since + self::offset($db))]);
            return (bool) $q->fetchColumn();
        } catch (Throwable $e) { return false; }
    }

    /** Confirmed canonical rewarded ads per Telegram account on one Manila day: [tg][app] = n. */
    public static function adCounts(array $tgIds, string $day): array
    {
        $out = [];
        $tgIds = array_values(array_unique(array_map('strval', $tgIds)));
        if (!$tgIds) return $out;
        $d = Day::parse($day);
        $from = $d->getTimestamp(); $to = $d->modify('+1 day')->getTimestamp();
        $sql = [
            'learnify' => 'SELECT COALESCE(NULLIF(u.telegram_id, 0), u.tg_user_id) AS tg, COUNT(*) AS n FROM monetag_app_claims c JOIN users u ON u.id = c.user_id
                           WHERE c.status = \'consumed\' AND COALESCE(c.consumed_at, c.created_at) >= ? AND COALESCE(c.consumed_at, c.created_at) < ? AND (u.telegram_id IN (%1$s) OR u.tg_user_id IN (%1$s)) GROUP BY tg',
            'hearnify' => 'SELECT u.telegram_id AS tg, COUNT(*) AS n FROM hf_ad_events e JOIN hf_users u ON u.id = e.user_id
                           WHERE e.verified = 1 AND e.created_at >= ? AND e.created_at < ? AND u.telegram_id IN (%1$s) GROUP BY u.telegram_id',
            'paldearn' => 'SELECT u.tg_id AS tg, COUNT(*) AS n FROM pe_ad_attempts_v2 a JOIN pe_users u ON u.id = a.user_id
                           WHERE a.status = \'credited\' AND a.ad_unit = 1 AND a.valued_at >= ? AND a.valued_at < ? AND u.tg_id IN (%1$s) GROUP BY u.tg_id',
        ];
        foreach (self::pdos() as $app => $db) {
            if (!$db) continue;
            try {
                $off = self::offset($db);
                $range = [gmdate('Y-m-d H:i:s', $from + $off), gmdate('Y-m-d H:i:s', $to + $off)];
                foreach (array_chunk($tgIds, 300) as $chunk) {
                    $q = $db->prepare(sprintf($sql[$app], self::in($chunk)));
                    $q->execute(array_merge($range, $chunk, $app === 'learnify' ? $chunk : []));
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string) $r['tg']][$app] = ($out[(string) $r['tg']][$app] ?? 0) + (int) $r['n'];
                }
            } catch (Throwable $e) { error_log('Promoters adCounts ' . $app . ': ' . $e->getMessage()); }
        }
        // Learnify also has valued Monetag impressions that never became a consumed claim (2026-11-26): counted exactly as
        // the site-wide ad counter counts them (shared/global-ad-funding.php), so every ad a friend watched counts once.
        $db = self::pdos()['learnify'] ?? null;
        if ($db) {
            try {
                $off = self::offset($db);
                $range = [gmdate('Y-m-d H:i:s', $from + $off), gmdate('Y-m-d H:i:s', $to + $off)];
                foreach (array_chunk($tgIds, 300) as $chunk) {
                    $q = $db->prepare('SELECT p.telegram_id AS tg, COUNT(DISTINCT p.ymid) AS n FROM monetag_postbacks p
                                        WHERE p.event_type = \'impression\' AND p.reward_event_type = \'valued\' AND p.created_at >= ? AND p.created_at < ?
                                          AND p.telegram_id IN (' . self::in($chunk) . ')
                                          AND NOT EXISTS (SELECT 1 FROM monetag_app_claims c WHERE c.token = p.ymid AND c.status = \'consumed\') GROUP BY p.telegram_id');
                    $q->execute(array_merge($range, $chunk));
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string) $r['tg']]['learnify'] = ($out[(string) $r['tg']]['learnify'] ?? 0) + (int) $r['n'];
                }
            } catch (Throwable $e) { error_log('Promoters adCounts learnify valued impressions: ' . $e->getMessage()); }
        }
        return $out;
    }

    /** Store one day's counts for these accounts and refresh their totals. */
    public static function refreshAds(array $tgIds, string $day): int
    {
        $counts = self::adCounts($tgIds, $day);
        $n = 0;
        foreach ($counts as $tg => $apps) {
            foreach ($apps as $app => $ads) {
                Db::run('INSERT INTO pm_invite_ads (telegram_id, day, app, ads, updated_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE ads = VALUES(ads), updated_at = VALUES(updated_at)', [$tg, $day, $app, $ads]);
                $n += $ads;
            }
        }
        foreach (array_chunk(array_values(array_unique(array_map('strval', $tgIds))), 500) as $chunk) {
            Db::run('UPDATE pm_invites i SET ads_total = (SELECT COALESCE(SUM(a.ads), 0) FROM pm_invite_ads a WHERE a.telegram_id = i.telegram_id),
                     last_ads_day = (SELECT MAX(a.day) FROM pm_invite_ads a WHERE a.telegram_id = i.telegram_id AND a.ads > 0) WHERE i.telegram_id IN (' . self::in($chunk) . ')', $chunk);
        }
        return $n;
    }

    // ------------------------------------------------------------------ the worker pass
    /** Opened? new to Waiz? the inviter in disguise? ads? counted? — for invites that still need an answer. */
    public static function sync(float $deadline = 0): array
    {
        $rep = ['opened' => 0, 'judged' => 0, 'counted' => 0, 'ads' => 0];
        $rows = Db::all('SELECT * FROM pm_invites WHERE (opened_at IS NULL OR verdict IS NULL) AND created_at >= UTC_TIMESTAMP() - INTERVAL 60 DAY
                          AND COALESCE(override, \'\') <> \'deny\' ORDER BY id DESC LIMIT 400');
        if ($rows) {
            $users = self::appUsers(array_column($rows, 'telegram_id'));
            $launch = self::hubLaunches(array_column($rows, 'telegram_id'));
            $byApp = [];
            foreach (self::APPS as $app) $byApp[$app] = array_column($users[$app], 'id');
            $agentIds = array_values(array_unique(array_map('intval', array_column($rows, 'agent_id'))));
            $agents = self::agentFootprint($agentIds);
            $inviteeDev = self::appDevices($byApp);
            foreach ($rows as $i) {
                if ($deadline > 0 && microtime(true) > $deadline) break;
                $tg = (string) $i['telegram_id'];
                $touch = strtotime($i['created_at'] . ' UTC');
                $firstApp = null; $apps = [];
                foreach (self::APPS as $app) if (isset($users[$app][$tg])) { $apps[] = $app; $firstApp = $firstApp === null ? $users[$app][$tg]['created'] : min($firstApp, $users[$app][$tg]['created']); }
                // opened: an app account exists, or the hub launched an app for them after the link
                if (!$i['opened_at'] && ($apps || isset($launch[$tg]))) {
                    $at = max($touch, (int) ($firstApp ?? $launch[$tg]));
                    Db::run('UPDATE pm_invites SET opened_at = ?, apps = IF(apps = \'\', ?, apps) WHERE id = ?', [gmdate('Y-m-d H:i:s', $at), implode(',', $apps), $i['id']]);
                    $i['opened_at'] = gmdate('Y-m-d H:i:s', $at);
                    $rep['opened']++;
                }
                if ($i['verdict'] === null && $i['opened_at']) {
                    $verdict = self::judge($i, $tg, $touch, $users, $inviteeDev, $agents[(int) $i['agent_id']] ?? ['keys' => [], 'devs' => [], 'nets' => []], (int) ($launch[$tg] ?? 0));
                    if ($verdict !== null) {
                        Db::run('UPDATE pm_invites SET verdict = ?, verdict_at = UTC_TIMESTAMP() WHERE id = ?', [$verdict, $i['id']]);
                        $i['verdict'] = $verdict;
                        $rep['judged']++;
                    }
                }
            }
        }
        // Ads of every invite that may count (today and yesterday, so late confirmations land), then qualification.
        // Friends quiet for 30 days are skipped here (the nightly settlement still reads every friend for its day).
        $live = Db::all("SELECT telegram_id FROM pm_invites WHERE opened_at IS NOT NULL AND (verdict = '' OR override = 'allow') AND COALESCE(override, '') <> 'deny'
                          AND (created_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY OR last_ads_day >= CURDATE() - INTERVAL 30 DAY) ORDER BY id DESC LIMIT 20000");
        $ids = array_column($live, 'telegram_id');
        if ($ids && ($deadline <= 0 || microtime(true) < $deadline)) {
            $today = Day::today();
            $rep['ads'] = self::refreshAds($ids, $today);
            $last = (string) Cfg::state('ads_yesterday_at', '');
            if ($last < gmdate('Y-m-d H', time() - 3600)) { self::refreshAds($ids, Day::parse($today)->modify('-1 day')->format('Y-m-d')); Cfg::setState('ads_yesterday_at', gmdate('Y-m-d H')); }
        }
        $min = (int) Cfg::get('qualify_min_ads');
        $rep['counted'] = Db::run("UPDATE pm_invites SET qualified_at = UTC_TIMESTAMP() WHERE qualified_at IS NULL AND opened_at IS NOT NULL AND ads_total >= ?
                                    AND (verdict = '' OR override = 'allow') AND COALESCE(override, '') <> 'deny'", [$min])->rowCount();
        return $rep;
    }

    /** The hub (Mini App Hub) launch log: the first app opened through it, per account. */
    private static function hubLaunches(array $tgIds): array
    {
        $out = [];
        $db = self::pdos()['learnify'] ?? null;
        $tgIds = array_values(array_unique(array_map('strval', $tgIds)));
        if (!$db || !$tgIds) return $out;
        try {
            $off = self::offset($db);
            foreach (array_chunk($tgIds, 300) as $chunk) {
                $q = $db->prepare('SELECT telegram_id, MIN(created_at) AS first FROM wh_launch_log WHERE telegram_id IN (' . self::in($chunk) . ') GROUP BY telegram_id');
                $q->execute($chunk);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string) $r['telegram_id']] = strtotime((string) $r['first'] . ' UTC') - $off;
            }
        } catch (Throwable $e) {}
        return $out;   // tg => unix time of the first app launched from the hub
    }

    /** The inviters' own devices and networks: Promoters itself, plus their accounts in the apps. */
    private static function agentFootprint(array $agentIds): array
    {
        $out = [];
        if (!$agentIds) return $out;
        $members = Db::all('SELECT id, telegram_id FROM pm_members WHERE id IN (' . self::in($agentIds) . ')', $agentIds);
        $tgToAgent = [];
        foreach ($members as $m) { $tgToAgent[(string) $m['telegram_id']] = (int) $m['id']; $out[(int) $m['id']] = ['keys' => [], 'devs' => [], 'nets' => []]; }
        foreach (Db::all('SELECT member_id, device_key, hw, net, flags, last_seen FROM pm_devices WHERE member_id IN (' . self::in($agentIds) . ')', $agentIds) as $d) {
            $out[(int) $d['member_id']]['keys'][] = $d['device_key'];
            $out[(int) $d['member_id']]['devs'][] = ['hw' => $d['hw'], 'net' => $d['net'], 'flags' => $d['flags']];
            if ($d['net'] !== '') $out[(int) $d['member_id']]['nets'][$d['net']] = strtotime($d['last_seen'] . ' UTC');
        }
        foreach (Db::all('SELECT member_id, net, last_seen FROM pm_nets WHERE member_id IN (' . self::in($agentIds) . ')', $agentIds) as $n) {
            $out[(int) $n['member_id']]['nets'][$n['net']] = max($out[(int) $n['member_id']]['nets'][$n['net']] ?? 0, strtotime($n['last_seen'] . ' UTC'));
        }
        $users = self::appUsers(array_keys($tgToAgent));
        $byApp = [];
        foreach (self::APPS as $app) $byApp[$app] = array_column($users[$app], 'id');
        $devs = self::appDevices($byApp);
        foreach (self::APPS as $app) {
            foreach ($users[$app] as $tg => $u) {
                $aid = $tgToAgent[(string) $tg] ?? null;
                if ($aid === null) continue;
                foreach ($devs[$app][$u['id']] ?? [] as $d) {
                    $out[$aid]['keys'][] = $d['k'];
                    $out[$aid]['devs'][] = ['hw' => $d['hw'], 'net' => $d['net'], 'flags' => $d['flags']];
                    if ($d['net'] !== '') $out[$aid]['nets'][$d['net']] = max($out[$aid]['nets'][$d['net']] ?? 0, time());
                }
            }
        }
        return $out;
    }

    /** The verdict for one opened invite, or null to decide later (no device seen yet, < 48 h). */
    private static function judge(array $i, string $tg, int $touch, array $users, array $inviteeDev, array $agent, int $hubFirst): ?string
    {
        // existing_user: a Waiz account (or a hub launch) from before the link. A friend who joined at most late_join_days
        // days before it still counts (2026-11-27); otherwise 15 minutes of slack for clocks.
        $grace = max(900, (int) Cfg::get('late_join_days') * 86400);
        foreach (self::APPS as $app) if (isset($users[$app][$tg]) && $users[$app][$tg]['created'] < $touch - $grace) return 'existing_user';
        if ($hubFirst > 0 && $hubFirst < $touch - $grace) return 'existing_user';
        $devs = [];
        if (!empty($i['device_key'])) $devs[] = ['k' => (string) $i['device_key'], 'hw' => (string) $i['hw'], 'net' => (string) $i['net'], 'flags' => (string) $i['flags'], 'app' => '', 'uid' => 0, 'first' => $touch];
        foreach (self::APPS as $app) {
            if (!isset($users[$app][$tg])) continue;
            foreach ($inviteeDev[$app][$users[$app][$tg]['id']] ?? [] as $d) $devs[] = $d + ['app' => $app, 'uid' => $users[$app][$tg]['id']];
        }
        foreach ($devs as $d) if (str_contains($d['flags'], 'e')) return 'emulator';
        foreach ($devs as $d) if ($d['k'] !== '' && in_array($d['k'], $agent['keys'], true)) return 'same_device';
        foreach ($devs as $d) {
            if (!str_contains($d['flags'], 'g') || $d['net'] === '') continue;
            foreach ($agent['devs'] as $a) if (str_contains((string) $a['flags'], 'g') && $a['hw'] === $d['hw'] && $a['net'] === $d['net']) return 'same_phone';
        }
        // No network rule (owner, 2026-11-27): family and friends on the agent's own internet count.
        foreach ($devs as $d) if ($d['app'] !== '' && $d['k'] !== '' && self::keyUsedBefore($d['app'], $d['k'], (int) $d['uid'], (int) $d['first'])) return 'multi_account';
        if (!$devs && strtotime((string) $i['opened_at'] . ' UTC') > time() - 172800) return null;
        return '';
    }

    // ------------------------------------------------------------------ manager
    public static function adminList(array $f): array
    {
        $where = ['1=1']; $args = [];
        if (!empty($f['agent'])) { $where[] = 'i.agent_id = ?'; $args[] = (int) $f['agent']; }
        $st = (string) ($f['state'] ?? '');
        if ($st === 'flagged') $where[] = "((i.verdict IS NOT NULL AND i.verdict <> '' AND COALESCE(i.override, '') <> 'allow') OR i.override = 'deny')";
        elseif ($st === 'counted') $where[] = "i.qualified_at IS NOT NULL AND (i.verdict = '' OR i.override = 'allow') AND COALESCE(i.override, '') <> 'deny'";
        elseif ($st === 'pending') $where[] = 'i.qualified_at IS NULL AND i.opened_at IS NOT NULL';
        return array_map(static fn(array $i): array => ['id' => (int) $i['id'], 'agent_id' => (int) $i['agent_id'], 'agent' => Members::displayName($i), 'agent_handle' => $i['agent_handle'],
            'telegram_id' => (string) $i['telegram_id'], 'first_name' => $i['inv_name'], 'source' => $i['source'], 'apps' => $i['apps'], 'net' => $i['net'],
            'verdict' => $i['verdict'], 'override' => $i['override'], 'opened_at' => $i['opened_at'], 'qualified_at' => $i['qualified_at'], 'ads' => (int) $i['ads_total'], 'created_at' => $i['created_at']],
            Db::all('SELECT i.*, i.first_name AS inv_name, m.first_name, m.last_name, m.tg_username, m.agent_handle FROM pm_invites i JOIN pm_members m ON m.id = i.agent_id
                      WHERE ' . implode(' AND ', $where) . ' ORDER BY i.id DESC LIMIT 300', $args));
    }

    /** allow (count it although flagged) / deny (never count) / clear (back to the automatic verdict). */
    public static function override(int $id, string $value, string $actor): array
    {
        if (!in_array($value, ['allow', 'deny', 'clear'], true)) throw ApiError::validation(['value' => 'Choose allow, deny or clear.']);
        Db::run('UPDATE pm_invites SET override = ? WHERE id = ?', [$value === 'clear' ? null : $value, $id]);
        Log::event($actor, 'invite.override', 'invite:' . $id, ['value' => $value]);
        return ['ok' => true];
    }
}

/** Daily and weekly invite missions (counted invites in the Manila day / Mon–Sun week). */
final class Missions
{
    public static function state(array $m): array
    {
        $out = [];
        foreach (['daily', 'weekly'] as $k) {
            [$fromDay, $toDay] = $k === 'daily' ? [Day::today(), Day::today()] : Day::weekRange();
            $period = $k === 'daily' ? Day::today() : Day::weekKey();
            $from = Day::utcRange($fromDay)[0]; $to = Day::utcRange($toDay)[1];
            $progress = (int) Db::value("SELECT COUNT(*) FROM pm_invites WHERE agent_id = ? AND qualified_at >= ? AND qualified_at < ?
                                          AND (verdict = '' OR override = 'allow') AND COALESCE(override, '') <> 'deny'", [$m['id'], $from, $to]);
            $target = (int) Cfg::get($k . '_target');
            $amount = (float) Cfg::get($k . '_reward'); $cur = (string) Cfg::get($k . '_currency');
            $claimed = Db::value('SELECT claimed_at FROM pm_missions WHERE member_id = ? AND mission = ? AND period = ?', [$m['id'], $k, $period]);
            $out[$k] = ['period' => $period, 'from' => $fromDay, 'to' => $toDay, 'progress' => min($progress, $target), 'target' => $target, 'reward' => $amount,
                'currency' => $cur, 'reward_micro' => Cash::reward($amount, $cur), 'claimed' => (bool) $claimed, 'claimable' => !$claimed && $progress >= $target,
                'ends' => Day::utcRange($toDay)[1]];
        }
        // The first counted friends — the agent-application goal — pay a one-time bonus (₱10 = $0.17 by default).
        $target = max(1, (int) Cfg::get('agent_min_invites'));
        $counted = Invites::counts((int) $m['id'])['counted'];
        $amount = (float) Cfg::get('first_reward'); $cur = (string) Cfg::get('first_currency');
        $claimed = Db::value("SELECT claimed_at FROM pm_missions WHERE member_id = ? AND mission = 'first' AND period = 'once'", [$m['id']]);
        $out['first'] = ['period' => 'once', 'progress' => min($counted, $target), 'target' => $target, 'reward' => $amount, 'currency' => $cur,
            'reward_micro' => Cash::reward($amount, $cur), 'claimed' => (bool) $claimed, 'claimable' => !$claimed && $amount > 0 && $counted >= $target];
        return $out;
    }

    public static function claim(array $m, string $mission): array
    {
        if (!in_array($mission, ['daily', 'weekly', 'first'], true)) throw ApiError::validation(['mission' => 'Unknown mission.']);
        $s = self::state($m)[$mission];
        if ($s['claimed']) throw ApiError::conflict('Already claimed.');
        if (!$s['claimable']) throw new ApiError('NOT_ELIGIBLE', 'Invite ' . ($s['target'] - $s['progress']) . ' more friends to claim this.', 409);
        $hold = (int) Cfg::get('missions_hold_days');
        Db::transaction(static function () use ($m, $mission, $s, $hold): void {
            Db::run('INSERT INTO pm_missions (member_id, mission, period, target, reward_micro, claimed_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())', [$m['id'], $mission, $s['period'], $s['target'], $s['reward_micro']]);
            Ledger::credit((int) $m['id'], 'mission', 'mission:' . $m['id'] . ':' . $mission . ':' . $s['period'], $s['reward_micro'], $hold,
                $mission === 'first' ? 'First ' . $s['target'] . ' friends bonus' : ucfirst($mission) . ' mission · ' . $s['target'] . ' invites');
            Db::run('INSERT INTO pm_daily (member_id, day, mission_micro) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE mission_micro = mission_micro + VALUES(mission_micro)', [$m['id'], Day::today(), $s['reward_micro']]);
        });
        Log::event('member:' . $m['id'], 'mission.claim', $mission . ':' . $s['period'], ['micro' => $s['reward_micro']]);
        return self::state($m);
    }
}

/**
 * Agents' and managers' ad earnings, settled once per Manila day (after the day ends + 1 hour, so late confirmations land):
 * counted invitees' confirmed ads × the agent's rate per 1,000 → a credit on hold for ads_hold_days. Optional guards:
 * the busy-day rate (Watch Value tiers) and a daily programme budget (all of the day's earnings scale down).
 */
final class Settle
{
    public static function run(float $deadline = 0): array
    {
        $yesterday = Day::parse(Day::today())->modify('-1 day')->format('Y-m-d');
        if (Day::now() < Day::parse(Day::today())->modify('+1 hour')) $yesterday = Day::parse($yesterday)->modify('-1 day')->format('Y-m-d');
        $last = (string) (Db::value('SELECT MAX(day) FROM pm_settlements') ?? '');
        $start = $last !== '' ? Day::parse($last)->modify('+1 day')->format('Y-m-d') : Day::parse($yesterday)->modify('-6 days')->format('Y-m-d');
        $out = [];
        for ($d = $start; $d <= $yesterday && count($out) < 3; $d = Day::parse($d)->modify('+1 day')->format('Y-m-d')) {
            if ($deadline > 0 && microtime(true) > $deadline) break;
            $out[$d] = self::day($d);
        }
        return $out;
    }

    public static function day(string $day, string $actor = 'system'): array
    {
        if (Db::value('SELECT day FROM pm_settlements WHERE day = ?', [$day])) return ['skipped' => 'done'];
        // Approved agents, and managers (2026-11-26: selected by the team, agent or not) whose agent access is not paused —
        // the same rule as Agents::earns(). One row per invited friend, so a manager who is also an agent is paid once.
        $end = Day::utcRange($day)[1];
        $invites = Db::all("SELECT i.telegram_id, i.agent_id FROM pm_invites i JOIN pm_members m ON m.id = i.agent_id
                             WHERE ((m.agent_status = 'approved' AND m.agent_since < ?)
                                    OR (m.manager = 1 AND m.status = 'active' AND m.agent_status <> 'suspended' AND m.manager_since < ?))
                               AND i.opened_at IS NOT NULL AND i.opened_at < ?
                               AND (i.verdict = '' OR i.override = 'allow') AND COALESCE(i.override, '') <> 'deny'", [$end, $end, $end]);
        $byAgent = [];
        foreach ($invites as $i) $byAgent[(int) $i['agent_id']][] = (string) $i['telegram_id'];
        $all = array_merge(...array_values($byAgent ?: [[]]));
        if ($all) Invites::refreshAds($all, $day);
        $ads = [];
        foreach (array_chunk($all, 500) as $chunk) {
            foreach (Db::all('SELECT telegram_id, SUM(ads) AS n FROM pm_invite_ads WHERE day = ? AND telegram_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ') GROUP BY telegram_id', array_merge([$day], $chunk)) as $r) $ads[(string) $r['telegram_id']] = (int) $r['n'];
        }
        $factor = 1.0;
        if (Cfg::get('busy_guard')) {
            try {
                require_once WAIZ_ROOT . '/shared/global-ad-funding.php';
                $counts = waizGlobalAdDailyCounts($day, $day);
                $factor = waizGlobalAdFundingRate($counts === null ? null : (int) ($counts[$day] ?? 0), null);
            } catch (Throwable $e) { $factor = 1.0; }
        }
        $plan = [];
        $sum = 0;
        foreach ($byAgent as $aid => $tgs) {
            $n = 0;
            foreach ($tgs as $tg) $n += $ads[$tg] ?? 0;
            if ($n <= 0) continue;
            $m = Members::byId($aid);
            $amount = (int) floor($n * Agents::rateMicro($m) / 1000 * $factor);
            $plan[$aid] = ['ads' => $n, 'amount' => $amount];
            $sum += $amount;
        }
        $budget = Cash::micro((float) Cfg::get('daily_budget_usd'));
        if ($budget > 0 && $sum > $budget) {
            $scale = $budget / $sum;
            foreach ($plan as $aid => $p) $plan[$aid]['amount'] = (int) floor($p['amount'] * $scale);
            $factor *= $scale;
            $sum = array_sum(array_column($plan, 'amount'));
        }
        $hold = (int) Cfg::get('ads_hold_days');
        Db::transaction(static function () use ($plan, $day, $hold, $factor, $sum): void {
            foreach ($plan as $aid => $p) {
                if ($p['amount'] > 0) Ledger::credit($aid, 'ads', 'ads:' . $aid . ':' . $day, $p['amount'], $hold, 'Friends watched ' . number_format($p['ads']) . ' ads · ' . $day);
                Db::run('INSERT INTO pm_daily (member_id, day, ads_micro, invite_ads) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE ads_micro = VALUES(ads_micro), invite_ads = VALUES(invite_ads)', [$aid, $day, $p['amount'], $p['ads']]);
            }
            Db::run('INSERT INTO pm_settlements (day, agents, ads, amount_micro, factor, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                [$day, count($plan), array_sum(array_column($plan, 'ads')), $sum, round(min(9.9999, $factor), 4)]);
        });
        Log::event($actor, 'settle.day', $day, ['agents' => count($plan), 'micro' => $sum, 'factor' => $factor]);
        return ['agents' => count($plan), 'amount_micro' => $sum, 'factor' => $factor];
    }

    /** What the agent (or manager) is making today, live (counted invitees' ads so far × rate; settled tonight). */
    public static function today(array $m): array
    {
        if (!Agents::earns($m)) {
            $n = (int) Db::value("SELECT COALESCE(SUM(a.ads), 0) FROM pm_invite_ads a JOIN pm_invites i ON i.telegram_id = a.telegram_id
                                   WHERE i.agent_id = ? AND a.day = ? AND (i.verdict = '' OR i.override = 'allow')", [$m['id'], Day::today()]);
            return ['ads' => $n, 'micro' => 0, 'agent' => false];
        }
        $n = (int) Db::value("SELECT COALESCE(SUM(a.ads), 0) FROM pm_invite_ads a JOIN pm_invites i ON i.telegram_id = a.telegram_id
                               WHERE i.agent_id = ? AND a.day = ? AND i.opened_at IS NOT NULL AND (i.verdict = '' OR i.override = 'allow') AND COALESCE(i.override, '') <> 'deny'", [$m['id'], Day::today()]);
        return ['ads' => $n, 'micro' => (int) floor($n * Agents::rateMicro($m) / 1000), 'agent' => true];
    }
}

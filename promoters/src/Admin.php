<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Db;

/** Dashboard › Promoters (the manager). Called from dashboard/api/promoter.php after the dashboard sign-in and CSRF. */
final class Admin
{
    public static function handle(string $action, array $in, string $actor, bool $write): array
    {
        Schema::ensure();
        $need = static function () use ($write): void { if (!$write) throw new ApiError('METHOD_NOT_ALLOWED', 'Use POST for changes.', 405); };
        switch ($action) {
            case 'overview': return Stats::overview() + ['settings' => Cfg::all(), 'badges' => self::badges(),
                'events' => Db::all('SELECT id, actor, action, subject, created_at FROM pm_events ORDER BY id DESC LIMIT 8')];
            case 'badges': return self::badges();
            // TikTok profile reviews
            case 'profiles': return ['rows' => Tiktok::adminList((string) ($in['status'] ?? 'open'))];
            case 'profile_decide': $need();
                $id = (int) ($in['id'] ?? 0);
                return ($in['decision'] ?? '') === 'approve'
                    ? Tiktok::approve($id, $actor, isset($in['followers']) && $in['followers'] !== '' ? max(0, (int) $in['followers']) : null)
                    : Tiktok::decline($id, $actor, (string) ($in['reason'] ?? ''));
            case 'profile_followers': $need(); return Tiktok::setFollowers((int) ($in['member_id'] ?? 0), (int) ($in['followers'] ?? 0), $actor);
            // clips
            case 'clips': return ['rows' => Clips::adminList((string) ($in['status'] ?? 'open'))];
            case 'clip_decide': $need(); return Clips::decide((int) ($in['id'] ?? 0), (string) ($in['decision'] ?? ''), (int) ($in['views'] ?? 0), !empty($in['public']), (string) ($in['reason'] ?? ''), $actor);
            case 'clip_flags': $need(); return Clips::setFlags((int) ($in['id'] ?? 0), isset($in['public']) ? (bool) $in['public'] : null, isset($in['featured']) ? (bool) $in['featured'] : null, $actor);
            // agents & invites
            case 'agents': return ['apps' => Agents::adminApps((string) ($in['apps'] ?? 'pending')), 'agents' => Agents::adminAgents(trim((string) ($in['q'] ?? '')))];
            case 'app_decide': $need(); return Agents::decide((int) ($in['id'] ?? 0), (string) ($in['decision'] ?? ''), (string) ($in['note'] ?? ''), $actor);
            case 'agent_update': $need(); return Agents::adminUpdate((int) ($in['member_id'] ?? 0), array_intersect_key($in, ['status' => 1, 'rate_usd' => 1, 'handle' => 1]), $actor);
            case 'invites': return ['rows' => Invites::adminList(['agent' => (int) ($in['agent'] ?? 0), 'state' => (string) ($in['state'] ?? '')])];
            case 'invite_override': $need(); return Invites::override((int) ($in['id'] ?? 0), (string) ($in['value'] ?? ''), $actor);
            // payouts
            case 'payouts': return ['rows' => Payouts::adminList((string) ($in['status'] ?? 'open')), 'cycle' => Day::cycle(), 'last' => Day::lastEndedCycle(), 'done' => Cfg::state('cycles_done', [])];
            case 'payout_mark': $need(); return Payouts::adminMark((int) ($in['id'] ?? 0), (string) ($in['status'] ?? ''), (string) ($in['reference'] ?? ''), (string) ($in['note'] ?? ''), $actor);
            case 'run_cycle': $need(); return Payouts::runCycle(null, $actor, !empty($in['force']));
            // members
            case 'members': return ['rows' => self::members(trim((string) ($in['q'] ?? '')), (string) ($in['role'] ?? ''))];
            case 'member': return self::member((int) ($in['id'] ?? 0));
            // Managers (owner, 2026-11-26): only they may use /myinvite and /editinvite, and they earn from invited friends' ads.
            case 'manager_update': $need();
                return Agents::setManager((int) ($in['member_id'] ?? 0), array_intersect_key($in, ['manager' => 1, 'rate_usd' => 1, 'notify' => 1]), $actor);
            // The manager desk (owner, 2026-11-27): the managers who may settle withdrawals in Promoters, their PIN, their decisions.
            case 'desk_update': $need();
                return Desk::setAccess((int) ($in['member_id'] ?? 0), filter_var($in['desk'] ?? false, FILTER_VALIDATE_BOOLEAN), !empty($in['notify']), $actor);
            case 'desk_pin_reset': $need(); return Desk::resetPin((int) ($in['member_id'] ?? 0), $actor);
            case 'desk_log': return ['rows' => Desk::adminLog((int) ($in['member_id'] ?? 0)), 'pay_usd' => Desk::payUsd()];
            case 'adjust': $need(); return self::adjust($in, $actor);
            case 'member_status': $need();
                $s = (string) ($in['status'] ?? '');
                if (!in_array($s, ['active', 'restricted', 'banned'], true)) throw ApiError::validation(['status' => 'Choose active, restricted or banned.']);
                Db::run('UPDATE pm_members SET status = ? WHERE id = ?', [$s, (int) ($in['id'] ?? 0)]);
                if ($s !== 'active') Db::run('DELETE FROM pm_sessions WHERE member_id = ?', [(int) ($in['id'] ?? 0)]);
                Log::event($actor, 'member.status', 'member:' . (int) ($in['id'] ?? 0), ['status' => $s]);
                return ['ok' => true];
            // settings
            case 'settings': return ['settings' => Cfg::all(), 'defaults' => Cfg::DEFAULTS, 'campaigns' => Campaigns::all(), 'usd_per_php' => Cash::usdPerPhp(),
                'anon' => Anonymity::staffAlerts()];
            // My admin anonymity (2026-12-19): switches paused because someone changed the member's rights during a write.
            case 'anon_alerts': return ['rows' => Anonymity::staffAlerts()];
            case 'anon_unfreeze': $need(); return Anonymity::unfreeze((int) ($in['chat_id'] ?? 0), (int) ($in['member_id'] ?? 0), $actor);
            case 'settings_save': $need(); return ['settings' => Cfg::save((array) ($in['patch'] ?? []), $actor)];
            case 'campaign_save': $need(); return ['campaign' => Campaigns::save((array) ($in['campaign'] ?? []), $actor)];
            case 'worker_run': $need(); return ['report' => Worker::tick(20.0, true)];
            // support (members write in the app; the team answers here) and the quick agent decision
            case 'support': return ['rows' => Support::adminList((string) ($in['status'] ?? 'open'))];
            case 'support_thread': return Support::adminThread((int) ($in['member_id'] ?? 0));
            case 'support_reply': $need(); return Support::reply((int) ($in['member_id'] ?? 0), (string) ($in['body'] ?? ''), !empty($in['close']), $actor);
            case 'support_status': $need(); return Support::setStatus((int) ($in['member_id'] ?? 0), (string) ($in['status'] ?? ''), $actor);
            case 'tiktok_change_enable': $need(); return Support::enableTikTokChange((int) ($in['member_id'] ?? 0), $actor);
            case 'make_agent': $need(); return Support::makeAgent((int) ($in['member_id'] ?? 0), $actor, !empty($in['reply']));
            case 'events': return ['rows' => Db::all('SELECT id, actor, action, subject, data, created_at FROM pm_events ORDER BY id DESC LIMIT 200')];
            // Build your own app/game requests (2026-11-24): approve with the Telegram contact who builds it, or decline.
            case 'builds': return ['rows' => Build::adminList((string) ($in['status'] ?? 'pending')), 'price_usd' => Build::PRICE_USD, 'down_usd' => Build::DOWN_USD];
            case 'build_decide': $need(); return Build::decide((int) ($in['id'] ?? 0), (string) ($in['decision'] ?? ''), (string) ($in['contact'] ?? ''), (string) ($in['note'] ?? ''), $actor);
            // Promote your link requests (2026-11-29): approve with the Telegram contact who takes the payment and posts it, or decline.
            case 'promos': return ['rows' => Promo::adminList((string) ($in['status'] ?? 'pending')), 'price_usd' => (float) Cfg::get('promo_post_usd'), 'communities' => Promo::offer()['communities']];
            case 'promo_decide': $need(); return Promo::decide((int) ($in['id'] ?? 0), (string) ($in['decision'] ?? ''), (string) ($in['contact'] ?? ''), (string) ($in['note'] ?? ''), $actor);
        }
        throw ApiError::notFound('That action');
    }

    public static function badges(): array
    {
        return ['profiles' => (int) Db::value("SELECT COUNT(*) FROM pm_tiktok_checks WHERE status = 'admin'"),
            'clips' => (int) Db::value("SELECT COUNT(*) FROM pm_clips WHERE status IN ('review','recount')"),
            'apps' => (int) Db::value("SELECT COUNT(*) FROM pm_agent_apps WHERE status = 'pending'"),
            'payouts' => (int) Db::value("SELECT COUNT(*) FROM pm_payouts WHERE status IN ('scheduled','review','processing')"),
            'support' => (int) Db::value("SELECT COUNT(*) FROM pm_support_threads WHERE status = 'open'"), 'builds' => Build::pendingCount(), 'promos' => Promo::pendingCount(),
            'anon' => Anonymity::frozenCount()];
    }

    private static function members(string $q, string $role = ''): array
    {
        $args = []; $where = '1=1';
        if ($q !== '') {
            $where = '(m.first_name LIKE ? OR m.last_name LIKE ? OR m.tg_username LIKE ? OR m.tiktok_handle LIKE ? OR m.agent_handle LIKE ? OR m.telegram_id = ? OR m.invite_code = ?)';
            $l = '%' . $q . '%'; $args = [$l, $l, $l, $l, $l, $q, strtolower($q)];
        }
        if ($role === 'managers') $where .= ' AND m.manager = 1';
        elseif ($role === 'agents') $where .= " AND m.agent_status IN ('approved','suspended')";
        return array_map(static function (array $m): array {
            $b = Ledger::balances((int) $m['id']);
            return ['id' => (int) $m['id'], 'name' => Members::displayName($m), 'tg_username' => $m['tg_username'], 'telegram_id' => (string) $m['telegram_id'],
                'tiktok' => $m['tiktok_handle'], 'tiktok_status' => $m['tiktok_status'], 'agent_status' => $m['agent_status'], 'handle' => $m['agent_handle'],
                'manager' => (int) ($m['manager'] ?? 0) === 1, 'desk' => Members::isDesk($m),
                'status' => $m['status'], 'country' => $m['country'], 'created_at' => $m['created_at'], 'last_seen_at' => $m['last_seen_at'], 'balances' => $b];
        }, Db::all("SELECT m.* FROM pm_members m WHERE $where ORDER BY m.last_seen_at DESC LIMIT 200", $args));
    }

    private static function member(int $id): array
    {
        $m = Members::byId($id);
        if (!$m) throw ApiError::notFound('That member');
        $desk = Desk::adminView($m);
        unset($m['desk_pin']);   // the manager desk PIN's hash never leaves the server
        return ['member' => $m, 'desk' => $desk, 'balances' => Ledger::balances($id), 'ledger' => Ledger::history($id, 100), 'payouts' => Payouts::memberPayouts($id, 50),
            'wallet' => Payouts::wallet($id), 'invites' => Invites::counts($id), 'clips' => Clips::mine($m), 'agent' => Agents::view($m), 'tiktok' => Tiktok::state($m),
            'devices' => Db::all('SELECT device_key, hw, net, flags, first_seen, last_seen FROM pm_devices WHERE member_id = ? ORDER BY last_seen DESC LIMIT 20', [$id]),
            'nets' => Db::all('SELECT net, first_seen, last_seen FROM pm_nets WHERE member_id = ? ORDER BY last_seen DESC LIMIT 20', [$id])];
    }

    /** A manual credit or debit (USD), on hold or available, with a reason the member sees in their history. */
    private static function adjust(array $in, string $actor): array
    {
        $id = (int) ($in['member_id'] ?? 0);
        if (!Members::byId($id)) throw ApiError::notFound('That member');
        $usd = round((float) ($in['amount_usd'] ?? 0), 4);
        $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 200);
        if ($usd == 0.0 || abs($usd) > 10000) throw ApiError::validation(['amount_usd' => 'Enter an amount between -10,000 and 10,000 (not 0).']);
        if ($note === '') throw ApiError::validation(['note' => 'Say why — the member sees this in their history.']);
        $micro = Cash::micro($usd);
        $hold = max(0, min(60, (int) ($in['hold_days'] ?? 0)));
        $ref = 'adjust:' . bin2hex(random_bytes(8));
        if ($micro > 0) Ledger::credit($id, 'adjust', $ref, $micro, $hold, $note);
        else Ledger::add($id, 'adjust', $ref, $micro, 'available', null, $note);
        Log::event($actor, 'member.adjust', 'member:' . $id, ['usd' => $usd, 'note' => $note, 'hold_days' => $hold]);
        return ['ok' => true, 'balances' => Ledger::balances($id)];
    }

    /** CSV of payouts (open by default) for paying in bulk. Account numbers are included: the manager pays from this. */
    public static function csv(string $status): string
    {
        $rows = Payouts::adminList($status, 500);
        $out = fopen('php://temp', 'w+');
        fputcsv($out, ['id', 'cycle', 'status', 'method', 'account', 'account_name', 'usd', 'php', 'member', 'telegram_id', 'due_by', 'flags']);
        foreach ($rows as $r) fputcsv($out, [$r['id'], $r['cycle'], $r['status'], $r['method'], $r['account'], $r['account_name'], number_format(Cash::usd($r['amount_micro']), 2, '.', ''),
            number_format($r['php'], 2, '.', ''), $r['name'], $r['telegram_id'], $r['due_by'], implode(' ', $r['flags'])]);
        rewind($out);
        return (string) stream_get_contents($out);
    }
}

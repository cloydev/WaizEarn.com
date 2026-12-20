<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Throwable;
use Waiz\Promoters\Lib\Config;
use Waiz\Promoters\Lib\Db;
use Waiz\Promoters\Providers\Telegram\TelegramClient;

/**
 * @waizearnpromoters_bot. Announcements (Dashboard › Bots) owns the start card, commands, broadcasts, auto-updates,
 * subscribers and groups for every Waiz bot — Promoters keeps using that shared engine (waizBotHandleUpdate). This class
 * owns the webhook's dedupe, the member's bot status and the programme's private notifications (an outbox the worker
 * sends, so a member request never waits on Telegram).
 */
final class Bot
{
    private const TEXT = [
        'en' => [
            'tiktok_approved' => "✅ <b>TikTok @{handle} is verified.</b>\nYou can change your bio now — keep <b>Apps.WaizEarn.com</b> in it to submit clips.",
            'tiktok_declined' => "TikTok check not approved: {reason}\nOpen Promoters to try again.",
            'clip_approved' => "🎬 <b>Clip approved</b> — {views} views → <b>\${amount}</b>.\nIt is on hold for {hold} days, then it moves to your available balance.",
            'clip_declined' => "Your clip was not approved: {reason}",
            'agent_approved' => "🎉 <b>You are a Waiz agent!</b>\nShare your link — every 1,000 ads your friends watch adds to your balance.",
            'agent_declined' => "Your agent application was not approved this time. {note}",
            'manager_on' => "⭐ <b>You are a Waiz Earn manager!</b>\nYour invite card is unlocked: send /editinvite to make it, then /myinvite to share it. Every 1,000 ads your invited friends watch adds <b>{rate}</b> to your balance.",
            'desk_on' => "🗂 <b>Your manager desk is unlocked!</b>\nOpen it in Promoters and create your 4-digit PIN. Pay Learnify, Hearnify and Pald Earn withdrawals there — every \$1 you pay adds <b>{rate}</b> to your available balance.",
            'payout_scheduled' => "💸 <b>\${amount}</b> is on its way via {method}. It arrives by {arrive}.",
            'payout_paid' => "✅ <b>Paid: \${amount}</b> via {method}.\nReference: {reference}",
            'payout_returned' => "Your payout of \${amount} came back to your available balance. {note}",
            'need_wallet' => "💰 You have <b>\${amount}</b> ready to withdraw. Add a payout method in Promoters so we can send it.",
            'support_reply' => "💬 <b>Promoters support</b>\n{text}",
            'build_approved' => "🚀 <b>Your app/game request is approved!</b>\nContact {contact} on Telegram to start building your idea. {note}",
            'build_declined' => "Your app/game request was not approved this time. {note}",
            'promo_approved' => "📣 <b>Your promotion request is approved!</b>\nMessage {contact} on Telegram to pay and schedule the posts for <b>{name}</b>. {note}",
            'promo_declined' => "Your promotion request for <b>{name}</b> was not approved. {note}",
            'open' => 'Open Promoters',
        ],
        'fil' => [
            'tiktok_approved' => "✅ <b>Verified na ang TikTok @{handle}.</b>\nPuwede mo nang palitan ang bio mo — panatilihin ang <b>Apps.WaizEarn.com</b> para makapag-submit ng clip.",
            'tiktok_declined' => "Hindi naaprubahan ang TikTok check: {reason}\nBuksan ang Promoters para subukan ulit.",
            'clip_approved' => "🎬 <b>Aprubado ang clip</b> — {views} views → <b>\${amount}</b>.\nNaka-hold ito nang {hold} araw, saka lilipat sa available balance mo.",
            'clip_declined' => "Hindi naaprubahan ang clip mo: {reason}",
            'agent_approved' => "🎉 <b>Isa ka nang Waiz agent!</b>\nI-share ang link mo — bawat 1,000 ads na pinapanood ng mga kaibigan mo ay dagdag sa balance mo.",
            'agent_declined' => "Hindi naaprubahan ang agent application mo ngayon. {note}",
            'manager_on' => "⭐ <b>Isa ka nang Waiz Earn manager!</b>\nBukas na ang invite card mo: i-send ang /editinvite para gawin ito, saka /myinvite para i-share. Bawat 1,000 ads na pinapanood ng mga inimbita mong kaibigan ay dagdag na <b>{rate}</b> sa balance mo.",
            'desk_on' => "🗂 <b>Bukas na ang manager desk mo!</b>\nBuksan ito sa Promoters at gumawa ng 4-digit PIN. Doon mo babayaran ang mga withdrawal sa Learnify, Hearnify at Pald Earn — bawat \$1 na ibabayad mo ay dagdag na <b>{rate}</b> sa available balance mo.",
            'payout_scheduled' => "💸 Papunta na ang <b>\${amount}</b> sa {method}. Darating bago mag-{arrive}.",
            'payout_paid' => "✅ <b>Bayad na: \${amount}</b> sa {method}.\nReference: {reference}",
            'payout_returned' => "Bumalik sa available balance mo ang payout na \${amount}. {note}",
            'need_wallet' => "💰 May <b>\${amount}</b> ka nang puwedeng i-withdraw. Magdagdag ng payout method sa Promoters para maipadala namin.",
            'support_reply' => "💬 <b>Promoters support</b>\n{text}",
            'build_approved' => "🚀 <b>Aprubado ang request mo para sa app/game!</b>\nI-message si {contact} sa Telegram para simulan ang idea mo. {note}",
            'build_declined' => "Hindi naaprubahan ngayon ang request mo para sa app/game. {note}",
            'promo_approved' => "📣 <b>Aprubado ang promotion request mo!</b>\nI-message si {contact} sa Telegram para magbayad at i-schedule ang mga post ng <b>{name}</b>. {note}",
            'promo_declined' => "Hindi naaprubahan ang promotion request mo para sa <b>{name}</b>. {note}",
            'open' => 'Buksan ang Promoters',
        ],
    ];
    private const SCREEN = ['tiktok_approved' => 'clips', 'tiktok_declined' => 'tiktok', 'clip_approved' => 'clips', 'clip_declined' => 'clips',
        'agent_approved' => 'invite', 'agent_declined' => 'invite', 'manager_on' => 'invite', 'desk_on' => 'desk','payout_scheduled' => 'wallet', 'payout_paid' => 'wallet', 'payout_returned' => 'wallet', 'need_wallet' => 'wallet', 'support_reply' => 'support', 'build_approved' => 'home', 'build_declined' => 'home', 'promo_approved' => 'promote', 'promo_declined' => 'promote'];

    /** Queue a private message for this member (skipped when they turned notifications off or blocked the bot). */
    public static function notify(?array $m, string $kind, array $vars = [], ?string $dedupe = null): void
    {
        if (!$m || !(int) $m['notify'] || $m['bot_status'] === 'blocked') return;
        $lang = $m['locale'] === 'fil' ? 'fil' : 'en';
        $tpl = self::TEXT[$lang][$kind] ?? self::TEXT['en'][$kind] ?? null;
        if ($tpl === null) return;
        $rep = [];
        foreach ($vars as $k => $v) {
            if (is_float($v)) $v = number_format($v, $v < 1 ? 4 : 2);
            elseif (is_int($v) && $k === 'views') $v = number_format($v);
            $rep['{' . $k . '}'] = htmlspecialchars((string) $v, ENT_QUOTES);
        }
        $text = trim(strtr($tpl, $rep));
        $button = json_encode([[['text' => self::TEXT[$lang]['open'], 'url' => Config::miniAppLink(self::SCREEN[$kind] ?? 'home')]]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        try {
            Db::run('INSERT IGNORE INTO pm_outbox (member_id, chat_id, kind, text, buttons, status, created_at, dedupe) VALUES (?, ?, ?, ?, ?, \'queued\', UTC_TIMESTAMP(), ?)',
                [$m['id'], $m['telegram_id'], $kind, $text, $button, $dedupe !== null ? mb_substr($kind . ':' . $m['id'] . ':' . $dedupe, 0, 96) : null]);
        } catch (Throwable $e) { error_log('Promoters notify: ' . $e->getMessage()); }
    }

    /** Send queued messages (worker). On the local machine nothing is sent unless a fake Telegram API is wired in. */
    public static function flush(int $limit = 20, float $deadline = 0): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'held' => 0];
        if (!self::maySend()) { $out['held'] = (int) Db::value("SELECT COUNT(*) FROM pm_outbox WHERE status = 'queued'"); return $out; }
        foreach (Db::all("SELECT * FROM pm_outbox WHERE status = 'queued' ORDER BY id LIMIT " . max(1, $limit)) as $o) {
            if ($deadline > 0 && microtime(true) > $deadline) break;
            if (Db::run("UPDATE pm_outbox SET status = 'sending', attempts = attempts + 1 WHERE id = ? AND status = 'queued'", [$o['id']])->rowCount() !== 1) continue;
            $payload = ['chat_id' => (string) $o['chat_id'], 'text' => mb_substr((string) $o['text'], 0, 4000), 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]];
            $buttons = json_decode((string) $o['buttons'], true);
            if (is_array($buttons) && $buttons) $payload['reply_markup'] = ['inline_keyboard' => $buttons];
            $r = TelegramClient::call('sendMessage', $payload, 8);
            if ($r['ok']) { Db::run("UPDATE pm_outbox SET status = 'sent', sent_at = UTC_TIMESTAMP(), error = '' WHERE id = ?", [$o['id']]); $out['sent']++; continue; }
            if ((int) $r['error_code'] === 403) Db::run("UPDATE pm_members SET bot_status = 'blocked' WHERE telegram_id = ?", [$o['chat_id']]);
            $retry = (int) $r['error_code'] === 429 || (int) $r['error_code'] >= 500 || $r['error'];
            $final = !$retry || (int) $o['attempts'] + 1 >= 4;
            Db::run('UPDATE pm_outbox SET status = ?, error = ? WHERE id = ?', [$final ? 'failed' : 'queued', mb_substr($r['description'] ?: (string) $r['error'], 0, 160), $o['id']]);
            if ($final) $out['failed']++;
        }
        return $out;
    }

    public static function maySend(): bool
    {
        if (defined('WPR_TELEGRAM_API_BASE')) return true;
        try {
            require_once WAIZ_ROOT . '/shared/local-demo.php';
            return !waizLocalDemoDatabase(Db::pdo());
        } catch (Throwable $e) { return false; }
    }

    /** One verified webhook update (bot/webhook.php checked the secret header). */
    public static function handle(array $update): string
    {
        $id = (string) ($update['update_id'] ?? '');
        if ($id === '' || !ctype_digit($id)) return 'invalid';
        if (Db::run('INSERT IGNORE INTO pm_webhook_events (update_id, received_at) VALUES (?, UTC_TIMESTAMP())', [$id])->rowCount() === 0) return 'duplicate';
        if (isset($update['my_chat_member']) && (($update['my_chat_member']['chat']['type'] ?? '') === 'private')) {
            $status = (string) ($update['my_chat_member']['new_chat_member']['status'] ?? '');
            Db::run('UPDATE pm_members SET bot_status = ? WHERE telegram_id = ?', [$status === 'kicked' ? 'blocked' : 'started', (string) ($update['my_chat_member']['chat']['id'] ?? '')]);
        } elseif (isset($update['message']) && (($update['message']['chat']['type'] ?? '') === 'private')) {
            Db::run("UPDATE pm_members SET bot_status = 'started' WHERE telegram_id = ?", [(string) ($update['message']['from']['id'] ?? '')]);
        }
        self::shared($update);
        return 'ok';
    }

    /** The shared bot engine (start card, commands, replies, groups, subscribers) — with this programme's cards. */
    private static function shared(array $update): void
    {
        try {
            if (!self::loadShared()) return;
            self::cards();
            if (function_exists('waizBotHandleUpdate')) \waizBotHandleUpdate($update, 'promoters');
        } catch (Throwable $e) { error_log('Promoters shared bot: ' . $e->getMessage()); }
    }

    /** The main site's bot engine (getDB, waizBot*, StartCardService) for the webhook and the worker. */
    public static function loadShared(): bool
    {
        try {
            if (!function_exists('getDB')) {
                if (!defined('WAIZ_BOT_NO_SESSION')) define('WAIZ_BOT_NO_SESSION', true);
                require_once WAIZ_ROOT . '/learnify/functions.php';
            }
            require_once WAIZ_ROOT . '/learnify/bot_functions.php';
            require_once WAIZ_ROOT . '/dashboard/services/StartCardService.php';
            return true;
        } catch (Throwable $e) { error_log('Promoters shared bot: ' . $e->getMessage()); return false; }
    }

    /** Once (2026-11-19): the start card and commands describe the rebuilt programme. Later edits in Bots stay. */
    public static function cards(): void
    {
        $main = \getDB();
        \StartCardService::ensureSchema();
        $key = 'promoters_v2_cards';
        $q = $main->prepare('SELECT 1 FROM waiz_code_migrations WHERE migration_key = ?');
        $open = static fn(string $text, string $screen): string => json_encode([['type' => 'link', 'text' => $text, 'url' => Config::miniAppLink($screen)]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        // Once (2026-11-19, v3): /support opens the in-app support chat.
        $q->execute(['promoters_v3_support']);
        if (!$q->fetchColumn()) {
            $main->prepare("UPDATE waiz_bot_command_cards SET command_description = ?, title = ?, body = ?, buttons_json = ? WHERE bot = 'promoters' AND command_name = 'support'")
                 ->execute(['Help from the team', 'Support', 'Write to the team inside Promoters — questions, payouts, or becoming an agent. The reply comes here and in the app.', $open('Open Support', 'support')]);
            $main->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)')->execute(['promoters_v3_support']);
        }
        // Once (2026-11-25): /editinvite and /myinvite are agents-only — they are not in the everyone-menu, approved agents
        // get them in their own chat's menu (InviteCard::syncMenus). Republish the normal menu so an earlier copy that
        // listed them for everyone is replaced. A refused publish is retried at most hourly.
        $q->execute(['promoters_v5_agent_menu']);
        if (!$q->fetchColumn() && (int) Cfg::state('agent_menu_try', 0) < time() - 3600) {
            Cfg::setState('agent_menu_try', time());
            if (!empty(\StartCardService::publish('promoters')['published'])) {
                $main->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)')->execute(['promoters_v5_agent_menu']);
            }
        }
        $q->execute([$key]);
        if ($q->fetchColumn()) return;
        $body = "Earn two ways:\n🎬 Post TikTok clips about Waiz Earn — 5,000 views = \$1.\n👥 Invite friends as a Waiz agent — earn from the ads they watch, even while you sleep.";
        $main->prepare("UPDATE waiz_bot_start_cards SET title = ?, body = ?, buttons_json = ? WHERE bot = 'promoters'")
             ->execute(['Waiz Promoters', $body, json_encode([['type' => 'open_app', 'text' => 'Open Promoters', 'target_app' => 'promoters'], ['type' => 'link', 'text' => 'Waiz Earn apps', 'url' => 'https://t.me/waizearn_bot?startapp']], JSON_UNESCAPED_SLASHES)]);
        $main->prepare("INSERT IGNORE INTO waiz_bot_start_cards (bot, title, body, image_path, media_type, buttons_json, button_columns, is_enabled) VALUES ('promoters', ?, ?, '/promoters/promoters_logo.png', 'image', ?, 1, 1)")
             ->execute(['Waiz Promoters', $body, json_encode([['type' => 'open_app', 'text' => 'Open Promoters', 'target_app' => 'promoters']], JSON_UNESCAPED_SLASHES)]);
        $main->exec("DELETE FROM waiz_bot_command_cards WHERE bot = 'promoters' AND command_name IN ('campaigns','showcase','guide')");
        $cmds = [
            'clips' => ['Submit a TikTok clip', 'TikTok clips', 'Verify your TikTok, post a clip about Waiz Earn and submit the link. 5,000 views = $1 after review.', 'clips'],
            'invite' => ['Your invite link', 'Invite & agent', 'Share your link. Friends who open a Waiz app count once; as an agent you earn from every 1,000 ads they watch.', 'invite'],
            'wallet' => ['Balance and payouts', 'Wallet', 'Available, on hold and withdrawn — paid automatically on the 1st and 16th via PayPal, GCash, Maya or TON.', 'wallet'],
            'help' => ['How Promoters works', 'How it works', 'Clips + invites = income. Open the app for the visual guide.', 'home'],
            'support' => ['Help from the team', 'Support', 'Write to the team inside Promoters — questions, payouts, or becoming an agent. The reply comes here and in the app.', 'support'],
        ];
        $up = $main->prepare("INSERT INTO waiz_bot_command_cards (bot, command_name, command_description, title, body, buttons_json, button_columns, sort_order, is_enabled) VALUES ('promoters', ?, ?, ?, ?, ?, 1, ?, 1)
                              ON DUPLICATE KEY UPDATE command_description = VALUES(command_description), title = VALUES(title), body = VALUES(body), buttons_json = VALUES(buttons_json)");
        $i = 0;
        foreach ($cmds as $cmd => [$desc, $title, $text, $screen]) $up->execute([$cmd, $desc, $title, $text, $open('Open ' . $title, $screen), ++$i]);
        $main->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)')->execute([$key]);
    }

    /** Keep the webhook registered for the current token and address (worker; re-runs only when either changes). */
    public static function ensureWebhook(bool $force = false): array
    {
        $token = (string) Config::get('bot_token', '');
        $secret = (string) Config::get('webhook_secret', '');
        if ($token === '' || strlen($secret) < 24 || !self::maySend()) return ['skipped' => true];
        $url = Config::promotersUrl('bot/webhook.php');
        $fp = hash('sha256', $token . '|' . $url . '|' . $secret . '|v2');
        if (!$force && Cfg::state('webhook_fp') === $fp) return ['ok' => true, 'cached' => true];
        $r = TelegramClient::call('setWebhook', ['url' => $url, 'secret_token' => $secret, 'drop_pending_updates' => false,
            'allowed_updates' => ['message', 'edited_message', 'channel_post', 'edited_channel_post', 'my_chat_member', 'chat_member', 'inline_query', 'chat_join_request', 'poll']]);
        if ($r['ok']) Cfg::setState('webhook_fp', $fp);
        return ['ok' => $r['ok'], 'description' => $r['description']];
    }
}

/** The background worker: one bounded, locked pass (cron each minute, or after a response when no cron is installed). */
final class Worker
{
    private const TASKS = ['purge_old' => 600, 'tiktok' => 15, 'outbox' => 20, 'invites' => 600, 'clip_reads' => 900, 'release' => 600, 'settle' => 1800,
        'cycle' => 1800, 'webhook' => 3600, 'agent_menus' => 300, 'cleanup' => 21600];

    public static function tick(float $seconds = 50.0, bool $all = false): array
    {
        Schema::ensure();
        $lock = (int) Db::value("SELECT GET_LOCK('pm_worker', 0)");
        if ($lock !== 1) return ['skipped' => 'another pass is running'];
        $deadline = microtime(true) + $seconds;
        $report = [];
        try {
            Cfg::setState('worker_at', Day::utcNow());
            $last = (array) Cfg::state('task_runs', []);
            foreach (self::TASKS as $task => $every) {
                if (microtime(true) > $deadline) break;
                if (!$all && isset($last[$task]) && $last[$task] > time() - $every) continue;
                $last[$task] = time();
                Cfg::setState('task_runs', $last);
                try { $report[$task] = self::run($task, $deadline); }
                catch (Throwable $e) { $report[$task] = 'error: ' . $e->getMessage(); error_log('Promoters worker ' . $task . ': ' . $e->getMessage()); }
            }
        } finally {
            Db::value("SELECT RELEASE_LOCK('pm_worker')");
        }
        return $report;
    }

    private static function run(string $task, float $deadline): mixed
    {
        return match ($task) {
            'tiktok' => Tiktok::processDue(4, $deadline),
            'outbox' => Bot::flush(25, $deadline),
            'invites' => Invites::sync($deadline),
            'clip_reads' => Clips::autoRead(3, $deadline),
            'release' => Ledger::releaseDue(),
            'settle' => Settle::run($deadline),
            'cycle' => Payouts::runCycle(),
            'purge_old' => Purge::oldProgramme(),
            'webhook' => Bot::ensureWebhook(),
            'agent_menus' => InviteCard::syncMenus($deadline),
            'cleanup' => ['sessions' => Auth::purge(), 'webhooks' => Db::run('DELETE FROM pm_webhook_events WHERE received_at < UTC_TIMESTAMP() - INTERVAL 7 DAY LIMIT 20000')->rowCount(),
                'outbox' => Db::run("DELETE FROM pm_outbox WHERE status IN ('sent','failed') AND created_at < UTC_TIMESTAMP() - INTERVAL 60 DAY LIMIT 20000")->rowCount()],
        };
    }

    /**
     * Hosting without a cron entry: after a response has been SENT (LiteSpeed / FastCGI finish-request), run one short
     * pass when the worker has not run for 90 seconds. The member never waits for it.
     */
    public static function kickAfterResponse(): void
    {
        if (PHP_SAPI === 'cli' || (!function_exists('litespeed_finish_request') && !function_exists('fastcgi_finish_request'))) return;
        register_shutdown_function(static function (): void {
            try {
                $at = (string) Cfg::state('worker_at', '');
                if ($at !== '' && strtotime($at . ' UTC') > time() - 90) return;
                if (function_exists('litespeed_finish_request')) litespeed_finish_request(); else fastcgi_finish_request();
                @set_time_limit(40);
                self::tick(20.0);
            } catch (Throwable $e) { error_log('Promoters lazy worker: ' . $e->getMessage()); }
        });
    }
}

/** Numbers for the member's chart and the manager's overview. */
final class Stats
{
    public static function member(array $m, int $days = 14): array
    {
        $days = max(7, min(60, $days));
        $from = Day::parse(Day::today())->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $rows = [];
        foreach (Db::all('SELECT * FROM pm_daily WHERE member_id = ? AND day >= ?', [$m['id'], $from]) as $r) $rows[$r['day']] = $r;
        $series = [];
        for ($d = $from; $d <= Day::today(); $d = Day::parse($d)->modify('+1 day')->format('Y-m-d')) {
            $r = $rows[$d] ?? [];
            $series[] = ['day' => $d, 'ads' => (int) ($r['ads_micro'] ?? 0), 'clips' => (int) ($r['clip_micro'] ?? 0), 'missions' => (int) ($r['mission_micro'] ?? 0), 'invite_ads' => (int) ($r['invite_ads'] ?? 0)];
        }
        $today = Settle::today($m);
        $last = count($series) - 1;
        if ($series[$last]['ads'] === 0 && $today['micro'] > 0) { $series[$last]['ads'] = $today['micro']; $series[$last]['estimate'] = true; }
        if ($series[$last]['invite_ads'] === 0) $series[$last]['invite_ads'] = $today['ads'];
        $sum = static fn(string $k): int => array_sum(array_column($series, $k));
        return ['series' => $series, 'totals' => ['ads' => $sum('ads'), 'clips' => $sum('clips'), 'missions' => $sum('missions'), 'invite_ads' => $sum('invite_ads')], 'today' => $today];
    }

    public static function overview(): array
    {
        [$from, $to] = Day::utcRange(Day::today());
        $v = static fn(string $sql, array $a = []): int => (int) (Db::value($sql, $a) ?? 0);
        $hold = $v("SELECT COALESCE(SUM(amount_micro), 0) FROM pm_ledger WHERE state = 'hold'");
        $avail = $v("SELECT COALESCE(SUM(amount_micro), 0) FROM pm_ledger WHERE state = 'available'");
        $ads = $v("SELECT COALESCE(SUM(a.ads), 0) FROM pm_invite_ads a JOIN pm_invites i ON i.telegram_id = a.telegram_id WHERE a.day = ? AND (i.verdict = '' OR i.override = 'allow')", [Day::today()]);
        $settled = array_map(static fn(array $s): array => ['day' => $s['day'], 'agents' => (int) $s['agents'], 'ads' => (int) $s['ads'], 'amount_micro' => (int) $s['amount_micro'], 'factor' => (float) $s['factor']],
            Db::all('SELECT * FROM pm_settlements ORDER BY day DESC LIMIT 14'));
        $c = Day::cycle();
        return [
            'members' => $v('SELECT COUNT(*) FROM pm_members'), 'members_today' => $v('SELECT COUNT(*) FROM pm_members WHERE created_at >= ? AND created_at < ?', [$from, $to]),
            'tiktok_verified' => $v("SELECT COUNT(*) FROM pm_members WHERE tiktok_status = 'approved'"), 'agents' => $v("SELECT COUNT(*) FROM pm_members WHERE agent_status = 'approved'"),
            'invites_today' => $v('SELECT COUNT(*) FROM pm_invites WHERE created_at >= ? AND created_at < ?', [$from, $to]),
            'counted_today' => $v("SELECT COUNT(*) FROM pm_invites WHERE qualified_at >= ? AND qualified_at < ? AND (verdict = '' OR override = 'allow')", [$from, $to]),
            'flagged_7d' => $v("SELECT COUNT(*) FROM pm_invites WHERE verdict IS NOT NULL AND verdict <> '' AND verdict_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY"),
            'invitee_ads_today' => $ads, 'hold_micro' => $hold, 'available_micro' => $avail,
            'paid_micro' => $v("SELECT COALESCE(SUM(amount_micro), 0) FROM pm_payouts WHERE status = 'paid'"),
            'open_payouts' => $v("SELECT COUNT(*) FROM pm_payouts WHERE status IN ('scheduled','review','processing')"),
            'open_payouts_micro' => $v("SELECT COALESCE(SUM(amount_micro), 0) FROM pm_payouts WHERE status IN ('scheduled','review','processing')"),
            'queues' => ['profiles' => $v("SELECT COUNT(*) FROM pm_tiktok_checks WHERE status = 'admin'"), 'checking' => $v("SELECT COUNT(*) FROM pm_tiktok_checks WHERE status = 'checking'"),
                'clips' => $v("SELECT COUNT(*) FROM pm_clips WHERE status IN ('review','recount')"), 'apps' => $v("SELECT COUNT(*) FROM pm_agent_apps WHERE status = 'pending'"),
                'payout_review' => $v("SELECT COUNT(*) FROM pm_payouts WHERE status = 'review'")],
            'cycle' => $c, 'settlements' => $settled, 'usd_per_php' => Cash::usdPerPhp(),
            'worker_at' => Cfg::state('worker_at'), 'tiktok_ok_at' => Cfg::state('tiktok_ok_at'), 'tiktok_fail_at' => Cfg::state('tiktok_fail_at'), 'purge' => Cfg::state('old_purged'),
            'purge_error' => Cfg::state('old_purge_error'),
        ];
    }
}

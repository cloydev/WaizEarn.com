<?php
declare(strict_types=1);
/**
 * Promoters agent links (2026-11-19; bot-first link 2026-11-27).
 *
 * An agent shares t.me/waizearn_bot?start=wpa_<invite code> (since 2026-11-27 — @waizearn_bot records the invite the
 * moment the friend taps START, see waizAgentBotStart) or Apps.WaizEarn.com/<link name>; the older
 * t.me/waizearn_bot?startapp=wpa_<code> keeps working. Once the hub moves to its own bot (2026-12-19, shared/hub-bot.php)
 * the same links name that bot, and the ones already shared keep counting. Every Waiz app and the hub call
 * waizAgentTouch() when a Telegram user opens them with such a start parameter. The open is recorded for the agent (the first link a person opened wins,
 * and a person counts once however many apps they open). Whether the invite counts is decided later by the Promoters
 * worker (new to Waiz, watched the minimum ads, not the agent's own device). This never touches an app's own referral
 * system, never throws, and costs nothing when the start parameter carries no agent code.
 */
if (!function_exists('waizAgentCode')) {
    /** The agent invite code inside a start parameter ("wpa_k3m9x2pq"), or ''. */
    function waizAgentCode(string $startParam): string
    {
        return preg_match('/(?:^|[^a-z0-9])wpa_([a-z0-9]{6,16})(?![a-z0-9])/', strtolower($startParam), $m) ? $m[1] : '';
    }

    /** Record an app open from an agent link. $source: paldearn | learnify | hearnify | hub | bot | web. */
    function waizAgentTouch(string $source, int $tg, string $startParam, string $firstName = ''): bool
    {
        $code = waizAgentCode($startParam);
        if ($code === '' || $tg <= 0) return false;
        try {
            require_once dirname(__DIR__) . '/promoters/bootstrap.php';
            require_once __DIR__ . '/invite-guard.php';
            \Waiz\Promoters\App\Schema::ensure();
            // The bot's request comes from Telegram's servers: no device of the friend and no network of theirs to keep.
            $bot = $source === 'bot';
            return \Waiz\Promoters\App\Invites::touch($source, $tg, $code, $bot ? null : waizInviteDevice(), $bot ? '' : waizInviteNet(), $firstName);
        } catch (Throwable $e) {
            error_log('Promoters agent link (' . $source . '): ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('waizAgentBotStart')) {
    /**
     * @waizearn_bot, private chat (owner, 2026-11-27): "user click that agent link then user start the waizearn_bot from
     * agent and the waizearn_bot replies … with the Choose App and community waizearn channel button".
     *
     * The invite link is t.me/waizearn_bot?start=wpa_<code>. When the friend taps START, Telegram sends "/start wpa_<code>"
     * to this bot, and the invite is recorded right here, on the server — no Mini App, browser or app has to carry the code
     * any further. The answer is the bot's own /start card (Announcements › Bots, when it is on) with two buttons:
     *   🚀 Choose App            the Waiz hub (t.me/waizearn_bot?startapp=wpa_<code>) — the friend picks Learnify, Pald Earn
     *                           or Hearnify; whatever app they open, their ads count for the agent (one Telegram account)
     *   📢 Waiz Earn Community   the channel
     * The code also works typed on its own ("DCVWYNGC" or "wpa_dcvwyngc") — for a friend whose link lost it on the way
     * (TikTok's in-app browser cannot always hand a link to Telegram). An agent opening their own link is told so.
     *
     * Since 2026-12-19 the hub may live on its own bot (@ChooseWaizEarn_Bot, shared/hub-bot.php): then agents share
     * t.me/<hub bot>?start=wpa_<code>, and links already shared with @waizearn_bot keep counting. Either way the answer
     * comes from the bot that received /start, and Choose App opens the hub where it is now.
     *
     * @param string $cardName the name the /start card greets ({name}), as the normal /start reply uses it
     * @param string $botSlug  the bot that received /start: 'company' (@waizearn_bot) or 'hub'
     * @return bool true when the message was answered here
     */
    function waizAgentBotStart(array $message, string $cardName = '', string $botSlug = 'company'): bool
    {
        if ($botSlug !== 'hub') $botSlug = 'company';
        $text = trim((string) ($message['text'] ?? ''));
        $from = is_array($message['from'] ?? null) ? $message['from'] : [];
        $tg = (int) ($from['id'] ?? 0);
        // A private chat only (its id is the person's own); never another bot.
        if ($tg <= 0 || (int) ($message['chat']['id'] ?? 0) !== $tg || $text === '' || !empty($from['is_bot'])) return false;
        if (preg_match('/^\/start(?:@\w+)?\s+(\S{1,64})$/i', $text, $m)) $code = waizAgentCode($m[1]);
        elseif (preg_match('/^(?:wpa_)?([a-z0-9]{6,16})$/i', $text, $m)) $code = strtolower($m[1]);   // the code, typed
        else return false;
        if ($code === '') return false;
        try {
            require_once dirname(__DIR__) . '/promoters/bootstrap.php';
            \Waiz\Promoters\App\Schema::ensure();
            $agent = \Waiz\Promoters\App\Members::byCode($code);
        } catch (Throwable $e) {
            error_log('Promoters agent start: ' . $e->getMessage());
            return false;
        }
        // An unknown or paused code: /start gets the normal card; typed words go on to the automatic replies.
        if (!$agent || ($agent['status'] ?? '') !== 'active') return false;

        $own = (string) $agent['telegram_id'] === (string) $tg;
        if (!$own) waizAgentTouch('bot', $tg, 'wpa_' . $code, (string) ($from['first_name'] ?? ''));
        $mine = false;
        try { $mine = (int) \Waiz\Promoters\Lib\Db::value('SELECT agent_id FROM pm_invites WHERE telegram_id = ?', [$tg]) === (int) $agent['id']; }
        catch (Throwable $e) { error_log('Promoters agent start lookup: ' . $e->getMessage()); }

        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // The first link a person opened wins: someone already invited by another agent just gets the welcome.
        require_once __DIR__ . '/hub-bot.php';
        $intro = $own
            ? "🔗 <b>This is your own invite link.</b>\nShare it with friends — everyone who starts @" . waizBotUsername($botSlug) . " through it is counted as your invite in Promoters."
            : ($mine ? '🎉 <b>' . $esc(\Waiz\Promoters\App\Members::displayName($agent)) . '</b> invited you to Waiz Earn!' : '');
        $launch = waizHubLink('wpa_' . $code);
        $keyboard = [[['text' => '🚀 Choose App', 'url' => $launch]], [['text' => '📢 Waiz Earn Community', 'url' => waizAgentCommunityUrl()]]];
        $card = null;
        try {
            require_once dirname(__DIR__) . '/dashboard/services/StartCardService.php';
            $card = \StartCardService::payload($botSlug, $cardName, $launch, $tg);
            // The hub bot without a /start card of its own greets with @waizearn_bot's (as its plain /start does).
            if (!$card && $botSlug === 'hub') $card = \StartCardService::payload($botSlug, $cardName, $launch, $tg, 'company');
        } catch (Throwable $e) { error_log('Promoters agent start card: ' . $e->getMessage()); }
        $chatId = $tg;
        if ($card) {
            waizBotDeliverCard($botSlug, $chatId, ($intro !== '' ? $intro . "\n\n" : '') . (string) $card['text'], (string) $card['image'],
                (string) ($card['media_type'] ?? 'image'), $keyboard, (array) ($card['media_list'] ?? []), (string) ($card['forward_link'] ?? ''));
            return true;
        }
        $name = trim((string) ($from['first_name'] ?? '')) ?: 'there';
        waizBotApiFor($botSlug, 'sendMessage', ['chat_id' => $chatId, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true],
            'text' => ($intro !== '' ? $intro . "\n\n" : '') . '👋 <b>Welcome to Waiz Earn, ' . $esc($name) . "!</b>\n"
                . "Tap <b>Choose App</b> and pick Learnify, Pald Earn or Hearnify — play, learn or listen, and earn real cash. 💸\n\n"
                . 'Pumili ng app sa ibaba at magsimulang kumita.',
            'reply_markup' => ['inline_keyboard' => $keyboard]]);
        return true;
    }

    /** The Waiz Earn Community channel (the "community" card of Join to continue), or its usual address. */
    function waizAgentCommunityUrl(): string
    {
        try {
            require_once __DIR__ . '/social-membership.php';
            foreach (\WaizSocial::channels() as $c) {
                if (($c['key'] ?? '') === 'community' && preg_match('~^https://t\.me/[A-Za-z0-9_+/-]+$~', (string) ($c['url'] ?? ''))) return (string) $c['url'];
            }
        } catch (Throwable $e) { error_log('Community link: ' . $e->getMessage()); }
        return 'https://t.me/waizearn';
    }
}

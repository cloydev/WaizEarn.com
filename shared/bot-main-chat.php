<?php
/**
 * The topic rules of the groups @waizearn_bot runs, with WAIZEARN CHAT (@waizearnchat) as the main one (owner, 2026-11-26:
 * "i created the @waizearnchat to topic so that i will not create a new telegram group").
 *
 *  - General is for announcements. In every group with topics where @waizearn_bot is an admin, a member's post in General
 *    is removed and the member gets one short pointer (at most once per 10 minutes, cleared after 2 minutes); in WAIZEARN
 *    CHAT the pointer carries the language topics. Destinations › switches › "General: admins only" (default on) turns it
 *    off for one group. In WAIZEARN CHAT the bot also closes General once (members cannot type there). Comments under the
 *    linked channel's posts and everything admins, anonymous admins, the channel and bots post stay untouched.
 *  - Invite cards (owner, 2026-11-26: "only admin selected promoter user can forward his own /myinvite … in the waizearn_bot
 *    group/channel connected like @waizearnchat and his topics"): in every group @waizearn_bot is an admin of, a card stays
 *    only when a manager (Promoters › Members › Make manager, 2026-11-26 — agent or not) shares their OWN card — and, in
 *    a group with topics, inside a topic.
 *    A card is a post sent through the Share window (via @waizearnpromoters_bot), the /myinvite card forwarded from the
 *    bot chat, or any post whose buttons carry an agent link (t.me/waizearn_bot?start=wpa_<code> — the invite link since
 *    2026-11-27 — or the older ?startapp=wpa_<code>, apps.waizearn.com/<name>).
 *    A card of someone else, or from someone who is not a manager, is removed with a short pointer.
 *  - /groupchats answers with the language chats as flag buttons — in a private chat with @waizearn_bot, inside the
 *    topic it was sent in, or in any other group @waizearn_bot is in.
 *
 * The language links are the ones saved in Dashboard › Announcements › Destinations › "Join a Chat · language chats"
 * (WaizSocial::chatLanguages) — the same list the apps show in Join to continue.
 */
require_once __DIR__ . '/social-membership.php';
require_once __DIR__ . '/bot-moderation.php';

const WAIZ_MAIN_CHAT_ID = -1004416172735;

/** The language chats as Telegram buttons, one per row ("🇵🇭 TAGALOG CHAT"). */
function waizMainChatButtons(): array
{
    $rows = [];
    foreach (WaizSocial::chatLanguages() as $c) {
        $url = (string) $c['url'];
        if (preg_match('#^https://t\.me/#', $url)) $rows[] = [['text' => (string) $c['label'], 'url' => $url]];
    }
    return $rows;
}

function waizGroupChatsText(): string
{
    return "💬 <b>WaizEarn Chat · choose your language</b>\n"
        . "Tap your language to open its chat. Ask questions, share tips and talk with members in your own language.\n\n"
        . "📣 <i>General is for announcements from the team.</i>";
}

/** The "🌐 Choose your chat language" button: opens @waizearn_bot, which answers with the language chats. */
function waizChatLanguageButton(): array
{
    $bot = ltrim((string) (waizBotUsername('company') ?: 'waizearn_bot'), '@');
    return ['text' => '🌐 Choose your chat language', 'url' => 'https://t.me/' . $bot . '?start=groupchats'];
}

/** /groupchats — private chat with @waizearn_bot, or any group it is in (the answer stays in the same topic). The
 *  "Choose your chat language" button opens the private chat with /start groupchats, answered the same way. */
function waizGroupChatsCommand(array $message, bool $edited = false): bool
{
    $text = trim((string) ($message['text'] ?? ''));
    $deep = ($message['chat']['type'] ?? '') === 'private' && preg_match('/^\/start(?:@[A-Za-z0-9_]{5,32})?\s+groupchats$/i', $text);
    if (!$deep && !preg_match('/^\/groupchats(?:@([A-Za-z0-9_]{5,32}))?(?:\s|$)/i', $text, $m)) return false;
    if (!$deep && !empty($m[1]) && strcasecmp($m[1], waizBotUsername('company')) !== 0) return false;   // meant for another bot
    $chat = (int) ($message['chat']['id'] ?? 0);
    $user = (int) ($message['from']['id'] ?? 0);
    $mid = (int) ($message['message_id'] ?? 0);
    if ($chat === 0 || $user <= 0 || $mid <= 0 || !empty($message['from']['is_bot']) || !empty($message['sender_chat'])) return false;
    if ($edited) return true;
    $private = ($message['chat']['type'] ?? '') === 'private';
    require_once __DIR__ . '/ratelimit.php';
    // One answer per member per 30 seconds in a group (3 a minute in private): the command cannot flood a topic.
    if (!waizRateLimitHit('groupchats:' . $chat . ':' . $user, $private ? 3 : 1, $private ? 60 : 30)) {
        if (!$private) waizBotApiFor('company', 'deleteMessage', ['chat_id' => $chat, 'message_id' => $mid]);
        return true;
    }
    $buttons = waizMainChatButtons();
    $payload = ['chat_id' => $chat, 'parse_mode' => 'HTML', 'text' => waizGroupChatsText(), 'link_preview_options' => ['is_disabled' => true]];
    if ($buttons) $payload['reply_markup'] = ['inline_keyboard' => $buttons];
    if (!$private) {
        if (!empty($message['is_topic_message']) && !empty($message['message_thread_id'])) $payload['message_thread_id'] = (int) $message['message_thread_id'];
        $payload['reply_parameters'] = ['message_id' => $mid, 'allow_sending_without_reply' => true];
        $payload['disable_notification'] = true;
    }
    $sent = waizBotApiFor('company', 'sendMessage', $payload);
    // The topic stays tidy: the command and its answer are cleared after 5 minutes.
    if (!$private && is_array($sent) && (int) ($sent['message_id'] ?? 0) > 0 && function_exists('waizGroupSweepLater')) {
        waizGroupSweepLater('company', $chat, (int) $sent['message_id'], 5);
        waizGroupSweepLater('company', $chat, $mid, 5);
    }
    return true;
}

/** A message in the forum's General topic (no topic of its own). */
function waizMainChatIsGeneral(array $message): bool
{
    return !empty($message['chat']['is_forum']) && empty($message['is_topic_message']);
}

/** A comment under one of the linked channel's posts (kept: the channel's comments must keep working). */
function waizMainChatIsComment(array $message): bool
{
    $reply = (array) ($message['reply_to_message'] ?? []);
    return $reply !== [] && (!empty($reply['is_automatic_forward']) || ($reply['sender_chat']['type'] ?? '') === 'channel');
}

/** Is this Telegram user @waizearnpromoters_bot (by its id, or by its username)? */
function waizPromotersBotIs(array $user): bool
{
    $id = preg_match('/^([1-9][0-9]*):/', waizBotToken('promoters'), $m) ? $m[1] : '';
    $name = strtolower(ltrim(waizBotUsername('promoters') ?: 'waizearnpromoters_bot', '@'));
    return ($id !== '' && (string) (int) ($user['id'] ?? 0) === $id) || ($name !== '' && strtolower((string) ($user['username'] ?? '')) === $name);
}

/** @waizearn_bot itself (by its token's id, or its username). */
function waizCompanyBotIs(array $user): bool
{
    $id = preg_match('/^([1-9][0-9]*):/', waizBotToken('company'), $m) ? $m[1] : '';
    $name = strtolower(ltrim(waizBotUsername('company') ?: 'waizearn_bot', '@'));
    return ($id !== '' && (string) (int) ($user['id'] ?? 0) === $id) || ($name !== '' && strtolower((string) ($user['username'] ?? '')) === $name);
}

/** The hub's own bot, @ChooseWaizEarn_Bot (2026-12-19, shared/hub-bot.php): after the move, invite cards are shared "via" it. */
function waizHubBotIs(array $user): bool
{
    require_once __DIR__ . '/hub-bot.php';
    $id = preg_match('/^([1-9][0-9]*):/', waizHubBotConfig()['token'], $m) ? $m[1] : '';
    $name = strtolower((string) ($user['username'] ?? ''));
    return ($id !== '' && (string) (int) ($user['id'] ?? 0) === $id)
        || ($name !== '' && $name !== strtolower(WAIZ_HUB_OLD_BOT) && in_array($name, waizHubUsernames(), true));
}

/**
 * An agent's invite card, or null. Telegram keeps a forwarded message's buttons only when every button is a link, so a card
 * can arrive three ways: through the Share window (via_bot = @waizearn_bot since 2026-11-26 — before, the Promoters bot),
 * forwarded from the member's chat with the bot (forward origin = the Promoters bot), or as any post whose link buttons carry
 * an agent link. A post via @waizearn_bot is a card only when it carries an agent link (its other shares do not).
 *
 * @return array{via:bool,forward:bool,codes:list<string>,handles:list<string>}|null
 */
function waizInviteCardInfo(array $message): ?array
{
    $viaBot = is_array($message['via_bot'] ?? null) ? $message['via_bot'] : [];
    $via = $viaBot && waizPromotersBotIs($viaBot);
    $forward = false;
    if (waizModerationIsForward($message)) {
        $o = waizModerationForwardOrigin($message);
        $forward = $o['type'] === 'user' && $o['is_bot'] && waizPromotersBotIs(['id' => $o['id'], 'username' => $o['username']]);
    }
    $codes = $handles = [];
    // The agent link names the hub's bot: @waizearn_bot, or @ChooseWaizEarn_Bot after the move (2026-12-19) — both count.
    require_once __DIR__ . '/hub-bot.php';
    $hubBots = waizHubUsernamePattern();
    foreach ((array) ($message['reply_markup']['inline_keyboard'] ?? []) as $row) {
        foreach ((array) $row as $button) {
            $url = (string) (is_array($button) ? ($button['url'] ?? '') : '');
            // ?start=wpa_ (the bot-first invite link, 2026-11-27) and the older ?startapp=wpa_ both carry the agent's code.
            if (preg_match('~^https?://(?:www\.)?t(?:elegram)?\.me/(?:' . $hubBots . ')/?\?(?:[^#]*&)?start(?:app)?=wpa_([a-z0-9]{4,16})(?:[&#]|$)~i', $url, $x)) $codes[strtolower($x[1])] = true;
            elseif (preg_match('~^https?://apps\.waizearn\.com/([a-z0-9][a-z0-9_.]{2,23})/?(?:[?#].*)?$~i', $url, $x)) $handles[strtolower($x[1])] = true;
        }
    }
    // The Forward window shares through the hub's bot (owner, 2026-11-26: "it should be via @waizearn_bot"; since the move,
    // 2026-12-19, via @ChooseWaizEarn_Bot).
    if (!$via && $viaBot && ($codes || $handles) && (waizCompanyBotIs($viaBot) || waizHubBotIs($viaBot))) $via = true;
    if (!$via && !$forward && !$codes) return null;   // an apps page link alone is not a card
    return ['via' => $via, 'forward' => $forward, 'codes' => array_keys($codes), 'handles' => array_keys($handles)];
}

/** An agent's invite card (kept for older callers). */
function waizMainChatIsInviteCard(array $message): bool
{
    return waizInviteCardInfo($message) !== null;
}

/**
 * Whose card is it? 'own' (every agent link on it is this member's), 'other' (a link of someone else, or of nobody), or
 * 'unknown' (no link left on it — a card forwarded without its buttons — or Promoters could not be read: then it stays).
 */
function waizInviteCardOwner(array $card, int $telegramId): string
{
    if (!$card['codes'] && !$card['handles']) return 'unknown';
    if (isset($GLOBALS['waiz_invite_card_owner_check'])) return (string) ($GLOBALS['waiz_invite_card_owner_check'])($card, $telegramId);
    try {
        require_once dirname(__DIR__) . '/promoters/bootstrap.php';
        $owners = [];
        foreach ([['invite_code', $card['codes']], ['agent_handle', $card['handles']]] as [$column, $values]) {
            foreach ($values as $value) {
                $tg = \Waiz\Promoters\Lib\Db::value("SELECT telegram_id FROM pm_members WHERE {$column} = ? LIMIT 1", [(string) $value]);
                if (!$tg) return 'other';   // a link no member owns
                $owners[(string) $tg] = true;
            }
        }
        return count($owners) === 1 && isset($owners[(string) $telegramId]) ? 'own' : 'other';
    } catch (Throwable $e) {
        error_log('Invite card owner check: ' . $e->getMessage());
        return 'unknown';
    }
}

/** 'admin', 'member', or '' when Telegram cannot say (then nothing is removed). */
function waizMainChatRole(int $user, int $chat = WAIZ_MAIN_CHAT_ID): string
{
    $m = waizBotApiFor('company', 'getChatMember', ['chat_id' => $chat, 'user_id' => $user], 4);
    if (!is_array($m) || !isset($m['status'])) return '';
    return in_array((string) $m['status'], ['creator', 'administrator'], true) ? 'admin' : 'member';
}

/**
 * Tagalog (or Taglish) text? (owner, 2026-11-27: "in english chat in waizearnchat who ever chat in tagalog language will
 * automatically deleted … in tagalog chat its okay that members can chat in english or other words.")
 * Built to keep English: a message needs two clearly Tagalog words ("pano po", "ang ganda ng…"), or one with a Tagalog
 * particle ("salamat sa", "wala pa"), or mostly particles ("ok na po ba"). English with a Filipino "po" ("May I withdraw
 * po?") and single words ("salamat") stay.
 */
function waizLooksTagalog(string $text): bool
{
    static $strong = null, $weak = null;
    if ($strong === null) {
        $strong = array_flip(['ang', 'ng', 'mga', 'ako', 'ikaw', 'siya', 'sila', 'kami', 'tayo', 'kayo', 'natin', 'namin', 'nila', 'niya', 'nyo', 'niyo', 'ninyo',
            'akin', 'sakin', 'sayo', 'iyo', 'ito', 'iyan', 'iyon', 'yung', 'yun', 'dito', 'diyan', 'dyan', 'doon', 'naman', 'lang', 'nalang', 'kasi', 'pero',
            'paano', 'pano', 'bakit', "ba't", 'bat', 'saan', 'nasaan', 'nasan', 'kailan', 'kelan', 'sino', 'magkano', 'wala', 'walang', 'meron', 'mayroon',
            'talaga', 'sige', 'salamat', 'kumusta', 'kamusta', 'maganda', 'magandang', 'pwede', 'puwede', 'pede', 'gusto', 'ayaw', 'alam', 'muna', 'sana',
            'kapag', 'tapos', 'ganun', 'ganon', 'ganito', 'ganyan', 'lahat', 'huwag', 'nga', 'daw', 'ngayon', 'kanina', 'mamaya', 'kahapon', 'siguro', 'yata',
            'baka', 'pera', 'bayad', 'sahod', 'kuya', 'ate', 'nandito', 'andito', 'nandyan', 'andyan', 'diba', "di'ba", 'opo', 'hindi', 'paki', 'pakisagot',
            'tulungan', 'tulong', 'sinabi', 'sabi', 'marami', 'maraming', 'konti', 'kaunti', 'totoo', 'nako', 'naku', 'sobrang', 'mag', 'nag', 'kayang',
            'lng', 'nmn', 'ksi', 'kc', 'pra', 'pde', 'pno', 'bkit', 'sna', 'tlga', 'tlaga', 'wla', 'nlng', 'mgkano', 'dto', 'aq', 'ung', 'cguro', 'pnu']);
        $weak = array_flip(['po', 'ba', 'na', 'pa', 'sa', 'si', 'ni', 'kay', 'mo', 'ko', 'ka', 'ano', 'din', 'rin', 'eh', 'oo', 'may', 'kung', 'kita', 'yan',
            'para', 'wag', 'raw', 'nung', 'noon', 'bukas', 'libre', 'ayos', 'lods', 'idol', 'pre', 'tol', 'beh', 'bes', 'teh']);
    }
    $t = mb_strtolower($text, 'UTF-8');
    $t = (string) preg_replace('#https?://\S+|t\.me/\S+|@\w+|(?<!\w)/\w+#u', ' ', $t);
    if (!preg_match_all("/[a-zñ]+(?:'[a-z]+)?/u", $t, $m)) return false;
    $words = $m[0];
    $n = count($words);
    if ($n < 2) return false;
    $s = 0; $w = 0;
    foreach ($words as $x) { if (isset($strong[$x])) $s++; elseif (isset($weak[$x])) $w++; }
    return $s >= 2 || ($s >= 1 && $w >= 1) || ($w >= 3 && $w * 2 >= $n);
}

/** The English topic of WAIZEARN CHAT and the Tagalog chat (Destinations › Join a Chat): [english thread|null, tagalog link,
 *  tagalog thread|null]. */
function waizMainChatLangTopics(): array
{
    static $memo = null;
    if ($memo !== null) return $memo;
    $en = null; $tlUrl = ''; $tl = null;
    try {
        if (!function_exists('waizGroupTopicFromLink')) require_once __DIR__ . '/bot-group-messages.php';
        foreach (WaizSocial::chatLanguages() as $c) {
            $url = (string) ($c['url'] ?? '');
            if (($c['key'] ?? '') === 'english') $en = waizGroupTopicFromLink($url, WAIZ_MAIN_CHAT_ID, 'waizearnchat');
            if (($c['key'] ?? '') === 'tagalog') { $tlUrl = $url; $tl = waizGroupTopicFromLink($url, WAIZ_MAIN_CHAT_ID, 'waizearnchat'); }
        }
    } catch (Throwable $e) { error_log('WAIZEARN CHAT language topics: ' . $e->getMessage()); }
    return $memo = [$en !== null && $en > 0 ? $en : null, $tlUrl, $tl !== null && $tl > 0 ? $tl : null];
}

/** A member's post in the English topic of WAIZEARN CHAT that is written in Tagalog. */
function waizMainChatTagalogInEnglish(array $message): bool
{
    if ((int) ($message['chat']['id'] ?? 0) !== WAIZ_MAIN_CHAT_ID || empty($message['is_topic_message'])) return false;
    [$en, $tlUrl] = waizMainChatLangTopics();
    if ($en === null || $tlUrl === '' || (int) ($message['message_thread_id'] ?? 0) !== $en) return false;
    $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));
    return $text !== '' && $text[0] !== '/' && waizLooksTagalog($text);
}

/** May share an invite card: a manager in Promoters (InviteCard::allowed — since 2026-11-26 managers only, agent or not).
    A check that fails keeps the card: it is our own bot's post. */
function waizMainChatIsAgent(int $telegramId): bool
{
    if (isset($GLOBALS['waiz_main_chat_agent_check'])) return (bool) ($GLOBALS['waiz_main_chat_agent_check'])($telegramId);
    try {
        require_once dirname(__DIR__) . '/promoters/bootstrap.php';
        return \Waiz\Promoters\App\InviteCard::allowed(\Waiz\Promoters\App\Members::byTelegram((string) $telegramId));
    } catch (Throwable $e) {
        error_log('WAIZEARN CHAT agent check: ' . $e->getMessage());
        return true;
    }
}

/**
 * The General and invite-card rules in any group of @waizearn_bot, then /groupchats.
 * Returns true when the message was handled here (removed or answered), so nothing else runs for it.
 */
function waizMainChatHandle(array $message, array $settings, bool $edited = false): bool
{
    $chat = (int) ($message['chat']['id'] ?? 0);
    $from = (array) ($message['from'] ?? []);
    $user = (int) ($from['id'] ?? 0);
    // Joins and leaves, the linked channel's posts, anonymous admins, the chat's own posts and every bot keep their usual handling.
    if ((int) ($message['message_id'] ?? 0) <= 0 || $user <= 0 || !empty($from['is_bot']) || !empty($message['sender_chat'])
        || !empty($message['is_automatic_forward']) || !empty($message['new_chat_members']) || !empty($message['left_chat_member'])) return false;
    // A group whose admin switched commands off gets no /groupchats answer either.
    $command = static fn(): bool => !empty($settings['commands_enabled']) && waizGroupChatsCommand($message, $edited);
    if ($chat >= 0 || ($message['chat']['type'] ?? '') === 'channel') return $command();
    // "General: admins only" is on unless this group's switch was turned off.
    $generalRule = !array_key_exists('general_admin_only', $settings) || !empty($settings['general_admin_only']);
    $general = $generalRule && waizMainChatIsGeneral($message) && !waizMainChatIsComment($message);
    $card = waizInviteCardInfo($message);
    // The English topic (owner, 2026-11-27): Tagalog goes to the Tagalog chat — the post is removed and the member gets a
    // pointer with the Tagalog chat's button. Admins are never touched; the Tagalog chat takes every language.
    if (!$general && $card === null && waizMainChatTagalogInEnglish($message)) {
        if (waizMainChatRole($user, $chat) !== 'member' || empty($settings['can_delete_messages'])) return $command();
        waizBotApiFor('company', 'deleteMessage', ['chat_id' => $chat, 'message_id' => (int) $message['message_id']]);
        if (!$edited) waizMainChatPointer($message, 'lang_tl');
        return true;
    }
    if (!$general && $card === null) return $command();
    $role = waizMainChatRole($user, $chat);
    // Telegram could not say who this is: never remove an admin's post by mistake.
    if ($role === '') { error_log('Group topic rule skipped: role unknown for ' . $user . ' in ' . $chat); return false; }
    if ($role === 'admin') return $command();
    $why = 'general';
    if (!$general) {
        // A card in a topic, or in a group without topics: only a manager's own card stays.
        if (!waizMainChatIsAgent($user)) $why = 'card';
        elseif (waizInviteCardOwner($card, $user) === 'other') $why = 'card_other';
        else return false;
    }
    if (empty($settings['can_delete_messages'])) return false;
    waizBotApiFor('company', 'deleteMessage', ['chat_id' => $chat, 'message_id' => (int) $message['message_id']]);
    if (!$edited) waizMainChatPointer($message, $why);
    return true;
}

/** One short pointer per member per 10 minutes (the clock of the outside-forward notice), cleared after 2 minutes. */
function waizMainChatPointer(array $message, string $why): void
{
    $from = (array) $message['from'];
    $user = (int) ($from['id'] ?? 0);
    $chat = (int) ($message['chat']['id'] ?? 0);
    if ($user <= 0 || $chat === 0) return;
    try {
        waizModerationSchema();
        $db = getDB();
        $db->prepare("INSERT IGNORE INTO waiz_bot_moderation_members (bot,chat_id,user_id) VALUES ('company',?,?)")->execute([$chat, $user]);
        $q = $db->prepare("UPDATE waiz_bot_moderation_members SET last_warn_at=? WHERE bot='company' AND chat_id=? AND user_id=? AND last_warn_at < ?");
        $q->execute([time(), $chat, $user, time() - 600]);
        if ($q->rowCount() !== 1) return;
    } catch (Throwable $e) { error_log('Group topic pointer skipped: ' . $e->getMessage()); return; }
    $main = $chat === WAIZ_MAIN_CHAT_ID;
    // Owner, 2026-11-26: a member's post in General (text, photo, anything) gets "This is for announcements" and ONE
    // button, "Choose your chat language", which opens @waizearn_bot with the language chats (/start groupchats).
    $text = match ($why) {
        'general' => ', 📢 This is for announcements only. Chat with members in your language chat.',
        'card_other' => ', managers can share only their own invite card. Send /myinvite to @' . (waizBotUsername('promoters') ?: 'waizearnpromoters_bot') . ' to get yours.',
        'lang_tl' => ', this chat is English only. 🇵🇭 Sa Tagalog chat tayo mag-usap — i-tap ang button sa ibaba.',
        default => $main ? ', invite cards can be shared only by Waiz Earn managers, in the language chats.'
                         : ', invite cards can be shared here by Waiz Earn managers only.',
    };
    $payload = ['chat_id' => $chat, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true], 'disable_notification' => true,
        'text' => waizModerationMention($from) . $text];
    if ($why === 'general') $payload['reply_markup'] = ['inline_keyboard' => [[waizChatLanguageButton()]]];
    if ($why === 'lang_tl' && ($tlUrl = waizMainChatLangTopics()[1]) !== '') $payload['reply_markup'] = ['inline_keyboard' => [[['text' => '🇵🇭 Go to the Tagalog chat', 'url' => $tlUrl]]]];
    if (!empty($message['is_topic_message']) && !empty($message['message_thread_id'])) $payload['message_thread_id'] = (int) $message['message_thread_id'];
    $sent = waizBotApiFor('company', 'sendMessage', $payload);
    if (is_array($sent) && (int) ($sent['message_id'] ?? 0) > 0 && function_exists('waizGroupSweepLater')) {
        waizGroupSweepLater('company', $chat, (int) $sent['message_id'], 2);
    }
}

/**
 * Once, from the minute scheduler: close General of WAIZEARN CHAT (members cannot write there) and publish the menus with
 * /groupchats. Each step is retried at most once an hour until Telegram confirms it. Never runs on a development computer
 * unless the local Telegram test double is configured. Other groups with topics are kept tidy by removing member posts.
 */
function waizMainChatSetup(): array
{
    if (PHP_OS_FAMILY === 'Windows' && !defined('WAIZ_TELEGRAM_API_BASE')) return ['skipped' => 'local'];
    $db = getDB();
    $done = static function (string $key) use ($db): bool {
        $q = $db->prepare('SELECT 1 FROM waiz_code_migrations WHERE migration_key = ?');
        $q->execute([$key]);
        return (bool) $q->fetchColumn();
    };
    $steps = ['main_chat_general_closed_v1', 'main_chat_groupchats_menu_v1'];
    try { $todo = array_values(array_filter($steps, static fn($k) => !$done($k))); }
    catch (Throwable $e) { return ['skipped' => 'no markers']; }
    if (!$todo) return ['skipped' => 'done'];
    $clock = sys_get_temp_dir() . '/waiz-main-chat-setup-' . md5(__DIR__) . '.json';
    $last = json_decode((string) @file_get_contents($clock), true);
    if (is_array($last) && (int) ($last['at'] ?? 0) > time() - 3600) return ['skipped' => 'waiting'];
    if ((int) $db->query("SELECT GET_LOCK('waiz_main_chat_setup', 0)")->fetchColumn() !== 1) return ['skipped' => 'busy'];
    $out = [];
    try {
        $mark = $db->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)');
        foreach ($todo as $key) {
            if ($done($key)) continue;
            if ($key === 'main_chat_general_closed_v1') {
                $r = waizBotApiFor('company', 'closeGeneralForumTopic', ['chat_id' => WAIZ_MAIN_CHAT_ID], 6);
                $why = (string) ($GLOBALS['waizBotLastError'] ?? '');
                $ok = ($r !== null && $r !== false) || stripos($why, 'TOPIC_NOT_MODIFIED') !== false;
                if (!$ok) error_log('WAIZEARN CHAT: General could not be closed (' . ($why !== '' ? $why : 'no answer') . '). Give @waizearn_bot "Manage topics".');
            } else {
                require_once __DIR__ . '/bot-group-commands.php';
                require_once __DIR__ . '/bot-groups.php';
                ensureBotBroadcastChatsSchema();
                $q = $db->prepare("SELECT commands_enabled FROM waiz_bot_broadcast_chats WHERE chat_id = ? AND bot = 'company' AND active = 1 LIMIT 1");
                $q->execute([WAIZ_MAIN_CHAT_ID]);
                $on = $q->fetchColumn();
                $ok = $on !== false && !empty(waizGroupPublishCommands(WAIZ_MAIN_CHAT_ID, 'company', (int) $on === 1)['ok']);
                try {
                    require_once dirname(__DIR__) . '/dashboard/services/StartCardService.php';
                    StartCardService::publish('company');
                } catch (Throwable $e) { error_log('WAIZEARN CHAT menu: ' . $e->getMessage()); }
            }
            $out[$key] = $ok;
            if ($ok) $mark->execute([$key]);
        }
    } finally { $db->query("SELECT RELEASE_LOCK('waiz_main_chat_setup')"); }
    if (in_array(false, $out, true)) @file_put_contents($clock, json_encode(['at' => time(), 'out' => $out]));
    return $out;
}

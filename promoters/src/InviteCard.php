<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use CURLFile;
use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Config;
use Waiz\Promoters\Lib\Db;
use Waiz\Promoters\Providers\Telegram\TelegramClient;

/**
 * The member's own invite card (owner, 2026-11-25).
 *
 *   /editinvite  the bot answers with an "Edit Invite" button that opens Promoters on the card editor:
 *                title, description, one image and up to four buttons. Each button's link is picked from a dropdown of
 *                the member's OWN links — "My Invite Link" (t.me/waizearn_bot?start=wpa_<code> since 2026-11-27: @waizearn_bot
 *                records the friend at START and answers with Choose App + Community) or their apps page —
 *                never a typed address.
 *   /myinvite    the bot sends the saved card with only its invite buttons — so forwarding it keeps them — and, below
 *                it, a "📤 Forward" button. Forward opens @waizearn_bot's Mini App (t.me/waizearn_bot?startapp=pinv —
 *                owner 2026-11-26: the shared card must read "via @waizearn_bot", not via the Promoters bot), which
 *                prepares the card AS @waizearn_bot (share-launch.php, bot "company", kind "pinv") and opens Telegram's
 *                share window: the copy that lands in a group, channel or chat carries only the invite buttons.
 *                In the groups of @waizearn_bot a card stays only when a manager shares their own card
 *                (in a group with topics: inside a topic) — shared/bot-main-chat.php.
 *
 * Cards posted through our bot are treated as Waiz Earn's own posts by group moderation (shared/bot-moderation.php).
 * The DESCRIPTION may carry links and @usernames (owner, 2026-11-26: "user can put link and @ in description"); the
 * title and button labels may not — every button opens the member's own link. A card with links still stays in a
 * @waizearn_bot group only when a manager shares their own card (shared/bot-main-chat.php).
 *
 * Only managers can use it (owner, 2026-11-26, replacing "agents only" of 2026-11-25): members the team selects in
 * Dashboard › Promoters › Members › "Make manager" — agent or not. Being an agent alone no longer unlocks it. Everyone
 * else gets a short "for managers" answer, and only managers see the two commands in their chat's menu (syncMenus).
 */
final class InviteCard
{
    public const MAX_BUTTONS = 4;
    public const TITLE_MAX = 80;
    public const BODY_MAX = 800;
    public const BUTTON_MAX = 40;
    /** One request carries the card and at most one compressed image as a data URL. */
    public const MAX_REQUEST_BYTES = 3600000;
    public const KINDS = ['invite', 'page'];
    /** What a manager's private chat menu adds to the bot's normal menu. */
    public const MENU = [['command' => 'editinvite', 'description' => 'Edit your invite card'],
                         ['command' => 'myinvite', 'description' => 'Get your invite card to forward']];
    private const DIR = 'uploads/pm-invite';

    /** An active member the team selected as a manager (agent or not). */
    public static function allowed(?array $m): bool
    {
        return Members::isManager($m);
    }

    private static function requireManager(array $m): void
    {
        if (self::allowed($m)) return;
        throw new ApiError('MANAGER_ONLY', ($m['locale'] ?? '') === 'fil'
            ? 'Para lang sa mga manager na pinili ng Waiz Earn team ang invite card.'
            : 'The invite card is only for managers the Waiz Earn team selects.', 403);
    }

    /** The editor's view: the saved card (or the starter card), the member's links and the limits. */
    public static function state(array $m): array
    {
        self::requireManager($m);
        $row = self::row((int) $m['id']);
        $card = $row ? self::decode($row) : self::starter((string) ($m['locale'] ?? 'en'));
        $links = Agents::links($m);
        return ['saved' => (bool) $row, 'card' => ['title' => $card['title'], 'body' => $card['body'], 'buttons' => $card['buttons'],
                'image' => $card['image'] !== '' ? '../../' . $card['image'] : ''],
            'links' => ['invite' => $links['bot'], 'page' => $links['page']], 'bot' => Config::botUsername(),
            'limits' => ['title' => self::TITLE_MAX, 'body' => self::BODY_MAX, 'button' => self::BUTTON_MAX, 'buttons' => self::MAX_BUTTONS]];
    }

    /** Save the card. image: "keep" (unchanged), "" (no image) or a PNG / JPG / WebP data URL (replaces it). */
    public static function save(array $m, array $in): array
    {
        self::requireManager($m);
        $title = self::line((string) ($in['title'] ?? ''), self::TITLE_MAX);
        $body = self::text((string) ($in['body'] ?? ''), self::BODY_MAX);
        $errors = [];
        if (mb_strlen($title) < 2) $errors['title'] = 'Give your card a title.';
        elseif (self::hasLink($title)) $errors['title'] = 'Links go in the buttons — remove links and @usernames from the title.';
        // The description may carry links and @usernames (owner, 2026-11-26).
        $links = Agents::links($m);
        $buttons = [];
        foreach (array_slice(array_values((array) ($in['buttons'] ?? [])), 0, self::MAX_BUTTONS + 1) as $i => $b) {
            if (!is_array($b)) continue;
            $text = self::line((string) ($b['text'] ?? ''), self::BUTTON_MAX);
            $kind = (string) ($b['kind'] ?? 'invite');
            if ($text === '') continue;
            if (!in_array($kind, self::KINDS, true)) $kind = 'invite';
            if ($kind === 'page' && $links['page'] === '') $errors['buttons'] = 'Pick your link name first (Invite › TikTok bio link) to use "My Apps Page".';
            if (self::hasLink($text)) $errors['buttons'] = 'Button ' . ($i + 1) . ': links are added for you — remove links and @usernames from the label.';
            $buttons[] = ['text' => $text, 'kind' => $kind];
        }
        if (!$buttons) $errors['buttons'] = $errors['buttons'] ?? 'Add at least one button.';
        if (count($buttons) > self::MAX_BUTTONS) $errors['buttons'] = 'Add up to ' . self::MAX_BUTTONS . ' buttons.';
        if ($errors) throw ApiError::validation($errors);

        $old = self::row((int) $m['id']);
        $oldImage = $old ? self::imagePath((string) $old['image']) : '';
        $image = $oldImage;
        $raw = $in['image'] ?? 'keep';
        if ($raw === '' || $raw === null || $raw === false) $image = '';
        elseif (is_string($raw) && $raw !== 'keep') $image = Build::storeImage($raw, 'Image: ', self::DIR);
        try {
            // Assignments run left to right: the cached Telegram file id is cleared (when the image changes) BEFORE image is replaced.
            Db::run('INSERT INTO pm_invite_cards (member_id, title, body, image, file_id, buttons, updated_at) VALUES (?, ?, ?, ?, \'\', ?, UTC_TIMESTAMP())
                     ON DUPLICATE KEY UPDATE file_id = IF(image <=> VALUES(image), file_id, \'\'), title = VALUES(title), body = VALUES(body),
                     image = VALUES(image), buttons = VALUES(buttons), updated_at = VALUES(updated_at)',
                [(int) $m['id'], $title, $body, $image, json_encode($buttons, JSON_UNESCAPED_UNICODE)]);
        } catch (Throwable $e) {
            if ($image !== $oldImage && $image !== '') @unlink(WAIZ_ROOT . '/' . $image);   // nothing half-saved stays on disk
            throw $e;
        }
        if ($oldImage !== '' && $oldImage !== $image) @unlink(WAIZ_ROOT . '/' . $oldImage);
        Log::event('member:' . (int) $m['id'], 'invite.card', 'member:' . (int) $m['id'], ['buttons' => count($buttons), 'image' => $image !== '']);
        return self::state($m);
    }

    /** The card as Telegram shows it: an HTML caption, the member's invite buttons (one per row), the image and its cached Telegram file id. */
    public static function card(array $m): array
    {
        $row = self::row((int) $m['id']);
        $c = $row ? self::decode($row) : self::starter((string) ($m['locale'] ?? 'en'));
        $links = Agents::links($m);
        $rows = [];
        foreach ($c['buttons'] as $b) {
            $url = $b['kind'] === 'page' && $links['page'] !== '' ? $links['page'] : $links['bot'];
            $rows[] = [['text' => $b['text'], 'url' => $url]];
        }
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return ['saved' => (bool) $row, 'caption' => '<b>' . $esc($c['title']) . '</b>' . ($c['body'] !== '' ? "\n\n" . $esc($c['body']) : ''),
                'keyboard' => $rows, 'image' => $c['image'], 'file_id' => $row ? (string) $row['file_id'] : '', 'invite' => $links['bot']];
    }

    /**
     * share-launch.php (kind "pinv"): the copy for a group, channel or chat — the invite buttons only, no Forward.
     * file_id is the Promoters bot's own copy of the photo (only that bot may reuse it); image is the site path
     * (uploads/pm-invite/…) any other bot hands Telegram by its public address.
     */
    public static function shareCard(int $telegramId): ?array
    {
        $m = $telegramId > 0 ? Members::byTelegram((string) $telegramId) : null;
        if (!self::allowed($m)) return null;
        $c = self::card($m);
        return ['title' => 'My invite card', 'body' => $c['caption'], 'keyboard' => $c['keyboard'], 'file_id' => $c['file_id'], 'image' => $c['image'],
                'media' => $c['image'] !== '' ? Config::baseUrl() . '/' . $c['image'] : '', 'media_type' => 'image', 'invite' => $c['invite']];
    }

    /** /myinvite's "📤 Forward": the hub's Mini App, so the shared card reads "via @<hub bot>" (2026-11-26) — @waizearn_bot,
     *  or @ChooseWaizEarn_Bot once the hub has moved (2026-12-19, shared/hub-bot.php). */
    public static function forwardLink(): string
    {
        require_once WAIZ_ROOT . '/shared/hub-bot.php';
        return waizHubLink('pinv');
    }

    /**
     * /editinvite and /myinvite in the member's private chat with the Promoters bot (learnify/bot_functions.php routes
     * them here). Returns true when answered.
     */
    public static function command(string $command, int $telegramId, int $chatId): bool
    {
        if ($telegramId <= 0 || $chatId <= 0 || !function_exists('waizBotApiFor')) return false;
        $m = Members::byTelegram((string) $telegramId);
        $fil = $m && ($m['locale'] ?? '') === 'fil';
        $open = static fn(string $text, string $screen): array => [['text' => $text, 'url' => Config::miniAppLink($screen)]];
        if (!$m || ($m['status'] ?? '') === 'banned') {
            $text = $m ? ($fil ? 'Hindi magagamit ng account na ito ang Promoters.' : 'This account cannot use Promoters.')
                : "👋 Open Promoters first — your invite link is made the moment you join.";
            \waizBotApiFor('promoters', 'sendMessage', ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML']
                + ($m ? [] : ['reply_markup' => ['inline_keyboard' => [$open('🚀 Open Promoters', 'home')]]]));
            return true;
        }
        if (!self::allowed($m)) {
            // Only managers the team selected (2026-11-26); an agent who is not one gets the same note.
            $paused = (int) ($m['manager'] ?? 0) === 1 && ($m['status'] ?? '') !== 'active';
            $text = $paused
                ? ($fil ? "⏸ <b>Naka-pause ang access mo</b>, kaya sarado muna ang /editinvite at /myinvite. Sumulat sa Support sa Promoters."
                        : "⏸ <b>Your access is paused</b>, so /editinvite and /myinvite are off for now. Write to Support in Promoters.")
                : ($fil ? "🔒 <b>Para lang sa mga manager ang /editinvite at /myinvite.</b>\nAng Waiz Earn team ang pumipili ng mga manager. Ituloy ang pag-imbita ng mga kaibigan sa Promoters."
                        : "🔒 <b>/editinvite and /myinvite are for managers only.</b>\nThe Waiz Earn team selects its managers. Keep inviting friends in Promoters.");
            $button = $paused ? $open($fil ? '💬 Buksan ang Support' : '💬 Open Support', 'support') : $open($fil ? '👥 Buksan ang Invite' : '👥 Open Invite', 'invite');
            \waizBotApiFor('promoters', 'sendMessage', ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => [$button]]]);
            return true;
        }
        if ($command === 'editinvite') {
            $text = $fil
                ? "✏️ <b>I-edit ang invite card mo</b>\nTitle, description, larawan at mga button — bawat button ay bubukas sa sarili mong invite link. I-save, saka i-send ang /myinvite para makuha ang card mo."
                : "✏️ <b>Edit your invite card</b>\nTitle, description, image and buttons — every button opens your own invite link. Save it, then send /myinvite to get your card.";
            \waizBotApiFor('promoters', 'sendMessage', ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML',
                'reply_markup' => ['inline_keyboard' => [$open('✏️ Edit Invite', 'invitecard')]]]);
            return true;
        }
        if ($command !== 'myinvite') return false;
        $c = self::card($m);
        if (!$c['saved']) {
            \waizBotApiFor('promoters', 'sendMessage', ['chat_id' => $chatId, 'parse_mode' => 'HTML', 'text' => $fil
                ? 'Ito ang panimulang invite card mo. I-send ang /editinvite para gawin itong sa iyo.'
                : 'Here is your starter invite card. Send /editinvite to make it yours.']);
        }
        require_once WAIZ_ROOT . '/shared/bot-share.php';
        // The card carries ONLY its invite link buttons (2026-11-26). Telegram keeps a forwarded message's buttons only when
        // every one of them is a link, so the agent can forward this card (long-press › Forward) into a Waiz Earn group or
        // topic with its buttons. The Forward button goes in its own message below the card, so a forwarded card never
        // carries it (it opens @waizearn_bot's share window for whoever taps it).
        $common = ['chat_id' => $chatId, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $c['keyboard']]];
        $file = $c['image'] !== '' ? WAIZ_ROOT . '/' . $c['image'] : '';
        $sent = null;
        if ($file !== '' && is_file($file)) {
            $photo = $c['file_id'] !== '' ? $c['file_id'] : new CURLFile($file, (string) (mime_content_type($file) ?: 'image/jpeg'), basename($file));
            $sent = \waizBotApiFor('promoters', 'sendPhoto', $common + ['photo' => $photo, 'caption' => $c['caption']]);
            if ($sent === null && $c['file_id'] !== '') {   // a stale file id: upload the image again
                $sent = \waizBotApiFor('promoters', 'sendPhoto', $common + ['photo' => new CURLFile($file, (string) (mime_content_type($file) ?: 'image/jpeg'), basename($file)), 'caption' => $c['caption']]);
            }
            $sizes = is_array($sent) ? (array) ($sent['photo'] ?? []) : [];
            $id = (string) (end($sizes)['file_id'] ?? '');
            // Remember Telegram's copy for the shared card — only for the image it was sent with.
            if ($id !== '' && $id !== $c['file_id']) Db::run('UPDATE pm_invite_cards SET file_id = ? WHERE member_id = ? AND image = ?', [mb_substr($id, 0, 255), (int) $m['id'], $c['image']]);
        }
        if ($sent === null) $sent = \waizBotApiFor('promoters', 'sendMessage', $common + ['text' => $c['caption'], 'link_preview_options' => ['is_disabled' => true]]);
        if ($sent === null) return true;   // Telegram refused the card: no share hint for a card that is not there
        \waizBotApiFor('promoters', 'sendMessage', ['chat_id' => $chatId, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true],
            'text' => $fil
                ? "📤 <b>I-share ang card mo</b>\nI-forward ang card sa itaas (pindutin nang matagal › Forward) sa isang Waiz Earn group o topic — kasama ang mga button nito. O i-tap ang Forward para pumili ng chat."
                : "📤 <b>Share your card</b>\nForward the card above (long-press › Forward) into a Waiz Earn group or topic — its buttons go with it. Or tap Forward to pick a chat.",
            // A link to @waizearn_bot's Mini App (not this bot's web_app): Telegram signs the share "via @waizearn_bot".
            'reply_markup' => ['inline_keyboard' => [[['text' => '📤 Forward', 'url' => self::forwardLink()]]]]]);
        return true;
    }

    /**
     * Worker: Telegram shows /editinvite and /myinvite only in managers' private chats — each gets a chat-scoped menu
     * (the bot's normal menu + MENU); members who stop being managers — and agents who are not managers, since
     * 2026-11-26 — get the normal menu back. Bounded per pass; a refusal (e.g. the member never started the bot) is
     * retried after a day. Nothing is sent from the local machine unless a fake Telegram API is wired in.
     */
    public static function syncMenus(float $deadline = 0, int $max = 20): array
    {
        $out = ['set' => 0, 'cleared' => 0, 'failed' => 0];
        if (!Bot::maySend() || !Bot::loadShared()) return $out + ['skipped' => true];
        $ours = array_column(self::MENU, 'command');
        $base = array_values(array_filter(\StartCardService::menuCommands('promoters'), static fn(array $c): bool => !in_array($c['command'] ?? '', $ours, true)));
        $commands = array_slice(array_merge($base, self::MENU), 0, 100);
        $hash = substr(sha1((string) json_encode($commands, JSON_UNESCAPED_UNICODE)), 0, 12);
        $state = (array) Cfg::state('agent_menus', []);   // tg => menu hash, or "x<unix>" after a refusal
        $want = [];
        foreach (Db::all("SELECT telegram_id FROM pm_members WHERE manager = 1 AND status = 'active' AND bot_status <> 'blocked'") as $r) $want[(string) $r['telegram_id']] = true;
        $calls = 0;
        $more = static function () use (&$calls, $max, $deadline): bool { return $calls < $max && ($deadline <= 0 || microtime(true) < $deadline); };
        foreach ($state as $tg => $h) {
            if (isset($want[(string) $tg]) || !$more()) continue;
            $calls++;
            $r = TelegramClient::call('deleteMyCommands', ['scope' => ['type' => 'chat', 'chat_id' => (int) $tg]], 6);
            // 400/403: the chat is gone or blocked the bot — nothing left to clear.
            if ($r['ok'] || in_array((int) $r['error_code'], [400, 403], true)) { unset($state[$tg]); $out['cleared']++; } else $out['failed']++;
        }
        foreach ($want as $tg => $_) {
            $cur = (string) ($state[$tg] ?? '');
            if ($cur === $hash || (str_starts_with($cur, 'x') && (int) substr($cur, 1) > time() - 86400)) continue;
            if (!$more()) break;
            $calls++;
            $r = TelegramClient::call('setMyCommands', ['commands' => $commands, 'scope' => ['type' => 'chat', 'chat_id' => (int) $tg]], 6);
            if ($r['ok']) { $state[$tg] = $hash; $out['set']++; } else { $state[$tg] = 'x' . time(); $out['failed']++; }
        }
        Cfg::setState('agent_menus', $state);
        return $out;
    }

    /** The card a member starts from before saving their own. */
    private static function starter(string $locale): array
    {
        return $locale === 'fil'
            ? ['title' => 'Kumita gamit ang Waiz Earn apps', 'body' => 'Maglaro, mag-aral at makinig — at kumita ng totoong pera. Buksan ang invite ko para magsimula.',
               'image' => '', 'buttons' => [['text' => '🚀 Sumali gamit ang invite ko', 'kind' => 'invite']]]
            : ['title' => 'Earn with Waiz Earn apps', 'body' => 'Play, learn and listen — and earn real cash. Open my invite to start.',
               'image' => '', 'buttons' => [['text' => '🚀 Join with my invite', 'kind' => 'invite']]];
    }

    private static function row(int $memberId): ?array
    {
        return $memberId > 0 ? Db::one('SELECT * FROM pm_invite_cards WHERE member_id = ?', [$memberId]) : null;
    }

    private static function decode(array $row): array
    {
        $buttons = [];
        foreach ((array) (json_decode((string) $row['buttons'], true) ?: []) as $b) {
            if (!is_array($b) || trim((string) ($b['text'] ?? '')) === '') continue;
            $buttons[] = ['text' => (string) $b['text'], 'kind' => in_array($b['kind'] ?? '', self::KINDS, true) ? (string) $b['kind'] : 'invite'];
        }
        return ['title' => (string) $row['title'], 'body' => (string) $row['body'], 'image' => self::imagePath((string) $row['image']),
                'buttons' => array_slice($buttons, 0, self::MAX_BUTTONS)];
    }

    /** Only paths of exactly the shape Build::storeImage writes are ever read back. */
    private static function imagePath(string $p): string
    {
        return preg_match('#^uploads/pm-invite/pm-[a-f0-9]{32}\.(png|jpg|webp)$#D', $p) && is_file(WAIZ_ROOT . '/' . $p) ? $p : '';
    }

    private static function line(string $s, int $max): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 0, $max);
    }

    private static function text(string $s, int $max): string
    {
        $s = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', $s)) ?? '');
        return mb_substr(preg_replace("/\n{3,}/", "\n\n", $s) ?? $s, 0, $max);
    }

    /** A URL, a domain or an outside @username (Waiz Earn's own bots, chats and site are fine). */
    public static function hasLink(string $s): bool
    {
        require_once WAIZ_ROOT . '/shared/hub-bot.php';
        $ours = array_merge(['waizearn', 'waizearnchat', 'waizearn_tagalog', 'paldearn', 'waizearn_bot', 'learnifyapp_bot', 'hearnify_bot', 'paldearn_bot',
                 'tracearn_bot', 'waizearnpromoters_bot', strtolower(Config::botUsername())], waizHubUsernames());
        $s = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $s) ?? $s;
        $s = preg_replace('~(?:https?://)?(?:[a-z0-9-]+\.)*waizearn\.com(?:/[^\s]*)?~iu', '', $s) ?? $s;
        $s = preg_replace_callback('~(?<![\pL\pN_])@([a-z0-9_]{5,32})\b~iu', static fn(array $x): string => in_array(strtolower($x[1]), $ours, true) ? '' : $x[0], $s) ?? $s;
        return preg_match('~(?:[a-z][a-z0-9+.-]*://\S+|www\.\S+|(?<![\pL\pN_])@[a-z0-9_]{5,32}\b|(?<![\pL\pN_])(?:[\pL\pN](?:[\pL\pN-]{0,62}[\pL\pN])?\.)+(?:[\pL]{2,63}|xn--[a-z0-9-]+)(?=[:/\s?#.,!;)]|$))~iu', $s) === 1;
    }
}

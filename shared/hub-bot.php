<?php
declare(strict_types=1);
/**
 * The Mini App hub's own bot (owner, 2026-12-19): "that mini app hub we will transfer to the ChooseWaizEarn_Bot, and make
 * sure that our promoter app workflows and others connections of that mini app hub is accurately and perfectly transfered
 * all connections. because that waizearn_bot we will make that as game/app."
 *
 * One switch, read here by every link that opens the hub (waizearn.com/app/):
 *   before the move  @waizearn_bot (bot registry slug 'company') — exactly as before this file existed;
 *   after the move   @ChooseWaizEarn_Bot (bot registry slug 'hub').
 * Dashboard › Company › Mini App Hub › Hub bot saves the bot's token (checked with getMe), connects its webhook and moves
 * the hub — or moves it back — in protected/hub-bot.local.php. That file is written only on the server where the owner
 * pressed Save: never create or copy it on another computer (an upload would replace the live one).
 *
 * What follows the switch: Choose App under every agent link (wpa_), the agents' own links in Promoters, the invite card's
 * Forward (pinv), Choose App Tutorial and Ranking, "Other Earning App" under updates, the account merge (xfer), the Link
 * Studio's hub link, the Promoters site footer, the ranking pictures' "Open Rank" line — and buttons saved before the move
 * that still open the hub through t.me/waizearn_bot?startapp (rewritten as they are sent: waizHubRewriteMarkup).
 * What stays on @waizearn_bot: its groups and channels (moderation, topics, /groupchats, auto-replies), its subscribers and
 * its old links — t.me/waizearn_bot?start=wpa_<code> is still recorded for the agent, and its Choose App opens the hub on
 * the new bot. Mini App sign-ins verify against every bot in the registry, so the hub accepts both bots' launch data.
 */
if (!function_exists('waizHubBotConfig')) {
    if (!defined('WAIZ_HUB_BOT_USERNAME')) define('WAIZ_HUB_BOT_USERNAME', 'ChooseWaizEarn_Bot');
    if (!defined('WAIZ_HUB_OLD_BOT')) define('WAIZ_HUB_OLD_BOT', 'waizearn_bot');

    /** WAIZ_HUB_BOT_FILE exists only for local tests (a scratch copy): they must never write the real one. */
    function waizHubBotFile(): string
    {
        return defined('WAIZ_HUB_BOT_FILE') ? (string) WAIZ_HUB_BOT_FILE : dirname(__DIR__) . '/protected/hub-bot.local.php';
    }

    /**
     * The saved hub bot: ['token', 'username', 'live', 'saved_at', 'moved_at']. Read once per request; $fresh re-reads the
     * file (the dashboard has just rewritten it).
     */
    function waizHubBotConfig(bool $fresh = false): array
    {
        static $cfg = null;
        if ($cfg !== null && !$fresh) return $cfg;
        $raw = [];
        $file = waizHubBotFile();
        if (is_file($file)) {
            if ($fresh && function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
            try {
                $read = include $file;
                if (is_array($read)) $raw = $read;
            } catch (Throwable $e) {
                error_log('hub bot config: ' . get_class($e));
            }
        }
        $user = (string) preg_replace('/[^A-Za-z0-9_]/', '', ltrim(trim((string) ($raw['telegram_bot_username'] ?? '')), '@'));
        $token = trim((string) ($raw['telegram_bot_token'] ?? ''));
        return $cfg = [
            'token'    => preg_match('/^\d{5,16}:[A-Za-z0-9_-]{30,64}$/', $token) ? $token : '',
            'username' => $user !== '' ? $user : WAIZ_HUB_BOT_USERNAME,
            'live'     => !empty($raw['live']),
            'saved_at' => (string) ($raw['saved_at'] ?? ''),
            'moved_at' => (string) ($raw['moved_at'] ?? ''),
        ];
    }

    /** True once the owner moved the hub: a token is saved and "Move the hub" was pressed. */
    function waizHubMoved(): bool
    {
        $c = waizHubBotConfig();
        return $c['live'] && $c['token'] !== '';
    }

    /** The bot registry slug that opens the hub. */
    function waizHubSlug(): string
    {
        return waizHubMoved() ? 'hub' : 'company';
    }

    /** The hub bot's username, without "@". */
    function waizHubUsername(): string
    {
        return waizHubMoved() ? waizHubBotConfig()['username'] : WAIZ_HUB_OLD_BOT;
    }

    /** Opens the hub Mini App (the bot's Main Mini App): https://t.me/<hub bot>?startapp[=<payload>]. */
    function waizHubLink(string $payload = ''): string
    {
        $payload = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $payload);
        return 'https://t.me/' . waizHubUsername() . '?startapp' . ($payload !== '' ? '=' . $payload : '');
    }

    /** The hub bot's chat with a /start payload: https://t.me/<hub bot>?start=<payload>. */
    function waizHubStartLink(string $payload): string
    {
        $payload = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $payload);
        return 'https://t.me/' . waizHubUsername() . ($payload !== '' ? '?start=' . $payload : '');
    }

    /** Every username the hub has had or will have, lower-case: a t.me link to any of them is one of ours. */
    function waizHubUsernames(): array
    {
        return array_values(array_unique([strtolower(WAIZ_HUB_OLD_BOT), strtolower(WAIZ_HUB_BOT_USERNAME), strtolower(waizHubBotConfig()['username'])]));
    }

    /** The same list as a regular-expression alternative ("waizearn_bot|choosewaizearn_bot"), for t.me link patterns. */
    function waizHubUsernamePattern(): string
    {
        return implode('|', array_map(static fn(string $u): string => preg_quote($u, '~'), waizHubUsernames()));
    }

    /**
     * After the move: a link that opens the hub through @waizearn_bot — t.me/waizearn_bot?startapp[=x] or its named app
     * t.me/waizearn_bot/waizearn?startapp[=x] — becomes the same link on the hub bot. Every other URL, and every URL
     * before the move, comes back unchanged.
     */
    function waizHubRewriteUrl(string $url): string
    {
        if (!waizHubMoved() || stripos($url, WAIZ_HUB_OLD_BOT) === false) return $url;
        if (!preg_match('~^https?://(?:www\.)?t(?:elegram)?\.me/' . preg_quote(WAIZ_HUB_OLD_BOT, '~') . '(?:/waizearn)?/?\?startapp(?:=([A-Za-z0-9_-]*))?(?:&[^#]*)?$~i', trim($url), $m)) return $url;
        return waizHubLink((string) ($m[1] ?? ''));
    }

    /**
     * reply_markup as a Telegram call carries it (an array, or JSON text inside an upload): every url button that opens
     * the hub through @waizearn_bot is pointed at the hub bot. Untouched before the move.
     */
    function waizHubRewriteMarkup(mixed $markup): mixed
    {
        if (!waizHubMoved()) return $markup;
        $json = is_string($markup);
        $data = $json ? json_decode($markup, true) : $markup;
        if (!is_array($data) || !is_array($data['inline_keyboard'] ?? null)) return $markup;
        $changed = false;
        foreach ($data['inline_keyboard'] as $r => $row) {
            if (!is_array($row)) continue;
            foreach ($row as $c => $button) {
                if (!is_array($button) || !is_string($button['url'] ?? null)) continue;
                $url = waizHubRewriteUrl($button['url']);
                if ($url !== $button['url']) { $data['inline_keyboard'][$r][$c]['url'] = $url; $changed = true; }
            }
        }
        if (!$changed) return $markup;
        return $json ? (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $data;
    }

    /**
     * For @waizearn_bot's coming game: a start parameter that belongs to the hub — an agent link (wpa_), the invite card
     * (pinv), Choose App Tutorial or Ranking — and the hub link to hand it on to; '' when the game keeps it, and always ''
     * before the move. (An account merge, xfer<token>, belongs to Learnify: includes/waiz/backend.php links it there.)
     */
    function waizHubHandoffUrl(string $startParam): string
    {
        if (!waizHubMoved()) return '';
        return preg_match('/^(?:wpa_[a-z0-9]{4,16}|pinv|tutorials|rankings)$/i', $startParam) ? waizHubLink($startParam) : '';
    }
}

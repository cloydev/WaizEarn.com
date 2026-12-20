<?php
declare(strict_types=1);

/**
 * Dashboard › Company › Mini App Hub › Hub bot (owner, 2026-12-19): move the hub (waizearn.com/app/) from @waizearn_bot to
 * its own bot, @ChooseWaizEarn_Bot, and back if ever needed. What the move changes is in shared/hub-bot.php.
 *
 *   status()        what is saved, what Telegram says about the bot (getMe, getWebhookInfo) and the checks for the move
 *   save($token)    a token is checked with getMe and saved; the hub does not move yet
 *   connect()       the bot's webhook (/app/telegram_bot.php?bot=hub, the shared secret) and its command menu
 *   move(bool)      every hub link names the new bot (true) or @waizearn_bot again (false)
 *   forget()        removes the saved token (only while the hub has not moved)
 *
 * The token is written to protected/hub-bot.local.php on THIS server and never returned to a browser. Needs
 * learnify/bot_functions.php (the bot registry and its Telegram calls).
 */
final class HubBotService
{
    /** Status for the dashboard card. $probe: ask Telegram about the bot (two calls). */
    public static function status(bool $probe = true): array
    {
        $c = waizHubBotConfig(true);
        $origin = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? (string) WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');
        // The links as players get them on the hub bot (now, or after the move).
        $t = 'https://t.me/' . $c['username'];
        $out = [
            'saved' => $c['token'] !== '', 'moved' => waizHubMoved(), 'username' => $c['username'], 'target' => WAIZ_HUB_BOT_USERNAME,
            'old_bot' => WAIZ_HUB_OLD_BOT, 'now' => waizHubUsername(), 'saved_at' => $c['saved_at'], 'moved_at' => $c['moved_at'],
            'app_url' => $origin . '/app/', 'webhook_url' => waizBotWebhookUrl('hub'),
            'links' => [
                ['label' => 'Choose App (the hub)', 'url' => $t . '?startapp'],
                ['label' => 'An agent\'s invite link', 'url' => $t . '?start=wpa_CODE'],
                ['label' => 'Invite card · Forward', 'url' => $t . '?startapp=pinv'],
                ['label' => 'Choose App Tutorial', 'url' => $t . '?startapp=tutorials'],
                ['label' => 'Choose App Ranking', 'url' => $t . '?startapp=rankings'],
            ],
            'bot' => null, 'webhook' => null, 'checks' => [], 'ready' => false,
        ];
        if ($c['token'] === '' || !$probe) return $out;

        $me = waizBotApiWithToken($c['token'], 'getMe', [], 8);
        $meError = (string) ($GLOBALS['waizBotLastError'] ?? '');
        $wh = waizBotApiWithToken($c['token'], 'getWebhookInfo', [], 8);
        if (is_array($me)) {
            $out['bot'] = ['id' => (int) ($me['id'] ?? 0), 'username' => (string) ($me['username'] ?? ''), 'name' => (string) ($me['first_name'] ?? ''),
                'main_app' => !empty($me['has_main_web_app']), 'inline' => !empty($me['supports_inline_queries'])];
        }
        if (is_array($wh)) {
            $url = (string) ($wh['url'] ?? '');
            $out['webhook'] = ['url' => $url, 'ours' => $url !== '' && hash_equals(waizBotWebhookUrl('hub'), $url),
                'pending' => (int) ($wh['pending_update_count'] ?? 0), 'last_error' => mb_substr((string) ($wh['last_error_message'] ?? ''), 0, 200),
                'last_error_at' => (int) ($wh['last_error_date'] ?? 0)];
        }
        $bot = $out['bot'];
        $out['checks'] = [
            ['key' => 'token', 'ok' => $bot !== null, 'need' => true, 'label' => 'Telegram accepts the token',
                'help' => $bot !== null ? '@' . $bot['username'] . ' · ' . $bot['name'] : 'getMe failed' . ($meError !== '' ? ': ' . mb_substr($meError, 0, 120) : '') . '. Paste the token again from @BotFather.'],
            ['key' => 'name', 'ok' => $bot !== null && strcasecmp($bot['username'], WAIZ_HUB_BOT_USERNAME) === 0, 'need' => false, 'label' => 'It is @' . WAIZ_HUB_BOT_USERNAME,
                'help' => $bot !== null && strcasecmp($bot['username'], WAIZ_HUB_BOT_USERNAME) !== 0 ? 'This token belongs to @' . $bot['username'] . ' — the links will name that bot.' : 'The bot the owner chose for the hub.'],
            ['key' => 'main_app', 'ok' => $bot !== null && $bot['main_app'], 'need' => true, 'label' => 'Main Mini App is the hub',
                'help' => 'BotFather › your bot › Bot Settings › Configure Mini App › Main App: ' . $origin . '/app/ — without it, t.me/' . $c['username'] . '?startapp opens nothing.'],
            ['key' => 'webhook', 'ok' => (bool) ($out['webhook']['ours'] ?? false), 'need' => true, 'label' => 'Webhook connected',
                'help' => ($out['webhook']['ours'] ?? false) ? 'Agent links (/start wpa_…) and /start are answered here.' . (($out['webhook']['last_error'] ?? '') !== '' ? ' Last Telegram error: ' . $out['webhook']['last_error'] : '')
                    : 'Press Connect: /start and agent links need it.'],
            ['key' => 'inline', 'ok' => $bot !== null && $bot['inline'], 'need' => false, 'label' => 'Inline mode on',
                'help' => 'BotFather › Bot Settings › Inline Mode › Turn on — recommended for the invite card\'s Forward (shared "via @' . $c['username'] . '").'],
        ];
        $out['ready'] = !in_array(false, array_map(static fn(array $k): bool => !$k['need'] || $k['ok'], $out['checks']), true);
        return $out;
    }

    /** Check a token with getMe and save it (the hub stays where it is). */
    public static function save(string $token): array
    {
        $token = trim($token);
        if (!preg_match('/^\d{5,16}:[A-Za-z0-9_-]{30,64}$/', $token)) throw new DomainException('That is not a bot token. Copy it from @BotFather › your bot › API Token.');
        $c = waizHubBotConfig(true);
        if ($c['live'] && $c['token'] !== '' && !hash_equals($c['token'], $token)) {
            throw new DomainException('The hub runs on this bot now. Move it back to @' . WAIZ_HUB_OLD_BOT . ' before you change the token.');
        }
        foreach (['company', 'learnify', 'hearnify', 'paldearn', 'promoters', 'tracearn', 'slumberloot'] as $slug) {
            if (function_exists('waizBotToken') && waizBotToken($slug) !== '' && hash_equals(waizBotToken($slug), $token)) {
                throw new DomainException('That is the token of @' . waizBotUsername($slug) . '. The hub needs its own bot.');
            }
        }
        $me = waizBotApiWithToken($token, 'getMe', [], 10);
        if (!is_array($me) || empty($me['is_bot']) || (string) ($me['username'] ?? '') === '') {
            $why = (string) ($GLOBALS['waizBotLastError'] ?? '');
            throw new DomainException('Telegram did not accept that token' . ($why !== '' ? ' (' . mb_substr($why, 0, 120) . ')' : '') . '. Nothing was saved.');
        }
        self::write(['telegram_bot_token' => $token, 'telegram_bot_username' => (string) $me['username'], 'live' => $c['live'],
            'saved_at' => gmdate('Y-m-d H:i') . ' UTC', 'moved_at' => $c['moved_at']]);
        return self::status();
    }

    /** The hub bot's webhook and command menu (the same repair the bot pages use). */
    public static function connect(): array
    {
        $c = waizHubBotConfig(true);
        if ($c['token'] === '') throw new DomainException('Save the bot token first.');
        if (!defined('WAIZ_TG_WEBHOOK_SECRET') || (string) WAIZ_TG_WEBHOOK_SECRET === '') throw new DomainException('This server has no webhook secret (WAIZ_TG_WEBHOOK_SECRET).');
        if (!isset(waizBotRegistry()['hub'])) throw new DomainException('Reload the page: the bot list has not picked up the saved token yet.');
        $results = waizBotInstallWebhook(waizBotWebhookUrl('hub'), (string) WAIZ_TG_WEBHOOK_SECRET, 'hub');
        if (empty($results['setWebhook'])) {
            $why = (string) ($GLOBALS['waizBotLastError'] ?? '');
            throw new DomainException('Telegram refused the webhook' . ($why !== '' ? ': ' . mb_substr($why, 0, 160) : '') . '.');
        }
        return self::status();
    }

    /** Move the hub to its own bot, or back to @waizearn_bot. Moving needs every required check green. */
    public static function move(bool $live): array
    {
        $c = waizHubBotConfig(true);
        if ($c['token'] === '') throw new DomainException('Save the bot token first.');
        if ($live) {
            $s = self::status();
            $missing = array_values(array_map(static fn(array $k): string => $k['label'], array_filter($s['checks'], static fn(array $k): bool => $k['need'] && !$k['ok'])));
            if ($missing) throw new DomainException('Not yet: ' . implode(' · ', $missing) . '.');
        }
        self::write(['telegram_bot_token' => $c['token'], 'telegram_bot_username' => $c['username'], 'live' => $live,
            'saved_at' => $c['saved_at'], 'moved_at' => $live ? gmdate('Y-m-d H:i') . ' UTC' : '']);
        return self::status();
    }

    /** Remove the saved token (the hub must be on @waizearn_bot). */
    public static function forget(): array
    {
        $c = waizHubBotConfig(true);
        if ($c['live']) throw new DomainException('Move the hub back to @' . WAIZ_HUB_OLD_BOT . ' first.');
        $file = waizHubBotFile();
        if (is_file($file) && !@unlink($file)) throw new DomainException('This server could not remove the saved token.');
        if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
        waizHubBotConfig(true);
        return self::status(false);
    }

    /** Write the settings file whole (temporary file, then rename), readable by this server only. */
    private static function write(array $cfg): void
    {
        $file = waizHubBotFile();
        $dir = dirname($file);
        if (!is_dir($dir) || !is_writable($dir)) throw new RuntimeException('This server cannot save ' . basename($dir) . '/' . basename($file) . ' (the folder is not writable).');
        $php = "<?php\n// The Mini App hub's own bot — written by Dashboard › Mini App Hub › Hub bot on " . gmdate('Y-m-d H:i') . " UTC.\n"
            . "// Change it there (Save, Connect, Move the hub, Move back). Never copy this file to another computer.\nreturn "
            . var_export($cfg, true) . ";\n";
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $php, LOCK_EX) === false) throw new RuntimeException('This server could not save the hub bot settings.');
        @chmod($tmp, 0600);
        if (!@rename($tmp, $file)) {
            @unlink($file);
            if (!@rename($tmp, $file)) { @unlink($tmp); throw new RuntimeException('This server could not replace the hub bot settings.'); }
        }
        if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
        waizHubBotConfig(true);
    }
}

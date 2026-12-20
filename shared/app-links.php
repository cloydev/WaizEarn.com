<?php
declare(strict_types=1);
/**
 * Mini App deep links.
 *
 * https://t.me/<bot> opens the BOT CHAT: the member still has to tap a button
 * before the app opens. https://t.me/<bot>/<app> opens the Mini App itself, and
 * ?startapp=<code> rides along, so a referral survives the launch. Telegram
 * calls that last part the app's "short name" (BotFather › Mini Apps), e.g.
 * https://t.me/learnifyapp_bot/waizapp.
 *
 * The short names live in wh_apps.app_short_name (Mini App Hub › Applications)
 * and are mirrored to protected/app-links.json, because Hearnify, PaldEarn,
 * Tracearn and the share-preview code cannot read the hub's database.
 */
if (!function_exists('waizAppShortNames')) {
    function waizAppLinksFile(): string
    {
        return dirname(__DIR__) . '/protected/app-links.json';
    }

    /** slug => Mini App short name. Built-in defaults, overridden by the mirror. */
    function waizAppShortNames(bool $fresh = false): array
    {
        static $cache = null;
        if ($cache !== null && !$fresh) return $cache;
        // 'main' = the bot's MAIN Mini App: https://t.me/<bot>?startapp=<payload>.
        // It needs no registered short name, so it cannot point at an app that
        // does not exist. @hearnify_bot reports has_main_web_app = true.
        $names = ['learnify' => 'waizapp', 'hearnify' => 'main', 'company' => 'waizearn', 'promoters' => 'main'];
        $raw = is_file(waizAppLinksFile()) ? @file_get_contents(waizAppLinksFile()) : false;
        $saved = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($saved)) {
            foreach ($saved as $slug => $name) {
                $slug = strtolower((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) $slug));
                $name = (string) preg_replace('/[^A-Za-z0-9_]/', '', (string) $name);
                // Only a REAL name overrides. An app whose column is still empty keeps
                // its built-in link: mirroring blanks once wiped every default and sent
                // every share to the bot chat instead of the app.
                if ($slug !== '' && $name !== '') $names[$slug] = $name;
            }
        }
        return $cache = $names;
    }

    function waizAppShortName(string $slug): string
    {
        return (string) (waizAppShortNames()[strtolower(trim($slug))] ?? '');
    }

    /** Write the mirror every app reads. False when protected/ is not writable. */
    function waizAppLinksMirror(array $names): bool
    {
        $clean = [];
        foreach ($names as $slug => $name) {
            $slug = strtolower((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) $slug));
            $name = (string) preg_replace('/[^A-Za-z0-9_]/', '', (string) $name);
            if ($slug !== '' && $name !== '') $clean[$slug] = $name;
        }
        $file = waizAppLinksFile();
        $json = (string) json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        waizAppShortNames(true);
        if (is_file($file) && @file_get_contents($file) === $json) return true;
        return is_dir(dirname($file)) && @file_put_contents($file, $json, LOCK_EX) !== false;
    }

    /**
     * The link that opens an app.
     *
     * With a short name Telegram launches the Mini App itself; without one the
     * best available link is the bot chat. A /start payload only exists inside a
     * chat, so passing $start always produces the chat link.
     */
    function waizAppDeepLink(string $slug, string $bot, string $payload = '', string $start = ''): string
    {
        $bot = (string) preg_replace('/[^A-Za-z0-9_]/', '', ltrim(trim($bot), '@'));
        if ($bot === '') return '';
        $payload = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $payload);
        $start   = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $start);
        if ($start !== '') return 'https://t.me/' . $bot . '?start=' . rawurlencode($start);
        $short = waizAppShortName($slug);
        if ($short === 'main') $short = '';
        return 'https://t.me/' . $bot . ($short !== '' ? '/' . rawurlencode($short) : '')
             . ($payload !== '' ? '?startapp=' . rawurlencode($payload) : '');
    }
}

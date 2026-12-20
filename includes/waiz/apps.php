<?php
declare(strict_types=1);
/**
 * Waiz Earn — the app registry, and the ONLY place app information lives.
 *
 * Before this file the public page carried four disagreeing app lists: a PHP
 * array in the hero, hard-coded HTML in the chooser sheet, a third block in the
 * "our apps" strip, and the wh_apps table nobody read. They disagreed about
 * Hearnify's bot username, they disagreed about whether Hearnify was a web path
 * or a Telegram link, and none of them had heard of Tracearn.
 *
 * Everything on the public site now renders from waizPublicApps(). Adding an app
 * is one row in wh_apps plus a logo — never an edit to six templates.
 */

if (!function_exists('waizAppFallbackRows')) {
    /**
     * What the page shows when the database cannot be reached.
     *
     * A landing page that fatals because MySQL blinked is worse than one showing
     * a slightly stale app list, so this exists purely so the front door always
     * opens. Keep it in step with the wh_apps seed.
     */
    function waizAppFallbackRows(): array
    {
        return [
            ['slug'=>'learnify','name'=>'Learnify','tagline'=>'Learn and earn through quizzes and lessons.',
             'bot_username'=>'learnifyapp_bot','startapp'=>'hub','startapp_enabled'=>1,'logo_url'=>'app/assets/img/apps/learnify.png',
             'accent_hex'=>'#22D3EE','status'=>'active','is_active'=>1,'sort_order'=>1],
            ['slug'=>'hearnify','name'=>'Hearnify','tagline'=>'Listen to music and earn rewards.',
             'bot_username'=>'hearnify_bot','startapp'=>'hub','startapp_enabled'=>1,'logo_url'=>'app/assets/img/apps/hearnify.png',
             'accent_hex'=>'#FF4D9D','status'=>'active','is_active'=>1,'sort_order'=>2],
            ['slug'=>'paldearn','name'=>'PaldEarn','tagline'=>'Play games and complete missions.',
             'bot_username'=>'paldearn_bot','startapp'=>'hub','startapp_enabled'=>1,'logo_url'=>'app/assets/img/apps/paldearn.png',
             'accent_hex'=>'#FFB020','status'=>'active','is_active'=>1,'sort_order'=>3],
            // The upcoming games (2026-12-19, app/lib/db.php upcoming_games_seeded): shown as Coming soon, never opened.
            ['slug'=>'tracearn','name'=>'Tracearn','tagline'=>'Trace routes and collect rewards.',
             'bot_username'=>'tracearn_bot','startapp'=>'hub','startapp_enabled'=>1,'logo_url'=>'app/assets/img/apps/tracearn.svg',
             'accent_hex'=>'#16C7C9','status'=>'coming_soon','is_active'=>1,'sort_order'=>4],
            ['slug'=>'slumberloot','name'=>'SlumberLoot','tagline'=>'Our upcoming partner game, arriving 2027.',
             'bot_username'=>'slumberloot_bot','startapp'=>'hub','startapp_enabled'=>1,'logo_url'=>'app/assets/img/apps/slumberloot.svg',
             'accent_hex'=>'#7C3AED','status'=>'coming_soon','is_active'=>1,'sort_order'=>5],
            ['slug'=>'fusearn','name'=>'Fusearn','tagline'=>'A new Waiz Earn game is on its way.',
             'bot_username'=>'','startapp'=>'hub','startapp_enabled'=>1,'logo_url'=>'app/assets/img/apps/fusearn.svg',
             'accent_hex'=>'#FF7A2F','status'=>'coming_soon','is_active'=>1,'sort_order'=>6],
        ];
    }
}

if (!function_exists('waizAppFeatureIcons')) {
    /**
     * The two or three capability chips under each app name.
     *
     * These are descriptive, not configurable: they say what the app IS, which
     * changes about as often as the app's name. Keys match the sprite in
     * assets/waiz/css/../js/icons — see waizIcon().
     */
    function waizAppFeatureIcons(string $slug): array
    {
        return [
            'learnify' => ['quiz', 'missions', 'ranking'],
            'hearnify' => ['music', 'missions', 'reward'],
            'paldearn' => ['games', 'reward', 'ranking'],
            'tracearn' => ['route', 'missions', 'reward'],
            // Upcoming (2026-12-19): only what is certain — a game with rewards — until each one opens.
            'slumberloot' => ['games', 'reward'],
            'fusearn' => ['games', 'reward'],
        ][$slug] ?? ['reward'];
    }
}

if (!function_exists('waizPublicApps')) {
    /**
     * Every app the public site may show, newest state first.
     *
     * `is_active` decides whether an app can be OPENED; `status` decides how it
     * READS. A coming-soon app is deliberately included so the grid can show it
     * as an inert tile — that is a product decision, not an oversight.
     *
     * @param int $agentRef Agent referral id, or 0. Threaded into every launch
     *                      URL: agents are paid a share of ad income from this,
     *                      so a link that loses it silently stops paying someone.
     */
    function waizPublicApps(int $agentRef = 0): array
    {
        require_once dirname(__DIR__, 2) . '/shared/maintenance.php';
        static $cache = [];
        if (isset($cache[$agentRef])) return $cache[$agentRef];

        $rows = null;
        try {
            // The registry has to exist before it can be read. A fresh deployment
            // has no wh_* table at all, and without this the page silently fell
            // through to waizAppFallbackRows() — apps hard-coded in PHP that no
            // operator can edit and no dashboard change ever reaches.
            if (function_exists('whEnsureSchema')) whEnsureSchema();

            if (function_exists('getDB') && ($db = getDB())) {
                $advanced = false;
                try {
                    $advanced = (bool) $db->query("SHOW COLUMNS FROM wh_apps LIKE 'card_effect'")->fetchColumn();
                } catch (Throwable $ignored) {}
                $extra = $advanced
                    ? ', card_effect, card_style, card_size, entrance_anim, hover_effect, badge_style, is_recommended, supported_languages, availability_regions'
                    : ", 'none' AS card_effect, 0 AS is_recommended, 'english' AS supported_languages, 'Global' AS availability_regions";
                // A coming-soon row would be excluded by the query below, so
                // finish elapsed schedules before applying the public filter.
                try {
                    $db->prepare("UPDATE wh_apps SET status='active', status_until=0 WHERE status<>'active' AND status_until>0 AND status_until<=?")
                       ->execute([time()]);
                } catch (Throwable $ignored) {}
                $rows = $db->query(
                    'SELECT slug, name, tagline, bot_username, startapp, startapp_enabled, logo_url,
                            accent_hex, badge_label, status, status_until, is_active, sort_order' . $extra . '
                       FROM wh_apps
                      WHERE is_active = 1 AND status IN ("active","maintenance","coming_soon")
                      ORDER BY sort_order, id'
                )->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Throwable $e) {
            error_log('waizPublicApps: ' . $e->getMessage());
        }
        if (!$rows) $rows = waizAppFallbackRows();

        $out = [];
        foreach ($rows as $r) {
            $slug   = (string) ($r['slug'] ?? '');
            $bot    = trim((string) ($r['bot_username'] ?? ''));
            $active = (int) ($r['is_active'] ?? 0) === 1;
            $status = (string) ($r['status'] ?? 'active');
            $releaseAt = max(0, (int) ($r['status_until'] ?? 0));
            if ($status !== 'active' && $releaseAt > 0 && $releaseAt <= time()) {
                $status = 'active';
                $releaseAt = 0;
                // The rendering decision above is authoritative even if this
                // cleanup write fails, so an elapsed countdown never stays locked.
                try {
                    $db = getDB();
                    $db->prepare("UPDATE wh_apps SET status='active', status_until=0 WHERE slug=? AND status<>'active' AND status_until>0 AND status_until<=?")
                       ->execute([$slug, time()]);
                    if (in_array($slug, explode(',', WAIZ_MAINTENANCE_APPS), true)) waizMaintenanceSet($slug, false);
                } catch (Throwable $e) { error_log('Public scheduled activation: ' . $e->getMessage()); }
            }
            $maintenance = waizMaintenancePublic($slug);
            if (in_array($slug, explode(',', WAIZ_MAINTENANCE_APPS), true) && $status !== 'coming_soon') {
                $status = $maintenance['active'] ? 'maintenance' : 'active';
            }
            // A coming-soon app is shown, never opened: members see the card, its
            // status and — when the operator scheduled one — the countdown to release.
            if (!$active || !in_array($status, ['active', 'maintenance', 'coming_soon'], true)) continue;

            /*
             * With a Mini App short name (Hub › Applications) this link opens the
             * APP on one tap; without one the best link is still the bot chat.
             * An agent referral keeps the /start route it has always used, so
             * attribution is unchanged for agents.
             */
            $url = '';
            if ($bot !== '') {
                $bot = ltrim($bot, '@');
                if (array_key_exists('startapp_enabled', $r) && (int) $r['startapp_enabled'] !== 1) {
                    // Plain chat: Telegram will wait for the member to press Start.
                    $url = 'https://t.me/' . $bot;
                } else {
                    require_once dirname(__DIR__, 2) . '/shared/app-links.php';
                    $url = $agentRef > 0
                        ? waizAppDeepLink($slug, $bot, '', 'agref' . $agentRef)
                        : waizAppDeepLink($slug, $bot);
                }
            }

            $logo = (string) ($r['logo_url'] ?? '');
            // wh_apps stores paths relative to the hub; the public site is a level up.
            if ($logo !== '' && !preg_match('#^(https?:)?/#', $logo) && str_starts_with($logo, 'assets/')) {
                $logo = 'app/' . $logo;
            }
            // Served "immutable" for 30 days: a replaced logo needs a new URL or browsers keep the old art.
            if ($logo !== '' && !preg_match('#^(https?:)?/#', $logo) && !str_contains($logo, '?')
                && is_file($logoFile = dirname(__DIR__, 2) . '/' . $logo)) {
                $logo .= '?v=' . filemtime($logoFile);
            }

            $out[] = [
                'slug'     => $slug,
                'name'     => (string) ($r['name'] ?? $slug),
                'tagline'  => (string) ($r['tagline'] ?? ''),
                'logo'     => $logo,
                'accent'   => (string) ($r['accent_hex'] ?? '#5B8CFF'),
                'badge'    => (string) ($r['badge_label'] ?? ''),
                'effect'   => function_exists('whCardPick') ? whCardPick('card_effect', $r['card_effect'] ?? '') : 'none',
                // Card design from Mini App Hub › Applications (app/lib/cardstyle.php).
                'classes'  => function_exists('whCardClasses') ? whCardClasses($r) : 'effect-none',
                'design'   => function_exists('whCardDesign') ? whCardDesign($r) : [],
                // Legacy database name: this is placement, not an endorsement.
                'featured' => (int) ($r['is_recommended'] ?? 0) === 1,
                'languages' => array_values(array_filter(array_map('trim', explode(',', (string) ($r['supported_languages'] ?? 'english'))))),
                'regions'   => (string) ($r['availability_regions'] ?? 'Global'),
                'status'   => $status,
                'status_until' => $releaseAt,
                'maintenance' => $maintenance,
                'openable' => $active && $status === 'active' && $url !== '',
                'url'      => $url,
                'features' => waizAppFeatureIcons($slug),
            ];
        }
        // The same order rule as the hub stage (Mini App Hub › Applications › Layout).
        if (function_exists('whCardSort') && function_exists('whCardLayout')) {
            $out = whCardSort($out, whCardLayout()['card_sort'],
                static fn(array $a): bool => !empty($a['featured']),
                static fn(array $a): bool => !empty($a['openable']),
                static fn(array $a): string => (string) $a['name']);
        }
        return $cache[$agentRef] = $out;
    }
}

if (!function_exists('waizPlatformStatus')) {
    /**
     * The "All systems operational" chip — derived, never decorative.
     *
     * A hard-coded green dot is a lie with a border radius, so this reports what
     * the app rows actually say and degrades to an honest unknown.
     */
    function waizPlatformStatus(array $apps): array
    {
        $live = 0; $down = [];
        foreach ($apps as $a) {
            if ($a['status'] === 'active')      { $live++; continue; }
            if ($a['status'] === 'maintenance') { $down[] = $a['name']; }
        }
        if ($live === 0)  return ['tone' => 'warn', 'key' => 'status.unavailable'];
        if ($down)        return ['tone' => 'warn', 'key' => 'status.partial', 'names' => implode(', ', $down)];
        return ['tone' => 'ok', 'key' => 'status.operational'];
    }
}

<?php
declare(strict_types=1);

/**
 * The payload every surface reads.
 *
 * index.php renders from this so the screen is complete with JavaScript
 * disabled, and api/bootstrap.php serves the same array as JSON so the client
 * can refresh without a reload. One builder, so the two can never disagree.
 */

/** Active apps in display order, each with its resolved deep link. */
function whActiveApps(int $telegramId = 0, bool $includeInactive = false): array
{
    require_once dirname(__DIR__, 2) . '/shared/maintenance.php';
    $rows = whRows('SELECT id, slug, name, tagline, bot_username, startapp, startapp_enabled, logo_url,
                           accent_hex, badge_label, card_effect, card_style, card_size, entrance_anim,
                           hover_effect, badge_style, is_recommended, sort_order, status, status_until
                      FROM wh_apps ' . ($includeInactive ? '' : 'WHERE is_active = 1') . '
                     ORDER BY sort_order ASC, id ASC');
    $out = [];
    foreach ($rows as $r) {
        $releaseAt = max(0, (int) ($r['status_until'] ?? 0));
        $storedStatus = (string) ($r['status'] ?? 'active');
        // A locked card with a completed countdown opens immediately. Persist
        // the transition opportunistically, but never depend on that write for
        // the current request: this still works on a read-only replica.
        if ($storedStatus !== 'active' && $releaseAt > 0 && $releaseAt <= time()) {
            $storedStatus = 'active';
            $releaseAt = 0;
            try {
                whDb()->prepare("UPDATE wh_apps SET status='active', status_until=0 WHERE id=? AND status<>'active' AND status_until>0 AND status_until<=?")
                      ->execute([(int) $r['id'], time()]);
                if (in_array((string) $r['slug'], explode(',', WAIZ_MAINTENANCE_APPS), true)) {
                    waizMaintenanceSet((string) $r['slug'], false);
                }
            } catch (Throwable $e) { error_log('Hub scheduled activation: ' . $e->getMessage()); }
        }
        $maintenance = waizMaintenancePublic((string)$r['slug']);
        $status = in_array((string)$r['slug'], explode(',', WAIZ_MAINTENANCE_APPS), true) && $storedStatus !== 'coming_soon'
            ? ($maintenance['active'] ? 'maintenance' : 'active') : $storedStatus;
        $out[] = [
            'id'       => (int) $r['id'],
            'slug'     => (string) $r['slug'],
            'name'     => (string) $r['name'],
            'tagline'  => $r['tagline'] !== null && $r['tagline'] !== '' ? (string) $r['tagline'] : null,
            'logo'     => whAssetUrl((string) $r['logo_url']),
            'accent'   => (string) $r['accent_hex'],
            'badge'    => $r['badge_label'] !== null && $r['badge_label'] !== '' ? (string) $r['badge_label'] : null,
            'effect'   => whCardPick('card_effect', $r['card_effect'] ?? ''),
            'design'   => whCardDesign($r),
            'featured' => (int) ($r['is_recommended'] ?? 0) === 1,
            'status'   => $status,
            'status_until' => $releaseAt,
            'launchable' => $status === 'active',
            'maintenance' => $maintenance,
            'deeplink' => whDeepLink($r, $telegramId),
        ];
    }
    return $out;
}

/**
 * At most two buttons reach the row; the rest go behind a More sheet so the
 * row height never grows (§12).
 */
function whActionButtons(): array
{
    $rows = whRows('SELECT label, icon_key, url, link_type, variant, sort_order
                      FROM wh_action_buttons WHERE is_active = 1
                     ORDER BY sort_order ASC, id ASC');
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'label'   => (string) $r['label'],
            'icon'    => (string) $r['icon_key'],
            'url'     => (string) $r['url'],
            'type'    => (string) $r['link_type'],
            'variant' => (string) $r['variant'],
        ];
    }
    return $out;
}

/**
 * The ticker tokens that carry a real figure instead of a typed one. Since 2026-10-21 every one of them is
 * money actually SENT to real players (shared/payout-transparency.php) — "{paid_total} paid out to members"
 * used to show what members HOLD (balances), which is not money anyone received.
 *
 *   {paid_total}       withdrawals sent to real players, every launched app, ever
 *   {paid_month}       withdrawals sent since the 1st of this month
 *   {paid_week}        withdrawals sent since Monday of this week
 *   {withdrawn_total}  same as {paid_total} (kept for lines written with it)
 */
const WH_TICKER_FIGURES = ['{paid_total}', '{paid_month}', '{paid_week}', '{withdrawn_total}'];

/** One figure token, in pesos. */
function whTickerFigure(string $token, array $rates): float
{
    switch ($token) {
        case '{paid_month}':
            return waizCrossAppPaidOut(waizEarnWindowStart('month'), array_keys(array_filter($rates, static fn(array $r): bool => !empty($r['live']))) ?: null);
        case '{paid_week}':
            return waizCrossAppPaidOut(waizEarnWindowStart('week'), array_keys(array_filter($rates, static fn(array $r): bool => !empty($r['live']))) ?: null);
        case '{paid_total}':
        case '{withdrawn_total}':
            $live = array_keys(array_filter($rates, static fn(array $r): bool => !empty($r['live'])));
            return waizCrossAppPaidOut(null, $live ?: null);
    }
    return 0.0;
}

/**
 * Every figure one ticker line needs, in pesos — or null when the line has to
 * stay hidden: a real figure that is zero ("₱0 paid out" helps nobody) or a
 * {peso} line with no amount typed.
 *
 * @return array{figures:array<string,float>, main:float}|null
 */
function whTickerResolve(string $template, ?float $typed, ?array $rates = null): ?array
{
    $rates ??= waizRegistryRates();
    $figures = [];
    $main = 0.0;
    // A typed amount ({peso}, e.g. "Earn up to ₱125,000 / month") is a claim with nothing behind it, so such a
    // line no longer shows anywhere (2026-10-21). Figures come only from records (the tokens below).
    if (str_contains($template, '{peso}')) return null;
    foreach (WH_TICKER_FIGURES as $token) {
        if (!str_contains($template, $token)) continue;
        $value = whTickerFigure($token, $rates);
        if ($value <= 0) return null;
        $figures[$token] = $value;
        $main = $value;
    }
    return ['figures' => $figures, 'main' => $main];
}

/**
 * The active ticker lines with every figure resolved — still in pesos, so each
 * surface shows them in its own visitor's currency: the hub through
 * whTickerLines(), the public page through waizPromoLines(). One source: the
 * operator edits a line once, in Dashboard → Mini App Hub → Ticker.
 *
 * @return list<array{template:string, figures:array<string,float>, main:float}>
 */
function whTickerItems(): array
{
    static $items = null;
    if ($items !== null) return $items;
    $items = [];
    $rates = waizRegistryRates();
    foreach (whRows('SELECT template, peso_value FROM wh_ticker_lines WHERE is_active = 1
                      ORDER BY sort_order ASC, id ASC') as $r) {
        $template = (string) $r['template'];
        $resolved = whTickerResolve($template, $r['peso_value'] !== null ? (float) $r['peso_value'] : null, $rates);
        if ($resolved !== null) $items[] = ['template' => $template] + $resolved;
    }
    return $items;
}

/**
 * The hub's ticker lines, finished: every figure in the visitor's own currency
 * ("₱399,522" in Manila, "$6,838" in New York — whMoneyLocal) and {app} filled.
 * {local} is kept for lines written before figures became local; it now adds
 * nothing, because the figure it used to follow is already in that currency.
 */
function whTickerLines(array $apps = []): array
{
    $appName = $apps[0]['name'] ?? 'Waiz Earn';
    $out = [];
    foreach (whTickerItems() as $item) {
        $vars = ['{app}' => $appName, '{local}' => ''];
        foreach ($item['figures'] as $token => $peso) $vars[$token] = whMoneyLocal($peso);
        // An emptied {local} would otherwise leave a double space mid-sentence.
        $text = trim(preg_replace('/\s{2,}/', ' ', strtr($item['template'], $vars)) ?? '');
        if ($text !== '') $out[] = ['text' => $text];
    }
    return $out;
}

/** Resolve a stored asset path to something the browser can request. */
function whAssetUrl(string $path): string
{
    $path = trim($path);
    if ($path === '') return '';
    if (preg_match('#^(https?:)?//#i', $path)) return $path;
    if (str_starts_with($path, '/')) return $path;
    $path = ltrim($path, './');
    // Images are served "immutable" for 30 days, so a logo replaced under the same name would keep showing the
    // old art in every browser and Telegram web view that saw it; the file's change time makes it a new URL.
    $file = dirname(__DIR__) . '/' . (string) strtok($path, '?#');
    $v = !str_contains($path, '?') && is_file($file) ? '?v=' . filemtime($file) : '';
    return rtrim(WH_BASE_PATH, '/') . '/' . $path . $v;
}

/** The whole screen, in one array. */
function whHubPayload(int $telegramId = 0, ?string $languageCode = null): array
{
    whEnsureSchema();
    $country = whDetectCountry($languageCode);
    $layout = whCardLayout();
    $apps = whCardSort(whActiveApps($telegramId), $layout['card_sort'],
        static fn(array $a): bool => !empty($a['featured']),
        static fn(array $a): bool => !empty($a['launchable']),
        static fn(array $a): string => (string) $a['name']);
    $railRows = max(1, min(6, whSettingInt('rail_rows', 3)));
    $period = whRailPeriod();

    return [
        'apps'     => $apps,
        'buttons'  => whActionButtons(),
        'ticker'   => whTickerLines($apps),
        'earners'  => whTopEarners($railRows, $period),
        'currency' => [
            'country'    => $country,
            'code'       => whSettingBool('show_local_currency', true) ? whCurrencyFor($country) : 'PHP',
            'symbol'     => waizCurrency(whSettingBool('show_local_currency', true) ? whCurrencyFor($country) : 'PHP')['symbol'],
            'show_local' => $country !== 'PH' && whSettingBool('show_local_currency', true),
        ],
        'settings' => [
            'rail_label'     => whRailDefaultLabel($period),
            'rail_week'      => waizEarnWeekLabel(),
            'rail_rows'      => $railRows,
            'rail_period'    => $period,
            'max_stage_apps' => max(1, min(6, whSettingInt('max_stage_apps', 6))),
            'hero_kicker'    => whSetting('hero_kicker', 'creator of the earning apps'),
            'layout'         => $layout,
        ],
        'disclaimer' => whSetting('disclaimer', ''),
    ];
}

/**
 * Inline SVG sprite for action buttons. Emoji and icon fonts are both excluded
 * by §12; these are the eight keys the admin picker offers.
 */
function whIconSprite(string $key): string
{
    $paths = [
        'send'   => '<path d="M22 2 11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>',
        'bolt'   => '<path d="M13 2 3 14h8l-1 8 10-12h-8z"/>',
        'users'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/>',
        'gift'   => '<path d="M20 12v10H4V12"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M12 7A3.5 3.5 0 1 1 8.5 3.5 3.5 3.5 0 0 1 12 7z"/>',
        'book'   => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'wallet' => '<path d="M20 12V8H6a2 2 0 0 1 0-4h12v4"/><path d="M4 6v12a2 2 0 0 0 2 2h14v-4"/><path d="M18 12a2 2 0 0 0 0 4h4v-4z"/>',
        'star'   => '<path d="m12 2 3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/>',
    ];
    $body = $paths[$key] ?? $paths['send'];
    return '<svg class="btn-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"'
         . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
}

/** The keys the dashboard's icon picker offers. */
function whIconKeys(): array
{
    return ['send', 'bolt', 'users', 'gift', 'book', 'shield', 'wallet', 'star'];
}

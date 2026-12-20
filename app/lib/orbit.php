<?php
declare(strict_types=1);
/**
 * Orbit Command (2026-11-04) — the hub's presentation layer for @waizearn_bot.
 *
 * Nothing here computes money or decides who sees what. The data comes from the functions the
 * Prism stage already used, unchanged:
 *   apps + launch links + referral   whActiveApps() via whHubPayload()   (wh_apps, whDeepLink)
 *   weekly earners                   whTopEarners()                      (shared/earned.php, same period/masking)
 *   platform payouts                 waizCrossAppPaidOut()               (withdrawals actually SENT, every live app)
 *   community button                 whActionButtons()                   (Dashboard → Mini App Hub → Buttons)
 *   creators                         the Promoters bot the Prism header linked to
 * This file maps that data onto the three-app console and holds the design settings the dashboard
 * manages (Dashboard → Mini App Hub → Orbit design). hub_design = 'prism' brings the previous stage back.
 */

const WH_ORBIT_VER = 'v1';
/** Registry slug => console id, in the brief's fixed tab order. */
const WH_ORBIT_WORLDS = ['tracearn' => 'tracearn', 'slumberloot' => 'slumberloot', 'fusearn' => 'fusearn'];
const WH_ORBIT_SLOTS = ['learnify' => 'learnify', 'paldearn' => 'pald-earn', 'hearnify' => 'hearnify'] + WH_ORBIT_WORLDS;

function whOrbitDefaults(): array
{
    return [
        'hub_design'         => 'orbit',
        'orbit_title_1'      => 'Choose your',
        'orbit_title_2'      => 'next move.',
        'orbit_default_app'  => 'paldearn',
        'orbit_sub_learnify' => 'Quizzes & lessons',
        'orbit_sub_paldearn' => 'Games & missions',
        'orbit_sub_hearnify' => 'Music & rhythm',
        'orbit_sub_tracearn' => 'Clues & mysteries',
        'orbit_sub_slumberloot' => 'Dreams & treasure',
        'orbit_sub_fusearn' => 'Fusion & energy',
        'orbit_cta'          => 'Open app',
        'orbit_effects'      => 'full',  // Auto adapts to reduced motion, low memory and data saving.
        'orbit_show_payouts' => '1',
        'orbit_creators_url' => 'https://t.me/waizearnpromoters_bot?startapp=hub',
        'orbit_help_url'     => 'https://waizearn.com/help.php',
    ];
}

/** The keys the dashboard may save, with their rule. */
function whOrbitRules(): array
{
    return [
        'hub_design'         => ['choice', ['orbit', 'prism']],
        'orbit_title_1'      => ['text', 28],
        'orbit_title_2'      => ['text', 28],
        'orbit_default_app'  => ['choice', array_keys(WH_ORBIT_SLOTS)],
        'orbit_sub_learnify' => ['text', 40],
        'orbit_sub_paldearn' => ['text', 40],
        'orbit_sub_hearnify' => ['text', 40],
        'orbit_sub_tracearn' => ['text', 40],
        'orbit_sub_slumberloot' => ['text', 40],
        'orbit_sub_fusearn' => ['text', 40],
        'orbit_cta'          => ['text', 18],
        'orbit_effects'      => ['choice', ['full', 'reduced', 'off']],
        'orbit_show_payouts' => ['choice', ['1', '0']],
        'orbit_creators_url' => ['url', 300],
        'orbit_help_url'     => ['url', 300],
    ];
}

/** One value, validated; null when it is not acceptable (the default then applies). */
function whOrbitClean(string $key, string $value): ?string
{
    $rule = whOrbitRules()[$key] ?? null;
    if (!$rule) return null;
    $value = trim($value);
    if ($rule[0] === 'choice') return in_array($value, $rule[1], true) ? $value : null;
    if ($rule[0] === 'text') {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');
        return $value === '' ? null : mb_substr($value, 0, (int) $rule[1]);
    }
    // URLs: Telegram links and the Waiz Earn site only — the hub never sends anyone elsewhere.
    if ($value === '' || mb_strlen($value) > (int) $rule[1]) return null;
    return preg_match('#^https://(t\.me|telegram\.me|waizearn\.com|www\.waizearn\.com)/[^\s"\'<>]*$#i', $value) ? $value : null;
}

/** Saved design settings over the defaults; in the dashboard preview, unsaved values over both. */
function whOrbitSettings(array $preview = []): array
{
    $out = whOrbitDefaults();
    foreach (array_keys($out) as $key) {
        $saved = whSetting($key, '');
        if ($saved !== '' && ($v = whOrbitClean($key, $saved)) !== null) $out[$key] = $v;
        if (array_key_exists($key, $preview) && ($v = whOrbitClean($key, (string) $preview[$key])) !== null) $out[$key] = $v;
    }
    return $out;
}

function whOrbitAsset(string $rel): string
{
    $file = dirname(__DIR__) . '/assets/orbit/' . WH_ORBIT_VER . '/' . $rel;
    return rtrim(WH_BASE_PATH, '/') . '/assets/orbit/' . WH_ORBIT_VER . '/' . $rel . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Share responsive artwork with the public chooser, including in subfolder installs. */
function whOrbitWorldAsset(string $rel): string
{
    $path = '/assets/waiz/img/' . $rel;
    $file = dirname(__DIR__, 2) . $path;
    return rtrim(dirname(rtrim(WH_BASE_PATH, '/')), '/\\') . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function whOrbitWorldMark(string $slug, int $size = 384): string
{
    if (!isset(WH_ORBIT_WORLDS[$slug])) return '';
    return whOrbitWorldAsset($slug === 'fusearn' ? 'brand/fusearn.svg' : "brand/{$slug}-{$size}.webp");
}

function whOrbitTabIcon(string $slug): string
{
    if (isset(WH_ORBIT_WORLDS[$slug])) return whOrbitWorldMark($slug, 96);
    return in_array($slug, ['learnify', 'paldearn', 'hearnify'], true) ? whOrbitAsset('brand/tab-' . $slug . '.webp') : '';
}

/**
 * The console apps in tab order, built from registry rows: one object per app holds everything the tab, the
 * card and the launch button need, so a selection can never pair one app's title with another's link.
 */
function whOrbitApps(array $apps, array $s): array
{
    $bySlug = [];
    foreach ($apps as $a) $bySlug[(string) ($a['slug'] ?? '')] = $a;
    // The registry has called Learnify 'waizearn' on older rows.
    if (!isset($bySlug['learnify']) && isset($bySlug['waizearn'])) $bySlug['learnify'] = $bySlug['waizearn'];
    $art = ['learnify' => 'learnify', 'paldearn' => 'pald-earn', 'hearnify' => 'hearnify'];
    $logo = ['learnify' => 'brand/learnify-logo.webp', 'paldearn' => 'brand/pald-earn-symbol.webp', 'hearnify' => 'brand/hearnify-logo.webp'];
    $out = [];
    foreach (WH_ORBIT_SLOTS as $slug => $id) {
        $a = $bySlug[$slug] ?? null;
        if (!$a) continue;
        $status = (string) ($a['status'] ?? 'active');
        $k = $art[$slug] ?? $slug;
        $shared = isset(WH_ORBIT_WORLDS[$slug]);
        $bg = static fn(int $w): string => $shared ? whOrbitWorldAsset("scenes/{$slug}-{$w}.webp") : whOrbitAsset("bg/{$k}-space-{$w}.webp");
        $card = static fn(int $w): string => $shared ? whOrbitWorldAsset("cards/{$slug}-wide-{$w}.webp") : whOrbitAsset("cards/{$k}-card-{$w}.webp");
        $out[] = [
            'id'        => $id,
            'slug'      => (string) $a['slug'],
            'name'      => (string) $a['name'],
            'sub'       => (string) $s['orbit_sub_' . $slug],
            'url'       => (string) ($a['deeplink'] ?? ''),
            'live'      => !empty($a['launchable']) && (string) ($a['deeplink'] ?? '') !== '',
            'status'    => $status,
            'until'     => (int) ($a['status_until'] ?? 0),
            'badge'     => (string) ($a['badge'] ?? ''),
            'bg'        => [640 => $bg(640), 960 => $bg(960), 1600 => $bg(1600)],
            'card'      => [720 => $card(720), 1280 => $card(1280)],
            'logo'      => $shared ? whOrbitWorldMark($slug) : whOrbitAsset($logo[$slug]),
            'tab'       => whOrbitTabIcon($slug),
        ];
    }
    return $out;
}

/** Additional registry apps without dedicated artwork stay in the menu sheet. */
function whOrbitExtraApps(array $apps): array
{
    $out = [];
    foreach ($apps as $a) {
        $slug = (string) ($a['slug'] ?? '');
        if (isset(WH_ORBIT_SLOTS[$slug]) || $slug === 'waizearn') continue;
        $out[] = $a;
    }
    return $out;
}

/** The console's initial tab: a valid deep-link choice (?app=), then the dashboard default, then the first app. */
function whOrbitInitial(array $orbitApps, array $s, string $requested = ''): string
{
    $ids = array_column($orbitApps, 'id');
    $map = WH_ORBIT_SLOTS + ['pald-earn' => 'pald-earn'];
    $want = $map[strtolower(trim($requested))] ?? '';
    if ($want !== '' && in_array($want, $ids, true)) return $want;
    $def = $map[$s['orbit_default_app']] ?? 'pald-earn';
    if (in_array($def, $ids, true)) return $def;
    return $ids[0] ?? '';
}

/**
 * The platform payouts figure: withdrawals actually sent to real players by every live app, ever
 * (shared/payout-transparency.php — the same definition as the ticker's {paid_total}). Shown in the visitor's
 * money. Null when the records cannot be read, so the page can say so instead of showing zero.
 */
function whOrbitPayouts(): ?array
{
    try {
        if (!function_exists('waizCrossAppPaidOut') || !function_exists('waizRegistryRates')) return null;
        $live = array_keys(array_filter(waizRegistryRates(), static fn(array $r): bool => !empty($r['live'])));
        $php = (float) waizCrossAppPaidOut(null, $live ?: null);
        if (!is_finite($php) || $php < 0) return null;
        $cur = whSettingBool('show_local_currency', true) ? whCurrencyFor(whDetectCountry()) : 'PHP';
        $d = waizMoneyDisplay($php, 'PHP', $cur);
        return ['php' => round($php, 2), 'amount' => (float) $d['amount'], 'currency' => (string) $d['currency'], 'label' => (string) $d['label']];
    } catch (Throwable $e) {
        error_log('Orbit payouts: ' . $e->getMessage());
        return null;
    }
}

/** An icon from the handoff set, inlined (no request, colour from CSS). Decorative: aria-hidden. */
function whOrbitIcon(string $name, string $class = 'oc-ic'): string
{
    static $cache = [];
    if (!isset($cache[$name])) {
        $file = dirname(__DIR__) . '/assets/orbit/' . WH_ORBIT_VER . '/icons/' . basename($name) . '.svg';
        $svg = is_file($file) ? (string) file_get_contents($file) : '';
        if (!preg_match('#<svg[^>]*>(.*)</svg>#s', $svg, $m)) { $cache[$name] = ''; }
        else $cache[$name] = $m[1];
    }
    return '<svg class="' . whEsc($class) . '" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $cache[$name] . '</svg>';
}

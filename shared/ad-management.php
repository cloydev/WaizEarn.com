<?php
declare(strict_types=1);

/** Shared ad-network configuration for every Waiz mini app. */
function waizAdApps(): array
{
    return [
        'learnify' => ['label' => 'Learnify', 'path' => '/learnify', 'monetag_postback' => '/learnify/monetag_postback.php'],
        'hearnify' => ['label' => 'Hearnify', 'path' => '/hearnify', 'monetag_postback' => '/hearnify/api/monetag_postback.php'],
        'paldearn' => ['label' => 'PaldEarn', 'path' => '/paldearn', 'monetag_postback' => '/paldearn/api/monetag-postback.php'],
        'tracearn' => ['label' => 'Tracearn', 'path' => '/tracearn', 'monetag_postback' => '/monetag_postback.php?app=tracearn&'],
        // Promoters shows no ads (rebuilt 2026-11-19): its agents earn from the ads their invited friends watch here.
    ];
}

/* The five RichAds widget IDs used to live only as JS literals in
   learnify/index.php and as a hardcoded sentence on the dashboard page, so an
   operator who re-provisioned the RichAds account could neither correct them
   nor see what the account was actually serving. They are settings now.
   RichAds is enabled only for the apps with provisioned widgets (Learnify and
   Hearnify); every other slug is still forced off. */
function waizRichAdsFormatKeys(): array
{
    return ['push' => 'Push style', 'embedded' => 'Embedded banner', 'interstitial' => 'Interstitial mixed', 'video' => 'Interstitial video', 'playable' => 'Playable'];
}

function waizRichAdsApps(): array
{
    return ['learnify', 'hearnify'];
}

/** Apps that can serve AdsGram rewarded video (2026-10-23: Hearnify joins once its own block ID is entered). */
function waizAdsgramApps(): array
{
    return ['learnify', 'hearnify'];
}

/** The AdsGram Rewarded blocks an app may play (block 1, then block 2 when set) — what every proof and callback accepts. */
function waizAdsgramBlocks(string $app): array
{
    try { return array_values((array) (waizAdSettings($app)['adsgram_blocks'] ?? [])); } catch (Throwable $e) { return []; }
}

function waizRichAdsEmbeddedSelector(string $app): string
{
    return ['learnify' => '#learnify-richads-banner', 'hearnify' => '#hearnify-richads-banner'][$app] ?? '';
}

function waizRichAdsDefaults(string $app = 'learnify'): array
{
    $formats = ['push' => '', 'embedded' => '', 'interstitial' => '', 'video' => '', 'playable' => ''];
    if ($app === 'learnify') $formats = ['push' => '407508', 'embedded' => '407509', 'interstitial' => '407510', 'video' => '407511', 'playable' => '407512'];
    if ($app === 'hearnify') $formats = ['push' => '407580', 'embedded' => '407581', 'interstitial' => '407582', 'video' => '407583', 'playable' => '407584'];
    return ['pub_id' => '1023149', 'app_id' => $app === 'hearnify' ? '8928' : '8921', 'formats' => $formats];
}

/**
 * The RichAds app id an app must use (2026-10-04). Each app has its own id in
 * the RichAds panel — Learnify 8921, Hearnify 8928 (pub 1023149). Live
 * Hearnify carried Learnify's 8921, so every Hearnify impression would have
 * counted for the wrong app. A saved id that belongs to ANOTHER app is never
 * used; anything else an operator typed is.
 */
function waizRichAdsAppId(string $app, ?string $saved = null): string
{
    $own = waizRichAdsDefaults($app)['app_id'];
    $saved = trim((string) $saved);
    if ($saved === '') return $own;
    foreach (waizRichAdsApps() as $other) {
        if ($other !== $app && $saved === waizRichAdsDefaults($other)['app_id']) return $own;
    }
    return $saved;
}

function waizEnsureAdManagementSchema(?PDO $db = null): void
{
    static $done = false;
    if ($done) return;
    $db = $db ?: getDB();
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_ad_network_settings (
        app_slug VARCHAR(24) NOT NULL,
        ads_enabled TINYINT(1) NOT NULL DEFAULT 1,
        monetag_enabled TINYINT(1) NOT NULL DEFAULT 1,
        monetag_zone VARCHAR(32) NOT NULL DEFAULT '',
        cooldown_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 90,
        priority_order VARCHAR(80) NOT NULL DEFAULT 'monetag',
        richads_enabled TINYINT(1) NOT NULL DEFAULT 0,
        richads_pub_id VARCHAR(16) NOT NULL DEFAULT '',
        richads_app_id VARCHAR(16) NOT NULL DEFAULT '',
        richads_formats VARCHAR(255) NOT NULL DEFAULT '',
        richads_status TEXT NULL,
        richads_status_at DATETIME NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (app_slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Every existing install predates the RichAds columns, and MySQL 5.7 has no
    // ADD COLUMN IF NOT EXISTS. Read the columns once and ALTER only what is
    // missing (it used to fire ~20 failing ALTERs per process).
    $have = [];
    try {
        $have = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_ad_network_settings'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {}
    $added = [];
    foreach ([
        'adsgram_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'adsgram_block_id' => "VARCHAR(32) NOT NULL DEFAULT ''",
        // 2026-11-20 (owner): a second AdsGram Rewarded block; AdsGram videos alternate block 1 / block 2.
        'adsgram_block_id2' => "VARCHAR(32) NOT NULL DEFAULT ''",
        'adsgram_secret' => "VARCHAR(64) NOT NULL DEFAULT ''",
        'adsgram_setup_rev' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'monetag_popup_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        // 2026-10-07. Monetag's postback secret, made in Ad Management (the host
        // has no place for an environment variable), and when a postback
        // carrying it last arrived — popup visits switch on only after that.
        'postback_secret' => "VARCHAR(64) NOT NULL DEFAULT ''",
        'postback_secured_at' => 'DATETIME NULL',
        // 2026-10-07. Never make a player wait for an ad: when the pace says
        // "too soon", activity steps go ahead without one (waizAdNeverWaits).
        'no_wait' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'richads_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'richads_pub_id' => "VARCHAR(16) NOT NULL DEFAULT ''",
        'richads_app_id' => "VARCHAR(16) NOT NULL DEFAULT ''",
        'richads_formats' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'richads_status' => 'TEXT NULL',
        'richads_status_at' => 'DATETIME NULL',
        'richads_debug' => 'TINYINT(1) NOT NULL DEFAULT 0',
        // Legacy shared-pacing settings. The app no longer applies a shared
        // cooldown or cap; each reward button enforces its own limit instead.
        'pace_gap' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 15',
        'pace_step' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 10',
        'pace_max_10m' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 6',
        'pace_max_hour' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 24',
        // Legacy per-player daily ceiling; kept for schema compatibility and
        // forced off below. Each reward button owns its own limit/cooldown.
        'pace_max_day' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0',
        'valued_only' => 'TINYINT(1) NOT NULL DEFAULT 1',
        // 2026-10-02. A player who WATCHED an ad that Monetag later scored
        // non_valued got nothing ("reward not received"). Up to this many such
        // views per player per Manila day still pay; past it the valued-only
        // rule applies again, so a farm of filtered views cannot be cashed.
        'nonvalued_grace' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 6',
        // 2026-11-06. The most rewarded ads ONE player may complete in this app
        // per Manila day (operator: 200 for each app). 0 = no limit. Each app
        // counts its own completed ads and checks waizAdUserDayCap() before it
        // issues a NEW ad. A new column arrives holding 200 on every row.
        'user_day_cap' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 120',
        // Which one-time integration repairs a row has had (2026-10-04).
        'integration_rev' => 'INT UNSIGNED NOT NULL DEFAULT 0',
    ] as $col => $type) {
        if ($have && in_array($col, $have, true)) continue;
        try { $db->exec("ALTER TABLE waiz_ad_network_settings ADD COLUMN {$col} {$type}"); $added[] = $col; } catch (Throwable $e) {}
    }
    $seed = $db->prepare("INSERT IGNORE INTO waiz_ad_network_settings
        (app_slug,monetag_zone,cooldown_seconds) VALUES (?,?,?)");
    $defaults = [
        'learnify' => ['11625724',90], 'hearnify' => ['11623093',120],
        'paldearn' => ['11249225',120], 'tracearn' => ['11790370',120],
    ];
    foreach ($defaults as $slug => $v) $seed->execute(array_merge([$slug], $v));
    // Seed once; reopening an app must never undo a dashboard OFF switch.
    $db->exec("UPDATE waiz_ad_network_settings SET adsgram_enabled=1, adsgram_block_id='55291'
                WHERE app_slug='learnify' AND adsgram_block_id=''");
    foreach (['learnify', 'hearnify'] as $adsgramApp) {
        $db->prepare('UPDATE waiz_ad_network_settings SET adsgram_secret=? WHERE app_slug=? AND adsgram_secret=\'\'')
           ->execute([bin2hex(random_bytes(32)), $adsgramApp]);
    }
    /* OnClickA was removed on 2026-10-07 (its inventory answered HTTP 403 in
       Telegram, so it never served). Its old columns may still exist on a
       database; nothing reads them. */
    if (in_array('monetag_popup_enabled', $added, true)) $db->exec("UPDATE waiz_ad_network_settings SET monetag_popup_enabled=1 WHERE app_slug IN ('learnify','hearnify')");
    // Prepare each app's callback capability once. Opening the first popup
    // must not depend on a previous popup callback; rewards still require it.
    foreach (['learnify', 'hearnify'] as $popupApp) {
        $db->prepare("UPDATE waiz_ad_network_settings SET postback_secret=? WHERE app_slug=? AND postback_secret=''")
           ->execute([bin2hex(random_bytes(24)), $popupApp]);
    }
    // Do not restore legacy values from waiz_reward_settings: Learnify has no
    // shared daily cap. Keep this compatibility column at zero on every request.
    try {
        $db->exec("UPDATE waiz_ad_network_settings SET pace_max_day = 0, updated_at = NOW()
                   WHERE app_slug = 'learnify' AND pace_max_day <> 0");
    } catch (Throwable $e) { error_log('Learnify daily ceiling reset: ' . $e->getMessage()); }
    // Tracearn's rewarded zone arrived 2026-09-25 (show_11790370). Its row was
    // seeded with an empty zone; fill that exact empty state once, never an edit.
    $db->exec("UPDATE waiz_ad_network_settings SET monetag_zone='11790370' WHERE app_slug='tracearn' AND monetag_zone=''");
    // INSERT IGNORE cannot seed a column onto a row that already exists, and the
    // learnify row always does. Guarding on an empty publisher id makes this a
    // one-time backfill that never overwrites what an operator typed.
    foreach (waizRichAdsApps() as $richApp) {
        $rich = waizRichAdsDefaults($richApp);
        $db->prepare("UPDATE waiz_ad_network_settings SET richads_enabled=1,richads_pub_id=?,richads_app_id=?,richads_formats=?
            WHERE app_slug=? AND richads_pub_id=''")
           ->execute([$rich['pub_id'], $rich['app_id'], json_encode($rich['formats'], JSON_UNESCAPED_SLASHES), $richApp]);
        // Earlier Hearnify builds knew the app id but shipped empty widget ids.
        // Backfill that exact empty state without overwriting operator edits.
        $read = $db->prepare('SELECT richads_formats FROM waiz_ad_network_settings WHERE app_slug=?');
        $read->execute([$richApp]);
        $saved = json_decode((string) $read->fetchColumn(), true);
        if (!is_array($saved) || !array_filter($saved, static fn($v) => trim((string)$v) !== '')) {
            $db->prepare('UPDATE waiz_ad_network_settings SET richads_formats=? WHERE app_slug=?')
               ->execute([json_encode($rich['formats'], JSON_UNESCAPED_SLASHES), $richApp]);
        }
    }
    /* 2026-10-04 — RichAds as RichAds integrates it, ONCE per app row: its own
       app id (Hearnify held Learnify's 8921) and publisher id, and RichAds
       switched on (live Learnify had it off: no RichAds at all). RichAds'
       automatic display is never blocked any more (2026-10-05): their snippet
       is "load tg-ob.js + initialize" and push-style / interstitial ads then
       show by RichAds' own schedule. After this, Ad Management decides. */
    try {
        foreach (waizRichAdsApps() as $richApp) {
            $rich = waizRichAdsDefaults($richApp);
            $q = $db->prepare('SELECT richads_app_id, richads_pub_id, integration_rev FROM waiz_ad_network_settings WHERE app_slug = ?');
            $q->execute([$richApp]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row || (int) $row['integration_rev'] >= 20261005) continue;
            $db->prepare('UPDATE waiz_ad_network_settings SET richads_app_id = ?, richads_pub_id = ?, richads_enabled = 1,
                                 integration_rev = 20261005, updated_at = NOW() WHERE app_slug = ?')
               ->execute([waizRichAdsAppId($richApp, (string) $row['richads_app_id']), (string) ($row['richads_pub_id'] ?: $rich['pub_id']), $richApp]);
        }
    } catch (Throwable $e) { error_log('RichAds integration repair: ' . $e->getMessage()); }
    /* 2026-10-21 — legacy default for Learnify's AdsGram Rewarded block. Only
       populate an empty slot: an ID already saved in Ad Management is operator
       configuration and must survive setup repairs. */
    try {
        $q = $db->query("SELECT adsgram_setup_rev FROM waiz_ad_network_settings WHERE app_slug = 'learnify'");
        $rev = $q ? $q->fetchColumn() : false;
        if ($rev !== false && (int) $rev < 1) {
            $db->exec("UPDATE waiz_ad_network_settings SET adsgram_block_id = IF(adsgram_block_id = '', '55291', adsgram_block_id), adsgram_enabled = 1,
                                ads_enabled = 1, adsgram_setup_rev = 1,
                                integration_rev = GREATEST(integration_rev, 20261021), updated_at = NOW()
                      WHERE app_slug = 'learnify'");
        }
    } catch (Throwable $e) { error_log('AdsGram 55291 repair: ' . $e->getMessage()); }
    /* 2026-11-16 — legacy default for Hearnify's approved Reward video block.
       Only populate an empty slot so an ID already saved in Ad Management is
       preserved across setup repairs. */
    try {
        $q = $db->query("SELECT adsgram_setup_rev FROM waiz_ad_network_settings WHERE app_slug = 'hearnify'");
        $rev = $q ? $q->fetchColumn() : false;
        if ($rev !== false && (int) $rev < 2) {
            $db->exec("UPDATE waiz_ad_network_settings SET adsgram_block_id = IF(adsgram_block_id = '', '59763', adsgram_block_id), adsgram_enabled = 1,
                                monetag_enabled = 1, monetag_zone = IF(monetag_zone = '', '11623093', monetag_zone),
                                ads_enabled = 1, adsgram_setup_rev = 2,
                                integration_rev = GREATEST(integration_rev, 20261116), updated_at = NOW()
                      WHERE app_slug = 'hearnify'");
        }
    } catch (Throwable $e) { error_log('Hearnify AdsGram 59763 repair: ' . $e->getMessage()); }
    /* 2026-11-20 (owner) — the second AdsGram Rewarded block of each app: Learnify 60820, Hearnify 60821 (AdsGram
       videos alternate block 1 / block 2). The same one-time step switches off Monetag's popup "bonus task": sponsor
       tasks are AdsGram Task blocks only (owner: "remove that task ads of monetag in our apps"). Later operator edits
       in Ad Management stay in control. */
    try {
        $rq = $db->prepare('SELECT adsgram_setup_rev FROM waiz_ad_network_settings WHERE app_slug = ?');
        foreach (['learnify' => '60820', 'hearnify' => '60821'] as $slug2 => $block2) {
            $rq->execute([$slug2]);
            $rev = $rq->fetchColumn();
            if ($rev !== false && (int) $rev < 3) {
                $db->prepare("UPDATE waiz_ad_network_settings SET adsgram_block_id2 = IF(adsgram_block_id2 = '', ?, adsgram_block_id2),
                                     monetag_popup_enabled = 0, adsgram_setup_rev = 3, updated_at = NOW() WHERE app_slug = ?")
                   ->execute([$block2, $slug2]);
            }
        }
    } catch (Throwable $e) { error_log('AdsGram second block repair: ' . $e->getMessage()); }
    /* Economy v4 (owner, 2026-12-08: "user daily watched ads … limited because our income daily is only 1000 ads = $0.1
       because of auto run and everything that make user spam the ads … do not change the each button with ads cooldown"):
       the per-player daily ad limit of each app becomes at most 120 (0 = no limit becomes 120). Once per row
       (integration_rev 20261208); a value saved in Ad Management afterwards is kept as set. No cooldown changes. */
    try {
        $db->exec("UPDATE waiz_ad_network_settings SET user_day_cap = IF(user_day_cap = 0 OR user_day_cap > 120, 120, user_day_cap),
                          integration_rev = GREATEST(integration_rev, 20261208), updated_at = NOW()
                    WHERE integration_rev < 20261208");
    } catch (Throwable $e) { error_log('Economy v4 daily ad limit: ' . $e->getMessage()); }
    $done = true;
}

function waizRichAdsFormats(array $row, string $app = 'learnify'): array
{
    $out = waizRichAdsDefaults($app)['formats'];
    $saved = json_decode((string)($row['richads_formats'] ?? ''), true);
    if (is_array($saved)) foreach ($out as $k => $_) if (isset($saved[$k])) $out[$k] = (string)preg_replace('/[^0-9]/', '', (string)$saved[$k]);
    return $out;
}

/* Where the settings table lives: the MAIN database. Learnify and the
   dashboard reach it through getDB(). Hearnify has no getDB(), so every
   switch in Ad Management silently did nothing there — it always ran the
   shipped defaults. An app without getDB() registers its own reader here
   (hearnify/bootstrap.php does), exactly like waizMaintenanceHubDb(). */
function waizAdSettingsDb(?callable $resolver = null): ?PDO
{
    static $reader = null;
    if ($resolver !== null) { $reader = $resolver; return null; }
    if ($reader !== null) {
        try { $db = $reader(); if ($db instanceof PDO) return $db; } catch (Throwable $e) { error_log('waizAdSettingsDb: ' . $e->getMessage()); }
    }
    if (function_exists('getDB')) return getDB();
    // Tracearn (and any app without getDB) opens the main database through the
    // one shared opener rather than silently running on shipped defaults.
    require_once __DIR__ . '/app-dbs.php';
    return function_exists('waizMainPdo') ? waizMainPdo() : null;
}

function waizAdSettings(?string $app = null, bool $fresh = false): array
{
    static $cache = null;
    if ($cache === null || $fresh) {
        $db = waizAdSettingsDb();
        if (!$db) throw new RuntimeException('Ad settings database is not reachable from this app.');
        waizEnsureAdManagementSchema($db);
        $cache = [];
        foreach ($db->query('SELECT * FROM waiz_ad_network_settings')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $slug = (string)$row['app_slug'];
            $rich = waizRichAdsDefaults($slug);
            $row['ads_enabled'] = (bool)$row['ads_enabled'];
            $row['monetag_enabled'] = (bool)$row['monetag_enabled'];
            $row['adsgram_enabled'] = in_array($slug, waizAdsgramApps(), true) && !empty($row['adsgram_enabled']);
            $row['adsgram_block_id'] = in_array($slug, waizAdsgramApps(), true) ? (string) ($row['adsgram_block_id'] ?? '') : '';
            $row['adsgram_block_id2'] = in_array($slug, waizAdsgramApps(), true) ? (string) ($row['adsgram_block_id2'] ?? '') : '';
            // Every Rewarded block this app may play (block 1 first). Proof checks and reward callbacks accept each.
            $row['adsgram_blocks'] = array_values(array_unique(array_filter([$row['adsgram_block_id'], $row['adsgram_block_id2']],
                static fn($b) => (bool) preg_match('/^[1-9][0-9]{0,11}$/D', (string) $b))));
            $row['monetag_popup_enabled'] = in_array($slug, ['learnify', 'hearnify'], true) && !empty($row['monetag_popup_enabled']);
            $row['postback_secret'] = (string) ($row['postback_secret'] ?? '');
            $row['postback_secured_at'] = (string) ($row['postback_secured_at'] ?? '');
            $row['no_wait'] = !array_key_exists('no_wait', $row) || !empty($row['no_wait']);
            $row['cooldown_seconds'] = (int)$row['cooldown_seconds'];
            // Who serves first: Monetag with RichAds as its backup, or the two
            // alternating. Stored in the old priority_order column.
            $row['rotation'] = (string) ($row['priority_order'] ?? '') === 'alternate' ? 'alternate' : 'backup';
            $row['priority'] = $row['rotation'] === 'alternate' ? ['monetag', 'richads'] : ['monetag'];
            // A row edited straight in SQL still cannot switch RichAds on for
            // an app that has no provisioned RichAds resource.
            $richAllowed = in_array($slug, waizRichAdsApps(), true);
            $row['richads_enabled'] = $richAllowed && !empty($row['richads_enabled']);
            $row['richads_pub_id'] = (string)($row['richads_pub_id'] ?? '') ?: ($richAllowed ? $rich['pub_id'] : '');
            $row['richads_app_id'] = (string)($row['richads_app_id'] ?? '') ?: ($richAllowed ? $rich['app_id'] : '');
            $row['richads_formats'] = waizRichAdsFormats($row, $slug);
            $row['richads_debug'] = !empty($row['richads_debug']);
            $row['pace'] = waizAdPacePolicyFromRow($row);
            $row['valued_only'] = !array_key_exists('valued_only', $row) || !empty($row['valued_only']);
            $row['nonvalued_grace'] = max(0, min(100, (int) ($row['nonvalued_grace'] ?? 6)));
            $row['user_day_cap'] = max(0, min(5000, (int) ($row['user_day_cap'] ?? 120)));
            $status = json_decode((string)($row['richads_status'] ?? ''), true);
            $row['richads_status'] = is_array($status) ? $status : [];
            $row['richads_status_at'] = (string)($row['richads_status_at'] ?? '');
            $cache[$slug] = $row;
        }
    }
    return $app === null ? $cache : ($cache[$app] ?? []);
}

function waizSaveAdSettings(string $app, array $in): array
{
    if (!isset(waizAdApps()[$app])) throw new InvalidArgumentException('Unknown application.');
    $adsgramApp = in_array($app, waizAdsgramApps(), true);
    if (!$adsgramApp && (array_key_exists('adsgram_enabled', $in) || array_key_exists('adsgram_block_id', $in) || array_key_exists('adsgram_block_id2', $in))) {
        throw new InvalidArgumentException('Adsgram is available only in Learnify and Hearnify.');
    }
    $digits = static fn($v, int $max = 32): string => mb_substr(preg_replace('/[^0-9]/', '', trim((string)$v)), 0, $max);
    $db=getDB(); waizEnsureAdManagementSchema($db);
    if ($adsgramApp && array_key_exists('adsgram_enabled', $in)) {
        $db->prepare("UPDATE waiz_ad_network_settings SET adsgram_enabled=? WHERE app_slug=?")
           ->execute([!empty($in['adsgram_enabled']) ? 1 : 0, $app]);
    }
    // The block ID from partner.adsgram.ai ("Copy BlockID") — this app's platform's own Reward block. Hearnify may
    // leave it empty (no AdsGram); Learnify always has one.
    if ($adsgramApp && array_key_exists('adsgram_block_id', $in)) {
        $block = trim((string) $in['adsgram_block_id']);
        if (!preg_match('/^[1-9][0-9]{0,11}$/D', $block) && !($app === 'hearnify' && $block === '')) {
            throw new InvalidArgumentException('Enter the Adsgram block ID — digits only, from "Copy BlockID" in partner.adsgram.ai (not the bot ID).');
        }
        $db->prepare("UPDATE waiz_ad_network_settings SET adsgram_block_id=? WHERE app_slug=?")->execute([$block, $app]);
    }
    if ($adsgramApp && array_key_exists('adsgram_block_id2', $in)) {
        $block2 = trim((string) $in['adsgram_block_id2']);
        if ($block2 !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $block2)) {
            throw new InvalidArgumentException('Enter the second Adsgram block ID — digits only, or leave it empty.');
        }
        $db->prepare("UPDATE waiz_ad_network_settings SET adsgram_block_id2=? WHERE app_slug=?")->execute([$block2, $app]);
    }
    $db->prepare('UPDATE waiz_ad_network_settings SET ads_enabled=?,monetag_enabled=?,monetag_zone=?,updated_at=NOW() WHERE app_slug=?')
       ->execute([!empty($in['ads_enabled'])?1:0, !empty($in['monetag_enabled'])?1:0, $digits($in['monetag_zone']??''), $app]);
    // Only fields the form sent, so an older dashboard tab cannot reset them.
    if (array_key_exists('rotation', $in)) {
        $db->prepare('UPDATE waiz_ad_network_settings SET priority_order=? WHERE app_slug=?')->execute([(string) $in['rotation'] === 'alternate' ? 'alternate' : 'monetag', $app]);
    }
    if (array_key_exists('no_wait', $in)) {
        $db->prepare('UPDATE waiz_ad_network_settings SET no_wait=? WHERE app_slug=?')->execute([!empty($in['no_wait']) ? 1 : 0, $app]);
    }
    if (in_array($app, ['learnify', 'hearnify'], true) && array_key_exists('monetag_popup_enabled', $in)) {
        $db->prepare('UPDATE waiz_ad_network_settings SET monetag_popup_enabled=? WHERE app_slug=?')->execute([!empty($in['monetag_popup_enabled']) ? 1 : 0, $app]);
    }
    // Shared ad pacing/caps are retired; button-specific reward limits remain
    // in their respective features. Keep the legacy daily field disabled.
    $db->prepare('UPDATE waiz_ad_network_settings SET pace_max_day=0 WHERE app_slug=?')->execute([$app]);
    if (array_key_exists('valued_only', $in)) {
        $db->prepare('UPDATE waiz_ad_network_settings SET valued_only=? WHERE app_slug=?')->execute([!empty($in['valued_only']) ? 1 : 0, $app]);
    }
    if (array_key_exists('nonvalued_grace', $in)) {
        $db->prepare('UPDATE waiz_ad_network_settings SET nonvalued_grace=? WHERE app_slug=?')->execute([max(0, min(100, (int) $in['nonvalued_grace'])), $app]);
    }
    if (array_key_exists('user_day_cap', $in)) {
        $db->prepare('UPDATE waiz_ad_network_settings SET user_day_cap=? WHERE app_slug=?')->execute([max(0, min(5000, (int) $in['user_day_cap'])), $app]);
    }
    // A payload carrying richads_* for any other app is a misconfiguration, not
    // something to absorb silently — the operator needs to know it was ignored.
    $sent = array_filter(array_keys($in), static fn($k) => str_starts_with((string)$k, 'richads_'));
    if ($sent && !in_array($app, waizRichAdsApps(), true)) throw new InvalidArgumentException('RichAds is not available for this app.');
    if ($sent) {
        $formats = waizRichAdsDefaults($app)['formats'];
        $posted = $in['richads_formats'] ?? [];
        if (is_string($posted)) { $decoded = json_decode($posted, true); $posted = is_array($decoded) ? $decoded : []; }
        foreach ($formats as $k => $_) if (isset($posted[$k])) $formats[$k] = $digits($posted[$k], 16);
        $db->prepare('UPDATE waiz_ad_network_settings SET richads_enabled=?,richads_pub_id=?,richads_app_id=?,richads_formats=?,updated_at=NOW() WHERE app_slug=?')
           ->execute([!empty($in['richads_enabled'])?1:0, $digits($in['richads_pub_id']??'',16), $digits($in['richads_app_id']??'',16), json_encode($formats, JSON_UNESCAPED_SLASHES), $app]);
        // Test mode only when the form sent it (an older tab cannot reset it).
        if (array_key_exists('richads_debug', $in)) {
            $db->prepare('UPDATE waiz_ad_network_settings SET richads_debug=? WHERE app_slug=?')->execute([!empty($in['richads_debug']) ? 1 : 0, $app]);
        }
    }
    return waizAdSettings($app, true);
}

function waizAdSetEnabled(string $app, string $network, bool $enabled): void
{
    if (!isset(waizAdApps()[$app])) throw new InvalidArgumentException('Unknown application.');
    $columns = ['app' => 'ads_enabled', 'monetag' => 'monetag_enabled'];
    if (in_array($app, waizAdsgramApps(), true)) $columns['adsgram'] = 'adsgram_enabled';
    if (!isset($columns[$network])) throw new InvalidArgumentException('Unsupported network for this application.');
    $db = getDB(); waizEnsureAdManagementSchema($db);
    $db->prepare("UPDATE waiz_ad_network_settings SET {$columns[$network]}=?,updated_at=NOW() WHERE app_slug=?")
       ->execute([$enabled ? 1 : 0, $app]);
    waizAdSettings(null, true);
}

/**
 * Whether a Monetag `non_valued` view may still pay this player today.
 *
 * Monetag scores each impression `valued` (paid) or `non_valued` (filtered).
 * A real player who sat through a filtered ad used to get NOTHING — the
 * "I watched it and got no reward" complaint. With valued-only on, the first
 * `nonvalued_grace` such views of a Manila day still pay; after that the rule
 * holds, so a stream of filtered views cannot be cashed in. $usedToday is the
 * player's non_valued PAID count so far today, from the app's own claim table.
 */
function waizAdNonValuedAllowed(string $app, int $usedToday): bool
{
    try {
        $s = waizAdSettings($app);
        if (!$s) return true;
        if (empty($s['valued_only'])) return true;
        return $usedToday < (int) ($s['nonvalued_grace'] ?? 6);
    } catch (Throwable $e) {
        return true;   // settings unreadable: never take a watched ad away
    }
}

/* ── Monetag postback secret (2026-10-07) ────────────────────────────────────
   Popup visits pay only when Monetag confirms the visit by postback, and only
   a postback that carries our secret is trusted. The secret used to come from
   the WAIZ_MONETAG_POSTBACK_SECRET environment variable alone, which this host
   has no place to set, so popup visits could never switch on. Ad Management
   now makes one per app; an environment value of 32+ characters still wins. */
function waizMonetagPostbackSecret(string $app = ''): string
{
    $env = (string) (getenv('WAIZ_MONETAG_POSTBACK_SECRET') ?: '');
    if (strlen($env) >= 32 || $app === '') return $env;
    try { return (string) (waizAdSettings($app)['postback_secret'] ?? ''); } catch (Throwable $e) { return ''; }
}

/** Make (or replace) an app's postback secret; Monetag must then get the new URL. */
function waizAdNewPostbackSecret(string $app): string
{
    if (!in_array($app, ['learnify', 'hearnify'], true)) throw new InvalidArgumentException('Postback secrets exist for Learnify and Hearnify only.');
    $secret = bin2hex(random_bytes(24));
    $db = getDB(); waizEnsureAdManagementSchema($db);
    $db->prepare('UPDATE waiz_ad_network_settings SET postback_secret = ?, postback_secured_at = NULL, updated_at = NOW() WHERE app_slug = ?')
       ->execute([$secret, $app]);
    waizAdSettings($app, true);
    return $secret;
}

/** A postback carrying the secret arrived, so Monetag has the secured URL. */
function waizAdMarkPostbackSecured(string $app): void
{
    try {
        $db = waizAdSettingsDb();
        if (!$db) return;
        $db->prepare('UPDATE waiz_ad_network_settings SET postback_secured_at = NOW() WHERE app_slug = ?
                       AND (postback_secured_at IS NULL OR postback_secured_at < NOW() - INTERVAL 10 MINUTE)')->execute([$app]);
    } catch (Throwable $e) { error_log('Monetag secured postback mark: ' . $e->getMessage()); }
}

/** Popup visits are offered only with a secret AND a secured postback in the last 14 days:
    an offer Monetag cannot confirm would leave the player unpaid. */
function waizMonetagPopupLive(string $app, ?array $s = null): bool
{
    try { $s = $s ?? waizAdSettings($app); } catch (Throwable $e) { return false; }
    if (strlen(waizMonetagPostbackSecret($app)) < 32) return false;
    $at = (string) ($s['postback_secured_at'] ?? '');
    return $at !== '' && (int) strtotime($at) >= time() - 14 * 86400;
}

/* The RichAds account state that decides whether a tap can ever fill — which
   widgets are bound to the app and which of them are active — exists only
   inside the SDK, in the player's Telegram WebView. With no way to read it the
   dashboard could do nothing but repeat a hardcoded claim, which is how it came
   to print "formats 407508-407512 active" while two of those were not attached
   to the app at all. Diagnostics only: nothing here gates a reward, so the
   worst an unauthenticated post can do is make the dashboard show junk. */
function waizRecordRichAdsStatus(string $app, array $status): void
{
    if (!in_array($app, waizRichAdsApps(), true)) return;
    $upper = static fn($v, int $max = 40): string => mb_substr((string)preg_replace('/[^A-Z_]/', '', strtoupper((string)$v)), 0, $max);
    $num = static fn($v, int $max = 16): string => mb_substr((string)preg_replace('/[^0-9]/', '', (string)$v), 0, $max);
    $widgets = [];
    foreach ((is_array($status['widgetTypes'] ?? null) ? $status['widgetTypes'] : []) as $k => $v) {
        $k = $upper($k);
        if ($k !== '' && count($widgets) < 12) $widgets[$k] = $num($v);
    }
    $active = [];
    foreach ((is_array($status['activeWidgetTypes'] ?? null) ? $status['activeWidgetTypes'] : []) as $v) {
        $v = $upper($v);
        if ($v !== '' && count($active) < 12) $active[] = $v;
    }
    $clean = [
        'configured' => !empty($status['configured']),
        'publisherId' => $num($status['publisherId'] ?? ''),
        'appId' => $num($status['appId'] ?? ''),
        'widgetTypes' => $widgets,
        'activeWidgetTypes' => $active,
        'videoOldStyle' => !empty($status['videoOldStyle']),
        'bannerOldStyle' => !empty($status['bannerOldStyle']),
        // RichAds' account-side automatic display, and how many background
        // taps the adapter kept from reaching it this session.
        'autoMode' => !empty($status['autoMode']),
        'autoBlocked' => max(0, min(1000000, (int) ($status['autoBlocked'] ?? 0))),
        'lastError' => mb_substr(trim((string)($status['lastError'] ?? '')), 0, 160),
        // Where the SDK came from: our verified copy, or richinfo.co (2026-10-04).
        'sdkSource' => in_array((string)($status['sdkSource'] ?? ''), ['copy', 'richinfo'], true) ? (string)$status['sdkSource'] : '',
        'rewardedWidget' => 'INTERSTITIAL_MIXED',
        'sdkMethods' => array_values(array_intersect(['video', 'playable', 'mixed', 'interstitial', 'native'], (array) ($status['sdkMethods'] ?? []))),
    ];
    if (is_array($status['embedded'] ?? null)) {
        $embedded = $status['embedded'];
        $clean['embedded'] = [
            'selector' => waizRichAdsEmbeddedSelector($app),
            'targetPresent' => !empty($embedded['targetPresent']),
            'active' => !empty($embedded['active']), 'autoMode' => !empty($embedded['autoMode']),
            'configuredSelectors' => array_values(array_map(static fn($v) => mb_substr((string) $v, 0, 200),
                array_slice(array_filter((array) ($embedded['configuredSelectors'] ?? []), 'is_string'), 0, 12))),
            'matchedTargets' => max(0, min(100, (int) ($embedded['matchedTargets'] ?? 0))),
            'rendered' => !empty($embedded['rendered']),
            'error' => in_array($embedded['error'] ?? '', ['no_local_placement', 'target_missing', 'widget_inactive',
                'placement_missing', 'selector_mismatch', 'auto_mode_off', ''], true) ? (string) ($embedded['error'] ?? '') : '',
        ];
    }
    $db = getDB(); waizEnsureAdManagementSchema($db);
    /* Today's tally (Manila day), carried from report to report: how many
       sessions got RichAds started, from which source, and why the rest did
       not. One snapshot said nothing about how many phones RichAds reached. */
    try {
        $q = $db->prepare('SELECT richads_status FROM waiz_ad_network_settings WHERE app_slug = ?');
        $q->execute([$app]);
        $prev = json_decode((string) $q->fetchColumn(), true);
        if (is_array($prev['publisherConfig'] ?? null)) $clean['publisherConfig'] = $prev['publisherConfig'];
        $day = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
        $t = is_array($prev['tally'] ?? null) && ($prev['tally']['day'] ?? '') === $day ? $prev['tally'] : ['day' => $day, 'ok' => 0, 'fail' => 0, 'copy' => 0, 'richinfo' => 0, 'errors' => []];
        if ($clean['configured']) { $t['ok']++; if ($clean['sdkSource'] !== '') $t[$clean['sdkSource']] = (int) ($t[$clean['sdkSource']] ?? 0) + 1; }
        else {
            $t['fail']++;
            $why = mb_substr((string) preg_replace('/[^a-z_:]/i', '', strtok($clean['lastError'] ?: 'unknown', ' ') ?: 'unknown'), 0, 40) ?: 'unknown';
            $t['errors'][$why] = (int) ($t['errors'][$why] ?? 0) + 1;
            arsort($t['errors']);
            $t['errors'] = array_slice($t['errors'], 0, 5, true);
        }
        $clean['tally'] = $t;
    } catch (Throwable $e) { /* the snapshot still saves */ }
    $db->prepare('UPDATE waiz_ad_network_settings SET richads_status=?,richads_status_at=NOW() WHERE app_slug=?')
       ->execute([json_encode($clean, JSON_UNESCAPED_SLASHES), $app]);
}

function waizAdPublicOrigin(): string
{
    return rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? (string)WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');
}

function waizAdInstallerRows(): array
{
    $origin=waizAdPublicOrigin(); $settings=waizAdSettings(); $out=[];
    foreach (waizAdApps() as $slug=>$meta) {
        $s=$settings[$slug]??[];
        $join=str_contains($meta['monetag_postback'],'?')?'':'?';
        $postback=$origin.$meta['monetag_postback'].$join.'ymid={ymid}&telegram_id={telegram_id}&app_id={app_id}&zone_id={zone_id}&sub_zone_id={sub_zone_id}&event_type={event_type}&reward_event_type={reward_event_type}&estimated_price={estimated_price}&request_var={request_var}';
        if (in_array($slug, ['learnify','hearnify'], true) && strlen($secret = waizMonetagPostbackSecret($slug)) >= 32) $postback .= '&secret=' . rawurlencode($secret);
        $networkReady = (!empty($s['monetag_enabled']) && !empty($s['monetag_zone']))
            || !empty($s['richads_enabled']) || (in_array($slug, waizAdsgramApps(), true) && !empty($s['adsgram_enabled']) && !empty($s['adsgram_block_id']));
        $checks=[!empty($s['ads_enabled']),$networkReady];
        $out[$slug]=['meta'=>$meta,'settings'=>$s,'postback_url'=>$postback,'progress'=>(int)round(count(array_filter($checks))/count($checks)*100),'active'=>count(array_filter($checks))===count($checks),'richads'=>in_array($slug,waizRichAdsApps(),true)?waizRichAdsReport($s):null,'metrics'=>$slug==='paldearn'?null:waizAdMetrics($slug)];
    }
    return $out;
}

/** Enable the networks already provisioned for this installation. */
function waizAdEnableInstalled(): void
{
    $db = getDB(); waizEnsureAdManagementSchema($db);
    $db->beginTransaction();
    try {
        $db->exec("UPDATE waiz_ad_network_settings SET ads_enabled=1, monetag_enabled=1, no_wait=1,
                    priority_order='monetag', richads_debug=0 WHERE monetag_zone <> ''");
        $db->exec("UPDATE waiz_ad_network_settings SET richads_enabled=1 WHERE app_slug IN ('learnify','hearnify')
                    AND richads_pub_id <> '' AND richads_app_id <> ''");
        // Monetag sponsor-task pop-ups stay off (owner, 2026-11-20/24: they lowered CPM); this button never turns them back on.
        $db->exec("UPDATE waiz_ad_network_settings SET adsgram_enabled=1 WHERE app_slug IN ('learnify','hearnify') AND adsgram_block_id <> ''");
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    waizAdSettings(null, true);
}

/* Turns the last beacon into the only three things an operator can act on:
   which widget IDs the app is bound to, which of those are serving, and
   whether anything can be triggered on demand at all. Everything reads
   "unknown" until a player opens Learnify — an unknown is reported as unknown,
   never as green. */
function waizRichAdsReport(array $s): array
{
    $app = (string)($s['app_slug'] ?? 'learnify');
    $formats = is_array($s['richads_formats'] ?? null) ? $s['richads_formats'] : waizRichAdsDefaults($app)['formats'];
    $status = is_array($s['richads_status'] ?? null) ? $s['richads_status'] : [];
    $remote = is_array($status['publisherConfig'] ?? null) ? $status['publisherConfig'] : [];
    // Explicit configuration checks are separate from browser observations.
    // An active widget is eligible for requests; it does not prove impressions.
    $inventory = $remote ?: $status;
    $embeddedSelectors = $remote ? ($remote['embeddedSelectors'] ?? null) : ($status['embedded']['configuredSelectors'] ?? null);
    $reported = is_array($inventory['widgetTypes'] ?? null) ? $inventory['widgetTypes'] : [];
    $active = is_array($inventory['activeWidgetTypes'] ?? null) ? $inventory['activeWidgetTypes'] : [];
    $widgetName = ['push'=>'PUSH_STYLE','embedded'=>'EMBEDDED_BANNER','interstitial'=>'INTERSTITIAL_MIXED','video'=>'INTERSTITIAL_VIDEO','playable'=>'PLAYABLE_ADS'];
    $rows = []; $steps = [];
    /* RichAds' current SDK (tg-ob.js, read 2026-10-07) has three widget slots
       per app — push-style, embedded banner and interstitial MIXED. Interstitial
       video and playable are creative types the mixed slot renders
       (handleTriggerInterstitialVideo / handleTriggerPlayableAds); the panel's
       separate video and playable widgets are not part of an app's record. So
       with the mixed slot on, those two formats CAN serve: "via mixed". */
    $mixedOn = in_array('INTERSTITIAL_MIXED', $active, true) && (string) ($reported['INTERSTITIAL_MIXED'] ?? '') !== '';
    $mixedId = (string) ($reported['INTERSTITIAL_MIXED'] ?? ($formats['interstitial'] ?? ''));
    $appId = (string) ($s['richads_app_id'] ?? '');
    foreach (waizRichAdsFormatKeys() as $key => $label) {
        $name = $widgetName[$key];
        $actualId = (string) ($reported[$name] ?? '');
        $bound = $actualId !== '';
        $on = in_array($name, $active, true);
        $id = (string)($formats[$key] ?? '');
        $state = !$inventory ? 'unknown' : (!$bound ? 'not_attached' : ($actualId !== $id ? 'id_mismatch' : ($on ? 'serving' : 'attached_idle')));
        if ($key === 'embedded' && $state === 'serving' && is_array($embeddedSelectors) && !$embeddedSelectors) $state = 'placement_missing';
        if (($key === 'video' || $key === 'playable') && $state === 'not_attached' && $mixedOn) $state = 'via_mixed';
        $rows[$key] = ['label'=>$label,'widget'=>$name,'id'=>$id,'actual_id'=>$actualId,'state'=>$state];
        $rows[$key]['rewarded'] = $key === 'interstitial';
        if (!$inventory) continue;
        /* Rewarded and automatic RichAds both use INTERSTITIAL_MIXED
           (shared/waiz-richads.js: triggerInterstitialVideo → the mixed
           auction). Only that widget produces a to-do; the others are shown
           for information and never block. */
        if ($key === 'video' || $key === 'playable') {
            if ($state === 'via_mixed') $rows[$key]['note'] = 'via ' . $mixedId;
            elseif (!$bound) $steps[] = $label . ' (' . $id . ') can only serve through Interstitial mixed, which is off for app ' . $appId . ' — switch it on in RichAds.';
            continue;
        }
        if ($key === 'embedded' && $bound) {
            $target = waizRichAdsEmbeddedSelector($app);
            if (!$on) $steps[] = 'Embedded banner '.$id.' is attached but absent from activeWidgetTypes in RichAds\' published configuration. Ask your RichAds manager to activate EMBEDDED_BANNER for app '.$appId.' and publish config-embedded-banner with selector '.$target.' and the agreed banner dimensions. The dashboard Active badge alone does not configure a placement.';
            elseif ($state === 'placement_missing') $steps[] = 'Embedded banner '.$id.' is active but RichAds has published no banner selector. Ask your RichAds manager to publish config-embedded-banner targeting '.$target.' with the agreed dimensions.';
            elseif (is_array($embeddedSelectors) && !in_array($target, $embeddedSelectors, true)) $steps[] = 'RichAds\' embedded selectors do not include '.$target.'. Confirm the published selector matches the app\'s home container.';
            $observed = $status['embedded'] ?? [];
            if (!empty($observed['selector']) && empty($observed['targetPresent'])) $steps[] = 'The last browser report has no '.$target.' container. Open the app home after uploading the current index.php and assets.';
        }
        if (!$rows[$key]['rewarded']) continue;
        if (!$bound) $steps[] = 'Attach widget '.$id.' ('.$label.') to app '.((string)($s['richads_app_id'] ?? '')).' in the RichAds panel — rewarded ads use it, and it is not in this app\'s widget list.';
        elseif ($actualId !== $id) $steps[] = 'Configured '.$label.' ID '.$id.' differs from the SDK\'s '.$actualId.'. Verify the app-specific publisher binding before changing IDs.';
        elseif (!$on) $steps[] = 'Widget '.$id.' ('.$label.') is attached but not active — activate it in the RichAds panel; rewarded ads use it.';
    }
    if ($status && !empty($status['lastError']) && empty($status['configured'])) {
        $steps[] = 'RichAds did not start on the last reported phone ('.mb_substr((string) $status['lastError'], 0, 80).'). Check that app '
            .((string)($s['richads_app_id'] ?? '')).' lists this app\'s link in the RichAds panel and is approved.';
    }
    $via = array_values(array_filter($rows, static fn($r) => $r['state'] === 'via_mixed'));
    $viaNote = $via ? implode(' and ', array_map(static fn($r) => $r['label'], $via)) . ' ads are served inside Interstitial mixed ' . $mixedId
        . ' — the current SDK routes these creatives through the mixed auction. Separate dashboard rows do not select a video-only or playable-only auction.' : '';
    return ['reported'=>(bool)$inventory,'via_note'=>$viaNote,'source'=>$remote?'publisher_config':'browser','reported_at'=>$remote?(string)($remote['checked_at']??''):(string)($s['richads_status_at'] ?? ''),'formats'=>$rows,'status'=>array_replace($inventory,$status),'steps'=>$steps,
        'serving'=>count(array_filter($rows, static fn($r)=>in_array($r['state'], ['serving', 'via_mixed'], true))),'total'=>count($rows)];
}

/* ── Client side of RichAds + the Monetag ⇄ RichAds rotation ────────────────
   Every app that runs RichAds renders its config through here and loads the
   ONE shared adapter (shared/waiz-richads.js), so the trigger calls, the
   auto-ad gate and the alternation rule cannot drift between Learnify and
   Hearnify again. The adapter is emitted even with RichAds off: the rotation
   brain lives in it, and with RichAds off it simply always answers Monetag. */
function waizRichAdsClientConfig(string $app, array $extra = []): array
{
    $s = [];
    try { $s = waizAdSettings($app); } catch (Throwable $e) { error_log('RichAds client config: ' . $e->getMessage()); }
    $allowed = in_array($app, waizRichAdsApps(), true);
    $defaults = waizRichAdsDefaults($app);
    // Settings unreadable (no main DB in this process): keep the shipped
    // account, never lose the inventory over a settings read.
    $enabled = $s ? (!empty($s['ads_enabled']) && !empty($s['richads_enabled'])) : $allowed;
    $cfg = [
        'app'             => $app,
        'enabled'         => $allowed && $enabled,
        'pubId'           => (string) (($s['richads_pub_id'] ?? '') ?: $defaults['pub_id']),
        'appId'           => waizRichAdsAppId($app, (string) ($s['richads_app_id'] ?? '')),
        'debug'           => !empty($s['richads_debug']),
        // This DOM target is installed on Learnify home. RichAds must publish
        // the matching selector and dimensions in config-embedded-banner.
        'embeddedSelector' => waizRichAdsEmbeddedSelector($app),
        // Current SDK forwards video/banner to its video-capable mixed auction.
        // Older SDKs can fall back to mixed/banner when a method is absent.
        // The auction chooses the creative; the method does not promise video.
        'formats'         => ['video', 'playable', 'mixed', 'interstitial'],
        'monetag'         => $s ? (!empty($s['ads_enabled']) && !empty($s['monetag_enabled']) && !empty($s['monetag_zone'])) : true,
        'monetagZone'     => (string) ($s['monetag_zone'] ?? ''),
        'adsgram'         => in_array($app, waizAdsgramApps(), true) && !empty($s['ads_enabled']) && !empty($s['adsgram_enabled']) && !empty($s['adsgram_block_id']),
        // Native tasks do not require a rewarded-video block to be configured.
        'adsgramTasks'    => in_array($app, ['learnify', 'hearnify'], true) && !empty($s['ads_enabled']) && !empty($s['adsgram_enabled']) && strlen((string) ($s['adsgram_secret'] ?? '')) >= 32,
        'adsgramBlockId'  => in_array($app, waizAdsgramApps(), true) ? (string) ($s['adsgram_block_id'] ?? '') : '',
        'adsgramBlockIds' => in_array($app, waizAdsgramApps(), true) ? array_values((array) ($s['adsgram_blocks'] ?? [])) : [],
        // Monetag first with RichAds as its backup (default), or alternating.
        'rotation'        => (string) ($s['rotation'] ?? 'backup'),
        // Popup reward proofs require authenticated server postbacks. A legacy
        // SDK's immediate Promise resolution must never create withdrawable cash,
        // Explicit collection offers can establish the first callback;
        // automatic alternation waits until protected callbacks have arrived.
        'monetagPopup'    => !in_array($app, ['learnify', 'hearnify'], true) && !empty($s['ads_enabled']) && !empty($s['monetag_enabled']) && !empty($s['monetag_zone'])
            && !empty($s['monetag_popup_enabled']) && strlen(waizMonetagPostbackSecret($app)) >= 32,
        'monetagPopupAlternate' => !in_array($app, ['learnify', 'hearnify'], true) && !empty($s['monetag_popup_enabled']) && waizMonetagPopupLive($app, $s),
        'popupClaimPlacements' => $app === 'learnify'
            ? ['daily_mission_', 'quiz_bundle_collect', 'daily_checkin', 'rank_reward', 'welcome_bonus']
            : ($app === 'hearnify' ? ['listen_claim', 'daily_progress', 'weekly_task', 'pulse_claim', 'gift_claim', 'tour_chest'] : []),
        'confirmationUrl' => '',
        'demo'           => false,
        'lastServed'      => '',
        'beacon'          => '',
        'valuedOnly'      => $s ? !empty($s['valued_only']) : true,
        'copy'            => ['nativeHint' => 'Tap the ad to collect your reward'],
        // Our verified copy of RichAds' SDK, and where to ask for a refresh
        // (shared/richads-sdk-cache.php). Empty = load it from richinfo.co.
        'sdkUrl'          => '',
        'sdkRefresh'      => '',
    ];
    foreach ($extra as $k => $v) {
        if ($k === 'copy' && is_array($v)) $cfg['copy'] = array_merge($cfg['copy'], $v);
        elseif (array_key_exists($k, $cfg)) $cfg[$k] = $v;
    }
    if (!in_array($cfg['lastServed'], ['monetag', 'richads'], true)) $cfg['lastServed'] = '';
    return $cfg;
}

/**
 * Load the verified official SDK copy with remote fallback, initialize once,
 * then render the shared adapter and this app's configuration after Telegram.
 */
function waizRenderRichAdsTags(string $app, string $sharedUrl, array $extra = []): void
{
    $file = __DIR__ . '/waiz-richads.js';
    $base = rtrim($sharedUrl, '/');
    $src = $base . '/waiz-richads.js?v=' . (int) @filemtime($file);
    $cfg = waizRichAdsClientConfig($app, $extra);
    $cfg['confirmationUrl'] = $base . '/ad-confirmation.php';
    /* On the operator's own computer RichAds never loads: shared/demo-ads.js
       stands in for its controller (see shared/local-demo.php). */
    require_once __DIR__ . '/local-demo.php';
    if (waizDemoAdsActive()) {
        $cfg['demo'] = true;
        echo waizDemoAdsTag($base, [(string) ($cfg['monetagZone'] ?? '')]);
        unset($cfg['beacon']);
        echo '<script>window.WAIZ_RICHADS_CONFIG=' . json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";</script>\n";
        echo '<script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . "\"></script>\n";
        return;
    }
    // Use the complete official SDK copy immediately. Waiting for a slow or
    // truncated remote script made reward buttons unusable early in a session.
    try {
        require_once __DIR__ . '/richads-sdk-cache.php';
        $sdk = waizRichAdsSdkState();
        if ($sdk['usable']) $cfg['sdkUrl'] = $base . '/vendor/tg-ob.js?v=' . $sdk['mtime'];
        if ($sdk['due']) $cfg['sdkRefresh'] = $base . '/richads-sdk.php';
    } catch (Throwable $e) { error_log('RichAds SDK copy: ' . $e->getMessage()); }
    if ($cfg['enabled']) {
        $init = ['pubId' => (string) $cfg['pubId'], 'appId' => (string) $cfg['appId']];
        if (!empty($cfg['debug'])) $init['debug'] = true;   // RichAds test ads (Ad Management › test mode)
        $initJs = json_encode($init, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        echo "<script>window.waizRichAdsInit=function(){"
            . "if(document.readyState==='loading'){if(!window.__waizRichDomWaiting){window.__waizRichDomWaiting=true;"
            . "document.addEventListener('DOMContentLoaded',window.waizRichAdsInit,{once:true});}return;}"
            . "try{if(window.WaizRichAdsController)return;"
            . "if(typeof window.TelegramAdsController!=='function')throw new Error('SDK constructor missing');"
            . "var c=new window.TelegramAdsController();window.WaizRichAdsController=c;window.__waizRichInit={$initJs};"
            . "window.__waizRichPromise=Promise.resolve(c.initialize({$initJs}));"
            . "window.__waizRichPromise.catch(function(e){window.__waizRichFailed=String((e&&e.message)||e);});"
            . "}catch(e){window.__waizRichFailed=String((e&&e.message)||e);}};</script>\n";
        $remote = 'https://richinfo.co/richpartners/telegram/js/tg-ob.js';
        $first = (string) ($cfg['sdkUrl'] ?: $remote);
        $fallback = $first === $remote ? '' : $remote;
        echo '<script>window.waizRichAdsLoadFallback=function(){if(window.__waizRichFallback)return;window.__waizRichFallback=true;'
            . 'var u=' . json_encode($fallback) . ';if(!u){window.__waizRichFailed="load";return;}'
            . 'var s=document.createElement("script");s.src=u;s.async=true;s.onload=function(){window.__waizRichSdkSource="richinfo";waizRichAdsInit();};'
            . 's.onerror=function(){window.__waizRichFailed="load";};document.head.appendChild(s);};</script>' . "\n";
        echo '<script src="' . htmlspecialchars($first, ENT_QUOTES, 'UTF-8')
            . '" async onload="window.__waizRichSdkSource=\'' . ($first === $remote ? 'richinfo' : 'copy')
            . '\';if(typeof window.TelegramAdsController===\'function\'){waizRichAdsInit();}else{waizRichAdsLoadFallback();}" onerror="waizRichAdsLoadFallback()"></script>' . "\n";
    }
    /* RichAds' SDK from our own verified copy when we have one (richinfo.co
       has served it truncated); the page refreshes the copy in the background
       when it is due. Never a download during this render. */
    if (!empty($extra['sdkUrl'])) $cfg['sdkUrl'] = $extra['sdkUrl'];
    if (!empty($extra['sdkRefresh'])) $cfg['sdkRefresh'] = $extra['sdkRefresh'];
    echo '<script>window.WAIZ_RICHADS_CONFIG=' . json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";</script>\n";
    echo '<script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . "\"></script>\n";
}

/** The network that last served this Learnify player a rewarded ad (main DB). */
function waizLearnifyLastServedNetwork(int $userId): string
{
    if ($userId <= 0 || !function_exists('getDB')) return '';
    try {
        $q = getDB()->prepare("SELECT ad_network FROM monetag_app_claims
                                WHERE user_id = ? AND status = 'consumed' AND ad_network IN ('monetag','richads')
                                ORDER BY consumed_at DESC, id DESC LIMIT 1");
        $q->execute([$userId]);
        $n = (string) ($q->fetchColumn() ?: '');
        return in_array($n, ['monetag', 'richads'], true) ? $n : '';
    } catch (Throwable $e) { return ''; }
}

/* Legacy shared-pacing settings remain readable for compatibility, but are
   not enforced. App and reward-button rules continue to apply independently. */
function waizAdPaceDefaults(): array
{
    return ['gap' => 15, 'step' => 10, 'max_10m' => 6, 'max_hour' => 24, 'max_day' => 0];
}

function waizAdPacePolicyFromRow(array $row): array
{
    $d = waizAdPaceDefaults();
    $get = static fn(string $col, string $key, int $min, int $max): int => max($min, min($max, (int) ($row[$col] ?? $d[$key])));
    return [
        'gap'      => $get('pace_gap', 'gap', 0, 3600),
        'step'     => $get('pace_step', 'step', 0, 600),
        'max_10m'  => $get('pace_max_10m', 'max_10m', 1, 100),
        'max_hour' => $get('pace_max_hour', 'max_hour', 1, 500),
        // Shared per-player daily ceiling retired; the legacy field is ignored.
        'max_day'  => 0,
    ];
}

/** The pacing policy of one app; the shipped defaults when settings are unreadable. */
function waizAdPacePolicy(string $app): array
{
    try {
        $s = waizAdSettings($app);
        if ($s && isset($s['pace'])) return $s['pace'];
    } catch (Throwable $e) {}
    return waizAdPaceDefaults();
}

/** Monetag impressions pay out only when `valued` (its documented reward rule). */
function waizAdValuedOnly(string $app): bool
{
    try {
        $s = waizAdSettings($app);
        if ($s) return !empty($s['valued_only']);
    } catch (Throwable $e) {}
    return true;
}

/**
 * Compatibility shim for legacy callers. Shared cross-button pacing/caps are
 * disabled; the app and tapped reward button apply their own rules.
 *
 * @param int[] $stamps Ignored legacy argument.
 * @return array{wait:int, reason:string, recent:int}
 */
function waizAdPaceWait(array $policy, array $stamps, ?int $now = null, ?int $today = null): array
{
    return ['wait' => 0, 'reason' => '', 'recent' => 0];
}

/** The player-facing sentence for a pacing wait. */
function waizAdPaceMessage(int $wait, string $reason = ''): string
{
    if ($reason === 'day') return 'You have watched every reward ad for today. Come back tomorrow.';
    if ($wait >= 3600) return 'Next reward ad in ' . intdiv($wait, 3600) . 'h ' . intdiv($wait % 3600, 60) . 'm.';
    if ($wait >= 60) return 'Next reward ad in ' . intdiv($wait, 60) . ':' . str_pad((string) ($wait % 60), 2, '0', STR_PAD_LEFT) . '.';
    return 'Next reward ad in ' . max(1, $wait) . 's.';
}

/* ── Per-player daily ad limit (2026-11-06) ────────────────────────────────
   Operator: "a limit for each user up to 200 ads for each app". One number per
   app in Ad Management (user_day_cap: 120 by default since Economy v4, 0 = no limit). Each app
   counts the player's own completed rewarded ads since Manila midnight and asks
   before it issues a NEW ad, so an ad that already started (a pair's second
   video, a Get Code page step) always finishes and a watched ad always pays.
   When the settings cannot be read the limit stays at 120. */
function waizAdUserDayCap(string $app): int
{
    try { $s = waizAdSettings($app); } catch (Throwable $e) { $s = []; }
    return array_key_exists('user_day_cap', $s) ? max(0, min(5000, (int) $s['user_day_cap'])) : 120;
}

/** What a player sees once the daily limit is reached. */
function waizAdUserDayCapMessage(int $cap): string
{
    return 'You have watched ' . number_format($cap) . ' ads today — the daily limit. New ads unlock at midnight (Manila time).';
}

/** Start of today in Manila, as a Unix time — the day every app's daily limits use. */
function waizAdDayStart(?int $now = null): int
{
    $mnl = new DateTimeZone('Asia/Manila');
    return (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone($mnl)->setTime(0, 0)->getTimestamp();
}

/* ── Every rewarded-ad button, by app (2026-09-25, classes 2026-10-07) ───────
   One registry: Ad Management's per-button report reads it. CLASS is retained
   for legacy callers and reporting:
     flow      a beat inside a live, timed activity that pays NOTHING itself
               (the quiz / 1v1 answer beat): always skipped, never a wait.
     activity  a step of something the player is DOING — claiming the minute
               they listened, the run they played, the quiz meter they filled,
               saving a song, topping up energy to keep listening. With "Never
               make players wait" on (the default), the step goes ahead without
               an ad; the next ad comes with a later step.
     offer     an optional extra the ad itself buys (a bonus, a chest, a helper,
               a Get Code page): its own button counts down; nothing else waits.
   Columns: label, class, when it appears, what it pays. */
function waizAdPlacements(string $app): array
{
    $L = [
        'quiz_answer'         => ['Take a Quiz · answer beat', 'flow', 'every 12 answered questions', 'nothing — a monetisation beat'],
        'battle_answer'       => ['1v1 · answer beat', 'flow', 'every 2 answered questions', 'nothing — a monetisation beat'],
        'quiz_bundle_collect' => ['Take a Quiz · Collect', 'activity', 'meter full (20 correct)', '+50 points +5 XP'],
        'quiz_skip'           => ['Take a Quiz · Correct (ad)', 'offer', 'any question', 'question counted correct'],
        'quiz_add_time'       => ['Take a Quiz · +20 s', 'offer', 'any question', '+20 seconds'],
        'quiz_timed_20'       => ['Quiz · mystery chest', 'offer', 'chest ready, 10/day', '+10–20 points'],
        'quiz_bonus_question' => ['Quiz · bonus question', 'offer', 'every 60 s, 20/day', '+25 points if right'],
        'quiz_reward'         => ['Quiz · finish reward (legacy)', 'offer', 'end of a legacy quiz; existing claim payload required', 'completion rewards'],
        'quiz_correction'     => ['Quiz · fix a wrong answer (legacy)', 'offer', 'per wrong answer, legacy screen', 'correction bonus'],
        'daily_checkin'       => ['Daily check-in', 'activity', 'once a day', '+4…20 points +20 XP'],
        'daily_ad_watch'      => ['Daily Mission · Watch ads', 'offer', '5/day, 3 min apart', 'mission stars'],
        // 2026-10-23: any player, any time, no cooldown — every ad grows the week's Ad Bonus Pool.
        'rank_boost'          => ['Weekly Ranking · grow the prizes', 'offer', 'ranking video, five-minute cooldown', 'the week\'s Ad Bonus Pool'],
        'wc_daily'            => ['Waiz Cash · daily 5/5 set', 'offer', '3 per set, 1 min apart, 5 sets/day', 'up to +10 Waiz Cash per finished set'],
        'daily_mission_1'     => ['Daily Mission · 10% node', 'activity', 'once a day', 'node reward'],
        'daily_mission_2'     => ['Daily Mission · 25% node', 'activity', 'once a day', 'node reward'],
        'daily_mission_3'     => ['Daily Mission · 50% node', 'activity', 'once a day', 'node reward'],
        'daily_mission_4'     => ['Daily Mission · 75% node', 'activity', 'once a day', 'node reward'],
        'daily_mission_5'     => ['Daily Mission · 100% node', 'activity', 'once a day', 'node reward'],
        'hero_drag'           => ['Home object · drag', 'offer', '2 min apart, 10/day', '+10 points'],
        'notif_promo_ad'      => ['Promo card', 'offer', 'per promo', 'promo reward'],
        'battle_add_time'     => ['1v1 · +time', 'offer', 'switched off', '+seconds'],
        'get_code_page'       => ['Get Code · page ad', 'offer', 'each funnel page (2 per code)', 'the next page; 3 codes = +100 pts +15 XP'],
        'get_brainpass_page'  => ['Get BrainPass · page ad', 'offer', 'each funnel page', 'the next page; claim = +5 BrainPass'],
        'partner_paldearn'    => ['Earn More · PaldEarn card', 'offer', 'once a day', '+20 points'],
        'partner_earnify'     => ['Earn More · WaizEarnify card', 'offer', 'once a day', 'partner points'],
    ];
    $H = [
        'listen_claim'   => ['Listening ring · Claim', 'activity', 'every finished listen cycle', 'points per cycle'],
        'listen_boost'   => ['Boost', 'offer', '5/day', '2× listening for 3 min'],
        'daily_ads'      => ['Daily beats · reward break', 'offer', '3 count per day', '10 beats each'],
        'daily_progress' => ['Daily beats · milestone', 'activity', '25/50/75/100%', 'milestone reward'],
        'weekly_task'    => ['Weekly task · claim', 'activity', 'per task / percent', 'task reward'],
        'library_add'    => ['Save to playlist / album', 'activity', 'each add', 'the song is saved'],
        'energy_run'     => ['Songs + (energy top-up)', 'activity', '10/day', '+5 listening minutes'],
        'get_code'       => ['Sound Code · reveal fragment', 'offer', 'each fragment', 'one fragment'],
        'drop_spin'      => ['Encore Drop (legacy)', 'offer', 'per ticket', 'drop prize'],
        // 2026-10-02: the 60-second rhythm game and the idle gift.
        'pulse_claim'    => ['Pulse · collect a run', 'activity', 'each finished 60 s run, daily limit', 'run points + Pulse XP'],
        'gift_claim'     => ['Gift drop · open', 'offer', 'offered after 2 min without an ad, 5 min apart', '25–50 points · rare Hearn Cash'],
        // 2026-10-03: Pulse power-ups, one more run, and the Listening Tour chests.
        'pulse_power'    => ['Pulse · Boost / Shield', 'offer', 'once each per run', '×2 run reward / combo shield'],
        'pulse_extra'    => ['Pulse · one more run', 'offer', 'after the daily runs, 3/day', '+1 run today'],
        'tour_chest'     => ['Listening Tour · open a chest', 'activity', 'each stop reached this week', 'stop chest points'],
        'rank_boost'     => ['Pulse ranking · grow the prizes', 'offer', 'ranking video, five-minute cooldown', 'the week\'s Ad Bonus Pool'],
        // 2026-11-20: Hearn Cash v2.
        'hc_run'         => ['Hearn Cash · start a run', 'offer', '3 per run, 1 min apart, 5 runs/day', 'a 10-minute Hearn Cash run (with 3 bonus tasks)'],
        'hc_boost'       => ['Hearn Cash · task boost', 'offer', 'when the admin sets the boost to tasks', 'a short running boost'],
    ];
    $P = [
        'meter_claim'    => ['World meter · claim', 'activity', 'meter full', 'meter reward'],
        'resource_boost' => ['Resource boost', 'offer', 'per boost', 'boosted resources'],
    ];
    $T = [
        'idle_collect'      => ['Idle earnings · collect', 'activity', 'idle time banked', 'idle points'],
        'route_meter_claim' => ['Route meter · claim', 'activity', 'meter full', 'meter reward'],
        'payout_signal'     => ['Payout route · signal', 'offer', 'each payout step', 'the next payout step'],
    ];
    return ['learnify' => $L, 'hearnify' => $H, 'paldearn' => $P, 'tracearn' => $T][$app] ?? [];
}

function waizAdIsFlowPlacement(string $app, string $placement): bool
{
    return (waizAdPlacements($app)[$placement][1] ?? '') === 'flow';
}

/** 'flow' | 'activity' | 'offer' — an unknown button is an offer (it waits). */
function waizAdPlacementClass(string $app, string $placement): string
{
    $class = (string) (waizAdPlacements($app)[$placement][1] ?? '');
    return in_array($class, ['flow', 'activity'], true) ? $class : 'offer';
}

/** Legacy helper retained for old callers that handle pacing responses. */
function waizAdNeverWaits(string $app, string $placement): bool
{
    $class = waizAdPlacementClass($app, $placement);
    if ($class === 'flow') return true;
    if ($class !== 'activity') return false;
    try { $s = waizAdSettings($app); } catch (Throwable $e) { return true; }
    return !$s || !array_key_exists('no_wait', $s) || !empty($s['no_wait']);
}

/** Legacy helper retained; the shared pacing shim now always returns wait=0. */
function waizAdSkipPaced(string $app, string $placement, array $pace): bool
{
    return (int) ($pace['wait'] ?? 0) > 0 && (string) ($pace['reason'] ?? '') !== 'day' && waizAdNeverWaits($app, $placement);
}

/** Served / valued / revenue per button over the last $days days. */
function waizAdPlacementMetrics(string $app, int $days = 7): array
{
    require_once __DIR__ . '/app-dbs.php';
    $days = max(1, min(90, $days));
    try {
        if ($app === 'learnify') {
            $db = function_exists('getDB') ? getDB() : waizMainPdo();
            $sql = "SELECT claim_type p, COUNT(*) served, SUM(ad_value='valued') valued, SUM(ad_value='non_valued') non_valued,
                           SUM(IF(ad_value='valued', ad_price, 0)) revenue, COUNT(DISTINCT user_id) users
                      FROM monetag_app_claims WHERE status='consumed' AND consumed_at >= NOW() - INTERVAL {$days} DAY GROUP BY claim_type";
        } elseif ($app === 'hearnify') {
            $db = waizHearnifyPdo();
            $sql = "SELECT placement p, COUNT(*) served, SUM(ad_value='valued') valued, SUM(ad_value='non_valued') non_valued,
                           SUM(IF(ad_value='valued', ad_price, 0)) revenue, COUNT(DISTINCT user_id) users
                      FROM hf_ad_claims WHERE status='consumed' AND consumed_at >= NOW() - INTERVAL {$days} DAY GROUP BY placement";
        } else {
            return [];
        }
        if (!$db instanceof PDO) return [];
        $out = [];
        foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $key = (string) $r['p'];
            $known = (int) $r['valued'] + (int) $r['non_valued'];
            $revenue = $r['revenue'] === null ? null : round((float) $r['revenue'], 4);
            $out[$key] = ['served' => (int) $r['served'], 'users' => (int) $r['users'],
                'valued_rate' => $known > 0 ? (int) round((int) $r['valued'] / $known * 100) : null,
                'revenue_usd' => $revenue,
                'ecpm_usd' => ($revenue !== null && (int) $r['valued'] > 0) ? round($revenue / (int) $r['valued'] * 1000, 2) : null];
        }
        return $out;
    } catch (Throwable $e) {
        error_log('waizAdPlacementMetrics ' . $app . ': ' . $e->getMessage());
        return [];
    }
}

/* ── Ad performance (2026-09-25) ────────────────────────────────────────────
   What Ad Management shows per app: rewarded impressions, split by network,
   how many Monetag called `valued` (paid), what Monetag estimated they earned,
   and the eCPM that makes. Read from each app's own claim table — the only
   place the verdict and price are recorded — plus Monetag's S2S postbacks
   where they are configured. Every source is optional: an app whose database
   cannot be reached shows "—", never an error. Estimates are Monetag's own
   estimated_price (USD); the SSP dashboard is the paying authority. */
function waizAdMetrics(string $app): array
{
    require_once __DIR__ . '/app-dbs.php';
    $src = [
        'learnify' => [static fn() => function_exists('getDB') ? getDB() : waizMainPdo(), 'monetag_app_claims', 'ad_network', 'consumed_at', 'user_id'],
        'hearnify' => [static fn() => waizHearnifyPdo(), 'hf_ad_claims', 'provider', 'consumed_at', 'user_id'],
        'tracearn' => [static fn() => waizTracearnPdo(), 'tr_ad_claims', "'monetag'", 'consumed_at', 'user_id'],
    ][$app] ?? null;
    $empty = ['ok' => false, 'day' => null, 'week' => null];
    if (!$src) return $empty;
    try {
        $db = ($src[0])();
        if (!$db instanceof PDO) return $empty;
        [, $table, $net, $at, $user] = $src;
        $cols = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $db->quote($table))->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!$cols) return $empty;
        $hasValue = in_array('ad_value', $cols, true) && in_array('ad_price', $cols, true);
        $window = static function (string $interval) use ($db, $table, $net, $at, $user, $hasValue): array {
            $v = $hasValue ? "SUM(ad_value='valued') valued, SUM(ad_value='non_valued') non_valued, SUM(IF(ad_value='valued', ad_price, 0)) revenue" : "NULL valued, NULL non_valued, NULL revenue";
            $row = $db->query("SELECT COUNT(*) served, COUNT(DISTINCT {$user}) users, SUM({$net}='monetag') monetag, SUM({$net}='richads') richads, SUM({$net}='adsgram') adsgram, {$v}
                                 FROM {$table} WHERE status='consumed' AND {$at} >= NOW() - INTERVAL {$interval}")->fetch(PDO::FETCH_ASSOC) ?: [];
            $served = (int) ($row['served'] ?? 0);
            $revenue = $row['revenue'] === null ? null : round((float) $row['revenue'], 4);
            $known = (int) ($row['valued'] ?? 0) + (int) ($row['non_valued'] ?? 0);
            return [
                'served' => $served, 'users' => (int) ($row['users'] ?? 0),
                'monetag' => (int) ($row['monetag'] ?? 0), 'richads' => (int) ($row['richads'] ?? 0),
                'adsgram' => (int) ($row['adsgram'] ?? 0),
                'valued' => $row['valued'] === null ? null : (int) $row['valued'],
                'valued_rate' => $known > 0 ? round(((int) $row['valued']) / $known * 100) : null,
                'revenue_usd' => $revenue,
                'ecpm_usd' => ($revenue !== null && (int) ($row['valued'] ?? 0) > 0) ? round($revenue / (int) $row['valued'] * 1000, 2) : null,
                'per_user' => (int) ($row['users'] ?? 0) > 0 ? round($served / (int) $row['users'], 1) : 0,
            ];
        };
        return ['ok' => true, 'day' => $window('1 DAY'), 'week' => $window('7 DAY')];
    } catch (Throwable $e) {
        error_log('waizAdMetrics ' . $app . ': ' . $e->getMessage());
        return $empty;
    }
}

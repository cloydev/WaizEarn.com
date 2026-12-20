<?php
declare(strict_types=1);

/**
 * The hub's tables live alongside the platform's, so this is the platform's
 * connection. A separate pool would double the connection count for no gain and
 * would make the cross-app earner join impossible.
 */
function whDb(): PDO
{
    static $db = null;
    if ($db instanceof PDO) return $db;
    $db = getDB();
    return $db;
}

/** Every hub table, created on demand so a fresh install self-heals. */
function whEnsureSchema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = whDb();
        $q = $db->prepare('SELECT COUNT(*) FROM information_schema.tables
                            WHERE table_schema = DATABASE() AND table_name = ?');
        $q->execute(['wh_apps']);
        if ((int) $q->fetchColumn() > 0) {
            // Keep older installations compatible with the current card editor.
            // Each statement is additive and safe to retry after a partial deploy.
            $columns = whRows('SHOW COLUMNS FROM wh_apps');
            $known = array_fill_keys(array_map(static fn(array $r): string => (string) $r['Field'], $columns), true);
            $upgrades = [
                // t.me/<bot>/<short name> opens the Mini App itself (BotFather › Mini Apps).
                'app_short_name' => "ALTER TABLE wh_apps ADD app_short_name VARCHAR(32) NULL AFTER startapp",
                'startapp_enabled' => "ALTER TABLE wh_apps ADD startapp_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER startapp",
                'card_effect' => "ALTER TABLE wh_apps ADD card_effect VARCHAR(20) NOT NULL DEFAULT 'none' AFTER badge_label",
                'is_recommended' => "ALTER TABLE wh_apps ADD is_recommended TINYINT(1) NOT NULL DEFAULT 0 AFTER card_effect",
                'supported_languages' => "ALTER TABLE wh_apps ADD supported_languages VARCHAR(255) NULL AFTER is_recommended",
                'availability_regions' => "ALTER TABLE wh_apps ADD availability_regions VARCHAR(255) NULL AFTER supported_languages",
                'points_per_peso' => "ALTER TABLE wh_apps ADD points_per_peso DECIMAL(12,4) NOT NULL DEFAULT 1000 AFTER availability_regions",
                'cash_per_peso' => "ALTER TABLE wh_apps ADD cash_per_peso DECIMAL(12,4) NOT NULL DEFAULT 2 AFTER points_per_peso",
                // Where an app's members' balances live (JSON, shared/earned.php
                // waizNormalizeBalanceSource). NULL = the built-in source, if any.
                'balance_source' => "ALTER TABLE wh_apps ADD balance_source TEXT NULL AFTER cash_per_peso",
                // Card design — every value is validated by app/lib/cardstyle.php.
                'card_style'    => "ALTER TABLE wh_apps ADD card_style VARCHAR(20) NOT NULL DEFAULT 'glass' AFTER card_effect",
                'card_size'     => "ALTER TABLE wh_apps ADD card_size VARCHAR(20) NOT NULL DEFAULT 'standard' AFTER card_style",
                'entrance_anim' => "ALTER TABLE wh_apps ADD entrance_anim VARCHAR(20) NOT NULL DEFAULT 'rise' AFTER card_size",
                'hover_effect'  => "ALTER TABLE wh_apps ADD hover_effect VARCHAR(20) NOT NULL DEFAULT 'lift' AFTER entrance_anim",
                'badge_style'   => "ALTER TABLE wh_apps ADD badge_style VARCHAR(20) NOT NULL DEFAULT 'pill' AFTER hover_effect",
                // One timestamp works across hosts whose MySQL time zones differ.
                // It is interpreted as Asia/Manila in the editor and as Unix
                // time everywhere else. Zero means the status is manual.
                'status_until'  => "ALTER TABLE wh_apps ADD status_until BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER status",
            ];
            foreach ($upgrades as $column => $sql) {
                if (!isset($known[$column])) $db->exec($sql);
            }
            // A tagline is a sentence, not a label. The column shipped at 28
            // characters while the editor accepted 120, so every longer tagline
            // an operator typed was truncated by MySQL on the way in.
            foreach ($columns as $col) {
                if ((string) $col['Field'] !== 'tagline') continue;
                if (preg_match('/varchar\((\d+)\)/i', (string) $col['Type'], $m) && (int) $m[1] < 120) {
                    try { $db->exec('ALTER TABLE wh_apps MODIFY tagline VARCHAR(120) NULL'); }
                    catch (Throwable $e) { error_log('Hub schema (tagline): ' . $e->getMessage()); }
                }
            }

            // card_effect shipped as ENUM('none','glow','shimmer','pulse'). The effect
            // list now grows in app/lib/cardstyle.php, so the column is a validated
            // VARCHAR; an ENUM would reject every new effect with a silent '' write.
            foreach ($columns as $col) {
                if ((string) $col['Field'] === 'card_effect' && stripos((string) $col['Type'], 'enum(') === 0) {
                    try { $db->exec("ALTER TABLE wh_apps MODIFY card_effect VARCHAR(20) NOT NULL DEFAULT 'none'"); }
                    catch (Throwable $e) { error_log('Hub schema (card_effect): ' . $e->getMessage()); }
                }
            }

            // One-time card design seed. Every app upgraded from the old schema starts
            // on the plain default design, which looks exactly like the old cards, so
            // the new design system would be invisible until an admin opened each app.
            // This gives the known apps a finished design ONCE (flag in wh_settings),
            // and only to a row whose six design fields are all still at their default.
            // Badges are never set here: a label like "NEW" is a claim only an admin makes.
            try {
                $seeded = $db->query("SELECT `value` FROM wh_settings WHERE `key` = 'card_design_seeded'")->fetchColumn();
                if ($seeded === false) {
                    $designs = [
                        'learnify' => ['gradient', 'holo',    'standard', 'zoom',  'tilt', 'pill'],
                        'hearnify' => ['neon',     'neon',    'standard', 'rise',  'glow', 'glow'],
                        'paldearn' => ['glass',    'aurora',  'standard', 'slide', 'tilt', 'corner'],
                        'tracearn' => ['outline',  'shimmer', 'standard', 'fade',  'lift', 'pill'],
                    ];
                    $seed = $db->prepare("UPDATE wh_apps SET card_style = ?, card_effect = ?, card_size = ?,
                                                 entrance_anim = ?, hover_effect = ?, badge_style = ?
                                           WHERE slug = ? AND card_style = 'glass' AND card_effect = 'none'
                                             AND card_size = 'standard' AND entrance_anim = 'rise'
                                             AND hover_effect = 'lift' AND badge_style = 'pill'");
                    foreach ($designs as $slug => $d) {
                        $seed->execute([$d[0], $d[1], $d[2], $d[3], $d[4], $d[5], $slug]);
                    }
                    $db->prepare("INSERT INTO wh_settings(`key`,`value`) VALUES('card_design_seeded', ?)
                                  ON DUPLICATE KEY UPDATE `value` = `value`")->execute([date('Y-m-d H:i:s')]);
                }
            } catch (Throwable $e) { error_log('Hub schema (card design seed): ' . $e->getMessage()); }

            // Upcoming games (owner, 2026-12-19: "add Tracearn, SlumberLoot, Fusearn … our new games that upcoming … in our
            // main index"). ONCE (flag upcoming_games_seeded): each is listed as Coming soon — shown on waizearn.com, the hub's
            // More apps and apps.waizearn.com, never opened, never counted in money (status coming_soon). Tracearn's row is
            // only made visible while it is still the hidden coming-soon row; a row an admin has changed since is left alone,
            // and so is everything after this one run (Mini App Hub › Applications decides from then on).
            try {
                $upcoming = $db->query("SELECT `value` FROM wh_settings WHERE `key` = 'upcoming_games_seeded'")->fetchColumn();
                if ($upcoming === false) {
                    $db->exec("UPDATE wh_apps SET is_active = 1 WHERE slug = 'tracearn' AND status = 'coming_soon' AND is_active = 0");
                    $add = $db->prepare("INSERT INTO wh_apps (slug, name, tagline, bot_username, startapp, startapp_enabled, logo_url, accent_hex,
                                                card_style, card_effect, status, status_until, is_active, sort_order)
                                         SELECT ?, ?, ?, ?, 'hub', 1, ?, ?, ?, ?, 'coming_soon', 0, 1, ? FROM DUAL
                                          WHERE NOT EXISTS (SELECT 1 FROM wh_apps WHERE slug = ?)");
                    foreach ([
                        ['tracearn', 'Tracearn', 'Trace routes and collect rewards.', 'tracearn_bot', 'assets/img/apps/tracearn.svg', '#16C7C9', 'outline', 'shimmer', 4],
                        ['slumberloot', 'SlumberLoot', 'Our upcoming partner game, arriving 2027.', 'slumberloot_bot', 'assets/img/apps/slumberloot.svg', '#7C3AED', 'gradient', 'aurora', 5],
                        ['fusearn', 'Fusearn', 'A new Waiz Earn game is on its way.', '', 'assets/img/apps/fusearn.svg', '#FF7A2F', 'neon', 'shimmer', 6],
                    ] as $g) $add->execute([$g[0], $g[1], $g[2], $g[3], $g[4], $g[5], $g[6], $g[7], $g[8], $g[0]]);
                    $db->prepare("INSERT INTO wh_settings(`key`,`value`) VALUES('upcoming_games_seeded', ?)
                                  ON DUPLICATE KEY UPDATE `value` = `value`")->execute([date('Y-m-d H:i:s')]);
                }
            } catch (Throwable $e) { error_log('Hub schema (upcoming games): ' . $e->getMessage()); }

            // The public website's settings used to live in their own migration
            // file. On an installation that already had wh_apps this early
            // return meant they were never created at all, and the public page
            // had no settings to read.
            try {
                $db->exec('CREATE TABLE IF NOT EXISTS wh_site_settings (
                    setting_key   VARCHAR(64)  NOT NULL PRIMARY KEY,
                    setting_value TEXT         NULL,
                    updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                                               ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            } catch (Throwable $e) { error_log('Hub schema (site settings): ' . $e->getMessage()); }

            // App economies are intentionally different. These defaults encode
            // the active mechanics; administrators may change them afterwards.
            // Hearn Coin is 1,500 = P1, not 1,000 — an install seeded from the
            // old schema file has it wrong and every Hearnify balance it shows
            // is 50% too large until this runs.
            $db->exec("UPDATE wh_apps SET cash_per_peso=1 WHERE slug='hearnify' AND cash_per_peso=2");
            $db->exec("UPDATE wh_apps SET points_per_peso=1500 WHERE slug='hearnify' AND points_per_peso=1000");

            // The stock "{peso} paid out this week" line showed a typed ₱48,200 —
            // a figure no ledger backs (every settled Learnify payout ever adds up
            // to less). An UNTOUCHED stock row now reads the real, settled total;
            // a line the operator has edited is theirs and is left alone.
            try {
                $db->exec("UPDATE wh_ticker_lines
                              SET template = '{paid_total} paid out to members so far', peso_value = NULL
                            WHERE template = '{peso} paid out this week' AND peso_value = 48200.00");
            } catch (Throwable $e) {
                // uniq_template: the real line already exists, so retire the typed one.
                try {
                    $db->exec("UPDATE wh_ticker_lines SET is_active = 0
                                WHERE template = '{peso} paid out this week' AND peso_value = 48200.00");
                } catch (Throwable $e2) { error_log('Hub schema (ticker): ' . $e2->getMessage()); }
            }
            return;
        }

        $sql = (string) @file_get_contents(dirname(__DIR__) . '/sql/schema.sql');
        if ($sql === '') return;
        // Strip line comments before splitting: a comment above a statement
        // otherwise swallows it into a chunk that looks like pure commentary.
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*\n/', (string) $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') continue;
            try { $db->exec($stmt); } catch (Throwable $e) { error_log('Hub schema: ' . $e->getMessage()); }
        }
    } catch (Throwable $e) {
        error_log('Hub schema check: ' . $e->getMessage());
    }
}

function whRows(string $sql, array $params = []): array
{
    $st = whDb()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function whRow(string $sql, array $params = []): ?array
{
    $st = whDb()->prepare($sql);
    $st->execute($params);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r === false ? null : $r;
}

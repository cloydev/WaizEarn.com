<?php
declare(strict_types=1);
/**
 * Waiz Earn — public website settings API.
 *
 * The app cards are NOT here. They live in wh_apps and are managed in
 * Mini App Hub > Applications, which is the only writer for them; duplicating
 * that here would give the same table two owners.
 *
 * This owns everything else the public index shows: the headline, the trust
 * chips, the community links and how the activity panel behaves.
 *
 * Every text field may be left BLANK, which is not the same as empty — blank
 * means "use the translated string", so a site with no overrides is still fully
 * translated. That is why nothing here is stored with a hard-coded English
 * default baked in.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/**
 * key => [group, label, type, help, max]
 * Anything not on this list cannot be written from here.
 */
const WS_FIELDS = [
    // ---- hero --------------------------------------------------------------
    'hero_eyebrow' => ['hero', 'Eyebrow',            'text', 'Small line above the headline.', 60],
    'hero_title_1' => ['hero', 'Headline line 1',    'text', 'Plain colour.', 40],
    'hero_title_2' => ['hero', 'Headline line 2',    'text', 'Gradient.', 40],
    'hero_title_3' => ['hero', 'Headline line 3',    'text', 'Gradient, same line as 2.', 40],
    'hero_lede'    => ['hero', 'Supporting sentence','area', 'One or two lines. Say what it is, not how good it is.', 220],
    'hero_cta'     => ['hero', 'Primary button',     'text', 'Opens the app chooser.', 30],
    'hero_cta_2'   => ['hero', 'Secondary button',   'text', '', 30],

    // ---- trust -------------------------------------------------------------
    'trust_show'   => ['trust', 'Show the trust row', 'bool', '', 1],
    'trust_1'      => ['trust', 'Chip 1',             'text', 'Carries the verified badge.', 28],
    'trust_2'      => ['trust', 'Chip 2',             'text', '', 28],
    'trust_3'      => ['trust', 'Chip 3',             'text', '', 28],

    // ---- activity ----------------------------------------------------------
    'activity_show'        => ['activity', 'Show the panel',     'bool', '', 1],
    'activity_rows'        => ['activity', 'Rows per tab',       'int',  'Between 3 and 12.', 12],
    'activity_show_wallet' => ['activity', 'Show wallet marks',  'bool', 'Hidden on narrow phones regardless.', 1],
    'activity_show_avatar' => ['activity', 'Show avatars',       'bool', 'Only ever shows a picture the account already publishes.', 1],
    'activity_window'      => ['activity', 'Top earners window', 'select', 'Completed Monday–Sunday earnings, including paid ranking prizes. Shared with the Mini App Hub.', 20],

    // ---- links -------------------------------------------------------------
    'channel_url'  => ['links', 'Telegram channel', 'url', 'Announcements link in the footer and help page.', 255],
    'support_url'  => ['links', 'Support link',     'url', 'Blank uses the Learnify bot chat.', 255],

    // ---- page --------------------------------------------------------------
    'status_strip_show' => ['page', 'Show the status chip',  'bool', 'Derived from real app status, never hard-coded.', 1],
    'showcase_autoplay' => ['page', 'App carousel autoplay', 'bool', 'Respects reduced-motion regardless.', 1],
];

const WS_GROUPS = [
    'hero'     => 'Hero',
    'trust'    => 'Trust row',
    'activity' => 'Live activity',
    'links'    => 'Community links',
    'page'     => 'Page options',
];

/** The closed list each 'select' field may hold. Blank means the first option. */
const WS_OPTIONS = [
    'activity_window' => [
        'last_week'  => 'Completed last week (Monday–Sunday)',
    ],
];

function wsEnsureTable(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS wh_site_settings (
        setting_key   VARCHAR(64) NOT NULL PRIMARY KEY,
        setting_value TEXT NULL,
        updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

function wsRead(PDO $db): array
{
    $out = [];
    foreach ($db->query('SELECT setting_key, setting_value FROM wh_site_settings') as $r) {
        $out[(string) $r['setting_key']] = (string) ($r['setting_value'] ?? '');
    }
    return $out;
}

try {
    $db = getDB();
    if (!$db) throw new DomainException('Database unavailable.');
    wsEnsureTable($db);

    if ($op === 'list') {
        $live = wsRead($db);
        $fields = [];
        foreach (WS_FIELDS as $key => [$group, $label, $type, $help, $max]) {
            $fields[] = [
                'key' => $key, 'group' => $group, 'label' => $label,
                'type' => $type, 'help' => $help, 'max' => $max,
                'value' => $live[$key] ?? '',
                'options' => WS_OPTIONS[$key] ?? null,
            ];
        }
        dashJson(['success' => true, 'fields' => $fields, 'groups' => WS_GROUPS]);
    }

    if ($op === 'save') {
        $changed = [];
        $st = $db->prepare('INSERT INTO wh_site_settings(setting_key, setting_value) VALUES(?, ?)
                            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');

        foreach ((array) ($input['values'] ?? []) as $key => $raw) {
            if (!isset(WS_FIELDS[$key])) continue;                 // closed list
            [$group, $label, $type, $help, $max] = WS_FIELDS[$key];
            $v = is_string($raw) ? trim($raw) : (string) $raw;

            if ($type === 'bool') {
                $v = ($v === '1' || $v === 'true' || $v === 'on') ? '1' : '0';
            } elseif ($type === 'int') {
                if ($v !== '' && !is_numeric($v)) throw new DomainException("$label must be a number.");
                $n = (int) $v;
                if ($key === 'activity_rows' && ($n < 3 || $n > 12)) {
                    throw new DomainException('Rows per tab must be between 3 and 12. Fewer than three is not a list; more than twelve turns the card into a page.');
                }
                $v = (string) $n;
            } elseif ($type === 'select') {
                if ($v !== '' && !isset(WS_OPTIONS[$key][$v])) {
                    throw new DomainException("$label must be one of the listed options.");
                }
            } elseif ($type === 'url') {
                if ($v !== '' && !preg_match('~^https://~i', $v)) {
                    throw new DomainException("$label must start with https:// — a plain link here would send visitors over an unencrypted connection.");
                }
                if (mb_strlen($v) > $max) throw new DomainException("$label is too long.");
            } else {
                // Text may be blank on purpose: blank restores the translation.
                if (mb_strlen($v) > $max) {
                    throw new DomainException("$label must be $max characters or fewer. It is " . mb_strlen($v) . '.');
                }
                // Copy is echoed escaped, but tags in a headline are always a mistake.
                if ($v !== strip_tags($v)) throw new DomainException("$label cannot contain HTML.");
            }

            $st->execute([$key, $v]);
            $changed[] = $key;
        }

        if (!$changed) throw new DomainException('Nothing to save.');
        dashJson([
            'success' => true,
            'message' => count($changed) . ' setting(s) saved. Blank text falls back to the translated wording.',
            'values'  => wsRead($db),
        ]);
    }

    if ($op === 'reset_group') {
        $group = (string) ($input['group'] ?? '');
        if (!isset(WS_GROUPS[$group])) throw new DomainException('Unknown section.');
        $st = $db->prepare('UPDATE wh_site_settings SET setting_value = ? WHERE setting_key = ?');
        $n = 0;
        foreach (WS_FIELDS as $key => [$g, , $type]) {
            if ($g !== $group) continue;
            // Toggles reset to on; text resets to blank, i.e. back to the translation.
            $st->execute([$type === 'bool' ? '1' : ($type === 'int' ? '5' : ''), $key]);
            $n++;
        }
        dashJson(['success' => true, 'message' => WS_GROUPS[$group] . " reset to defaults ($n fields).", 'values' => wsRead($db)]);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 422);

} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Waiz site settings: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That could not be saved.'], 500);
}

<?php
declare(strict_types=1);

/**
 * Hearnify access — who can get in, and what stops them.
 *
 * Three things that all answer "why can I not open the app":
 *   1. the stage (live / maintenance / coming soon),
 *   2. the admin demo bypass, so whoever is fixing it can still get in,
 *   3. the ad-block / DNS guard, which blocks a device that is filtering ads.
 *
 * The maintenance WINDOW itself is not written here. It is written by
 * api/maintenance.php, which is admin-only and already writes the shared
 * protected/maintenance.json; a second writer for one flag file is how two
 * consoles end up disagreeing about whether an app is open.
 */

require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 3) . '/shared/maintenance.php';
require_once __DIR__ . '/_admin.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/** Telegram ids, one per line or comma separated, de-duplicated and capped. */
function hfAccessIds(string $raw): string
{
    $out = [];
    foreach (preg_split('/[^0-9]+/', $raw) ?: [] as $piece) {
        if ($piece === '') continue;
        $out[$piece] = true;
        if (count($out) >= 40) break;
    }
    return implode(',', array_keys($out));
}

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    $db = getHearnifyDB();

    if ($op === 'load') {
        $s = hfSettings();

        // The stage lives in wh_apps and is edited in Mini App Hub. Read only
        // here on purpose — one editor per field.
        $stage = ['status' => 'active', 'until' => 0];
        try {
            $row = getDB()->query("SELECT status, status_until FROM wh_apps WHERE slug = 'hearnify'")->fetch(PDO::FETCH_ASSOC) ?: [];
            if ($row) $stage = ['status' => (string) $row['status'], 'until' => (int) $row['status_until']];
        } catch (Throwable $e) { /* the hub table is optional on a fresh install */ }

        dashJson(['success' => true,
            'stage'       => $stage,
            'maintenance' => waizMaintenanceAll()['hearnify'] ?? ['on' => false, 'starts_at' => 0, 'until' => 0, 'message' => ''],
            'settings'    => [
                'admin_demo_bypass'     => (int) ($s['admin_demo_bypass'] ?? 1),
                'admin_demo_ids'        => (string) ($s['admin_demo_ids'] ?? ''),
                'admin_stage_badge'     => (int) ($s['admin_stage_badge'] ?? 1),
                'admin_stage_badge_side'=> ((string) ($s['admin_stage_badge_side'] ?? 'right') === 'left') ? 'left' : 'right',
                'adguard_enabled'       => (int) ($s['adguard_enabled'] ?? 0),
                'adguard_block_mode'    => ((string) ($s['adguard_block_mode'] ?? 'block') === 'warn') ? 'warn' : 'block',
                'adguard_min_failures'  => (int) ($s['adguard_min_failures'] ?? 2),
                'adguard_probe_hosts'   => (string) ($s['adguard_probe_hosts'] ?? 'libtl.com,richinfo.co'),
                'adguard_control_url'   => (string) ($s['adguard_control_url'] ?? ''),
                'adguard_grace_minutes' => (int) ($s['adguard_grace_minutes'] ?? 60),
                'adguard_dns_label'     => (string) ($s['adguard_dns_label'] ?? 'Google Public DNS'),
                'adguard_dns_primary'   => (string) ($s['adguard_dns_primary'] ?? '8.8.8.8'),
                'adguard_dns_secondary' => (string) ($s['adguard_dns_secondary'] ?? '8.8.4.4'),
            ],
            'blocked' => hfAccessBlockedCount($db),
        ]);
    }

    if ($op === 'save_demo') {
        hfAdminSetting($db, 'admin_demo_bypass', !empty($input['admin_demo_bypass']) ? '1' : '0', 'int');
        hfAdminSetting($db, 'admin_demo_ids', hfAccessIds((string) ($input['admin_demo_ids'] ?? '')), 'string');
        hfAdminSetting($db, 'admin_stage_badge', !empty($input['admin_stage_badge']) ? '1' : '0', 'int');
        hfAdminSetting($db, 'admin_stage_badge_side',
            ((string) ($input['admin_stage_badge_side'] ?? 'right') === 'left') ? 'left' : 'right', 'string');
        dashJson(['success' => true, 'message' => 'Admin access saved.']);
    }

    /*
     * The ad-block guard.
     *
     * `adguard_min_failures` is the number that decides whether a real player
     * is locked out by mistake, so it is clamped to at least 2: one failed
     * probe is a flaky network, not a filtered one. The control probe is what
     * separates "this device blocks ads" from "this device is offline", and a
     * verdict is never reached without it.
     */
    if ($op === 'save_adguard') {
        $hosts = [];
        foreach (preg_split('/[\s,]+/', (string) ($input['adguard_probe_hosts'] ?? '')) ?: [] as $h) {
            $h = strtolower(trim($h));
            if ($h === '') continue;
            if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $h)) throw new DomainException('“' . $h . '” is not a host name.');
            $hosts[$h] = true;
            if (count($hosts) >= 8) break;
        }
        if (!empty($input['adguard_enabled']) && count($hosts) < 2) {
            throw new DomainException('Give the guard at least two ad hosts to probe, or a single outage becomes a lockout.');
        }
        $min = max(2, min(count($hosts) ?: 2, (int) ($input['adguard_min_failures'] ?? 2)));
        hfAdminSetting($db, 'adguard_enabled',      !empty($input['adguard_enabled']) ? '1' : '0', 'int');
        hfAdminSetting($db, 'adguard_block_mode',   ((string) ($input['adguard_block_mode'] ?? 'block') === 'warn') ? 'warn' : 'block', 'string');
        hfAdminSetting($db, 'adguard_min_failures', (string) $min, 'int');
        hfAdminSetting($db, 'adguard_probe_hosts',  implode(',', array_keys($hosts)), 'string');
        hfAdminSetting($db, 'adguard_control_url',  mb_substr(trim((string) ($input['adguard_control_url'] ?? '')), 0, 200), 'string');
        hfAdminSetting($db, 'adguard_grace_minutes',(string) max(1, min(1440, (int) ($input['adguard_grace_minutes'] ?? 60))), 'int');
        hfAdminSetting($db, 'adguard_dns_label',    mb_substr(trim((string) ($input['adguard_dns_label'] ?? '')), 0, 60), 'string');
        hfAdminSetting($db, 'adguard_dns_primary',  mb_substr(trim((string) ($input['adguard_dns_primary'] ?? '')), 0, 60), 'string');
        hfAdminSetting($db, 'adguard_dns_secondary',mb_substr(trim((string) ($input['adguard_dns_secondary'] ?? '')), 0, 60), 'string');
        dashJson(['success' => true, 'message' => 'Ad-block guard saved. Admin and demo sessions always bypass it.']);
    }

    /* Who the guard has judged lately, so a lockout is visible rather than reported. */
    if ($op === 'verdicts') {
        $rows = [];
        try {
            $q = $db->prepare("SELECT e.user_id, e.event_type, e.severity, e.details_json, e.created_at, u.username, u.first_name
                                 FROM hf_security_events e
                                 LEFT JOIN hf_users u ON u.id = e.user_id
                                WHERE e.event_type LIKE 'adguard%'
                                ORDER BY e.id DESC LIMIT 40");
            $q->execute();
            $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            // The column names differ across installs; an empty list is the
            // honest answer, not a 500 on a diagnostics panel.
            error_log('Hearnify adguard verdicts: ' . $e->getMessage());
        }
        foreach ($rows as &$r) {
            $r['who'] = $r['username'] ? '@' . $r['username'] : ((string) ($r['first_name'] ?: 'Listener'));
            unset($r['username'], $r['first_name']);
        }
        unset($r);
        dashJson(['success' => true, 'verdicts' => $rows]);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify access admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That change could not be saved.'], 500);
}

/** How many listeners the guard is currently holding out. Never fatal. */
function hfAccessBlockedCount(PDO $db): int
{
    try {
        return (int) $db->query("SELECT COUNT(DISTINCT user_id) FROM hf_security_events
                                  WHERE event_type LIKE 'adguard%' AND created_at > (NOW() - INTERVAL 1 DAY)")->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

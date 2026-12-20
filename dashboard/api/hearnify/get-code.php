<?php
declare(strict_types=1);

/**
 * Hearnify Get Code — the fragment funnel.
 *
 * Learnify's Get Code is a link-shortener claim counter. Hearnify's is
 * music-native instead: a code is assembled from FRAGMENTS, and each fragment
 * is handed over after a verified listen on a different track plus a reward
 * break. This endpoint manages the dials and the runs; the app owns the
 * reveal itself, which is why nothing here can mint or complete a code.
 *
 * SCHEMA OWNERSHIP
 * The two tables are created here with CREATE TABLE IF NOT EXISTS so the
 * manager works on a database where the app has not run yet. They are the same
 * shape the app writes — see hfCodeEnsureSchema() — and DDL never runs inside a
 * transaction.
 */

require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/_admin.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/** The run and fragment tables. Swallowed DDL: a locked table must not 500 the page. */
function hfCodeEnsureSchema(PDO $db): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS hf_code_runs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            run_uuid CHAR(32) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            code_value VARCHAR(64) NOT NULL DEFAULT '',
            fragments_total TINYINT UNSIGNED NOT NULL DEFAULT 4,
            fragments_done TINYINT UNSIGNED NOT NULL DEFAULT 0,
            reward_points INT UNSIGNED NOT NULL DEFAULT 0,
            reward_php DECIMAL(10,2) NOT NULL DEFAULT 0,
            reward_streak INT UNSIGNED NOT NULL DEFAULT 0,
            available_cycle_after BIGINT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('open','ready','claimed','expired') NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NULL DEFAULT NULL,
            claimed_at DATETIME NULL DEFAULT NULL,
            UNIQUE KEY uq_hfcr_uuid (run_uuid),
            KEY idx_hfcr_user (user_id, status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $columns = $db->query('SHOW COLUMNS FROM hf_code_runs')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!in_array('reward_streak', $columns, true)) {
            $db->exec('ALTER TABLE hf_code_runs ADD COLUMN reward_streak INT UNSIGNED NOT NULL DEFAULT 0 AFTER reward_php');
        }
        if (!in_array('available_cycle_after', $columns, true)) {
            $db->exec('ALTER TABLE hf_code_runs ADD COLUMN available_cycle_after BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER reward_streak');
        }
    } catch (Throwable $e) { error_log('hf_code_runs: ' . $e->getMessage()); }
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS hf_code_fragments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            run_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            position TINYINT UNSIGNED NOT NULL,
            fragment VARCHAR(16) NOT NULL DEFAULT '',
            provider VARCHAR(30) NOT NULL DEFAULT '',
            track_id VARCHAR(191) NOT NULL DEFAULT '',
            cycle_uuid CHAR(32) NOT NULL DEFAULT '',
            revealed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hfcf_slot (run_id, position),
            UNIQUE KEY uq_hfcf_track (run_id, track_id),
            KEY idx_hfcf_user (user_id, revealed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { error_log('hf_code_fragments: ' . $e->getMessage()); }
}

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    if (function_exists('waizLocaleEngine')) waizLocaleEngine();
    $db = getHearnifyDB();
    hfCodeEnsureSchema($db);

    if ($op === 'load') {
        $s = hfSettings();
        $set = [
            'code_enabled'           => (int) ($s['getcode_enabled'] ?? 1),
            'code_fragments'         => (int) ($s['getcode_fragments'] ?? 4),
            'code_fragment_length'   => (int) ($s['getcode_fragment_length'] ?? 3),
            /* Read-only on this screen, and marked so. It IS listen_cycle_seconds
               — the app has one definition of a verified listen — and the screen
               used to offer it as an input that the save then dropped on the
               floor. Edited on Rewards → Listening & Cash. */
            'code_fragment_seconds'  => (int) ($s['listen_cycle_seconds'] ?? 60),
            /* Also read-only, and structural: hf_code_fragments carries
               UNIQUE(run_id, track_id), so one fragment per track is enforced by
               the table, not by a setting. A checkbox here could never turn it
               off, which is why there is no longer one. */
            'code_unique_tracks'     => 1,
            'code_ad_per_fragment'   => (int) ($s['getcode_require_ad'] ?? 1),
            'code_reward_points'     => (int) ($s['getcode_reward_points'] ?? 2500),
            'code_reward_cash_php'   => (float) ($s['getcode_reward_php'] ?? 0),
            'code_reward_streak'     => (int) ($s['getcode_reward_streak'] ?? 0),
            'code_cooldown_minutes'  => (int) ($s['getcode_cooldown_minutes'] ?? 60),
            'code_expiry_hours'      => (int) ceil(((int) ($s['getcode_expiry_minutes'] ?? 180)) / 60),
            'code_daily_max'         => (int) ($s['getcode_daily_limit'] ?? 3),
        ];

        $stats = ['open' => 0, 'claimed_today' => 0, 'expired_today' => 0];
        try {
            $stats['open']          = (int) $db->query("SELECT COUNT(*) FROM hf_code_runs WHERE status='open'")->fetchColumn();
            $stats['claimed_today'] = (int) $db->query("SELECT COUNT(*) FROM hf_code_runs WHERE status='claimed' AND DATE(claimed_at)=CURDATE()")->fetchColumn();
            $stats['expired_today'] = (int) $db->query("SELECT COUNT(*) FROM hf_code_runs WHERE status='expired' AND DATE(created_at)=CURDATE()")->fetchColumn();
        } catch (Throwable $e) { }

        dashJson(['success' => true, 'settings' => $set, 'stats' => $stats,
            // What one completed code is worth where the reward was authored.
            'reward_label' => hfAdminMoney((float) $set['code_reward_cash_php']),
        ]);
    }

    if ($op === 'save_settings') {
        $fragments = max(2, min(8, (int) ($input['code_fragments'] ?? 4)));
        hfAdminSetting($db, 'getcode_enabled',          !empty($input['code_enabled']) ? '1' : '0', 'int');
        hfAdminSetting($db, 'getcode_fragments',        (string) $fragments, 'int');
        hfAdminSetting($db, 'getcode_fragment_length', (string) max(2, min(6, (int) ($input['code_fragment_length'] ?? 3))), 'int');
        // Floored at 30s: a fragment cheaper than a verified listen would turn
        // the funnel into a tap counter, which is the mechanic it replaced.
        hfAdminSetting($db, 'getcode_require_ad',      !empty($input['code_ad_per_fragment']) ? '1' : '0', 'int');
        hfAdminSetting($db, 'getcode_reward_points',   (string) max(0, min(5000000, (int) ($input['code_reward_points'] ?? 0))), 'int');
        hfAdminSetting($db, 'getcode_reward_php',      (string) max(0, min(5000, (float) ($input['code_reward_cash_php'] ?? 0))), 'float');
        hfAdminSetting($db, 'getcode_reward_streak',  (string) max(0, min(100, (int) ($input['code_reward_streak'] ?? 0))), 'int');
        hfAdminSetting($db, 'getcode_cooldown_minutes',(string) max(0, min(1440, (int) ($input['code_cooldown_minutes'] ?? 60))), 'int');
        hfAdminSetting($db, 'getcode_expiry_minutes',  (string) max(10, min(1440, (int) ($input['code_expiry_hours'] ?? 3) * 60)), 'int');
        hfAdminSetting($db, 'getcode_daily_limit',     (string) max(1, min(50, (int) ($input['code_daily_max'] ?? 3))), 'int');
        dashJson(['success' => true, 'message' => 'Get Code saved. Runs already open keep the fragment count they started with.']);
    }

    /* Who is mid-code right now, newest first, with how far along they are. */
    if ($op === 'runs') {
        $status = (string) ($input['status'] ?? 'open');
        if (!in_array($status, ['open', 'claimed', 'expired'], true)) $status = 'open';
        $q = $db->prepare('SELECT r.id, r.user_id, r.fragments_total, r.fragments_done, r.status,
                                  r.created_at AS started_at, r.expires_at, r.claimed_at,
                                  u.username, u.first_name
                             FROM hf_code_runs r
                             LEFT JOIN hf_users u ON u.id = r.user_id
                            WHERE r.status = ?
                            ORDER BY r.id DESC LIMIT 60');
        $q->execute([$status]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['id']       = (int) $r['id'];
            $r['user_id']  = (int) $r['user_id'];
            $r['found']    = (int) $r['fragments_done'];
            $r['required'] = max(1, (int) $r['fragments_total']);
            $r['percent']  = (int) floor($r['found'] / $r['required'] * 100);
            $r['who']      = $r['username'] ? '@' . $r['username'] : ((string) ($r['first_name'] ?: 'Listener'));
            // The code itself is deliberately NOT selected: a support agent who
            // can read a code can hand one out without the listening.
            unset($r['username'], $r['first_name'], $r['fragments_done'], $r['fragments_total']);
        }
        unset($r);
        dashJson(['success' => true, 'status' => $status, 'runs' => $rows]);
    }

    /*
     * Expire one run. The only run operation an admin gets: a stuck listener is
     * freed to start again, and nothing is credited — completing a code stays
     * something only real listening can do.
     */
    if ($op === 'expire_run') {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) throw new DomainException('Choose a run.');
        $q = $db->prepare("UPDATE hf_code_runs SET status='expired' WHERE id = ? AND status IN ('open','ready')");
        $q->execute([$id]);
        if ($q->rowCount() === 0) throw new DomainException('That run is no longer open.');
        dashJson(['success' => true, 'message' => 'Run expired. The listener can start a new code.']);
    }

    /* Housekeeping: close everything already past its own expiry. */
    if ($op === 'expire_stale') {
        $q = $db->query("UPDATE hf_code_runs SET status='expired'
                          WHERE status IN ('open','ready') AND expires_at IS NOT NULL AND expires_at < NOW()");
        $n = $q->rowCount();
        dashJson(['success' => true, 'message' => $n > 0 ? ($n . ' stale run' . ($n === 1 ? '' : 's') . ' closed.') : 'Nothing was stale.']);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify get-code admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That change could not be saved.'], 500);
}

<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Db;

/**
 * Waiz Promoters (rebuilt 2026-11-19) — schema, settings and time helpers.
 *
 * Every table is `pm_*` and is created here, additively (CREATE TABLE IF NOT EXISTS + guarded ADD COLUMN), the first
 * time any entry point runs. The retired programme is removed once by Purge::oldProgramme (its `wpr_*` tables, files
 * and media — owner's request, 2026-11-19). On the live host these tables sit in the main database (promoters/lib/Db.php).
 */
final class Schema
{
    public const VERSION = 11;

    public static function ensure(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        $marker = self::markerFile();
        if (is_file($marker) && (int) @file_get_contents($marker) === self::VERSION) {
            return;
        }
        $pdo = Db::pdo();
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $sql = [
            "CREATE TABLE IF NOT EXISTS pm_settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NOT NULL, updated_at DATETIME NOT NULL) $t",
            "CREATE TABLE IF NOT EXISTS pm_members (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, telegram_id BIGINT UNSIGNED NOT NULL,
                first_name VARCHAR(64) NOT NULL DEFAULT '', last_name VARCHAR(64) NOT NULL DEFAULT '', tg_username VARCHAR(64) NOT NULL DEFAULT '',
                photo_url VARCHAR(512) NOT NULL DEFAULT '', locale VARCHAR(8) NOT NULL DEFAULT 'en', country CHAR(2) NOT NULL DEFAULT '',
                currency CHAR(3) NOT NULL DEFAULT 'PHP', status VARCHAR(12) NOT NULL DEFAULT 'active', bot_status VARCHAR(12) NOT NULL DEFAULT 'unknown',
                notify TINYINT(1) NOT NULL DEFAULT 1, invite_code VARCHAR(16) NOT NULL,
                tiktok_handle VARCHAR(32) NULL, tiktok_status VARCHAR(12) NOT NULL DEFAULT 'none', tiktok_followers INT UNSIGNED NULL,
                tiktok_nickname VARCHAR(80) NOT NULL DEFAULT '', tiktok_avatar VARCHAR(600) NOT NULL DEFAULT '', tiktok_verified_at DATETIME NULL,
                agent_status VARCHAR(12) NOT NULL DEFAULT 'none', agent_handle VARCHAR(24) NULL, agent_rate_micro INT UNSIGNED NULL,
                agent_since DATETIME NULL, handle_changed_at DATETIME NULL, created_at DATETIME NOT NULL, last_seen_at DATETIME NOT NULL,
                UNIQUE KEY uq_pm_members_tg (telegram_id), UNIQUE KEY uq_pm_members_code (invite_code),
                UNIQUE KEY uq_pm_members_handle (agent_handle), UNIQUE KEY uq_pm_members_tiktok (tiktok_handle), KEY idx_pm_members_agent (agent_status)) $t",
            "CREATE TABLE IF NOT EXISTS pm_sessions (token_hash CHAR(64) NOT NULL PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, KEY idx_pm_sessions_member (member_id), KEY idx_pm_sessions_exp (expires_at)) $t",
            "CREATE TABLE IF NOT EXISTS pm_devices (device_key CHAR(32) NOT NULL, member_id BIGINT UNSIGNED NOT NULL, hw VARCHAR(32) NOT NULL DEFAULT '',
                net VARCHAR(48) NOT NULL DEFAULT '', flags VARCHAR(8) NOT NULL DEFAULT '', first_seen DATETIME NOT NULL, last_seen DATETIME NOT NULL,
                PRIMARY KEY (device_key, member_id), KEY idx_pm_devices_member (member_id), KEY idx_pm_devices_net (net)) $t",
            "CREATE TABLE IF NOT EXISTS pm_nets (member_id BIGINT UNSIGNED NOT NULL, net VARCHAR(48) NOT NULL, first_seen DATETIME NOT NULL, last_seen DATETIME NOT NULL,
                PRIMARY KEY (member_id, net), KEY idx_pm_nets_net (net, last_seen)) $t",
            "CREATE TABLE IF NOT EXISTS pm_tiktok_checks (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                handle VARCHAR(32) NOT NULL DEFAULT '', code VARCHAR(16) NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'draft',
                attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0, next_check_at DATETIME NULL, last_checked_at DATETIME NULL, last_result VARCHAR(160) NOT NULL DEFAULT '',
                bio VARCHAR(255) NOT NULL DEFAULT '', followers INT UNSIGNED NULL, nickname VARCHAR(80) NOT NULL DEFAULT '', avatar VARCHAR(600) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL, submitted_at DATETIME NULL, decided_at DATETIME NULL, decided_by VARCHAR(64) NOT NULL DEFAULT '',
                reason VARCHAR(255) NOT NULL DEFAULT '', KEY idx_pm_tt_member (member_id), KEY idx_pm_tt_due (status, next_check_at)) $t",
            "CREATE TABLE IF NOT EXISTS pm_campaigns (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(120) NOT NULL, brief TEXT NOT NULL,
                rules TEXT NOT NULL, views_per_usd INT UNSIGNED NOT NULL DEFAULT 5000, min_views INT UNSIGNED NOT NULL DEFAULT 5000,
                max_usd DECIMAL(10,2) NOT NULL DEFAULT 50.00, status VARCHAR(10) NOT NULL DEFAULT 'active', budget_usd DECIMAL(12,2) NULL,
                sort INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) $t",
            "CREATE TABLE IF NOT EXISTS pm_clips (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                campaign_id INT UNSIGNED NOT NULL DEFAULT 0, video_id VARCHAR(32) NOT NULL, url VARCHAR(255) NOT NULL, author VARCHAR(32) NOT NULL DEFAULT '',
                caption VARCHAR(500) NOT NULL DEFAULT '', thumb VARCHAR(600) NOT NULL DEFAULT '', posted_at DATETIME NULL, status VARCHAR(12) NOT NULL DEFAULT 'review',
                views BIGINT UNSIGNED NOT NULL DEFAULT 0, paid_views BIGINT UNSIGNED NOT NULL DEFAULT 0, auto_views BIGINT UNSIGNED NULL, auto_read_at DATETIME NULL,
                bio_ok TINYINT NULL, reward_micro BIGINT NOT NULL DEFAULT 0, is_public TINYINT(1) NOT NULL DEFAULT 1, featured TINYINT(1) NOT NULL DEFAULT 0,
                reason VARCHAR(255) NOT NULL DEFAULT '', reviewed_by VARCHAR(64) NOT NULL DEFAULT '', reviewed_at DATETIME NULL,
                recounts TINYINT UNSIGNED NOT NULL DEFAULT 0, recount_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_pm_clips_video (video_id), KEY idx_pm_clips_member (member_id, created_at), KEY idx_pm_clips_status (status, created_at),
                KEY idx_pm_clips_public (is_public, status, reviewed_at)) $t",
            "CREATE TABLE IF NOT EXISTS pm_invites (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, agent_id BIGINT UNSIGNED NOT NULL,
                telegram_id BIGINT UNSIGNED NOT NULL, first_name VARCHAR(64) NOT NULL DEFAULT '', source VARCHAR(12) NOT NULL DEFAULT '',
                apps VARCHAR(80) NOT NULL DEFAULT '', device_key CHAR(32) NULL, hw VARCHAR(32) NOT NULL DEFAULT '', net VARCHAR(48) NOT NULL DEFAULT '',
                flags VARCHAR(8) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, opened_at DATETIME NULL, verdict VARCHAR(16) NULL, verdict_at DATETIME NULL,
                override VARCHAR(8) NULL, qualified_at DATETIME NULL, ads_total INT UNSIGNED NOT NULL DEFAULT 0, last_ads_day DATE NULL,
                UNIQUE KEY uq_pm_invites_tg (telegram_id), KEY idx_pm_invites_agent (agent_id, created_at), KEY idx_pm_invites_q (agent_id, qualified_at),
                KEY idx_pm_invites_open (opened_at, verdict)) $t",
            "CREATE TABLE IF NOT EXISTS pm_invite_ads (telegram_id BIGINT UNSIGNED NOT NULL, day DATE NOT NULL, app VARCHAR(12) NOT NULL,
                ads INT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL, PRIMARY KEY (telegram_id, day, app), KEY idx_pm_iads_day (day)) $t",
            "CREATE TABLE IF NOT EXISTS pm_ledger (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                kind VARCHAR(12) NOT NULL, ref VARCHAR(96) NOT NULL, amount_micro BIGINT NOT NULL, state VARCHAR(10) NOT NULL,
                release_at DATETIME NULL, note VARCHAR(255) NOT NULL DEFAULT '', created_at DATETIME NOT NULL,
                UNIQUE KEY uq_pm_ledger_ref (ref), KEY idx_pm_ledger_member (member_id, created_at), KEY idx_pm_ledger_release (state, release_at)) $t",
            "CREATE TABLE IF NOT EXISTS pm_wallets (member_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, method VARCHAR(12) NOT NULL, account_enc TEXT NOT NULL,
                account_mask VARCHAR(64) NOT NULL DEFAULT '', account_name VARCHAR(80) NOT NULL DEFAULT '', account_fp CHAR(64) NOT NULL DEFAULT '',
                changed_at DATETIME NOT NULL, KEY idx_pm_wallets_fp (account_fp)) $t",
            "CREATE TABLE IF NOT EXISTS pm_payouts (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                cycle VARCHAR(16) NOT NULL, amount_micro BIGINT NOT NULL, method VARCHAR(12) NOT NULL, account_enc TEXT NOT NULL,
                account_mask VARCHAR(64) NOT NULL DEFAULT '', account_name VARCHAR(80) NOT NULL DEFAULT '', status VARCHAR(12) NOT NULL DEFAULT 'scheduled',
                flags VARCHAR(64) NOT NULL DEFAULT '', due_by DATE NOT NULL, created_at DATETIME NOT NULL, paid_at DATETIME NULL,
                reference VARCHAR(160) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '', handled_by VARCHAR(64) NOT NULL DEFAULT '',
                UNIQUE KEY uq_pm_payouts_cycle (member_id, cycle), KEY idx_pm_payouts_status (status, created_at)) $t",
            "CREATE TABLE IF NOT EXISTS pm_missions (member_id BIGINT UNSIGNED NOT NULL, mission VARCHAR(8) NOT NULL, period VARCHAR(10) NOT NULL,
                target INT UNSIGNED NOT NULL, reward_micro BIGINT NOT NULL, claimed_at DATETIME NOT NULL, PRIMARY KEY (member_id, mission, period)) $t",
            "CREATE TABLE IF NOT EXISTS pm_agent_apps (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                status VARCHAR(10) NOT NULL DEFAULT 'pending', answers TEXT NOT NULL, invites INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
                decided_at DATETIME NULL, decided_by VARCHAR(64) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '',
                KEY idx_pm_apps_member (member_id), KEY idx_pm_apps_status (status, created_at)) $t",
            "CREATE TABLE IF NOT EXISTS pm_daily (member_id BIGINT UNSIGNED NOT NULL, day DATE NOT NULL, ads_micro BIGINT NOT NULL DEFAULT 0,
                invite_ads INT UNSIGNED NOT NULL DEFAULT 0, clip_micro BIGINT NOT NULL DEFAULT 0, mission_micro BIGINT NOT NULL DEFAULT 0,
                PRIMARY KEY (member_id, day), KEY idx_pm_daily_day (day)) $t",
            "CREATE TABLE IF NOT EXISTS pm_settlements (day DATE NOT NULL PRIMARY KEY, agents INT UNSIGNED NOT NULL DEFAULT 0, ads INT UNSIGNED NOT NULL DEFAULT 0,
                amount_micro BIGINT NOT NULL DEFAULT 0, factor DECIMAL(6,4) NOT NULL DEFAULT 1.0000, created_at DATETIME NOT NULL) $t",
            "CREATE TABLE IF NOT EXISTS pm_outbox (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                chat_id BIGINT NOT NULL, kind VARCHAR(24) NOT NULL, text TEXT NOT NULL, buttons TEXT NULL, status VARCHAR(8) NOT NULL DEFAULT 'queued',
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, sent_at DATETIME NULL, error VARCHAR(160) NOT NULL DEFAULT '',
                dedupe VARCHAR(96) NULL, UNIQUE KEY uq_pm_outbox_dedupe (dedupe), KEY idx_pm_outbox_status (status, id)) $t",
            "CREATE TABLE IF NOT EXISTS pm_webhook_events (update_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, received_at DATETIME NOT NULL) $t",
            "CREATE TABLE IF NOT EXISTS pm_events (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, actor VARCHAR(64) NOT NULL, action VARCHAR(48) NOT NULL,
                subject VARCHAR(64) NOT NULL DEFAULT '', data TEXT NULL, created_at DATETIME NOT NULL, KEY idx_pm_events_subject (subject), KEY idx_pm_events_at (created_at)) $t",
            // Support (v4): one conversation per member; author member|team.
            "CREATE TABLE IF NOT EXISTS pm_support (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                author VARCHAR(8) NOT NULL, topic VARCHAR(16) NOT NULL DEFAULT 'general', body VARCHAR(1000) NOT NULL, actor VARCHAR(64) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL, KEY idx_pm_support_member (member_id, id)) $t",
            "CREATE TABLE IF NOT EXISTS pm_support_threads (member_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, status VARCHAR(10) NOT NULL DEFAULT 'open',
                topic VARCHAR(16) NOT NULL DEFAULT 'general', last_author VARCHAR(8) NOT NULL DEFAULT 'member', last_at DATETIME NOT NULL,
                member_seen_id BIGINT UNSIGNED NOT NULL DEFAULT 0, team_seen_id BIGINT UNSIGNED NOT NULL DEFAULT 0, KEY idx_pm_support_status (status, last_at)) $t",
            // Build your own app/game requests (v5, 2026-11-24): the idea, optional photos, the team's decision and contact.
            "CREATE TABLE IF NOT EXISTS pm_build_requests (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                message VARCHAR(2000) NOT NULL, images TEXT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', contact VARCHAR(64) NOT NULL DEFAULT '',
                note VARCHAR(500) NOT NULL DEFAULT '', actor VARCHAR(64) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, decided_at DATETIME NULL,
                KEY idx_pm_build_member (member_id, id), KEY idx_pm_build_status (status, id)) $t",
            // The member's own invite card (v6, 2026-11-25): /editinvite edits it, /myinvite sends it (InviteCard).
            "CREATE TABLE IF NOT EXISTS pm_invite_cards (member_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, title VARCHAR(120) NOT NULL DEFAULT '',
                body VARCHAR(1000) NOT NULL DEFAULT '', image VARCHAR(80) NOT NULL DEFAULT '', file_id VARCHAR(255) NOT NULL DEFAULT '',
                buttons TEXT NULL, updated_at DATETIME NOT NULL) $t",
            // Promote your link (v10, 2026-11-29): a member asks the team to post their referral link or app in the Waiz
            // communities (Promo) — what to post, where, the price per post at the time, and the team's decision.
            "CREATE TABLE IF NOT EXISTS pm_promo_requests (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
                kind VARCHAR(10) NOT NULL DEFAULT 'referral', name VARCHAR(60) NOT NULL, link VARCHAR(500) NOT NULL, title VARCHAR(100) NOT NULL,
                body VARCHAR(600) NOT NULL DEFAULT '', button VARCHAR(24) NOT NULL DEFAULT '', images TEXT NULL, communities VARCHAR(200) NOT NULL DEFAULT '',
                price_usd DECIMAL(8,2) NOT NULL DEFAULT 0, status VARCHAR(10) NOT NULL DEFAULT 'pending', contact VARCHAR(64) NOT NULL DEFAULT '',
                note VARCHAR(500) NOT NULL DEFAULT '', actor VARCHAR(64) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, decided_at DATETIME NULL,
                KEY idx_pm_promo_member (member_id, id), KEY idx_pm_promo_status (status, id)) $t",
        ];
        foreach ($sql as $q) $pdo->exec($q);
        // v7 (owner, 2026-11-26): managers — members the team selects in Dashboard › Promoters › Members, agent or not.
        // Only managers may use /myinvite and /editinvite, and they earn from their invited friends' ads like agents.
        self::addColumns($pdo, 'pm_members', ['manager' => 'TINYINT(1) NOT NULL DEFAULT 0', 'manager_since' => 'DATETIME NULL',
            'manager_by' => "VARCHAR(64) NOT NULL DEFAULT ''"]);
        if (!$pdo->query("SHOW INDEX FROM pm_members WHERE Key_name = 'idx_pm_members_manager'")->fetch()) $pdo->exec('ALTER TABLE pm_members ADD KEY idx_pm_members_manager (manager)');
        // v9 (owner, 2026-11-27): the manager desk (Desk) — the team's access switch, the manager's own 4-digit PIN (hash),
        // desk sessions, and one claim per withdrawal a manager settles (UNIQUE app + ref: never two decisions on one request).
        self::addColumns($pdo, 'pm_members', ['desk' => 'TINYINT(1) NOT NULL DEFAULT 0', 'desk_since' => 'DATETIME NULL', 'desk_by' => "VARCHAR(64) NOT NULL DEFAULT ''",
            'desk_pin' => "VARCHAR(255) NOT NULL DEFAULT ''", 'desk_fails' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0', 'desk_locked_until' => 'DATETIME NULL']);
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_desk_sessions (token_hash CHAR(64) NOT NULL PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, KEY idx_pm_desk_sessions_member (member_id)) $t");
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_desk_actions (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
            app VARCHAR(8) NOT NULL, ref VARCHAR(64) NOT NULL, action VARCHAR(10) NOT NULL, state VARCHAR(10) NOT NULL DEFAULT 'working',
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0, telegram_id BIGINT UNSIGNED NOT NULL DEFAULT 0, user_name VARCHAR(80) NOT NULL DEFAULT '',
            method VARCHAR(40) NOT NULL DEFAULT '', amount DECIMAL(14,2) NOT NULL DEFAULT 0, currency VARCHAR(8) NOT NULL DEFAULT '',
            usd_micro BIGINT NOT NULL DEFAULT 0, earn_micro BIGINT NOT NULL DEFAULT 0, ref4 CHAR(4) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL, done_at DATETIME NULL, UNIQUE KEY uq_pm_desk_request (app, ref), KEY idx_pm_desk_member (member_id, done_at),
            KEY idx_pm_desk_state (state, created_at)) $t");
        // v8 (owner, 2026-11-27): the network rule is gone ("agent or manager can invite their family … inside the 1 internet
        // connection") and a friend who joined in the last late_join_days days counts — so every recent invite flagged
        // "same_network" or "existing_user" that nobody decided by hand is judged again by the worker, once.
        if (!Cfg::state('rejudge_v8')) {
            $pdo->exec("UPDATE pm_invites SET verdict = NULL, verdict_at = NULL WHERE verdict IN ('same_network', 'existing_user') AND override IS NULL
                        AND qualified_at IS NULL AND created_at >= UTC_TIMESTAMP() - INTERVAL 60 DAY");
            Cfg::setState('rejudge_v8', Day::utcNow());
        }
        // v11 (01-WaizEarn kit part 4, 2026-12-19): My admin anonymity (Anonymity). A session remembers how it was made
        // (Telegram launch data or the local demo) and when Telegram signed it; one stored answer per idempotency key;
        // per chat + member freezes after drift during a write (the team's private alerts); opaque audit rows (30 days).
        self::addColumns($pdo, 'pm_sessions', ['kind' => "VARCHAR(8) NOT NULL DEFAULT 'tg'", 'auth_at' => 'DATETIME NULL']);
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_anon_requests (idem CHAR(64) NOT NULL PRIMARY KEY, member_id BIGINT UNSIGNED NOT NULL,
            chat_ref CHAR(22) NOT NULL, desired TINYINT(1) NOT NULL, result TEXT NOT NULL, created_at DATETIME NOT NULL, KEY idx_pm_anon_requests_at (created_at)) $t");
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_anon_freeze (chat_id BIGINT NOT NULL, member_id BIGINT UNSIGNED NOT NULL, reason VARCHAR(24) NOT NULL DEFAULT '',
            detail VARCHAR(255) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, cleared_at DATETIME NULL, cleared_by VARCHAR(64) NOT NULL DEFAULT '',
            PRIMARY KEY (chat_id, member_id), KEY idx_pm_anon_freeze_open (cleared_at)) $t");
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_anon_audit (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, actor_ref CHAR(22) NOT NULL,
            chat_ref CHAR(22) NOT NULL, request_id VARCHAR(16) NOT NULL DEFAULT '', before_anon TINYINT(1) NULL, after_anon TINYINT(1) NULL,
            desired TINYINT(1) NOT NULL, outcome VARCHAR(24) NOT NULL, digest VARCHAR(16) NOT NULL DEFAULT '', created_at DATETIME NOT NULL,
            KEY idx_pm_anon_audit_at (created_at)) $t");
        Campaigns::seed();
        // v4 (2026-11-19): the automatic payout starts at $2 (was $5) — a saved $5 from before follows the new default.
        if (!Cfg::state('min_payout_2')) {
            if ((float) Cfg::get('min_payout_usd') === 5.0) Cfg::save(['min_payout_usd' => 2.0], 'system');
            Cfg::setState('min_payout_2', Day::utcNow());
        }
        @file_put_contents($marker, (string) self::VERSION);
    }

    /** Add the columns a table does not have yet (never changes or drops one). */
    private static function addColumns(\PDO $pdo, string $table, array $columns): void
    {
        $have = array_flip(array_map('strtolower', $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(\PDO::FETCH_COLUMN)));
        foreach ($columns as $name => $definition) if (!isset($have[strtolower($name)])) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$name` $definition");
    }

    /** One marker per database, so a dev machine switching databases installs again. */
    private static function markerFile(): string
    {
        $dir = WAIZ_ROOT . '/protected';
        if (!is_dir($dir) || !is_writable($dir)) $dir = sys_get_temp_dir();
        try { $db = (string) Db::pdo()->query('SELECT DATABASE()')->fetchColumn(); } catch (Throwable $e) { $db = 'x'; }
        return $dir . '/promoters-v2-schema-' . substr(hash('sha256', $db), 0, 12) . '.marker';
    }
}

/** Programme settings (Dashboard › Promoters › Settings), stored as one JSON document. */
final class Cfg
{
    public const DEFAULTS = [
        'enabled' => true,
        // TikTok profile check: seconds after the member asks, then an admin decides
        'check_schedule' => [0, 60, 120, 180, 300, 480, 720, 1200, 1800],
        // clips
        'views_per_usd' => 5000, 'clip_min_views' => 5000, 'clip_max_usd' => 50.0, 'clip_max_age_days' => 14,
        'clip_hold_days' => 7, 'recount_after_days' => 7, 'recounts' => 1, 'bio_text' => 'apps.waizearn.com', 'bio_required' => true,
        // invites & agents
        'agent_min_invites' => 10, 'agent_rate_usd' => 0.50, 'agent_tiers' => [[50000, 1.00]], 'qualify_min_ads' => 3,
        'ads_hold_days' => 7, 'busy_guard' => false, 'daily_budget_usd' => 0.0,
        // a friend who joined Waiz at most this many days before opening the agent's link still counts (2026-11-27; 0 = only
        // brand-new people). The network rule (same_network_blocks, network_window_days) was removed the same day.
        'late_join_days' => 7,
        // missions
        'daily_target' => 5, 'daily_reward' => 10.0, 'daily_currency' => 'PHP',
        'weekly_target' => 200, 'weekly_reward' => 300.0, 'weekly_currency' => 'PHP', 'missions_hold_days' => 3,
        // one-time bonus for the first counted friends (the agent-application goal): ₱10 = $0.17 at ₱60 per $1
        'first_reward' => 10.0, 'first_currency' => 'PHP',
        // payouts
        'min_payout_usd' => 2.0, 'business_days' => 3, 'methods' => ['paypal', 'gcash', 'maya', 'ton'], 'wallet_review_hours' => 24,
        // display
        'earn_up_to_usd' => 10.0,
        // the manager desk (2026-11-27): US$ a selected manager earns per US$1 of withdrawals they pay (owner: "0.2 every $1")
        'desk_pay_usd' => 0.20,
        // Promote your link (2026-11-29): the price of one post in one community (owner: "user inquire $2 per post")
        'promo_post_usd' => 2.0,
        // My admin anonymity (01-WaizEarn kit part 4, 2026-12-19): members switch their OWN "Remain anonymous" in the groups
        // connected to @waizearn_bot (Settings › My communities). Off until the team turns it on.
        'admin_anon' => false,
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) return self::$cache;
        $saved = [];
        try {
            $raw = Db::value("SELECT v FROM pm_settings WHERE k = 'program'");
            $saved = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        } catch (Throwable $e) {}
        return self::$cache = self::clean(array_replace(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS)));
    }

    public static function get(string $key): mixed { return self::all()[$key] ?? self::DEFAULTS[$key] ?? null; }

    /** Save a patch from the manager. Values are clamped; unknown keys are ignored. */
    public static function save(array $patch, string $actor): array
    {
        $next = self::clean(array_replace(self::all(), array_intersect_key($patch, self::DEFAULTS)));
        Db::run("INSERT INTO pm_settings (k, v, updated_at) VALUES ('program', ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = VALUES(updated_at)",
            [json_encode($next, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        self::$cache = null;
        Log::event($actor, 'settings.save', 'program', array_intersect_key($patch, self::DEFAULTS));
        return self::all();
    }

    private static function clean(array $c): array
    {
        $num = static fn($v, float $lo, float $hi): float => max($lo, min($hi, (float) $v));
        $int = static fn($v, int $lo, int $hi): int => (int) max($lo, min($hi, (int) $v));
        $c['enabled'] = (bool) $c['enabled'];
        $sched = array_values(array_unique(array_map('intval', (array) $c['check_schedule'])));
        sort($sched);
        $c['check_schedule'] = array_slice(array_values(array_filter($sched, static fn($s) => $s >= 0 && $s <= 86400)), 0, 20) ?: self::DEFAULTS['check_schedule'];
        $c['views_per_usd'] = $int($c['views_per_usd'], 100, 1_000_000);
        $c['clip_min_views'] = $int($c['clip_min_views'], 0, 10_000_000);
        $c['clip_max_usd'] = round($num($c['clip_max_usd'], 0, 10000), 2);
        $c['clip_max_age_days'] = $int($c['clip_max_age_days'], 1, 365);
        $c['clip_hold_days'] = $int($c['clip_hold_days'], 0, 60);
        $c['recount_after_days'] = $int($c['recount_after_days'], 1, 90);
        $c['recounts'] = $int($c['recounts'], 0, 5);
        $c['bio_text'] = mb_substr(trim((string) $c['bio_text']), 0, 60) ?: 'apps.waizearn.com';
        $c['bio_required'] = (bool) $c['bio_required'];
        $c['agent_min_invites'] = $int($c['agent_min_invites'], 0, 10000);
        $c['agent_rate_usd'] = round($num($c['agent_rate_usd'], 0, 100), 4);
        $tiers = [];
        foreach ((array) $c['agent_tiers'] as $t) {
            if (!is_array($t) || count($t) < 2) continue;
            $tiers[] = [$int($t[0], 1, 1_000_000_000), round($num($t[1], 0, 100), 4)];
        }
        usort($tiers, static fn($a, $b) => $a[0] <=> $b[0]);
        $c['agent_tiers'] = array_slice($tiers, 0, 8);
        $c['qualify_min_ads'] = $int($c['qualify_min_ads'], 0, 1000);
        $c['ads_hold_days'] = $int($c['ads_hold_days'], 0, 60);
        $c['busy_guard'] = (bool) $c['busy_guard'];
        $c['daily_budget_usd'] = round($num($c['daily_budget_usd'], 0, 1_000_000), 2);
        $c['late_join_days'] = $int($c['late_join_days'], 0, 30);
        foreach (['daily', 'weekly'] as $m) {
            $c[$m . '_target'] = $int($c[$m . '_target'], 1, 100000);
            $c[$m . '_reward'] = round($num($c[$m . '_reward'], 0, 1_000_000), 2);
            $c[$m . '_currency'] = in_array($c[$m . '_currency'], ['PHP', 'USD'], true) ? $c[$m . '_currency'] : 'PHP';
        }
        $c['missions_hold_days'] = $int($c['missions_hold_days'], 0, 60);
        $c['first_reward'] = round($num($c['first_reward'], 0, 1_000_000), 2);
        $c['first_currency'] = in_array($c['first_currency'], ['PHP', 'USD'], true) ? $c['first_currency'] : 'PHP';
        $c['min_payout_usd'] = round($num($c['min_payout_usd'], 0.5, 10000), 2);
        $c['business_days'] = $int($c['business_days'], 0, 30);
        $c['methods'] = array_values(array_intersect(['paypal', 'gcash', 'maya', 'ton'], (array) $c['methods'])) ?: ['paypal', 'gcash', 'maya', 'ton'];
        $c['wallet_review_hours'] = $int($c['wallet_review_hours'], 0, 720);
        $c['earn_up_to_usd'] = round($num($c['earn_up_to_usd'], 0, 100000), 2);
        $c['desk_pay_usd'] = round($num($c['desk_pay_usd'], 0, 1), 4);
        $c['promo_post_usd'] = round($num($c['promo_post_usd'], 0, 10000), 2);
        $c['admin_anon'] = (bool) $c['admin_anon'];
        return $c;
    }

    /** A small key/value store for worker cursors and health (not editable). */
    public static function state(string $key, mixed $default = null): mixed
    {
        try {
            $raw = Db::value('SELECT v FROM pm_settings WHERE k = ?', ['state:' . $key]);
            return is_string($raw) ? json_decode($raw, true) : $default;
        } catch (Throwable $e) { return $default; }
    }

    public static function setState(string $key, mixed $value): void
    {
        Db::run('INSERT INTO pm_settings (k, v, updated_at) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = VALUES(updated_at)',
            ['state:' . $key, json_encode($value, JSON_UNESCAPED_SLASHES)]);
    }
}

/** Manila calendar: days, Mon–Sun weeks, the two payout cycles a month and business days. */
final class Day
{
    public static function tz(): DateTimeZone { static $z = null; return $z ??= new DateTimeZone('Asia/Manila'); }
    public static function now(): DateTimeImmutable { return new DateTimeImmutable('now', self::tz()); }
    public static function today(): string { return self::now()->format('Y-m-d'); }
    public static function parse(string $day): DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $day, self::tz());
        if (!$d || $d->format('Y-m-d') !== $day) throw new ApiError('VALIDATION_FAILED', 'Invalid day.', 422);
        return $d;
    }
    /** [from, to) of a Manila day as UTC 'Y-m-d H:i:s'. */
    public static function utcRange(string $day): array
    {
        $d = self::parse($day);
        $utc = new DateTimeZone('UTC');
        return [$d->setTimezone($utc)->format('Y-m-d H:i:s'), $d->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s')];
    }
    public static function weekKey(?string $day = null): string { return self::parse($day ?? self::today())->format('o-\WW'); }
    public static function weekRange(?string $day = null): array
    {
        $d = self::parse($day ?? self::today());
        $mon = $d->modify('monday this week');
        return [$mon->format('Y-m-d'), $mon->modify('+6 days')->format('Y-m-d')];
    }
    /** The pay cycle a day belongs to: 1–15 → paid on the 16th, 16–end → paid on the 1st. */
    public static function cycle(?string $day = null): array
    {
        $d = self::parse($day ?? self::today());
        $first = (int) $d->format('j') <= 15;
        $start = $first ? $d->modify('first day of this month') : $d->setDate((int) $d->format('Y'), (int) $d->format('n'), 16);
        $end = $first ? $d->setDate((int) $d->format('Y'), (int) $d->format('n'), 15) : $d->modify('last day of this month');
        $run = $end->modify('+1 day');
        return ['key' => $d->format('Y-m') . ($first ? '-A' : '-B'), 'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'),
            'run' => $run->format('Y-m-d'), 'arrive' => self::businessDays($run->format('Y-m-d'), (int) Cfg::get('business_days'))];
    }
    /** The most recent cycle that has ended on $day (16th onward → 1–15 of this month; else 16–end of last month), so a
     *  missed run date still settles the right cycle. */
    public static function lastEndedCycle(?string $day = null): array
    {
        $d = self::parse($day ?? self::today());
        if ((int) $d->format('j') >= 16) return self::cycle($d->format('Y-m') . '-15');
        return self::cycle($d->modify('first day of this month')->modify('-1 day')->format('Y-m-d'));
    }
    public static function businessDays(string $from, int $n): string
    {
        $d = self::parse($from);
        while ($n > 0) { $d = $d->modify('+1 day'); if ((int) $d->format('N') <= 5) $n--; }
        return $d->format('Y-m-d');
    }
    public static function utcNow(): string { return gmdate('Y-m-d H:i:s'); }
    public static function utcPlus(int $seconds): string { return gmdate('Y-m-d H:i:s', time() + $seconds); }
}

/** Money: USD micro-units (1 USD = 1,000,000) and the platform's currency table for local display. */
final class Cash
{
    public const MICRO = 1_000_000;
    public static function micro(float $usd): int { return (int) round($usd * self::MICRO); }
    public static function usd(int $micro): float { return $micro / self::MICRO; }
    /** USD per 1 PHP from Dashboard › Currency Values (₱60 = $1 when nothing is saved). */
    public static function usdPerPhp(): float
    {
        static $r = null;
        if ($r !== null) return $r;
        try {
            require_once WAIZ_ROOT . '/waiz-locale.php';
            $r = (float) (waizCurrency('USD')['rate'] ?? 0);
        } catch (Throwable $e) { $r = 0.0; }
        if ($r <= 0 || $r > 1) $r = 1 / 60;
        return $r;
    }
    public static function phpToMicro(float $php): int { return self::micro($php * self::usdPerPhp()); }
    /** A reward configured in PHP or USD, in micro-dollars. */
    public static function reward(float $amount, string $currency): int { return $currency === 'USD' ? self::micro($amount) : self::phpToMicro($amount); }
    /** What the app shows: USD and the member's currency (rate per USD). */
    public static function view(int $micro, string $currency = 'PHP'): array
    {
        $usd = self::usd($micro);
        $rate = 1.0;
        if ($currency !== 'USD') {
            try {
                require_once WAIZ_ROOT . '/waiz-locale.php';
                $perPhp = (float) (waizCurrency($currency)['rate'] ?? 0);
                $rate = $perPhp > 0 ? $perPhp / self::usdPerPhp() : 0;
            } catch (Throwable $e) { $rate = 0; }
            if ($rate <= 0) { $currency = 'USD'; $rate = 1.0; }
        }
        return ['micro' => $micro, 'usd' => round($usd, 6), 'local' => round($usd * $rate, 4), 'currency' => $currency];
    }
}

/** The audit trail (pm_events). */
final class Log
{
    public static function event(string $actor, string $action, string $subject = '', array $data = []): void
    {
        try {
            Db::run('INSERT INTO pm_events (actor, action, subject, data, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())',
                [mb_substr($actor, 0, 64), mb_substr($action, 0, 48), mb_substr($subject, 0, 64), $data ? json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null]);
        } catch (Throwable $e) { error_log('Promoters event: ' . $e->getMessage()); }
    }
}

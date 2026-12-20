<?php
declare(strict_types=1);
namespace Tracearn;
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/bootstrap.php';
// Schema only. Do not import demo people, game state, balances or administrator settings.
$db=DB::connection();
$db->exec("CREATE DATABASE IF NOT EXISTS tracearn_midnight_players CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
foreach(explode(' ','tr_ad_claims tr_admin_logs tr_announcements tr_cases tr_cash_ledger tr_demo_orders tr_demo_runs tr_express_entries tr_express_rounds tr_league_members tr_league_scores tr_notifications tr_point_ledger tr_redemptions tr_security_events tr_settings tr_solves tr_stamps tr_tickets tr_users tr_win_awards') as $table)
    $db->exec("CREATE TABLE IF NOT EXISTS tracearn_midnight_players.$table LIKE tracearn_midnight_demo.$table");
DB::usePlayers();
DB::query("INSERT IGNORE INTO tr_cases SELECT * FROM tracearn_midnight_demo.tr_cases WHERE id BETWEEN 0 AND 6");
foreach(['paused'=>0,'support'=>1,'tickets'=>1,'ticket_size'=>200,'express_pool'=>1000,'weekly'=>200,'finale'=>1000,'dispatch'=>1,'sponsors'=>0] as $k=>$v)
    DB::query("INSERT IGNORE INTO tr_settings(setting_key,setting_value,updated_at) VALUES(?,?,NOW())",[$k,$v]);
DB::query("CREATE TABLE IF NOT EXISTS tr_identity(
 user_id BIGINT UNSIGNED PRIMARY KEY, identity_hash CHAR(64) NOT NULL UNIQUE,
 invite CHAR(16) NOT NULL UNIQUE, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
DB::query("CREATE UNIQUE INDEX IF NOT EXISTS tr_player_name ON tr_users(username)");
DB::query("CREATE TABLE IF NOT EXISTS tr_dispatch(
 user_id BIGINT UNSIGNED PRIMARY KEY, play_day DATE NOT NULL, tiles VARCHAR(12) NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1, deliveries TINYINT UNSIGNED NOT NULL DEFAULT 0,
 tickets INT UNSIGNED NOT NULL DEFAULT 0, chests INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB");
DB::query("CREATE TABLE IF NOT EXISTS tr_sponsor_sessions(
 id CHAR(32) PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, placement VARCHAR(24) NOT NULL,
 started_at DATETIME NOT NULL, credited_at DATETIME NULL, amount INT NOT NULL DEFAULT 0,
 INDEX user_time(user_id,started_at), INDEX rewards(user_id,credited_at)) ENGINE=InnoDB");
DB::query("CREATE TABLE IF NOT EXISTS tr_challenges(
 user_id BIGINT UNSIGNED PRIMARY KEY, ref CHAR(32) NOT NULL UNIQUE, variant TINYINT UNSIGNED NOT NULL) ENGINE=InnoDB");
echo DB::schema()." ready\n";

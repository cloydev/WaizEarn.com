<?php
declare(strict_types=1);
namespace Tracearn;
// Local, additive upgrade. Never run DDL in the request or inside a wallet transaction.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/bootstrap.php';
DB::connection()->exec("CREATE TABLE IF NOT EXISTS tr_express_rounds (
    starts_at DATETIME PRIMARY KEY,
    pool SMALLINT UNSIGNED NOT NULL CHECK(pool<=1000),
    closed_at DATETIME NULL,
    awarded SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    KEY pending(closed_at,starts_at)
) ENGINE=InnoDB");
DB::connection()->exec("CREATE TABLE IF NOT EXISTS tr_express_entries (
    starts_at DATETIME NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    board VARCHAR(17) NOT NULL,
    picks SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    cleared TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK(cleared<=3),
    score TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK(score<=30),
    scored_at DATETIME(6) DEFAULT NULL,
    place_no TINYINT UNSIGNED DEFAULT NULL,
    award SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    preview_at DATETIME DEFAULT NULL,
    PRIMARY KEY(starts_at,user_id),
    KEY player(user_id,starts_at),
    FOREIGN KEY(starts_at) REFERENCES tr_express_rounds(starts_at)
) ENGINE=InnoDB");
if(DB::one("SHOW COLUMNS FROM tr_express_entries LIKE 'board'")['Type']==='varchar(16)'){
    DB::connection()->exec("ALTER TABLE tr_express_entries MODIFY board VARCHAR(17) NOT NULL");
}
DB::query("INSERT IGNORE INTO tr_settings (setting_key,setting_value,updated_at) VALUES ('express_pool',1000,NOW())");
echo "Night Express installed in ".DB::SCHEMA.PHP_EOL;

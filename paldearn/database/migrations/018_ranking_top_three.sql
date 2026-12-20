CREATE TABLE IF NOT EXISTS pe_rank_prizes_v2 (
 kind VARCHAR(10) NOT NULL,
 period VARCHAR(10) NOT NULL,
 board VARCHAR(32) NOT NULL,
 first_milli BIGINT NOT NULL,
 second_milli BIGINT NOT NULL,
 third_milli BIGINT NOT NULL,
 funded_nano BIGINT NOT NULL,
 bucket VARCHAR(80) NOT NULL UNIQUE,
 status VARCHAR(12) NOT NULL DEFAULT 'funded',
 input_unit VARCHAR(4) NOT NULL DEFAULT 'GOLD',
 input_json LONGTEXT NOT NULL,
 actor VARCHAR(80) NOT NULL,
 reason VARCHAR(500) NOT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY(kind,period,board)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pe_rank_ad_funding_v2 (
 attempt_id CHAR(32) NOT NULL,
 period VARCHAR(10) NOT NULL,
 board VARCHAR(32) NOT NULL,
 amount_nano BIGINT NOT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY(attempt_id,board),
 KEY rank_ad_period(period,board)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE pe_ad_attempts_v2 ADD COLUMN IF NOT EXISTS ranking_game VARCHAR(32) NULL;

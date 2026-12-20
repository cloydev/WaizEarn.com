-- 2026-10-02 / 2026-10-03: Pulse (60-second rhythm runs, power-ups, the weekly
-- Solo + Friends boards, +1 run), the Gift drop and the Listening Tour.
-- Generated from PulseService::schemaStatements() and TourService::schemaStatements();
-- both services apply the same statements at runtime (versioned settings), so
-- this file and the runtime can never disagree. (The Listening Rooms of the
-- unshipped 10-02 build were dropped before release and are not created.)

CREATE TABLE IF NOT EXISTS hf_pulse_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_uuid CHAR(32) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    seed INT UNSIGNED NOT NULL,
    bpm SMALLINT UNSIGNED NOT NULL,
    duration_sec SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    notes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('playing','finished','claimed','expired','void') NOT NULL DEFAULT 'playing',
    hits SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    perfect SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    great SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    good SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    max_combo SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    accuracy DECIMAL(5,2) NOT NULL DEFAULT 0,
    score INT UNSIGNED NOT NULL DEFAULT 0,
    rank_score INT UNSIGNED NOT NULL DEFAULT 0,
    grade CHAR(1) NOT NULL DEFAULT '',
    reward_points INT UNSIGNED NOT NULL DEFAULT 0,
    xp INT UNSIGNED NOT NULL DEFAULT 0,
    flags VARCHAR(120) NOT NULL DEFAULT '',
    started_at DATETIME(3) NOT NULL,
    finished_at DATETIME(3) NULL,
    claimed_at DATETIME NULL,
    UNIQUE KEY uq_hfpr_uuid (run_uuid),
    KEY idx_hfpr_user (user_id, status, claimed_at),
    KEY idx_hfpr_claimed (status, claimed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hf_pulse_profile (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    xp INT UNSIGNED NOT NULL DEFAULT 0,
    level SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    runs INT UNSIGNED NOT NULL DEFAULT 0,
    best_score INT UNSIGNED NOT NULL DEFAULT 0,
    best_combo SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hf_pulse_levels (
    level SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    xp_required INT UNSIGNED NOT NULL DEFAULT 0,
    title VARCHAR(40) NOT NULL DEFAULT '',
    reward_points INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hf_pulse_levels(level,xp_required,title,reward_points) VALUES
    (1,0,'Listener',0),(2,100,'Tapper',50),(3,250,'Groover',100),(4,450,'Rhythm',150),(5,700,'Beatmaker',250),
    (6,1000,'Mixer',300),(7,1400,'Producer',400),(8,1900,'Headliner',500),(9,2500,'Legend',700),(10,3200,'Pulse Master',1000),
    (11,4000,'Encore',1000),(12,5000,'Platinum',1200),(13,6200,'Diamond',1400),(14,7600,'Icon',1700),(15,9200,'Hall of Fame',2000);

CREATE TABLE IF NOT EXISTS hf_pulse_invite_ladder (
    level SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    reward_points INT UNSIGNED NOT NULL DEFAULT 0,
    reward_cash DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hf_pulse_invite_ladder(level,reward_points,reward_cash,active) VALUES (3,500,0,1),(5,1000,0,1),(10,3000,0,1);

CREATE TABLE IF NOT EXISTS hf_pulse_invite_rewards (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inviter_user_id BIGINT UNSIGNED NOT NULL,
    friend_user_id BIGINT UNSIGNED NOT NULL,
    level SMALLINT UNSIGNED NOT NULL,
    reward_points INT UNSIGNED NOT NULL DEFAULT 0,
    reward_cash DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    seen_at DATETIME NULL,
    UNIQUE KEY uq_hfpir (inviter_user_id, friend_user_id, level),
    KEY idx_hfpir_inviter (inviter_user_id, seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hf_pulse_rewards (
    board ENUM('weekly','monthly') NOT NULL,
    place TINYINT UNSIGNED NOT NULL,
    reward_type ENUM('points','cash','streak') NOT NULL DEFAULT 'points',
    reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
    cash_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
    min_score INT UNSIGNED NOT NULL DEFAULT 0,
    min_invites SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (board, place)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hf_pulse_rewards(board,place,reward_type,reward_amount,cash_amount,min_score,min_invites,active) VALUES
    ('weekly',1,'points',6000,0,40000,0,1),('weekly',2,'points',4000,0,30000,0,1),('weekly',3,'points',2500,0,20000,0,1),
    ('weekly',4,'points',1000,0,10000,0,1),('weekly',5,'points',1000,0,10000,0,1),('weekly',6,'points',1000,0,10000,0,1),
    ('weekly',7,'points',1000,0,10000,0,1),('weekly',8,'points',1000,0,10000,0,1),('weekly',9,'points',1000,0,10000,0,1),
    ('weekly',10,'points',1000,0,10000,0,1),
    ('monthly',1,'points',15000,50,150000,3,1),('monthly',2,'points',10000,0,100000,2,1),('monthly',3,'points',6000,0,60000,1,1),
    ('monthly',4,'points',2000,0,30000,1,1),('monthly',5,'points',2000,0,30000,1,1),('monthly',6,'points',2000,0,30000,1,1),
    ('monthly',7,'points',2000,0,30000,1,1),('monthly',8,'points',2000,0,30000,1,1),('monthly',9,'points',2000,0,30000,1,1),
    ('monthly',10,'points',2000,0,30000,1,1);

CREATE TABLE IF NOT EXISTS hf_pulse_bot_counts (
    user_id BIGINT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    board VARCHAR(8) NOT NULL DEFAULT 'solo',
    score INT UNSIGNED NOT NULL DEFAULT 0,
    runs INT UNSIGNED NOT NULL DEFAULT 0,
    invites INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, day, board),
    KEY idx_hfpbc_day (day, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hf_gift_offers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_uuid CHAR(32) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    points INT UNSIGNED NOT NULL DEFAULT 0,
    cash DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('offered','claimed','declined','expired') NOT NULL DEFAULT 'offered',
    created_at DATETIME NOT NULL,
    resolved_at DATETIME NULL,
    UNIQUE KEY uq_hfgo_uuid (offer_uuid),
    KEY idx_hfgo_user (user_id, created_at),
    KEY idx_hfgo_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE hf_pulse_runs ADD COLUMN boost TINYINT(1) NOT NULL DEFAULT 0 AFTER flags;

ALTER TABLE hf_pulse_runs ADD COLUMN shield_ms INT NULL DEFAULT NULL AFTER boost;

ALTER TABLE hf_pulse_runs ADD COLUMN base_points INT UNSIGNED NOT NULL DEFAULT 0 AFTER reward_points;

ALTER TABLE hf_pulse_rewards MODIFY board ENUM('weekly','monthly','friends') NOT NULL;

INSERT IGNORE INTO hf_pulse_rewards(board,place,reward_type,reward_amount,cash_amount,min_score,min_invites,active) VALUES
    ('friends',1,'points',20000,50,40000,0,1),('friends',2,'points',12000,25,30000,0,1),('friends',3,'points',8000,10,20000,0,1),
    ('friends',4,'points',3000,0,10000,0,1),('friends',5,'points',3000,0,10000,0,1),('friends',6,'points',3000,0,10000,0,1),
    ('friends',7,'points',3000,0,10000,0,1),('friends',8,'points',3000,0,10000,0,1),('friends',9,'points',3000,0,10000,0,1),
    ('friends',10,'points',3000,0,10000,0,1);

CREATE TABLE IF NOT EXISTS hf_pulse_extra (
    user_id BIGINT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    granted SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hf_beat_missions(mission_key,title,subtitle,metric,target,beats,award_mode,is_bonus,icon_key,goto_key,sort_order,active)
    VALUES('pulse_3','Play Pulse 3 times','Collect 3 finished 60-second runs','pulse',3,30,'per_unit',0,'pulse','pulse',5,1);

INSERT INTO hf_task_definitions(scope,task_key,title,metric,target_value,reward_type,reward_amount,icon_key,sort_order,active)
    VALUES('season','pulse_20','Play Pulse 30x','pulse_runs',30,'points',0,'pulse',25,1)
    ON DUPLICATE KEY UPDATE title=VALUES(title),metric=VALUES(metric),target_value=VALUES(target_value),active=1;

CREATE TABLE IF NOT EXISTS hf_tour_stops (
    stop_no TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    name VARCHAR(40) NOT NULL DEFAULT '',
    minutes INT UNSIGNED NOT NULL DEFAULT 0,
    reward_min INT UNSIGNED NOT NULL DEFAULT 0,
    reward_max INT UNSIGNED NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hf_tour_stops(stop_no,name,minutes,reward_min,reward_max,active) VALUES
    (1,'Opening Act',20,60,120,1),(2,'Main Stage',60,150,300,1),(3,'Encore',120,300,600,1),
    (4,'Arena',240,600,1200,1),(5,'World Tour',420,1200,2500,1);

CREATE TABLE IF NOT EXISTS hf_tour_chests (
    user_id BIGINT UNSIGNED NOT NULL,
    week_key VARCHAR(16) NOT NULL,
    stop_no TINYINT UNSIGNED NOT NULL,
    points INT UNSIGNED NOT NULL DEFAULT 0,
    lucky TINYINT(1) NOT NULL DEFAULT 0,
    opened_at DATETIME NOT NULL,
    PRIMARY KEY (user_id, week_key, stop_no),
    KEY idx_hftc_week (week_key, opened_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


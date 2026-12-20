-- ============================================================================
--  Hearnify — the Hearn Cash payout QUEUE, and streak as a spendable currency.
--  2026-09-21
--
--  Everything here is also created at runtime by
--  QueueService::ensureSchema() and StreakService::ensureSchema(), which is what
--  actually runs on deploy. This file exists so the shape is reviewable in one
--  place and so an operator can apply it ahead of a release.
--
--  Safe to run more than once.
-- ============================================================================

-- ---------------------------------------------------------------------------
--  1. THE QUEUE
--
--  A request for a payout is a place in line, not a payout. `seed` is
--  crc32('hearn-queue|' || user_id || '|' || request_uuid) and, with the row's
--  age and `jumps`, it is the ONLY input to the position the player is shown —
--  the position itself is never stored, because storing it would let two
--  sources of truth disagree after a settings change.
--
--  Positions run 1000 → 100. 100 or fewer is the special channel. A request is
--  released when the hidden requirement in QueueService is satisfied, and the
--  requirement is not recorded here on purpose: nothing a support agent or an
--  operator can read out of this table tells a player what they are missing.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_cash_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_uuid CHAR(32) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    tier_php DECIMAL(12,2) NOT NULL DEFAULT 0,
    currency_code VARCHAR(8) NOT NULL DEFAULT 'PHP',
    cash_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
    method VARCHAR(40) NOT NULL DEFAULT '',
    payout_encrypted TEXT NULL,
    payout_masked VARCHAR(64) NOT NULL DEFAULT '',
    seed INT UNSIGNED NOT NULL DEFAULT 0,
    jumps INT UNSIGNED NOT NULL DEFAULT 0,
    bonus_php DECIMAL(12,2) NOT NULL DEFAULT 0,
    status ENUM('queued','released','cancelled') NOT NULL DEFAULT 'queued',
    redemption_uuid CHAR(32) NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    released_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY uq_hfcq_uuid (request_uuid),
    KEY idx_hfcq_user (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
--  2. STREAK AS A BALANCE
--
--  hf_users.login_streak and hf_streaks.current_days stay exactly what they
--  were: a consecutive-DAY counter. This column is a different thing that is
--  earned by the same act — a balance, spent on queue jumps and converted into
--  Hearn Cash at 5 = P110.
-- ---------------------------------------------------------------------------
ALTER TABLE hf_users ADD COLUMN streak_balance INT NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS hf_streak_ledger (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    direction ENUM('credit','debit') NOT NULL,
    amount INT NOT NULL DEFAULT 0,
    balance_after INT NOT NULL DEFAULT 0,
    event_type VARCHAR(40) NOT NULL DEFAULT '',
    reference_id VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- The idempotency guard for every claim in this economy. A UNIQUE index,
    -- not a SELECT-then-INSERT, because two tabs can both pass a SELECT.
    UNIQUE KEY uq_hfsl_ref (reference_id),
    KEY idx_hfsl_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
--  3. THE DAILY-MISSION INVITE LADDER
--
--  5 invites = +1 streak; claim it and the same card re-arms at 20 = +2, and
--  so on up. Every claim also puts `beats` on the day's 200-beat ring.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_streak_invite_ladder (
    rung TINYINT UNSIGNED PRIMARY KEY,
    invites INT UNSIGNED NOT NULL DEFAULT 0,
    streak_reward INT UNSIGNED NOT NULL DEFAULT 0,
    beats INT UNSIGNED NOT NULL DEFAULT 30,
    active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hf_streak_invite_ladder(rung,invites,streak_reward,beats) VALUES
    (1,5,1,30),(2,20,2,30),(3,50,3,30),(4,100,5,30),(5,200,8,30),
    (6,350,12,30),(7,500,18,30),(8,800,25,30),(9,1200,40,30),(10,2000,60,30);

INSERT IGNORE INTO hf_beat_missions
    (mission_key,title,subtitle,metric,target,beats,award_mode,is_bonus,icon_key,goto_key,sort_order) VALUES
    ('invite_streak','Invite friends for streak','Each rung pays streak you can spend','invites_total',5,30,'on_complete',1,'streak','invite',6);

-- ---------------------------------------------------------------------------
--  4. ABSENCE
--
--  One row per listener so the warning is sent once per absence spell rather
--  than on every scheduler tick. Warn at 3 days away, zero the BALANCE at 5 —
--  the day counter keeps its own, separate grace rule.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_streak_absence (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    warned_on DATE NULL DEFAULT NULL,
    reset_on DATE NULL DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
--  5. THE STREAK BADGE LADDER, TO 10,000
--
--  The old ladder stopped at 200 days because streak_max_days caps the day
--  counter there. Badges now measure streak EARNED (the ledger's credit total,
--  or the day counter, whichever is higher), which keeps climbing through the
--  invite ladder — so the rungs continue to the operator's 10,000 = 6,000,000
--  points. `days` widens to INT because 10,000 fits in SMALLINT but the next
--  operator edit might not.
-- ---------------------------------------------------------------------------
ALTER TABLE hf_streak_badges MODIFY COLUMN days INT UNSIGNED NOT NULL;

INSERT IGNORE INTO hf_streak_badges(days,name,icon_key,reward_type,reward_amount) VALUES
    (300,'Three hundred','streak','points',30000),
    (500,'Five hundred','streak','points',75000),
    (750,'Seven fifty','streak','points',150000),
    (1000,'One thousand','streak','points',250000),
    (1500,'Fifteen hundred','streak','points',450000),
    (2000,'Two thousand','streak','points',700000),
    (3000,'Three thousand','streak','points',1200000),
    (5000,'Five thousand','streak','points',2400000),
    (7500,'Seven and a half','streak','points',4000000),
    (10000,'Ten thousand','streak','points',6000000);

-- ---------------------------------------------------------------------------
--  6. SETTINGS
--
--  Every tunable this rebuild introduced, so the dashboard has rows to edit.
--  queue_gate_* is the hidden release requirement: it is stored here because it
--  has to be operator-editable, and it is read ONLY inside QueueService — it
--  never reaches a payload, an error message or a status code.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES
    ('hearn_tiers_php','','string',NOW()),
    ('queue_step_seconds','600','int',NOW()),
    ('queue_jump_streak','1','int',NOW()),
    ('queue_bonus_php','55','int',NOW()),
    ('queue_bonus_every','200','int',NOW()),
    ('queue_bonus_max','4','int',NOW()),
    ('queue_gate_base_php','600','int',NOW()),
    ('queue_gate_invites','300','int',NOW()),
    ('queue_gate_songs','20000','int',NOW()),
    ('queue_gate_qualified_only','1','int',NOW()),
    ('queue_song_seconds','180','int',NOW()),
    ('streak_convert_cost','5','int',NOW()),
    ('streak_convert_php','110','int',NOW()),
    ('streak_absence_warn_days','3','int',NOW()),
    ('streak_absence_reset_days','5','int',NOW()),
    ('checkin_streak','1','int',NOW());

-- ============================================================================
--  Hearnify — the Sound Code funnel, Tricks, and the one-charge-per-play
--  energy marker.
--  2026-09-21
--
--  Everything here is also created at runtime by GetCodeService::ensureSchema(),
--  TricksService::ensureSchema() and EnergyService::ensureCycleSchema(), which
--  is what actually runs on deploy. This file exists so the shape is reviewable
--  in one place and so an operator can apply it ahead of a release.
--
--  Safe to run more than once.
-- ============================================================================

-- ---------------------------------------------------------------------------
--  1. ONE ENERGY PER TRACK PLAY
--
--  The charge has two possible moments — the sixtieth verified second and the
--  claim — so "has this play been paid for?" has to be a fact the server owns.
--  This column is that fact, and the conditional UPDATE in
--  EnergyService::chargeForCycle() is what turns it into a lock: two tabs
--  racing the same cycle produce exactly one charge, because the loser changes
--  zero rows.
-- ---------------------------------------------------------------------------
ALTER TABLE hf_listen_cycles
    ADD COLUMN IF NOT EXISTS energy_charged TINYINT(1) NOT NULL DEFAULT 0 AFTER status;

-- ---------------------------------------------------------------------------
--  2. GET CODE — "Sound Code"
--
--  A code is cut into fragments and each fragment is buried in a DIFFERENT
--  track. `code_value` is generated when the run opens and is never sent to the
--  client until every fragment has surfaced — otherwise the fragments after the
--  first would be decoration.
--
--  Nothing here records "progress toward a requirement", because there is no
--  hidden requirement in this mechanic: the work is the listening, and the
--  listening is visible to the player as it happens.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_code_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_uuid CHAR(32) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    code_value VARCHAR(64) NOT NULL DEFAULT '',
    fragments_total TINYINT UNSIGNED NOT NULL DEFAULT 4,
    fragments_done TINYINT UNSIGNED NOT NULL DEFAULT 0,
    reward_points INT UNSIGNED NOT NULL DEFAULT 0,
    reward_php DECIMAL(10,2) NOT NULL DEFAULT 0,
    available_cycle_after BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('open','ready','claimed','expired') NOT NULL DEFAULT 'open',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NULL DEFAULT NULL,
    claimed_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY uq_hfcr_uuid (run_uuid),
    KEY idx_hfcr_user (user_id, status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- uq_hfcf_track is the rule that makes a code a listening SESSION rather than
-- one song on repeat: a track can produce at most one fragment per run.
CREATE TABLE IF NOT EXISTS hf_code_fragments (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
--  3. TRICKS
--
--  The same shape as Learnify's waiz_tricks, because one operator writes both
--  and a Trick that means different things in two apps is a support ticket.
--  `updated_at` is what the client's red dot reads: a guide that was CORRECTED
--  is worth reading again, and a creation-only marker would never say so.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_tricks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(160) NOT NULL DEFAULT '',
    short_desc VARCHAR(300) NOT NULL DEFAULT '',
    blocks LONGTEXT DEFAULT NULL,
    card_mode VARCHAR(16) NOT NULL DEFAULT 'post',
    link_url VARCHAR(500) NOT NULL DEFAULT '',
    active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_hf_tricks_active (active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
--  4. THE DIALS
--
--  Defaults only — hfSettings() already ships these values, so this is for an
--  operator who wants the rows present before the dashboard first opens.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES
    ('getcode_enabled',          '1',    'int',   NOW()),
    ('getcode_fragments',        '4',    'int',   NOW()),
    ('getcode_fragment_length',  '3',    'int',   NOW()),
    ('getcode_reward_points',    '2500', 'int',   NOW()),
    ('getcode_reward_php',       '0',    'float', NOW()),
    ('getcode_expiry_minutes',   '180',  'int',   NOW()),
    ('getcode_cooldown_minutes', '60',   'int',   NOW()),
    ('getcode_daily_limit',      '3',    'int',   NOW()),
    ('getcode_require_ad',       '1',    'int',   NOW()),
    ('tricks_enabled',           '1',    'int',   NOW());

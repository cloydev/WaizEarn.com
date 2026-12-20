-- ============================================================================
--  Hearnify — SONG BOOSTS.
--  2026-09-06
--
--  An admin spots a song carrying the week and puts a multiplier on it: anyone
--  who listens to that song earns more, and the player shows the raised number
--  before they press play.
--
--  Safe to run more than once.
-- ============================================================================

CREATE TABLE IF NOT EXISTS hf_track_boosts (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider      VARCHAR(30)     NOT NULL DEFAULT 'owned_upload',
  track_id      VARCHAR(191)    NOT NULL,
  upload_id     BIGINT UNSIGNED NULL,
  -- The two ways to raise a song, applied as (base * multiplier) + bonus_points.
  -- A multiplier alone gives "x2"; a bonus alone gives "+25"; both compose.
  multiplier    DECIMAL(4,2) UNSIGNED NOT NULL DEFAULT 1.00,
  bonus_points  INT UNSIGNED    NOT NULL DEFAULT 0,
  note          VARCHAR(120)    NOT NULL DEFAULT '',
  -- NULL end date means "until switched off".
  starts_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ends_at       DATETIME        NULL,
  is_active     TINYINT(1)      NOT NULL DEFAULT 1,
  created_by    VARCHAR(60)     NOT NULL DEFAULT 'admin',
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  -- One boost per song. Editing a song's boost updates this row rather than
  -- stacking a second one, so "what is this song worth" always has one answer.
  UNIQUE KEY uniq_track (provider, track_id),
  KEY idx_active (is_active, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The boost that was in force is recorded on the cycle, so a payout can always
-- be explained months later even after the boost is switched off.
ALTER TABLE hf_listen_cycles
  ADD COLUMN IF NOT EXISTS boost_multiplier DECIMAL(4,2) UNSIGNED NOT NULL DEFAULT 1.00,
  ADD COLUMN IF NOT EXISTS boost_bonus INT UNSIGNED NOT NULL DEFAULT 0;

INSERT IGNORE INTO hf_reward_settings (setting_key, setting_value, value_type) VALUES
  -- Ceilings the dashboard cannot be talked past. At 25 points a listen and
  -- roughly P0.06 of ad revenue per rewarded view, a 5x song still pays about
  -- P0.083 against P0.06 earned, so the cap is what keeps a boosted song from
  -- outrunning the ad that funds it. Raise it only with the break-even table.
  ('boost_max_multiplier', '5',   'int'),
  ('boost_max_bonus',      '200', 'int');

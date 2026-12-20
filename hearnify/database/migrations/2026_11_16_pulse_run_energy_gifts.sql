-- @run-on-existing
-- Make completed Pulse runs task-countable before reward collection, charge
-- one listening-energy minute per run, and persist the 1,000-score gift offer.
ALTER TABLE hf_pulse_runs
  ADD COLUMN IF NOT EXISTS start_key CHAR(32) NULL AFTER flags,
  ADD COLUMN IF NOT EXISTS energy_charged TINYINT(1) NOT NULL DEFAULT 0 AFTER start_key;

CREATE UNIQUE INDEX IF NOT EXISTS uq_hfpr_start ON hf_pulse_runs(user_id, start_key);

CREATE TABLE IF NOT EXISTS hf_pulse_score_gifts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_uuid CHAR(32) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  points TINYINT UNSIGNED NOT NULL,
  status ENUM('offered','claimed','declined') NOT NULL DEFAULT 'offered',
  created_at DATETIME(3) NOT NULL,
  resolved_at DATETIME(3) NULL,
  UNIQUE KEY uq_hfpsg_run (run_uuid),
  KEY idx_hfpsg_user (user_id, status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE hf_listen_cycles
  ADD COLUMN IF NOT EXISTS rush_multiplier DECIMAL(4,2) NOT NULL DEFAULT 1.00 AFTER boost_bonus;

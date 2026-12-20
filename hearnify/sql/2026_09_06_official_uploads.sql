-- ============================================================================
--  Hearnify — OFFICIAL (admin-uploaded) songs.
--  2026-09-06
--
--  The app launches with a catalogue rather than an empty player. Songs the
--  operator adds from the dashboard are "official": they are reward-eligible
--  for every listener, where a listener's own upload is play-only.
--
--  Safe to run more than once.
-- ============================================================================

ALTER TABLE hf_user_uploads
  ADD COLUMN IF NOT EXISTS is_official TINYINT(1) NOT NULL DEFAULT 0 AFTER is_public;

-- Listing the seeded catalogue is a common query, so it gets its own index.
ALTER TABLE hf_user_uploads
  ADD INDEX IF NOT EXISTS idx_official (is_official, status);

INSERT IGNORE INTO hf_reward_settings (setting_key, setting_value, value_type) VALUES
  -- The account official songs are filed under. Created on first admin upload.
  ('official_uploader_name', 'Hearnify', 'string');

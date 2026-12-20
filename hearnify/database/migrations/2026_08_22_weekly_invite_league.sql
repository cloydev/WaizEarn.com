-- Hearnify Invite League: Monday–Sunday season state for ranking bots.
-- Application code creates the current row and performs the one-time Monday
-- reset (bot totals cleared and all Auto Bots switched off).
CREATE TABLE IF NOT EXISTS hf_ranking_bot_season (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  season_start DATE NOT NULL,
  season_end DATE NOT NULL,
  reset_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
--  Bonus cards: the start / expiry window (2026-09-22).
--
--  BonusService reads `starts_at` and `expires_at` on every card query and the
--  dashboard writes them, but no migration ever created them: the old dev
--  database got them by hand, the live one never did. On live the card query
--  failed (caught, logged) and the app showed NO bonus cards; the dashboard
--  card save failed with "could not be completed safely".
--  Blank = no limit on that side.
-- ---------------------------------------------------------------------------
ALTER TABLE hf_bonus_cards
  ADD COLUMN IF NOT EXISTS starts_at  DATETIME NULL AFTER is_active,
  ADD COLUMN IF NOT EXISTS expires_at DATETIME NULL AFTER starts_at;

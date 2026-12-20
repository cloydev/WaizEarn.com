-- Pald Earn V3.1: country + display currency follow the player's location until they choose their own in Settings.
ALTER TABLE pe_profiles ADD COLUMN IF NOT EXISTS locale_auto TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE pe_profiles ADD COLUMN IF NOT EXISTS geo_checked_at DATETIME NULL;

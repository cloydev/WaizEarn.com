ALTER TABLE pe_profiles ADD COLUMN IF NOT EXISTS telegram_photo_url VARCHAR(2048) NULL;
CREATE INDEX IF NOT EXISTS pe_chests_daily_claims ON pe_chests(user_id,claimed_at);

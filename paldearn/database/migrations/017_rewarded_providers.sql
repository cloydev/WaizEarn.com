ALTER TABLE pe_ad_attempts_v2
 ADD COLUMN IF NOT EXISTS provider VARCHAR(16) NOT NULL DEFAULT 'monetag',
 ADD COLUMN IF NOT EXISTS block_id VARCHAR(32) NOT NULL DEFAULT '',
 ADD COLUMN IF NOT EXISTS client_completed_at DATETIME NULL,
 ADD COLUMN IF NOT EXISTS callback_confirmed_at DATETIME NULL,
 ADD COLUMN IF NOT EXISTS failure_reason VARCHAR(80) NULL;

CREATE INDEX IF NOT EXISTS pe_attempt_provider ON pe_ad_attempts_v2(user_id,provider,status,created_at);

ALTER TABLE pe_profiles ADD COLUMN IF NOT EXISTS rewarded_provider VARCHAR(16) NOT NULL DEFAULT '';

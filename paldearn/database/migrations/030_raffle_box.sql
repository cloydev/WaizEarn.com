-- Pald Raffle crystal box (2026-10-29): bonus entries from raffle videos, weighted tickets, a draw fingerprint committed
-- when the raffle opens and a public drand beacon mixed in when entries close. Every statement is idempotent.

-- Tickets per entry: 1 free ticket plus 1 per N confirmed raffle videos (capped). ad_at = last confirmed raffle video.
ALTER TABLE pe_raffle_entries
 ADD COLUMN IF NOT EXISTS tickets INT NOT NULL DEFAULT 1,
 ADD COLUMN IF NOT EXISTS ads INT NOT NULL DEFAULT 0,
 ADD COLUMN IF NOT EXISTS ad_at DATETIME NULL;

-- algo 1 = the V3.1 draw (seed made at the lock). algo 2 = seed committed at open, weighted tickets, entry-list hash
-- and the public beacon. beacon NULL = not fetched yet, empty = drawn without it (shown to players).
ALTER TABLE pe_raffles
 ADD COLUMN IF NOT EXISTS algo TINYINT NOT NULL DEFAULT 1,
 ADD COLUMN IF NOT EXISTS committed_at DATETIME NULL,
 ADD COLUMN IF NOT EXISTS tickets INT NOT NULL DEFAULT 0,
 ADD COLUMN IF NOT EXISTS pool_hash CHAR(64) NULL,
 ADD COLUMN IF NOT EXISTS beacon_round BIGINT NULL,
 ADD COLUMN IF NOT EXISTS beacon VARCHAR(64) NULL,
 ADD COLUMN IF NOT EXISTS beacon_tried_at DATETIME NULL;

-- Which ticket of the winning entry the draw landed on (1-based): the claw picks that capsule and the check repeats it.
ALTER TABLE pe_raffle_winners ADD COLUMN IF NOT EXISTS ticket INT NULL;

-- One row per raffle video (placement raffle). credited_at = the provider confirmed the watch. counted = it moved the
-- player's bonus progress (a video confirmed after entries closed is valued but counts for nothing).
CREATE TABLE IF NOT EXISTS pe_raffle_ads (attempt_id CHAR(32) PRIMARY KEY, raffle_id INT NOT NULL, user_id INT NOT NULL, provider VARCHAR(12) NULL, counted TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, credited_at DATETIME NULL, KEY(raffle_id,user_id), KEY(user_id,credited_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paired rewarded videos (2026-10-30, operator): one tap on a watch button plays Monetag and then AdsGram, and the two
-- videos count as ONE ad (1,000 pairs = $1). pair_id / pair_seq tie the two videos of a pair together; ad_unit = 1 when
-- a video counts as an ad (a single game video, or the video that completed its pair), 0 for the other half.
-- pe_ad_pairs remembers each pair so a second tap can finish one that stopped halfway. Game ads stay single videos.
ALTER TABLE pe_ad_attempts_v2
 ADD COLUMN IF NOT EXISTS pair_id CHAR(32) NULL,
 ADD COLUMN IF NOT EXISTS pair_seq TINYINT NULL,
 ADD COLUMN IF NOT EXISTS ad_unit TINYINT NOT NULL DEFAULT 1;
CREATE INDEX IF NOT EXISTS idx_ad_attempt_pair ON pe_ad_attempts_v2 (pair_id);
CREATE TABLE IF NOT EXISTS pe_ad_pairs (id CHAR(32) PRIMARY KEY, user_id INT NOT NULL, placement VARCHAR(16) NOT NULL, context VARCHAR(64) NOT NULL DEFAULT '', first_id CHAR(32) NOT NULL, second_id CHAR(32) NULL, status VARCHAR(10) NOT NULL DEFAULT 'open', created_at DATETIME NOT NULL, completed_at DATETIME NULL, KEY idx_ad_pair_open (user_id,placement,context,status,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Spin Wheel progress counted videos (2 per ad); it now counts ads (pairs).
UPDATE pe_wheel_users SET ad_progress=FLOOR(ad_progress/2) WHERE ad_progress>0;
-- Raffle bonus progress counted videos; it now counts ads (pairs) — only for a draw still taking bonus videos.
UPDATE pe_raffle_entries e JOIN pe_raffles r ON r.id=e.raffle_id SET e.ads=FLOOR(e.ads/2) WHERE r.status='open' AND e.ads>0;

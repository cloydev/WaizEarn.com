-- One-video turns (2026-11-20, owner): a paired watch button alternates per player. One tap plays AdsGram ONLY (one
-- video = one ad), the next tap plays the Monetag + AdsGram pair, so Monetag serves half as many impressions. A
-- one-video tap is a pe_ad_pairs row with videos = 1: a second tap still finishes (replaces) its unfinished video
-- instead of starting another ad. The turn follows the player's last completed tap (idx_ad_pair_done).
ALTER TABLE pe_ad_pairs ADD COLUMN IF NOT EXISTS videos TINYINT NOT NULL DEFAULT 2;
CREATE INDEX IF NOT EXISTS idx_ad_pair_done ON pe_ad_pairs (user_id,status,completed_at);

-- One-video turns, part 2 (2026-11-20): the player's turn is kept on the profile. ad_turn = the kind of the player's
-- last COMPLETED paired-button tap, written when that tap completes (inside the player's profile lock): 2 = a Monetag +
-- AdsGram pair (the next tap is AdsGram only), 1 = an AdsGram-only tap (the next tap is the pair), 0 = none yet (pair).
-- Reading completion times instead could not order two taps completed in the same second, so that index goes.
ALTER TABLE pe_profiles ADD COLUMN IF NOT EXISTS ad_turn TINYINT NOT NULL DEFAULT 0;
DROP INDEX IF EXISTS idx_ad_pair_done ON pe_ad_pairs;

-- Piggy Boink removal votes (2026-10-23): who proposed it, the note a conduct vote carries (every member sees it),
-- and when it closed (passed, rejected or expired) — the 48-hour cooldown per member is measured from that.
ALTER TABLE pe_team_votes
 ADD COLUMN IF NOT EXISTS proposer_id INT NULL AFTER target_id,
 ADD COLUMN IF NOT EXISTS note VARCHAR(160) NOT NULL DEFAULT '' AFTER reason,
 ADD COLUMN IF NOT EXISTS closed_at DATETIME NULL AFTER expires_at;

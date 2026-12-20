-- Piggy Boink team pictures (2026-10-30). image = the owner's picture: a path under paldearn/uploads/teams/ that only
-- TeamService writes (re-checked by TeamService::imageValid before it is ever shown). image_at = when it last changed.
ALTER TABLE pe_teams_v2
 ADD COLUMN IF NOT EXISTS image VARCHAR(120) NULL,
 ADD COLUMN IF NOT EXISTS image_at DATETIME NULL;

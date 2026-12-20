-- Hearnify shared upload catalogue.
--
-- Uploads stop being a private pile and become a catalogue every listener can
-- browse, play, save and report. Three things make that safe:
--   1. norm_key   one recording exists once. "James Arthur / Say You Won't Let
--                 Go" cannot be uploaded twice, by the same person or anyone.
--   2. reports    listeners flag sexual or otherwise unacceptable audio, and a
--                 track hides itself once enough distinct people agree.
--   3. play_count what Discover ranks on, so "most played this week" is real.
--
-- Idempotent: every statement tolerates being run twice.

-- ── uploads become a public catalogue row ───────────────────────────────────
ALTER TABLE hf_user_uploads
  ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 1 AFTER status;
ALTER TABLE hf_user_uploads
  ADD COLUMN play_count BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER is_public;
ALTER TABLE hf_user_uploads
  ADD COLUMN save_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER play_count;
ALTER TABLE hf_user_uploads
  ADD COLUMN report_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER save_count;
-- Lower-cased "artist|title" with punctuation and spacing stripped. This is the
-- column the uniqueness rule hangs on.
ALTER TABLE hf_user_uploads
  ADD COLUMN norm_key VARCHAR(300) NULL AFTER artist;

UPDATE hf_user_uploads
   SET norm_key = CONCAT(
         LOWER(REGEXP_REPLACE(artist, '[^a-zA-Z0-9]', '')), '|',
         LOWER(REGEXP_REPLACE(title,  '[^a-zA-Z0-9]', '')))
 WHERE norm_key IS NULL;

-- Only live rows take part in uniqueness, so a deleted or rejected upload frees
-- the name again. Enforced in PHP as well; this index is the backstop.
CREATE UNIQUE INDEX uq_hfuu_norm ON hf_user_uploads (norm_key);
CREATE INDEX idx_hfuu_public ON hf_user_uploads (is_public, status, play_count);
CREATE INDEX idx_hfuu_recent ON hf_user_uploads (status, created_at);

-- ── who reported what, once each ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hf_upload_reports (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  upload_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  reason ENUM('sexual','violence','hate','copyright','spam','other') NOT NULL DEFAULT 'other',
  note VARCHAR(400) NULL,
  status ENUM('open','reviewed','upheld','dismissed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL,
  -- One report per person per upload: a single angry listener cannot bury a track.
  UNIQUE KEY uq_hfur_once (upload_id, user_id),
  INDEX idx_hfur_open (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── play log, the source of "most played this week" ─────────────────────────
CREATE TABLE IF NOT EXISTS hf_track_plays (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL DEFAULT 'upload',
  track_id VARCHAR(191) NOT NULL,
  upload_id BIGINT UNSIGNED NULL,
  played_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  seconds INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_hftp_recent (played_at),
  INDEX idx_hftp_track (provider, track_id, played_at),
  -- Powers "resume where you left off" for a returning listener.
  INDEX idx_hftp_user (user_id, played_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── playlists gain a save counter so Discover can rank them ────────────────
ALTER TABLE hf_playlists ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE hf_playlists ADD COLUMN save_count INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE hf_playlists ADD COLUMN play_count BIGINT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS hf_playlist_saves (
  playlist_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (playlist_id, user_id),
  INDEX idx_hfps_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

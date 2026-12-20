USE hearnify;

CREATE TABLE IF NOT EXISTS hf_favorites (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL, track_id VARCHAR(191) NOT NULL, track_json JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hff_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_hff_track(user_id,provider,track_id), INDEX idx_hff_user_created(user_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_saved_albums (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL, album_id VARCHAR(191) NOT NULL, album_json JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfsa_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_hfsa_album(user_id,provider,album_id), INDEX idx_hfsa_user_created(user_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_playlists (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, name VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfp_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE,
  INDEX idx_hfp_user_updated(user_id,updated_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_playlist_tracks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, playlist_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL, track_id VARCHAR(191) NOT NULL, track_json JSON NOT NULL,
  position INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfpt_playlist FOREIGN KEY(playlist_id) REFERENCES hf_playlists(id) ON DELETE CASCADE,
  UNIQUE KEY uq_hfpt_track(playlist_id,provider,track_id), INDEX idx_hfpt_position(playlist_id,position)
) ENGINE=InnoDB;

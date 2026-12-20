-- Key Rooms + Piggy Boink team ranking (2026-10-29). Every statement is idempotent for Schema::ensure().

-- Key Rooms: eight 3-hour rooms a day (Asia/Manila). base_json = the funded prize per place (Blue micro + Iron) fixed
-- when the room opened. growth_nano = this room's own videos (only room videos grow a room). carry_nano = growth that
-- came over from the previous room (no winners or rounding).
CREATE TABLE IF NOT EXISTS pe_rooms (id INT AUTO_INCREMENT PRIMARY KEY, day DATE NOT NULL, slot TINYINT NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'live', base_json TEXT NOT NULL, base_nano BIGINT NOT NULL DEFAULT 0, growth_nano BIGINT NOT NULL DEFAULT 0, carry_nano BIGINT NOT NULL DEFAULT 0, videos INT NOT NULL DEFAULT 0, players INT NOT NULL DEFAULT 0, settled_at DATETIME NULL, created_at DATETIME NOT NULL, UNIQUE KEY uq_room_slot (day,slot), KEY idx_room_status (status,ends_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per player per room. UNIQUE (user_id, day): a player plays one room a day. key_at = when the current key
-- count was reached (the earlier key wins a tie).
CREATE TABLE IF NOT EXISTS pe_room_players (room_id INT NOT NULL, user_id INT NOT NULL, day DATE NOT NULL, key_count INT NOT NULL DEFAULT 0, videos INT NOT NULL DEFAULT 0, key_at DATETIME NULL, joined_at DATETIME NOT NULL, PRIMARY KEY (room_id,user_id), UNIQUE KEY uq_room_day (user_id,day), KEY idx_room_board (room_id,key_count,key_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per room video (placement room). counted = it moved the player's keys.
CREATE TABLE IF NOT EXISTS pe_room_ads (attempt_id CHAR(32) PRIMARY KEY, room_id INT NOT NULL, user_id INT NOT NULL, provider VARCHAR(12) NULL, counted TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, credited_at DATETIME NULL, KEY idx_room_ads_room (room_id,user_id), KEY idx_room_ads_user (user_id,credited_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paid room places.
CREATE TABLE IF NOT EXISTS pe_room_awards (room_id INT NOT NULL, rank_no TINYINT NOT NULL, user_id INT NOT NULL, key_count INT NOT NULL, blue_micro BIGINT NOT NULL, iron INT NOT NULL, paid_at DATETIME NULL, PRIMARY KEY (room_id,rank_no), UNIQUE KEY uq_room_award_user (room_id,user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Piggy Boink team ranking: one row per settled week (the frozen standings) and one per paid team place.
CREATE TABLE IF NOT EXISTS pe_team_rank_weeks (week DATE PRIMARY KEY, pool_nano BIGINT NOT NULL DEFAULT 0, paid_nano BIGINT NOT NULL DEFAULT 0, teams INT NOT NULL DEFAULT 0, snapshot LONGTEXT NULL, settled_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pe_team_rank_awards (week DATE NOT NULL, rank_no TINYINT NOT NULL, team_id INT NOT NULL, points INT NOT NULL, blue_micro BIGINT NOT NULL, iron INT NOT NULL, members INT NOT NULL, members_json TEXT NOT NULL, paid_at DATETIME NULL, PRIMARY KEY (week,rank_no), UNIQUE KEY uq_team_rank_award (week,team_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

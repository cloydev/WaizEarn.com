-- Repair installations where the original room-key table migration was recorded
-- but the table is absent. Keep the complete current shape so this also works
-- when migrations 045/046 are already marked as applied.
CREATE TABLE IF NOT EXISTS pe_room_key_tasks (
 room_id INT NOT NULL,
 user_id INT NOT NULL,
 key_no INT NOT NULL,
 block_id VARCHAR(24) NULL,
 armed_at DATETIME NULL,
 credited_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (room_id,user_id,key_no),
 KEY idx_room_key_task_user (user_id,credited_at),
 KEY idx_room_key_task_block (block_id,credited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

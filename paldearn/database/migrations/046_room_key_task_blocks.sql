-- Pin each Room Ranking task to its rotating AdsGram block so callbacks cannot award a different key.
-- Recreate the base table if an installation recorded migration 045 but the
-- table is missing; the following ALTER then brings it to this migration's shape.
CREATE TABLE IF NOT EXISTS pe_room_key_tasks (
 room_id INT NOT NULL,
 user_id INT NOT NULL,
 key_no INT NOT NULL,
 armed_at DATETIME NULL,
 credited_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (room_id,user_id,key_no),
 KEY idx_room_key_task_user (user_id,credited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE pe_room_key_tasks
 ADD COLUMN block_id VARCHAR(24) NULL AFTER key_no,
 ADD KEY idx_room_key_task_block (block_id,credited_at);

-- Before rotation every armed Room Ranking task used this block.
UPDATE pe_room_key_tasks SET block_id='task-60125' WHERE block_id IS NULL;

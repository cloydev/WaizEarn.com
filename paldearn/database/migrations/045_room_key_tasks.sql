-- From the third Room Ranking key onward, one signed AdsGram completion is required after its ad threshold.
-- A task is armed only after the matching ad threshold has been reached.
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

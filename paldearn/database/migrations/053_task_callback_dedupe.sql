-- AdsGram Task callbacks contain userId and blockId but no completion ID. Serialize callbacks per player and block so
-- a retried callback cannot settle a different feature's older arm on the shared PaldEarn block.
CREATE TABLE IF NOT EXISTS pe_task_callback_dedupe (
 user_id INT NOT NULL,
 block_id VARCHAR(32) NOT NULL,
 callback_at DATETIME NOT NULL,
 PRIMARY KEY (user_id,block_id),
 KEY idx_task_callback_at (callback_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

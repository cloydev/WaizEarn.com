-- Invite guard (owner, 2026-11-13): the device each account opens on, and why an invited friend did not count.
-- The rule: shared/invite-guard.php · the code: services/InviteGuardService.php, ReferralService::qualify().
CREATE TABLE IF NOT EXISTS pe_device_links(
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 device_key CHAR(32) NOT NULL,
 user_id INT NOT NULL,
 hw CHAR(32) NOT NULL DEFAULT '',
 net VARCHAR(48) NOT NULL DEFAULT '',
 flags VARCHAR(8) NOT NULL DEFAULT '',
 first_seen DATETIME NOT NULL,
 last_seen DATETIME NOT NULL,
 UNIQUE KEY uq_pedl_key_user(device_key,user_id),
 KEY idx_pedl_user(user_id),
 KEY idx_pedl_hw(hw,net)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE pe_referrals ADD COLUMN IF NOT EXISTS guard VARCHAR(24) NULL DEFAULT NULL;

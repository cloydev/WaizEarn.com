-- HEARNIFY — Royalty Recoupment, and the payout fee.
--
-- Safe to run twice. Nothing existing is altered destructively.

-- ---------------------------------------------------------------------------
-- RECOUPMENT (the Hearn Cash release gate)
--
-- One open row per player. It is created the moment they tap a reached tier,
-- and it FREEZES the ad count at that instant — everything after it counts
-- toward the release. Freezing is what makes the gate honest: a player who has
-- already watched 30,000 ads before ever opening a request does not get to
-- claim them retroactively, and a player who opens one today is measured only
-- on what they do from today.
CREATE TABLE IF NOT EXISTS hf_recoupment (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 tier_php DECIMAL(12,2) NOT NULL,
 currency_code CHAR(3) NOT NULL DEFAULT 'PHP',
 cash_amount DECIMAL(12,2) NOT NULL,
 ads_required INT NOT NULL,
 own_at_start INT NOT NULL DEFAULT 0,
 roster_at_start INT NOT NULL DEFAULT 0,
 method VARCHAR(40) NOT NULL DEFAULT '',
 payout_encrypted TEXT NULL,
 payout_masked VARCHAR(150) NOT NULL DEFAULT '',
 status ENUM('open','released','cancelled') NOT NULL DEFAULT 'open',
 released_at DATETIME NULL,
 redemption_uuid VARCHAR(40) NULL,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uniq_open (user_id, status),
 INDEX(status), INDEX(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- PAYOUT FEE
--
-- The wallet providers charge to move money. That cost was being absorbed
-- silently, and the player saw ₱300 on the request while ₱290 arrived — which
-- looks like a shortfall rather than a fee. These columns RECORD the split so
-- the number the player agreed to, the fee, and the amount actually sent are
-- all on the row, and the dashboard shows what will really be paid.
ALTER TABLE hf_redemptions
  ADD COLUMN fee_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER cash_amount,
  ADD COLUMN net_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER fee_amount;

-- Backfill: everything paid before this change had no fee, so net == gross.
UPDATE hf_redemptions SET net_amount = cash_amount WHERE net_amount = 0;

-- ---------------------------------------------------------------------------
-- Settings. All of these also have code defaults in hfSettings(), so an install
-- that never runs this file still works — these rows exist so the dashboard has
-- something to edit and the values survive a code change.
INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES
 ('recoup_enabled','1','int',NOW()),
 ('recoup_ads_per_php','17','int',NOW()),
 ('recoup_roster_weight','100','int',NOW()),
 ('fee_gcash','10','float',NOW()),
 ('fee_maya','10','float',NOW()),
 ('fee_gotyme','10','float',NOW()),
 ('fee_paypal','25','float',NOW()),
 ('fee_default','10','float',NOW());

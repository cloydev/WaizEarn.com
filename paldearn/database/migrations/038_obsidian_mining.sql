-- Obsidian Mining (2026-11-12) — see docs/OBSIDIAN_MINING.md. Additive only: no existing table changes meaning.
-- Units: 1 OBS = 10,000,000 units, 1 unit = 1 nano-USD (LedgerService VALUE['obsidian'] = 1). Times are epoch
-- milliseconds on the database clock (UNIX_TIMESTAMP(NOW(3))), so accrual never depends on a session time zone.

-- One row per player per Manila business day: cooldown and boost use. Allowance comes from the session rows.
CREATE TABLE IF NOT EXISTS pe_obs_days(
  user_id INT NOT NULL,
  day DATE NOT NULL,
  last_commit_ms BIGINT NOT NULL DEFAULT 0,
  boosts_used TINYINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY(user_id,day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A base activation: its funded reservation, frozen policy (ordinal, factor) and the two requirements.
CREATE TABLE IF NOT EXISTS pe_obs_quotes(
  id CHAR(32) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  day DATE NOT NULL,
  ordinal SMALLINT UNSIGNED NOT NULL,
  factor_bp SMALLINT UNSIGNED NOT NULL,
  base_units BIGINT NOT NULL,
  policy_version INT NOT NULL,
  offer_id CHAR(32) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'reserved',
  ad_done TINYINT UNSIGNED NOT NULL DEFAULT 0,
  task_done TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_ms BIGINT NOT NULL,
  expires_ms BIGINT NOT NULL,
  committed_ms BIGINT NULL,
  session_id CHAR(32) NULL,
  KEY obs_quote_user(user_id,status),
  KEY obs_quote_expiry(status,expires_ms)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A 300-second base session on the player's single serialized timeline.
CREATE TABLE IF NOT EXISTS pe_obs_sessions(
  id CHAR(32) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  day DATE NOT NULL,
  quote_id CHAR(32) NOT NULL,
  ordinal SMALLINT UNSIGNED NOT NULL,
  policy_version INT NOT NULL,
  factor_bp SMALLINT UNSIGNED NOT NULL,
  base_units BIGINT NOT NULL,
  starts_ms BIGINT NOT NULL,
  ends_ms BIGINT NOT NULL,
  seed CHAR(64) NOT NULL,
  schedule_version TINYINT UNSIGNED NOT NULL DEFAULT 1,
  offer_id CHAR(32) NOT NULL,
  credited_units BIGINT NOT NULL DEFAULT 0,
  xp TINYINT UNSIGNED NULL,
  settled_ms BIGINT NULL,
  UNIQUE KEY obs_session_quote(quote_id),
  KEY obs_session_user(user_id,ends_ms),
  KEY obs_session_due(settled_ms,ends_ms),
  KEY obs_session_day(user_id,day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A ×5 boost being prepared: three canonical watched ads + three AdsGram tasks, with a conservative reserve.
CREATE TABLE IF NOT EXISTS pe_obs_tickets(
  id CHAR(32) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  created_day DATE NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'preparing',
  ads_done TINYINT UNSIGNED NOT NULL DEFAULT 0,
  tasks_done TINYINT UNSIGNED NOT NULL DEFAULT 0,
  offer_id CHAR(32) NULL,
  created_ms BIGINT NOT NULL,
  ready_ms BIGINT NULL,
  used_ms BIGINT NULL,
  KEY obs_ticket_user(user_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- An activated boost: its immutable 180-second window and the exact extra (4 × base in that window) it reserved.
CREATE TABLE IF NOT EXISTS pe_obs_boosts(
  id CHAR(32) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  ticket_id CHAR(32) NOT NULL,
  day DATE NOT NULL,
  starts_ms BIGINT NOT NULL,
  ends_ms BIGINT NOT NULL,
  multiplier TINYINT UNSIGNED NOT NULL DEFAULT 5,
  extra_units BIGINT NOT NULL,
  offer_id CHAR(32) NOT NULL,
  settled_ms BIGINT NULL,
  UNIQUE KEY obs_boost_ticket(ticket_id),
  KEY obs_boost_user(user_id,ends_ms),
  KEY obs_boost_due(settled_ms,ends_ms)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rewarded-ad attempts issued for mining (base) or a boost ticket; AdService::credit routes them here.
CREATE TABLE IF NOT EXISTS pe_obs_ads(
  attempt_id CHAR(32) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  purpose VARCHAR(8) NOT NULL,
  ref_id CHAR(32) NOT NULL,
  pair_id CHAR(32) NULL,
  credited_ms BIGINT NULL,
  KEY obs_ads_ref(ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mining AdsGram tasks: armed for one quote or ticket, credited by the signed Reward URL, consumed once.
CREATE TABLE IF NOT EXISTS pe_obs_tasks(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  block_id VARCHAR(32) NOT NULL,
  purpose VARCHAR(8) NOT NULL,
  ref_id CHAR(32) NOT NULL,
  day DATE NOT NULL,
  armed_ms BIGINT NOT NULL,
  credited_ms BIGINT NULL,
  KEY obs_task_open(user_id,block_id,credited_ms),
  KEY obs_task_ref(ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every proof consumed by a requirement, exactly once (a pair or a task row can serve one purpose only).
CREATE TABLE IF NOT EXISTS pe_obs_claims(
  claim_key VARCHAR(64) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  purpose VARCHAR(8) NOT NULL,
  ref_id CHAR(32) NOT NULL,
  kind VARCHAR(4) NOT NULL,
  created_ms BIGINT NOT NULL,
  KEY obs_claim_ref(ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The player's USDT-on-TON receiving address (encrypted like every saved wallet) and optional memo.
CREATE TABLE IF NOT EXISTS pe_obs_wallets(
  user_id INT NOT NULL PRIMARY KEY,
  address_cipher TEXT NOT NULL,
  address_masked VARCHAR(40) NOT NULL,
  memo_cipher TEXT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Obsidian withdrawals: quoted → held → queued → signing → submitted → confirming → paid (or a failure branch).
CREATE TABLE IF NOT EXISTS pe_obs_payouts(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(32) NOT NULL,
  user_id INT NOT NULL,
  quote_id CHAR(32) NOT NULL,
  units BIGINT NOT NULL,
  gross_micro BIGINT NOT NULL,
  fee_micro BIGINT NOT NULL,
  net_micro BIGINT NOT NULL,
  fee_policy VARCHAR(40) NOT NULL,
  policy_version INT NOT NULL,
  address_cipher TEXT NOT NULL,
  address_masked VARCHAR(40) NOT NULL,
  memo_cipher TEXT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'held',
  query_id VARCHAR(24) NOT NULL,
  message_hash VARCHAR(100) NULL,
  tx_hash VARCHAR(100) NULL,
  attempts INT NOT NULL DEFAULT 0,
  next_try_at DATETIME NULL,
  last_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  paid_at DATETIME NULL,
  UNIQUE KEY obs_payout_public(public_id),
  UNIQUE KEY obs_payout_quote(quote_id),
  UNIQUE KEY obs_payout_query(query_id),
  KEY obs_payout_user(user_id,created_at),
  KEY obs_payout_work(status,next_try_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only payout audit trail (state changes, signer replies, reconciliation decisions).
CREATE TABLE IF NOT EXISTS pe_obs_payout_events(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payout_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(16) NOT NULL,
  to_status VARCHAR(16) NOT NULL,
  detail_json TEXT NULL,
  actor VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY obs_payout_event(payout_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- Managed (dummy) accounts never rank, never take a prize and never appear in a feed (2026-10-21). The column is created
-- by the dashboard only when a managed account is made, so it is guaranteed here for the ranking filter that reads it.
ALTER TABLE pe_users ADD COLUMN IF NOT EXISTS is_dummy TINYINT(1) NOT NULL DEFAULT 0;

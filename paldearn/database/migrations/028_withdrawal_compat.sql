-- CREATE TABLE IF NOT EXISTS in migration 000 leaves older payout tables unchanged.
-- Both Blue holds and legacy Points approvals update the native payout row.
ALTER TABLE pe_redeem ADD COLUMN IF NOT EXISTS updated_at DATETIME NULL;
-- The history/feed combine this table with the Unicode wallet tables.
ALTER TABLE pe_redeem CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

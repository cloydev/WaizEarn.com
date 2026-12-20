-- Operator adjustments of one ranking's funding (2026-11-12): add Gold from cleared operating funds to a board's
-- current-period pool, or deduct unspent Gold back to operating funds. One signed row per change; audited too.
CREATE TABLE IF NOT EXISTS pe_rank_fund_adjust_v2(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period VARCHAR(10) NOT NULL,
  board VARCHAR(32) NOT NULL,
  amount_nano BIGINT NOT NULL,
  actor VARCHAR(120) NOT NULL,
  reason VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY rank_fund_adjust_board(period,board)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- Optional automatic activation for Maintenance / Coming soon cards.
-- Unix timestamps avoid a MySQL-server timezone changing the promised time.
ALTER TABLE wh_apps
  ADD COLUMN IF NOT EXISTS status_until BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER status;

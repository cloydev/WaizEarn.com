-- ============================================================================
-- Waiz Earn — public website settings
--
-- wh_apps already covers the app cards (managed in Mini App Hub > Applications).
-- Everything ELSE the public index shows was hard-coded in a template or a
-- language file, so changing a headline or a support link meant a deploy.
--
-- One key/value table, read by includes/waiz/settings.php with the language
-- file as the fallback: an empty value means "use the translated default",
-- which keeps the site translatable while still allowing an override.
-- Safe to re-run.
-- ============================================================================

CREATE TABLE IF NOT EXISTS wh_site_settings (
  setting_key   VARCHAR(64)  NOT NULL PRIMARY KEY,
  setting_value TEXT         NULL,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Blank = fall back to the translated string. Only rows an operator has
-- actually edited ever hold a value.
INSERT IGNORE INTO wh_site_settings (setting_key, setting_value) VALUES
  ('hero_eyebrow',        ''),
  ('hero_title_1',        ''),
  ('hero_title_2',        ''),
  ('hero_title_3',        ''),
  ('hero_lede',           ''),
  ('hero_cta',            ''),
  ('hero_cta_2',          ''),

  ('trust_1',             ''),
  ('trust_2',             ''),
  ('trust_3',             ''),
  ('trust_show',          '1'),

  ('activity_show',       '1'),
  ('activity_rows',       '5'),
  ('activity_show_wallet','1'),
  ('activity_show_avatar','1'),

  ('channel_url',         'https://t.me/waizearn'),
  ('support_url',         ''),

  ('status_strip_show',   '1'),
  ('showcase_autoplay',   '1');

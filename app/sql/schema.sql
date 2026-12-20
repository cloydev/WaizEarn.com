-- ============================================================================
-- Waiz Prism — the waizearn_bot launcher hub.
--
-- These tables live in the SAME database as the rest of the platform, prefixed
-- `wh_`. The hub's whole job is to aggregate the three apps, and `earners` has
-- to join them on telegram_id — a separate database would have made every read
-- a cross-connection query for no gain.
-- ============================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS wh_apps (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  slug          VARCHAR(40)  NOT NULL UNIQUE,
  name          VARCHAR(60)  NOT NULL,
  tagline       VARCHAR(120) NULL,
  bot_username  VARCHAR(64)  NOT NULL,
  startapp      VARCHAR(64)  NULL,
  logo_url      VARCHAR(255) NOT NULL,
  accent_hex    CHAR(7)      NOT NULL DEFAULT '#7B4DFF',
  badge_label   VARCHAR(14)  NULL,
  card_effect   VARCHAR(20)  NOT NULL DEFAULT 'none',
  card_style    VARCHAR(20)  NOT NULL DEFAULT 'glass',
  card_size     VARCHAR(20)  NOT NULL DEFAULT 'standard',
  entrance_anim VARCHAR(20)  NOT NULL DEFAULT 'rise',
  hover_effect  VARCHAR(20)  NOT NULL DEFAULT 'lift',
  badge_style   VARCHAR(20)  NOT NULL DEFAULT 'pill',
  is_recommended TINYINT(1) NOT NULL DEFAULT 0,
  supported_languages VARCHAR(255) NULL,
  availability_regions VARCHAR(255) NULL,
  points_per_peso DECIMAL(12,4) NOT NULL DEFAULT 1000,
  cash_per_peso DECIMAL(12,4) NOT NULL DEFAULT 2,
  -- Telegram Mini App short name: t.me/<bot>/<app> opens the app itself.
  app_short_name VARCHAR(32) NULL,
  -- Where this app's members' balances live (JSON). NULL = built in, if any.
  balance_source TEXT        NULL,
  sort_order    SMALLINT     NOT NULL DEFAULT 0,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  status        ENUM('active','maintenance','coming_soon') NOT NULL DEFAULT 'active',
  -- Unix time when a locked card automatically becomes active; 0 = manual.
  status_until  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wh_action_buttons (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  label        VARCHAR(28)  NOT NULL,
  icon_key     VARCHAR(24)  NOT NULL DEFAULT 'send',
  url          VARCHAR(255) NOT NULL,
  link_type    ENUM('telegram','external') NOT NULL DEFAULT 'telegram',
  variant      ENUM('primary','ghost')     NOT NULL DEFAULT 'primary',
  sort_order   SMALLINT     NOT NULL DEFAULT 0,
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY uniq_button (label, url)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wh_ticker_lines (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  template    VARCHAR(90) NOT NULL,
  peso_value  DECIMAL(12,2) NULL,
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uniq_template (template)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wh_earners (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  telegram_id   BIGINT       NULL UNIQUE,
  display_name  VARCHAR(48)  NOT NULL,
  avatar_url    VARCHAR(255) NULL,
  is_pinned_top TINYINT(1)   NOT NULL DEFAULT 0,
  is_visible    TINYINT(1)   NOT NULL DEFAULT 1,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wh_earnings_ledger (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  earner_id    INT NOT NULL,
  app_id       INT NOT NULL,
  points       BIGINT        NOT NULL DEFAULT 0,
  waiz_cash    DECIMAL(14,2) NOT NULL DEFAULT 0,
  period_start DATE NULL,
  source       ENUM('manual','synced') NOT NULL DEFAULT 'manual',
  updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_earner_app_period (earner_id, app_id, period_start),
  FOREIGN KEY (earner_id) REFERENCES wh_earners(id) ON DELETE CASCADE,
  FOREIGN KEY (app_id)    REFERENCES wh_apps(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wh_fx_rates (
  currency   CHAR(3) PRIMARY KEY,
  rate       DECIMAL(18,8) NOT NULL,
  symbol     VARCHAR(6)  NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wh_settings (
  `key`   VARCHAR(48) PRIMARY KEY,
  `value` TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wh_launch_log (
  id          BIGINT AUTO_INCREMENT PRIMARY KEY,
  app_id      INT NOT NULL,
  telegram_id BIGINT NULL,
  country     CHAR(2) NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_app_time (app_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every admin write lands here. §13 asks for an audit trail.
CREATE TABLE IF NOT EXISTS wh_admin_log (
  id         BIGINT AUTO_INCREMENT PRIMARY KEY,
  actor      VARCHAR(64)  NOT NULL,
  action     VARCHAR(48)  NOT NULL,
  target     VARCHAR(64)  NULL,
  detail     VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- SEED ----
INSERT IGNORE INTO wh_settings(`key`,`value`) VALUES
  ('points_per_peso','1000'),
  ('waizcash_per_peso','2'),
  ('rail_label','Top earners since last week'),
  ('rail_rows','3'),
  ('rail_period','last_week'),
  ('max_stage_apps','6'),
  ('base_currency','PHP'),
  ('show_local_currency','1'),
  ('disclaimer','Earnings vary by activity.'),
  ('hero_kicker','creator of the earning apps'),
  ('stage_title','Choose Your Earning App');

INSERT IGNORE INTO wh_apps
  (slug,name,tagline,bot_username,startapp,logo_url,accent_hex,sort_order,is_active,status) VALUES
  ('learnify','Learnify','Learn and earn through quizzes and lessons.',
   'learnifyapp_bot','hub','assets/img/apps/learnify.png','#22D3EE',1,1,'active'),
  ('hearnify','Hearnify','Listen to music and earn rewards.',
   'hearnify_bot','hub','assets/img/apps/hearnify.png','#FF4D9D',2,1,'active'),
  ('paldearn','PaldEarn','Play games and complete missions.',
   'paldearn_bot','hub','assets/img/apps/paldearn.png','#FFB020',3,1,'active'),
  -- Seeded switched OFF on purpose: the row has to exist so an operator can
  -- launch the app from the dashboard, but it must not appear before then.
  ('tracearn','Tracearn','Trace routes and collect rewards.',
   'tracearn_bot','hub','assets/img/apps/tracearn.svg','#16C7C9',4,0,'coming_soon');

-- Conversion rates. These are the rates the apps actually run on; the money the
-- hub and the public page show is computed from them, so a wrong number here
-- misreports every balance in that app.
--   Learnify   1,000 points = P1,   2 Waiz Cash  = P1
--   Hearnify   1,500 points = P1,   1 Hearn Cash = P1   (NOT 1,000 — see
--              project_waizearn_index_pass2: Hearn Coin is 1500 = P1)
--   PaldEarn   1,000 points = P1,   no cash currency    (PE_POINTS_PER_PESO)
--   Tracearn   1,000 points = P1,   1 Trace Cash = P1
UPDATE wh_apps SET points_per_peso=1000, cash_per_peso=2 WHERE slug='learnify';
UPDATE wh_apps SET points_per_peso=1500, cash_per_peso=1 WHERE slug='hearnify';
UPDATE wh_apps SET points_per_peso=1000, cash_per_peso=1 WHERE slug IN ('paldearn','tracearn');

-- ---------------------------------------------------------------------------
-- Public website settings.
--
-- Lived in its own migration file, which meant a fresh install had the hub but
-- not the settings the public page reads — and the page then fell back to its
-- language files with no way for an operator to change anything. One installer
-- now covers both.
--
-- A BLANK value means "use the translated string", which is what keeps the site
-- translatable while still allowing an override. Only rows an operator has
-- actually edited ever hold text.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS wh_site_settings (
  setting_key   VARCHAR(64)  NOT NULL PRIMARY KEY,
  setting_value TEXT         NULL,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO wh_site_settings (setting_key, setting_value) VALUES
  ('hero_eyebrow',''), ('hero_title_1',''), ('hero_title_2',''), ('hero_title_3',''),
  ('hero_lede',''), ('hero_cta',''), ('hero_cta_2',''),
  ('trust_1',''), ('trust_2',''), ('trust_3',''), ('trust_show','1'),
  ('activity_show','1'), ('activity_rows','5'), ('activity_window','last_week'),
  ('activity_show_wallet','1'), ('activity_show_avatar','1'),
  ('channel_url','https://t.me/waizearn'), ('support_url',''),
  ('status_strip_show','1'), ('showcase_autoplay','1');

INSERT IGNORE INTO wh_action_buttons (label,icon_key,url,link_type,variant,sort_order) VALUES
  ('TG CHANNEL UPDATES','send','https://t.me/waizearn','telegram','primary',1);

INSERT IGNORE INTO wh_ticker_lines (template,peso_value,sort_order) VALUES
  ('Earn up to {peso} / month {local}',125000.00,1),
  ('{paid_total} paid out to members so far',NULL,2);

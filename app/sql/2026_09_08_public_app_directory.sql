-- ============================================================================
-- Waiz Earn — public app directory
--
-- wh_apps became the single source of truth for the public website on
-- 2026-09-08. Two things had to change for it to carry that job:
--
--   1. `tagline` was VARCHAR(28) — enough for a hub chip, not enough for a
--      sentence a first-time visitor can understand.
--   2. PaldEarn was stored as "Paldearn". The public site prints the name
--      verbatim, so the brand was being misspelled on the front page.
--
-- Safe to re-run.
-- ============================================================================

ALTER TABLE wh_apps MODIFY COLUMN tagline VARCHAR(120) NULL;

UPDATE wh_apps SET name = 'PaldEarn' WHERE slug = 'paldearn';

UPDATE wh_apps SET tagline = 'Learn and earn through quizzes and lessons.' WHERE slug = 'learnify';
UPDATE wh_apps SET tagline = 'Listen to music and earn rewards.'           WHERE slug = 'hearnify';
UPDATE wh_apps SET tagline = 'Play games and complete missions.'           WHERE slug = 'paldearn';
UPDATE wh_apps SET tagline = 'Trace routes and collect rewards.'           WHERE slug = 'tracearn';

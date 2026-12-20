<?php
if (PHP_SAPI !== 'cli' && basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

if (!defined('TELEGRAM_BOT_TOKEN')) {
    define('TELEGRAM_BOT_TOKEN', getenv('WAIZ_TELEGRAM_BOT_TOKEN') ?: '8832580714:AAEGNwMZbm9H3L_SZmK1NJ3sjnYXmoKb1QE');
}

// Telegram webhook (app/telegram_bot.php) — the bot's /start auto-reply.
// Telegram echoes this back in X-Telegram-Bot-Api-Secret-Token on every update;
// it is ALSO the key for ?action=setup|info|delete. Anything else gets a 404.
// Telegram's allowed charset for secret_token: A-Z a-z 0-9 _ - (1-256 chars).
// Install/refresh the webhook after deploying:
//   https://<host>/app/telegram_bot.php?action=setup&key=<this value>
// Learnify's own bot (@learnifyapp_bot). Long-time players still open the app
// from the original bot, and Telegram signs Mini App initData with whichever bot
// launched it - so BOTH tokens are accepted as valid signers. The account is
// keyed on the Telegram user id, which is the same either way, so every balance,
// streak and history entry carries over untouched.
if (!defined('LEARNIFY_BOT_TOKEN')) {
    define('LEARNIFY_BOT_TOKEN', getenv('LEARNIFY_TELEGRAM_BOT_TOKEN') ?: '8839373655:AAEZ3qlbUA95b2QMfAXXUoo9gaFJNxcx5WQ');
}
if (!defined('LEARNIFY_BOT_USERNAME')) {
    define('LEARNIFY_BOT_USERNAME', getenv('LEARNIFY_BOT_USERNAME') ?: 'learnifyapp_bot');
}

if (!defined('WAIZ_TG_WEBHOOK_SECRET')) {
    define('WAIZ_TG_WEBHOOK_SECRET', getenv('WAIZ_TG_WEBHOOK_SECRET') ?: 'waiz-tg-hook-2026-4c1f9ba27de84d6fa03b5e8c7719af52');
}

// Public https URL of the Mini App (used for the bot's chat menu button). Leave
// blank to derive it from the request host.
if (!defined('WAIZ_MINI_APP_URL')) {
    define('WAIZ_MINI_APP_URL', getenv('WAIZ_MINI_APP_URL') ?: '');
}

// Mail relay → the Mini App does NOT send email itself; it asks the MAIN system to
// send (single place that holds the SMTP credentials). This secret MUST match
// WAIZ_MAIL_RELAY_SECRET in the main system's protected/config.local.php.
// WAIZ_MAIL_RELAY_URL is optional; if blank the relay URL is derived from the host
// as https://<host>/email_relay.php.
if (!defined('WAIZ_MAIL_RELAY_SECRET')) {
    define('WAIZ_MAIL_RELAY_SECRET', getenv('WAIZ_MAIL_RELAY_SECRET') ?: 'waiz-local-mail-relay-2026-6f33883a59444820b7b8b0d3df97d40e');
}
if (!defined('WAIZ_MAIL_RELAY_URL')) {
    define('WAIZ_MAIL_RELAY_URL', getenv('WAIZ_MAIL_RELAY_URL') ?: '');
}

// ---- PaldEarn (paldearn/) mini app — its OWN Telegram bot + Monetag zone ----
// Locked here so they are guaranteed on every server (never rely on defaults).
//  - PE_BOT_TOKEN must belong to @paldearn_bot (verify: /paldearn/?diag=1 → "✓ MATCH").
//  - PE_MONETAG_ZONE is PaldEarn's OWN rewarded zone (NOT the waiz zone 11625724).
if (!defined('PE_BOT_TOKEN'))     define('PE_BOT_TOKEN', '8614672181:AAG0GSRtfLDWzJtFmBmLPNIQc9DBuSgicdo');
if (!defined('PE_BOT_USERNAME'))  define('PE_BOT_USERNAME', 'paldearn_bot');
if (!defined('PE_MONETAG_ZONE'))  define('PE_MONETAG_ZONE', '11249225');

// PaldEarn LIVE database (Hostinger) — its OWN db + user, same host as the waiz
// app. The db name and user are BOTH u450699559_paldearn (the main app's user
// u450699559_newwaiz has no grant to this database, so it must NOT be reused).
if (!defined('PE_DB_HOST'))          define('PE_DB_HOST', 'localhost');
if (!defined('PE_DB_FALLBACK_HOST')) define('PE_DB_FALLBACK_HOST', 'srv1987.hstgr.io');
if (!defined('PE_DB_NAME'))          define('PE_DB_NAME', 'u450699559_paldearn');
if (!defined('PE_DB_USER'))          define('PE_DB_USER', 'u450699559_paldearn');
if (!defined('PE_DB_PASS'))          define('PE_DB_PASS', 'Kzenjutsu.27');

<?php
// Local secrets for the MAIN system (never web-served; /protected is denied).
// Loaded automatically by functions.php. Fill in the SMTP block to enable reliable
// email delivery (login codes, verification codes, password resets, broadcasts).
if (PHP_SAPI !== 'cli' && basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

// ---------------------------------------------------------------------------
//  SMTP (authenticated email). Leave host/user/pass blank to fall back to mail().
//  Hostinger example:  host=smtp.hostinger.com  port=465  secure=ssl
//  Gmail example:      host=smtp.gmail.com      port=465  secure=ssl  (use an App Password)
//  STARTTLS example:   port=587  secure=tls
// ---------------------------------------------------------------------------
if (!defined('WAIZ_SMTP_HOST'))      define('WAIZ_SMTP_HOST',      getenv('WAIZ_SMTP_HOST')      ?: '');
if (!defined('WAIZ_SMTP_PORT'))      define('WAIZ_SMTP_PORT',      getenv('WAIZ_SMTP_PORT')      ?: '465');
if (!defined('WAIZ_SMTP_USER'))      define('WAIZ_SMTP_USER',      getenv('WAIZ_SMTP_USER')      ?: '');
if (!defined('WAIZ_SMTP_PASS'))      define('WAIZ_SMTP_PASS',      getenv('WAIZ_SMTP_PASS')      ?: '');
if (!defined('WAIZ_SMTP_SECURE'))    define('WAIZ_SMTP_SECURE',    getenv('WAIZ_SMTP_SECURE')    ?: 'ssl'); // ssl | tls | none
if (!defined('WAIZ_SMTP_FROM'))      define('WAIZ_SMTP_FROM',      getenv('WAIZ_SMTP_FROM')      ?: ''); // defaults to noreply@<host>
if (!defined('WAIZ_SMTP_FROM_NAME')) define('WAIZ_SMTP_FROM_NAME', getenv('WAIZ_SMTP_FROM_NAME') ?: 'Learnify');

// ---------------------------------------------------------------------------
//  Mail relay secret — shared with the Mini App (app/protected/config.local.php).
//  The Mini App posts e-mail send requests to /email_relay.php signed with this
//  value so the MAIN system is the single place that actually sends mail.
//  CHANGE THIS to a long random string and use the SAME value in both files.
// ---------------------------------------------------------------------------
if (!defined('WAIZ_MAIL_RELAY_SECRET')) {
    define('WAIZ_MAIL_RELAY_SECRET', getenv('WAIZ_MAIL_RELAY_SECRET') ?: 'waiz-local-mail-relay-2026-6f33883a59444820b7b8b0d3df97d40e');
}

// Learnify runs on its own bot (@learnifyapp_bot) while long-time players still
// arrive through the original bot. Mini App initData is signed by whichever bot
// opened it, so BOTH tokens must be accepted - the account is keyed on the
// Telegram user id, which is identical either way, so balances carry over.
if (!defined('LEARNIFY_BOT_TOKEN')) define('LEARNIFY_BOT_TOKEN', '8839373655:AAEZ3qlbUA95b2QMfAXXUoo9gaFJNxcx5WQ');
if (!defined('LEARNIFY_BOT_USERNAME')) define('LEARNIFY_BOT_USERNAME', 'learnifyapp_bot');

// ---------------------------------------------------------------------------
//  Maintenance tools key.
//
//  Gates tools/session-cleanup.php over the web. Without it that script answers
//  404 to every request, which is safe but also means it cannot be run on a host
//  with no shell — and it is the relief valve when the inode quota fills.
//
//    https://waizearn.com/tools/session-cleanup.php?key=997ba734dc344ee9ca3773f8e7a80257
//    add &purge=1 to actually delete (without it, it only reports)
//
//  Change this value at any time; it is used nowhere else.
// ---------------------------------------------------------------------------
if (!defined('WAIZ_TOOL_KEY')) define('WAIZ_TOOL_KEY', getenv('WAIZ_TOOL_KEY') ?: '997ba734dc344ee9ca3773f8e7a80257');

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === basename(__FILE__)) {
    http_response_code(404);
    exit;
}
return [
    // The LIVE Hearnify database (Hostinger: u450699559_db_hearnify on localhost).
    // XAMPP carries a local copy under the same name, user and password, so this
    // one file is correct on both machines. Environment variables still win, and
    // a connection verified in Dashboard > Database & Storage (hearnify.db.php)
    // wins over this file.
    'db_host' => 'localhost',
    'db_name' => 'u450699559_db_hearnify',
    'db_user' => 'u450699559_hearnify',
    'db_pass' => 'Kzenjutsu.27',
    'db_charset' => 'utf8mb4',
    'telegram_bot_token' => '8889722231:AAFD3VuUAXyTOEYnbGIzkBlVWa_IQVynUGc',
    'telegram_bot_username' => 'hearnify_bot',
    'monetag_zone' => '11623093',
    'audius_api_key' => '0x6c62c5fc1567a79eeab49eacb0455fb6fa24b9fd',
    'audius_bearer_token' => 'QcNsnQe3RiumZ4QVG731Nflvmr-GdorTvwm_OulG_oU=',
    // Keep this last: it is the signature key for the Telegram Mini App that
    // users launch. A token from a different bot makes valid initData fail
    // HMAC verification and produces the misleading “Open from Telegram” UI.
    'telegram_bot_token' => '8889722231:AAFD3VuUAXyTOEYnbGIzkBlVWa_IQVynUGc',
    'telegram_bot_username' => 'hearnify_bot',
];

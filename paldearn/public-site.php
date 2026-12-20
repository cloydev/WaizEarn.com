<?php
declare(strict_types=1);
// paldearn.waizearn.com (2026-11-14): when that subdomain's folder is this one, this folder's .htaccess sends every request
// for the subdomain here and the visitor gets the paldearn website (public_html/subdomain/paldearn/), never the Mini App.
// The Mini App keeps opening at waizearn.com/paldearn inside Telegram. See subdomain/serve.php.
// If public_html/subdomain/ is ever missing (it was lost in a full-folder copy on 2026-11-25 and this subdomain answered
// HTTP 500), visitors land on the main website instead of an error page.
$waizSiteServer = dirname(__DIR__) . '/subdomain/serve.php';
if (!is_file($waizSiteServer)) { header('Cache-Control: no-store, max-age=0'); header('Location: https://waizearn.com/', true, 302); exit; }
require $waizSiteServer;
waizSiteServe('paldearn');

<?php
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://telegram.org; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'none'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="member-endpoint" content="account.php"><script src="https://telegram.org/js/telegram-web-app.js"></script>
<meta name="theme-color" content="#080f20"><title>Member desk</title>
<link rel="stylesheet" href="central.css"><link rel="stylesheet" href="member.css"><link rel="stylesheet" href="activities.css"></head><body>
<div id="splash" hidden></div><header id="head"></header><main id="main"></main>
<div id="status" role="status" aria-live="polite"></div><dialog id="pop" aria-labelledby="modal"></dialog>
<noscript>Turn on JavaScript to open this preview.</noscript>
<script src="core.js"></script><script src="studio.js"></script><script src="classics.js"></script><script src="exchange.js"></script><script src="views.js"></script><script src="moon.js"></script><script src="activities.js"></script><script src="router.js"></script>
</body></html>

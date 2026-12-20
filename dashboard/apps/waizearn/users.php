<?php
/**
 * Learnify users — the shared directory (2026-09-23).
 *
 * The screen every app now uses lives in partials/user-directory.php; this file
 * only names the app. The previous Learnify-only markup and its half of
 * assets/js/dashboard.js are superseded by ud-kit.js, which gives the other
 * three apps the same search, filters, pager, action panels and managed
 * accounts. The old page is kept in C:\xampp\waiz-quarantine-2026-09-23-users.
 */
$udApp = 'learnify';
require dirname(__DIR__, 2) . '/partials/user-directory.php';

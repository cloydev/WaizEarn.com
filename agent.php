<?php
// Agent portal door. Same engine as dashboard.php, but DASHBOARD_PORTAL
// 'manager' scopes the login to agent PINs (waiz_agents) and renders the
// agent panel only: Dashboard, Users (view-only), Task Requests, Support Inbox.
//
// Reachable ONLY through the secret URL (see WAIZ_AGENT_URL_KEY in
// functions.php + the rewrite in .htaccess); direct agent.php hits 404.
define('DASHBOARD_PORTAL', 'manager');
require __DIR__ . '/dashboard.php';

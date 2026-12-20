<?php
declare(strict_types=1);
// This document belongs inside the masked frame. Session and role checks
// still apply for clients that do not send Fetch Metadata.
if (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document') {
    http_response_code(404);
    exit;
}
require __DIR__.'/bootstrap.php';
if (!dashAuthenticated() || empty($_SESSION['waiz_admin_entry_v2'])) {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    echo "<!DOCTYPE HTML><html lang=\"en\"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL was not found on this server.</p></body></html>";
    exit;
}
require __DIR__.'/auth.php';
require_once __DIR__.'/legacy-redirect.php';
require __DIR__.'/services/DashboardNavigationService.php';
$routes=require __DIR__.'/routes.php';
$route=(string)($_GET['page']??'overview');
if(!isset($routes[$route]))$route='overview';
$meta=$routes[$route];
// One-time removal of managed accounts and the retired Auto Bot (2026-10-23): runs on the first page view after
// the upload, archives every row it removes, and is skipped for the rest of the session once finished.
try{require_once dirname(__DIR__).'/shared/managed-cleanup.php';waizManagedCleanupDashboard();}catch(Throwable $e){error_log('Managed cleanup: '.$e->getMessage());}
// Most dashboard visits are company/Learnify pages. Do not pay the cost of
// Hearnify's entire listener runtime unless the operator actually opens one
// of its management screens.
if (($meta['group'] ?? '') === 'hearnify') dashLoadHearnifyRuntime();
$groups=[
    'company'=>['title'=>'Company','items'=>['overview','users','company-users','redeem-requests','apps','ad-management','watch-value','waizhub','waizearn-site','browser-play','reviews','sustainability','announcements','link-pages','waizearn-linktree','currency-values','demo-center','tutorials','update-video','database-storage']],
    'waizearn'=>['title'=>'Learnify','items'=>['waizearn-overview','waizearn-users','waizearn-ads','waizearn-rewards','waizearn-waiz-cash','waizearn-exam','waizearn-quizbank','waizearn-announcements','waizearn-notifications','waizearn-object-designer','waizearn-rankings','waizearn-tools','waizearn-task-requests','waizearn-redeem-requests','waizearn-support','waizearn-bot']],
    'paldearn'=>['title'=>'Pald Earn','items'=>['paldearn-overview','paldearn-users','paldearn-content','paldearn-economy','paldearn-ads','paldearn-rankings','paldearn-teams','paldearn-redemptions','paldearn-wheel','paldearn-raffle','paldearn-rooms','paldearn-mining','paldearn-automations','paldearn-support','paldearn-settings','paldearn-audit','paldearn-bot']],
    'hearnify'=>['title'=>'Hearnify','items'=>['hearnify-overview','hearnify-users','hearnify-listening','hearnify-rewards','hearnify-pulse','hearnify-get-code','hearnify-hearn-cash','hearnify-hearn-cash-fees','hearnify-economy','hearnify-music-provider','hearnify-ads','hearnify-redemptions','hearnify-content','hearnify-tricks','hearnify-access','hearnify-fraud','hearnify-announcements','hearnify-control','hearnify-settings']],
    'promoters'=>['title'=>'Promoters','items'=>['promoters-overview','promoters-reviews','promoters-agents','promoters-payouts','promoters-members','promoters-support','promoters-builds','promoters-promos','promoters-settings']],
    'tracearn'=>['title'=>'Tracearn','items'=>['tracearn-overview','tracearn-users','tracearn-control','tracearn-routes','tracearn-season','tracearn-journey','tracearn-ranking','tracearn-rooms','tracearn-referrals','tracearn-duels','tracearn-economy','tracearn-withdrawals','tracearn-payouts','tracearn-rewards','tracearn-content','tracearn-support','tracearn-settings','tracearn-security','tracearn-diagnostics','tracearn-ads']],
/* lorcove:group:start */
    'lorcove'=>['title'=>'Lorcove','items'=>['lorcove-overview','lorcove-templates','lorcove-library','lorcove-projects','lorcove-people','lorcove-inquiries','lorcove-sponsorship','lorcove-mail','lorcove-settings']],
/* lorcove:group:end */
];
$groupTitle=$groups[$meta['group']]['title']??'Company';
// Opening a page marks its queue as read, so its badge clears and only
// lights again for items that arrive afterwards. Stamped BEFORE the badges
// are read, so the page you are standing on never shows a count for itself.
DashboardNavigationService::markSeen($route);
$navBadges=DashboardNavigationService::badges();
function dashRouteIconSvg(string $item):string
{
    static $keys=[
        'overview'=>'home','users'=>'users','reviews'=>'reward','sustainability'=>'wallet','company-users'=>'users','redeem-requests'=>'wallet','apps'=>'apps','ad-management'=>'ads','watch-value'=>'coins','waizhub'=>'prism','announcements'=>'bell','announcement-broadcasts'=>'megaphone','announcement-email'=>'broadcast','telegram-announcements'=>'broadcast','announcement-popup'=>'canvas','demo-center'=>'demo','tutorials'=>'demo','update-video'=>'megaphone','database-storage'=>'cloud','currency-values'=>'coins','logs'=>'logs','settings'=>'settings',
        'waizearn-site'=>'link','browser-play'=>'browser','waizearn-overview'=>'home','waizearn-bot'=>'bot','waizearn-users'=>'users','waizearn-ads'=>'ads','waizearn-rewards'=>'reward','waizearn-waiz-cash'=>'wallet','waizearn-exam'=>'exam','waizearn-quizbank'=>'quiz','waizearn-announcements'=>'bell','waizearn-notifications'=>'bell','waizearn-object-designer'=>'canvas','waizearn-linktree'=>'link','waizearn-rankings'=>'rank','waizearn-tools'=>'tools','waizearn-task-requests'=>'tasks','waizearn-redeem-requests'=>'wallet','waizearn-support'=>'support',
        'paldearn-overview'=>'home','paldearn-bot'=>'bot','paldearn-raffle'=>'reward','paldearn-wheel'=>'reward','paldearn-mining'=>'reward','paldearn-rooms'=>'reward','paldearn-automations'=>'megaphone','paldearn-users'=>'users','paldearn-rewards'=>'reward','paldearn-redemptions'=>'wallet','paldearn-settings'=>'settings',
        'promoters-overview'=>'home','promoters-reviews'=>'tasks','promoters-agents'=>'users','promoters-payouts'=>'wallet','promoters-members'=>'users','promoters-support'=>'support','promoters-builds'=>'apps','promoters-promos'=>'megaphone','promoters-settings'=>'settings',
        'tracearn-overview'=>'home','tracearn-users'=>'users','tracearn-economy'=>'economy','tracearn-rewards'=>'reward','tracearn-withdrawals'=>'wallet','tracearn-journey'=>'rank','tracearn-season'=>'bell','tracearn-ranking'=>'rank','tracearn-rooms'=>'rank','tracearn-payouts'=>'wallet','tracearn-routes'=>'apps','tracearn-ads'=>'ads','tracearn-security'=>'shield','tracearn-diagnostics'=>'tools',
/* lorcove:icons:start */
        'lorcove-overview'=>'home','lorcove-templates'=>'apps','lorcove-library'=>'canvas','lorcove-projects'=>'link','lorcove-people'=>'users','lorcove-inquiries'=>'support','lorcove-sponsorship'=>'megaphone','lorcove-mail'=>'broadcast','lorcove-settings'=>'settings',
/* lorcove:icons:end */
        'hearnify-overview'=>'home','hearnify-users'=>'users','hearnify-listening'=>'listening','hearnify-rewards'=>'reward','hearnify-pulse'=>'listening','hearnify-economy'=>'economy','hearnify-music-provider'=>'music','hearnify-ads'=>'ads','hearnify-redemptions'=>'wallet','hearnify-content'=>'music','hearnify-fraud'=>'shield','hearnify-announcements'=>'bell','hearnify-settings'=>'settings',
        // Sections the section launcher lists that the old sidebar never showed (they fell back to "home").
        'announcement-destinations'=>'broadcast','announcement-schedules'=>'tasks','announcement-content'=>'canvas','announcement-share'=>'link','link-pages'=>'link',
        'paldearn-content'=>'quiz','paldearn-economy'=>'economy','paldearn-world'=>'economy','paldearn-ads'=>'ads','paldearn-rankings'=>'rank','paldearn-teams'=>'users','paldearn-support'=>'support','paldearn-audit'=>'logs',
        'hearnify-hearn-cash'=>'wallet','hearnify-hearn-cash-fees'=>'settings','hearnify-get-code'=>'tasks','hearnify-tricks'=>'tools','hearnify-access'=>'shield','hearnify-control'=>'settings',
        'tracearn-support'=>'users','tracearn-control'=>'settings','tracearn-duels'=>'users','tracearn-referrals'=>'link','tracearn-content'=>'canvas','tracearn-settings'=>'settings',
    ];
    static $icons=[
        'home'=>'<path d="M3 10.8 12 3l9 7.8"/><path d="M5.5 9.5V21h13V9.5"/><path d="M9.5 21v-7h5v7"/>',
        'browser'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M6.5 6.5h.01M9.5 6.5h.01"/>',
        'users'=>'<circle cx="9" cy="8" r="3"/><path d="M3.5 20v-2a5.5 5.5 0 0 1 11 0v2"/><path d="M16 5.3a3 3 0 0 1 0 5.4M17 14a5 5 0 0 1 3.5 4.8V20"/>',
        'wallet'=>'<path d="M4 6.5h14a2 2 0 0 1 2 2V19H4a2 2 0 0 1-2-2V6.5a3 3 0 0 1 3-3h12"/><path d="M15 11h5v5h-5a2.5 2.5 0 0 1 0-5Z"/>',
        'prism'=>'<path d="M12 2 22 8v8l-10 6-10-6V8z"/><path d="m7 9 2.6 6L12 10l2.4 5L17 9"/>','apps'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
        'canvas'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 16l3.5-4 3 3 2.5-2 3 3M8 8h.01"/>',
        'demo'=>'<path d="m8 5 11 7-11 7Z"/><rect x="2" y="3" width="20" height="18" rx="3"/>',
        'cloud'=>'<path d="M7 18a4.5 4.5 0 1 1 .6-8.96A6 6 0 0 1 19.2 10.6 3.8 3.8 0 0 1 18 18Z"/><path d="M8.5 15h7M8.5 12.2h7"/>',
        'coins'=>'<ellipse cx="12" cy="6" rx="7.5" ry="3"/><path d="M4.5 6v5c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3V6"/><path d="M4.5 11v5c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3v-5"/>',
        'logs'=>'<path d="M5 4h14v17H5z"/><path d="M8 2h8v4H8zM8 10h8M8 14h8M8 18h5"/>',
        'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-2.8 2.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-4V21a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 3 14H2.8v-4H3a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.2 7 7 4.2l.1.1a1.7 1.7 0 0 0 1.9.3A1.7 1.7 0 0 0 10 3V2.8h4V3a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1L19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v4H21a1.7 1.7 0 0 0-1.6 1Z"/>',
        'bot'=>'<rect x="4" y="7" width="16" height="13" rx="3"/><path d="M12 3v4M8 12h.01M16 12h.01M8 16h8"/>',
        'megaphone'=>'<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15 8.5a4 4 0 0 1 0 7M18 6a7.5 7.5 0 0 1 0 12"/>',
        'broadcast'=>'<circle cx="12" cy="12" r="2.5"/><path d="M7.8 7.8a6 6 0 0 0 0 8.4M16.2 16.2a6 6 0 0 0 0-8.4M4.9 4.9a10 10 0 0 0 0 14.2M19.1 19.1a10 10 0 0 0 0-14.2"/>',
        'ads'=>'<path d="m3 11 12-5v12L3 13zM15 10l4-2v8l-4-2M6 14l1 6h4l-2-7"/>',
        'reward'=>'<path d="M4 10h16v11H4zM2 6h20v4H2zM12 6v15M12 6H8.5a2.5 2.5 0 1 1 0-5C11 1 12 6 12 6Zm0 0h3.5a2.5 2.5 0 1 0 0-5C13 1 12 6 12 6Z"/>',
        'exam'=>'<path d="M6 3h12v18H6zM9 3V1h6v2M9 8h6M9 12h6M9 16h4"/>',
        'quiz'=>'<circle cx="12" cy="12" r="9"/><path d="M9.8 9a2.3 2.3 0 1 1 3.1 2.2c-.9.4-.9 1.1-.9 1.8M12 17h.01"/>',
        'link'=>'<path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1.1 1.1M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1.1-1.1"/>',
        'rank'=>'<path d="M4 21v-7h5v7M10 21V8h5v13M16 21V3h5v18M2 21h21"/>',
        'tools'=>'<path d="M14.7 6.3a4 4 0 0 0-5-5L12 3.6 9.6 6 7.3 3.7a4 4 0 0 0 5 5L4 17l3 3 8.3-8.3a4 4 0 0 0 5-5L18 9l-3-3Z"/>',
        'tasks'=>'<path d="M9 5h11M9 12h11M9 19h11M3 5l1 1 2-2M3 12l1 1 2-2M3 19l1 1 2-2"/>',
        'support'=>'<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6 9 9M15 15l3.4 3.4M18.4 5.6 15 9M9 15l-3.4 3.4"/><circle cx="12" cy="12" r="4"/>',
        'listening'=>'<path d="M4 13v-2a8 8 0 0 1 16 0v2M4 13h3v7H5a2 2 0 0 1-2-2v-3a2 2 0 0 1 1-2ZM20 13h-3v7h2a2 2 0 0 0 2-2v-3a2 2 0 0 0-1-2Z"/>',
        'economy'=>'<circle cx="12" cy="12" r="9"/><path d="M15 8.5c-.7-.5-1.6-.8-2.6-.8-1.6 0-2.7.8-2.7 2s1 1.8 2.8 2.2 2.8 1 2.8 2.2-1.2 2.2-2.9 2.2c-1.1 0-2.2-.4-3-1M12.5 5.5v13"/>',
        'music'=>'<path d="M9 18V5l11-2v13M9 8l11-2"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/>',
        'shield'=>'<path d="M12 2 20 5v6c0 5-3.4 8.6-8 11-4.6-2.4-8-6-8-11V5Z"/><path d="m9 12 2 2 4-5"/>',
    ];
    $key=$keys[$item]??'home';
    return '<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'.$icons[$key].'</svg>';
}
/* ---- Graphite Mint shell data (presentation only) --------------------------------------------------------
   Five primary destinations open each group's existing overview. Every other route stays one step away in the
   section launcher, which lists every entry of routes.php (aliases skipped) grouped as the old sidebar did; it
   lives inside #dashboardNav so dashboard-nav.js keeps syncing its .nav-count badges and active states. */
$dashPrimary=[
    'company'=>['page'=>'overview','label'=>'Company','logo'=>''],
    'waizearn'=>['page'=>'waizearn-overview','label'=>'Learnify','logo'=>'../learnify/images/learnify-logo-64.png'],
    'paldearn'=>['page'=>'paldearn-overview','label'=>'Pald Earn','logo'=>'../paldearn/assets/fallback/logo.svg?v=20261020'],
    'hearnify'=>['page'=>'hearnify-overview','label'=>'Hearnify','logo'=>'../hearnify/images/hearnify-logo-64.png'],
    'promoters'=>['page'=>'promoters-overview','label'=>'Promoters','logo'=>'../promoters/promoters_logo_96.png'],
    // 2026-11-27: on the app rail and the phones' app bar too (its sections were reachable only through the launcher).
    'tracearn'=>['page'=>'tracearn-overview','label'=>'Tracearn','logo'=>'../tracearn/assets/logo.webp'],
/* lorcove:primary:start */
    'lorcove'=>['page'=>'lorcove-overview','label'=>'Lorcove','logo'=>'assets/lorcove/lorcove-symbol-96.png'],
/* lorcove:primary:end */
];
// paldearn-world and paldearn-rewards are older addresses for pages that already have an entry; they stay reachable.
$dashLauncher=[];$dashPlaced=['paldearn-world','paldearn-rewards'];
foreach($groups as $gk=>$g){$dashLauncher[$gk]=['title'=>$g['title'],'sub'=>'','items'=>$g['items']];$dashPlaced=array_merge($dashPlaced,$g['items']);}
foreach($routes as $rk=>$rm){if(in_array($rk,$dashPlaced,true))continue;$gk=(string)$rm['group'];if(!isset($dashLauncher[$gk]))$dashLauncher[$gk]=['title'=>ucfirst($gk),'sub'=>'','items'=>[]];$dashLauncher[$gk]['items'][]=$rk;$dashPlaced[]=$rk;}
$dashLabel=static fn(string $r):string=>html_entity_decode((string)($routes[$r]['label']??$r),ENT_QUOTES|ENT_HTML5,'UTF-8');
$dashGroupKey=(string)$meta['group'];
$dashGroupHome=$dashPrimary[$dashGroupKey]['page']??($dashGroupKey==='tracearn'?'tracearn-overview':'overview');
$dashPageLabel=$dashLabel($route);
function dashUiIcon(string $name):string{
    static $i=[
        'company'=>'<path d="M4 21V5.5A1.5 1.5 0 0 1 5.5 4H13a1.5 1.5 0 0 1 1.5 1.5V21M14.5 10h4A1.5 1.5 0 0 1 20 11.5V21M2.5 21h19M8 8h2.5M8 12h2.5M8 16h2.5M17 14h.01M17 17.5h.01"/>',
        'grid'=>'<rect x="4" y="4" width="6.5" height="6.5" rx="1.6"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.6"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.6"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.6"/>',
        'search'=>'<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.4-4.4"/>',
        'menu'=>'<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close'=>'<path d="M6 6l12 12M18 6 6 18"/>',
        'chev'=>'<path d="m7 10 5 5 5-5"/>',
        'logout'=>'<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H3"/>',
        'user'=>'<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
        'arrow'=>'<path d="M5 12h14M13 6l6 6-6 6"/>',
        'megaphone'=>'<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15 8.5a4 4 0 0 1 0 7M18 6a7.5 7.5 0 0 1 0 12"/>',
    ];
    return '<svg class="gm-ic" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'.($i[$name]??'').'</svg>';
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="dark"><title><?=dashEscape($dashPageLabel)?> · Waiz Company</title><link rel="stylesheet" href="assets/css/dashboard.css?v=<?=filemtime(__DIR__.'/assets/css/dashboard.css')?>"><link rel="stylesheet" href="assets/css/company.css?v=<?=filemtime(__DIR__.'/assets/css/company.css')?>"><link rel="stylesheet" href="assets/css/dashboard-ux.css?v=<?=filemtime(__DIR__.'/assets/css/dashboard-ux.css')?>"><link rel="stylesheet" href="assets/css/graphite.css?v=<?=filemtime(__DIR__.'/assets/css/graphite.css')?>"><link rel="stylesheet" href="assets/css/mobile.css?v=<?=filemtime(__DIR__.'/assets/css/mobile.css')?>"><link rel="stylesheet" href="assets/css/shell-nav.css?v=<?=filemtime(__DIR__.'/assets/css/shell-nav.css')?>"><link rel="stylesheet" href="assets/css/violet.css?v=<?=filemtime(__DIR__.'/assets/css/violet.css')?>">
<?php /* Page modules read window.DASH_CSRF (redeem-requests, telegram-announcements,
   managed-accounts). It was never assigned anywhere, so each of them posted an empty
   csrf_token and was rejected. It is emitted here, in the shell, because dashboard-nav.js
   replaces only <main> — a token written inside a page would be torn out on the first
   navigation. It sits in <head> because a page module's own inline script reads the token
   while the shell is still streaming <main>. The value is the session token, so it stays
   valid for the whole session and needs no refresh after a soft swap. */ ?>
<script>window.DASH_CSRF=<?=json_encode(dashCsrfToken())?>;</script>
</head>
<body class="waiz-admin" data-dashboard-group="<?=dashEscape($dashGroupKey)?>"><div class="dash-shell">
<aside id="dashboardNav" class="gm-side">
 <a class="dash-brand gm-brand" href="?page=overview" aria-label="Waiz company overview"><img src="../images/waiz-logo-64.png" alt="" width="32" height="32"><b>Waiz</b></a>
 <nav class="gm-primary" aria-label="Dashboard">
 <?php foreach($dashPrimary as $pk=>$pr):?><a href="?page=<?=dashEscape($pr['page'])?>" data-group="<?=dashEscape($pk)?>"<?=$route===$pr['page']?' class="active"':''?>><?php if($pr['logo']!==''):?><img src="<?=dashEscape($pr['logo'])?>" alt="" width="26" height="26"><?php else:?><?=dashUiIcon('company')?><?php endif?><span><?=dashEscape($pr['label'])?></span><i class="gm-dot" aria-hidden="true"></i></a>
 <?php endforeach?></nav>
 <div class="gm-side-foot">
  <button type="button" class="gm-all" data-launcher-open="all"><?=dashUiIcon('grid')?><span>All tools</span><i class="gm-dot" aria-hidden="true"></i></button>
  <details class="gm-account"><summary><span class="gm-avatar"><?=dashUiIcon('user')?></span><span>Admin</span><?=dashUiIcon('chev')?></summary>
   <div class="gm-menu" role="menu"><p>Signed in as administrator</p>
    <form action="<?=dashEscape(dashboardMaskedPath())?>" method="post" target="_top">
     <input type="hidden" name="waiz_sign_out" value="<?=dashEscape($_SESSION['waiz_admin_sign_out'] ?? '')?>">
     <button type="submit" role="menuitem"><?=dashUiIcon('logout')?>Sign out</button>
    </form>
   </div></details>
 </div>
 <?php /* The sections of every app (2026-11-27, two-level navigation): only the one of the app you are in shows
    (shell-nav.css follows body[data-dashboard-group]), so they stay right after a soft navigation, and dashboard-nav.js keeps
    their active state and counts in sync like every other #dashboardNav link. */ ?>
 <div class="gm-secs-wrap">
 <?php foreach($dashLauncher as $gk=>$lg): $gp=$dashPrimary[$gk]??null; $gt=(string)($groups[$gk]['title']??$lg['title']);?><nav class="gm-secs" data-sec-group="<?=dashEscape($gk)?>" aria-label="<?=dashEscape($gt)?> sections">
  <div class="gm-secs-head"><?php if($gp&&$gp['logo']!==''):?><img src="<?=dashEscape($gp['logo'])?>" alt="" width="26" height="26"><?php else:?><?=dashUiIcon('company')?><?php endif?><span><?=dashEscape($gt)?></span></div>
  <?php foreach($lg['items'] as $item): if(!isset($routes[$item]))continue;?><a class="<?=$route===$item?'active':''?>" href="?page=<?=dashEscape($item)?>" title="<?=dashEscape($dashLabel($item))?>"><?=dashRouteIconSvg($item)?><span><?=dashEscape($dashLabel($item))?></span><?php if(!empty($navBadges[$item])):?><em class="nav-count"><?=dashEscape(DashboardNavigationService::label((int)$navBadges[$item]))?></em><?php endif?></a><?php endforeach?>
 </nav><?php endforeach?>
 </div>
 <dialog id="dashLauncher" class="gm-launcher" aria-labelledby="dashLauncherTitle">
  <div class="gm-l-head"><h2 id="dashLauncherTitle">Find a section</h2>
   <label class="gm-l-search"><?=dashUiIcon('search')?><span class="sr-only">Filter sections</span><input type="search" id="dashLauncherFilter" placeholder="Search sections" autocomplete="off" spellcheck="false"></label>
   <button type="button" class="gm-icon" data-launcher-close aria-label="Close"><?=dashUiIcon('close')?></button></div>
  <div class="gm-l-tabs" role="tablist" aria-label="Section groups">
   <button type="button" role="tab" data-launcher-tab="all" aria-selected="true">All</button>
   <?php foreach($dashLauncher as $gk=>$lg):?><button type="button" role="tab" data-launcher-tab="<?=dashEscape($gk)?>" aria-selected="false"><?=dashEscape($lg['title'])?></button><?php endforeach?>
  </div>
  <div class="gm-l-body">
   <?php foreach($dashLauncher as $gk=>$lg):?><section class="gm-l-group" data-launcher-group="<?=dashEscape($gk)?>"><h3><?=dashEscape($lg['title'])?><?php if($lg['sub']!==''):?> <small><?=dashEscape($lg['sub'])?></small><?php endif?></h3>
    <div class="gm-l-list"><?php foreach($lg['items'] as $item): if(!isset($routes[$item]))continue;?><a class="<?=$route===$item?'active':''?>" href="?page=<?=dashEscape($item)?>"><?=dashRouteIconSvg($item)?><span><?=dashEscape($dashLabel($item))?></span><?php if(!empty($navBadges[$item])):?><em class="nav-count"><?=dashEscape(DashboardNavigationService::label((int)$navBadges[$item]))?></em><?php endif?></a><?php endforeach?></div>
   </section><?php endforeach?>
   <p class="gm-l-empty" hidden>No section matches that search.</p>
  </div>
 </dialog>
</aside>
<main><header class="dash-top">
 <button id="menuButton" type="button" class="gm-icon gm-menu-btn" aria-label="Open dashboard menu"><?=dashUiIcon('menu')?></button>
 <nav class="gm-crumbs" aria-label="Breadcrumb"><a href="?page=<?=dashEscape($dashGroupHome)?>"><?=dashEscape($groupTitle)?></a><span aria-hidden="true">/</span><h1><?=dashEscape($dashPageLabel)?></h1></nav>
 <?php if($route!=='overview'):?><button type="button" class="gm-tools" data-launcher-open="<?=dashEscape($dashGroupKey)?>"><?=dashUiIcon('grid')?><span><?=dashEscape($dashGroupKey==='tracearn'?'Tracearn':$groupTitle)?> tools</span></button><?php endif?>
 <button type="button" class="gm-find" data-launcher-open="all" aria-keyshortcuts="Control+K Meta+K"><?=dashUiIcon('search')?><span>Find a section</span><kbd data-gm-kbd>Ctrl K</kbd></button>
 <details class="gm-acct"><summary aria-label="Account menu"><span class="gm-avatar"><?=dashUiIcon('user')?></span></summary>
  <div class="gm-menu" role="menu"><p>Signed in as administrator</p><form method="get" target="_top" action="../dashboard.php"><input type="hidden" name="logout" value="1"><button type="submit" role="menuitem"><?=dashUiIcon('logout')?>Sign out</button></form></div></details>
</header>
<?php /* Phones (2026-11-27): the sections of this app as a strip of icons under the header — part of <main>, so every
   navigation renders it again for the app you are in. */ $dashStrip=$dashLauncher[$dashGroupKey]['items']??[];?>
<nav class="gm-strip" aria-label="<?=dashEscape($groupTitle)?> sections"><?php foreach($dashStrip as $item): if(!isset($routes[$item]))continue;?><a class="<?=$route===$item?'active':''?>" href="?page=<?=dashEscape($item)?>" title="<?=dashEscape($dashLabel($item))?>"<?=$route===$item?' aria-current="page"':''?>><?=dashRouteIconSvg($item)?><span><?=dashEscape($dashLabel($item))?></span><?php if(!empty($navBadges[$item])):?><em class="nav-count"><?=dashEscape(DashboardNavigationService::label((int)$navBadges[$item]))?></em><?php endif?></a><?php endforeach?></nav>
<section class="module"><?php require __DIR__.'/'.$meta['file'];?></section></main>
<nav class="gm-tabbar" aria-label="Apps"><?php foreach($dashPrimary as $pk=>$pr):?><a href="?page=<?=dashEscape($pr['page'])?>" data-group="<?=dashEscape($pk)?>"><?php if($pr['logo']!==''):?><img src="<?=dashEscape($pr['logo'])?>" alt="" width="26" height="26"><?php else:?><?=dashUiIcon('company')?><?php endif?><span><?=dashEscape($pk==='paldearn'?'Pald':$pr['label'])?></span><i class="gm-dot" aria-hidden="true"></i></a><?php endforeach?></nav>
</div><script src="assets/js/dashboard-ux.js?v=<?=filemtime(__DIR__.'/assets/js/dashboard-ux.js')?>"></script><script src="assets/js/dashboard.js?v=<?=filemtime(__DIR__.'/assets/js/dashboard.js')?>"></script><script src="assets/js/dashboard-nav.js?v=<?=filemtime(__DIR__.'/assets/js/dashboard-nav.js')?>"></script><script src="assets/js/dashboard-notify.js?v=<?=filemtime(__DIR__.'/assets/js/dashboard-notify.js')?>"></script><script src="assets/js/dashboard-shell.js?v=<?=filemtime(__DIR__.'/assets/js/dashboard-shell.js')?>"></script><script src="assets/js/dashboard-mobile.js?v=<?=filemtime(__DIR__.'/assets/js/dashboard-mobile.js')?>" defer></script></body></html>

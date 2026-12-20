<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once dirname(__DIR__).'/shared/adblock-guard.php';
if(isset($_GET['api'])){require __DIR__.'/api/index.php';exit;}
if(isset($_GET['postback'])){require __DIR__.'/api/monetag-postback.php';exit;}
// Browser door (2026-11-14): outside Telegram this address leads to the PaldEarn website, paldearn.waizearn.com.
// Telegram launches, the API and postback above, posts and local copies are never redirected (shared/site-door.php).
require_once dirname(__DIR__).'/shared/site-door.php';
waizSiteDoorRedirect('paldearn');
// Artwork map: every name in config/assets.php -> existing PNG (images/icons|images/games) -> fallback SVG -> null.
// Drop a PNG with the documented name into images/icons and it is used automatically (no code change). See docs/ASSET_MANIFEST.json.
$assets=\PaldEarn\AssetService::publicMap();$logo=$assets['logo']??'assets/fallback/logo.svg';
// Every artwork file actually present (name => path?v=mtime). The client maps its own names (stone, iron, level1…) against this list.
// WebP first (2026-10-19): each operator .ico/.png has a light .webp copy of the SAME art beside it
// (the home's currency and level icons were 55-118 KB each; the copies are 3-8 KB).
// A light .webp copy wins only while it is at least as new as the art it was made from, so an operator who replaces
// an icon sees the new file straight away (then its copy can be regenerated).
$files=[];foreach(['images','images/icons','images/games'] as $dir){$by=[];foreach(['webp','png','ico','jpg'] as $ext)foreach(glob(__DIR__.'/'.$dir.'/*.'.$ext)?:[] as $p)$by[pathinfo($p,PATHINFO_FILENAME)][$ext]=$p;
 foreach($by as $name=>$v){if(isset($files[$name]))continue;$pick=null;if(isset($v['webp'])){$pick=$v['webp'];$w=filemtime($pick);foreach(['png','ico','jpg'] as $e)if(isset($v[$e])&&filemtime($v[$e])>$w+1){$pick=null;break;}}if(!$pick)foreach(['png','ico','jpg','webp'] as $e)if(isset($v[$e])){$pick=$v[$e];break;}$files[$name]=$dir.'/'.basename($pick).'?v='.filemtime($pick);}}
if(isset($files['logo']))$logo=$files['logo'];
// Brand: favicon/app icon from the new P logo; the loading art ships as WebP (JPEG fallback) for a light first paint.
$favicon=is_file(__DIR__.'/images/logo-64.png')?'images/logo-64.png?v='.filemtime(__DIR__.'/images/logo-64.png'):$logo;$touch=is_file(__DIR__.'/images/logo-180.png')?'images/logo-180.png?v='.filemtime(__DIR__.'/images/logo-180.png'):$logo;
$bootArt=is_file(__DIR__.'/images/loading-bg.webp')?'images/loading-bg.webp?v='.filemtime(__DIR__.'/images/loading-bg.webp'):'';$bootArtJpg=is_file(__DIR__.'/images/loading-bg.jpg')?'images/loading-bg.jpg?v='.filemtime(__DIR__.'/images/loading-bg.jpg'):'';$mark=is_file(__DIR__.'/images/logo-mark.webp')?'images/logo-mark.webp?v='.filemtime(__DIR__.'/images/logo-mark.webp'):(is_file(__DIR__.'/images/logo-mark.png')?'images/logo-mark.png?v='.filemtime(__DIR__.'/images/logo-mark.png'):$logo);
$adGuard=waizAdGuardClientConfig('paldearn','api/index.php','images/logo-64.png',\PaldEarn\IdentityService::demoContext()||\PaldEarn\IdentityService::demoAllowed());$adGuard['autostart']=false;
// Demo Center (local only): ?demo=1 plays as the demo player, &demo_as= as a chosen local player.
$demo=(isset($_GET['demo'])||isset($_GET['demo_as']))&&\PaldEarn\IdentityService::demoAllowed()?['as'=>mb_substr(trim((string)($_GET['demo_as']??'')),0,40)]:null;
// Cache-busting: newest mtime across every app script/stylesheet (shell, views, game modules, string packs).
$version='20261018.'.max(array_map('filemtime',array_merge(glob(__DIR__.'/assets/js/*.js')?:[],glob(__DIR__.'/assets/js/*/*.js')?:[],glob(__DIR__.'/assets/css/*.css')?:[],[__FILE__])));
// Stylesheet order (cascade): design system/shell -> shared game stage -> one file per game -> one file per view group.
// Pald Arcade V2 (2026-10-18): one design system + game stages/podiums + secondary screens. Old app.css/game-*.css/views-*.css were removed.
$styles=['pald','pald-games','pald-screens','pald-fx','pald-bonuses','pald-wheel','pald-raffle','pald-arena','pald-obsidian'];
$styles=array_values(array_filter($styles,fn($css)=>is_file(__DIR__.'/assets/css/'.$css.'.css')));
header('X-Content-Type-Options: nosniff');header('Referrer-Policy: strict-origin-when-cross-origin');header('Cache-Control: no-cache');
// Internal rewrites can preserve a slashless Telegram launch URL. Keep assets and API calls in this app.
$launchPath=(string)parse_url($_SERVER['REQUEST_URI']??'/paldearn/',PHP_URL_PATH);
$appBase='/'.ltrim(rtrim((string)preg_replace('~/index\.php$~i','',$launchPath),'/'),'/').'/';
?><!doctype html>
<html lang="en" data-theme="dark"><head><meta charset="utf-8"><?=waizSiteDoorScript('paldearn')?><base href="<?=htmlspecialchars($appBase,ENT_QUOTES)?>"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,minimum-scale=1,user-scalable=no,viewport-fit=cover"><meta name="theme-color" content="#0A0F21"><meta name="description" content="Eight small games. Real progress. Funded rewards. Play Pald Earn in Telegram."><title>Pald Earn</title><link rel="icon" href="<?=htmlspecialchars($favicon)?>"<?=str_ends_with($favicon,'.svg')?' type="image/svg+xml"':''?>><link rel="apple-touch-icon" href="<?=htmlspecialchars($touch)?>"><?php if($bootArt):?><link rel="preload" as="font" type="font/woff2" href="assets/fonts/manrope-var.woff2" crossorigin><link rel="preload" as="font" type="font/woff2" href="assets/fonts/space-grotesk-var.woff2" crossorigin><?php /* The app and the modules it awaits at start load together with the page (no second round trip on slow data). */ foreach(['app','reward-claims','locale','art','howto-art','audio','interactions','profile-ring','button-timers'] as $m):?><link rel="modulepreload" href="assets/js/<?=$m?>.js?v=<?=$version?>"><?php endforeach?><link rel="preload" as="image" href="<?=htmlspecialchars($bootArt)?>" type="image/webp"><?php endif?><?php foreach($styles as $css):?><link rel="stylesheet" href="assets/css/<?=$css?>.css?v=<?=$version?>"><?php endforeach?><script>document.documentElement.dataset.theme="dark";</script><script src="https://telegram.org/js/telegram-web-app.js" defer></script><?=$demo?waizDemoAdsTag('../shared',['11249225']):''?><?php /* RichAds' tag for Pald Earn (pub 1023149, app 9640), verified SDK copy first — empty while RichAds is not serving. */ try{echo \PaldEarn\AdService::headTags('../shared');}catch(\Throwable $e){error_log('Pald RichAds head: '.$e->getMessage());} ?><link rel="stylesheet" href="../shared/social-membership.css?v=<?= (int) filemtime(dirname(__DIR__).'/shared/social-membership.css') ?>">
<script src="../shared/device-key.js?v=<?= (int) filemtime(dirname(__DIR__).'/shared/device-key.js') ?>"></script><?php /* invite guard: before any request (2026-11-13) */ ?>
<script src="../shared/social-membership.js?v=<?= (int) filemtime(dirname(__DIR__).'/shared/social-membership.js') ?>" defer></script>
<?php /* Receipt email + account recovery (2026-11-28): the email sheet a withdrawal opens, Settings › About › Recover my old account. */ ?>
<link rel="stylesheet" href="../shared/account-recovery.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/account-recovery.css') ?>">
<script src="../shared/account-recovery.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/account-recovery.js') ?>" defer></script>
<?php /* Waiz Chat (2026-11-27): the WaizEarn Chat rooms, live in the app (the status row's chat button). */ ?>
<link rel="stylesheet" href="../shared/chat-room.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/chat-room.css') ?>">
<script src="../shared/chat-room.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/chat-room.js') ?>" defer></script>
<link rel="stylesheet" href="../shared/promote-offer.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/promote-offer.css') ?>">
<script src="../shared/promote-offer.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/promote-offer.js') ?>" defer></script>
<?php /* First-run "How to earn" tour (2026-11-14): the shared engine, then Pald Earn's steps. */ ?>
<script src="../shared/app-tour.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/app-tour.js') ?>" defer></script>
<script src="../shared/tour-paldearn.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/tour-paldearn.js') ?>" defer></script>
<?php /* Tutorials page (2026-11-25): Settings › Tutorial and the bots' "How to Earn" buttons; the videos load only when opened. */ $wtuV = (int) @max(array_map('filemtime', glob(dirname(__DIR__).'/shared/tutorials/*') ?: [__FILE__])); ?>
<script src="../shared/tutorials/loader.js?v=<?= $wtuV ?>" data-app="paldearn" data-v="<?= $wtuV ?>" defer></script>
<script src="../shared/bonus-bubble.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/bonus-bubble.js') ?>" defer></script>
<?php /* Popup Studio renderer (2026-11-26): the announcement popup with the admin's animations and effects (+ its video player). */ ?>
<link rel="stylesheet" href="../shared/popup-studio.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/popup-studio.css') ?>">
<script src="../shared/announcement-media.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/announcement-media.js') ?>" defer></script>
<script src="../shared/popup-studio.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/popup-studio.js') ?>" defer></script>
<script src="assets/js/bonus-bubble-init.js?v=<?= (int) @filemtime(__DIR__.'/assets/js/bonus-bubble-init.js') ?>" defer></script>
<?php require_once dirname(__DIR__) . '/shared/waiz-motion.php'; waizMotionHead('paldearn'); ?>
</head>
<body><?php waizMotionIntro('paldearn'); ?><div id="app"><div class="boot bx" id="boot-v2" role="status" aria-live="polite" aria-label="Loading Pald Earn"><div class="bx-art" aria-hidden="true"<?php if($bootArt):?> style="background-image:url('<?=htmlspecialchars($bootArt)?>')"<?php endif?>></div><div class="bx-shade" aria-hidden="true"></div><div class="bx-sparks" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div><div class="bx-panel"><div class="bx-head"><img class="bx-mark" src="<?=htmlspecialchars($mark)?>" alt="" width="34" height="34"><div class="bx-copy"><b id="bx-step">Connecting</b><small id="bx-tip">Getting your games ready</small></div><span class="bx-pct" id="bx-pct">0%</span></div><div class="bar bx-bar"><i style="--v:6%"></i></div><ol class="bx-steps" aria-hidden="true"><li class="on"><span></span>Connect</li><li><span></span>Profile</li><li><span></span>Games</li><li><span></span>Ready</li></ol></div><div id="boot-slow"></div></div></div>
<dialog id="sheet" class="sheet" aria-labelledby="sheet-title"><div class="sheet-grab" aria-hidden="true"></div><div class="sheet-top"><span class="sr-only" id="sheet-kicker"></span><h2 id="sheet-title"></h2><button class="icon-btn" id="sheet-close" aria-label="Close"><svg class="glyph" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div><div class="sheet-body" id="sheet-body"></div><div class="sheet-foot" id="sheet-foot" hidden></div></dialog>
<div class="toasts" id="toasts" aria-live="polite"></div><div class="offline-bar" id="offline" hidden>You’re offline. Your saved rewards are safe. Reconnect to continue.</div>
<script>window.PALD_PUBLIC=<?=json_encode(['assets'=>$assets,'files'=>$files,'bot'=>$GLOBALS['pald_config']['bot_username'],'games'=>$GLOBALS['pald_config']['games'],'version'=>$version,'demo'=>$demo,'bootArt'=>$bootArt,'mark'=>$mark],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;window.__waizAdGuard=<?=json_encode($adGuard,JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script><script src="../shared/adblock-guard.php?js=1" defer></script><script src="../shared/no-zoom.js?v=<?= (int) filemtime(dirname(__DIR__).'/shared/no-zoom.js') ?>" defer></script><script src="../shared/waiz-task-cards.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/waiz-task-cards.js') ?>" defer></script>
<script>
// Keep recovery available even if a partial upload is missing the loader itself.
setTimeout(function(){
 if(window.__paldBootStarted)return;
 var host=document.getElementById('boot-slow');if(!host||host.querySelector('button'))return;
 var box=document.createElement('div');box.className='slow-banner';
 var message=document.createElement('span');message.textContent='Some app files could not load. Reconnect and retry.';
 var retry=document.createElement('button');retry.className='btn btn-primary btn-sm';retry.textContent='Retry';retry.onclick=function(){location.reload();};
 box.append(message,retry);host.append(box);
},15000);
</script><script src="../shared/telegram-game-viewport.js?v=<?= (int) filemtime(dirname(__DIR__).'/shared/telegram-game-viewport.js') ?>" defer></script><script src="../shared/payout-qr.js?v=<?= (int) filemtime(dirname(__DIR__).'/shared/payout-qr.js') ?>" defer></script><script src="assets/js/boot.js?v=<?=$version?>" defer></script><?php waizMotionScript(); ?></body></html>

<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/services/DemoModeService.php';
// BotManagementService::paldDb() is how diagnostics reaches PaldEarn, so it has
// to be loaded BEFORE the probe runs — it used to be required further down the
// page, which would have made the PaldEarn row fail for the wrong reason.
require_once dirname(__DIR__) . '/services/BotManagementService.php';
$diagnostics = DemoModeService::diagnostics();
require_once dirname(__DIR__, 2) . '/shared/local-demo.php';
$localDemo = waizLocalDemoRequest();
$paldDemoReady = $localDemo && !empty($diagnostics['apps']['paldearn']['ok'])
    && !empty($diagnostics['apps']['paldearn']['local']);
$traceDemoReady=$localDemo && !empty($diagnostics['apps']['tracearn']['ok']) && !empty($diagnostics['apps']['tracearn']['local']);
$cards = [
    'waizhub'=>['name'=>'Waiz Earn App','logo'=>'../images/waiz-logo-256.png','copy'=>'The @waizearn_bot launcher hub - the Waiz Prism stage, the earnings rail and the live deep links, exactly as a Telegram user sees it.','class'=>'prism','url'=>'../app/index.php'.($localDemo?'?demo=1':'')],
    'waizearn'=>['name'=>'Learnify','logo'=>'../learnify/images/learnify-logo-256.png','copy'=>'The complete Learnify interface on the local copy of the production database, signed in as demo_local — or as any real account with the form below.','class'=>'waiz','url'=>'../learnify/'.($localDemo?'?demo=1':'')],
    'paldearn'=>['name'=>'Pald Earn','logo'=>'../app/assets/img/apps/paldearn.svg?v=20261021','copy'=>'Play the current Pald Earn app in your browser without Telegram. Uses its real local APIs, a local demo identity and labelled simulated ads. Current balances and legacy Points stay separate.','class'=>'pald','url'=>'../paldearn/?demo=1'],
    'hearnify'=>['name'=>'Hearnify','logo'=>'../hearnify/images/hearnify-logo-192.webp','copy'=>'The complete Hearnify interface on the local copy of the production database, signed in as the demo listener — or as any real listener with the form below.','class'=>'hear','url'=>'../hearnify/'.($localDemo?'?demo=1':'')],
    'tracearn'=>['name'=>'Tracearn','logo'=>'../tracearn/assets/logo.webp','copy'=>'Midnight District · Solve seven visual cases, test both balances and review local redemption requests.','class'=>'trace','url'=>'../tracearn/?demo=1'],
    'promoters'=>['name'=>'Waiz Earn Promoters','logo'=>'../promoters/promoters_logo_96.png','copy'=>'The rebuilt Promoters app — TikTok verification, clips, agent invites, missions and the wallet — on its real local API, signed in as the local demo member.','class'=>'promoters','url'=>'../promoters/app/'.($localDemo?'?demo=1':'')],
];
?>
<div class="module-head"><div><h2>Demo Center</h2><p>Launch the actual application interfaces with their real local demo identities.</p></div><span class="badge <?=$localDemo?'safe':'watch'?>"><?=$localDemo?'LOCAL DEMO':'LOCAL ONLY'?></span></div>
<section class="demo-notice"><span class="shield">✓</span><div><b>Actual apps, not mockups</b><p><?=$localDemo?'Demos use local test accounts and the apps’ real handlers. Changes affect your local database. Ads are a labelled 3-second DEMO AD on this computer — rewards still go through the real server checks (add &real_ads=1 to a demo link to load the real networks).':'Open Demo Center on localhost on your computer to test these apps. Demo launches are disabled on the live website.'?></p></div></section>
<div class="demo-app-grid">
<?php foreach($cards as $key=>$card): $canLaunch = $localDemo && ($key !== 'paldearn' || $paldDemoReady) && ($key !== 'tracearn' || $traceDemoReady); ?>
 <article class="demo-app <?=dashEscape($card['class'])?>"><div class="demo-app-top"><span class="demo-mark"><img src="<?=dashEscape($card['logo'])?>" alt=""></span><span class="demo-ready"><i></i> Actual app</span></div><h3><?=dashEscape($card['name'])?></h3><p><?=dashEscape($card['copy'])?></p><div class="demo-capabilities"><span>Original UI</span><span>Real handlers</span><span>Local identity</span></div><?php if ($canLaunch): ?><a class="demo-launch" href="<?=dashEscape($card['url'])?>" target="_blank" rel="noopener">Open demo <b>↗</b></a><?php else: ?><span class="demo-launch" aria-disabled="true"><?=$localDemo && $key === 'tracearn' ? 'Local Tracearn database required' : ($localDemo && $key === 'paldearn' ? 'Local Pald database required' : 'Available on localhost')?></span><?php endif ?></article>
<?php endforeach?>
</div>
<?php if($traceDemoReady): ?>
<form class="demo-notice" action="../tracearn/" method="get" target="_blank" rel="noopener" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:12px">
 <input type="hidden" name="demo" value="1">
 <img src="../tracearn/assets/logo.webp" width="46" height="46" alt="" style="border-radius:50%">
 <div style="flex:1;min-width:190px"><b>Tracearn · Midnight District</b><p>Local players only. Balances and requests stay in the demo database.</p><a href="?page=tracearn-control">Add player</a> · <a href="?page=tracearn-users">Users</a> · <a href="?page=tracearn-withdrawals">Review requests</a></div>
 <select name="player" aria-label="Tracearn demo player" style="max-width:100%;padding:10px;border-radius:12px;background:#181023;color:#fff">
 <?php foreach(\Tracearn\District::players() as $trPlayer):?><option value="<?=dashEscape($trPlayer['demo_slot'])?>"><?=dashEscape($trPlayer['display_name'].' · @'.$trPlayer['username'])?></option><?php endforeach?>
 </select><button class="demo-launch" type="submit">Open player ↗</button>
</form>
<?php endif ?>
<?php /* Open Learnify AS a real player from the imported production data. Local
         only — hard-gated in learnify/functions.php (waizDemoImpersonationAllowed). */ ?>
<?php if ($localDemo): ?>
<form class="demo-notice" action="../learnify/" method="get" target="_blank" rel="noopener"
      style="margin-top:14px;display:flex;flex-wrap:wrap;gap:10px;align-items:center">
  <input type="hidden" name="demo" value="1">
  <span class="shield">↗</span>
  <div style="flex:1;min-width:220px"><b>Open Learnify as a real account</b>
    <p>A Telegram ID, <code>#user id</code> or username from the local copy of production. Shows exactly what that player sees. Works only on this computer; <code>off</code> returns to demo_local.</p></div>
  <input name="demo_as" required maxlength="40" placeholder="e.g. 123456789 · #42 · username"
         aria-label="Telegram ID, user id or username"
         style="min-width:210px;padding:9px 11px;border-radius:10px;border:1px solid rgba(148,163,184,.35);background:rgba(15,23,42,.6);color:inherit">
  <button class="demo-launch" type="submit" style="border:0;cursor:pointer">Open as this account <b>↗</b></button>
</form>
<?php /* The same for Hearnify (2026-11-12): AccessGuardService resolves ?demo_as= on this
         computer only, once ?demo=1 has switched local demo on. */ ?>
<form class="demo-notice" action="../hearnify/" method="get" target="_blank" rel="noopener"
      style="margin-top:10px;display:flex;flex-wrap:wrap;gap:10px;align-items:center">
  <input type="hidden" name="demo" value="1">
  <span class="shield">↗</span>
  <div style="flex:1;min-width:220px"><b>Open Hearnify as a real listener</b>
    <p>A Telegram ID, <code>#listener id</code> or username from the local copy of production. Shows exactly what that listener sees. Works only on this computer; <code>off</code> returns to the demo listener.</p></div>
  <input name="demo_as" required maxlength="40" placeholder="e.g. 123456789 · #42 · username"
         aria-label="Telegram ID, listener id or username"
         style="min-width:210px;padding:9px 11px;border-radius:10px;border:1px solid rgba(148,163,184,.35);background:rgba(15,23,42,.6);color:inherit">
  <button class="demo-launch" type="submit" style="border:0;cursor:pointer">Open as this listener <b>↗</b></button>
</form>
<?php endif ?>
<?php /* The same for PaldEarn — hard-gated in paldearn/services/IdentityService.php
         (demoAllowed: local address + local database). PaldEarn keeps its own database;
         once an export of u450699559_paldearn is imported locally, these are real players. */ ?>
<?php if ($paldDemoReady): ?>
<form class="demo-notice" action="../paldearn/" method="get" target="_blank" rel="noopener"
      style="margin-top:10px;display:flex;flex-wrap:wrap;gap:10px;align-items:center">
  <input type="hidden" name="demo" value="1">
  <span class="shield">↗</span>
  <div style="flex:1;min-width:220px"><b>Open Pald Earn as a local player</b>
    <p>Use a Telegram ID, <code>#player id</code> or username from the selected local Pald Earn database. This edits that local account. Use the default demo player for testing; <code>off</code> returns to it. No Telegram login is needed. Current asset credits below use the funded reward pool; they never create a funding deposit.</p></div>
  <input name="demo_as" required maxlength="40" placeholder="e.g. 123456789 · #42 · username"
         aria-label="Telegram ID, player id or username"
         style="min-width:210px;padding:9px 11px;border-radius:10px;border:1px solid rgba(148,163,184,.35);background:rgba(15,23,42,.6);color:inherit">
  <button class="demo-launch" type="submit" style="border:0;cursor:pointer">Open as this player <b>↗</b></button>
</form>
<?php /* Pald Raffle on demand: open it, make a player eligible, live draw in 30 s (local database only). */
      include __DIR__ . '/partials/demo-level.php';
      include __DIR__ . '/partials/demo-raffle.php'; ?>
<?php endif ?>
<?php
/* Runtime diagnostics. Each app row is a REAL connection through that app's own
   path plus a query against a table it needs — not a TCP probe of port 3306,
   which is what this used to do and which reported "Reachable" while every app
   was down. */
$dxDown = array_filter($diagnostics['apps'] ?? [], static fn($a) => empty($a['ok']) || ($localDemo && empty($a['local'])));
// A database that answers but holds nothing is the failure that looks like
// success — it is what "the app shows 0 users" actually is. Count it as a
// problem so the badge cannot read ALL OK while an app has no players.
$dxEmpty = array_filter($diagnostics['apps'] ?? [], static fn($a) => !empty($a['ok']) && !empty($a['empty']));
$dxBad = count($dxDown);
?>
<section class="demo-health">
  <div class="panel-headline">
    <div><span>LOCAL PREFLIGHT</span><h3>Runtime diagnostics</h3></div>
    <span class="badge <?=$dxBad?'watch':'safe'?>"><?php
      if ($dxDown) echo count($dxDown).' REQUIRE ATTENTION';
      else                       echo 'ALL OK';
    ?></span>
  </div>

  <div class="health-grid">
    <div><span>PHP runtime</span><b><?=dashEscape($diagnostics['php'])?></b><i class="ok"></i></div>
    <div><span>PDO MySQL</span><b><?=$diagnostics['pdo_mysql']?'Available':'Missing'?></b><i class="<?=$diagnostics['pdo_mysql']?'ok':'bad'?>"></i></div>
    <div><span>Demo sessions</span><b><?=$diagnostics['session_path']?'Writable':'Blocked'?></b><i class="<?=$diagnostics['session_path']?'ok':'bad'?>"></i></div>
    <div><span>Maintenance flag</span><b><?=$diagnostics['maintenance_writable']?'Writable':'Blocked'?></b><i class="<?=$diagnostics['maintenance_writable']?'ok':'bad'?>"></i></div>
  </div>

  <div class="table-wrap" style="margin-top:12px"><table>
    <thead><tr><th>Database</th><th>Status</th><th>Connected to</th><th>Rows</th><th>Detail</th><th>Time</th></tr></thead>
    <tbody>
    <?php foreach (($diagnostics['apps'] ?? []) as $probe):
      $isEmpty = !empty($probe['ok']) && !empty($probe['empty']); ?>
      <tr>
        <td><b><?=dashEscape($probe['label'])?></b></td>
        <td><span class="status <?=!$probe['ok'] ? 'cancelled' : ($isEmpty ? 'pending' : 'sent')?>">
          <?=!$probe['ok'] ? 'Failed' : ($isEmpty ? 'Empty' : 'Connected')?></span></td>
        <?php /* The schema name is the whole answer to "why does it show 0
                 users": the connection succeeded, it just landed in the wrong
                 database. Printing it removes the guesswork on every host. */ ?>
        <td><small><code><?=dashEscape((string)($probe['schema'] ?? '') ?: '—')?></code></small></td>
        <td><small<?=$isEmpty ? ' style="color:#f59e0b;font-weight:800"' : ''?>>
          <?=$probe['rows'] === null ? '—' : number_format((int)$probe['rows']).' '.dashEscape((string)($probe['table'] ?? ''))?></small></td>
        <td><small><?=dashEscape((string)$probe['detail'])?></small></td>
        <td><small><?=(int)$probe['ms']?> ms</small></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table></div>

  <p class="health-note">
    Each row checks the app’s own database connection and a required table. This checks database readiness; it does not test every game or external service.
    <b>"Connected to"</b> identifies the selected database. Demo identities and balance changes require a local connection. An <b>Empty</b> database has no players yet; the app creates its test account at first demo sign-in.
    Session files go to <code><?=dashEscape((string)($diagnostics['session_dir'] ?? ''))?></code>.
    Maintenance mode is file-backed at <code><?=dashEscape((string)($diagnostics['maintenance_file'] ?? ''))?></code>; if that row says Blocked the toggle in Applications will not save.
  </p>
</section>


<?php
/* The demo-balance tool is its own partial: it is the one part of this page
   that talks to every app database and it earns a file of its own. */
if ($localDemo) include __DIR__ . '/partials/demo-balances.php';

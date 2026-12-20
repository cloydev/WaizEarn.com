<?php
require_once dirname(__DIR__, 2) . '/partials/gm-icons.php';
$m = dashHearnifyMetrics();
/* Graphite Mint page (2026-11-05). The same dashHearnifyMetrics() figures the health table showed, as four
   headline metrics, the listening tools, the points liability and the three core systems. SETUP means the
   Hearnify database is not reachable, so figures read "Unavailable" rather than zero. The core-system labels
   are the ones the old "Core loop" list showed; Details only repeats that text, it runs no check. */
$ok = $m['status'] !== 'SETUP';
$n = static fn($v) => number_format((float) $v, 0);
$na = '<strong class="is-na">Unavailable</strong>';
$audius = hfAudiusEnabled();
$statusChip = ['WATCH' => ['Watch', 'warn', 'Connected to the Hearnify database. Watch the points liability against verified revenue.'], 'CLOUD' => ['Cloud', '', 'Figures come from the connected cloud database.'], 'SETUP' => ['Not connected', 'bad', 'The Hearnify database is not reachable from this dashboard.']][$m['status']] ?? [$m['status'], '', ''];
$kpis = [
    ['Listeners', 'users', 'hearnify-users', $n($m['users']), $n($m['active_today']) . ' active today', 'Registered listeners; active today = seen since midnight.'],
    ['Valid cycles', 'layers', 'hearnify-listening', $n($m['cycles_today']), 'Today', 'Listening cycles verified by heartbeats today.'],
    ['Points earned', 'database', 'hearnify-rewards', $n($m['points_today']) . ' <em>pts</em>', 'Today', 'Points credited today. Points are not Hearn Cash and not a payout.'],
    ['Pending payouts', 'wallet', 'hearnify-redemptions', $n($m['pending']), (int) $m['pending'] > 0 ? 'Requires review' : 'No requests awaiting review', 'Redemptions that are pending or under review.'],
];
$ops = [
    ['Users', 'hearnify-users', 'users', 'Listener accounts'],
    ['Listening', 'hearnify-listening', 'pulse', 'Sessions and verification'],
    ['Rewards', 'hearnify-rewards', 'gift', 'Rates and milestones'],
    ['Redemptions', 'hearnify-redemptions', 'wallet', 'Payout requests'],
];
$systems = [
    ['hfSysAuth', 'Telegram authentication', 'send', 'Enforced', 'Raw initData HMAC validation', [['Status', 'Enforced'], ['How it works', 'Raw initData HMAC validation'], ['Where', 'Hearnify server, on every signed request']], ['Access & Guard', 'hearnify-access']],
    ['hfSysProof', 'Listening proof', 'headphones', 'Server-side checks', 'Server elapsed time + plausible audio position', [['Status', 'Server-side checks'], ['How it works', 'Server elapsed time + plausible audio position'], ['Note', 'Server-side describes where the check runs, not a live health test.']], ['Listening', 'hearnify-listening']],
    ['hfSysMusic', 'Music provider', 'music', 'Audius catalogue', 'Every song streams from Audius; a listen earns only once it is verified', [['Status', $audius ? 'Live' : 'Paused'], ['Catalogue', 'Audius'], ['How it works', 'Every song streams from Audius; a listen earns only once it is verified']], ['Music provider', 'hearnify-music-provider']],
];
?>
<div class="gp gp-hearnify">
 <header class="gp-head">
  <img src="../hearnify/images/hearnify-logo-128.png" alt="" width="44" height="44">
  <div><h2>Hearnify overview</h2><p>Listening activity and reward operations.</p></div>
  <div class="gp-acts">
   <span class="gp-chip <?=$statusChip[1]?>" title="<?=dashEscape($statusChip[2])?>"><?=dashEscape($statusChip[0])?></span>
   <button type="button" class="gp-btn" data-launcher-open="hearnify"><?=gmIcon('grid')?><span>Hearnify tools</span></button>
  </div>
 </header>

 <section class="gp-kpis" aria-label="Hearnify summary">
 <?php foreach ($kpis as [$label, $icon, $page, $value, $note, $title]): ?>
  <a class="gm-kpi" href="?page=<?=$page?>" title="<?=dashEscape($title)?>">
   <span class="gm-kpi-label"><span class="gp-kl"><?=dashEscape($label)?></span><span class="gp-kl"><?=gmIcon($icon)?><?=gmIcon('arrow', 'gm-ic gp-go')?></span></span>
   <?=$ok ? '<strong>' . $value . '</strong>' : $na?>
   <small><?=$ok ? dashEscape($note) : 'Hearnify is not connected'?></small>
  </a>
 <?php endforeach ?>
 </section>

 <div class="gp-main is-wide">
  <section class="gm-panel" aria-labelledby="hfOps">
   <div class="gm-panel-head"><h3 id="hfOps">Listening operations</h3></div>
   <div class="gp-today">
    <b>Today</b>
    <span><strong><?=$ok ? $n($m['active_today']) : '—'?></strong> active listeners</span>
    <span><strong><?=$ok ? $n($m['cycles_today']) : '—'?></strong> verified cycles</span>
   </div>
   <div class="gp-rows">
   <?php foreach ($ops as [$label, $page, $icon, $desc]): ?>
    <a href="?page=<?=$page?>"><span class="gp-ic"><?=gmIcon($icon)?></span><span class="gp-t"><b><?=$label?></b><small><?=$desc?></small></span><?=gmIcon('arrow', 'gm-ic gm-chev')?></a>
   <?php endforeach ?>
   </div>
  </section>

  <section class="gm-panel gp-exposure" aria-labelledby="hfExp">
   <div class="gm-panel-head"><h3 id="hfExp">Reward exposure</h3></div>
   <div class="gp-figure">
    <small>Points liability</small>
    <?=$ok ? '<strong>₱' . number_format((float) $m['liability_php'], 2) . '</strong>' : '<strong class="is-na">Unavailable</strong>'?>
    <p>Monitor against verified revenue.<?=$ok ? ' Listener points balances at ' . $n($m['points_per_php']) . ' pts = ₱1.' : ''?></p>
   </div>
   <div class="gp-rows">
    <a href="?page=hearnify-economy"><span class="gp-ic"><?=gmIcon('layers')?></span><span class="gp-t"><b>Economy</b></span><?=gmIcon('arrow', 'gm-ic gm-chev')?></a>
    <a href="?page=hearnify-hearn-cash"><span class="gp-ic"><?=gmIcon('database')?></span><span class="gp-t"><b>Hearn Cash</b></span><?=gmIcon('arrow', 'gm-ic gm-chev')?></a>
   </div>
   <p class="gp-foot-note">Balances are tracked separately.</p>
  </section>
 </div>

 <section class="gp-strip gp-systems" aria-labelledby="hfSys">
  <div class="gp-strip-title"><h3 id="hfSys">Core systems</h3><p>Open system details for verification information.</p></div>
  <div class="gp-sys">
  <?php foreach ($systems as [$id, $title, $icon, $label]): ?>
   <div><?=gmIcon($icon)?><span class="gp-t"><b><?=$title?></b><small><?=$id === 'hfSysMusic' ? $label . ' · ' . ($audius ? 'Live' : 'Paused') : $label?></small></span><button type="button" class="gp-btn" data-modal-open="<?=$id?>"><span>Details</span><?=gmIcon('arrow')?></button></div>
  <?php endforeach ?>
  </div>
 </section>
</div>

<?php foreach ($systems as [$id, $title, $icon, $label, $desc, $rows, [$toolLabel, $toolPage]]): ?>
<div class="dash-modal gm-dlg gm-dlg-sm" id="<?=$id?>" aria-hidden="true">
 <div class="modal-backdrop" data-modal-close></div>
 <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="<?=$id?>T">
  <header><div><span>Core system</span><h3 id="<?=$id?>T"><?=$title?></h3></div><button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
  <div class="gm-dlg-body">
   <dl class="gp-dl"><?php foreach ($rows as [$k, $v]): ?><dt><?=dashEscape($k)?></dt><dd><?=dashEscape($v)?></dd><?php endforeach ?></dl>
  </div>
  <footer class="gm-dlg-foot"><span class="gm-dlg-note">Read-only. No check runs from here.</span><a class="gp-btn mint" href="?page=<?=$toolPage?>"><span><?=dashEscape($toolLabel)?></span><?=gmIcon('arrow')?></a></footer>
 </section>
</div>
<?php endforeach ?>

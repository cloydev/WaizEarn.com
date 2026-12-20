<?php $m=dashHearnifyMetrics();$s=hfSettings();?><div class="module-head"><div><h2>Economy and Profit Guard</h2><p>Change future issuance carefully; never modify already-earned balances or approved requests.</p></div><span class="badge watch"><?=$m['status']==='SETUP'?'SETUP':'WATCH'?></span></div><div class="table-wrap"><table><thead><tr><th>Setting</th><th>Current value</th><th>Scope</th></tr></thead><tbody><tr><td>Points per cycle</td><td><b><?=number_format((float)$s['points_per_listen_cycle'])?></b></td><td><?=number_format((float)$s['listen_cycle_seconds'])?> verified seconds</td></tr><tr><td>Daily cycle cap</td><td><b><?=number_format((float)$s['daily_max_reward_cycles'])?></b></td><td>Per user</td></tr><tr><td>PH Points / ₱</td><td><b><?=number_format((float)$s['ph_points_per_php'],2)?></b></td><td>Fixed reward rate</td></tr><tr><td>Outstanding liability</td><td><b>₱<?=number_format($m['liability_php'],2)?></b></td><td>All unredeemed Points</td></tr></tbody></table></div><?php
/* The guardrail used to be a sentence saying verified ad revenue was not
   connected. It has been connected since the Monetag postback shipped —
   hf_ad_postbacks carries an estimated_price for every verified impression —
   so the panel states the comparison it was asking an operator to make by
   hand. A postback table that is empty says so plainly rather than being
   dressed up as a zero. */
$hfRev = ['today'=>0.0,'week'=>0.0,'rows'=>0];
try {
    $hfRevDb = getHearnifyDB();
    $hfRevDb->query('SELECT 1 FROM hf_ad_postbacks LIMIT 1');
    $hfRev['rows']  = (int) $hfRevDb->query('SELECT COUNT(*) FROM hf_ad_postbacks')->fetchColumn();
    $hfRev['today'] = (float) $hfRevDb->query("SELECT COALESCE(SUM(estimated_price),0) FROM hf_ad_postbacks WHERE reward_event=1 AND created_at>=CURDATE()")->fetchColumn();
    $hfRev['week']  = (float) $hfRevDb->query("SELECT COALESCE(SUM(estimated_price),0) FROM hf_ad_postbacks WHERE reward_event=1 AND created_at>=DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
} catch (Throwable $e) { $hfRev['rows'] = -1; }
?>
<div class="panel" style="margin-top:11px"><h3>Guardrail</h3>
<?php if ($hfRev['rows'] < 0): ?>
  <p>No verified-impression table yet. It is created by the first Monetag postback — set the zone's postback URL to <code>/hearnify/api/monetag_postback.php</code> and this panel starts comparing revenue against liability by itself.</p>
<?php else: ?>
  <div class="table-wrap"><table><thead><tr><th>Verified ad revenue</th><th>Amount</th><th>Against liability</th></tr></thead><tbody>
    <tr><td>Today</td><td><b>$<?=number_format($hfRev['today'],4)?></b></td><td><?=number_format($hfRev['rows'])?> impressions recorded all-time</td></tr>
    <tr><td>Last 7 days</td><td><b>$<?=number_format($hfRev['week'],4)?></b></td><td>Points liability is ₱<?=number_format($m['liability_php'],2)?></td></tr>
  </tbody></table></div>
  <p>Raise issuance only when a week of verified revenue covers the liability it creates. These are Monetag's own estimated prices, so they are an indication, not a settlement.</p>
<?php endif ?>
</div>

<?php
/* Points hold (owner, 2026-11-27: "all users who 200k+ points will cut to half and the half will on hold, because the
   system is bankrupt"). services/HearnifyPointsHoldService.php · api/hearnify/points-hold.php (main admin, typed confirm). */
require_once dirname(__DIR__, 2) . '/services/HearnifyPointsHoldService.php';
$hfHold = null;
if (function_exists('dashLoadHearnifyRuntime')) dashLoadHearnifyRuntime();
// Reward amounts (owner, 2026-11-30): the releases and the invite ladder, editable below (api/hearnify/points-hold.php amounts).
$hfRelMission = class_exists('PointHoldService') ? PointHoldService::releaseFor('mission') : 50;
$hfRelAd = class_exists('PointHoldService') ? PointHoldService::releaseFor('ad') : 20;
$hfInvCoins = class_exists('InviteService') ? implode(', ', InviteService::coins()) : '100, 250, 500, 1000, 3000';
try { $hfHold = HearnifyPointsHoldService::preview(getHearnifyDB()); } catch (Throwable $e) { $hfHold = null; error_log('Hearnify points hold preview: ' . $e->getMessage()); }
?>
<section class="panel" id="hfPointsHold" style="margin-top:11px">
  <div class="section-title"><div><h3>Points hold · 200,000+ points</h3><p>Cuts every listener balance of 200,000 points or more in half. The other half moves to their <b>On hold</b> points — not deleted: they release it <?=number_format($hfRelMission)?> with the daily mission and <?=number_format($hfRelAd)?> with each watched ad or AdsGram task (5 a day), like converted points. Release below gives back what is still held. Every move is in the points ledger.</p></div><span class="badge watch">PROTECT</span></div>
  <?php if (!$hfHold): ?>
    <div class="panel empty"><b>Hearnify is not reachable</b>The hold needs the Hearnify database.</div>
  <?php else: ?>
  <div class="metric-grid" id="hfHoldStats">
    <div class="metric"><span>Listeners at 200,000+</span><strong><?=number_format($hfHold['listeners'])?></strong><small>would be halved now</small></div>
    <div class="metric"><span>Their points</span><strong><?=number_format($hfHold['points'])?></strong><small>today</small></div>
    <div class="metric"><span>Goes on hold</span><strong><?=number_format($hfHold['to_hold'])?></strong><small>half of each, rounded down</small></div>
    <div class="metric"><span>On hold now</span><strong><?=number_format($hfHold['held_now']['points'])?></strong><small><?=number_format($hfHold['held_now']['listeners'])?> listeners · all holds</small></div>
  </div>
  <?php if ($hfHold['top']): ?>
  <div class="table-wrap" style="margin-top:10px"><table><thead><tr><th>Biggest balances</th><th>Telegram</th><th>Points now</th><th>Goes on hold</th><th>Left to use</th></tr></thead><tbody>
    <?php foreach ($hfHold['top'] as $t): ?>
    <tr><td><?=dashEscape($t['name'])?> · #<?=(int)$t['id']?></td><td><?=dashEscape($t['telegram_id'])?></td><td><?=number_format($t['points'])?></td><td><?=number_format($t['hold'])?></td><td><?=number_format($t['points'] - $t['hold'])?></td></tr>
    <?php endforeach ?>
  </tbody></table></div>
  <?php endif ?>
  <footer style="display:flex;justify-content:flex-end;margin-top:10px"><button class="button danger" type="button" id="hfHoldRun" <?=$hfHold['listeners'] ? '' : 'disabled'?>>Cut 200k+ balances in half</button></footer>
  <?php if ($hfHold['batches']): ?>
  <div class="table-wrap" style="margin-top:10px"><table><thead><tr><th>Hold</th><th>When</th><th>Listeners</th><th>Points held</th><th>Still held</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($hfHold['batches'] as $b): ?>
    <tr><td>#<?=(int)$b['id']?></td><td><?=dashEscape($b['created_at'])?></td><td><?=number_format($b['listeners'])?></td><td><?=number_format($b['points_held'])?></td><td><?=number_format($b['still_held'])?></td>
      <td><span class="status <?=$b['status'] === 'released' ? 'sent' : 'scheduled'?>"><?=dashEscape($b['status'] === 'released' ? 'released ' . substr((string)$b['released_at'], 0, 10) : $b['status'])?></span></td>
      <td><?php if ($b['still_held'] > 0): ?><button class="button" type="button" data-hold-release="<?=(int)$b['id']?>" data-points="<?=(int)$b['still_held']?>">Release</button><?php endif ?></td></tr>
    <?php endforeach ?>
  </tbody></table></div>
  <?php endif ?>
  <?php endif ?>
</section>
<section class="panel" id="hfRewardAmounts" style="margin-top:11px">
  <div class="section-title"><div><h3>Reward amounts</h3><p>What the points on hold release, and the Hearn Coin each invite-ladder rung pays per friend (100 / 250 / 500 / 1,000 / 5,000 listening minutes). Since 2026-11-30 the defaults fit the ad income (3,000 ads ≈ $1): it used to be 500 per release and 1,000–30,000 coins per rung.</p></div></div>
  <form class="rw-fields" id="hfAmountsForm" autocomplete="off">
    <label class="rw-field"><span>Daily mission release (points)</span><input name="hold_release_mission" type="number" min="1" max="100000" step="1" value="<?=(int)$hfRelMission?>"></label>
    <label class="rw-field"><span>Release per completed ad or task (points)</span><input name="hold_release_ad" type="number" min="1" max="100000" step="1" value="<?=(int)$hfRelAd?>"></label>
    <label class="rw-field wide"><span>Invite ladder Hearn Coin — rungs 1 to 5</span><input name="invite_ladder_coins" type="text" maxlength="60" value="<?=dashEscape($hfInvCoins)?>"></label>
  </form>
  <footer style="display:flex;justify-content:flex-end;align-items:center;gap:9px;margin-top:10px"><span class="form-message" id="hfAmountsMsg"></span><button class="button primary" type="button" id="hfAmountsSave">Save amounts</button></footer>
</section>
<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;const f=document.getElementById('hfAmountsForm'),b=document.getElementById('hfAmountsSave'),m=document.getElementById('hfAmountsMsg');
if(!f||!b)return;
b.addEventListener('click',async()=>{b.disabled=true;m.textContent='Saving…';m.className='form-message';
  try{const r=await fetch('api/hearnify/points-hold.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'amounts',...Object.fromEntries(new FormData(f)),csrf_token:CSRF})});
    const j=await r.json().catch(()=>({success:false,message:'The server did not answer.'}));m.textContent=j.message||(j.success?'Saved.':'Could not save.');m.className='form-message '+(j.success?'success':'error');}
  finally{b.disabled=false;}});
})();
</script>
<?php if ($hfHold): ?>
<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;const P=<?=json_encode(['listeners'=>$hfHold['listeners'],'points'=>$hfHold['points'],'to_hold'=>$hfHold['to_hold']])?>;
const box=document.getElementById('hfPointsHold');if(!box)return;
const post=async p=>{const r=await fetch('api/hearnify/points-hold.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});const j=await r.json().catch(()=>({success:false,message:'The server did not answer.'}));if(!j.success)throw new Error(j.message||'Failed.');return j;};
const n=v=>Number(v||0).toLocaleString('en-US');
const run=document.getElementById('hfHoldRun');
if(run)run.addEventListener('click',()=>WaizUX.run({
  trigger:run,scope:box,label:'Holding points',done:'Points held',fail:'Could not hold the points',subtitle:`${n(P.listeners)} listeners`,
  confirm:{tone:'danger',icon:'warn',kicker:'POINTS HOLD',title:`Cut ${n(P.listeners)} balances in half?`,
    message:'Every listener with 200,000 points or more keeps half; the other half goes to their On hold points, which they release a little at a time with the daily mission, a watched ad or an AdsGram task (5 a day). They see it at once.',
    facts:[['Listeners',n(P.listeners)],['Their points',n(P.points)],['Goes on hold',n(P.to_hold)]],typeToConfirm:'HOLD',confirmText:'Hold the points'},
  task:async()=>post({action:'run',confirm:'HOLD'}),after:'refresh',
}));
box.querySelectorAll('[data-hold-release]').forEach(b=>b.addEventListener('click',()=>WaizUX.run({
  trigger:b,scope:box,label:'Releasing',done:'Points released',fail:'Could not release the points',subtitle:`Hold #${b.dataset.holdRelease}`,
  confirm:{tone:'info',icon:'cash',kicker:'RELEASE HOLD',title:`Give ${n(b.dataset.points)} held points back?`,
    message:'Every listener in this hold gets back what of it is still on hold, once, with a ledger row.',typeToConfirm:'RELEASE',confirmText:'Release'},
  task:async()=>post({action:'release',batch:Number(b.dataset.holdRelease),confirm:'RELEASE'}),after:'refresh',
})));
})();
</script>
<?php endif ?>

<?php
/* Demo balances. Testing Hearn Cash and Hearn Coin otherwise means grinding a
   real account to 450,000 coin, so this tops a player up directly. Every change
   goes through the same ledgers the app writes to. */
$hfDemoPlayers = [];
try {
    $hfDemoPlayers = getHearnifyDB()->query(
        'SELECT id, COALESCE(NULLIF(username,""), first_name, "Listener") AS name, points_balance, cash_balance
           FROM hf_users ORDER BY last_seen_at DESC, id DESC LIMIT 25')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { $hfDemoPlayers = []; }
?>
<section class="panel" id="hfDemoBalance">
  <div class="section-title"><div><h3>Demo balances</h3><p>Top a player up so Hearn Cash and Hearn Coin can be tested end to end. Adds to the balance and writes to the ledger — it never silently replaces one.</p></div><span class="badge warn">TESTING</span></div>
  <?php if (!$hfDemoPlayers): ?>
    <div class="panel empty"><b>No players yet</b>Balances can be granted once someone has opened Hearnify.</div>
  <?php else: ?>
  <form class="wz-form" id="hfDemoForm">
    <label>Player
      <select id="hfDemoUser">
        <?php foreach ($hfDemoPlayers as $p): ?>
        <option value="<?=(int)$p['id']?>"><?=dashEscape($p['name'])?> · #<?=(int)$p['id']?> · <?=number_format((int)$p['points_balance'])?> coin · <?=number_format((float)$p['cash_balance'],2)?> cash</option>
        <?php endforeach ?>
      </select>
    </label>
    <label>Balance
      <select id="hfDemoKind">
        <option value="cash">Hearn Cash (money, withdrawable)</option>
        <option value="coin">Hearn Coin (points, 1,500 = ₱1)</option>
      </select>
    </label>
    <label>Amount<input id="hfDemoAmount" type="number" step="any" value="1500" placeholder="1500"><small class="wz-muted">Negative removes. Hearn Cash is money; Hearn Coin is points — 450,000 coin is the ₱300 minimum.</small></label>
    <footer><button class="button primary" type="submit">Apply to player</button></footer>
  </form>
  <?php endif ?>
</section>
<?php if ($hfDemoPlayers): ?>
<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const form=document.getElementById('hfDemoForm');
if(!form)return;
const post=async p=>{const r=await fetch('api/hearnify/demo-balance.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};
form.addEventListener('submit',event=>{
  event.preventDefault();
  const amount=Number(document.getElementById('hfDemoAmount').value);
  const kind=document.getElementById('hfDemoKind').value;
  const select=document.getElementById('hfDemoUser');
  const who=select.options[select.selectedIndex].textContent.split(' · ')[0];
  WaizUX.run({
    trigger:form.querySelector('button[type="submit"]'),scope:document.getElementById('hfDemoBalance'),
    label:'Applying',done:'Balance updated',fail:'Could not change that balance',
    subtitle:`${amount>=0?'+':''}${amount.toLocaleString()} ${kind==='cash'?'Hearn Cash':'Hearn Coin'} · ${who}`,
    confirm:{
      tone:amount<0?'danger':'info',icon:'cash',kicker:'DEMO BALANCE',
      title:`${amount>=0?'Add':'Remove'} ${Math.abs(amount).toLocaleString()} ${kind==='cash'?'Hearn Cash':'Hearn Coin'}?`,
      message:'This writes to the live ledger for that player, exactly as the app would. Use it on test accounts.',
      confirmText:amount>=0?'Add balance':'Remove balance',
      facts:[['Player',who],['Balance',kind==='cash'?'Hearn Cash':'Hearn Coin'],['Amount',amount.toLocaleString()]],
    },
    task:async()=>{const j=await post({user_id:Number(select.value),kind,amount});if(!j.success)throw new Error(j.message||'Failed.');return j;},
  });
});
})();
</script>
<?php endif ?>

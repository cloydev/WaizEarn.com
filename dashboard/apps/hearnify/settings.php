<?php
$s=hfSettings();$ready=hfHasDatabase();
?><div class="module-head"><div><h2>Hearnify game systems</h2><p>Listening, weekly tasks, rewards and withdrawal.</p></div><span class="badge <?=$ready?'safe':'watch'?>"><?=$ready?'LIVE':'SETUP'?></span></div><?php if(!$ready):?><div class="notice danger">Connect the Hearnify database first.</div><?php else:?>
<div class="kr-grid">
  <button type="button" class="kr-card" data-hgs-open="hgsCore"><span class="kr-card-ico">🎧</span><span class="kr-card-copy"><b>Listening & Cash</b><small>Claim rates, payout floors and every Cash mechanic.</small></span><i>Open</i></button>
  <a class="kr-card" href="?page=hearnify-rewards"><span class="kr-card-ico">🎯</span><span class="kr-card-copy"><b>Weekly Tasks</b><small>Tasks and rewards.</small></span><i>Open</i></a>
</div>
<div class="dash-modal kr-modal" id="hgsCore" aria-hidden="true"><div class="modal-backdrop" data-hgs-close></div><section class="modal-dialog wide"><header><div><span>ECONOMY</span><h3>Listening & Cash</h3></div><button type="button" class="icon-button" data-hgs-close aria-label="Close">×</button></header><div class="kr-modal-body">
<form class="panel hf-admin-form" data-hf-admin="save_core"><div class="section-title"><div><h3>Listening &amp; Cash</h3><p>Changes apply only to future activity and conversions.</p></div><button class="button primary">Save</button></div><div class="hf-field-grid"><?php foreach(['listen_cycle_seconds'=>'Claim seconds','points_per_listen_cycle'=>'Points / claim','daily_target_cycles'=>'Daily target','daily_max_reward_cycles'=>'Daily cap','minimum_redeem_points'=>'Minimum withdrawal','ph_points_per_php'=>'Points / ₱ payout','intl_points_per_usd'=>'Points / $ payout','golden_minute_rate'=>'Golden rate'] as $k=>$label):?><label><?=$label?><input name="<?=$k?>" type="number" step="any" value="<?=dashEscape((string)$s[$k])?>"></label><?php endforeach?></div><div class="form-message"></div></form>
</div></section></div>
<?php /* Tasks and rewards are managed in Hearnify › Rewards. */ ?>
<script>window.HEARNIFY_ADMIN={csrf:<?=json_encode(dashCsrfToken())?>};
document.querySelectorAll('[data-hf-admin]').forEach(f=>f.addEventListener('submit',async e=>{
  e.preventDefault();
  const m=f.querySelector('.form-message'),p=Object.fromEntries(new FormData(f));
  f.querySelectorAll('[type=checkbox]').forEach(x=>p[x.name]=x.checked?1:0);
  m.textContent='';m.className='form-message';
  const outcome=await WaizUX.run({
    trigger:e.submitter,
    label:'Saving',done:'Settings saved',fail:'Could not save these settings',
    task:()=>WaizUX.request('api/hearnify/settings.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,operation:f.dataset.hfAdmin,csrf_token:HEARNIFY_ADMIN.csrf})}),
  });
  if(outcome.ok){m.className='form-message success';m.textContent=outcome.result?.message||'Saved.';}
  else if(outcome.error){m.className='form-message error';m.textContent=outcome.error.message;}
}));</script><?php endif?>

<script>
(()=>{
  /* Independent forms inside each modal, so opening or closing one never
     interferes with another's Save. */
  const open=id=>{const m=document.getElementById(id);if(!m)return;
    m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
  const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{
    m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
  document.querySelectorAll('[data-hgs-open]').forEach(b=>b.onclick=()=>open(b.dataset.hgsOpen));
  document.querySelectorAll('[data-hgs-close]').forEach(b=>b.onclick=closeAll);
  document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});
})();
</script>

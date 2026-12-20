<div class="module-head"><div><span class="hero-kicker">MAINTENANCE</span><h2>Tools &amp; Danger Zone</h2><p>Demo access and one-shot maintenance actions. <b>Danger-zone actions change live balances and cannot be undone.</b></p></div></div>

<div class="wz-tools-grid">
<section class="panel wz-tool"><div><h3>Demo mode</h3><p>Enables the localhost-only demo login for the mini app. Never affects live users.</p></div>
  <div class="wz-tool-actions"><label class="wz-check big"><input type="checkbox" id="demoToggle">Demo mode ON</label><a class="button ghost" href="../learnify/?demo=1" target="_blank" rel="noopener">Open local mini app</a><a class="button ghost" href="../newlearnify/?demo=1" target="_blank" rel="noopener">Open new Learnify</a></div>
  <div class="form-message" id="demoMessage"></div></section>

<section class="panel wz-tool"><div><h3>Waiz Cash</h3><p>1,000 WC = $1. Withdrawals, the daily 5/5 set, the invite ladder and Convert all (old balances → points) live on the Waiz Cash page.</p></div>
  <div class="wz-tool-actions"><a class="button ghost" href="?page=waizearn-waiz-cash">Open Waiz Cash</a></div></section>

<section class="panel wz-tool danger"><div><h3>Reset all ranks</h3><p>Resets every user's XP and rank progression to zero. Season prizes are not refunded.</p></div>
  <div class="wz-tool-actions"><button class="button danger-button" id="resetRanks">Reset all ranks</button></div>
  <div class="form-message" id="ranksMessage"></div></section>

<section class="panel wz-tool danger wz-x10"><div><h3>Multiply all points ×10 <span class="cloud-pill disconnected" id="x10Badge">ONE-TIME</span></h3><p>Multiplies <b>every user's points balance by 10</b>. Runs once, ever — after success the button locks permanently. WC, XP, and tokens untouched.</p>
  <div class="wz-x10-stats" id="x10Stats"></div></div>
  <div class="wz-tool-actions column"><input id="x10Confirm" class="wz-confirm-input" autocomplete="off" spellcheck="false" placeholder='Type MULTIPLY X10 to unlock'><button class="button danger-button" id="x10Run" disabled>Multiply all points ×10</button></div>
  <div class="form-message" id="x10Message"></div></section>
</div>

<script>
(()=>{const $=id=>document.getElementById(id);
async function wz(action,payload={}){const fd=new FormData();fd.append('admin_action',action);Object.entries(payload).forEach(([k,v])=>fd.append(k,v));const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});return r.json();}
const note=(id,j,fallback)=>{const m=$(id);m.className='form-message '+(j.success?'success':'error');m.textContent=j.message||j.msg||(j.success?fallback:'Action failed.');};
// Demo mode
wz('get_demo_settings').then(j=>{if(j.success)$('demoToggle').checked=!!j.enabled;});
$('demoToggle').onchange=async()=>{note('demoMessage',await wz('save_demo_settings',{enabled:$('demoToggle').checked?'1':'0'}),'Saved.');};
/* Danger-zone runs touch every account at once, so each one states its blast
   radius and demands a typed phrase before it will fire. */
const danger=(trigger,options)=>WaizUX.run({
  trigger,scope:trigger.closest('.panel'),
  label:options.label,done:options.done,fail:options.fail,
  working:options.working,
  confirm:{
    tone:'danger',icon:'alert',kicker:'DANGER ZONE',
    title:options.title,message:options.message,
    confirmText:options.confirmText,
    typeToConfirm:options.phrase,
    note:'This runs against every account at once and cannot be undone.',
  },
  task:options.task,
  after:options.after,
});
// Ranks
$('resetRanks').onclick=e=>danger(e.currentTarget,{
  label:'Resetting ranks',done:'All ranks reset',fail:'The reset did not finish',
  working:'Zeroing XP and rank for every account…',
  title:"Reset every user's XP and rank to zero?",
  message:'All accumulated XP is wiped and every account drops back to the first tier. Points and Waiz Cash are untouched.',
  confirmText:'Reset all ranks',phrase:'RESET RANKS',
  task:()=>WaizUX.legacyAction('reset_all_ranks'),
  after:result=>note('ranksMessage',{success:true,...result},'All ranks reset.'),
});
// ×10
function paintX10(j){
  const used=!!j.used||!!j.done||!!j.locked;
  $('x10Badge').textContent=used?'ALREADY USED':'ONE-TIME';
  $('x10Badge').className='cloud-pill '+(used?'failed':'disconnected');
  $('x10Stats').innerHTML=[['Users w/ points',j.users],['Total points now',j.total_points??j.total],['After ×10',j.after??((j.total_points??j.total)*10)]].map(([l,v])=>`<span><small>${l}</small><b>${v!=null?Number(v).toLocaleString():'—'}</b></span>`).join('');
  if(used){$('x10Confirm').disabled=true;$('x10Run').disabled=true;$('x10Run').textContent='Already executed';}
}
wz('points_x10_state').then(paintX10);
$('x10Confirm').oninput=()=>{$('x10Run').disabled=$('x10Confirm').value.trim().toUpperCase()!=='MULTIPLY X10';};
$('x10Run').onclick=e=>WaizUX.run({
  trigger:e.currentTarget,scope:e.currentTarget.closest('.panel'),
  label:'Multiplying',done:'All points multiplied ×10',fail:'The multiplier did not run',
  working:'Rescaling every points balance — do not close this tab…',
  confirm:{
    tone:'danger',icon:'bolt',kicker:'ONE-TIME MIGRATION',
    title:"Multiply every user's points ×10?",
    message:'This rescales every balance in the database once, then locks itself forever. It is the migration behind the ×10 payout economy — running it twice is impossible by design.',
    confirmText:'Run the ×10 migration',
    facts:[['Confirmation phrase',$('x10Confirm').value.trim()||'—']],
    note:'Irreversible, and it can only ever run once.',
  },
  task:()=>WaizUX.legacyAction('multiply_all_points_x10',{confirm:$('x10Confirm').value.trim()||'MULTIPLY X10'}),
  after:async result=>{note('x10Message',{success:true,...result},'All points multiplied ×10.');paintX10(await wz('points_x10_state'));},
});
})();
</script>

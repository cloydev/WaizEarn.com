<?php
/**
 * Watch Value & Funding (2026-11-12).
 *
 * What one confirmed rewarded video is worth in each app (US$ per 1,000 — $0.60 for every app by default) and the
 * rules every funding meter follows (shared/watch-value.php):
 *   - each player's first N ads of a Manila day fund in full, later ones less and less (scores never change);
 *   - a payout is fully funded at target% of its value; what is funded so far can be redeemed now;
 *   - the optional invite fast-track.
 * Reads/writes through admin_action get_watch_value / save_watch_value (dashboard/services/WatchValueService.php).
 */
?>
<div class="module-head"><div><span class="hero-kicker">MONEY</span><h2>Watch Value &amp; Funding</h2><p>What 1,000 confirmed ads are worth in every app, how much a player's own ads may add to prize pools each day, and how much of a conversion or withdrawal their ads have paid for.</p></div></div>

<p class="rw-note"><b>Only pool funding changes here.</b> Scores, stars, keys and per-ad user bonuses stay as configured. Each player's first <b id="wvFullNote">50</b> ads in an app fund its pools in full; later ads add less. Ranking pools, Pald Earn activities and Obsidian mining across Learnify, Hearnify and Pald Earn share one daily count of canonical watched ads: <span id="wvTierNote">the first 1,500 fund at 100%, later ads less</span>. Monetag + AdsGram pairs count as one ad. Values never use the ad networks' real income — only these numbers; any share withheld stays with the platform.</p>
<p class="rw-note" id="wvShareNote">Loading the users' share…</p>
<p class="rw-note" id="wvRateNote" hidden></p>
<p class="rw-note" id="wvGlobalRate">Loading today's combined ad count…</p>

<div class="wv-apps" id="wvApps"><div class="directory-loading"><span></span>Loading every app…</div></div>

<form class="panel wv-form" id="wvForm" autocomplete="off">
  <div class="rw-fields">
    <div class="rw-head"><b>Value of 1,000 confirmed ads</b><small>One number for every app, or a different one per app. Each app keeps its own copy because the apps do not share a database.</small></div>
    <label class="rw-field"><span>US$ per 1,000 ads — every app</span><input name="usd_all" type="number" min="0" max="100" step="0.0001" placeholder="0.10">
      <small><button type="button" class="button ghost wv-apply" id="wvApplyAll">Apply to every app</button></small></label>
    <label class="rw-field"><span>Learnify</span><input name="usd_learnify" type="number" min="0" max="100" step="0.01"></label>
    <label class="rw-field"><span>Hearnify</span><input name="usd_hearnify" type="number" min="0" max="100" step="0.01"></label>
    <label class="rw-field"><span>Pald Earn</span><input name="usd_paldearn" type="number" min="0" max="100" step="0.01"></label>

    <div class="rw-head"><b>Users' share (30% users · 70% developers)</b><small>The nominal value of 1,000 canonical ads and the most of it any app may give players — pools, mining, conversions and withdrawals. A value above is capped to it automatically; the rest is the developers' margin. It never reads the networks' real income. Default since 2026-11-30: $0.3333 (3,000 ads ≈ $1).</small></div>
    <label class="rw-field"><span>Nominal US$ per 1,000 ads</span><input name="nominal_usd_per_1000" type="number" min="0.01" max="100" step="0.0001" placeholder="0.10"></label>
    <label class="rw-field"><span>Users' share %</span><input name="user_share_pct" type="number" min="0" max="100" step="1" placeholder="30"><small id="wvShareCap">Players get at most this share of the nominal value.</small></label>

    <div class="rw-head"><b>Busy-day guard (all apps together)</b><small>When the combined canonical ads of the Manila day pass a threshold, every later ad funds pools, Pald Earn activities and Obsidian mining at a lower rate. Watched-ad counts and player scores never change.</small></div>
    <label class="rw-field"><span>Tier 1 — up to ads</span><input name="tier_upto_1" type="number" min="1" step="1"></label>
    <label class="rw-field"><span>Tier 1 — funding %</span><input name="tier_pct_1" type="number" min="0" max="100" step="1"></label>
    <label class="rw-field"><span>Tier 2 — up to ads</span><input name="tier_upto_2" type="number" min="1" step="1"></label>
    <label class="rw-field"><span>Tier 2 — funding %</span><input name="tier_pct_2" type="number" min="0" max="100" step="1"></label>
    <label class="rw-field"><span>Tier 3 — up to ads</span><input name="tier_upto_3" type="number" min="1" step="1"></label>
    <label class="rw-field"><span>Tier 3 — funding %</span><input name="tier_pct_3" type="number" min="0" max="100" step="1"></label>
    <label class="rw-field"><span>Every ad after that — funding %</span><input name="tier_pct_4" type="number" min="0" max="100" step="1"><small>Also used when a database cannot be read (fail closed).</small></label>

    <div class="rw-head"><b>Daily funding curve (per player, per app)</b><small>Ads 1–N fund 100%. Each later block of ads funds a random share between the two percentages below, and every block after that halves again — e.g. Learnify's +60 becomes +20…+30, then +10…+15.</small></div>
    <label class="rw-field"><span>Full-value ads per day</span><input name="full" type="number" min="0" max="10000" step="1"></label>
    <label class="rw-field"><span>Ads per smaller step</span><input name="step" type="number" min="1" max="10000" step="1"></label>
    <label class="rw-field"><span>First step — lowest share %</span><input name="low_pct" type="number" min="0" max="100" step="0.01"></label>
    <label class="rw-field"><span>First step — highest share %</span><input name="high_pct" type="number" min="0" max="100" step="0.01"></label>

    <div class="rw-head"><b>Conversions &amp; withdrawals</b><small>Learnify Waiz Cash conversions and Hearnify withdrawals show how much the player's own ads have paid for. That part can be redeemed at once; the full amount still needs the progress.</small></div>
    <label class="rw-field"><span>Funding target % of the payout</span><input name="target_pct" type="number" min="100" max="1000" step="1">
      <small>120%: a US$10 withdrawal is fully funded by US$12 of ads. The part above 100% is the system &amp; charity contribution, shown to players.</small></label>
    <label class="rw-field"><span>Funding needed before the FULL release (% of the payout)</span><input name="release_pct" type="number" min="0" max="200" step="1">
      <small>120% (same as the funding target): finishing every progress level is not enough on its own — the player's own ads during the request must reach the funding target before the full amount is released (Convert / Withdraw now still pays the funded part). 0 = off. The invite fast-track is the one exception.</small></label>
    <label class="rw-field"><span>Countdown before "redeem now" (seconds)</span><input name="confirm_seconds" type="number" min="3" max="120" step="1"></label>
    <label class="rw-field"><span>Withdraw now / Convert now step (pesos)</span><input name="now_max_php" type="number" min="0" max="100000" step="1">
      <small>20 = once ₱20 of a request is funded, exactly ₱20 can be taken at once (Waiz Cash and Hearn Cash, any amount). Taking it starts the funding meter again from zero and the request carries on for the rest — nothing is forfeited. 0 = no step limit: the whole funded part at once (the request still carries on for the rest).</small></label>
    <label class="rw-field"><span>Invite fast-track — friends per 1,000 Waiz Cash</span><input name="invites_per_1000wc" type="number" min="0" max="100000" step="1">
      <small>0 turns it off. Only new friends who joined with the player's link after the conversion began and are active count.</small></label>
    <label class="rw-field"><span>Invite fast-track — friends per US$10 Hearn Cash</span><input name="invites_per_10usd" type="number" min="0" max="100000" step="1"></label>
    <label class="rw-field"><span>Invite fast-track — rewarded ads each friend must watch</span><input name="friend_min_ads" type="number" min="1" max="1000" step="1">
      <small>The fast-track is the only release that skips the funding check, so every friend it counts must have watched this many paid rewarded ads of their own (and passed the invite guard). 10 = a farm of 350 empty accounts cannot unlock a payout.</small></label>
    <label class="rw-check wide"><input type="checkbox" name="redeem_now" value="1">
      <span><b>Offer "redeem now" in the apps</b><small>Off: players see the funding meter but can only finish the progress. On: Withdraw now / Convert now pays one step (the amount above, ₱20) once it is funded, after the countdown; the request carries on for the rest and its funding meter starts again (owner, 2026-11-13).</small></span></label>

    <div class="rw-head"><b>Dashboard revenue estimate</b><small>Only for the Overview's estimated ad income and the manager share. It does not change what any app funds.</small></div>
    <label class="rw-field"><span>Estimated US$ per 1,000 ads</span><input name="analytics_usd_per_1000" type="number" min="0" max="100" step="0.001"><small>Default: $1.00 per 1,000 counted ads. Overview conversion: ₱60 per US$1. This estimate is separate from each app's actual funding value.</small></label>
    <label class="rw-field"><span>Reason for this change</span><input name="reason" type="text" maxlength="500" minlength="5" required placeholder="e.g. Network eCPM review"></label>
  </div>
  <div class="wv-examples" id="wvExamples"></div>
  <div class="rw-head"><b>Funding record</b><small>Counting starts with the first request after this update, so only activity from then on funds a conversion or withdrawal. Every closed request keeps its record.</small></div>
  <div class="wv-examples" id="wvRecords"></div>
  <div class="wv-foot"><span class="form-message" id="wvMsg"></span><button class="button primary" type="submit" id="wvSave">Save for every app</button></div>
</form>

<style>
.wv-apps{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:10px;margin:12px 0}
.wv-app{display:grid;gap:8px;padding:13px;border:1px solid var(--line);border-radius:12px;background:var(--surface-2)}
.wv-app header{display:flex;justify-content:space-between;align-items:baseline;gap:8px}
.wv-app header b{font-size:13.5px}
.wv-app header span{color:#7fd3bb;font-weight:900;font-size:18px}
.wv-app small{color:#84919b;font-size:11px;line-height:1.5}
.wv-app ol{margin:0;padding:0;list-style:none;display:grid;gap:4px}
.wv-app li{display:flex;justify-content:space-between;gap:8px;padding:5px 8px;border-radius:8px;background:#12181d;font-size:11.5px;color:#bcc4cb}
.wv-app li b{color:#e9f0f5}
.wv-app .off{color:#ff9ead}
.wv-form{display:grid;gap:12px}
.wv-examples{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:9px}
.wv-examples div{padding:10px 12px;border:1px solid rgba(122,216,193,.17);border-radius:10px;background:rgba(122,216,193,.055);color:#9baebe;font-size:11.5px;line-height:1.6}
.wv-examples b{color:#e1e5e9}
.wv-foot{display:flex;align-items:center;gap:9px;justify-content:flex-end}
.wv-foot .form-message{flex:1 1 auto}
.wv-apply{margin-top:4px;padding:5px 9px;font-size:11px}
@media(max-width:640px){.wv-form .rw-fields{grid-template-columns:1fr}}
</style>

<script>
(()=>{
const $=id=>document.getElementById(id), f=$('wvForm');
const esc=s=>{const d=document.createElement('div');d.textContent=String(s??'');return d.innerHTML;};
const nf=(n,d=0)=>Number(n||0).toLocaleString('en-US',{minimumFractionDigits:d,maximumFractionDigits:d});
const money=n=>'$'+nf(n,2);
const money4=n=>'$'+Number(n||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:4});
async function wz(action,payload={}){
  const fd=new FormData();fd.append('admin_action',action);
  Object.entries(payload).forEach(([k,v])=>fd.append(k,v));
  const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});
  const t=await r.text();try{return JSON.parse(t);}catch(_){return {success:false,message:'Unexpected response from the dashboard.'};}
}
function paint(s){
  const m=s.master||{};$('wvFullNote').textContent=nf(m.full);
  const global=s.global_rank_funding||{},tiers=global.tiers||m.global_tiers||[];
  let prev=0;
  $('wvTierNote').textContent=tiers.map(([upTo,pct])=>{const t=upTo?`ads ${nf(prev+1)}–${nf(upTo)} at ${pct}%`:`every later ad at ${pct}%`;prev=upTo||prev;return t;}).join(', ');
  $('wvGlobalRate').textContent=global.ads_today==null
    ? `Combined app counts are unavailable; funding is conservatively limited to ${nf(global.rate_pct)}% until all three app databases respond.`
    : `Today: ${nf(global.ads_today)} canonical ads across Learnify, Hearnify and Pald Earn · ${nf(global.rate_pct)}% funding rate for the next contribution.`;
  const cap=Number(m.nominal_usd_per_1000||1)*Number(m.user_share_pct??70)/100;
  $('wvShareNote').innerHTML=`<b>Users' share:</b> ${nf(m.user_share_pct??70)}% of ${money(m.nominal_usd_per_1000||1)} per 1,000 ads = at most <b>${money(cap)}</b> per 1,000 ads for players; developers keep the rest. Apps currently use ${Object.values(s.apps||{}).map(a=>esc(a.label)+' '+money(a.config.usd_per_1000)).join(' · ')}.`;
  tiers.forEach(([upTo,pct],i)=>{if(i<3&&upTo){f.elements['tier_upto_'+(i+1)].value=upTo;f.elements['tier_pct_'+(i+1)].value=pct;}else if(!upTo)f.elements.tier_pct_4.value=pct;});
  f.elements.nominal_usd_per_1000.value=m.nominal_usd_per_1000??1;f.elements.user_share_pct.value=m.user_share_pct??70;
  $('wvShareCap').textContent=`Now: at most ${money(cap)} per 1,000 ads for players.`;
  /* Ads counted before a value change keep their value (2026-11-30): the running week's pools never shrink. */
  const before=(m.rate_before||[]).filter(r=>Array.isArray(r)&&r[0]>=new Date(Date.now()+8*3600e3).toISOString().slice(0,10)),rn=$('wvRateNote');
  rn.hidden=!before.length;
  if(before.length){const r=before[before.length-1],next=new Date(r[0]+'T00:00:00Z');next.setUTCDate(next.getUTCDate()+1);
    rn.innerHTML=`<b>Value change:</b> ads up to ${esc(r[0])} (Manila) keep ${money4(r[1])} per 1,000 — this week's prizes counted so far stay as they are. From ${esc(next.toISOString().slice(0,10))} every app funds at ${money4(m.usd_per_1000)} per 1,000.`;}
  $('wvApps').innerHTML=Object.entries(s.apps||{}).map(([slug,a])=>{
    const d=a.per_ad>=10?0:(a.per_ad>=1?1:3);
    const capped=Number(a.config.usd_per_1000_set||0)>Number(a.config.usd_per_1000||0)+1e-9;
    return `<article class="wv-app"><header><b>${esc(a.label)}</b><span>${money(a.config.usd_per_1000)}<small> / 1,000 ads</small></span></header>
      <small>${a.reachable?'':'<b class="off">Not reachable now</b> · '}One ad funds <b>${nf(a.per_ad,d)}</b> ${esc(a.unit)}.${capped?` Ads worth ${money4(a.config.usd_per_1000_set)} per 1,000 · players get their ${nf(a.config.user_share_pct)}% share.`:''}</small>
      <ol>${a.steps.map((st,i)=>`<li><span>Ads ${nf(st.from)}${i===a.steps.length-1?'+':'–'+nf(st.to)} of a day</span><b>${i?nf(st.low,d)+'–'+nf(st.high,d):nf(st.high,d)}</b></li>`).join('')}</ol>
      <small>200 ads in one day fund like ${nf(a.sample_day,1)} full ads.</small></article>`;}).join('');
  const L=(s.apps.learnify||{}).config||m, H=(s.apps.hearnify||{}).config||m;
  f.elements.usd_learnify.value=L.usd_per_1000;f.elements.usd_hearnify.value=H.usd_per_1000;f.elements.usd_paldearn.value=((s.apps.paldearn||{}).config||m).usd_per_1000;
  ['full','step','low_pct','high_pct','target_pct','release_pct','confirm_seconds','now_max_php','invites_per_1000wc','invites_per_10usd','friend_min_ads'].forEach(k=>{f.elements[k].value=m[k];});
  f.elements.redeem_now.checked=Number(m.redeem_now)===1;
  f.elements.analytics_usd_per_1000.value=s.analytics_usd_per_1000;
  const w=s.examples.wc_1000||{},h=s.examples.hearn_10||{};
  $('wvExamples').innerHTML=`<div><b>Learnify · 1,000 Waiz Cash</b> (500,000 Points = ₱500) is fully funded by <b>${nf(w.videos_need)}</b> ads (${money(w.target_usd)} at ${money(L.usd_per_1000)} / 1,000). Fast-track: <b>${nf(w.invites)}</b> active new friends.</div>
    <div><b>Hearnify · US$10 withdrawal</b> is fully funded by <b>${nf(h.videos_need)}</b> ads (${money(h.target_usd)} at ${money(H.usd_per_1000)} / 1,000). Fast-track: <b>${nf(h.invites)}</b> active new friends.</div>`;
  const R=s.records||{},rec=(name,x,what)=>`<div><b>${name}</b> · counting since <b>${esc(x&&x.start?x.start:'the first request after upload')}</b><br>${nf(x&&x.closed)} ${what} closed · paid ${money(x&&x.payout_usd)} · funded by ads ${money(x&&x.funded_usd)} · <b>system &amp; charity contribution ${money(x&&x.contribution_usd)}</b></div>`;
  $('wvRecords').innerHTML=rec('Learnify',R.learnify,'conversions')+rec('Hearnify',R.hearnify,'withdrawals');
}
async function load(){const s=await wz('get_watch_value');if(!s.success){$('wvApps').innerHTML='<p class="rw-note">'+esc(s.message||'Could not load.')+'</p>';return;}paint(s);}
$('wvApplyAll').addEventListener('click',()=>{const v=f.elements.usd_all.value;if(v==='')return;['usd_learnify','usd_hearnify','usd_paldearn'].forEach(k=>{f.elements[k].value=v;});});
f.addEventListener('submit',async e=>{
  e.preventDefault();const b=$('wvSave'),msg=$('wvMsg');b.disabled=true;msg.textContent='Saving…';msg.className='form-message';
  const data=Object.fromEntries(new FormData(f));data.redeem_now=f.elements.redeem_now.checked?'1':'0';
  try{const r=await wz('save_watch_value',data);msg.textContent=r.message||(r.success?'Saved.':'Could not save.');msg.className='form-message '+(r.success?'success':'error');if(r.success&&r.state)paint(r.state);}
  finally{b.disabled=false;}
});
load();
})();
</script>

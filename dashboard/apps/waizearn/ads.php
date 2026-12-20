<?php
$lfZone = '11625724';
$lfSdk  = 'show_' . $lfZone;
// Monetag calls this from ITS servers, so it must be the public origin — never
// HTTP_HOST (which is localhost during development).
$publicOrigin = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');
$lfPostback = $publicOrigin . '/learnify/monetag_postback.php'
    . '?ymid={ymid}&telegram_id={telegram_id}&app_id={app_id}&zone_id={zone_id}&sub_zone_id={sub_zone_id}'
    . '&event_type={event_type}&reward_event_type={reward_event_type}&estimated_price={estimated_price}&request_var={request_var}';
$lfSdkTag = '<' . "script src='//libtl.com/sdk.js' data-zone='" . $lfZone . "' data-sdk='" . $lfSdk . "'></" . 'script>'; // split: no literal ad <script> tag in PHP source
$lfRewarded = "{$lfSdk}().then(() => {\n    // credit the user here — runs only after the ad completes\n});";
$lfInApp = "{$lfSdk}({\n  type: 'inApp',\n  inAppSettings: {\n    frequency: 2,\n    capping: 0.1,\n    interval: 30,\n    timeout: 5,\n    everyPage: false\n  }\n})";
$macros = [
    ['{telegram_id}', 'Telegram ID', 'The player&rsquo;s Telegram user ID.'],
    ['{app_id}', 'App ID', 'App ID, in Int format.'],
    ['{zone_id}', 'Zone ID', 'Main zone ID, in Int.'],
    ['{sub_zone_id}', 'Sub zone ID', 'ID of the specific subzone where the event occurred, in Int.'],
    ['{event_type}', 'Event type', 'String &ldquo;impression&rdquo; or &ldquo;click&rdquo;.'],
    ['{reward_event_type}', 'Reward event type', '<code>valued</code> for paid traffic or <code>non_valued</code> for unpaid traffic.'],
    ['{estimated_price}', 'Estimated price', 'Estimated price of the event &mdash; x.xxxxx.'],
    ['{ymid}', 'YMID', 'Unique ID of the event, passed from your application.'],
    ['{request_var}', 'Request var', 'Additional ID for the trigger location.'],
];
?>
<div class="module-head"><div><span class="hero-kicker">MONETIZATION</span><h2>Learnify ads &amp; postback</h2><p>Monetag rewarded interstitial and in-app interstitial for Learnify, plus the server-to-server postback URL.</p></div><span class="badge safe">ZONE <?=dashEscape($lfZone)?></span></div>

<section class="panel">
  <div class="section-title"><div><h3>Postback for learnifyapp_bot</h3><p>Paste this into Monetag &rarr; zone <b><?=dashEscape($lfZone)?></b> &rarr; <b>Postback &rarr; Your backend URL</b>. Every macro is already included.</p></div><button class="button primary" data-copy-target="lfPostback">Copy URL</button></div>
  <div class="wz-url-list"><article><div><small>YOUR BACKEND URL</small><code id="lfPostback"><?=dashEscape($lfPostback)?></code></div></article></div>
  <div class="table-wrap" style="margin-top:12px"><table><thead><tr><th>Macro</th><th>Name</th><th>Meaning</th></tr></thead><tbody>
  <?php foreach ($macros as [$macro, $name, $desc]): ?><tr><td><code><?=dashEscape($macro)?></code></td><td><b><?=$name?></b></td><td><?=$desc?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <p class="wz-muted" style="margin-top:9px">Endpoint: <code>/learnify/monetag_postback.php</code> &middot; the legacy <code>/app/monetag_postback.php</code> URL still forwards here, so an older Monetag setup keeps reporting.</p>
</section>

<section class="panel">
  <div class="section-title"><div><h3>SDK tag</h3><p>Loaded by Learnify on every page.</p></div><button class="button secondary" data-copy-target="lfSdkTag">Copy</button></div>
  <div class="wz-url-list"><article><div><small>SDK</small><code id="lfSdkTag"><?=dashEscape($lfSdkTag)?></code></div></article></div>
</section>

<div class="wz-tools-grid">
  <section class="panel wz-tool"><div><h3>Rewarded interstitial</h3><p>Gates quiz answers, check-in, Daily Mission and key claims. The reward is credited only after the promise resolves.</p></div>
    <div class="wz-url-list"><article><div><small>CALL</small><code id="lfRewarded" style="white-space:pre-wrap"><?=dashEscape($lfRewarded)?></code></div><button class="button ghost" data-copy-target="lfRewarded">Copy</button></article></div></section>
  <section class="panel wz-tool"><div><h3>In-app interstitial</h3><p>Runs automatically &mdash; 2 ads per 6 minutes, 30s apart, 5s delay. Never gates a reward.</p></div>
    <div class="wz-url-list"><article><div><small>CONFIG</small><code id="lfInApp" style="white-space:pre-wrap"><?=dashEscape($lfInApp)?></code></div><button class="button ghost" data-copy-target="lfInApp">Copy</button></article></div></section>
</div>

<section class="panel">
  <div class="section-title"><div><h3>Live toggles</h3><p id="adsStatus">Loading Monetag settings&hellip;</p></div><button class="button primary" id="adsSave">Save ad settings</button></div>
  <div class="wz-toggle-grid" id="adsToggles"></div>
</section>

<script>
document.querySelectorAll('[data-copy-target]').forEach(b=>b.onclick=()=>{
  const el=document.getElementById(b.dataset.copyTarget); if(!el)return;
  navigator.clipboard?.writeText(el.textContent.trim()).then(()=>{const t=b.textContent;b.textContent='Copied!';setTimeout(()=>b.textContent=t,1100);});
});
(()=>{const $=id=>document.getElementById(id);let state=null;
async function wz(action,payload={}){const fd=new FormData();fd.append('admin_action',action);Object.entries(payload).forEach(([k,v])=>fd.append(k,v));const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});return r.json();}
function esc(s){const d=document.createElement('div');d.textContent=String(s??'');return d.innerHTML;}
// Automatic interstitials were retired on 2026-11-04 (operator): rewarded videos and sponsor tasks only.
const TOGGLES=[['monetag_enabled','Rewarded ads','Zone <?=dashEscape($lfZone)?> — quiz, check-in, Daily Mission, key claims.']];
function paint(){
  $('adsToggles').innerHTML=TOGGLES.map(([key,title,desc])=>`<label class="wz-toggle ${state[key]?'on':''}"><input type="checkbox" data-ads-key="${key}" ${state[key]?'checked':''}><span><b>${esc(title)}</b><small>${desc}</small></span><i></i></label>`).join('');
  document.querySelectorAll('[data-ads-key]').forEach(x=>x.onchange=()=>{state[x.dataset.adsKey]=x.checked;x.closest('.wz-toggle').classList.toggle('on',x.checked);$('adsStatus').textContent='Unsaved changes — press “Save ad settings”.';});
  $('adsStatus').textContent='Live Monetag settings loaded.';
}
async function load(){const j=await wz('get_mini_app_ad_settings');if(!j.success){$('adsStatus').textContent=j.message||'Could not load ad settings.';return;}state=j;paint();}
$('adsSave').onclick=async e=>{
  if(!state)return;
  const outcome=await WaizUX.run({
    trigger:e.currentTarget,
    label:'Saving',done:'Ad settings saved',fail:'Could not save the ad settings',
    task:()=>WaizUX.legacyAction('save_mini_app_ad_settings',{settings_json:JSON.stringify({monetag_enabled:!!state.monetag_enabled,monetag_inapp_enabled:false})}),
  });
  if(!outcome.ok)return;
  state=outcome.result;paint();$('adsStatus').textContent=outcome.result.message||'Ad settings saved.';
};
load();
})();
</script>

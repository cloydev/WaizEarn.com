<?php
$hfZone = (string) hfConfig('monetag_zone', '');
$hfSdk = $hfZone !== '' ? 'show_' . $hfZone : '—';
// Monetag calls this from ITS servers, so it must be the public origin - never
// HTTP_HOST (which is localhost during development).
$publicOrigin = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');
$hfBase = rtrim((string) hfConfig('base_path', '/hearnify'), '/');
if (str_starts_with($hfBase, '/waiz/')) $hfBase = substr($hfBase, 5); // local dev prefix never ships
$postback = $publicOrigin . $hfBase . '/api/monetag_postback.php'
    . '?ymid={ymid}&telegram_id={telegram_id}&app_id={app_id}&zone_id={zone_id}&sub_zone_id={sub_zone_id}'
    . '&event_type={event_type}&reward_event_type={reward_event_type}&estimated_price={estimated_price}&request_var={request_var}';
$sdkTag = '<' . "script src='//libtl.com/sdk.js' data-zone='" . $hfZone . "' data-sdk='" . $hfSdk . "'></" . 'script>'; // split: no literal ad <script> tag in PHP source
// ---- Rewarded-ad governor (AdGateService) --------------------------------
// limits() already clamps and applies the per-placement floors, so the form
// always shows the values the app is really enforcing rather than raw rows.
$adGate       = AdGateService::limits();
$hfSet        = hfSettings();

$recent = [];
if (hfHasDatabase()) {
    try {
        $recent = getHearnifyDB()->query("SELECT ymid,telegram_id,event_type,reward_event,estimated_price,created_at
            FROM hf_ad_postbacks ORDER BY id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { $recent = []; }
}
$macros = [
    ['{telegram_id}', 'Telegram ID', 'The listener&rsquo;s Telegram user ID.'],
    ['{app_id}', 'App ID', 'App ID, in Int format.'],
    ['{zone_id}', 'Zone ID', 'Main zone ID, in Int.'],
    ['{sub_zone_id}', 'Sub zone ID', 'ID of the specific subzone where the event occurred, in Int.'],
    ['{event_type}', 'Event type', 'String &ldquo;impression&rdquo; or &ldquo;click&rdquo; depending on the event.'],
    ['{reward_event_type}', 'Reward event type', '<code>valued</code> for paid traffic or <code>non_valued</code> for unpaid traffic.'],
    ['{estimated_price}', 'Estimated price', 'Estimated price of the event, in decimal format &mdash; x.xxxxx.'],
    ['{ymid}', 'YMID', 'Unique ID of the event, passed from your application.'],
    ['{request_var}', 'Request var', 'Additional ID for the trigger location.'],
];
?>
<div class="module-head"><div><span class="hero-kicker">MONETIZATION</span><h2>Hearnify ads &amp; postback</h2><p>Monetag and RichAds serve user-initiated rewards for listening claims, Boost, missions, Get Code, eligible library saves and optional energy.</p></div><span class="badge <?=hfConfig('ads_enabled')?'safe':'watch'?>"><?=hfConfig('ads_enabled')?'ADS ON':'ADS OFF'?></span></div>

<section class="panel">
  <div class="section-title"><div><h3>Postback for hearnify_bot</h3><p>Paste this into Monetag &rarr; your zone &rarr; <b>Postback &rarr; Your backend URL</b>. It already carries every macro.</p></div><button class="button primary" data-copy-target="hfPostback">Copy URL</button></div>
  <div class="wz-url-list"><article><div><small>YOUR BACKEND URL</small><code id="hfPostback"><?=dashEscape($postback)?></code></div></article></div>
  <div class="table-wrap" style="margin-top:12px"><table><thead><tr><th>Macro</th><th>Name</th><th>Meaning</th></tr></thead><tbody>
  <?php foreach ($macros as [$macro, $name, $desc]): ?><tr><td><code><?=dashEscape($macro)?></code></td><td><b><?=$name?></b></td><td><?=$desc?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <p class="wz-muted" style="margin-top:9px">Endpoint: <code><?=dashEscape($hfBase)?>/api/monetag_postback.php</code> &middot; always answers <code>200 ok</code> and de-duplicates by <code>ymid</code> + event type.</p>
</section>

<section class="panel">
  <div class="section-title"><div><h3>SDK snippet (already live in the app)</h3><p>Loaded in <code>hearnify/index.php</code>. Zone <b><?=dashEscape($hfZone ?: 'not set')?></b>, function <b><?=dashEscape($hfSdk)?></b>.</p></div><button class="button secondary" data-copy-target="hfSdkTag">Copy</button></div>
  <div class="wz-url-list"><article><div><small>SDK TAG</small><code id="hfSdkTag"><?=dashEscape($sdkTag)?></code></div></article></div>
</section>

<div class="wz-tools-grid">
  <section class="panel wz-tool"><div><h3>User-initiated rewarded actions</h3><p>Listeners tap the reward action first. Each request uses a server-issued single-use claim; no ad starts automatically.</p></div>
    <div class="wz-url-list"><article><div><small>CALL</small><code><?=dashEscape($hfSdk)?>({ ymid: '&lt;event id&gt;', requestVar: '&lt;placement&gt;' })</code></div></article></div></section>
</div>

<!-- ============ REWARDED-AD GOVERNOR ============ -->
<section class="panel">
  <div class="section-title"><div><h3>Rewarded-ad governor</h3>
    <p>Server-issued, single-use ad tokens (<code>AdGateService</code>) protect every rewarded placement. The 15-energy pool still regenerates free, and its +1 ad top-up keeps the separate 10-per-day limit.</p></div></div>
  <form id="hfAdGateForm" class="wz-form-grid hf-admin-form" data-hf-admin="save_ad_gate">
    <label><span>Gate enabled</span>
      <select name="ad_gate_enabled"><option value="1"<?=$adGate['enabled']?' selected':''?>>On — rewarded actions available</option><option value="0"<?=$adGate['enabled']?'':' selected'?>>Off — disable rewarded actions</option></select></label>
    <label><span>Daily cap per listener</span>
      <input type="number" name="ad_daily_cap" min="0" max="500" value="<?=(int)$adGate['daily_cap']?>">
      <small>Optional extra limit (0 = none, the default). The per-player limit of <?=(int)(function_exists('waizAdUserDayCap')?waizAdUserDayCap('hearnify'):200)?> ads a day is set in Ad Management; the lower one applies.</small></label>
    <label><span>Global gap (seconds)</span>
      <input type="number" name="ad_min_gap_seconds" min="0" max="3600" value="<?=(int)$adGate['global_gap_sec']?>">
      <small>Floor between <b>any</b> two ads, whatever the placement.</small></label>
    <label><span>Minimum watch (ms)</span>
      <input type="number" name="ad_min_watch_ms" min="0" max="60000" value="<?=(int)$adGate['min_watch_ms']?>">
      <small>Client-reported, so a weak filter — the real guarantee is the single-use token.</small></label>
    <div class="wz-form-actions"><button class="button primary" type="submit">Save governor</button><div class="form-message"></div></div>
  </form>
</section>

<section class="panel">
  <div class="section-title"><div><h3>Recent postback events</h3><p>Last 25 events recorded from Monetag.</p></div></div>
  <div class="table-wrap"><table><thead><tr><th>YMID</th><th>Telegram ID</th><th>Event</th><th>Paid</th><th>Est. price</th><th>Received</th></tr></thead><tbody>
  <?php if ($recent): foreach ($recent as $r): ?>
    <tr><td><b><?=dashEscape(substr((string)$r['ymid'],0,18))?></b></td><td><?=dashEscape((string)$r['telegram_id'])?></td><td><?=dashEscape((string)$r['event_type'])?></td><td><?=$r['reward_event']?'<span class="cloud-pill connected">YES</span>':'<span class="cloud-pill">no</span>'?></td><td><?=number_format((float)$r['estimated_price'],5)?></td><td><?=dashEscape((string)$r['created_at'])?></td></tr>
  <?php endforeach; else: ?><tr><td colspan="6" class="empty-cell">No postback events recorded yet.</td></tr><?php endif ?>
  </tbody></table></div>
</section>

<script>
document.querySelectorAll('[data-copy-target]').forEach(b=>b.onclick=()=>{
  const el=document.getElementById(b.dataset.copyTarget); if(!el)return;
  navigator.clipboard?.writeText(el.textContent.trim()).then(()=>{const t=b.textContent;b.textContent='Copied!';setTimeout(()=>b.textContent=t,1100);});
});

/* Same submit contract every other Hearnify admin form uses, so the busy
   state, the toast and the refresh all behave identically here. */
window.HEARNIFY_ADMIN = { csrf: <?=json_encode(dashCsrfToken())?> };
document.querySelectorAll('[data-hf-admin]').forEach(f => f.addEventListener('submit', async e => {
  e.preventDefault();
  const m = f.querySelector('.form-message'), p = Object.fromEntries(new FormData(f));
  if (m) { m.textContent = ''; m.className = 'form-message'; }
  const outcome = await WaizUX.run({
    trigger: e.submitter,
    label: 'Saving', done: 'Ad governor saved', fail: 'Could not save the ad governor',
    task: () => WaizUX.request('api/hearnify/settings.php', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ...p, operation: f.dataset.hfAdmin, csrf_token: HEARNIFY_ADMIN.csrf })
    }),
    after: 'refresh',
  });
  if (!m) return;
  if (outcome.ok) { m.className = 'form-message success'; m.textContent = outcome.result?.message || 'Saved.'; }
  else if (outcome.error) { m.className = 'form-message error'; m.textContent = outcome.error.message; }
}));
</script>

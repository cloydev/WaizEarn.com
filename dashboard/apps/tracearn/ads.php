<?php
/**
 * Ad manager — spec §49.
 *
 * The zone and the governor. The caps are the operator's protection: a rewarded
 * impression has a real cost, and an uncapped placement is a way to lose money
 * to a script rather than pay it to a player.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Ads</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$s = \Tracearn\Settings::all();
$a = TracearnAdminService::adStats();
$armed = (int) $s['ad_enabled'] === 1 && (string) $s['monetag_zone'] !== '';
?>
<div class="module-head">
  <div><h2>Tracearn ads</h2><p>Monetag rewarded interstitial only — the reward is gated on a server-issued token.</p></div>
  <span class="badge <?= $armed ? 'safe' : 'watch' ?>"><?= $armed ? 'ARMED' : 'NOT CONFIGURED' ?></span>
</div>

<div class="metric-grid">
  <div class="metric"><span>Consumed today</span><strong><?= number_format($a['today']) ?></strong><small>verified rewards</small></div>
  <div class="metric"><span>Consumed total</span><strong><?= number_format($a['consumed']) ?></strong><small>of <?= number_format($a['issued']) ?> issued</small></div>
  <div class="metric"><span>Pending tokens</span><strong><?= number_format($a['pending']) ?></strong><small>issued, ad not finished</small></div>
  <div class="metric"><span>Expired unused</span><strong><?= number_format($a['expired']) ?></strong><small>window closed</small></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Zone and governor</h3>
  <div class="setting-list">
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Rewarded ads enabled</b><small>Off means the claim pays directly, ungated — the game still works</small></span>
      <input type="checkbox" data-tr-check="ad_enabled"<?= (int) $s['ad_enabled'] ? ' checked' : '' ?>></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Monetag zone</b><small>Digits only. The client calls window.show_&lt;zone&gt;()</small></span>
      <input data-tr-text="monetag_zone" value="<?= dashEscape((string) $s['monetag_zone']) ?>" style="width:140px;text-align:right"></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Minimum gap (seconds)</b><small>Enforced server-side between consumed rewards</small></span>
      <input type="number" data-tr-setting="ad_min_gap" value="<?= (int) $s['ad_min_gap'] ?>" min="0" max="3600" style="width:110px;text-align:right"></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Per-placement daily cap</b><small>Applies to each placement separately</small></span>
      <input type="number" data-tr-setting="ad_placement_cap" value="<?= (int) $s['ad_placement_cap'] ?>" min="0" max="200" style="width:110px;text-align:right"></label>
  </div>
  <div style="margin-top:10px"><button class="btn primary" type="button" id="saveAds">Save ad settings</button></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>The claim protocol</h3>
  <div class="setting-list">
    <div class="setting"><span><b>1 · Action called with no token</b><small>Server checks eligibility and the governor first</small></span><span class="badge safe">SERVER</span></div>
    <div class="setting"><span><b>2 · 64-hex token issued</b><small>Bound to user + placement + context, 20-minute window</small></span><span class="badge safe">BOUND</span></div>
    <div class="setting"><span><b>3 · Client plays the ad</b><small>Its claim of success is never trusted on its own</small></span><span class="badge watch">CLIENT</span></div>
    <div class="setting"><span><b>4 · Token consumed atomically</b><small>Conditional UPDATE — two racing requests cannot both win</small></span><span class="badge safe">ATOMIC</span></div>
    <div class="setting"><span><b>5 · Reward paid</b><small>Through the one economy chokepoint, ledgered and capped</small></span><span class="badge safe">LEDGERED</span></div>
  </div>
</div>

<script>
document.getElementById('saveAds').onclick = () => WaizUX.run({
  button: document.getElementById('saveAds'),
  task: () => {
    const values = {};
    document.querySelectorAll('[data-tr-setting]').forEach(i => { values[i.dataset.trSetting] = Number(i.value); });
    document.querySelectorAll('[data-tr-check]').forEach(i => { values[i.dataset.trCheck] = i.checked ? 1 : 0; });
    document.querySelectorAll('[data-tr-text]').forEach(i => { values[i.dataset.trText] = i.value.trim(); });
    return WaizUX.request('api/tracearn.php', { action: 'save_settings', values });
  },
  done: () => WaizUX.refresh(),
});
</script>

<?php
/**
 * The Payout Route (2026-09-25, PayoutRouteService).
 *
 * From a player's second withdrawal on, the cash travels a route of gates
 * before it reaches the review queue (Withdrawals): SIGNAL (one rewarded ad
 * each), TRACE (routes after the request), DAYS (days with a route) and
 * RELAY (friends invited after the request who qualify). The route is drawn
 * from the amount when the request is made and is frozen from then on. The
 * points are held, never destroyed: the player — or you, here — can cancel
 * for a full refund, and you can send any request straight to the desk.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Payout Routes</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

\Tracearn\SchemaService::ensure();
$S = static fn(string $k) => \Tracearn\Settings::get($k);
$routes = \Tracearn\PayoutRouteService::board(200);
$held = 0; foreach ($routes as $r) $held += (float) $r['net_php'];
$delivered = (int) (\Tracearn\DB::one("SELECT COUNT(*) c FROM tr_payout_routes WHERE status='delivered' AND completed_at >= NOW() - INTERVAL 30 DAY")['c'] ?? 0);
$cancelled = (int) (\Tracearn\DB::one("SELECT COUNT(*) c FROM tr_payout_routes WHERE status='cancelled' AND completed_at >= NOW() - INTERVAL 30 DAY")['c'] ?? 0);
$canEdit = function_exists('isMainAdmin') && isMainAdmin();
$gateName = ['signal' => 'Signal', 'trace' => 'Trace', 'days' => 'Days', 'relay' => 'Relay'];
$examples = [];
foreach ([100, 200, 500] as $php) $examples[$php] = \Tracearn\PayoutRouteService::plan((float) $php);
?>
<style>
.pr-dials{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px}
.pr-dials label{margin:0}
.pr-ex{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 0}
.pr-ex span{font-size:11.5px;padding:4px 9px;border:1px solid rgba(155,167,177,.3);border-radius:999px}
.pr-gates{display:flex;flex-wrap:wrap;gap:4px}
.pr-gates span{font-size:11px;padding:2px 7px;border-radius:999px;background:rgba(155,167,177,.14)}
.pr-gates span.lit{background:rgba(34,197,94,.18);color:#16a34a}
</style>

<div class="module-head">
  <div><h2>Payout Routes</h2><p>The gates a withdrawal travels before it reaches Withdrawals. Shown to the player only once they request; frozen when drawn; cancellable for a full refund.</p></div>
  <span class="badge <?= $routes ? 'watch' : 'safe' ?>"><?= count($routes) ?> ON ROUTE · ₱<?= number_format($held, 2) ?></span>
</div>

<div class="metric-grid">
  <div class="metric"><span>On a route now</span><strong><?= count($routes) ?></strong><small>₱<?= number_format($held, 2) ?> held</small></div>
  <div class="metric"><span>Reached the desk</span><strong><?= number_format($delivered) ?></strong><small>last 30 days</small></div>
  <div class="metric"><span>Cancelled &amp; refunded</span><strong><?= number_format($cancelled) ?></strong><small>last 30 days</small></div>
  <div class="metric"><span>Route</span><strong><?= (int) $S('payout_route_enabled') ? 'ON' : 'OFF' ?></strong><small><?= (int) $S('payout_route_first_free') ? 'first withdrawal skips it' : 'every withdrawal' ?></small></div>
</div>

<section class="panel" style="margin:12px 0">
  <div class="section-title"><div><h3>Route dials</h3><p>A bigger withdrawal travels further. Signal gates become route distance (×3 routes) while Tracearn ads are off.</p></div></div>
  <form data-pr-settings>
    <div class="pr-dials">
      <label class="ad-switch"><input type="checkbox" name="payout_route_enabled" value="1" <?= (int) $S('payout_route_enabled') ? 'checked' : '' ?>><span>Payout Route on</span></label>
      <label class="ad-switch"><input type="checkbox" name="payout_route_first_free" value="1" <?= (int) $S('payout_route_first_free') ? 'checked' : '' ?>><span>First withdrawal skips it</span></label>
      <label><span>1 signal gate per ₱</span><input type="number" min="1" name="payout_signal_php" value="<?= (int) $S('payout_signal_php') ?>"></label>
      <label><span>Signal gates min</span><input type="number" min="0" name="payout_signal_min" value="<?= (int) $S('payout_signal_min') ?>"></label>
      <label><span>Signal gates max</span><input type="number" min="0" name="payout_signal_max" value="<?= (int) $S('payout_signal_max') ?>"></label>
      <label><span>Trace base (routes)</span><input type="number" min="0" name="payout_trace_base" value="<?= (int) $S('payout_trace_base') ?>"></label>
      <label><span>+ routes per ₱100</span><input type="number" min="0" name="payout_trace_per_100" value="<?= (int) $S('payout_trace_per_100') ?>"></label>
      <label><span>Active days</span><input type="number" min="0" name="payout_days" value="<?= (int) $S('payout_days') ?>"></label>
      <label><span>Relay from ₱</span><input type="number" min="0" name="payout_relay_from_php" value="<?= (int) $S('payout_relay_from_php') ?>"></label>
      <label><span>1 relay friend per ₱</span><input type="number" min="1" name="payout_relay_per_php" value="<?= (int) $S('payout_relay_per_php') ?>"></label>
      <label><span>Relay max</span><input type="number" min="0" name="payout_relay_max" value="<?= (int) $S('payout_relay_max') ?>"></label>
    </div>
    <div class="pr-ex">
      <?php foreach ($examples as $php => $plan): ?>
        <span><b>₱<?= $php ?></b> → <?= $plan ? implode(' · ', array_map(static fn($k, $v) => $v . ' ' . $k, array_keys($plan), $plan)) : 'no gates' ?></span>
      <?php endforeach ?>
    </div>
    <?php if ($canEdit): ?><button class="button primary" type="submit" style="margin-top:10px">Save dials</button><?php endif ?>
    <p class="form-message"></p>
  </form>
</section>

<div class="table-wrap"><table>
  <thead><tr><th>Player</th><th>Receives</th><th>Method</th><th>Gates</th><th>Since</th><th></th></tr></thead>
  <tbody>
  <?php if (!$routes): ?><tr><td colspan="6" style="text-align:center;color:var(--muted);padding:24px">No withdrawal is on a route.</td></tr><?php endif ?>
  <?php foreach ($routes as $r): ?>
    <tr>
      <td><b><?= dashEscape($r['username']) ?></b><br><small style="opacity:.6"><?= dashEscape($r['telegram_id']) ?></small></td>
      <td>₱<?= number_format($r['net_php'], 2) ?><br><small style="opacity:.6"><?= number_format($r['points']) ?> TP held</small></td>
      <td><?= dashEscape($r['method']) ?><br><small style="opacity:.6"><?= dashEscape($r['account']) ?></small></td>
      <td><div class="pr-gates"><?php foreach ($r['gates'] as $g): ?><span class="<?= $g['lit'] ? 'lit' : '' ?>"><?= $gateName[$g['key']] ?? $g['key'] ?> <?= (int) $g['have'] ?>/<?= (int) $g['need'] ?></span><?php endforeach ?></div></td>
      <td><?= dashEscape($r['created_at']) ?></td>
      <td style="white-space:nowrap"><?php if ($canEdit): ?>
        <button class="button" type="button" data-pr-skip="<?= (int) $r['redemption_id'] ?>">Send to desk</button>
        <button class="button" type="button" data-pr-cancel="<?= (int) $r['user_id'] ?>">Cancel &amp; refund</button>
      <?php endif ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>

<script>
(() => {
  const csrf = <?= json_encode(dashCsrfToken()) ?>;
  const post = (body) => WaizUX.request('api/tracearn.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...body, csrf_token: csrf }) });
  const form = document.querySelector('[data-pr-settings]');
  if (form) form.addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(form), values = {};
    form.querySelectorAll('input[type="number"]').forEach(i => { values[i.name] = i.value; });
    values.payout_route_enabled = fd.has('payout_route_enabled') ? 1 : 0;
    values.payout_route_first_free = fd.has('payout_route_first_free') ? 1 : 0;
    const out = await WaizUX.run({ trigger: e.submitter, label: 'Saving', done: 'Dials saved', fail: 'Could not save', task: () => post({ action: 'save_settings', values }) });
    const m = form.querySelector('.form-message'); m.className = 'form-message ' + (out.ok ? 'success' : 'error'); m.textContent = out.ok ? 'Saved. New requests use these dials; routes already drawn keep theirs.' : (out.error?.message || 'Could not save.');
  });
  const act = async (btn, body, done) => {
    const out = await WaizUX.run({ trigger: btn, label: 'Working', done, fail: 'Could not complete', task: () => post(body) });
    if (out.ok) setTimeout(() => location.reload(), 600);
  };
  document.querySelectorAll('[data-pr-skip]').forEach(b => b.addEventListener('click', () => act(b, { action: 'payout_skip', redemption_id: Number(b.dataset.prSkip) }, 'Sent to the payout desk')));
  document.querySelectorAll('[data-pr-cancel]').forEach(b => b.addEventListener('click', () => {
    if (!confirm('Cancel this payout and return every held point to the player?')) return;
    act(b, { action: 'payout_cancel', user_id: Number(b.dataset.prCancel) }, 'Cancelled and refunded');
  }));
})();
</script>

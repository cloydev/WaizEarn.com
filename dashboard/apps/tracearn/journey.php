<?php
/**
 * Master Route journeys — spec §17.
 *
 * The operator's obligation here is the refund. A journey holds real player
 * balance in escrow, and §17 requires that it always be recoverable — so the
 * refund is one click and it returns the full held amount through the ledger.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Master Route</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$rows = TracearnAdminService::journeys();
$held = 0.0; $active = 0;
foreach ($rows as $r) if ($r['status'] === 'active') { $held += (float) $r['cash_held']; $active++; }
$cfg = \Tracearn\MasterJourneyService::config();
?>
<div class="module-head">
  <div><h2>Master Route journeys</h2><p>Held balance is the player's the whole time. Refunding returns it in full.</p></div>
  <span class="badge <?= $active ? 'watch' : 'safe' ?>"><?= $active ?> ACTIVE · <?= number_format($held, 2) ?> HELD</span>
</div>

<div class="panel" style="margin-bottom:12px">
  <h3>Current journey definition</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    Shown to every player in full before they commit. A journey already running keeps the
    definition it froze at start, so changing these never moves the goalposts under someone.
  </p>
  <div class="setting-list">
    <div class="setting"><span><b>Trace Cash held to start</b></span><span class="badge safe"><?= number_format($cfg['cash']) ?></span></div>
    <div class="setting"><span><b>Routes</b></span><span class="badge safe"><?= number_format($cfg['routes']) ?></span></div>
    <div class="setting"><span><b>Active days</b></span><span class="badge safe"><?= (int) $cfg['days'] ?></span></div>
    <div class="setting"><span><b>Perfect routes</b></span><span class="badge safe"><?= number_format($cfg['perfects']) ?></span></div>
    <div class="setting"><span><b>Reward claims</b></span><span class="badge safe"><?= number_format($cfg['claims']) ?></span></div>
    <div class="setting"><span><b>Final path A — extra routes</b></span><span class="badge safe"><?= number_format($cfg['final_routes']) ?></span></div>
    <div class="setting"><span><b>Final path B — qualified invites</b></span><span class="badge safe"><?= (int) $cfg['final_invites'] ?></span></div>
  </div>
</div>

<div class="table-wrap"><table>
  <thead><tr><th>Player</th><th>Held</th><th>Payout</th><th>Started</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?>
    <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:24px">No journeys have been started yet.</td></tr>
  <?php endif ?>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><b><?= dashEscape((string) $r['username']) ?></b></td>
      <td><?= number_format((float) $r['cash_held'], 2) ?></td>
      <td><?= number_format((int) $r['pending_points']) ?> pts</td>
      <td><small><?= dashEscape((string) $r['started_at']) ?></small></td>
      <td><span class="status <?= $r['status'] === 'active' ? 'pending' : ($r['status'] === 'completed' ? 'sent' : 'cancelled') ?>"><?= dashEscape((string) $r['status']) ?></span></td>
      <td><?php if ($r['status'] === 'active'): ?>
        <button class="btn small" type="button" data-refund="<?= (int) $r['user_id'] ?>">Refund</button>
      <?php endif ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>

<script>
document.querySelectorAll('[data-refund]').forEach(b => {
  b.onclick = () => WaizUX.run({
    button: b,
    confirm: { title: 'Refund this journey?', body: 'The full held Trace Cash goes back to the player and the journey ends.' },
    task: () => WaizUX.request('api/tracearn.php', { action: 'journey_refund', user_id: Number(b.dataset.refund) }),
    done: () => WaizUX.refresh(),
  });
});
</script>

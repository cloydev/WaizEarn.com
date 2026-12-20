<?php
/**
 * Sustainability (2026-10-21) — can the platform pay what it owes? See shared/sustainability.php for every figure's
 * source. Operator-only; nothing here is shown to players. Estimates are labelled as estimates.
 */
require_once dirname(__DIR__, 2) . '/shared/sustainability.php';
$sus = null;
try { $sus = waizSustainabilityReport(30); } catch (Throwable $e) { error_log('sustainability page: ' . $e->getMessage()); }
$peso = static fn($v): string => $v === null ? '—' : '₱' . number_format((float) $v, 2);
?>
<div class="module-head"><div><span class="hero-kicker">MONEY</span><h2>Sustainability</h2><p>What players hold and are waiting for, next to what was sent and what the ad networks estimated — last 30 days.</p></div></div>

<p class="rw-note"><b>How to read this.</b> "Owed now" is what real players hold that they could withdraw (managed accounts excluded). "Estimated revenue" is the ad networks' own estimate for valued impressions — <b>not money received</b>; Learnify and Hearnify do not record what the networks actually paid, so compare it with your network dashboards and bank records. Dollars convert at ₱<?= (int) ($sus['php_per_usd'] ?? 60) ?> = $1.</p>

<?php if (!$sus): ?>
  <p class="rw-note">The report could not be produced. Check Database &amp; Storage.</p>
<?php else: ?>
<div class="sus-table-wrap"><table class="sus-table">
  <thead><tr><th>App</th><th>Owed now</th><th>Waiting (requests)</th><th>Sent · 30 days</th><th>Sent · all time</th><th>Est. ad revenue · 30 days</th><th>Months of revenue to cover</th></tr></thead>
  <tbody>
  <?php foreach ($sus['apps'] as $slug => $a): ?>
    <tr>
      <th scope="row"><?= dashEscape($a['name']) ?><?php if (!$a['available']): ?><small>not reachable</small><?php endif; ?></th>
      <td><?= $peso($a['owed_php']) ?><?php if ($a['owed_detail'] !== ''): ?><small><?= dashEscape($a['owed_detail']) ?></small><?php endif; ?></td>
      <td><?= $peso($a['pending_php']) ?><?php if ($a['pending_count'] !== null): ?><small><?= number_format((int) $a['pending_count']) ?> request<?= (int) $a['pending_count'] === 1 ? '' : 's' ?></small><?php endif; ?></td>
      <td><?= $peso($a['sent_recent_php']) ?></td>
      <td><?= $peso($a['sent_total_php']) ?></td>
      <td><?= $peso($a['est_revenue_php']) ?><?php if ($a['est_revenue_usd'] !== null): ?><small>$<?= number_format((float) $a['est_revenue_usd'], 2) ?> estimated</small><?php else: ?><small>no price recorded</small><?php endif; ?></td>
      <td><?= $a['months_to_cover'] === null ? '—' : dashEscape((string) $a['months_to_cover']) ?></td>
    </tr>
    <?php if ($a['cash_php'] !== null): ?><tr class="sus-sub"><td></td><td colspan="6">Cleared cash recorded in Pald Earn: <?= $peso($a['cash_php']) ?></td></tr><?php endif; ?>
    <?php foreach ($a['notes'] as $n): ?><tr class="sus-sub"><td></td><td colspan="6"><?= dashEscape($n) ?></td></tr><?php endforeach; ?>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr><th>All apps</th><td><?= $peso($sus['totals']['owed_php']) ?></td><td><?= $peso($sus['totals']['pending_php']) ?></td><td><?= $peso($sus['totals']['sent_recent_php']) ?></td><td><?= $peso($sus['totals']['sent_total_php']) ?></td><td><?= $peso($sus['totals']['est_revenue_php']) ?></td><td></td></tr></tfoot>
</table></div>
<p class="rw-note">Generated <?= dashEscape(substr((string) $sus['generated_at'], 0, 16)) ?> UTC. Payout figures follow the public counting rules on waizearn.com/payments.php#transparency (sent = marked sent/paid; managed accounts and seeded rows excluded). Before promising a new prize or raising a reward, make sure "owed now" plus "waiting" can be paid from money you actually hold.</p>
<?php endif; ?>

<style>
.sus-table-wrap{overflow:auto;border:1px solid var(--line,#2f3941);border-radius:14px}
.sus-table{width:100%;border-collapse:collapse;font-size:13px;min-width:760px;table-layout:fixed}
.sus-table th:first-child{width:110px}.sus-table thead th:nth-child(2){width:30%}
.sus-table th,.sus-table td{padding:12px 14px;text-align:left;vertical-align:top;border-bottom:1px solid var(--line,#2f3941)}
.sus-table thead th{font-size:11px;text-transform:uppercase;letter-spacing:.4px;opacity:.75;white-space:normal;line-height:1.35;overflow-wrap:anywhere}
.sus-table td,.sus-table th{overflow-wrap:anywhere}
.sus-table td small,.sus-table th small{display:block;margin-top:4px;opacity:.7;font-size:11.5px;font-weight:400;white-space:normal;overflow-wrap:anywhere}
.sus-table .sus-sub td{padding-top:4px;font-size:12px;opacity:.85;border-bottom:0}
.sus-table tfoot th,.sus-table tfoot td{font-weight:700;border-bottom:0}
</style>

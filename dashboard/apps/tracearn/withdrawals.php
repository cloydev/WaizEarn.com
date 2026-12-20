<?php
/**
 * Tracearn payouts — spec §36.
 *
 * Declining REFUNDS the points automatically: the player did not spend them,
 * the request simply did not go through. That happens inside
 * RedemptionService::decide(), so it cannot be forgotten here.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Withdrawals</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

// Read the value ONCE. The earlier form null-coalesced inside the test but then
// read $_GET['s'] again in the true branch, so an absent parameter passed the
// check and warned on the very next expression.
$status = (string) ($_GET['s'] ?? 'pending');
if (!in_array($status, ['pending', 'paid', 'declined'], true)) $status = 'pending';
$rows    = TracearnAdminService::withdrawals($status);
$pending = TracearnAdminService::withdrawals('pending', 300);
$owed    = 0.0;
foreach ($pending as $p) $owed += (float) $p['net_php'];
/* Full destination, no reveal step (owner, 2026-12-19: "easy to copy account number or address and see user account
   name"): decrypted here on the server for the rows shown, for the main admin (the same audience the Reveal button had);
   any other role keeps the masked copy. The sealed column never reaches the HTML. */
$trFullDest = function_exists('isMainAdmin') && isMainAdmin();
foreach ($rows as &$trRow) {
    $sealed = (string) ($trRow['payout_encrypted'] ?? '');
    unset($trRow['payout_encrypted']);
    $plain = '';
    if ($trFullDest && $sealed !== '') {
        if (str_starts_with($sealed, 'admin:')) {
            $plain = (string) base64_decode(substr($sealed, 6), true);   // written by CompanyUserAdminService (admin-created rows)
        } elseif (is_callable(['\Tracearn\RedemptionService', 'reveal'])) {
            try { $plain = (string) \Tracearn\RedemptionService::reveal($sealed); } catch (Throwable $e) { $plain = ''; }
        }
    }
    $plain = trim(str_replace("\r", '', $plain));
    $trRow['_acct_name'] = ''; $trRow['_acct'] = $plain;
    if ($plain !== '' && preg_match('/^Account name:[ \t]*(.*)$/mi', $plain, $trName)) {
        $trRow['_acct_name'] = trim($trName[1]);
        $trRest = trim((string) preg_replace('/^Account name:.*$/mi', '', $plain));
        $trRow['_acct'] = preg_match('/^([^:\n]{1,40}):[ \t]*(.+)$/m', $trRest, $trAcct) ? trim($trAcct[2]) : $trRest;
    }
}
unset($trRow);
$trCopyIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2.5"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>';
?>
<div class="module-head">
  <div><h2>Tracearn withdrawals</h2><p>Points are already debited on submit. Declining returns them in full.</p></div>
  <span class="badge <?= $pending ? 'watch' : 'safe' ?>"><?= count($pending) ?> PENDING · ₱<?= number_format($owed, 2) ?></span>
</div>

<div class="tabs" style="margin-bottom:10px">
  <?php foreach (['pending' => 'Pending', 'paid' => 'Paid', 'declined' => 'Declined'] as $k => $label): ?>
    <a class="tab<?= $status === $k ? ' on' : '' ?>" href="?page=tracearn-withdrawals&s=<?= $k ?>"><?= $label ?></a>
  <?php endforeach ?>
</div>

<div class="table-wrap"><table>
  <thead><tr><th>Player</th><th>Points</th><th>Gross</th><th>Fee</th><th>Receives</th><th>Method</th><th>Requested</th><th></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?>
    <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:24px">Nothing <?= dashEscape($status) ?>.</td></tr>
  <?php endif ?>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><b><?= dashEscape((string) $r['username']) ?></b><br><small style="color:var(--muted)">TG <?= (int) $r['telegram_id'] ?></small></td>
      <td><?= number_format((int) $r['points']) ?></td>
      <td>₱<?= number_format((float) $r['gross_php'], 2) ?></td>
      <td>₱<?= number_format((float) $r['fee_php'], 2) ?></td>
      <td><b>₱<?= number_format((float) $r['net_php'], 2) ?></b></td>
      <td class="hf-pay"><b><?= dashEscape((string) $r['method']) ?></b>
        <?php if ($r['_acct_name'] !== ''): ?><span class="rcx-namebox"><button type="button" class="rcx-name rcx-tap" data-tr-copy="<?= dashEscape($r['_acct_name']) ?>" title="Copy the account name"><?= dashEscape($r['_acct_name']) ?></button><button type="button" class="rcx-copy rcx-copy-sm" data-tr-copy="<?= dashEscape($r['_acct_name']) ?>" aria-label="Copy the account name"><?= $trCopyIcon ?></button></span><?php endif ?>
        <?php if ($r['_acct'] !== ''): ?><span class="rcx-acct"><button type="button" class="rcx-tap" data-tr-copy="<?= dashEscape($r['_acct']) ?>" title="Copy the account number"><code><?= dashEscape($r['_acct']) ?></code></button><button type="button" class="rcx-copy" data-tr-copy="<?= dashEscape($r['_acct']) ?>" aria-label="Copy the account number"><?= $trCopyIcon ?></button></span>
        <?php else: ?><span class="rcx-acct is-masked" title="<?= $trFullDest ? 'This server cannot read the saved destination (payout key missing or changed).' : 'Only the main admin sees full payout details.' ?>"><code><?= dashEscape((string) $r['payout_masked']) ?></code></span><?php endif ?></td>
      <td><small><?= dashEscape((string) $r['created_at']) ?></small></td>
      <td style="white-space:nowrap">
        <?php if ($status === 'pending'): ?>
          <button class="btn small primary" type="button" data-decide="<?= (int) $r['id'] ?>" data-status="paid">Paid</button>
          <button class="btn small" type="button" data-decide="<?= (int) $r['id'] ?>" data-status="declined">Decline</button>
        <?php endif ?>
      </td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>

<script>
/* Tap the account name, the number or its copy button: copied straight from the row, no reveal step. */
document.querySelectorAll('[data-tr-copy]').forEach(b => {
  b.onclick = async () => {
    const value = b.dataset.trCopy || '';
    if (!value) return;
    let ok = false;
    try { await navigator.clipboard.writeText(value); ok = true; }
    catch (_) {
      const t = document.createElement('textarea'); t.value = value; t.setAttribute('readonly', ''); t.style.cssText = 'position:fixed;opacity:0;left:-9999px';
      document.body.appendChild(t); t.select(); try { ok = document.execCommand('copy'); } catch (__) {} t.remove();
    }
    const isName = !!b.closest('.rcx-namebox');
    if (!ok) { WaizUX.notify?.('Could not copy', 'error', 'The browser blocked the clipboard. Try again.'); return; }
    WaizUX.notify?.(isName ? 'Account name copied' : 'Account copied', 'success', value);
    const box = b.closest('.rcx-acct, .rcx-namebox') || b;
    box.classList.add('rcx-copied'); setTimeout(() => box.classList.remove('rcx-copied'), 1400);
  };
});

document.querySelectorAll('[data-decide]').forEach(b => {
  b.onclick = () => WaizUX.run({
    button: b,
    confirm: b.dataset.status === 'paid'
      ? { title: 'Mark as paid?', body: 'Confirm the money has actually been sent to this account.' }
      : { title: 'Decline this withdrawal?', body: 'The player gets every point back immediately.' },
    task: () => WaizUX.request('api/tracearn.php', {
      action: 'redeem_decide', id: Number(b.dataset.decide), status: b.dataset.status,
    }),
    done: () => WaizUX.refresh(),
  });
});
</script>

<?php
/**
 * Diagnostics — spec §69.
 *
 * "Never report only: CONNECTED. Also identify actual database/schema."
 * A connection to the WRONG database looks exactly like a healthy one until
 * someone notices every number is zero — which is precisely the failure that
 * produced "the app shows 0 users" on another app in this system. So the schema
 * name and a row count sit on the same line as the status, and an empty
 * database is reported as a warning rather than a pass.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
$d = TracearnAdminService::diagnostics();
?>
<div class="module-head">
  <div><h2>Tracearn diagnostics</h2><p>What is connected, where, and whether the generator still works.</p></div>
  <span class="badge <?= !$d['available'] ? 'danger' : (!empty($d['empty']) ? 'watch' : 'safe') ?>">
    <?= !$d['available'] ? 'DOWN' : (!empty($d['empty']) ? 'EMPTY' : 'HEALTHY') ?></span>
</div>

<div class="table-wrap"><table>
  <thead><tr><th>Check</th><th>Result</th></tr></thead>
  <tbody>
    <tr><td><b>Connection</b></td>
      <td><span class="status <?= $d['available'] ? 'sent' : 'cancelled' ?>"><?= $d['available'] ? 'Connected' : 'Failed' ?></span></td></tr>
    <tr><td><b>Schema actually in use</b></td><td><code><?= dashEscape((string) ($d['schema'] ?: '—')) ?></code></td></tr>
    <tr><td><b>Players</b></td>
      <td><b><?= number_format((int) $d['users']) ?></b>
        <?php if (!empty($d['empty'])): ?>
          <small style="color:#f59e0b;font-weight:800">&nbsp;⚠ connected but empty — wrong database?</small>
        <?php endif ?></td></tr>
    <tr><td><b>Route generator</b></td><td><?= dashEscape((string) $d['route_test']) ?></td></tr>
    <tr><td><b>Monetag</b></td><td><?= dashEscape((string) $d['monetag']) ?></td></tr>
    <tr><td><b>Last verified ad</b></td><td><?= dashEscape((string) $d['last_ad']) ?></td></tr>
    <tr><td><b>PHP</b></td><td><?= dashEscape((string) $d['php']) ?></td></tr>
    <tr><td><b>Database</b></td><td><?= dashEscape((string) ($d['db_version'] ?: '—')) ?></td></tr>
    <tr><td><b>Latest client error</b></td><td><small><?= dashEscape((string) $d['last_error']) ?></small></td></tr>
  </tbody>
</table></div>

<div class="panel" style="margin-top:12px">
  <h3>If this page says DOWN</h3>
  <p style="font-size:11.5px;color:var(--muted);line-height:1.8;margin:0">
    1. Create the database: <code>CREATE DATABASE tracearn_db DEFAULT CHARSET utf8mb4;</code><br>
    2. Import <code>tracearn/database/schema.sql</code>.<br>
    3. Point the <code>TRACEARN_CONFIG</code> environment variable at a config file
       <b>outside</b> the document root, or edit <code>protected/tracearn.local.php</code> for local work.<br>
    4. Reload — the schema name above confirms which database it actually reached.
  </p>
</div>

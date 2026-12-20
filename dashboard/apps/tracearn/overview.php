<?php
/** Tracearn overview — spec §44. Icon-driven metric cards, nothing buried. */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
$o = TracearnAdminService::overview();
if (empty($o['ok'])): ?>
  <div class="module-head"><div><h2>Tracearn</h2><p>The trace-and-earn Mini App.</p></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><h3>Not connected</h3>
    <p style="font-size:12px;color:var(--muted)">Tracearn's database could not be reached. Create <code>tracearn_db</code>, import
      <code>tracearn/database/schema.sql</code>, then set credentials via <code>TRACEARN_CONFIG</code> or
      <code>protected/tracearn.local.php</code>. Full detail is on the <b>Diagnostics</b> page.</p></div>
<?php return; endif; ?>

<div class="module-head">
  <div><h2>Tracearn health</h2><p>Routes traced, rewards minted, liability and payout pressure at a glance.</p></div>
  <span class="badge <?= $o['users'] > 0 ? 'safe' : 'watch' ?>"><?= $o['users'] > 0 ? 'LIVE' : 'NO PLAYERS' ?></span>
</div>

<div class="metric-grid">
  <?php
  /* Money figures are gold; play figures are not. The same rule the app uses
     (§3) — if it is gold on screen it is worth real money. */
  $cards = [
    ['DAU',            number_format($o['dau']),                     'traced today'],
    ['Active now',     number_format($o['active_now']),              'last 10 minutes'],
    ['Routes today',   number_format($o['routes_today']),            number_format($o['valid_today']) . ' valid'],
    ['Perfect rate',   $o['perfect_pct'] . '%',                      'of valid routes'],
    ['Rewarded ads',   number_format($o['ads_today']),               'consumed today'],
    ['Points created', number_format($o['points_today']),            '₱' . number_format($o['today_php'], 2) . ' today'],
    ['Trace Cash',     number_format($o['cash_total'], 2),           number_format($o['cash_held'], 2) . ' held in journeys'],
    ['Liability',      '₱' . number_format($o['liability_php'], 2),  'outstanding player balances'],
    ['Withdrawals',    number_format($o['pending_wd']),              '₱' . number_format($o['pending_php'], 2) . ' pending'],
    ['Paid out',       '₱' . number_format($o['paid_php'], 2),       'lifetime'],
    ['Players',        number_format($o['users']),                   'registered'],
    ['Top route type', strtoupper($o['top_type']),                   'most generated'],
  ];
  foreach ($cards as [$label, $value, $note]): ?>
    <div class="metric"><span><?= dashEscape($label) ?></span><strong><?= dashEscape((string) $value) ?></strong><small><?= dashEscape($note) ?></small></div>
  <?php endforeach ?>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Server-authoritative by design</h3>
  <div class="setting-list">
    <div class="setting"><span><b>Route generation</b><small>Seeded on the server; the client never sees the solution</small></span><span class="badge safe">SERVER</span></div>
    <div class="setting"><span><b>Trace validation</b><small>Corridor, checkpoint order, pointer speed, duration floor, replay</small></span><span class="badge safe">ENFORCED</span></div>
    <div class="setting"><span><b>Points minting</b><small>One chokepoint, row-locked, daily cap, unique ledger reference</small></span><span class="badge safe">LEDGERED</span></div>
    <div class="setting"><span><b>Rewarded ads</b><small>Server-issued single-use token, consumed atomically</small></span>
      <span class="badge <?= TracearnAdminService::diagnostics()['monetag'] === 'off' ? 'watch' : 'safe' ?>">
        <?= TracearnAdminService::diagnostics()['monetag'] === 'off' ? 'ZONE NOT SET' : 'ARMED' ?></span></div>
    <div class="setting"><span><b>Connected schema</b><small>The database this page is actually reading</small></span>
      <span class="badge safe"><?= dashEscape($o['schema']) ?></span></div>
  </div>
</div>

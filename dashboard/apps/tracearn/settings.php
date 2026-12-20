<?php
/**
 * Settings — spec §42, §43.
 *
 * Every configured value in one place, READ ONLY, with the page that owns each
 * one. It is deliberately not a second editor: two places that write the same
 * key is how a value ends up different from what an operator thinks they set,
 * and the owning pages already show each number next to the thing it affects.
 *
 * What this page is for is the question nobody can answer during an incident —
 * "what is this install actually configured to do right now" — plus the audit
 * trail of who last changed something.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Settings</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$all      = \Tracearn\Settings::all();
$defaults = \Tracearn\Settings::defaults();
$stored   = [];
foreach (\Tracearn\DB::all('SELECT setting_key, updated_at FROM tr_settings') as $r) {
    $stored[(string) $r['setting_key']] = (string) $r['updated_at'];
}

/** Which page owns each key, so an operator knows where to change it. */
$owner = static function (string $k): array {
    foreach ([
        'Rewards'        => ['points_per_peso','cash_points_rate','daily_points_cap','route_meter_target','route_meter_reward','route_xp','daily_routes_target','daily_xp','weekly_','journey_','referral_','ascension_routes','minimum_redeem_points','withdraw_fee_percent','ranking_points'],
        'Routes'         => ['route_width','route_min_ms','route_complexity','route_modes','grade_'],
        'Ads'            => ['ad_','inapp_','monetag_'],
        'Daily & Season' => ['season_enabled','rank_enabled','team_','long_season_'],
        'Content'        => ['accent','secondary_accent','announcement'],
        'Economy'        => ['estimated_daily_revenue','simulator_dau','safe_liability_php'],
    ] as $page => $prefixes) {
        foreach ($prefixes as $p) {
            if ($k === $p || str_starts_with($k, $p)) return [$page, strtolower(str_replace([' & ', ' '], ['-', '-'], $page))];
        }
    }
    return ['—', ''];
};

$changed = 0;
foreach ($all as $k => $v) {
    if (json_encode($v) !== json_encode($defaults[$k] ?? null)) $changed++;
}
$logs = \Tracearn\DB::all("SELECT admin, action, created_at FROM tr_admin_logs ORDER BY id DESC LIMIT 12");
?>
<div class="module-head">
  <div><h2>Settings</h2><p>Every configured value, and the page that owns it. Read only on purpose.</p></div>
  <span class="badge <?= $changed ? 'watch' : 'safe' ?>"><?= $changed ?> CHANGED FROM DEFAULT</span>
</div>

<div class="metric-grid">
  <div class="metric"><span>Keys</span><strong><?= count($all) ?></strong><small>every configurable value</small></div>
  <div class="metric"><span>Stored rows</span><strong><?= count($stored) ?></strong><small>the rest use their default</small></div>
  <div class="metric"><span>Changed</span><strong><?= $changed ?></strong><small>differ from the shipped default</small></div>
  <div class="metric"><span>Audit entries</span><strong><?= number_format((int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_admin_logs')['c'] ?? 0)) ?></strong><small>&sect;73</small></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Configuration</h3>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Key</th><th>Value</th><th>Default</th><th>Owner</th><th>Changed</th></tr></thead>
      <tbody>
      <?php foreach ($all as $k => $v):
          $def = $defaults[$k] ?? null;
          $isDefault = json_encode($v) === json_encode($def);
          [$page, $slug] = $owner((string) $k);
          $show = is_array($v) ? implode(', ', array_map('strval', array_slice($v, 0, 6))) . (count($v) > 6 ? '…' : '') : (string) $v;
          $showDef = is_array($def) ? implode(', ', array_map('strval', array_slice($def, 0, 4))) . (count($def) > 4 ? '…' : '') : (string) $def;
      ?>
        <tr>
          <td><b><?= dashEscape((string) $k) ?></b></td>
          <td><?= dashEscape($show === '' ? '(empty)' : $show) ?></td>
          <td><small style="color:var(--muted)"><?= dashEscape($showDef === '' ? '(empty)' : $showDef) ?></small></td>
          <td><?php if ($slug): ?><a href="?page=tracearn-<?= dashEscape($slug) ?>"><?= dashEscape($page) ?></a><?php else: ?><small>—</small><?php endif; ?></td>
          <td><span class="badge <?= $isDefault ? '' : 'watch' ?>"><?= $isDefault ? 'default' : 'changed' ?></span>
              <?php if (isset($stored[$k])): ?><br><small><?= dashEscape($stored[$k]) ?></small><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Recent operator changes</h3>
  <?php if (!$logs): ?>
    <p style="font-size:11.5px;color:var(--muted);margin:0">Nothing logged yet.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data"><thead><tr><th>Admin</th><th>Action</th><th>When</th></tr></thead><tbody>
    <?php foreach ($logs as $l): ?>
      <tr><td><b><?= dashEscape((string) $l['admin']) ?></b></td>
          <td><?= dashEscape((string) $l['action']) ?></td>
          <td><small><?= dashEscape((string) $l['created_at']) ?></small></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
  <?php endif; ?>
</div>

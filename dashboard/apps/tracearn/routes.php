<?php
/**
 * Route manager — spec §47.
 *
 * Generation settings, plus the batch test the spec asks for: run N seeded
 * routes and check solvability, bounds, seed uniqueness and determinism.
 * Determinism is the one that matters most — a duel is only fair if the same
 * seed produces the same route for both players.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Routes</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$s     = \Tracearn\Settings::all();
$modes = require dirname(__DIR__, 3) . '/tracearn/config/content.php';
$db    = TracearnAdminService::db();
$byType = $db->query("SELECT route_type t, COUNT(*) c FROM tr_route_runs GROUP BY route_type ORDER BY c DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="module-head">
  <div><h2>Route manager</h2><p>Generation shape, unlock requirements, and a batch generator test.</p></div>
  <span class="badge safe"><?= count($modes) ?> TYPES</span>
</div>

<div class="panel">
  <h3>Generation</h3>
  <div class="setting-list">
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Complexity</b><small>Base node count before difficulty scaling</small></span>
      <input type="number" data-tr-setting="route_complexity" value="<?= (int) $s['route_complexity'] ?>" min="2" max="12" style="width:110px;text-align:right"></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Corridor width</b><small>The tolerance validation measures against — 0.025 to 0.12</small></span>
      <input type="number" step="0.005" data-tr-setting="route_width" value="<?= (float) $s['route_width'] ?>" min="0.025" max="0.12" style="width:110px;text-align:right"></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Minimum time (ms)</b><small>A trace faster than this is rejected as impossible</small></span>
      <input type="number" data-tr-setting="route_min_ms" value="<?= (int) $s['route_min_ms'] ?>" min="500" max="60000" style="width:110px;text-align:right"></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>PERFECT at</b><small>Spec &sect;12 suggests 95. Accuracy is linear in the corridor here &mdash; dead-centre is 100, half a corridor off is ~50 &mdash; so 95 makes PERFECT nearly unreachable</small></span>
      <input type="number" data-tr-setting="grade_perfect" value="<?= (int) $s['grade_perfect'] ?>" min="1" max="100" style="width:110px;text-align:right"></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>GREAT at</b><small>Below this a valid trace grades CLEAR. Leaving the corridor is rejected outright either way</small></span>
      <input type="number" data-tr-setting="grade_great" value="<?= (int) $s['grade_great'] ?>" min="1" max="100" style="width:110px;text-align:right"></label>
  </div>
  <div style="margin-top:10px"><button class="btn primary" type="button" id="saveRoutes">Save generation settings</button></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Route types and unlocks</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    §28: locked types are shown to players with their requirement, never hidden. Untick to disable a type entirely.
  </p>
  <div class="setting-list">
    <?php foreach ($modes as $key => $req):
      $on = in_array($key, (array) $s['route_modes'], true);
      $used = 0; foreach ($byType as $b) if ($b['t'] === $key) $used = (int) $b['c']; ?>
      <label class="setting" style="display:flex;align-items:center;gap:10px">
        <span style="flex:1"><b><?= dashEscape(strtoupper($key)) ?></b>
          <small><?= number_format((int) $req['routes']) ?> routes · level <?= (int) $req['level'] ?>
            <?= $req['perfect'] ? '· ' . number_format((int) $req['perfect']) . ' perfect' : '' ?>
            · <?= number_format($used) ?> generated</small></span>
        <input type="checkbox" data-tr-mode="<?= dashEscape($key) ?>"<?= $on ? ' checked' : '' ?>></label>
    <?php endforeach ?>
  </div>
  <div style="margin-top:10px"><button class="btn" type="button" id="saveModes">Save enabled types</button></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Generator test</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 10px">
    Generates a batch and checks every route is well-formed, in bounds, and that one seed always
    produces one route. A failure here means duels and replay checks cannot be trusted.
  </p>
  <div style="display:flex;gap:8px;align-items:flex-end">
    <label style="flex:1;max-width:160px"><span>Routes to generate</span>
      <input type="number" id="testCount" value="100" min="1" max="500"></label>
    <button class="btn" type="button" id="runTest">Run test</button>
  </div>
  <div id="testOut" style="margin-top:10px;font-size:12px"></div>
</div>

<script>
document.getElementById('saveRoutes').onclick = () => WaizUX.run({
  button: document.getElementById('saveRoutes'),
  task: () => {
    const values = {};
    document.querySelectorAll('[data-tr-setting]').forEach(i => { values[i.dataset.trSetting] = Number(i.value); });
    return WaizUX.request('api/tracearn.php', { action: 'save_settings', values });
  },
  done: () => WaizUX.refresh(),
});

document.getElementById('saveModes').onclick = () => WaizUX.run({
  button: document.getElementById('saveModes'),
  task: () => {
    const route_modes = [...document.querySelectorAll('[data-tr-mode]')].filter(i => i.checked).map(i => i.dataset.trMode);
    return WaizUX.request('api/tracearn.php', { action: 'save_settings', values: { route_modes } });
  },
  done: () => WaizUX.refresh(),
});

document.getElementById('runTest').onclick = () => WaizUX.run({
  button: document.getElementById('runTest'),
  task: () => WaizUX.request('api/tracearn.php', {
    action: 'route_test', count: Number(document.getElementById('testCount').value || 100),
  }),
  done: res => {
    const r = res.result;
    const good = r.invalid === 0 && r.deterministic && r.unique_seeds === r.generated;
    document.getElementById('testOut').innerHTML =
      `<span class="badge ${good ? 'safe' : 'danger'}">${good ? 'PASS' : 'FAIL'}</span> &nbsp;
       <b>${r.generated}</b> generated ·
       <b>${r.invalid}</b> malformed or out of bounds ·
       <b>${r.unique_seeds}</b> unique seeds ·
       average length <b>${r.avg_length}</b> ·
       same seed &rarr; same route: <b>${r.deterministic ? 'yes' : 'NO'}</b>`;
  },
});
</script>

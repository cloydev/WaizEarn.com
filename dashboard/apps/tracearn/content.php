<?php
/**
 * Content — spec §48, §27, §51.
 *
 * Everything a player SEES that is not a number: the accent colours, the
 * announcement, and the Atlas regions.
 *
 * One rule is enforced here and cannot be configured away: §48 says financial
 * semantic colours stay fixed. Gold means money (§3), and letting an operator
 * repaint it would make the one visual promise the app makes to a player —
 * "gold is the real thing" — untrue.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Content</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$s = \Tracearn\Settings::all();
$regions = \Tracearn\DB::all('SELECT * FROM tr_atlas ORDER BY sort_order ASC, region_key ASC');
$claimed = [];
foreach (\Tracearn\DB::all('SELECT region, COUNT(*) c FROM tr_user_atlas WHERE unlocked=1 GROUP BY region') as $r) {
    $claimed[(string) $r['region']] = (int) $r['c'];
}
$ann = \Tracearn\DB::all('SELECT * FROM tr_announcements ORDER BY id DESC LIMIT 10');
?>
<div class="module-head">
  <div><h2>Content</h2><p>Colour, announcement and the Route Atlas. Nothing here can pay a player.</p></div>
  <span class="badge safe">GOLD IS FIXED</span>
</div>

<div class="panel">
  <h3>Appearance</h3>
  <div class="setting-list">
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Route accent</b><small>The primary trace colour</small></span>
      <input type="color" data-tr-text="accent" value="<?= dashEscape((string) $s['accent']) ?>" style="width:64px;height:34px;padding:2px"></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Secondary accent</b><small>Near-edge warnings and the goal node</small></span>
      <input type="color" data-tr-text="secondary_accent" value="<?= dashEscape((string) $s['secondary_accent']) ?>" style="width:64px;height:34px;padding:2px"></label>
    <div class="setting"><span><b>Money colour</b><small>&sect;3 and &sect;48 &mdash; gold means money, and that is not configurable</small></span>
      <span class="badge" style="background:#F5C04A;color:#171821">#F5C04A LOCKED</span></div>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Announcement</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    &sect;51: one modal, once, then it lives in the Inbox. Campaigns for all four apps are created on
    <b>Company &rsaquo; Announcements</b>; this is the short in-app line only.
  </p>
  <label class="setting" style="display:block">
    <textarea data-tr-text="announcement" maxlength="300" rows="2"
      style="width:100%"><?= dashEscape((string) $s['announcement']) ?></textarea>
  </label>
  <?php if ($ann): ?>
    <div class="table-wrap" style="margin-top:10px">
      <table class="data"><thead><tr><th>Title</th><th>Starts</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($ann as $a): ?>
        <tr><td><b><?= dashEscape((string) $a['title']) ?></b></td>
            <td><small><?= dashEscape((string) ($a['starts_at'] ?? 'immediate')) ?></small></td>
            <td><span class="badge <?= (int) $a['enabled'] ? 'safe' : '' ?>"><?= (int) $a['enabled'] ? 'live' : 'off' ?></span></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    </div>
  <?php endif; ?>
  <div style="margin-top:10px"><button class="btn primary" type="button" id="saveContent">Save appearance</button></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Route Atlas</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    &sect;27: a collection, never another game, and never a financial condition. Changing a target
    does not take a completed set away &mdash; unlocked rows stay unlocked.
  </p>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Region</th><th>Label</th><th style="text-align:right">Routes</th><th>Reward</th><th style="text-align:right">Completed by</th></tr></thead>
      <tbody>
      <?php foreach ($regions as $r): $k = (string) $r['region_key']; ?>
        <tr>
          <td><b><?= dashEscape($k) ?></b></td>
          <td><input data-atlas="<?= dashEscape($k) ?>" data-field="label" value="<?= dashEscape((string) $r['label']) ?>" maxlength="40" style="width:120px"></td>
          <td style="text-align:right"><input type="number" data-atlas="<?= dashEscape($k) ?>" data-field="routes_needed" value="<?= (int) $r['routes_needed'] ?>" min="1" max="100000" style="width:90px;text-align:right"></td>
          <td><input data-atlas="<?= dashEscape($k) ?>" data-field="reward_label" value="<?= dashEscape((string) $r['reward_label']) ?>" maxlength="60" style="width:140px"></td>
          <td style="text-align:right"><?= number_format($claimed[$k] ?? 0) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div style="margin-top:10px"><button class="btn primary" type="button" id="saveAtlas">Save Atlas</button></div>
</div>

<script>
document.getElementById('saveContent').onclick = () => WaizUX.run({
  button: document.getElementById('saveContent'),
  task: () => {
    const values = {};
    document.querySelectorAll('[data-tr-text]').forEach(i => { values[i.dataset.trText] = i.value; });
    return WaizUX.request('api/tracearn.php', { action: 'save_settings', values });
  },
  done: () => WaizUX.refresh(),
});

document.getElementById('saveAtlas').onclick = () => WaizUX.run({
  button: document.getElementById('saveAtlas'),
  confirm: { title: 'Save Atlas regions?', body: 'Players keep every set they have already completed. The change is logged.' },
  task: () => {
    const rows = {};
    document.querySelectorAll('[data-atlas]').forEach(i => {
      const k = i.dataset.atlas;
      rows[k] = rows[k] || {};
      rows[k][i.dataset.field] = i.type === 'number' ? Number(i.value) : i.value;
    });
    return WaizUX.request('api/tracearn.php', { action: 'save_atlas', regions: rows });
  },
  done: () => WaizUX.refresh(),
});
</script>

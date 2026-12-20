<?php
/**
 * Trace Rooms — Tracearn's paid weekly ranking (2026-09-25, RoomService).
 *
 * One card per room. Each card's form saves ONLY that room, so editing Summit
 * can never overwrite a change someone made to Crown a minute ago. The weekly
 * ceiling is the sum of every podium, printed before the week starts; the
 * rooms settle themselves on the first request after Monday, and the button
 * here settles a week by hand — twice is safe, nobody is paid twice.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Rooms</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

\Tracearn\SchemaService::ensure();
\Tracearn\RoomService::settleDue();

$week    = \Tracearn\DB::week();
$prev    = (new DateTimeImmutable($week, new DateTimeZone('Asia/Manila')))->modify('-7 days')->format('Y-m-d');
$rooms   = \Tracearn\RoomService::rooms(true);
$liab    = \Tracearn\RoomService::maxLiability();
$perPeso = max(1, (int) \Tracearn\Settings::get('points_per_peso'));
$cashRate = max(1, (int) \Tracearn\Settings::get('cash_points_rate'));
$rates   = \Tracearn\RoomService::rates();
$enabled = \Tracearn\RoomService::enabled();
$members = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_room_entries WHERE week=?', [$week])['c'] ?? 0);
$settlement = \Tracearn\DB::one('SELECT * FROM tr_room_settlements WHERE week=?', [$prev]);
$winners = \Tracearn\DB::all('SELECT w.*, r.name, u.username FROM tr_room_winners w JOIN tr_rooms r ON r.id=w.room_id JOIN tr_users u ON u.id=w.user_id WHERE w.week=? ORDER BY r.sort_order, w.place', [$prev]);
$canEdit = function_exists('isMainAdmin') && isMainAdmin();
?>
<style>
.rm-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:12px}
.rm-card{border:1px solid rgba(155,167,177,.28);border-radius:14px;padding:12px}
.rm-card h3{display:flex;align-items:center;gap:8px;margin:0 0 8px;font-size:15px}
.rm-dot{width:12px;height:12px;border-radius:4px;display:inline-block}
.rm-dot.teal{background:#16C7C9}.rm-dot.gold{background:#E0A21A}.rm-dot.violet{background:#7dcfb8}.rm-dot.ink{background:#1a1c1f}.rm-dot.coral{background:#EE6262}.rm-dot.sky{background:#3A8DF0}
.rm-top{list-style:none;margin:0 0 8px;padding:0;font-size:12px;display:grid;gap:3px}
.rm-top li{display:flex;justify-content:space-between;gap:6px;padding:4px 8px;border-radius:8px;background:rgba(155,167,177,.1)}
.rm-form{display:grid;grid-template-columns:repeat(3,1fr);gap:6px}
.rm-form label{margin:0;font-size:11px}
.rm-form label.wide{grid-column:span 3}
.rm-form input,.rm-form select{width:100%}
.rm-cost{font-size:11px;opacity:.75;margin:6px 0}
.rm-keys{display:flex;flex-wrap:wrap;gap:8px;align-items:end}
.rm-keys label{margin:0}
</style>

<div class="module-head">
  <div><h2>Trace Rooms</h2><p>Keys from the week's routes open a room's door. Inside, keys collected after entry are the room score. Every room pays its top 3 when the week closes.</p></div>
  <span class="badge <?= $enabled ? 'safe' : 'watch' ?>"><?= $enabled ? 'ROOMS ARE THE PAID RANKING' : 'ROOMS OFF' ?></span>
</div>

<div class="metric-grid">
  <div class="metric"><span>This week</span><strong><?= dashEscape($week) ?></strong><small><?= number_format($members) ?> players inside a room</small></div>
  <div class="metric"><span>Max weekly liability</span><strong><?= number_format($liab['points']) ?> TP</strong><small>₱<?= number_format($liab['points'] / $perPeso, 2) ?> + <?= number_format($liab['cash'], 2) ?> TC (₱<?= number_format($liab['cash'] * $cashRate / $perPeso, 2) ?>)</small></div>
  <div class="metric"><span>Last week</span><strong><?= $settlement ? 'SETTLED' : 'OPEN' ?></strong><small><?= $settlement ? (int) $settlement['winners'] . ' winners · ' . number_format((int) $settlement['points']) . ' TP' : 'settles on the first request after Monday' ?></small></div>
  <div class="metric"><span>Keys</span><strong>+<?= $rates['route'] ?> · +<?= $rates['perfect'] ?> · +<?= $rates['claim'] ?></strong><small>per route · perfect · meter claim</small></div>
</div>

<section class="panel" style="margin:12px 0">
  <div class="section-title"><div><h3>Switch &amp; key values</h3><p>With Rooms on, the flat Players board stays visible and pays nothing — one prize table per week.</p></div></div>
  <form class="rm-keys" data-tr-settings>
    <label class="ad-switch"><input type="checkbox" name="rooms_enabled" value="1" <?= $enabled ? 'checked' : '' ?>><span>Rooms on</span></label>
    <label><span>Key / route</span><input type="number" min="0" max="100" name="room_key_route" value="<?= $rates['route'] ?>"></label>
    <label><span>Key / perfect</span><input type="number" min="0" max="100" name="room_key_perfect" value="<?= $rates['perfect'] ?>"></label>
    <label><span>Key / meter claim</span><input type="number" min="0" max="100" name="room_key_claim" value="<?= $rates['claim'] ?>"></label>
    <?php if ($canEdit): ?><button class="button primary" type="submit">Save</button><?php endif ?>
    <p class="form-message"></p>
  </form>
</section>

<div class="rm-grid">
<?php foreach ($rooms as $r):
  $top = \Tracearn\RoomService::standings($r['id'], $week, 3);
  $count = \Tracearn\RoomService::members($r['id'], $week);
  $podium = array_sum($r['prize_points']); ?>
  <article class="rm-card">
    <h3><span class="rm-dot <?= dashEscape($r['tone']) ?>"></span><?= dashEscape($r['name']) ?>
      <span class="badge <?= $r['enabled'] ? 'safe' : 'watch' ?>" style="margin-left:auto"><?= $r['enabled'] ? number_format($count) . ' INSIDE' : 'CLOSED' ?></span></h3>
    <ol class="rm-top">
      <?php if (!$top): ?><li><span style="opacity:.6">Nobody inside yet</span></li><?php endif ?>
      <?php foreach ($top as $t): ?><li><span>#<?= $t['place'] ?> <?= dashEscape($t['username']) ?></span><b><?= number_format($t['score']) ?> keys</b></li><?php endforeach ?>
    </ol>
    <p class="rm-cost">Podium: <?= number_format($podium) ?> TP (₱<?= number_format($podium / $perPeso, 2) ?>)<?= array_sum($r['prize_cash']) > 0 ? ' + ' . number_format(array_sum($r['prize_cash']), 2) . ' TC' : '' ?> · paid from <?= number_format($r['min_score']) ?> keys inside</p>
    <form class="rm-form" data-room="<?= (int) $r['id'] ?>">
      <label class="wide"><span>Name</span><input name="name" maxlength="40" value="<?= dashEscape($r['name']) ?>"></label>
      <label><span>Door (keys)</span><input type="number" min="0" name="entry_keys" value="<?= $r['entry_keys'] ?>"></label>
      <label><span>Min level</span><input type="number" min="1" name="min_level" value="<?= $r['min_level'] ?>"></label>
      <label><span>Min score paid</span><input type="number" min="1" name="min_score" value="<?= $r['min_score'] ?>"></label>
      <label><span>Qualified friends</span><input type="number" min="0" name="min_invites" value="<?= $r['min_invites'] ?>"></label>
      <label><span>New this week</span><input type="number" min="0" name="min_week_invites" value="<?= $r['min_week_invites'] ?>"></label>
      <label><span>Streak days</span><input type="number" min="0" name="min_streak" value="<?= $r['min_streak'] ?>"></label>
      <?php for ($i = 0; $i < 3; $i++): ?>
      <label><span>#<?= $i + 1 ?> TP</span><input type="number" min="0" name="prize_points[]" value="<?= $r['prize_points'][$i] ?>"></label>
      <?php endfor ?>
      <?php for ($i = 0; $i < 3; $i++): ?>
      <label><span>#<?= $i + 1 ?> TC</span><input type="number" min="0" step="0.01" name="prize_cash[]" value="<?= $r['prize_cash'][$i] ?>"></label>
      <?php endfor ?>
      <label><span>Order</span><input type="number" min="0" name="sort_order" value="<?= $r['sort_order'] ?>"></label>
      <label><span>Colour</span><select name="tone"><?php foreach (['teal', 'gold', 'violet', 'ink', 'coral', 'sky'] as $tone): ?><option value="<?= $tone ?>" <?= $tone === $r['tone'] ? 'selected' : '' ?>><?= ucfirst($tone) ?></option><?php endforeach ?></select></label>
      <label class="ad-switch"><input type="checkbox" name="enabled" value="1" <?= $r['enabled'] ? 'checked' : '' ?>><span>Open</span></label>
      <?php if ($canEdit): ?><button class="button primary" type="submit" style="grid-column:span 3">Save <?= dashEscape($r['name']) ?></button><?php endif ?>
      <p class="form-message" style="grid-column:span 3"></p>
    </form>
  </article>
<?php endforeach ?>
</div>

<section class="panel" style="margin-top:12px">
  <div class="section-title"><div><h3>Last week's podiums (<?= dashEscape($prev) ?>)</h3><p>Settled automatically; the button re-runs it safely.</p></div>
    <?php if ($canEdit): ?><button class="button" type="button" id="roomsSettle" data-week="<?= dashEscape($prev) ?>">Settle <?= dashEscape($prev) ?></button><?php endif ?></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Room</th><th>#</th><th>Player</th><th>Keys</th><th>TP</th><th>TC</th><th>Paid</th></tr></thead>
    <tbody>
    <?php if (!$winners): ?><tr><td colspan="7" style="text-align:center;color:var(--muted);padding:18px">No podium recorded.</td></tr><?php endif ?>
    <?php foreach ($winners as $w): ?>
      <tr><td><?= dashEscape($w['name']) ?></td><td><?= (int) $w['place'] ?></td><td><?= dashEscape($w['username']) ?></td>
        <td><?= number_format((int) $w['score']) ?></td><td><?= number_format((int) $w['points']) ?></td><td><?= number_format((float) $w['cash'], 2) ?></td>
        <td><?= (int) $w['paid'] ? '✓' : '—' ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
</section>

<script>
(() => {
  const csrf = <?= json_encode(dashCsrfToken()) ?>;
  const post = (body) => WaizUX.request('api/tracearn.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...body, csrf_token: csrf }) });
  const say = (form, out) => { const m = form.querySelector('.form-message'); if (!m) return; m.className = 'form-message ' + (out.ok ? 'success' : 'error'); m.textContent = out.ok ? (out.result.message || 'Saved.') : (out.error?.message || 'Could not save.'); };
  document.querySelectorAll('.rm-form[data-room]').forEach(form => form.addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(form);
    const room = { name: fd.get('name'), entry_keys: fd.get('entry_keys'), min_level: fd.get('min_level'), min_score: fd.get('min_score'),
      min_invites: fd.get('min_invites'), min_week_invites: fd.get('min_week_invites'), min_streak: fd.get('min_streak'),
      prize_points: fd.getAll('prize_points[]'), prize_cash: fd.getAll('prize_cash[]'), sort_order: fd.get('sort_order'), tone: fd.get('tone'), enabled: fd.has('enabled') ? 1 : 0 };
    const out = await WaizUX.run({ trigger: e.submitter, label: 'Saving', done: 'Room saved', fail: 'Could not save the room', task: () => post({ action: 'room_save', id: Number(form.dataset.room), room }) });
    say(form, out);
  }));
  const keys = document.querySelector('[data-tr-settings]');
  if (keys) keys.addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(keys);
    const values = { rooms_enabled: fd.has('rooms_enabled') ? 1 : 0, room_key_route: fd.get('room_key_route'), room_key_perfect: fd.get('room_key_perfect'), room_key_claim: fd.get('room_key_claim') };
    say(keys, await WaizUX.run({ trigger: e.submitter, label: 'Saving', done: 'Saved', fail: 'Could not save', task: () => post({ action: 'save_settings', values }) }));
  });
  const settle = document.getElementById('roomsSettle');
  if (settle) settle.onclick = () => WaizUX.run({ trigger: settle, label: 'Settling', done: 'Week settled', fail: 'Could not settle',
    task: () => post({ action: 'rooms_settle', week: settle.dataset.week }) }).then(out => { if (out.ok) setTimeout(() => location.reload(), 600); });
})();
</script>

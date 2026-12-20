<?php
declare(strict_types=1);
/** Included only when the local Pald Earn demo database is ready. */
?>
<section class="panel" id="dcPaldLevel">
  <div class="section-title">
    <div><h3>Pald Earn demo level</h3><p>Set any level from 1–50 to test badges and unlocks. Room Ranking opens at Level <span id="dclRequired">10</span>. Changes apply to the selected local player.</p></div>
    <span class="badge watch">LOCAL</span>
  </div>
  <form id="dclForm" class="dcl-form">
    <label>Player<input id="dclAs" maxlength="40" autocomplete="off" placeholder="Demo player (blank) · #id · Telegram ID · username"></label>
    <label>Level<select id="dclLevel">
      <?php foreach (range(1, 50) as $level): ?>
        <option value="<?=$level?>" <?=$level === 10 ? 'selected' : ''?>>Level <?=$level?></option>
      <?php endforeach ?>
    </select></label>
    <div class="dcl-actions">
      <button class="button primary" id="dclSave" type="submit">Set level</button>
      <a class="button" id="dclOpen" href="../paldearn/?demo=1#rooms" target="_blank" rel="noopener">Open Room Ranking ↗</a>
    </div>
    <p id="dclStatus" role="status" aria-live="polite">Loading local player…</p>
  </form>
</section>
<style>
.dcl-form{display:grid;gap:12px;max-width:560px}
.dcl-form label{display:grid;gap:5px;font-size:12px;font-weight:700;color:var(--muted)}
.dcl-form input,.dcl-form select{width:100%;padding:9px 11px;border:1px solid rgba(137,166,207,.2);border-radius:10px;background:#0d1726;color:#e8eefb;font-size:13px}
.dcl-actions{display:flex;flex-wrap:wrap;gap:8px}
#dclStatus{font-size:12px;color:var(--muted)}
</style>
<script>
(() => {
  const csrf = <?=json_encode(dashCsrfToken())?>;
  const $ = id => document.getElementById(id);
  const player = $('dclAs'), level = $('dclLevel'), save = $('dclSave'), status = $('dclStatus');
  let sequence = 0, saving = false;
  function link() {
    const as = player.value.trim();
    $('dclOpen').href = '../paldearn/?demo=1&demo_as=' + encodeURIComponent(as || 'off') + '#rooms';
  }
  async function call(write = false) {
    if (saving) return;
    const seq = ++sequence;
    if (write) { saving = true; save.disabled = true; player.disabled = true; level.disabled = true; }
    status.textContent = write ? 'Setting level…' : 'Loading local player…';
    const input = {action: 'demo_level', as: player.value.trim(), csrf_token: csrf};
    if (write) input.level = Number(level.value);
    try {
      const response = await fetch('api/paldearn.php', {
        method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json'}, body: JSON.stringify(input)
      });
      const result = await response.json();
      if (seq !== sequence) return;
      if (!result.success) throw new Error(result.message || 'Could not load this player.');
      const data = result.data, p = data.player;
      $('dclRequired').textContent = data.min_level;
      // Keep the chosen target level when inspecting a player; a successful save confirms it.
      status.textContent = `${p.name} · #${p.id} · Current level ${p.level}. ` +
        (Number(p.level) >= data.min_level ? 'Room Ranking unlocked.' : `Reach Level ${data.min_level} to unlock Room Ranking.`);
      if (write && window.WaizUX) WaizUX.toast(data.message);
    } catch (error) {
      if (seq === sequence) status.textContent = error.message;
    } finally {
      if (write) { saving = false; save.disabled = false; player.disabled = false; level.disabled = false; }
    }
  }
  $('dclForm').addEventListener('submit', event => { event.preventDefault(); call(true); });
  player.addEventListener('input', () => { ++sequence; link(); status.textContent = 'Player changed — set a level or finish entering the player to check it.'; });
  player.addEventListener('change', () => call());
  link(); call();
})();
</script>

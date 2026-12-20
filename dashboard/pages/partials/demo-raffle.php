<?php
declare(strict_types=1);
/**
 * Pald Raffle rehearsal — the weekly live draw on demand, for one local player.
 *
 * Same steps as the in-app Demo tools (paldearn DemoService::raffleStep): open the
 * raffle, finish the player's weekly goals and join, start the live draw in 30
 * seconds, reset this week, close it again. The server side is hard-gated to a
 * local address AND a local database (IdentityService::demoAllowed), and the bot
 * never sends from localhost, so nothing here reaches Telegram or live players.
 *
 * Included by pages/demo-center.php when the Pald Earn demo is ready.
 */
?>
<section class="panel dcr" id="dcRaffle">
  <div class="section-title">
    <div><h3><span class="dcr-ticket" aria-hidden="true">🎟</span> Pald Raffle rehearsal</h3>
      <p>Rehearse the Sunday 7:30 PM live draw: open it, make a player eligible, and the live room starts in 30 seconds. Local database only — no Telegram messages are sent from this computer.</p></div>
    <span class="badge watch" id="dcrBadge">LOCAL</span>
  </div>

  <div class="dcr-chips" id="dcrChips" aria-live="polite"><span class="dcr-chip">Loading…</span></div>

  <label class="dcr-player">Player
    <input id="dcrAs" maxlength="40" autocomplete="off" placeholder="Demo player (blank) · #id · Telegram ID · username">
  </label>

  <div class="dcr-steps">
    <button type="button" class="dcr-step" data-step="enable"><b>1</b><span>Open raffle<small>Button + page appear in the app</small></span></button>
    <button type="button" class="dcr-step" data-step="ready"><b>2</b><span>Make eligible + join<small>Weekly goals done · free entry</small></span></button>
    <button type="button" class="dcr-step hot" data-step="live"><b>3</b><span>Start live draw in 30 s<small>Admin-sponsored prizes · local players entered</small></span></button>
    <a class="dcr-step open" id="dcrOpen" href="../paldearn/?demo=1#raffle" target="_blank" rel="noopener"><b>4</b><span>Open raffle page ↗<small>Joined players are pulled into the live room</small></span></a>
  </div>
  <div class="dcr-foot">
    <button type="button" class="dcr-mini" data-step="reset">Reset this week</button>
    <button type="button" class="dcr-mini warn" data-step="close">Close raffle</button>
    <span class="dcr-msg" id="dcrMsg"></span>
  </div>
</section>

<style>
.dcr .section-title h3{display:flex;align-items:center;gap:8px}
.dcr-ticket{display:inline-grid;place-items:center;width:30px;height:30px;border-radius:9px;background:linear-gradient(135deg,#ffe7a0,#f7c54e 55%,#e08a1e);font-size:16px;box-shadow:0 0 18px rgba(247,197,78,.35)}
.dcr-chips{display:flex;flex-wrap:wrap;gap:7px;margin:2px 0 14px}
.dcr-chip{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:999px;border:1px solid rgba(137,166,207,.2);background:#101b2d;color:#e8eefb;font-size:11.5px;font-weight:700}
.dcr-chip small{color:#74839b;font-weight:800;font-size:9.5px;letter-spacing:.05em;text-transform:uppercase}
.dcr-chip.on{border-color:rgba(67,214,158,.45);background:rgba(67,214,158,.1)}
.dcr-chip.off{border-color:rgba(238,178,34,.4);background:rgba(238,178,34,.08)}
.dcr-chip.live{border-color:rgba(255,92,122,.55);background:rgba(255,92,122,.12);animation:dcrPulse 1.4s ease-in-out infinite}
@keyframes dcrPulse{50%{box-shadow:0 0 0 4px rgba(255,92,122,.12)}}
.dcr-player{display:grid;gap:5px;max-width:420px;margin-bottom:12px;font-size:11.5px;font-weight:700;color:var(--muted)}
.dcr-player input{width:100%;padding:9px 11px;border:1px solid rgba(137,166,207,.2);border-radius:10px;background:#0d1726;color:#e8eefb;font-size:13px}
.dcr-steps{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:9px}
.dcr-step{display:flex;align-items:center;gap:10px;padding:11px 12px;border:1px solid rgba(137,166,207,.2);border-radius:13px;background:#0f1a2b;color:#e8eefb;text-align:left;text-decoration:none;font:inherit;cursor:pointer;transition:border-color .15s,transform .15s}
.dcr-step:hover{border-color:rgba(68,140,255,.55);transform:translateY(-1px)}
.dcr-step:disabled{opacity:.5;cursor:progress;transform:none}
.dcr-step b{display:grid;place-items:center;flex:none;width:26px;height:26px;border-radius:50%;background:rgba(68,140,255,.16);color:#9cc2ff;font-size:12px}
.dcr-step span{display:grid;gap:2px;font-size:12.5px;font-weight:800}
.dcr-step small{color:#8193ad;font-size:10.5px;font-weight:600}
.dcr-step.hot b{background:rgba(255,92,122,.18);color:#ff9fb1}
.dcr-step.open b{background:rgba(67,214,158,.16);color:#7fe6bd}
.dcr-step.done b{background:#43d69e;color:#062016}
.dcr-foot{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:12px}
.dcr-mini{padding:6px 12px;border:1px solid rgba(137,166,207,.22);border-radius:999px;background:transparent;color:#9db0cb;font-size:11.5px;font-weight:700;cursor:pointer}
.dcr-mini:hover{border-color:rgba(68,140,255,.5);color:#cfe0f7}
.dcr-mini.warn:hover{border-color:rgba(255,92,122,.5);color:#ffb3c1}
.dcr-msg{font-size:12px;font-weight:700;color:#9db0cb}
.dcr-msg.ok{color:#7fe6bd}.dcr-msg.bad{color:#ff9fb1}
.badge.dcr-live{background:rgba(255,92,122,.16);color:#ff9fb1;border-color:rgba(255,92,122,.45)}
</style>

<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const $ = id => document.getElementById(id);
  const chips = $('dcrChips'), msg = $('dcrMsg'), as = $('dcrAs'), open = $('dcrOpen'), badge = $('dcrBadge');
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const manila = (iso, opts) => new Intl.DateTimeFormat(undefined, { timeZone: 'Asia/Manila', ...opts }).format(new Date(iso));
  const DAYS = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  let last = null, busy = false, poll = 0, tick = 0;

  const link = () => {
    const v = as.value.trim();
    open.href = '../paldearn/?demo=1' + (v ? '&demo_as=' + encodeURIComponent(v) : '') + '#raffle';
  };
  const chip = (label, value, cls = '') => `<span class="dcr-chip ${cls}"><small>${esc(label)}</small>${value}</span>`;
  const left = iso => { const s = Math.max(0, Math.round((Date.parse(iso) - Date.now()) / 1000)); return s >= 3600 ? '' : `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`; };

  function paint(d) {
    last = d; const c = d.config || {}, r = d.raffle || {}, p = d.player || {};
    const now = Date.now(), lobby = r.lobby_at ? Date.parse(r.lobby_at) : 0, draw = r.draw_at ? Date.parse(r.draw_at) : 0;
    const live = c.enabled && ['open', 'locked'].includes(r.status) && now >= lobby && now < draw + 90000;
    const soon = c.enabled && r.status === 'open' && lobby > now && lobby - now < 3600e3;
    let html = chip('Raffle', c.enabled ? 'Open' : 'Closed', c.enabled ? 'on' : 'off');
    html += chip('Schedule', `${DAYS[c.weekday] || 'Sun'} ${esc(c.time || '19:00')} Manila · ${+c.winners || 3} × ${+c.prize_blue || 200} Blue`);
    if (c.enabled && r.enabled !== false && r.status) {
      html += chip('This week', live ? '● LIVE' : esc(r.status), live ? 'live' : '');
      if (soon) html += chip('Live room in', `<span data-left="${esc(r.lobby_at)}">${left(r.lobby_at)}</span>`, 'live');
      else if (r.draw_at && !live && r.status !== 'done') html += chip('Live draw', esc(manila(r.draw_at, { weekday: 'short', hour: 'numeric', minute: '2-digit' })));
      html += chip('Entries', String(+r.entries || 0));
      html += chip('Prizes funded', `${+r.funded_prizes || 0}/${+r.winners || 0}`, (+r.funded_prizes || 0) >= (+r.winners || 0) ? 'on' : 'off');
      if (r.winners_revealed && r.winners_revealed.length) html += chip('Winners', esc(r.winners_revealed.map(w => '#' + w.no).join(' · ')), 'on');
      html += chip('Player', `${esc(p.name || 'Player')} #${+p.id || 0} · ${r.joined ? 'joined #' + (+r.entry_no) : (r.eligible ? 'eligible' : 'goals ' + (+(r.weekly && r.weekly.done) || 0) + '/5')}`, r.joined ? 'on' : '');
    }
    chips.innerHTML = html;
    badge.textContent = live ? 'LIVE' : c.enabled ? 'OPEN' : 'CLOSED';
    badge.className = 'badge ' + (live ? 'watch dcr-live' : c.enabled ? 'safe' : 'watch');
    document.querySelectorAll('.dcr-step[data-step]').forEach(b => {
      const s = b.dataset.step;
      b.classList.toggle('done', (s === 'enable' && c.enabled) || (s === 'ready' && !!r.joined) || (s === 'live' && (live || soon)));
    });
    // Poll faster while the room is about to open or live, so the chips follow the draw.
    clearTimeout(poll); poll = setTimeout(() => call('status', true), live || soon ? 5000 : 30000);
  }

  async function call(step, quiet = false) {
    if (busy && !quiet) return; if (!quiet) { busy = true; msg.className = 'dcr-msg'; msg.textContent = 'Working…'; document.querySelectorAll('.dcr-step,.dcr-mini').forEach(b => b.disabled = true); }
    try {
      const r = await fetch('api/paldearn.php', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ action: 'demo_raffle', step, as: as.value.trim(), csrf_token: CSRF }) });
      const j = await r.json().catch(() => ({ success: false, message: 'HTTP ' + r.status }));
      if (!j.success) throw new Error(j.message || 'Failed.');
      paint(j.data);
      if (!quiet) { msg.className = 'dcr-msg ok'; msg.textContent = j.data.message || 'Updated.'; if (window.WaizUX && j.data.message) WaizUX.toast(j.data.message); }
    } catch (e) {
      if (!quiet) { msg.className = 'dcr-msg bad'; msg.textContent = e.message; }
    } finally {
      if (!quiet) { busy = false; document.querySelectorAll('.dcr-step,.dcr-mini').forEach(b => b.disabled = false); }
    }
  }

  document.querySelectorAll('#dcRaffle [data-step]').forEach(b => b.addEventListener('click', () => call(b.dataset.step)));
  as.addEventListener('input', link);
  as.addEventListener('change', () => call('status', true));
  clearInterval(tick); tick = setInterval(() => document.querySelectorAll('#dcRaffle [data-left]').forEach(el => { el.textContent = left(el.dataset.left); }), 1000);
  link(); call('status', true);
})();
</script>

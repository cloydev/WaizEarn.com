<?php
declare(strict_types=1);
/**
 * Demo balances — every app with a wallet (Learnify, PaldEarn, Hearnify, Tracearn, Promoters) in one tool.
 *
 * Every option comes from DemoBalanceService's registry, so the Balance list
 * can only ever offer a type the chosen app really has. That is the fix for a
 * fixed two-item dropdown that offered "Waiz Cash (Learnify only)" while
 * PaldEarn was selected, and that had no Hearnify entry at all even though
 * Hearnify owns three separate balances.
 *
 * Players load over AJAX per app instead of being pre-rendered for two of them,
 * which is also what lets the picker search past the first 25 accounts.
 *
 * Included by pages/demo-center.php.
 */
require_once dirname(__DIR__, 2) . '/services/DemoBalanceService.php';

$dbRegistry = DemoBalanceService::registry();
$dbCanEdit  = isMainAdmin();
?>
<section class="panel" id="dcBalances">
  <div class="section-title">
    <div><h3>Demo balances</h3>
      <p>Top a player up so a withdrawal can be tested end to end. Every change is an <b>add</b>, never a replace, and is written to the same ledger the app itself uses.</p></div>
    <span class="badge warn">TESTING</span>
  </div>

  <?php if (!$dbCanEdit): ?>
    <p class="wz-muted">Only the admin account can change balances.</p>
  <?php else: ?>
  <form class="dcb-form" id="dcForm" autocomplete="off">
    <div class="dcb-row">
      <label>App
        <select id="dcApp">
          <?php foreach ($dbRegistry as $slug => $app): ?>
            <option value="<?= dashEscape($slug) ?>"><?= dashEscape($app['label']) ?></option>
          <?php endforeach ?>
        </select>
      </label>
      <label>Balance
        <select id="dcKind"></select>
        <small class="wz-muted" id="dcKindNote"></small>
      </label>
    </div>

    <label>Player
      <input id="dcSearch" type="search" placeholder="Search by name or #id…" autocomplete="off">
      <select id="dcUser"></select>
    </label>

    <div class="dcb-balances" id="dcBalanceChips"></div>

    <label>Amount
      <input id="dcAmount" type="number" step="any" value="450000" placeholder="450000">
      <small class="wz-muted" id="dcAmountNote"></small>
    </label>

    <div class="dcb-quick" id="dcQuick"></div>
    <div class="dcb-preview" id="dcPreview" hidden></div>

    <footer><button class="button primary" type="submit">Apply to player</button></footer>
  </form>
  <?php endif ?>
</section>

<style>
/* Minimal on purpose: this is a testing tool, and every extra control is one
   more chance to point it at the wrong account. */
.dcb-form{display:grid;gap:13px;max-width:560px}
.dcb-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.dcb-form label{display:grid;gap:5px;font-size:11.5px;font-weight:700;color:var(--muted)}
.dcb-form select,.dcb-form input{width:100%;padding:9px 11px;border:1px solid rgba(137,166,207,.2);
  border-radius:10px;background:#0d1726;color:#e8eefb;font-size:13px}
.dcb-form small{font-weight:600;line-height:1.5}
/* The player's CURRENT balances, so you can see what you are about to change
   without decoding it from the option label. */
.dcb-balances{display:flex;flex-wrap:wrap;gap:7px}
.dcb-chip{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:999px;
  border:1px solid rgba(137,166,207,.2);background:#101b2d;font-size:11.5px;font-weight:700}
.dcb-chip small{color:#74839b;font-weight:800;font-size:9.5px;letter-spacing:.05em;text-transform:uppercase}
.dcb-chip b{font-variant-numeric:tabular-nums;color:#e8eefb}
.dcb-chip.is-active{border-color:rgba(68,140,255,.5);background:rgba(68,140,255,.1)}
.dcb-quick{display:flex;flex-wrap:wrap;gap:7px}
.dcb-quick button{padding:5px 11px;border:1px solid rgba(137,166,207,.22);border-radius:999px;
  background:transparent;color:#9db0cb;font-size:11px;font-weight:700;cursor:pointer}
.dcb-quick button:hover{border-color:rgba(68,140,255,.5);color:#cfe0f7}
/* The preview is the safety feature: it states the resulting balance BEFORE the
   write, so a mistyped zero is visible while it is still harmless. */
.dcb-preview{padding:10px 12px;border-radius:11px;border:1px solid rgba(68,140,255,.28);
  background:rgba(68,140,255,.08);font-size:12px;line-height:1.6;color:#e8eefb}
.dcb-preview b{font-variant-numeric:tabular-nums}
.dcb-preview.is-warn{border-color:rgba(238,178,34,.4);background:rgba(238,178,34,.09)}
.dcb-preview .dcb-min{display:block;margin-top:3px;color:#9db0cb;font-size:11px}
@media(max-width:640px){.dcb-row{grid-template-columns:1fr}}
</style>

<?php if ($dbCanEdit): ?>
<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const REG  = <?= json_encode($dbRegistry, JSON_UNESCAPED_UNICODE) ?>;

  const $ = id => document.getElementById(id);
  const appSel = $('dcApp'), kindSel = $('dcKind'), userSel = $('dcUser'),
        search = $('dcSearch'), amount = $('dcAmount'),
        chips = $('dcBalanceChips'), quick = $('dcQuick'), preview = $('dcPreview');

  let players = [];
  let loadSeq = 0;   // guards against an older search resolving after a newer one

  const def    = () => (REG[appSel.value] && REG[appSel.value].balances[kindSel.value]) || { dp: 0, label: '', min: 0, note: '' };
  const fmt    = (n, dp) => Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: dp, maximumFractionDigits: dp });
  const player = () => players.find(p => String(p.id) === String(userSel.value)) || null;
  const esc    = s => String(s == null ? '' : s).replace(/[&<>"']/g,
                    c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));

  /* The Balance list follows the App. This is the whole point: PaldEarn has one
     balance, Learnify two, Hearnify three. */
  function fillKinds() {
    const balances = (REG[appSel.value] && REG[appSel.value].balances) || {};
    const keep = kindSel.value;
    kindSel.innerHTML = Object.keys(balances)
      .map(k => `<option value="${esc(k)}">${esc(balances[k].label)}</option>`).join('');
    if (balances[keep]) kindSel.value = keep;   // keep the choice when it survives the app switch
    onKindChange();
  }

  function onKindChange() {
    const d = def();
    $('dcKindNote').textContent = d.note || '';
    $('dcAmountNote').textContent = d.min > 0
      ? `Negative removes. ${REG[appSel.value].label}'s withdrawal minimum is ${fmt(d.min, d.dp)} ${d.label}.`
      : 'Negative removes. This balance has no withdrawal minimum.';
    paintQuick(); paintChips(); paintPreview();
  }

  /* Quick amounts derived from the REAL minimum, not hardcoded — the usual job
     is "get this account to the payout bar". */
  function paintQuick() {
    const d = def(), p = player();
    const have = p ? Number(p.balances[kindSel.value] || 0) : 0;
    const rows = [];
    if (d.min > 0) {
      const gap = Math.max(0, d.min - have);
      if (gap > 0) rows.push(['Reach minimum', gap]);
      rows.push(['Minimum + 10%', Math.round(d.min * 1.1) - have]);
    }
    rows.push(['+1,000', 1000], ['+10,000', 10000]);
    if (p && have > 0) rows.push(['Clear to zero', -have]);

    quick.innerHTML = rows
      .filter(r => Number.isFinite(r[1]) && r[1] !== 0)
      .map(r => `<button type="button" data-amt="${r[1]}">${esc(r[0])}</button>`).join('');
    quick.querySelectorAll('[data-amt]').forEach(b =>
      b.onclick = () => { amount.value = b.dataset.amt; paintPreview(); });
  }

  function paintChips() {
    const p = player();
    if (!p) { chips.innerHTML = ''; return; }
    const balances = (REG[appSel.value] && REG[appSel.value].balances) || {};
    chips.innerHTML = Object.keys(balances).map(k =>
      `<span class="dcb-chip${k === kindSel.value ? ' is-active' : ''}">` +
      `<small>${esc(balances[k].label)}</small><b>${fmt(p.balances[k], balances[k].dp)}</b></span>`).join('');
  }

  /* Say what the balance WILL be, before writing it. */
  function paintPreview() {
    const p = player(), d = def(), amt = Number(amount.value || 0);
    if (!p || !amt) { preview.hidden = true; return; }
    const have    = Number(p.balances[kindSel.value] || 0);
    const after   = Math.max(0, have + amt);          // mirrors the server's GREATEST(0, …)
    const applied = after - have;
    const clamped = Math.abs(applied) < Math.abs(amt);

    let html = `<b>${fmt(have, d.dp)}</b> &rarr; <b>${fmt(after, d.dp)}</b> ${esc(d.label)}`;
    if (clamped) html += `<span class="dcb-min">Only ${fmt(Math.abs(applied), d.dp)} will move — the balance stops at zero.</span>`;
    if (d.min > 0) {
      html += after >= d.min
        ? `<span class="dcb-min">Clears the ${fmt(d.min, d.dp)} ${appSel.value === "tracearn" ? "demo request amount" : "withdrawal minimum"}.</span>`
        : `<span class="dcb-min">${fmt(d.min - after, d.dp)} short of the ${fmt(d.min, d.dp)} minimum.</span>`;
    }
    preview.innerHTML = html;
    preview.classList.toggle('is-warn', clamped || amt < 0);
    preview.hidden = false;
  }

  async function loadPlayers() {
    const seq = ++loadSeq;
    userSel.innerHTML = '<option value="0">Loading…</option>';
    try {
      const url = 'api/demo-balance.php?app=' + encodeURIComponent(appSel.value)
                + '&q=' + encodeURIComponent(search.value.trim());
      const r = await fetch(url, { headers: { Accept: 'application/json' } });
      const j = await r.json();
      if (seq !== loadSeq) return;                    // a newer search already won
      players = (j && j.data && j.data.players) || [];
      userSel.innerHTML = players.length
        ? players.map(p => `<option value="${p.id}">${esc(p.name)} · #${p.id}</option>`).join('')
        : '<option value="0">No players found</option>';
    } catch (_) {
      if (seq !== loadSeq) return;
      players = [];
      userSel.innerHTML = '<option value="0">Could not load players</option>';
    }
    paintChips(); paintQuick(); paintPreview();
  }

  let searchTimer;
  search.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(loadPlayers, 250); });
  appSel.addEventListener('change', () => { fillKinds(); loadPlayers(); });
  kindSel.addEventListener('change', onKindChange);
  userSel.addEventListener('change', () => { paintChips(); paintQuick(); paintPreview(); });
  amount.addEventListener('input', paintPreview);

  $('dcForm').addEventListener('submit', event => {
    event.preventDefault();
    const p = player(), d = def(), amt = Number(amount.value || 0);
    if (!p)  return WaizUX.toast('Choose a player first.');
    if (!amt) return WaizUX.toast('Enter an amount.');
    const have  = Number(p.balances[kindSel.value] || 0);
    const after = Math.max(0, have + amt);

    WaizUX.run({
      trigger: $('dcForm').querySelector('button[type="submit"]'),
      scope: $('dcBalances'),
      label: 'Applying', done: 'Balance updated', fail: 'Could not change that balance',
      confirm: {
        tone: amt < 0 ? 'danger' : 'info', icon: 'cash', kicker: 'DEMO BALANCE',
        title: `${amt >= 0 ? 'Add' : 'Remove'} ${fmt(Math.abs(amt), d.dp)} ${d.label}?`,
        message: 'This writes to the live balance for that player, exactly as the app would. Use it on test accounts.',
        confirmText: amt >= 0 ? 'Add balance' : 'Remove balance',
        facts: [['App', REG[appSel.value].label], ['Player', `${p.name} · #${p.id}`],
                ['Balance', d.label], ['After', `${fmt(after, d.dp)} ${d.label}`]],
      },
      task: async () => {
        const r = await fetch('api/demo-balance.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ app: appSel.value, user_id: Number(userSel.value),
                                 kind: kindSel.value, amount: amt, csrf_token: CSRF })
        });
        const j = await r.json();
        if (!j.success) throw new Error(j.message || 'Failed.');
        return j;
      },
    }).then(outcome => {
      if (!outcome || !outcome.ok) return;
      // Show what the server actually did — the clamp note and the "short of
      // the minimum" line only exist in its reply.
      if (outcome.result && outcome.result.message) WaizUX.toast(outcome.result.message);
      loadPlayers();   // refresh the chips in place, no page reload
    });
  });

  fillKinds();
  loadPlayers();
})();
</script>
<?php endif ?>

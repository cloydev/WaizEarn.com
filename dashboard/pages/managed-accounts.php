<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/services/DashboardDummyUserService.php';

/**
 * Managed accounts (rebuilt 2026-09-24).
 *
 * Operator-owned accounts that read as ordinary players inside each app. They
 * exist to seed what looks dead when a product is new — a ranking board, the
 * live withdrawals ticker. Nothing here can touch a real player: every write
 * refuses on any row that is not flagged as managed.
 *
 * The page lists every app's managed accounts at once and opens each one in
 * the SAME account sheet the app's own user directory uses (assets/js/ud-kit.js)
 * — Auto Bot, balance, ticker payout, picture, rename, remove — so there is one
 * way to manage an account, not two. Accounts are created one at a time or in
 * a batch with believable names (DashboardDummyUserService::createBatch).
 */
$maRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
$maKit = dirname(__DIR__) . '/assets/js/ud-kit.js';
$maCm  = dirname(__DIR__) . '/assets/js/cm-kit.js';
?>
<?php /* Removed 2026-10-23 (operator): no longer linked from the menu. Managed accounts, their Auto Bot and their
         records were cleaned out (shared/managed-cleanup.php); the apps hold real players only. */ ?>
<div class="notice">Managed accounts were removed. Every ranking, ticker and total shows real players only.</div>
<?php return; ?>
<div class="users-page-head">
  <div><span class="hero-kicker">OPERATOR ACCOUNTS</span><h2>Managed accounts</h2>
    <p>Accounts you own that play like members — seed a ranking with Auto Bot, or the live withdrawals with a ticker payout.</p></div>
  <div class="directory-count"><span id="maCount">—</span><small>managed accounts</small></div>
</div>

<link rel="stylesheet" href="<?= dashEscape($maRoot) ?>/dashboard/assets/css/managed-automation.css?v=<?= (int) filemtime(dirname(__DIR__).'/assets/css/managed-automation.css') ?>">
<section id="maAutomation"></section>
<section class="ma-page" id="maHost"></section>

<script src="<?= dashEscape($maRoot) ?>/dashboard/assets/js/cm-kit.js?v=<?= (int) @filemtime($maCm) ?>"></script>
<script src="<?= dashEscape($maRoot) ?>/dashboard/assets/js/ud-kit.js?v=<?= (int) @filemtime($maKit) ?>"></script>
<script src="<?= dashEscape($maRoot) ?>/dashboard/assets/js/managed-automation.js?v=<?= (int) filemtime(dirname(__DIR__).'/assets/js/managed-automation.js') ?>"></script>
<script>
(() => {
  if (!window.CM || !window.UD) return;
  CM.configure({ root: <?= json_encode($maRoot) ?> });
  const { esc, ico, nf } = CM;
  const host = document.getElementById('maHost');
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('dummy-users.php')) ?>;
  const USERS_API = <?= json_encode(dashApiUrl('app-users.php')) ?>;
  const APPS = { learnify: 'Learnify', hearnify: 'Hearnify', paldearn: 'PaldEarn', tracearn: 'Tracearn' };
  const MONEY = { learnify: ['Points', 'Waiz Cash'], hearnify: ['Hearn Coin', 'Hearn Cash'], paldearn: ['Points', ''], tracearn: ['Points', 'Trace Cash'] };
  const BOTS = { learnify: true, hearnify: true };
  const LOGO = { learnify: '../learnify/images/learnify-logo-256.png', hearnify: '../hearnify/images/hearnify-logo-256.png', paldearn: '../learnify/images/icons/paldearn.png?v=20261021', tracearn: '../tracearn/assets/logo.webp' };
  const withQ = (url, o) => url + (url.includes('?') ? '&' : '?') + Object.entries(o).map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&');
  const day = (v) => { const d = new Date(String(v || '').replace(' ', 'T')); return isNaN(d) ? '—' : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); };
  const media = (p) => (String(p || '').startsWith('../') ? CM.media(p) : String(p || ''));
  let S = { app: 'all', q: '' };
  try { S.app = localStorage.getItem('ud:managed-app') || 'all'; } catch (_) { /* private window */ }
  let DATA = { overview: {}, rows: [] }, timer = 0;

  host.innerHTML = `
    <div class="ma-safe">${ico('shield')}<span><b>Not real players, never admins.</b> No Telegram identity and an unusable password, so nothing can sign in as one; every action refuses on a real account. Ticker payouts are display only — no money moves.</span></div>
    <div class="cm-kpis" data-k></div>
    <div class="ma-apps" data-apps role="tablist" aria-label="Application"></div>
    <div class="ud-bar">
      <label class="ud-search">${ico('search')}<input data-q type="search" autocomplete="off" placeholder="Search managed accounts…" aria-label="Search"></label>
      <span class="cm-grow"></span>
      <button type="button" class="cm-ib" data-reload title="Reload">${ico('sync')}</button>
      <button type="button" class="cm-btn primary" data-new>${ico('plus')}<span>New account</span></button>
    </div>
    <div class="ud-table-wrap"><table class="ud-table ma-table"><thead><tr>
      <th>Account</th><th>App</th><th>Balances</th><th>Auto Bot</th><th>Last ticker payout</th><th>Created</th><th></th>
    </tr></thead><tbody data-rows><tr><td colspan="7" class="ud-empty">${ico('sync')}Loading…</td></tr></tbody></table></div>`;
  const $ = (s) => host.querySelector(`[${s}]`);

  const sheet = UD.sheet({ api: USERS_API, csrf: CSRF, container: host, onChange: () => load(),
    broadcastsApi: <?= json_encode(dashApiUrl('broadcasts.php')) ?>, hfApi: <?= json_encode(dashApiUrl('hearnify/users.php')) ?> });
  let creator = null;
  window.ManagedAutomation?.mount({host:document.getElementById('maAutomation'),api:API,csrf:CSRF,
    openAccount:(app,id)=>sheet.open(app,id,'autobot'),onChange:()=>load()});
  const makeCreator = () => UD.newManaged({
    apps: Object.keys(APPS).filter((a) => DATA.overview[a]?.available !== false), csrf: CSRF, dummyApi: API, api: USERS_API, container: host,
    onCreated: async (app, ids, r) => {
      S.app = app; await load();
      CM.toast && CM.toast('ok', 'Created', r.message || '');
      if (ids.length === 1) sheet.open(app, ids[0], BOTS[app] ? 'autobot' : 'withdraw');
    },
  });

  async function load() {
    host.querySelector('.ud-table-wrap').classList.add('busy');
    try {
      DATA = await CM.must(withQ(API, { view: 'manager', app: S.app, q: S.q }), {}, { method: 'GET', timeout: 30000 });
      try { localStorage.setItem('ud:managed-app', S.app); } catch (_) { /* private window */ }
      paint();
    } catch (e) {
      $('data-rows').innerHTML = `<tr><td colspan="7" class="ud-empty bad">${ico('alert')}${esc(e.message)}</td></tr>`;
    } finally { host.querySelector('.ud-table-wrap').classList.remove('busy'); }
  }

  function paint() {
    const o = DATA.overview || {}, all = Object.values(o);
    const sum = (k) => all.reduce((a, x) => a + Number(x[k] || 0), 0);
    document.getElementById('maCount').textContent = nf(sum('count'));
    const kpi = (i, v, l, cls) => `<div class="cm-kpi ${cls || ''}">${ico(i)}<span><b>${esc(String(v))}</b><small>${esc(l)}</small></span></div>`;
    $('data-k').innerHTML = [
      kpi('shield', nf(sum('count')), 'managed accounts', sum('count') ? 'warn' : ''),
      kpi('sparkle', nf(sum('autobot')), 'Auto Bots climbing', sum('autobot') ? 'ok' : ''),
      kpi('receipt', nf(sum('payouts_30d')), 'ticker payouts · 30 days', ''),
      kpi('bolt', '₱' + sum('paid_30d').toLocaleString(undefined, { maximumFractionDigits: 2 }), 'shown as paid · 30 days', ''),
      sum('archived') ? kpi('layers', nf(sum('archived')), 'archived (Hearnify)', '') : '',
    ].join('');
    $('data-apps').innerHTML = `<button type="button" role="tab" data-app="all" class="${S.app === 'all' ? 'on' : ''}">${ico('grid')}<span>All apps</span><em>${nf(sum('count'))}</em></button>`
      + Object.keys(APPS).map((a) => { const x = o[a] || {}; const off = x.available === false;
        return `<button type="button" role="tab" data-app="${a}" class="${S.app === a ? 'on' : ''}" ${off ? 'disabled title="Database not reachable"' : ''}>${CM.logo(a, APPS[a], 'sm')}<span>${APPS[a]}</span><em>${off ? 'offline' : nf(x.count || 0)}</em></button>`; }).join('');
    CM.bindLogos($('data-apps'));
    host.querySelectorAll('[data-app]').forEach((b) => b.onclick = () => { S.app = b.dataset.app; load(); });

    const rows = DATA.rows || [];
    $('data-rows').innerHTML = rows.length ? rows.map((r) => {
      const [p, c] = MONEY[r.app] || ['Points', ''];
      const lp = r.last_payout;
      return `<tr data-open="${r.app}:${r.id}" tabindex="0">
        <td data-label="Account"><span class="ud-person"><img src="${esc(media(r.avatar) || CM.media(LOGO[r.app]))}" alt="" loading="lazy" onerror="this.style.visibility='hidden'">
          <span><b>${esc(r.username)}${r.archived ? '<span class="ud-badge managed">ARCHIVED</span>' : ''}</b><small>#${r.id}</small></span></span></td>
        <td data-label="App"><span class="ud-person">${CM.logo(r.app, APPS[r.app], 'sm')}<span><b>${APPS[r.app]}</b></span></span></td>
        <td data-label="Balances"><b>${nf(r.points)}</b><small>${esc(p)}${c ? ' · ' + Number(r.cash || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + esc(c) : ''}</small></td>
        <td data-label="Auto Bot">${BOTS[r.app] ? `<span class="cm-pill ${r.autobot ? 'ok' : 'mute'}">${ico(r.autobot ? 'sparkle' : 'pause')}${r.bulk_autobot?'Weekly campaign':r.autobot ? 'Running' : 'Off'}</span>` : '<span class="ud-dim">—</span>'}</td>
        <td data-label="Last payout">${lp ? `<b>₱${Number(lp.amount).toLocaleString(undefined, { maximumFractionDigits: 2 })} · ${esc(lp.method)}</b><small>${esc(CM.ago(lp.at) || day(lp.at))}</small>` : '<span class="ud-dim">none yet</span>'}</td>
        <td data-label="Created"><b>${esc(day(r.created_at))}</b></td>
        <td class="ma-acts">
          ${BOTS[r.app] && !r.archived ? `<button type="button" class="cm-ib" data-go="autobot" title="Auto Bot">${ico('sparkle')}</button>` : ''}
          ${r.archived ? '' : `<button type="button" class="cm-ib" data-go="withdraw" title="Ticker payout">${ico('receipt')}</button>`}
          <button type="button" class="cm-ib" data-go="" title="Open">${ico('chev')}</button></td></tr>`;
    }).join('') : `<tr><td colspan="7" class="ud-empty">${ico('shield')}${S.q ? 'No managed account matches that search.' : 'No managed accounts here yet — create one or a batch.'}</td></tr>`;
    CM.bindLogos($('data-rows'));
    host.querySelectorAll('[data-open]').forEach((tr) => {
      const [app, id] = tr.dataset.open.split(':');
      tr.onclick = (e) => { const b = e.target.closest('[data-go]'); sheet.open(app, Number(id), b ? b.dataset.go : ''); };
      tr.onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); sheet.open(app, Number(id)); } };
    });
  }

  const q = $('data-q');
  q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { S.q = q.value.trim(); load(); }, 300); });
  $('data-reload').onclick = () => load();
  $('data-new').onclick = () => { creator = creator || makeCreator(); creator.open(S.app !== 'all' ? S.app : undefined); };
  load();
})();
</script>

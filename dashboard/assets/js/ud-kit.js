/* ==========================================================================
   UD kit — the user directory every app shares (2026-09-23, v2 2026-09-24).

   Learnify had a real directory, Hearnify a raw list of the newest hundred,
   PaldEarn and Tracearn a plain table with an inline editor. Same job, four
   designs. This is the one screen, in three parts:

     UD.mount(el, { app, csrf, api, dummyApi, broadcastsApi, hfApi })
         figures, search / filter / sort, the table, pager, CSV export
     UD.sheet({ csrf, api, broadcastsApi, hfApi, container, onChange })
         one account, any app: identity on the left, one tab per job on the
         right (Activity · Balance · Withdraw · Auto Bot · Message · Profile ·
         Access · Delete). The Managed accounts page opens the same sheet.
     UD.newManaged({ apps, csrf, dummyApi, api, container, onCreated })
         one managed account or a batch, with believable names

   Every write posts to api/app-users.php (or api/broadcasts.php for a
   message), which delegates to the service that already owns that write.
   Built on the CM kit so a user screen and an announcement screen feel like
   one product.
   ========================================================================== */
(() => {
  'use strict';
  if (window.UD && window.UD.v >= 2) return;
  const CM = window.CM;
  if (!CM) return;
  const { esc, ico, nf } = CM;
  const panels = (window.UD && window.UD.panels) || {};

  /* ---------------------------------------------------------------- helpers */
  const LS = {
    get(k, d) { try { const v = localStorage.getItem('ud:' + k); return v ? JSON.parse(v) : d; } catch (_) { return d; } },
    set(k, v) { try { localStorage.setItem('ud:' + k, JSON.stringify(v)); } catch (_) { /* private window */ } },
  };
  const qs = (o) => Object.entries(o).filter(([, v]) => v !== undefined && v !== null).map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&');
  const withQ = (url, o) => url + (url.includes('?') ? '&' : '?') + qs(o);
  const src = (p) => { p = String(p || ''); return p.startsWith('../') ? CM.media(p) : p; };
  const day = (v) => { if (!v) return '—'; const d = new Date(String(v).replace(' ', 'T')); return isNaN(d) ? String(v) : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); };
  const num = (v, dec) => { const n = Number(v) || 0, d = dec === true ? 2 : Number(dec) || 0; return d ? n.toLocaleString(undefined, { minimumFractionDigits: Math.min(2, d), maximumFractionDigits: d }) : nf(Math.round(n)); };
  const money = (b) => num(b.value ?? b.balance ?? 0, b.decimals);
  const cap = (s) => String(s || '').replace(/^./, (c) => c.toUpperCase());
  const APPS = { learnify: 'Learnify', hearnify: 'Hearnify', paldearn: 'PaldEarn', tracearn: 'Tracearn' };
  const COUNTRIES = [['PH', 'Philippines'], ['US', 'United States'], ['ID', 'Indonesia'], ['IN', 'India'], ['VN', 'Vietnam'], ['MY', 'Malaysia'], ['TH', 'Thailand'], ['NG', 'Nigeria'], ['BR', 'Brazil'], ['PK', 'Pakistan'], ['BD', 'Bangladesh'], ['GB', 'United Kingdom']];
  const img = (s, cls = '') => `<img class="${cls}" src="${esc(src(s))}" alt="" loading="lazy" onerror="this.style.visibility='hidden'">`;
  const sw = (name, on, label) => `<label class="cm-switch"><input type="checkbox" data-sw="${esc(name)}" ${on ? 'checked' : ''}><i></i><span>${esc(label)}</span></label>`;

  /* ================================================================ SHEET */
  function sheet(opts) {
    const API = opts.api || 'api/app-users.php';
    const CSRF = opts.csrf;
    const host = document.createElement('div');
    host.className = 'dash-modal cm-modal ud-modal';
    host.setAttribute('aria-hidden', 'true');
    host.innerHTML = `<div class="modal-backdrop" data-cm-dismiss></div>
      <section class="modal-dialog cm-dialog ud-dialog" role="dialog" aria-modal="true" aria-labelledby="udsName" tabindex="-1">
        <header class="cm-top"><img class="ud-head-avatar" data-s="avatar" alt="">
          <div class="cm-top-id"><span data-s="kicker">ACCOUNT</span><h3 data-s="name" id="udsName">Account</h3></div>
          <button type="button" class="cm-ib" data-s="reload" title="Reload this account">${ico('sync')}</button>
          <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close">${ico('x')}</button></header>
        <div class="ud-sheet"><div class="ud-side" data-s="side"></div>
          <div class="ud-main"><nav class="ud-tabs" data-s="tabs" role="tablist"></nav><div class="ud-pane" data-s="pane"></div></div></div>
      </section>`;
    (opts.container || document.body).appendChild(host);
    const $ = (s) => host.querySelector(`[data-s="${s}"]`);
    let changed = false;
    const m = CM.modal(host, { onClose: () => { if (changed && opts.onChange) opts.onChange(); changed = false; } });
    let U = null, META = null, APP = '', TAB = '', BOTS = null, WSTATE = null, LEDGER = '', seq = 0;

    const get = (params) => CM.must(withQ(API, { app: APP, ...params }), {}, { method: 'GET', timeout: 30000 });
    const post = (body) => CM.must(API, body instanceof FormData ? body : { app: APP, csrf_token: CSRF, ...body }, { csrf: CSRF, timeout: 60000 });

    async function open(app, id, tab) {
      APP = app; TAB = tab || ''; WSTATE = null; LEDGER = '';
      delete $('pane').dataset.mode; delete $('pane').dataset.cur;
      const mine = ++seq;
      $('kicker').textContent = (APPS[app] || app).toUpperCase() + ' ACCOUNT';
      $('name').textContent = 'Loading…';
      $('avatar').removeAttribute('src');
      $('side').innerHTML = '<div class="cm-skel"><i></i><i></i><i></i></div>';
      $('tabs').innerHTML = '';
      $('pane').innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
      m.open();
      try {
        const j = await get({ action: 'detail', id });
        if (mine !== seq) return;
        U = j.user; META = j.meta;
        if (!TAB) TAB = U.managed && META.features.autobot ? 'autobot' : 'activity';
        paint();
      } catch (e) {
        $('side').innerHTML = '';
        $('pane').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`;
      }
    }
    async function refresh(keepPane) {
      const j = await get({ action: 'detail', id: U.id });
      U = j.user; META = j.meta;
      changed = true;
      paintSide(); paintTabs();
      if (!keepPane) paintPane();
    }
    $('reload').onclick = () => { if (U) open(APP, U.id, TAB); };

    /* ---------------- identity (left) ---------------- */
    function badges(u) {
      const b = [];
      if (u.archived) b.push('<span class="ud-badge managed" title="A managed account kept only for its payout history">ARCHIVED</span>');
      else if (u.managed) b.push('<span class="ud-badge managed" title="Created by an operator — no real person">MANAGED</span>');
      if (u.autobot) b.push('<span class="ud-badge bot">AUTO BOT</span>');
      if (u.is_admin) b.push('<span class="ud-badge admin">ADMIN</span>');
      return b.join('');
    }
    function paint() { paintHead(); paintSide(); paintTabs(); paintPane(); }
    function paintHead() {
      $('name').textContent = U.name;
      $('avatar').src = src(U.avatar);
    }
    function paintSide() {
      paintHead();
      const u = U, tg = Number(u.telegram) > 0;
      const st = u.status !== 'active' ? `<span class="cm-pill bad">${esc(u.status)}</span>` : '';
      const facts = [
        ['send', 'Telegram', tg ? u.telegram : (u.managed ? 'managed · none' : 'not linked'), tg ? 'copy' : ''],
        u.contact ? ['msg', 'Contact', u.contact, ''] : null,
        ['bolt', cap(META.activity.label), nf(u.activity), ''],
        ...(u.facts || []).map((x) => [x.icon || 'info', x.label, x.value, '']),
        u.legacy_points ? ['layers', 'Legacy Points', nf(u.legacy_points), ''] : null,
        u.streak ? ['repeat', 'Streak', u.streak + ' days', ''] : null,
        ['calendar', 'Joined', day(u.created_at), ''],
        ['clock', 'Last seen', u.last_seen ? CM.ago(u.last_seen) : 'never', ''],
        ['bell', 'Bot', u.bot_subscriber ? 'started the bot' : 'not a subscriber', ''],
      ].filter(Boolean);
      const linked = (u.linked || []);
      $('side').innerHTML = `
        <div class="ud-id">${img(u.avatar)}<div><b>${esc(u.name)}</b><small>#${u.id}${u.handle ? ' · ' + esc(u.handle) : ''}</small>
          <span class="ud-pills"><span class="ud-status ${u.online ? 'online' : 'offline'}"><i></i>${u.online ? 'Online' : 'Offline'}</span>${st}${badges(u)}</span></div></div>
        <div class="ud-bal">${(u.balances || []).map((b) => `<div title="${esc(b.label)}">${img(b.icon)}<span><small>${esc(b.label)}</small><b>${money(b)}</b></span></div>`).join('')}</div>
        <div class="ud-facts">${facts.map(([i, k, v, act]) => `<div>${ico(i)}<small>${esc(k)}</small><b>${esc(String(v))}</b>${act === 'copy' ? `<button type="button" class="cm-ib" data-copy="${esc(String(v))}" title="Copy">${ico('copy')}</button>` : ''}</div>`).join('')}</div>
        ${linked.length ? `<div class="ud-also"><small>${ico('layers')}Also on</small>${linked.map((x) => `<span title="${esc((x.label || x.app) + ' #' + x.id)}">${CM.logo(x.app, x.label || APPS[x.app] || x.app, 'sm')}<b>${esc(x.label || APPS[x.app] || x.app)}</b><em>${esc(x.name || x.username || '')}</em></span>`).join('')}</div>` : ''}`;
      CM.bindLogos($('side'));
      $('side').querySelectorAll('[data-copy]').forEach((b) => b.onclick = async () => {
        try { await navigator.clipboard.writeText(b.dataset.copy); CM.toast && CM.toast('ok', 'Copied', b.dataset.copy); } catch (_) { /* clipboard blocked */ }
      });
    }

    /* ---------------- tabs ---------------- */
    const extras = () => (panels[APP] || []).filter((p) => !p.when || p.when(U));
    function tabList() {
      const f = META.features || {}, man = !!U.managed;
      const t = [['activity', 'list', 'Activity'], ['balance', 'bolt', 'Balance']];
      if (f.withdraw) t.push(['withdraw', 'receipt', man ? 'Ticker' : 'Withdraw']);
      if (f.autobot && (APP !== 'hearnify' || man)) t.push(['autobot', 'sparkle', 'Auto Bot']);
      if (APP === 'hearnify' && opts.hfApi && !man) t.push(['hfq', 'layers', 'Hearn Cash']);
      if (APP === 'paldearn' && !man) t.push(['pald', 'trophy', 'Player']);
      extras().forEach((p) => t.push([p.key, p.icon || 'cube', p.label]));
      t.push(['message', 'send', 'Message'], ['profile', 'user', 'Profile']);
      if ((f.status && f.status.length) || (f.password && !man)) t.push(['access', 'shield', 'Access']);
      t.push(['danger', 'trash', man ? 'Remove' : 'Delete']);
      return t;
    }
    function paintTabs() {
      const list = tabList();
      if (!list.some(([k]) => k === TAB)) TAB = list[0][0];
      $('tabs').innerHTML = list.map(([k, i, l]) => `<button type="button" role="tab" data-tab="${k}" aria-selected="${k === TAB}" class="${k === TAB ? 'on' : ''}${k === 'danger' ? ' danger' : ''}" title="${esc(l)}">${ico(i)}<span>${esc(l)}</span></button>`).join('');
      $('tabs').querySelectorAll('[data-tab]').forEach((b) => b.onclick = () => { TAB = b.dataset.tab; paintTabs(); paintPane(); });
    }

    /* ---------------- panes ---------------- */
    function frame(title, sub, body, foot) {
      return `<div class="ud-pane-h"><b>${title}</b>${sub ? `<small>${sub}</small>` : ''}</div><div class="ud-pane-b">${body}</div>
        ${foot !== undefined ? `<div class="ud-pane-f"><p class="cm-msg" data-msg role="status"></p>${foot}</div>` : ''}`;
    }
    const say = (type, text) => CM.status($('pane').querySelector('[data-msg]'), type, text);
    function paintPane() {
      const box = $('pane');
      box.scrollTop = 0;
      const fn = { activity: paneActivity, balance: paneBalance, withdraw: paneWithdraw, autobot: paneAutobot, hfq: paneHearnCash, pald: panePald,
                   message: paneMessage, profile: paneProfile, access: paneAccess, danger: paneDanger }[TAB];
      if (fn) return fn(box);
      const extra = extras().find((p) => p.key === TAB);
      if (!extra) return;
      box.innerHTML = frame(esc(extra.label), esc(extra.hint || ''), '<div data-extra><div class="cm-skel"><i></i></div></div>', '');
      Promise.resolve(extra.render({ user: U, host: box.querySelector('[data-extra]'), csrf: CSRF, app: APP, reload: () => refresh(), status: say }))
        .catch((e) => { box.querySelector('[data-extra]').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; });
    }

    /** Run one write with the dashboard's confirm/busy/toast pattern, then refresh. */
    async function act(trigger, body, o = {}) {
      const out = await CM.run({ trigger, label: o.label || 'Saving', done: o.done || 'Saved', fail: o.fail || 'Not done', confirm: o.confirm || null,
        subtitle: (APPS[APP] || APP) + ' · ' + U.name, task: () => (typeof body === 'function' ? body() : post(body)) });
      if (!out.ok) { if (out.error) say('error', out.error.message); return null; }
      changed = true;
      if (o.after) await o.after(out.result);
      else await refresh(o.keepPane);
      say('ok', out.result.message || o.done || 'Done.');
      return out.result;
    }

    /* Activity — every ledger as its own tab. */
    function paneActivity(box) {
      const L = U.ledgers || [];
      if (!L.length) { box.innerHTML = frame('Activity', '', `<p class="cm-empty">${ico('list')}No ledger is kept for this app.</p>`); return; }
      if (!L.some((l) => l.key === LEDGER)) LEDGER = (L.find((l) => l.rows.length) || L[0]).key;
      const l = L.find((x) => x.key === LEDGER);
      box.innerHTML = frame('Activity', 'newest first · every movement', `
        <div class="ud-subtabs" data-led>${L.map((x) => `<button type="button" data-l="${x.key}" class="${x.key === LEDGER ? 'on' : ''}">${esc(x.label)}<em>${x.rows.length}</em></button>`).join('')}</div>
        <div class="ud-led-sum"><span class="up">${ico('up')}+${num(l.credit, l.decimals)}</span><span class="down">${ico('down')}−${num(l.debit, l.decimals)}</span><small>${l.rows.length} shown</small></div>
        <div class="ud-ledger">${l.rows.length ? l.rows.map((r) => `<div><span>${esc(r.label)}${r.detail ? `<small>${esc(r.detail)}</small>` : ''}</span>
          ${r.status ? `<em class="cm-pill ${/^(success|paid|approved|completed)$/i.test(r.status) ? 'ok' : /^(pending|reviewing|queued)$/i.test(r.status) ? 'warn' : /^(rejected|declined|failed|cancelled)$/i.test(r.status) ? 'bad' : 'mute'}">${esc(r.status)}</em>` : '<em></em>'}
          <i>${esc(CM.when(r.created_at))}</i><b class="${r.amount >= 0 ? 'up' : 'down'}">${r.amount >= 0 ? '+' : '−'}${num(Math.abs(r.amount), l.decimals)}</b></div>`).join('')
          : `<p class="cm-empty sm">${ico('list')}Nothing recorded in ${esc(l.label)} yet.</p>`}</div>`,
        l.rows.length >= 40 ? `<button type="button" class="cm-btn ghost" data-more>${ico('down')}<span>Show 100</span></button>` : '');
      box.querySelectorAll('[data-l]').forEach((b) => b.onclick = () => { LEDGER = b.dataset.l; paneActivity(box); });
      box.querySelector('[data-more]')?.addEventListener('click', async (e) => {
        e.currentTarget.disabled = true;
        try { const j = await get({ action: 'ledgers', id: U.id }); U.ledgers = j.ledgers; paneActivity(box); }
        catch (err) { say('error', err.message); }
      });
    }

    /* Balance — any currency the app keeps, with a live "after" figure. */
    function paneBalance(box) {
      const list = U.balances || [];
      if (!list.length) { box.innerHTML = frame('Balance', '', `<p class="cm-empty">${ico('bolt')}No balance to change.</p>`); return; }
      let cur = box.dataset.cur && list.some((b) => b.key === box.dataset.cur) ? box.dataset.cur : list[0].key;
      const draw = () => {
        const b = list.find((x) => x.key === cur), dec = Number(b.decimals) || 0;
        let requestId = '', requestBody = '';
        const quick = dec ? [1, 10, 100, -1, -10] : [100, 1000, 10000, -100, -1000];
        box.innerHTML = frame('Add or deduct balance', 'written to the ledger with your reason', `
          <div class="ud-curs">${list.map((x) => `<button type="button" data-cur="${x.key}" class="${x.key === cur ? 'on' : ''}">${img(x.icon)}<span><small>${esc(x.label)}</small><b>${money(x)}</b></span></button>`).join('')}</div>
          <label class="cm-f"><span>${ico('text')}Change <em>minus takes it back</em></span><input data-f="amount" type="number" step="${dec ? (10 ** -dec).toFixed(dec) : '1'}" inputmode="decimal" placeholder="${dec ? 'e.g. 25.00 or -25.00' : 'e.g. 500 or -500'}"></label>
          <div class="ud-quick">${quick.map((q) => `<button type="button" class="cm-chip" data-q="${q}">${q > 0 ? '+' : '−'}${nf(Math.abs(q))}</button>`).join('')}</div>
          <label class="cm-f"><span>${ico('msg')}Reason</span><input data-f="reason" maxlength="160" placeholder="Why this change is made"></label>
          <div class="ud-quick">${['Bonus', 'Compensation', 'Event prize', 'Correction', 'Reversal'].map((r) => `<button type="button" class="cm-chip" data-r="${r}">${r}</button>`).join('')}</div>
          <div class="ud-after" data-after></div>`,
          `<button type="button" class="cm-btn primary" data-go>${ico('check')}<span>Apply</span></button>`);
        const amt = box.querySelector('[data-f="amount"]'), reason = box.querySelector('[data-f="reason"]'), after = box.querySelector('[data-after]');
        const upd = () => {
          const a = Number(amt.value) || 0, now = Number(b.value) || 0, next = Math.max(0, now + a);
          after.innerHTML = a ? `${img(b.icon)}<span>${money(b)}</span>${ico('chev')}<b class="${a > 0 ? 'up' : 'down'}">${num(next, dec)}</b><small>${esc(b.label)}${now + a < 0 ? ' · cannot go below zero' : ''}</small>` : '';
        };
        amt.oninput = upd;
        box.querySelectorAll('[data-cur]').forEach((x) => x.onclick = () => { cur = box.dataset.cur = x.dataset.cur; draw(); });
        box.querySelectorAll('[data-q]').forEach((x) => x.onclick = () => { amt.value = String((Number(amt.value) || 0) + Number(x.dataset.q)); upd(); });
        box.querySelectorAll('[data-r]').forEach((x) => x.onclick = () => { reason.value = x.dataset.r; });
        box.querySelector('[data-go]').onclick = (e) => {
          const a = Number(amt.value), r = reason.value.trim();
          if (!a) { amt.classList.add('cm-bad'); amt.focus(); return say('error', 'Enter an amount that is not zero.'); }
          if (APP === 'paldearn' && (a + Number(b.value) < 0 || !amt.checkValidity())) return say('error', 'Check the amount and available balance.');
          if (!r) { reason.classList.add('cm-bad'); reason.focus(); return say('error', 'Write the reason — it goes into the ledger.'); }
          const signature = JSON.stringify([cur, a, r]);
          if (requestBody !== signature) { requestBody = signature; requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)), n => n.toString(16).padStart(2, '0')).join(''); }
          act(e.currentTarget, { action: 'adjust_balance', id: U.id, currency: cur, amount: a, reason: r, request_id: requestId }, {
            label: 'Applying', done: 'Balance updated', keepPane: false,
            confirm: { tone: a > 0 ? 'primary' : 'warn', icon: 'bolt', kicker: a > 0 ? 'CREDIT' : 'DEBIT', title: `${a > 0 ? 'Add' : 'Take back'} ${num(Math.abs(a), dec)} ${b.label}?`,
              message: 'Applied immediately and written to the ledger with your reason.', confirmText: a > 0 ? 'Add it' : 'Take it back',
              facts: [['Account', U.name + ' · #' + U.id], [b.label, money(b) + ' → ' + num(Math.max(0, (Number(b.value) || 0) + a), dec)], ['Reason', r.slice(0, 40)]] },
          });
        };
      };
      draw();
    }

    /* Withdraw — the same approved-withdrawal path as the Waiz Company directory;
       a managed account gets a ticker payout instead. */
    async function paneWithdraw(box) {
      if (U.managed) return paneTicker(box);
      box.innerHTML = frame('Withdraw', 'reading limits…', '<div class="cm-skel"><i></i><i></i></div>');
      try { WSTATE = WSTATE || await get({ action: 'withdraw_state', id: U.id }); }
      catch (e) { box.innerHTML = frame('Withdraw', '', `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`); return; }
      if (TAB !== 'withdraw') return;
      const S = WSTATE, mode = box.dataset.mode || 'now';
      const cur = S.currencies || [], methods = S.wallet_methods || [];
      const segs = `<div class="ud-subtabs">${[['now', 'Withdraw now'], ['auto', 'Automatic'], ['history', 'History']].filter(([k]) => !(k === 'auto' && S.no_schedule)).map(([k, l]) => `<button type="button" data-mode="${k}" class="${k === mode ? 'on' : ''}">${l}${k === 'auto' && Number(S.auto_withdrawal?.active) ? '<em>on</em>' : ''}${k === 'history' ? `<em>${(S.history || []).length}</em>` : ''}</button>`).join('')}</div>`;
      const decOf = (c) => c.decimals ?? (c.key !== 'points' ? 2 : 0);
      if (mode === 'now') {
        box.innerHTML = frame('Withdraw', 'shown in the app’s withdrawal history', `${segs}
          <div class="ud-curs">${cur.map((c, i) => `<button type="button" data-src="${esc(c.key)}" class="${i === 0 ? 'on' : ''}"><span><small>${esc(c.label)}</small><b>${num(c.balance, decOf(c))}</b></span></button>`).join('')}</div>
          <div class="cm-row2"><label class="cm-f"><span>${ico('text')}Amount</span><input data-f="amount" type="number" inputmode="decimal"></label>
          <label class="cm-f" data-to></label></div>
          <p class="cm-hint" data-note></p>`,
          `<button type="button" class="cm-btn primary" data-go>${ico('send')}<span>Withdraw &amp; approve</span></button>`);
        let src2 = cur[0]?.key || 'points';
        const amount = box.querySelector('[data-f="amount"]'), note = box.querySelector('[data-note]'), go = box.querySelector('[data-go]'), to = box.querySelector('[data-to]');
        const sync = () => {
          const c = cur.find((x) => x.key === src2) || {}, bal = Number(c.balance || 0), dec = decOf(c);
          amount.step = dec ? (10 ** -dec).toFixed(dec) : '1'; amount.placeholder = 'Enter amount';
          to.innerHTML = `<span>${ico('receipt')}Payout method</span><select data-f="method">${methods.map((x) => `<option>${esc(x)}</option>`).join('')}</select>`;
          const empty = bal <= 0;
          const say2 = () => {const a=Number(amount.value)||0;note.innerHTML=empty?`${ico('info')}<span>No available balance.</span>`:c.php_per_unit&&a>0?`${ico('receipt')}<span>${num(a,dec)} ${esc(c.label)} ≈ ₱${num(a*c.php_per_unit,2)}</span>`:'';};
          amount.oninput = say2;
          say2();go.disabled=empty;
        };
        box.querySelectorAll('[data-src]').forEach((b) => b.onclick = () => { box.querySelectorAll('[data-src]').forEach((x) => x.classList.toggle('on', x === b)); src2 = b.dataset.src; sync(); });
        sync();
        go.onclick = (e) => {
          const a = Number(amount.value), c = cur.find((x) => x.key === src2) || {};
          if (!a || a <= 0) { amount.classList.add('cm-bad'); return say('error', 'Enter an amount above zero.'); }
          if (a > Number(c.balance || 0)) { amount.classList.add('cm-bad'); return say('error', 'That is more than this account holds.'); }
          if (c.maximum && a > Number(c.maximum)) { amount.classList.add('cm-bad'); return say('error', `One withdrawal can take at most ${num(c.maximum, decOf(c))} ${c.label}.`); }
          const method = box.querySelector('[data-f="method"]').value;
          act(e.currentTarget, { action: 'withdraw', id: U.id, source: src2, amount: a, method }, {
            label: 'Withdrawing', done: 'Withdrawal approved',
            confirm: { tone: 'danger', icon: 'receipt', kicker: 'BALANCE DEBIT', title: 'Withdraw and approve now?', message: 'Deducted immediately and recorded as an approved withdrawal in the app’s live feed.', confirmText: 'Withdraw & approve',
              facts: [['Account', U.name + ' · #' + U.id], ['From', c.label], ['Amount', String(a)], ['Wallet', method]] },
            after: async (r) => {
              WSTATE = r.state || null;
              try { await refresh(true); } catch (_) { say('info', 'Withdrawal approved. Reload the profile to refresh its balance.'); }
              paneWithdraw(box);
            },
          });
        };
      } else if (mode === 'auto') {
        const a = S.auto_withdrawal || {};
        box.innerHTML = frame('Automatic withdrawal', 'runs when due and the balance is enough', `${segs}
          <div class="ud-line">${sw('enabled', Number(a.active) === 1, Number(a.active) === 1 ? 'Scheduled payouts on' : 'Scheduled payouts off')}</div>
          <div class="cm-row2"><label class="cm-f"><span>${ico('grid')}From</span><select data-f="source">${cur.map((c) => `<option value="${esc(c.key)}"${c.key === (a.source_balance || 'points') ? ' selected' : ''}>${esc(c.label)}</option>`).join('')}</select></label>
          <label class="cm-f"><span>${ico('text')}Amount</span><input data-f="amount" type="number" value="${esc(String(a.amount || ''))}"></label></div>
          <div class="cm-row2"><label class="cm-f"><span>${ico('receipt')}Method</span><select data-f="method">${methods.map((x) => `<option${x === (a.wallet_method || 'GCash') ? ' selected' : ''}>${esc(x)}</option>`).join('')}</select></label>
          <label class="cm-f"><span>${ico('clock')}Every</span><select data-f="every">${[[2, '2 hours'], [6, '6 hours'], [12, '12 hours'], [24, 'day'], [48, '2 days'], [168, 'week'], [720, '30 days']].map(([h, l]) => `<option value="${h}"${Number(a.every_hours || 24) === h ? ' selected' : ''}>${l}</option>`).join('')}</select></label></div>
          ${a.next_run_at ? `<p class="cm-hint">${ico('clock')}<span>Next run ${esc(CM.when(a.next_run_at))}${a.last_status ? ` · last ${esc(a.last_status)}${a.last_message ? ' — ' + esc(a.last_message) : ''}` : ''}</span></p>` : ''}`,
          `<button type="button" class="cm-btn primary" data-go>${ico('check')}<span>Save schedule</span></button>`);
        box.querySelector('[data-go]').onclick = (e) => {
          const f = (k) => box.querySelector(`[data-f="${k}"]`).value;
          const enabled = box.querySelector('[data-sw="enabled"]').checked;
          if (enabled && !(Number(f('amount')) > 0)) return say('error', 'Enter the amount each run withdraws.');
          act(e.currentTarget, { action: 'auto_withdraw', id: U.id, enabled: enabled ? 1 : 0, source: f('source'), amount: f('amount') || 0, method: f('method'), every_hours: f('every') }, {
            label: 'Saving', done: 'Schedule saved', after: async (r) => { WSTATE = r.state || null; box.dataset.mode = 'auto'; paneWithdraw(box); },
          });
        };
      } else {
        const h = S.history || [];
        box.innerHTML = frame('Withdrawals', 'the last ten', `${segs}<div class="ud-ledger">${h.length ? h.map((r) => `<div><span>${esc(r.label)}<small>${esc(r.detail)}</small></span><em class="cm-pill ${/^(success|paid|approved|completed)$/i.test(r.status) ? 'ok' : 'warn'}">${esc(r.status)}</em><i>${esc(CM.when(r.created_at))}</i><b class="down">${num(Math.abs(r.amount), true)}</b></div>`).join('') : `<p class="cm-empty sm">${ico('receipt')}No withdrawals yet.</p>`}</div>`);
      }
      box.querySelectorAll('[data-mode]').forEach((b) => b.onclick = () => { box.dataset.mode = b.dataset.mode; paneWithdraw(box); });
      box.querySelectorAll('[data-sw]').forEach((i) => i.onchange = () => { i.nextElementSibling.nextElementSibling.textContent = i.checked ? 'On · unsaved' : 'Off · unsaved'; });
    }

    /* A managed account's payout is a ticker entry — it moves no real money. */
    function paneTicker(box) {
      box.innerHTML = frame('Ticker payout', 'managed accounts only · display only', `
        <div class="cm-alert warn">${ico('info')}<span>Records a settled withdrawal for this managed account so it shows in ${esc(APPS[APP])}’s live withdrawals. No money moves and it can never be used on a real player.</span></div>
        <label class="cm-f"><span>${ico('text')}Amount in pesos</span><input data-f="amount" type="number" step="0.01" min="1" placeholder="e.g. 250"></label>
        <div class="ud-quick">${[50, 100, 150, 250, 500, 1000].map((q) => `<button type="button" class="cm-chip" data-q="${q}">₱${nf(q)}</button>`).join('')}</div>
        <div class="cm-f"><span>${ico('receipt')}Method</span><div data-method></div></div>`,
        `<button type="button" class="cm-btn primary" data-go>${ico('send')}<span>Show in ticker</span></button>`);
      const method = CM.seg(box.querySelector('[data-method]'), [['GCash', 'GCash'], ['Maya', 'Maya'], ['PayPal', 'PayPal'], ['Bank', 'Bank']], 'GCash');
      const amt = box.querySelector('[data-f="amount"]');
      box.querySelectorAll('[data-q]').forEach((b) => b.onclick = () => { amt.value = b.dataset.q; });
      box.querySelector('[data-go]').onclick = (e) => {
        const a = amt.value.trim();
        if (!(Number(a) > 0)) { amt.classList.add('cm-bad'); return say('error', 'Enter an amount above zero.'); }
        act(e.currentTarget, { action: 'managed_payout', id: U.id, amount: a, method: method.get() || 'GCash' }, {
          label: 'Recording', done: 'Now in the live withdrawals',
          confirm: { tone: 'warn', icon: 'receipt', kicker: 'DISPLAY ONLY', title: `Show a ₱${a} payout for ${U.name}?`, message: 'It appears in the app’s live withdrawals. No real money moves.', confirmText: 'Show in ticker' },
        });
      };
    }

    /* Auto Bot — the ranking drips of that app, one group per ranking. */
    function paneAutobot(box) {
      const a = U.autobot_cfg || {}, n = (v) => Number(v || 0);
      if(a.bulk?.selected){
        box.innerHTML=frame('Weekly automation','This account is selected by the recurring campaign',`<div class="cm-alert info">${ico('sparkle')}<span>Its ranking drops are controlled in Managed accounts → Weekly automation. The campaign renews every Monday. Individual settings cannot override an assigned account.</span></div><div class="ud-ab-grid">${a.bulk.rows.map(r=>`<section class="ud-ab live"><header><b>${r.board==='solo'?'Solo':'Invite'} · ${r.late_runner?'Late starter':'Regular starter'}</b></header><p>Recorded: <b>${nf(r.score)}</b> ${APP==='learnify'?'answers':'score'}${r.board==='friends'?' · '+nf(r.invites)+' friends':''}</p><p>Start: ${esc(r.start_at)} · Next drop: ${esc(r.next_at)} (Manila)</p></section>`).join('')}</div>`, '');
        return;
      }
      const row = (label, key, step, extra = '') => `<tr><th>${esc(label)}${extra}</th>
        <td><input type="number" min="0" step="${step || 1}" data-a="${key}_amount" value="${n(a[key + '_amount'])}" aria-label="${esc(label)} amount"></td>
        <td><input type="number" min="0" max="720" data-a="${key}_hours" value="${n(a[key + '_hours'])}" aria-label="${esc(label)} every hours"></td></tr>`;
      const group = (key, title, sub, live, rows, note) => `<section class="ud-ab ${live ? 'live' : ''}"><header><span><b>${esc(title)}</b><small>${esc(sub)}</small></span>
          ${sw(key + '_enabled', live, live ? 'Running' : 'Off')}</header>
          <table><thead><tr><th>Drop</th><th>Amount</th><th>Every (h)</th></tr></thead><tbody>${rows}</tbody></table>${note ? `<p>${note}</p>` : ''}</section>`;
      let html;
      if (APP === 'learnify') {
        const wk = !!a.week_live;
        html = `${a.ended_note ? `<div class="cm-alert warn">${ico('info')}<span>${esc(a.ended_note)}</span></div>` : ''}
          <div class="ud-ab-grid">
          ${group('weekly', 'Weekly Ranking', a.week_label || 'This week', wk && n(a.weekly_enabled) === 1, row('My ranking answers', 'keys'), `Added this week: <b>${nf(a.week_bot_answers)}</b> answers on its own board.`)}
          ${group('other', 'Other weekly drops', 'stop when the week closes', wk && n(a.other_enabled) === 1, row('Points', 'points') + row('XP', 'xp') + row('Waiz Cash', 'wc', '0.01'), '')}
          </div>`;
      } else {
        /* Hearnify: only the active Pulse Solo board has drop controls. */
        html = `${a.ended_note ? `<div class="cm-alert warn">${ico('info')}<span>${esc(a.ended_note)}</span></div>` : ''}
          <div class="ud-ab-grid">
          ${group('pulse', 'Pulse · Solo', a.week_label || 'This week', !!a.pulse_live,
            `<tr><th>Score</th><td><input type="number" min="0" data-a="pulse_score" value="${n(a.pulse_score)}" aria-label="Solo score per drop"></td><td rowspan="2"><input type="number" min="0" max="720" data-a="pulse_hours" value="${n(a.pulse_hours)}" aria-label="Solo every hours"></td></tr>
             <tr><th>Runs</th><td><input type="number" min="1" max="50" data-a="pulse_runs" value="${n(a.pulse_runs) || 1}" aria-label="Solo runs per drop"></td></tr>`,
            `This week: <b>${nf(a.week_bot_pulse)}</b> score on Solo.${!a.pulse_live?' Set a score and hour interval, switch Solo on, then save to start its drops.':''}`)}
          </div>
          <p class="cm-hint">${ico('info')}<span>Managed accounts receive the prize configured for their final displayed position.</span></p>`;
      }
      box.innerHTML = frame('Auto Bot', 'drips stop by themselves when their ranking closes', `${html}
        <p class="cm-hint">${ico('shield')}<span>Bot numbers are kept apart from real ones — they never reach an inviter’s board, tasks or balances.</span></p>`,
        `<button type="button" class="cm-btn primary" data-go>${ico('check')}<span>Save Auto Bot</span></button>`);
      box.querySelectorAll('[data-sw]').forEach((i) => i.onchange = () => { i.nextElementSibling.nextElementSibling.textContent = i.checked ? 'On · unsaved' : 'Off · unsaved'; });
      box.querySelector('[data-go]').onclick = (e) => {
        const body = { action: 'autobot_save', id: U.id };
        box.querySelectorAll('[data-a]').forEach((i) => { body[i.dataset.a] = i.value || 0; });
        box.querySelectorAll('[data-sw]').forEach((i) => { body[i.dataset.sw] = i.checked ? 1 : 0; });
        act(e.currentTarget, body, { label: 'Saving', done: 'Auto Bot saved' });
      };
    }

    /* Hearn Cash — Hearnify's payout queue and streak, through its own API so
       HearnCashService and StreakService stay the only things that move them. */
    async function paneHearnCash(box) {
      box.innerHTML = frame('Hearn Cash', 'queue, streak, release', '<div class="cm-skel"><i></i><i></i></div>');
      const hf = (body) => CM.must(opts.hfApi, { csrf_token: CSRF, ...body }, { csrf: CSRF, timeout: 60000 });
      let d;
      try { d = await hf({ operation: 'payout_state', user_id: U.id }); }
      catch (e) { box.innerHTML = frame('Hearn Cash', '', `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`); return; }
      if (TAB !== 'hfq') return;
      const q = d.queue, g = d.gate || {}, s = d.streak || {};
      const pct = (a, b) => Math.min(100, Math.round((Number(a || 0) / Math.max(1, Number(b || 1))) * 100));
      box.innerHTML = frame('Hearn Cash', 'what the listener never sees', `
        <div class="ud-mini">${[['Hearn Cash', num(d.cash, true)], ['Streak', nf(s.balance || 0)], ['Earned', nf(s.earned || 0)], ['Queue', q ? '#' + (q.position || 1) : '—']].map(([k, v]) => `<div><small>${k}</small><b>${v}</b></div>`).join('')}</div>
        ${q ? `<div class="ud-prog"><i style="width:${pct(q.progress || 0, 100)}%"></i></div><p class="cm-hint">${ico('clock')}<span>Requested <b>${esc(String(q.tier_label || q.tier_php || ''))}</b>${q.joined_at ? ' · waiting since ' + esc(CM.when(q.joined_at)) : ''}</span></p>` : `<p class="cm-empty sm">${ico('check')}No request in the queue.</p>`}
        <div class="ud-secret"><b>${ico('lock')}Admin only — the hidden requirement</b>Invites ${nf(g.has_invites || 0)} / ${nf(g.need_invites || 0)} · songs ${nf(g.has_songs || 0)} / ${nf(g.need_songs || 0)} — ${g.qualified ? 'already qualifies.' : 'not reached, so the payout stays queued.'}</div>
        <div class="ud-line"><button type="button" class="cm-btn" data-hf="release" ${q ? '' : 'disabled'}>${ico('send')}<span>Release now</span></button>
          <button type="button" class="cm-btn ghost" data-hf="cancel" ${q ? '' : 'disabled'}>${ico('x')}<span>Cancel request</span></button></div>
        <div class="cm-sec"><span>${ico('repeat')}Adjust streak</span><em>minus deducts</em></div>
        <div class="cm-row2"><label class="cm-f"><span>${ico('text')}Amount</span><input type="number" step="1" data-hf-amt placeholder="e.g. 50"></label>
          <label class="cm-f"><span>${ico('msg')}Reason</span><input maxlength="120" data-hf-reason placeholder="Written to the ledger"></label></div>
        ${(d.ledger || []).length ? `<div class="ud-ledger">${d.ledger.map((l) => `<div><span>${esc(cap(String(l.event_type).replace(/_/g, ' ')))}<small>${esc(l.direction)}</small></span><em></em><i>${esc(CM.when(l.created_at))}</i><b class="${l.direction === 'debit' ? 'down' : 'up'}">${nf(l.amount)}</b></div>`).join('')}</div>` : ''}`,
        `<button type="button" class="cm-btn primary" data-hf="streak">${ico('check')}<span>Apply streak</span></button>`);
      box.querySelectorAll('[data-hf]').forEach((b) => b.onclick = () => {
        const what = b.dataset.hf;
        let body, o;
        if (what === 'release') { body = { operation: 'force_release', user_id: U.id }; o = { label: 'Releasing', done: 'Payout released', confirm: { tone: 'warn', icon: 'send', kicker: 'RELEASE', title: 'Release this payout now?', message: 'It skips the requirement and goes straight to the payment queue.', confirmText: 'Release' } }; }
        else if (what === 'cancel') { body = { operation: 'cancel_queue', user_id: U.id }; o = { label: 'Cancelling', done: 'Request cancelled', confirm: { tone: 'warn', icon: 'x', kicker: 'CANCEL', title: 'Cancel this request?', message: 'Nothing was debited when they joined, so nothing is refunded.', confirmText: 'Cancel it' } }; }
        else {
          const amount = Number(box.querySelector('[data-hf-amt]').value || 0), reason = box.querySelector('[data-hf-reason]').value.trim();
          if (!amount) return say('error', 'Enter an amount that is not zero.');
          if (!reason) return say('error', 'A reason is required — it goes into the ledger.');
          body = { operation: 'grant_streak', user_id: U.id, amount, reason }; o = { label: 'Applying', done: 'Streak updated' };
        }
        act(b, () => hf(body), { ...o, after: async () => { await refresh(true); paneHearnCash(box); } });
      });
    }

    /* Player — PaldEarn's own progress, team, friends, payout destinations and
       Blue withdrawals, read only (AppUserDirectoryService::paldPlayer). */
    async function panePald(box) {
      box.innerHTML = frame('Player', 'level, team, friends, payouts', '<div class="cm-skel"><i></i><i></i></div>');
      let p;
      try { p = (await get({ action: 'pald_player', id: U.id })).player; }
      catch (e) { box.innerHTML = frame('Player', '', `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`); return; }
      if (TAB !== 'pald') return;
      const into = Math.max(0, p.xp - p.xp_floor), span = Math.max(1, p.xp_next - p.xp_floor), pct = Math.min(100, Math.round((into / span) * 100));
      const pill = (s) => `<em class="cm-pill ${/^(paid|approved)$/.test(s) ? 'ok' : /^(requested|under_review|processing)$/.test(s) ? 'warn' : /^(rejected|failed|cancelled|refunded)$/.test(s) ? 'bad' : 'mute'}">${esc(s.replace(/_/g, ' '))}</em>`;
      box.innerHTML = frame('Player', 'what PaldEarn keeps for this player', `
        <div class="ud-toolbar"><button type="button" class="cm-btn primary" data-pald-level10 ${p.level >= 10 ? 'aria-disabled="true" disabled' : ''}>${ico('trophy')}<span>${p.level >= 10 ? 'Level 10 reached' : 'Quickly level 10'}</span></button></div>
        <div class="ud-mini">${[['Level', 'Lv ' + p.level], ['League', p.league || '—'], ['Stars', nf(p.stars)], ['Energy', p.energy ? p.energy.now + ' / ' + p.energy.cap : '—'],
          ['Games', nf(p.games.total)], ['This week', nf(p.games.week)], ['Friends', nf(p.friends.qualified) + ' / ' + nf(p.friends.total), 'qualified / invited'], ['Status', cap(p.status)]]
          .map(([k, v, tip]) => `<div${tip ? ` title="${esc(tip)}"` : ''}><small>${k}</small><b>${esc(String(v))}</b></div>`).join('')}</div>
        <div class="ud-prog" title="${nf(into)} of ${nf(span)} XP"><i style="width:${pct}%"></i></div>
        <p class="cm-hint">${ico('trophy')}<span>${nf(into)} / ${nf(span)} XP to level ${Math.min(50, p.level + 1)} · ${nf(p.lifetime_stars)} stars all time</span></p>
        ${p.exclusion ? `<div class="cm-alert warn">${ico('alert')}<span>Left out of competitions: ${esc(p.exclusion.reason)}</span></div>` : ''}
        <div class="cm-sec"><span>${ico('users')}Piggy Boink team</span></div>
        ${p.team ? `<p class="cm-hint">${ico('users')}<span><b>${esc(p.team.name)}</b> · ${nf(p.team.members)} member${p.team.members === 1 ? '' : 's'} this week${p.team.owner ? ' · owner' : ''}</span></p>` : `<p class="cm-empty sm">${ico('users')}Not in a team this week.</p>`}
        <div class="cm-sec"><span>${ico('receipt')}Payout destinations</span><em>${p.wallets.length}</em></div>
        ${p.wallets.length ? `<div class="ud-ledger">${p.wallets.map((w) => `<div><span>${esc(w.method)} · ${esc(w.masked)}<small>${esc(w.name)}</small></span><em></em><i>${esc(CM.when(w.created_at))}</i><b></b></div>`).join('')}</div>`
          : `<p class="cm-empty sm">${ico('receipt')}No saved payout details.</p>`}
        <div class="cm-sec"><span>${ico('send')}Blue withdrawals</span><em>${p.withdrawals.length}</em></div>
        ${p.withdrawals.length ? `<div class="ud-ledger">${p.withdrawals.map((w) => `<div><span>${esc(w.method)} · ${esc(w.masked)}<small>${num(w.blue, 2)} Blue${w.reference ? ' · ref ' + esc(w.reference) : ''}</small></span>${pill(w.status)}<i>${esc(CM.when(w.created_at))}</i><b class="down">₱${num(w.php, 2)}</b></div>`).join('')}</div>`
          : `<p class="cm-empty sm">${ico('send')}No Blue withdrawals yet.</p>`}`);
      box.querySelector('[data-pald-level10]')?.addEventListener('click', async (e) => {
        await act(e.currentTarget, { app: 'paldearn', action: 'pald_quick_level10', id: U.id }, {
          label: 'Setting level', done: 'Level set to 10',
          confirm: p.level >= 10 ? null : 'Set this PaldEarn player to level 10? Their XP will be raised to the level 10 threshold and existing progress will be kept.',
          after: async () => { await panePald(box); }
        });
      });
    }

    /* Message — one-person mode of Bot Broadcast: same queue, same history,
       media, buttons, silent and protected, previewed as Telegram draws it. */
    async function paneMessage(box) {
      const tg = Number(U.telegram) > 0;
      if (APP !== 'tracearn' && (U.managed || !tg)) {
        box.innerHTML = frame('Message', '', `<div class="cm-alert warn">${ico('info')}<span>${U.managed ? 'A managed account has no real person behind it, so there is nobody to message.' : 'This account never linked Telegram, so no bot can reach it.'}</span></div>`);
        return;
      }
      if (APP === 'tracearn' || !opts.broadcastsApi) {
        box.innerHTML = frame('Message', APP==='tracearn'?'local inbox · title 40, message 146 characters':'plain text through the app’s bot', `<label class="cm-f"><span>${ico('text')}Title</span><input data-f="title" maxlength="160"></label>
          <label class="cm-f"><span>${ico('msg')}Message</span><textarea data-f="body" rows="5" maxlength="3000"></textarea></label>`, `<button type="button" class="cm-btn primary" data-go>${ico('send')}<span>Send</span></button>`);
        box.querySelector('[data-go]').onclick = (e) => {
          const title = box.querySelector('[data-f="title"]').value.trim();
          if (!title) return say('error', 'Give the message a title.');
          act(e.currentTarget, { action: 'send_message', id: U.id, title, body: box.querySelector('[data-f="body"]').value.trim() }, { label: 'Sending', done: 'Sent', keepPane: true });
        };
        return;
      }
      box.innerHTML = frame('Message', 'through the bot · appears in Bot Broadcast history', '<div class="cm-skel"><i></i></div>');
      const bpost = (body) => CM.must(opts.broadcastsApi, body instanceof FormData ? body : { csrf_token: CSRF, ...body }, { csrf: CSRF, timeout: 90000 });
      try { BOTS = BOTS || (await bpost({ operation: 'overview' })).bots || []; } catch (e) { BOTS = []; }
      if (TAB !== 'message') return;
      const ready = BOTS.filter((b) => b.ready);
      const own = META.bot && ready.some((b) => b.slug === META.bot) ? META.bot : (ready[0] || {}).slug || '';
      box.innerHTML = frame('Message', 'through the bot · appears in Bot Broadcast history', `
        <div class="ud-msg"><div class="ud-msg-form">
          <label class="cm-f"><span>${ico('send')}Send with</span><select data-f="bot">${BOTS.map((b) => `<option value="${esc(b.slug)}"${b.slug === own ? ' selected' : ''}${b.ready ? '' : ' disabled'}>${esc(b.label)} · @${esc(b.username)}${b.ready ? '' : ' (no token)'}</option>`).join('') || '<option value="">No bot configured</option>'}</select></label>
          <label class="cm-f"><span>${ico('text')}Title</span><input data-f="title" maxlength="120" placeholder="Shown in bold at the top"></label>
          <label class="cm-f"><span>${ico('msg')}Message</span><textarea data-f="message" rows="4" maxlength="3500" placeholder="What ${esc(U.name)} should read"></textarea></label>
          <div data-media></div><div data-buttons></div>
          <div class="ud-line">${sw('silent', false, 'Silent')}${sw('protect', false, 'Protected')}</div>
        </div><div class="ud-msg-pv"><div class="cm-phone" data-pv></div></div></div>
        ${U.bot_subscriber ? '' : `<p class="cm-hint">${ico('info')}<span>${esc(U.name)} is not recorded as a subscriber — Telegram may refuse the message if they never pressed Start.</span></p>`}`,
        `<button type="button" class="cm-btn primary" data-go>${ico('send')}<span>Send to ${esc(U.name)}</span></button>`);
      const f = (k) => box.querySelector(`[data-f="${k}"]`);
      const pv = () => {
        const bot = BOTS.find((b) => b.slug === f('bot').value) || {};
        CM.preview(box.querySelector('[data-pv]'), { slug: META.slug, label: bot.label || 'Bot', username: bot.username || '', title: f('title').value.trim(), body: f('message').value.trim(),
          media: media.first(), mediaCount: media.count(), buttons: buttons.get(), columns: 1, context: 'to ' + U.name });
      };
      const media = CM.mediaPicker(box.querySelector('[data-media]'), { max: 5, onChange: pv });
      // Auto Start <App> for the sending bot and every other app (2026-11-25), like every other bot editor.
      const buttons = CM.buttons(box.querySelector('[data-buttons]'), { types: ['open_app', 'tutorial', 'link', 'share_invite'], max: 4, noColumns: true, onChange: pv,
        bots: () => BOTS.filter((b) => b.slug !== f('bot').value).map((b) => ({ slug: b.slug, label: b.label })),
        self: () => BOTS.find((b) => b.slug === f('bot').value) || { slug: f('bot').value } });
      ['bot', 'title', 'message'].forEach((k) => f(k).addEventListener('input', pv));
      f('bot').addEventListener('change', () => { buttons.repaint(); pv(); });
      pv();
      box.querySelector('[data-go]').onclick = (e) => {
        const title = f('title').value.trim(), message = f('message').value.trim();
        if (!f('bot').value) return say('error', 'No bot with a token can send this yet.');
        if (!title && !message && !media.count()) { f('title').classList.add('cm-bad'); return say('error', 'Write a title or a message.'); }
        const bad = buttons.validate();
        if (bad) { buttons.mark(bad); return say('error', bad.message); }
        const fd = new FormData();
        fd.append('operation', 'save'); fd.append('csrf_token', CSRF); fd.append('bot', f('bot').value);
        fd.append('title', title); fd.append('message', message);
        fd.append('target_telegram_id', String(U.telegram)); fd.append('target_label', U.name + ' · ' + (APPS[APP] || APP) + ' #' + U.id);
        fd.append('buttons_json', JSON.stringify(buttons.get())); fd.append('button_columns', '1');
        if (box.querySelector('[data-sw="silent"]').checked) fd.append('silent', '1');
        if (box.querySelector('[data-sw="protect"]').checked) fd.append('protect', '1');
        media.files().forEach((file) => fd.append('media[]', file, file.name));
        act(e.currentTarget, () => bpost(fd), {
          label: 'Sending', done: 'Message sent',
          confirm: { tone: 'primary', icon: 'send', kicker: 'PRIVATE MESSAGE', title: `Send this to ${U.name}?`, message: 'Delivered by the bot to this person only. It appears in Bot Broadcast history.', confirmText: 'Send',
            facts: [['To', U.name + ' · ' + U.telegram], ['Bot', (BOTS.find((b) => b.slug === f('bot').value) || {}).label || ''], ['Media', String(media.count())]] },
          after: async () => { f('title').value = ''; f('message').value = ''; media.reset([]); buttons.set([]); pv(); },
        });
      };
    }

    /* Profile — name (and Hearnify's @username) plus the picture. */
    function paneProfile(box) {
      box.innerHTML = frame('Profile', 'what other members see', `
        <div class="ud-photo">${img(U.avatar)}<div><b>Picture</b><small>JPG, PNG, WebP or GIF · up to 5 MB</small>
          <button type="button" class="cm-btn ghost" data-pick>${ico('upload')}<span>Replace</span></button><input type="file" data-file accept="image/jpeg,image/png,image/webp,image/gif" hidden></div></div>
        ${META.features.handle
          ? `<label class="cm-f"><span>${ico('user')}Public username <em>shown on boards · without @</em></span><input data-f="handle" maxlength="60" value="${esc(U.handle || '')}" placeholder="empty = first name is shown"></label>
             <label class="cm-f"><span>${ico('text')}First name</span><input data-f="name" maxlength="80" value="${esc(U.first_name || U.name)}"></label>`
          : `<label class="cm-f"><span>${ico('text')}Display name</span><input data-f="name" maxlength="80" value="${esc(U.name)}"></label>`}
        <p class="cm-hint">${ico('eye')}<span>Other members see it masked on public boards — for example ${esc(CM.maskName(U.name))}.</span></p>`,
        `<button type="button" class="cm-btn primary" data-go>${ico('check')}<span>Save profile</span></button>`);
      const file = box.querySelector('[data-file]');
      box.querySelector('[data-pick]').onclick = () => file.click();
      file.onchange = () => {
        const f = file.files[0]; if (!f) return;
        if (f.size > 5 * 1048576) { say('error', 'Choose an image up to 5 MB.'); file.value = ''; return; }
        const fd = new FormData();
        fd.append('app', APP); fd.append('action', 'upload_avatar'); fd.append('id', String(U.id)); fd.append('csrf_token', CSRF); fd.append('avatar', f);
        act(box.querySelector('[data-pick]'), () => post(fd), { label: 'Uploading', done: 'Picture updated' });
      };
      box.querySelector('[data-go]').onclick = (e) => {
        const name = box.querySelector('[data-f="name"]').value.trim();
        if (!name) return say('error', 'A name is required.');
        act(e.currentTarget, { action: 'save_profile', id: U.id, name, handle: box.querySelector('[data-f="handle"]')?.value.trim() || '' }, { label: 'Saving', done: 'Profile saved' });
      };
    }

    /* Access — status (each app's own set) and, for Learnify, the password. */
    function paneAccess(box) {
      const f = META.features, list = f.status || [];
      const canPw = f.password && !U.managed;
      box.innerHTML = frame('Access', 'takes effect immediately', `
        ${list.length ? `<div class="cm-card"><div class="cm-card-h">${ico('shield')}<b>Status</b><small>now ${esc(U.status)}</small></div>
          <div data-status></div>
          <label class="cm-f"><span>${ico('msg')}Reason <em>optional</em></span><input data-f="reason" maxlength="160" placeholder="Kept in the log${APP === 'learnify' ? ' and shown to the member' : ''}"></label>
          <div class="cm-card-f"><button type="button" class="cm-btn" data-go="status">${ico('check')}<span>Save status</span></button></div></div>` : ''}
        ${canPw ? `<div class="cm-card"><div class="cm-card-h">${ico('key')}<b>Password</b><small>replaces the current one</small></div>
          <div class="ud-pw"><input data-f="pw" type="password" minlength="6" maxlength="128" autocomplete="new-password" placeholder="At least 6 characters">
            <button type="button" class="cm-ib" data-pw="gen" title="Generate">${ico('wand')}</button><button type="button" class="cm-ib" data-pw="eye" title="Show">${ico('eye')}</button><button type="button" class="cm-ib" data-pw="copy" title="Copy">${ico('copy')}</button></div>
          <div class="cm-card-f"><button type="button" class="cm-btn" data-go="pw">${ico('key')}<span>Replace password</span></button></div></div>` : ''}
        ${!list.length && !canPw ? `<p class="cm-empty">${ico('shield')}${esc(META.label)} keeps no status or password for this account.</p>` : ''}`, '');
      const seg = list.length ? CM.seg(box.querySelector('[data-status]'), list.map((s) => [s, cap(s), s === 'active' ? 'check' : 'lock']), U.status) : null;
      const pw = box.querySelector('[data-f="pw"]');
      box.querySelectorAll('[data-pw]').forEach((b) => b.onclick = async () => {
        if (b.dataset.pw === 'gen') { const a = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789'; const r = crypto.getRandomValues(new Uint32Array(12)); pw.value = Array.from(r, (x) => a[x % a.length]).join(''); pw.type = 'text'; }
        if (b.dataset.pw === 'eye') pw.type = pw.type === 'text' ? 'password' : 'text';
        if (b.dataset.pw === 'copy' && pw.value) { try { await navigator.clipboard.writeText(pw.value); say('ok', 'Copied — share it through a channel you trust.'); } catch (_) { say('error', 'The browser blocked the clipboard.'); } }
      });
      box.querySelectorAll('[data-go]').forEach((b) => b.onclick = () => {
        if (b.dataset.go === 'status') {
          const status = seg.get();
          if (status === U.status) return say('ok', 'Already ' + status + '.');
          act(b, { action: 'set_status', id: U.id, status, reason: box.querySelector('[data-f="reason"]').value.trim() }, {
            label: 'Saving', done: 'Status saved',
            confirm: status !== 'active' ? { tone: 'warn', icon: 'shield', kicker: 'RESTRICT', title: `Set ${U.name} to ${status}?`, message: 'They lose access until it is set back to active.', confirmText: 'Do it' } : null,
          });
        } else {
          if (pw.value.length < 6) { pw.classList.add('cm-bad'); return say('error', 'Use at least 6 characters.'); }
          act(b, { action: 'reset_password', id: U.id, password: pw.value }, {
            label: 'Replacing', done: 'Password replaced', keepPane: true,
            confirm: { tone: 'warn', icon: 'key', kicker: 'CREDENTIAL RESET', title: 'Replace this password?', message: 'The current password stops working immediately. Tell the member through a channel you trust.', confirmText: 'Replace' },
          });
        }
      });
    }

    /* Delete — typed name; a managed account is removed through its own path. */
    function paneDanger(box) {
      const man = !!U.managed;
      box.innerHTML = frame(man ? 'Remove managed account' : 'Delete account', 'cannot be undone', `
        <div class="cm-alert ${man ? 'warn' : 'bad'}">${ico('alert')}<span>${man
          ? (APP === 'hearnify' ? 'Hearnify keeps the row archived because payout history points at it. It disappears from boards and can never sign in.' : 'The managed account is deleted from ' + esc(APPS[APP]) + '. Its seeded payouts stay in the history.')
          : `Everything this account owns in ${esc(APPS[APP])} goes with it — balances, ledgers, withdrawals, referrals. This is a real player.`}</span></div>
        <label class="cm-f"><span>${ico('key')}Type <b>${esc(U.name)}</b> to confirm</span><input data-f="confirm" autocomplete="off" spellcheck="false"></label>`,
        `<button type="button" class="cm-btn danger" data-go>${ico('trash')}<span>${man ? 'Remove' : 'Delete permanently'}</span></button>`);
      box.querySelector('[data-go]').onclick = (e) => {
        const typed = box.querySelector('[data-f="confirm"]').value.trim();
        if (typed !== U.name) { box.querySelector('[data-f="confirm"]').classList.add('cm-bad'); return say('error', 'Type the exact name to confirm.'); }
        act(e.currentTarget, man ? { action: 'managed_remove', id: U.id } : { action: 'delete_user', id: U.id, confirmation: typed }, {
          label: man ? 'Removing' : 'Deleting', done: man ? 'Removed' : 'Deleted',
          confirm: { tone: 'danger', icon: 'trash', kicker: man ? 'REMOVE' : 'PERMANENT DELETE', title: `${man ? 'Remove' : 'Delete'} ${U.name}?`, message: 'This cannot be undone.', confirmText: man ? 'Remove' : 'Delete' },
          after: async () => { changed = true; await m.close(true); },
        });
      };
    }

    return { open, close: () => m.close(true), el: host };
  }

  /* ========================================================= NEW MANAGED */
  function newManaged(opts) {
    const apps = (opts.apps || Object.keys(APPS)).filter((a) => APPS[a]);
    const CSRF = opts.csrf;
    const host = document.createElement('div');
    host.className = 'dash-modal cm-modal';
    host.setAttribute('aria-hidden', 'true');
    host.innerHTML = `<div class="modal-backdrop" data-cm-dismiss></div>
      <section class="modal-dialog cm-dialog sm" role="dialog" aria-modal="true" tabindex="-1">
        <header class="cm-top"><div class="cm-top-id"><span>OPERATOR ACCOUNT</span><h3>New managed account</h3></div>
          <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close">${ico('x')}</button></header>
        <div class="cm-body" data-b></div>
        <footer class="cm-foot"><p class="cm-msg" data-msg role="status"></p><button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button>
          <button type="button" class="cm-btn primary" data-go>${ico('check')}<span>Create</span></button></footer></section>`;
    (opts.container || document.body).appendChild(host);
    const m = CM.modal(host);
    const B = host.querySelector('[data-b]'), msg = host.querySelector('[data-msg]'), go = host.querySelector('[data-go]');
    const dget = (o) => CM.must(withQ(opts.dummyApi, o), {}, { method: 'GET', timeout: 20000 });
    const dpost = (body) => CM.must(opts.dummyApi, body instanceof FormData ? body : { csrf_token: CSRF, ...body }, { csrf: CSRF, timeout: 120000 });
    let app = apps[0], mode = 'one', photo = null;

    function paint() {
      B.innerHTML = `<div class="cm-stack">
        <p class="cm-intro">${ico('shield')}<span>Plays like a member of <b>${esc(APPS[app])}</b> but belongs to nobody: no Telegram identity, an unusable password, never an admin. Use it to seed a ranking or the live withdrawals.</span></p>
        ${apps.length > 1 ? `<div class="ud-apppick">${apps.map((a) => `<button type="button" data-app="${a}" class="${a === app ? 'on' : ''}">${CM.logo(a, APPS[a], 'sm')}<span>${esc(APPS[a])}</span></button>`).join('')}</div>` : ''}
        ${opts.dummyApi ? `<div data-mode></div>` : ''}
        ${mode === 'one' ? `
          <label class="cm-f"><span>${ico('user')}Display name</span><span class="ud-pw"><input data-f="name" maxlength="40" placeholder="juandela">${opts.dummyApi ? `<button type="button" class="cm-ib" data-dice title="Suggest a believable name">${ico('sparkle')}</button>` : ''}</span></label>
          <div class="cm-row2"><label class="cm-f"><span>${ico('bolt')}Starting points</span><input data-f="points" type="number" min="0" step="1" value="0"></label>
          <label class="cm-f"><span>${ico('globe')}Country</span><select data-f="country">${COUNTRIES.map(([c, l]) => `<option value="${c}">${esc(l)}</option>`).join('')}</select></label></div>
          <div class="ud-photo sm">${photo ? `<img src="${esc(photo.url)}" alt="">` : `<span class="ud-ph">${ico('image')}</span>`}<div><b>Picture</b><small>optional · shown on boards</small>
            <button type="button" class="cm-btn ghost" data-pick>${ico('upload')}<span>${photo ? 'Change' : 'Choose'}</span></button><input type="file" data-file accept="image/jpeg,image/png,image/webp,image/gif" hidden></div></div>`
        : `<div class="cm-row2"><label class="cm-f"><span>${ico('users')}How many</span><input data-f="count" type="number" min="1" max="25" value="5"></label>
          <label class="cm-f"><span>${ico('globe')}Country</span><select data-f="country">${COUNTRIES.map(([c, l]) => `<option value="${c}">${esc(l)}</option>`).join('')}</select></label></div>
          <div class="cm-row2"><label class="cm-f"><span>${ico('down')}Points from</span><input data-f="min" type="number" min="0" value="0"></label>
          <label class="cm-f"><span>${ico('up')}Points to</span><input data-f="max" type="number" min="0" value="5000"></label></div>
          <p class="cm-hint">${ico('sparkle')}<span>Each gets a different believable name and a random starting balance in that range.</span></p>`}
        </div>`;
      CM.bindLogos(B);
      if (opts.dummyApi) CM.seg(B.querySelector('[data-mode]'), [['one', 'One account', 'user'], ['batch', 'Batch', 'users']], mode, (v) => { mode = v; paint(); });
      B.querySelectorAll('[data-app]').forEach((b) => b.onclick = () => { app = b.dataset.app; paint(); });
      go.querySelector('span').textContent = mode === 'one' ? 'Create' : 'Create batch';
      B.querySelector('[data-dice]')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;   // null once the await below yields
        btn.disabled = true;
        try { B.querySelector('[data-f="name"]').value = (await dget({ view: 'suggest', app })).name; } catch (err) { CM.status(msg, 'error', err.message); }
        btn.disabled = false;
      });
      const file = B.querySelector('[data-file]');
      if (file) {
        B.querySelector('[data-pick]').onclick = () => file.click();
        file.onchange = () => {
          const f = file.files[0]; if (!f) return;
          if (f.size > 5 * 1048576) return CM.status(msg, 'error', 'Choose an image up to 5 MB.');
          if (photo) URL.revokeObjectURL(photo.url);
          photo = { file: f, url: URL.createObjectURL(f) };
          // Only the preview changes — what was typed stays where it is.
          const slot = B.querySelector('.ud-photo').firstElementChild;
          slot.outerHTML = `<img src="${esc(photo.url)}" alt="">`;
          B.querySelector('[data-pick] span').textContent = 'Change';
        };
      }
    }
    go.onclick = async () => {
      CM.status(msg, '', '');
      const val = (k) => (B.querySelector(`[data-f="${k}"]`) || {}).value || '';
      if (mode === 'one') {
        const name = val('name').trim();
        if (name.length < 3) { B.querySelector('[data-f="name"]').classList.add('cm-bad'); return CM.status(msg, 'error', 'Use a name of at least 3 characters.'); }
        const out = await CM.run({ trigger: go, label: 'Creating', done: 'Account created', fail: 'Not created',
          task: async () => {
            const body = { action: opts.dummyApi ? 'create' : 'managed_create', app, username: name, points: val('points') || '0', country: val('country') || 'PH' };
            const r = opts.dummyApi ? await dpost(body) : await CM.must(opts.api, { csrf_token: CSRF, ...body }, { csrf: CSRF });
            if (photo && r.id && opts.api) {
              const fd = new FormData();
              fd.append('app', app); fd.append('action', 'upload_avatar'); fd.append('id', String(r.id)); fd.append('csrf_token', CSRF); fd.append('avatar', photo.file);
              try { await CM.must(opts.api, fd, { csrf: CSRF }); } catch (e) { r.message += ' (picture not saved: ' + e.message + ')'; }
            }
            return r;
          } });
        if (!out.ok) { if (out.error) CM.status(msg, 'error', out.error.message); return; }
        await m.close(true);
        opts.onCreated && opts.onCreated(app, [Number(out.result.id)], out.result);
      } else {
        const count = Number(val('count')), min = Number(val('min')), max = Number(val('max'));
        if (!(count >= 1 && count <= 25)) return CM.status(msg, 'error', 'Create between 1 and 25 at a time.');
        if (min < 0 || max < min) return CM.status(msg, 'error', 'Put the lower number first.');
        const out = await CM.run({ trigger: go, label: `Creating ${count}`, done: 'Batch created', fail: 'Not created',
          task: () => dpost({ action: 'batch', app, count, min_points: min, max_points: max, country: val('country') || 'PH' }) });
        if (!out.ok) { if (out.error) CM.status(msg, 'error', out.error.message); return; }
        await m.close(true);
        opts.onCreated && opts.onCreated(app, (out.result.created || []).map((x) => Number(x.id)), out.result);
      }
    };
    return {
      open(forApp) {
        if (forApp && apps.includes(forApp)) app = forApp;
        mode = 'one'; if (photo) URL.revokeObjectURL(photo.url); photo = null;
        CM.status(msg, '', ''); paint(); m.open();
        setTimeout(() => B.querySelector('[data-f="name"]')?.focus(), 40);
      },
    };
  }

  /* ================================================================ LIST */
  function mount(host, opts) {
    const app = opts.app;
    const API = opts.api || 'api/app-users.php';
    const get = (params) => CM.must(withQ(API, { app, ...params }), {}, { method: 'GET', timeout: 30000 });
    const saved = LS.get('dir:' + app, {});
    const S = { q: '', filter: saved.filter || 'all', sort: saved.sort || 'new', page: 1, limit: saved.limit || 12 };
    let DATA = { rows: [], pagination: { page: 1, pages: 1, total: 0 }, stats: {} }, META = null, busy = false, again = false, timer = 0;

    host.innerHTML = `<div class="ud">
      <div class="ud-kpis" data-k></div>
      <div class="ud-bar">
        <label class="ud-search">${ico('search')}<input data-q type="search" autocomplete="off" placeholder="Search name, id, Telegram${app === 'learnify' ? ', email' : ''}…" aria-label="Search accounts"><kbd>/</kbd></label>
        <label class="ud-sel" title="Show"><span>${ico('list')}</span><select data-filter aria-label="Filter"></select></label>
        <label class="ud-sel" title="Sort"><span>${ico('up')}</span><select data-sort aria-label="Sort"></select></label>
        <label class="ud-sel" title="Rows per page"><span>${ico('grid')}</span><select data-limit aria-label="Rows per page">${[12, 25, 50, 100].map((n) => `<option value="${n}">${n}</option>`).join('')}</select></label>
        <span class="cm-grow"></span>
        <button type="button" class="cm-ib" data-export title="Export this view as CSV">${ico('down')}</button>
        <button type="button" class="cm-ib" data-reload title="Reload">${ico('sync')}</button>

      </div>
      <div class="ud-chipsrow" data-chips></div>
      <div class="ud-table-wrap"><table class="ud-table"><thead><tr>
        <th>User</th><th>Contact</th><th>Balances</th><th data-acth>Activity</th><th>Status</th><th>Apps</th><th>Joined</th><th></th>
      </tr></thead><tbody data-rows><tr><td colspan="8" class="ud-empty">${ico('sync')}Loading…</td></tr></tbody></table></div>
      <footer class="ud-pager"><span data-sum>—</span><nav>
        <button type="button" class="cm-ib" data-first aria-label="First page">${ico('back')}${ico('back', 'dbl')}</button>
        <button type="button" class="cm-ib" data-prev aria-label="Previous page">${ico('back')}</button>
        <span data-page>1 / 1</span>
        <button type="button" class="cm-ib" data-next aria-label="Next page">${ico('chev')}</button></nav></footer></div>`;
    const $ = (s) => host.querySelector(`[${s}]`);

    const sh = sheet({ ...opts, container: host, onChange: () => load() });
    const nm = newManaged({ apps: [app], csrf: opts.csrf, dummyApi: opts.dummyApi, api: API, container: host,
      onCreated: async (a, ids) => { S.filter = 'managed'; S.page = 1; await load(); if (ids.length === 1) sh.open(app, ids[0], opts.app === 'learnify' || opts.app === 'hearnify' ? 'autobot' : 'balance'); } });

    async function load() {
      if (busy) { again = true; return; }
      busy = true;
      host.querySelector('.ud-table-wrap').classList.add('busy');
      try {
        DATA = await get({ q: S.q, filter: S.filter, sort: S.sort, page: S.page, limit: S.limit });
        META = DATA.meta || META;
        LS.set('dir:' + app, { filter: S.filter, sort: S.sort, limit: S.limit });
        paint();
      } catch (e) {
        $('data-rows').innerHTML = `<tr><td colspan="8" class="ud-empty bad">${ico('alert')}${esc(e.message)}</td></tr>`;
      } finally {
        busy = false; host.querySelector('.ud-table-wrap').classList.remove('busy');
        if (again) { again = false; load(); }
      }
    }

    function kpis() {
      const s = DATA.stats || {}, cur = (META?.currencies?.points?.label || 'points');
      const cell = (i, n, l, cls, f) => `<button type="button" class="cm-kpi ${cls || ''}${f && S.filter === f ? ' on' : ''}" ${f ? `data-kf="${f}"` : 'disabled'}>${ico(i)}<span><b>${esc(String(n))}</b><small>${esc(l)}</small></span></button>`;
      $('data-k').innerHTML = [
        cell('users', nf(s.total || 0), 'accounts', '', 'all'),
        cell('check', nf(s.online || 0), 'online now', s.online ? 'ok' : '', 'online'),
        cell('clock', nf(s.active_5d || 0), 'active in 5 days', '', 'active_5d'),
        cell('user', '+' + nf(s.new_7d || 0), 'joined this week', s.new_7d ? 'ok' : '', 'new_7d'),
        cell('bolt', nf(s.points || 0), cur + ' held', '', ''),
        META?.features?.autobot ? cell('sparkle', nf(s.autobot || 0), 'Auto Bots running', s.autobot ? 'info' : '', 'autobot') : '',
        cell('shield', nf(s.managed || 0), 'managed accounts', s.managed ? 'warn' : '', 'managed'),
      ].join('');
      host.querySelectorAll('[data-kf]').forEach((b) => b.onclick = () => { S.filter = b.dataset.kf; S.page = 1; load(); });
    }
    function badges(r) {
      const b = [];
      if (r.archived) b.push('<span class="ud-badge managed">ARCHIVED</span>');
      else if (r.managed) b.push('<span class="ud-badge managed" title="Created by an operator">MANAGED</span>');
      if (r.autobot) b.push('<span class="ud-badge bot">AUTO BOT</span>');
      if (r.is_admin) b.push('<span class="ud-badge admin">ADMIN</span>');
      return b.join('');
    }
    function row(r) {
      const act = META?.activity || { short: 'activity' }, tg = Number(r.telegram) > 0;
      const apps = [app, ...(r.apps || [])];
      return `<tr data-open="${r.id}" tabindex="0">
        <td data-label="User"><span class="ud-person">${img(r.avatar)}<span><b>${esc(r.name)}${badges(r)}</b><small>#${r.id}${r.handle ? ' · ' + esc(r.handle) : ''}</small></span></span></td>
        <td data-label="Contact">${tg ? `<b>${ico('send')}${esc(r.telegram)}</b><small>${r.contact ? esc(r.contact) : 'Telegram'}</small>` : `<b class="ud-dim">${r.managed ? 'Managed' : 'No Telegram'}</b><small>${r.contact ? esc(r.contact) : (r.managed ? 'no real person' : 'not linked')}</small>`}</td>
        <td data-label="Balances"><span class="ud-bals">${(r.balances || []).map((b) => `<span title="${esc(b.label)}">${img(b.icon)}${money(b)}</span>`).join('') || '—'}</span></td>
        <td data-label="${esc(cap(act.label || 'Activity'))}"><b>${nf(r.activity)}</b><small>${esc(act.short)}${r.streak ? ' · ' + r.streak + 'd streak' : ''}</small></td>
        <td data-label="Status"><span class="ud-status ${r.online ? 'online' : 'offline'}"><i></i>${r.online ? 'Online' : 'Offline'}</span>${String(r.status) !== 'active' ? `<small class="ud-flag">${esc(r.status)}</small>` : ''}</td>
        <td data-label="Apps"><span class="ud-apps">${apps.map((a) => `<span title="${esc(APPS[a] || a)}">${CM.logo(a, APPS[a] || a, 'sm')}</span>`).join('')}</span></td>
        <td data-label="Joined"><b>${esc(day(r.created_at))}</b><small>${r.last_seen ? 'seen ' + esc(CM.ago(r.last_seen)) : 'never seen'}</small></td>
        <td class="ud-go"><button type="button" class="cm-ib" aria-label="Open ${esc(r.name)}">${ico('chev')}</button></td></tr>`;
    }
    function paint() {
      kpis();
      const f = $('data-filter'), so = $('data-sort');
      if (!f.options.length) f.innerHTML = Object.entries(META?.filters || {}).map(([k, l]) => `<option value="${esc(k)}">${esc(l)}</option>`).join('');
      if (!so.options.length) so.innerHTML = Object.entries(META?.sorts || {}).map(([k, l]) => `<option value="${esc(k)}">${esc(l)}</option>`).join('');
      f.value = DATA.filter || S.filter; S.filter = f.value;
      so.value = DATA.sort || S.sort; so.disabled = S.filter === 'high_points' || S.filter === 'inactive_5d';
      $('data-limit').value = String(S.limit);
      $('data-acth').textContent = cap(META?.activity?.label || 'Activity');
      const chips = [];
      if (S.filter !== 'all') chips.push(`<button type="button" class="cm-chip on" data-clear="filter">${ico('list')}${esc(META?.filters?.[S.filter] || S.filter)}${ico('x')}</button>`);
      if (S.q) chips.push(`<button type="button" class="cm-chip on" data-clear="q">${ico('search')}“${esc(S.q)}”${ico('x')}</button>`);
      $('data-chips').innerHTML = chips.join('');
      $('data-chips').hidden = !chips.length;
      host.querySelectorAll('[data-clear]').forEach((b) => b.onclick = () => { if (b.dataset.clear === 'q') { S.q = ''; $('data-q').value = ''; } else S.filter = 'all'; S.page = 1; load(); });
      const rows = DATA.rows || [];
      $('data-rows').innerHTML = rows.length ? rows.map(row).join('')
        : `<tr><td colspan="8" class="ud-empty">${ico('users')}${S.q || S.filter !== 'all' ? 'No account matches that search.' : 'No accounts yet.'}</td></tr>`;
      CM.bindLogos($('data-rows'));
      const p = DATA.pagination || { page: 1, pages: 1, total: 0, limit: S.limit };
      const from = (p.page - 1) * p.limit + 1, to = Math.min(p.total, p.page * p.limit);
      $('data-sum').textContent = p.total ? `${nf(from)}–${nf(to)} of ${nf(p.total)}${S.q ? ` matching “${S.q}”` : ''}` : 'Nothing to show';
      $('data-page').textContent = `${p.page} / ${p.pages}`;
      $('data-first').disabled = $('data-prev').disabled = p.page <= 1;
      $('data-next').disabled = p.page >= p.pages;
      host.querySelectorAll('[data-open]').forEach((el) => {
        el.onclick = () => sh.open(app, Number(el.dataset.open));
        el.onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); sh.open(app, Number(el.dataset.open)); } };
      });
    }

    const q = $('data-q');
    q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { S.q = q.value.trim(); S.page = 1; load(); }, 300); });
    q.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); S.q = q.value.trim(); S.page = 1; load(); } if (e.key === 'Escape') { q.value = ''; S.q = ''; load(); } });
    $('data-filter').onchange = () => { S.filter = $('data-filter').value; S.page = 1; load(); };
    $('data-sort').onchange = () => { S.sort = $('data-sort').value; S.page = 1; load(); };
    $('data-limit').onchange = () => { S.limit = Number($('data-limit').value); S.page = 1; load(); };
    $('data-first').onclick = () => { S.page = 1; load(); };
    $('data-prev').onclick = () => { if (S.page > 1) { S.page--; load(); } };
    $('data-next').onclick = () => { if (S.page < (DATA.pagination?.pages || 1)) { S.page++; load(); } };
    $('data-reload').onclick = () => load();
    // Managed accounts were removed on 2026-10-23: the apps hold real players only, so there is nothing to create.
    $('data-export').onclick = () => { window.location.href = withQ(API, { app, action: 'export', q: S.q, filter: S.filter, sort: S.sort }); };
    // "/" jumps to search, as in most admin tables; never while typing elsewhere.
    const slash = (e) => {
      if (!document.contains(host)) return document.removeEventListener('keydown', slash);
      if (e.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '') && !document.querySelector('.dash-modal.open')) { e.preventDefault(); q.focus(); }
    };
    document.addEventListener('keydown', slash);

    load().then(() => { if (Number(opts.openId) > 0) sh.open(app, Number(opts.openId), opts.openTab || undefined); });
    return { reload: load, open: (id, tab) => sh.open(app, id, tab), sheet: sh };
  }

  window.UD = {
    v: 2, mount, sheet, newManaged, panels,
    /* UD.extend('hearnify', { key, label, hint, icon, when(user), render(ctx) })
       ctx = { user, host, csrf, app, reload(), status(type, message) }. */
    extend(app, panel) { (panels[app] = panels[app] || []).push(panel); },
  };
})();

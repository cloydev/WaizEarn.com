/*
 * HfBoard — one form, one table, one Save (2026-09-22).
 *
 * The Learnify Weekly Ranking layout, shared by every Hearnify management
 * modal, so an admin reads a whole board at a glance instead of scrolling a
 * stack of separately-saved cards. A board is a <form data-hf-board="name">:
 *
 *   - named controls outside the rows are the board's settings;
 *   - every <tr data-row> is one row; its [data-f] controls are its fields
 *     (a checkbox posts 1 or 0);
 *   - a <tr class="hfb-band" data-band-for="#tbodyId"> fills every row of that
 *     tbody live, through its [data-band-f] controls ("11–30 each");
 *   - [data-hfb-add] clones the form's <template data-hfb-row> into the table;
 *   - [data-hfb-del] on a row removes it — a row that is already saved asks
 *     the page (opts.onDelete) first, a new one simply goes;
 *   - a <tr class="hfb-sub"> right after a row holds that row's less-used
 *     fields (text, links, dates); [data-hfb-more] shows or hides it;
 *   - opts.onlyChanged posts only rows that were edited or added, for boards
 *     whose rows can each be refused on their own (a started bonus card).
 *
 * Save posts {operation, board, settings, rows} ONCE. The server writes the
 * whole board in one transaction, so a bad row saves nothing at all.
 */
(() => {
  const value = el => el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value;

  // A row's detail row (tr.hfb-sub) is part of it.
  const subOf = tr => { const n = tr.nextElementSibling; return n && n.classList.contains('hfb-sub') ? n : null; };
  const rowOf = el => { const tr = el.closest('tr'); if (!tr) return null;
    if (tr.matches('tr[data-row]')) return tr;
    const p = tr.classList.contains('hfb-sub') ? tr.previousElementSibling : null;
    return p && p.matches('tr[data-row]') ? p : null; };

  function collect(form, opts) {
    opts = opts || {};
    const settings = {}, rows = [];
    form.querySelectorAll('[name]').forEach(el => {
      // Row and band controls use data-f / data-band-f; a [name] anywhere else
      // (a switch, or a one-row table of dials) is a board setting.
      if (el.closest('tr[data-row], tr.hfb-band, tr.hfb-sub') || el.disabled || el.closest('[data-hfb-ignore]')) return;
      if (el.type === 'radio' && !el.checked) return;
      settings[el.name] = value(el);
    });
    form.querySelectorAll('tr[data-row]').forEach(tr => {
      if (opts.onlyChanged && !tr.classList.contains('hfb-changed') && !tr.classList.contains('hfb-new')) return;
      const r = {};
      [tr, subOf(tr)].forEach(part => part && part.querySelectorAll('[data-f]').forEach(el => { r[el.dataset.f] = value(el); }));
      rows.push(r);
    });
    return { settings, rows };
  }

  const dirty = (form, on) => form.classList.toggle('hfb-dirty', !!on);

  function wireBands(form) {
    form.querySelectorAll('tr.hfb-band').forEach(band => {
      const target = form.querySelector(band.dataset.bandFor);
      if (!target) return;
      const note = band.querySelector('[data-band-note]');
      const fields = [...band.querySelectorAll('[data-band-f]')];
      const cells = f => [...target.querySelectorAll(`tr[data-row] [data-f="${f}"]`)];
      const sync = el => cells(el.dataset.bandF).forEach(x => {
        if (x.type === 'checkbox') x.checked = el.checked; else x.value = el.value;
      });
      // Places that no longer match are called out, never silently shown as one value.
      const check = () => {
        if (!note) return;
        const mixed = fields.some(el => new Set(cells(el.dataset.bandF).map(x => String(value(x)))).size > 1);
        note.textContent = mixed ? 'Mixed — see each place' : 'Every place';
        note.classList.toggle('mixed', mixed);
      };
      fields.forEach(el => ['input', 'change'].forEach(ev => el.addEventListener(ev, () => { sync(el); check(); })));
      ['input', 'change'].forEach(ev => target.addEventListener(ev, check));
      check();
    });
  }

  function addRow(form, opts) {
    const tpl = form.querySelector('template[data-hfb-row]');
    if (!tpl) return;
    const body = form.querySelector('tbody[data-hfb-body]') || form.querySelector('tbody');
    const frag = tpl.content.cloneNode(true);
    const tr = frag.querySelector('tr[data-row]') || frag.querySelector('tr');
    tr.classList.add('hfb-new');
    if (opts.onAdd) opts.onAdd(tr, body);
    body.appendChild(frag);
    const empty = form.querySelector('[data-hfb-empty]');
    if (empty) empty.remove();
    dirty(form, true);
    const first = tr.querySelector('input:not([type=hidden]):not([type=checkbox])');
    if (first) first.focus();
  }

  async function delRow(form, btn, opts) {
    const tr = btn.closest('tr');
    if (!tr) return;
    const drop = () => { const sub = subOf(tr); if (sub) sub.remove(); tr.remove(); };
    if (tr.classList.contains('hfb-new') || !opts.onDelete) { drop(); dirty(form, true); return; }
    if (await opts.onDelete(tr, btn)) drop();
  }

  function bind(form, opts) {
    if (!form || form.dataset.hfbBound) return;
    form.dataset.hfbBound = '1';
    opts = opts || {};
    const url = opts.url || 'api/hearnify/rewards.php';
    ['input', 'change'].forEach(ev => form.addEventListener(ev, e => {
      if (e.target.closest('[data-hfb-ignore]')) return;
      dirty(form, true);
      const tr = rowOf(e.target);
      if (tr) tr.classList.add('hfb-changed');
    }));
    wireBands(form);
    form.addEventListener('click', e => {
      const add = e.target.closest('[data-hfb-add]');
      if (add && form.contains(add)) { e.preventDefault(); addRow(form, opts); return; }
      const del = e.target.closest('[data-hfb-del]');
      if (del && form.contains(del)) { e.preventDefault(); delRow(form, del, opts); return; }
      const more = e.target.closest('[data-hfb-more]');
      if (more && form.contains(more)) {
        e.preventDefault();
        const sub = subOf(more.closest('tr'));
        if (sub) { sub.hidden = !sub.hidden; more.classList.toggle('on', !sub.hidden); more.setAttribute('aria-expanded', String(!sub.hidden)); }
      }
    });
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const m = form.querySelector('.form-message');
      if (m) { m.textContent = ''; m.className = 'form-message'; }
      const { settings, rows } = collect(form, opts);
      if (opts.onlyChanged && !rows.length && !Object.keys(settings).length) {
        if (m) { m.className = 'form-message'; m.textContent = 'Nothing has changed yet.'; }
        return;
      }
      // `flat` posts the settings as plain fields, for a section endpoint that
      // predates boards (the queue, the hidden requirement).
      const payload = opts.flat
        ? { ...(opts.extra || {}), ...settings, operation: opts.operation, csrf_token: opts.csrf }
        : { ...(opts.extra || {}), operation: opts.operation || 'save_board', board: form.dataset.hfBoard,
            settings, rows, csrf_token: opts.csrf };
      const outcome = await WaizUX.run({
        trigger: e.submitter || form.querySelector('[type=submit]'),
        label: 'Saving', done: opts.done || 'Saved', fail: opts.fail || 'Could not save',
        task: async () => {
          const r = await fetch(url, { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
          let j = null;
          try { j = await r.json(); } catch (_) { /* a non-JSON reply is reported below */ }
          if (!j || !j.success) throw new Error((j && j.message) || 'The board could not be saved.');
          return j;
        },
      });
      if (outcome.ok) {
        // Rows the server just created get their ids, so the next Save updates
        // them instead of inserting them a second time.
        const ids = (outcome.result && outcome.result.new_ids) || [];
        const fresh = [...form.querySelectorAll('tr[data-row].hfb-new')];
        fresh.forEach((tr, i) => {
          const idEl = tr.querySelector('[data-f="id"]');
          if (idEl && ids[i]) { idEl.value = ids[i]; tr.querySelectorAll('[data-hfb-del]').forEach(b => { b.dataset.hfbDel = ids[i]; }); }
          tr.classList.remove('hfb-new');
        });
        form.querySelectorAll('tr.hfb-changed').forEach(tr => tr.classList.remove('hfb-changed'));
        dirty(form, false);
        if (m) { m.className = 'form-message success'; m.textContent = (outcome.result && outcome.result.message) || 'Saved.'; }
        if (opts.after) opts.after(outcome.result);
      } else if (outcome.error && m) {
        m.className = 'form-message error';
        m.textContent = outcome.error.message;
      }
    });
  }

  window.HfBoard = { bind, collect };
})();

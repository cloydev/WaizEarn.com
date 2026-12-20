/* Waiz Link Studio — Company › Linktree (2026-11-15, v2): page manager, templates, assets, insights (+ sign-up inbox) and
   routes (+ connection check). The editor is link-studio-editor.js, loaded right after this file; it calls WLS.start().
   The dashboard's soft navigation re-runs both files, so a previous run is cleaned up first and every global listener
   checks that the studio is still on screen. */
(function () {
  'use strict';
  if (window.WLS && typeof window.WLS.cleanup === 'function') window.WLS.cleanup();
  var root = document.getElementById('wlStudio');
  if (!root) return;
  var API = root.getAttribute('data-api') || '';
  var WLS = window.WLS = { root: root, api: null, cleanups: [], B: null, view: 'manager' };
  WLS.cleanup = function () { WLS.cleanups.splice(0).forEach(function (f) { try { f(); } catch (e) {} }); };
  WLS.alive = function () { return document.body.contains(root); };

  /* ───────── tiny DOM kit ───────── */
  var PROPS = { value: 1, checked: 1, disabled: 1, selected: 1, hidden: 1, indeterminate: 1 };
  function h(tag, p, kids) {
    var e = document.createElement(tag);
    if (p) Object.keys(p).forEach(function (k) {
      var v = p[k];
      if (v == null || v === false && !PROPS[k]) return;
      if (k === 'class') e.className = v;
      else if (k === 'text') e.textContent = v;
      else if (k === 'html') e.innerHTML = v;            // static markup only (icons)
      else if (k.indexOf('on') === 0 && typeof v === 'function') e.addEventListener(k.slice(2), v);
      else if (PROPS[k]) e[k] = v;
      else e.setAttribute(k, v === true ? '' : String(v));
    });
    add(e, kids);
    return e;
  }
  function add(e, kids) {
    if (kids == null) return e;
    (Array.isArray(kids) ? kids : [kids]).forEach(function (c) {
      if (c == null || c === false) return;
      e.appendChild(typeof c === 'string' || typeof c === 'number' ? document.createTextNode(String(c)) : c);
    });
    return e;
  }
  var ICONS = {
    plus: '<path d="M12 5v14M5 12h14"/>', up: '<path d="M12 19V5M6 11l6-6 6 6"/>', dn: '<path d="M12 5v14M6 13l6 6 6-6"/>', back: '<path d="M15 5l-7 7 7 7"/>', next: '<path d="m9 5 7 7-7 7"/>',
    chev: '<path d="m7 10 5 5 5-5"/>', more: '<circle cx="5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/>',
    edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>', eye: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    eyeOff: '<path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6C3.8 8.4 2 12 2 12s3.6 7 10 7a9.6 9.6 0 0 0 4.2-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
    copy: '<rect x="8.5" y="8.5" width="12" height="12" rx="2.5"/><path d="M15.5 8.5V6A2.5 2.5 0 0 0 13 3.5H6A2.5 2.5 0 0 0 3.5 6v7A2.5 2.5 0 0 0 6 15.5h2.5"/>',
    trash: '<path d="M4 7h16M9 7V4.5h6V7M6.5 7l1 13h9l1-13"/>', undo: '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
    redo: '<path d="m15 14 5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/>', out: '<path d="M14 5h5v5M19 5l-8.5 8.5M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>',
    arrowOut: '<path d="M7 17 17 7M9 7h8v8"/>', arrowR: '<path d="M5 12h14M13 6l6 6-6 6"/>',
    upload: '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M5 20h14"/>', check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>', x: '<path d="M6 6l12 12M18 6 6 18"/>',
    warn: '<path d="M12 4 21 20H3z"/><path d="M12 10v4M12 17h.01"/>', link: '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/>',
    layers: '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>', palette: '<path d="M12 3a9 9 0 1 0 0 18c1.2 0 1.6-.9 1.2-1.8-.5-1.2.2-2.2 1.4-2.2H17a4 4 0 0 0 4-4c0-5.5-4-10-9-10z"/><circle cx="7.5" cy="11" r="1.2"/><circle cx="10" cy="7" r="1.2"/><circle cx="15" cy="7" r="1.2"/>',
    shield: '<path d="M12 3 4 6v6c0 5 3.4 8 8 9 4.6-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>', gear: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
    image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m21 16-5-5-9 9"/>', grip: '<circle cx="9" cy="6" r="1.2"/><circle cx="15" cy="6" r="1.2"/><circle cx="9" cy="12" r="1.2"/><circle cx="15" cy="12" r="1.2"/><circle cx="9" cy="18" r="1.2"/><circle cx="15" cy="18" r="1.2"/>',
    folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>', card: '<rect x="3" y="6" width="18" height="12" rx="3"/><path d="M7 12h6"/>',
    apps: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    text: '<path d="M5 6h14M5 12h14M5 18h9"/>', minus: '<path d="M5 12h14"/>', help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>', play: '<path d="M8 5.5v13l11-6.5z"/>', down: '<path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/>',
    jump: '<path d="M12 5v14M6 13l6 6 6-6"/>', info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>', chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    route: '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h8a3.5 3.5 0 0 0 0-7H8a3.5 3.5 0 0 1 0-7h8"/>', star: '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>',
    phone: '<rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/>', tablet: '<rect x="4.5" y="2.5" width="15" height="19" rx="2.5"/><path d="M11 18.5h2"/>', desktop: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
    cursor: '<path d="m5 3 14 7-6 2-2 6z"/>', hand: '<path d="M8 13V5.5a1.5 1.5 0 0 1 3 0V12m0-1.5a1.5 1.5 0 0 1 3 0V12m0-.5a1.5 1.5 0 0 1 3 0V15a6 6 0 0 1-6 6h-1a6 6 0 0 1-5-2.7L3.7 15a1.5 1.5 0 0 1 2.4-1.8L8 15"/>',
    history: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>', send: '<path d="M21 3 10 14M21 3l-7 18-4-7-7-4z"/>', globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/>',
    doc: '<path d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M14 3v5h5"/>', search: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>',
    cal: '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M8 3v4M16 3v4M3.5 10h17"/>', list: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1.2"/><circle cx="4.5" cy="12" r="1.2"/><circle cx="4.5" cy="18" r="1.2"/>',
    share: '<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5"/><path d="M5 12v6.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V12"/>',
    qr: '<rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><path d="M14 14h2v2h-2zM18 18h2v2h-2zM14 18h2M18 14h2"/>',
    exportI: '<path d="M12 4v11M7 10.5l5 5 5-5"/><path d="M5 20h14"/>', importI: '<path d="M12 15V4M7 8.5 12 4l4.5 4.5"/><path d="M5 20h14"/>',
    archive: '<rect x="3" y="4" width="18" height="5" rx="1.5"/><path d="M5 9v9a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9M10 13h4"/>',
    music: '<path d="M9 18V5l11-2v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/>', megaphone: '<path d="M3 10v4h4l7 5V5L7 10z"/><path d="M17.5 8.5a5 5 0 0 1 0 7"/>',
    mail: '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7 8 6 8-6"/>', video: '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m10 9 5 3-5 3z"/>',
    sparkle: '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M18 6l-2.5 2.5M8.5 15.5 6 18"/>', type: '<path d="M4 18 9 6l5 12M5.8 14h6.4M15 13.5a2.8 2.8 0 1 1 5.6 0V18M20.6 15.5c-2 0-5.6 0-5.6 1.4"/>',
    drop: '<path d="M12 3.5s6 6.6 6 11a6 6 0 0 1-12 0c0-4.4 6-11 6-11z"/>', layout: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M10 10v10"/>',
    footer: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 15h18"/>', sliders: '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>',
    window: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/>', reveal: '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/><path d="m3 17.5 9 4.5 9-4.5" opacity=".55"/>',
    bolt: '<path d="M13 3 5 14h6l-1 7 8-11h-6z"/>', inbox: '<path d="M4 13h4l2 3h4l2-3h4"/><path d="M5.5 5h13L21 13v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5z"/>', refresh: '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 5v6h-6"/>',
    reuse: '<rect x="3" y="3" width="11" height="11" rx="2"/><path d="M10 21h9a2 2 0 0 0 2-2v-9"/>', crop: '<path d="M6 2v14a2 2 0 0 0 2 2h14"/><path d="M2 6h14a2 2 0 0 1 2 2v14"/>',
    target: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>', social: '<circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="m8.2 10.8 7.6-3.6M8.2 13.2l7.6 3.6"/>'
  };
  function I(n) { return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' + (ICONS[n] || '') + '</svg>'; }
  function btn(label, onclick, cls, icon, title, after) {
    var b = h('button', { type: 'button', class: 'ls-btn' + (cls ? ' ' + cls : ''), onclick: onclick, title: title || null });
    b.innerHTML = (icon && !after ? I(icon) : '') + '<span></span>' + (after ? I(after) : '');
    b.querySelector('span').textContent = label;
    return b;
  }
  function setLabel(b, text) { var s = b.querySelector('span'); if (s) s.textContent = text; }
  function ib(icon, label, onclick, cls) { var b = h('button', { type: 'button', class: 'ls-ib' + (cls ? ' ' + cls : ''), 'aria-label': label, title: label, onclick: onclick }); b.innerHTML = I(icon); return b; }

  /* ───────── server ───────── */
  function api(op, data) {
    var body = Object.assign({ operation: op, csrf_token: window.DASH_CSRF || '' }, data || {});
    return fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.DASH_CSRF || '' }, body: JSON.stringify(body) })
      .then(parse, function () { throw { status: 0, message: 'No connection. Your changes are kept here and will be saved when the connection is back.' }; });
  }
  function upload(file, alt) {
    var fd = new FormData();
    fd.append('operation', 'upload'); fd.append('csrf_token', window.DASH_CSRF || ''); fd.append('alt', alt || ''); fd.append('file', file);
    return fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': window.DASH_CSRF || '' }, body: fd })
      .then(parse, function () { throw { status: 0, message: 'No connection. The file was not uploaded.' }; });
  }
  function parse(r) {
    return r.text().then(function (t) {
      var j = null;
      try { j = JSON.parse(t); } catch (e) {}
      if (!j) throw { status: r.status, message: r.status === 401 || /<html/i.test(t) ? 'Your dashboard session ended. Sign in again in a new tab, then come back — your work here is kept.' : 'Unexpected answer from the server (' + r.status + ').' };
      if (!r.ok || j.success === false) throw { status: r.status, message: j.message || 'That did not work.', data: j };
      return j;
    });
  }
  WLS.api = api; WLS.upload = upload;

  /* ───────── feedback ───────── */
  var toastEl = null, toastT = 0;
  function toast(msg, bad) {
    if (!toastEl || !document.body.contains(toastEl)) { toastEl = h('div', { class: 'ls-toast', role: 'status', 'aria-live': 'polite' }); document.body.appendChild(toastEl); }
    toastEl.textContent = msg;
    toastEl.className = 'ls-toast on' + (bad ? ' bad' : '');
    clearTimeout(toastT);
    toastT = setTimeout(function () { toastEl.className = 'ls-toast' + (bad ? ' bad' : ''); }, bad ? 5600 : 2800);
  }
  WLS.cleanups.push(function () { if (toastEl && toastEl.parentNode) toastEl.parentNode.removeChild(toastEl); });
  function fail(e) { toast((e && e.message) || 'That did not work.', true); }

  function dialog(title, sub, opts) {
    opts = opts || {};
    var d = h('dialog', { class: 'ls-dlg' + (opts.wide ? ' wide' : '') + (opts.cls ? ' ' + opts.cls : ''), 'aria-label': title });
    var head = h('div', { class: 'ls-dlg-h' }, [h('div', { style: 'flex:1;min-width:0' }, [h('h3', { text: title }), sub ? h('p', { text: sub }) : null]), ib('x', 'Close', function () { close(); })]);
    var body = h('div', { class: 'ls-dlg-b' }), foot = h('div', { class: 'ls-dlg-f' });
    d.appendChild(opts.bare ? h('div', { class: 'ls-dlg-in' }) : h('div', { class: 'ls-dlg-in' }, [head, body, foot]));
    root.appendChild(d);
    var closed = false;
    function close(v) { if (closed) return; closed = true; try { d.close(); } catch (e) {} if (d.parentNode) d.parentNode.removeChild(d); if (opts.onClose) opts.onClose(v); }
    d.addEventListener('cancel', function (e) { e.preventDefault(); close(); });
    d.addEventListener('click', function (e) { if (e.target === d) close(); });
    try { d.showModal(); } catch (e) { d.setAttribute('open', ''); }
    return { el: d, inner: d.firstChild, head: head, body: body, foot: foot, close: close };
  }
  function confirmDlg(title, text, okLabel, danger, list) {
    return new Promise(function (res) {
      var dl = dialog(title, '', { onClose: function (v) { res(v === true); } });
      dl.body.appendChild(h('p', { text: text, style: 'color:var(--ls-t2);line-height:1.55' }));
      if (list && list.length) dl.body.appendChild(h('ul', { class: 'ls-report' }, list.map(function (x) { return h('li', { text: x }); })));
      dl.foot.appendChild(btn('Cancel', function () { dl.close(false); }, 'ghost'));
      var ok = btn(okLabel || 'Continue', function () { dl.close(true); }, danger ? 'danger' : 'pri');
      dl.foot.appendChild(ok); ok.focus();
    });
  }
  function promptDlg(title, fields, okLabel, sub) {
    // fields: [{key, label, value, multiline, max, hint, options:[[v,l]]}]
    return new Promise(function (res) {
      var dl = dialog(title, sub || '', { onClose: function (v) { res(v || null); } }), inputs = {};
      fields.forEach(function (f, i) {
        var inp = f.options ? h('select', { class: 'ls-in' }, f.options.map(function (o) { return h('option', { value: o[0], text: o[1], selected: String(o[0]) === String(f.value) }); }))
          : f.multiline ? h('textarea', { class: 'ls-in', maxlength: f.max || 255, value: f.value || '' }) : h('input', { class: 'ls-in', type: 'text', maxlength: f.max || 120, value: f.value || '', placeholder: f.ph || null });
        inputs[f.key] = inp;
        dl.body.appendChild(h('div', { class: 'ls-field' }, [h('label', { text: f.label }), inp, f.hint ? h('p', { class: 'ls-hint', text: f.hint }) : null]));
        if (i === 0) setTimeout(function () { inp.focus(); if (inp.select) inp.select(); }, 30);
      });
      var submit = function () { var out = {}; Object.keys(inputs).forEach(function (k) { out[k] = inputs[k].value.trim(); }); dl.close(out); };
      dl.body.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); submit(); } });
      dl.foot.appendChild(btn('Cancel', function () { dl.close(null); }, 'ghost'));
      dl.foot.appendChild(btn(okLabel || 'Save', submit, 'pri'));
    });
  }
  var openMenu = null;
  function menu(anchor, items) {
    closeMenu();
    var m = h('div', { class: 'ls-menu', role: 'menu' });
    items.forEach(function (it) {
      if (!it) return;
      if (it === '-') { if (m.lastChild && m.lastChild.tagName !== 'HR') m.appendChild(h('hr')); return; }
      var b = h('button', { type: 'button', role: 'menuitem', class: it.danger ? 'danger' : '', disabled: !!it.disabled, title: it.title || null });
      b.innerHTML = (it.icon ? I(it.icon) : '') + '<span></span>';
      b.lastChild.textContent = it.label;
      b.addEventListener('click', function () { closeMenu(); it.run(); });
      m.appendChild(b);
    });
    if (m.lastChild && m.lastChild.tagName === 'HR') m.removeChild(m.lastChild);
    root.appendChild(m);
    var r = anchor.getBoundingClientRect(), mw = m.offsetWidth, mh = m.offsetHeight;
    m.style.left = Math.max(8, Math.min(window.innerWidth - mw - 8, r.right - mw)) + 'px';
    m.style.top = (r.bottom + 6 + mh > window.innerHeight ? Math.max(8, r.top - mh - 6) : r.bottom + 6) + 'px';
    openMenu = m;
    var first = m.querySelector('button:not([disabled])'); if (first) first.focus();
    m.addEventListener('keydown', function (e) {
      var list = Array.prototype.slice.call(m.querySelectorAll('button:not([disabled])')), i = list.indexOf(document.activeElement);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); list[(i + (e.key === 'ArrowDown' ? 1 : list.length - 1)) % list.length].focus(); }
      if (e.key === 'Escape') { closeMenu(); anchor.focus(); }
      if (e.key === 'Tab') closeMenu();
    });
  }
  function closeMenu() { if (openMenu && openMenu.parentNode) openMenu.parentNode.removeChild(openMenu); openMenu = null; }
  function onDocClick(e) { if (openMenu && !openMenu.contains(e.target)) closeMenu(); }
  function onScroll() { closeMenu(); }
  document.addEventListener('mousedown', onDocClick, true);
  window.addEventListener('resize', onScroll);
  WLS.cleanups.push(function () { document.removeEventListener('mousedown', onDocClick, true); window.removeEventListener('resize', onScroll); closeMenu(); });

  function ago(ts) {
    if (!ts) return '';
    var t = Date.parse(String(ts).replace(' ', 'T') + 'Z'), s = Math.max(0, (Date.now() - t) / 1000);
    if (isNaN(t)) return '';
    if (s < 60) return 'just now';
    if (s < 3600) return Math.floor(s / 60) + ' min ago';
    if (s < 86400) return Math.floor(s / 3600) + ' h ago';
    if (s < 86400 * 30) return Math.floor(s / 86400) + ' d ago';
    return new Date(t).toLocaleDateString();
  }
  /** A UTC "Y-m-d H:i:s" as Manila time, e.g. "Nov 20, 2026, 6:00 PM". */
  function fmtTime(ts) {
    var t = Date.parse(String(ts || '').replace(' ', 'T') + 'Z');
    if (isNaN(t)) return '';
    try { return new Date(t).toLocaleString('en-US', { timeZone: 'Asia/Manila', month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }); }
    catch (e) { return new Date(t).toLocaleString(); }
  }
  function copy(text) {
    return (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { toast('Copied'); return true; }, function () {
      var ta = h('textarea', { value: text, style: 'position:fixed;opacity:0' }); document.body.appendChild(ta); ta.select();
      var ok = false; try { ok = document.execCommand('copy'); } catch (e) {} document.body.removeChild(ta);
      toast(ok ? 'Copied' : 'Copy failed — select the text and copy it yourself.', !ok);
      return ok;
    });
  }
  function idem() { var a = new Uint8Array(12); (window.crypto || window.msCrypto).getRandomValues(a); return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }
  function download(name, text, type) {
    var blob = text instanceof Blob ? text : new Blob([text], { type: type || 'application/json' }), url = URL.createObjectURL(blob);
    var a = h('a', { href: url, download: name, style: 'display:none' }); document.body.appendChild(a); a.click();
    setTimeout(function () { URL.revokeObjectURL(url); if (a.parentNode) a.parentNode.removeChild(a); }, 1500);
  }
  function readFile(file) { return new Promise(function (res, rej) { var r = new FileReader(); r.onload = function () { res(String(r.result || '')); }; r.onerror = function () { rej({ message: 'That file could not be read.' }); }; r.readAsText(file); }); }
  function slugify(s) { return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40) || 'page'; }
  function store(k, v) { try { if (v === undefined) return localStorage.getItem('wls.' + k); localStorage.setItem('wls.' + k, v); } catch (e) {} return null; }
  Object.assign(WLS, { h: h, add: add, I: I, btn: btn, ib: ib, setLabel: setLabel, toast: toast, fail: fail, dialog: dialog, confirm: confirmDlg, prompt: promptDlg, menu: menu, closeMenu: closeMenu,
    ago: ago, fmtTime: fmtTime, copy: copy, idem: idem, download: download, readFile: readFile, slugify: slugify, store: store });

  /* ───────── page status ───────── */
  function status(p) {
    if (p.state === 'trash') return ['In trash', 'trash'];
    if (p.state === 'archived') return ['Archived', ''];
    if (p.state === 'published') return p.changes ? ['Live · changes', 'changes'] : ['Live', 'live'];
    if (p.state === 'unpublished') return ['Unpublished', ''];
    return ['Draft', ''];
  }
  WLS.status = status;
  function statusKey(p) {
    if (p.state === 'trash' || p.state === 'archived' || p.state === 'unpublished') return p.state;
    if (p.state === 'published') return p.changes ? 'changes' : 'live';
    return 'draft';
  }
  function chips(p) {
    var st = status(p), out = [h('span', { class: 'ls-chip ' + st[1], text: st[0] })];
    if (p.scheduled) out.push(h('span', { class: 'ls-chip sched', text: 'Scheduled', title: 'Publishes ' + fmtTime(p.scheduled.runAt) + ' (Manila) to ' + p.scheduled.address }));
    return h('span', { class: 'ls-inline ls-wrap' }, out);
  }
  function artUrl(ref) { var a = (WLS.B.art || []).filter(function (x) { return x.ref === ref; })[0]; return a ? a.url : ''; }
  WLS.artUrl = artUrl;
  function frameUrl(view, id, extra) { return API + '?view=' + view + '&id=' + id + (extra || ''); }
  WLS.frameUrl = frameUrl;

  /* ───────── manager ───────── */
  var M = { tab: 'pages', q: '', status: 'all', sort: 'edited', view: store('view') === 'grid' ? 'grid' : 'list', insightsPage: 0, days: 7, sub: 'traffic', inboxPage: 0, sel: {} };
  function setHash(h2) { try { history.replaceState(null, '', location.pathname + location.search + (h2 ? '#' + h2 : '')); } catch (e) {} }
  WLS.setHash = setHash;
  var TABS = [['pages', 'Pages'], ['templates', 'Templates'], ['assets', 'Assets'], ['insights', 'Insights'], ['routes', 'Routes']];

  function renderManager(tab) {
    if (tab) M.tab = tab;
    WLS.view = 'manager';
    closeMenu();
    setHash(M.tab === 'pages' ? '' : 'tab=' + M.tab);
    var B = WLS.B;
    root.innerHTML = '';
    var more = ib('more', 'Import and more', function () {
      menu(more, [{ label: 'Import a page (.json)', icon: 'importI', run: function () { importDialog('page'); } },
        { label: 'Import links (CSV or a list)', icon: 'list', run: linksImportDialog },
        { label: 'Import a template (.json)', icon: 'importI', run: function () { importDialog('template'); } }, '-',
        { label: 'Open ' + B.appsHost, icon: 'out', disabled: !(B.pages || []).some(function (p) { return p.kind === 'apps'; }), run: function () { var p = (B.pages || []).filter(function (x) { return x.kind === 'apps'; })[0]; if (p) window.open(p.url, '_blank', 'noopener'); } },
        { label: 'Download pages (single landing pages)', icon: 'link', run: function () { location.href = '?page=waizearn-linktree'; } }]);
    }, 'box lg');
    root.appendChild(h('div', { class: 'ls-mhead' }, [
      h('div', { class: 'tile', html: I('link') }),
      h('div', { class: 'tx' }, [h('h2', { text: 'Linktree' }), h('p', { text: 'Create, design and publish your public link pages — ' + B.appsHost + ' and ' + B.mainHost + '/your-path.' })]),
      h('div', { class: 'acts' }, [more, btn('New template', newTemplate, 'ghost lg', 'star'), btn('New page', function () { newPage(); }, 'pri lg', 'plus')])
    ]));
    var counts = { pages: (B.pages || []).filter(function (p) { return p.state !== 'trash'; }).length, templates: (B.templates || []).length, insights: (B.inbox && B.inbox.total) || null };
    var tabs = h('div', { class: 'ls-mtabs', role: 'tablist', 'aria-label': 'Link Studio' });
    TABS.forEach(function (t) {
      var b = h('button', { type: 'button', role: 'tab', 'aria-selected': M.tab === t[0] ? 'true' : 'false' }, [t[1], counts[t[0]] ? h('span', { class: 'n', text: counts[t[0]], title: t[0] === 'insights' ? counts[t[0]] + ' sign-up(s) in the inbox' : null }) : null]);
      b.addEventListener('click', function () { renderManager(t[0]); });
      tabs.appendChild(b);
    });
    root.appendChild(tabs);
    var panel = h('div', { class: 'ls-panel' });
    root.appendChild(panel);
    ({ pages: pagesPanel, templates: templatesPanel, assets: assetsPanel, insights: insightsPanel, routes: routesPanel })[M.tab](panel);
  }
  WLS.renderManager = renderManager;

  function refresh() { return api('pages').then(function (r) { WLS.B.pages = r.pages; return r.pages; }); }
  WLS.refreshPages = refresh;
  function setPages(r) { if (r && r.pages) WLS.B.pages = r.pages; }

  /* Pages: search, status filter, sort, list/grid, bulk actions, then the template strip. */
  var STATUS_OPTS = [['all', 'All statuses'], ['draft', 'Draft'], ['live', 'Live'], ['changes', 'Live · unpublished changes'], ['scheduled', 'Scheduled'], ['unpublished', 'Unpublished'], ['archived', 'Archived'], ['trash', 'Trash']];
  function pagesPanel(panel) {
    var B = WLS.B;
    if (!B.mainPage) {
      panel.appendChild(h('div', { class: 'ls-note warn', html: I('warn') }, h('div', { style: 'flex:1' }, [h('b', { text: 'The first ' + B.appsHost + ' page was not created yet' }),
        h('p', { text: 'Link Studio creates and publishes it from the Cinematic Hero template on first use. Try again, or create a page yourself and publish it to ' + B.appsHost + '.' }),
        h('div', { style: 'margin-top:8px' }, btn('Try again', function () { api('retry_install').then(function (r) { B.mainPage = r.mainPage; setPages(r); toast(r.mainPage ? 'The apps page is live.' : 'Still not possible — check the server log.', !r.mainPage); renderManager(); }, fail); }, 'sm'))])));
    }
    var box = h('div', { class: 'ls-box' });
    var q = h('input', { class: 'ls-in', type: 'search', placeholder: 'Search pages…', value: M.q, 'aria-label': 'Search pages by name, title or address' });
    var st = h('select', { class: 'ls-in', 'aria-label': 'Status' }, STATUS_OPTS.map(function (o) { return h('option', { value: o[0], text: o[1], selected: M.status === o[0] }); }));
    var so = h('select', { class: 'ls-in', 'aria-label': 'Sort' }, [['edited', 'Last edited'], ['name', 'Name A–Z'], ['status', 'Status']].map(function (o) { return h('option', { value: o[0], text: o[1], selected: M.sort === o[0] }); }));
    var vw = h('div', { class: 'ls-seg quiet', role: 'group', 'aria-label': 'View' });
    [['list', 'list', 'List'], ['grid', 'apps', 'Grid']].forEach(function (v) {
      var b = h('button', { type: 'button', 'aria-pressed': M.view === v[0] ? 'true' : 'false', title: v[2] + ' view', 'aria-label': v[2] + ' view', html: I(v[1]) });
      b.addEventListener('click', function () { M.view = v[0]; store('view', v[0]); Array.prototype.forEach.call(vw.children, function (c) { c.setAttribute('aria-pressed', c === b ? 'true' : 'false'); }); draw(); });
      vw.appendChild(b);
    });
    var bulk = h('div', { class: 'ls-note', hidden: true, style: 'align-items:center;margin-bottom:10px' });
    var body = h('div');
    add(box, [h('div', { class: 'ls-toolbar' }, [h('div', { class: 'ls-search', html: I('search') }, q), st, so, h('span', { class: 'ls-grow' }), vw]), bulk, body]);
    panel.appendChild(box);
    q.addEventListener('input', function () { M.q = q.value; draw(); });
    st.addEventListener('change', function () { M.status = st.value; M.sel = {}; draw(); });
    so.addEventListener('change', function () { M.sort = so.value; draw(); });

    function list() {
      var needle = M.q.trim().toLowerCase();
      var rows = (B.pages || []).filter(function (p) {
        if (M.status === 'trash') { if (p.state !== 'trash') return false; }
        else if (p.state === 'trash') return false;
        if (M.status === 'scheduled' && !p.scheduled) return false;
        if (M.status !== 'all' && M.status !== 'trash' && M.status !== 'scheduled' && statusKey(p) !== M.status) return false;
        if (needle && (p.name + ' ' + (p.title || '') + ' ' + (p.address || '') + ' ' + (p.template_name || '')).toLowerCase().indexOf(needle) < 0) return false;
        return true;
      });
      var rank = { live: 0, changes: 1, draft: 2, unpublished: 3, archived: 4, trash: 5 };
      rows.sort(function (a, b) {
        if (M.sort === 'name') return a.name.localeCompare(b.name);
        if (M.sort === 'status') return (rank[statusKey(a)] - rank[statusKey(b)]) || a.name.localeCompare(b.name);
        return ((b.kind === 'apps') - (a.kind === 'apps')) || String(b.updated_at).localeCompare(String(a.updated_at));
      });
      return rows;
    }
    function draw() {
      body.innerHTML = '';
      var rows = list();
      Object.keys(M.sel).forEach(function (id) { if (!rows.some(function (p) { return String(p.id) === id; })) delete M.sel[id]; });
      drawBulk();
      if (!rows.length) {
        var any = (B.pages || []).some(function (p) { return p.state !== 'trash'; });
        body.appendChild(h('div', { class: 'ls-empty', style: 'min-height:180px' }, any || M.status !== 'all' || M.q
          ? [h('h3', { text: 'No pages match' }), h('p', { text: 'Try another search or status.' }), btn('Clear filters', function () { M.q = ''; M.status = 'all'; renderManager('pages'); }, 'sm')]
          : [h('h3', { text: 'No link pages yet' }), h('p', { text: 'Start from a template below — Cinematic Hero, Cutout Edition or Shape + Media — or a blank page.' }), btn('New page', function () { newPage(); }, 'pri', 'plus')]));
        return;
      }
      if (M.view === 'grid') {
        var g = h('div', { class: 'ls-pgrid' });
        rows.forEach(function (p) {
          g.appendChild(h('div', { class: 'ls-pcard' }, [h('div', { class: 'ls-thumb' }, h('iframe', { src: frameUrl('thumb', p.id), title: p.name + ' preview', loading: 'lazy', tabindex: '-1', 'aria-hidden': 'true' })),
            h('div', { class: 'b' }, [h('b', { text: p.name }), h('div', { class: 'ls-hint', text: p.address || 'Not assigned' }), h('div', { class: 'ls-inline' }, [chips(p), rowActions(p)])])]));
        });
        body.appendChild(g);
        return;
      }
      var all = h('input', { type: 'checkbox', 'aria-label': 'Select all shown pages', checked: rows.length > 0 && rows.every(function (p) { return M.sel[p.id]; }) });
      all.addEventListener('change', function () { rows.forEach(function (p) { if (all.checked) M.sel[p.id] = true; else delete M.sel[p.id]; }); draw(); });
      var tb = h('tbody');
      rows.forEach(function (p) {
        var cb = h('input', { type: 'checkbox', 'aria-label': 'Select ' + p.name, checked: !!M.sel[p.id] });
        cb.addEventListener('change', function () { if (cb.checked) M.sel[p.id] = true; else delete M.sel[p.id]; drawBulk(); all.checked = rows.every(function (x) { return M.sel[x.id]; }); });
        var tr = h('tr', null, [h('td', { style: 'width:34px' }, cb), h('td', null, pageCell(p)), h('td', null, addrCell(p)),
          h('td', null, h('span', { class: 'ls-cellic', html: I('image') }, h('span', { text: p.template_name || 'Blank' }))), h('td', null, chips(p)), h('td', { class: 'acts' }, rowActions(p))]);
        tr.addEventListener('dblclick', function (e) { if (p.state !== 'trash' && !e.target.closest('button,a,input')) WLS.openEditor(+p.id); });
        tb.appendChild(tr);
      });
      body.appendChild(h('table', { class: 'ls-tbl' }, [h('thead', null, h('tr', null, [h('th', null, all), h('th', { text: 'Page' }), h('th', { text: 'Address' }), h('th', { text: 'Template' }), h('th', { text: 'Status' }), h('th', { text: 'Actions', style: 'text-align:right' })])), tb]));
    }
    function drawBulk() {
      var ids = Object.keys(M.sel), pages = (B.pages || []).filter(function (p) { return M.sel[p.id]; });
      bulk.hidden = !ids.length;
      bulk.innerHTML = '';
      if (!ids.length) return;
      var inTrash = pages.every(function (p) { return p.state === 'trash' || p.state === 'archived'; });
      add(bulk, [h('b', { text: ids.length + ' selected', style: 'margin:0' }), h('span', { class: 'ls-grow' }),
        inTrash ? btn('Restore', function () { bulkState(pages, 'restore'); }, 'sm', 'undo') : null,
        !inTrash ? btn('Archive', function () { bulkState(pages, 'archived'); }, 'sm', 'archive') : null,
        !inTrash ? btn('Move to trash', function () { bulkState(pages, 'trash'); }, 'danger sm', 'trash') : null,
        btn('Clear', function () { M.sel = {}; draw(); }, 'ghost sm')]);
    }
    draw();
    templateStrip(panel);
  }
  function bulkState(pages, state) {
    var live = pages.filter(function (p) { return p.state === 'published' && state !== 'restore'; }), ok = pages.filter(function (p) { return live.indexOf(p) < 0; });
    var verb = { archived: 'Archive', trash: 'Move to trash', restore: 'Restore' }[state];
    var note = live.length ? ' Live pages are skipped — unpublish them first: ' + live.map(function (p) { return p.name; }).join(', ') + '.' : '';
    if (!ok.length) { toast('Nothing to do.' + note, true); return; }
    confirmDlg(verb + ' ' + ok.length + ' page(s)?', 'These pages are affected:' + note, verb, state === 'trash', ok.map(function (p) { return p.name + (p.address ? ' — ' + p.address : ''); })).then(function (yes) {
      if (!yes) return;
      var chain = Promise.resolve(), done = 0, errs = [];
      ok.forEach(function (p) { chain = chain.then(function () { return api('state', { id: +p.id, state: state }).then(function (r) { done++; setPages(r); }, function (e) { errs.push(p.name + ': ' + e.message); }); }); });
      chain.then(function () { M.sel = {}; toast(done + ' page(s) updated.' + (errs.length ? ' ' + errs.join(' · ') : ''), !!errs.length); renderManager('pages'); });
    });
  }
  function pageCell(p) {
    var pic = h('span', { class: 'pic ' + (p.preset || '') }, p.logo ? h('img', { src: p.logo, alt: '', loading: 'lazy' }) : h('span', { html: I('link') }));
    var sub = (p.title && p.title !== p.name ? p.title + ' · ' : '') + 'Edited ' + ago(p.updated_at) + (p.updated_by ? ' by ' + p.updated_by : '');
    return h('div', { class: 'ls-pcell' }, [pic, h('div', { style: 'min-width:0' }, [h('b', { text: p.name, title: p.name }), h('small', { text: sub, title: sub })])]);
  }
  function addrCell(p) {
    if (!p.address) return h('span', { class: 'ls-cellic none', html: I('out') }, h('span', { text: p.scheduled ? 'On ' + fmtTime(p.scheduled.runAt) + ' → ' + p.scheduled.address : 'Not assigned' }));
    return h('span', { class: 'ls-cellic', html: I('out') }, h('a', { href: p.url, target: '_blank', rel: 'noopener', text: p.address, title: p.liveUrl || p.url }));
  }
  function rowActions(p) {
    var wrap = h('span', { class: 'ls-inline', style: 'justify-content:flex-end' });
    if (p.state !== 'trash') wrap.appendChild(btn('Edit', function () { WLS.openEditor(+p.id); }, 'out sm', null, 'Open the editor', 'arrowOut'));
    var more = ib('more', 'More actions for ' + p.name, function () { menu(more, pageMenu(p)); }, 'box');
    wrap.appendChild(more);
    return wrap;
  }
  function pageMenu(p) {
    var live = p.state === 'published', trash = p.state === 'trash', arch = p.state === 'archived';
    var items = [];
    if (!trash) items.push({ label: 'Edit', icon: 'edit', run: function () { WLS.openEditor(+p.id); } });
    items.push({ label: 'Preview draft', icon: 'eye', run: function () { previewLink(+p.id); } });
    if (live) items.push({ label: 'View live', icon: 'out', run: function () { window.open(p.url, '_blank', 'noopener'); } });
    if (p.address) items.push({ label: 'Copy address', icon: 'link', run: function () { copy(p.liveUrl || p.url); } });
    items.push({ label: 'Share / QR', icon: 'qr', run: function () { shareDialog(p); } });
    items.push({ label: 'Version history', icon: 'history', run: function () { versionsDialog(p); } });
    items.push('-');
    if (!trash) items.push({ label: 'Rename', icon: 'edit', run: function () { renamePage(p); } }, { label: 'Duplicate', icon: 'copy', run: function () { api('duplicate', { id: +p.id }).then(function (r) { setPages(r); toast('Copy created — a private draft without an address.'); renderManager(); }, fail); } },
      { label: 'Save as template', icon: 'star', run: function () { saveAsTemplate(+p.id, p.name); } });
    items.push({ label: 'Export (.json)', icon: 'exportI', run: function () { exportPage(p); } });
    items.push('-');
    if (live) items.push({ label: 'Unpublish', icon: 'eyeOff', run: function () { unpublish(p); } });
    if (!live && !trash && !arch) items.push({ label: 'Archive', icon: 'archive', run: function () { setState(p, 'archived'); } }, { label: 'Move to trash', icon: 'trash', danger: true, run: function () { setState(p, 'trash'); } });
    if (live) items.push({ label: 'Archive', icon: 'archive', disabled: true, title: 'Unpublish first', run: function () {} });
    if (arch || trash) items.push({ label: 'Restore', icon: 'undo', run: function () { setState(p, 'restore'); } });
    if (trash) items.push({ label: 'Delete forever…', icon: 'trash', danger: true, run: function () { deleteForever(p); } });
    return items;
  }
  function previewLink(id, versionId) {
    var w = window.open('about:blank', '_blank');
    api('preview_link', { id: id, versionId: versionId || 0 }).then(function (r) {
      if (w && !w.closed) { try { w.opener = null; } catch (e) {} w.location.href = r.url; } else window.open(r.url, '_blank', 'noopener');
      toast('Private preview opened — the link works for ' + r.minutes + ' minutes and is never indexed.');
    }, function (e) { if (w) w.close(); fail(e); });
  }
  WLS.previewLink = previewLink;
  function renamePage(p) {
    promptDlg('Rename page', [{ key: 'name', label: 'Page name (only admins see it)', value: p.name, max: 120 }], 'Rename').then(function (v) {
      if (!v || !v.name) return;
      api('rename', { id: +p.id, name: v.name }).then(function (r) { setPages(r); toast('Renamed.'); if (WLS.view === 'manager') renderManager(); }, fail);
    });
  }
  WLS.renamePage = renamePage;
  function saveAsTemplate(id, name) {
    promptDlg('Save as template', [{ key: 'name', label: 'Template name', value: name, max: 120 }, { key: 'description', label: 'Description', value: '', multiline: true, max: 255 }], 'Save template',
      'A copy of the current draft with new ids. Not included: the address, version history, insights, sign-ups and anything private.').then(function (v) {
      if (!v) return;
      api('template_from_page', { id: id, name: v.name, description: v.description }).then(function (r) { WLS.B.templates = r.templates; toast('Template saved — find it in Templates.'); }, fail);
    });
  }
  WLS.saveAsTemplate = saveAsTemplate;
  function unpublish(p) {
    confirmDlg('Unpublish “' + p.name + '”?', (p.address || 'Its address') + ' will answer “not available” until you publish again. The page, its draft and its history stay here.', 'Unpublish', true).then(function (ok) {
      if (!ok) return;
      api('unpublish', { id: +p.id }).then(function (r) { setPages(r); toast('Unpublished.'); if (WLS.view === 'manager') renderManager(); else if (WLS.onPage) WLS.onPage(r.page); }, fail);
    });
  }
  WLS.unpublish = unpublish;
  function setState(p, state) {
    api('state', { id: +p.id, state: state }).then(function (r) { setPages(r); toast(state === 'restore' ? 'Restored.' : state === 'trash' ? 'Moved to trash — restore it any time from Trash.' : 'Archived.'); renderManager(); }, fail);
  }
  function deleteForever(p) {
    var n = ((WLS.B.inbox || {}).pages || {})[p.id];
    confirmDlg('Delete “' + p.name + '” forever?', 'This cannot be undone. Removed with it:', 'Delete forever', true,
      ['the draft and every published version', 'its insights (daily totals)', (n ? n.n : 0) + ' sign-up(s) from its forms' + (n && n.n ? ' — export them first in Insights › Sign-ups' : ''), 'any scheduled publication']).then(function (ok) {
      if (ok) api('delete', { id: +p.id }).then(function (r) { setPages(r); toast('Deleted.'); renderManager(); }, fail);
    });
  }
  function exportPage(p) {
    api('page_export', { id: +p.id }).then(function (r) { download('waiz-page-' + slugify(p.name) + '.json', JSON.stringify(r.file, null, 2)); toast('Exported — no address, sign-ups or history inside.'); }, fail);
  }
  WLS.exportPage = exportPage;

  /* Version history (from the manager). */
  function versionsDialog(p) {
    var dl = dialog('Version history', p.name + (p.address ? ' · ' + p.address : ''));
    var box = h('div', { class: 'ls-vers' }, h('p', { class: 'ls-hint', text: 'Loading…' }));
    add(dl.body, [box, h('p', { class: 'ls-hint', style: 'margin-top:10px', html: I('info') }, ' Restoring copies a version into the draft (a new draft revision). The live page changes only when you publish.')]);
    dl.foot.appendChild(btn('Close', function () { dl.close(); }, 'ghost'));
    api('versions', { id: +p.id }).then(function (r) {
      box.innerHTML = '';
      if (!r.versions.length) { box.appendChild(h('p', { class: 'ls-hint', text: 'Nothing published yet.' })); return; }
      r.versions.forEach(function (v) {
        var isLive = +v.id === +p.active_version_id;
        box.appendChild(h('div', { class: 'ls-ver' + (isLive ? ' live' : ''), html: I(isLive ? 'check' : 'clock') }, [h('div', { class: 't' }, [h('b', { text: 'Version ' + v.version_no + (isLive ? ' · Published' : '') }), h('small', { text: fmtTime(v.created_at) + (v.author ? ' · ' + v.author : '') + (v.summary ? ' · ' + v.summary : '') })]),
          btn('Preview', function () { previewLink(+p.id, +v.id); }, 'ghost sm', 'eye'),
          btn('Restore', function () {
            confirmDlg('Restore version ' + v.version_no + ' into the draft?', 'The draft is replaced by this version (nothing is deleted — the current draft stays in the history of draft revisions via Undo in the editor).', 'Restore into draft').then(function (ok) {
              if (!ok) return;
              api('restore_version', { id: +p.id, versionId: +v.id, revision: +p.revision }).then(function () { dl.close(); toast('Version ' + v.version_no + ' is now the draft. Review and publish when ready.'); refresh().then(function () { if (WLS.view === 'manager') renderManager(); }); }, function (e) {
                fail(e.status === 409 ? { message: 'The draft changed meanwhile — open the editor and restore from Settings › History.' } : e);
              });
            });
          }, 'sm', 'history')]));
      });
    }, fail);
  }
  WLS.versionsDialog = versionsDialog;

  /* Share / QR: the published canonical address only (never a draft or a signed preview). */
  var qrWait = null;
  function loadQr() {
    if (window.WLQR) return Promise.resolve(window.WLQR);
    if (qrWait) return qrWait;
    qrWait = new Promise(function (res, rej) {
      var s = document.createElement('script');
      s.src = (WLS.B.assetBase || '../apps/assets/') + 'wl-qr.js';
      s.onload = function () { if (window.WLQR) res(window.WLQR); else rej(); };
      s.onerror = function () { qrWait = null; rej(); };
      document.head.appendChild(s);
    });
    return qrWait;
  }
  function shareDialog(p) {
    var dl = dialog('Share', p.title || p.name);
    dl.foot.appendChild(btn('Close', function () { dl.close(); }, 'ghost'));
    if (!p.liveUrl) {
      dl.body.appendChild(h('div', { class: 'ls-note', html: I('info') }, h('div', null, [h('b', { text: 'Publish to share' }), h('p', { text: 'This page has no public address yet. A private preview link (30 minutes) is available from Preview draft.' })])));
      return;
    }
    var url = p.liveUrl;
    if (p.changes) dl.body.appendChild(h('div', { class: 'ls-note warn', html: I('info') }, h('div', null, [h('b', { text: 'Shares the published version' }), h('p', { text: 'The draft has changes that are not public yet.' })])));
    var row = h('div', { class: 'ls-copyrow' }, [h('span', { text: url, title: url }), btn('Copy link', function () { copy(url); }, 'sm', 'copy')]);
    var qrBox = h('div', { class: 'ls-qr' }, h('p', { class: 'ls-hint', text: 'Making the QR code…' }));
    var acts = h('div', { class: 'ls-inline ls-wrap', style: 'justify-content:center;margin-top:12px' });
    if (navigator.share) acts.appendChild(btn('Share via…', function () { navigator.share({ title: p.title || p.name, url: url }).catch(function () {}); }, 'sm', 'share'));
    add(dl.body, [row, h('div', { style: 'margin-top:16px' }, qrBox), acts]);
    loadQr().then(function (Q) {
      var c = Q.canvas(url, { scale: 8, margin: 4 });
      c.setAttribute('role', 'img'); c.setAttribute('aria-label', 'QR code for ' + url);
      qrBox.innerHTML = ''; qrBox.appendChild(c);
      acts.appendChild(btn('Download PNG', function () {
        try { c.toBlob(function (b) { if (b) download('qr-' + slugify(p.address || p.name) + '.png', b, 'image/png'); else toast('The QR image could not be saved.', true); }, 'image/png'); }
        catch (e) { toast('The QR image could not be saved.', true); }
      }, 'sm', 'down'));
    }, function () { qrBox.innerHTML = ''; qrBox.appendChild(h('p', { class: 'ls-hint bad', text: 'The QR code could not load. Copy the link instead.' })); });
  }
  WLS.shareDialog = shareDialog;

  /* New page: template gallery / blank / Linktree import, then name, public title, language and preferred address. */
  function newPage(presetTemplate) {
    var B = WLS.B, choice = { source: 'template', templateId: presetTemplate || ((B.templates || [])[0] || {}).id || 0, legacyId: 0 };
    if (!(B.templates || []).length && !presetTemplate) choice.source = 'blank';
    var dl = dialog('New link page', 'Pick a starting point. Everything can be changed afterwards.', { wide: true });
    var grid = h('div', { class: 'ls-tpls' });
    function mark() { Array.prototype.forEach.call(grid.children, function (c) { c.setAttribute('aria-pressed', c.getAttribute('data-k') === (choice.source === 'template' ? 'template:' + choice.templateId : choice.source + ':x') ? 'true' : 'false'); }); }
    (B.templates || []).forEach(function (t) {
      var c = h('div', { class: 'ls-tpl pick', role: 'button', tabindex: '0', 'data-k': 'template:' + t.id }, [
        h('div', { class: 'ls-thumb', style: 'height:250px' }, h('iframe', { src: frameUrl('template', t.id), title: t.name + ' preview', loading: 'lazy', tabindex: '-1', 'aria-hidden': 'true' })),
        h('div', { class: 'ls-tpl-b' }, [h('h3', { text: t.name }), h('p', { text: t.description || '' })])]);
      var pick = function () { choice.source = 'template'; choice.templateId = +t.id; mark(); };
      c.addEventListener('click', pick); c.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
      grid.appendChild(c);
    });
    var blank = h('div', { class: 'ls-tpl pick', role: 'button', tabindex: '0', 'data-k': 'blank:x' }, [h('div', { class: 'ls-thumb', style: 'height:250px' }, h('div', { class: 'ls-thumb-blank', text: 'Blank page' })),
      h('div', { class: 'ls-tpl-b' }, [h('h3', { text: 'Blank' }), h('p', { text: 'A clean page with one section and one link.' })])]);
    var pickBlank = function () { choice.source = 'blank'; mark(); };
    blank.addEventListener('click', pickBlank); blank.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pickBlank(); } });
    grid.appendChild(blank);
    dl.body.appendChild(grid);
    if ((B.legacy || []).length) {
      var legacySel = h('select', { class: 'ls-in' }, [h('option', { value: '0', text: 'Choose a Download page…' })].concat(B.legacy.map(function (l) { return h('option', { value: l.id, text: (l.title || l.slug) + ' — /' + l.slug + (+l.active ? '' : ' (off)') }); })));
      legacySel.addEventListener('change', function () { choice.legacyId = +legacySel.value; if (choice.legacyId) { choice.source = 'legacy'; mark(); } });
      dl.body.appendChild(h('div', { class: 'ls-field', style: 'margin-top:16px' }, [h('label', { text: 'Or copy an existing Download page (one-way copy)' }), legacySel]));
    }
    var name = h('input', { class: 'ls-in', type: 'text', maxlength: 120, placeholder: 'e.g. Summer campaign' });
    var title = h('input', { class: 'ls-in', type: 'text', maxlength: 120, placeholder: 'Keep the template’s title' });
    var lang = h('select', { class: 'ls-in' }, [h('option', { value: 'en', text: 'English' }), h('option', { value: 'fil', text: 'Filipino' })]);
    var rk = h('select', { class: 'ls-in' }, [h('option', { value: '', text: 'Decide when publishing' }), h('option', { value: 'path', text: B.mainHost + '/…' }), h('option', { value: 'apps', text: B.appsHost })]);
    var slug = h('input', { class: 'ls-in', type: 'text', maxlength: 64, placeholder: 'your-path', hidden: true, spellcheck: 'false', autocomplete: 'off' });
    var av = h('p', { class: 'ls-hint', 'aria-live': 'polite' });
    var t2 = 0;
    rk.addEventListener('change', function () { slug.hidden = rk.value !== 'path'; av.textContent = rk.value === 'apps' ? 'Remembered for the publish review. Nothing is reserved until you publish.' : ''; });
    slug.addEventListener('input', function () {
      slug.value = slug.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'); clearTimeout(t2);
      t2 = setTimeout(function () { api('route_check', { kind: 'path', slug: slug.value, id: 0 }).then(function (r) { av.className = 'ls-hint ' + (r.available ? 'ok' : 'bad'); av.textContent = r.available ? 'Available now — reserved only when you publish.' : r.message; }, function () {}); }, 350);
    });
    add(dl.body, [h('div', { class: 'ls-row2', style: 'margin-top:16px' }, [h('div', { class: 'ls-field' }, [h('label', { text: 'Page name (only admins see it)' }), name]), h('div', { class: 'ls-field' }, [h('label', { text: 'Public title' }), title])]),
      h('div', { class: 'ls-row2' }, [h('div', { class: 'ls-field' }, [h('label', { text: 'Language of the page’s buttons' }), lang]), h('div', { class: 'ls-field' }, [h('label', { text: 'Preferred address (optional)' }), rk, slug, av])])]);
    mark();
    dl.foot.appendChild(btn('Import instead…', function () { dl.close(); importDialog('page'); }, 'ghost grow', 'importI'));
    dl.foot.appendChild(btn('Cancel', function () { dl.close(); }, 'ghost'));
    var create = btn('Create draft', function () {
      if (choice.source === 'legacy' && !choice.legacyId) { toast('Choose the page to copy.', true); return; }
      create.disabled = true;
      api('create', { source: choice.source, templateId: choice.templateId, legacyId: choice.legacyId, name: name.value.trim(), title: title.value.trim(), locale: lang.value,
        routeKind: rk.value, routeSlug: rk.value === 'path' ? slug.value.trim() : '' }).then(function (r) { setPages(r); dl.close(); WLS.openEditor(+r.id); }, function (e) { create.disabled = false; fail(e); });
    }, 'pri', 'plus');
    dl.foot.appendChild(create);
  }
  WLS.newPage = newPage;

  /* Import: a Link Studio .json (page or template) — always a new draft/template, never an overwrite. */
  function importDialog(kind) {
    var dl = dialog(kind === 'template' ? 'Import a template' : 'Import a page', 'Choose a .json file made with Export. It becomes a new ' + (kind === 'template' ? 'template' : 'private draft') + ' with new ids — nothing existing is replaced.');
    var input = h('input', { type: 'file', accept: '.json,application/json', class: 'ls-in' });
    var name = h('input', { class: 'ls-in', type: 'text', maxlength: 120, placeholder: 'Keep the name from the file' });
    var out = h('div');
    add(dl.body, [h('div', { class: 'ls-field' }, [h('label', { text: 'File' }), input]), kind === 'page' ? h('div', { class: 'ls-field' }, [h('label', { text: 'Page name (optional)' }), name]) : null, out]);
    dl.foot.appendChild(btn('Cancel', function () { dl.close(); }, 'ghost'));
    var go = btn('Import', function () {
      var f = input.files[0];
      if (!f) { toast('Choose a file first.', true); return; }
      if (f.size > 2.3 * 1048576) { toast('That file is larger than 2 MB.', true); return; }
      go.disabled = true;
      readFile(f).then(function (text) {
        var obj; try { obj = JSON.parse(text); } catch (e) { throw { message: 'That file is not valid JSON.' }; }
        return api(kind === 'template' ? 'template_import' : 'page_import', { file: obj, name: name.value.trim() });
      }).then(function (r) {
        if (kind === 'template') { Object.assign(WLS.B, { templates: r.templates, templatesTrash: r.templatesTrash, starters: r.starters }); }
        else setPages(r);
        out.innerHTML = '';
        add(out, [h('div', { class: 'ls-note', html: I('check') }, h('div', null, [h('b', { text: 'Imported' }), h('ul', { class: 'ls-report' }, (r.report || []).map(function (x) { return h('li', { text: x }); }))]))]);
        dl.foot.innerHTML = '';
        dl.foot.appendChild(btn('Close', function () { dl.close(); renderManager(kind === 'template' ? 'templates' : 'pages'); }, 'ghost'));
        dl.foot.appendChild(btn(kind === 'template' ? 'Edit the template' : 'Open the draft', function () { dl.close(); if (kind === 'template') openTemplate(+r.templateId); else WLS.openEditor(+r.id); }, 'pri', 'edit'));
      }, function (e) { go.disabled = false; fail(e); });
    }, 'pri', 'importI');
    dl.foot.appendChild(go);
  }
  WLS.importDialog = importDialog;

  /* Links import: CSV (with a header row) or a pasted list → preview with column mapping → a new draft. */
  var FIELDS = [['title', 'Title', /^(title|name|label|text)$/], ['url', 'URL', /^(url|link|href|address|destination)$/], ['description', 'Description', /^(description|desc|subtitle|subtext|note)$/],
    ['image', 'Image', /^(image|img|thumbnail|icon|picture)$/], ['collection', 'Collection', /^(collection|section|group|category)$/], ['order', 'Order', /^(order|position|sort|#)$/], ['visible', 'Visible', /^(visible|visibility|show|hidden|status|active)$/]];
  function parseCsv(text) {
    var first = text.split(/\r?\n/)[0] || '', sep = (first.match(/\t/g) || []).length > (first.match(/,/g) || []).length ? '\t' : (first.match(/;/g) || []).length > (first.match(/,/g) || []).length ? ';' : ',';
    var rows = [], row = [], cell = '', q = false;
    for (var i = 0; i < text.length; i++) {
      var ch = text[i];
      if (q) { if (ch === '"') { if (text[i + 1] === '"') { cell += '"'; i++; } else q = false; } else cell += ch; continue; }
      if (ch === '"' && cell === '') { q = true; continue; }
      if (ch === sep) { row.push(cell); cell = ''; continue; }
      if (ch === '\n' || ch === '\r') { if (ch === '\r' && text[i + 1] === '\n') i++; row.push(cell); cell = ''; if (row.some(function (c) { return c.trim() !== ''; })) rows.push(row); row = []; continue; }
      cell += ch;
    }
    row.push(cell); if (row.some(function (c) { return c.trim() !== ''; })) rows.push(row);
    return rows;
  }
  function parseList(text) {
    return text.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean).map(function (l) {
      var m = l.match(/(https?:\/\/\S+|mailto:\S+|tel:\S+)/i), url = m ? m[1].replace(/[),.;]+$/, '') : '';
      var title = (m ? l.replace(m[0], '') : l).replace(/[\s,;|–—-]+$/, '').replace(/^[\s,;|–—-]+/, '').trim();
      return { title: title, url: url };
    });
  }
  function linksImportDialog() {
    var dl = dialog('Import links', 'Paste a list (one link per line: “Title – https://…”) or choose a CSV file with a header row. You get a preview first; the result is a new private draft.', { wide: true });
    var ta = h('textarea', { class: 'ls-in', rows: 7, placeholder: 'Waiz Earn website – https://waizearn.com\nTelegram channel, https://t.me/waizearn\n\nor a CSV:\ntitle,url,collection\nOur site,https://waizearn.com,Main' });
    var file = h('input', { type: 'file', accept: '.csv,text/csv,text/plain', class: 'ls-in' });
    var name = h('input', { class: 'ls-in', type: 'text', maxlength: 120, value: 'Imported links' });
    var ptitle = h('input', { class: 'ls-in', type: 'text', maxlength: 120, placeholder: 'Shown at the top of the page' });
    var prev = h('div');
    var state = { rows: [], map: {} };
    file.addEventListener('change', function () { var f = file.files[0]; if (f) readFile(f).then(function (t) { ta.value = t; build(); }, fail); });
    var tt = 0; ta.addEventListener('input', function () { clearTimeout(tt); tt = setTimeout(build, 300); });
    function build() {
      var text = ta.value.trim(); prev.innerHTML = ''; state.rows = [];
      if (!text) return;
      var csv = parseCsv(text), head = (csv[0] || []).map(function (c) { return c.trim().toLowerCase(); });
      var isCsv = csv.length > 1 && head.length > 1 && head.some(function (c) { return /^(url|link|href|address)$/.test(c); });
      if (isCsv) {
        state.map = {};
        FIELDS.forEach(function (f) { var i = head.findIndex(function (c) { return f[2].test(c); }); state.map[f[0]] = i; });
        var mapRow = h('div', { class: 'ls-inline ls-wrap', style: 'gap:10px;margin:10px 0' });
        FIELDS.forEach(function (f) {
          var s = h('select', { class: 'ls-in', style: 'width:auto;min-width:130px' }, [h('option', { value: '-1', text: f[1] + ': —' })].concat(head.map(function (c, i) { return h('option', { value: i, text: f[1] + ': ' + (csv[0][i] || '#' + (i + 1)), selected: state.map[f[0]] === i }); })));
          s.addEventListener('change', function () { state.map[f[0]] = +s.value; table(csv.slice(1)); });
          mapRow.appendChild(s);
        });
        prev.appendChild(h('p', { class: 'ls-hint', text: 'Columns found — check the mapping:' }));
        prev.appendChild(mapRow);
        table(csv.slice(1));
      } else {
        state.map = null;
        state.rows = parseList(text);
        drawTable(state.rows);
      }
    }
    function table(data) {
      state.rows = data.map(function (r) { var o = {}; FIELDS.forEach(function (f) { var i = state.map[f[0]]; o[f[0]] = i >= 0 ? String(r[i] || '').trim() : ''; }); return o; });
      drawTable(state.rows);
    }
    function drawTable(rows) {
      var old = prev.querySelector('.ls-csv-wrap'); if (old) old.parentNode.removeChild(old);
      var ok = function (u) { return /^(https?:\/\/[^\s"<>]+\.[^\s"<>]+|mailto:[^\s]+@[^\s]+|tel:\+?[0-9 ()-]{5,})$/i.test(u); };
      var bad = rows.filter(function (r) { return r.url && !ok(r.url); }).length;
      var wrap = h('div', { class: 'ls-csv-wrap' }, [h('p', { class: 'ls-hint' + (bad ? ' warn' : ''), text: rows.length + ' link(s)' + (bad ? ' · ' + bad + ' address(es) are not valid and will need a destination' : '') + (rows.length > 50 ? ' · showing the first 50' : '') }),
        h('table', { class: 'ls-csv' }, [h('thead', null, h('tr', null, ['Title', 'URL', 'Collection', 'Visible'].map(function (x) { return h('th', { text: x }); }))),
          h('tbody', null, rows.slice(0, 50).map(function (r) { return h('tr', null, [h('td', { text: r.title || '—' }), h('td', { class: r.url && !ok(r.url) ? 'bad' : '', text: r.url || '—' }), h('td', { text: r.collection || 'Links' }), h('td', { text: /^(0|no|false|hidden|off)$/i.test(r.visible || '') ? 'Hidden' : 'Yes' })]); }))])]);
      prev.appendChild(wrap);
    }
    add(dl.body, [h('div', { class: 'ls-field' }, [h('label', { text: 'Links' }), ta]), h('div', { class: 'ls-field' }, [h('label', { text: 'Or a CSV file' }), file]),
      h('div', { class: 'ls-row2' }, [h('div', { class: 'ls-field' }, [h('label', { text: 'Page name' }), name]), h('div', { class: 'ls-field' }, [h('label', { text: 'Public title' }), ptitle])]), prev]);
    dl.foot.appendChild(btn('Cancel', function () { dl.close(); }, 'ghost'));
    var go = btn('Create draft', function () {
      if (!state.rows.length) { toast('Paste links or choose a file first.', true); return; }
      go.disabled = true;
      api('links_import', { rows: state.rows.slice(0, 300), name: name.value.trim(), title: ptitle.value.trim() }).then(function (r) {
        setPages(r); dl.close(); toast((r.report || []).join(' '));
        WLS.openEditor(+r.id);
      }, function (e) { go.disabled = false; fail(e); });
    }, 'pri', 'plus');
    dl.foot.appendChild(go);
  }
  WLS.linksImportDialog = linksImportDialog;

  /* Template cards (manager strip + Templates tab). */
  function setTemplates(r) { if (r) Object.assign(WLS.B, { templates: r.templates || WLS.B.templates, templatesTrash: r.templatesTrash || WLS.B.templatesTrash, starters: r.starters || WLS.B.starters }); }
  function templateCard(t) {
    var more = ib('more', 'More actions for ' + t.name, function () {
      menu(more, [{ label: 'Rename', icon: 'edit', run: function () {
          promptDlg('Rename template', [{ key: 'name', label: 'Name', value: t.name }, { key: 'description', label: 'Description', value: t.description || '', multiline: true, max: 255 }]).then(function (v) {
            if (v) api('template_rename', { templateId: +t.id, name: v.name, description: v.description }).then(function (r) { setTemplates(r); renderManager(); }, fail);
          });
        } },
        { label: 'Duplicate', icon: 'copy', run: function () { api('template_duplicate', { templateId: +t.id }).then(function (r) { setTemplates(r); toast('Template duplicated.'); renderManager(); }, fail); } },
        { label: 'Export (.json)', icon: 'exportI', run: function () { api('template_export', { templateId: +t.id }).then(function (r) { download('waiz-template-' + slugify(t.name) + '.json', JSON.stringify(r.file, null, 2)); }, fail); } },
        '-', { label: 'Move to trash', icon: 'trash', danger: true, run: function () {
          api('template_state', { templateId: +t.id, state: 'trash' }).then(function (r) { setTemplates(r); toast('Moved to trash. Pages made from it are not affected.'); renderManager(); }, fail);
        } }]);
    }, 'box');
    return h('div', { class: 'ls-tcard' }, [
      h('div', { class: 'ls-thumb' }, h('iframe', { src: frameUrl('template', t.id), title: t.name + ' preview', loading: 'lazy', tabindex: '-1', 'aria-hidden': 'true' })),
      h('div', { style: 'min-width:0' }, [h('h3', null, [t.name, t.seed_key ? h('span', { class: 'ls-tag', text: 'Starter' }) : null]), h('p', { text: t.description || 'Header, links and images included.' }),
        h('div', { class: 'acts' }, [btn('Use template', function () { newPage(+t.id); }, 'out use'), btn('Edit', function () { openTemplate(+t.id); }, 'ghost'), more])])]);
  }
  function openTemplate(id) { if (WLS.openTemplate) WLS.openTemplate(id); else toast('Reload the page to edit templates.', true); }
  function newTemplate() {
    promptDlg('New template', [{ key: 'name', label: 'Template name', value: '', ph: 'e.g. Event page' }, { key: 'description', label: 'Description', value: '', multiline: true, max: 255 }], 'Create template',
      'A blank starting point. Templates never change pages made from them.').then(function (v) {
      if (!v) return;
      api('template_blank', { name: v.name, description: v.description }).then(function (r) { setTemplates(r); openTemplate(+r.templateId); }, fail);
    });
  }
  WLS.newTemplate = newTemplate;
  function templateStrip(panel) {
    var T = WLS.B.templates || [];
    var head = h('div', { class: 'ls-strip-h' }, [h('h3', { text: 'Start with a template' }), h('span', { class: 'sep' }), h('span', { class: 'sub', text: T.length + ' ready-made design' + (T.length === 1 ? '' : 's') })]);
    var view = h('a', { href: '#tab=templates' }, ['View templates', h('span', { html: I('arrowR') })]);
    view.addEventListener('click', function (e) { e.preventDefault(); renderManager('templates'); });
    head.appendChild(view);
    panel.appendChild(head);
    if (!T.length) panel.appendChild(h('div', { class: 'ls-empty ls-card', style: 'min-height:120px' }, [h('p', { text: 'No templates in the gallery. Restore the starters in Templates.' })]));
    else {
      var strip = h('div', { class: 'ls-tstrip' });
      T.slice().sort(function (a, b) { return (!!b.seed_key - !!a.seed_key) || (+a.id - +b.id); }).slice(0, 3).forEach(function (t) { strip.appendChild(templateCard(t)); });
      panel.appendChild(strip);
    }
    panel.appendChild(h('div', { class: 'ls-foot' }, [(function () { var b = h('button', { type: 'button', class: 'ls-linkbtn' }, ['Create a blank template', h('span', { html: I('arrowR') })]); b.addEventListener('click', newTemplate); return b; })()]));
  }

  function templatesPanel(panel) {
    var B = WLS.B;
    var missing = (B.starters || []).filter(function (s) { return s.state !== 'active'; });
    if (missing.length) panel.appendChild(h('div', { class: 'ls-note', html: I('star') }, h('div', { style: 'flex:1' }, [h('b', { text: 'Restore starter templates' }),
      h('p', { text: 'Would bring back: ' + missing.map(function (s) { return s.name + (s.state === 'trash' ? ' (from trash)' : ' (original)'); }).join(', ') + '. Customized templates are never overwritten.' }),
      h('div', { style: 'margin-top:8px' }, btn('Restore ' + missing.length, function () { api('restore_starters').then(function (r) { setTemplates(r); toast(r.restored + ' restored.'); renderManager(); }, fail); }, 'sm', 'undo'))])));
    panel.appendChild(h('div', { class: 'ls-toolbar' }, [h('p', { class: 'ls-hint', style: 'flex:1', text: 'Templates are copied into new pages: editing or deleting a template never changes a page made from it.' }),
      btn('Import template', function () { importDialog('template'); }, 'ghost', 'importI'), btn('New template', newTemplate, 'pri', 'plus')]));
    if (!(B.templates || []).length) panel.appendChild(h('div', { class: 'ls-empty ls-card' }, [h('h3', { text: 'No templates' }), h('p', { text: 'Create one, import one, or restore the starters.' })]));
    else { var g = h('div', { class: 'ls-tstrip' }); B.templates.forEach(function (t) { g.appendChild(templateCard(t)); }); panel.appendChild(g); }
    if ((B.templatesTrash || []).length) {
      panel.appendChild(h('h4', { class: 'ls-h', style: 'margin-top:24px', text: 'Template trash' }));
      var tl = h('div', { class: 'ls-vers' });
      B.templatesTrash.forEach(function (t) {
        tl.appendChild(h('div', { class: 'ls-ver', html: I('trash') }, [h('div', { class: 't' }, [h('b', { text: t.name }), h('small', { text: t.description || '' })]),
          btn('Restore', function () { api('template_state', { templateId: +t.id, state: 'active' }).then(function (r) { setTemplates(r); renderManager(); }, fail); }, 'sm', 'undo')]));
      });
      panel.appendChild(tl);
    }
  }

  /* Assets: uploads (with where-used + archive) and the built-in brand art. */
  function assetsPanel(panel) {
    var input = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp,image/gif,application/pdf', multiple: true, hidden: true });
    var drop = h('div', { class: 'ls-drop', role: 'button', tabindex: '0' }, [h('span', { html: I('upload') }), h('b', { text: 'Drop images or PDFs here, or click to choose' }),
      h('span', { class: 'ls-hint', text: 'JPG, PNG, WebP or GIF up to 10 MB and 24 megapixels (stored as WebP, at most 1600 px, metadata removed) · PDF for downloads.' })]);
    var stat = h('p', { class: 'ls-hint', 'aria-live': 'polite' });
    var q = h('input', { class: 'ls-in', type: 'search', placeholder: 'Search uploads…', 'aria-label': 'Search uploads' });
    var grid = h('div', { class: 'ls-assets' }, h('p', { class: 'ls-hint', text: 'Loading…' }));
    var rows = [];
    drop.addEventListener('click', function () { input.click(); });
    drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
    drop.addEventListener('dragover', function (e) { e.preventDefault(); drop.classList.add('over'); });
    drop.addEventListener('dragleave', function () { drop.classList.remove('over'); });
    drop.addEventListener('drop', function (e) { e.preventDefault(); drop.classList.remove('over'); send(e.dataTransfer.files); });
    input.addEventListener('change', function () { send(input.files); input.value = ''; });
    q.addEventListener('input', draw);
    function send(files) {
      var list = Array.prototype.slice.call(files || []), i = 0;
      (function next() {
        if (i >= list.length) { stat.textContent = list.length ? 'Uploaded.' : ''; load(); return; }
        var f = list[i++];
        stat.textContent = 'Uploading ' + f.name + ' (' + i + ' of ' + list.length + ')…';
        upload(f).then(next, function (e) { fail(e); next(); });
      })();
    }
    function draw() {
      grid.innerHTML = '';
      var needle = q.value.trim().toLowerCase(), list = rows.filter(function (a) { return !needle || (a.name + ' ' + a.path + ' ' + (a.alt || '')).toLowerCase().indexOf(needle) >= 0; });
      if (!list.length) { grid.appendChild(h('p', { class: 'ls-hint', text: rows.length ? 'No uploads match.' : 'No uploads yet. The built-in art below is always available in the editor.' })); return; }
      list.forEach(function (a) {
        grid.appendChild(h('div', { class: 'ls-asset' }, [h('div', { class: 'ls-asset-img' }, a.kind === 'file' ? h('span', { class: 'ls-tag', text: 'PDF' }) : h('img', { src: a.url, alt: a.alt || '', loading: 'lazy' })),
          h('div', { class: 'ls-asset-b' }, [h('b', { text: a.name || a.path, title: a.name }), h('span', { text: (a.width ? a.width + '×' + a.height + ' · ' : '') + Math.max(1, Math.round(a.bytes / 1024)) + ' KB · ' + (a.mime || '') }),
            h('div', { class: 'ls-inline' }, [btn('Where used', function () {
              api('asset_usage', { assetId: +a.id }).then(function (u) { toast(u.usage.length ? 'Used by: ' + u.usage.map(function (x) { return x.name + ' (' + x.kind + ')'; }).join(', ') : 'Not used anywhere.'); }, fail);
            }, 'ghost sm'), btn('Archive', function () { api('asset_archive', { assetId: +a.id }).then(function () { toast('Archived.'); load(); }, fail); }, 'ghost sm')])])]));
      });
    }
    function load() { api('assets').then(function (r) { rows = r.assets || []; draw(); }, fail); }
    var art = h('div', { class: 'ls-gallery' });
    (WLS.B.art || []).forEach(function (a) { art.appendChild(h('div', { class: 'ls-asset', style: 'padding:6px' }, [h('div', { class: 'ls-asset-img', style: 'height:90px' }, h('img', { src: a.url, alt: '', loading: 'lazy' })), h('div', { class: 'ls-hint', style: 'padding:6px 4px 2px', text: a.label })])); });
    add(panel, [drop, input, stat, h('div', { class: 'ls-toolbar' }, [h('div', { class: 'ls-search', html: I('search') }, q)]), grid,
      h('h4', { class: 'ls-h', style: 'margin-top:26px', text: 'Built-in brand art (always available, read-only)' }), art]);
    load();
  }

  /* Insights: traffic (daily totals) + the sign-up inbox. */
  function insightsPanel(panel) {
    var B = WLS.B, n = (B.inbox && B.inbox.total) || 0;
    var sub = h('div', { class: 'ls-seg quiet ls-subtabs', role: 'tablist', style: 'display:inline-flex' });
    [['traffic', 'Traffic'], ['signups', 'Sign-ups' + (n ? ' (' + n + ')' : '')]].forEach(function (s) {
      var b = h('button', { type: 'button', role: 'tab', 'aria-pressed': M.sub === s[0] ? 'true' : 'false', text: s[1] });
      b.addEventListener('click', function () { M.sub = s[0]; renderManager('insights'); });
      sub.appendChild(b);
    });
    panel.appendChild(h('div', null, sub));
    if (M.sub === 'signups') { inboxPanel(panel); return; }
    var pages = (B.pages || []).filter(function (p) { return +p.version_no > 0; });
    if (!pages.length) { panel.appendChild(h('div', { class: 'ls-empty ls-card' }, [h('h3', { text: 'No published pages yet' }), h('p', { text: 'Insights start when a page is live. Nothing is invented before that.' })])); return; }
    if (!M.insightsPage || !pages.some(function (p) { return +p.id === M.insightsPage; })) M.insightsPage = +pages[0].id;
    var sel = h('select', { class: 'ls-in', style: 'max-width:360px' }, pages.map(function (p) { return h('option', { value: p.id, selected: +p.id === M.insightsPage, text: p.name + (p.address ? ' — ' + p.address : '') }); }));
    sel.addEventListener('change', function () { M.insightsPage = +sel.value; load(); });
    var seg = h('div', { class: 'ls-seg' });
    [7, 30, 90].forEach(function (d) { var b = h('button', { type: 'button', 'aria-pressed': M.days === d ? 'true' : 'false', text: d + ' days' }); b.addEventListener('click', function () { M.days = d; Array.prototype.forEach.call(seg.children, function (c) { c.setAttribute('aria-pressed', c === b ? 'true' : 'false'); }); load(); }); seg.appendChild(b); });
    var out = h('div', null, h('p', { class: 'ls-hint', text: 'Loading…' }));
    add(panel, [h('div', { class: 'ls-toolbar' }, [sel, seg]), out,
      h('p', { class: 'ls-hint', style: 'margin-top:12px', text: 'Daily totals per page (Manila days). No visitor ids, cookies or IP addresses; known bots are ignored; previews and the editor are never counted. Taps and views are shown separately — taps per view can exceed one, so no “CTR” is claimed.' })]);
    function load() {
      api('stats', { id: M.insightsPage, days: M.days }).then(function (r) {
        var s = r.stats, t = s.totals || {}, num = function (k) { return +(t[k] || 0); };
        out.innerHTML = '';
        var kpi = function (label, v, hint) { return h('div', { class: 'ls-kpi' }, [h('span', { text: label }), h('b', { text: v.toLocaleString() }), hint ? h('small', { text: hint }) : null]); };
        out.appendChild(h('div', { class: 'ls-kpis' }, [kpi('Page views', num('view')), kpi('Outbound taps', num('click'), 'links, apps, socials'), kpi('Apps opened', num('reveal') + num('picker'), 'reveals + pickers'),
          kpi('Shares', num('share')), kpi('Copies & downloads', num('copy') + num('download')), kpi('Media plays', num('media'))]));
        var days = [], map = {};
        (s.series || []).forEach(function (row) { map[row.day] = row; });
        var end = new Date(), count = Math.min(M.days, 30);
        for (var i = count - 1; i >= 0; i--) { var d = new Date(end.getTime() - i * 86400000 + 8 * 3600000), key = d.toISOString().slice(0, 10); days.push({ key: key, v: +((map[key] || {}).views || 0), c: +((map[key] || {}).clicks || 0) }); }
        var max = Math.max(1, Math.max.apply(null, days.map(function (x) { return Math.max(x.v, x.c); })));
        var bars = h('div', { class: 'ls-bars', role: 'img', 'aria-label': 'Daily views and taps' });
        days.forEach(function (x) {
          bars.appendChild(h('div', { class: 'ls-bar', title: x.key + ': ' + x.v + ' views, ' + x.c + ' taps' }, [h('div', { style: 'display:flex;gap:2px;align-items:flex-end;width:100%;justify-content:center;flex:1' }, [
            h('i', { style: 'height:' + Math.round(x.v / max * 100) + '%' }), h('i', { class: 'c', style: 'height:' + Math.round(x.c / max * 100) + '%' })]), h('small', { text: x.key.slice(5) })]));
        });
        add(out, [bars, h('div', { class: 'ls-legend' }, [h('span', null, [h('i'), 'Views']), h('span', null, [h('i', { class: 'c' }), 'Taps'])])]);
        var top = s.top || [];
        out.appendChild(h('h4', { class: 'ls-h', text: 'Most tapped' }));
        if (!top.length) out.appendChild(h('p', { class: 'ls-hint', text: 'No taps in this period yet.' }));
        else out.appendChild(h('table', { class: 'ls-table' }, [h('thead', null, h('tr', null, [h('th', { text: 'Card / choice' }), h('th', { text: 'Taps', style: 'text-align:right' })])),
          h('tbody', null, top.map(function (row) {
            var key = row.item ? row.block + ':' + row.item : row.block, nm = r.names[key] || r.names[row.block] || (row.block === 'social' ? 'Social icon · ' + row.item : row.block === 'footer' ? 'Footer link' : row.block || 'Page');
            if (row.item && r.names[row.block] && r.names[key]) nm = r.names[row.block] + ' › ' + r.names[key];
            return h('tr', null, [h('td', { text: nm }), h('td', { text: (+row.n).toLocaleString(), style: 'text-align:right;font-variant-numeric:tabular-nums' })]);
          }))]));
      }, fail);
    }
    load();
  }
  function inboxPanel(panel) {
    var B = WLS.B, pages = (B.pages || []).filter(function (p) { return p.state !== 'trash'; });
    var sel = h('select', { class: 'ls-in', style: 'max-width:340px' }, [h('option', { value: '0', text: 'All pages' })].concat(pages.map(function (p) { return h('option', { value: p.id, selected: +p.id === M.inboxPage, text: p.name }); })));
    var ret = h('select', { class: 'ls-in', style: 'width:auto', 'aria-label': 'Keep sign-ups for' }, [30, 90, 180, 365, 730].map(function (d) { return h('option', { value: d, text: 'Keep ' + (d >= 365 ? (d / 365) + ' year' + (d > 365 ? 's' : '') : d + ' days') }); }));
    var out = h('div', null, h('p', { class: 'ls-hint', text: 'Loading…' }));
    var csvB = btn('Export CSV', function () {
      api('inbox_csv', { pageId: M.inboxPage }).then(function (r) { if (!r.count) { toast('Nothing to export.'); return; } download(r.filename, r.csv, 'text/csv;charset=utf-8'); toast(r.count + ' row(s) exported.'); }, fail);
    }, 'ghost', 'exportI');
    var clearB = btn('Delete all shown', function () {
      confirmDlg('Delete these sign-ups?', M.inboxPage ? 'Every sign-up of the selected page is deleted permanently.' : 'Every sign-up of every page is deleted permanently.', 'Delete', true).then(function (ok) {
        if (ok) api('inbox_clear', { pageId: M.inboxPage }).then(function (r) { B.inbox = r.counts; toast(r.deleted + ' deleted.'); load(); }, fail);
      });
    }, 'danger', 'trash');
    sel.addEventListener('change', function () { M.inboxPage = +sel.value; load(); });
    ret.addEventListener('change', function () { api('inbox_retention', { days: +ret.value }).then(function (r) { toast('Sign-ups are kept ' + r.retention + ' days' + (r.purged ? ' — ' + r.purged + ' older removed.' : '.')); if (r.purged) load(); }, fail); });
    add(panel, [h('div', { class: 'ls-toolbar' }, [sel, h('span', { class: 'ls-grow' }), ret, csvB, clearB]), out,
      h('p', { class: 'ls-hint', style: 'margin-top:12px', text: 'Collected by Email sign-up blocks on live pages (Add block › Forms). Stored here only: no email is sent and nobody is subscribed anywhere automatically. Each row keeps the consent text the person agreed to. The IP address is never stored.' })]);
    function load() {
      api('inbox', { pageId: M.inboxPage }).then(function (r) {
        B.inbox = r.counts;
        Array.prototype.forEach.call(ret.options, function (o) { o.selected = +o.value === +r.retention; });
        if (![30, 90, 180, 365, 730].some(function (d) { return d === +r.retention; })) ret.appendChild(h('option', { value: r.retention, text: 'Keep ' + r.retention + ' days', selected: true }));
        out.innerHTML = '';
        if (!r.rows.length) { out.appendChild(h('div', { class: 'ls-empty ls-card', style: 'min-height:160px' }, [h('span', { html: I('inbox') }), h('h3', { text: 'No sign-ups yet' }), h('p', { text: 'Add an “Email signup” block to a page and publish it. New sign-ups appear here.' })])); return; }
        out.appendChild(h('div', { class: 'ls-box', style: 'padding:6px 10px' }, h('table', { class: 'ls-tbl' }, [h('thead', null, h('tr', null, [h('th', { text: 'Date (Manila)' }), h('th', { text: 'Email' }), h('th', { text: 'Name' }), h('th', { text: 'Page · form' }), h('th', { text: '' })])),
          h('tbody', null, r.rows.map(function (x) {
            return h('tr', null, [h('td', { text: fmtTime(x.created_at) }), h('td', null, h('a', { href: 'mailto:' + x.email, text: x.email })), h('td', { text: x.name || '—' }), h('td', { text: (x.page_name || 'Deleted page') + ' · ' + x.form, title: 'Consent: ' + (x.consent_text || '—') }),
              h('td', { class: 'acts' }, ib('trash', 'Delete this sign-up', function () { api('inbox_delete', { leadId: +x.id }).then(function (d) { B.inbox = d.counts; load(); }, fail); }))]);
          }))])));
      }, fail);
    }
    load();
  }

  /* Routes: connection check, live addresses, address checker, app emergency switches. */
  function connCard(hc, onCheck) {
    var st = !hc ? ['', 'Not checked yet', 'Check that ' + WLS.B.appsHost + ' answers over HTTPS with Link Studio.', 'globe']
      : hc.state === 'ready' ? ['ready', 'Ready', hc.detail, 'check'] : hc.state === 'unknown' ? ['warn', 'Partly checked', hc.detail, 'info']
      : hc.state === 'dns' ? ['bad', 'Not configured', hc.detail, 'warn'] : ['warn', hc.state === 'marker' ? 'Points elsewhere' : 'HTTPS problem', hc.detail, 'warn'];
    var b = btn('Check now', function () { b.disabled = true; setLabel(b, 'Checking…'); onCheck(); }, 'sm', 'refresh');
    return h('div', { class: 'ls-conn ' + st[0] }, [h('span', { class: 'st', html: I(st[3]) }), h('div', null, [h('b', { text: WLS.B.appsHost + ' · ' + st[1] }), h('p', { text: st[2] }), hc ? h('small', { text: 'Checked ' + ago(new Date(hc.ts * 1000).toISOString().slice(0, 19).replace('T', ' ')) }) : null]), b]);
  }
  WLS.connCard = connCard;
  function routesPanel(panel) {
    var B = WLS.B, rows = (B.pages || []).filter(function (p) { return p.address || p.scheduled; });
    panel.appendChild(h('h4', { class: 'ls-h', text: 'Connection' }));
    var conn = h('div');
    var drawConn = function () { conn.innerHTML = ''; conn.appendChild(connCard(B.hostCheck, function () { api('host_check', { force: true }).then(function (r) { B.hostCheck = r.host; drawConn(); }, function (e) { fail(e); drawConn(); }); })); };
    drawConn();
    panel.appendChild(conn);
    panel.appendChild(h('details', { class: 'ls-acc' }, [h('summary', null, [h('span', { html: I('help') }), 'How to connect ' + B.appsHost]), h('div', null, h('ol', { class: 'ls-steps' }, [
      h('li', { text: 'hPanel › Domains › Subdomains: create “apps” for waizearn.com with the document root public_html/apps (the folder this module lives in).' }),
      h('li', { text: 'hPanel › Security › SSL: install the free certificate for ' + B.appsHost + ' (or include it in the domain’s certificate).' }),
      h('li', { text: 'Wait for DNS (usually minutes), then press Check now. Ready means HTTPS works and the answer carries Link Studio’s marker.' }),
      h('li', { text: 'Until then the same page is served at ' + B.mainHost + '/apps.' })]))]));
    panel.appendChild(h('h4', { class: 'ls-h', style: 'margin-top:22px', text: 'Addresses' }));
    if (!rows.length) panel.appendChild(h('p', { class: 'ls-hint', text: 'Nothing is published yet.' }));
    else panel.appendChild(h('div', { class: 'ls-box', style: 'padding:6px 10px' }, h('table', { class: 'ls-tbl' }, [h('thead', null, h('tr', null, [h('th', { text: 'Address' }), h('th', { text: 'Page' }), h('th', { text: 'Version' }), h('th', { text: 'Scheduled' }), h('th', { text: '' })])),
      h('tbody', null, rows.map(function (p) {
        return h('tr', null, [h('td', null, p.address ? h('a', { href: p.url, target: '_blank', rel: 'noopener', text: p.address }) : h('span', { class: 'ls-muted', text: 'Not live yet' })), h('td', { text: p.name }),
          h('td', { text: p.version_no ? 'v' + p.version_no : '—' }), h('td', { text: p.scheduled ? fmtTime(p.scheduled.runAt) + ' → ' + p.scheduled.address : '—' }),
          h('td', { class: 'acts' }, h('span', { class: 'ls-inline' }, [p.address ? ib('copy', 'Copy address', function () { copy(p.liveUrl || p.url); }) : null, btn('Edit', function () { WLS.openEditor(+p.id); }, 'sm')]))]);
      }))])));
    var slug = h('input', { type: 'text', placeholder: 'your-path', maxlength: 64, autocomplete: 'off', spellcheck: 'false', 'aria-label': 'Path to check' }), res = h('p', { class: 'ls-hint', 'aria-live': 'polite' });
    var check = function () { api('route_check', { kind: 'path', slug: slug.value.trim().toLowerCase(), id: 0 }).then(function (r) { res.className = 'ls-hint ' + (r.available ? 'ok' : 'bad'); res.textContent = r.available ? 'Available: ' + r.url : r.message; }, fail); };
    slug.addEventListener('keydown', function (e) { if (e.key === 'Enter') check(); });
    panel.appendChild(h('h4', { class: 'ls-h', style: 'margin-top:22px', text: 'Check an address' }));
    add(panel, [h('div', { class: 'ls-inline', style: 'max-width:560px' }, [h('div', { class: 'ls-slug', style: 'flex:1;margin:0' }, [h('span', { text: B.pathPrefix }), slug]), btn('Check', check)]), res,
      h('p', { class: 'ls-hint', style: 'margin-top:6px', text: 'One page lives on ' + B.appsHost + '. Other pages use ' + B.mainHost + '/<path>. The site’s own pages, files, apps, portals and Download-page slugs are protected and can never be taken.' })]);
    panel.appendChild(h('h4', { class: 'ls-h', style: 'margin-top:26px', text: 'App availability (emergency switch)' }));
    panel.appendChild(h('p', { class: 'ls-hint', style: 'margin-bottom:10px', text: 'Turning an app off hides it on every link page at once — launchers, pickers and app cards — without republishing. It is never replaced by another app.' }));
    var off = (B.disabledApps || []).slice(), box = h('div', { class: 'ls-appsw' });
    (B.catalog || []).forEach(function (a) {
      var cb = h('input', { type: 'checkbox', checked: off.indexOf(a.slug) < 0 });
      cb.addEventListener('change', function () { var i = off.indexOf(a.slug); if (cb.checked && i >= 0) off.splice(i, 1); if (!cb.checked && i < 0) off.push(a.slug); });
      box.appendChild(h('label', { class: 'ls-sw' }, [a.logo ? h('img', { src: a.logo, alt: '' }) : null, h('span', { class: 't' }, [a.name, h('small', { text: (a.openable ? 'Opens in Telegram' : 'Not openable right now') + ' · ' + a.status })]), cb]));
    });
    add(panel, [box, h('div', { style: 'margin-top:10px' }, btn('Save app availability', function () {
      confirmDlg('Change app availability?', off.length ? 'Hidden everywhere right now: ' + off.join(', ') + '.' : 'Every app will show again.', 'Apply now').then(function (ok) {
        if (ok) api('disabled_apps', { apps: off }).then(function (r) { B.disabledApps = r.disabledApps; toast('Saved — every link page follows at once.'); }, fail);
      });
    }, 'pri', 'shield'))]);
  }

  /* ───────── start (called by the editor file once it is loaded) ───────── */
  WLS.start = function () {
    api('bootstrap').then(function (b) {
      if (!WLS.alive()) return;
      WLS.B = b;
      var hs = location.hash.slice(1), m = /(?:^|&)page=(\d+)/.exec(hs), tp = /(?:^|&)tpl=(\d+)/.exec(hs), t = /(?:^|&)tab=(\w+)/.exec(hs);
      if (m && WLS.openEditor) WLS.openEditor(+m[1]);
      else if (tp && WLS.openTemplate) WLS.openTemplate(+tp[1]);
      else renderManager(t && TABS.some(function (x) { return x[0] === t[1]; }) ? t[1] : 'pages');
    }, function (e) {
      root.innerHTML = '';
      root.appendChild(h('div', { class: 'ls-empty ls-card' }, [h('h3', { text: 'Link Studio could not load' }), h('p', { text: e.message }), btn('Try again', WLS.start, 'pri')]));
    });
  };
})();

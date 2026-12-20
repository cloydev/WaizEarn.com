/* Waiz Link Studio — the page editor (2026-11-15). Loaded after link-studio.js and uses window.WLS.
   One draft per page: edits autosave (800 ms) with compare-and-swap, so two admins can never silently overwrite each
   other; undo/redo keeps 60 steps; the preview iframe is the real public renderer, updated in place on every change. */
(function () {
  'use strict';
  var WLS = window.WLS;
  if (!WLS || !WLS.root || !WLS.alive()) return;
  var root = WLS.root, h = WLS.h, add = WLS.add, I = WLS.I, btn = WLS.btn, ib = WLS.ib, api = WLS.api, toast = WLS.toast, fail = WLS.fail;
  var E = null;
  var DEVICES = [[320, '320'], [390, '390'], [430, '430'], [768, 'Tablet'], [1280, 'Desktop']];

  /* ───────── document helpers ───────── */
  function rid(p) { var s = p || 'b', a = 'abcdefghijklmnopqrstuvwxyz0123456789'; for (var i = 0; i < 9; i++) s += a[Math.floor(Math.random() * 36)]; return s; }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function find(id) {
    var bl = E.doc.blocks;
    for (var i = 0; i < bl.length; i++) {
      if (bl[i].id === id) return { b: bl[i], list: bl, i: i, parent: null };
      if (bl[i].type === 'collection') for (var j = 0; j < bl[i].children.length; j++) if (bl[i].children[j].id === id) return { b: bl[i].children[j], list: bl[i].children, i: j, parent: bl[i] };
    }
    return null;
  }
  function walk() { var out = []; E.doc.blocks.forEach(function (b) { out.push(b); if (b.type === 'collection') b.children.forEach(function (k) { out.push(k); }); }); return out; }
  function count() { return walk().length; }
  function labelOf(b) {
    if (!b) return '';
    if (b.type === 'card') return b.content.title || 'Untitled card';
    if (b.type === 'collection') return b.title || 'Section';
    if (b.type === 'divider') return 'Divider · ' + b.style;
    return b.title || { text: 'Text', faq: 'Questions', countdown: 'Countdown', media: 'Media', gallery: 'Gallery', socials: 'Social links', signup: 'Email sign-up' }[b.type] || b.type;
  }
  function iconOf(b) {
    if (b.type === 'collection') return 'folder';
    if (b.type === 'card') return { link: 'link', picker: 'apps', reveal: 'apps', details: 'info', media: 'play', copy: 'copy', download: 'down', jump: 'jump' }[b.action.type] || 'card';
    if (b.type === 'media') return b.kind === 'audio' ? 'music' : b.kind === 'image' ? 'image' : 'video';
    if (b.type === 'text' && b.style === 'announcement') return 'megaphone';
    return { text: 'text', divider: 'minus', faq: 'help', countdown: 'clock', gallery: 'image', socials: 'social', signup: 'mail' }[b.type] || 'card';
  }
  function freshIds(b) {
    b.id = rid('b');
    if (b.type === 'collection') b.children.forEach(freshIds);
    if (b.type === 'card') b.items.list.forEach(function (it) { it.id = rid('i'); });
    return b;
  }
  function issuesFor(id) { return (E.issues || []).filter(function (x) { return x.block === id; }); }
  function blockers() { return (E.issues || []).filter(function (x) { return x.level === 'blocker'; }); }
  function catalog() { return WLS.B.catalog || []; }
  function app(slug) { return catalog().filter(function (a) { return a.slug === slug; })[0]; }
  function dest(key) { return (WLS.B.destinations || []).filter(function (d) { return d.key === key; })[0]; }
  function refUrl(ref) {
    if (!ref) return '';
    if (/^https:\/\//.test(ref)) return ref;
    var u = WLS.artUrl(ref); if (u) return u;
    if (ref.indexOf('upload:') === 0) return (E.uploads[ref] || {}).url || '';
    return '';
  }

  /* ───────── change, undo, save, preview ───────── */
  function pushUndo(key) {
    var now = Date.now();
    if (key && key === E.lastKey && now - E.lastAt < 900) { E.lastAt = now; return; }
    E.undo.push(JSON.stringify({ doc: E.doc, sel: E.sel }));
    if (E.undo.length > 60) E.undo.shift();
    E.redo = []; E.lastKey = key || ''; E.lastAt = now;
  }
  function change(fn, o) {
    o = o || {};
    pushUndo(o.key);
    fn();
    touched(o.soft);
  }
  function touched(soft) {
    E.seq++;
    scheduleSave(); schedulePreview();
    if (soft) { if (E.tab === 'content') renderOutline(); } else renderPanes();
    undoState();
  }
  function set(obj, key, val, o) { if (obj[key] === val) return; change(function () { obj[key] = val; }, o); }
  function undo() {
    if (!E || !E.undo.length) return;
    E.redo.push(JSON.stringify({ doc: E.doc, sel: E.sel }));
    var s = JSON.parse(E.undo.pop()); E.doc = s.doc; E.sel = s.sel; E.lastKey = '';
    touched(false);
  }
  function redo() {
    if (!E || !E.redo.length) return;
    E.undo.push(JSON.stringify({ doc: E.doc, sel: E.sel }));
    var s = JSON.parse(E.redo.pop()); E.doc = s.doc; E.sel = s.sel; E.lastKey = '';
    touched(false);
  }
  function undoState() { if (E.els.undo) { E.els.undo.disabled = !E.undo.length; E.els.redo.disabled = !E.redo.length; } }

  function status(kind, msg) {
    var el = E && E.els.save;
    if (!el) return;
    var map = { pending: ['', 'clock', 'Unsaved changes'], saving: ['', '', 'Saving…'], saved: ['', 'check', 'Saved to draft'], error: ['bad', 'warn', msg || 'Not saved — retrying'], conflict: ['warn', 'warn', 'Changed somewhere else'] };
    var m = map[kind] || map.saved;
    el.className = 'ls-save ' + m[0];
    el.innerHTML = (kind === 'saving' ? '<span class="ls-spin" style="width:13px;height:13px;margin:0" aria-hidden="true"></span>' : I(m[1])) + '<span></span>';
    el.lastChild.textContent = m[2];
    el.title = msg || '';
    pageChip();
  }
  function scheduleSave(delay) { clearTimeout(E.saveT); E.saveT = setTimeout(save, delay == null ? 800 : delay); status('pending'); }
  function save() {
    if (!E || E.conflict) return Promise.resolve();
    if (E.saving) { E.again = true; return E.savingP; }
    if (E.seq === E.savedSeq) { status('saved'); return Promise.resolve(); }
    var seq = E.seq, me = E;
    E.saving = true; status('saving');
    E.savingP = api('save', { id: E.page.id, revision: E.rev, doc: E.doc }).then(function (r) {
      if (E !== me) return;
      E.saving = false; E.rev = r.revision; E.page.revision = r.revision; E.savedSeq = seq; E.issues = r.issues || []; E.retry = 0;
      if (E.seq !== E.savedSeq || E.again) { E.again = false; scheduleSave(250); } else status('saved');
      issueBadges();
    }, function (e) {
      if (E !== me) return;
      E.saving = false;
      if (e.status === 409 && e.data && e.data.conflict) { E.conflict = e.data; status('conflict'); conflictDialog(); return; }
      E.retry = Math.min(4, E.retry + 1);
      status('error', e.message);
      clearTimeout(E.saveT); E.saveT = setTimeout(save, [0, 3000, 8000, 20000, 45000][E.retry]);
    });
    return E.savingP;
  }
  function flush() {
    if (!E) return Promise.resolve();
    clearTimeout(E.saveT);
    return Promise.resolve(save()).then(function () {
      if (E.conflict) throw { message: 'Resolve the editing conflict first.' };
      if (E.seq !== E.savedSeq) return Promise.resolve(save()).then(function () { if (E.seq !== E.savedSeq) throw { message: 'Your latest changes are not saved yet. Check the connection and try again.' }; });
    });
  }
  function conflictDialog() {
    var c = E.conflict, dl = WLS.dialog('This page was saved somewhere else', 'Another tab or admin saved a newer draft while you were editing.');
    dl.body.appendChild(h('p', { style: 'color:var(--gm-text-2);line-height:1.55', text: 'Use the newer draft (your unsaved changes stay in Undo, so you can bring them back), or keep yours and replace theirs.' }));
    dl.foot.appendChild(btn('Keep mine', function () { E.rev = c.revision; E.conflict = null; dl.close(); E.savedSeq = -1; save(); }, 'ghost'));
    dl.foot.appendChild(btn('Use the newer draft', function () { pushUndo(''); E.doc = c.document; E.rev = c.revision; E.page.revision = c.revision; E.conflict = null; E.savedSeq = E.seq; dl.close(); status('saved'); renderPanes(); schedulePreview(); }, 'pri'));
  }
  function schedulePreview() { clearTimeout(E.prevT); E.prevT = setTimeout(refreshPreview, 260); }
  function refreshPreview() {
    if (!E || !E.frameReady) return;
    var my = ++E.prevSeq, me = E;
    api('render', { id: E.page.id, doc: E.doc }).then(function (r) { if (E === me && my === E.prevSeq) post({ wl: 'swap', html: r.html }); }, function () {});
  }
  function post(msg) { try { if (E && E.els.frame && E.els.frame.contentWindow) E.els.frame.contentWindow.postMessage(msg, location.origin); } catch (e) {} }
  function select(id, fromFrame) {
    E.sel = id || 'header';
    if (E.tab !== 'content') { E.tab = 'content'; renderTabs(); }
    renderPanes();
    if (!fromFrame) post({ wl: 'select', id: E.sel === 'header' ? 'header' : E.sel });
  }

  /* ───────── open / close ───────── */
  WLS.openEditor = function (id) {
    closeEditor();
    root.innerHTML = '';
    root.appendChild(h('div', { class: 'ls-boot' }, [h('span', { class: 'ls-spin', 'aria-hidden': 'true' }), 'Opening the page…']));
    api('get', { id: id }).then(function (r) { start(r.page, r.issues); }, function (e) { fail(e); WLS.renderManager('pages'); });
  };
  WLS.onPage = function (p) { if (E && p && p.id === E.page.id) { Object.assign(E.page, p, { doc: undefined }); E.page.doc = undefined; renderTop(); renderPanes(); } };
  function start(page, issues) {
    E = { page: page, doc: page.doc, rev: page.revision, sel: 'header', tab: 'content', itab: 'content', device: 390, mode: 'select', undo: [], redo: [], lastKey: '', lastAt: 0,
      seq: 0, savedSeq: 0, saving: false, saveT: 0, again: false, conflict: null, retry: 0, issues: issues || [], frameReady: false, prevT: 0, prevSeq: 0, closed: {}, uploads: {}, acc: {}, els: {} };
    delete E.page.doc;
    WLS.view = 'editor';
    WLS.setHash('page=' + page.id);
    api('assets').then(function (r) { if (!E) return; r.assets.forEach(function (a) { E.uploads['upload:' + a.path] = a; }); }, function () {});
    build();
  }
  function closeEditor() {
    if (!E) return;
    clearTimeout(E.saveT); clearTimeout(E.prevT);
    E = null;
  }
  function leave() {
    var go = function () { closeEditor(); WLS.refreshPages().then(function () { WLS.renderManager('pages'); }, function () { WLS.renderManager('pages'); }); };
    if (!E || E.seq === E.savedSeq) { go(); return; }
    flush().then(go, function (e) {
      WLS.confirm('Leave without saving?', e.message + ' If you leave now, the last changes are lost.', 'Leave anyway', true).then(function (ok) { if (ok) go(); });
    });
  }

  /* ───────── layout ───────── */
  function build() {
    root.innerHTML = '';
    var ed = h('div', { class: 'ls-ed' });
    E.els.top = h('div', { class: 'ls-ebar' });
    E.els.tabs = h('div', { class: 'ls-etabs', role: 'tablist', 'aria-label': 'Editor sections' });
    E.els.body = h('div', { class: 'ls-ebody' });
    E.els.left = h('section', { class: 'ls-pane' });
    E.els.prev = h('section', { class: 'ls-pane prev' });
    E.els.right = h('section', { class: 'ls-pane' });
    add(E.els.body, [E.els.left, E.els.prev, E.els.right]);
    add(ed, [E.els.top, E.els.tabs, E.els.body]);
    root.appendChild(ed);
    renderTop(); renderTabs(); buildPreview(); renderPanes();
    status('saved');
  }
  function pageChip() {
    if (!E || !E.els.chip) return;
    var p = E.page, live = p.state === 'published', dirty = live && (E.rev !== p.publishedRevision || E.seq !== E.savedSeq);
    var st = p.state === 'trash' ? ['In trash', 'trash'] : p.state === 'archived' ? ['Archived', ''] : live ? (dirty ? ['Live · unpublished changes', 'changes'] : ['Live', 'live']) : p.state === 'unpublished' ? ['Unpublished', ''] : ['Draft', ''];
    E.els.chip.className = 'ls-chip ' + st[1]; E.els.chip.textContent = st[0];
  }
  function renderTop() {
    var t = E.els.top; t.innerHTML = '';
    var name = h('input', { class: 'ls-ename', type: 'text', value: E.page.name, maxlength: 120, 'aria-label': 'Page name (only admins see it)', title: 'Page name — only admins see it' });
    var commit = function () { var v = name.value.trim(); if (!v || v === E.page.name) { name.value = E.page.name; return; } api('rename', { id: E.page.id, name: v }).then(function (r) { E.page.name = v; WLS.B.pages = r.pages; toast('Renamed.'); }, fail); };
    name.addEventListener('change', commit);
    name.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); name.blur(); } });
    E.els.chip = h('span', { class: 'ls-chip' });
    E.els.save = h('span', { class: 'ls-save', 'aria-live': 'polite' });
    E.els.undo = ib('undo', 'Undo (Ctrl+Z)', undo); E.els.redo = ib('redo', 'Redo (Ctrl+Shift+Z)', redo);
    var prevToggle = btn('Preview', function () { E.els.body.classList.toggle('show-prev'); setTimeout(fit, 30); }, 'ls-prev-toggle ghost', 'phone');
    add(t, [ib('back', 'Back to all pages', leave, 'ls-back'), name, E.els.chip, E.els.save, h('span', { class: 'grow' }), E.els.undo, E.els.redo, prevToggle,
      btn('Open preview', function () { flush().then(function () { WLS.previewLink(E.page.id); }, fail); }, 'ghost', 'eye', 'A private link to this draft (30 minutes)'),
      btn(E.page.state === 'published' ? 'Publish changes' : 'Publish', publishDialog, 'pri', 'send')]);
    pageChip(); undoState();
    if (E.saving) status('saving'); else if (E.conflict) status('conflict'); else status(E.seq === E.savedSeq ? 'saved' : 'pending');
  }
  function renderTabs() {
    var t = E.els.tabs; t.innerHTML = '';
    [['content', 'Content', 'layers'], ['design', 'Design', 'palette'], ['rules', 'Rules & checks', 'shield'], ['settings', 'Settings', 'gear']].forEach(function (x) {
      var b = h('button', { type: 'button', role: 'tab', 'aria-selected': E.tab === x[0] ? 'true' : 'false' });
      b.innerHTML = I(x[2]) + '<span></span>';
      b.lastChild.textContent = x[1];
      if (x[0] === 'rules') { var n = blockers().length; if (n) add(b, h('span', { class: 'n', text: n, title: n + ' to fix before publishing' })); E.els.rulesTab = b; }
      b.addEventListener('click', function () { E.tab = x[0]; renderTabs(); renderPanes(); });
      t.appendChild(b);
    });
  }
  function issueBadges() { renderTabs(); if (E.tab === 'content') renderOutline(); if (E.tab === 'rules') renderPanes(); }
  function renderPanes() {
    E.els.body.classList.toggle('wide', E.tab !== 'content');
    E.els.right.hidden = E.tab !== 'content';
    if (E.tab === 'content') { renderOutline(); renderInspector(); }
    else if (E.tab === 'design') renderDesign();
    else if (E.tab === 'rules') renderRules();
    else renderSettings();
    if (E.tab !== 'content') { var lb = E.els.left.querySelector('.ls-pane-b'); if (lb && E.els.left._top) lb.scrollTop = E.els.left._top; }
    setTimeout(fit, 0);
  }
  function pane(el, title, icon, tools) {
    var old = el.querySelector('.ls-pane-b'), vk = E.tab + ':' + title;
    el._top = old && el._vk === vk ? old.scrollTop : 0; el._vk = vk;
    el.innerHTML = '';
    var hd = h('div', { class: 'ls-pane-h' }, [h('h3', { html: I(icon) }, h('span', { text: title }))].concat(tools || []));
    var body = h('div', { class: 'ls-pane-b' });
    add(el, [hd, body]);
    return body;
  }

  /* ───────── outline ───────── */
  function renderOutline() {
    if (E.tab !== 'content') return;
    var scroll = E.els.left.querySelector('.ls-pane-b'), top = scroll ? scroll.scrollTop : 0;
    var body = pane(E.els.left, 'Page structure', 'layers', [ib('plus', 'Add a block', function () { library(); })]);
    var tree = h('div', { class: 'ls-tree', role: 'tree', 'aria-label': 'Page structure' });
    tree.appendChild(row({ id: 'header', type: 'header' }, null));
    E.doc.blocks.forEach(function (b) {
      tree.appendChild(row(b, null));
      if (b.type === 'collection' && !E.closed[b.id]) b.children.forEach(function (k) { tree.appendChild(row(k, b)); });
    });
    body.appendChild(tree);
    body.appendChild(h('div', { class: 'ls-add' }, [btn('Add block', function () { library(); }, '', 'plus'), btn('Add section', function () { addBlock('collection'); }, 'ghost', 'folder')]));
    body.appendChild(h('p', { class: 'ls-hint', style: 'margin-top:10px', text: count() + ' of ' + WLS.B.limits.blocks + ' blocks · drag to reorder · Alt+↑/↓ moves the selected block' }));
    body.scrollTop = top;
  }
  function row(b, parent) {
    var isHead = b.type === 'header', isCol = b.type === 'collection';
    var r = h('div', { class: 'ls-row' + (parent ? ' kid' : '') + (isCol ? ' col' : '') + (E.sel === b.id ? ' sel' : '') + (b.hidden || (parent && parent.hidden) ? ' off' : '') + (isCol && E.closed[b.id] ? ' closed' : ''),
      role: 'treeitem', tabindex: E.sel === b.id ? '0' : '-1', 'aria-selected': E.sel === b.id ? 'true' : 'false', 'data-id': b.id, draggable: isHead ? null : 'true' });
    if (!isHead) r.appendChild(h('span', { class: 'ls-drag', html: I('grip'), title: 'Drag to move' }));
    else r.appendChild(h('span', { class: 'ls-drag' }));
    if (isCol) { var tw = h('button', { type: 'button', class: 'ls-twist ls-ib', style: 'width:20px;height:24px', 'aria-label': E.closed[b.id] ? 'Expand' : 'Collapse', html: '<svg class="i" viewBox="0 0 24 24"><path d="m7 10 5 5 5-5"/></svg>' }); tw.addEventListener('click', function (e) { e.stopPropagation(); E.closed[b.id] = !E.closed[b.id]; renderOutline(); }); r.appendChild(tw); }
    r.appendChild(h('span', { class: 'ls-row-ic', html: I(isHead ? 'image' : iconOf(b)) }));
    r.appendChild(h('span', { class: 'ls-row-t', text: isHead ? 'Header & profile' : labelOf(b) }));
    if (!isHead) {
      if (b.type === 'card' && b.preset === 'launcher') r.appendChild(h('span', { class: 'ls-tag', text: b.action.type === 'reveal' ? 'Reveal' : 'Launcher' }));
      else if (b.type === 'card' && b.appearance.layout !== 'compact') r.appendChild(h('span', { class: 'ls-tag', text: b.appearance.layout === 'split' ? 'Split' : 'Featured' }));
      if (b.schedule && (b.schedule.start || b.schedule.end)) r.appendChild(h('span', { class: 'ls-tag', text: 'Timed', title: 'Has a schedule' }));
      var iss = issuesFor(b.id), bad = iss.filter(function (x) { return x.level === 'blocker'; }).length;
      if (iss.length) r.appendChild(h('span', { class: 'ls-tag ' + (bad ? 'bad' : 'warn'), text: bad ? 'Fix' : 'Check', title: iss.map(function (x) { return x.message; }).join('\n') }));
      var eye = ib(b.hidden ? 'eyeOff' : 'eye', b.hidden ? 'Show on the page' : 'Hide from the page', function (e) { e.stopPropagation(); change(function () { b.hidden = !b.hidden; }); });
      r.appendChild(eye);
    }
    r.addEventListener('click', function () { select(b.id); });
    r.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(b.id); }
      else if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown') && !isHead) { e.preventDefault(); nudge(b.id, e.key === 'ArrowUp' ? -1 : 1); }
      else if ((e.key === 'ArrowUp' || e.key === 'ArrowDown') && !e.altKey) { e.preventDefault(); var rows = Array.prototype.slice.call(r.parentNode.children), i = rows.indexOf(r), n = rows[i + (e.key === 'ArrowUp' ? -1 : 1)]; if (n) { select(n.getAttribute('data-id')); var f = E.els.left.querySelector('.ls-row.sel'); if (f) f.focus(); } }
      else if ((e.key === 'Delete' || e.key === 'Backspace') && !isHead) { e.preventDefault(); removeBlock(b.id); }
    });
    if (!isHead) dnd(r, b, parent);
    return r;
  }
  function dnd(r, b, parent) {
    r.addEventListener('dragstart', function (e) { E.drag = b.id; r.classList.add('dragging'); try { e.dataTransfer.setData('text/plain', b.id); e.dataTransfer.effectAllowed = 'move'; } catch (x) {} });
    r.addEventListener('dragend', function () { E.drag = null; clearDrop(); renderOutline(); });
    r.addEventListener('dragover', function (e) {
      if (!E.drag || E.drag === b.id) return;
      var src = find(E.drag); if (!src) return;
      var rect = r.getBoundingClientRect(), y = (e.clientY - rect.top) / rect.height, pos;
      if (src.b.type === 'collection' && parent) return;                                     // sections stay top-level
      if (b.type === 'collection' && src.b.type !== 'collection') pos = y < 0.25 ? 'before' : y > 0.75 && E.closed[b.id] ? 'after' : 'into';
      else pos = y < 0.5 ? 'before' : 'after';
      e.preventDefault();
      clearDrop(); r.classList.add('drop-' + pos); E.dropPos = pos; E.dropOn = b.id;
    });
    r.addEventListener('dragleave', function () { r.classList.remove('drop-before', 'drop-after', 'drop-into'); });
    r.addEventListener('drop', function (e) { e.preventDefault(); if (E.drag && E.dropOn) move(E.drag, E.dropOn, E.dropPos); clearDrop(); });
  }
  function clearDrop() { Array.prototype.forEach.call(E.els.left.querySelectorAll('.drop-before,.drop-after,.drop-into'), function (x) { x.classList.remove('drop-before', 'drop-after', 'drop-into'); }); }
  function move(id, targetId, pos) {
    if (id === targetId) return;
    change(function () {
      var s = find(id); if (!s) return;
      s.list.splice(s.i, 1);
      var t = find(targetId);
      if (!t) { E.doc.blocks.push(s.b); return; }
      if (pos === 'into') t.b.children.push(s.b);
      else t.list.splice(t.i + (pos === 'after' ? 1 : 0), 0, s.b);
    });
  }
  function nudge(id, dir) {
    var s = find(id); if (!s) return;
    var j = s.i + dir;
    if (j < 0 || j >= s.list.length) return;
    change(function () { var x = s.list[s.i]; s.list[s.i] = s.list[j]; s.list[j] = x; });
    var f = E.els.left.querySelector('.ls-row.sel'); if (f) f.focus();
  }
  function removeBlock(id) {
    var s = find(id); if (!s) return;
    var run = function () { change(function () { s.list.splice(s.i, 1); E.sel = s.parent ? s.parent.id : 'header'; }); toast('Removed “' + labelOf(s.b) + '” — Undo brings it back.'); };
    if (s.b.type === 'collection' && s.b.children.length) WLS.confirm('Remove the section “' + labelOf(s.b) + '”?', 'Its ' + s.b.children.length + ' block(s) are removed with it. Undo brings everything back.', 'Remove section', true).then(function (ok) { if (ok) run(); });
    else run();
  }
  function duplicate(id) {
    var s = find(id); if (!s) return;
    if (count() + (s.b.type === 'collection' ? s.b.children.length + 1 : 1) > WLS.B.limits.blocks) { toast('A page can hold ' + WLS.B.limits.blocks + ' blocks.', true); return; }
    var c = freshIds(clone(s.b));
    if (c.type === 'card') c.content.title = c.content.title ? c.content.title + ' (copy)' : '';
    change(function () { s.list.splice(s.i + 1, 0, c); E.sel = c.id; });
  }

  /* block library */
  var LIB = [
    ['link', 'Link card', 'Any address — a website, Telegram, email or phone.', 'link'], ['app', 'App card', 'One Waiz app; opens it in Telegram.', 'apps'],
    ['featured', 'Featured card', 'A big cover card with the app’s portal art.', 'star'], ['launcher', 'App launcher', 'One card that opens a sheet with every app (list or carousel).', 'apps'],
    ['reveal', 'Reveal launcher', 'The apps rise from behind the card when tapped.', 'apps'], ['chooser', 'Chooser', 'Your own list of choices, in the same sheet.', 'layers'],
    ['details', 'Details card', 'Text and numbered steps that open in place.', 'info'], ['media-card', 'Video card', 'Plays a video in a sheet, with an optional button.', 'play'],
    ['copy', 'Copy card', 'Copies a code or text with one tap.', 'copy'], ['download', 'Download card', 'A PDF or image to download.', 'down'],
    ['jump', 'Jump card', 'Scrolls to a section of the page.', 'jump'], ['media', 'Media spotlight', 'A large video, image or audio poster.', 'play'],
    ['video', 'Video player', 'YouTube, Vimeo or an .mp4 — plays only after a tap.', 'video'], ['audio', 'Audio player', 'An .mp3, .m4a or .ogg track with a play button.', 'music'],
    ['gallery', 'Gallery', 'Up to 12 images in a swipe strip or a two-column grid.', 'image'], ['socials', 'Social links', 'A row of icons or pills — Telegram, Facebook, website…', 'social'],
    ['signup', 'Email sign-up', 'Collects emails with consent; answers land in the sign-up inbox.', 'mail'], ['announcement', 'Announcement', 'A highlighted, timely message with an optional link.', 'megaphone'],
    ['text', 'Text', 'A heading and a paragraph; note or announcement style.', 'text'], ['faq', 'Questions', 'Questions that open to show the answer.', 'help'],
    ['countdown', 'Countdown', 'Counts down to a date (Manila time).', 'clock'], ['divider', 'Divider', 'A line, dots or extra space.', 'minus'],
    ['collection', 'Section', 'A titled group: list, grid, carousel or showcase.', 'folder']
  ];
  function library() {
    var dl = WLS.dialog('Add a block', 'It is added after the selected block (or into the selected section).', { wide: true });
    var grid = h('div', { class: 'ls-lib' });
    LIB.forEach(function (x) {
      var b = h('button', { type: 'button' }, [h('span', { class: 'ic', html: I(x[3]) }), h('span', null, [h('b', { text: x[1] }), h('small', { text: x[2] })])]);
      b.addEventListener('click', function () { dl.close(); addBlock(x[0]); });
      grid.appendChild(b);
    });
    dl.body.appendChild(grid);
  }
  function addBlock(kind) {
    if (count() >= WLS.B.limits.blocks) { toast('A page can hold ' + WLS.B.limits.blocks + ' blocks.', true); return; }
    api('new_block', { kind: kind }).then(function (r) {
      if (!E) return;
      var b = r.block, s = E.sel !== 'header' ? find(E.sel) : null;
      change(function () {
        if (b.type === 'collection') {
          var at = s ? (s.parent ? E.doc.blocks.indexOf(s.parent) : s.i) + 1 : E.doc.blocks.length;
          E.doc.blocks.splice(at, 0, b);
        } else if (s && s.b.type === 'collection') s.b.children.push(b);
        else if (s) s.list.splice(s.i + 1, 0, b);
        else {
          var last = E.doc.blocks.filter(function (x) { return x.type === 'collection'; }).pop();
          if (last) last.children.push(b); else E.doc.blocks.push(b);
        }
        E.sel = b.id; E.itab = 'content';
      });
      post({ wl: 'select', id: b.id });
    }, fail);
  }

  /* ───────── form kit (bound to an object + key) ───────── */
  function field(label, control, hint, extra) {
    return h('div', { class: 'ls-field' }, [label ? h('label', null, [label, extra || null]) : null, control, hint ? h('p', { class: 'ls-hint', text: hint }) : null]);
  }
  function keyOf(obj, k) { if (!obj.__k) Object.defineProperty(obj, '__k', { value: rid('k'), enumerable: false }); return obj.__k + k; }
  function fText(label, obj, k, o) {
    o = o || {};
    var inp = h(o.multi ? 'textarea' : 'input', { class: 'ls-in', type: o.multi ? null : (o.type || 'text'), value: obj[k] == null ? '' : String(obj[k]), maxlength: o.max || null, placeholder: o.ph || null, spellcheck: o.code ? 'false' : null, rows: o.rows || null });
    var counter = o.max && o.counter ? h('small', { text: (obj[k] || '').length + '/' + o.max }) : null;
    var check = function () { if (o.url) inp.classList.toggle('bad', inp.value.trim() !== '' && !/^(https?:\/\/[^\s"<>]+\.[^\s"<>]+|mailto:[^\s]+@[^\s]+|tel:\+?[0-9 ()-]{5,})$/i.test(inp.value.trim())); };
    inp.addEventListener('input', function () { set(obj, k, inp.value, { key: keyOf(obj, k), soft: true }); if (counter) counter.textContent = inp.value.length + '/' + o.max; check(); if (o.onInput) o.onInput(inp.value); });
    check();
    return field(label, inp, o.hint, counter);
  }
  function fSelect(label, obj, k, opts, o) {
    o = o || {};
    var sel = h('select', { class: 'ls-in' }, opts.map(function (x) { return h('option', { value: x[0], text: x[1], selected: String(obj[k]) === String(x[0]) }); }));
    sel.addEventListener('change', function () { var v = sel.value; if (o.num) v = +v; change(function () { if (o.before) o.before(v); obj[k] = v; }, { soft: !o.hard }); if (o.after) o.after(v); });
    return field(label, sel, o.hint);
  }
  function fSeg(label, obj, k, opts, o) {
    o = o || {};
    var seg = h('div', { class: 'ls-seg', role: 'group', 'aria-label': label || '' });
    opts.forEach(function (x) {
      var b = h('button', { type: 'button', 'aria-pressed': String(obj[k]) === String(x[0]) ? 'true' : 'false', text: x[1], title: x[2] || null });
      b.addEventListener('click', function () { if (String(obj[k]) === String(x[0])) return; var v = typeof obj[k] === 'number' ? +x[0] : x[0]; change(function () { if (o.before) o.before(v); obj[k] = v; }, { soft: !!o.soft }); if (o.after) o.after(v); });
      seg.appendChild(b);
    });
    return field(label, seg, o.hint);
  }
  function fSwitch(label, obj, k, o) {
    o = o || {};
    var cb = h('input', { type: 'checkbox', checked: !!obj[k] });
    cb.addEventListener('change', function () { set(obj, k, cb.checked, { soft: !o.hard }); if (o.after) o.after(cb.checked); });
    return h('label', { class: 'ls-sw' }, [h('span', null, [label, o.hint ? h('small', { text: o.hint }) : null]), cb]);
  }
  function fRange(label, obj, k, min, max, unit, o) {
    o = o || {};
    var out = h('output', { text: obj[k] + (unit || '') }), r = h('input', { type: 'range', min: min, max: max, step: o.step || 1, value: obj[k], 'aria-label': label });
    r.addEventListener('input', function () { out.textContent = r.value + (unit || ''); set(obj, k, +r.value, { key: keyOf(obj, k), soft: true }); });
    return field(label, h('div', { class: 'ls-range' }, [r, out]), o.hint);
  }
  function fColor(label, obj, k, o) {
    o = o || {};
    var val = obj[k] || '#000000', pick = h('input', { type: 'color', value: /^#[0-9a-f]{6}$/i.test(val) ? val : '#000000', 'aria-label': label }), txt = h('input', { class: 'ls-in', type: 'text', value: obj[k] || '', maxlength: 7, placeholder: o.optional ? 'Default' : '#RRGGBB', style: 'max-width:110px' });
    var apply = function (v, from) { v = v.trim().toUpperCase(); if (v === '' && o.optional) { set(obj, k, '', { key: keyOf(obj, k), soft: true }); return; } if (!/^#[0-9A-F]{6}$/.test(v)) return; if (from !== 'pick') pick.value = v; if (from !== 'txt') txt.value = v; set(obj, k, v, { key: keyOf(obj, k), soft: true }); if (o.after) o.after(v); };
    pick.addEventListener('input', function () { apply(pick.value, 'pick'); });
    txt.addEventListener('input', function () { apply(txt.value, 'txt'); });
    return field(label, h('div', { class: 'ls-color' }, [pick, txt, o.extra || null]), o.hint);
  }
  function fImage(label, obj, k, o) {
    o = o || {};
    var url = refUrl(obj[k]), prev = h('span', { class: 'prev' }, url ? h('img', { src: url, alt: '' }) : (obj[k] ? 'File' : 'None'));
    var t = h('span', { class: 't', text: obj[k] ? artLabel(obj[k]) : 'No image' });
    var wrap = h('div', { class: 'ls-imgpick' }, [prev, t, btn(obj[k] ? 'Change' : 'Choose', function () { imagePicker(obj[k], o).then(function (ref) { if (ref == null) return; set(obj, k, ref, { soft: false }); }); }, 'sm'),
      obj[k] && !o.required ? ib('x', 'Remove', function () { if (Array.isArray(obj)) change(function () { obj.splice(k, 1); }); else set(obj, k, '', { soft: false }); }) : null]);
    return field(label, wrap, o.hint);
  }
  function artLabel(ref) {
    var a = (WLS.B.art || []).filter(function (x) { return x.ref === ref; })[0];
    if (a) return a.label;
    if (ref.indexOf('upload:') === 0) return (E.uploads[ref] || {}).name || 'Uploaded file';
    return ref.replace(/^https:\/\//, '');
  }
  function imagePicker(current, o) {
    o = o || {};
    return new Promise(function (res) {
      var chosen = null, dl = WLS.dialog(o.files ? 'Choose a file' : 'Choose an image', 'Built-in art, your uploads, or an https:// address.', { wide: true, onClose: function () { res(chosen); } });
      var pickRef = function (ref) { chosen = ref; dl.close(); };
      if (!o.files) {
        dl.body.appendChild(h('h4', { class: 'ls-h', text: 'Built-in art' }));
        var g = h('div', { class: 'ls-gallery' });
        (WLS.B.art || []).forEach(function (a) { var b = h('button', { type: 'button', 'aria-pressed': a.ref === current ? 'true' : 'false' }, [h('span', { class: 'im' }, h('img', { src: a.url, alt: '', loading: 'lazy' })), a.label]); b.addEventListener('click', function () { pickRef(a.ref); }); g.appendChild(b); });
        dl.body.appendChild(g);
      }
      dl.body.appendChild(h('h4', { class: 'ls-h', style: 'margin-top:18px', text: 'Your uploads' }));
      var ug = h('div', { class: 'ls-gallery' }, h('p', { class: 'ls-hint', text: 'Loading…' }));
      var input = h('input', { type: 'file', hidden: true, accept: o.files ? 'application/pdf,image/png,image/jpeg,image/webp,image/gif' : 'image/png,image/jpeg,image/webp,image/gif' });
      var up = btn('Upload…', function () { input.click(); }, 'sm', 'upload');
      input.addEventListener('change', function () {
        var f = input.files[0]; if (!f) return;
        up.disabled = true; up.lastChild.textContent = 'Uploading…';
        WLS.upload(f).then(function (r) { E.uploads[r.asset.ref] = { url: r.asset.url, name: r.asset.name, path: r.asset.ref.slice(7), kind: r.asset.kind }; pickRef(r.asset.ref); }, function (e) { up.disabled = false; up.lastChild.textContent = 'Upload…'; fail(e); });
      });
      add(dl.body, [h('div', { style: 'margin-bottom:10px' }, [up, input]), ug]);
      api('assets').then(function (r) {
        ug.innerHTML = '';
        var list = r.assets.filter(function (a) { return o.files ? true : a.kind === 'image'; });
        if (!list.length) ug.appendChild(h('p', { class: 'ls-hint', text: 'Nothing uploaded yet.' }));
        list.forEach(function (a) {
          var ref = 'upload:' + a.path; E.uploads[ref] = a;
          var b = h('button', { type: 'button', 'aria-pressed': ref === current ? 'true' : 'false' }, [h('span', { class: 'im' }, a.kind === 'image' ? h('img', { src: a.url, alt: '', loading: 'lazy' }) : h('span', { class: 'ls-tag', text: 'PDF' })), a.name || a.path]);
          b.addEventListener('click', function () { pickRef(ref); });
          ug.appendChild(b);
        });
      }, fail);
      if (!o.files) {
        var urlIn = h('input', { class: 'ls-in', type: 'url', placeholder: 'https://…/image.webp' });
        dl.body.appendChild(h('div', { class: 'ls-field', style: 'margin-top:16px' }, [h('label', { text: 'Or an image address' }), h('div', { class: 'ls-inline' }, [urlIn, btn('Use', function () { var v = urlIn.value.trim(); if (!/^https:\/\/\S+$/.test(v)) { toast('Use an https:// address.', true); return; } pickRef(v); }, 'sm')])]));
      }
    });
  }
  /* A link payload {url, app, dest} → App | Place | Web address. */
  function fDest(label, a, o) {
    o = o || {};
    var kind = a.app && !o.noApp ? 'app' : a.dest ? 'dest' : 'url';
    var box = h('div');
    var seg = h('div', { class: 'ls-seg', role: 'group', 'aria-label': label });
    // noApp: social icons keep only a saved place or a web address (the page format has no app field for them).
    (o.noApp ? [['dest', 'Saved place'], ['url', 'Web address']] : [['app', 'Waiz app'], ['dest', 'Saved place'], ['url', 'Web address']]).forEach(function (x) {
      var b = h('button', { type: 'button', 'aria-pressed': kind === x[0] ? 'true' : 'false', text: x[1] });
      b.addEventListener('click', function () {
        if (kind === x[0]) return;
        change(function () { a.app = ''; a.dest = ''; a.url = ''; if (x[0] === 'app') a.app = (catalog()[0] || {}).slug || ''; if (x[0] === 'dest') a.dest = 'telegram_channel'; });
      });
      seg.appendChild(b);
    });
    box.appendChild(seg);
    var inner = h('div', { style: 'margin-top:8px' });
    if (kind === 'app') {
      inner.appendChild(fSelect('', a, 'app', catalog().map(function (x) { return [x.slug, x.name + (x.disabled ? ' (switched off)' : x.openable ? '' : ' (not openable)')]; }), { hard: true }));
      var ap = app(a.app);
      if (ap) inner.appendChild(h('p', { class: 'ls-hint', text: 'From Mini App Hub: ' + (ap.url || 'no launch link yet') + '. Publishing copies the current link.' }));
    } else if (kind === 'dest') {
      inner.appendChild(fSelect('', a, 'dest', (WLS.B.destinations || []).map(function (d) { return [d.key, d.label + (d.url ? '' : ' — not set yet')]; }), { hard: true }));
      var d = dest(a.dest);
      inner.appendChild(h('p', { class: 'ls-hint' + (d && !d.url ? ' warn' : ''), text: d ? (d.url ? d.url : 'No address is known for this place yet — use a web address, or hide this card until it exists.') : '' }));
    } else inner.appendChild(fText('', a, 'url', { url: true, ph: 'https://… · mailto:… · tel:…', max: 2000, hint: o.urlHint || 'http:// is upgraded to https:// automatically.' }));
    box.appendChild(inner);
    if (o.newTab && 'newTab' in a) box.appendChild(fSwitch('Open in a new tab', a, 'newTab'));
    return field(label, box);
  }
  function fList(label, arr, max, o) {
    o = o || {};
    var box = h('div', { class: 'ls-list' });
    arr.forEach(function (v, i) {
      var inp = h('input', { class: 'ls-in', type: 'text', value: v, maxlength: o.len || 120 });
      inp.addEventListener('input', function () { change(function () { arr[i] = inp.value; }, { key: keyOf(arr, 'i' + i), soft: true }); });
      box.appendChild(h('div', { class: 'ls-inline' }, [h('span', { class: 'ls-tag', text: String(i + 1) }), inp, ib('x', 'Remove', function () { change(function () { arr.splice(i, 1); }); })]));
    });
    if (arr.length < max) box.appendChild(btn(o.addLabel || 'Add', function () { change(function () { arr.push(''); }); }, 'ghost sm', 'plus'));
    return field(label, box, o.hint);
  }
  function fSchedule(b) {
    var s = b.schedule;
    var dt = function (k, lab) { var inp = h('input', { class: 'ls-in', type: 'datetime-local', value: s[k] || '' }); inp.addEventListener('change', function () { set(s, k, inp.value, { soft: true }); }); return field(lab, inp); };
    var stateTxt = (function () { var now = Date.now() + 8 * 3600000; var p = function (v) { return v ? Date.parse(v + ':00Z') : null; }; var st = p(s.start), en = p(s.end); if (st && st > now) return 'Hidden until it starts.'; if (en && en <= now) return 'Finished — hidden now.'; return st || en ? 'Showing now.' : 'Always shown.'; })();
    return h('div', null, [h('div', { class: 'ls-row2' }, [dt('start', 'Show from'), dt('end', 'Hide after')]), h('p', { class: 'ls-hint', text: 'Manila time (UTC+8). ' + stateTxt + ' Scheduled changes need no new publication.' })]);
  }

  /* ───────── inspector ───────── */
  function renderInspector() {
    var el = E.els.right, s = E.sel === 'header' ? null : find(E.sel);
    if (E.sel !== 'header' && !s) E.sel = 'header';
    var b = s && s.b;
    var keep = el.querySelector('.ls-pane-b'), top = keep && el.getAttribute('data-sel') === E.sel ? keep.scrollTop : 0;
    el.setAttribute('data-sel', E.sel);
    var title = b ? labelOf(b) : 'Header & profile';
    var body = pane(el, title, b ? iconOf(b) : 'image');
    if (!b) headerForm(body);
    else if (b.type === 'collection') collectionForm(body, b);
    else if (b.type === 'card') cardForm(el, body, b);
    else otherForm(body, b);
    if (b) el.appendChild(h('div', { class: 'ls-pane-f' }, [btn('Duplicate', function () { duplicate(b.id); }, 'sm', 'copy'), h('span', { style: 'flex:1' }), btn('Remove', function () { removeBlock(b.id); }, 'danger sm', 'trash')]));
    var nb = el.querySelector('.ls-pane-b'); if (nb) nb.scrollTop = top;
  }
  function issuesBox(id) {
    var iss = issuesFor(id); if (!iss.length) return null;
    return h('div', { class: 'ls-issues', style: 'margin-bottom:12px' }, iss.map(function (x) { return h('div', { class: 'ls-issue ' + x.level }, [h('span', { html: I('warn') }), h('span', { class: 't', text: x.message })]); }));
  }
  function headerForm(body) {
    var d = E.doc, p = d.profile, hd = d.header;
    add(body, [h('h4', { class: 'ls-h', text: 'Profile' }),
      fText('Page title', p, 'title', { max: 120, counter: true, hint: 'The big name at the top. Required to publish.' }),
      fText('Short bio', p, 'bio', { max: 240, multi: true, rows: 2, counter: true }),
      h('h4', { class: 'ls-h', text: 'Social icons' })]);
    var socials = h('div', { class: 'ls-list' });
    p.socials.forEach(function (s, i) {
      var plat = h('select', { class: 'ls-in', style: 'max-width:130px' }, Object.keys(WLS.B.platforms).map(function (k) { return h('option', { value: k, text: WLS.B.platforms[k], selected: s.platform === k }); }));
      plat.addEventListener('change', function () { set(s, 'platform', plat.value, { soft: true }); });
      var li = h('div', { class: 'ls-li' }, [h('div', { class: 'ls-inline' }, [plat, h('span', { style: 'flex:1' }), ib('up', 'Move up', function () { if (i) change(function () { p.socials.splice(i - 1, 0, p.socials.splice(i, 1)[0]); }); }), ib('x', 'Remove', function () { change(function () { p.socials.splice(i, 1); }); })]),
        h('div', { class: 'ls-li-b' }, fDest('Goes to', s, { noApp: true }))]);
      socials.appendChild(li);
    });
    if (p.socials.length < 8) socials.appendChild(btn('Add social icon', function () { change(function () { p.socials.push({ platform: 'telegram', url: '', dest: 'telegram_channel' }); }); }, 'ghost sm', 'plus'));
    add(body, [socials, h('p', { class: 'ls-hint', style: 'margin-top:6px', text: 'An icon without an address is simply not shown.' }), h('h4', { class: 'ls-h', text: 'Header style' }),
      fSeg('Layout', hd, 'layout', [['hero', 'Hero'], ['cutout', 'Cutout'], ['shape', 'Shape'], ['banner', 'Banner'], ['classic', 'Classic']], { soft: false }),
      fImage('Logo / emblem', hd, 'logo'), fText('Logo description (for screen readers)', hd, 'logoAlt', { max: 120 }),
      fRange('Logo size', hd, 'logoSize', 64, 240, 'px')]);
    if (hd.layout === 'hero' || hd.layout === 'banner') body.appendChild(fImage('Cover image', hd, 'cover', { hint: hd.layout === 'hero' ? 'Optional: shown softly behind the emblem.' : 'The banner picture.' }));
    if (hd.layout === 'banner') body.appendChild(fRange('Banner height', hd, 'height', 120, 360, 'px'));
    if (hd.layout === 'cutout') body.appendChild(fText('Big word behind the emblem', hd, 'decorText', { max: 12 }));
    if (hd.layout === 'shape') add(body, [fSeg('Frame', hd, 'shape', [['diamond', 'Diamond'], ['circle', 'Circle'], ['squircle', 'Squircle'], ['hex', 'Hexagon']], { soft: true }), fSeg('Title', hd, 'titlePos', [['above', 'Above the frame'], ['below', 'Below']], { soft: true })]);
    if (hd.layout === 'hero' || hd.layout === 'banner') body.appendChild(fSwitch('Light arcs', hd, 'arcs', { hint: 'Sweeping light lines (still on low-end phones).' }));
  }
  function collectionForm(body, c) {
    add(body, [issuesBox(c.id), fText('Section title', c, 'title', { max: 60 }), fSwitch('Show the title as a heading', c, 'showHeading'),
      fSeg('Layout', c, 'layout', [['list', 'List'], ['grid', 'Grid'], ['carousel', 'Carousel'], ['showcase', 'Showcase']], { soft: false, hint: { list: 'One card per row.', grid: 'Two compact cards per row.', carousel: 'Swipe through cards, with arrows.', showcase: 'The first card is large, the rest in a grid.' }[c.layout] }),
      c.layout === 'grid' ? fSeg('Columns', c, 'columns', [[1, '1'], [2, '2']], { soft: true }) : null,
      fSwitch('Hide this section', c, 'hidden', { hard: true }),
      h('p', { class: 'ls-hint', text: c.children.length + ' block(s) inside. Drag blocks into the section in the outline, or select it and use Add block.' })]);
  }
  function cardForm(el, body, b) {
    var tabs = h('div', { class: 'ls-itabs', role: 'tablist' });
    [['content', 'Content'], ['look', 'Look'], ['action', 'Action'], ['rules', 'Rules']].forEach(function (x) {
      var t = h('button', { type: 'button', role: 'tab', 'aria-selected': E.itab === x[0] ? 'true' : 'false', text: x[1] });
      if (x[0] === 'action' && issuesFor(b.id).some(function (i) { return i.level === 'blocker'; })) add(t, h('span', { class: 'ls-tag bad', style: 'margin-left:6px', text: '!' }));
      t.addEventListener('click', function () { E.itab = x[0]; renderInspector(); });
      tabs.appendChild(t);
    });
    el.insertBefore(tabs, body);
    var c = b.content, ap = b.appearance;
    var sumImg = refUrl(c.image);
    body.appendChild(h('div', { class: 'ls-sum' }, [sumImg ? h('img', { src: sumImg, alt: '' }) : h('span', { class: 'ph', html: I(iconOf(b)) }), h('div', { style: 'min-width:0' }, [h('b', { text: c.title || 'Untitled card' }), h('small', { text: actionSummary(b) })])]));
    add(body, issuesBox(b.id));
    if (E.itab === 'content') {
      add(body, [fText('Title', c, 'title', { max: 120 }), fText('Subtitle', c, 'subtitle', { max: 240 }), fText('Badge', c, 'badge', { max: 24, ph: 'e.g. New', hint: 'A small label next to the title. Keep it honest.' }),
        fImage(ap.layout === 'compact' ? 'Logo / icon image' : 'Cover art', c, 'image', { hint: ap.layout !== 'compact' ? 'Portal art places the app logo inside the arch automatically.' : '' }),
        !c.image ? fSelect('Platform icon (when there is no image)', c, 'icon', [['', 'None']].concat(Object.keys(WLS.B.platforms).map(function (k) { return [k, WLS.B.platforms[k]]; })), { hard: true }) : null,
        c.image ? fText('Image description', c, 'imageAlt', { max: 120 }) : null,
        fText('Action text', c, 'actionLabel', { max: 32, ph: 'Optional, e.g. Open', hint: 'Shown at the end of the card instead of just the arrow.' })]);
    } else if (E.itab === 'look') {
      add(body, [fSeg('Layout', ap, 'layout', [['compact', 'Compact'], ['cover', 'Cover'], ['poster', 'Poster'], ['split', 'Split']], { soft: false }),
        ap.layout === 'cover' || ap.layout === 'poster' ? fSeg('Art shape', ap, 'ratio', [['2:1', '2:1'], ['16:9', '16:9'], ['4:3', '4:3'], ['1:1', '1:1']], { soft: true }) : null,
        fSelect('Surface', ap, 'surface', [['inherit', 'Same as the page'], ['glass', 'Glass'], ['solid', 'Solid'], ['soft', 'Soft'], ['outline', 'Outline'], ['gradient', 'Gradient'], ['offset', 'Offset (bold shadow)']]),
        fSeg('Attention', ap, 'emphasis', [['none', 'None'], ['shimmer', 'Shimmer'], ['glow', 'Glow'], ['pulse', 'Pulse']], { soft: true, hint: 'Use one effect on one card at most. They pause off screen and turn off on low-end phones.' }),
        fColor('Accent colour', ap, 'accent', { optional: true, hint: 'Optional: tints the glow and border of this card.' }),
        b.action.type === 'picker' || b.action.type === 'reveal' ? fSwitch('Show app icons on the card', ap, 'previewStack') : null]);
      body.appendChild(h('div', { class: 'ls-inline', style: 'margin-top:4px' }, [btn('Save look as a card style', function () { saveCardStyle(ap); }, 'ghost sm', 'star'), btn('Apply a card style…', function () { applyCardStyle(ap); }, 'ghost sm')]));
    } else if (E.itab === 'action') actionForm(body, b);
    else add(body, [fSwitch('Hide this card', b, 'hidden', { hard: true, hint: 'Hidden cards stay in the editor but are not published.' }), h('h4', { class: 'ls-h', text: 'Schedule' }), fSchedule(b)]);
  }
  function actionSummary(b) {
    var a = b.action;
    switch (a.type) {
      case 'link': return a.app ? 'Opens ' + ((app(a.app) || {}).name || a.app) : a.dest ? 'Opens ' + ((dest(a.dest) || {}).label || a.dest) : a.url ? 'Opens ' + a.url.replace(/^https?:\/\//, '').slice(0, 40) : 'No destination yet';
      case 'picker': return 'Opens a sheet with ' + b.items.list.filter(function (i) { return !i.hidden; }).length + ' choice(s)';
      case 'reveal': return 'Reveals ' + b.items.list.filter(function (i) { return !i.hidden; }).length + ' choice(s)';
      case 'details': return a.presentation === 'inline' ? 'Opens details in place' : 'Opens details in a sheet';
      case 'media': return a.url ? 'Plays ' + a.kind : 'Media — add a link';
      case 'copy': return 'Copies text';
      case 'download': return a.file ? 'Downloads a file' : 'Download — choose a file';
      case 'jump': return 'Scrolls to a section';
    }
    return '';
  }
  var ACTIONS = [['link', 'Open a link'], ['picker', 'Open a sheet of choices'], ['reveal', 'Reveal choices behind the card'], ['details', 'Show details'], ['media', 'Play media'], ['copy', 'Copy text'], ['download', 'Download a file'], ['jump', 'Jump to a section']];
  function defaultAction(t) {
    var cta = { label: '', url: '', app: '' };
    return { link: { type: 'link', url: '', app: '', dest: '', newTab: false }, picker: { type: 'picker' }, reveal: { type: 'reveal' },
      details: { type: 'details', title: '', body: '', steps: [], images: [], cta: cta, presentation: 'inline' }, media: { type: 'media', kind: 'video', url: '', poster: '', caption: '', cta: cta },
      copy: { type: 'copy', text: '', label: '' }, download: { type: 'download', file: '', name: '' }, jump: { type: 'jump', target: '' } }[t];
  }
  function actionForm(body, b) {
    var a = b.action;
    var sel = h('select', { class: 'ls-in' }, ACTIONS.map(function (x) { return h('option', { value: x[0], text: x[1], selected: a.type === x[0] }); }));
    sel.addEventListener('change', function () {
      var t = sel.value;
      change(function () {
        b.actionConfigs = b.actionConfigs && !Array.isArray(b.actionConfigs) ? b.actionConfigs : {};
        if (a.type !== 'picker' && a.type !== 'reveal') b.actionConfigs[a.type] = b.action;
        b.action = b.actionConfigs[t] ? b.actionConfigs[t] : defaultAction(t);
        delete b.actionConfigs[t];
        if ((t === 'picker' || t === 'reveal') && !b.items.list.length) { b.items.source = 'catalog'; b.items.list = catalog().map(function (x) { return { id: rid('i'), app: x.slug, title: '', subtitle: '', image: '', tags: [], hidden: false }; }); }
        if (t === 'reveal') b.secondary.enabled = true;
      });
    });
    body.appendChild(field('When tapped', sel, 'Switching keeps the other settings, so you can switch back.'));
    switch (a.type) {
      case 'link': body.appendChild(fDest('Goes to', a, { newTab: true })); break;
      case 'picker': case 'reveal': itemsForm(body, b); break;
      case 'details':
        add(body, [fSeg('Opens', a, 'presentation', [['inline', 'In place'], ['dialog', 'In a sheet']], { soft: true }), fText('Heading', a, 'title', { max: 120 }), fText('Text', a, 'body', { multi: true, max: 5000, rows: 5 }),
          fList('Numbered steps', a.steps, 8, { addLabel: 'Add a step' })]);
        a.images.forEach(function (r, i) { body.appendChild(fImage('Picture ' + (i + 1), a.images, i)); });
        if (a.images.length < 3) body.appendChild(btn('Add a picture', function () { imagePicker('').then(function (ref) { if (ref) change(function () { a.images.push(ref); }); }); }, 'ghost sm', 'image'));
        ctaForm(body, a);
        break;
      case 'media':
        add(body, [fSeg('Kind', a, 'kind', [['video', 'Video'], ['image', 'Image'], ['audio', 'Audio']], { soft: true }),
          fText(a.kind === 'video' ? 'Video link' : a.kind === 'image' ? 'Image address' : 'Audio file address', a, 'url', { url: true, max: 2000, hint: a.kind === 'video' ? 'YouTube, Vimeo, or an .mp4/.webm file address. Plays only after a tap.' : a.kind === 'audio' ? 'An .mp3/.m4a/.ogg address.' : 'An https:// image address.' }),
          fImage('Poster', a, 'poster'), fText('Caption', a, 'caption', { max: 160 })]);
        ctaForm(body, a);
        break;
      case 'copy': add(body, [fText('Text to copy', a, 'text', { multi: true, max: 2000, rows: 3, code: true }), fText('Button text', a, 'label', { max: 40, ph: 'Copy' }), h('p', { class: 'ls-hint', text: 'Visitors see “Copied” only when it really worked; otherwise the text is shown to select.' })]); break;
      case 'download':
        add(body, [fImage('File', a, 'file', { files: true, required: true, hint: 'A PDF or an image you uploaded.' }), fText('Download name', a, 'name', { max: 120, ph: 'e.g. waiz-guide' })]);
        break;
      case 'jump':
        var targets = walk().filter(function (x) { return x.id !== b.id && (x.type === 'collection' || x.type === 'card'); });
        body.appendChild(fSelect('Scroll to', a, 'target', [['', 'Choose…']].concat(targets.map(function (x) { return [x.id, (x.type === 'collection' ? 'Section · ' : 'Card · ') + labelOf(x)]; })), { hard: true }));
        break;
    }
  }
  function ctaForm(body, a) {
    body.appendChild(h('h4', { class: 'ls-h', text: 'Button (optional)' }));
    body.appendChild(fText('Button text', a.cta, 'label', { max: 40, ph: 'e.g. Open Learnify' }));
    if (a.cta.label) body.appendChild(fDest('Button goes to', a.cta));
  }
  function itemsForm(body, b) {
    var it = b.items, isCat = it.source === 'catalog';
    body.appendChild(fSeg('Choices', it, 'source', [['catalog', 'Waiz apps'], ['manual', 'My own list']], {
      before: function (v) {
        it.list = v === 'catalog' ? catalog().map(function (x) { return { id: rid('i'), app: x.slug, title: '', subtitle: '', image: '', tags: [], hidden: false }; })
          : [{ id: rid('i'), title: 'First choice', subtitle: '', image: '', tags: [], hidden: false, action: defaultAction('link') }];
      }, hint: isCat ? 'Apps come from Mini App Hub with their official Telegram links. An app switched off there (or in Addresses & apps) never shows.' : 'Each choice can open a link, show details, play media, copy text, download or jump.'
    }));
    var list = h('div', { class: 'ls-list' });
    it.list.forEach(function (x, i) {
      var meta = isCat ? app(x.app) : null;
      var name = isCat ? (x.title || (meta ? meta.name : x.app + ' (not in the catalog)')) : (x.title || 'Untitled choice');
      var li = h('div', { class: 'ls-li' + (x.hidden ? ' off' : '') });
      var img = isCat ? (meta ? meta.logo : '') : refUrl(x.image);
      var openKey = b.id + ':' + x.id;
      var head = h('div', { class: 'ls-li-h' }, [img ? h('img', { src: img, alt: '' }) : h('span', { class: 'ls-row-ic', html: I(isCat ? 'apps' : 'link') }), h('b', { text: name }),
        isCat && meta && (meta.disabled || !meta.openable) ? h('span', { class: 'ls-tag warn', text: meta.disabled ? 'Off' : 'Not openable' }) : null,
        ib('up', 'Move up', function () { if (i) change(function () { it.list.splice(i - 1, 0, it.list.splice(i, 1)[0]); }); }),
        ib(x.hidden ? 'eyeOff' : 'eye', x.hidden ? 'Show' : 'Hide', function () { change(function () { x.hidden = !x.hidden; }); }),
        ib('edit', 'Edit details', function () { E.openItem = E.openItem === openKey ? '' : openKey; renderInspector(); }),
        ib('x', 'Remove', function () { change(function () { it.list.splice(i, 1); }); })]);
      li.appendChild(head);
      if (E.openItem === openKey) {
        var ib2 = h('div', { class: 'ls-li-b' });
        if (isCat) add(ib2, [fText('Name override', x, 'title', { max: 60, ph: meta ? meta.name : '' }), fText('Line override', x, 'subtitle', { max: 120, ph: meta ? meta.short : '' })]);
        else {
          add(ib2, [fText('Name', x, 'title', { max: 60 }), fText('Line under the name', x, 'subtitle', { max: 120 }), fImage('Image', x, 'image')]);
          var la = x.action, asel = h('select', { class: 'ls-in' }, ACTIONS.filter(function (z) { return z[0] !== 'picker' && z[0] !== 'reveal'; }).map(function (z) { return h('option', { value: z[0], text: z[1], selected: la.type === z[0] }); }));
          asel.addEventListener('change', function () { change(function () { x.action = defaultAction(asel.value); if (x.action.type === 'details') x.action.presentation = 'dialog'; }); });
          ib2.appendChild(field('When tapped', asel));
          if (la.type === 'link') ib2.appendChild(fDest('Goes to', la));
          else if (la.type === 'copy') ib2.appendChild(fText('Text to copy', la, 'text', { multi: true, max: 2000, rows: 2, code: true }));
          else if (la.type === 'details') add(ib2, [fText('Heading', la, 'title', { max: 120 }), fText('Text', la, 'body', { multi: true, max: 5000 }), fList('Steps', la.steps, 8, { addLabel: 'Add a step' })]);
          else if (la.type === 'media') add(ib2, [fText('Video link', la, 'url', { url: true, max: 2000 }), fImage('Poster', la, 'poster')]);
          else if (la.type === 'download') ib2.appendChild(fImage('File', la, 'file', { files: true, required: true }));
          else if (la.type === 'jump') ib2.appendChild(fSelect('Scroll to', la, 'target', [['', 'Choose…']].concat(walk().filter(function (z) { return z.type === 'collection' || z.type === 'card'; }).map(function (z) { return [z.id, labelOf(z)]; })), { hard: true }));
        }
        var tagIn = h('input', { class: 'ls-in', type: 'text', value: (x.tags || []).join(', '), placeholder: 'e.g. play, learn' });
        tagIn.addEventListener('input', function () { change(function () { x.tags = tagIn.value.split(',').map(function (t) { return t.trim().toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-|-$/g, ''); }).filter(Boolean).slice(0, 6); }, { key: keyOf(x, 'tags'), soft: true }); });
        ib2.appendChild(field('Tags (for filters)', tagIn));
        li.appendChild(ib2);
      }
      list.appendChild(li);
    });
    body.appendChild(list);
    var addRow = h('div', { class: 'ls-inline', style: 'margin:8px 0 14px;flex-wrap:wrap' });
    if (isCat) {
      var missing = catalog().filter(function (a) { return !it.list.some(function (x) { return x.app === a.slug; }); });
      missing.forEach(function (a) { addRow.appendChild(btn('Add ' + a.name, function () { change(function () { it.list.push({ id: rid('i'), app: a.slug, title: '', subtitle: '', image: '', tags: [], hidden: false }); }); }, 'ghost sm', 'plus')); });
    } else if (it.list.length < WLS.B.limits.items) addRow.appendChild(btn('Add a choice', function () { change(function () { var n = { id: rid('i'), title: 'New choice', subtitle: '', image: '', tags: [], hidden: false, action: defaultAction('link') }; it.list.push(n); E.openItem = b.id + ':' + n.id; }); }, 'ghost sm', 'plus'));
    if (addRow.children.length) body.appendChild(addRow);
    var pk = b.picker;
    body.appendChild(h('h4', { class: 'ls-h', text: 'The sheet' }));
    add(body, [fText('Sheet title', pk, 'title', { max: 80, ph: isCat ? 'Choose your app' : b.content.title }), fText('Sheet subtitle', pk, 'subtitle', { max: 160 }),
      fSwitch('Offer a carousel view', pk, 'allowCarousel', { hint: 'Big cards one at a time, with arrows and tabs. Needs pictures; links only.' }),
      fSeg('Search box', pk, 'search', [['auto', 'From 8 choices'], ['always', 'Always'], ['off', 'Never']], { soft: true })]);
    var filters = h('div', { class: 'ls-list' });
    pk.filters.forEach(function (f, i) {
      var inp = h('input', { class: 'ls-in', type: 'text', value: f.label, maxlength: 24, placeholder: 'Label, e.g. Play' });
      inp.addEventListener('input', function () { change(function () { f.label = inp.value; f.key = inp.value.trim().toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-|-$/g, ''); }, { key: keyOf(f, 'l'), soft: true }); });
      filters.appendChild(h('div', { class: 'ls-inline' }, [inp, h('span', { class: 'ls-tag', text: 'tag: ' + (f.key || '…') }), ib('x', 'Remove', function () { change(function () { pk.filters.splice(i, 1); }); })]));
    });
    if (pk.filters.length < 8) filters.appendChild(btn('Add a filter chip', function () { change(function () { pk.filters.push({ key: '', label: '' }); }); }, 'ghost sm', 'plus'));
    body.appendChild(field('Filter chips (match the tags above)', filters));
    if (b.action.type === 'reveal') {
      body.appendChild(h('h4', { class: 'ls-h', text: 'The reveal' }));
      add(body, [fSeg('Arrangement', b.reveal, 'layout', [['auto', 'Automatic'], ['fan', 'Fan'], ['grid', 'Grid']], { soft: true, hint: 'Automatic: up to 3 rise as a fan, more become a grid (up to ' + WLS.B.limits.reveal + ').' }),
        fSwitch('Open when the page loads', b.reveal, 'defaultExpanded'), fSwitch('“Show all” button under the card', b.secondary, 'enabled'),
        b.secondary.enabled ? fText('Button text', b.secondary, 'label', { max: 40, ph: isCat ? 'Show all apps' : 'Show all' }) : null]);
    }
  }
  function otherForm(body, b) {
    add(body, issuesBox(b.id));
    if (b.type === 'text') add(body, [fText('Heading', b, 'title', { max: 120 }), fText('Text', b, 'body', { multi: true, max: 2000, rows: 6, hint: 'An empty line starts a new paragraph.' }),
      fSeg('Style', b, 'style', [['plain', 'Plain'], ['note', 'Note'], ['announcement', 'Announcement']], { soft: true }), fSeg('Align', b, 'align', [['center', 'Center'], ['left', 'Left']], { soft: true })]);
    else if (b.type === 'divider') body.appendChild(fSeg('Style', b, 'style', [['line', 'Line'], ['dots', 'Dots'], ['space', 'Space']], { soft: true }));
    else if (b.type === 'faq') {
      body.appendChild(fText('Heading', b, 'title', { max: 120 }));
      var list = h('div', { class: 'ls-list' });
      b.items.forEach(function (q, i) {
        list.appendChild(h('div', { class: 'ls-li' }, [h('div', { class: 'ls-li-h' }, [h('b', { text: q.q || 'Question ' + (i + 1) }), ib('up', 'Move up', function () { if (i) change(function () { b.items.splice(i - 1, 0, b.items.splice(i, 1)[0]); }); }), ib('x', 'Remove', function () { change(function () { b.items.splice(i, 1); }); })]),
          h('div', { class: 'ls-li-b' }, [fText('Question', q, 'q', { max: 160 }), fText('Answer', q, 'a', { multi: true, max: 1000, rows: 3 })])]));
      });
      if (b.items.length < 20) list.appendChild(btn('Add a question', function () { change(function () { b.items.push({ q: '', a: '' }); }); }, 'ghost sm', 'plus'));
      body.appendChild(list);
    } else if (b.type === 'countdown') {
      var u = h('input', { class: 'ls-in', type: 'datetime-local', value: b.until || '' });
      u.addEventListener('change', function () { set(b, 'until', u.value, { soft: true }); });
      add(body, [fText('Heading', b, 'title', { max: 120 }), field('Counts down to (Manila time)', u), fText('Text when it is over', b, 'doneText', { max: 120, ph: 'It has started.' })]);
    } else if (b.type === 'media') add(body, [fText('Title', b, 'title', { max: 120 }), fSeg('Kind', b, 'kind', [['video', 'Video'], ['image', 'Image'], ['audio', 'Audio']], { soft: false }),
      fText(b.kind === 'video' ? 'Video link' : b.kind === 'audio' ? 'Audio file address' : 'Image address', b, 'url', { url: true, max: 2000,
        hint: b.kind === 'video' ? 'YouTube, Vimeo or an .mp4 file. It plays only after a tap (no autoplay).' : b.kind === 'audio' ? 'An https:// .mp3, .m4a, .ogg or .wav file. It plays only after a tap.' : 'An https:// image.' }),
      fImage(b.kind === 'audio' ? 'Cover art' : 'Poster', b, 'poster'), fText('Caption', b, 'caption', { max: 160 }), fText('Link under the player (optional)', b, 'link', { url: true, max: 2000 }), fText('Link text', b, 'linkLabel', { max: 40 })]);
    else if (b.type === 'gallery') {
      add(body, [fText('Heading', b, 'title', { max: 120, hint: 'Optional.' }), fSeg('Layout', b, 'layout', [['strip', 'Swipe strip'], ['grid', 'Two-column grid']], { soft: true })]);
      var gl = h('div', { class: 'ls-list' });
      b.images.forEach(function (im, i) {
        gl.appendChild(h('div', { class: 'ls-li' }, [h('div', { class: 'ls-li-h' }, [h('b', { text: im.alt || im.caption || 'Image ' + (i + 1) }),
          ib('up', 'Move up', function () { if (i) change(function () { b.images.splice(i - 1, 0, b.images.splice(i, 1)[0]); }); }),
          ib('x', 'Remove', function () { change(function () { b.images.splice(i, 1); }); })]),
          h('div', { class: 'ls-li-b' }, [fImage('Image', im, 'ref', { required: true }),
            fText('Description (alt text)', im, 'alt', { max: 160, hint: 'Read aloud by screen readers — say what the image shows.' }),
            fText('Caption', im, 'caption', { max: 160 }), fText('Link (optional)', im, 'link', { url: true, max: 2000 })])]));
      });
      if (b.images.length < 12) gl.appendChild(btn('Add an image', function () { imagePicker('', {}).then(function (ref) { if (!ref) return; change(function () { b.images.push({ ref: ref, alt: '', caption: '', link: '' }); }); }); }, 'ghost sm', 'plus'));
      body.appendChild(field('Images · ' + b.images.length + ' of 12', gl, b.images.length ? null : 'A gallery needs at least one image before the page can be published.'));
    } else if (b.type === 'socials') {
      add(body, [fText('Heading', b, 'title', { max: 60, hint: 'Optional — for example “Follow us”.' }), fSeg('Style', b, 'style', [['pills', 'Pills with names'], ['icons', 'Icons only']], { soft: true })]);
      var sl = h('div', { class: 'ls-list' });
      b.items.forEach(function (s, i) {
        var plat = h('select', { class: 'ls-in', style: 'max-width:150px' }, Object.keys(WLS.B.platforms).map(function (k) { return h('option', { value: k, text: WLS.B.platforms[k], selected: s.platform === k }); }));
        plat.addEventListener('change', function () { set(s, 'platform', plat.value, { soft: true }); });
        sl.appendChild(h('div', { class: 'ls-li' }, [h('div', { class: 'ls-inline' }, [plat, h('span', { style: 'flex:1' }),
          ib('up', 'Move up', function () { if (i) change(function () { b.items.splice(i - 1, 0, b.items.splice(i, 1)[0]); }); }),
          ib('x', 'Remove', function () { change(function () { b.items.splice(i, 1); }); })]), h('div', { class: 'ls-li-b' }, fDest('Goes to', s, { noApp: true }))]));
      });
      if (b.items.length < 10) sl.appendChild(btn('Add a link', function () { change(function () { b.items.push({ platform: 'website', url: '', dest: '' }); }); }, 'ghost sm', 'plus'));
      add(body, [sl, h('p', { class: 'ls-hint', style: 'margin-top:6px', text: 'A link without an address is simply not shown.' })]);
    } else if (b.type === 'signup') add(body, [fText('Heading', b, 'title', { max: 120 }), fText('Text', b, 'text', { multi: true, max: 400, rows: 3 }),
      fSwitch('Also ask for a name', b, 'askName'), fText('Button text', b, 'button', { max: 40, ph: 'Subscribe' }),
      fText('Thank-you message', b, 'success', { max: 200, ph: 'Thank you — you are on the list.' }),
      fText('Consent sentence', b, 'consent', { multi: true, max: 240, rows: 2, hint: 'Shown next to the tick box visitors must check. Sign-ups arrive in Linktree › Insights (sign-up inbox).' })]);
    add(body, [h('h4', { class: 'ls-h', text: 'Rules' }), fSwitch('Hide this block', b, 'hidden', { hard: true }), fSchedule(b)]);
  }
  function saveCardStyle(ap) {
    WLS.prompt('Save card style', [{ key: 'name', label: 'Style name', value: '' }], 'Save').then(function (v) { if (v && v.name) api('style_save', { kind: 'card', name: v.name, tokens: { appearance: ap } }).then(function () { toast('Card style saved.'); }, fail); });
  }
  function applyCardStyle(ap) {
    api('styles').then(function (r) {
      if (!r.cards.length) { toast('No saved card styles yet.'); return; }
      var dl = WLS.dialog('Apply a card style', 'Only the look changes — never the content or what the card does.');
      r.cards.forEach(function (s) { dl.body.appendChild(h('div', { class: 'ls-ver' }, [h('div', { class: 't', text: s.name }), btn('Apply', function () { change(function () { Object.assign(ap, s.tokens.appearance || {}); }); dl.close(); }, 'sm')])); });
    }, fail);
  }

  /* ───────── design ───────── */
  function lum(hex) { var c = [1, 3, 5].map(function (i) { var v = parseInt(hex.substr(i, 2), 16) / 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }); return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]; }
  function ratio(a, b) { if (!/^#[0-9a-f]{6}$/i.test(a) || !/^#[0-9a-f]{6}$/i.test(b)) return 0; var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
  function renderDesign() {
    var d = E.doc, t = d.theme, w = d.wallpaper, body = pane(E.els.left, 'Design', 'palette');
    var presets = h('div', { class: 'ls-presets' });
    var P = WLS.B.presets;
    [['cinematic', 'Cinematic'], ['cutout', 'Cutout'], ['shape', 'Shape'], ['custom', 'Custom']].forEach(function (x) {
      var pc = P[x[0]] ? P[x[0]].colors : t.colors;
      var b = h('button', { type: 'button', 'aria-pressed': t.preset === x[0] ? 'true' : 'false' }, [h('span', { class: 'sw', style: 'background:' + pc.page }, [h('i', { style: 'background:' + pc.accent }), h('i', { style: 'background:' + pc.accent2 }), h('i', { style: 'background:' + pc.surface })]), x[1]]);
      b.addEventListener('click', function () {
        change(function () {
          t.preset = x[0];
          if (!P[x[0]]) return;
          var p = clone(P[x[0]]);
          t.colors = p.colors; t.fonts = p.fonts; t.cardStyle = p.cardStyle; t.radius = p.radius; t.shadow = p.shadow;
          w.type = x[0] === 'cutout' ? 'pattern' : x[0] === 'shape' ? 'gradient' : 'mesh';
          w.pattern = x[0] === 'cutout' ? 'paper' : x[0] === 'shape' ? 'waves' : 'stars';
          w.c1 = x[0] === 'cutout' ? '#D7C5EF' : x[0] === 'shape' ? '#D99ABE' : '#8A46FF';
          w.c2 = x[0] === 'cutout' ? '#F3D9C9' : x[0] === 'shape' ? '#7C4DA8' : '#42D8FF';
          w.c3 = x[0] === 'cutout' ? '#F5F1EA' : x[0] === 'shape' ? '#24182F' : '#080D22';
          w.animate = x[0] === 'cinematic';
        });
      });
      presets.appendChild(b);
    });
    add(body, [h('h4', { class: 'ls-h', text: 'Starting look' }), presets, h('p', { class: 'ls-hint', style: 'margin-top:6px', text: 'A preset replaces colours, fonts and card style. Your content stays exactly as it is.' })]);
    var cr = function (a, b2, label) { var r = ratio(a, b2), ok = r >= 4.5; return h('span', { class: 'ls-contrast', style: 'color:' + (ok ? 'var(--gm-accent)' : 'var(--gm-warn)'), text: label + ' ' + r.toFixed(1) + ':1' + (ok ? '' : ' — low') }); };
    var acc = function (title, open, kids) { var st = E.acc[title] != null ? E.acc[title] : open; var dd = h('details', { class: 'ls-acc', open: st || null }, [h('summary', { text: title }), h('div', null, kids)]); dd.addEventListener('toggle', function () { E.acc[title] = dd.open; }); return dd; };
    var col = function (lab, k) { return fColor(lab, t.colors, k, { after: function () { set(t, 'preset', 'custom', { soft: true }); } }); };
    add(body, [
      acc('Colours', true, [col('Page', 'page'), col('Cards', 'surface'), col('Text', 'text'), col('Secondary text', 'muted'), col('Accent', 'accent'), col('Second accent', 'accent2'), col('Borders', 'border'),
        h('div', { class: 'ls-inline', style: 'gap:12px;flex-wrap:wrap' }, [cr(t.colors.text, t.colors.page, 'Text on page'), cr(t.colors.text, t.colors.surface, 'Text on cards'), cr(t.colors.muted, t.colors.surface, 'Secondary on cards')])]),
      acc('Typography', false, [fSelect('Title font', t.fonts, 'title', Object.keys(WLS.B.fonts).map(function (k) { return [k, WLS.B.fonts[k]]; })), fSelect('Body font', t.fonts, 'body', Object.keys(WLS.B.fonts).map(function (k) { return [k, WLS.B.fonts[k]]; })),
        fRange('Title size', t, 'titleSize', 24, 46, 'px'), fRange('Text size', t, 'bodySize', 14, 18, 'px'), fRange('Line height', t, 'lineHeight', 125, 170, '%'), fRange('Title letter spacing', t, 'titleSpacing', -4, 8, '')]),
      acc('Cards', false, [fSeg('Card style', t, 'cardStyle', [['glass', 'Glass'], ['solid', 'Solid'], ['soft', 'Soft'], ['outline', 'Outline'], ['gradient', 'Gradient'], ['offset', 'Offset']], { soft: true }),
        fSeg('Shadow', t, 'shadow', [['none', 'None'], ['soft', 'Soft'], ['glow', 'Glow'], ['offset', 'Offset']], { soft: true }), fRange('Corner radius', t, 'radius', 0, 99, 'px', { hint: '99 = pill shaped.' })]),
      acc('Layout & spacing', false, [fRange('Page width', t, 'column', 360, 680, 'px'), fRange('Space between cards', t, 'gap', 6, 20, 'px'), fRange('Space between sections', t, 'sectionGap', 14, 48, 'px'), fRange('Side padding', t, 'pad', 12, 24, 'px'),
        fSeg('Card text', t, 'textAlign', [['left', 'Left'], ['center', 'Center']], { soft: true })]),
      acc('Background', false, [fSeg('Type', w, 'type', [['mesh', 'Mesh'], ['gradient', 'Gradient'], ['pattern', 'Pattern'], ['fill', 'Plain'], ['image', 'Image']], { soft: false }),
        w.type !== 'fill' && w.type !== 'image' ? fColor('Colour 1', w, 'c1') : null, w.type !== 'fill' && w.type !== 'image' ? fColor('Colour 2', w, 'c2') : null, w.type === 'gradient' ? fColor('Colour 3', w, 'c3') : null,
        w.type === 'image' ? fImage('Background image', w, 'image') : null, w.type === 'image' ? fRange('Darken / lighten', w, 'overlay', 0, 90, '%') : null,
        fSelect('Texture', w, 'pattern', [['none', 'None'], ['stars', 'Stars'], ['dots', 'Dots'], ['grid', 'Grid'], ['waves', 'Waves'], ['paper', 'Paper grain']]),
        fSwitch('Slow drifting light', w, 'animate', { hint: 'Turns itself off on low-end phones, data saver and reduced motion.' })]),
      acc('Motion', false, [fSeg('Amount', d.motion, 'level', [['none', 'None'], ['subtle', 'Subtle'], ['expressive', 'Expressive']], { soft: true }), fSwitch('Cards fade in when the page opens', d.motion, 'entrance'), fSwitch('Cards lift on hover (computers)', d.motion, 'hover')]),
      acc('Footer', false, [fSwitch('Share button', d.footer, 'share'), fSwitch('QR code in the share sheet', d.footer, 'qr'), fSwitch('Small address link at the bottom', d.footer, 'attribution'), fText('Footer note', d.footer, 'note', { max: 160 })]),
      acc('Saved styles', false, [h('p', { class: 'ls-hint', style: 'margin-bottom:8px', text: 'A style keeps colours, fonts, cards, background, header style and motion — never your content.' }), (function () {
        var box = h('div', { class: 'ls-vers' }, h('p', { class: 'ls-hint', text: 'Loading…' }));
        api('styles').then(function (r) {
          box.innerHTML = '';
          if (!r.themes.length) box.appendChild(h('p', { class: 'ls-hint', text: 'No saved styles yet.' }));
          r.themes.forEach(function (s) {
            box.appendChild(h('div', { class: 'ls-ver' }, [h('div', { class: 't' }, [h('b', { text: s.name }), h('small', { text: 'Saved ' + WLS.ago(s.updated_at) })]),
              btn('Apply', function () { change(function () { var tk = clone(s.tokens); d.theme = tk.theme; d.wallpaper = tk.wallpaper; d.motion = tk.motion; var keepLogo = d.header.logo, keepAlt = d.header.logoAlt; d.header = Object.assign(tk.header, { logo: keepLogo, logoAlt: keepAlt }); }); toast('Style applied.'); }, 'sm'),
              ib('trash', 'Delete style', function () { api('style_delete', { styleId: +s.id }).then(function () { renderDesign(); }, fail); })]));
          });
        }, function () {});
        return box;
      })(), btn('Save current design as a style', function () { WLS.prompt('Save style', [{ key: 'name', label: 'Style name', value: '' }], 'Save').then(function (v) { if (v && v.name) api('style_save', { kind: 'theme', name: v.name, tokens: { theme: d.theme, wallpaper: d.wallpaper, header: d.header, motion: d.motion } }).then(function () { toast('Style saved.'); renderDesign(); }, fail); }); }, 'ghost sm', 'star')])
    ]);
  }

  /* ───────── rules & checks ───────── */
  function renderRules() {
    var body = pane(E.els.left, 'Rules & checks', 'shield');
    var iss = E.issues || [];
    body.appendChild(h('h4', { class: 'ls-h', text: 'Before publishing' }));
    if (!iss.length) body.appendChild(h('div', { class: 'ls-section-note' }, [h('span', { html: I('check') }), h('div', null, [h('b', { text: 'Everything is ready' }), h('p', { text: 'No problems found in this draft.' })])]));
    else body.appendChild(h('div', { class: 'ls-issues' }, iss.map(function (x) {
      return h('div', { class: 'ls-issue ' + x.level }, [h('span', { class: 'ls-tag ' + (x.level === 'blocker' ? 'bad' : 'warn'), text: x.level === 'blocker' ? 'Must fix' : 'Check' }), h('span', { class: 't', text: x.message }),
        x.block ? btn('Show', function () { select(x.block); }, 'sm') : x.path === 'profile.title' ? btn('Show', function () { select('header'); }, 'sm') : null]);
    })));
    body.appendChild(h('h4', { class: 'ls-h', style: 'margin-top:20px', text: 'Timed blocks' }));
    var timed = walk().filter(function (b) { return b.schedule && (b.schedule.start || b.schedule.end); });
    if (!timed.length) body.appendChild(h('p', { class: 'ls-hint', text: 'No block has a schedule. Any block can show from / hide after a date (Rules tab of the block).' }));
    timed.forEach(function (b) { body.appendChild(h('div', { class: 'ls-ver' }, [h('div', { class: 't' }, [h('b', { text: labelOf(b) }), h('small', { text: (b.schedule.start ? 'From ' + b.schedule.start.replace('T', ' ') : 'Now') + ' → ' + (b.schedule.end ? b.schedule.end.replace('T', ' ') : 'no end') + ' (Manila)' })]), btn('Edit', function () { E.itab = 'rules'; select(b.id); }, 'sm')])); });
    body.appendChild(h('h4', { class: 'ls-h', style: 'margin-top:20px', text: 'Apps switched off everywhere' }));
    var off = WLS.B.disabledApps || [];
    body.appendChild(h('p', { class: 'ls-hint', text: off.length ? off.join(', ') + ' — hidden on every link page right now.' : 'None. The emergency switch is in Link Pages › Addresses & apps.' }));
    body.appendChild(h('h4', { class: 'ls-h', style: 'margin-top:20px', text: 'Always true' }));
    add(body, [h('p', { class: 'ls-hint', text: '• Visitors only ever see the published version. Drafts and previews are private and never indexed.' }),
      h('p', { class: 'ls-hint', text: '• Low-end phones, data saver and reduced motion get the same page without moving or blurred layers.' }),
      h('p', { class: 'ls-hint', text: '• App links come from Mini App Hub when you publish; a later registry change shows as “catalog updates” until you publish again.' })]);
  }

  /* ───────── settings ───────── */
  function renderSettings() {
    var d = E.doc, body = pane(E.els.left, 'Settings', 'gear');
    var p = E.page;
    add(body, [h('h4', { class: 'ls-h', text: 'Address' }),
      p.route ? h('div', { class: 'ls-section-note' }, [h('span', { html: I('globe') }), h('div', { style: 'flex:1;min-width:0' }, [h('b', { text: p.route.label }), h('p', null, h('a', { href: p.route.url, target: '_blank', rel: 'noopener', text: p.route.url }))]), btn('Copy', function () { WLS.copy(p.route.liveUrl); }, 'sm', 'copy')])
        : h('p', { class: 'ls-hint', text: 'Not published yet. Choose the address when you publish.' }),
      h('div', { class: 'ls-inline', style: 'gap:8px;flex-wrap:wrap;margin-bottom:6px' }, [btn(p.state === 'published' ? 'Publish changes' : 'Publish…', publishDialog, 'pri sm', 'send'),
        p.state === 'published' ? btn('Unpublish', function () { WLS.unpublish({ id: p.id, name: p.name, address: p.route ? p.route.label : '' }); }, 'danger sm', 'eyeOff') : null]),
      h('h4', { class: 'ls-h', style: 'margin-top:18px', text: 'Search & sharing' }),
      fText('Title in search results and chat previews', d.seo, 'title', { max: 70, counter: true, ph: d.profile.title }),
      fText('Description', d.seo, 'description', { max: 170, counter: true, multi: true, rows: 3, ph: d.profile.bio }),
      fImage('Share picture (1200×630 works best)', d.seo, 'image'),
      fSeg('Search engines', d.seo, 'indexing', [['index', 'May show this page'], ['noindex', 'Keep it out']], { soft: true, hint: 'Pages on ' + WLS.B.mainHost + '/<path> are kept out of search by the site’s rules either way; ' + WLS.B.appsHost + ' follows this setting.' }),
      fSeg('Language of the page’s buttons', d.settings, 'locale', [['en', 'English'], ['fil', 'Filipino']], { soft: true }),
      h('h4', { class: 'ls-h', style: 'margin-top:18px', text: 'History' })]);
    var vers = h('div', { class: 'ls-vers' }, h('p', { class: 'ls-hint', text: 'Loading…' }));
    body.appendChild(vers);
    api('versions', { id: p.id }).then(function (r) {
      vers.innerHTML = '';
      if (!r.versions.length) { vers.appendChild(h('p', { class: 'ls-hint', text: 'Nothing published yet. Every publication is kept here and can be previewed or restored.' })); return; }
      r.versions.forEach(function (v) {
        var isLive = +v.id === +p.activeVersionId;
        vers.appendChild(h('div', { class: 'ls-ver' + (isLive ? ' live' : '') }, [h('div', { class: 't' }, [h('b', { text: 'Version ' + v.version_no + (isLive ? ' · live' : '') }), h('small', { text: (v.summary || 'No summary') + ' · ' + WLS.ago(v.created_at) + (v.author ? ' · ' + v.author : '') })]),
          ib('eye', 'Preview this version', function () { WLS.previewLink(p.id, +v.id); }),
          btn('Restore', function () {
            WLS.confirm('Restore version ' + v.version_no + ' into the draft?', 'The draft is replaced by this version (a new draft revision — nothing is deleted, and Undo still works). The live page does not change until you publish.', 'Restore into draft').then(function (ok) {
              if (!ok) return;
              flush().then(function () { return api('restore_version', { id: p.id, versionId: +v.id, revision: E.rev }); }).then(function (r2) {
                pushUndo(''); E.doc = r2.document; E.rev = r2.revision; E.page.revision = r2.revision; E.savedSeq = E.seq; E.issues = r2.issues || []; renderPanes(); schedulePreview(); toast('Version ' + v.version_no + ' restored into the draft.');
              }, fail);
            });
          }, 'sm')]));
      });
    }, fail);
    add(body, [h('h4', { class: 'ls-h', style: 'margin-top:18px', text: 'More' }), h('div', { class: 'ls-inline', style: 'gap:8px;flex-wrap:wrap' }, [
      btn('Save as template', function () { flush().then(function () { WLS.saveAsTemplate(p.id, p.name); }, fail); }, 'sm', 'star'),
      btn('Duplicate page', function () { flush().then(function () { return api('duplicate', { id: p.id }); }).then(function (r) { WLS.B.pages = r.pages; toast('Copy created — it is in your page list.'); }, fail); }, 'sm', 'copy')])]);
  }

  /* ───────── publish ───────── */
  function publishDialog() {
    var p = E.page, B = WLS.B;
    var mainTaken = (B.pages || []).filter(function (x) { return x.kind === 'apps' && +x.id !== p.id; })[0];
    var choice = { kind: p.route ? p.route.kind : (mainTaken ? 'path' : 'apps'), slug: p.route && p.route.kind === 'path' ? p.route.slug : '' };
    var key = WLS.idem();
    var dl = WLS.dialog(p.state === 'published' ? 'Publish changes' : 'Publish this page', 'Visitors see the new version the moment you publish. You can restore any earlier version later.', { wide: false });
    var opts = h('div', { class: 'ls-choice' });
    var slugIn = h('input', { type: 'text', value: choice.slug, placeholder: 'your-path', maxlength: 64, autocomplete: 'off', spellcheck: 'false', 'aria-label': 'Path' });
    var avail = h('p', { class: 'ls-hint', 'aria-live': 'polite' });
    var mk = function (kind, title, sub, extra) {
      var r = h('input', { type: 'radio', name: 'wlsdest', value: kind, checked: choice.kind === kind });
      r.addEventListener('change', function () { choice.kind = kind; recheck(); });
      return h('label', null, [r, h('span', { style: 'flex:1;min-width:0' }, [h('b', { text: title }), h('small', { text: sub }), extra || null])]);
    };
    add(opts, [mk('apps', B.appsHost, mainTaken ? 'Now: “' + mainTaken.name + '”. Publishing here needs that page unpublished first.' : 'The main Waiz apps page.'),
      mk('path', B.mainHost + '/…', 'Your own path on the main site.', h('div', { class: 'ls-slug' }, [h('span', { text: B.pathPrefix }), slugIn]))]);
    var checks = h('div', null, h('p', { class: 'ls-hint', text: 'Checking the page…' }));
    var summary = h('input', { class: 'ls-in', type: 'text', maxlength: 255, placeholder: 'e.g. New Hearnify card, summer colours' });
    add(dl.body, [field('Where', opts), avail, h('h4', { class: 'ls-h', style: 'margin-top:14px', text: 'Review' }), checks, field('What changed? (for the history, optional)', summary)]);
    var pub = btn('Publish now', go, 'pri', 'send');
    dl.foot.appendChild(btn('Open preview first', function () { flush().then(function () { WLS.previewLink(p.id); }, fail); }, 'ghost grow', 'eye'));
    dl.foot.appendChild(btn('Cancel', function () { dl.close(); }, 'ghost'));
    dl.foot.appendChild(pub);
    var t = 0, state = { ok: false, blockers: 1 };
    slugIn.addEventListener('focus', function () { if (choice.kind !== 'path') { choice.kind = 'path'; opts.querySelector('input[value=path]').checked = true; recheck(); } });
    slugIn.addEventListener('input', function () { slugIn.value = slugIn.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'); clearTimeout(t); t = setTimeout(recheck, 350); });
    flush().then(recheck, function (e) { checks.innerHTML = ''; checks.appendChild(h('p', { class: 'ls-hint bad', text: e.message })); pub.disabled = true; });
    function recheck() {
      pub.disabled = true;
      api('publish_check', { id: p.id, kind: choice.kind, slug: choice.kind === 'path' ? slugIn.value.trim() : '' }).then(function (r) {
        avail.className = 'ls-hint ' + (r.route.available ? '' : 'bad');
        avail.textContent = r.route.available ? 'Will be live at ' + r.route.url : r.route.message;
        var bl = r.issues.filter(function (x) { return x.level === 'blocker'; }), wn = r.issues.filter(function (x) { return x.level !== 'blocker'; });
        checks.innerHTML = '';
        var df = r.diff || {};
        checks.appendChild(h('p', { class: 'ls-hint', style: 'margin-bottom:8px', text: df.first ? 'First publication of this page.' : (df.added + df.removed + df.changed) || (df.sections || []).length ? [df.added ? df.added + ' block(s) added' : '', df.removed ? df.removed + ' removed' : '', df.changed ? df.changed + ' changed' : '', (df.sections || []).length ? 'updated: ' + df.sections.join(', ') : ''].filter(Boolean).join(' · ') + '.' : 'No changes since the live version (publishing makes a new version anyway, and refreshes app links from the catalog).' }));
        if (bl.length) checks.appendChild(h('div', { class: 'ls-issues' }, bl.map(function (x) { return h('div', { class: 'ls-issue blocker' }, [h('span', { class: 'ls-tag bad', text: 'Must fix' }), h('span', { class: 't', text: x.message }), x.block ? btn('Show', function () { dl.close(); select(x.block); }, 'sm') : null]); })));
        if (wn.length) checks.appendChild(h('details', { class: 'ls-acc', style: 'margin-top:8px' }, [h('summary', { text: wn.length + ' note(s) — publishing is allowed' }), h('div', { class: 'ls-issues' }, wn.map(function (x) { return h('div', { class: 'ls-issue warning' }, [h('span', { class: 't', text: x.message })]); }))]));
        if (!bl.length && !wn.length) checks.appendChild(h('p', { class: 'ls-hint', html: I('check') + ' ' }, 'All checks passed.'));
        state.ok = r.route.available; state.blockers = bl.length;
        pub.disabled = !(state.ok && !state.blockers);
      }, function (e) { avail.className = 'ls-hint bad'; avail.textContent = e.message; });
    }
    function go() {
      pub.disabled = true; pub.lastChild.textContent = 'Publishing…';
      flush().then(function () {
        return api('publish', { id: p.id, revision: E.rev, kind: choice.kind, slug: choice.kind === 'path' ? slugIn.value.trim() : '', summary: summary.value.trim(), idem: key });
      }).then(function (r) {
        WLS.B.pages = r.pages;
        if (r.page) { var keepDoc = E.doc; Object.assign(E.page, r.page); delete E.page.doc; E.doc = keepDoc; }
        E.page.publishedRevision = E.rev;
        renderTop();
        dl.body.innerHTML = ''; dl.foot.innerHTML = '';
        add(dl.body, h('div', { class: 'ls-done' }, [h('span', { class: 'big', html: I('check') }), h('h3', { text: 'Version ' + r.result.version + ' is live' }), h('a', { href: r.result.url, target: '_blank', rel: 'noopener', text: r.result.address || r.result.url }),
          WLS.B.local ? h('p', { class: 'ls-hint', text: 'Local copy: the live address will be ' + r.result.liveUrl }) : null]));
        add(dl.foot, [btn('Copy link', function () { WLS.copy(r.result.liveUrl); }, 'ghost', 'copy'), btn('Open page', function () { window.open(r.result.url, '_blank', 'noopener'); }, 'ghost', 'out'), btn('Done', function () { dl.close(); }, 'pri')]);
      }, function (e) {
        pub.lastChild.textContent = 'Publish now';
        if (e.status === 409) { toast('The draft changed while publishing. Review again.', true); key = WLS.idem(); recheck(); return; }
        fail(e); recheck();
      });
    }
  }

  /* ───────── preview ───────── */
  function buildPreview() {
    var el = E.els.prev; el.innerHTML = '';
    var bar = h('div', { class: 'ls-pane-h ls-prev-bar' });
    var dev = h('div', { class: 'ls-seg', role: 'group', 'aria-label': 'Preview width' });
    DEVICES.forEach(function (d) {
      var b = h('button', { type: 'button', 'aria-pressed': E.device === d[0] ? 'true' : 'false', text: d[1], title: d[0] + ' px' });
      b.addEventListener('click', function () { E.device = d[0]; Array.prototype.forEach.call(dev.children, function (c) { c.setAttribute('aria-pressed', c === b ? 'true' : 'false'); }); fit(); });
      dev.appendChild(b);
    });
    var modeSel = h('div', { class: 'ls-seg', role: 'group', 'aria-label': 'Preview mode' });
    [['select', 'Select', 'Click a block in the preview to edit it'], ['interact', 'Try it', 'Use the page like a visitor (links do not leave the editor)']].forEach(function (m) {
      var b = h('button', { type: 'button', 'aria-pressed': E.mode === m[0] ? 'true' : 'false', text: m[1], title: m[2] });
      b.addEventListener('click', function () { E.mode = m[0]; Array.prototype.forEach.call(modeSel.children, function (c) { c.setAttribute('aria-pressed', c === b ? 'true' : 'false'); }); post({ wl: 'mode', mode: E.mode }); msg.textContent = E.mode === 'select' ? 'Click any block to edit it' : 'Try the page — links stay here'; });
      modeSel.appendChild(b);
    });
    // Reduced motion: shows the page as low-end phones, data saver and reduced-motion visitors get it (still, no blur layers).
    var still = h('button', { type: 'button', class: 'ls-still', 'aria-pressed': E.lite ? 'true' : 'false', title: 'Preview with reduced motion — what low-end phones, data saver and reduced-motion visitors see', text: 'Still' });
    still.addEventListener('click', function () { E.lite = !E.lite; still.setAttribute('aria-pressed', E.lite ? 'true' : 'false'); post({ wl: 'lite', on: !!E.lite }); });
    add(bar, [dev, h('span', { style: 'flex:1' }), modeSel, h('div', { class: 'ls-seg', role: 'group', 'aria-label': 'Motion' }, still), ib('history', 'Reload preview', function () { E.frameReady = false; E.els.frame.src = WLS.frameUrl('frame', E.page.id) + '&t=' + Date.now(); })]);
    var stage = h('div', { class: 'ls-stage' });
    var phone = h('div', { class: 'ls-phone' });
    var frame = h('iframe', { title: 'Live preview of the page', src: WLS.frameUrl('frame', E.page.id) });
    var msg = h('div', { class: 'ls-stage-msg', text: 'Click any block to edit it' });
    phone.appendChild(frame); add(stage, [phone, msg]);
    add(el, [bar, stage]);
    E.els.frame = frame; E.els.phone = phone; E.els.stage = stage;
    setTimeout(fit, 0);
  }
  function fit() {
    if (!E || !E.els.stage) return;
    var st = E.els.stage, W = st.clientWidth, H = st.clientHeight;
    if (!W || !H) return;
    var D = E.device, pad = D >= 1000 ? 12 : 20, scale = Math.min(1, (W - 32) / (D + pad));
    var ih = Math.max(300, Math.floor((H - 32) / scale) - pad);
    E.els.phone.classList.toggle('desk', D >= 1000);
    E.els.frame.style.width = D + 'px'; E.els.frame.style.height = ih + 'px';
    E.els.phone.style.transform = 'translateX(-50%) scale(' + scale.toFixed(3) + ')';
  }

  /* ───────── global listeners (removed on cleanup) ───────── */
  function onMessage(e) {
    if (!E || e.origin !== location.origin || !E.els.frame || e.source !== E.els.frame.contentWindow) return;
    var m = e.data; if (!m || typeof m !== 'object') return;
    if (m.wl === 'ready') { E.frameReady = true; post({ wl: 'mode', mode: E.mode }); if (E.lite) post({ wl: 'lite', on: true }); if (E.sel) post({ wl: 'select', id: E.sel, noScroll: true }); if (E.seq !== 0) refreshPreview(); }
    else if (m.wl === 'picked' && typeof m.id === 'string') { E.itab = E.itab || 'content'; select(m.id, true); }
  }
  function onKey(e) {
    if (!E || !WLS.alive() || WLS.view !== 'editor') return;
    var tag = (e.target && e.target.tagName) || '', typing = /INPUT|TEXTAREA|SELECT/.test(tag) || (e.target && e.target.isContentEditable);
    var mod = e.ctrlKey || e.metaKey;
    if (mod && (e.key === 's' || e.key === 'S')) { e.preventDefault(); clearTimeout(E.saveT); save(); return; }
    if (typing || document.querySelector('dialog[open]')) return;
    if (mod && !e.shiftKey && (e.key === 'z' || e.key === 'Z')) { e.preventDefault(); undo(); }
    else if (mod && ((e.shiftKey && (e.key === 'z' || e.key === 'Z')) || e.key === 'y' || e.key === 'Y')) { e.preventDefault(); redo(); }
  }
  function onUnload(e) { if (E && E.seq !== E.savedSeq && WLS.alive()) { e.preventDefault(); e.returnValue = ''; return ''; } }
  var rzT = 0;
  function onResize() { clearTimeout(rzT); rzT = setTimeout(fit, 80); }
  window.addEventListener('message', onMessage);
  document.addEventListener('keydown', onKey);
  window.addEventListener('beforeunload', onUnload);
  window.addEventListener('resize', onResize);
  WLS.cleanups.push(function () {
    window.removeEventListener('message', onMessage); document.removeEventListener('keydown', onKey); window.removeEventListener('beforeunload', onUnload); window.removeEventListener('resize', onResize);
    if (E && E.seq !== E.savedSeq) { var pending = E; clearTimeout(pending.saveT); api('save', { id: pending.page.id, revision: pending.rev, doc: pending.doc }).catch(function () {}); }
    closeEditor();
  });

  WLS.start();
})();

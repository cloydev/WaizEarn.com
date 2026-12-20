/* Waiz Link Studio — public page behaviour (apps.waizearn.com and waizearn.com/<path>). 2026-11-15.
   The page is complete without this file: every choice is a real link and details/FAQ are native <details>. This adds
   the reveal fan, the picker sheet (list + carousel, search, filters), share + QR, the media player, copy, countdowns,
   collection carousels and best-effort stats. Motion is transform/opacity only and is skipped under .wl-lite.
   No dependencies. Network: the stats beacon (live pages only) and the QR encoder, loaded when someone opens Share. */
(function (w, d) {
  'use strict';
  var html = d.documentElement;
  if (w.WL && w.WL.ready) { w.WL.init(); return; }
  var me = d.currentScript;

  var T = {
    en: { close: 'Close', back: 'Back', open: 'Open', openTg: 'Open in Telegram', unavailable: 'Not available', all: 'All', allApps: 'All apps', list: 'List',
      carousel: 'Carousel', search: 'Search', clear: 'Clear search', none: 'No matches', of: 'of', showing: 'Showing {n} of {m}', showAll: 'Show all',
      showAllApps: 'Show all apps', details: 'Details', play: 'Play', copy: 'Copy', copied: 'Copied', copyFail: 'Could not copy. Press and hold the text instead.',
      download: 'Download', go: 'Go', share: 'Share this page', shareNative: 'Share via…', copyLink: 'Copy link', linkCopied: 'Link copied', qrSave: 'Save QR',
      qrFail: 'QR code unavailable right now.', top: 'Back to top', prev: 'Previous', next: 'Next', days: 'days', hrs: 'hrs', min: 'min', sec: 'sec', ends: 'Ends',
      more: 'More options', view: 'View', filter: 'Filter', link: 'Page link', preview: 'Links open on the live page.',
      tgGuideTitle: 'Open this page in your browser', tgGuideSub: 'Tap the real ⋯ at the top right of TikTok.',
      tgStepTwo: 'Then tap “Open in browser” in TikTok’s menu',
      tgStepThree: 'In your browser, tap the bot link again. If Telegram shows the bot profile, tap START BOT.',
      tgReport: 'Report', tgOpenBrowser: 'Open in browser', tgCopyLink: 'Copy link',
      tgGotIt: 'Got it — tap ⋯ now', tgCopyBot: 'Copy bot link', tgBotCopied: 'Telegram link copied. Paste it in your browser if needed.' },
    fil: { close: 'Isara', back: 'Bumalik', open: 'Buksan', openTg: 'Buksan sa Telegram', unavailable: 'Hindi available', all: 'Lahat', allApps: 'Lahat ng app', list: 'Listahan',
      carousel: 'Carousel', search: 'Maghanap', clear: 'I-clear', none: 'Walang tugma', of: 'sa', showing: '{n} sa {m} ang ipinapakita', showAll: 'Ipakita lahat',
      showAllApps: 'Ipakita lahat ng app', details: 'Detalye', play: 'I-play', copy: 'Kopyahin', copied: 'Nakopya na', copyFail: 'Hindi nakopya. Pindutin nang matagal ang text.',
      download: 'I-download', go: 'Pumunta', share: 'Ibahagi ang page', shareNative: 'Ibahagi sa…', copyLink: 'Kopyahin ang link', linkCopied: 'Nakopya ang link', qrSave: 'I-save ang QR',
      qrFail: 'Hindi available ang QR code ngayon.', top: 'Bumalik sa itaas', prev: 'Nakaraan', next: 'Susunod', days: 'araw', hrs: 'oras', min: 'min', sec: 'seg', ends: 'Matatapos',
      more: 'Iba pang opsyon', view: 'View', filter: 'Filter', link: 'Link ng page', preview: 'Bubukas ang mga link sa live na page.',
      tgGuideTitle: 'Buksan ang page sa browser mo', tgGuideSub: 'I-tap ang totoong ⋯ sa kanang itaas ng TikTok.',
      tgStepTwo: 'Pagkatapos, i-tap ang “Open in browser” sa menu ng TikTok',
      tgStepThree: 'Sa browser, i-tap ulit ang bot link. Kung Telegram profile ang lumabas, i-tap ang START BOT.',
      tgReport: 'Report', tgOpenBrowser: 'Open in browser', tgCopyLink: 'Copy link',
      tgGotIt: 'Sige — i-tap na ang ⋯', tgCopyBot: 'Kopyahin ang bot link', tgBotCopied: 'Nakopya ang Telegram link. I-paste ito sa browser kung kailangan.' }
  };
  var lang = /^fil/.test(html.lang || '') ? 'fil' : 'en';
  function t(k, n, m) { var s = T[lang][k] || T.en[k] || k; return s.replace('{n}', n).replace('{m}', m); }

  var P = {
    x: '<path d="M6 6l12 12M18 6 6 18"/>', back: '<path d="M15 5l-7 7 7 7"/>', next: '<path d="m9 5 7 7-7 7"/>',
    search: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>',
    tg: '<path d="M21.4 3.6 2.9 10.8c-.7.3-.7 1.3 0 1.5l4.6 1.6 1.8 5.7c.2.6 1 .8 1.5.3l2.7-2.5 4.7 3.5c.5.4 1.3.1 1.4-.6l3.1-15.6c.1-.7-.6-1.3-1.3-1.1Z"/><path d="m7.6 13.9 9.6-6.6-6.2 7.3"/>',
    out: '<path d="M14 5h5v5M19 5l-8.5 8.5M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>', play: '<path d="M8 5.5v13l11-6.5z" fill="currentColor" stroke="none"/>',
    copy: '<rect x="8.5" y="8.5" width="12" height="12" rx="2.5"/><path d="M15.5 8.5V6A2.5 2.5 0 0 0 13 3.5H6A2.5 2.5 0 0 0 3.5 6v7A2.5 2.5 0 0 0 6 15.5h2.5"/>',
    check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>', down: '<path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/>', jump: '<path d="M12 5v14M6 13l6 6 6-6"/>',
    share: '<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5"/><path d="M5 12v6.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V12"/>',
    link: '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/>',
    top: '<path d="M12 19V6M6 11l6-6 6 6"/>', grid: '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
    qr: '<rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><path d="M14 14h2v2h-2zM18 18h2v2h-2zM14 18h2M18 14h2"/>'
  };
  function ic(n) { return '<svg class="wl-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (P[n] || '') + '</svg>'; }

  function $(s, r) { return (r || d).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || d).querySelectorAll(s)); }
  function el(tag, cls, txt) { var e = d.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
  function img(src, cls, alt) { var i = d.createElement('img'); if (cls) i.className = cls; i.alt = alt || ''; i.decoding = 'async'; i.src = src; return i; }
  function label(node, icn, text) { node.innerHTML = (icn ? ic(icn) : '') + '<span></span>'; node.lastChild.textContent = text; return node; }
  function initial(s) { return ((s || '?').replace(/^\s+/, '').charAt(0) || '?').toUpperCase(); }
  function norm(s) { s = String(s || '').toLowerCase(); try { s = s.normalize('NFD').replace(/[̀-ͯ]/g, ''); } catch (e) {} return s.replace(/\s+/g, ' ').trim(); }
  function pj(s) { try { var v = JSON.parse(s || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; } }
  function focusQuiet(n) { if (!n) return; try { n.focus({ preventScroll: true }); } catch (e) { try { n.focus(); } catch (e2) {} } }
  function smooth() { return lite ? 'auto' : 'smooth'; }

  var app = null, mode = 'live', evUrl = '', page = 0, ver = 0, uid = 0;
  var lite = html.classList.contains('wl-lite');
  var isEd = html.classList.contains('wl-editor') || !!w.WL_EDITOR;
  var inTikTok = /tiktok|musical_ly|bytedancewebview|bytedance|aweme|trill/i.test((w.navigator && w.navigator.userAgent) || '');
  var edMode = 'interact', selId = '', hov = null;
  var tgApp = null;
  try { if (w.Telegram && w.Telegram.WebApp && w.Telegram.WebApp.initData) tgApp = w.Telegram.WebApp; } catch (e) {}

  /* ───────── stats (best effort, never blocks a tap) ───────── */
  function beacon(kind, block, item) {
    if (mode !== 'live' || !evUrl || !page) return;
    var body = 'p=' + page + '&v=' + ver + '&k=' + encodeURIComponent(kind) + '&b=' + encodeURIComponent(block || '') + '&i=' + encodeURIComponent(item || '');
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(evUrl, new Blob([body], { type: 'application/x-www-form-urlencoded' }))) return;
      if (w.fetch) w.fetch(evUrl, { method: 'POST', body: body, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'application/x-www-form-urlencoded' } }).catch(function () {});
    } catch (e) {}
  }
  function outKey(a) {
    var k = a.getAttribute('data-wl-out') || '', cw = a.closest('[data-wl-card]');
    if (k.indexOf('social-') === 0) return ['social', k.slice(7)];
    if (k === 'attribution') return ['footer', 'attribution'];
    if (k === 'cta') return [cw ? cw.getAttribute('data-wl-card') : '', 'cta'];
    var i = k.indexOf(':');
    return i > 0 ? [k.slice(0, i), k.slice(i + 1)] : [k, ''];
  }

  /* ───────── toast + clipboard ───────── */
  var toastEl = null, toastT = 0;
  function toast(msg, href, linkText) {
    if (!toastEl) { toastEl = el('div', 'wl-toast'); toastEl.setAttribute('role', 'status'); toastEl.setAttribute('aria-live', 'polite'); d.body.appendChild(toastEl); }
    toastEl.textContent = '';
    toastEl.appendChild(el('span', null, msg));
    toastEl.classList.toggle('has-link', !!href);
    // Editor only: a clearly labelled way to test the real destination in a new tab.
    if (href) { var a = el('a', null, linkText || 'Open ↗'); a.href = href; a.target = '_blank'; a.rel = 'noopener'; toastEl.appendChild(a); }
    toastEl.classList.add('is-on');
    clearTimeout(toastT);
    toastT = setTimeout(function () { toastEl.classList.remove('is-on'); }, href ? 5000 : 2300);
  }
  // Called straight from the tap so browsers allow it; resolves true only when the text really reached the clipboard.
  function copyText(text) {
    return new Promise(function (res) {
      function legacy() {
        var ta = el('textarea'), ok = false;
        ta.value = text; ta.setAttribute('readonly', ''); ta.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;font-size:16px';
        d.body.appendChild(ta); ta.select();
        try { ta.setSelectionRange(0, text.length); ok = d.execCommand('copy'); } catch (e) { ok = false; }
        d.body.removeChild(ta);
        res(!!ok);
      }
      try {
        if (navigator.clipboard && navigator.clipboard.writeText && w.isSecureContext) navigator.clipboard.writeText(text).then(function () { res(true); }, legacy);
        else legacy();
      } catch (e) { legacy(); }
    });
  }
  function selectNode(n) { if (!n || !w.getSelection) return; var r = d.createRange(); r.selectNodeContents(n); var s = w.getSelection(); s.removeAllRanges(); s.addRange(r); }

  /* ───────── outbound links (Telegram Mini App bridge) ───────── */
  function openOut(a, e) {
    if (!tgApp) return;
    var href = a.href || '';
    if (!/^https:\/\//.test(href) || a.hasAttribute('download')) return;
    e.preventDefault();
    try {
      if (/^https:\/\/t\.me\//.test(href) && tgApp.openTelegramLink) tgApp.openTelegramLink(href);
      else if (tgApp.openLink) tgApp.openLink(href);
      else w.location.href = href;
    } catch (err) { w.location.href = href; }
  }

  /* ───────── overlays: one at a time, focus kept inside, focus returned ───────── */
  var ov = null;
  function openOverlay(name, opener, cls) {
    closeOverlay(true); closeMenu(true);
    var root = el('div', 'wl-ov'), sheet = el('div', 'wl-sheet' + (cls ? ' ' + cls : ''));
    sheet.setAttribute('role', 'dialog'); sheet.setAttribute('aria-modal', 'true'); sheet.setAttribute('aria-label', name || ''); sheet.tabIndex = -1;
    var grab = el('div', 'wl-grab'); grab.setAttribute('aria-hidden', 'true');
    sheet.appendChild(grab); root.appendChild(sheet); d.body.appendChild(root);
    var st = { root: root, sheet: sheet, opener: opener, back: null, onResize: null };
    root.addEventListener('click', function (e) { if (e.target === root) closeOverlay(); });
    dragToClose(st);
    st.show = function () {
      html.classList.add('wl-lock');
      if (app) app.setAttribute('aria-hidden', 'true');
      var top = $('.wl-top'); if (top) top.setAttribute('aria-hidden', 'true');
      requestAnimationFrame(function () { requestAnimationFrame(function () { root.classList.add('is-on'); }); focusQuiet(sheet); });
    };
    ov = st;
    return st;
  }
  function closeOverlay(instant) {
    if (!ov) return;
    var st = ov; ov = null;
    stopMedia(st.sheet);
    html.classList.remove('wl-lock');
    if (app) app.removeAttribute('aria-hidden');
    var top = $('.wl-top'); if (top) top.removeAttribute('aria-hidden');
    st.root.classList.remove('is-on');
    var rm = function () { if (st.root.parentNode) st.root.parentNode.removeChild(st.root); };
    if (instant || lite) rm(); else setTimeout(rm, 360);
    if (!instant && st.opener && d.body.contains(st.opener)) focusQuiet(st.opener);
  }
  function dragToClose(st) {
    var s = st.sheet, y0 = 0, dy = 0, on = false;
    s.addEventListener('touchstart', function (e) {
      var tg = e.target;
      if (!tg.closest('.wl-grab,.wl-sh-head') || tg.closest('button,a,input')) return;
      on = true; dy = 0; y0 = e.touches[0].clientY; s.style.transition = 'none';
    }, { passive: true });
    s.addEventListener('touchmove', function (e) { if (!on) return; dy = Math.max(0, e.touches[0].clientY - y0); s.style.transform = 'translateY(' + dy + 'px)'; }, { passive: true });
    s.addEventListener('touchend', function () { if (!on) return; on = false; s.style.transition = ''; s.style.transform = ''; if (dy > 90) closeOverlay(); });
  }
  function iconBtn(icn, name, cls) { var b = el('button', 'wl-ib sm' + (cls ? ' ' + cls : '')); b.type = 'button'; b.setAttribute('aria-label', name); b.innerHTML = ic(icn); return b; }
  function fillHead(st, head, title, sub, onBack) {
    head.innerHTML = '';
    if (onBack) { var b = iconBtn('back', t('back'), 'wl-back'); b.addEventListener('click', onBack); head.appendChild(b); }
    var tx = el('div', 'wl-sh-tx'), h = el('h2', null, title), id = 'wl-sh-' + (++uid);
    h.id = id; tx.appendChild(h); if (sub) tx.appendChild(el('p', null, sub));
    head.appendChild(tx);
    var x = iconBtn('x', t('close')); x.addEventListener('click', function () { closeOverlay(); }); head.appendChild(x);
    st.sheet.setAttribute('aria-labelledby', id); st.sheet.removeAttribute('aria-label');
  }
  function simpleSheet(title, sub, opener, cls) {
    var st = openOverlay(title, opener, cls), head = el('div', 'wl-sh-head'), body = el('div', 'wl-sh-body');
    st.sheet.appendChild(head); st.sheet.appendChild(body);
    fillHead(st, head, title, sub, null);
    st.body = body;
    return st;
  }

  function isTelegramHref(href) {
    try {
      var host = new URL(href, w.location.href).hostname.toLowerCase().replace(/^www\./, '');
      return host === 't.me' || host === 'telegram.me' || host === 'telegram.dog';
    } catch (e) { return false; }
  }
  function showTikTokTelegramGuide(opener) {
    var st = simpleSheet(t('tgGuideTitle'), t('tgGuideSub'), opener, 'wl-sheet--tg-guide'), body = st.body;
    st.root.classList.add('wl-ov--tg-guide');
    var guide = el('div', 'wl-tg-guide');
    var arrow = el('div', 'wl-tg-real-arrow'); arrow.setAttribute('aria-hidden', 'true');
    arrow.innerHTML = '<svg viewBox="0 0 100 180" focusable="false"><path d="M20 176 C20 136 34 104 52 73 S73 31 82 10 M64 17 L83 7 87 29"/></svg>';
    st.sheet.appendChild(arrow);

    var second = el('section', 'wl-tg-step');
    second.appendChild(el('b', 'wl-tg-step-label', t('tgStepTwo')));
    var menu = el('div', 'wl-tg-menu-demo'); menu.setAttribute('aria-hidden', 'true');
    var report = el('div', 'wl-tg-menu-row'); report.innerHTML = '<span class="wl-tg-menu-icon">⚑</span><span>' + t('tgReport') + '</span>';
    var open = el('div', 'wl-tg-menu-row is-target'); open.innerHTML = '<span class="wl-tg-menu-icon">' + ic('out') + '</span><b>' + t('tgOpenBrowser') + '</b><span class="wl-tg-menu-check">✓</span>';
    var copy = el('div', 'wl-tg-menu-row'); copy.innerHTML = '<span class="wl-tg-menu-icon">' + ic('link') + '</span><span>' + t('tgCopyLink') + '</span>';
    menu.appendChild(report); menu.appendChild(open); menu.appendChild(copy); second.appendChild(menu); guide.appendChild(second);
    var next = el('div', 'wl-tg-guide-next'); next.appendChild(el('p', null, t('tgStepThree'))); guide.appendChild(next);
    var url = opener && opener.href ? opener.href : '';
    body.appendChild(guide);

    var actions = el('div', 'wl-tg-guide-actions'), done = el('button', 'wl-btn', t('tgGotIt'));
    done.type = 'button'; done.addEventListener('click', function () { closeOverlay(); }); actions.appendChild(done);
    if (url) {
      var copyBtn = el('button', 'wl-tg-copy'); copyBtn.type = 'button'; copyBtn.innerHTML = ic('copy') + '<span>' + t('tgCopyBot') + '</span>';
      copyBtn.addEventListener('click', function () { copyText(url).then(function (ok) { toast(ok ? t('tgBotCopied') : t('copyFail')); }); }); actions.appendChild(copyBtn);
    }
    body.appendChild(actions);
    st.show();
  }

  /* ───────── a card's choices (the server-rendered list is the single source) ───────── */
  function readChoices(cw) {
    var box = cw && $('.wl-choices', cw);
    if (!box) return null;
    var items = $$('li', box).map(function (li) {
      var a = $('a', li), g = function (k) { return li.getAttribute('data-' + k) || ''; };
      return { id: g('id'), name: g('name'), sub: g('sub'), tags: g('tags').split(' ').filter(Boolean), logo: g('logo'), portal: g('portal'), tall: g('tall'), kind: g('kind') || 'link',
        tg: g('tg') === '1', off: g('off') === '1', status: g('status'), href: a ? a.getAttribute('href') || '' : '', out: a ? a.getAttribute('data-wl-out') || '' : '',
        provider: g('provider'), src: g('src'), poster: g('poster'), caption: g('caption'), text: g('text'), det: $('.wl-det', li) };
    });
    return { title: box.getAttribute('data-title') || '', sub: box.getAttribute('data-sub') || '', carousel: box.getAttribute('data-carousel') === '1', view: box.getAttribute('data-view') || 'list',
      search: box.getAttribute('data-search') || 'auto', filters: pj(box.getAttribute('data-filters')), apps: box.getAttribute('data-noun') === 'apps', items: items };
  }
  function cueFor(it) {
    if (it.off) return ['', t('unavailable')];
    switch (it.kind) {
      case 'details': return ['info', t('details')];
      case 'media': return ['play', t('play')];
      case 'copy': return ['copy', t('copy')];
      case 'download': return ['down', t('download')];
      case 'jump': return ['jump', t('go')];
    }
    return it.tg ? ['tg', t('openTg')] : ['out', t('open')];
  }
  // A choice as a real control: links stay links (so long-press, new tab and the no-JS path all agree).
  function choiceNode(it, cls, cardId) {
    var k = it.kind, isA = !it.off && (k === 'link' || k === 'download' || k === 'jump');
    var n = el(it.off ? 'div' : isA ? 'a' : 'button', cls + (it.off ? ' is-off' : ''));
    if (isA) {
      n.setAttribute('href', it.href || '#');
      if (k === 'link') { n.rel = 'noopener'; if (it.out) n.setAttribute('data-wl-out', it.out); }
      else if (k === 'download') { n.setAttribute('download', ''); n.setAttribute('data-wl-dl', cardId + ':' + it.id); }
      else n.setAttribute('data-wl-jump', cardId);
    } else if (!it.off) { n.type = 'button'; n.setAttribute('data-wl-leaf', it.id); }
    else n.setAttribute('aria-disabled', 'true');
    return n;
  }

  /* ───────── reveal: the apps rise from behind the card ───────── */
  var MAXFAN = 12;
  function buildFan(cw, fan) {
    if (fan.getAttribute('data-built')) return;
    var ch = readChoices(cw);
    if (!ch) return;
    var cardId = cw.getAttribute('data-wl-card') || '', list = ch.items.filter(function (i) { return !i.off; });
    var over = list.length > MAXFAN, show = over ? list.slice(0, MAXFAN - 1) : list;
    fan.classList.toggle('is-grid', list.length > 3);
    show.forEach(function (it, i) {
      var a = choiceNode(it, 'wl-fan-i', cardId), lg = el('span', 'wl-fan-logo');
      a.style.setProperty('--d', i);
      if (it.logo) lg.appendChild(img(it.logo, '', ''));
      else if (it.tg) { lg.classList.add('is-tg'); lg.innerHTML = ic('tg'); }
      else lg.appendChild(el('b', 'wl-fan-ini', initial(it.name)));
      a.appendChild(lg); a.appendChild(el('span', 'wl-pill', it.name));
      if (it.sub) a.title = it.sub;
      fan.appendChild(a);
    });
    if (over) {
      var m = el('button', 'wl-fan-i'); m.type = 'button'; m.setAttribute('data-wl-act', 'picker'); m.style.setProperty('--d', show.length);
      m.appendChild(el('span', 'wl-fan-logo wl-fan-more', '+' + (list.length - show.length))); m.appendChild(el('span', 'wl-pill', t('showAll')));
      fan.appendChild(m);
    }
    fan.setAttribute('data-built', '1');
  }
  function layoutFan(fan) {
    if (fan.classList.contains('is-grid')) return;
    var kids = $$('.wl-fan-i', fan), n = kids.length, wd = fan.clientWidth || 320, sp = Math.max(78, Math.min(116, (wd - 92) / 2));
    var pos = n === 1 ? [[0, -4, 0]] : n === 2 ? [[-sp * 0.56, 2, -5], [sp * 0.56, 2, 5]] : [[-sp, 10, -8], [0, -8, 0], [sp, 10, 8]];
    kids.forEach(function (k, i) { var p = pos[i] || [0, 0, 0]; k.style.setProperty('--x', Math.round(p[0]) + 'px'); k.style.setProperty('--y', p[1] + 'px'); k.style.setProperty('--r', p[2] + 'deg'); });
  }
  function toggleFan(cw, btn, force) {
    var fan = cw && $('.wl-fan', cw);
    if (!fan) return;
    var open = force != null ? force : btn.getAttribute('aria-expanded') !== 'true';
    if (open) {
      var before = btn.getBoundingClientRect().top;
      fan.hidden = false;
      buildFan(cw, fan); layoutFan(fan);
      var delta = btn.getBoundingClientRect().top - before;
      // Keep the card under the finger: the apps appear above it, in the space the page scrolls into view.
      var s = Math.max(0, Math.min(delta, before - 70));
      if (s > 0) w.scrollBy(0, s);
      fan.setAttribute('data-comp', String(s));
      void fan.offsetWidth;
      fan.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true'); cw.setAttribute('data-open', '1');
      beacon('reveal', cw.getAttribute('data-wl-card'));
    } else {
      fan.classList.remove('is-open');
      btn.setAttribute('aria-expanded', 'false'); cw.removeAttribute('data-open');
      var done = function () {
        if (btn.getAttribute('aria-expanded') === 'true') return;
        var b0 = btn.getBoundingClientRect().top;
        fan.hidden = true;
        var moved = b0 - btn.getBoundingClientRect().top, y = Math.min(moved, w.pageYOffset || 0);
        if (y > 0) w.scrollBy(0, -y);
      };
      if (lite) done(); else setTimeout(done, 240);
    }
  }
  function initFans(root) {
    $$('.wl-cw[data-open] .wl-fan', root).forEach(function (fan) {
      var cw = fan.closest('.wl-cw');
      fan.classList.add('wl-noanim'); fan.hidden = false;
      buildFan(cw, fan); layoutFan(fan); fan.classList.add('is-open');
      requestAnimationFrame(function () { fan.classList.remove('wl-noanim'); });
    });
  }

  /* ───────── picker sheet ───────── */
  function openPicker(cw, opener, leafId, forceView) {
    var ch = readChoices(cw);
    if (!ch || !ch.items.length) return;
    var cardId = cw.getAttribute('data-wl-card') || '', items = ch.items;
    beacon('picker', cardId);
    var st = openOverlay(ch.title, opener, 'wl-sheet--pick'), sheet = st.sheet;
    var head = el('div', 'wl-sh-head'), tools = el('div', 'wl-sh-tools'), body = el('div', 'wl-sh-body');
    sheet.appendChild(head); sheet.appendChild(tools); sheet.appendChild(body);
    var q = '', tag = '', idx = 0, leaf = null, keep = 0;
    var canCar = ch.carousel && items.length > 1 && items.every(function (i) { return i.kind === 'link' && (i.tall || i.portal || i.logo); });
    // The admin's default view (All items unless set otherwise); the visitor can always switch.
    var view = canCar && (forceView || ch.view) === 'carousel' ? 'carousel' : 'list';
    var searchOn = ch.search === 'always' || (ch.search === 'auto' && items.length >= 8);

    function matches() {
      var nq = norm(q);
      return items.filter(function (it) {
        if (tag && it.tags.indexOf(tag) < 0) return false;
        return !nq || norm(it.name + ' ' + it.sub + ' ' + it.tags.join(' ')).indexOf(nq) >= 0;
      });
    }
    function setTools() {
      tools.innerHTML = '';
      tools.hidden = !!leaf;
      if (leaf) return;
      if (canCar) {
        var seg = el('div', 'wl-seg'); seg.setAttribute('role', 'group'); seg.setAttribute('aria-label', t('view'));
        [['list', ch.apps ? t('allApps') : t('list')], ['carousel', t('carousel')]].forEach(function (v) {
          var b = el('button', null, v[1]); b.type = 'button'; b.setAttribute('aria-pressed', view === v[0] ? 'true' : 'false');
          b.addEventListener('click', function () { if (view === v[0]) return; view = v[0]; beacon('view_change', cardId, view); render(); focusQuiet(b); });
          seg.appendChild(b);
        });
        tools.appendChild(seg);
      }
      if (view !== 'list') return;
      if (searchOn) {
        var s = el('label', 'wl-search'), inp = el('input');
        s.innerHTML = ic('search');
        inp.type = 'search'; inp.placeholder = t('search'); inp.value = q; inp.autocomplete = 'off'; inp.setAttribute('aria-label', t('search')); inp.setAttribute('enterkeyhint', 'search');
        inp.addEventListener('input', function () { q = inp.value; renderList(); });
        s.appendChild(inp); tools.appendChild(s);
      }
      if (ch.filters.length) {
        var chips = el('div', 'wl-chips'); chips.setAttribute('role', 'group'); chips.setAttribute('aria-label', t('filter'));
        [{ key: '', label: t('all') }].concat(ch.filters).forEach(function (f) {
          if (!f || typeof f.label !== 'string') return;
          var b = el('button', 'wl-chip', f.label); b.type = 'button'; b.setAttribute('aria-pressed', tag === f.key ? 'true' : 'false');
          b.addEventListener('click', function () { tag = f.key || ''; $$('.wl-chip', chips).forEach(function (c) { c.setAttribute('aria-pressed', c === b ? 'true' : 'false'); }); renderList(); });
          chips.appendChild(b);
        });
        tools.appendChild(chips);
      }
    }
    function row(it) {
      var r = choiceNode(it, 'wl-pick', cardId), art = el('span', 'wl-pick-art' + (it.tall ? '' : ' no-bg')), tx = el('span', 'wl-pick-t'), c = cueFor(it);
      if (it.tall) art.appendChild(img(it.tall, 'bg', ''));
      if (it.logo) art.appendChild(img(it.logo, 'lg', ''));
      else if (it.tg) { art.classList.add('is-tg'); art.innerHTML = ic('tg'); }
      else art.appendChild(el('span', 'wl-pick-ini', initial(it.name)));
      tx.appendChild(el('b', null, it.name));
      if (it.sub) tx.appendChild(el('small', null, it.sub));
      tx.appendChild(label(el('span', 'wl-open'), c[0], c[1]));
      r.appendChild(art); r.appendChild(tx);
      return r;
    }
    function renderList() {
      body.innerHTML = '';
      var list = matches(), filtered = !!(norm(q) || tag);
      var note = el('p', 'wl-count-note'); note.setAttribute('aria-live', 'polite');
      note.textContent = filtered ? t('showing', list.length, items.length) : '';
      body.appendChild(note);
      if (!list.length) {
        var em = el('div', 'wl-empty'), cb = el('button', 'wl-btn ghost', t('clear'));
        em.appendChild(el('p', null, t('none'))); cb.type = 'button';
        cb.addEventListener('click', function () { q = ''; tag = ''; setTools(); renderList(); });
        em.appendChild(cb); body.appendChild(em);
        return;
      }
      var wrap = el('div', 'wl-picks' + (list.length === 3 ? ' n3' : ''));
      list.forEach(function (it, i) { var r = row(it); r.style.setProperty('--d', i); wrap.appendChild(r); });
      body.appendChild(wrap);
    }
    function slide(it) {
      var a = choiceNode(it, 'wl-cv-card', cardId), art = el('span', 'wl-cv-art'), cap = el('span', 'wl-cv-cap'), c = cueFor(it);
      if (it.tall) art.appendChild(img(it.tall, 'bg', '')); else if (it.portal) art.appendChild(img(it.portal, 'bg wide', ''));
      if (it.logo) art.appendChild(img(it.logo, 'lg', ''));
      cap.appendChild(el('b', null, it.name));
      if (it.sub) cap.appendChild(el('small', null, it.sub));
      cap.appendChild(label(el('span', 'wl-btn'), c[0], c[1]));
      a.appendChild(art); a.appendChild(cap);
      return a;
    }
    function renderCarousel() {
      body.innerHTML = '';
      var tabs = el('div', 'wl-tabs'), cv = el('div', 'wl-cv'), track = el('div', 'wl-cv-track'), nav = el('div', 'wl-cv-nav');
      var prev = iconBtn('back', t('prev')), pos = el('span', 'wl-cv-pos'), next = iconBtn('next', t('next'));
      tabs.setAttribute('role', 'tablist'); tabs.setAttribute('aria-label', ch.title);
      pos.setAttribute('aria-live', 'polite');
      cv.appendChild(track); nav.appendChild(prev); nav.appendChild(pos); nav.appendChild(next);
      items.forEach(function (it, i) {
        var tb = el('button', 'wl-tab'), sl = el('div', 'wl-cv-slide');
        tb.type = 'button'; tb.setAttribute('role', 'tab'); tb.id = 'wl-tab-' + (++uid);
        if (it.logo) tb.appendChild(img(it.logo, '', ''));
        tb.appendChild(el('span', null, it.name));
        tb.addEventListener('click', function () { go(i); });
        tabs.appendChild(tb);
        sl.setAttribute('role', 'tabpanel'); sl.setAttribute('aria-labelledby', tb.id);
        sl.appendChild(slide(it));
        sl.addEventListener('click', function (e) { if (i !== idx) { e.preventDefault(); e.stopPropagation(); go(i); } }, true);
        track.appendChild(sl);
      });
      tabs.addEventListener('keydown', function (e) {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        e.preventDefault(); go(idx + (e.key === 'ArrowRight' ? 1 : -1)); focusQuiet($$('.wl-tab', tabs)[idx]);
      });
      prev.addEventListener('click', function () { go(idx - 1); });
      next.addEventListener('click', function () { go(idx + 1); });
      var all = label(el('button', 'wl-btn ghost wl-showall'), 'grid', ch.apps ? t('showAllApps') : t('showAll'));
      all.type = 'button';
      all.addEventListener('click', function () { view = 'list'; beacon('view_change', cardId, 'list'); render(); });
      body.appendChild(tabs); body.appendChild(cv); body.appendChild(nav); body.appendChild(all);
      var sx = 0, sy = 0, dx = 0, drag = false;
      track.addEventListener('touchstart', function (e) { var p = e.touches[0]; sx = p.clientX; sy = p.clientY; dx = 0; drag = true; track.style.transition = 'none'; }, { passive: true });
      track.addEventListener('touchmove', function (e) {
        if (!drag) return;
        var p = e.touches[0]; dx = p.clientX - sx;
        if (Math.abs(p.clientY - sy) > Math.abs(dx) + 6) { drag = false; track.style.transition = ''; place(0); return; }
        place(dx);
      }, { passive: true });
      track.addEventListener('touchend', function () { if (!drag) return; drag = false; track.style.transition = ''; if (Math.abs(dx) > 44) go(idx + (dx < 0 ? 1 : -1)); else place(0); });
      function place(extra) {
        var first = track.firstChild, sw = first ? first.offsetWidth : 0, gap = 12;
        track.style.transform = 'translate3d(' + Math.round((cv.clientWidth - sw) / 2 - idx * (sw + gap) + (extra || 0)) + 'px,0,0)';
      }
      function go(i) {
        idx = Math.max(0, Math.min(items.length - 1, i));
        place(0);
        pos.textContent = (idx + 1) + ' ' + t('of') + ' ' + items.length;
        prev.disabled = idx === 0; next.disabled = idx === items.length - 1;
        $$('.wl-tab', tabs).forEach(function (b, j) { b.setAttribute('aria-selected', j === idx ? 'true' : 'false'); b.tabIndex = j === idx ? 0 : -1; });
        $$('.wl-cv-slide', track).forEach(function (s, j) {
          s.classList.toggle('is-on', j === idx); s.setAttribute('aria-hidden', j === idx ? 'false' : 'true');
          $$('a,button', s).forEach(function (f) { f.tabIndex = j === idx ? 0 : -1; });
        });
      }
      go(idx);
      st.onResize = function () { place(0); };
    }
    function openLeaf(it) {
      keep = body.scrollTop; leaf = it;
      fillHead(st, head, it.name, it.sub, closeLeaf); setTools();
      body.innerHTML = '';
      var box = el('div', 'wl-leaf');
      if (it.kind === 'details' && it.det) { var det = it.det.cloneNode(true); det.className = 'wl-det wl-det-sheet'; box.appendChild(det); }
      if (it.kind === 'media') { box.appendChild(player({ provider: it.provider, src: it.src, poster: it.poster, title: it.name })); if (it.caption) box.appendChild(el('p', 'wl-mcap', it.caption)); }
      body.appendChild(box); body.scrollTop = 0;
      beacon(it.kind === 'media' ? 'media' : 'details', cardId, it.id);
      focusQuiet($('.wl-back', head));
    }
    function closeLeaf() { stopMedia(body); leaf = null; render(); body.scrollTop = keep; }
    function leafAction(it) {
      if (it.kind === 'copy') {
        copyText(it.text).then(function (ok) { toast(ok ? t('copied') : t('copyFail')); if (ok) beacon('copy', cardId, it.id); });
        return;
      }
      if (it.kind === 'details' || it.kind === 'media') openLeaf(it);
    }
    function render() {
      st.onResize = null;
      fillHead(st, head, ch.title, ch.sub, null); setTools();
      if (view === 'carousel') renderCarousel(); else renderList();
    }
    body.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('[data-wl-leaf]');
      if (!b || !body.contains(b)) return;
      e.preventDefault(); e.stopPropagation();
      var it = items.filter(function (i) { return i.id === b.getAttribute('data-wl-leaf'); })[0];
      if (it) leafAction(it);
    });
    st.back = function () { if (leaf) { closeLeaf(); return true; } return false; };
    render();
    st.show();
    if (leafId) { var it0 = items.filter(function (i) { return i.id === leafId; })[0]; if (it0) leafAction(it0); }
  }

  /* ───────── details, media, share, menu ───────── */
  function cardTitle(node) {
    var te = node && $('.wl-card-title', node);
    if (!te) return '';
    var f = te.firstChild;
    return (f && f.nodeType === 3 ? f.nodeValue : te.textContent).trim();
  }
  function openDetails(cw, btn) {
    var tpl = $('template.wl-tpl-det', cw);
    if (!tpl) return;
    beacon('details', cw.getAttribute('data-wl-card'));
    var st = simpleSheet(cardTitle(btn), '', btn), box = el('div', 'wl-det wl-det-sheet');
    box.appendChild(d.importNode(tpl.content, true));
    st.body.appendChild(box);
    st.show();
  }
  function player(m) {
    var box = el('div', 'wl-player');
    if (m.provider === 'image') { box.appendChild(img(m.src, '', m.title || '')); return box; }
    if (m.poster) box.appendChild(img(m.poster, 'wl-poster', ''));
    var b = el('button', 'wl-play'); b.type = 'button'; b.innerHTML = ic('play'); b.setAttribute('aria-label', t('play') + (m.title ? ': ' + m.title : ''));
    b.addEventListener('click', function () {
      var node;
      box.innerHTML = '';
      if (m.provider === 'youtube' || m.provider === 'vimeo') {
        node = d.createElement('iframe');
        node.src = m.src; node.title = m.title || 'Video';
        node.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen'); node.setAttribute('allowfullscreen', ''); node.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
      } else if (m.provider === 'audio') {
        if (m.poster) box.appendChild(img(m.poster, 'wl-poster', ''));
        node = d.createElement('audio'); node.controls = true; node.src = m.src;
      } else {
        node = d.createElement('video'); node.controls = true; node.setAttribute('playsinline', ''); node.src = m.src; if (m.poster) node.poster = m.poster;
      }
      box.appendChild(node);
      if (node.play) { var p = node.play(); if (p && p.catch) p.catch(function () {}); }
      focusQuiet(node);
    });
    box.appendChild(b);
    return box;
  }
  function stopMedia(root) {
    $$('iframe,video,audio', root).forEach(function (m) { try { if (m.pause) m.pause(); } catch (e) {} if (m.parentNode) m.parentNode.removeChild(m); });
  }
  function openMedia(src) {
    var g = function (k) { return src.getAttribute(k) || ''; };
    var cw = src.closest('[data-wl-card]'), fig = src.closest('.wl-media');
    var title = cw ? cardTitle(cw) : g('data-title'), poster = g('data-poster');
    if (!poster) { var pi = $('img', src); if (pi) poster = pi.currentSrc || pi.src; }
    var cta = g('data-cta') || g('data-link'), ctaLabel = g('data-cta-label') || g('data-link-label');
    beacon('media', cw ? cw.getAttribute('data-wl-card') : (fig ? fig.getAttribute('data-wl-block') : ''));
    var st = simpleSheet(title || t('play'), '', src, 'wl-sheet--media'), cap = g('data-caption');
    if (!cap && fig) { var fc = $('figcaption span', fig); if (fc) cap = fc.textContent; }
    st.body.appendChild(player({ provider: g('data-provider') || g('data-wl-media'), src: g('data-src'), poster: poster, title: title }));
    if (cap) st.body.appendChild(el('p', 'wl-mcap', cap));
    if (/^https:\/\//.test(cta)) {
      var a = label(el('a', 'wl-btn'), /^https:\/\/t\.me\//.test(cta) ? 'tg' : 'out', ctaLabel || t('open'));
      a.href = cta; a.rel = 'noopener'; a.setAttribute('data-wl-out', (cw ? cw.getAttribute('data-wl-card') : 'media') + ':cta');
      st.body.appendChild(a);
    }
    st.show();
  }
  function pageUrl() { return (app && app.getAttribute('data-url')) || w.location.href.split('#')[0]; }
  function nativeShare() {
    try { navigator.share({ title: (app && app.getAttribute('data-title')) || d.title, url: pageUrl() }).catch(function () {}); } catch (e) {}
  }
  var qrState = 0, qrWait = [];
  function loadQr(cb) {
    if (w.WLQR) { cb(true); return; }
    qrWait.push(cb);
    if (qrState) return;
    qrState = 1;
    var s = d.createElement('script'), base = me && me.src ? me.src : '';
    s.src = base ? base.replace(/wl\.js(?=[?#]|$)/, 'wl-qr.js') : 'wl-qr.js';
    s.async = true;
    var flush = function (ok) { qrState = ok ? 2 : 0; var q = qrWait; qrWait = []; q.forEach(function (f) { f(ok); }); };
    s.onload = function () { flush(!!w.WLQR); };
    s.onerror = function () { flush(false); };
    d.head.appendChild(s);
  }
  function openShare(opener) {
    var url = pageUrl(), qrOn = app && app.getAttribute('data-qr') === '1';
    beacon('share');
    var host = url.replace(/^https?:\/\//, '').replace(/\/$/, '');
    var st = simpleSheet(t('share'), host, opener, 'wl-sheet--share'), body = st.body, canvas = null;
    if (qrOn) {
      var box = el('div', 'wl-qr'), wait = el('span', 'wl-qr-x', '…');
      box.appendChild(wait); body.appendChild(box);
      loadQr(function (ok) {
        if (!ok || !w.WLQR) { wait.textContent = t('qrFail'); return; }
        try { canvas = w.WLQR.canvas(url, { scale: 8, margin: 4 }); canvas.setAttribute('role', 'img'); canvas.setAttribute('aria-label', 'QR code: ' + url); box.innerHTML = ''; box.appendChild(canvas); if (saveBtn) saveBtn.disabled = false; }
        catch (e) { wait.textContent = t('qrFail'); }
      });
    }
    var rowEl = el('div', 'wl-url'), inp = el('input'), cb = label(el('button', 'wl-btn'), 'copy', t('copy'));
    inp.readOnly = true; inp.value = url; inp.setAttribute('aria-label', t('link'));
    inp.addEventListener('focus', function () { inp.select(); });
    cb.type = 'button';
    cb.addEventListener('click', function () {
      copyText(url).then(function (ok) {
        if (ok) { label(cb, 'check', t('copied')); toast(t('linkCopied')); }
        else { focusQuiet(inp); inp.select(); toast(t('copyFail')); }
      });
    });
    rowEl.appendChild(inp); rowEl.appendChild(cb); body.appendChild(rowEl);
    var acts = el('div', 'wl-acts'), saveBtn = null;
    if (navigator.share) { var sb = label(el('button', 'wl-btn ghost'), 'share', t('shareNative')); sb.type = 'button'; sb.addEventListener('click', nativeShare); acts.appendChild(sb); }
    if (qrOn) {
      saveBtn = label(el('button', 'wl-btn ghost'), 'down', t('qrSave'));
      saveBtn.type = 'button'; saveBtn.disabled = !canvas;
      saveBtn.addEventListener('click', function () {
        if (!canvas) return;
        var a = el('a'); a.download = (host.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'waiz') + '-qr.png'; a.href = canvas.toDataURL('image/png');
        d.body.appendChild(a); a.click(); d.body.removeChild(a);
      });
      acts.appendChild(saveBtn);
    }
    if (acts.childNodes.length) { if (acts.childNodes.length === 1) acts.classList.add('one'); body.appendChild(acts); }
    st.show();
  }
  var menu = null;
  function openMenu(btn) {
    if (menu) { closeMenu(); return; }
    closeOverlay(true);
    var m = el('div', 'wl-menu'), r = btn.getBoundingClientRect();
    m.setAttribute('role', 'menu'); m.setAttribute('aria-label', t('more'));
    m.style.left = Math.max(8, Math.round(r.left)) + 'px'; m.style.top = Math.round(r.bottom + 8) + 'px';
    var add = function (icn, text, fn) {
      var b = label(el('button'), icn, text); b.type = 'button'; b.setAttribute('role', 'menuitem'); b.tabIndex = -1;
      b.addEventListener('click', function () { closeMenu(true); fn(); });
      m.appendChild(b);
    };
    if ($('[data-wl-share]')) add('share', t('share'), function () { openShare(btn); });
    add('link', t('copyLink'), function () { copyText(pageUrl()).then(function (ok) { toast(ok ? t('linkCopied') : t('copyFail')); }); });
    if (navigator.share) add('out', t('shareNative'), nativeShare);
    add('top', t('top'), function () { w.scrollTo({ top: 0, behavior: smooth() }); focusQuiet($('.wl-title')); });
    m.addEventListener('keydown', function (e) {
      var items = $$('button', m), i = items.indexOf(d.activeElement);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); focusQuiet(items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length]); }
      else if (e.key === 'Home' || e.key === 'End') { e.preventDefault(); focusQuiet(items[e.key === 'Home' ? 0 : items.length - 1]); }
      else if (e.key === 'Tab') closeMenu(true);
    });
    d.body.appendChild(m);
    menu = { el: m, btn: btn };
    btn.setAttribute('aria-expanded', 'true');
    focusQuiet(m.firstChild);
  }
  function closeMenu(noFocus) {
    if (!menu) return;
    var mm = menu; menu = null;
    if (mm.el.parentNode) mm.el.parentNode.removeChild(mm.el);
    mm.btn.setAttribute('aria-expanded', 'false');
    if (!noFocus) focusQuiet(mm.btn);
  }

  /* ───────── gallery viewer, signup form, video wallpaper ───────── */
  function openGallery(a) {
    var gal = a.closest('.wl-gal'), list = gal ? $$('[data-wl-gal]', gal) : [a], i = Math.max(0, list.indexOf(a));
    var title = gal && $('h3', gal) ? $('h3', gal).textContent : t('play');
    var st = simpleSheet(title, '', a, 'wl-sheet--media'), box = el('div', 'wl-viewer'), im = img('', '', ''), cap = el('p', 'wl-mcap');
    var nav = el('div', 'wl-viewer-nav'), prev = iconBtn('back', t('prev')), pos = el('span', 'wl-cv-pos'), next = iconBtn('next', t('next'));
    var show = function (n) {
      i = (n + list.length) % list.length;
      var it = list[i], inner = $('img', it);
      im.src = it.getAttribute('data-src') || ''; im.alt = inner ? inner.alt : '';
      cap.textContent = it.getAttribute('data-caption') || ''; cap.hidden = !cap.textContent;
      pos.textContent = (i + 1) + ' ' + t('of') + ' ' + list.length;
    };
    prev.addEventListener('click', function () { show(i - 1); }); next.addEventListener('click', function () { show(i + 1); });
    box.appendChild(im); add3(st.body, box, cap);
    if (list.length > 1) { nav.appendChild(prev); nav.appendChild(pos); nav.appendChild(next); st.body.appendChild(nav); }
    show(i); st.show();
    beacon('media', gal ? gal.getAttribute('data-wl-block') : '', 'img' + (i + 1));
  }
  function add3(p, a, b) { p.appendChild(a); p.appendChild(b); }
  d.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.matches || !f.matches('form[data-wl-signup]')) return;
    e.preventDefault();
    var msg = $('.wl-signup-msg', f), email = f.elements.email, consent = f.elements.consent, btn = $('button[type=submit]', f);
    var say = function (text, bad) { msg.textContent = text; msg.classList.toggle('bad', !!bad); };
    var val = String(email && email.value || '').trim();
    if (!/^[^\s@]{1,64}@[^\s@]{1,255}\.[^\s@]{2,}$/.test(val)) { say(lang === 'fil' ? 'Ilagay ang tamang email address.' : 'Enter a valid email address.', true); focusQuiet(email); return; }
    if (consent && !consent.checked) { say(lang === 'fil' ? 'Lagyan ng tsek ang pahintulot para magpatuloy.' : 'Tick the consent box to continue.', true); focusQuiet(consent); return; }
    // Editor and previews validate here and never send (prompt §6).
    if (mode !== 'live') { say(isEd ? 'Form preview — valid. Nothing was sent.' : 'Preview — nothing was sent.'); f.classList.add('is-done'); return; }
    btn.disabled = true; say('…');
    var fd = new FormData(f); fd.append('ajax', '1');
    fetch(f.action, { method: 'POST', body: fd, credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (r) {
      btn.disabled = false;
      if (r && r.ok) { say(msg.getAttribute('data-ok') || 'Thank you.'); f.classList.add('is-done'); }
      else say((r && r.message) || 'Please try again.', true);
    }, function () { btn.disabled = false; say(lang === 'fil' ? 'Walang koneksyon. Subukan ulit.' : 'No connection. Please try again.', true); });
  });
  function startVideo() {
    var v = $('.wl-bg-video');
    if (!v || v.getAttribute('data-on')) return;
    var reduced = false;
    try { reduced = !!(w.matchMedia && w.matchMedia('(prefers-reduced-motion: reduce)').matches); } catch (e) {}
    if (lite || reduced) return;
    v.setAttribute('data-on', '1'); v.muted = true; v.src = v.getAttribute('data-src') || '';
    v.addEventListener('playing', function () { v.classList.add('is-on'); });
    var p = v.play && v.play(); if (p && p.catch) p.catch(function () {});
  }

  /* ───────── copy, jump, carousels, countdowns ───────── */
  function doCopy(btn, cw) {
    copyText(btn.getAttribute('data-text') || '').then(function (ok) {
      if (ok) {
        toast(t('copied'));
        beacon('copy', cw ? cw.getAttribute('data-wl-card') : '');
        var l = $('.wl-cue-l', btn);
        if (l) { if (!btn._wlOld) btn._wlOld = l.textContent; l.textContent = t('copied'); clearTimeout(btn._wlT); btn._wlT = setTimeout(function () { l.textContent = btn._wlOld; }, 1600); }
      } else {
        var fb = cw && $('.wl-copy-fallback', cw);
        if (fb) { fb.classList.add('is-shown'); selectNode($('code', fb)); }
        toast(t('copyFail'));
      }
    });
  }
  function jump(href, from) {
    var id = String(href || '').replace(/^#/, ''), target = id ? d.getElementById(id) : null;
    if (!target) return;
    closeOverlay(true);
    beacon('jump', from || '', id.replace(/^wl-/, ''));
    target.scrollIntoView({ behavior: smooth(), block: 'start' });
    target.classList.remove('wl-flash'); void target.offsetWidth; target.classList.add('wl-flash');
    setTimeout(function () { target.classList.remove('wl-flash'); }, 1700);
    if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
    focusQuiet(target);
  }
  function carIndex(track) {
    var kids = track.children, sl = track.scrollLeft, best = 0, bd = 1e9;
    if (!kids.length) return 0;
    if (sl + track.clientWidth >= track.scrollWidth - 2 && sl > 0) return kids.length - 1;
    for (var i = 0; i < kids.length; i++) { var dd = Math.abs(kids[i].offsetLeft - kids[0].offsetLeft - sl); if (dd < bd) { bd = dd; best = i; } }
    return best;
  }
  function carStep(btn) {
    var car = btn.closest('[data-wl-carousel]'), track = car && $('.wl-car-track', car);
    if (!track || !track.children.length) return;
    var kids = track.children, i = Math.max(0, Math.min(kids.length - 1, carIndex(track) + Number(btn.getAttribute('data-wl-car'))));
    var x = kids[i].offsetLeft - kids[0].offsetLeft;
    if (track.scrollTo) track.scrollTo({ left: x, behavior: smooth() }); else track.scrollLeft = x;
  }
  function initCarousels(root) {
    $$('[data-wl-carousel]', root).forEach(function (car) {
      var track = $('.wl-car-track', car), pos = $('.wl-car-pos', car), raf = 0;
      if (!track || !pos) return;
      var upd = function () {
        raf = 0;
        var i = carIndex(track), n = track.children.length, p = $('[data-wl-car="-1"]', car), x = $('[data-wl-car="1"]', car);
        pos.textContent = (i + 1) + ' / ' + n;
        if (p) p.disabled = i === 0;
        if (x) x.disabled = i >= n - 1;
      };
      track.addEventListener('scroll', function () { if (!raf) raf = requestAnimationFrame(upd); }, { passive: true });
      upd();
    });
  }
  var cdT = 0;
  function unit(n, l) { return '<span class="u">' + (n < 10 ? '0' + n : n) + '<small>' + l + '</small></span>'; }
  function tick() {
    var now = Date.now() / 1000, running = 0;
    $$('.wl-count[data-wl-until]').forEach(function (c) {
      if (c.classList.contains('is-done')) return;
      var left = Math.floor(Number(c.getAttribute('data-wl-until')) - now), v = $('.wl-count-v', c);
      if (!v) return;
      if (left <= 0) {
        c.classList.add('is-done');
        var dn = $('.wl-count-done', c), at = $('.wl-count-at', c);
        v.textContent = dn ? dn.textContent : '';
        if (at) at.hidden = true;
        return;
      }
      running++;
      var dd = Math.floor(left / 86400), hh = Math.floor(left % 86400 / 3600), mm = Math.floor(left % 3600 / 60), ss = left % 60;
      v.innerHTML = (dd ? unit(dd, t('days')) : '') + unit(hh, t('hrs')) + unit(mm, t('min')) + unit(ss, t('sec'));
    });
    if (!running) { clearInterval(cdT); cdT = 0; }
  }
  function initCounts(root) {
    var list = $$('.wl-count[data-wl-until]:not(.is-done)', root);
    list.forEach(function (c) {
      var v = $('.wl-count-v', c), tm = v && $('time', v);
      if (tm && !$('.wl-count-at', c)) { var at = el('p', 'wl-count-at', t('ends') + ' ' + tm.textContent); v.parentNode.insertBefore(at, v.nextSibling); }
    });
    clearInterval(cdT); cdT = 0;
    if (list.length) { tick(); if (list.length) cdT = setInterval(tick, 1000); }
  }

  /* ───────── motion only where it can be seen ───────── */
  var io = null, heroIo = null;
  function observe(root) {
    if (io) io.disconnect();
    if (heroIo) heroIo.disconnect();
    var cards = [];
    $$('.wl-card.e-shimmer,.wl-card.e-pulse,.wl-portal-img', root).forEach(function (x) { var c = x.closest('.wl-card'); if (c && cards.indexOf(c) < 0) cards.push(c); });
    var hero = $('.wl-hdr', root);
    if (!('IntersectionObserver' in w)) { cards.forEach(function (c) { c.classList.add('wl-in'); }); return; }
    io = new IntersectionObserver(function (es) { es.forEach(function (en) { en.target.classList.toggle('wl-in', en.isIntersecting); }); }, { rootMargin: '60px 0px' });
    cards.forEach(function (c) { io.observe(c); });
    if (hero) { heroIo = new IntersectionObserver(function (es) { hero.classList.toggle('is-off', !es[0].isIntersecting); }); heroIo.observe(hero); }
  }

  /* ───────── editor preview bridge (dashboard iframe only) ───────── */
  function post(msg) { try { if (w.parent && w.parent !== w) w.parent.postMessage(msg, w.location.origin); } catch (e) {} }
  function selectBlock(id, notify, noScroll) {
    selId = id && /^[a-z][a-z0-9_-]{1,40}$/.test(id) ? id : '';
    $$('.wl-sel').forEach(function (x) { x.classList.remove('wl-sel'); });
    if (!selId) return;
    var b = $('[data-wl-block="' + selId + '"]');
    if (b) {
      b.classList.add('wl-sel');
      if (!noScroll) { var r = b.getBoundingClientRect(); if (r.top < 64 || r.bottom > w.innerHeight - 16) b.scrollIntoView({ block: 'center', behavior: smooth() }); }
    }
    if (notify) post({ wl: 'picked', id: selId });
  }
  function swapDoc(text) {
    var doc;
    try { doc = new DOMParser().parseFromString(text, 'text/html'); } catch (e) { return; }
    var mine = $('head style'), theirs = doc.querySelector('head style');
    if (mine && theirs && mine.textContent !== theirs.textContent) mine.textContent = theirs.textContent;
    var sheet = $('link[rel="stylesheet"]'), sheet2 = doc.querySelector('link[rel="stylesheet"]');
    if (sheet && sheet2 && sheet.getAttribute('href') !== sheet2.getAttribute('href')) sheet.setAttribute('href', sheet2.getAttribute('href'));
    closeOverlay(true); closeMenu(true);
    var y = w.pageYOffset;
    d.body.className = doc.body.className;
    html.lang = doc.documentElement.lang || html.lang;
    lang = /^fil/.test(html.lang) ? 'fil' : 'en';
    ['.wl-bg', '.wl-top'].forEach(function (s) { var a = $(s), b = doc.querySelector(s); if (a && b) a.innerHTML = b.innerHTML; });
    var main2 = doc.getElementById('wl-app');
    if (app && main2) {
      Array.prototype.slice.call(main2.attributes).forEach(function (at) { if (at.name.indexOf('data-') === 0) app.setAttribute(at.name, at.value); });
      app.innerHTML = main2.innerHTML;
    }
    html.classList.add('wl-swapped');
    init();
    w.scrollTo(0, y);
    if (selId) selectBlock(selId, false, true);
  }
  function edMessage(e) {
    if (e.origin !== w.location.origin || e.source !== w.parent) return;
    var m = e.data;
    if (!m || typeof m !== 'object' || !m.wl) return;
    if (m.wl === 'mode') { edMode = m.mode === 'select' ? 'select' : 'interact'; html.classList.toggle('wl-select', edMode === 'select'); if (hov) { hov.classList.remove('wl-hov'); hov = null; } }
    else if (m.wl === 'swap' && typeof m.html === 'string') swapDoc(m.html);
    else if (m.wl === 'select') selectBlock(String(m.id || ''), false, !!m.noScroll);
    else if (m.wl === 'state') previewState(String(m.id || ''), String(m.state || ''));
    else if (m.wl === 'lite') { lite = !!m.on; html.classList.toggle('wl-lite', lite); }
  }
  /** Editor preview states for a card (Closed / Expanded / Modal / Carousel). Never saved; visitors are unaffected. */
  function previewState(id, state) {
    if (!/^[a-z][a-z0-9_-]{1,40}$/.test(id)) return;
    var cw = $('[data-wl-card="' + id + '"]'), btn = cw && $('[data-wl-act]', cw);
    if (!cw || !btn) return;
    closeOverlay(true);
    var fanBtn = $('[data-wl-act="reveal"]', cw);
    if (fanBtn) toggleFan(cw, fanBtn, state === 'expanded');
    if (state === 'modal' || state === 'carousel') openPicker(cw, btn, null, state === 'carousel' ? 'carousel' : 'list');
    else cw.scrollIntoView({ block: 'center', behavior: smooth() });
  }

  /* ───────── one delegated listener for everything ───────── */
  d.addEventListener('click', function (e) {
    var tg = e.target, x;
    if (!tg || !tg.closest) return;
    if (menu && !tg.closest('.wl-menu') && !tg.closest('[data-wl-menu]')) closeMenu(true);
    if (isEd && edMode === 'select' && !tg.closest('.wl-ov,.wl-menu')) {
      e.preventDefault(); e.stopPropagation();
      x = tg.closest('[data-wl-block]');
      if (x) selectBlock(x.getAttribute('data-wl-block'), true, true);
      return;
    }
    if ((x = tg.closest('[data-wl-menu]'))) { e.preventDefault(); openMenu(x); return; }
    if ((x = tg.closest('[data-wl-share]'))) { e.preventDefault(); openShare(x); return; }
    if ((x = tg.closest('[data-wl-car]'))) { carStep(x); return; }
    if ((x = tg.closest('[data-wl-jump]'))) { e.preventDefault(); jump(x.getAttribute('href'), x.getAttribute('data-wl-jump')); return; }
    if ((x = tg.closest('[data-wl-leaf]')) && !tg.closest('.wl-ov')) { var lc = x.closest('.wl-cw'); if (lc) openPicker(lc, x, x.getAttribute('data-wl-leaf')); return; }
    if ((x = tg.closest('[data-wl-media]'))) { e.preventDefault(); openMedia(x); return; }
    if ((x = tg.closest('[data-wl-act]'))) {
      var act = x.getAttribute('data-wl-act'), cw = x.closest('.wl-cw'), id = cw ? cw.getAttribute('data-wl-card') : '';
      if (act === 'reveal') { e.preventDefault(); toggleFan(cw, x); return; }
      if (act === 'picker') { e.preventDefault(); openPicker(cw, x); return; }
      if (act === 'details') { e.preventDefault(); openDetails(cw, x); return; }
      if (act === 'media') { e.preventDefault(); openMedia(x); return; }
      if (act === 'copy') { e.preventDefault(); doCopy(x, cw); return; }
      if (act === 'jump') { e.preventDefault(); jump(x.getAttribute('href'), id); return; }
      if (act === 'download') { if (isEd) { e.preventDefault(); toast(t('preview')); return; } beacon('download', id); return; }
    }
    if ((x = tg.closest('a[data-wl-dl]'))) { if (isEd) { e.preventDefault(); toast(t('preview')); return; } var dk = x.getAttribute('data-wl-dl').split(':'); beacon('download', dk[0], dk[1] || ''); return; }
    if ((x = tg.closest('[data-wl-gal]'))) { e.preventDefault(); openGallery(x); return; }
    if ((x = tg.closest('a[data-wl-out]'))) {
      if (isEd) { e.preventDefault(); toast(t('preview'), x.href, 'Test destination ↗'); return; }
      var k = outKey(x);
      beacon('click', k[0], k[1]);
      // Keep the link page loaded in TikTok so its native “Open in browser” menu opens apps.waizearn.com.
      if (inTikTok && isTelegramHref(x.href)) { e.preventDefault(); showTikTokTelegramGuide(x); return; }
      openOut(x, e);
    }
  });
  d.addEventListener('toggle', function (e) {
    var det = e.target;
    if (!det || !det.open || !det.classList) return;
    if (det.classList.contains('wl-det-wrap')) beacon('details', det.getAttribute('data-wl-card'));
    else if (det.classList.contains('wl-faq-i')) { var f = det.closest('[data-wl-block]'); beacon('details', f ? f.getAttribute('data-wl-block') : '', 'faq'); }
  }, true);
  d.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' || e.key === 'Esc') {
      if (menu) { closeMenu(); return; }
      if (ov) { if (ov.back && ov.back()) return; closeOverlay(); return; }
      var open = d.activeElement && d.activeElement.closest ? d.activeElement.closest('.wl-cw[data-open]') : null;
      if (open) { var rb = $('[data-wl-act="reveal"]', open); if (rb) { toggleFan(open, rb, false); focusQuiet(rb); } }
      return;
    }
    if (e.key === 'Tab' && ov) {
      var f = $$('a[href],button:not([disabled]),input,select,textarea,iframe,video,audio,[tabindex]:not([tabindex="-1"])', ov.sheet).filter(function (n) { return n.offsetWidth || n.offsetHeight || n === d.activeElement; });
      if (!f.length) { e.preventDefault(); return; }
      var first = f[0], last = f[f.length - 1], inside = ov.sheet.contains(d.activeElement);
      if (e.shiftKey && (!inside || d.activeElement === first || d.activeElement === ov.sheet)) { e.preventDefault(); focusQuiet(last); }
      else if (!e.shiftKey && (!inside || d.activeElement === last)) { e.preventDefault(); focusQuiet(first); }
    }
  });
  var rz = 0;
  w.addEventListener('resize', function () {
    if (rz) return;
    rz = requestAnimationFrame(function () {
      rz = 0;
      if (ov && ov.onResize) ov.onResize();
      $$('.wl-fan.is-open').forEach(layoutFan);
    });
  });
  d.addEventListener('visibilitychange', function () { html.classList.toggle('wl-paused', !!d.hidden); });

  function init() {
    app = d.getElementById('wl-app');
    if (!app) return;
    mode = app.getAttribute('data-mode') || 'live';
    evUrl = app.getAttribute('data-e') || '';
    page = Number(app.getAttribute('data-page')) || 0;
    ver = Number(app.getAttribute('data-version')) || 0;
    lite = html.classList.contains('wl-lite');
    initCarousels(app); initFans(app); initCounts(app); observe(d); startVideo();
  }

  w.WL = { ready: true, init: init, select: selectBlock, swap: swapDoc, toast: toast, copy: copyText };
  init();
  if (isEd) {
    w.addEventListener('message', edMessage);
    d.addEventListener('mouseover', function (e) {
      if (edMode !== 'select') return;
      var b = e.target.closest ? e.target.closest('[data-wl-block]') : null;
      if (b === hov) return;
      if (hov) hov.classList.remove('wl-hov');
      hov = b;
      if (b) b.classList.add('wl-hov');
    });
    post({ wl: 'ready' });
  } else if (mode === 'live') {
    setTimeout(function () { beacon('view'); }, 400);
  }
})(window, document);

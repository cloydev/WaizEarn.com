/* Promote your link (owner, 2026-11-29) — the explanation behind the "Promote your link" button in the invite screen of
   Learnify, Hearnify and Pald Earn. Players learn that the Waiz Earn team posts their referral link or app in our Telegram
   communities: their images, a title and a button that opens their link, at US$ promo_post_usd per post (one post per
   community). One button opens the request form in Waiz Promoters (@waizearnpromoters_bot, startapp=promote), where the
   support team answers.

   English and Tagalog. A player from the Philippines (data-country="PH", or the app language Filipino/Tagalog) reads
   Tagalog first; the switch at the top changes it, and the choice is kept on the phone.

   Markup (each app places it):  <button type="button" data-waiz-promote="learnify|hearnify|paldearn" data-country="PH"></button>
   This script fills the button (icon, title, one line, arrow) and opens the sheet on tap — also for buttons an app draws
   later. Price and communities come from promoters/api/?r=promo/offer (kept 12 h on the phone; US$2 and the five
   communities until it answers). Every class starts with wpo-; colours follow data-app. */
(function () {
  'use strict';
  if (window.WaizPromote) return;
  const script = document.currentScript;
  const API = new URL('../promoters/api/?r=promo/offer', (script && script.src) || location.href).href;
  const KEY = 'wpo_offer_v1', KEY_LANG = 'wpo_lang', TTL = 12 * 3600 * 1000;
  const FALLBACK = {
    price_usd: 2, bot: 'waizearnpromoters_bot', max_images: 3,
    communities: [
      { key: 'waizearn', name: 'Waiz Earn Updates', handle: '@waizearn', url: 'https://t.me/waizearn', kind: 'channel' },
      { key: 'slumberloot', name: 'SlumberLoot', handle: '@SlumberLoot', url: 'https://t.me/SlumberLoot', kind: 'channel' },
      { key: 'waizearnchat', name: 'WaizEarn Chat', handle: '@waizearnchat', url: 'https://t.me/waizearnchat', kind: 'group' },
      { key: 'paldearn', name: 'Pald Earn', handle: '@PaldEarn', url: 'https://t.me/PaldEarn', kind: 'channel' },
      { key: 'slumberlootchat', name: 'SlumberLoot Chat', handle: '@slumberlootchat', url: 'https://t.me/slumberlootchat', kind: 'group' },
    ],
  };

  const W = {
    en: {
      entry_t: 'Promote your link', entry_s: 'Your referral link or app in our {n} communities · from {p}/post',
      title: 'Promote your link', sub: 'Referral link or app · Telegram communities',
      lead: 'Have a referral link or an app? We post it in our Telegram communities — with your images, a title and a button that opens your link.',
      per_post: 'per post', per_post_s: 'One post in each community you choose. Our support team confirms the total.',
      how: 'How it works',
      s1: 'Send your request in Waiz Promoters — your link, a title, a short description, the button text and up to {m} images.',
      s2: 'Our support team checks it and messages you on Telegram with the total and how to pay.',
      s3: 'We post it in the communities you chose. People tap your button and open your link.',
      ex_h: 'Example', ex: 'A Melolo referral link in all {n} communities = {n} posts × {p} = {t}',
      where: 'Our communities', channel: 'Channel', group: 'Group',
      note: 'Every post is checked first. Misleading or unsafe offers are declined.',
      cta: 'Send a request', cta_s: 'Opens Waiz Promoters in Telegram', close: 'Close', lang: 'Language',
    },
    tl: {
      entry_t: 'I-promote ang link mo', entry_s: 'Referral link o app mo sa {n} community namin · mula {p}/post',
      title: 'I-promote ang link mo', sub: 'Referral link o app · mga Telegram community',
      lead: 'May referral link o app ka ba? Ipo-post namin ito sa mga Telegram community namin — kasama ang mga larawan mo, title at button na magbubukas ng link mo.',
      per_post: 'kada post', per_post_s: 'Isang post sa bawat community na pipiliin mo. Kukumpirmahin ng support team ang kabuuang bayad.',
      how: 'Paano ito gumagana',
      s1: 'Magpadala ng request sa Waiz Promoters — ang link mo, title, maikling description, text ng button at hanggang {m} larawan.',
      s2: 'Susuriin ito ng aming support team at ime-message ka sa Telegram kung magkano ang kabuuan at paano magbayad.',
      s3: 'Ipo-post namin ito sa mga community na pinili mo. Pipindutin ng mga tao ang button mo at bubukas ang link mo.',
      ex_h: 'Halimbawa', ex: 'Melolo referral link sa {n} community = {n} post × {p} = {t}',
      where: 'Mga community namin', channel: 'Channel', group: 'Group',
      note: 'Sinusuri muna ang bawat post. Hindi tinatanggap ang mapanlinlang o delikadong alok.',
      cta: 'Magpadala ng request', cta_s: 'Bubuksan ang Waiz Promoters sa Telegram', close: 'Isara', lang: 'Wika',
    },
  };
  const ICON = {
    mega: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/></svg>',
    chev: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>',
    close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    tg: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.4 4.3 18.3 19c-.2 1-.9 1.3-1.8.8l-4.7-3.5-2.3 2.2c-.3.3-.5.5-1 .5l.3-4.8 8.7-7.9c.4-.3-.1-.5-.6-.2L6.2 13 1.6 11.6c-1-.3-1-1 .2-1.5L20.1 3c.9-.3 1.6.2 1.3 1.3Z"/></svg>',
    shield: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4.5 6v6c0 4.2 3.2 7.7 7.5 9 4.3-1.3 7.5-4.8 7.5-9V6z"/><path d="m9 12 2 2 4-4"/></svg>',
    people: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="8" r="3.5"/><path d="M20 20v-1.5a3.5 3.5 0 0 0-2.6-3.4M15.5 4.6a3.5 3.5 0 0 1 0 6.8"/></svg>',
  };
  /* Windows has no flag emoji (a flag shows as two letters), so the two flags are drawn — as in the Chat sheet. */
  const FLAG = {
    tl: '<svg viewBox="0 0 30 20" aria-hidden="true"><path fill="#0038a8" d="M0 0h30v10H0z"/><path fill="#ce1126" d="M0 10h30v10H0z"/><path fill="#fff" d="M0 0l17.3 10L0 20z"/><circle cx="6" cy="10" r="2.2" fill="#fcd116"/></svg>',
    en: '<svg viewBox="0 0 60 30" aria-hidden="true" preserveAspectRatio="none"><path fill="#012169" d="M0 0h60v30H0z"/><path stroke="#fff" stroke-width="6" d="M0 0l60 30M60 0L0 30"/><path stroke="#c8102e" stroke-width="4" d="M0 0l60 30M60 0L0 30"/><path stroke="#fff" stroke-width="10" d="M30 0v30M0 15h60"/><path stroke="#c8102e" stroke-width="6" d="M30 0v30M0 15h60"/></svg>',
  };

  let offer = null, fetching = null, dlg = null, lang = 'en', app = 'learnify', backWasShown = false;

  const tg = () => (window.Telegram && window.Telegram.WebApp) || null;
  function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function t(k, v) { let s = (W[lang] && W[lang][k]) || W.en[k] || k; if (v) for (const x in v) s = s.split('{' + x + '}').join(String(v[x])); return s; }
  function haptic(k) { try { const w = tg(); if (w && w.HapticFeedback) w.HapticFeedback.impactOccurred(k || 'light'); } catch {} }
  function usd(v) { v = Number(v) || 0; return 'US$' + (Math.round(v * 100) % 100 ? v.toFixed(2) : String(Math.round(v))); }

  /* ---------------------------------------------------------------- the offer */
  function clean(o) {
    if (!o || typeof o !== 'object') return null;
    const list = (Array.isArray(o.communities) ? o.communities : []).filter(c => c && /^https:\/\/t\.me\/[A-Za-z0-9_]{4,32}$/.test(String(c.url || '')))
      .map(c => ({ key: String(c.key || ''), name: String(c.name || ''), handle: String(c.handle || ''), url: String(c.url), kind: c.kind === 'group' ? 'group' : 'channel' }));
    const price = Number(o.price_usd);
    return { price_usd: isFinite(price) && price >= 0 ? price : FALLBACK.price_usd, communities: list.length ? list : FALLBACK.communities,
      bot: /^[A-Za-z0-9_]{5,32}$/.test(String(o.bot || '')) ? String(o.bot) : FALLBACK.bot, max_images: Number(o.max_images) > 0 ? Number(o.max_images) : FALLBACK.max_images };
  }
  function cached() {
    try { const c = JSON.parse(localStorage.getItem(KEY) || 'null'); if (c && c.data) return { fresh: Date.now() - Number(c.at || 0) < TTL, data: clean(c.data) }; } catch {}
    return null;
  }
  function current() { return offer || (cached() || {}).data || FALLBACK; }
  function load() {
    const c = cached();
    if (c && c.data) offer = c.data;
    if ((c && c.fresh) || fetching) return fetching || Promise.resolve(current());
    fetching = fetch(API, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
      .then(r => r.json()).then(j => {
        const d = j && j.ok ? clean(j.data) : null;
        if (d) { offer = d; try { localStorage.setItem(KEY, JSON.stringify({ at: Date.now(), data: d })); } catch {} }
        return current();
      }).catch(() => current()).then(d => { fetching = null; paintEntries(); if (dlg && dlg.open) paint(); return d; });
    return fetching;
  }

  /* ---------------------------------------------------------------- language */
  function pickLang(btn) {
    try { const saved = localStorage.getItem(KEY_LANG); if (saved === 'en' || saved === 'tl') return saved; } catch {}
    const country = String((btn && btn.getAttribute('data-country')) || '').toUpperCase();
    const l = String((btn && btn.getAttribute('data-lang')) || document.documentElement.lang || '').toLowerCase();
    return country === 'PH' || /^(fil|tl|tagalog|filipino)/.test(l) ? 'tl' : 'en';
  }

  /* ---------------------------------------------------------------- the button in each invite screen */
  function fill(btn) {
    const o = current(), l = pickLang(btn);
    const words = W[l] || W.en;
    btn.setAttribute('data-wpo-ready', '');
    btn.setAttribute('data-no-i18n', '');
    if (btn.tagName === 'BUTTON' && !btn.getAttribute('type')) btn.type = 'button';
    btn.classList.add('wpo-entry');
    btn.textContent = '';
    const ic = el('span', 'wpo-eic'); ic.innerHTML = ICON.mega;
    const tx = el('span', 'wpo-etx');
    tx.append(el('b', '', words.entry_t), el('small', '', words.entry_s.split('{n}').join(String(o.communities.length)).split('{p}').join(usd(o.price_usd))));
    const go = el('span', 'wpo-ego'); go.innerHTML = ICON.chev;
    btn.append(ic, tx, go);
    btn.setAttribute('aria-label', words.entry_t);
  }
  function paintEntries() { document.querySelectorAll('[data-waiz-promote]').forEach(fill); }

  /* ---------------------------------------------------------------- the sheet */
  function build() {
    dlg = document.createElement('dialog');
    dlg.className = 'wpo';
    dlg.setAttribute('data-no-i18n', '');
    dlg.setAttribute('aria-labelledby', 'wpoTitle');
    const sheet = el('div', 'wpo-sheet');
    sheet.append(el('i', 'wpo-grab'), el('div', 'wpo-head'), el('div', 'wpo-body'), el('div', 'wpo-foot'));
    dlg.appendChild(sheet);
    dlg.addEventListener('click', e => { if (e.target === dlg) close(); });   // the dimmed area
    dlg.addEventListener('cancel', e => { e.preventDefault(); close(); });
    document.body.appendChild(dlg);
  }
  function langSwitch() {
    const seg = el('div', 'wpo-lang'); seg.setAttribute('role', 'group'); seg.setAttribute('aria-label', t('lang'));
    [['tl', 'TL'], ['en', 'EN']].forEach(([k, label]) => {
      const b = el('button', 'wpo-lb' + (lang === k ? ' on' : '')); b.type = 'button';
      b.setAttribute('aria-pressed', lang === k ? 'true' : 'false');
      b.setAttribute('aria-label', k === 'tl' ? 'Tagalog' : 'English');
      const f = el('span', 'wpo-flag'); f.innerHTML = FLAG[k];
      b.append(f, el('span', '', label));
      b.addEventListener('click', () => { if (lang === k) return; lang = k; try { localStorage.setItem(KEY_LANG, k); } catch {} haptic('light'); paint(); paintEntries(); });
      seg.appendChild(b);
    });
    return seg;
  }
  function paint() {
    if (!dlg) return;
    const o = current(), n = o.communities.length, p = usd(o.price_usd);
    dlg.dataset.app = app;
    dlg.lang = lang === 'tl' ? 'tl' : 'en';
    const head = dlg.querySelector('.wpo-head'), body = dlg.querySelector('.wpo-body'), foot = dlg.querySelector('.wpo-foot');
    head.textContent = ''; body.textContent = ''; foot.textContent = '';
    // head: mark, title + one line, the language switch, close
    const mark = el('span', 'wpo-mark'); mark.innerHTML = ICON.mega;
    const tx = el('div', 'wpo-headtx');
    const h = el('b', '', t('title')); h.id = 'wpoTitle';
    tx.append(h, el('small', '', t('sub')));
    const x = el('button', 'wpo-x'); x.type = 'button'; x.innerHTML = ICON.close; x.setAttribute('aria-label', t('close'));
    x.addEventListener('click', close);
    head.append(mark, tx, x);
    // body: the price with the language switch and what it is, three steps, an example, where it is posted, the rule
    const price = el('div', 'wpo-price');
    const top = el('div', 'wpo-ptop');
    const pv = el('div', 'wpo-pv'); pv.append(el('b', '', p), el('span', '', t('per_post')));
    top.append(pv, langSwitch());
    price.append(top, el('p', 'wpo-lead', t('lead')), el('p', 'wpo-psub', t('per_post_s')));
    body.appendChild(price);
    body.appendChild(el('p', 'wpo-sec', t('how')));
    const steps = el('ol', 'wpo-steps');
    ['s1', 's2', 's3'].forEach((k, i) => {
      const li = el('li'); li.style.setProperty('--i', String(i));
      li.append(el('span', 'wpo-n', String(i + 1)), el('span', 'wpo-st', t(k, { m: o.max_images })));
      steps.appendChild(li);
    });
    body.appendChild(steps);
    const ex = el('div', 'wpo-ex');
    ex.append(el('b', '', t('ex_h')), el('span', '', t('ex', { n, p, t: usd(n * o.price_usd) })));
    body.appendChild(ex);
    body.appendChild(el('p', 'wpo-sec', t('where')));
    const list = el('div', 'wpo-coms');
    o.communities.forEach(c => {
      const a = el('button', 'wpo-com'); a.type = 'button';
      a.setAttribute('aria-label', c.name + ' · ' + c.handle + ' · ' + t(c.kind));
      const ic = el('span', 'wpo-cic' + (c.kind === 'group' ? ' is-group' : '')); ic.innerHTML = c.kind === 'group' ? ICON.people : ICON.mega;
      const ctx = el('span', 'wpo-ctx'); ctx.append(el('b', '', c.name), el('small', '', c.handle));   // the icon tells channel from group
      a.append(ic, ctx);
      a.addEventListener('click', () => { haptic('light'); openUrl(c.url); });
      list.appendChild(a);
    });
    body.appendChild(list);
    const note = el('p', 'wpo-note'); note.innerHTML = ICON.shield; note.appendChild(el('span', '', t('note')));
    body.appendChild(note);
    // foot: one button — the request form in Waiz Promoters
    const cta = el('button', 'wpo-cta'); cta.type = 'button';
    const ci = el('span', 'wpo-cti'); ci.innerHTML = ICON.tg;
    cta.append(ci, el('span', '', t('cta')));
    cta.addEventListener('click', () => { haptic('medium'); const bot = current().bot; close(); openUrl('https://t.me/' + bot + '?startapp=promote'); });
    foot.append(cta, el('small', 'wpo-cta-s', t('cta_s')));
  }
  function open(fromApp, btn) {
    app = /^(learnify|hearnify|paldearn)$/.test(String(fromApp || '')) ? fromApp : 'learnify';
    lang = pickLang(btn);
    if (!dlg) build();
    paint();
    if (!dlg.open) {
      try { dlg.showModal(); } catch { dlg.setAttribute('open', ''); }
      document.documentElement.classList.add('wpo-open');
      requestAnimationFrame(() => dlg.classList.add('is-in'));
      const w = tg();
      // The invite screen under it may show Telegram's Back button already: it is shown again (not hidden) after this closes.
      if (w && w.BackButton) { try { backWasShown = !!w.BackButton.isVisible; w.BackButton.onClick(close); w.BackButton.show(); } catch {} }
    }
    const body = dlg.querySelector('.wpo-body'); if (body) body.scrollTop = 0;
    load();
  }
  function close() {
    if (!dlg || !dlg.open) return;
    dlg.classList.remove('is-in');
    document.documentElement.classList.remove('wpo-open');
    const w = tg();
    if (w && w.BackButton) { try { w.BackButton.offClick(close); if (!backWasShown) w.BackButton.hide(); } catch {} }
    setTimeout(() => { try { dlg.close(); } catch { dlg.removeAttribute('open'); } }, 180);
  }
  function openUrl(url) {
    let u;
    try { u = new URL(url); } catch { return; }
    if (u.protocol !== 'https:') return;
    const w = tg();
    if (u.hostname === 't.me' && w && typeof w.openTelegramLink === 'function') w.openTelegramLink(u.href);
    else if (w && typeof w.openLink === 'function') w.openLink(u.href);
    else window.open(u.href, '_blank', 'noopener,noreferrer');
  }

  /* ---------------------------------------------------------------- wiring */
  document.addEventListener('click', e => {
    const btn = e.target && e.target.closest ? e.target.closest('[data-waiz-promote]') : null;
    if (!btn) return;
    e.preventDefault();
    haptic('light');
    open(btn.getAttribute('data-waiz-promote'), btn);
  });
  const fillNew = () => { const list = document.querySelectorAll('[data-waiz-promote]:not([data-wpo-ready])'); if (list.length) { list.forEach(fill); load(); } };
  let queued = false;   // the apps redraw often: one look per frame at most
  const soon = () => { if (queued) return; queued = true; requestAnimationFrame(() => { queued = false; fillNew(); }); };
  const start = () => {
    fillNew();
    try { new MutationObserver(soon).observe(document.body, { childList: true, subtree: true }); } catch {}
  };
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);

  window.WaizPromote = { open: (a, opts) => open(a, { getAttribute: k => (opts && opts[k === 'data-country' ? 'country' : 'lang']) || '' }), offer: () => load() };
})();

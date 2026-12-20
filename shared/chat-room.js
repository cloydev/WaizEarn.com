/* Waiz Chat — the Chat button of Learnify, Hearnify and Pald Earn.
   2026-11-27: a tap showed the WaizEarn Chat language topics; choosing one opened that @waizearnchat topic in Telegram.
   2026-11-29 (owner: "change the announcement to @waizearn channel which is the Waiz Earn Updates add accurate functions that
   it show count of the channel update or message, then the announcement turn to WaizEarn Chat because i already off the
   topic in group and fix the notification count on that card"): the sheet shows two cards —
     Waiz Earn Updates  the @waizearn channel · the number = its new posts (an album is one post)
     WaizEarn Chat      the @waizearnchat group, now one chat (topics off) · the number = new messages of others
   and any language chat that is a group of its own. The button's number is both together. "New" = newer than the newest one
   the person opened from here (kept on the phone — the same in all three apps — and on the server for a new phone); the
   first time, Updates counts the last 2 days' posts and the chat counts nothing until it is opened once.
   2026-11-29, later (owner: "search the payout telegram channel then add a notification count, also add that payout channel …
   in our chat button each app, add a notification count too"): a third card, PAYOUTS — the proof-of-payouts channel
   (t.me/+WrL7WGJPEqdhM2U1) · the number = its new posts, counted like Updates. The apps' own PAYOUTS links (Settings, the
   withdraw pages) carry data-waiz-payouts: they show the same number, and opening one counts as seen.
   ../chat-room.php answers (hub · counts · seen); shared/chat-room.php keeps the small files the numbers come from.
   The words are translated here (the apps' languages); the sheet is data-no-i18n. A classic script: the apps' CSP allows no
   inline script. */
(() => {
  'use strict';
  if (window.WaizChat) return;
  const script = document.currentScript;
  const ENDPOINT = new URL('../chat-room.php', script.src).href;
  const tg = () => window.Telegram && window.Telegram.WebApp;
  const KEY_UPD = 'wzc_seen_upd', KEY_CHAT = 'wzc_seen_chat', KEY_PAY = 'wzc_seen_pay', KEY_OLD = 'wzc_seen';

  /* ---------------------------------------------------------------- words */
  const LANGS = ['en', 'tl', 'id', 'th', 'ms', 'vi', 'km', 'ja', 'hi', 'de', 'tr'];
  const W = {
    chat: ['Chat', 'Chat', 'Chat', 'แชท', 'Sembang', 'Trò chuyện', 'ជជែក', 'チャット', 'चैट', 'Chat', 'Sohbet'],
    hub_title: ['Waiz Earn', 'Waiz Earn', 'Waiz Earn', 'Waiz Earn', 'Waiz Earn', 'Waiz Earn', 'Waiz Earn', 'Waiz Earn', 'Waiz Earn', 'Waiz Earn', 'Waiz Earn'],
    hub_pick: ['Updates, payouts and chat', 'Mga update, payout at chat', 'Kabar terbaru, pembayaran dan chat', 'อัปเดต การจ่ายเงิน และแชท', 'Berita terkini, pembayaran dan sembang', 'Cập nhật, thanh toán và trò chuyện', 'ព័ត៌មានថ្មី ការទូទាត់ និងការជជែក', 'お知らせ・支払い・チャット', 'अपडेट, भुगतान और चैट', 'Neuigkeiten, Auszahlungen und Chat', 'Güncellemeler, ödemeler ve sohbet'],
    hub_lead: ['All open in Telegram — the number shows what is new.', 'Lahat ay bubukas sa Telegram — ang numero ay ang mga bago.', 'Semuanya dibuka di Telegram — angkanya menunjukkan yang baru.', 'ทั้งหมดเปิดใน Telegram — ตัวเลขคือสิ่งที่ใหม่', 'Semuanya dibuka di Telegram — nombor menunjukkan yang baharu.', 'Tất cả mở trong Telegram — con số cho biết tin mới.', 'ទាំងអស់បើកក្នុង Telegram — លេខបង្ហាញអ្វីដែលថ្មី។', 'すべてTelegramで開きます。数字は新着の数です。', 'सब Telegram में खुलते हैं — संख्या बताती है कि क्या नया है।', 'Alles öffnet sich in Telegram — die Zahl zeigt, was neu ist.', 'Hepsi Telegram’da açılır — sayı yenileri gösterir.'],
    pay_name: ['PAYOUTS', 'PAYOUTS', 'PAYOUTS', 'PAYOUTS', 'PAYOUTS', 'PAYOUTS', 'PAYOUTS', 'PAYOUTS', 'PAYOUTS', 'PAYOUTS', 'PAYOUTS'],
    pay_sub: ['Proof of payouts · Telegram channel', 'Patunay ng mga payout · Telegram channel', 'Bukti pembayaran · kanal Telegram', 'หลักฐานการจ่ายเงิน · ช่อง Telegram', 'Bukti pembayaran · saluran Telegram', 'Bằng chứng thanh toán · kênh Telegram', 'ភស្តុតាងនៃការទូទាត់ · ឆានែល Telegram', '支払いの証拠・Telegramチャンネル', 'भुगतान का सबूत · Telegram चैनल', 'Auszahlungsnachweise · Telegram-Kanal', 'Ödeme kanıtları · Telegram kanalı'],
    upd_name: ['Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates', 'Waiz Earn Updates'],
    upd_sub: ['Official news from the Waiz Earn team', 'Opisyal na balita mula sa Waiz Earn team', 'Berita resmi dari tim Waiz Earn', 'ข่าวทางการจากทีม Waiz Earn', 'Berita rasmi daripada pasukan Waiz Earn', 'Tin chính thức từ đội ngũ Waiz Earn', 'ព័ត៌មានផ្លូវការពីក្រុម Waiz Earn', 'Waiz Earnチームの公式ニュース', 'Waiz Earn टीम की आधिकारिक खबरें', 'Offizielle News vom Waiz-Earn-Team', 'Waiz Earn ekibinden resmi haberler'],
    chat_name: ['WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat', 'WaizEarn Chat'],
    chat_sub: ['Talk with members', 'Makipag-usap sa mga miyembro', 'Ngobrol dengan anggota', 'คุยกับสมาชิก', 'Berbual dengan ahli', 'Trò chuyện với thành viên', 'និយាយជាមួយសមាជិក', 'メンバーと話そう', 'सदस्यों से बात करें', 'Sprich mit Mitgliedern', 'Üyelerle sohbet et'],
    tag_channel: ['Channel', 'Channel', 'Kanal', 'ช่อง', 'Saluran', 'Kênh', 'ឆានែល', 'チャンネル', 'चैनल', 'Kanal', 'Kanal'],
    tag_group: ['Group', 'Group', 'Grup', 'กลุ่ม', 'Kumpulan', 'Nhóm', 'ក្រុម', 'グループ', 'ग्रुप', 'Gruppe', 'Grup'],
    more_h: ['More chats', 'Iba pang chat', 'Chat lainnya', 'แชทอื่น ๆ', 'Sembang lain', 'Chat khác', 'ការជជែកផ្សេងទៀត', 'ほかのチャット', 'और चैट', 'Weitere Chats', 'Diğer sohbetler'],
    new_n: ['{n} new', '{n} bago', '{n} baru', 'ใหม่ {n}', '{n} baharu', '{n} mới', 'ថ្មី {n}', '新着 {n}', '{n} नए', '{n} neu', '{n} yeni'],
    close: ['Close', 'Isara', 'Tutup', 'ปิด', 'Tutup', 'Đóng', 'បិទ', '閉じる', 'बंद करें', 'Schließen', 'Kapat'],
    loading: ['Loading…', 'Nilo-load…', 'Memuat…', 'กำลังโหลด…', 'Memuatkan…', 'Đang tải…', 'កំពុងផ្ទុក…', '読み込み中…', 'लोड हो रहा है…', 'Wird geladen…', 'Yükleniyor…'],
    fail: ['It could not be loaded. Tap to try again.', 'Hindi ma-load. I-tap para subukan ulit.', 'Tidak bisa dimuat. Ketuk untuk mencoba lagi.', 'โหลดไม่ได้ แตะเพื่อลองอีกครั้ง', 'Tidak dapat dimuatkan. Ketik untuk cuba lagi.', 'Không tải được. Chạm để thử lại.', 'មិនអាចផ្ទុកបានទេ។ ចុចដើម្បីសាកម្ដងទៀត។', '読み込めませんでした。タップして再試行。', 'लोड नहीं हो सका। फिर से कोशिश के लिए टैप करें।', 'Konnte nicht geladen werden. Tippe für einen neuen Versuch.', 'Yüklenemedi. Tekrar denemek için dokun.'],
    badge_lbl: ['{n} new in Waiz Earn Updates, PAYOUTS and chat', '{n} bago sa Waiz Earn Updates, PAYOUTS at chat', '{n} baru di Waiz Earn Updates, PAYOUTS dan chat', 'ใหม่ {n} ใน Waiz Earn Updates, PAYOUTS และแชท', '{n} baharu dalam Waiz Earn Updates, PAYOUTS dan sembang', '{n} mới trong Waiz Earn Updates, PAYOUTS và chat', 'ថ្មី {n} ក្នុង Waiz Earn Updates, PAYOUTS និងការជជែក', 'Waiz Earn Updates・PAYOUTS・チャットに新着 {n} 件', 'Waiz Earn Updates, PAYOUTS और चैट में {n} नए', '{n} neu in Waiz Earn Updates, PAYOUTS und Chat', 'Waiz Earn Updates, PAYOUTS ve sohbette {n} yeni'],
  };
  const lang = () => {
    const l = String(document.documentElement.lang || 'en').toLowerCase().replace('_', '-');
    const base = l === 'fil' || l.startsWith('fil-') ? 'tl' : l.split('-')[0];
    const i = LANGS.indexOf(base);
    return i < 0 ? 0 : i;
  };
  const t = (k, vars) => {
    const row = W[k];
    let s = row ? (row[lang()] || row[0]) : k;
    if (vars) for (const [a, b] of Object.entries(vars)) s = s.split('{' + a + '}').join(String(b));
    return s;
  };

  /* ---------------------------------------------------------------- icons and flags */
  const ICON = {
    chat: '<svg class="wzc-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.9-.9L3 20.5l1.6-4.4A8 8 0 0 1 3 11.5 8.5 8.5 0 0 1 12 3a8.5 8.5 0 0 1 9 8.5Z"/><path d="M8.5 10.5h7M8.5 13.5h4.5"/></svg>',
    close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    tg: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.4 4.3 18.3 19c-.2 1-.9 1.3-1.8.8l-4.7-3.5-2.3 2.2c-.3.3-.5.5-1 .5l.3-4.8 8.7-7.9c.4-.3-.1-.5-.6-.2L6.2 13 1.6 11.6c-1-.3-1-1 .2-1.5L20.1 3c.9-.3 1.6.2 1.3 1.3Z"/></svg>',
    globe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.6 3.9 5.6 3.9 9S14.6 18.4 12 21c-2.6-2.6-3.9-5.6-3.9-9S9.4 5.6 12 3Z"/></svg>',
    mega: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/></svg>',
    people: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="8" r="3.5"/><path d="M20 20v-1.5a3.5 3.5 0 0 0-2.6-3.4M15.5 4.6a3.5 3.5 0 0 1 0 6.8"/></svg>',
    receipt: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9.5 9.5l1.7 1.7 3.3-3.4M9 15h6"/></svg>',
  };
  /* Windows has no flag emoji (a flag shows as two letters), so the common flags are drawn — as in Join to continue. */
  const FLAGS = {
    PH: '<svg viewBox="0 0 30 20" aria-hidden="true"><path fill="#0038a8" d="M0 0h30v10H0z"/><path fill="#ce1126" d="M0 10h30v10H0z"/><path fill="#fff" d="M0 0l17.3 10L0 20z"/><circle cx="6" cy="10" r="2.2" fill="#fcd116"/></svg>',
    GB: '<svg viewBox="0 0 60 30" aria-hidden="true" preserveAspectRatio="none"><path fill="#012169" d="M0 0h60v30H0z"/><path stroke="#fff" stroke-width="6" d="M0 0l60 30M60 0L0 30"/><path stroke="#c8102e" stroke-width="4" d="M0 0l60 30M60 0L0 30"/><path stroke="#fff" stroke-width="10" d="M30 0v30M0 15h60"/><path stroke="#c8102e" stroke-width="6" d="M30 0v30M0 15h60"/></svg>',
    ID: '<svg viewBox="0 0 30 20" aria-hidden="true"><path fill="#e70011" d="M0 0h30v10H0z"/><path fill="#fff" d="M0 10h30v10H0z"/></svg>',
    RU: '<svg viewBox="0 0 30 20" aria-hidden="true"><path fill="#fff" d="M0 0h30v6.7H0z"/><path fill="#0039a6" d="M0 6.7h30v6.6H0z"/><path fill="#d52b1e" d="M0 13.3h30V20H0z"/></svg>',
  };
  const flagCode = f => { const c = [...String(f || '')].map(x => x.codePointAt(0)); return c.length === 2 && c.every(n => n >= 0x1F1E6 && n <= 0x1F1FF) ? String.fromCharCode(c[0] - 0x1F1A5, c[1] - 0x1F1A5) : ''; };
  function flagEl(room) {
    const s = document.createElement('span');
    s.className = 'wzc-flag';
    s.setAttribute('aria-hidden', 'true');
    if (room.flag === '🌐') { s.classList.add('is-icon'); s.innerHTML = ICON.globe; }
    else if (FLAGS[flagCode(room.flag)]) s.innerHTML = FLAGS[flagCode(room.flag)];
    else s.textContent = room.flag || '💬';
    return s;
  }

  /* ---------------------------------------------------------------- state */
  let app = '', dlg = null, hub = null, timer = 0, busy = false, fetchedSeen = false;
  let idle = false;   // nothing to count on this page yet: counting starts when a Chat button or PAYOUTS link appears (start())
  const counts = { updates: 0, chat: 0, payouts: 0, updates_full: false, chat_full: false, payouts_full: false };
  const readJson = (k, d) => { try { const v = JSON.parse(localStorage.getItem(k) || 'null'); return v ?? d; } catch { return d; } };
  const writeJson = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch {} };
  const haptic = (kind) => { try { const h = tg() && tg().HapticFeedback; if (!h) return; if (kind === 'tick') h.selectionChanged(); else h.impactOccurred(kind || 'light'); } catch {} };
  const demo = () => !(tg() && tg().initData) && /^(localhost|127\.0\.0\.1|\[::1\])$/.test(location.hostname);
  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };

  /* The newest ids seen here. The WaizEarn Chat used per-room markers until 2026-11-29 (one supergroup = one id sequence,
     so the highest of them is where the person was). */
  const seenUpd = () => Number(readJson(KEY_UPD, 0)) || 0;
  const seenPay = () => Number(readJson(KEY_PAY, 0)) || 0;
  const seenChat = () => {
    let v = Number(readJson(KEY_CHAT, 0)) || 0;
    if (!v) { const old = readJson(KEY_OLD, {}); for (const x of Object.values(old || {})) v = Math.max(v, Number(x) || 0); if (v) writeJson(KEY_CHAT, v); }
    return v;
  };
  const remember = (which, id) => {
    id = Number(id) || 0;
    if (id <= 0) return;
    const key = which === 'chat' ? KEY_CHAT : which === 'payouts' ? KEY_PAY : KEY_UPD;
    if (id > (Number(readJson(key, 0)) || 0)) writeJson(key, id);
  };
  /* The numbers from one counts answer. */
  const takeCounts = (r) => {
    counts.updates = Number(r.updates) || 0; counts.chat = Number(r.chat) || 0; counts.payouts = Number(r.payouts) || 0;
    counts.updates_full = !!r.updates_full; counts.chat_full = !!r.chat_full; counts.payouts_full = !!r.payouts_full;
  };
  const countsBody = () => ({ updates_after: seenUpd(), chat_after: seenChat(), payouts_after: seenPay() });

  async function call(op, body = {}) {
    const res = await fetch(ENDPOINT, {
      method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(Object.assign({ op, app, init_data: (tg() && tg().initData) || '', demo: demo() ? 1 : 0 }, body)),
    });
    let data = null;
    try { data = await res.json(); } catch {}
    if (!data) throw new Error('bad response');
    return data;
  }
  /* The sheet's data; the server's "seen" ids fill in for a phone that has none (another phone, a cleared app). */
  async function fetchHub() {
    const r = await call('hub');
    if (!r || !r.ok) throw new Error('hub');
    hub = r; fetchedSeen = true;
    if (r.seen) { remember('updates', r.seen.updates); remember('chat', r.seen.chat); remember('payouts', r.seen.payouts); }
    return r;
  }

  /* ---------------------------------------------------------------- the button and its number */
  const fmt = (n, full) => n > 99 ? '99+' : (full ? n + '+' : String(n));
  const total = () => counts.updates + counts.chat + counts.payouts;
  /* The apps' own PAYOUTS links (data-waiz-payouts): the same number as the PAYOUTS card. In a flex row it sits before the
     row's end arrow; a grid row (fixed icon · text · arrow columns: Pald Earn, Hearnify) has no column for it — an extra
     item would drop to a second line — so there it follows the title ("PAYOUTS ②"). */
  function placePayBadge(a, badge) {
    const title = a.querySelector('b, strong, [class*="label"]');
    if (title && /grid/.test(getComputedStyle(a).display)) { badge.classList.add('is-inline'); title.appendChild(badge); return; }
    // Before the row's end arrow (an icon, or an element whose class says go / chev), else at the end.
    const end = a.lastElementChild;
    const arrow = end && a.children.length > 1 && (end.tagName.toLowerCase() === 'svg' || /(^|[\s-])(go|chev)\b/.test(String(end.getAttribute('class') || '')));
    if (arrow) a.insertBefore(badge, end); else a.appendChild(badge);
  }
  function paintPayLinks() {
    const shown = counts.payouts > 0 ? fmt(counts.payouts, counts.payouts_full) : '';
    document.querySelectorAll('[data-waiz-payouts]').forEach(a => {
      let badge = a.querySelector('.wzc-pbadge');
      a.dataset.wzcPay = '1';
      if (!badge) {
        badge = el('span', 'wzc-pbadge');
        badge.setAttribute('data-no-i18n', '');
        placePayBadge(a, badge);
      }
      badge.textContent = shown;
      badge.hidden = shown === '';
      if (shown) badge.setAttribute('aria-label', t('pay_name') + ' · ' + t('new_n', { n: shown })); else badge.removeAttribute('aria-label');
    });
  }
  function paintButtons() {
    paintPayLinks();
    const n = total(), shownN = n > 0 ? fmt(n, counts.updates_full || counts.chat_full || counts.payouts_full) : '';
    document.querySelectorAll('[data-waiz-chat]').forEach(b => {
      if (!b.dataset.wzcReady) {
        b.dataset.wzcReady = '1';
        if (!b.querySelector('.wzc-ic')) b.insertAdjacentHTML('afterbegin', ICON.chat);
        b.classList.add('wzc-btn');
      }
      let badge = b.querySelector('.wzc-badge');
      if (!badge) { badge = el('span', 'wzc-badge'); badge.setAttribute('aria-hidden', 'true'); b.appendChild(badge); }
      badge.textContent = shownN;
      badge.hidden = shownN === '';
      b.setAttribute('aria-label', shownN ? t('chat') + ' · ' + t('badge_lbl', { n: shownN }) : t('chat'));
      b.title = t('chat');
    });
  }
  /* The numbers: new posts in Waiz Earn Updates and new messages of others in the WaizEarn Chat. */
  async function refresh() {
    clearTimeout(timer);
    if (!document.querySelector('[data-waiz-chat],[data-waiz-payouts]')) { idle = true; return; }
    idle = false;
    if (document.visibilityState === 'visible' && !(dlg && dlg.open)) {
      try {
        if (!fetchedSeen && (!seenUpd() || !seenChat() || !seenPay())) await fetchHub().catch(() => {});
        const r = await call('counts', countsBody());
        if (r && r.ok) { takeCounts(r); paintButtons(); }
      } catch {}
    }
    timer = setTimeout(refresh, 60000);
  }

  /* ---------------------------------------------------------------- the sheet */
  function build() {
    dlg = document.createElement('dialog');
    dlg.className = 'wzc';
    dlg.dataset.app = app;
    dlg.setAttribute('data-no-i18n', '');
    dlg.setAttribute('aria-labelledby', 'wzcTitle');
    const sheet = el('div', 'wzc-sheet');
    const head = el('div', 'wzc-head');
    const mark = el('span', 'wzc-mark'); mark.innerHTML = ICON.chat;
    const tx = el('div', 'wzc-headtx');
    const h = el('b', '', t('hub_title')); h.id = 'wzcTitle';
    tx.append(h, el('small', '', t('hub_pick')));
    const x = el('button', 'wzc-x'); x.type = 'button'; x.innerHTML = ICON.close; x.setAttribute('aria-label', t('close'));
    x.addEventListener('click', close);
    head.append(mark, tx, x);
    sheet.append(el('i', 'wzc-grab'), head, el('p', 'wzc-lead', t('hub_lead')), el('div', 'wzc-list'));
    dlg.appendChild(sheet);
    dlg.addEventListener('click', e => { if (e.target === dlg) close(); });   // the dimmed area
    dlg.addEventListener('cancel', e => { e.preventDefault(); close(); });
    document.body.appendChild(dlg);
  }
  function status(text, retry) {
    const list = dlg.querySelector('.wzc-list');
    list.textContent = '';
    const p = el(retry ? 'button' : 'p', 'wzc-state', text);
    if (retry) { p.type = 'button'; p.addEventListener('click', load); }
    list.appendChild(p);
  }
  async function load() {
    if (busy) return;
    busy = true;
    if (!hub) status(t('loading'));
    try {
      await fetchHub();
      const r = await call('counts', countsBody()).catch(() => null);
      if (r && r.ok) { takeCounts(r); paintButtons(); }
      paint();
    } catch { if (!hub) status(t('fail'), true); }
    busy = false;
  }
  /* One big card: Waiz Earn Updates or PAYOUTS (channels) or the WaizEarn Chat (a group). */
  const CARD = {
    updates: { cls: 'is-upd', icon: 'mega', name: 'upd_name', sub: 'upd_sub', tag: 'tag_channel' },
    payouts: { cls: 'is-pay', icon: 'receipt', name: 'pay_name', sub: 'pay_sub', tag: 'tag_channel' },
    chat: { cls: 'is-chat', icon: 'people', name: 'chat_name', sub: 'chat_sub', tag: 'tag_group' },
  };
  function card(kind, i) {
    const c = CARD[kind];
    const b = el('button', 'wzc-room is-hub ' + c.cls);
    b.type = 'button';
    b.style.setProperty('--i', String(i));
    const ic = el('span', 'wzc-hico'); ic.setAttribute('aria-hidden', 'true'); ic.innerHTML = ICON[c.icon];
    const tx = el('span', 'wzc-rtx');
    const name = el('b', '', t(c.name));
    if (kind === 'payouts') name.setAttribute('data-no-i18n', '');
    tx.append(name, el('small', '', t(c.sub)));
    const end = el('span', 'wzc-rend');
    const n = counts[kind] || 0, full = !!counts[kind + '_full'];
    if (n > 0) end.appendChild(el('span', 'wzc-new', t('new_n', { n: fmt(n, full) })));
    else end.appendChild(el('span', 'wzc-tag', t(c.tag)));
    const go = el('span', 'wzc-go'); go.innerHTML = ICON.tg; end.appendChild(go);
    b.append(ic, tx, end);
    if (n > 0) b.setAttribute('aria-label', t(c.name) + ' · ' + t('new_n', { n: fmt(n, full) }));
    b.addEventListener('click', () => choose(kind));
    return b;
  }
  function paint() {
    if (!dlg || !hub) return;
    const list = dlg.querySelector('.wzc-list');
    list.textContent = '';
    list.append(card('updates', 0));
    if (hub.payouts) list.append(card('payouts', 1));
    list.append(card('chat', 2));
    const more = Array.isArray(hub.more) ? hub.more : [];
    if (more.length) {
      list.appendChild(el('p', 'wzc-sec', t('more_h')));
      more.forEach((r, i) => {
        const b = el('button', 'wzc-room');
        b.type = 'button';
        b.style.setProperty('--i', String(i + 3));
        const tx = el('span', 'wzc-rtx');
        tx.append(el('b', '', r.name), el('small', '', r.sub));
        const end = el('span', 'wzc-rend');
        const go = el('span', 'wzc-go'); go.innerHTML = ICON.tg; end.appendChild(go);
        b.append(flagEl(r), tx, end);
        b.addEventListener('click', () => { haptic('light'); close(); openUrl(r.url); });
        list.appendChild(b);
      });
    }
  }
  /* Open one: its newest post / message counts as seen (here, in all three apps, and on the server), then Telegram opens it
     (since Bot API 7.0 the app stays open behind it). */
  function choose(kind) {
    haptic('light');
    const part = hub && hub[kind];
    if (!part) return;
    if (Number(part.last) > 0) {
      remember(kind, part.last);
      call('seen', { which: kind, id: Number(part.last) }).catch(() => {});
    }
    counts[kind] = 0; counts[kind + '_full'] = false;
    paintButtons();
    close();
    openUrl(part.url);
    clearTimeout(timer);
    timer = setTimeout(refresh, 60000);
  }
  function open() {
    if (!dlg) build();
    dlg.dataset.app = app;
    if (!dlg.open) {
      try { dlg.showModal(); } catch { dlg.setAttribute('open', ''); }
      document.documentElement.classList.add('wzc-open');
      requestAnimationFrame(() => dlg.classList.add('is-in'));
      const w = tg();
      if (w && w.BackButton) { try { w.BackButton.onClick(close); w.BackButton.show(); } catch {} }
    }
    if (hub) paint();
    load();
  }
  function close() {
    if (!dlg || !dlg.open) return;
    dlg.classList.remove('is-in');
    document.documentElement.classList.remove('wzc-open');
    const w = tg();
    if (w && w.BackButton) { try { w.BackButton.offClick(close); w.BackButton.hide(); } catch {} }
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

  /* An app's own PAYOUTS link was opened (the app opens the channel itself): its newest post counts as seen — here, in all three
     apps and on the server. The newest id is read fresh, so a post that came after the sheet was last loaded counts too. */
  async function payoutsOpened() {
    counts.payouts = 0; counts.payouts_full = false;
    paintButtons();
    try {
      const r = await fetchHub();
      const last = Number(r && r.payouts && r.payouts.last) || 0;
      if (last > 0) { remember('payouts', last); call('seen', { which: 'payouts', id: last }).catch(() => {}); }
    } catch {}
  }

  /* ---------------------------------------------------------------- start */
  function start() {
    paintButtons();
    document.addEventListener('click', e => {
      const b = e.target.closest && e.target.closest('[data-waiz-chat]');
      if (!b) return;
      e.preventDefault();
      app = b.dataset.waizChat || app;
      open();
    });
    // The capture phase sees the tap before the app's own handler opens Telegram; nothing is stopped.
    document.addEventListener('click', e => { if (e.target.closest && e.target.closest('[data-waiz-payouts]')) payoutsOpened(); }, true);
    // Apps that draw their header or a page again (Pald Earn, Hearnify) get the icon and the numbers back at once.
    new MutationObserver(() => {
      if (!document.querySelector('[data-waiz-chat]:not([data-wzc-ready]),[data-waiz-payouts]:not([data-wzc-pay])')) return;
      paintButtons();
      // The app opened on a page with neither (Pald Earn's pages, a start link): the numbers are fetched now.
      if (idle) { idle = false; clearTimeout(timer); timer = setTimeout(refresh, 1200); }
    }).observe(document.body, { childList: true, subtree: true });
    const first = document.querySelector('[data-waiz-chat]');
    if (first) app = first.dataset.waizChat || '';
    setTimeout(refresh, 3000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { clearTimeout(timer); timer = setTimeout(refresh, 1500); } });
  }
  window.WaizChat = Object.freeze({ open, close, refresh });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();

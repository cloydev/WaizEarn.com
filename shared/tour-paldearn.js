/* Pald Earn · first-run "How to earn" tour (2026-11-14) — steps for shared/app-tour.js.
 * The earning path, in order: Points (games) → Gold (weekly rankings) → Blue (withdraw). Every step points at the real
 * control on Home; the app's host (window.PaldTourHost, assets/js/app.js) says when the app is ready and idle. */
(() => {
  'use strict';
  const ICON = {
    play: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="7" width="19" height="11" rx="5.5"/><path d="M7.5 10.5v4M5.5 12.5h4"/><circle cx="15.5" cy="11.5" r="1"/><circle cx="17.5" cy="13.5" r="1"/></svg>',
    done: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 14.4 9l5.6.5-4.3 3.8 1.3 5.6L12 16l-5 2.9 1.3-5.6L4 9.5 9.6 9Z"/></svg>',
  };
  const def = {
    app: 'paldearn', version: 1,
    theme: { accent: '#8b7bff', accent2: '#c3b8ff', card: '#151a3a', ink: '#100c2b' },
    intro: {
      icon: ICON.play,
      title: { en: 'How to earn in Pald Earn', fil: 'Paano kumita sa Pald Earn', id: 'Cara menghasilkan di Pald Earn', th: 'วิธีหารายได้ใน Pald Earn', ms: 'Cara menjana di Pald Earn' },
      body: { en: 'Play quick games, finish goals and climb the weekly rankings. Here is the path — it takes 30 seconds.',
              fil: 'Maglaro ng mabibilis na games, tapusin ang goals at umakyat sa weekly rankings. Ito ang daan — 30 segundo lang.',
              id: 'Main game singkat, selesaikan target, dan naik di peringkat mingguan. Ini jalannya — cuma 30 detik.',
              th: 'เล่นเกมสั้นๆ ทำเป้าหมายให้ครบ และไต่อันดับประจำสัปดาห์ นี่คือเส้นทาง — ใช้เวลาแค่ 30 วินาที',
              ms: 'Main permainan pantas, selesaikan matlamat dan naik kedudukan mingguan. Ini caranya — hanya 30 saat.' },
      flow: [{ en: 'Play', fil: 'Maglaro', id: 'Main', th: 'เล่น', ms: 'Main' }, 'Points', 'Gold', 'Blue', { en: 'Withdraw', fil: 'Withdraw', id: 'Tarik', th: 'ถอน', ms: 'Keluarkan' }],
    },
    steps: [
      { el: '.hdr .capsule.pts',
        title: { en: 'Your Points', fil: 'Ang Points mo', id: 'Points kamu', th: 'Points ของคุณ', ms: 'Points anda' },
        body: { en: 'Every game round, daily goal and bonus adds Points here. Tap it any time to change Points into Gold.',
                fil: 'Bawat round, daily goal at bonus ay nagdadagdag ng Points dito. I-tap para gawing Gold ang Points.',
                id: 'Setiap ronde game, target harian, dan bonus menambah Points di sini. Ketuk untuk menukar Points jadi Gold.',
                th: 'ทุกรอบเกม เป้าหมายรายวัน และโบนัส จะเพิ่ม Points ที่นี่ แตะเพื่อแลก Points เป็น Gold',
                ms: 'Setiap pusingan, matlamat harian dan bonus menambah Points di sini. Ketik untuk tukar Points kepada Gold.' } },
      { el: '.hdr .capsule.gold',
        title: { en: 'Gold', fil: 'Gold', id: 'Gold', th: 'Gold', ms: 'Gold' },
        body: { en: 'Weekly ranking prizes arrive in Gold. Gold changes into Blue — the balance you withdraw as cash.',
                fil: 'Sa Gold dumarating ang premyo ng weekly rankings. Ang Gold ay nagiging Blue — ito ang wini-withdraw mo bilang pera.',
                id: 'Hadiah peringkat mingguan masuk sebagai Gold. Gold ditukar jadi Blue — saldo yang kamu tarik sebagai uang.',
                th: 'รางวัลอันดับประจำสัปดาห์จ่ายเป็น Gold และ Gold แลกเป็น Blue — ยอดที่ถอนเป็นเงินได้',
                ms: 'Hadiah kedudukan mingguan diberi dalam Gold. Gold ditukar kepada Blue — baki yang anda keluarkan sebagai wang.' } },
      { el: '.status-row .st-energy',
        title: { en: 'Energy', fil: 'Energy', id: 'Energi', th: 'พลังงาน', ms: 'Tenaga' },
        body: { en: 'Each ranked round uses 1 energy. It refills by itself over time — or with a short video.',
                fil: 'Bawat ranked round ay gumagamit ng 1 energy. Kusa itong napupuno — o sa maikling video.',
                id: 'Setiap ronde berperingkat memakai 1 energi. Energi terisi sendiri seiring waktu — atau lewat video singkat.',
                th: 'แต่ละรอบจัดอันดับใช้พลังงาน 1 หน่วย และจะเติมเองตามเวลา — หรือดูวิดีโอสั้นๆ',
                ms: 'Setiap pusingan berkedudukan guna 1 tenaga. Ia diisi semula dengan masa — atau dengan video pendek.' } },
      { el: '.h-play', block: 'start',
        title: { en: 'Play to earn', fil: 'Maglaro para kumita', id: 'Main untuk menghasilkan', th: 'เล่นเพื่อรับรายได้', ms: 'Main untuk menjana' },
        body: { en: 'Eight quick games. Every ranked round earns Points and a score for this week’s rankings.',
                fil: 'Walong mabibilis na games. Bawat ranked round ay may Points at score para sa rankings ngayong linggo.',
                id: 'Delapan game singkat. Setiap ronde berperingkat memberi Points dan skor untuk peringkat minggu ini.',
                th: 'มี 8 เกมสั้นๆ ทุกรอบจัดอันดับให้ Points และคะแนนสำหรับอันดับสัปดาห์นี้',
                ms: 'Lapan permainan pantas. Setiap pusingan berkedudukan memberi Points dan skor untuk kedudukan minggu ini.' } },
      { el: '.h-row [data-route="missions"]',
        title: { en: 'Daily goals', fil: 'Daily goals', id: 'Target harian', th: 'เป้าหมายรายวัน', ms: 'Matlamat harian' },
        body: { en: 'Finish 4 small tasks each day, then claim Points, XP and a league star. Weekly goals pay even more.',
                fil: 'Tapusin ang 4 na maliliit na task araw-araw, saka i-claim ang Points, XP at isang league star. Mas malaki pa ang weekly goals.',
                id: 'Selesaikan 4 tugas kecil setiap hari, lalu klaim Points, XP, dan satu bintang liga. Target mingguan bayar lebih besar.',
                th: 'ทำ 4 งานเล็กๆ ทุกวัน แล้วรับ Points, XP และดาวลีก 1 ดวง เป้าหมายรายสัปดาห์ให้มากกว่านั้นอีก',
                ms: 'Selesaikan 4 tugasan kecil setiap hari, kemudian tuntut Points, XP dan satu bintang liga. Matlamat mingguan bayar lebih.' } },
      { el: '.tiles [data-route="rankings"]',
        title: { en: 'Weekly rankings', fil: 'Weekly rankings', id: 'Peringkat mingguan', th: 'อันดับประจำสัปดาห์', ms: 'Kedudukan mingguan' },
        body: { en: 'The best players of each game and overall win Gold every week. The total prize pool is shown here.',
                fil: 'Ang pinakamagagaling sa bawat game at sa kabuuan ay nananalo ng Gold linggo-linggo. Nandito ang kabuuang premyo.',
                id: 'Pemain terbaik tiap game dan keseluruhan memenangkan Gold setiap minggu. Total hadiahnya terlihat di sini.',
                th: 'ผู้เล่นที่ดีที่สุดของแต่ละเกมและภาพรวมได้รับ Gold ทุกสัปดาห์ ยอดรางวัลรวมแสดงที่นี่',
                ms: 'Pemain terbaik setiap permainan dan keseluruhan memenangi Gold setiap minggu. Jumlah hadiah ditunjukkan di sini.' } },
      { el: '.tiles [data-route="wallet"]',
        title: { en: 'Wallet & withdraw', fil: 'Wallet at withdraw', id: 'Dompet & penarikan', th: 'กระเป๋าเงินและการถอน', ms: 'Dompet & pengeluaran' },
        body: { en: 'Change Points → Gold → Blue here, then withdraw Blue to your e-wallet or to TON.',
                fil: 'Dito palitan ang Points → Gold → Blue, saka i-withdraw ang Blue sa e-wallet mo o sa TON.',
                id: 'Tukar Points → Gold → Blue di sini, lalu tarik Blue ke e-wallet kamu atau ke TON.',
                th: 'แลก Points → Gold → Blue ที่นี่ แล้วถอน Blue ไปยังอีวอลเล็ตของคุณหรือ TON',
                ms: 'Tukar Points → Gold → Blue di sini, kemudian keluarkan Blue ke e-dompet anda atau ke TON.' } },
      { el: '.hdr .menu-btn',
        title: { en: 'Everything else', fil: 'Lahat ng iba pa', id: 'Semua lainnya', th: 'เมนูอื่นๆ', ms: 'Semua yang lain' },
        body: { en: 'Invite friends, settings and help live here. You can replay this tutorial any time in Settings.',
                fil: 'Nandito ang pag-invite ng friends, settings at help. Puwede mong ulitin ang tutorial na ito sa Settings.',
                id: 'Undang teman, pengaturan, dan bantuan ada di sini. Kamu bisa memutar ulang tutorial ini di Pengaturan.',
                th: 'ชวนเพื่อน การตั้งค่า และความช่วยเหลืออยู่ที่นี่ ดูบทแนะนำนี้อีกครั้งได้ในการตั้งค่า',
                ms: 'Jemput rakan, tetapan dan bantuan ada di sini. Anda boleh ulang tutorial ini bila-bila masa dalam Tetapan.' } },
    ],
    outro: {
      icon: ICON.done,
      title: { en: 'You’re ready to earn!', fil: 'Handa ka nang kumita!', id: 'Kamu siap menghasilkan!', th: 'พร้อมหารายได้แล้ว!', ms: 'Anda sedia untuk menjana!' },
      body: { en: 'Start with a game — your first round adds Points right away.',
              fil: 'Magsimula sa isang game — may Points agad ang una mong round.',
              id: 'Mulai dengan satu game — ronde pertamamu langsung menambah Points.',
              th: 'เริ่มจากเล่นเกม — รอบแรกของคุณได้ Points ทันที',
              ms: 'Mulakan dengan satu permainan — pusingan pertama anda terus menambah Points.' },
      cta: { en: 'Play a game', fil: 'Maglaro', id: 'Main sekarang', th: 'เล่นเกม', ms: 'Main sekarang' },
      action: () => { try { window.PaldTourHost && window.PaldTourHost.games(); } catch (_) {} },
    },
  };
  // Register once the engine and the app's host exist (both load deferred; the app boots on its own schedule).
  let tries = 0;
  (function wait() {
    if (window.WaizTour && window.PaldTourHost) { def.host = window.PaldTourHost; window.WaizTour.register(def); return; }
    if (++tries < 300) setTimeout(wait, 200);
  })();
})();

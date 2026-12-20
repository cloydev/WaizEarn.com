/* Learnify · first-run "How to earn" tour (2026-11-15) — steps for shared/app-tour.js.
 * The earning path, in order: play (Quiz · Exam · 1v1, Get Code, Daily Mission) → Points → Redeem for cash; Weekly Task
 * and Rankings pay Waiz Cash, which converts into Points. Every step points at the real control on the Signal Lab home. */
(() => {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const B = () => window.NL_BOOT || {};
  // A control is "clear" when nothing (a popup, an ad, a toast card) is painted over its middle.
  const clear = (sel) => {
    const el = $(sel);
    if (!el) return false;
    const r = el.getBoundingClientRect();
    if (r.width < 4 || r.height < 4) return false;
    const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return !!hit && (hit === el || el.contains(hit));
  };
  const host = {
    ready: () => !!(B().signed_in && window.nlSheet && !$('#boot') && $('.sl-ledger')),
    idle: () => !$('#boot') && !$('.sheet.open') && !($('#scrim') && $('#scrim').classList.contains('open'))
      && !$('.nl-ask') && !$('.lang-veil') && clear('.sl-ledger') && clear('.sl-dock'),
    home: () => {
      try { if ($('.sheet.open') && window.nlSheet) window.nlSheet.closeAll(); } catch (_) {}
      try { const q = $('#slTabQuiz'); if (q && q.getAttribute('aria-selected') !== 'true') q.click(); } catch (_) {}
      try { window.scrollTo(0, 0); } catch (_) {}
    },
    isNew: () => !!B().tour_new,
    userId: () => String(B().uid || ''),
    lang: () => String(B().lang || ''),
    haptic: () => { try { window.Telegram.WebApp.HapticFeedback.selectionChanged(); } catch (_) {} },
  };
  const ICON = {
    learn: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 8.5 12 4l9.5 4.5L12 13z"/><path d="M6.5 10.5v4.5c0 1.4 2.5 3 5.5 3s5.5-1.6 5.5-3v-4.5"/><path d="M21.5 8.5v5"/></svg>',
    done: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 14.4 9l5.6.5-4.3 3.8 1.3 5.6L12 16l-5 2.9 1.3-5.6L4 9.5 9.6 9Z"/></svg>',
  };
  const def = {
    app: 'learnify', version: 1, host,
    theme: { accent: '#3fb6ff', accent2: '#8ee0ff', card: '#0f1b2e', ink: '#04121f' },
    intro: {
      icon: ICON.learn,
      title: { en: 'How to earn in Learnify', fil: 'Paano kumita sa Learnify', id: 'Cara menghasilkan di Learnify', th: 'วิธีหารายได้ใน Learnify', ms: 'Cara menjana di Learnify' },
      body: { en: 'Answer quizzes, finish missions and climb the weekly ranking. Here is the path — it takes 30 seconds.',
              fil: 'Sumagot ng quiz, tapusin ang missions at umakyat sa weekly ranking. Ito ang daan — 30 segundo lang.',
              id: 'Jawab kuis, selesaikan misi, dan naik di peringkat mingguan. Ini jalannya — cuma 30 detik.',
              th: 'ตอบควิซ ทำภารกิจ และไต่อันดับประจำสัปดาห์ นี่คือเส้นทาง — ใช้เวลาแค่ 30 วินาที',
              ms: 'Jawab kuiz, selesaikan misi dan naik kedudukan mingguan. Ini caranya — hanya 30 saat.' },
      flow: [{ en: 'Quiz', fil: 'Quiz', id: 'Kuis', th: 'ควิซ', ms: 'Kuiz' }, 'Points', { en: 'Redeem', fil: 'Redeem', id: 'Tukar', th: 'แลก', ms: 'Tebus' }, { en: 'Cash', fil: 'Pera', id: 'Uang', th: 'เงินสด', ms: 'Wang' }],
    },
    steps: [
      { el: '.sl-ledger [data-sheet="sheetPoints"]',
        title: { en: 'Your Points', fil: 'Ang Points mo', id: 'Points kamu', th: 'Points ของคุณ', ms: 'Points anda' },
        body: { en: 'Quizzes, codes and missions add Points here. Tap it to redeem your Points for cash.',
                fil: 'Ang quiz, code at missions ay nagdadagdag ng Points dito. I-tap para i-redeem ang Points bilang pera.',
                id: 'Kuis, kode, dan misi menambah Points di sini. Ketuk untuk menukar Points jadi uang.',
                th: 'ควิซ โค้ด และภารกิจ จะเพิ่ม Points ที่นี่ แตะเพื่อแลก Points เป็นเงิน',
                ms: 'Kuiz, kod dan misi menambah Points di sini. Ketik untuk tebus Points sebagai wang.' } },
      { el: '.sl-ledger [data-sheet="sheetGetBP"]',
        title: { en: 'BrainPass', fil: 'BrainPass', id: 'BrainPass', th: 'BrainPass', ms: 'BrainPass' },
        body: { en: 'A quiz round uses BrainPass. It recharges on its own — tap here when you want more right away.',
                fil: 'Gumagamit ng BrainPass ang bawat quiz round. Kusa itong nagre-recharge — i-tap dito kung gusto mo agad ng dagdag.',
                id: 'Satu ronde kuis memakai BrainPass. Ia terisi sendiri — ketuk di sini kalau mau tambahan sekarang.',
                th: 'ควิซแต่ละรอบใช้ BrainPass ซึ่งจะชาร์จเอง — แตะที่นี่ถ้าต้องการเพิ่มทันที',
                ms: 'Satu pusingan kuiz guna BrainPass. Ia dicas sendiri — ketik di sini jika mahu tambahan segera.' } },
      { el: '#slPanelQuiz .sl-cta',
        before: () => { const q = $('#slTabQuiz'); if (q && q.getAttribute('aria-selected') !== 'true') q.click(); },
        title: { en: 'Play & earn', fil: 'Maglaro at kumita', id: 'Main & dapatkan', th: 'เล่นและรับรายได้', ms: 'Main & jana' },
        body: { en: 'Start here: answer a quick round of questions to earn Points. The Exam and 1v1 tabs above are more ways to win.',
                fil: 'Dito magsimula: sagutin ang isang mabilis na round para kumita ng Points. Ang Exam at 1v1 sa itaas ay iba pang paraan para manalo.',
                id: 'Mulai di sini: jawab satu ronde singkat untuk dapat Points. Tab Exam dan 1v1 di atas adalah cara lain untuk menang.',
                th: 'เริ่มที่นี่: ตอบคำถามรอบสั้นๆ เพื่อรับ Points แท็บ Exam และ 1v1 ด้านบนเป็นอีกทางที่จะชนะ',
                ms: 'Mula di sini: jawab satu pusingan pantas untuk dapat Points. Tab Exam dan 1v1 di atas ialah cara lain untuk menang.' } },
      { el: '.sl-main .sl-daily',
        title: { en: 'Daily Mission', fil: 'Daily Mission', id: 'Misi Harian', th: 'ภารกิจรายวัน', ms: 'Misi Harian' },
        body: { en: 'A few small tasks every day. Finish them all for an extra daily reward.',
                fil: 'Ilang maliliit na task araw-araw. Tapusin lahat para sa dagdag na daily reward.',
                id: 'Beberapa tugas kecil setiap hari. Selesaikan semuanya untuk hadiah harian tambahan.',
                th: 'งานเล็กๆ ไม่กี่อย่างทุกวัน ทำให้ครบเพื่อรับรางวัลรายวันเพิ่ม',
                ms: 'Beberapa tugasan kecil setiap hari. Selesaikan semuanya untuk ganjaran harian tambahan.' } },
      { el: '.sl-dock .sl-weekly',
        title: { en: 'Weekly Task', fil: 'Weekly Task', id: 'Tugas Mingguan', th: 'ภารกิจรายสัปดาห์', ms: 'Tugasan Mingguan' },
        body: { en: 'Complete every task this week to win Waiz Cash. The bar shows how far you are.',
                fil: 'Tapusin ang lahat ng task ngayong linggo para manalo ng Waiz Cash. Makikita sa bar kung gaano ka na kalayo.',
                id: 'Selesaikan semua tugas minggu ini untuk memenangkan Waiz Cash. Bilahnya menunjukkan kemajuanmu.',
                th: 'ทำทุกภารกิจในสัปดาห์นี้เพื่อรับ Waiz Cash แถบจะแสดงความคืบหน้า',
                ms: 'Selesaikan semua tugasan minggu ini untuk menang Waiz Cash. Bar menunjukkan kemajuan anda.' } },
      { el: '.sl-rail [data-sheet="sheetGetCode"]',
        title: { en: 'Get Code', fil: 'Get Code', id: 'Ambil Kode', th: 'รับโค้ด', ms: 'Dapatkan Kod' },
        body: { en: 'Collect a code for bonus Points. A new one is ready after a short wait.',
                fil: 'Kumuha ng code para sa bonus Points. May bago ulit pagkatapos ng sandaling paghihintay.',
                id: 'Ambil kode untuk bonus Points. Kode baru siap setelah jeda singkat.',
                th: 'รับโค้ดเพื่อ Points โบนัส โค้ดใหม่จะพร้อมหลังรอไม่นาน',
                ms: 'Ambil kod untuk Points bonus. Kod baharu sedia selepas menunggu sebentar.' } },
      { el: '.sl-rail [data-sheet="sheetRanking"]',
        title: { en: 'Weekly ranking', fil: 'Weekly ranking', id: 'Peringkat mingguan', th: 'อันดับประจำสัปดาห์', ms: 'Kedudukan mingguan' },
        body: { en: 'The top players of the week win prizes. The more you play, the higher you climb.',
                fil: 'May premyo ang mga nangungunang player ng linggo. Habang mas naglalaro ka, mas tumataas ka.',
                id: 'Pemain teratas minggu ini memenangkan hadiah. Makin sering main, makin tinggi peringkatmu.',
                th: 'ผู้เล่นอันดับต้นๆ ของสัปดาห์ได้รับรางวัล ยิ่งเล่นมาก อันดับยิ่งสูง',
                ms: 'Pemain teratas minggu ini memenangi hadiah. Lebih banyak main, lebih tinggi kedudukan anda.' } },
      { el: '.sl-ledger [data-sheet="sheetCash"]',
        title: { en: 'Waiz Cash', fil: 'Waiz Cash', id: 'Waiz Cash', th: 'Waiz Cash', ms: 'Waiz Cash' },
        body: { en: 'Prizes from the Weekly Task and rankings arrive as Waiz Cash. Convert it into Points here, then redeem.',
                fil: 'Ang premyo ng Weekly Task at rankings ay dumarating bilang Waiz Cash. Dito ito i-convert sa Points, saka i-redeem.',
                id: 'Hadiah Tugas Mingguan dan peringkat masuk sebagai Waiz Cash. Tukar jadi Points di sini, lalu tukarkan.',
                th: 'รางวัลจากภารกิจรายสัปดาห์และอันดับจ่ายเป็น Waiz Cash แปลงเป็น Points ที่นี่ แล้วนำไปแลก',
                ms: 'Hadiah Tugasan Mingguan dan kedudukan diberi sebagai Waiz Cash. Tukar kepada Points di sini, kemudian tebus.' } },
      { el: '.sl-rail [data-sheet="sheetInvite"]',
        title: { en: 'Invite friends', fil: 'Mag-invite ng friends', id: 'Undang teman', th: 'ชวนเพื่อน', ms: 'Jemput rakan' },
        body: { en: 'Share your link. Invite milestones add Points and Waiz Cash as your friends join and play.',
                fil: 'I-share ang link mo. May Points at Waiz Cash ang invite milestones habang sumasali at naglalaro ang friends mo.',
                id: 'Bagikan link kamu. Milestone undangan memberi Points dan Waiz Cash saat temanmu bergabung dan bermain.',
                th: 'แชร์ลิงก์ของคุณ เป้าหมายการชวนให้ Points และ Waiz Cash เมื่อเพื่อนเข้าร่วมและเล่น',
                ms: 'Kongsi pautan anda. Pencapaian jemputan memberi Points dan Waiz Cash apabila rakan menyertai dan bermain.' } },
      { el: '.sl-dock .sl-more',
        title: { en: 'More', fil: 'Iba pa', id: 'Lainnya', th: 'เพิ่มเติม', ms: 'Lagi' },
        body: { en: 'Bonus, Redeem, Wallet and Settings live here. You can replay this tutorial any time in Settings.',
                fil: 'Nandito ang Bonus, Redeem, Wallet at Settings. Puwede mong ulitin ang tutorial na ito sa Settings.',
                id: 'Bonus, Tukar, Dompet, dan Pengaturan ada di sini. Kamu bisa memutar ulang tutorial ini di Pengaturan.',
                th: 'โบนัส แลกรางวัล กระเป๋าเงิน และการตั้งค่าอยู่ที่นี่ ดูบทแนะนำนี้อีกครั้งได้ในการตั้งค่า',
                ms: 'Bonus, Tebus, Dompet dan Tetapan ada di sini. Anda boleh ulang tutorial ini bila-bila masa dalam Tetapan.' } },
    ],
    outro: {
      icon: ICON.done,
      title: { en: 'You’re ready to earn!', fil: 'Handa ka nang kumita!', id: 'Kamu siap menghasilkan!', th: 'พร้อมหารายได้แล้ว!', ms: 'Anda sedia untuk menjana!' },
      body: { en: 'Take your first quiz — every round adds Points.',
              fil: 'Sagutin ang una mong quiz — may Points ang bawat round.',
              id: 'Ikuti kuis pertamamu — setiap ronde menambah Points.',
              th: 'เริ่มควิซแรกของคุณ — ทุกรอบได้ Points',
              ms: 'Ambil kuiz pertama anda — setiap pusingan menambah Points.' },
      cta: { en: 'Take a quiz', fil: 'Mag-quiz', id: 'Mulai kuis', th: 'เริ่มควิซ', ms: 'Mula kuiz' },
      action: () => { try { window.nlSheet && window.nlSheet.open('sheetQuiz'); } catch (_) {} },
    },
  };
  let tries = 0;
  (function wait() {
    if (window.WaizTour) { window.WaizTour.register(def); return; }
    if (++tries < 300) setTimeout(wait, 200);
  })();
})();

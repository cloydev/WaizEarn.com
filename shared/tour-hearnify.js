/* Hearnify · first-run "How to earn" tour (2026-11-15) — steps for shared/app-tour.js.
 * The earning path, in order: listen (and Pulse) → Points → Redeem for cash; rankings, the Weekly Task and invites pay
 * Hearn Cash, which is withdrawn from its own wallet. Every step points at the real control on the Resonance Hall home. */
(() => {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const A = () => window.HearnifyApp || null;
  const D = () => (A() && A().data) || {};
  // A control is "clear" when nothing (a popup, an ad, a notice card) is painted over its middle.
  const clear = (sel) => {
    const el = $(sel);
    if (!el) return false;
    const r = el.getBoundingClientRect();
    if (r.width < 4 || r.height < 4) return false;
    const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return !!hit && (hit === el || el.contains(hit));
  };
  const host = {
    ready: () => {
      const app = A(), c = $('#appContent');
      return !!(app && D().user && Number(D().user.id) > 0 && c && !c.classList.contains('is-hidden') && !$('#loadingScreen') && $('.rh-ledger'));
    },
    idle: () => {
      const app = A();
      return !!app && !app.modalOpen && !app.adBusy && app.currentView === 'home' && clear('.rh-ledger') && clear('.rh-dock');
    },
    home: () => {
      const app = A();
      if (!app) return;
      try { if (app.modalOpen) app.closeModal(); } catch (_) {}
      try { if (app.currentView !== 'home') app.navigate('home', { back: true }); } catch (_) {}
      try { window.scrollTo(0, 0); } catch (_) {}
    },
    isNew: () => !!D().tour_new,
    userId: () => String((D().user && D().user.id) || ''),
    lang: () => String((D().strings && D().strings.lang) || (D().locale && D().locale.language) || ''),
    haptic: () => { try { window.Telegram.WebApp.HapticFeedback.selectionChanged(); } catch (_) {} },
  };
  const ICON = {
    listen: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4.5" height="6.5" rx="1.6"/><rect x="16.5" y="14" width="4.5" height="6.5" rx="1.6"/></svg>',
    done: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 14.4 9l5.6.5-4.3 3.8 1.3 5.6L12 16l-5 2.9 1.3-5.6L4 9.5 9.6 9Z"/></svg>',
  };
  const def = {
    app: 'hearnify', version: 1, host,
    theme: { accent: '#ff7ac6', accent2: '#ffb3df', card: '#22122e', ink: '#2a0a1f' },
    intro: {
      icon: ICON.listen,
      title: { en: 'How to earn in Hearnify', fil: 'Paano kumita sa Hearnify', id: 'Cara menghasilkan di Hearnify', th: 'วิธีหารายได้ใน Hearnify', ms: 'Cara menjana di Hearnify' },
      body: { en: 'Listen to music, play Pulse and finish missions. Here is the path — it takes 30 seconds.',
              fil: 'Makinig ng music, maglaro ng Pulse at tapusin ang missions. Ito ang daan — 30 segundo lang.',
              id: 'Dengarkan musik, main Pulse, dan selesaikan misi. Ini jalannya — cuma 30 detik.',
              th: 'ฟังเพลง เล่น Pulse และทำภารกิจ นี่คือเส้นทาง — ใช้เวลาแค่ 30 วินาที',
              ms: 'Dengar muzik, main Pulse dan selesaikan misi. Ini caranya — hanya 30 saat.' },
      flow: [{ en: 'Listen', fil: 'Makinig', id: 'Dengar', th: 'ฟัง', ms: 'Dengar' }, 'Points', { en: 'Redeem', fil: 'Redeem', id: 'Tukar', th: 'แลก', ms: 'Tebus' }, { en: 'Cash', fil: 'Pera', id: 'Uang', th: 'เงินสด', ms: 'Wang' }],
    },
    steps: [
      { el: '.rh-ledger [data-open="wallet"]',
        title: { en: 'Your Points', fil: 'Ang Points mo', id: 'Points kamu', th: 'Points ของคุณ', ms: 'Points anda' },
        body: { en: 'Listening, Pulse and missions add Points here. Tap it to redeem your Points for cash.',
                fil: 'Ang pakikinig, Pulse at missions ay nagdadagdag ng Points dito. I-tap para i-redeem ang Points bilang pera.',
                id: 'Mendengarkan, Pulse, dan misi menambah Points di sini. Ketuk untuk menukar Points jadi uang.',
                th: 'การฟัง Pulse และภารกิจ จะเพิ่ม Points ที่นี่ แตะเพื่อแลก Points เป็นเงิน',
                ms: 'Mendengar, Pulse dan misi menambah Points di sini. Ketik untuk tebus Points sebagai wang.' } },
      { el: '.rh-ledger [data-open="hearn-cash"]',
        title: { en: 'Hearn Cash', fil: 'Hearn Cash', id: 'Hearn Cash', th: 'Hearn Cash', ms: 'Hearn Cash' },
        body: { en: 'Prizes from rankings, the Weekly Task and invites arrive as Hearn Cash. Withdraw it from here.',
                fil: 'Ang premyo ng rankings, Weekly Task at invites ay dumarating bilang Hearn Cash. Dito ito i-withdraw.',
                id: 'Hadiah peringkat, Tugas Mingguan, dan undangan masuk sebagai Hearn Cash. Tarik dari sini.',
                th: 'รางวัลจากอันดับ ภารกิจรายสัปดาห์ และการชวนเพื่อน จ่ายเป็น Hearn Cash ถอนได้จากที่นี่',
                ms: 'Hadiah kedudukan, Tugasan Mingguan dan jemputan diberi sebagai Hearn Cash. Keluarkan dari sini.' } },
      { el: '#hxDeck',
        title: { en: 'Listen & earn', fil: 'Makinig at kumita', id: 'Dengar & dapatkan', th: 'ฟังและรับรายได้', ms: 'Dengar & jana' },
        body: { en: 'This is your music. While a song plays you earn Points every minute — the chip shows your rate.',
                fil: 'Ito ang music mo. Habang tumutugtog ang kanta, may Points ka bawat minuto — makikita sa chip ang rate mo.',
                id: 'Ini musikmu. Selama lagu diputar kamu dapat Points setiap menit — chip menunjukkan tarifmu.',
                th: 'นี่คือเพลงของคุณ ขณะเพลงเล่นอยู่คุณได้ Points ทุกนาที — ชิปแสดงอัตราของคุณ',
                ms: 'Ini muzik anda. Semasa lagu dimainkan anda dapat Points setiap minit — cip menunjukkan kadar anda.' } },
      { el: '.rh-shelf',
        title: { en: 'Play & Pulse', fil: 'Play at Pulse', id: 'Putar & Pulse', th: 'เล่นเพลงและ Pulse', ms: 'Main & Pulse' },
        body: { en: 'Play starts the music right here. Pulse is a 60-second rhythm run: tap the beat for extra Points.',
                fil: 'Sa Play nagsisimula ang music dito mismo. Ang Pulse ay 60-segundong rhythm run: i-tap ang beat para sa dagdag na Points.',
                id: 'Putar memulai musik di sini. Pulse adalah permainan ritme 60 detik: ketuk iramanya untuk Points tambahan.',
                th: 'ปุ่มเล่นเริ่มเพลงได้ที่นี่ Pulse คือเกมจังหวะ 60 วินาที: แตะตามจังหวะเพื่อรับ Points เพิ่ม',
                ms: 'Main memulakan muzik di sini. Pulse ialah larian irama 60 saat: ketik rentak untuk Points tambahan.' } },
      { el: '.rh-mission',
        title: { en: 'Daily mission', fil: 'Daily mission', id: 'Misi harian', th: 'ภารกิจรายวัน', ms: 'Misi harian' },
        body: { en: 'Listen a little every day. Rewards open at 25%, 50%, 75% and 100% of the bar.',
                fil: 'Makinig nang kaunti araw-araw. May reward sa 25%, 50%, 75% at 100% ng bar.',
                id: 'Dengarkan sedikit setiap hari. Hadiah terbuka di 25%, 50%, 75%, dan 100% bilah.',
                th: 'ฟังสักหน่อยทุกวัน รางวัลเปิดที่ 25%, 50%, 75% และ 100% ของแถบ',
                ms: 'Dengar sedikit setiap hari. Ganjaran dibuka pada 25%, 50%, 75% dan 100% bar.' } },
      { el: '.rh-row[data-open="season-task"]',
        title: { en: 'Weekly Task', fil: 'Weekly Task', id: 'Tugas Mingguan', th: 'ภารกิจรายสัปดาห์', ms: 'Tugasan Mingguan' },
        body: { en: 'Finish every task this week for a bigger reward. The count shows how far you are.',
                fil: 'Tapusin ang lahat ng task ngayong linggo para sa mas malaking reward. Makikita sa bilang kung gaano ka na kalayo.',
                id: 'Selesaikan semua tugas minggu ini untuk hadiah lebih besar. Angkanya menunjukkan kemajuanmu.',
                th: 'ทำทุกภารกิจในสัปดาห์นี้เพื่อรางวัลที่ใหญ่กว่า ตัวเลขแสดงความคืบหน้า',
                ms: 'Selesaikan semua tugasan minggu ini untuk ganjaran lebih besar. Kiraan menunjukkan kemajuan anda.' } },
      { el: '.rh-dock [data-open="get-code"]',
        title: { en: 'Get Code', fil: 'Get Code', id: 'Ambil Kode', th: 'รับโค้ด', ms: 'Dapatkan Kod' },
        body: { en: 'Collect a code for bonus Points. A new one is ready after a short wait.',
                fil: 'Kumuha ng code para sa bonus Points. May bago ulit pagkatapos ng sandaling paghihintay.',
                id: 'Ambil kode untuk bonus Points. Kode baru siap setelah jeda singkat.',
                th: 'รับโค้ดเพื่อ Points โบนัส โค้ดใหม่จะพร้อมหลังรอไม่นาน',
                ms: 'Ambil kod untuk Points bonus. Kod baharu sedia selepas menunggu sebentar.' } },
      { el: '.rh-dock [data-view-target="rank"]',
        title: { en: 'Rankings', fil: 'Rankings', id: 'Peringkat', th: 'อันดับ', ms: 'Kedudukan' },
        body: { en: 'Weekly boards: the best players win prizes when the week ends. Every Pulse run counts.',
                fil: 'Weekly boards: may premyo ang pinakamagagaling pagtapos ng linggo. Bilang ang bawat Pulse run.',
                id: 'Papan mingguan: pemain terbaik menang hadiah saat minggu berakhir. Setiap permainan Pulse dihitung.',
                th: 'กระดานประจำสัปดาห์: ผู้เล่นที่ดีที่สุดได้รางวัลเมื่อจบสัปดาห์ ทุกรอบ Pulse นับคะแนน',
                ms: 'Papan mingguan: pemain terbaik menang hadiah apabila minggu tamat. Setiap larian Pulse dikira.' } },
      { el: '.rh-dock [data-open="invite"]',
        title: { en: 'Invite friends', fil: 'Mag-invite ng friends', id: 'Undang teman', th: 'ชวนเพื่อน', ms: 'Jemput rakan' },
        body: { en: 'Share your link. Friends who join and listen pay you invite rewards.',
                fil: 'I-share ang link mo. May invite rewards ka kapag sumali at nakinig ang friends mo.',
                id: 'Bagikan link kamu. Teman yang bergabung dan mendengarkan memberimu hadiah undangan.',
                th: 'แชร์ลิงก์ของคุณ เพื่อนที่เข้าร่วมและฟังเพลงจะทำให้คุณได้รางวัลการชวน',
                ms: 'Kongsi pautan anda. Rakan yang menyertai dan mendengar memberi anda ganjaran jemputan.' } },
      { el: '.rh-dock .rh-more-btn',
        title: { en: 'More', fil: 'Iba pa', id: 'Lainnya', th: 'เพิ่มเติม', ms: 'Lagi' },
        body: { en: 'Bonus, Redeem, Settings and help live here. You can replay this tutorial any time in Settings.',
                fil: 'Nandito ang Bonus, Redeem, Settings at help. Puwede mong ulitin ang tutorial na ito sa Settings.',
                id: 'Bonus, Tukar, Pengaturan, dan bantuan ada di sini. Kamu bisa memutar ulang tutorial ini di Pengaturan.',
                th: 'โบนัส แลกรางวัล การตั้งค่า และความช่วยเหลืออยู่ที่นี่ ดูบทแนะนำนี้อีกครั้งได้ในการตั้งค่า',
                ms: 'Bonus, Tebus, Tetapan dan bantuan ada di sini. Anda boleh ulang tutorial ini bila-bila masa dalam Tetapan.' } },
    ],
    outro: {
      icon: ICON.done,
      title: { en: 'You’re ready to earn!', fil: 'Handa ka nang kumita!', id: 'Kamu siap menghasilkan!', th: 'พร้อมหารายได้แล้ว!', ms: 'Anda sedia untuk menjana!' },
      body: { en: 'Open the player and press Play — your Points start counting while the music plays.',
              fil: 'Buksan ang player at pindutin ang Play — nagsisimulang madagdagan ang Points mo habang tumutugtog.',
              id: 'Buka pemutar dan tekan Putar — Points kamu mulai bertambah selama musik diputar.',
              th: 'เปิดเครื่องเล่นแล้วกดเล่น — Points ของคุณจะเริ่มนับขณะเพลงเล่น',
              ms: 'Buka pemain dan tekan Main — Points anda mula dikira semasa muzik dimainkan.' },
      cta: { en: 'Open the player', fil: 'Buksan ang player', id: 'Buka pemutar', th: 'เปิดเครื่องเล่น', ms: 'Buka pemain' },
      action: () => { try { const app = A(); if (app && !app.modalOpen) app.navigate('player'); } catch (_) {} },
    },
  };
  let tries = 0;
  (function wait() {
    if (window.WaizTour) { window.WaizTour.register(def); return; }
    if (++tries < 300) setTimeout(wait, 200);
  })();
})();

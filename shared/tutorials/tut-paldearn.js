/* Pald Earn tutorials (owner, 2026-11-25) for shared/tutorials/tutor.js — the app's real screens (Home, Pald Raffle,
   Goals & check-in, Rankings, Wallet) rebuilt with its icons and colours. The raffle tutorial follows the owner's
   five scenes: Home › Pald Raffle card › "Finish weekly goal" › finish all tasks › "Watch video & claim" › joined. */
(function () {
  'use strict';
  var T = window.WaizTutor; if (!T) return;
  var I = function (n) { return T.asset('paldearn/images/icons/' + n + '.webp'); };
  var img = function (n, s, st) { return '<img src="' + I(n) + '" width="' + s + '" height="' + s + '" alt=""' + (st ? ' style="' + st + '"' : '') + '>'; };
  var MENU = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>';
  var BELL = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#fff" stroke-width="2" stroke-linejoin="round"><path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>';
  var BACK = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>';
  var CHECK = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
  var VID = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"><rect x="3" y="6" width="13" height="12" rx="3"/><path d="M16 10.5l5-3v9l-5-3z"/></svg>';

  /* ---- face kit ---- */
  function hdr() {
    return '<div class="k-row pe-hdr"><span class="k-ico" style="width:26px">' + MENU + '</span>' +
      '<span class="pe-cap">' + img('stone', 20) + '<b class="k-num" data-sw="pts">10K</b><i>+</i></span>' +
      '<span class="pe-av">D<i>10</i></span>' +
      '<span class="pe-cap">' + img('golddiamond', 20) + '<b class="k-num" data-sw="gold">11.2K</b><i>+</i></span>' +
      '<span class="k-ico" style="width:26px">' + BELL + '</span></div>';
  }
  function home(o) {
    o = o || {};
    return hdr() +
      '<div class="k-row" style="height:38px;gap:8px"><div class="k-card k-row k-grow" style="height:38px;padding:0 12px">' + img('energy-v2', 20) + '<b class="k-ok">15/15</b><span class="k-m">energy · Full</span></div>' +
      '<div class="k-card k-row" style="height:38px;padding:0 10px">' + img('league-star', 16) + '<b>D5</b></div></div>' +
      '<div class="k-row" style="height:56px;gap:8px"><div class="k-card k-row k-grow" data-k="goals" style="height:56px">' + img('daily-goals-v2', 30) +
      '<div class="k-col k-grow" style="gap:2px"><b>Daily goals</b><span class="k-m"><span data-sw="gd">' + (o.goals || '0 of 4 done') + '</span></span></div><span class="k-btn is-sm is-soft" data-k="view">View ›</span></div>' +
      '<div class="k-card k-col" style="width:68px;height:56px;padding:6px;align-items:center;justify-content:center;gap:2px">' + img('ticket', 22) + '<b class="k-gold" style="font-size:11px">Spin ×5</b></div></div>' +
      '<div class="k-row" style="height:100px;gap:6px">' +
      '<div class="k-card pe-tile pe-tile-hi" data-k="glob">' + img('trophy-v2', 34) + '<b>Global ranking</b><span class="k-gold k-row" style="gap:2px;font-size:10.5px">' + img('golddiamond', 11) + '40,028.2</span></div>' +
      '<div class="k-card pe-tile">' + img('piggy-boink', 34) + '<b>Piggy</b></div>' +
      '<div class="k-card pe-tile">' + img('shopoints', 34) + '<b>Shopoints</b></div>' +
      '<div class="k-card pe-tile" data-k="wtile">' + img('wallet', 34) + '<b>Wallet</b></div></div>' +
      '<div class="k-card k-row" style="height:46px">' + img('check-in-v2', 22) + '<b>Check-in ready · Day 1</b></div>' +
      '<div class="k-row" style="height:30px;justify-content:space-between"><b class="k-t" style="font-size:17px">Games</b><span class="k-chip" style="height:30px">All 8 games ›</span></div>' +
      '<div class="pe-game" data-k="game"><div class="pe-cover">' + img('ranked-play-v2', 96) + '<span class="pe-live">● RANKED</span></div>' +
      '<div class="k-col" style="padding:10px 12px;gap:6px"><b class="k-t">Color Match</b><span class="k-m">Ranked round · 1 energy</span>' +
      '<span class="k-btn" data-k="play" style="height:38px">▶ PLAY</span></div></div>' +
      '<div class="pe-fab" data-k="fab"><span class="pe-fab-ic">' + img('pald-raffle', 40) + '</span><span class="k-col" style="gap:1px"><b>Pald Raffle</b><small class="k-m">Join free · Sun 7:30 PM</small></span><i class="pe-fab-x">×</i></div>';
  }
  function bar(title, back) {
    return '<div class="k-row" style="height:44px;justify-content:space-between">' + (back === false ? '<span style="width:40px"></span>' : '<span class="pe-round">' + BACK + '</span>') +
      '<b class="k-t" style="font-size:17px">' + title + '</b><span class="pe-round" style="font-weight:900">?</span></div>';
  }
  function raffle(joined) {
    return bar('Pald Raffle') +
      '<div class="k-card pe-raffle k-col" style="height:310px;align-items:center;justify-content:center;gap:8px;text-align:center">' +
      '<span class="k-chip" style="color:var(--a-gold)">● WEEKLY LIVE DRAW</span>' + img('pald-raffle', 118, 'filter:drop-shadow(0 12px 24px rgba(124,108,255,.6))') +
      '<b class="k-h">Pald Raffle</b><span class="k-m">Sunday 7:30 PM · <span data-sw="joined">' + (joined ? '129' : '128') + '</span> joined</span>' +
      '<span class="k-row" style="gap:4px;font-weight:900;font-size:22px">' + img('bluediamond', 24) + '<span class="k-cash">500 Blue</span></span></div>' +
      '<div class="k-card k-col" data-k="free" style="height:128px;gap:8px">' + (joined
        ? '<div class="k-row"><span class="pe-ok">' + CHECK + '</span><div class="k-col k-grow" style="gap:2px"><b>You’re in!</b><span class="k-m">Ticket #129 · good luck on Sunday</span></div></div><span class="k-btn is-soft" style="height:40px">' + CHECK + ' Joined</span>'
        : '<div class="k-row"><span class="k-ico">' + img('weekly-missions', 34) + '</span><div class="k-col k-grow" style="gap:2px"><b>Your free ticket</b><span class="k-m">Finish all weekly goals to join</span></div><b class="k-acc">0/5</b></div><span class="k-btn" data-k="fin" style="height:40px">Finish weekly goal ›</span>') + '</div>' +
      '<div class="k-card k-row" style="height:40px;justify-content:center"><span class="k-m">📖 Rules &amp; limits ›</span></div>';
  }
  var WEEK = [['ranked-play-v2', 'Play 70 games', 70], ['rewarded-ad', 'Complete a bonus task 40×', 40], ['daily-goals-v2', 'Finish daily goals on 6 days', 6],
    ['check-in-v2', 'Check in on 6 days', 6], ['ticket', 'Spin the wheel 40 times', 40]];
  var DAY = [['timer-v2', 'Stay active 30 min', 30], ['ranked-play-v2', 'Play 15 games', 15], ['rewarded-ad', 'Watch 5 ads', 5], ['accuracy-v2', 'Finish the bonus task', 1]];
  function goals(tab, rows, done, box) {
    var h = bar('Goals &amp; check-in') +
      '<div class="pe-tabs"><span class="' + (tab === 'daily' ? 'is-on' : '') + '">🌍 Daily</span><span class="' + (tab === 'weekly' ? 'is-on' : '') + '">📘 Weekly</span></div>' +
      '<div class="k-card k-col" style="gap:0;padding:6px 10px"><span class="k-m" style="height:24px;display:flex;align-items:center">☝ Tap a goal to see how to do it</span>';
    rows.forEach(function (r, i) {
      var full = done === true || (Array.isArray(done) && done[i]);
      h += '<div class="pe-goal" data-k="g' + i + '"><span class="k-ico" style="width:32px">' + img(r[0], 28) + '</span><div class="k-col k-grow" style="gap:5px"><b>' + r[1] + '</b>' +
        '<div class="k-bar is-ok"><i data-k="b' + i + '" style="--p:' + (full ? 1 : 0) + '"></i></div></div>' +
        '<b class="k-num pe-cnt"><span data-sw="c' + i + '">' + (full ? r[2] + '/' + r[2] : '0/' + r[2]) + '</span></b>' +
        '<span class="pe-go" data-k="go' + i + '">' + (full ? '<span class="k-ok">' + CHECK + '</span>' : 'Go') + '</span></div>';
    });
    return h + '</div>' + (box || '');
  }
  function claimBox(n, total, ready, daily) {
    return '<div class="k-card k-col pe-claim" data-k="box" style="gap:8px"><span class="k-m">Finish all tasks · <b class="k-num" data-sw="all">' + n + '/' + total + '</b></span>' +
      '<div class="k-row" style="gap:12px;font-weight:800">' + (daily
        ? img('stone', 18) + '500 ' + img('xp', 18) + '+100 ' + img('league-star', 16) + '1 ' + img('ticket', 18) + '<span class="k-gold">+1</span>'
        : img('stone', 18) + '5,000 ' + img('iron', 18) + '8 ' + img('league-star', 16) + '2 ' + img('ticket', 18) + '<span class="k-gold">+5</span>') + '</div>' +
      (daily ? '' : '<span class="k-row" style="gap:6px;font-weight:800">' + img('pald-raffle', 20) + '+1 Pald Raffle ticket</span>') +
      '<span class="k-btn' + (ready ? '' : ' is-off') + '" data-k="claim" style="height:40px">' + VID + ' Watch video &amp; claim</span></div>';
  }
  function adLayer() {
    return '<div class="k-ad" data-k="ad" style="opacity:0"><span class="k-adtag">Ad · Rewarded video</span><span class="k-adart"></span><b>Your reward is coming…</b>' +
      '<div class="k-bar"><i data-k="adbar" style="--p:0;background:#fff"></i></div><span class="k-m" style="color:#ccc">Reward after the video</span></div>';
  }
  function ranking(o) {
    o = o || {};
    var rows = [['Mika', '9,840', '1,200 Gold + 2,142 Iron'], ['Jun', '9,120', '800 Gold + 1,428 Iron'], ['Ella', '8,700', '500 Gold + 892 Iron'], ['Rico', '8,150', '300 Gold + 535 Iron'], ['Bea', '7,960', '200 Gold + 357 Iron']];
    var h = '<div class="pe-rtabs"><span class="is-on">🏆 Global</span><span>🎮 Games</span><span>⭐ League</span><span>🐷 Teams</span></div>' +
      '<div class="k-card k-row pe-glob" style="height:84px">' + img('trophy-v2', 56) + '<div class="k-col"><span class="k-gold" style="font-size:11px;font-weight:800">ALL GAMES · WEEKLY</span><b class="k-h">Global</b><span class="k-m">Best scores of the week</span></div></div>' +
      '<div class="k-card k-col" data-k="pool" style="gap:3px"><span class="k-m" style="font-weight:800">TOTAL OF PRIZES</span><span class="k-row" style="gap:6px">' + img('golddiamond', 26) +
      '<b class="k-h k-num"><span data-sw="pool">40,028.2</span></b></span><span class="k-m">Paid 50% Gold · 50% Iron · <span data-sw="ads">21</span> confirmed ads this week</span></div><div class="k-col" style="gap:6px">';
    rows.forEach(function (r, i) {
      h += '<div class="pe-rk"><b class="pe-pl">' + (i + 1) + '</b><span class="pe-ava">' + r[0][0] + '</span><div class="k-col k-grow" style="gap:1px"><b>' + r[0] + '</b><small class="k-gold">' + r[2] + '</small></div><b class="k-num">' + r[1] + '</b></div>';
    });
    return h + '</div><div class="pe-me" data-k="me"><b class="pe-pl" style="color:#fff"><span data-sw="myrank">#8</span></b><span class="pe-ava" style="background:#f0b429">Y</span><div class="k-col k-grow" style="gap:1px"><b>You</b><small class="k-m"><span data-sw="myrounds">12 rounds</span></small></div><b class="k-num"><span data-sw="myscore">6,410</span></b></div>' + (o.pop || '');
  }
  function wallet() {
    return bar('Wallet') +
      '<div class="k-card k-col" data-k="bal" style="gap:8px"><span class="k-m" style="font-weight:800">YOUR BALANCE</span>' +
      '<div class="k-row" style="justify-content:space-between"><span class="k-row">' + img('stone', 22) + '<b>Points</b></span><b class="k-num" data-sw="wp">10,120</b></div>' +
      '<div class="k-row" style="justify-content:space-between"><span class="k-row">' + img('golddiamond', 22) + '<b>Gold</b></span><b class="k-num" data-sw="wg">11,200</b></div>' +
      '<div class="k-row" style="justify-content:space-between"><span class="k-row">' + img('bluediamond', 22) + '<b>Blue</b></span><b class="k-num k-cash" data-sw="wb">600</b></div></div>' +
      '<div class="k-row" style="gap:8px"><div class="k-card k-col k-grow" data-k="c1" style="align-items:center;gap:4px">' + img('convert-points-gold', 40) + '<b style="font-size:12px">Points → Gold</b></div>' +
      '<div class="k-card k-col k-grow" data-k="c2" style="align-items:center;gap:4px">' + img('convert-gold-blue', 40) + '<b style="font-size:12px">Gold → Blue</b></div></div>' +
      '<div class="k-card k-col" data-k="wcard" style="gap:8px"><b>Withdraw Blue</b><span class="k-m">GCash · Maya · PayPal · USDT on TON</span><span class="k-btn is-gold" data-k="wd" style="height:44px">' + img('bluediamond', 18) + ' Withdraw</span></div>';
  }
  function result() {
    return '<div class="k-row" style="height:44px;justify-content:center"><b class="k-t" style="font-size:17px">Color Match · Ranked</b></div>' +
      '<div class="k-card k-col pe-res" data-k="res" style="align-items:center;gap:6px;padding:18px 12px"><span class="k-m" style="font-weight:800;letter-spacing:.6px">ROUND COMPLETE</span>' +
      '<b class="k-num" style="font-size:44px;font-weight:900"><span data-sw="score">0</span></b><span class="k-m">score</span>' +
      '<span class="k-row" style="gap:3px;font-size:20px">★★★</span></div>' +
      '<div class="k-card k-col" data-k="rw" style="gap:8px"><span class="k-m" style="font-weight:800">REWARDS</span>' +
      '<div class="k-row" data-k="r1" style="justify-content:space-between"><span class="k-row">' + img('stone', 24) + '<b>Points</b></span><b class="k-gold k-num" style="font-size:18px">+120</b></div>' +
      '<div class="k-row" data-k="r2" style="justify-content:space-between"><span class="k-row">' + img('trophy-v2', 24) + '<b>Ranking score</b></span><b class="k-acc k-num" style="font-size:18px">+1,240</b></div>' +
      '<div class="k-row" data-k="r3" style="justify-content:space-between"><span class="k-row">' + img('chest-closed', 24) + '<b>Chest progress</b></span><b class="k-num">1/1,000 ✓</b></div></div>' +
      '<span class="k-btn" style="height:46px">Play again</span>';
  }
  function done(lines) {
    return '<div class="k-col" style="flex:1;align-items:center;justify-content:center;gap:16px;text-align:center">' + img('trophy-v2', 110, 'filter:drop-shadow(0 16px 30px rgba(255,207,74,.45))') +
      '<b class="k-h" style="font-size:24px">' + lines[0] + '</b><span class="k-m" style="font-size:14px">' + lines[1] + '</span>' +
      '<div class="k-row" style="gap:10px">' + img('stone', 40) + '<b>→</b>' + img('golddiamond', 40) + '<b>→</b>' + img('bluediamond', 40) + '</div></div>';
  }
  function popWin() {
    return '<div class="k-dim" data-k="dim" style="opacity:0"></div><div class="k-pop" data-k="pop" style="opacity:0">' + img('trophy-v2', 84) +
      '<b class="k-h">You won!</b><span class="k-m">Global ranking · #3</span><b class="k-gold" style="font-size:18px">500 Gold + 892 Iron</b><span class="k-btn" data-k="collect" style="height:40px;width:100%">Collect</span></div>';
  }

  /* ---- captions (the player's language; dashboard subtitles use en) ---- */
  var C = {
    play: { en: 'Play games on Home', fil: 'Maglaro ng games sa Home', id: 'Main game di Beranda', th: 'เล่นเกมที่หน้าหลัก', ms: 'Main permainan di Laman Utama', vi: 'Chơi game ở Trang chủ' },
    round: { en: 'Each round adds Points and ranking score', fil: 'Bawat round ay may Points at ranking score', id: 'Setiap ronde menambah Points dan skor peringkat', th: 'ทุกรอบได้ Points และคะแนนอันดับ', ms: 'Setiap pusingan menambah Points dan skor kedudukan', vi: 'Mỗi lượt cộng Points và điểm xếp hạng' },
    climb: { en: 'Climb the weekly ranking to win Gold', fil: 'Umakyat sa weekly ranking para manalo ng Gold', id: 'Naik peringkat mingguan untuk menang Gold', th: 'ไต่อันดับประจำสัปดาห์เพื่อรับ Gold', ms: 'Naik kedudukan mingguan untuk menang Gold', vi: 'Leo bảng xếp hạng tuần để nhận Gold' },
    change: { en: 'Change Points → Gold → Blue, then withdraw', fil: 'Palitan ang Points → Gold → Blue, saka i-withdraw', id: 'Tukar Points → Gold → Blue, lalu tarik', th: 'แลก Points → Gold → Blue แล้วถอน', ms: 'Tukar Points → Gold → Blue, kemudian keluarkan', vi: 'Đổi Points → Gold → Blue rồi rút' },
    daily: { en: 'Play every day — it all adds up', fil: 'Maglaro araw-araw — nadaragdagan lahat', id: 'Main setiap hari — semuanya bertambah', th: 'เล่นทุกวัน — สะสมเพิ่มขึ้นเรื่อยๆ', ms: 'Main setiap hari — semuanya bertambah', vi: 'Chơi mỗi ngày — tích lũy dần' },
    rf1: { en: 'On Home, tap the Pald Raffle card', fil: 'Sa Home, i-tap ang Pald Raffle card', id: 'Di Beranda, ketuk kartu Pald Raffle', th: 'ที่หน้าหลัก แตะการ์ด Pald Raffle', ms: 'Di Laman Utama, ketik kad Pald Raffle', vi: 'Ở Trang chủ, chạm thẻ Pald Raffle' },
    rf2: { en: 'Tap “Finish weekly goal”', fil: 'I-tap ang “Finish weekly goal”', id: 'Ketuk “Finish weekly goal”', th: 'แตะ “Finish weekly goal”', ms: 'Ketik “Finish weekly goal”', vi: 'Chạm “Finish weekly goal”' },
    rf3: { en: 'Finish all weekly tasks', fil: 'Tapusin lahat ng weekly tasks', id: 'Selesaikan semua tugas mingguan', th: 'ทำงานประจำสัปดาห์ให้ครบ', ms: 'Selesaikan semua tugasan mingguan', vi: 'Hoàn thành mọi nhiệm vụ tuần' },
    rf4: { en: 'Tap “Watch video & claim”', fil: 'I-tap ang “Watch video & claim”', id: 'Ketuk “Watch video & claim”', th: 'แตะ “Watch video & claim”', ms: 'Ketik “Watch video & claim”', vi: 'Chạm “Watch video & claim”' },
    rf5: { en: 'You’re in the raffle — good luck!', fil: 'Kasali ka na sa raffle — good luck!', id: 'Kamu sudah ikut undian — semoga beruntung!', th: 'คุณเข้าร่วมแล้ว — ขอให้โชคดี!', ms: 'Anda sudah menyertai cabutan — semoga berjaya!', vi: 'Bạn đã tham gia — chúc may mắn!' },
    g1: { en: 'Tap Daily goals on Home', fil: 'I-tap ang Daily goals sa Home', id: 'Ketuk Daily goals di Beranda', th: 'แตะ Daily goals ที่หน้าหลัก', ms: 'Ketik Daily goals di Laman Utama', vi: 'Chạm Daily goals ở Trang chủ' },
    g2: { en: 'Finish all 4 daily goals', fil: 'Tapusin ang 4 na daily goals', id: 'Selesaikan 4 target harian', th: 'ทำเป้าหมายรายวันครบ 4 อย่าง', ms: 'Selesaikan 4 matlamat harian', vi: 'Hoàn thành 4 mục tiêu ngày' },
    g3: { en: 'Watch a video to claim your reward', fil: 'Manood ng video para i-claim ang reward', id: 'Tonton video untuk klaim hadiah', th: 'ดูวิดีโอเพื่อรับรางวัล', ms: 'Tonton video untuk tuntut ganjaran', vi: 'Xem video để nhận thưởng' },
    g4: { en: 'Each day counts for your weekly goal', fil: 'Bawat araw ay bilang sa weekly goal mo', id: 'Setiap hari dihitung untuk target mingguan', th: 'ทุกวันนับรวมเป้าหมายรายสัปดาห์', ms: 'Setiap hari dikira untuk matlamat mingguan', vi: 'Mỗi ngày được tính vào mục tiêu tuần' },
    r1: { en: 'Tap Global ranking', fil: 'I-tap ang Global ranking', id: 'Ketuk Global ranking', th: 'แตะ Global ranking', ms: 'Ketik Global ranking', vi: 'Chạm Global ranking' },
    r2: { en: 'Ads from all players grow the prizes', fil: 'Lumalaki ang premyo sa ads ng lahat ng players', id: 'Iklan semua pemain menambah hadiah', th: 'โฆษณาของผู้เล่นทุกคนทำให้รางวัลเพิ่มขึ้น', ms: 'Iklan semua pemain menambah hadiah', vi: 'Quảng cáo của mọi người làm giải thưởng tăng' },
    r3: { en: 'Play ranked rounds to climb', fil: 'Maglaro ng ranked rounds para umakyat', id: 'Main ronde berperingkat untuk naik', th: 'เล่นรอบจัดอันดับเพื่อไต่ขึ้น', ms: 'Main pusingan berkedudukan untuk naik', vi: 'Chơi lượt xếp hạng để leo hạng' },
    r4: { en: 'Top players win Gold + Iron each week', fil: 'Ang top players ay nananalo ng Gold + Iron linggo-linggo', id: 'Pemain teratas menang Gold + Iron tiap minggu', th: 'ผู้เล่นอันดับต้นได้ Gold + Iron ทุกสัปดาห์', ms: 'Pemain teratas menang Gold + Iron setiap minggu', vi: 'Người dẫn đầu nhận Gold + Iron mỗi tuần' }
  };
  var countUp = function (n, a, b, steps) { var out = []; for (var i = 0; i <= steps; i++) out.push([a + (b - a) * i / steps, Math.round(n * i / steps) + '/' + n]); return out; };
  var fill = function (a, b) { return [[a, 'transform:scaleX(0)'], [b, 'transform:scaleX(1)', 'cubic-bezier(.3,.7,.3,1)']]; };

  var LIST = [
    { id: 'earn', icon: 'paldearn/images/icons/stone.webp',
      title: { en: 'How to Earn', fil: 'Paano Kumita', id: 'Cara Menghasilkan', th: 'วิธีหารายได้', ms: 'Cara Menjana', vi: 'Cách kiếm tiền' },
      sub: { en: 'Games → Points → Gold → Blue', fil: 'Games → Points → Gold → Blue', id: 'Game → Points → Gold → Blue', th: 'เกม → Points → Gold → Blue', ms: 'Permainan → Points → Gold → Blue', vi: 'Game → Points → Gold → Blue' },
      scenes: [
        { d: 4.2, face: function () { return home(); }, cap: C.play, cam: [[0, 0, 0, 1], [1.1, 'game', 1.55], [3.6, 'game', 1.55], [4.2, 0, 0, 1]], ring: [[1.3, 2.5, 'game', 4]], tap: [[2.6, 'play']] },
        { d: 3.8, enter: 'push', face: function () { return result(); }, cap: C.round, sw: { score: [[0, '0'], [0.5, '420'], [0.8, '860'], [1.1, '1,240']] },
          fx: { r1: [[1.2, 'opacity:0;transform:translateX(-12px)'], [1.5, 'opacity:1;transform:none']], r2: [[1.5, 'opacity:0;transform:translateX(-12px)'], [1.8, 'opacity:1;transform:none']], r3: [[1.8, 'opacity:0;transform:translateX(-12px)'], [2.1, 'opacity:1;transform:none']] },
          float: [[2.2, 'r1', '+120 Points']], cam: [[0, 0, 0, 1], [1.3, 'rw', 1.5], [3.4, 'rw', 1.5]] },
        { d: 4.2, enter: 'push', face: function () { return ranking(); }, cap: C.climb, cam: [[0, 0, 0, 1], [1.1, 'me', 1.45], [3.8, 'me', 1.45]], ring: [[1.2, 3.6, 'me', 3]],
          sw: { myrank: [[0, '#8'], [1.6, '#6'], [2.3, '#4'], [3, '#3']], myscore: [[0, '6,410'], [1.6, '7,520'], [2.3, '8,200'], [3, '8,760']], myrounds: [[0, '12 rounds'], [1.6, '18 rounds'], [2.3, '23 rounds'], [3, '27 rounds']] } },
        { d: 4.6, enter: 'push', face: function () { return wallet(); }, cap: C.change, cam: [[0, 0, 0, 1], [0.9, 'c1', 1.45], [2.6, 'c2', 1.45], [3.2, 'wd', 1.45], [4.4, 'wd', 1.45]],
          tap: [[1.4, 'c1'], [2.4, 'c2'], [3.7, 'wd']], sw: { wp: [[0, '10,120'], [1.5, '120']], wg: [[0, '11,200'], [1.5, '11,300'], [2.5, '11,200']], wb: [[0, '600'], [2.5, '700']] },
          ring: [[0.9, 2.8, 'c1', 4], [3.0, 4.4, 'wcard', 4]] },
        { d: 2.8, face: function () { return done(['Play · Rank · Withdraw', 'Pald Earn pays from the ads players watch']); }, cap: C.daily }
      ] },
    { id: 'raffle', icon: 'paldearn/images/icons/pald-raffle.webp',
      title: { en: 'How to join the Pald Raffle', fil: 'Paano sumali sa Pald Raffle', id: 'Cara ikut Pald Raffle', th: 'วิธีเข้าร่วม Pald Raffle', ms: 'Cara menyertai Pald Raffle', vi: 'Cách tham gia Pald Raffle' },
      sub: { en: 'Free ticket from your weekly goals', fil: 'Libreng ticket mula sa weekly goals', id: 'Tiket gratis dari target mingguan', th: 'ตั๋วฟรีจากเป้าหมายรายสัปดาห์', ms: 'Tiket percuma dari matlamat mingguan', vi: 'Vé miễn phí từ mục tiêu tuần' },
      scenes: [
        { d: 3.8, face: function () { return home(); }, cap: C.rf1, cam: [[0, 0, 0, 1], [1.0, 'fab', 1.75], [3.4, 'fab', 1.75]], ring: [[1.2, 2.6, 'fab', 4]], tap: [[2.6, 'fab', -20, 0]] },
        { d: 3.8, enter: 'push', face: function () { return raffle(false); }, cap: C.rf2, cam: [[0, 0, 0, 1], [1.0, 'free', 1.55], [3.4, 'free', 1.55]], ring: [[1.2, 2.6, 'fin', 4]], tap: [[2.6, 'fin']] },
        { d: 5, enter: 'push', face: function () { return goals('weekly', WEEK, false, claimBox(0, 5, false)); }, cap: C.rf3, cam: [[0, 0, 0, 1], [0.8, 'g2', 1.3], [4.6, 'g2', 1.3]],
          sw: { c0: countUp(70, 0.9, 1.6, 4), c1: countUp(40, 1.5, 2.2, 4), c2: countUp(6, 2.1, 2.8, 3), c3: countUp(6, 2.7, 3.4, 3), c4: countUp(40, 3.3, 4.0, 4), all: [[0, '0/5'], [1.6, '1/5'], [2.2, '2/5'], [2.8, '3/5'], [3.4, '4/5'], [4.0, '5/5']] },
          fx: { b0: fill(0.9, 1.6), b1: fill(1.5, 2.2), b2: fill(2.1, 2.8), b3: fill(2.7, 3.4), b4: fill(3.3, 4.0),
            claim: [[0, 'opacity:.45;filter:grayscale(.4)'], [4.0, 'opacity:.45;filter:grayscale(.4)'], [4.2, 'opacity:1;filter:none']] },
          tap: [[0.85, 'go0'], [1.45, 'go1'], [2.05, 'go2'], [2.65, 'go3'], [3.25, 'go4']] },
        { d: 4.8, face: function () { return goals('weekly', WEEK, true, claimBox(5, 5, true)) + adLayer(); }, cap: C.rf4, cam: [[0, 'g2', 1.3], [0.6, 'claim', 1.6], [1.8, 'claim', 1.6], [2.3, 0, 0, 1]],
          tap: [[1.4, 'claim']], ring: [[0.6, 1.5, 'claim', 4]],
          fx: { ad: [[1.8, 'opacity:0'], [2.1, 'opacity:1'], [3.9, 'opacity:1'], [4.2, 'opacity:0']], adbar: fill(2.1, 3.8) },
          float: [[4.1, 'box', '+1 Pald Raffle ticket']] },
        { d: 3.6, enter: 'pop', face: function () { return raffle(true); }, cap: C.rf5, cam: [[0, 0, 0, 1], [1.0, 'free', 1.5], [3.4, 'free', 1.5]], confetti: 0.5,
          sw: { joined: [[0, '128'], [0.6, '129']] }, ring: [[1.1, 3.4, 'free', 4]] }
      ] },
    { id: 'goals', icon: 'paldearn/images/icons/daily-goals-v2.webp',
      title: { en: 'Daily goals', fil: 'Daily goals', id: 'Target harian', th: 'เป้าหมายรายวัน', ms: 'Matlamat harian', vi: 'Mục tiêu hằng ngày' },
      sub: { en: '4 tasks a day for Points, XP and a star', fil: '4 na task araw-araw para sa Points, XP at star', id: '4 tugas sehari untuk Points, XP dan bintang', th: '4 งานต่อวัน รับ Points, XP และดาว', ms: '4 tugasan sehari untuk Points, XP dan bintang', vi: '4 nhiệm vụ mỗi ngày nhận Points, XP và sao' },
      scenes: [
        { d: 3.4, face: function () { return home(); }, cap: C.g1, cam: [[0, 0, 0, 1], [0.9, 'goals', 1.75], [3.0, 'goals', 1.75]], ring: [[1.1, 2.3, 'goals', 4]], tap: [[2.3, 'view']] },
        { d: 4.8, enter: 'push', face: function () { return goals('daily', DAY, false, claimBox(0, 4, false, true)); }, cap: C.g2, cam: [[0, 0, 0, 1], [0.8, 'g1', 1.35], [4.4, 'g1', 1.35]],
          sw: { c0: countUp(30, 0.8, 1.6, 3), c1: countUp(15, 1.6, 2.4, 3), c2: countUp(5, 2.4, 3.2, 5), c3: [[0, '0/1'], [3.8, '1/1']], all: [[0, '0/4'], [1.6, '1/4'], [2.4, '2/4'], [3.2, '3/4'], [3.8, '4/4']] },
          fx: { b0: fill(0.8, 1.6), b1: fill(1.6, 2.4), b2: fill(2.4, 3.2), b3: fill(3.4, 3.8), claim: [[0, 'opacity:.45;filter:grayscale(.4)'], [3.8, 'opacity:.45;filter:grayscale(.4)'], [4.0, 'opacity:1;filter:none']] },
          tap: [[0.75, 'go0'], [1.55, 'go1'], [2.35, 'go2'], [3.35, 'go3']] },
        { d: 4.4, face: function () { return goals('daily', DAY, true, claimBox(4, 4, true, true)) + adLayer(); }, cap: C.g3, cam: [[0, 'g1', 1.35], [0.5, 'claim', 1.55], [1.4, 'claim', 1.55], [1.9, 0, 0, 1]],
          tap: [[1.1, 'claim']], ring: [[0.5, 1.2, 'claim', 4]], fx: { ad: [[1.5, 'opacity:0'], [1.8, 'opacity:1'], [3.2, 'opacity:1'], [3.5, 'opacity:0']], adbar: fill(1.8, 3.1) },
          float: [[3.6, 'box', '+500 Points · +100 XP · ★']] },
        { d: 4, enter: 'fade', face: function () { return goals('weekly', WEEK, false, claimBox(0, 5, false)); }, cap: C.g4,
          cam: [[0, 0, 0, 1], [0.8, 'g2', 1.6], [3.6, 'g2', 1.6]], ring: [[1.0, 3.6, 'g2', 2]], sw: { c2: [[0, '0/6'], [1.6, '1/6']] }, fx: { b2: [[1.6, 'transform:scaleX(0)'], [2.0, 'transform:scaleX(.167)']] } }
      ] },
    { id: 'rank', icon: 'paldearn/images/icons/trophy-v2.webp',
      title: { en: 'Weekly rankings', fil: 'Weekly rankings', id: 'Peringkat mingguan', th: 'อันดับประจำสัปดาห์', ms: 'Kedudukan mingguan', vi: 'Bảng xếp hạng tuần' },
      sub: { en: 'Prizes grow with every ad watched', fil: 'Lumalaki ang premyo sa bawat ad', id: 'Hadiah bertambah setiap iklan ditonton', th: 'รางวัลเพิ่มขึ้นทุกครั้งที่ดูโฆษณา', ms: 'Hadiah bertambah setiap iklan ditonton', vi: 'Giải thưởng tăng theo mỗi quảng cáo' },
      scenes: [
        { d: 3.4, face: function () { return home(); }, cap: C.r1, cam: [[0, 0, 0, 1], [0.9, 'glob', 1.8], [3.0, 'glob', 1.8]], ring: [[1.1, 2.3, 'glob', 4]], tap: [[2.3, 'glob']] },
        { d: 4.2, enter: 'push', face: function () { return ranking(); }, cap: C.r2, cam: [[0, 0, 0, 1], [0.9, 'pool', 1.6], [3.8, 'pool', 1.6]],
          sw: { pool: [[0, '40,028.2'], [1.4, '40,031.0'], [2.2, '40,034.6'], [3.0, '40,039.1']], ads: [[0, '21'], [1.4, '24'], [2.2, '28'], [3.0, '33']] },
          ring: [[1.0, 3.6, 'pool', 4]] },
        { d: 4.4, face: function () { return ranking(); }, cap: C.r3, cam: [[0, 'pool', 1.6], [0.6, 'me', 1.5], [4.0, 'me', 1.5]],
          sw: { myrank: [[0, '#8'], [1.4, '#6'], [2.3, '#4'], [3.2, '#3']], myscore: [[0, '6,410'], [1.4, '7,520'], [2.3, '8,200'], [3.2, '8,760']], myrounds: [[0, '12 rounds'], [1.4, '18 rounds'], [2.3, '23 rounds'], [3.2, '27 rounds']] },
          ring: [[1.0, 3.9, 'me', 3]] },
        { d: 4.2, face: function () { return ranking({ pop: popWin() }); }, cap: C.r4, cam: [[0, 0, 0, 1], [1.2, 'pop', 1.35], [3.8, 'pop', 1.35]],
          fx: { dim: [[0.4, 'opacity:0'], [0.8, 'opacity:1']], pop: [[0.5, 'opacity:0;transform:scale(.85)'], [0.95, 'opacity:1;transform:scale(1)', 'cubic-bezier(.2,1.4,.4,1)']] }, confetti: 1.0, tap: [[3.2, 'collect']] }
      ] }
  ];

  T.define('paldearn', { name: 'Pald Earn', theme: 'pe', logo: 'paldearn/images/logo-64.png', handle: '@paldearn_bot', outro: 'Play Pald Earn in Telegram', kit: null, list: LIST });
  // Bot buttons (startapp=tutorial) are handled by loader.js: it shows where the tutorials are, then opens this page.
})();

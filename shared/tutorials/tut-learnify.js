/* Learnify tutorials (owner, 2026-11-25) for shared/tutorials/tutor.js — Home, Quiz, Daily Mission, Weekly Task,
   Waiz Cash and Rankings rebuilt with Learnify's icons, colours and wording. The Weekly Task tutorial follows the owner's
   scenes (Home › Weekly Task › Daily Mission done › back: it counts › all done › claim). Waiz Cash is shown as it works
   now: earn it, then withdraw from 500 WC — no conversion steps. */
(function () {
  'use strict';
  var T = window.WaizTutor; if (!T) return;
  var I = function (n) { return T.asset('learnify/images/icons/' + n + '.webp'); };
  var img = function (n, s, st) { return '<img src="' + I(n) + '" width="' + s + '" height="' + s + '" alt=""' + (st ? ' style="' + st + '"' : '') + '>'; };
  var LOGO = T.asset('learnify/images/learnify-logo-64.png'), HERO = T.asset('learnify/images/learnify-quiz-hero.webp');
  var BACK = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>';
  var SND = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#fff" stroke-width="2" stroke-linejoin="round"><path d="M4 9h4l5-4v14l-5-4H4z"/><path d="M17 9a4 4 0 0 1 0 6"/></svg>';
  // Progress ring: an SVG stroke (dash offset animates smoothly; a gradient would jump). Circumference 2π·15.5 = 97.4.
  var ring = function (key, p, label) { return '<span class="k-ring2"><svg viewBox="0 0 36 36"><circle cx="18" cy="18" r="15.5" class="k-rbg"/><circle cx="18" cy="18" r="15.5" class="k-rfg" data-k="' + key + '" style="stroke-dashoffset:' + (97.4 * (1 - p)).toFixed(1) + '"/></svg><b>' + label + '</b></span>'; };
  var CHECK = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';

  /* ---- face kit ---- */
  function hdr() {
    return '<div class="k-row lf-hdr"><img class="lf-av" src="' + LOGO + '" alt=""><div class="k-col k-grow" style="gap:1px"><span class="k-row" style="gap:6px"><b class="k-t">demo_local</b><span class="lf-badge">Beginner</span></span><span class="k-m">@demo_local</span></div>' +
      '<span class="lf-sq">' + SND + '</span><span class="lf-sq">🔔</span></div>';
  }
  function ledger(o) {
    o = o || {};
    return '<div class="k-card k-row lf-ledger"><span class="k-row k-grow" data-k="lpts">' + img('point', 26) + '<span class="k-col" style="gap:0"><b class="k-gold k-num"><span data-sw="lp">' + (o.pts || '528,351') + '</span></b><small class="k-m">points</small></span></span>' +
      '<i class="lf-vr"></i><span class="k-row k-grow"><b style="color:#5aa9ff;font-size:18px">⚡</b><span class="k-col" style="gap:0"><b class="k-num">25 / 25</b><small class="k-m">BrainPass</small></span></span>' +
      '<i class="lf-vr"></i><span class="k-row k-grow" data-k="lwc">' + img('waizcash', 26) + '<span class="k-col" style="gap:0"><b class="k-cash k-num"><span data-sw="lw">' + (o.wc || '$1.00') + '</span></b><small class="k-m">Waiz Cash</small></span></span></div>';
  }
  function home(o) {
    o = o || {};
    return hdr() + ledger(o) +
      '<div class="k-row" style="height:300px;gap:8px;align-items:stretch">' +
      '<div class="k-card lf-rail"><span data-k="rev">' + img('reviewer', 40) + '<b>Reviewer</b></span><span data-k="code">' + img('getcode', 40) + '<b>Get Code</b></span>' +
      '<span data-k="inv">' + img('invite', 40) + '<b>Invite</b></span><span data-k="rank">' + img('ranking', 40) + '<b>Rankings</b></span></div>' +
      '<div class="k-col k-grow" style="gap:8px"><div class="lf-tabs"><span class="is-on">Quiz</span><span>Exam</span><span>1v1</span></div>' +
      '<div class="k-card k-col lf-quiz" data-k="quiz"><img src="' + HERO + '" alt="" style="width:128px;height:98px;object-fit:contain"><b class="k-h">Take a Quiz</b>' +
      '<span class="k-m">20 questions · <b class="k-gold">+50</b></span><span class="k-btn" data-k="play" style="width:100%;height:42px">▶ Play &amp; Earn</span></div></div></div>' +
      '<div class="k-card k-row" style="height:48px">' + img('exam', 30) + '<div class="k-col k-grow" style="gap:0"><b>Weekly Exam</b><span class="k-m">Today</span></div><b class="k-m">›</b></div>' +
      '<div class="k-card k-row" data-k="dm" style="height:48px">' + img('dailymission', 30) + '<div class="k-col k-grow" style="gap:0"><b>Daily Mission</b><span class="k-m"><span data-sw="dmh">' + (o.dm || '0 / 100 ★ · 0%') + '</span></span></div><span class="k-btn is-sm is-soft" data-k="dmv">View</span></div>' +
      '<div class="k-card k-row lf-dock" data-k="wt">' + img('chest', 34) + '<div class="k-col k-grow" style="gap:5px"><b>Weekly Task <span data-sw="wth">' + (o.wt || '0 / 5') + '</span></b><div class="k-bar"><i data-k="wtb" style="--p:' + (o.wtp || 0) + '"></i></div></div>' +
      '<span class="lf-more"><b>More ⌄</b><small class="k-m">Bonus · Tricks</small></span><span class="lf-wcb">' + img('waizcash', 14) + '+30</span></div>';
  }
  function panel(title, inner, o) {
    o = o || {};
    return hdr() + ledger(o) + '<div class="lf-panel"><div class="k-row" style="height:42px"><span class="lf-sq" data-k="back">' + BACK + '</span><b class="k-t" style="font-size:18px">' + title + '</b></div>' + inner + '</div>';
  }
  var TASKS = [['Answer 120 correct in a day', 'Today 0/120 correct', '6', '×', 'Play quiz ›'], ['Finish the Daily Mission', 'Reach 100% each day', '6', '×', 'Open mission ›'],
    ['Collect 6,000 points', 'This week', '6k', '', 'Earn points ›'], ['Take Exam or Top 30', 'Exam on Sunday or Top 30', '1', '×', 'Take exam ›'], ['Complete 30 AdsGram sponsor tasks', 'This week', '30', '×', 'Open task ›']];
  function season(state) {
    state = state || {};
    var done = state.done || [];
    var h = '<div class="k-card k-row lf-hero" data-k="hero">' + ring('ring', state.ring || 0, '<span data-sw="rt">' + (state.rt || '0/5') + '</span>') + '' +
      '<div class="k-col k-grow" style="gap:3px"><b class="k-t">Weekly Task <span class="lf-live">LIVE</span></b><span class="k-m">Finish required tasks this week</span>' +
      '<span class="lf-ends">⏱ Ends in 4d 4h</span></div><span class="lf-rw" data-k="rw">' + img('waizcash', 18) + '<b class="k-cash">+30</b></span></div>' +
      (state.claim ? '<span class="k-btn lf-claim" data-k="claim">' + img('waizcash', 18) + ' Claim +30 Waiz Cash</span>' : '') + '<div class="k-col" style="gap:6px">';
    TASKS.forEach(function (t, i) {
      var full = !!done[i];
      h += '<div class="k-card lf-task' + (full ? ' is-done' : '') + '" data-k="t' + i + '"><div class="k-row" style="justify-content:space-between"><b>' + t[0] + '</b>' +
        '<b class="k-gold k-num"><span data-sw="tc' + i + '">' + (full ? t[2] + ' / ' + t[2] : '0 / ' + t[2]) + '</span> ' + t[3] + '</b></div>' +
        '<span class="k-m">' + t[1] + '</span><div class="k-bar"><i data-k="tb' + i + '" style="--p:' + (full ? 1 : 0) + '"></i></div>' +
        (full ? '<span class="lf-ok">' + CHECK + ' Done</span>' : '<span class="lf-go" data-k="tg' + i + '">' + t[4] + '</span>') + '</div>';
    });
    return h + '</div>';
  }
  var MISSIONS = [['Daily check-in', '+15'], ['Answer 20 correct', '+25'], ['Watch 5 ads', '+20'], ['Collect a code', '+20'], ['Play a 1v1', '+20']];
  function daily(o) {
    o = o || {};
    var h = '<div class="k-card k-row" data-k="mp" style="gap:12px">' + ring('mring', o.p || 0, '<span data-sw="mpct">' + (o.pct || '0%') + '</span>') + '' +
      '<div class="k-col" style="gap:2px"><span class="k-acc" style="font-size:11px;font-weight:800;letter-spacing:.6px">MISSION PROGRESS</span><b class="k-t"><span data-sw="mstar">' + (o.star || '0') + '</span> / 100 ★</b><span class="k-m">Finish missions to unlock rewards</span></div></div>' +
      '<div class="lf-miles">' + ['10%|+20', '25%|+30', '50%|+50', '75%|+50', '100%|+80'].map(function (m, i) { var x = m.split('|'); return '<span data-k="ms' + i + '"><b>' + x[0] + '</b><small>' + img('point', 12) + x[1] + '</small></span>'; }).join('') + '</div>' +
      '<span class="k-m" style="font-weight:800;letter-spacing:.6px">DAILY MISSIONS</span><div class="k-col" style="gap:7px">';
    MISSIONS.forEach(function (m, i) {
      h += '<div class="k-card k-row lf-mis" data-k="m' + i + '"><div class="k-col k-grow" style="gap:5px"><b>' + m[0] + '</b><div class="k-bar is-ok"><i data-k="mb' + i + '" style="--p:' + (o.all ? 1 : 0) + '"></i></div></div><span class="lf-star">' + m[1] + ' ★</span></div>';
    });
    return h + '</div>';
  }
  function cash(o) {
    o = o || {};
    return '<div class="k-card k-col lf-wcc" data-k="wcbal"><span class="k-row" style="gap:6px">' + img('waizcash', 22) + '<span class="k-m" style="letter-spacing:1.5px;font-weight:800">WAIZ CASH</span></span>' +
      '<b class="k-num" style="font-size:34px;font-weight:600"><span data-sw="wcn">' + (o.wc || '120') + '</span> <span class="k-cash" style="font-size:20px">WC</span></b>' +
      '<span class="k-cash"><span data-sw="wcu">' + (o.usd || '≈ $0.12') + '</span></span><div class="k-sep"></div><span class="k-row" style="justify-content:space-between;font-size:12px"><span>1,000 WC = <b>$1</b></span><span>Today <b class="k-cash" data-sw="wct">+0</b></span></span></div>' +
      '<div class="k-row" style="justify-content:space-between"><b class="k-m" style="letter-spacing:1px">WITHDRAW</b><span class="k-m">GCash, Maya, PayPal or USDT on TON</span></div>' +
      '<div class="lf-amts"><span data-k="a1" class="lf-amt"><b>$0.50</b><small>500 WC</small></span><span class="lf-amt is-off"><b>$1</b><small>need 1,000</small></span><span class="lf-amt is-off"><b>$2</b><small>need 2,000</small></span></div>' +
      '<div class="k-row" style="gap:8px"><div class="k-card k-row k-grow" data-k="e1">' + img('chest', 26) + '<div class="k-col" style="gap:0"><b>Weekly Task</b><span class="k-m">finish all tasks</span></div><b class="k-cash">+30</b></div>' +
      '<div class="k-card k-row k-grow" data-k="e2">' + img('dailymission', 26) + '<div class="k-col" style="gap:0"><b>Daily 5/5</b><span class="k-m">every day</span></div><b class="k-cash">+10</b></div></div>' +
      '<div class="k-row" style="gap:8px"><div class="k-card k-row k-grow" data-k="e3">' + img('invite', 26) + '<div class="k-col" style="gap:0"><b>Invite</b><span class="k-m">friends who play</span></div><b class="k-cash">+50</b></div>' +
      '<div class="k-card k-row k-grow" data-k="e4">' + img('ranking', 26) + '<div class="k-col" style="gap:0"><b>Rankings</b><span class="k-m">Top 30 prizes</span></div><b class="k-cash">WC</b></div></div>' +
      '<span class="k-btn is-gold' + (o.ready ? '' : ' is-off') + '" data-k="wd" style="height:46px">→ Withdraw $0.50</span>' +
      '<span class="k-m" style="text-align:center">Sent to your wallet after review · one withdrawal a day</span>';
  }
  function rank(o) {
    o = o || {};
    var rows = [['M', 'Mara', '1,240'], ['J', 'Jun', '1,105'], ['E', 'Ella', '980'], ['R', 'Rico', '920']];
    var h = '<div class="lf-tabs" style="height:40px"><span class="is-on">This week</span><span>Last week</span></div>' +
      '<div class="k-card k-col" data-k="league" style="gap:4px"><span class="k-row" style="justify-content:space-between"><b class="k-acc" style="font-size:11px;letter-spacing:1px">⚡ QUIZ LEAGUE</b><span class="lf-pill">⏱ 4d 04h</span></span>' +
      '<b class="k-h">Nov 23 – Nov 29</b><span class="k-m">Your own correct answers this week decide your place.</span></div>' +
      '<div class="k-card k-col lf-grow" data-k="grow" style="gap:6px"><b>Prizes grow with ads</b><span class="k-m">Each ad adds to the prizes below</span>' +
      '<span class="k-m"><b class="k-gold" data-sw="pp">2,400</b> Points + <b class="k-cash" data-sw="pw">1.20</b> Waiz Cash in this week’s pool</span>' +
      '<span class="k-btn is-gold" data-k="wad" style="height:38px">▶ Watch ad = +9 to the prizes</span></div><div class="k-col" style="gap:6px">';
    rows.forEach(function (r, i) { h += '<div class="k-card k-row lf-rk"><b class="lf-pl">' + (i + 1) + '</b><span class="lf-ava">' + r[0] + '</span><b class="k-grow">' + r[1] + '</b><b class="k-num">' + r[2] + '</b></div>'; });
    return h + '</div><div class="lf-me" data-k="me"><b class="lf-pl" style="font-size:18px"><span data-sw="mr">#41</span></b><img class="lf-av" src="' + LOGO + '" alt="" style="width:34px;height:34px"><div class="k-col k-grow" style="gap:1px"><b>You · <span data-sw="mc">400</span> correct</b><small class="k-m"><span data-sw="mt">Top 30 wins prizes</span></small></div><span class="k-btn is-sm">▶ Play</span></div>' + (o.pop || '');
  }
  function quiz(o) {
    o = o || {};
    return '<div class="k-row" style="height:40px;justify-content:space-between"><span class="lf-sq">✕</span><b>Question <span data-sw="qn">7</span> / 20</b><span class="lf-pill" style="color:var(--a-gold)">' + img('point', 14) + ' <span data-sw="qp">+30</span></span></div>' +
      '<div class="k-bar" style="height:8px"><i data-k="qt" style="--p:1;background:linear-gradient(90deg,#3f7dff,#7fb0ff)"></i></div>' +
      '<div class="k-card k-col lf-q" style="gap:10px;align-items:center;text-align:center;padding:20px 14px"><span class="k-m">General knowledge</span><b class="k-h" style="font-size:21px">Which planet is the largest in our solar system?</b></div>' +
      '<div class="k-col" style="gap:9px">' + ['Mars', 'Jupiter', 'Venus', 'Mercury'].map(function (a, i) { return '<span class="lf-ans" data-k="ans' + i + '"><i>' + 'ABCD'[i] + '</i>' + a + '</span>'; }).join('') + '</div>';
  }
  function points() {
    return '<div class="k-card k-col lf-pts" data-k="pbal" style="gap:6px"><span class="k-row" style="justify-content:space-between"><span class="k-row">' + img('point', 26) + '<b class="k-gold">Points balance</b></span><span class="lf-pill">60,000 = $1</span></span>' +
      '<b class="k-gold k-num" style="font-size:34px;font-weight:900">528,351</b><span class="k-m">≈ $8.81</span>' +
      '<div class="k-card2 k-col" style="gap:6px"><span class="k-row" style="justify-content:space-between"><b class="k-ok">Ready to redeem</b><b class="k-gold">100%</b></span><div class="k-bar is-ok"><i style="--p:1"></i></div><span class="k-m">Your balance clears the 30,000-point minimum.</span></div></div>' +
      '<div class="k-row" style="gap:8px"><span class="k-card k-col k-grow lf-tile" data-k="redeem">' + img('cashouts', 30) + '<b>Redeem</b></span><span class="k-card k-col k-grow lf-tile">💳<b>Wallet</b></span><span class="k-card k-col k-grow lf-tile">🕘<b>History</b></span></div>' +
      '<div class="k-card k-col" style="gap:8px" data-k="rd"><b>Redeem points</b><span class="k-m">GCash · Maya · PayPal · USDT on TON</span><span class="k-btn is-gold" data-k="rdb" style="height:44px">Redeem $8.81</span></div>';
  }
  function popTop() {
    return '<div class="k-dim" data-k="dim" style="opacity:0"></div><div class="k-pop" data-k="pop" style="opacity:0">' + img('ranking', 80) + '<b class="k-h">Top 30 this week!</b>' +
      '<span class="k-m">Quiz League · #12</span><b style="font-size:17px"><span class="k-gold">+3,000 Points</span> · <span class="k-cash">+20 WC</span></b><span class="k-btn" data-k="collect" style="height:40px;width:100%">Collect</span></div>';
  }

  var C = {
    e1: { en: 'Tap Play & Earn to take a quiz', fil: 'I-tap ang Play & Earn para mag-quiz', id: 'Ketuk Play & Earn untuk kuis', th: 'แตะ Play & Earn เพื่อเล่นควิซ', ms: 'Ketik Play & Earn untuk kuiz', vi: 'Chạm Play & Earn để làm quiz' },
    e2: { en: 'Correct answers earn Points', fil: 'May Points ang bawat tamang sagot', id: 'Jawaban benar memberi Points', th: 'ตอบถูกได้ Points', ms: 'Jawapan betul memberi Points', vi: 'Trả lời đúng được Points' },
    e3: { en: 'Finish the Daily Mission for bonus rewards', fil: 'Tapusin ang Daily Mission para sa bonus', id: 'Selesaikan Daily Mission untuk bonus', th: 'ทำ Daily Mission ให้ครบเพื่อรับโบนัส', ms: 'Selesaikan Daily Mission untuk bonus', vi: 'Hoàn thành Daily Mission để nhận thưởng thêm' },
    e4: { en: 'Weekly Task and Rankings pay Waiz Cash', fil: 'May Waiz Cash ang Weekly Task at Rankings', id: 'Weekly Task dan Rankings memberi Waiz Cash', th: 'Weekly Task และ Rankings ให้ Waiz Cash', ms: 'Weekly Task dan Rankings memberi Waiz Cash', vi: 'Weekly Task và Rankings trả Waiz Cash' },
    e5: { en: 'Redeem your Points for cash', fil: 'I-redeem ang Points mo bilang pera', id: 'Tukarkan Points jadi uang', th: 'แลก Points เป็นเงิน', ms: 'Tebus Points anda sebagai wang', vi: 'Đổi Points thành tiền' },
    w1: { en: 'Open the Weekly Task on Home', fil: 'Buksan ang Weekly Task sa Home', id: 'Buka Weekly Task di Beranda', th: 'เปิด Weekly Task ที่หน้าหลัก', ms: 'Buka Weekly Task di Laman Utama', vi: 'Mở Weekly Task ở Trang chủ' },
    w2: { en: 'Each task counts once a day', fil: 'Isang beses kada araw nabibilang ang bawat task', id: 'Setiap tugas dihitung sekali sehari', th: 'แต่ละงานนับวันละครั้ง', ms: 'Setiap tugasan dikira sekali sehari', vi: 'Mỗi nhiệm vụ tính một lần mỗi ngày' },
    w3: { en: 'Complete today’s Daily Mission', fil: 'Tapusin ang Daily Mission ngayong araw', id: 'Selesaikan Daily Mission hari ini', th: 'ทำ Daily Mission ของวันนี้ให้ครบ', ms: 'Selesaikan Daily Mission hari ini', vi: 'Hoàn thành Daily Mission hôm nay' },
    w4: { en: 'Back in Weekly Task, it counts: 1 / 6', fil: 'Sa Weekly Task, bilang na: 1 / 6', id: 'Di Weekly Task, terhitung: 1 / 6', th: 'กลับมาที่ Weekly Task นับเป็น 1 / 6', ms: 'Di Weekly Task, dikira: 1 / 6', vi: 'Quay lại Weekly Task, đã tính: 1 / 6' },
    w5: { en: 'Finish every task, then claim Waiz Cash', fil: 'Tapusin lahat ng task, saka i-claim ang Waiz Cash', id: 'Selesaikan semua tugas, lalu klaim Waiz Cash', th: 'ทำทุกงานให้ครบ แล้วรับ Waiz Cash', ms: 'Selesaikan semua tugasan, kemudian tuntut Waiz Cash', vi: 'Hoàn thành hết rồi nhận Waiz Cash' },
    c1: { en: 'Open Waiz Cash', fil: 'Buksan ang Waiz Cash', id: 'Buka Waiz Cash', th: 'เปิด Waiz Cash', ms: 'Buka Waiz Cash', vi: 'Mở Waiz Cash' },
    c2: { en: 'You can withdraw from 500 WC ($0.50)', fil: 'Puwedeng mag-withdraw mula 500 WC ($0.50)', id: 'Bisa tarik mulai 500 WC ($0.50)', th: 'ถอนได้ตั้งแต่ 500 WC ($0.50)', ms: 'Boleh keluarkan dari 500 WC ($0.50)', vi: 'Rút từ 500 WC ($0.50)' },
    c3: { en: 'Weekly Task, Daily, Invites and Rankings add Waiz Cash', fil: 'Nagdadagdag ng Waiz Cash ang Weekly Task, Daily, Invites at Rankings', id: 'Weekly Task, Daily, Undangan dan Rankings menambah Waiz Cash', th: 'Weekly Task, Daily, ชวนเพื่อน และ Rankings เพิ่ม Waiz Cash', ms: 'Weekly Task, Daily, Jemputan dan Rankings menambah Waiz Cash', vi: 'Weekly Task, Daily, Mời bạn và Rankings cộng Waiz Cash' },
    c4: { en: 'Pick an amount and tap Withdraw', fil: 'Pumili ng halaga at i-tap ang Withdraw', id: 'Pilih jumlah lalu ketuk Withdraw', th: 'เลือกจำนวนแล้วแตะ Withdraw', ms: 'Pilih jumlah dan ketik Withdraw', vi: 'Chọn số tiền rồi chạm Withdraw' },
    c5: { en: 'Sent to GCash, Maya, PayPal or USDT on TON', fil: 'Ipapadala sa GCash, Maya, PayPal o USDT on TON', id: 'Dikirim ke GCash, Maya, PayPal atau USDT on TON', th: 'ส่งไป GCash, Maya, PayPal หรือ USDT on TON', ms: 'Dihantar ke GCash, Maya, PayPal atau USDT on TON', vi: 'Gửi về GCash, Maya, PayPal hoặc USDT on TON' },
    r1: { en: 'Tap Rankings', fil: 'I-tap ang Rankings', id: 'Ketuk Rankings', th: 'แตะ Rankings', ms: 'Ketik Rankings', vi: 'Chạm Rankings' },
    r2: { en: 'Correct answers this week decide your place', fil: 'Ang tamang sagot ngayong linggo ang batayan ng puwesto mo', id: 'Jawaban benar minggu ini menentukan posisimu', th: 'จำนวนข้อที่ตอบถูกสัปดาห์นี้กำหนดอันดับ', ms: 'Jawapan betul minggu ini menentukan kedudukan', vi: 'Số câu đúng trong tuần quyết định thứ hạng' },
    r3: { en: 'Every ad watched grows the prizes', fil: 'Lumalaki ang premyo sa bawat ad na napanood', id: 'Setiap iklan menambah hadiah', th: 'ทุกโฆษณาที่ดูทำให้รางวัลเพิ่มขึ้น', ms: 'Setiap iklan menambah hadiah', vi: 'Mỗi quảng cáo làm giải thưởng tăng' },
    r4: { en: 'Top 30 win Points + Waiz Cash', fil: 'Ang Top 30 ay nananalo ng Points + Waiz Cash', id: 'Top 30 menang Points + Waiz Cash', th: 'Top 30 ได้ Points + Waiz Cash', ms: 'Top 30 menang Points + Waiz Cash', vi: 'Top 30 nhận Points + Waiz Cash' }
  };
  var fill = function (a, b) { return [[a, 'transform:scaleX(0)'], [b, 'transform:scaleX(1)', 'cubic-bezier(.3,.7,.3,1)']]; };
  var ringTo = function (a, b, p0, p1) { return [[a, 'stroke-dashoffset:' + (97.4 * (1 - p0)).toFixed(1)], [b, 'stroke-dashoffset:' + (97.4 * (1 - p1)).toFixed(1), 'cubic-bezier(.3,.7,.3,1)']]; };

  var LIST = [
    { id: 'earn', icon: 'learnify/images/icons/point.webp',
      title: { en: 'How to Earn', fil: 'Paano Kumita', id: 'Cara Menghasilkan', th: 'วิธีหารายได้', ms: 'Cara Menjana', vi: 'Cách kiếm tiền' },
      sub: { en: 'Quizzes → Points → cash', fil: 'Quiz → Points → pera', id: 'Kuis → Points → uang', th: 'ควิซ → Points → เงิน', ms: 'Kuiz → Points → wang', vi: 'Quiz → Points → tiền' },
      scenes: [
        { d: 3.8, face: function () { return home(); }, cap: C.e1, cam: [[0, 0, 0, 1], [1.0, 'quiz', 1.6], [3.4, 'quiz', 1.6]], ring: [[1.2, 2.6, 'play', 4]], tap: [[2.6, 'play']] },
        { d: 4.4, enter: 'push', face: function () { return quiz(); }, cap: C.e2, cam: [[0, 0, 0, 1], [0.9, 'ans1', 1.45], [3.9, 'ans1', 1.45]], tap: [[1.6, 'ans1']],
          fx: { ans1: [[1.7, 'background:var(--a-card);border-color:var(--a-line)'], [1.95, 'background:rgba(61,220,151,.22);border-color:#3ddc97']], qt: [[0, 'transform:scaleX(1)'], [4.4, 'transform:scaleX(.2)']] },
          sw: { qp: [[0, '+30'], [2.0, '+35']] }, float: [[2.0, 'ans1', '+5 Points']] },
        { d: 4.4, enter: 'push', face: function () { return panel('Daily Mission', daily()); }, cap: C.e3, cam: [[0, 0, 0, 1], [0.8, 'mp', 1.5], [4.0, 'mp', 1.5]],
          sw: { mstar: [[0, '0'], [1.0, '15'], [1.6, '40'], [2.2, '60'], [2.8, '80'], [3.3, '100']], mpct: [[0, '0%'], [1.0, '15%'], [1.6, '40%'], [2.2, '60%'], [2.8, '80%'], [3.3, '100%']] },
          fx: { mring: ringTo(0.6, 3.3, 0, 1), mb0: fill(0.6, 1.0), mb1: fill(1.1, 1.6), mb2: fill(1.7, 2.2), mb3: fill(2.3, 2.8), mb4: fill(2.9, 3.3) }, float: [[3.4, 'mp', '+80 Points']] },
        { d: 4, enter: 'pop', face: function () { return home({ wt: '3 / 5', wtp: 0.6, dm: '100 / 100 ★ · 100%' }); }, cap: C.e4, cam: [[0, 0, 0, 1], [0.8, 'wt', 1.55], [2.2, 'wt', 1.55], [2.8, 'rank', 1.6], [3.8, 'rank', 1.6]],
          ring: [[0.9, 2.2, 'wt', 4], [2.7, 3.9, 'rank', 4]] },
        { d: 4.2, enter: 'push', face: function () { return panel('My Points', points()); }, cap: C.e5, cam: [[0, 0, 0, 1], [0.9, 'rd', 1.5], [3.8, 'rd', 1.5]], ring: [[1.0, 2.4, 'rd', 4]], tap: [[2.4, 'rdb']] }
      ] },
    { id: 'weekly', icon: 'learnify/images/icons/chest.webp',
      title: { en: 'How to finish the Weekly Task', fil: 'Paano tapusin ang Weekly Task', id: 'Cara menyelesaikan Weekly Task', th: 'วิธีทำ Weekly Task ให้ครบ', ms: 'Cara menyelesaikan Weekly Task', vi: 'Cách hoàn thành Weekly Task' },
      sub: { en: '5 tasks a week for Waiz Cash', fil: '5 task bawat linggo para sa Waiz Cash', id: '5 tugas seminggu untuk Waiz Cash', th: '5 งานต่อสัปดาห์ รับ Waiz Cash', ms: '5 tugasan seminggu untuk Waiz Cash', vi: '5 nhiệm vụ mỗi tuần nhận Waiz Cash' },
      scenes: [
        { d: 3.4, face: function () { return home(); }, cap: C.w1, cam: [[0, 0, 0, 1], [0.9, 'wt', 1.7], [3.0, 'wt', 1.7]], ring: [[1.0, 2.3, 'wt', 4]], tap: [[2.3, 'wt', -40, 0]] },
        { d: 4.2, enter: 'push', face: function () { return panel('Weekly Task', season()); }, cap: C.w2, cam: [[0, 0, 0, 1], [0.8, 't1', 1.5], [3.8, 't1', 1.5]],
          ring: [[0.9, 2.6, 't1', 3]], tap: [[3.0, 'tg1']] },
        { d: 4.4, enter: 'push', face: function () { return panel('Daily Mission', daily()); }, cap: C.w3, cam: [[0, 0, 0, 1], [0.8, 'mp', 1.5], [4.0, 'mp', 1.5]],
          sw: { mstar: [[0, '0'], [1.0, '15'], [1.6, '40'], [2.2, '60'], [2.8, '80'], [3.3, '100']], mpct: [[0, '0%'], [1.0, '15%'], [1.6, '40%'], [2.2, '60%'], [2.8, '80%'], [3.3, '100%']] },
          fx: { mring: ringTo(0.6, 3.3, 0, 1), mb0: fill(0.6, 1.0), mb1: fill(1.1, 1.6), mb2: fill(1.7, 2.2), mb3: fill(2.3, 2.8), mb4: fill(2.9, 3.3) }, float: [[3.4, 'mp', '100% ✓']] },
        { d: 3.8, enter: 'pop', face: function () { return panel('Weekly Task', season()); }, cap: C.w4, cam: [[0, 0, 0, 1], [0.6, 't1', 1.65], [3.4, 't1', 1.65]],
          sw: { tc1: [[0, '0 / 6'], [1.4, '1 / 6']] }, fx: { tb1: [[1.4, 'transform:scaleX(0)'], [1.8, 'transform:scaleX(.167)']] }, ring: [[1.2, 3.4, 't1', 3]] },
        { d: 4.6, face: function () { return panel('Weekly Task', season({ done: [1, 1, 1, 1, 1], ring: 1, rt: '5/5', claim: true }), { wc: '$1.00' }); }, cap: C.w5,
          cam: [[0, 0, 0, 1], [0.6, 'claim', 1.45], [2.4, 'claim', 1.45], [3.0, 'lwc', 1.8], [4.3, 'lwc', 1.8]], ring: [[0.7, 1.8, 'claim', 4]], tap: [[1.8, 'claim']],
          sw: { lw: [[0, '$1.00'], [2.6, '$1.03']] }, float: [[2.2, 'claim', '+30 Waiz Cash']], confetti: 2.0 }
      ] },
    { id: 'cash', icon: 'learnify/images/icons/waizcash.webp',
      title: { en: 'How to earn Waiz Cash', fil: 'Paano kumita ng Waiz Cash', id: 'Cara dapat Waiz Cash', th: 'วิธีรับ Waiz Cash', ms: 'Cara dapat Waiz Cash', vi: 'Cách kiếm Waiz Cash' },
      sub: { en: '1,000 WC = $1 · withdraw from 500 WC', fil: '1,000 WC = $1 · withdraw mula 500 WC', id: '1.000 WC = $1 · tarik mulai 500 WC', th: '1,000 WC = $1 · ถอนได้ตั้งแต่ 500 WC', ms: '1,000 WC = $1 · keluarkan dari 500 WC', vi: '1.000 WC = $1 · rút từ 500 WC' },
      scenes: [
        { d: 3.2, face: function () { return home({ wc: '$0.12' }); }, cap: C.c1, cam: [[0, 0, 0, 1], [0.8, 'lwc', 1.9], [2.9, 'lwc', 1.9]], ring: [[0.9, 2.1, 'lwc', 5]], tap: [[2.1, 'lwc']] },
        { d: 4, enter: 'push', face: function () { return panel('Waiz Cash', cash()); }, cap: C.c2, cam: [[0, 0, 0, 1], [0.8, 'a1', 1.6], [3.6, 'a1', 1.6]], ring: [[0.9, 3.4, 'a1', 4]] },
        { d: 5, face: function () { return panel('Waiz Cash', cash()); }, cap: C.c3, cam: [[0, 'a1', 1.6], [0.6, 'e1', 1.25], [4.6, 'e1', 1.25]],
          ring: [[0.8, 1.7, 'e1', 3], [1.7, 2.6, 'e2', 3], [2.6, 3.5, 'e3', 3], [3.5, 4.6, 'e4', 3]],
          sw: { wcn: [[0, '120'], [1.2, '150'], [2.1, '160'], [3.0, '210'], [4.0, '520']], wcu: [[0, '≈ $0.12'], [1.2, '≈ $0.15'], [2.1, '≈ $0.16'], [3.0, '≈ $0.21'], [4.0, '≈ $0.52']] } },
        { d: 3.8, face: function () { return panel('Waiz Cash', cash({ wc: '520', usd: '≈ $0.52', ready: true })); }, cap: C.c4, cam: [[0, 0, 0, 1], [0.6, 'wd', 1.5], [3.4, 'wd', 1.5]],
          tap: [[1.0, 'a1'], [2.2, 'wd']], fx: { a1: [[1.0, 'outline:0 solid transparent'], [1.1, 'outline:2px solid var(--a-ok)']] } },
        { d: 3.2, face: function () { return panel('Waiz Cash', cash({ wc: '20', usd: '≈ $0.02', ready: false }) + '<div class="k-dim" data-k="dim" style="opacity:0"></div><div class="k-pop" data-k="pop" style="opacity:0">' + img('cashouts', 70) + '<b class="k-h">Withdrawal sent</b><span class="k-m">$0.50 · after review</span></div>'); },
          cap: C.c5, fx: { dim: [[0.3, 'opacity:0'], [0.6, 'opacity:1']], pop: [[0.4, 'opacity:0;transform:scale(.85)'], [0.8, 'opacity:1;transform:scale(1)', 'cubic-bezier(.2,1.4,.4,1)']] }, confetti: 0.8 }
      ] },
    { id: 'rank', icon: 'learnify/images/icons/ranking.webp',
      title: { en: 'Rankings · Top 30', fil: 'Rankings · Top 30', id: 'Rankings · Top 30', th: 'Rankings · Top 30', ms: 'Rankings · Top 30', vi: 'Rankings · Top 30' },
      sub: { en: 'Prizes grow with every ad watched', fil: 'Lumalaki ang premyo sa bawat ad', id: 'Hadiah bertambah setiap iklan ditonton', th: 'รางวัลเพิ่มขึ้นทุกครั้งที่ดูโฆษณา', ms: 'Hadiah bertambah setiap iklan ditonton', vi: 'Giải thưởng tăng theo mỗi quảng cáo' },
      scenes: [
        { d: 3.2, face: function () { return home(); }, cap: C.r1, cam: [[0, 0, 0, 1], [0.8, 'rank', 1.8], [2.9, 'rank', 1.8]], ring: [[0.9, 2.1, 'rank', 4]], tap: [[2.1, 'rank']] },
        { d: 4, enter: 'push', face: function () { return panel('Rankings', rank()); }, cap: C.r2, cam: [[0, 0, 0, 1], [0.8, 'league', 1.6], [3.6, 'league', 1.6]], ring: [[0.9, 3.4, 'league', 4]] },
        { d: 4.6, face: function () { return panel('Rankings', rank()); }, cap: C.r3, cam: [[0, 'league', 1.6], [0.6, 'grow', 1.55], [4.2, 'grow', 1.55]], tap: [[1.3, 'wad']],
          sw: { pp: [[0, '2,400'], [1.6, '2,409'], [2.6, '2,418'], [3.6, '2,427']], pw: [[0, '1.20'], [1.6, '1.21'], [2.6, '1.22'], [3.6, '1.23']] }, ring: [[0.8, 4.2, 'grow', 4]] },
        { d: 4.8, face: function () { return panel('Rankings', rank({ pop: popTop() })); }, cap: C.r4, cam: [[0, 'me', 1.4], [1.6, 'me', 1.4], [2.2, 'pop', 1.3], [4.4, 'pop', 1.3]],
          sw: { mr: [[0, '#41'], [0.5, '#30'], [1.0, '#18'], [1.4, '#12']], mc: [[0, '400'], [0.5, '520'], [1.0, '690'], [1.4, '760']], mt: [[0, 'Top 30 wins prizes'], [0.5, 'In the Top 30 ✓']] },
          fx: { dim: [[1.7, 'opacity:0'], [2.0, 'opacity:1']], pop: [[1.8, 'opacity:0;transform:scale(.85)'], [2.2, 'opacity:1;transform:scale(1)', 'cubic-bezier(.2,1.4,.4,1)']] }, confetti: 2.2, tap: [[3.8, 'collect']] }
      ] }
  ];

  T.define('learnify', { name: 'Learnify', theme: 'lf', logo: 'learnify/images/learnify-logo-64.png', handle: '@learnifyapp_bot', outro: 'Play Learnify in Telegram', kit: null, list: LIST });
  // Bot buttons (startapp=tutorial) are handled by loader.js: it shows where the tutorials are, then opens this page.
})();

/* Hearnify tutorials (owner, 2026-11-25) for shared/tutorials/tutor.js — Home (Listen & Earn), Pulse, Daily mission,
   Weekly Task, Points wallet and Rankings rebuilt with Hearnify's icons, colours and wording. Hearn Cash runs are not
   shown step by step (owner: no hidden mechanics in tutorials) — only where Hearn Cash comes from. */
(function () {
  'use strict';
  var T = window.WaizTutor; if (!T) return;
  var I = function (n) { return T.asset('hearnify/images/icons/' + n + '.webp'); };
  var img = function (n, s, st) { return '<img src="' + I(n) + '" width="' + s + '" height="' + s + '" alt=""' + (st ? ' style="' + st + '"' : '') + '>'; };
  var PLAY = '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.4-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5Z"/></svg>';
  var PAUSE = '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><rect x="6" y="5" width="4.2" height="14" rx="1.3"/><rect x="13.8" y="5" width="4.2" height="14" rx="1.3"/></svg>';
  var CHECK = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';

  /* ---- face kit ---- */
  function hdr() {
    return '<div class="k-row hf-hdr"><span class="hf-av">A</span><div class="k-col k-grow" style="gap:1px"><b class="k-t">Alex</b><span class="k-m">@musiclover · ID 900000001</span></div>' +
      '<span class="hf-pill">' + img('streak', 16) + '<b>0</b></span></div>';
  }
  function ledger(o) {
    o = o || {};
    return '<div class="k-card k-row hf-ledger"><span class="k-row k-grow" data-k="lpts">' + img('points', 30) + '<span class="k-col" style="gap:0"><b class="k-num"><span data-sw="hp">' + (o.pts || '206.99k') + '</span></b><small class="k-m">points</small></span></span>' +
      '<i class="hf-vr"></i><span class="k-row k-grow" data-k="lhc">' + img('hearncash', 30) + '<span class="k-col" style="gap:0"><b class="k-num"><span data-sw="hc">' + (o.hc || '236,667') + '</span></b><small class="k-m">Hearn Cash</small></span></span></div>';
  }
  function home(o) {
    o = o || {};
    return hdr() + ledger(o) +
      '<div class="k-card k-row" data-k="dm" style="height:56px">' + img('hearnify-daily', 30) + '<div class="k-col k-grow" style="gap:5px"><b>Daily mission</b><div class="k-bar"><i data-k="dmb" style="--p:' + (o.dmp || 0) + '"></i></div></div>' +
      '<b class="k-num"><span data-sw="dmc">' + (o.dm || '0 / 5') + '</span></b><span class="hf-btn is-soft" data-k="dmv">View ›</span></div>' +
      '<div class="hf-tabs"><span class="is-on">Listen</span><span data-k="tpulse">Pulse</span><span>Tasks</span></div>' +
      '<div class="k-card k-col hf-track" data-k="track"><div class="k-row">' + img('hearnify-listen', 40, 'border-radius:10px') + '<span class="hf-eq">▮▮▮▮</span><b class="k-acc" style="font-size:11px;letter-spacing:1.5px">LISTEN &amp; EARN</b></div>' +
      '<b class="k-h" style="font-size:24px">Beneath the Lily</b><span class="k-m">parasox</span><div class="k-bar"><i data-k="tp" style="--p:.03;background:var(--a-acc)"></i></div>' +
      '<div class="k-row" style="gap:8px"><span class="hf-pill" data-k="rate">' + img('points', 14) + '<b>+25</b><small>/min</small></span><span class="hf-pill">🎧 <b>15/15</b></span></div></div>' +
      '<div class="k-card k-row hf-playrow"><span class="hf-play" data-k="play">' + '<span data-k="picon">' + PLAY + '</span><b>Play</b></span><i class="hf-vr" style="height:40px"></i>' +
      '<span class="k-row k-grow" data-k="pulse">' + img('hearnify-pulse', 28) + '<span class="k-col" style="gap:0"><b>Pulse</b><small class="k-m">60 s · tap the beat</small></span></span><span class="hf-tag">10 left</span></div>' +
      '<div class="k-card k-row" data-k="wt" style="height:46px">' + img('hearnify-weekly', 26) + '<b class="k-grow">Weekly Task · <span data-sw="wtc">' + (o.wt || '0 / 6') + '</span></b><span class="hf-pill">' + img('hearncash', 16) + '<b>+500</b></span><b>›</b></div>' +
      '<div class="hf-dock"><span data-k="code">' + img('hearnify-get-code', 26) + '<b>Get Code</b></span><span data-k="inv">' + img('hearnify-invite', 26) + '<b>Invite</b></span>' +
      '<span data-k="rank" class="hf-rankbtn">' + img('hearnify-ranking', 26) + '<b>Rankings</b></span><span>•••<b>More</b></span></div>';
  }
  function sheet(over, kicker, title, inner) {
    return over + '<div class="k-dim"></div><div class="k-sheet hf-sheet"><span class="k-grab"></span><div class="k-row" style="justify-content:space-between">' +
      '<div class="k-col" style="gap:0"><span class="k-acc" style="font-size:10.5px;font-weight:900;letter-spacing:1.5px">' + kicker + '</span><b class="k-h" style="font-size:23px">' + title + '</b></div><span class="hf-x">✕</span></div>' + inner + '</div>';
  }
  var WEEK = [['hearnify-get-code', 'Collect 14 Get Codes', '14', 'codes'], ['golden', 'Complete 42 bonus tasks', '42', ''], ['record', 'Season listener', '420', 'min'],
    ['hearnify-pulse', 'Play Pulse 42x', '42', 'runs'], ['gift', 'Watch 28 reward breaks', '28', 'ads'], ['streak', 'Collect 6 streaks', '6', 'days']];
  function weekly(o) {
    o = o || {};
    var done = o.done || [];
    var h = '<div class="k-card k-col hf-wk" style="gap:0;padding:0"><div class="k-row hf-wkh"><span class="k-row" style="gap:5px">' + img('hearnify-weekly', 16) + '<b data-sw="wk">' + (o.wk || '0/6') + '</b></span>' +
      '<span class="hf-pill" data-k="wrw">' + img('hearncash', 16) + '<b>500</b></span><span class="k-grow"></span><span class="k-m">⏱ 4d 4h</span></div>';
    WEEK.forEach(function (w, i) {
      var full = !!done[i];
      h += '<div class="k-row hf-wrow" data-k="w' + i + '">' + '<span class="hf-ic">' + img(w[0], 20) + '</span><div class="k-col k-grow" style="gap:4px"><b>' + w[1] + '</b>' +
        '<span class="k-m"><span data-sw="wc' + i + '">' + (full ? w[2] + '/' + w[2] : '0/' + w[2]) + '</span> ' + w[3] + '</span><div class="k-bar is-ok"><i data-k="wb' + i + '" style="--p:' + (full ? 1 : 0) + '"></i></div></div>' +
        '<span class="hf-go" data-k="wg' + i + '">' + (full ? '<span class="k-ok">' + CHECK + '</span>' : '▶') + '</span></div>';
    });
    h += '</div>';
    if (o.claim) h += '<span class="hf-btn" data-k="claim" style="height:46px">' + img('hearncash', 18) + ' Claim 500 Hearn Cash</span>';
    return h;
  }
  var DAILY = [['record', 'Listen for 30 minutes', '30', 'min'], ['hearnify-pulse', 'Play Pulse 15x', '15', 'runs'], ['gift', 'Watch 3 reward breaks', '3', ''], ['boost', 'Use Boost 3 times', '3', ''], ['golden', 'Complete 5 sponsor tasks', '5', '']];
  function daily(o) {
    o = o || {};
    var h = '<div class="k-card k-col" data-k="mbar" style="gap:8px"><div class="k-row" style="justify-content:space-between"><b>Today’s beats</b><b class="k-acc k-num"><span data-sw="mpct">' + (o.pct || '0%') + '</span></b></div>' +
      '<div class="k-bar" style="height:10px"><i data-k="mfill" style="--p:' + (o.p || 0) + ';background:linear-gradient(90deg,#c4adff,#ffb8e0)"></i></div>' +
      '<div class="hf-miles">' + [['25%', '+500'], ['50%', '+1,500'], ['75%', '+1 🎟'], ['100%', '+5,000']].map(function (m, i) { return '<span data-k="ms' + i + '"><b>' + m[0] + '</b><small>' + (i === 2 ? '' : img('points', 11)) + m[1] + '</small></span>'; }).join('') + '</div></div><div class="k-col" style="gap:6px">';
    DAILY.forEach(function (d, i) {
      h += '<div class="k-row hf-drow" data-k="d' + i + '"><span class="hf-ic">' + img(d[0], 20) + '</span><div class="k-col k-grow" style="gap:4px"><b>' + d[1] + '</b><div class="k-bar is-ok"><i data-k="db' + i + '" style="--p:' + (o.all ? 1 : 0) + '"></i></div></div>' +
        '<span class="k-m k-num"><span data-sw="dc' + i + '">' + (o.all ? d[2] + '/' + d[2] : '0/' + d[2]) + '</span></span></div>';
    });
    return h + '</div>';
  }
  function pulse() {
    var lanes = '';
    for (var i = 0; i < 6; i++) lanes += '<i class="hf-beat" data-k="bt' + i + '" style="left:' + [62, 150, 238, 106, 194, 62][i] + 'px"></i>';
    return '<div class="k-row" style="justify-content:space-between;height:40px"><b class="k-t">Pulse</b><span class="hf-pill">⏱ <b data-sw="pt">60</b>s</span><span class="hf-pill">' + img('points', 14) + '<b data-sw="ps">0</b></span></div>' +
      '<div class="hf-lane" data-k="lane">' + lanes + '<div class="hf-hit" data-k="hit"></div></div><span class="k-m" style="text-align:center">Tap when the beat reaches the ring</span>';
  }
  function wallet() {
    return '<div class="k-card k-col hf-pts" data-k="pbal" style="gap:6px"><span class="k-row" style="gap:10px">' + img('points', 52, 'border-radius:14px') + '<span class="k-col" style="gap:0"><span class="k-acc" style="font-size:10.5px;font-weight:900;letter-spacing:1.5px">YOUR POINTS</span><b class="k-num" style="font-size:30px;font-weight:900">206,991</b><span class="k-m">Worth ₱124</span></span></span>' +
      '<span class="hf-pill" style="align-self:flex-start"><b>1,667</b> points = ₱1</span></div>' +
      '<div class="k-card k-col hf-ready" data-k="ready" style="gap:8px"><div class="k-row" style="justify-content:space-between"><b class="k-ok">✓ Ready to cash out</b><span class="hf-pill">100%</span></div>' +
      '<div class="k-bar" style="height:8px"><i style="--p:1;background:linear-gradient(90deg,#c4adff,#ffb8e0)"></i></div><span class="k-m">Up to ₱100,000 per cash out.</span>' +
      '<span class="hf-btn" data-k="cash" style="height:46px">💸 Cash out <span class="hf-pill" style="margin-left:6px">₱124</span></span></div>' +
      '<span class="k-m" style="font-weight:900;letter-spacing:1.5px">EARN MORE POINTS</span><div class="k-row" style="gap:8px"><span class="k-card k-row k-grow">' + img('record', 24) + '<b>Listen</b></span><span class="k-card k-row k-grow">' + img('hearnify-daily', 24) + '<b>Daily mission</b></span></div>';
  }
  function rank(o) {
    o = o || {};
    var rows = [['N', 'Nova', '12,480'], ['K', 'Kai', '11,920'], ['L', 'Luna', '10,750'], ['S', 'Sol', '9,830']];
    var h = '<div class="k-row" style="justify-content:space-between;height:40px"><b class="k-h">Rankings</b><span class="hf-pill">⏱ 4d 4h</span></div>' +
      '<div class="hf-tabs" style="height:40px"><span class="is-on">Pulse</span><span>Listeners</span><span>Last week</span></div>' +
      '<div class="k-card k-col hf-pool" data-k="pool" style="gap:5px"><b>Prizes grow with ads</b><span class="k-m">Every ad watched this week adds to the prizes</span>' +
      '<span class="k-row" style="gap:10px"><span class="k-row" style="gap:3px">' + img('points', 18) + '<b class="k-num" data-sw="pp">48,200</b></span><span class="k-row" style="gap:3px">' + img('hearncash', 18) + '<b class="k-num" data-sw="ph">2,410</b></span></span></div><div class="k-col" style="gap:6px">';
    rows.forEach(function (r, i) { h += '<div class="k-card k-row hf-rk"><b class="hf-pl">' + (i + 1) + '</b><span class="hf-ava">' + r[0] + '</span><b class="k-grow">' + r[1] + '</b><b class="k-num">' + r[2] + '</b></div>'; });
    return h + '</div><div class="hf-me" data-k="me"><b class="hf-pl" style="font-size:17px"><span data-sw="mr">#9</span></b><span class="hf-av" style="width:34px;height:34px;font-size:14px">A</span><div class="k-col k-grow" style="gap:1px"><b>You</b><small class="k-m"><span data-sw="ms">7,240</span> score</small></div><span class="hf-btn" style="height:34px;padding:0 12px">▶ Pulse</span></div>' + (o.pop || '');
  }
  function popWin() {
    return '<div class="k-dim" data-k="dim" style="opacity:0"></div><div class="k-pop" data-k="pop" style="opacity:0">' + img('hearnify-ranking', 76) + '<b class="k-h">You placed #3!</b>' +
      '<span class="k-m">Pulse ranking · this week</span><b style="font-size:17px">' + '<span class="k-gold">+8,000 Points</span> · <span style="color:var(--a-cash)">+400 Hearn Cash</span></b><span class="hf-btn" data-k="collect" style="height:40px;width:100%">Collect</span></div>';
  }

  var C = {
    e1: { en: 'Press Play — songs pay Points every minute', fil: 'I-press ang Play — may Points bawat minuto ng kanta', id: 'Tekan Play — lagu memberi Points tiap menit', th: 'กด Play — เพลงให้ Points ทุกนาที', ms: 'Tekan Play — lagu memberi Points setiap minit', vi: 'Nhấn Play — mỗi phút nghe nhạc được Points' },
    e2: { en: 'Your Points grow while the music plays', fil: 'Lumalaki ang Points habang tumutugtog', id: 'Points bertambah saat musik diputar', th: 'Points เพิ่มขึ้นระหว่างเล่นเพลง', ms: 'Points bertambah semasa muzik dimainkan', vi: 'Points tăng khi nhạc đang phát' },
    e3: { en: 'Play Pulse: tap the beat for extra Points', fil: 'Maglaro ng Pulse: i-tap ang beat para sa dagdag na Points', id: 'Main Pulse: ketuk irama untuk Points tambahan', th: 'เล่น Pulse: แตะตามจังหวะรับ Points เพิ่ม', ms: 'Main Pulse: ketik rentak untuk Points tambahan', vi: 'Chơi Pulse: chạm theo nhịp để thêm Points' },
    e4: { en: 'Missions and the Weekly Task add more', fil: 'May dagdag pa sa missions at Weekly Task', id: 'Misi dan Weekly Task menambah lagi', th: 'ภารกิจและ Weekly Task ให้เพิ่มอีก', ms: 'Misi dan Weekly Task menambah lagi', vi: 'Nhiệm vụ và Weekly Task cộng thêm' },
    e5: { en: 'Cash out your Points', fil: 'I-cash out ang Points mo', id: 'Cairkan Points kamu', th: 'ถอน Points เป็นเงิน', ms: 'Tunaikan Points anda', vi: 'Rút Points thành tiền' },
    d1: { en: 'Tap View on Daily mission', fil: 'I-tap ang View sa Daily mission', id: 'Ketuk View di Daily mission', th: 'แตะ View ที่ Daily mission', ms: 'Ketik View di Daily mission', vi: 'Chạm View ở Daily mission' },
    d2: { en: 'Do the tasks — listen, Pulse, reward breaks', fil: 'Gawin ang tasks — makinig, Pulse, reward breaks', id: 'Kerjakan tugas — dengar, Pulse, jeda hadiah', th: 'ทำงาน — ฟังเพลง, Pulse, ดูโฆษณารับรางวัล', ms: 'Buat tugasan — dengar, Pulse, rehat ganjaran', vi: 'Làm nhiệm vụ — nghe nhạc, Pulse, quảng cáo thưởng' },
    d3: { en: 'Rewards open at 25%, 50%, 75% and 100%', fil: 'Bubukas ang rewards sa 25%, 50%, 75% at 100%', id: 'Hadiah terbuka di 25%, 50%, 75% dan 100%', th: 'รางวัลเปิดที่ 25%, 50%, 75% และ 100%', ms: 'Ganjaran dibuka pada 25%, 50%, 75% dan 100%', vi: 'Phần thưởng mở ở 25%, 50%, 75% và 100%' },
    d4: { en: 'Come back tomorrow for a new mission', fil: 'Bumalik bukas para sa bagong mission', id: 'Kembali besok untuk misi baru', th: 'กลับมาพรุ่งนี้รับภารกิจใหม่', ms: 'Kembali esok untuk misi baharu', vi: 'Quay lại ngày mai để nhận nhiệm vụ mới' },
    w1: { en: 'Open the Weekly Task', fil: 'Buksan ang Weekly Task', id: 'Buka Weekly Task', th: 'เปิด Weekly Task', ms: 'Buka Weekly Task', vi: 'Mở Weekly Task' },
    w2: { en: 'Every task has its own count', fil: 'May sariling bilang ang bawat task', id: 'Setiap tugas punya hitungan sendiri', th: 'แต่ละงานมีตัวนับของตัวเอง', ms: 'Setiap tugasan ada kiraan sendiri', vi: 'Mỗi nhiệm vụ có bộ đếm riêng' },
    w3: { en: 'Listening minutes and Pulse runs add up', fil: 'Nadaragdagan ang minuto ng pakikinig at Pulse runs', id: 'Menit mendengar dan Pulse terus bertambah', th: 'นาทีฟังเพลงและรอบ Pulse สะสมเพิ่ม', ms: 'Minit mendengar dan larian Pulse bertambah', vi: 'Phút nghe và lượt Pulse được cộng dồn' },
    w4: { en: 'Finish all tasks to claim 500 Hearn Cash', fil: 'Tapusin lahat para i-claim ang 500 Hearn Cash', id: 'Selesaikan semua untuk klaim 500 Hearn Cash', th: 'ทำครบทุกงานเพื่อรับ 500 Hearn Cash', ms: 'Selesaikan semua untuk tuntut 500 Hearn Cash', vi: 'Hoàn thành hết để nhận 500 Hearn Cash' },
    r1: { en: 'Tap Rankings', fil: 'I-tap ang Rankings', id: 'Ketuk Rankings', th: 'แตะ Rankings', ms: 'Ketik Rankings', vi: 'Chạm Rankings' },
    r2: { en: 'Every ad watched grows the prizes', fil: 'Lumalaki ang premyo sa bawat ad na napanood', id: 'Setiap iklan menambah hadiah', th: 'ทุกโฆษณาที่ดูทำให้รางวัลเพิ่มขึ้น', ms: 'Setiap iklan menambah hadiah', vi: 'Mỗi quảng cáo làm giải thưởng tăng' },
    r3: { en: 'Every Pulse run counts this week', fil: 'Bilang ang bawat Pulse run ngayong linggo', id: 'Setiap Pulse dihitung minggu ini', th: 'ทุกรอบ Pulse นับในสัปดาห์นี้', ms: 'Setiap larian Pulse dikira minggu ini', vi: 'Mỗi lượt Pulse đều được tính tuần này' },
    r4: { en: 'Top players win Points + Hearn Cash', fil: 'Ang top players ay nananalo ng Points + Hearn Cash', id: 'Pemain teratas menang Points + Hearn Cash', th: 'ผู้เล่นอันดับต้นได้ Points + Hearn Cash', ms: 'Pemain teratas menang Points + Hearn Cash', vi: 'Người dẫn đầu nhận Points + Hearn Cash' }
  };
  var fill = function (a, b, to) { return [[a, 'transform:scaleX(0)'], [b, 'transform:scaleX(' + (to == null ? 1 : to) + ')', 'cubic-bezier(.3,.7,.3,1)']]; };
  var beat = function (t0) { return [[t0, 'transform:translateY(-30px);opacity:0'], [t0 + 0.1, 'transform:translateY(-30px);opacity:1'], [t0 + 0.9, 'transform:translateY(268px);opacity:1'], [t0 + 1.0, 'transform:translateY(268px) scale(1.6);opacity:0']]; };
  var homeSheet = function () { return '<div style="position:absolute;inset:0;padding:12px 12px 0;display:flex;flex-direction:column;gap:10px">' + home() + '</div>'; };

  var LIST = [
    { id: 'earn', icon: 'hearnify/images/icons/points.webp',
      title: { en: 'How to Earn', fil: 'Paano Kumita', id: 'Cara Menghasilkan', th: 'วิธีหารายได้', ms: 'Cara Menjana', vi: 'Cách kiếm tiền' },
      sub: { en: 'Listen → Points → cash', fil: 'Makinig → Points → pera', id: 'Dengar → Points → uang', th: 'ฟังเพลง → Points → เงิน', ms: 'Dengar → Points → wang', vi: 'Nghe nhạc → Points → tiền' },
      scenes: [
        { d: 3.6, face: function () { return home(); }, cap: C.e1, cam: [[0, 0, 0, 1], [0.9, 'play', 1.7], [3.2, 'play', 1.7]], ring: [[1.0, 2.4, 'play', 4]], tap: [[2.4, 'play']] },
        { d: 4.2, face: function () { return home(); }, cap: C.e2, cam: [[0, 'play', 1.7], [0.6, 'track', 1.35], [3.8, 'track', 1.35]],
          fx: { tp: [[0, 'transform:scaleX(.03)'], [4.2, 'transform:scaleX(.42)']], rate: [[0.8, 'transform:scale(1)'], [1.0, 'transform:scale(1.12)'], [1.3, 'transform:scale(1)']] },
          sw: { hp: [[0, '206.99k'], [1.2, '207.01k'], [2.2, '207.04k'], [3.2, '207.06k']] }, float: [[1.2, 'rate', '+25'], [2.2, 'rate', '+25'], [3.2, 'rate', '+25']] },
        { d: 4.6, enter: 'push', face: function () { return pulse(); }, cap: C.e3, cam: [[0, 0, 0, 1], [0.6, 'lane', 1.25], [4.2, 'lane', 1.25]],
          fx: { bt0: beat(0.6), bt1: beat(1.2), bt2: beat(1.8), bt3: beat(2.4), bt4: beat(3.0), bt5: beat(3.6),
            hit: [[1.5, 'transform:scale(1)'], [1.58, 'transform:scale(1.15)'], [1.7, 'transform:scale(1)'], [2.7, 'transform:scale(1)'], [2.78, 'transform:scale(1.15)'], [2.9, 'transform:scale(1)'], [3.9, 'transform:scale(1)'], [3.98, 'transform:scale(1.15)'], [4.1, 'transform:scale(1)']] },
          tap: [[1.55, 'hit'], [2.75, 'hit'], [3.95, 'hit']], sw: { ps: [[0, '0'], [1.6, '+20'], [2.8, '+40'], [4.0, '+60']], pt: [[0, '60'], [1, '59'], [2, '58'], [3, '57'], [4, '56']] } },
        { d: 4, enter: 'pop', face: function () { return home({ dm: '3 / 5', dmp: 0.6, wt: '2 / 6' }); }, cap: C.e4, cam: [[0, 0, 0, 1], [0.8, 'dm', 1.6], [2.0, 'dm', 1.6], [2.6, 'wt', 1.6], [3.7, 'wt', 1.6]],
          ring: [[0.9, 2.0, 'dm', 4], [2.6, 3.8, 'wt', 4]] },
        { d: 4.2, enter: 'sheet', face: function () { return sheet(homeSheet(), 'YOUR WALLET', 'Points', wallet()); }, cap: C.e5, cam: [[0, 0, 0, 1], [0.8, 'ready', 1.45], [3.8, 'ready', 1.45]],
          ring: [[0.9, 2.4, 'cash', 4]], tap: [[2.4, 'cash']] }
      ] },
    { id: 'daily', icon: 'hearnify/images/icons/hearnify-daily.webp',
      title: { en: 'Daily mission', fil: 'Daily mission', id: 'Misi harian', th: 'ภารกิจรายวัน', ms: 'Misi harian', vi: 'Nhiệm vụ hằng ngày' },
      sub: { en: 'Small tasks every day, rewards at every quarter', fil: 'Maliit na tasks araw-araw, may reward kada quarter', id: 'Tugas kecil tiap hari, hadiah tiap seperempat', th: 'งานเล็กๆ ทุกวัน รับรางวัลทุก 25%', ms: 'Tugasan kecil setiap hari, ganjaran setiap suku', vi: 'Việc nhỏ mỗi ngày, thưởng mỗi 25%' },
      scenes: [
        { d: 3.2, face: function () { return home(); }, cap: C.d1, cam: [[0, 0, 0, 1], [0.8, 'dm', 1.7], [2.9, 'dm', 1.7]], ring: [[0.9, 2.1, 'dm', 4]], tap: [[2.1, 'dmv']] },
        { d: 5, enter: 'sheet', face: function () { return sheet(homeSheet(), 'TODAY', 'Daily mission', daily()); }, cap: C.d2, cam: [[0, 0, 0, 1], [0.7, 'd1', 1.3], [4.6, 'd1', 1.3]],
          sw: { dc0: [[0, '0/30'], [1.0, '15/30'], [1.5, '30/30']], dc1: [[0, '0/15'], [2.0, '8/15'], [2.5, '15/15']], dc2: [[0, '0/3'], [3.0, '2/3'], [3.4, '3/3']], mpct: [[0, '0%'], [1.5, '30%'], [2.5, '60%'], [3.4, '75%']] },
          fx: { db0: fill(0.7, 1.5), db1: fill(1.6, 2.5), db2: fill(2.6, 3.4), mfill: [[0.7, 'transform:scaleX(0)'], [1.5, 'transform:scaleX(.3)'], [2.5, 'transform:scaleX(.6)'], [3.4, 'transform:scaleX(.75)']] } },
        { d: 4.4, face: function () { return sheet(homeSheet(), 'TODAY', 'Daily mission', daily({ p: 0.75, pct: '75%' })); }, cap: C.d3, cam: [[0, 'd1', 1.3], [0.6, 'mbar', 1.45], [4.0, 'mbar', 1.45]],
          ring: [[0.8, 1.8, 'ms0', 3], [1.8, 2.8, 'ms1', 3], [2.8, 4.0, 'ms2', 3]], float: [[1.2, 'ms0', '+500'], [2.2, 'ms1', '+1,500'], [3.2, 'ms2', '+1 🎟']] },
        { d: 3.6, face: function () { return sheet(homeSheet(), 'TODAY', 'Daily mission', daily({ p: 1, pct: '100%', all: true })); }, cap: C.d4, cam: [[0, 'mbar', 1.45], [0.6, 'ms3', 1.6], [3.2, 'ms3', 1.6]],
          ring: [[0.7, 3.0, 'ms3', 3]], float: [[1.0, 'ms3', '+5,000 Points']], confetti: 0.9 }
      ] },
    { id: 'weekly', icon: 'hearnify/images/icons/hearnify-weekly.webp',
      title: { en: 'How to finish the Weekly Task', fil: 'Paano tapusin ang Weekly Task', id: 'Cara menyelesaikan Weekly Task', th: 'วิธีทำ Weekly Task ให้ครบ', ms: 'Cara menyelesaikan Weekly Task', vi: 'Cách hoàn thành Weekly Task' },
      sub: { en: '6 tasks a week for 500 Hearn Cash', fil: '6 task bawat linggo para sa 500 Hearn Cash', id: '6 tugas seminggu untuk 500 Hearn Cash', th: '6 งานต่อสัปดาห์ รับ 500 Hearn Cash', ms: '6 tugasan seminggu untuk 500 Hearn Cash', vi: '6 nhiệm vụ mỗi tuần nhận 500 Hearn Cash' },
      scenes: [
        { d: 3.2, face: function () { return home(); }, cap: C.w1, cam: [[0, 0, 0, 1], [0.8, 'wt', 1.7], [2.9, 'wt', 1.7]], ring: [[0.9, 2.1, 'wt', 4]], tap: [[2.1, 'wt']] },
        { d: 4.2, enter: 'sheet', face: function () { return sheet(homeSheet(), 'THIS WEEK', 'Weekly Task', weekly()); }, cap: C.w2, cam: [[0, 0, 0, 1], [0.7, 'w2', 1.35], [3.8, 'w2', 1.35]],
          ring: [[0.8, 1.9, 'w0', 2], [1.9, 3.0, 'w2', 2], [3.0, 4.0, 'w3', 2]] },
        { d: 5, face: function () { return sheet(homeSheet(), 'THIS WEEK', 'Weekly Task', weekly()); }, cap: C.w3, cam: [[0, 'w2', 1.35], [0.6, 'w3', 1.3], [4.6, 'w3', 1.3]],
          sw: { wc0: [[0, '0/14'], [0.9, '7/14'], [1.4, '14/14']], wc1: [[0, '0/42'], [1.4, '21/42'], [1.9, '42/42']], wc2: [[0, '0/420'], [1.9, '210/420'], [2.6, '420/420']], wc3: [[0, '0/42'], [2.6, '21/42'], [3.2, '42/42']],
            wc4: [[0, '0/28'], [3.2, '14/28'], [3.7, '28/28']], wc5: [[0, '0/6'], [3.7, '3/6'], [4.2, '6/6']], wk: [[0, '0/6'], [1.4, '1/6'], [1.9, '2/6'], [2.6, '3/6'], [3.2, '4/6'], [3.7, '5/6'], [4.2, '6/6']] },
          fx: { wb0: fill(0.7, 1.4), wb1: fill(1.4, 1.9), wb2: fill(1.9, 2.6), wb3: fill(2.6, 3.2), wb4: fill(3.2, 3.7), wb5: fill(3.7, 4.2) } },
        { d: 4.4, face: function () { return sheet(homeSheet(), 'THIS WEEK', 'Weekly Task', weekly({ done: [1, 1, 1, 1, 1, 1], wk: '6/6', claim: true })); }, cap: C.w4,
          cam: [[0, 'w3', 1.3], [0.6, 'claim', 1.5], [4.0, 'claim', 1.5]], ring: [[0.7, 1.8, 'claim', 4]], tap: [[1.8, 'claim']], float: [[2.1, 'claim', '+500 Hearn Cash']], confetti: 2.0 }
      ] },
    { id: 'rank', icon: 'hearnify/images/icons/hearnify-ranking.webp',
      title: { en: 'Weekly rankings', fil: 'Weekly rankings', id: 'Peringkat mingguan', th: 'อันดับประจำสัปดาห์', ms: 'Kedudukan mingguan', vi: 'Bảng xếp hạng tuần' },
      sub: { en: 'Prizes grow with every ad watched', fil: 'Lumalaki ang premyo sa bawat ad', id: 'Hadiah bertambah setiap iklan ditonton', th: 'รางวัลเพิ่มขึ้นทุกครั้งที่ดูโฆษณา', ms: 'Hadiah bertambah setiap iklan ditonton', vi: 'Giải thưởng tăng theo mỗi quảng cáo' },
      scenes: [
        { d: 3.2, face: function () { return home(); }, cap: C.r1, cam: [[0, 0, 0, 1], [0.8, 'rank', 1.8], [2.9, 'rank', 1.8]], ring: [[0.9, 2.1, 'rank', 4]], tap: [[2.1, 'rank']] },
        { d: 4.2, enter: 'push', face: function () { return rank(); }, cap: C.r2, cam: [[0, 0, 0, 1], [0.8, 'pool', 1.55], [3.8, 'pool', 1.55]], ring: [[0.9, 3.6, 'pool', 4]],
          sw: { pp: [[0, '48,200'], [1.4, '48,260'], [2.3, '48,330'], [3.2, '48,410']], ph: [[0, '2,410'], [1.4, '2,413'], [2.3, '2,417'], [3.2, '2,421']] } },
        { d: 4.4, face: function () { return rank(); }, cap: C.r3, cam: [[0, 'pool', 1.55], [0.6, 'me', 1.45], [4.0, 'me', 1.45]], ring: [[0.8, 4.0, 'me', 3]],
          sw: { mr: [[0, '#9'], [1.3, '#7'], [2.3, '#5'], [3.3, '#3']], ms: [[0, '7,240'], [1.3, '8,600'], [2.3, '9,700'], [3.3, '10,900']] } },
        { d: 4.4, face: function () { return rank({ pop: popWin() }); }, cap: C.r4, cam: [[0, 0, 0, 1], [1.0, 'pop', 1.35], [4.0, 'pop', 1.35]],
          fx: { dim: [[0.3, 'opacity:0'], [0.7, 'opacity:1']], pop: [[0.4, 'opacity:0;transform:scale(.85)'], [0.85, 'opacity:1;transform:scale(1)', 'cubic-bezier(.2,1.4,.4,1)']] }, confetti: 0.9, tap: [[3.3, 'collect']] }
      ] }
  ];

  T.define('hearnify', { name: 'Hearnify', theme: 'hf', logo: 'hearnify/images/hearnify-logo-64.png', handle: '@hearnify_bot', outro: 'Listen and earn in Hearnify', kit: null, list: LIST });
  // Bot buttons (startapp=tutorial) are handled by loader.js: it shows where the tutorials are, then opens this page.
})();

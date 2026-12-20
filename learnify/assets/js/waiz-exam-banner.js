/* ============================================================================
 *  Waiz Exam — GLOBAL pinned countdown banner (all app pages except exam.php).
 *  When a player has JOINED a weekly-exam batch that hasn't started, a fixed
 *  banner is pinned to the top of every page counting down to the start. In the
 *  final minute it turns urgent; when the batch goes live it says "enter now".
 *  AUTO-REDIRECT (2026-07-11): the moment the joined batch's 60-second prep
 *  countdown begins (start_at reached, questions not unlocked yet), every
 *  participant still elsewhere in the app is taken to the exam page
 *  automatically so nobody misses the start. One redirect per batch; outside
 *  that prep window the banner stays tap-to-open only.
 *  Self-contained: injects its own CSS, syncs to the server clock, polls
 *  exam_state. Include on every app page EXCEPT exam.php.
 * ========================================================================== */
(function () {
  'use strict';
  if (window.__waizExamBanner) return;
  window.__waizExamBanner = true;
  // Never show on the exam page itself (it has its own lobby countdown).
  if (/\/exam\.php(\?|$)/.test(location.pathname + location.search)) return;

  var scriptSrc = (document.currentScript && document.currentScript.src) || '';
  var appBase = scriptSrc ? scriptSrc.replace(/assets\/js\/[^\/]*$/, '') : '';
  var endpoint = appBase + 'index.php';
  var examUrl = appBase + 'exam.php';
  var csrf = (document.querySelector('meta[name="waiz-csrf"]') || {}).content || '';

  var skew = 0, data = null, el = null;

  function now() { return Date.now() - skew; }

  function injectCss() {
    if (document.getElementById('waizExamBannerCss')) return;
    var s = document.createElement('style');
    s.id = 'waizExamBannerCss';
    s.textContent =
      '.waiz-exam-banner{position:fixed;top:calc(var(--waiz-top-ad-space,var(--waiz-standalone-top-bay,max(85px,calc(62px + env(safe-area-inset-top,0px))))) + var(--waiz-topbar-height,50px) + 8px);left:14px;right:14px;z-index:70;display:none;align-items:center;gap:10px;' +
      'padding:9px 12px;border-radius:14px;border:1px solid rgba(147,197,253,.24);' +
      'background:linear-gradient(135deg,#1d4ed8,#4338ca);color:#fff;text-decoration:none;' +
      'font-family:"Segoe UI",system-ui,sans-serif;box-shadow:0 6px 18px rgba(0,0,0,.35);cursor:pointer;' +
      'transform:translateY(-120%);transition:transform .3s ease}' +
      '.waiz-exam-banner.show{transform:translateY(0)}' +
      '.waiz-exam-banner.urgent{background:linear-gradient(135deg,#dc2626,#ea580c);animation:wexbpulse 1.1s ease-in-out infinite}' +
      '@keyframes wexbpulse{0%,100%{box-shadow:0 6px 18px rgba(0,0,0,.35)}50%{box-shadow:0 6px 26px rgba(239,68,68,.6)}}' +
      '.waiz-exam-banner .web-ic{flex:0 0 auto;font-size:19px;line-height:1}' +
      '.waiz-exam-banner .web-txt{flex:1;min-width:0;display:flex;flex-direction:column;line-height:1.25}' +
      '.waiz-exam-banner .web-txt b{font-size:13px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}' +
      '.waiz-exam-banner .web-txt small{font-size:10.5px;opacity:.85;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}' +
      '.waiz-exam-banner .web-cd{flex:0 0 auto;font-size:15px;font-weight:900;font-variant-numeric:tabular-nums;background:rgba(0,0,0,.22);padding:5px 10px;border-radius:9px;letter-spacing:.5px}' +
      '.waiz-exam-banner .web-go{flex:0 0 auto;font-size:12px;font-weight:900;background:rgba(255,255,255,.2);padding:6px 12px;border-radius:9px;white-space:nowrap}';
    document.head.appendChild(s);
  }

  function ensureEl() {
    if (el) return;
    el = document.createElement('a');
    el.className = 'waiz-exam-banner';
    el.href = examUrl;
    el.setAttribute('aria-label', 'Go to the exam');
    el.innerHTML =
      '<span class="web-ic">📝</span>' +
      '<span class="web-txt"><b id="webTitle"></b><small id="webSub"></small></span>' +
      '<span class="web-cd" id="webCd" style="display:none"></span>' +
      '<span class="web-go" id="webGo" style="display:none">Enter →</span>';
    document.body.appendChild(el);
  }

  function fmt(secs) {
    secs = Math.max(0, Math.floor(secs));
    var h = Math.floor(secs / 3600), m = Math.floor((secs % 3600) / 60), s = secs % 60;
    var mm = ('0' + m).slice(-2), ss = ('0' + s).slice(-2);
    return (h > 0 ? h + ':' : '') + mm + ':' + ss;
  }

  function paint(title, sub, cd, go, urgent) {
    ensureEl();
    document.getElementById('webTitle').textContent = title;
    document.getElementById('webSub').textContent = sub;
    var cdEl = document.getElementById('webCd'), goEl = document.getElementById('webGo');
    if (cd) { cdEl.textContent = cd; cdEl.style.display = ''; } else { cdEl.style.display = 'none'; }
    goEl.style.display = go ? '' : 'none';
    el.classList.toggle('urgent', !!urgent);
    el.classList.add('show');
    el.style.display = 'flex';
  }

  function hide() { if (el) { el.classList.remove('show'); el.style.display = 'none'; } }

  // Force-navigate a joined participant to the exam page ONCE per batch, only
  // while that batch's 60s prep window is actually open (start_at reached,
  // questions_at not yet). Guarded via sessionStorage so a user who lands back
  // on another page mid-window isn't bounced in a loop.
  var redirecting = false;
  function autoEnterExam(r, pb, bt) {
    if (redirecting) return true;
    var startTs = Date.parse(bt.start_at || '');
    var questionsTs = Date.parse(bt.questions_at || '');
    if (!isFinite(startTs) || now() < startTs) return false;
    if (isFinite(questionsTs) && now() >= questionsTs) return false; // window over — too late
    var key = 'waiz_exam_auto_enter_' + (r.exam_date || '') + '_' + pb;
    try {
      if (sessionStorage.getItem(key)) return false;
      sessionStorage.setItem(key, '1');
    } catch (e) { /* storage blocked → still redirect once this page-load */ }
    redirecting = true;
    location.href = examUrl;
    return true;
  }

  // The non-urgent "go to the exam page" reminder is not pinned permanently — it
  // flashes for PEND_SHOW_MS (10s) at the start of every PEND_PERIOD_MS (5min)
  // cycle, then hides, so it nudges the user periodically instead of hogging the
  // top of every page. Urgent/live/starting states below stay always-visible.
  var PEND_SHOW_MS = 10000, PEND_PERIOD_MS = 300000, pendAnchor = 0;
  function pendingVisibleNow() {
    if (!pendAnchor) pendAnchor = now();       // first sighting shows immediately
    return ((now() - pendAnchor) % PEND_PERIOD_MS) < PEND_SHOW_MS;
  }

  function render() {
    var r = data;
    if (!r || !r.ok) { pendAnchor = 0; hide(); return; }
    if (r.active_batch) { pendAnchor = 0; paint('Your exam is in progress', 'Tap to return and finish', '', true, true); return; }
    if (r.can_take && r.batches && r.batches[r.can_take]
        && autoEnterExam(r, r.can_take, r.batches[r.can_take])) return;
    if (r.can_take)     { pendAnchor = 0; paint('Your exam is LIVE now', 'Tap to enter before it closes', '', true, true); return; }
    var pb = r.pending_batch;
    if (pb && r.batches && r.batches[pb]) {
      var bt = r.batches[pb];
      var left = Math.floor((Date.parse(bt.start_at) - now()) / 1000);
      if (left <= 0) {
        pendAnchor = 0;
        if (autoEnterExam(r, pb, bt)) return;
        paint(bt.label + ' is starting', 'Taking you to the exam page…', '', true, true);
        return;
      }
      if (left <= 60) {
        // Final minute → urgent, always visible (never hide during the last minute).
        pendAnchor = 0;
        paint(bt.label + ' — go to the exam page', 'Starting any moment!', fmt(left), false, true);
        return;
      }
      // Non-urgent countdown → show 10s every 5min, hidden the rest of the time.
      if (pendingVisibleNow()) {
        paint(bt.label + ' — go to the exam page', 'You will be taken there at start', fmt(left), false, false);
      } else {
        hide();
      }
      return;
    }
    pendAnchor = 0;
    hide();
  }

  function poll() {
    var xhr = new XMLHttpRequest();
    xhr.open('POST', endpoint, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    if (csrf) xhr.setRequestHeader('X-Waiz-CSRF', csrf);
    xhr.withCredentials = true;
    xhr.onload = function () {
      try {
        var r = JSON.parse(xhr.responseText);
        if (r && r.server_now) { var s = Date.parse(r.server_now); if (isFinite(s)) skew = Date.now() - s; }
        data = r; render();
      } catch (e) { /* keep last state */ }
    };
    xhr.onerror = function () {};
    try { xhr.send('action=exam_state'); } catch (e) {}
  }

  injectCss();
  poll();
  setInterval(poll, 15000);        // refresh state
  setInterval(function () { if (data) render(); }, 1000); // tick the countdown
})();

<?php
/**
 * Announcements › Email — "Send to all email" (owner, 2026-11-26): one email to every WaizEarn account with an
 * address. Write → preview as a phone or a desktop inbox shows it → send yourself a test → send to everyone.
 * Campaigns go out within the per-minute and per-day limits and can be paused, cancelled and retried; every email has
 * a one-click unsubscribe. Backend: api/email-broadcast.php + shared/email-broadcast.php (worker also runs every
 * minute from telegram_schedule.php).
 */
$emRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
?>
<?php require dirname(__DIR__) . '/partials/announcement-tabs.php'; ?>
<style>
#emAlerts:empty{display:none}
#emAlerts .cm-alert .cm-i{flex:0 0 auto;width:16px;height:16px}
#emList{display:grid;gap:8px}
.em-row{display:grid;gap:9px;padding:11px 12px;border:1px solid var(--line-soft);border-radius:12px;background:#0f1418;cursor:pointer;transition:border-color .15s}
.em-row:hover,.em-row:focus-visible{border-color:color-mix(in srgb,var(--accent) 45%,var(--line-soft));outline:none}
.em-row-top{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:10px}
.em-row-ico{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:rgba(124,92,255,.13);color:#c4b5fd}
.em-row-ico .cm-i{width:17px;height:17px}
.em-row-main{display:grid;gap:2px;min-width:0}
.em-row-main b{overflow:hidden;color:var(--text);font-size:13px;line-height:1.3;text-overflow:ellipsis;white-space:nowrap}
.em-row-main small{overflow:hidden;color:var(--muted);font-size:11px;text-overflow:ellipsis;white-space:nowrap}
.em-bar{display:flex;height:6px;overflow:hidden;border-radius:999px;background:#1b232a}
.em-bar i{display:block;height:100%}
.em-bar .s{background:#35cf9a}.em-bar .f{background:#f06b7c}.em-bar .k{background:#5b6670}
.em-row-foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px}
.em-counts{display:flex;flex-wrap:wrap;gap:4px 12px;color:#aeb8c0;font-size:11.5px}
.em-counts>span{display:inline-flex;align-items:center;gap:4px}
.em-counts .cm-i{width:13px;height:13px}
.em-counts .s{color:#6ee7b7}.em-counts .f{color:#ffa0ad}.em-counts .t{color:var(--muted)}
.em-acts{display:flex;flex-wrap:wrap;gap:6px}
.em-acts .cm-btn{height:30px;padding:0 10px;font-size:11.5px}
.em-acts .cm-btn .cm-i{width:13px;height:13px}
.em-note{display:flex;align-items:flex-start;gap:6px;margin:0;padding:7px 9px;border-radius:9px;background:rgba(242,189,85,.07);color:#f5d9a0;font-size:11.5px;line-height:1.45}
.em-note .cm-i{flex:0 0 auto;width:14px;height:14px;margin-top:1px}
.em-two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.em-test{grid-template-columns:minmax(0,1fr) auto}
.em-test .cm-btn{height:auto;min-height:36px}
.em-sub{display:block;margin-top:5px;color:var(--muted);font-size:11px;line-height:1.45;word-break:break-word}
.em-sub:empty{display:none}
.em-img-row{display:grid;grid-template-columns:auto minmax(0,1fr);gap:8px}
.em-img-row .cm-btn{height:auto;min-height:36px}
.em-img-prev{position:relative;max-width:320px;margin-top:8px;overflow:hidden;border:1px solid var(--line-soft);border-radius:10px;background:#0b0f12}
.em-img-prev img{display:block;width:100%;height:auto;max-height:180px;object-fit:cover}
.em-img-prev .cm-ib{position:absolute;top:6px;right:6px;background:rgba(0,0,0,.65)}
#emModal .cm-f em.over{color:#f5d9a0}
#emModal .cm-f small{color:var(--muted);font-weight:500}
.em-side{display:grid;gap:10px;align-content:start}
.em-pv-bar{display:flex;align-items:center;justify-content:space-between;gap:8px}
.em-pv-bar>span{color:var(--muted);font-size:11px}
.em-inbox{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:10px;padding:10px 12px;border-radius:12px;background:#f5f6fa;color:#1d1f27}
.em-ib-ava{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#6247f5;color:#fff;font-size:14px;font-weight:800}
.em-ib-txt{display:grid;gap:1px;min-width:0;font-size:12.5px;line-height:1.35}
.em-ib-txt b{font-size:13px}
.em-ib-txt span{overflow:hidden;color:#5d6270;text-overflow:ellipsis;white-space:nowrap}
.em-ib-txt strong{color:#1d1f27}
.em-inbox time{color:#7a8090;font-size:11px}
.em-pv{display:flex;justify-content:center;padding:12px;overflow:hidden;border:1px solid var(--line-soft);border-radius:14px;background:#0b0f12}
.em-pv-box{position:relative;overflow:hidden;border-radius:12px;background:#eef0f6;box-shadow:0 10px 30px rgba(0,0,0,.35)}
.em-pv-box iframe{position:absolute;top:0;left:0;border:0;background:#eef0f6;transform-origin:0 0}
.em-sec{display:grid;gap:2px;margin:6px 0 2px}
.em-sec b{color:var(--text);font-size:12.5px}
.em-sec small{color:var(--muted);font-size:11px;line-height:1.45}
.em-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px}
.em-stat{padding:9px 10px;border:1px solid var(--line-soft);border-radius:10px;background:#0f1418}
.em-stat b{display:block;color:var(--text);font-size:17px}
.em-stat small{color:var(--muted);font-size:10.5px;letter-spacing:.05em;text-transform:uppercase}
.em-stat.s b{color:#6ee7b7}.em-stat.f b{color:#ffa0ad}
.em-det{display:grid;gap:12px}
.em-det h4{margin:4px 0 0;color:var(--text);font-size:12.5px}
.em-probs{display:grid;gap:6px}
.em-prob{display:grid;gap:2px;padding:8px 10px;border:1px solid var(--line-soft);border-radius:9px;background:#0f1418;font-size:11.5px}
.em-prob b{color:var(--text);word-break:break-all}
.em-prob span{color:#ffa0ad;line-height:1.4}
.em-prob span.w{color:#f5d9a0}
.em-uns{display:grid;gap:6px;margin-top:10px}
.em-un{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 10px;border:1px solid var(--line-soft);border-radius:10px;background:#0f1418}
.em-un>span{display:grid;min-width:0}
.em-un b{color:var(--text);font-size:12.5px;word-break:break-all}
.em-un small{color:var(--muted);font-size:11px}
@media(max-width:760px){
  .em-two{grid-template-columns:1fr}
  .em-test{grid-template-columns:minmax(0,1fr) auto}
  .em-stats{grid-template-columns:repeat(2,minmax(0,1fr))}
  .em-row-top{grid-template-columns:auto minmax(0,1fr)}
  .em-row-top .cm-pill{grid-column:2;justify-self:start}
  .em-acts{width:100%}
  .em-acts .cm-btn{flex:1 1 auto}
}
</style>
<div class="cm-page" id="emPage">
  <div class="cm-kpis" id="emKpis"><div class="cm-kpi"><span><b>…</b><small>Loading</small></span></div></div>
  <div id="emAlerts"></div>
  <div class="cm-tiles">
    <button type="button" class="cm-tile" id="emCompose" data-i="send"><span><b>Write an email</b><small>To everyone with an email · preview · test first</small></span><em>New</em></button>
    <button type="button" class="cm-tile" id="emSetup" data-i="plug"><span><b>Mail server &amp; speed</b><small>Sender, SMTP login, emails per minute and per day</small></span><em id="emSetupState">—</em></button>
    <button type="button" class="cm-tile" id="emUnsub" data-i="shield"><span><b>Unsubscribed</b><small>People who asked for no more emails</small></span><em id="emUnsubCount">—</em></button>
  </div>
  <section class="cm-panel"><div class="cm-panel-h" data-i="megaphone"><b>Campaigns</b><small id="emListNote"></small><span class="cm-grow"></span><button type="button" class="cm-btn ghost" id="emReload">Refresh</button></div>
    <div class="cm-panel-b"><div id="emList"><div class="cm-skel"><i></i><i></i></div></div></div></section>
</div>

<!-- Compose -->
<div class="dash-modal cm-modal" id="emModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="emHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>EMAIL TO EVERYONE</span><h3 id="emHead">New email</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" data-x></button></header>
  <div class="cm-body"><div class="cm-edit">
    <form class="cm-form" id="emForm" autocomplete="off" novalidate>
      <label class="cm-f"><span data-i="text">Subject <em id="emSubjectC"></em></span><input id="emSubject" maxlength="150" placeholder="Big news from WaizEarn"></label>
      <label class="cm-f"><span data-i="eye">Preview text <small>optional · shown after the subject in the inbox</small> <em id="emPreC"></em></span><input id="emPre" maxlength="150" placeholder="New rewards are waiting for you this week"></label>
      <label class="cm-f"><span data-i="text">Heading <em id="emHeadingC"></em></span><input id="emHeading" maxlength="150" placeholder="Hi {name}, here is what's new"></label>
      <label class="cm-f"><span data-i="msg">Message <em id="emBodyC"></em></span><textarea id="emBody" rows="9" maxlength="8000" placeholder="Write your message. Leave a blank line between paragraphs."></textarea></label>
      <div class="cm-tokens"><button type="button" class="cm-chip" id="emTokName" data-ti="user">{name}</button><button type="button" class="cm-chip" id="emTokBold" data-ti="text">Bold</button><button type="button" class="cm-chip" id="emTokList" data-ti="list">List</button></div>
      <p class="cm-hint" data-i="info"><span>A blank line starts a new paragraph · lines starting with “- ” become a list · **text** is bold · links (https://…) work as typed · {name} becomes each person's username.</span></p>
      <div class="cm-f"><span data-i="image">Image <small>optional · JPG, PNG or GIF · up to 2 MB</small></span>
        <div class="em-img-row"><button type="button" class="cm-btn" id="emImgPick" data-ti="upload">Upload image</button><input id="emImgUrl" inputmode="url" maxlength="500" placeholder="or paste an https:// image link" spellcheck="false"></div>
        <input type="file" id="emImgFile" accept="image/png,image/jpeg,image/gif" hidden>
        <div class="em-img-prev" id="emImgPrev" hidden><img alt="Email image"><button type="button" class="cm-ib" id="emImgDel" aria-label="Remove image" data-x></button></div></div>
      <div class="cm-f"><span data-i="link">Button <small>optional</small></span>
        <div class="em-two"><input id="emBtnText" maxlength="40" placeholder="Button label, e.g. Open WaizEarn" aria-label="Button label"><input id="emBtnUrl" maxlength="500" inputmode="url" placeholder="https://waizearn.com" spellcheck="false" aria-label="Button link"></div></div>
      <div class="cm-f"><span data-i="users">Who receives it</span><div id="emAudience"></div></div>
      <div class="cm-f"><span data-i="send">Send yourself a test first</span>
        <div class="em-two em-test"><input id="emTestTo" type="email" inputmode="email" maxlength="300" placeholder="you@example.com" spellcheck="false" aria-label="Test address"><button type="button" class="cm-btn" id="emTestBtn">Send test</button></div>
        <small class="em-sub" id="emTestNote"></small></div>
    </form>
    <div class="cm-side em-side"><!-- a div, not <aside>: the dashboard styles every <aside> as its sidebar -->
      <div class="em-pv-bar"><div id="emView"></div><span>Live preview</span></div>
      <div class="em-inbox" id="emInbox"></div>
      <div class="em-pv" id="emPv"><div class="em-pv-box" id="emPvBox"><iframe id="emFrame" title="Email preview" sandbox="allow-same-origin"></iframe></div></div>
    </div>
  </div></div>
  <footer class="cm-foot"><span class="cm-msg" id="emMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button>
    <button type="button" class="cm-btn primary" id="emSend">Send to everyone</button></footer>
</section></div>

<!-- Mail server & speed -->
<div class="dash-modal cm-modal" id="emSetModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="emSetHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>DELIVERY</span><h3 id="emSetHead">Mail server &amp; speed</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" data-x></button></header>
  <div class="cm-body"><form class="cm-form" id="emSetForm" autocomplete="off" novalidate>
    <div class="em-sec"><b>Speed</b><small>Stay under your email provider's sending limits — every email counts, tests and the site's own verification emails too. A campaign that reaches the daily limit continues the next day (Manila time).</small></div>
    <div class="em-two"><label class="cm-f"><span>Emails per minute</span><input id="esPerMin" type="number" min="1" max="120" step="1"></label><label class="cm-f"><span>Emails per day</span><input id="esPerDay" type="number" min="1" max="100000" step="1"></label></div>
    <div class="em-sec"><b>Sender</b><small>Use an address on your own domain (for example hello@waizearn.com) with SPF and DKIM set at your host, so emails reach the inbox instead of spam.</small></div>
    <div class="em-two"><label class="cm-f"><span>From name</span><input id="esFromName" maxlength="60" placeholder="WaizEarn"></label><label class="cm-f"><span>From email</span><input id="esFromEmail" type="email" maxlength="190" placeholder="hello@waizearn.com" spellcheck="false"></label></div>
    <div class="em-two"><label class="cm-f"><span>Replies go to <small>optional</small></span><input id="esReplyTo" type="email" maxlength="190" placeholder="support@waizearn.com" spellcheck="false"></label><label class="cm-f"><span>Website address</span><input id="esOrigin" maxlength="120" placeholder="https://waizearn.com" spellcheck="false"></label></div>
    <div class="em-sec"><b>Mail server (SMTP)</b><small id="esSrvNote"></small></div>
    <div id="esSrvFields" class="cm-form">
      <label class="cm-f"><span>Server</span><input id="esHost" maxlength="190" placeholder="smtp.hostinger.com" spellcheck="false"></label>
      <div class="em-two"><label class="cm-f"><span>Security</span><select id="esSecure"><option value="ssl">SSL (port 465)</option><option value="tls">STARTTLS (port 587)</option><option value="none">None (not recommended)</option></select></label><label class="cm-f"><span>Port</span><input id="esPort" type="number" min="1" max="65535" step="1"></label></div>
      <div class="em-two"><label class="cm-f"><span>Username</span><input id="esUser" maxlength="190" autocomplete="off" spellcheck="false" placeholder="hello@waizearn.com"></label><label class="cm-f"><span>Password</span><input id="esPass" type="password" maxlength="300" autocomplete="new-password"></label></div>
      <label class="cm-sw"><span class="cm-switch"><input type="checkbox" id="esInsecure"><i></i></span><span><b>Skip the certificate check</b><small>Only if your mail server uses a self-signed certificate</small></span></label>
    </div>
  </form></div>
  <footer class="cm-foot"><span class="cm-msg" id="esMsg" role="status"></span>
    <button type="button" class="cm-btn" id="esTest">Test connection</button>
    <button type="button" class="cm-btn primary" id="esSave">Save</button></footer>
</section></div>

<!-- Unsubscribed -->
<div class="dash-modal cm-modal" id="emUnModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="emUnHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span id="emUnTotal">UNSUBSCRIBED</span><h3 id="emUnHead">No more emails</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" data-x></button></header>
  <div class="cm-body"><div class="cm-stack"><p class="cm-intro" data-i="info"><span>These people used the unsubscribe link (or their mail app's unsubscribe button). No campaign sends to them. Remove someone only if they asked to get emails again.</span></p>
    <input id="emUnSearch" type="search" placeholder="Search an address" autocomplete="off" spellcheck="false">
    <div class="em-uns" id="emUnList"></div></div></div>
</section></div>

<!-- Campaign -->
<div class="dash-modal cm-modal" id="emDetModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="emDetHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>CAMPAIGN</span><h3 id="emDetHead">Email</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" data-x></button></header>
  <div class="cm-body"><div class="em-det">
    <div id="emDetStats"><div class="cm-skel"><i></i></div></div>
    <div id="emDetProblems"></div>
    <div class="em-pv-bar"><div id="emDetView"></div><span>The email</span></div>
    <div class="em-pv" id="emDetPv"><div class="em-pv-box" id="emDetBox"><iframe id="emDetFrame" title="Campaign email" sandbox="allow-same-origin"></iframe></div></div>
  </div></div>
</section></div>

<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const ROOT = <?= json_encode($emRoot) ?>;
  const API = <?= json_encode(dashApiUrl('email-broadcast.php')) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const call = (body, timeout) => CM.api(API, body instanceof FormData ? body : { ...body, csrf_token: CSRF }, { timeout: timeout || 30000, csrf: CSRF });
  const post = async (body, timeout) => {
    const j = await call(body, timeout);
    if (!j || j.success === false) throw Object.assign(new Error((j && j.message) || 'The action failed.'), { errors: (j && j.errors) || {} });
    return j;
  };
  const SCOPE = '#emPage, #emModal, #emSetModal, #emUnModal, #emDetModal';
  $$(SCOPE.split(', ').map((s) => s + ' [data-i]').join(', ')).forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.i)));
  $$('#emModal [data-ti]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.ti)));
  $$(SCOPE.split(', ').map((s) => s + ' [data-x]').join(', ')).forEach((el) => { el.innerHTML = ico('x'); });

  const S = { ov: null, campaigns: [], timer: 0, image: '', imageSrc: '', view: 'phone', dview: 'phone', audience: 'all', nonce: '', tested: false, detail: 0 };
  const STATUS = { sending: ['info', 'send', 'Sending'], paused: ['warn', 'pause', 'Paused'], done: ['ok', 'check', 'Done'], cancelled: ['mute', 'x', 'Cancelled'] };
  const when = (ts) => ts ? new Date(ts * 1000).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
  const newNonce = () => Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join('');
  const aud = () => (S.ov && S.ov.audience) || { all: 0, verified: 0, unsubscribed: 0 };
  const lim = () => (S.ov && S.ov.limits) || { per_minute: 20, per_day: 1000, sent_today: 0, left_today: 1000 };
  const srv = () => (S.ov && S.ov.server) || {};
  const people = (n) => `${nf(n)} ${Number(n) === 1 ? 'person' : 'people'}`;
  const dur = (mins) => mins < 2 ? 'about a minute' : mins < 60 ? `about ${mins} minutes` : `about ${Math.round(mins / 6) / 10} hours`;
  /** How long n emails take at the current limits. */
  function eta(n) {
    const L = lim(), perMin = Math.max(1, Number(L.per_minute)), perDay = Math.max(1, Number(L.per_day)), left = Math.max(0, Number(L.left_today));
    if (n <= left) return `At up to ${nf(perMin)} a minute it goes out in ${dur(Math.ceil(n / perMin))}.`;
    const days = (left > 0 ? 1 : 0) + Math.ceil((n - left) / perDay);
    return `At ${nf(perDay)} a day it takes about ${days} ${days === 1 ? 'day' : 'days'}${left > 0 ? '' : ', starting tomorrow (today\'s limit is used up)'}.`;
  }

  /* ---------------- overview ---------------- */
  async function loadOverview(manual) {
    try {
      const j = await post({ operation: 'overview' });
      S.ov = j; S.campaigns = j.campaigns || [];
      paintKpis(); paintAlerts(); paintList();
      if (manual) CM.toast('success', 'Up to date', '');
    } catch (e) {
      $('#emList').innerHTML = `<p class="cm-empty sm">${ico('alert')}${esc(e.message)}</p>`;
    }
    schedule();
  }
  function paintKpis() {
    const a = aud(), L = lim(), s = srv();
    const st = s.local ? ['warn', 'Local outbox', 'this copy saves emails as files'] : s.ready ? ['ok', 'Ready', s.host || 'mail server'] : ['bad', 'Not set up', 'mail server'];
    $('#emKpis').innerHTML = [
      ['users', nf(a.all), 'people with an email', 'info'],
      ['shield', nf(a.unsubscribed), 'unsubscribed', ''],
      ['send', `${nf(L.sent_today)} / ${nf(L.per_day)}`, 'sent today', Number(L.left_today) <= 0 ? 'warn' : ''],
      ['plug', st[1], st[2], st[0]],
    ].map(([i, n, l, c]) => `<div class="cm-kpi ${c}">${ico(i)}<span><b>${esc(String(n))}</b><small>${esc(l)}</small></span></div>`).join('');
    const em = $('#emSetupState');
    em.textContent = st[1]; em.className = s.ready && !s.local ? 'ok' : '';
    $('#emUnsubCount').textContent = nf(a.unsubscribed);
  }
  function paintAlerts() {
    const s = srv(), h = (S.ov && S.ov.hold) || {}, L = lim(), out = [];
    if (s.local) out.push(['warn', 'info', `This is a local copy of the site: emails are saved as files in ${s.outbox}, never sent. The live site sends them through its mail server.`]);
    else if (!s.ready) out.push(['bad', 'alert', 'The mail server is not set up yet — open Mail server & speed. Nothing can be sent until it is.']);
    if (h.until) out.push(['warn', 'clock', `${h.note} Next try: ${when(h.until)}.`]);
    if (Number(L.left_today) <= 0 && S.campaigns.some((c) => c.status === 'sending')) out.push(['warn', 'clock', `Today's limit of ${nf(L.per_day)} emails is reached — sending continues after midnight (Manila).`]);
    $('#emAlerts').innerHTML = out.map(([t, i, m]) => `<div class="cm-alert ${t}">${ico(i)}<span>${esc(m)}</span></div>`).join('');
  }
  function actions(c) {
    const a = [];
    if (c.status === 'sending') a.push(['pause', 'pause', 'Pause']);
    if (c.status === 'paused') a.push(['resume', 'play', 'Resume']);
    if (c.failed > 0 && c.status !== 'cancelled') a.push(['retry', 'repeat', `Retry ${nf(c.failed)} failed`]);
    if (c.status === 'sending' || c.status === 'paused') a.push(['cancel', 'x', 'Cancel']);
    a.push(['copy', 'copy', 'Use again']);
    return a.map(([k, i, l]) => `<button type="button" class="cm-btn ${k === 'cancel' ? 'danger' : 'ghost'}" data-act="${k}" data-id="${c.id}">${ico(i)}<span>${esc(l)}</span></button>`).join('');
  }
  function bar(c) {
    const t = Math.max(1, c.total), pct = (n) => (100 * n / t).toFixed(2) + '%';
    return `<div class="em-bar" role="img" aria-label="${nf(c.sent)} of ${nf(c.total)} sent"><i class="s" style="width:${pct(c.sent)}"></i><i class="f" style="width:${pct(c.failed)}"></i><i class="k" style="width:${pct(c.skipped)}"></i></div>`;
  }
  function counts(c) {
    return `<span class="em-counts"><span class="s">${ico('check')}${nf(c.sent)} sent</span>${c.pending ? `<span>${ico('clock')}${nf(c.pending)} waiting</span>` : ''}`
      + `${c.failed ? `<span class="f">${ico('alert')}${nf(c.failed)} failed</span>` : ''}${c.skipped ? `<span>${ico('eyeoff')}${nf(c.skipped)} skipped</span>` : ''}<span class="t">of ${nf(c.total)}</span></span>`;
  }
  function rowHtml(c) {
    const st = STATUS[c.status] || ['mute', 'info', c.status];
    return `<article class="em-row" data-open="${c.id}" tabindex="0">
      <div class="em-row-top"><span class="em-row-ico">${ico('send')}</span>
        <div class="em-row-main"><b>${esc(c.subject)}</b><small>${esc(c.audience === 'verified' ? 'Verified emails' : 'Everyone with an email')} · ${esc(when(c.created_at))}${c.finished_at ? ' · finished ' + esc(when(c.finished_at)) : ''}</small></div>
        <span class="cm-pill ${st[0]}">${ico(st[1])}${esc(st[2])}</span></div>
      ${bar(c)}
      <div class="em-row-foot">${counts(c)}<span class="em-acts">${actions(c)}</span></div>
      ${c.note ? `<p class="em-note">${ico('info')}<span>${esc(c.note)}</span></p>` : ''}
    </article>`;
  }
  function paintList() {
    const list = S.campaigns, sending = list.filter((c) => c.status === 'sending').length;
    $('#emListNote').textContent = list.length ? (sending ? `${sending} sending` : `${list.length} in history`) : '';
    $('#emList').innerHTML = list.length ? list.map(rowHtml).join('') : `<p class="cm-empty sm">${ico('send')}No emails sent yet — press Write an email.</p>`;
  }
  $('#emList').addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (b) { e.stopPropagation(); act(b.dataset.act, Number(b.dataset.id), b); return; }
    const row = e.target.closest('[data-open]');
    if (row) openDetail(Number(row.dataset.open));
  });
  $('#emList').addEventListener('keydown', (e) => {
    const row = e.target.closest && e.target.closest('[data-open]');
    if (row && e.target === row && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openDetail(Number(row.dataset.open)); }
  });

  /* ---------------- keep sending while the page is open ---------------- */
  function schedule(ms) {
    clearTimeout(S.timer);
    const sending = S.campaigns.some((c) => c.status === 'sending');
    S.timer = setTimeout(tick, ms > 0 ? ms : (sending ? 20000 : 60000));
  }
  async function tick() {
    if (document.hidden || !S.ov) { schedule(); return; }
    const sending = S.campaigns.some((c) => c.status === 'sending');
    try {
      const j = await post({ operation: sending ? 'process' : 'campaigns' }, 45000);
      S.campaigns = j.campaigns || S.campaigns;
      if (j.limits) S.ov.limits = j.limits;
      if (j.hold) S.ov.hold = j.hold;
      paintKpis(); paintAlerts(); paintList();
      if (S.detail) loadDetail(S.detail, true);
    } catch (e) { /* the next refresh tries again */ }
    schedule();
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden && S.ov) schedule(800); });

  async function act(action, id, btn) {
    const c = S.campaigns.find((x) => x.id === id);
    if (!c) return;
    if (action === 'copy') { await detModal.close(true); openCompose(c); return; }
    const confirms = {
      cancel: { tone: 'danger', icon: 'x', kicker: 'CANCEL CAMPAIGN', title: 'Stop this email for good?', message: `${people(c.pending)} who have not received it yet will not get it. Emails already sent stay sent.`, confirmText: 'Cancel campaign', cancelText: 'Keep sending' },
      retry: { tone: 'primary', icon: 'repeat', kicker: 'RETRY', title: `Try the ${nf(c.failed)} failed ${c.failed === 1 ? 'email' : 'emails'} again?`, message: 'Addresses the mail server refused for good (for example a mailbox that does not exist) will most likely fail again.', confirmText: 'Retry' },
    };
    await CM.run({
      trigger: btn, label: { pause: 'Pausing', resume: 'Resuming', cancel: 'Cancelling', retry: 'Queueing' }[action],
      done: { pause: 'Paused', resume: 'Sending again', cancel: 'Cancelled', retry: 'Queued again' }[action], fail: 'Could not do that', confirm: confirms[action],
      task: () => post({ operation: 'action', id, action }),
      after: (j) => {
        if (j && j.campaigns) S.campaigns = j.campaigns;
        if (j && j.hold) S.ov.hold = j.hold;
        paintList(); paintAlerts();
        schedule(action === 'resume' || action === 'retry' ? 1500 : 0);
        if (S.detail === id) loadDetail(id, true);
      },
    });
  }

  /* ---------------- compose ---------------- */
  const compose = CM.modal($('#emModal'), { onClose: () => clearTimeout(pvT) });
  const F = { subject: $('#emSubject'), pre: $('#emPre'), heading: $('#emHeading'), body: $('#emBody'), btnText: $('#emBtnText'), btnUrl: $('#emBtnUrl'), imgUrl: $('#emImgUrl'), testTo: $('#emTestTo') };
  const FIELD = { subject: F.subject, preheader: F.pre, heading: F.heading, body: F.body, button_text: F.btnText, button_url: F.btnUrl, image_url: F.imgUrl, test_to: F.testTo };
  const COUNTERS = [[F.subject, '#emSubjectC', 150], [F.pre, '#emPreC', 150], [F.heading, '#emHeadingC', 150], [F.body, '#emBodyC', 8000]];
  const draft = () => ({ subject: F.subject.value, preheader: F.pre.value, heading: F.heading.value, body: F.body.value, image_url: S.image, button_text: F.btnText.value, button_url: F.btnUrl.value, audience: S.audience });
  function count() { COUNTERS.forEach(([el, sel, max]) => { const n = el.value.length, em = $(sel); em.textContent = n ? `${nf(n)}/${nf(max)}` : ''; em.classList.toggle('over', n > max * 0.95); }); }
  const clearBad = () => Object.values(FIELD).forEach((el) => el.classList.remove('cm-bad'));
  function showErrors(errors) {
    const keys = Object.keys(errors || {}).filter((k) => FIELD[k]);
    keys.forEach((k) => FIELD[k].classList.add('cm-bad'));
    if (keys[0]) FIELD[keys[0]].focus();
  }
  function localCheck() {
    const d = draft(), e = {};
    if (!d.subject.trim()) e.subject = 'Write a subject.';
    if (!d.heading.trim()) e.heading = 'Write a heading.';
    if (!d.body.trim()) e.body = 'Write the message.';
    if (!!d.button_text.trim() !== !!d.button_url.trim()) e[d.button_text.trim() ? 'button_url' : 'button_text'] = 'A button needs both a label and a link.';
    else if (d.button_url.trim() && !/^https:\/\/\S+$/i.test(d.button_url.trim())) e.button_url = 'The button link must be a full https:// address.';
    if (F.imgUrl.value.trim() && !S.image) e.image_url = 'The image link must be a full https:// address.';
    return e;
  }
  function paintSend() {
    const n = S.audience === 'verified' ? aud().verified : aud().all, b = $('#emSend');
    b.innerHTML = `${ico('send')}<span>Send to ${people(n)}</span>`;
    b.disabled = !srv().ready || n < 1;
  }
  function paintImage() {
    const box = $('#emImgPrev');
    box.hidden = !S.image;
    if (S.image) box.querySelector('img').src = S.imageSrc || S.image;
  }
  function openCompose(src) {
    const c = src || {};
    S.nonce = newNonce(); S.tested = false;
    F.subject.value = c.subject || ''; F.pre.value = c.preheader || ''; F.heading.value = c.heading || ''; F.body.value = c.body || '';
    F.btnText.value = c.button_text || ''; F.btnUrl.value = c.button_url || '';
    S.image = c.image_url || '';
    S.imageSrc = S.image.startsWith('/') ? ROOT + S.image : S.image;
    F.imgUrl.value = /^https:/i.test(S.image) ? S.image : '';
    S.audience = c.audience === 'verified' ? 'verified' : 'all';
    const a = aud();
    CM.seg($('#emAudience'), [['all', `Everyone with an email · ${nf(a.all)}`, 'users'], ['verified', `Verified only · ${nf(a.verified)}`, 'shield']], S.audience, (v) => { S.audience = v; compose.dirty = true; paintSend(); });
    F.testTo.value = (S.ov.settings && S.ov.settings.last_test_to) || '';
    $('#emTestNote').textContent = '';
    $('#emHead').textContent = src ? 'New email (from a sent one)' : 'New email';
    clearBad(); paintImage(); paintSend(); count(); CM.status($('#emMsg'), '', '');
    compose.dirty = !!src;
    compose.open();
    preview();
  }
  let lastField = F.body;
  [F.subject, F.pre, F.heading, F.body].forEach((el) => el.addEventListener('focus', () => { lastField = el; }));
  [F.subject, F.pre, F.heading, F.body, F.btnText, F.btnUrl, F.testTo].forEach((el) => el.addEventListener('input', () => {
    el.classList.remove('cm-bad');
    if (el !== F.testTo) { compose.dirty = true; count(); schedulePreview(); }
  }));
  function insertText(el, before, after = '') {
    const s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? s, sel = el.value.slice(s, e);
    el.value = el.value.slice(0, s) + before + sel + after + el.value.slice(e);
    const pos = sel ? s + before.length + sel.length + after.length : s + before.length;
    el.focus(); el.setSelectionRange(pos, pos);
    el.dispatchEvent(new Event('input'));
  }
  $('#emTokName').onclick = () => insertText(lastField, '{name}');
  $('#emTokBold').onclick = () => insertText(F.body, '**', '**');
  $('#emTokList').onclick = () => { const s = F.body.selectionStart ?? F.body.value.length; insertText(F.body, (s > 0 && F.body.value[s - 1] !== '\n' ? '\n' : '') + '- '); };

  $('#emImgPick').onclick = () => $('#emImgFile').click();
  $('#emImgFile').onchange = async (e) => {
    const file = e.target.files && e.target.files[0];
    e.target.value = '';
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) { CM.toast('error', 'Image too large', 'Use an image up to 2 MB.'); return; }
    const fd = new FormData();
    fd.append('operation', 'upload'); fd.append('csrf_token', CSRF); fd.append('image', file);
    const b = $('#emImgPick'), old = b.innerHTML;
    b.disabled = true; b.textContent = 'Uploading…';
    try {
      const j = await post(fd, 60000);
      S.image = j.path; S.imageSrc = j.preview; F.imgUrl.value = ''; F.imgUrl.classList.remove('cm-bad');
      compose.dirty = true; paintImage(); schedulePreview();
    } catch (err) { CM.toast('error', 'Image not uploaded', err.message); }
    finally { b.disabled = false; b.innerHTML = old; }
  };
  F.imgUrl.addEventListener('input', () => {
    const v = F.imgUrl.value.trim();
    S.image = /^https:\/\/\S+$/i.test(v) ? v : ''; S.imageSrc = S.image;
    compose.dirty = true; paintImage(); schedulePreview();
  });
  $('#emImgDel').onclick = () => { S.image = ''; S.imageSrc = ''; F.imgUrl.value = ''; compose.dirty = true; paintImage(); schedulePreview(); };

  /* the preview is rendered by the server — exactly the email that is sent */
  let pvT = 0, pvSeq = 0;
  const schedulePreview = () => { clearTimeout(pvT); pvT = setTimeout(preview, 400); };
  async function preview() {
    const seq = ++pvSeq;
    try {
      const j = await post({ operation: 'preview', ...draft() }, 20000);
      if (seq !== pvSeq) return;
      $('#emInbox').innerHTML = `<span class="em-ib-ava">W</span><span class="em-ib-txt"><b>${esc(srv().from_name || 'WaizEarn')}</b><span><strong>${esc(j.subject || 'Your subject')}</strong> — ${esc(F.pre.value.trim() || F.heading.value.trim() || 'preview text')}</span></span><time>now</time>`;
      showFrame($('#emFrame'), $('#emPvBox'), $('#emPv'), () => S.view, j.html);
    } catch (e) { CM.status($('#emMsg'), 'error', e.message); }
  }
  function showFrame(frame, box, wrap, view, html) {
    frame.onload = () => fitFrame(frame, box, wrap, view());
    frame.srcdoc = html;
  }
  function fitFrame(frame, box, wrap, view) {
    const w = view === 'desktop' ? 680 : 375;
    frame.style.width = w + 'px';
    const doc = frame.contentDocument;
    const h = doc && doc.documentElement ? Math.max(doc.documentElement.scrollHeight, doc.body ? doc.body.scrollHeight : 0) : 800;
    frame.style.height = h + 'px';
    const scale = Math.min(1, Math.max(180, wrap.clientWidth - 26) / w);
    frame.style.transform = `scale(${scale})`;
    box.style.width = Math.round(w * scale) + 'px';
    box.style.height = Math.round(h * scale) + 'px';
  }
  CM.seg($('#emView'), [['phone', 'Phone'], ['desktop', 'Desktop']], 'phone', (v) => { S.view = v; fitFrame($('#emFrame'), $('#emPvBox'), $('#emPv'), v); });
  CM.seg($('#emDetView'), [['phone', 'Phone'], ['desktop', 'Desktop']], 'phone', (v) => { S.dview = v; fitFrame($('#emDetFrame'), $('#emDetBox'), $('#emDetPv'), v); });
  let rT = 0;
  window.addEventListener('resize', () => {
    clearTimeout(rT);
    rT = setTimeout(() => {
      if ($('#emModal').classList.contains('open')) fitFrame($('#emFrame'), $('#emPvBox'), $('#emPv'), S.view);
      if ($('#emDetModal').classList.contains('open')) fitFrame($('#emDetFrame'), $('#emDetBox'), $('#emDetPv'), S.dview);
    }, 150);
  });

  $('#emTestBtn').onclick = async () => {
    clearBad();
    const e = localCheck(), to = F.testTo.value.trim();
    if (!to) e.test_to = 'Enter your email address.';
    if (Object.keys(e).length) { showErrors(e); CM.status($('#emMsg'), 'error', Object.values(e)[0]); return; }
    const b = $('#emTestBtn'), old = b.innerHTML;
    b.disabled = true; b.textContent = 'Sending…'; CM.status($('#emMsg'), '', '');
    try {
      const j = await call({ operation: 'test', ...draft(), to }, 60000);
      if (!j || !j.success) {
        showErrors(j && j.errors);
        const m = (j && j.message) || 'The test was not sent.';
        CM.status($('#emMsg'), 'error', m); CM.toast('error', 'Test not sent', m);
        return;
      }
      S.tested = true;
      if (S.ov.settings) S.ov.settings.last_test_to = to;
      if (j.limits) S.ov.limits = j.limits;
      $('#emTestNote').textContent = (j.results || []).map((r) => `${r.to}: ${r.message}`).join(' · ');
      CM.status($('#emMsg'), 'ok', j.message); CM.toast('success', j.local ? 'Test saved' : 'Test sent', j.message);
      paintKpis();
    } catch (err) { CM.status($('#emMsg'), 'error', err.message); }
    finally { b.disabled = false; b.innerHTML = old; }
  };

  $('#emSend').onclick = async () => {
    clearBad();
    const e = localCheck();
    if (Object.keys(e).length) { showErrors(e); CM.status($('#emMsg'), 'error', Object.values(e)[0]); return; }
    const n = S.audience === 'verified' ? aud().verified : aud().all;
    const ok = await CM.confirm({
      tone: 'primary', icon: 'send', kicker: 'SEND TO EVERYONE', title: `Send this email to ${people(n)}?`,
      message: `${eta(n)} You can pause or cancel it at any time.${S.tested ? '' : ' You have not sent yourself a test yet — it is the best way to see the email the way people will.'}`,
      confirmText: `Send to ${nf(n)}`, cancelText: 'Not yet',
    });
    if (!ok) return;
    const b = $('#emSend');
    b.disabled = true; CM.status($('#emMsg'), '', 'Queueing…');
    try {
      const j = await call({ operation: 'create', ...draft(), nonce: S.nonce }, 120000);
      if (!j || !j.success) { showErrors(j && j.errors); CM.status($('#emMsg'), 'error', (j && j.message) || 'Sending did not start.'); return; }
      S.campaigns = j.campaigns || S.campaigns;
      paintList(); paintAlerts();
      compose.dirty = false;
      await compose.close(true);
      CM.toast('success', j.duplicate ? 'Already sending' : 'Sending started', `${people(j.campaign.total)} queued. ${eta(j.campaign.total)}`);
      schedule(1500);
    } catch (err) { CM.status($('#emMsg'), 'error', err.message); }
    finally { paintSend(); }
  };

  /* ---------------- mail server & speed ---------------- */
  const setModal = CM.modal($('#emSetModal'));
  const SF = { perMin: $('#esPerMin'), perDay: $('#esPerDay'), fromName: $('#esFromName'), fromEmail: $('#esFromEmail'), replyTo: $('#esReplyTo'), origin: $('#esOrigin'),
               host: $('#esHost'), secure: $('#esSecure'), port: $('#esPort'), user: $('#esUser'), pass: $('#esPass'), insecure: $('#esInsecure') };
  const SERR = { per_minute: SF.perMin, per_day: SF.perDay, from_name: SF.fromName, from_email: SF.fromEmail, reply_to: SF.replyTo, site_origin: SF.origin, smtp_host: SF.host };
  const fromConfig = () => srv().source === 'config';
  function openSettings() {
    const s = S.ov.settings || {}, v = srv();
    SF.perMin.value = s.per_minute; SF.perDay.value = s.per_day; SF.fromName.value = s.from_name || ''; SF.fromEmail.value = s.from_email || '';
    SF.replyTo.value = s.reply_to || ''; SF.origin.value = s.site_origin || '';
    SF.host.value = s.smtp_host || ''; SF.secure.value = s.smtp_secure || 'ssl'; SF.port.value = s.smtp_port || 465; SF.user.value = s.smtp_user || '';
    SF.pass.value = ''; SF.pass.placeholder = s.has_password ? '•••••••• saved — type to change' : 'Password';
    SF.insecure.checked = Number(s.smtp_insecure) === 1;
    $('#esSrvNote').textContent = fromConfig()
      ? `In use: the server set in protected/config.local.php (${v.host}:${v.port}, ${v.user || 'login set'}) — the same one the site's verification emails use. The fields below only apply if that is removed.`
      : 'Your email provider\'s SMTP details. On Hostinger: Emails → your mailbox → Connect apps & devices (SSL, port 465). The password is stored encrypted and never shown again.';
    $$('#esSrvFields input, #esSrvFields select').forEach((el) => { el.disabled = fromConfig(); });
    Object.values(SF).forEach((el) => el.classList.remove('cm-bad'));
    CM.status($('#esMsg'), '', '');
    setModal.dirty = false;
    setModal.open();
  }
  SF.secure.addEventListener('change', () => {
    const p = String(SF.port.value);
    if (SF.secure.value === 'ssl' && (p === '' || p === '587' || p === '25')) SF.port.value = 465;
    if (SF.secure.value === 'tls' && (p === '' || p === '465' || p === '25')) SF.port.value = 587;
  });
  Object.values(SF).forEach((el) => el.addEventListener(el.type === 'checkbox' || el.tagName === 'SELECT' ? 'change' : 'input', () => { setModal.dirty = true; el.classList.remove('cm-bad'); }));
  const setBody = () => ({ per_minute: SF.perMin.value, per_day: SF.perDay.value, from_name: SF.fromName.value, from_email: SF.fromEmail.value, reply_to: SF.replyTo.value,
                           site_origin: SF.origin.value, smtp_host: SF.host.value, smtp_secure: SF.secure.value, smtp_port: SF.port.value, smtp_user: SF.user.value,
                           smtp_pass: SF.pass.value, smtp_insecure: SF.insecure.checked ? 1 : 0 });
  $('#esSave').onclick = async () => {
    const b = $('#esSave');
    b.disabled = true; CM.status($('#esMsg'), '', 'Saving…');
    try {
      const j = await call({ operation: 'save_settings', ...setBody() });
      if (!j || !j.success) {
        const keys = Object.keys((j && j.errors) || {});
        keys.forEach((k) => SERR[k] && SERR[k].classList.add('cm-bad'));
        if (keys[0] && SERR[keys[0]]) SERR[keys[0]].focus();
        CM.status($('#esMsg'), 'error', (j && j.message) || 'Not saved.');
        return;
      }
      S.ov.settings = j.settings; S.ov.server = j.server; if (j.limits) S.ov.limits = j.limits;
      paintKpis(); paintAlerts();
      setModal.dirty = false; await setModal.close(true);
      CM.toast('success', 'Saved', j.server.ready ? 'Mail server ready. Send yourself a test from Write an email.' : 'Saved. The mail server still needs a server name and a sender address.');
    } catch (err) { CM.status($('#esMsg'), 'error', err.message); }
    finally { b.disabled = false; }
  };
  $('#esTest').onclick = async () => {
    const b = $('#esTest'), old = b.innerHTML;
    b.disabled = true; b.textContent = 'Connecting…'; CM.status($('#esMsg'), '', '');
    try {
      const body = fromConfig() ? { operation: 'test_server' } : { operation: 'test_server', ...setBody() };
      const j = await call(body, 45000);
      CM.status($('#esMsg'), j && j.success ? 'ok' : 'error', (j && j.message) || 'The connection failed.');
    } catch (err) { CM.status($('#esMsg'), 'error', err.message); }
    finally { b.disabled = false; b.innerHTML = old; }
  };

  /* ---------------- unsubscribed ---------------- */
  const unModal = CM.modal($('#emUnModal'));
  let unT = 0;
  async function loadUnsubs() {
    const q = $('#emUnSearch').value.trim();
    try {
      const j = await post({ operation: 'unsubs', q });
      $('#emUnTotal').textContent = `${nf(j.total)} UNSUBSCRIBED`;
      $('#emUnList').innerHTML = j.rows.length ? j.rows.map((r) => `<div class="em-un"><span><b>${esc(r.email)}</b><small>${esc(when(r.at))} · ${esc(r.source === 'one-click' ? 'unsubscribe button in their mail app' : 'unsubscribe link')}</small></span><button type="button" class="cm-btn ghost" data-re="${esc(r.email)}">Remove</button></div>`).join('')
        : `<p class="cm-empty sm">${q ? 'No address matches.' : 'Nobody has unsubscribed.'}</p>`;
    } catch (e) { $('#emUnList').innerHTML = `<p class="cm-empty sm">${esc(e.message)}</p>`; }
  }
  $('#emUnSearch').addEventListener('input', () => { clearTimeout(unT); unT = setTimeout(loadUnsubs, 300); });
  $('#emUnList').addEventListener('click', async (e) => {
    const b = e.target.closest('[data-re]');
    if (!b) return;
    const email = b.dataset.re;
    await CM.run({
      trigger: b, label: 'Removing', done: 'Removed', fail: 'Could not remove it',
      confirm: { tone: 'warn', icon: 'alert', kicker: 'EMAILS AGAIN', title: `Send emails to ${email} again?`, message: 'Do this only if the person asked for it. They can unsubscribe again with any email\'s link.', confirmText: 'Remove from the list' },
      task: () => post({ operation: 'unsub_remove', email }),
      after: async () => { await loadUnsubs(); loadOverview(); },
    });
  });

  /* ---------------- one campaign ---------------- */
  const detModal = CM.modal($('#emDetModal'), { onClose: () => { S.detail = 0; } });
  async function openDetail(id) {
    S.detail = id;
    $('#emDetStats').innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
    $('#emDetProblems').innerHTML = '';
    detModal.open();
    await loadDetail(id, false);
  }
  async function loadDetail(id, quiet) {
    try {
      const j = await post({ operation: 'campaign', id });
      if (S.detail !== id) return;
      const c = j.campaign, st = STATUS[c.status] || ['mute', 'info', c.status];
      $('#emDetHead').textContent = c.subject;
      $('#emDetStats').innerHTML = `<div class="em-stats">
          <div class="em-stat s"><b>${nf(c.sent)}</b><small>Sent</small></div><div class="em-stat"><b>${nf(c.pending)}</b><small>Waiting</small></div>
          <div class="em-stat f"><b>${nf(c.failed)}</b><small>Failed</small></div><div class="em-stat"><b>${nf(c.skipped)}</b><small>Skipped</small></div>
          <div class="em-stat"><b>${nf(c.total)}</b><small>Total</small></div></div>
        <div style="display:grid;gap:8px;margin-top:10px">${bar(c)}
          <div class="em-row-foot"><span class="cm-pill ${st[0]}">${ico(st[1])}${esc(st[2])}</span><span class="em-acts">${actions(c)}</span></div>
          ${c.note ? `<p class="em-note">${ico('info')}<span>${esc(c.note)}</span></p>` : ''}
          <small class="em-sub">Started ${esc(when(c.started_at))}${c.finished_at ? ' · finished ' + esc(when(c.finished_at)) : ''} · ${esc(c.audience === 'verified' ? 'verified emails only' : 'everyone with an email')} · skipped = unsubscribed, cancelled or not a valid address</small></div>`;
      $('#emDetStats').querySelectorAll('[data-act]').forEach((b) => b.addEventListener('click', () => act(b.dataset.act, Number(b.dataset.id), b)));
      const p = j.problems || [];
      $('#emDetProblems').innerHTML = p.length ? `<h4>Problems</h4><div class="em-probs">${p.map((r) => `<div class="em-prob"><b>${esc(r.email)}</b><span class="${r.status === 'failed' ? '' : 'w'}">${esc(r.status === 'failed' ? (r.error || 'Failed') : `Trying again ${when(r.next_at)} (attempt ${r.attempts + 1} of 3) — ${r.error}`)}</span></div>`).join('')}</div>` : '';
      if (!quiet) showFrame($('#emDetFrame'), $('#emDetBox'), $('#emDetPv'), () => S.dview, j.html);
    } catch (e) { if (!quiet) $('#emDetStats').innerHTML = `<p class="cm-empty sm">${esc(e.message)}</p>`; }
  }

  $('#emCompose').onclick = () => { if (S.ov) openCompose(); };
  $('#emSetup').onclick = () => { if (S.ov) openSettings(); };
  $('#emUnsub').onclick = () => { unModal.open(); loadUnsubs(); };
  $('#emReload').onclick = () => loadOverview(true);
  loadOverview().then(() => { if (new URLSearchParams(location.search).get('compose') === '1' && S.ov) openCompose(); });
})();
</script>

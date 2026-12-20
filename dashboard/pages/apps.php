<?php
declare(strict_types=1);
/**
 * Applications — the per-app directory, and the operating controls that belong
 * with it.
 *
 * Maintenance mode lives HERE rather than in the Demo Center. Demo Center is a
 * local testing surface; closing a live app to real players is an operating
 * decision about a product, so it belongs on the page that lists the products.
 *
 * The flag is file-backed (shared/maintenance.php, protected/maintenance.json)
 * and NOT a database row: the commonest reason to take an app down is that its
 * database is down, and a flag stored there cannot be read at the one moment it
 * matters. Demo Center's preflight reports whether that file is writable.
 */
require_once dirname(__DIR__, 2) . '/shared/maintenance.php';

$maint = waizMaintenanceAll();

$apps = [
    'learnify' => [
        'name'  => 'Learnify',
        'class' => 'waizearn',
        'logo'  => '../learnify/images/learnify-logo-256.png',
        'copy'  => 'The original rewards, quizzes, exams, tasks, and community application.',
        'route' => 'waizearn-overview',
    ],
    'paldearn' => [
        'name'  => 'PaldEarn',
        'class' => 'paldearn',
        'logo'  => '../learnify/images/icons/paldearn.png?v=20261021',
        'copy'  => 'Independent game-rewards application with its own database and economy.',
        'route' => 'paldearn-overview',
    ],
    'hearnify' => [
        'name'  => 'Hearnify',
        'class' => 'hearnify',
        'logo'  => '../hearnify/images/hearnify-logo.ico',
        'copy'  => 'Music listening rewards with verified sessions, Points ledger, and redemptions.',
        'route' => 'hearnify-overview',
    ],
    'tracearn' => [
        'name'  => 'Tracearn',
        'class' => 'tracearn',
        'logo'  => '../tracearn/assets/logo.webp',
        'copy'  => 'Midnight District · Cases, wallet, tickets and local player support.',
        'route' => 'tracearn-overview',
    ],
];

/** Live = enabled AND still inside its window. An expired window reopens itself. */
$state = static function (array $row): array {
    $on    = !empty($row['on']);
    $starts = (int) ($row['starts_at'] ?? 0);
    $until = (int) ($row['until'] ?? 0);
    $ended = $on && $until > 0 && $until <= time();
    $scheduled = $on && !$ended && $starts > time();
    return ['live' => $on && !$ended && !$scheduled, 'scheduled'=>$scheduled, 'starts_at'=>$starts, 'until' => $until, 'message' => (string) ($row['message'] ?? '')];
};
$closedCount = 0;
foreach ($apps as $slug => $_) {
    if ($state($maint[$slug] ?? [])['live']) $closedCount++;
}
?>
<div class="module-head">
  <div><h2>Applications</h2><p>One company console, with isolated application code, data connections, and operating controls.</p></div>
  <div style="display:flex;gap:8px;align-items:center">
    <?php if ($closedCount): ?><span class="badge watch"><?=$closedCount?> UNDER MAINTENANCE</span><?php endif ?>
    <a class="action" href="?page=demo-center">Open Demo Center</a>
  </div>
</div>

<div class="panel-grid app-directory">
<?php foreach ($apps as $slug => $app): $s = $state($maint[$slug] ?? []); ?>
  <article class="panel app-card <?=dashEscape($app['class'])?><?=$s['live']?' is-closed':''?>">
    <img class="app-mark" src="<?=dashEscape($app['logo'])?>" alt="<?=dashEscape($app['name'])?>">
    <h3><?=dashEscape($app['name'])?>
      <span class="app-state <?=$s['live']?'closed':($s['scheduled']?'scheduled':'open')?>"><?=$s['live']?'Under maintenance':($s['scheduled']?'Scheduled':'Open')?></span>
    </h3>
    <p><?=dashEscape($app['copy'])?></p>

    <?php /* A fixed time answers "when", a countdown answers "how long" — which
             is the question actually being asked while an app is shut. Players
             already get one on the maintenance screen, in the hub and on the
             public site; this is the surface that was still showing only a
             date, so the operator had to work it out. */ ?>
    <?php if ($s['live']): ?>
      <p class="app-maint-note">
        <?php if ($s['until'] > 0): ?>Reopens <b><?=dashEscape(date('M j, H:i', $s['until']))?></b>
          <span class="app-eta" data-maint-countdown="<?=(int)$s['until']?>" data-maint-verb="Reopens">&nbsp;</span><?php
        else: ?>Closed until you switch it back on<?php endif ?>
        <?php if ($s['message'] !== ''): ?><br><em>&ldquo;<?=dashEscape($s['message'])?>&rdquo;</em><?php endif ?>
      </p>
    <?php endif ?>
    <?php if ($s['scheduled']): ?>
      <p class="app-maint-note scheduled">Closes <b><?=dashEscape(date('M j, H:i', $s['starts_at']))?></b>
        <span class="app-eta" data-maint-countdown="<?=(int)$s['starts_at']?>" data-maint-verb="Closes">&nbsp;</span><?php if($s['until']): ?> · reopens <b><?=dashEscape(date('M j, H:i', $s['until']))?></b><?php endif ?></p>
    <?php endif ?>

    <div class="app-card-actions">
      <a class="action" href="?page=<?=dashEscape($app['route'])?>">Manage <?=dashEscape($app['name'])?></a>
      <button class="button <?=$s['live']?'primary':'ghost'?>" type="button"
        data-maint-open="<?=dashEscape($slug)?>"
        data-maint-label="<?=dashEscape($app['name'])?>"
        data-maint-on="<?=($s['live']||$s['scheduled'])?'1':'0'?>"
        data-maint-start="<?=(int)$s['starts_at']?>"
        data-maint-until="<?=(int)$s['until']?>"
        data-maint-msg="<?=dashEscape($s['message'])?>"><?=$s['live']?'Reopen':($s['scheduled']?'Edit schedule':'Close app')?></button>
    </div>
  </article>
<?php endforeach ?>
</div>

<?php
/* Bot webhooks. One card per bot: is its token accepted (connected), is the
   webhook ours and delivering (active), and a one-tap install/repair. Each card
   asks Telegram on its own, in parallel, so a slow bot never holds the page. */
$whBots = [];
try {
    require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
    require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
    foreach (waizBotRegistry() as $slug => $meta) $whBots[$slug] = ['label' => (string) ($meta['label'] ?? $slug), 'username' => waizBotUsername((string) $slug)];
} catch (Throwable $e) { error_log('Apps webhooks: ' . $e->getMessage()); }
?>
<section class="panel wh-panel">
  <div class="section-title"><div><h3>Bot webhooks</h3><p>Connected = Telegram accepts the token. Active = the webhook is ours and delivering, so /start and commands get answered.</p></div>
    <button class="button ghost" type="button" id="whRecheck" aria-label="Check all again">&#8635;</button></div>
  <div class="wh-grid">
  <?php foreach ($whBots as $slug => $b): ?>
    <article class="wh-card" data-wh-bot="<?=dashEscape((string) $slug)?>">
      <div class="wh-top"><b><?=dashEscape($b['label'])?></b><span class="wh-pill wait">…</span></div>
      <small class="wh-user">@<?=dashEscape($b['username'])?></small>
      <div class="wh-meta"><span class="wh-dot" title="Token">&#128273;<i data-wh-f="connected">–</i></span><span class="wh-dot" title="Pending updates">&#9203;<i data-wh-f="pending">–</i></span><span class="wh-dot" title="Commands">/<i data-wh-f="commands">–</i></span></div>
      <p class="wh-err" hidden></p>
      <button class="button primary wh-install" type="button" disabled>Install</button>
    </article>
  <?php endforeach ?>
  </div>
</section>
<style>
.wh-panel{margin-top:14px}
.wh-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px}
.wh-card{display:grid;gap:6px;padding:12px;border:1px solid var(--line,#343e47);border-radius:14px;background:var(--card,rgba(255,255,255,.03))}
.wh-top{display:flex;align-items:center;justify-content:space-between;gap:8px}
.wh-top b{font-size:13px}
.wh-user{color:var(--muted,#93a0ab);font-size:11px}
.wh-pill{font-size:10px;font-weight:800;letter-spacing:.06em;padding:3px 8px;border-radius:999px;background:#414a52;color:#e9f0f5}
.wh-pill.active{background:#1f5b3c;color:#b9f5d2}.wh-pill.failing{background:#6b3b12;color:#ffd9a8}.wh-pill.inactive{background:#5a2330;color:#ffc2cc}.wh-pill.not_connected{background:#3d3d46;color:#d6d6de}
.wh-meta{display:flex;gap:10px;font-size:11px;color:var(--muted,#93a0ab)}.wh-meta i{font-style:normal;font-weight:800;color:var(--text,#edf0f3);margin-left:3px}
.wh-err{margin:0;font-size:11px;line-height:1.35;color:#ffb4a8;word-break:break-word}
.wh-install{justify-self:start;padding:6px 12px;font-size:12px}
</style>
<script>
(()=>{
const CSRF=window.DASH_CSRF||'';
const post=async body=>{const ctl=new AbortController(),t=setTimeout(()=>ctl.abort(),30000);try{const r=await fetch('api/start-cards.php',{method:'POST',credentials:'same-origin',signal:ctl.signal,headers:{'Content-Type':'application/json'},body:JSON.stringify({...body,csrf_token:CSRF})});return await r.json();}catch(e){return {success:false,message:e.name==='AbortError'?'Telegram did not answer in time.':'Could not reach the dashboard.'};}finally{clearTimeout(t);}};
const label={active:'ACTIVE',failing:'FAILING',inactive:'INACTIVE',not_connected:'NOT CONNECTED'};
const paint=(card,s)=>{const pill=card.querySelector('.wh-pill'),st=s?.state||'not_connected';pill.className='wh-pill '+st;pill.textContent=label[st]||'…';
  card.querySelector('[data-wh-f=connected]').textContent=s?.connected?'yes':'no';card.querySelector('[data-wh-f=pending]').textContent=String(s?.pending??0);card.querySelector('[data-wh-f=commands]').textContent=String(s?.commands??0);
  const err=card.querySelector('.wh-err'),msg=st==='active'?'':(s?.last_error||s?.reason||'');err.hidden=!msg;err.textContent=msg;
  const btn=card.querySelector('.wh-install');btn.disabled=!s?.connected;btn.textContent=st==='active'?'Reinstall':'Install';};
const check=async card=>{const pill=card.querySelector('.wh-pill');pill.className='wh-pill wait';pill.textContent='…';const j=await post({operation:'webhook_one',bot:card.dataset.whBot});if(j.success)paint(card,j.status);else{pill.className='wh-pill inactive';pill.textContent='ERROR';const e=card.querySelector('.wh-err');e.hidden=false;e.textContent=j.message||'Check failed.';}};
const cards=[...document.querySelectorAll('[data-wh-bot]')];
cards.forEach(card=>{card.querySelector('.wh-install').onclick=async e=>{const b=e.currentTarget;b.disabled=true;b.textContent='Installing…';const j=await post({operation:'webhook_install',bot:card.dataset.whBot});if(j.success&&j.status)paint(card,j.status);else{await check(card);window.WaizUX?.toast?.({type:'error',title:'Install failed',message:j.message||'Telegram refused the webhook.'});}};});
Promise.allSettled(cards.map(check));
const re=document.getElementById('whRecheck');if(re)re.onclick=()=>Promise.allSettled(cards.map(check));
})();
</script>

<script>
/* Live countdown on the app cards. Same contract as the public site
   ([data-waiz-countdown]) and the hub ([data-hub-countdown]): a unix timestamp
   in the attribute, a 1s tick, and a reload when it reaches zero so the card
   flips to its real state instead of sitting at "0s". The interval clears
   itself once the node leaves the DOM, so navigating away stops the timer. */
(() => {
  const nodes = Array.from(document.querySelectorAll('[data-maint-countdown]'));
  if (!nodes.length) return;
  const tick = () => nodes.forEach(el => {
    const left = Math.max(0, Math.floor(Number(el.dataset.maintCountdown || 0) - Date.now() / 1000));
    if (!left) { el.textContent = '· now'; setTimeout(() => location.reload(), 1200); return; }
    const d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600);
    const m = Math.floor(left % 3600 / 60), s = left % 60;
    const span = d ? `${d}d ${h}h` : h ? `${h}h ${m}m` : `${m}m ${s}s`;
    el.textContent = `· ${el.dataset.maintVerb === 'Closes' ? 'closes' : 'back'} in ${span}`;
  });
  tick();
  const timer = setInterval(() => {
    if (!document.body.contains(nodes[0])) { clearInterval(timer); return; }
    tick();
  }, 1000);
})();
</script>

<section class="demo-notice" style="margin-top:14px">
  <span class="shield">⚠</span>
  <div><b>What closing an app does</b>
    <p>Players get an <b>Under Maintenance</b> screen in that app&rsquo;s own colours and a <code>503</code> with <code>Retry-After</code>, so Telegram and search engines come back rather than caching the outage. Set a reopen time and it lifts itself &mdash; nobody has to remember. <b>Admins are never locked out</b>, so you can keep opening the app while it is closed to everyone else. Balances and progress are untouched.</p></div>
</section>

<div class="dash-modal" id="maintModal" aria-hidden="true">
  <div class="modal-backdrop" data-modal-close></div>
  <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="maintTitle">
    <header><div><span>MAINTENANCE</span><h3 id="maintTitle">Close app</h3></div>
      <button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
    <form id="maintForm">
      <input type="hidden" name="app" value="">
      <label class="hf-check" style="margin-bottom:10px">
        <input type="checkbox" name="on" value="1"> Close this app to players
      </label>
      <label>Starts at <span>Blank = close immediately</span>
        <input name="starts_at" type="datetime-local"></label>
      <label>Reopen at <span>Blank = stays closed until you switch it off</span>
        <input name="until" type="datetime-local"></label>
      <label>Message <span>Optional &mdash; replaces the default line</span>
        <input name="message" maxlength="200" placeholder="Back at 6pm. Your balance is safe."></label>
      <div class="form-message"></div>
      <footer><button class="button ghost" type="button" data-modal-close>Cancel</button>
        <button class="button primary" type="submit">Save</button></footer>
    </form>
  </section>
</div>

<style>
.app-directory{grid-template-columns:repeat(3,minmax(0,1fr))}
.app-mark{display:block;width:46px;height:46px;margin-bottom:12px;border:1px solid var(--line);border-radius:12px;object-fit:contain;background:#0a0e11;padding:3px}
.app-card h3{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
/* The state pill is the first thing to read on the card, so it carries colour
   rather than relying on the card border alone. */
.app-state{padding:2px 8px;border-radius:999px;font-size:9.5px;font-weight:800;letter-spacing:.06em;text-transform:uppercase}
.app-state.open{background:rgba(26,181,104,.14);color:#3ddc90;border:1px solid rgba(26,181,104,.3)}
.app-state.closed{background:rgba(238,178,34,.14);color:#f0b429;border:1px solid rgba(238,178,34,.34)}
.app-state.scheduled{background:rgba(122,216,193,.12);color:#8addc8;border:1px solid rgba(122,216,193,.28)}
.app-maint-note.scheduled{background:rgba(122,216,193,.07);color:#90ccbd}
.app-card.is-closed{border-color:rgba(238,178,34,.34)}
.app-maint-note{margin:0 0 10px;padding:8px 10px;border-radius:10px;background:rgba(238,178,34,.08);
  color:#c9a45a;font-size:11.5px;line-height:1.5}
.app-maint-note em{color:#e6d5ab;font-style:normal}
.app-card-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:auto}
@media(max-width:900px){.app-directory{grid-template-columns:1fr}}
</style>

<script>
(() => {
  const CSRF  = <?=json_encode(dashCsrfToken())?>;
  const modal = document.getElementById('maintModal');
  const form  = document.getElementById('maintForm');
  const open  = () => { modal.classList.add('open'); modal.setAttribute('aria-hidden','false'); document.body.classList.add('modal-open'); };
  const close = () => { modal.classList.remove('open'); modal.setAttribute('aria-hidden','true'); document.body.classList.remove('modal-open'); };
  modal.querySelectorAll('[data-modal-close]').forEach(b => b.onclick = close);

  document.querySelectorAll('[data-maint-open]').forEach(btn => btn.onclick = () => {
    const d = btn.dataset;
    form.querySelector('[name=app]').value      = d.maintOpen;
    form.querySelector('[name=on]').checked     = d.maintOn === '1';
    form.querySelector('[name=message]').value  = d.maintMsg || '';
    // datetime-local expects local wall time. toISOString() would shift it by
    // the UTC offset and silently move the reopen time.
    const u = Number(d.maintUntil || 0);
    const s = Number(d.maintStart || 0);
    const toLocal = value => { const dt=new Date(value*1000),pad=n=>String(n).padStart(2,'0');return `${dt.getFullYear()}-${pad(dt.getMonth()+1)}-${pad(dt.getDate())}T${pad(dt.getHours())}:${pad(dt.getMinutes())}`; };
    form.querySelector('[name=starts_at]').value = s > 0 ? toLocal(s) : '';
    if (u > 0) {
      form.querySelector('[name=until]').value = toLocal(u);
    } else form.querySelector('[name=until]').value = '';
    document.getElementById('maintTitle').textContent = `${d.maintLabel} maintenance`;
    open();
  });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    const m = form.querySelector('.form-message');
    const p = Object.fromEntries(new FormData(form));
    p.on = form.querySelector('[name=on]').checked ? 1 : 0;
    m.textContent = ''; m.className = 'form-message';

    // Closing a live app is outward-facing, so it gets a confirmation. Reopening
    // is always safe and does not.
    if (p.on === 1) {
      const ok = await WaizUX.confirm({
        title: 'Close this app to players?',
        message: 'Everyone except admins will see the Under Maintenance screen immediately. Balances and progress are untouched.',
        confirmText: 'Close app', tone: 'danger',
      });
      if (!ok) return;
    }

    const outcome = await WaizUX.run({
      trigger: e.submitter,
      label: p.on ? 'Closing' : 'Reopening',
      done:  p.on ? 'App closed' : 'App reopened',
      fail:  'Could not update maintenance',
      task: () => WaizUX.request('api/maintenance.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...p, csrf_token: CSRF })
      }),
      after: 'refresh',
    });
    if (outcome.ok) close();
    else if (outcome.error) { m.className = 'form-message error'; m.textContent = outcome.error.message; }
  });
})();
</script>

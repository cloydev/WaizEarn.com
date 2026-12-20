<?php
declare(strict_types=1);
/**
 * Audius sign-in redirect — "Log in with Audius" on Hearnify → Music Provider.
 *
 * Register BOTH of these in the Audius developer app (Redirect URIs):
 *   https://waizearn.com/dashboard/api/hearnify/audius-callback.php
 *   http://localhost/waiz/dashboard/api/hearnify/audius-callback.php
 *
 * Audius sends the operator back here with the result in the URL (fragment or
 * query string). The page holds no data of its own: it reads code + state,
 * hands them to audius.php on the same origin (session- and CSRF-checked),
 * shows the outcome, and wipes the code from the address bar.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
define('DASH_KEEP_SESSION', true);
require dirname(__DIR__, 2) . '/auth.php';
$authed = dashAuthenticated();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Connecting Audius · Hearnify</title>
<style>
*{box-sizing:border-box}html,body{margin:0;min-height:100%}
body{display:grid;place-items:center;min-height:100vh;padding:20px;font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#eef0ff;background:radial-gradient(1200px 600px at 20% -10%,#3b1d6e 0,transparent 60%),radial-gradient(900px 500px at 110% 110%,#5b1242 0,transparent 55%),#0d0f1f}
.card{width:min(440px,100%);padding:30px 26px;border-radius:22px;background:rgba(22,24,46,.86);border:1px solid rgba(255,255,255,.1);box-shadow:0 30px 80px rgba(0,0,0,.45);text-align:center}
.logo{width:64px;height:64px;margin:0 auto 14px;display:grid;place-items:center;border-radius:18px;font-size:30px;background:linear-gradient(135deg,#7c3aed,#db2777);box-shadow:0 10px 30px rgba(124,58,237,.45)}
h1{margin:0 0 6px;font-size:20px}p{margin:0;color:#b9bdd9}
.spin{width:30px;height:30px;margin:20px auto 0;border-radius:50%;border:3px solid rgba(255,255,255,.15);border-top-color:#c084fc;animation:s 0.9s linear infinite}
@keyframes s{to{transform:rotate(360deg)}}
.btn{display:inline-block;margin-top:22px;padding:11px 20px;border-radius:12px;background:#7c3aed;color:#fff;font-weight:700;text-decoration:none}
body.ok .logo{background:linear-gradient(135deg,#16a34a,#22c55e)}body.bad .logo{background:linear-gradient(135deg,#dc2626,#f97316)}
[hidden]{display:none!important}
</style></head>
<body><main class="card" role="status" aria-live="polite">
  <div class="logo" aria-hidden="true">♪</div>
  <h1 id="t">Connecting your Audius account…</h1>
  <p id="m">One moment.</p>
  <div class="spin" id="s" aria-hidden="true"></div>
  <a class="btn" id="b" href="../../index.php?page=hearnify-music-provider" hidden>Back to Music Provider</a>
</main>
<script>
(()=>{
  const AUTHED=<?= json_encode($authed) ?>, CSRF=<?= json_encode($authed ? dashCsrfToken() : '') ?>;
  const p=new URLSearchParams(location.hash.replace(/^#/,''));
  new URLSearchParams(location.search).forEach((v,k)=>{if(!p.has(k))p.set(k,v);});
  const $=id=>document.getElementById(id);
  const finish=(ok,title,msg)=>{$('s').hidden=true;$('t').textContent=title;$('m').textContent=msg;
    document.body.classList.add(ok?'ok':'bad');$('b').hidden=false;
    try{history.replaceState(null,'',location.pathname);}catch(_){}};
  if(!AUTHED){
    // A strict session cookie is not sent on the cross-site hop back from
    // Audius. One same-site reload fixes that; failing twice means signed out.
    if(!p.has('r')){const q=new URLSearchParams(location.search);q.set('r','1');
      location.replace(location.pathname+'?'+q.toString()+location.hash);return;}
    return finish(false,'Sign in to the dashboard first','Open the dashboard, sign in, then press “Log in with Audius” again.');
  }
  if(p.get('error'))return finish(false,'Audius sign-in was cancelled',p.get('error_description')||p.get('error'));
  const code=p.get('code')||'',token=p.get('token')||'',state=p.get('state')||'';
  if(!code&&!token)return finish(false,'Nothing came back from Audius','Open Music Provider and press “Log in with Audius” again.');
  fetch('audius.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},
    body:JSON.stringify({operation:'oauth_exchange',code,token,state,csrf_token:CSRF})})
    .then(r=>r.json())
    .then(j=>j.success?finish(true,'Audius connected',j.message||'Connected.'):finish(false,'Could not connect',j.message||'Try again.'))
    .catch(()=>finish(false,'Could not reach the dashboard','Check your connection and try again.'));
})();
</script>
</body></html>

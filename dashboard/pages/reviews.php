<?php
/**
 * Reviews (2026-10-21) — moderation for shared/reviews.php.
 *
 * One list, newest first, filtered by status. A moderator can HIDE a published review (a reason is required and is
 * shown to its author) or RESTORE a hidden one. Nobody can change a review's stars or words, and every action —
 * the author's edits and deletions included — is kept in the review's history. The published policy is on
 * waizearn.com/reviews.php#policy: spam, threats or harassment, personal data, or a review shown to be inauthentic.
 */
$rvApi = dashApiUrl('reviews.php');
?>
<div class="module-head"><div><span class="hero-kicker">PUBLIC TRUST</span><h2>Reviews</h2><p>Written by signed-in players with activity — one per account. Hide only what breaks the review policy; you cannot edit a review.</p></div>
  <a class="button secondary" href="../reviews.php" target="_blank" rel="noopener">Open public page ↗</a></div>

<p class="rw-note">Policy: hide only for <b>spam</b>, <b>threats or harassment</b>, <b>personal data</b> (phone, wallet, address) or a review shown to be <b>inauthentic</b> (for example several accounts run by one person). A low rating, a complaint or criticism is never a reason. The reason you write is shown to the author.</p>

<section class="pb-panel" id="pbPanel" aria-labelledby="pbTitle">
  <div class="pb-head"><div><span class="hero-kicker">POINTS BACK</span><h3 id="pbTitle">Payout reviews</h3>
    <p>Private payout receipts in Learnify, Hearnify and Pald Earn invite a review: any rating, 1 to 5 stars, gets <b data-pb-pct>0.03</b>% of the player's total approved cash payouts back in that app's Points, once per player per app. Those reviews show a public "Points back" label. Players credit the points the next time they open the app.</p></div></div>
  <div class="pb-grid" id="pbGrid"><div class="directory-loading"><span></span>Loading…</div></div>
  <p class="rw-note">Past-payout invitations use the player's combined approved cash payout amount from the live app database. “Keep sending” queues up to 20 recipients per app through its own bot and separately through @waizearn_bot when the player has started it. Each app account is invited once per delivery bot, and a review can earn Points only once per app account. The per-app buttons below queue only through that app's bot, at most 50 per press. Telegram deliveries use the retryable receipt queue.</p>
  <span class="form-message" id="pbMsg" role="status"></span>
</section>
<div class="rv-tabs" role="tablist" id="rvTabs">
  <button type="button" role="tab" data-status="published" aria-selected="true">Published <span data-count="published">·</span></button>
  <button type="button" role="tab" data-status="hidden" aria-selected="false">Hidden <span data-count="hidden">·</span></button>
  <button type="button" role="tab" data-status="deleted" aria-selected="false">Deleted by author <span data-count="deleted">·</span></button>
  <button type="button" role="tab" data-status="all" aria-selected="false">All</button>
</div>
<div class="rv-admin-list" id="rvList"><div class="directory-loading"><span></span>Loading reviews…</div></div>

<div class="dash-modal rw-modal" id="rvModal" aria-hidden="true">
  <div class="modal-backdrop" data-rv-close></div>
  <section class="modal-dialog rw-dialog" role="dialog" aria-modal="true" aria-labelledby="rvModalTitle">
    <header><div><span>REVIEW</span><h3 id="rvModalTitle">Moderate review</h3></div>
      <button type="button" class="icon-button" data-rv-close aria-label="Close">×</button></header>
    <div class="rw-modal-body">
      <div id="rvModalReview" class="rv-admin-quote"></div>
      <label class="rw-field" id="rvReasonWrap"><span>Reason (shown to the author)</span>
        <textarea id="rvReason" rows="3" maxlength="200" placeholder="e.g. Contains a phone number"></textarea></label>
      <div class="rw-head"><b>History</b></div>
      <ol class="rv-admin-history" id="rvHistory"></ol>
    </div>
    <footer class="rw-modal-foot">
      <span class="form-message" id="rvMsg" role="alert"></span>
      <button type="button" class="button" id="rvApply">Hide review</button>
    </footer>
  </section>
</div>

<style>
.rv-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:14px 0}
.rv-tabs button{padding:8px 14px;border-radius:999px;border:1px solid var(--line,#2f3941);background:transparent;color:inherit;font:inherit;font-size:13px;cursor:pointer}
.rv-tabs button[aria-selected="true"]{background:var(--accent,#7dceb7);border-color:var(--accent,#7dceb7);color:#fff}
.rv-admin-list{display:grid;gap:10px}
.rv-admin-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;align-items:start;padding:14px 16px;border:1px solid var(--line,#2f3941);border-radius:14px;background:rgba(255,255,255,.02)}
.rv-admin-item .st{color:#E9A93B;letter-spacing:2px}
.rv-admin-item b{display:block;margin:3px 0}
.rv-admin-item p{margin:0;opacity:.9;overflow-wrap:anywhere}
.rv-admin-item small{display:block;margin-top:6px;opacity:.7;font-size:12px}
.rv-admin-item .why{color:#f2a3ad}
.rv-admin-quote{padding:12px 14px;border-radius:12px;background:rgba(255,255,255,.04);margin-bottom:12px;overflow-wrap:anywhere}
.rv-admin-history{margin:6px 0 0;padding-left:18px;font-size:12.5px;opacity:.85;display:grid;gap:4px}
#rvModal [hidden]{display:none!important}
.pb-panel{margin:16px 0 20px;padding:16px 18px;border:1px solid var(--line,#2f3941);border-radius:16px;background:linear-gradient(135deg,rgba(255,209,138,.06),rgba(125,206,183,.06))}
.pb-head p{margin:6px 0 0;opacity:.85;max-width:80ch}
.pb-grid{display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));margin:14px 0 8px}
.pb-card{display:grid;gap:6px;padding:12px 14px;border:1px solid var(--line,#2f3941);border-radius:14px;background:rgba(255,255,255,.03)}
.pb-card b{font-size:15px}.pb-card small{opacity:.75}.pb-card .pb-nums{display:flex;flex-wrap:wrap;gap:6px 12px;font-size:12.5px}
.pb-card .pb-nums span{white-space:nowrap}.pb-card .button{justify-self:start;margin-top:4px}
</style>
<script>
(function(){
  const api=<?= json_encode($rvApi) ?>, csrf=<?= json_encode(dashCsrfToken()) ?>;
  const $=id=>document.getElementById(id);
  const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const stars=n=>'★'.repeat(n)+'☆'.repeat(5-n);
  let status='published', rows=[], current=null;
  async function call(payload){
    const r=await fetch(api,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,csrf_token:csrf})});
    const j=await r.json().catch(()=>({success:false,message:'The server did not answer.'}));
    if(!j.success)throw new Error(j.message||'Request failed.');
    return j;
  }
  async function load(){
    $('rvList').innerHTML='<div class="directory-loading"><span></span>Loading reviews…</div>';
    try{
      const j=await call({action:'list',status});rows=j.data.rows||[];
      Object.entries(j.data.counts||{}).forEach(([k,v])=>{const el=document.querySelector(`[data-count="${k}"]`);if(el)el.textContent='· '+v;});
      $('rvList').innerHTML=rows.length?rows.map((r,i)=>`<div class="rv-admin-item"><div><span class="st">${stars(Number(r.stars))}</span>${r.title?`<b>${esc(r.title)}</b>`:''}${r.body?`<p>${esc(r.body)}</p>`:''}<small>${esc(r.username||'user')} #${Number(r.user_id)} · ${esc(r.display_mode==='anonymous'?'shown as Anonymous':'shown masked')} · ${esc(String(r.created_at).slice(0,16))}${r.edited_at?' · edited':''} · from ${esc(r.source)} · ${esc(r.status)}</small>${r.status==='hidden'?`<small class="why">Hidden: ${esc(r.moderation_reason)}</small>`:''}</div><button type="button" class="button secondary" data-open="${i}">${r.status==='published'?'Hide…':r.status==='hidden'?'Restore…':'History'}</button></div>`).join(''):'<p class="rw-note">No reviews here.</p>';
    }catch(e){$('rvList').innerHTML=`<p class="rw-note">${esc(e.message)}</p>`;}
  }
  function openM(i){
    current=rows[i];if(!current)return;
    $('rvModalReview').innerHTML=`<span style="color:#E9A93B">${stars(Number(current.stars))}</span> ${current.title?'<b>'+esc(current.title)+'</b>':''}<div>${esc(current.body)}</div>`;
    const canAct=current.status==='published'||current.status==='hidden';
    $('rvApply').hidden=!canAct;$('rvReasonWrap').hidden=!canAct;
    $('rvApply').textContent=current.status==='published'?'Hide review':'Restore review';
    $('rvApply').className='button'+(current.status==='published'?' danger':'');
    $('rvReason').value='';$('rvMsg').textContent='';$('rvHistory').innerHTML='<li>Loading…</li>';
    $('rvModal').classList.add('open');$('rvModal').setAttribute('aria-hidden','false');
    call({action:'history',id:current.id}).then(j=>{$('rvHistory').innerHTML=(j.data||[]).map(h=>`<li>${esc(String(h.created_at).slice(0,16))} · ${esc(h.action.replace('_',' '))} · ${esc(h.actor)}${h.reason?' — '+esc(h.reason):''}</li>`).join('')||'<li>No actions yet — published as written.</li>';}).catch(e=>{$('rvHistory').innerHTML=`<li>${esc(e.message)}</li>`;});
  }
  function closeM(){$('rvModal').classList.remove('open');$('rvModal').setAttribute('aria-hidden','true');}
  document.addEventListener('click',e=>{
    const tab=e.target.closest('#rvTabs [data-status]');
    if(tab){status=tab.dataset.status;document.querySelectorAll('#rvTabs [data-status]').forEach(b=>b.setAttribute('aria-selected',b===tab?'true':'false'));load();return;}
    const open=e.target.closest('[data-open]');if(open){openM(Number(open.dataset.open));return;}
    if(e.target.closest('[data-rv-close]'))closeM();
  });
  $('rvApply').onclick=async()=>{
    if(!current)return;const hide=current.status==='published',reason=$('rvReason').value.trim();
    if(hide&&reason.length<3){$('rvMsg').className='form-message error';$('rvMsg').textContent='Write the reason the author will see.';return;}
    $('rvApply').disabled=true;
    try{const j=await call({action:hide?'hide':'restore',id:current.id,reason});$('rvMsg').className='form-message success';$('rvMsg').textContent=j.message||'Done.';await load();setTimeout(closeM,600);}
    catch(e){$('rvMsg').className='form-message error';$('rvMsg').textContent=e.message;}
    finally{$('rvApply').disabled=false;}
  };
  load();
  // Points back for payout reviews (2026-11-04).
  async function loadPb(){
    try{
      const j=await call({action:'points_back'});const d=j.data||{};
      document.querySelectorAll('[data-pb-pct]').forEach(el=>el.textContent=Number(d.pct??0.03).toFixed(2));
      $('pbGrid').innerHTML=(d.apps||[]).map(a=>`<div class="pb-card"><b>${esc(a.name)}</b><div class="pb-nums"><span>Credited: ${Number(a.claims.credited.c)} · ${Number(a.claims.credited.p).toLocaleString()} pts</span><span>Pending: ${Number(a.claims.pending.c)}</span><span>Failed: ${Number(a.claims.failed.c)}</span><span>Invited by app bot: ${Number(a.invited_app)}</span><span>Invited by hub bot: ${Number(a.invited_company)}</span></div><small>${Number(a.ready)} past payout recipient${Number(a.ready)===1?'':'s'} not yet invited by the app bot</small>${Number(a.ready)>0?`<button type="button" class="button secondary" data-pb-invite="${esc(a.app)}" data-pb-name="${esc(a.name)}" data-pb-count="${Math.min(50,Number(a.ready))}">Send ${Math.min(50,Number(a.ready))} app-bot invite${Math.min(50,Number(a.ready))===1?'':'s'}</button>`:''}</div>`).join('');
    }catch(e){$('pbGrid').innerHTML=`<p class="rw-note">${esc(e.message)}</p>`;}
  }
  document.addEventListener('click',async e=>{
    const b=e.target.closest('[data-pb-invite]');if(!b)return;
    if(!confirm(`Send ${b.dataset.pbCount} review invite(s) to past ${b.dataset.pbName} payout recipients by private Telegram message?`))return;
    b.disabled=true;$('pbMsg').className='form-message';$('pbMsg').textContent='Queueing…';
    try{const j=await call({action:'invites_send',app:b.dataset.pbInvite,limit:50});$('pbMsg').className='form-message success';$('pbMsg').textContent=j.message||'Queued.';await loadPb();}
    catch(err){$('pbMsg').className='form-message error';$('pbMsg').textContent=err.message;b.disabled=false;}
  });
  loadPb();
})();
</script>

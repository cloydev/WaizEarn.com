<div class="module-head"><div><span class="hero-kicker">PROOF REVIEW</span><h2>Task &amp; Bonus proofs</h2><p>Screenshot / recording proofs for download-app tasks <b>and</b> bonus submissions. Approve credits the reward instantly (never double-paid); decline sends your note so the user can retry.</p></div><span class="badge safe" id="trCount">…</span></div>

<section class="wz-toolbar">
  <input id="trSearch" type="search" placeholder="Search username, ID, proof, or task…">
  <select id="trFilter"><option value="pending" selected>Pending</option><option value="all">All</option><option value="approved">Approved</option><option value="declined">Declined</option></select>
  <button class="button primary" id="trSearchBtn">Search</button>
  <div class="wz-toolbar-bulk">
    <button class="button secondary" id="trApproveAll">Approve all pending</button>
    <button class="button ghost danger-text" data-tr-bulk="pending">Delete all pending</button>
    <button class="button ghost danger-text" data-tr-bulk="declined">Delete all declined</button>
    <button class="button ghost danger-text" id="trPurge">Purge proof media</button>
  </div>
</section>

<div class="wz-queue-grid" id="trGrid"><div class="directory-loading"><span></span>Loading proofs…</div></div>

<div class="dash-modal" id="trLightbox" aria-hidden="true"><div class="modal-backdrop" data-trl-close></div>
<section class="modal-dialog wz-lightbox"><header><div><span>PROOF MEDIA</span><h3 id="trlTitle">Proof</h3></div><button type="button" class="icon-button" data-trl-close aria-label="Close">×</button></header><div class="wz-lightbox-body" id="trlBody"></div></section></div>

<script>
(()=>{const $=id=>document.getElementById(id);let rows=[];
async function wz(action,payload={}){const fd=new FormData();fd.append('admin_action',action);Object.entries(payload).forEach(([k,v])=>fd.append(k,v));const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});return r.json();}
function esc(s){const d=document.createElement('div');d.textContent=String(s??'');return d.innerHTML;}
const isBonus=r=>String(r.id).startsWith('bonus-');
/* Proof media lives in the web-root uploads/ folder. The server now sends a
   root-absolute URL; an older relative one is resolved from here the same
   way the avatars and ../dashboard.php are (this shell is one level down). */
const mediaUrl=u=>{u=String(u||'').trim();return !u||/^(?:[a-z][a-z0-9+.-]*:|\/)/i.test(u)?u:'../'+u.replace(/^\.\//,'');};
/* Trust the stored media type first: 3GP/MKV recordings were accepted by the
   upload but rendered as a broken <img>. */
const isVideo=(r,u)=>String(r.proof_type||'').toLowerCase()==='video'||/\.(mp4|m4v|webm|mov|3gp|mkv|ogv)(?:[?#]|$)/i.test(u);
const missingHtml=u=>`<span class="wz-proof-missing"><b>Media file not found</b>It is no longer on the server (deleted or purged).<code>${esc(u)}</code></span>`;
/* Recordings show their first frame, fetched only when the card scrolls into view. */
const lazyVideos='IntersectionObserver' in window?new IntersectionObserver(list=>list.forEach(e=>{if(!e.isIntersecting)return;const v=e.target;lazyVideos.unobserve(v);if(v.dataset.lazySrc){v.preload='metadata';v.src=v.dataset.lazySrc+'#t=0.1';}}),{rootMargin:'200px'}):null;
function wakeVideos(){document.querySelectorAll('#trGrid video[data-lazy-src]').forEach(v=>{if(lazyVideos)lazyVideos.observe(v);else{v.preload='metadata';v.src=v.dataset.lazySrc+'#t=0.1';}});}
$('trGrid').addEventListener('error',e=>{const m=e.target,b=m&&m.closest&&m.closest('.wz-proof');if(!b||!(m instanceof HTMLImageElement||m instanceof HTMLVideoElement)||b.classList.contains('is-missing'))return;b.classList.add('is-missing');b.disabled=true;b.innerHTML=missingHtml(b.dataset.src||'');},true);
$('trlBody').addEventListener('error',e=>{const m=e.target;if(m instanceof HTMLImageElement||m instanceof HTMLVideoElement)m.replaceWith(Object.assign(document.createElement('div'),{className:'wz-lightbox-missing',innerHTML:missingHtml(m.getAttribute('src')||'')}));},true);
function paint(){
  $('trCount').textContent=`${rows.filter(r=>String(r.status).toLowerCase()==='pending').length} PENDING`;
  if(!rows.length){$('trGrid').innerHTML='<div class="panel empty"><b>Queue is clear</b>No proofs match this filter.</div>';return;}
  WaizUX.patch($('trGrid'),rows.map((r,i)=>{
    const st=String(r.status).toLowerCase(),proof=mediaUrl(r.proof_image_url),video=isVideo(r,proof);
    return `<article class="panel wz-card task ${st}" data-key="tr${r.id}">
    <header><span class="wz-card-logo">${r.avatar&&r.avatar!=='default'?`<img src="../${esc(r.avatar)}" alt="" onerror="this.remove()">`:esc((r.username||'U').charAt(0).toUpperCase())}</span>
      <div><b>${esc(r.username||'User')}</b><small>#${esc(r.user_id)} · ${esc(r.created_at||'')}</small></div>
      <span class="cloud-pill ${st==='pending'?'disconnected':st==='approved'||st==='success'?'connected':'failed'}">${esc(st.toUpperCase())}</span></header>
    <p><b>${esc(r.task_title||'Task')}</b>${isBonus(r)?' <em class="wz-tag">BONUS</em>':''}${r.origin_app==='paldearn'?` <em class="wz-tag">PALDEARN · +${Number(r.reward_gold_milli||0)/1000} Gold</em>`:''}${r.ign?`<br><small>IGN: ${esc(r.ign)}</small>`:''}</p>
    ${proof?`<button type="button" class="wz-proof${video?' is-video':''}" data-tr-proof="${i}" data-src="${esc(proof)}" aria-label="Open the ${video?'recording':'screenshot'} full size">${video?`<video data-lazy-src="${esc(proof)}" muted playsinline preload="none" aria-hidden="true"></video><span class="wz-proof-play">▶ View recording</span>`:`<img src="${esc(proof)}" alt="Proof screenshot" loading="lazy" decoding="async">`}</button>`:'<p class="wz-muted">No media attached.</p>'}
    ${r.admin_note?`<p class="wz-muted">Note: ${esc(r.admin_note)}</p>`:''}
    <footer class="wz-card-actions">
      ${st==='pending'?`<button class="button primary" data-tr-approve="${i}">Approve</button><button class="button ghost danger-text" data-tr-decline="${i}">Decline</button>`:''}
      <button class="button ghost" data-tr-delete="${i}">Delete</button>
    </footer></article>`;}).join(''));
  bind();
  wakeVideos();
}
function bind(){
  document.querySelectorAll('[data-tr-proof]').forEach(b=>b.onclick=()=>{const r=rows[b.dataset.trProof],u=mediaUrl(r.proof_image_url);$('trlTitle').textContent=`${r.username||'User'} · ${r.task_title||'Proof'}`;$('trlBody').innerHTML=(isVideo(r,u)?`<video src="${esc(u)}" controls autoplay playsinline></video>`:`<img src="${esc(u)}" alt="Proof">`)+`<a class="wz-lightbox-open" href="${esc(u)}" target="_blank" rel="noopener">Open original in a new tab ↗</a>`;const m=$('trLightbox');m.classList.add('open');m.setAttribute('aria-hidden','false');m.querySelector('.icon-button[data-trl-close]')?.focus();});
  /* Approving or declining updates the record where it sits — the queue is
     never re-fetched and nothing disappears from view. */
  const resolveRow=(row,status,note)=>{row.status=status;if(note)row.admin_note=note;paint();WaizUX.syncBadges();};
  const dropRow=row=>{const at=rows.indexOf(row);if(at>-1)rows.splice(at,1);paint();WaizUX.syncBadges();};
  document.querySelectorAll('[data-tr-approve]').forEach(b=>b.onclick=()=>{
    const r=rows[b.dataset.trApprove],card=b.closest('.wz-card');
    WaizUX.run({
      trigger:b,scope:card,
      label:'Approving',done:'Proof approved',fail:'Could not approve the proof',
      subtitle:`Crediting ${r.username||'the user'}`,
      confirm:{
        tone:'success',icon:'check',kicker:isBonus(r)?'BONUS PROOF':'TASK PROOF',
        title:`Approve ${r.username||'this user'}'s proof?`,
        message:'The reward is credited immediately and can never be paid twice for the same submission.',
        confirmText:'Approve and credit',
        facts:[['User',`${r.username||'User'} · #${r.user_id}`],[isBonus(r)?'Bonus':'Task',r.task_title||'—'],...(r.ign?[['IGN',r.ign]]:[]),['Submitted',r.created_at||'—']],
      },
      task:()=>isBonus(r)
        ?WaizUX.legacyAction('review_bonus_proof',{proof_id:String(r.id).slice(6),decision:'approve',note:''})
        :WaizUX.legacyAction('approve_task',{submission_id:r.id,row_key:r.row_key||'',admin_invitation_id:r.task_admin_invitation_id||''}),
      after:()=>resolveRow(r,'approved'),
    });
  });
  document.querySelectorAll('[data-tr-decline]').forEach(b=>b.onclick=()=>{
    const r=rows[b.dataset.trDecline],card=b.closest('.wz-card');
    let note='';
    WaizUX.run({
      trigger:b,scope:card,
      label:'Declining',done:'Proof declined',fail:'Could not decline the proof',
      confirm:{
        tone:'danger',icon:'cross',kicker:'SEND IT BACK',
        title:`Decline ${r.username||'this user'}'s proof?`,
        message:'No reward is credited. Your note is shown to the user so they can upload a correct proof.',
        confirmText:'Decline with note',
        facts:[['User',`${r.username||'User'} · #${r.user_id}`],[isBonus(r)?'Bonus':'Task',r.task_title||'—']],
        field:{type:'textarea',label:'Reason sent to the user',placeholder:'e.g. The screenshot does not show your in-game name',maxlength:500,hint:'Optional — leave blank to decline without a note.'},
      },
      /* `after` is handed the task's result, not the dialog answer, so keep
         the note here to show it on the card without a re-fetch. */
      task:({value})=>{
        note=value||'';
        return isBonus(r)
          ?WaizUX.legacyAction('review_bonus_proof',{proof_id:String(r.id).slice(6),decision:'decline',note})
          :WaizUX.legacyAction('decline_task',{submission_id:r.id,admin_note:note,row_key:r.row_key||'',admin_invitation_id:r.task_admin_invitation_id||''});
      },
      after:()=>resolveRow(r,'declined',note),
    });
  });
  document.querySelectorAll('[data-tr-delete]').forEach(b=>b.onclick=()=>{
    const r=rows[b.dataset.trDelete],card=b.closest('.wz-card');
    WaizUX.run({
      trigger:b,scope:card,
      label:'Deleting',done:'Record deleted',fail:'Could not delete the record',
      confirm:{
        tone:'danger',icon:'trash',kicker:'PERMANENT DELETE',
        title:'Delete this proof record?',
        message:'The submission and its stored media are removed. Rewards already credited stay credited.',
        confirmText:'Delete permanently',
        facts:[['User',`${r.username||'User'} · #${r.user_id}`],['Record',r.task_title||'—'],['Status',String(r.status||'').toUpperCase()]],
        note:'This cannot be undone.',
      },
      task:()=>WaizUX.legacyAction('delete_task_request',{submission_id:r.id,row_key:r.row_key||''}),
      after:()=>dropRow(r),
    });
  });
}
async function load(){
  if(!$('trGrid').dataset.uxLoaded)$('trGrid').innerHTML=WaizUX.skeleton(3);
  try{
    const j=await wz('get_task_requests',{search:$('trSearch').value.trim(),filter:$('trFilter').value,limit:150});
    if(!j.success&&!Array.isArray(j.requests)){$('trGrid').innerHTML=`<div class="notice danger">${esc(j.message||'Could not load the queue.')}</div>`;return;}
    rows=j.requests||j.data||[];paint();$('trGrid').dataset.uxLoaded='1';
  }catch(error){
    $('trGrid').innerHTML='<div class="notice danger">The queue could not be loaded. Check your connection and search again.</div>';
    WaizUX.fail(error,'Could not load the queue');
  }
}
$('trSearchBtn').onclick=load;
$('trSearch').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load();}});
$('trFilter').onchange=load;
const afterBulk=async()=>{await load();WaizUX.syncBadges();};
$('trApproveAll').onclick=()=>{
  const pending=rows.filter(r=>String(r.status).toLowerCase()==='pending').length;
  WaizUX.run({
    trigger:$('trApproveAll'),scope:$('trGrid'),
    label:'Approving queue',done:'Every pending proof approved',fail:'The bulk approve did not finish',
    working:'Crediting rewards one submission at a time…',
    subtitle:`${pending} submission${pending===1?'':'s'} in this batch`,
    confirm:{
      tone:'warn',icon:'bolt',kicker:'BULK APPROVE',
      title:`Approve every pending proof?`,
      message:'Each pending submission is approved and its reward credited. There is no per-item review after this point.',
      confirmText:`Approve all ${pending||''}`.trim(),
      facts:[['Pending in view',String(pending)],['Filter',$('trFilter').value]],
      note:'Rewards are credited immediately and cannot be clawed back from the dashboard.',
    },
    task:()=>WaizUX.legacyAction('approve_all_pending_task_requests'),
    after:afterBulk,
  });
};
document.querySelectorAll('[data-tr-bulk]').forEach(b=>b.onclick=()=>{
  const status=b.dataset.trBulk;
  WaizUX.run({
    trigger:b,scope:$('trGrid'),
    label:'Deleting records',done:`All ${status} records deleted`,fail:'The bulk delete did not finish',
    confirm:{
      tone:'danger',icon:'trash',kicker:'BULK DELETE',
      title:`Delete every ${status} proof record?`,
      message:'All submissions with this status are removed along with their stored media.',
      confirmText:`Delete all ${status}`,
      typeToConfirm:status.toUpperCase(),
      note:'This cannot be undone.',
    },
    task:()=>WaizUX.legacyAction('delete_task_requests_by_status',{statuses:JSON.stringify([status])}),
    after:afterBulk,
  });
});
$('trPurge').onclick=()=>{
  WaizUX.run({
    trigger:$('trPurge'),scope:$('trGrid'),
    label:'Purging media',done:'Proof media purged',fail:'The purge did not finish',
    working:'Removing stored screenshots and recordings…',
    confirm:{
      tone:'danger',icon:'trash',kicker:'FREE DISK SPACE',
      title:'Purge stored proof media?',
      message:'Screenshots and recordings attached to already-resolved requests are deleted from disk. The records themselves stay in the queue history.',
      confirmText:'Purge media files',
      typeToConfirm:'PURGE',
      note:'Deleted media cannot be recovered.',
    },
    task:()=>WaizUX.legacyAction('purge_task_proof_media'),
    after:afterBulk,
  });
};
const closeLightbox=()=>{const m=$('trLightbox');m.classList.remove('open');m.setAttribute('aria-hidden','true');$('trlBody').innerHTML='';};
document.querySelectorAll('[data-trl-close]').forEach(el=>el.onclick=closeLightbox);
$('trLightbox').addEventListener('keydown',e=>{if(e.key==='Escape'&&$('trLightbox').classList.contains('open'))closeLightbox();});
load();
})();
</script>

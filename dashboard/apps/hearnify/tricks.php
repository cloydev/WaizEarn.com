<?php
/**
 * Hearnify Tricks — same structure as Learnify's tricks manager, Hearnify's
 * own card and sheet design.
 *
 * List of cards → one editor → the same block stack (heading, text, image,
 * video, button), the same card_mode/link_url choice, the same "an edit is as
 * new as a new card" stamp. What changes is the surface: the preview here draws
 * the violet Hearnify card and its bottom sheet, not Learnify's post.
 *
 * Media is uploaded through the existing announcement store, so there is one
 * upload path for every in-app post in the company.
 */
?>
<div class="module-head">
  <div><span class="hero-kicker">HEARNIFY CONTENT</span><h2>Tricks</h2>
    <p>Short guides on the home screen, under Get Code.</p></div>
  <span class="badge" id="tkBadge">LOADING</span>
</div>

<?php if (!hfHasDatabase()): ?>
<div class="panel empty"><b>Database setup required</b>Tricks load from the dedicated Hearnify database.</div>
<?php else: ?>

<div class="kr-grid" id="tkGrid"><p class="wz-muted">Loading…</p></div>

<div class="dash-modal kr-modal" id="tkList" aria-hidden="true"><div class="modal-backdrop" data-tk-close></div>
<section class="modal-dialog wide"><header><div><span>LIBRARY</span><h3>Tricks</h3></div>
<button type="button" class="icon-button" data-tk-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="tkListBody"><p class="wz-muted">Loading…</p></div>
<footer class="rw-modal-foot"><span class="form-message" id="tkListMsg"></span>
<button class="button primary" type="button" id="tkAdd">＋ Add trick</button></footer></section></div>

<div class="dash-modal kr-modal" id="tkEdit" aria-hidden="true"><div class="modal-backdrop" data-tke-close></div>
<section class="modal-dialog wide"><header><div><span>TRICK</span><h3 id="tkEditTitle">Edit trick</h3></div>
<button type="button" class="icon-button" data-tke-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="tkEditBody"></div>
<footer class="rw-modal-foot"><span class="form-message" id="tkMsg"></span>
<button class="button ghost" type="button" data-tke-close>Cancel</button>
<button class="button primary" type="button" id="tkSave">Save trick</button></footer></section></div>

<div class="dash-modal kr-modal" id="tkSwitch" aria-hidden="true"><div class="modal-backdrop" data-tk-close></div>
<section class="modal-dialog"><header><div><span>VISIBILITY</span><h3>Tricks button</h3></div>
<button type="button" class="icon-button" data-tk-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="tkSwitchBody"></div></section></div>

<input id="tkMedia" type="file" accept="image/*,video/*" hidden>

<style>
/* Hearnify's surface, drawn at dashboard scale: violet ink, compact card,
   bottom sheet. Deliberately not Learnify's card — same structure, own skin. */
.tk-split{display:grid;grid-template-columns:minmax(0,1fr) 260px;gap:14px}
@media(max-width:900px){.tk-split{grid-template-columns:1fr}}
.tk-items{display:grid;gap:8px}
.tk-item{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:12px;
  border:1px solid rgba(127,127,160,.22)}
.tk-item .tk-ico{width:30px;height:30px;border-radius:9px;display:grid;place-items:center;
  background:rgba(139,92,246,.18);font-size:15px}
.tk-item b{display:block;font-size:13px}
.tk-item small{display:block;color:var(--muted);font-size:11px}
.tk-item .tk-act{margin-left:auto;display:flex;gap:6px;align-items:center}
.tk-phone{border:1px solid rgba(127,127,160,.26);border-radius:18px;padding:12px;
  background:linear-gradient(180deg,#0f1524,#090d16);color:#f7faff}
.tk-phone h5{margin:0 0 8px;font-size:10px;letter-spacing:.16em;text-transform:uppercase;color:#93a3bd}
.tk-card{border-radius:14px;padding:10px 11px;display:flex;gap:9px;align-items:center;
  background:rgba(139,92,246,.14);border:1px solid rgba(139,92,246,.34)}
.tk-card .g{width:32px;height:32px;border-radius:10px;display:grid;place-items:center;
  background:rgba(139,92,246,.35);font-size:15px;flex:none}
.tk-card b{font-size:12.5px;display:block;line-height:1.3}
.tk-card small{font-size:10.5px;color:#b1bec8;display:block;margin-top:2px}
.tk-card i{margin-left:auto;font-style:normal;color:#8b5cf6;font-size:15px}
.tk-sheet{margin-top:10px;border-radius:14px 14px 10px 10px;padding:10px;
  background:#181f25;border:1px solid rgba(155,167,177,.18);max-height:280px;overflow:auto}
.tk-sheet .grip{width:34px;height:3px;border-radius:99px;background:rgba(155,167,177,.4);margin:0 auto 9px}
.tk-sheet h6{margin:0 0 4px;font-size:13px}
.tk-sheet p{margin:0 0 8px;font-size:11.5px;line-height:1.6;color:#becad3}
.tk-sheet .bh{margin:8px 0 3px;font-size:12px;font-weight:800}
.tk-sheet img,.tk-sheet video{width:100%;border-radius:10px;display:block;margin:6px 0}
.tk-sheet .btn{display:inline-block;padding:6px 12px;border-radius:99px;background:#8b5cf6;
  color:#fff;font-size:11.5px;font-weight:700;margin-top:4px}
.tk-blocks{display:grid;gap:8px;margin-top:8px}
.tk-block{border:1px solid rgba(127,127,160,.22);border-radius:10px;padding:8px}
.tk-block-head{display:flex;align-items:center;gap:6px;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted)}
.tk-block-head span{margin-left:auto;display:flex;gap:4px}
.tk-block-head button{border:1px solid rgba(127,127,160,.3);background:transparent;color:inherit;
  border-radius:7px;width:22px;height:22px;cursor:pointer;line-height:1}
.tk-block input,.tk-block textarea{width:100%;margin-top:5px}
.tk-modes{display:flex;gap:8px;margin:6px 0 0;flex-wrap:wrap}
.tk-mode{flex:1 1 150px;text-align:left;border:1px solid rgba(127,127,160,.28);border-radius:11px;
  padding:8px 10px;background:transparent;color:inherit;cursor:pointer}
.tk-mode.active{border-color:#8b5cf6;background:rgba(139,92,246,.14)}
.tk-mode b{display:block;font-size:12px}.tk-mode small{font-size:10.5px;color:var(--muted)}
</style>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const $=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const post=async p=>{const r=await fetch('api/hearnify/tricks.php',{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};
const guard=async p=>{const j=await post(p);if(!j.success)throw new Error(j.message||'That change could not be saved.');return j;};

const open=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const close=id=>{const m=$(id);m.classList.remove('open');m.setAttribute('aria-hidden','true');
  if(!document.querySelector('.kr-modal.open'))document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-tk-close]').forEach(b=>b.onclick=()=>{close('tkList');close('tkSwitch');});
document.querySelectorAll('[data-tke-close]').forEach(b=>b.onclick=()=>close('tkEdit'));
document.addEventListener('keydown',e=>{if(e.key!=='Escape')return;
  const last=[...document.querySelectorAll('.kr-modal.open')].pop();if(last)close(last.id);});

let TRICKS=[],ENABLED=1,BLOCKS=[],EDIT=null,uploadIndex=null;

function paintGrid(){
  const live=TRICKS.filter(t=>Number(t.active)).length;
  $('tkGrid').innerHTML=`
    <button type="button" class="kr-card" id="tkOpenList"><span class="kr-card-ico">\u{1f4a1}</span>
      <span class="kr-card-copy"><b>Trick cards</b><small>${TRICKS.length} saved · ${live} live</small></span><i>Open</i></button>
    <button type="button" class="kr-card" id="tkOpenSwitch"><span class="kr-card-ico">\u{1f441}</span>
      <span class="kr-card-copy"><b>Button</b><small>The Tricks button under Get Code</small></span><i>${ENABLED?'On':'Off'}</i></button>`;
  $('tkOpenList').onclick=()=>{paintList();open('tkList');};
  $('tkOpenSwitch').onclick=()=>{paintSwitch();open('tkSwitch');};
  $('tkBadge').textContent=ENABLED?'LIVE':'OFF';
  $('tkBadge').className='badge '+(ENABLED?'safe':'watch');
}

function paintSwitch(){
  $('tkSwitchBody').innerHTML=`<form class="panel hf-admin-form" id="tkSwitchForm">
    <div class="section-title"><div><h3>Show Tricks</h3>
      <p>Off hides the button and its sheet. Saved cards are kept.</p></div><button class="button primary">Save</button></div>
    <div class="hf-field-grid"><label>Tricks button
      <select name="tricks_enabled"><option value="1"${ENABLED?' selected':''}>On</option><option value="0"${!ENABLED?' selected':''}>Off</option></select></label></div>
    <div class="form-message"></div></form>`;
  $('tkSwitchForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const m=e.target.querySelector('.form-message');
    const outcome=await WaizUX.run({trigger:e.submitter,label:'Saving',done:'Saved',fail:'Could not save',
      task:()=>guard({operation:'save_switch',tricks_enabled:Number(e.target.elements.tricks_enabled.value)}),after:()=>load()});
    m.className='form-message'+(outcome.ok?' success':' error');
    m.textContent=outcome.ok?(outcome.result?.message||'Saved.'):(outcome.error?.message||'');
  });
}

function paintList(){
  $('tkListBody').innerHTML=`<div class="panel"><div class="section-title"><div><h3>Cards</h3>
      <p>Top to bottom, as the app stacks them. An edit red-dots the card again for everyone.</p></div></div>
    <div class="tk-items" id="tkItems"></div></div>`;
  $('tkItems').innerHTML=TRICKS.length?TRICKS.map((t,i)=>`<article class="tk-item">
      <span class="tk-ico">${t.card_mode==='link'?'\u{1f517}':'\u{1f4a1}'}</span>
      <span><b>${esc(t.title)}</b><small>${esc(t.card_mode==='link'?(t.link_url||'Link card'):(t.short_desc||(t.blocks.length+' blocks')))}</small></span>
      <span class="tk-act"><span class="badge ${Number(t.active)?'safe':''}">${Number(t.active)?'LIVE':'OFF'}</span>
        <button type="button" class="button ghost" data-tk-up="${i}" title="Move up">↑</button>
        <button type="button" class="button ghost" data-tk-down="${i}" title="Move down">↓</button>
        <button type="button" class="button ghost" data-tk-edit="${i}">Edit</button>
        <button type="button" class="button ghost danger-text" data-tk-del="${i}">Delete</button></span></article>`).join('')
    :'<p class="wz-muted" style="padding:10px">No tricks yet.</p>';
  $('tkItems').querySelectorAll('[data-tk-edit]').forEach(b=>b.onclick=()=>openEditor(TRICKS[Number(b.dataset.tkEdit)]));
  $('tkItems').querySelectorAll('[data-tk-del]').forEach(b=>b.onclick=()=>{
    const t=TRICKS[Number(b.dataset.tkDel)];
    WaizUX.run({trigger:b,scope:b.closest('article'),label:'Deleting',done:'Trick deleted',fail:'Could not delete it',
      confirm:{tone:'danger',icon:'trash',kicker:'PERMANENT DELETE',title:`Delete “${t.title}”?`,
        message:'The card disappears from the app immediately.',confirmText:'Delete trick'},
      task:()=>guard({operation:'delete',id:t.id}),after:()=>load(true)});
  });
  const move=(i,d)=>{const to=i+d;if(to<0||to>=TRICKS.length)return;
    [TRICKS[i],TRICKS[to]]=[TRICKS[to],TRICKS[i]];
    paintList();
    WaizUX.run({label:'Reordering',done:'Order saved',fail:'Could not save the order',
      task:()=>guard({operation:'reorder',ids:TRICKS.map(t=>t.id)})});};
  $('tkItems').querySelectorAll('[data-tk-up]').forEach(b=>b.onclick=()=>move(Number(b.dataset.tkUp),-1));
  $('tkItems').querySelectorAll('[data-tk-down]').forEach(b=>b.onclick=()=>move(Number(b.dataset.tkDown),1));
}

/* ---------- editor ---------- */
function editorHtml(t){
  const link=(t?.card_mode==='link');
  return `<div class="tk-split">
    <form class="panel" id="tkForm" autocomplete="off">
      <div class="section-title"><div><h3>Card</h3><p>Two layouts, same list.</p></div></div>
      <div class="tk-modes">
        <button type="button" class="tk-mode${link?'':' active'}" data-mode="post"><b>Post</b><small>Opens a sheet built from blocks.</small></button>
        <button type="button" class="tk-mode${link?' active':''}" data-mode="link"><b>Link</b><small>Opens a URL straight away.</small></button>
      </div>
      <input type="hidden" name="card_mode" value="${link?'link':'post'}">
      <div class="hf-field-grid" style="margin-top:10px">
        <label>Title<input name="title" maxlength="160" value="${esc(t?.title||'')}" required></label>
        <label>Short description<input name="short_desc" maxlength="300" value="${esc(t?.short_desc||'')}"></label>
        <label id="tkLinkWrap"${link?'':' hidden'}>Link URL<input name="link_url" value="${esc(t?.link_url||'')}" placeholder="https://…"></label>
        <label class="hf-check"><input name="active" type="checkbox" value="1" ${t?(Number(t.active)?'checked':''):'checked'}>Visible in the app</label>
      </div>
      <div id="tkBlocksWrap"${link?' hidden':''}>
        <div class="section-title" style="margin-top:12px"><div><h3>Blocks</h3><p>Top to bottom, like a post.</p></div></div>
        <div class="tk-blocks" id="tkBlockList"></div>
        <div class="tk-modes" style="margin-top:8px">
          ${['heading','text','image','video','button'].map(k=>`<button type="button" class="button ghost" data-add="${k}">＋ ${k[0].toUpperCase()+k.slice(1)}</button>`).join('')}
        </div>
      </div>
    </form>
    <div class="tk-phone"><h5>As the app draws it</h5><div id="tkPreview"></div></div>
  </div>`;
}

function renderBlocks(){
  const box=$('tkBlockList');if(!box)return;
  box.innerHTML=BLOCKS.length?BLOCKS.map((b,i)=>{
    const tools=`<span><button type="button" data-bm="${i}" data-d="-1">↑</button><button type="button" data-bm="${i}" data-d="1">↓</button><button type="button" data-brm="${i}">✕</button></span>`;
    let body='';
    if(b.type==='heading')body=`<input data-bf="text" data-bi="${i}" maxlength="160" value="${esc(b.text||'')}" placeholder="Heading">`;
    else if(b.type==='text')body=`<textarea data-bf="text" data-bi="${i}" rows="3" maxlength="4000" placeholder="Paragraph">${esc(b.text||'')}</textarea>`;
    else if(b.type==='button')body=`<input data-bf="text" data-bi="${i}" maxlength="80" value="${esc(b.text||'')}" placeholder="Button label"><input data-bf="href" data-bi="${i}" value="${esc(b.href||'')}" placeholder="https://…">`;
    else body=`<button type="button" class="button ghost" data-up="${i}" style="margin-top:6px">${b.src?'Replace media':'Upload '+b.type}</button>`;
    return `<div class="tk-block"><div class="tk-block-head">${b.type}${tools}</div>${body}</div>`;
  }).join(''):'<p class="wz-muted" style="padding:8px">No blocks yet.</p>';
  box.querySelectorAll('[data-bf]').forEach(el=>el.oninput=()=>{BLOCKS[Number(el.dataset.bi)][el.dataset.bf]=el.value;renderPreview();});
  box.querySelectorAll('[data-bm]').forEach(b=>b.onclick=()=>{const i=Number(b.dataset.bm),to=i+Number(b.dataset.d);
    if(to<0||to>=BLOCKS.length)return;[BLOCKS[i],BLOCKS[to]]=[BLOCKS[to],BLOCKS[i]];renderBlocks();renderPreview();});
  box.querySelectorAll('[data-brm]').forEach(b=>b.onclick=()=>{BLOCKS.splice(Number(b.dataset.brm),1);renderBlocks();renderPreview();});
  box.querySelectorAll('[data-up]').forEach(b=>b.onclick=()=>{uploadIndex=Number(b.dataset.up);$('tkMedia').click();});
}

/* The card AND the opened sheet, drawn from the values in the form. */
function renderPreview(){
  const f=$('tkForm');if(!f)return;
  const mode=f.elements.card_mode.value,title=f.elements.title.value||'Trick title',
        desc=f.elements.short_desc.value||(mode==='link'?(f.elements.link_url.value||'Opens a link'):'Tap to read');
  const card=`<div class="tk-card"><span class="g">${mode==='link'?'\u{1f517}':'\u{1f4a1}'}</span>
      <span><b>${esc(title)}</b><small>${esc(desc)}</small></span><i>${mode==='link'?'↗':'›'}</i></div>`;
  const sheet=mode==='link'?'':`<div class="tk-sheet"><div class="grip"></div><h6>${esc(title)}</h6>
      ${f.elements.short_desc.value?`<p>${esc(f.elements.short_desc.value)}</p>`:''}
      ${BLOCKS.map(b=>{
        if(b.type==='heading')return `<div class="bh">${esc(b.text||'Heading')}</div>`;
        if(b.type==='text')return `<p>${esc(b.text||'')}</p>`;
        if(b.type==='button')return `<span class="btn">${esc(b.text||'Open')}</span>`;
        if(b.type==='image')return b.src?`<img src="${esc(b.src)}" alt="">`:'<p>Image block</p>';
        if(b.type==='video')return b.src?`<video src="${esc(b.src)}" muted playsinline controls></video>`:'<p>Video block</p>';
        return '';}).join('')||'<p>Nothing in this post yet.</p>'}</div>`;
  $('tkPreview').innerHTML=card+sheet;
}

function syncMode(){
  const f=$('tkForm'),link=f.elements.card_mode.value==='link';
  $('tkLinkWrap').hidden=!link;$('tkBlocksWrap').hidden=link;
  f.querySelectorAll('[data-mode]').forEach(b=>b.classList.toggle('active',b.dataset.mode===(link?'link':'post')));
  renderPreview();
}

function openEditor(t){
  EDIT=t||null;
  BLOCKS=t&&Array.isArray(t.blocks)?JSON.parse(JSON.stringify(t.blocks)):[];
  $('tkEditTitle').textContent=t?'Edit trick':'New trick';
  $('tkEditBody').innerHTML=editorHtml(t);
  $('tkMsg').textContent='';$('tkMsg').className='form-message';
  const f=$('tkForm');
  f.querySelectorAll('[data-mode]').forEach(b=>b.onclick=()=>{f.elements.card_mode.value=b.dataset.mode;syncMode();});
  f.querySelectorAll('[data-add]').forEach(b=>b.onclick=()=>{
    const type=b.dataset.add,block={type};
    if(type==='video')Object.assign(block,{autoplay:0,loop:0,controls:1});
    BLOCKS.push(block);renderBlocks();renderPreview();});
  ['title','short_desc','link_url'].forEach(n=>{if(f.elements[n])f.elements[n].oninput=renderPreview;});
  renderBlocks();syncMode();open('tkEdit');
}

$('tkMedia').onchange=async e=>{
  const file=e.target.files?.[0],i=uploadIndex;e.target.value='';
  if(!file||i===null||!BLOCKS[i])return;
  const m=$('tkMsg');m.className='form-message';m.textContent='Uploading…';
  const fd=new FormData();fd.append('admin_action','upload_announcement_media');fd.append('file',file);
  const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});
  let j;try{j=JSON.parse(await r.text());}catch(_){j={success:false,message:'Unexpected response.'};}
  if(!j.success){m.className='form-message error';m.textContent=j.message||'Upload failed.';return;}
  BLOCKS[i].src=j.url;BLOCKS[i].type=j.kind==='video'?'video':'image';
  if(BLOCKS[i].type==='video')Object.assign(BLOCKS[i],{autoplay:0,loop:0,controls:1});
  uploadIndex=null;m.textContent='Media uploaded.';renderBlocks();renderPreview();
};

$('tkAdd').onclick=()=>openEditor(null);
$('tkSave').onclick=()=>{
  const f=$('tkForm'),m=$('tkMsg');
  WaizUX.run({trigger:$('tkSave'),label:'Saving',done:'Trick saved',fail:'Could not save the trick',
    task:async()=>{
      const j=await guard({operation:'save',id:EDIT?.id||0,
        title:f.elements.title.value.trim(),short_desc:f.elements.short_desc.value.trim(),
        card_mode:f.elements.card_mode.value,link_url:f.elements.link_url.value.trim(),
        blocks:BLOCKS,sort_order:EDIT?.sort_order||0,active:f.elements.active.checked?1:0});
      return j;},
    after:()=>{close('tkEdit');load(true);}
  }).then(o=>{if(o&&o.error){m.className='form-message error';m.textContent=o.error.message;}});
};

async function load(keepList){
  const j=await post({operation:'list'});
  if(!j.success){$('tkGrid').innerHTML=`<div class="notice danger">${esc(j.message||'Could not load tricks.')}</div>`;
    $('tkBadge').textContent='ERROR';$('tkBadge').className='badge danger';return;}
  TRICKS=j.tricks||[];ENABLED=Number(j.enabled)?1:0;
  paintGrid();
  if(keepList)paintList();
}
load();
})();
</script>
<?php endif ?>

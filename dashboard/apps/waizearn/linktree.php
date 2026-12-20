<div class="module-head"><div><span class="hero-kicker">PUBLIC LANDING</span><h2>Linktree download pages</h2><p>Each card is a clean public landing page at its own slug (like /claimfree50pesos) with a logo, headline, effect text, and download link.</p></div><button class="button primary" id="ltAdd">＋ Add app page</button></div>

<div class="wz-queue-grid" id="ltCards"><div class="directory-loading"><span></span>Loading landing pages…</div></div>

<div class="dash-modal" id="ltEditor" aria-hidden="true"><div class="modal-backdrop" data-lt-close></div>
<section class="modal-dialog" role="dialog" aria-modal="true"><header><div><span>PUBLIC LANDING</span><h3 id="ltEditorTitle">Add app page</h3></div><button type="button" class="icon-button" data-lt-close aria-label="Close">×</button></header>
<form id="ltForm" class="wz-form"><input type="hidden" id="ltAppId" value="0">
 <div class="wz-logo-row"><span class="wz-logo-preview" id="ltLogoPreview">A</span>
  <div><input type="file" id="ltLogo" accept="image/*" hidden><button type="button" class="button ghost" id="ltChooseLogo">Choose logo</button>
  <label class="wz-check"><input type="checkbox" id="ltRemoveLogo">Remove current logo</label></div></div>
 <div class="form-grid"><label>Public slug<input id="ltSlug" required placeholder="claimfree50pesos"></label>
 <label>App title<input id="ltTitle" required maxlength="160" placeholder="Download and Reach Level 5"></label></div>
 <label>Hero text<input id="ltHero" required maxlength="180" placeholder="Big headline on the landing page"></label>
 <label>Effect text<input id="ltEffect" required maxlength="180" placeholder="Earn Up to 80,000₱ per month…"></label>
 <label>Download / app link<input id="ltLink" placeholder="https://…"></label>
 <label class="wz-check"><input type="checkbox" id="ltActive" checked>Page is live (ACTIVE)</label>
 <div class="form-message" id="ltMessage"></div>
 <footer><button class="button primary" type="submit">Save landing page</button></footer>
</form></section></div>

<script>
(()=>{const $=id=>document.getElementById(id);let apps=[];
async function wz(action,payload={},fd=null){fd=fd||new FormData();fd.append('admin_action',action);Object.entries(payload).forEach(([k,v])=>fd.append(k,v));const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});return r.json();}
function esc(s){const d=document.createElement('div');d.textContent=String(s??'');return d.innerHTML;}
function paint(){
  const box=$('ltCards');
  if(!apps.length){box.innerHTML='<div class="panel empty"><b>No landing pages yet</b>Use “Add app page” to publish your first public download card.</div>';return;}
  box.innerHTML=apps.map((a,i)=>`<article class="panel wz-card">
    <header><span class="wz-card-logo">${a.image_url?`<img src="${esc(a.image_url)}" alt="">`:esc((a.title||'A').charAt(0).toUpperCase())}</span>
    <div><b>${esc(a.title||'Untitled app')}</b><small class="wz-url">${esc(a.public_url||('/'+(a.slug||'')))}</small></div>
    <span class="cloud-pill ${Number(a.active)?'connected':'failed'}">${Number(a.active)?'ACTIVE':'HIDDEN'}</span></header>
    <p>${esc(a.effect_text||a.hero_text||'')}</p>
    <footer class="wz-card-actions">
      <button class="button ghost" data-lt-copy="${i}">Copy URL</button>
      <button class="button ghost" data-lt-open="${i}">Open</button>
      <button class="button secondary" data-lt-edit="${i}">Edit</button>
      <button class="button ghost danger-text" data-lt-del="${i}">Delete</button>
    </footer></article>`).join('');
  box.querySelectorAll('[data-lt-copy]').forEach(b=>b.onclick=()=>{navigator.clipboard?.writeText(apps[b.dataset.ltCopy].public_url||'');b.textContent='Copied!';setTimeout(()=>b.textContent='Copy URL',900);});
  box.querySelectorAll('[data-lt-open]').forEach(b=>b.onclick=()=>window.open(apps[b.dataset.ltOpen].public_url||'#','_blank','noopener'));
  box.querySelectorAll('[data-lt-edit]').forEach(b=>b.onclick=()=>openEditor(apps[b.dataset.ltEdit]));
  box.querySelectorAll('[data-lt-del]').forEach(b=>b.onclick=()=>{
    const a=apps[b.dataset.ltDel],card=b.closest('article');
    WaizUX.run({
      trigger:b,scope:card,
      label:'Deleting',done:'Landing page deleted',fail:'Could not delete the landing page',
      confirm:{
        tone:'danger',icon:'trash',kicker:'PERMANENT DELETE',
        title:`Delete the “${a.title}” landing page?`,
        message:'The public page stops resolving straight away. Anyone holding the link gets a 404.',
        confirmText:'Delete landing page',
        facts:[['Page',a.title||'—'],['Public URL',a.public_url||'—']],
      },
      task:()=>WaizUX.legacyAction('delete_linktree_app',{app_id:a.id}),
      after:async result=>{if(card)await WaizUX.exitElement(card);apps=result.apps||[];paint();},
    });
  });
}
async function load(){const j=await wz('get_linktree_config');if(!j.success){$('ltCards').innerHTML=`<div class="notice danger">${esc(j.message||'Could not load landing pages.')}</div>`;return;}apps=Array.isArray(j.apps)?j.apps:[];paint();}
function openEditor(a){
  $('ltEditorTitle').textContent=a?'Edit landing page':'Add app page';
  $('ltAppId').value=a?.id||0;$('ltSlug').value=a?.slug||'';$('ltTitle').value=a?.title||'';$('ltHero').value=a?.hero_text||'';$('ltEffect').value=a?.effect_text||'';$('ltLink').value=a?.app_link||'';$('ltActive').checked=a?Number(a.active)!==0:true;
  $('ltRemoveLogo').checked=false;$('ltLogo').value='';$('ltMessage').textContent='';
  $('ltLogoPreview').innerHTML=a?.image_url?`<img src="${esc(a.image_url)}" alt="">`:esc((a?.title||'A').charAt(0).toUpperCase());
  const m=$('ltEditor');m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');
}
const closeEditor=()=>{const m=$('ltEditor');m.classList.remove('open');m.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-lt-close]').forEach(el=>el.onclick=closeEditor);
$('ltAdd').onclick=()=>openEditor(null);
$('ltChooseLogo').onclick=()=>$('ltLogo').click();
$('ltLogo').onchange=()=>{const f=$('ltLogo').files?.[0];if(f)$('ltLogoPreview').innerHTML=`<img src="${URL.createObjectURL(f)}" alt="">`;};
$('ltForm').onsubmit=async e=>{
  e.preventDefault();const m=$('ltMessage');m.className='form-message';m.textContent='Saving…';
  const fd=new FormData();if($('ltLogo').files?.length)fd.append('logo',$('ltLogo').files[0]);
  const j=await wz('save_linktree_config',{app_id:$('ltAppId').value,slug:$('ltSlug').value.trim(),title:$('ltTitle').value.trim(),hero_text:$('ltHero').value.trim(),effect_text:$('ltEffect').value.trim(),app_link:$('ltLink').value.trim(),active:$('ltActive').checked?'1':'0',links_json:'[]',remove_image:$('ltRemoveLogo').checked?'1':'0'},fd);
  if(!j.success){m.className='form-message error';m.textContent=j.message||'Could not save the landing page.';return;}
  apps=Array.isArray(j.apps)?j.apps:apps;paint();closeEditor();
};
load();
})();
</script>

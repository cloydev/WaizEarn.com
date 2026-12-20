// Learnify campaigns, presented in Paldearn's Gold economy and visual system.
let ctx, cards=[], index=0, host=null, busy=false, painted='';
export function init(c){ctx=c;}
const statusText=s=>ctx.t({available:'cp_st_available',pending:'cp_st_pending',approved:'cp_st_approved',declined:'cp_st_declined'}[s]||'cp_st_bonus');
function url(value){try{const u=new URL(String(value||''),location.href);return ['http:','https:'].includes(u.protocol)&&value?u.href:'';}catch{return '';}}
function asset(value){
 if(!value)return '';let raw=String(value).trim();const root=new URL('../',document.baseURI);
 if(raw.startsWith('/waiz/')&&root.pathname!=='/waiz/')raw=raw.slice(5);
 if(raw.startsWith('/app/images/'))raw='/learnify/images/'+raw.slice(12);
 if(/^(uploads|images|learnify|paldearn|app)\//i.test(raw))return url(new URL(raw,root).href);
 if(/^\/(uploads|learnify|paldearn|images|app)\//i.test(raw))return url(new URL(raw.slice(1),root).href);
 return url(raw);
}
const reward=(c,size=20)=>`${ctx.art('gold',size)}<b>+${ctx.countAsset('gold',c.gold_milli)}</b>`;
function logo(c){const src=asset(c.image);return `<span class="bn-logo-art">${src?`<img src="${ctx.esc(src)}" alt="" width="64" height="64">`:''}<span class="bn-logo-fallback"${src?' hidden':''}>${ctx.glyph('gift')}</span></span>`;}
function bindImages(scope){scope.querySelectorAll('.bn-logo-art > img').forEach(img=>{const fallback=()=>{img.hidden=true;img.nextElementSibling.hidden=false;};img.addEventListener('error',fallback,{once:true});if(img.complete&&!img.naturalWidth)fallback();});}
function hidden(c){try{return sessionStorage.getItem('pald-bonus-hide:'+c.id)==='1';}catch{return false;}}
function paint(){if(!host?.isConnected)return;const c=cards[index%Math.max(1,cards.length)];if(!c){host.innerHTML='';document.body.classList.remove('has-bonus');return;}document.body.classList.add('has-bonus');const {esc,glyph}=ctx;
 const raffleWidth=document.querySelector('#rfab .rfab-main')?.offsetWidth;if(raffleWidth)host.style.setProperty('--bonus-width',`${raffleWidth}px`);
 const signature=JSON.stringify([c,cards.length,index]);if(signature===painted&&host.firstElementChild)return;painted=signature;
 host.innerHTML=`<div class="bfab${hidden(c)?' gone':''}" id="bonus-fab"><button class="bfab-main" id="bonus-open" aria-label="${esc(c.title)}"><span class="bfab-ic">${logo(c)}</span><span class="bfab-tt"><b>${esc(c.title)}</b><small>${esc(statusText(c.status))}</small></span><span class="bfab-float">${reward(c,14)}</span></button><button class="bfab-x" id="bonus-hide" aria-label="Hide bonus">${glyph('close','xs')}</button></div><button class="bfab-tab${hidden(c)?' on':''}" id="bonus-show" aria-label="Show bonus">${glyph('chevron','xs')}</button>${cards.length>1?`<button class="bfab-next" id="bonus-next" aria-label="Next bonus">${index+1}/${cards.length} ${glyph('chevron','xs')}</button>`:''}`;
 bindImages(host);host.querySelector('#bonus-open').onclick=()=>details(c);
 const hide=v=>{try{sessionStorage[v?'setItem':'removeItem']('pald-bonus-hide:'+c.id,'1');}catch{}const fab=host.querySelector('#bonus-fab');fab.classList.add('settled');fab.classList.toggle('gone',v);fab.inert=v;host.querySelector('#bonus-show').classList.toggle('on',v);(v?host.querySelector('#bonus-show'):host.querySelector('#bonus-open')).focus({preventScroll:true});};
 host.querySelector('#bonus-fab').inert=hidden(c);
 host.querySelector('#bonus-hide').onclick=()=>hide(true);host.querySelector('#bonus-show').onclick=()=>hide(false);
 const next=host.querySelector('#bonus-next');if(next)next.onclick=()=>{index=(index+1)%cards.length;paint();};
}
async function reload(){if(busy||!host?.isConnected)return;busy=true;try{const d=await ctx.api('campaigns');if(!host?.isConnected)return;cards=d.cards||[];index=Math.min(index,Math.max(0,cards.length-1));paint();}finally{busy=false;}}
export async function mount(){host?.remove();painted='';host=document.createElement('div');host.id='bonus-fab-root';document.body.append(host);const thisHost=host;
 const resize=()=>{if(thisHost.isConnected)paint();};window.addEventListener('resize',resize);
 const timer=setInterval(()=>{if(!document.hidden)reload().catch(()=>{});},30000);
 ctx.onRouteChange(()=>{clearInterval(timer);window.removeEventListener('resize',resize);thisHost.remove();document.body.classList.remove('has-bonus');});
 try{await reload();}catch{/* Campaign availability must never prevent playing. */}
}
function details(c){const {esc,glyph,openSheet,closeSheet,pending,toast,copy}=ctx;const approved=c.status==='approved',pendingReview=c.status==='pending',link=url(c.download_url);
 openSheet({title:'Download Bonus',cls:'bonus-sheet',body:`<div class="bn-detail">
  <section class="bn-hero"><span class="bn-logo">${logo(c)}</span><div class="bn-identity"><h3>${esc(c.title)}</h3><div class="bn-head-meta"><div class="bn-reward">${reward(c)}</div><span class="bn-status ${esc(c.status)}">${esc(statusText(c.status))}</span></div></div></section>
  ${c.description?`<p class="bn-description">${esc(c.description)}</p>`:''}
  ${approved?`<section class="bn-approved">${glyph('check')}<h3>You did it!</h3><p>Your proof was approved. Your reward is already in your balance.</p><small>This card will leave your home screen when you close these details.</small></section>`:`<section class="bn-section"><h4>How to complete it</h4>${link?`<a class="btn btn-primary btn-md btn-block" href="${esc(link)}" target="_blank" rel="noopener noreferrer">${glyph('arrow')}Download</a>`:''}${c.promo_code?`<div class="bn-code"><span>INVITE CODE<b>${esc(c.promo_code)}</b></span><button class="sx-mini" id="bn-copy">Copy</button></div>`:''}<div class="bn-instructions">${esc(c.instructions||'Follow the instructions, capture your completed task and submit proof below.')}</div></section>
  ${c.example_media||c.example_desc?`<details class="bn-section bn-example"><summary>View example proof ${glyph('chevron','xs')}</summary>${c.example_title?`<h4>${esc(c.example_title)}</h4>`:''}${c.example_desc?`<p>${esc(c.example_desc)}</p>`:''}${asset(c.example_media)?c.example_media_type==='video'?`<video controls playsinline preload="metadata" src="${esc(asset(c.example_media))}"></video>`:`<img src="${esc(asset(c.example_media))}" alt="Example proof" loading="lazy">`:''}</details>`:''}
  <section class="bn-section"><h4>Your proof</h4>${pendingReview?`<div class="bn-review">${glyph('clock')}<b>Submitted for review</b><p>We’ll notify you as soon as your proof is reviewed.</p></div>`:`${c.status==='declined'?`<div class="sx-warn bad">${glyph('info')}<span>${esc(c.note||'Please submit a clearer proof.')}</span></div>`:''}<label class="bn-upload" id="bn-drop">${glyph('arrow','bn-up-arrow')}<b id="bn-file-name">Choose your proof</b><small>Image up to 10 MB · video up to 25 MB</small><input id="bn-file" type="file" accept="image/png,image/jpeg,image/webp,video/mp4,video/webm,video/quicktime" hidden></label><div id="bn-preview"></div>`}<p id="bn-error" role="alert" class="bn-error"></p></section>`}
  ${(c.cards||[]).length?`<div class="bn-extras">${c.cards.map((x,i)=>`<button class="bn-extra" data-bn-card="${i}">${asset(x.face)?`<img src="${esc(asset(x.face))}" alt="">`:glyph('info')}<b>${esc(x.title||'More details')}</b>${glyph('chevron','xs')}</button>`).join('')}</div>`:''}
 </div>`,foot:approved?'<button class="btn btn-primary btn-md btn-block" id="bn-done">Done</button>':pendingReview?'<button class="btn btn-soft btn-md btn-block" id="bn-refresh">Check status</button>':'<button class="btn btn-primary btn-md btn-block" id="bn-submit" disabled>Submit proof</button>'});
 bindImages(document.querySelector('#sheet'));
 document.querySelector('#bn-copy')?.addEventListener('click',()=>copy(c.promo_code));
 const dialog=document.querySelector('#sheet');
 if(approved){const ack=async()=>{try{await ctx.api('campaign.ack',{id:c.id});await reload();}catch{toast('Approval is saved. Open this card again to dismiss it.');}};dialog.addEventListener('close',ack,{once:true});document.querySelector('#bn-done').onclick=closeSheet;}
 document.querySelector('#bn-refresh')?.addEventListener('click',e=>pending(e.currentTarget,async()=>{await reload();details(cards.find(x=>x.id===c.id)||c);await ctx.refresh();}));
 let file=null,previewUrl='';const picker=document.querySelector('#bn-file'),submit=document.querySelector('#bn-submit'),error=document.querySelector('#bn-error');
 const release=()=>{if(previewUrl)URL.revokeObjectURL(previewUrl);};dialog.addEventListener('close',release,{once:true});
 if(picker)picker.onchange=()=>{release();file=picker.files[0]||null;submit.disabled=true;error.textContent='';if(!file)return;const video=file.type.startsWith('video/');if(file.size>(video?25:10)*1048576){error.textContent=video?'Recording must be under 25 MB.':'Screenshot must be under 10 MB.';return;}document.querySelector('#bn-file-name').textContent=file.name;previewUrl=URL.createObjectURL(file);document.querySelector('#bn-preview').innerHTML=video?`<video controls playsinline src="${previewUrl}"></video>`:`<img src="${previewUrl}" alt="Your selected proof">`;submit.disabled=false;};
 if(submit)submit.onclick=e=>pending(e.currentTarget,async()=>{if(!file)return;try{await ctx.uploadBonus(c.id,file);await reload();details(cards.find(x=>x.id===c.id)||{...c,status:'pending'});toast('Proof submitted for review');}catch(ex){error.textContent=ex.message;}});
 document.querySelectorAll('[data-bn-card]').forEach(b=>b.onclick=()=>{const x=c.cards[Number(b.dataset.bnCard)],destination=url(x.button_url);if(x.mode==='link'&&destination){window.open(destination,'_blank','noopener');return;}openSheet({title:x.title||'Bonus information',cls:'bonus-sheet',body:`<div class="bn-section"><p class="bn-instructions">${esc(x.text||'')}</p>${asset(x.media)?x.media_type==='video'?`<video controls playsinline src="${esc(asset(x.media))}"></video>`:`<img class="bn-media" src="${esc(asset(x.media))}" alt="">`:''}${destination?`<a class="btn btn-primary btn-md btn-block" href="${esc(destination)}" target="_blank" rel="noopener noreferrer">${esc(x.button_label||'Open')}</a>`:''}</div>`,foot:'<button class="btn btn-soft btn-md btn-block" id="bn-back">Back to bonus</button>'});document.querySelector('#bn-back').onclick=()=>details(c);});
}

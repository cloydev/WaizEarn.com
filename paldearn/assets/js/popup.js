// Render the same percentage-positioned composition authored in Waiz Popup Studio.
export function renderPopup(container,items,onCard,desktop=false){
 const canvas=document.createElement('div');canvas.className='announcement-canvas'+(desktop?' is-desktop':'');container.append(canvas);
 const clamp=(x,lo,hi)=>Math.max(lo,Math.min(hi,Number(x)||0));
 const color=(x,fallback)=>/^#[a-f\d]{3,8}$/i.test(String(x))?x:fallback;
 // Uploads are saved site-root relative (/uploads/…); a copy served from a sub-folder (local /waiz/) needs that folder in front.
 const base=location.pathname.split('/paldearn/')[0];
 const safeUrl=x=>{try{let s=String(x);if(base&&s.startsWith('/uploads/'))s=base+s;const u=new URL(s,location.href);return ['https:','http:'].includes(u.protocol)?u.href:'';}catch{return '';}};
 function media(item,parent){const src=safeUrl(item.src);if(!src)return;const el=document.createElement(item.mediaKind==='video'||item.type==='video'?'video':'img');el.src=src;el.style.cssText=`width:100%;height:100%;object-fit:${item.fit==='contain'?'contain':'cover'};border-radius:${clamp(item.radius,0,50)}px`;if(el.tagName==='IMG'){el.alt=item.alt||'';el.loading='lazy';el.onerror=()=>el.remove();}else{el.playsInline=true;el.controls=true;el.muted=Boolean(item.muted);el.preload='metadata';el.loop=Boolean(item.loop);}parent.append(el);}
 for(const item of items.slice(0,60)){const node=document.createElement(item.type==='button'?'a':item.type==='card'?'button':'div');node.className='announcement-element';node.style.cssText=`left:${clamp(item.x,0,98)}%;top:${clamp(item.y,0,98)}%;width:${clamp(item.w,2,100)}%;height:${clamp(item.h,2,100)}%;z-index:${clamp(item.z,1,999)};border-radius:${clamp(item.radius,0,50)}px;background:${color(item.bg,'transparent')};color:${color(item.color,'#23283e')};font-weight:${[400,600,700,800].includes(Number(item.weight))?item.weight:600};text-align:${['left','center','right'].includes(item.align)?item.align:'left'};font-size:${clamp(item.fontPct||4.5,1,30)/100*canvas.clientWidth}px`;
  if(item.type==='text'){node.textContent=item.text||'';node.style.whiteSpace='pre-wrap';}
  else if(item.type==='image'||item.type==='video')media(item,node);
  else if(item.type==='button'){const url=safeUrl(item.href);if(!url)continue;node.href=url;node.textContent=item.text||'Open';node.rel='noopener noreferrer';node.style.display='flex';node.style.alignItems='center';node.style.justifyContent='center';}
  else if(item.type==='card'){node.type='button';node.textContent=item.title||'Read more';node.onclick=()=>onCard(item,media);}
  else continue;canvas.append(node);
 }
 return canvas;
}

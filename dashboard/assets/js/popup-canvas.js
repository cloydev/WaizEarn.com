(() => {
  'use strict';
  /* Popup Studio (dashboard › Announcements › Popup canvas).
     2026-11-26: premium buttons (style gallery, effects, 3D depth, second colour), every layer's own entrance animation,
     and the popup's settings in the inspector's Popup tab — look, entrance/exit animation, modal effect, burst on open,
     backdrop, close button and timing. Preview plays the real popup (shared/popup-studio.js), the same renderer the
     three apps use. Earlier designs keep working: missing settings read as the defaults. */
  const boot = window.POPUP_CANVAS;
  if (!boot) return;
  window.popupStudioDispose?.();
  const lifetime = new AbortController();
  const WP = window.WaizPopup || null;
  const $ = id => document.getElementById(id);
  const clone = value => JSON.parse(JSON.stringify(value));
  const uid = () => `el_${Date.now()}_${Math.random().toString(36).slice(2,10)}`;
  const esc = value => { const n = document.createElement('div'); n.textContent = String(value ?? ''); return n.innerHTML.replace(/"/g, '&quot;'); };
  const clamp = (value,min,max) => Math.max(min,Math.min(max,value));
  const round = value => Math.round(value*100)/100;
  const names = {waizearn:'Learnify',hearnify:'Hearnify',paldearn:'Pald Earn'};
  const types = {text:'Text',image:'Image',video:'Video',button:'Button',card:'Card'};
  const FX_DEFAULT = {in:'zoom',out:'fade',speed:.45,effect:'none',accent:'#7c8cff',burst:'none',bg:'#0b1322',bg2:'',radius:18,backdrop:'blur',close:'round',closePos:'right',closeDelay:0,delay:.6};
  const fxOf = raw => WP ? WP.fx(raw) : Object.assign({}, FX_DEFAULT, raw || {});
  // Labels for every option the renderer knows (shared/popup-studio.js › lists).
  const L = {
    anim:{none:'None',fade:'Fade',up:'Slide up',down:'Slide down',left:'From left',right:'From right',zoom:'Zoom',pop:'Pop',flip:'Flip',blur:'Blur in'},
    in:{none:'None',fade:'Fade',zoom:'Zoom',pop:'Pop',up:'Slide up',down:'Drop down',left:'From left',right:'From right',flip:'Flip',rotate:'Rotate',bounce:'Bounce',blur:'Blur in'},
    out:{none:'None',fade:'Fade',zoom:'Zoom out',down:'Slide down',up:'Slide up',left:'To left',right:'To right',flip:'Flip',rotate:'Rotate',blur:'Blur out'},
    effect:{none:'None',glow:'Glow',border:'Light border',shine:'Shine',float:'Float',sparkles:'Sparkles',aurora:'Aurora',tilt:'3D tilt'},
    burst:{none:'None',confetti:'Confetti',stars:'Stars',hearts:'Hearts'},
    backdrop:{blur:'Blur',dark:'Dark',light:'Light'},
    close:{round:'Round',soft:'Glass',minimal:'Minimal',label:'"Close" pill'},
    buttonStyle:{solid:'Solid',gradient:'Gradient',glass:'Glass',outline:'Outline',neon:'Neon','3d':'3D'},
    buttonEffect:{none:'None',shine:'Shine',pulse:'Pulse',glow:'Glow',bounce:'Bounce',shake:'Shake',float:'Float',ring:'Ring'},
  };
  const apps = {}, journals = {};
  const state = {app:'waizearn',device:'mobile',selected:null,snap:true,upload:null,saving:false,tab:'layer'};
  const canvas = $('popupDesignCanvas'), props = $('canvasProperties'), file = $('canvasFile');
  let activePointer = null, suppressClick = false, frame = null, nudge = null, previewCtl = null;

  function bounds(el) {
    el.w = round(clamp(Number(el.w)||30,2,100));
    el.h = round(clamp(Number(el.h)||15,2,100));
    el.x = round(clamp(Number(el.x)||0,0,100-el.w));
    el.y = round(clamp(Number(el.y)||0,0,100-el.h));
    return el;
  }
  function normalize(items) {
    return (Array.isArray(items)?items:[]).filter(el=>types[el.type]).slice(0,60)
      .sort((a,b)=>(a.z||1)-(b.z||1)).map((el,i)=>bounds({...el,_id:uid(),z:i+1}));
  }
  for (const key of Object.keys(names)) {
    const app = clone(boot.apps?.[key]||{available:false});
    app.layout_mobile = normalize(app.layout_mobile);
    app.layout_desktop = normalize(app.layout_desktop);
    app.fx = fxOf(app.fx);
    apps[key] = app;
    journals[key] = {history:[],future:[],saved:signature(app)};
  }
  const current = () => apps[state.app];
  const layout = (app=state.app,device=state.device) => apps[app][`layout_${device}`];
  const selected = () => layout().find(el=>el._id===state.selected);
  function signature(app) { return JSON.stringify([!!app.enabled,app.title||'',app.layout_mobile,app.layout_desktop,app.fx||{}]); }
  const dirty = app => signature(apps[app])!==journals[app].saved;
  function status(message) {
    if(state.disposed)return;
    const changed = dirty(state.app);
    $('canvasStatus').textContent = message || (current().available===false?'Database unavailable':changed?'Unsaved changes':'Saved');
    document.querySelector('.canvas-save-state').classList.toggle('dirty',changed);
  }
  function remember(app=state.app) {
    const journal = journals[app];
    journal.history.push({data:clone(apps[app]),device:state.device,selected:state.app===app?state.selected:null});
    if (journal.history.length>60) journal.history.shift();
    journal.future = [];
    nudge = null;
  }
  function mark() { status(); paintActions(); }
  function paintActions() {
    if(state.disposed)return;
    const el = selected(), ordered = layout().slice().sort((a,b)=>a.z-b.z), index = ordered.indexOf(el);
    $('canvasUndo').disabled = !journals[state.app].history.length;
    $('canvasRedo').disabled = !journals[state.app].future.length;
    for (const id of ['canvasDuplicate','canvasDelete']) $(id).disabled = !el;
    $('canvasLayerDown').disabled = !el||index<=0;
    $('canvasLayerUp').disabled = !el||index===ordered.length-1;
    $('canvasClear').disabled = !layout().length;
    $('canvasCopyLayout').disabled = !layout().length;
    $('canvasPlay').disabled = !layout().length;
    $('canvasSave').disabled = state.saving||current().available===false;
    document.querySelectorAll('[data-align]').forEach(b=>b.disabled=!el);
  }
  function paintControls() {
    if(state.disposed)return;
    document.querySelectorAll('[data-canvas-app]').forEach(b=>{
      const on = b.dataset.canvasApp===state.app;
      b.classList.toggle('active',on);b.setAttribute('aria-selected',String(on));
      b.title = names[b.dataset.canvasApp]+(dirty(b.dataset.canvasApp)?' · unsaved changes':'');
      b.classList.toggle('has-changes',dirty(b.dataset.canvasApp));
    });
    document.querySelectorAll('[data-canvas-device]').forEach(b=>{const on=b.dataset.canvasDevice===state.device;b.classList.toggle('active',on);b.setAttribute('aria-pressed',String(on));});
    $('canvasEnabled').checked = !!current().enabled;
    $('canvasTitle').value = current().title||'';
    canvas.className = `popup-design-canvas ${state.device}`;
    $('canvasDimensions').textContent = state.device==='mobile'?'Mobile · 9:16':'Desktop · 16:9';
    $('canvasScreenName').textContent = `${names[state.app]} · ${state.device==='mobile'?'Mobile':'Desktop'}`;
    paintLook();
    paintActions();
    fitStage();
  }
  /** The canvas wears the popup's look: background (or gradient) and corner radius, as members will see it. */
  function paintLook() {
    const f = current().fx||FX_DEFAULT;
    canvas.style.background = f.bg2 ? `linear-gradient(150deg,${f.bg},${f.bg2})` : f.bg;
    canvas.style.borderRadius = Number(f.radius)+'px';
  }
  function fitStage() {
    const stage = canvas.parentElement, style = getComputedStyle(stage);
    const w = Math.max(60,stage.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight));
    const h = Math.max(60,stage.clientHeight-parseFloat(style.paddingTop)-parseFloat(style.paddingBottom));
    const ratio = state.device==='mobile'?9/16:16/9;
    canvas.style.width = Math.min(w,h*ratio,state.device==='mobile'?360:900)+'px';
    canvas.style.height = 'auto';
  }
  const stageObserver = new ResizeObserver(fitStage);
  stageObserver.observe(canvas.parentElement);
  function mediaUrl(src) {
    if (!src) return '';
    if (/^(https?:)?\/\//i.test(src)) return src;
    const base = String(boot.base||'').replace(/\/$/,'');
    return base&&src.startsWith(base+'/')?src:base+'/'+src.replace(/^\/+/, '');
  }
  /** A premium button, built by the same code as the apps (shared/popup-studio.js), sized in canvas units. */
  function buttonHtml(el) {
    if (!WP) return `<div class="design-button" style="background:${esc(el.bg||'#5d72f5')};color:${esc(el.color||'#fff')};border-radius:${Number(el.radius||0)}px;font-size:${Number(el.fontPct||4.5)}cqw">${esc(el.text||'')}</div>`;
    const box = document.createElement('div'), a = WP.button(box, el, canvas.clientWidth||330);
    a.style.fontSize = Number(el.fontPct||4.5)+'cqw'; a.removeAttribute('data-font-pct'); a.setAttribute('tabindex','-1'); a.setAttribute('aria-hidden','true');
    return box.innerHTML;
  }
  function inner(el,preview=false) {
    const src = esc(mediaUrl(el.src));
    if (el.type==='text') return `<div class="design-text" style="color:${esc(el.color||'#fff')};background:${esc(el.bg||'transparent')};font-size:${Number(el.fontPct||6)}cqw;font-weight:${Number(el.weight||600)};text-align:${esc(el.align||'left')};justify-content:${el.align==='center'?'center':el.align==='right'?'flex-end':'flex-start'}">${esc(el.text||'')}</div>`;
    if (el.type==='image') return `<img draggable="false" src="${src}" alt="" style="object-fit:${esc(el.fit||'cover')};border-radius:${Number(el.radius||0)}px">`;
    if (el.type==='video') return `<video src="${src}" playsinline preload="metadata" ${preview?`${el.controls?'controls':''} ${el.autoplay?'autoplay':''} ${el.loop?'loop':''} ${el.muted?'muted':''}`:'muted'} style="object-fit:${esc(el.fit||'cover')};border-radius:${Number(el.radius||0)}px"></video>`;
    if (el.type==='button') return buttonHtml(el);
    return `<div class="design-card" style="background:${esc(el.bg||'#111c2e')};color:${esc(el.color||'#fff')};border-radius:${Number(el.radius||0)}px"><span><b>${esc(el.title||'')}</b><small>Tap to open</small></span><em>›</em></div>`;
  }
  function geometry(node,el) {
    if (!node) return;
    for (const [prop,key] of [['left','x'],['top','y'],['width','w'],['height','h']]) node.style[prop]=el[key]+'%';
  }
  const nodeFor = el => el?canvas.querySelector(`[data-id="${el._id}"].design-element`):null;
  function paintCanvas() {
    canvas.replaceChildren();frame=null;
    if (!layout().length) canvas.innerHTML='<div class="canvas-empty-state"><b>Your next announcement starts here</b><span>Choose a template or add text, media, a button or a card.</span></div>';
    layout().slice().sort((a,b)=>a.z-b.z).forEach(el=>{
      const node=document.createElement('article');node.className='design-element'+(el.type==='button'?' is-button':'');node.dataset.id=el._id;
      geometry(node,el);node.style.zIndex=el.z;node.innerHTML=inner(el);
      node.addEventListener('pointerdown',startPointer);
      canvas.append(node);
    });
    paintSelection();
  }
  /** Replay the layers' entrance animations on the canvas (one layer, or all of them). */
  function play(only) {
    const list = layout().filter(el=>!only||el._id===only);
    let longest = 0;
    list.forEach(el=>{
      const node = nodeFor(el); if (!node) return;
      [...node.classList].filter(c=>c.startsWith('wpf-a-')).forEach(c=>node.classList.remove(c));
      node.style.animationDelay = '';
      if (!el.anim || el.anim==='none') return;
      void node.offsetWidth;
      const delay = only ? 0 : Number(el.delay||0);
      node.style.animationDelay = delay+'s'; node.classList.add('wpf-a-'+el.anim);
      longest = Math.max(longest, delay+.6);
    });
    clearTimeout(play.timer);
    play.timer = setTimeout(()=>canvas.querySelectorAll('.design-element').forEach(n=>{[...n.classList].filter(c=>c.startsWith('wpf-a-')).forEach(c=>n.classList.remove(c));n.style.animationDelay='';}), (longest+.2)*1000);
  }
  function paintSelection() {
    canvas.querySelectorAll('.design-element').forEach(node=>node.classList.toggle('selected',node.dataset.id===state.selected));
    frame?.remove();frame=null;
    const el=selected();
    if (!el) return;
    frame=document.createElement('div');frame.className='canvas-selection-frame';frame.dataset.id=el._id;
    geometry(frame,el);
    frame.innerHTML=['nw','n','ne','e','se','s','sw','w'].map(h=>`<i class="resize-handle" data-handle="${h}" aria-label="Resize ${h}"></i>`).join('');
    frame.addEventListener('pointerdown',startPointer);canvas.append(frame);
  }
  function select(id) {state.selected=id;if(id)state.tab='layer';nudge=null;paintSelection();paintInspector();paintLayers();paintActions();}
  canvas.addEventListener('click',e=>{if(suppressClick||e.target.closest('.design-element,.canvas-selection-frame'))return;select(null);});
  function syncGeometry(el) {
    geometry(nodeFor(el),el);geometry(frame,el);
    for (const key of ['x','y','w','h']) {const input=props.querySelector(`[data-prop="${key}"]`);if(input&&document.activeElement!==input)input.value=el[key];}
  }
  function guide(axis,at) {const node=document.createElement('i');node.className='canvas-guide '+axis;node.style[axis==='v'?'left':'top']=at+'%';canvas.append(node);}
  function clearGuides() {canvas.querySelectorAll('.canvas-guide').forEach(n=>n.remove());}
  function snap(value,size,axis,others,tolerance) {
    const lines=[0,50,100];
    others.forEach(el=>{const start=el[axis],length=el[axis==='x'?'w':'h'];lines.push(start,start+length/2,start+length);});
    let best=null;
    for (const line of lines) for (const offset of [0,size/2,size]) {
      const next=line-offset,distance=Math.abs(next-value);
      if(next>=0&&next+size<=100&&distance<=tolerance&&(!best||distance<best.distance))best={value:next,line,distance};
    }
    return best;
  }
  function resize(start,dx,dy,handle,ratioLock) {
    const west=handle.includes('w'),east=handle.includes('e'),north=handle.includes('n'),south=handle.includes('s');
    const right=start.x+start.w,bottom=start.y+start.h;
    let w=west?clamp(start.w-dx,2,right):east?clamp(start.w+dx,2,100-start.x):start.w;
    let h=north?clamp(start.h-dy,2,bottom):south?clamp(start.h+dy,2,100-start.y):start.h;
    if(ratioLock&&(west||east)&&(north||south)) {
      // Scale both axes, anchoring the opposite corner even at the canvas edge.
      let scale=Math.abs(w/start.w-1)>=Math.abs(h/start.h-1)?w/start.w:h/start.h;
      const minScale=Math.max(2/start.w,2/start.h);
      const maxScale=Math.min((west?right:100-start.x)/start.w,(north?bottom:100-start.y)/start.h);
      scale=clamp(scale,minScale,maxScale);w=start.w*scale;h=start.h*scale;
    }
    return {x:round(west?right-w:start.x),y:round(north?bottom-h:start.y),w:round(w),h:round(h)};
  }
  function startPointer(event) {
    if(activePointer||!event.isPrimary||(event.pointerType==='mouse'&&event.button!==0))return;
    const el=layout().find(item=>item._id===event.currentTarget.dataset.id);if(!el)return;
    event.preventDefault();event.stopPropagation();select(el._id);canvas.focus({preventScroll:true});
    const box=canvas.getBoundingClientRect(), start={x:el.x,y:el.y,w:el.w,h:el.h}, sx=event.clientX,sy=event.clientY;
    const handle=event.target.closest('[data-handle]')?.dataset.handle||'';
    const others=layout().filter(item=>item!==el),app=state.app,oldFuture=clone(journals[app].future);
    let changed=false,raf=0,last=null;
    canvas.classList.add('is-dragging');
    const draw=()=>{
      raf=0;if(!last)return;const e=last;
      let dx=(e.clientX-sx)/box.width*100,dy=(e.clientY-sy)/box.height*100;
      if(!changed&&Math.hypot(e.clientX-sx,e.clientY-sy)<3)return;
      if(!changed){remember();changed=true;}
      clearGuides();
      if(handle)Object.assign(el,resize(start,dx,dy,handle,e.shiftKey));
      else {
        const axis=e.shiftKey?(Math.abs(dx)>=Math.abs(dy)?'x':'y'):'';
        if(axis==='x')dy=0;if(axis==='y')dx=0;
        let x=clamp(start.x+dx,0,100-el.w),y=clamp(start.y+dy,0,100-el.h);
        if(state.snap&&!e.altKey) {
          const a=axis==='y'?null:snap(x,el.w,'x',others,5/box.width*100);
          const b=axis==='x'?null:snap(y,el.h,'y',others,5/box.height*100);
          if(a){x=a.value;guide('v',a.line);}if(b){y=b.value;guide('h',b.line);}
        }
        el.x=round(x);el.y=round(y);
      }
      syncGeometry(el);mark();
    };
    const move=e=>{if(e.pointerId!==event.pointerId)return;last=e;if(!raf)raf=requestAnimationFrame(draw);};
    const finish=(e,cancel=false)=>{
      if(e?.pointerId!==undefined&&e.pointerId!==event.pointerId)return;
      if(raf){cancelAnimationFrame(raf);raf=0;if(!cancel)draw();}
      window.removeEventListener('pointermove',move,true);window.removeEventListener('pointerup',up,true);window.removeEventListener('pointercancel',cancelled,true);window.removeEventListener('blur',up);
      try{canvas.releasePointerCapture(event.pointerId);}catch(_){}
      activePointer=null;clearGuides();canvas.classList.remove('is-dragging');
      // Pointer capture retargets a click to the canvas; preserve the selection.
      suppressClick=true;setTimeout(()=>suppressClick=false,0);
      if(cancel&&changed){Object.assign(el,start);journals[app].history.pop();journals[app].future=oldFuture;}
      if(changed)paintAll();
    };
    const up=e=>finish(e),cancelled=e=>finish(e,true);
    activePointer={cancel:()=>finish(null,true)};
    try{canvas.setPointerCapture(event.pointerId);}catch(_){}
    window.addEventListener('pointermove',move,true);window.addEventListener('pointerup',up,true);window.addEventListener('pointercancel',cancelled,true);window.addEventListener('blur',up);
  }
  function field(label,key,value,type='text',extra='') {return `<label>${label}<input data-prop="${key}" type="${type}" value="${esc(value)}" ${extra}></label>`;}
  function color(value,fallback='#111827') {return /^#[a-f0-9]{6}$/i.test(value||'')?value:fallback;}
  function videoFields(el) {
    return ['controls','autoplay','loop','muted'].map(k=>`<label class="property-check"><input data-prop="${k}" type="checkbox" ${(el[k]??(el.type==='card'&&['controls','autoplay'].includes(k)?1:0))?'checked':''}>${{controls:'Player controls',autoplay:'Autoplay',loop:'Loop',muted:'Start muted'}[k]}</label>`).join('');
  }
  const options = (map,val) => Object.entries(map).map(([v,l])=>`<option value="${esc(v)}" ${String(val)===v?'selected':''}>${esc(l)}</option>`).join('');
  const section = (title,body,hint='') => `<section class="ps-sec"><h4>${esc(title)}${hint?`<small>${esc(hint)}</small>`:''}</h4>${body}</section>`;
  /** The button style gallery: each tile is a real mini button of that style in this button's colours. */
  function styleGallery(el) {
    return `<div class="ps-tiles" role="radiogroup" aria-label="Button style">${Object.entries(L.buttonStyle).map(([v,l])=>{
      const box=document.createElement('div');
      if (WP) { const a=WP.button(box,{...el,style:v,effect:'none',text:l,fontPct:4},150); a.style.fontSize='11px'; a.setAttribute('tabindex','-1'); }
      return `<button type="button" class="ps-tile${(el.style||'solid')===v?' on':''}" data-set="style" data-value="${esc(v)}" role="radio" aria-checked="${(el.style||'solid')===v}" title="${esc(l)}"><span class="ps-mini">${box.innerHTML||esc(l)}</span></button>`;
    }).join('')}</div>`;
  }
  const chips = (key,map,val) => `<div class="ps-chips" role="radiogroup">${Object.entries(map).map(([v,l])=>`<button type="button" class="ps-chip${String(val)===v?' on':''}" data-set="${key}" data-value="${esc(v)}" role="radio" aria-checked="${String(val)===v}">${esc(l)}</button>`).join('')}</div>`;
  function animFields(el) {
    return section('Entrance', `<div class="property-grid"><label>Animation<select data-prop="anim">${options(L.anim,el.anim||'none')}</select></label>${field('Delay (seconds)','delay',el.delay??0,'number','min="0" max="5" step=".1"')}</div><button type="button" class="ps-mini-btn" data-play-one ${!el.anim||el.anim==='none'?'disabled':''}>▶ Play this layer</button>`, 'after the popup opens');
  }
  function paintTabs() {
    document.querySelectorAll('[data-insp-tab]').forEach(b=>{const on=b.dataset.inspTab===state.tab;b.classList.toggle('on',on);b.setAttribute('aria-selected',String(on));});
    document.querySelector('.canvas-inspector').classList.toggle('is-popup',state.tab==='popup');
  }
  function paintInspector() {
    paintTabs();
    if (state.tab==='popup') { paintPopupPanel(); return; }
    const el=selected();$('inspectorKicker').textContent='LAYER';$('inspectorTitle').textContent=el?types[el.type]:'Select an element';
    if(!el){props.innerHTML='<div class="canvas-empty-inspector"><span>＋</span><p>Select a layer or add an element to adjust its content, position and size.</p><button type="button" class="ps-mini-btn" data-open-popup>✦ Popup look &amp; effects</button></div>';props.querySelector('[data-open-popup]').onclick=()=>{state.tab='popup';paintInspector();};return;}
    let html='';
    if(el.type==='text')html+=section('Content',`<div class="property-grid"><label>Text<textarea data-prop="text" maxlength="600">${esc(el.text)}</textarea></label>${field('Text color','color',color(el.color,'#ffffff'),'color')}${field('Background','bg',color(el.bg),'color')}<label class="property-check"><input data-prop="transparent" type="checkbox" ${!el.bg?'checked':''}> Transparent background</label>${field('Font size (% of canvas)','fontPct',el.fontPct,'number','min="1" max="30" step=".5"')}<label>Text alignment<select data-prop="align">${['left','center','right'].map(a=>`<option value="${a}" ${el.align===a?'selected':''}>${a}</option>`).join('')}</select></label><label>Font weight<select data-prop="weight">${[[400,'Regular'],[600,'Medium'],[700,'Bold'],[800,'Heavy']].map(([w,n])=>`<option value="${w}" ${Number(el.weight)===w?'selected':''}>${n}</option>`).join('')}</select></label></div>`);
    else if(el.type==='button'){
      html+=section('Content',`<div class="property-grid">${field('Button label','text',el.text,'text','maxlength="80"')}${field('Destination link','href',el.href,'url','placeholder="https://t.me/… (empty = closes the popup)"')}</div>`);
      html+=section('Style',styleGallery(el)+`<div class="property-grid">${field('Color','bg',color(el.bg,'#5d72f5'),'color')}${(el.style||'solid')==='gradient'?field('Second color','bg2',color(el.bg2,'#22d3ee'),'color'):''}${field('Text color','color',color(el.color,'#ffffff'),'color')}${field('Corner radius','radius',el.radius,'number','min="0" max="50"')}${field('Font size (% of canvas)','fontPct',el.fontPct,'number','min="1" max="20" step=".5"')}${(el.style||'solid')==='3d'?`<label class="ps-range">3D depth <b>${Number(el.depth??6)} px</b><input data-prop="depth" type="range" min="0" max="14" step="1" value="${Number(el.depth??6)}"></label>`:''}</div>`, 'premium designs');
      html+=section('Effect',chips('effect',L.buttonEffect,el.effect||'none'),'loops while the popup is open');
    }
    else if(el.type==='card')html+=section('Content',`<div class="property-grid">${field('Card title','title',el.title,'text','maxlength="120"')}<label>Description<textarea data-prop="desc" maxlength="2000">${esc(el.desc||'')}</textarea></label>${field('Background','bg',color(el.bg),'color')}${field('Text color','color',color(el.color,'#ffffff'),'color')}${field('Corner radius','radius',el.radius,'number','min="0" max="50"')}<div class="property-media"><span>Card media</span><div><button data-replace-media>${el.src?'Replace':'Add image or video'}</button>${el.src?'<button data-remove-media>Remove</button>':''}</div></div>${el.mediaKind==='video'?videoFields(el):''}</div>`);
    else html+=section('Media',`<div class="property-grid"><label>Media fit<select data-prop="fit">${['cover','contain'].map(f=>`<option ${el.fit===f?'selected':''}>${f}</option>`).join('')}</select></label>${field('Corner radius','radius',el.radius,'number','min="0" max="50"')}<div class="property-media"><button data-replace-media>Replace ${types[el.type].toLowerCase()}</button></div>${el.type==='video'?videoFields(el):''}</div>`);
    if(el.type==='video'||el.mediaKind==='video') html+='<div class="property-media"><button type="button" data-video-preset>Autoplay · loop · sound</button><small>Sound starts automatically when allowed. Otherwise the app shows Enable sound.</small></div>';
    html+=animFields(el);
    html+=section('Position','<div class="position-grid">' +['x','y','w','h'].map(k=>field({x:'X (%)',y:'Y (%)',w:'Width (%)',h:'Height (%)'}[k],k,el[k],'number',`min="${['w','h'].includes(k)?2:0}" max="100" step=".1"`)).join('')+'</div>');
    props.innerHTML=html;
    props.querySelectorAll('[data-prop]').forEach(input=>{
      let recorded=false;input.onfocus=()=>recorded=false;
      const commit=final=>{
        if(selected()!==el)return;
        const key=input.dataset.prop;
        if(input.type==='number'&&input.value==='')return;
        let value=input.type==='checkbox'?(input.checked?1:0):input.type==='number'||input.type==='range'||key==='weight'?Number(input.value):input.value;
        if(input.type==='number'||input.type==='range') {
          if(!Number.isFinite(value))return;
          value=round(clamp(value,Number(input.min||0),Number(input.max||100)));
          if(key==='x')value=Math.min(value,100-el.w);if(key==='y')value=Math.min(value,100-el.h);
          if(key==='w')value=Math.min(value,100-el.x);if(key==='h')value=Math.min(value,100-el.y);
        }
        const prop=key==='transparent'?'bg':key;
        if(key==='transparent')value=input.checked?'':props.querySelector('[data-prop="bg"]').value;
        if(el[prop]!==value) {
          if(!recorded){remember();recorded=true;}
          el[prop]=value;
          const node=nodeFor(el);
          if(['x','y','w','h'].includes(prop))syncGeometry(el);
          else if(node)node.innerHTML=inner(el);
          paintLayers();mark();
          if(prop==='bg') {const check=props.querySelector('[data-prop="transparent"]');if(check)check.checked=!el.bg;}
          if(prop==='depth'){const b=input.closest('.ps-range')?.querySelector('b');if(b)b.textContent=value+' px';}
          if(prop==='anim'){const p=props.querySelector('[data-play-one]');if(p)p.disabled=value==='none';if(final&&value!=='none')play(el._id);}
        }
        if(final&&input.type==='number')input.value=value;
      };
      input.oninput=()=>commit(false);input.onchange=()=>commit(true);
    });
    props.querySelectorAll('[data-set]').forEach(b=>b.onclick=()=>{
      const key=b.dataset.set,value=b.dataset.value;if(selected()!==el||el[key]===value)return;
      remember();el[key]=value;
      if(key==='style'&&value==='gradient'&&!el.bg2)el.bg2='#22d3ee';
      if(key==='style'&&value==='3d'&&el.depth==null)el.depth=6;
      const node=nodeFor(el);if(node)node.innerHTML=inner(el);
      paintInspector();paintLayers();mark();
    });
    props.querySelector('[data-play-one]')?.addEventListener('click',()=>play(el._id));
    props.querySelector('[data-replace-media]')?.addEventListener('click',()=>pickMedia(1,el._id));
    props.querySelector('[data-video-preset]')?.addEventListener('click',()=>{remember();Object.assign(el,{autoplay:1,loop:1,muted:0,controls:1});paintAll();});
    props.querySelector('[data-remove-media]')?.addEventListener('click',()=>{remember();el.src='';el.mediaKind='';paintAll();});
  }
  /** The Popup tab: one set of settings for both screens of this app. */
  function paintPopupPanel() {
    const f=current().fx;$('inspectorKicker').textContent='POPUP';$('inspectorTitle').textContent=`${names[state.app]} popup`;
    const fxField=(label,key,value,type,extra='')=>`<label>${label}<input data-fx="${key}" type="${type}" value="${esc(value)}" ${extra}></label>`;
    let html='';
    html+=section('Look',`<div class="property-grid">${fxField('Background','bg',color(f.bg,'#0b1322'),'color')}<label class="property-check"><input data-fx-toggle="bg2" type="checkbox" ${f.bg2?'checked':''}> Gradient</label>${f.bg2?fxField('Gradient color','bg2',color(f.bg2,'#1e1b4b'),'color'):''}<label class="ps-range">Corner radius <b>${Number(f.radius)} px</b><input data-fx="radius" type="range" min="0" max="40" step="1" value="${Number(f.radius)}"></label></div>`);
    html+=section('Open & close',`<div class="property-grid"><label>Entrance<select data-fx="in">${options(L.in,f.in)}</select></label><label>Exit (×)<select data-fx="out">${options(L.out,f.out)}</select></label><label class="ps-range">Speed <b>${Number(f.speed).toFixed(2)} s</b><input data-fx="speed" type="range" min=".2" max="1.6" step=".05" value="${Number(f.speed)}"></label></div><button type="button" class="ps-mini-btn" data-fx-preview>▶ Play the popup</button>`,'plays in every app');
    html+=section('Modal effect',chips('effect',L.effect,f.effect)+`<div class="property-grid">${fxField('Effect color','accent',color(f.accent,'#7c8cff'),'color')}</div>`,'loops while open');
    html+=section('Burst on open',chips('burst',L.burst,f.burst));
    html+=section('Backdrop',chips('backdrop',L.backdrop,f.backdrop));
    html+=section('Close button',chips('close',L.close,f.close)+chips('closePos',{right:'Right',left:'Left'},f.closePos)+`<label class="ps-range">Can close after <b>${Number(f.closeDelay)} s</b><input data-fx="closeDelay" type="range" min="0" max="10" step="1" value="${Number(f.closeDelay)}"></label>`,'0 s = right away');
    html+=section('Timing',`<label class="ps-range">Opens after the loading screen + <b>${Number(f.delay).toFixed(1)} s</b><input data-fx="delay" type="range" min="0" max="10" step=".1" value="${Number(f.delay)}"></label><small class="ps-note">The popup waits until the app has finished loading and the Join screen is closed, so members never see it on top of the loading screen.</small>`);
    props.innerHTML=html;
    const set=(key,value,repaint)=>{const fx=current().fx;if(fx[key]===value)return;if(!props._recorded){remember();props._recorded=true;}fx[key]=value;current().fx=fxOf(fx);paintLook();mark();if(repaint)paintInspector();};
    props._recorded=false;
    props.querySelectorAll('[data-fx]').forEach(input=>{
      input.onfocus=()=>props._recorded=false;
      const commit=final=>{
        const key=input.dataset.fx;let value=input.type==='range'?Number(input.value):input.value;
        if(input.type==='range'){const b=input.closest('.ps-range')?.querySelector('b');if(b)b.textContent=key==='speed'?value.toFixed(2)+' s':key==='delay'?value.toFixed(1)+' s':key==='radius'?value+' px':value+' s';}
        set(key,value,false);if(final)props._recorded=false;
      };
      input.oninput=()=>commit(false);input.onchange=()=>commit(true);
    });
    props.querySelectorAll('[data-fx-toggle]').forEach(input=>input.onchange=()=>{props._recorded=false;set('bg2',input.checked?(current().fx.bg2||'#1e1b4b'):'',true);props._recorded=false;});
    props.querySelectorAll('[data-set]').forEach(b=>b.onclick=()=>{props._recorded=false;set(b.dataset.set,b.dataset.value,true);props._recorded=false;});
    props.querySelector('[data-fx-preview]').onclick=openPreview;
  }
  function paintLayers() {
    $('canvasLayerCount').textContent=layout().length;
    const list=$('canvasLayerList');
    list.innerHTML=layout().slice().sort((a,b)=>b.z-a.z).map(el=>`<button class="${el._id===state.selected?'active':''}" data-layer-id="${el._id}" aria-pressed="${el._id===state.selected}" title="Select or drag to reorder"><span>${types[el.type][0]}</span><b>${esc(el.text||el.title||types[el.type])}</b><small>${el.anim&&el.anim!=='none'?'✦ ':''}${el.z}</small></button>`).join('')||'<div class="empty-cell">No layers yet</div>';
    list.querySelectorAll('[data-layer-id]').forEach(row=>{
      row.onclick=()=>{if(!suppressClick)select(row.dataset.layerId);};row.onpointerdown=startLayerDrag;
    });
  }
  function startLayerDrag(event) {
    if(activePointer||!event.isPrimary||(event.pointerType==='mouse'&&event.button!==0))return;
    const row=event.currentTarget,list=row.parentElement,y=event.clientY,original=[...list.children].map(n=>n.dataset.layerId);
    let moved=false;
    const move=e=>{
      if(e.pointerId!==event.pointerId||Math.abs(e.clientY-y)<5&&!moved)return;
      e.preventDefault();moved=true;row.classList.add('dragging');
      const before=[...list.children].find(n=>n!==row&&e.clientY<n.getBoundingClientRect().top+n.getBoundingClientRect().height/2);
      list.insertBefore(row,before||null);
    };
    const finish=(e,cancel=false)=>{
      if(e?.pointerId!==undefined&&e.pointerId!==event.pointerId)return;
      window.removeEventListener('pointermove',move,true);window.removeEventListener('pointerup',up,true);window.removeEventListener('pointercancel',abort,true);window.removeEventListener('blur',up);activePointer=null;
      if(!moved)return;
      const ids=[...list.children].map(n=>n.dataset.layerId);
      if(moved&&!cancel&&JSON.stringify(ids)!==JSON.stringify(original)) {
        remember();ids.reverse().forEach((id,i)=>layout().find(el=>el._id===id).z=i+1);state.selected=row.dataset.layerId;
      }
      if(moved){suppressClick=true;setTimeout(()=>suppressClick=false,0);}paintAll();
    };
    const up=e=>finish(e),abort=e=>finish(e,true);activePointer={cancel:()=>finish(null,true)};
    window.addEventListener('pointermove',move,true);window.addEventListener('pointerup',up,true);window.addEventListener('pointercancel',abort,true);window.addEventListener('blur',up);
  }
  function paintAll() {if(state.disposed)return;paintControls();paintCanvas();paintInspector();paintLayers();status();}
  function add(el,app=state.app,device=state.device) {
    if(layout(app,device).length>=60){WaizUX.notify('This screen supports up to 60 elements.','warn');return;}
    remember(app);el=bounds({...el,_id:uid(),z:layout(app,device).length+1});layout(app,device).push(el);
    if(app===state.app&&device===state.device){state.selected=el._id;state.tab='layer';}paintAll();
  }
  function remove() {
    const el=selected();if(!el)return;remember();layout().splice(layout().indexOf(el),1);
    layout().slice().sort((a,b)=>a.z-b.z).forEach((item,i)=>item.z=i+1);state.selected=null;paintAll();
  }
  function undo(redo=false) {
    activePointer?.cancel();
    const journal=journals[state.app],source=redo?journal.future:journal.history,target=redo?journal.history:journal.future,snap=source.pop();if(!snap)return;
    target.push({data:clone(current()),device:state.device,selected:state.selected});
    apps[state.app]=clone(snap.data);state.device=snap.device;state.selected=snap.selected;nudge=null;paintAll();
  }
  function duplicate() {const el=selected();if(el)add({...clone(el),x:Math.min(100-el.w,el.x+3),y:Math.min(100-el.h,el.y+3)});}
  function layerMove(direction) {
    const el=selected();if(!el)return;const ordered=layout().slice().sort((a,b)=>a.z-b.z),i=ordered.indexOf(el),j=i+direction;
    if(j<0||j>=ordered.length)return;remember();[ordered[i],ordered[j]]=[ordered[j],ordered[i]];ordered.forEach((item,k)=>item.z=k+1);paintAll();
  }
  document.querySelectorAll('[data-align]').forEach(button=>button.onclick=()=>{
    const el=selected();if(!el)return;remember();
    const key=button.dataset.align;
    if(key==='left')el.x=0;if(key==='center')el.x=round((100-el.w)/2);if(key==='right')el.x=round(100-el.w);
    if(key==='top')el.y=0;if(key==='middle')el.y=round((100-el.h)/2);if(key==='bottom')el.y=round(100-el.h);
    syncGeometry(el);mark();
  });
  document.querySelectorAll('[data-insp-tab]').forEach(b=>b.onclick=()=>{state.tab=b.dataset.inspTab;paintInspector();});
  $('canvasPopupFx').onclick=()=>{state.tab='popup';paintInspector();document.querySelector('.canvas-inspector')?.scrollIntoView({block:'nearest',behavior:'smooth'});};
  $('canvasPlay').onclick=()=>play();
  $('canvasUndo').onclick=()=>undo();$('canvasRedo').onclick=()=>undo(true);$('canvasDelete').onclick=remove;$('canvasDuplicate').onclick=duplicate;
  $('canvasLayerUp').onclick=()=>layerMove(1);$('canvasLayerDown').onclick=()=>layerMove(-1);
  document.querySelectorAll('[data-canvas-app]').forEach(button=>button.onclick=()=>{activePointer?.cancel();state.app=button.dataset.canvasApp;state.selected=null;nudge=null;paintAll();});
  document.querySelectorAll('[data-canvas-device]').forEach(button=>button.onclick=()=>{activePointer?.cancel();state.device=button.dataset.canvasDevice;state.selected=null;nudge=null;paintAll();});
  $('canvasSnap').onchange=e=>state.snap=e.target.checked;
  $('canvasEnabled').onchange=e=>{remember();current().enabled=e.target.checked;mark();};
  let titleVisit=false;$('canvasTitle').onfocus=()=>titleVisit=false;
  $('canvasTitle').oninput=e=>{if(!titleVisit){remember();titleVisit=true;}current().title=e.target.value;mark();};
  function pickMedia(count,target=null) {
    state.upload={app:state.app,device:state.device,target,count};
    file.multiple=count>1;file.accept=target&&selected()?.type==='image'?'image/*':target&&selected()?.type==='video'?'video/*':'image/*,video/*';file.click();
  }
  document.querySelectorAll('[data-add-element]').forEach(button=>button.onclick=()=>{
    const type=button.dataset.addElement;
    if(type==='media'){pickMedia(1);return;}
    const defaults={text:{type,x:10,y:10,w:80,h:12,text:'Your announcement',fontPct:6,color:'#ffffff',bg:'',align:'center',weight:800,anim:'up',delay:0},button:{type,x:20,y:72,w:60,h:9,text:'Open app',href:'',bg:'#5d72f5',bg2:'#22d3ee',color:'#ffffff',radius:12,fontPct:4.5,style:'gradient',effect:'shine',depth:6,anim:'pop',delay:.2},card:{type,x:10,y:35,w:80,h:24,title:'Featured update',desc:'Tap to view details',src:'',mediaKind:'',bg:'#111c2e',color:'#ffffff',radius:14,anim:'up',delay:.1}};
    add(defaults[type]);
  });
  document.querySelectorAll('[data-add-collage]').forEach(button=>button.onclick=()=>pickMedia(Number(button.dataset.addCollage)));
  file.onchange=async()=>{
    const context=state.upload,files=[...file.files].slice(0,context?.count||1);file.value='';if(!files.length||!context)return;
    status('Uploading media…');
    try {
      const uploaded=[];
      for(const chosen of files) {
        const body=new FormData();body.set('action','upload');body.set('csrf_token',boot.csrf);body.set('file',chosen);
        const response=await fetch('api/popup-canvas.php',{method:'POST',body,headers:{Accept:'application/json'}}),result=await response.json();
        if(!response.ok||!result.success)throw new Error(result.message||'Upload failed.');uploaded.push(result);
      }
      const {app,device,target}=context,items=layout(app,device);
      if(target) {
        const el=items.find(el=>el._id===target);if(!el)throw new Error('The target element was removed. Add the media again.');
        remember(app);el.src=uploaded[0].url;
        if(el.type==='card')el.mediaKind=uploaded[0].kind==='video'?'video':'image';else el.type=uploaded[0].kind==='video'?'video':'image';
        if(uploaded[0].kind==='video')Object.assign(el,{autoplay:1,loop:1,muted:0,controls:1});
      } else {
        if(items.length+uploaded.length>60)throw new Error('This screen supports up to 60 elements.');
        remember(app);const count=uploaded.length,cols=count===1?1:2,rows=Math.ceil(count/cols),gap=3,w=(90-gap*(cols-1))/cols,h=count===1?42:(64-gap*(rows-1))/rows;
        uploaded.forEach((item,i)=>items.push({_id:uid(),type:item.kind==='video'?'video':'image',src:item.url,x:5+(i%cols)*(w+gap),y:18+Math.floor(i/cols)*(h+gap),w,h,z:items.length+1,fit:'cover',radius:12,autoplay:1,loop:1,muted:0,controls:1,anim:'zoom',delay:round(i*.08)}));
        if(app===state.app&&device===state.device){state.selected=items.at(-1)._id;state.tab='layer';}
      }
      paintAll();WaizUX.notify(`Media added to ${names[app]} · ${device}`,'success');
    } catch(error) {WaizUX.fail(error,'Upload failed');status();}
  };
  /** Layout templates. The premium ones also set the popup's look and effects (both screens; Undo restores them). */
  function templateElements(name){
    const desktop=state.device==='desktop', wide=desktop?72:84, left=desktop?14:8;
    const templates={
      spotlight:[{type:'text',x:left,y:desktop?15:12,w:wide,h:14,text:'Welcome back',fontPct:desktop?5:7,color:'#ffffff',bg:'',align:'center',weight:800,anim:'down',delay:0},{type:'card',x:left,y:desktop?34:31,w:wide,h:desktop?30:27,title:'What’s new',desc:'A clear, focused update for your community.',src:'',mediaKind:'',bg:'#111c2e',color:'#ffffff',radius:16,anim:'up',delay:.15},{type:'button',x:desktop?31:20,y:desktop?72:70,w:desktop?38:60,h:10,text:'Explore now',href:'',bg:'#5d72f5',color:'#ffffff',radius:14,fontPct:4.5,style:'solid',effect:'none',anim:'pop',delay:.3}],
      update:[{type:'text',x:left,y:12,w:wide,h:12,text:'New in the app',fontPct:desktop?4.5:6.5,color:'#53d5ff',bg:'',align:'left',weight:800,anim:'left',delay:0},{type:'text',x:left,y:27,w:wide,h:20,text:'A faster, better experience is ready.',fontPct:desktop?5:7,color:'#ffffff',bg:'',align:'left',weight:800,anim:'left',delay:.12},{type:'button',x:left,y:64,w:desktop?34:52,h:10,text:'See the update',href:'',bg:'#2fd08b',color:'#07111e',radius:12,fontPct:4.5,style:'solid',effect:'none',anim:'up',delay:.25}],
      promo:[{type:'card',x:left,y:desktop?12:10,w:wide,h:desktop?58:52,title:'Featured campaign',desc:'Add your campaign image, offer and call to action.',src:'',mediaKind:'',bg:'#15233a',color:'#ffffff',radius:18,anim:'zoom',delay:0},{type:'text',x:left,y:desktop?73:66,w:wide,h:9,text:'Limited-time highlight',fontPct:desktop?3.5:5,color:'#f0b837',bg:'',align:'center',weight:800,anim:'fade',delay:.2},{type:'button',x:desktop?31:20,y:84,w:desktop?38:60,h:9,text:'Join now',href:'',bg:'#f0b837',color:'#101522',radius:14,fontPct:4.5,style:'solid',effect:'pulse',anim:'pop',delay:.3}],
      neon:[{type:'text',x:left,y:desktop?14:12,w:wide,h:10,text:'TONIGHT ONLY',fontPct:desktop?3.2:4.6,color:'#22d3ee',bg:'',align:'center',weight:800,anim:'fade',delay:0},{type:'text',x:left,y:desktop?27:23,w:wide,h:desktop?24:20,text:'Double rewards\nare live',fontPct:desktop?5.5:8,color:'#ffffff',bg:'',align:'center',weight:800,anim:'zoom',delay:.12},{type:'text',x:left,y:desktop?54:47,w:wide,h:10,text:'Play now and climb the board before midnight.',fontPct:desktop?2.6:4,color:'#c7d2fe',bg:'',align:'center',weight:600,anim:'up',delay:.25},{type:'button',x:desktop?30:16,y:desktop?72:68,w:desktop?40:68,h:desktop?13:10,text:'⚡ Play now',href:'',bg:'#a855f7',color:'#ffffff',radius:999,fontPct:desktop?3.2:5,style:'neon',effect:'glow',anim:'pop',delay:.4}],
      reward:[{type:'text',x:left,y:desktop?12:10,w:wide,h:12,text:'🎁 Your reward is ready',fontPct:desktop?4.4:6.6,color:'#ffffff',bg:'',align:'center',weight:800,anim:'down',delay:0},{type:'card',x:left,y:desktop?30:27,w:wide,h:desktop?30:28,title:'Weekly bonus',desc:'Finish this week’s tasks to unlock your bonus.',src:'',mediaKind:'',bg:'#1f1442',color:'#ffffff',radius:18,anim:'zoom',delay:.15},{type:'button',x:desktop?30:14,y:desktop?70:66,w:desktop?40:72,h:desktop?14:11,text:'Claim now',href:'',bg:'#f59e0b',color:'#2a1600',radius:16,fontPct:desktop?3.4:5.2,style:'3d',effect:'bounce',depth:7,anim:'pop',delay:.35}],
      glass:[{type:'text',x:left,y:desktop?16:13,w:wide,h:12,text:'Something new is here',fontPct:desktop?4.6:6.8,color:'#ffffff',bg:'',align:'center',weight:800,anim:'blur',delay:0},{type:'text',x:left,y:desktop?32:28,w:wide,h:14,text:'A cleaner home, faster rewards and a brand-new look.',fontPct:desktop?2.8:4.4,color:'#e2e8f0',bg:'',align:'center',weight:600,anim:'up',delay:.15},{type:'button',x:desktop?30:16,y:desktop?66:62,w:desktop?40:68,h:desktop?13:10,text:'See what’s new',href:'',bg:'#ffffff',color:'#ffffff',radius:14,fontPct:desktop?3.2:4.8,style:'glass',effect:'shine',anim:'up',delay:.3}],
    };
    return clone(templates[name]||[]).map((el,index)=>({...el,_id:`el_${Date.now()}_${index}`,z:index+1}));
  }
  const TEMPLATE_FX={neon:{bg:'#0b0620',bg2:'#1b0b3a',effect:'border',accent:'#a855f7',in:'blur',out:'zoom',burst:'stars',backdrop:'dark'},
    reward:{bg:'#2b1055',bg2:'#7f1d1d',effect:'sparkles',accent:'#fbbf24',in:'bounce',out:'fade',burst:'confetti',backdrop:'blur'},
    glass:{bg:'#0f766e',bg2:'#1e3a8a',effect:'aurora',accent:'#22d3ee',in:'up',out:'down',burst:'none',backdrop:'blur'}};
  $('canvasTemplate').onchange=async event=>{
    const name=event.target.value,app=state.app,device=state.device;event.target.value='';if(!name)return;
    const items=templateElements(name).map(bounds);
    if(layout(app,device).length&&!await WaizUX.confirm({tone:'warn',title:'Replace this screen with a template?',message:TEMPLATE_FX[name]?'The premium template also sets the popup look and effects. Undo can restore your current design.':'Undo can restore your current design.',confirmText:'Use template'}))return;
    remember(app);apps[app][`layout_${device}`]=items;if(TEMPLATE_FX[name])apps[app].fx=fxOf({...apps[app].fx,...TEMPLATE_FX[name]});state.selected=null;paintAll();setTimeout(()=>play(),60);
  };
  $('canvasCopyLayout').onclick=async()=>{
    const app=state.app,device=state.device,target=device==='mobile'?'desktop':'mobile',items=clone(layout());if(!items.length)return;
    if(layout(app,target).length&&!await WaizUX.confirm({tone:'warn',title:`Replace the ${target} layout?`,message:'You can undo this change.',confirmText:'Copy screen'}))return;
    remember(app);apps[app][`layout_${target}`]=items.map(el=>({...el,_id:uid()}));paintAll();WaizUX.notify(`Copied to ${target}. Review text size and spacing before saving.`,'success');
  };
  $('canvasClear').onclick=async()=>{
    const app=state.app,device=state.device;if(!layout(app,device).length)return;
    if(!await WaizUX.confirm({tone:'danger',title:`Clear the ${device} screen?`,message:'Undo can bring these elements back.',confirmText:'Clear screen'}))return;
    remember(app);apps[app][`layout_${device}`]=[];state.selected=null;paintAll();
  };
  /** Preview = the real popup, by the renderer the apps use, on this screen size. */
  function openPreview() {
    if(!layout().length){WaizUX.notify('Add an element to preview this screen.','warn');return;}
    if(!WP){WaizUX.notify('The popup renderer did not load. Reload the page.','warn');return;}
    previewCtl?.close();
    const strip=items=>items.map(({_id,...el})=>el);
    const data={version:'preview',title:current().title||'Preview',fx:current().fx,base:boot.base||'',
      mobile:state.device==='mobile'?strip(layout()):strip(layout(state.app,'mobile')),desktop:state.device==='desktop'?strip(layout()):strip(layout(state.app,'desktop'))};
    previewCtl=WP.show(data,{preview:true,device:state.device,onLink:href=>WaizUX.notify(`Destination: ${href}`,'info'),onClose:()=>{previewCtl=null;$('canvasPreview').focus({preventScroll:true});}});
  }
  $('canvasPreview').onclick=openPreview;
  $('canvasSave').onclick=async event=>{
    if(state.saving)return;
    const app=state.app,payload=clone(current()),savedSignature=signature(payload);
    if(payload.enabled&&!payload.layout_mobile.length&&!payload.layout_desktop.length){WaizUX.notify('Add an element before enabling the popup.','warn');return;}
    state.saving=true;paintActions();status('Saving…');
    const body=new URLSearchParams({action:'save',csrf_token:boot.csrf,app,enabled:payload.enabled?'1':'0',title:payload.title||'',layout_mobile:JSON.stringify(payload.layout_mobile),layout_desktop:JSON.stringify(payload.layout_desktop),fx:JSON.stringify(payload.fx||{})});
    try {
      const outcome=await WaizUX.run({trigger:event.currentTarget,label:'Saving',done:`${names[app]} popup saved`,fail:'Could not save the canvas',working:`${names[app]} · mobile and desktop layouts`,task:()=>WaizUX.request('api/popup-canvas.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8',Accept:'application/json'},body})});
      if(outcome.ok){journals[app].saved=savedSignature;apps[app].updated_at=outcome.result.updated_at;status();}
      else if(app===state.app)status('Save failed');
    } finally {state.saving=false;paintActions();paintControls();}
  };
  document.addEventListener('keydown',event=>{
    if(document.querySelector('dialog.wpf[open]'))return;   // the preview handles its own keys
    if(event.key==='Escape'){activePointer?.cancel();select(null);return;}
    const editable=document.activeElement?.matches('input,textarea,select,[contenteditable="true"]');
    if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='s'){event.preventDefault();if(!$('canvasSave').disabled)$('canvasSave').click();return;}
    if(editable)return;
    if((event.ctrlKey||event.metaKey)&&['z','y'].includes(event.key.toLowerCase())){event.preventDefault();undo(event.shiftKey||event.key.toLowerCase()==='y');return;}
    if(activePointer)return;
    if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='d'){event.preventDefault();duplicate();return;}
    const el=selected();if(!el)return;
    if(event.key==='Delete'||event.key==='Backspace'){event.preventDefault();remove();return;}
    if(!['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(event.key))return;
    event.preventDefault();
    const box=canvas.getBoundingClientRect(),step=(event.shiftKey?10:1)*100/(event.key.includes('Left')||event.key.includes('Right')?box.width:box.height);
    const key=event.key.includes('Left')||event.key.includes('Right')?'x':'y',size=key==='x'?'w':'h';
    const next=round(clamp(el[key]+(event.key==='ArrowLeft'||event.key==='ArrowUp'?-step:step),0,100-el[size]));if(next===el[key])return;
    const now=Date.now();if(!nudge||nudge.id!==el._id||now-nudge.time>600)remember();nudge={id:el._id,time:now};el[key]=next;syncGeometry(el);mark();
  },{signal:lifetime.signal});
  window.addEventListener('beforeunload',event=>{if(Object.keys(apps).some(dirty)){event.preventDefault();event.returnValue='';}},{signal:lifetime.signal});
  window.popupStudioBeforeLeave=async()=>!Object.keys(apps).some(dirty)||!!await WaizUX.confirm({tone:'warn',title:'Leave your unsaved popup designs?',message:'Save each app to keep your changes. Leaving will discard the unsaved edits.',confirmText:'Discard edits',cancelText:'Keep editing'});
  window.popupStudioDispose=()=>{activePointer?.cancel();previewCtl?.close();state.disposed=true;lifetime.abort();stageObserver.disconnect();clearTimeout(play.timer);delete window.popupStudioBeforeLeave;delete window.popupStudioDispose;delete window.__canvasModel;};
  window.__canvasModel=()=>({app:state.app,device:state.device,selected:state.selected,tab:state.tab,layout:clone(layout()),fx:clone(current().fx),dirty:dirty(state.app),apps:clone(apps)});
  paintAll();
})();

// Obsidian Mining (2026-11-12): PaldEarn's 5-minute mining page. Everything that pays is decided on the server
// (ObsidianService): each session's reserved reward and its weighted per-second schedule, the ×5 boost, XP and every
// balance. This page shows what is real — the balance, what the current run has earned so far, the earning pace and
// the timers. It never shows a forecast amount, a session count or a rate badge; the terms live in "How it works".
// Layout follows the owner's concept board (READY · BOOST ACTIVE · PREPARE BOOST). Effects use the operator's
// obsedian / obsedian-boosted art (one silhouette, so the boosted cyan veins can grow out of the core): a shimmer
// masked to the shard, vein twinkles, orbit rings whose tracers pass behind and in front of it, a reflected pool, at
// most 12 particles and a ~650 ms ignition when a boost starts. Reduced motion keeps everything still.
let ctx,st=null,skew=0,timer=0,raf=0,lastTick=0,shown=0,lastAvail=null,wasRunning=null,seenAt=0,coolEnd=0,ending=0,inflight=null,convAsset='points',sig='',mode='',W=null,needTime=false,taskWaitSeq=0;
export function init(c){ctx=c;}

// ---------------------------------------------------------------- numbers
const U=10n**7n;
const big=v=>{if(typeof v==='bigint')return v;try{return BigInt(String(v??0).trim().split('.')[0]||'0');}catch{return 0n;}};
const DOT=(1.5).toLocaleString().charAt(1)||'.';
/** OBS units (1 OBS = 10,000,000) → "12.4000". Always floors: a shown amount is never more than the real one. */
function obs(units,dp=4){let v=big(units);const neg=v<0n;if(neg)v=-v;const whole=v/U,frac=(v%U)/10n**BigInt(7-dp);return (neg?'−':'')+new Intl.NumberFormat().format(whole)+(dp?DOT+String(frac).padStart(dp,'0'):'');}
/** "12.5" → 125000n for dp=4 (null when it is not a plain amount with at most dp decimals). */
function parseDec(s,dp){s=String(s||'').trim().replace(/\s/g,'');if(!s.includes('.')&&s.split(',').length===2&&s.split(',')[1].length<=dp)s=s.replace(',','.');s=s.replace(/,/g,'');if(!/^\d*(\.\d*)?$/.test(s)||s===''||s==='.')return null;const [w,f='']=s.split('.');if(f.length>dp)return null;return BigInt(w||'0')*10n**BigInt(dp)+BigInt((f+'0'.repeat(dp)).slice(0,dp)||'0');}
/** 1234567n, dp 4 → "123.4567" (plain, for an input field: no grouping, always a dot). */
const plain=(v,dp)=>{const s=String(big(v)).padStart(dp+1,'0');return dp?(s.slice(0,-dp)+'.'+s.slice(-dp)).replace(/\.?0+$/,''):s;};
const clock=ms=>{const s=Math.max(0,Math.ceil(ms/1000)),h=Math.floor(s/3600),m=Math.floor(s%3600/60),x=s%60;return (h?h+':'+String(m).padStart(2,'0'):String(m).padStart(2,'0'))+':'+String(x).padStart(2,'0');};
const hm=ms=>{const m=Math.max(1,Math.ceil(ms/60000)),h=Math.floor(m/60);return h?`${h}h ${String(m%60).padStart(2,'0')}m`:`${m}m`;};
const usdt=micro=>(Number(micro||0)/1e6).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:4})+' USDT';
const now=()=>Date.now()+skew;
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
const reduced=()=>document.documentElement.classList.contains('reduce-motion')||matchMedia('(prefers-reduced-motion: reduce)').matches;
const strip=m=>String(m||'').replace(/^[A-Z_]{4,}:\s*/,'');
const codeOf=e=>(String(e?.message||'').match(/^([A-Z_]{4,}):/)||[])[1]||'';
const absUrl=src=>src?new URL(src,document.baseURI).href:'';
const when=v=>{const ms=typeof v==='number'?v:Date.parse(String(v||'').replace(' ','T')+'Z');return Number.isFinite(ms)?new Date(ms).toLocaleString([], {month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'}):'';};
/** Local-currency estimate of OBS units (1 unit = 1 nano-USD): "≈ ₱7.19 PHP". */
const fx=units=>{const S=ctx.state(),c=S?.fx?.usable?S.fx.currency:'USD';return '≈ '+ctx.money(Number(big(units)))+' '+c;};
/** Text-node update: no childList mutation, so the shell's number fitter is not woken ten times a second. */
function set(id,v){const el=typeof id==='string'?document.getElementById(id):id;if(!el)return;const f=el.firstChild;if(f&&f.nodeType===3&&!f.nextSibling){if(f.data!==v)f.data=v;}else if(el.textContent!==v)el.textContent=v;}
const boostOn=()=>!!st?.boost?.active&&st.boost.active.ends_ms>now();

// ---------------------------------------------------------------- art
const src=boost=>ctx.artSrc(boost?'obsedian-boosted':'obsedian')||`images/icons/${boost?'obsedian-boosted':'obsedian'}.webp`;
/** Small gem for sheets and rows (glow behind, art on top). */
const gemArt=(boost,size)=>`<span class="om-gm${boost?' b':''}" style="--s:${size}px" aria-hidden="true"><i></i><img src="${ctx.esc(src(boost))}" alt="" width="${size}" height="${size}" decoding="async" draggable="false"></span>`;
const USDT_IC='<svg class="om-usdt" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="#26A17B"/><path fill="#fff" d="M6.6 6.8h10.8v2.5h-4v1.5c2.6.2 4.6.8 4.6 1.6s-2 1.4-4.6 1.6v4.2h-2.8V14c-2.6-.2-4.6-.8-4.6-1.6s2-1.4 4.6-1.6V9.3h-4zm5.4 6.6c2.2 0 4-.4 4.4-.9-.4-.5-1.8-.8-3.6-.9v1.1h-1.6v-1.1c-1.8.1-3.2.4-3.6.9.4.5 2.2.9 4.4.9z"/></svg>';
// The TON network mark (2026-11-13): shown with USDT so players pick the right network at a glance.
const TON_IC='<svg class="om-ton" viewBox="0 0 56 56" aria-hidden="true"><circle cx="28" cy="28" r="28" fill="#0098EA"/><path fill="#fff" d="M37.56 15.63H18.43c-3.52 0-5.75 3.8-3.98 6.87l11.8 20.45c.77 1.34 2.7 1.34 3.47 0l11.8-20.45c1.77-3.06-.46-6.87-3.97-6.87ZM26.25 36.8l-2.57-4.97-6.2-11.09c-.41-.71.1-1.62.95-1.62h7.82v17.68Zm12.27-16.06-6.2 11.1-2.57 4.96V19.12h7.82c.85 0 1.36.91.95 1.62Z"/></svg>';
/** How to redeem on TON (2026-11-13): four steps, where to get a wallet, and the two mistakes that lose money. */
function redeemGuide(){
 const {openSheet,t,glyph}=ctx;
 const step=(n,title,text)=>`<li class="om-rg-step"><i>${n}</i><span><b>${title}</b><small>${text}</small></span></li>`;
 const app=(name,tag,text,url,best)=>`<button type="button" class="om-rg-app${best?' best':''}" data-rg-url="${url}"><span class="om-rg-logo" aria-hidden="true">${name.slice(0,1)}</span><span><b>${name}${best?`<em>${t('om_rg_best')}</em>`:''}</b><small>${tag} · ${text}</small></span>${glyph('chevron','xs')}</button>`;
 openSheet({title:t('om_rg_title'),cls:'om-sheet',body:`<div class="om-sh om-rg">
  <div class="om-rg-hero"><span class="om-usdt-ton big">${USDT_IC}${TON_IC}</span><span><b>${t('om_rg_hero')}</b><small>${t('om_rg_hero_sub')}</small></span></div>
  <ol class="om-rg-steps">${step(1,t('om_rg_s1'),t('om_rg_s1d'))}${step(2,t('om_rg_s2'),t('om_rg_s2d'))}${step(3,t('om_rg_s3'),t('om_rg_s3d'))}${step(4,t('om_rg_s4'),t('om_rg_s4d'))}</ol>
  <h4 class="om-h4">${t('om_rg_where')}</h4>
  <div class="om-rg-apps">${app('Tonkeeper',t('om_rg_own_keys'),t('om_rg_tonkeeper'),'https://tonkeeper.com/',true)}${app('Telegram Wallet',t('om_rg_easiest'),t('om_rg_tgwallet'),'https://t.me/wallet',false)}${app('MyTonWallet',t('om_rg_own_keys'),t('om_rg_mytonwallet'),'https://mytonwallet.io/',false)}</div>
  <div class="om-rg-ex"><b>${t('om_rg_ex_title')}</b><small>Binance · OKX · Bybit · Bitget</small><p>${TON_IC}<span>${t('om_rg_ex_text')}</span></p></div>
  <ul class="om-rg-safe"><li>${glyph('shield','xs')}<span>${t('om_rg_safe1')}</span></li><li>${glyph('info','xs')}<span>${t('om_rg_safe2')}</span></li></ul>
 </div>`});
 document.querySelectorAll('[data-rg-url]').forEach(b=>b.onclick=()=>{const u=b.dataset.rgUrl,tg=window.Telegram?.WebApp;
  if(tg?.initData&&u.startsWith('https://t.me/')&&tg.openTelegramLink)tg.openTelegramLink(u);else if(tg?.initData&&tg.openLink)tg.openLink(u);else window.open(u,'_blank','noopener');});
}
// Bright vein junctions shared by both artworks (percent of the 1:1 art box), where the twinkles sit.
const JUNCTIONS=[[70,17],[63,32],[37,37],[56,57],[63,66],[44,91],[41,61]];
// Orbit rings around the shard: each is drawn twice — a back copy under the gem and a front copy clipped to the near
// half above it — so a tracer passes behind the crystal and comes back in front. The third ring is the boost's.
const RINGS=[{rx:140,ry:34,rot:-14,dur:14},{rx:120,ry:50,rot:-34,dur:17},{rx:148,ry:62,rot:6,dur:7}];
function orbits(layer){
 const front=layer==='front';
 return `<svg class="om-orb ${layer}" viewBox="0 0 300 300" aria-hidden="true" focusable="false">${front?`<defs>${RINGS.map((r,i)=>`<clipPath id="om-near${i}" clipPathUnits="userSpaceOnUse"><rect x="-20" y="150" width="340" height="170"/></clipPath>`).join('')}</defs>`:''}
  ${RINGS.map((r,i)=>`<g class="om-rg g${i+1}" transform="rotate(${r.rot} 150 150)"${front?` clip-path="url(#om-near${i})"`:''}><ellipse class="om-rl" cx="150" cy="150" rx="${r.rx}" ry="${r.ry}" pathLength="100"/><ellipse class="om-tr tail" cx="150" cy="150" rx="${r.rx}" ry="${r.ry}" pathLength="100" style="--dur:${r.dur}s"/><ellipse class="om-tr head" cx="150" cy="150" rx="${r.rx}" ry="${r.ry}" pathLength="100" style="--dur:${r.dur}s"/></g>`).join('')}</svg>`;
}

// ---------------------------------------------------------------- page
export async function mining(){
 const {page,t}=ctx;
 stop();st=null;sig='';mode='';shown=0;lastAvail=null;wasRunning=null;coolEnd=0;
 page({title:t('om_title'),help:()=>help(),body:`<div class="om" id="om"><div class="om-sk"><div class="sx-sk" style="height:72px;border-radius:20px"></div><div class="sx-sk om-sk-stage"></div><div class="sx-sk" style="height:44px;width:150px;margin:0 auto;border-radius:999px"></div><div class="sx-sk" style="height:56px;border-radius:999px"></div><div class="sx-sk" style="height:52px;border-radius:999px"></div></div></div>`});
 document.body.classList.add('om-route');head();
 ctx.onRouteChange(()=>{stop();document.body.classList.remove('om-route');removeEventListener('resize',fit);if(fitWatch){fitWatch.disconnect();fitWatch=null;}});
 document.addEventListener('visibilitychange',onVis);addEventListener('resize',fit);
 await load();
}
/** One screen, no scrolling (owner, 2026-11-12): the page takes exactly the height left under the header and the
 *  crystal's stage absorbs the difference. Short screens drop the pace card first; below ~460 px it scrolls instead
 *  of cutting anything off. */
function fit(){
 const om=document.getElementById('om');if(!om)return;
 const shell=om.closest('.shell'),pb=shell?parseFloat(getComputedStyle(shell).paddingBottom)||0:0;
 const avail=Math.floor(innerHeight-om.getBoundingClientRect().top-pb);
 const ok=avail>=460;om.classList.toggle('om-fit',ok);om.classList.toggle('om-short',ok&&avail<600);
 om.style.height=ok?avail+'px':'';
 // 2026-11-24 (owner: "Convert and Wallet are cut in half"): running mining adds rows (earned, score, pace, add time,
 // boost). Never clip them: hide the pace card first, and if it still does not fit let the page scroll normally.
 if(ok&&om.scrollHeight>om.clientHeight+1){om.classList.add('om-short');if(om.scrollHeight>om.clientHeight+1){om.classList.remove('om-fit','om-short');om.style.height='';}}
}
/** Re-fit whenever the panel's content changes size (mining starts or ends, a boost row appears). */
let fitWatch=null;
function watchFit(){
 const panel=document.getElementById('om-panel');if(!panel||typeof ResizeObserver!=='function')return;
 if(fitWatch)fitWatch.disconnect();
 let queued=0;fitWatch=new ResizeObserver(()=>{if(!queued)queued=requestAnimationFrame(()=>{queued=0;fit();});});fitWatch.observe(panel);
}
/** Header: Back · title · History + How it works (no logo or profile on this page). */
function head(){
 const h=document.querySelector('.phead');if(!h)return;h.classList.add('om-head');
 const box=document.createElement('span');box.className='om-head-acts';
 box.innerHTML=`<button class="icon-btn" id="om-hist" type="button" aria-label="${ctx.esc(ctx.t('om_history'))}">${ctx.glyph('history')}</button>`;
 const help=h.querySelector('#page-help');if(help){help.replaceWith(box);box.append(help);}else h.lastElementChild?.replaceWith(box);
 box.querySelector('#om-hist').onclick=()=>receipts();
}
function stop(){clearTimeout(timer);timer=0;if(raf)cancelAnimationFrame(raf);raf=0;document.removeEventListener('visibilitychange',onVis);}
function onVis(){if(document.visibilityState==='visible'&&document.getElementById('om'))load(true);}
/** One state request at a time; fresh=true waits for a request already in flight and asks again. */
function load(fresh=false){
 if(inflight)return fresh?inflight.then(()=>load(false)):inflight;
 inflight=(async()=>{
  const t0=Date.now();let s;
  try{s=await ctx.api('obs.state');}catch(e){if(!st){const h=document.getElementById('om');if(h)ctx.loadError(h,e,()=>load(true));}return;}
  skew=Number(s.now_ms)-Math.round((t0+Date.now())/2);
  if(!document.getElementById('om'))return;
  const prev=st;st=s;
  if(!document.getElementById('om-stage')){build();requestAnimationFrame(fit);watchFit();}
  update(prev);
 })().finally(()=>{inflight=null;schedule();});
 return inflight;
}
function schedule(){
 clearTimeout(timer);if(!document.getElementById('om'))return;
 const busy=st?.mining?.running||!!document.querySelector('dialog.om-sheet[open]');
 timer=setTimeout(()=>{if(document.visibilityState==='visible')load();else schedule();},busy?5000:15000);
 if(!raf)raf=requestAnimationFrame(tick);
}

function build(){
 const {t,esc,artSrc}=ctx,host=document.getElementById('om');if(!host)return;
 const glow=artSrc('obsedian-glow'),glowB=artSrc('obsedian-boosted-glow');
 host.style.setProperty('--om-mask',`url("${absUrl(src(false))}")`);
 host.innerHTML=`
 <section class="om-bal" aria-label="${esc(t('om_bal_label'))}">
  <span class="om-bal-ic">${gemArt(false,40)}</span><i class="om-bal-div" aria-hidden="true"></i>
  <span class="om-bal-tt"><b class="om-bal-v"><span id="om-bal">0${DOT}0000</span><em>OBS</em></b><small id="om-bal-fx"></small></span>
 </section>
 <div class="om-status" id="om-status" role="status"></div>
 <div class="om-earned" id="om-earned-box" hidden><small>${t('om_earned')}</small><b><span id="om-earned">0${DOT}0000</span><em>OBS</em></b></div>
 <section class="om-stage" id="om-stage" aria-hidden="true">
  <i class="om-neb"></i><i class="om-stars"></i>
  <span class="om-pool"><i></i><i></i><i></i></span>
  ${orbits('back')}
  <div class="om-core"><div class="om-fl">
   <i class="om-aura a"${glow?` style="background-image:url('${esc(glow)}')"`:''}></i><i class="om-aura b"${glowB?` style="background-image:url('${esc(glowB)}')"`:''}></i>
   <img class="om-gem base" src="${esc(src(false))}" alt="" decoding="async" draggable="false">
   <img class="om-gem boost" src="${esc(src(true))}" alt="" decoding="async" draggable="false">
   <img class="om-gem veins" src="${esc(src(true))}" alt="" decoding="async" draggable="false">
   <i class="om-shine"></i>
   ${JUNCTIONS.map(([x,y],i)=>`<i class="om-tw" style="--x:${x}%;--y:${y}%;--i:${i}"></i>`).join('')}
  </div></div>
  ${orbits('front')}
  <i class="om-flash"></i><i class="om-ring"></i><i class="om-ring r2"></i>
  <div class="om-parts" id="om-parts">${'<i class="om-amb"></i>'.repeat(4)}</div>
 </section>
 <div class="om-panel" id="om-panel"></div>
 <div class="om-acts" id="om-acts"></div>`;
}

function update(prev){
 const root=document.getElementById('om');if(!root||!st)return;
 const m=st.mining,b=st.boost,boosted=!!b.active&&b.active.ends_ms>st.now_ms;
 root.classList.toggle('is-locked',!st.level_ok);
 root.classList.toggle('is-running',!!m.running);
 root.classList.toggle('is-boosted',boosted);
 // The interpolated "earned" restarts with every new run and never counts backwards inside one.
 if(!m.running||!prev?.mining?.running||big(m.earned)<big(prev.mining.earned))shown=0;
 set('om-bal',obs(st.balance.available));set('om-bal-fx',fx(st.balance.available));
 if(lastAvail!==null){const d=big(st.balance.available)-big(lastAvail);if(d>0n)gain(d);}lastAvail=st.balance.available;
 const eb=document.getElementById('om-earned-box');if(eb)eb.hidden=!m.running;
 if(wasRunning===null)seenAt=st.now_ms;else if(wasRunning&&!m.running)complete();
 wasRunning=!!m.running;
 coolEnd=m.cooldown_ms>0?now()+m.cooldown_ms:0;
 status();
 const md=m.running?'run:'+m.score_started_ms:'idle';if(md!==mode){mode=md;panel();}else if(m.running)pace();
 const s=JSON.stringify([st.level_ok,st.enabled,m.running,m.can_add,m.day_complete,coolEnd>0,m.funded,m.task_ready,m.ads_ready,!!st.quote,!!st.quote?.ready,st.quote?.ad_done,st.quote?.task_done,st.quote?.task_required,b.enabled,b.unlocked,boosted,b.remaining,b.ticket?.prepared,!!b.ticket?.ready,!!b.ticket]);
 if(s!==sig){sig=s;acts();}
 actSync();boostSync();
}
/** The line under the balance: "84 mining now" (a real count) · "Mining active · 04:12 left" · the ×5 countdown. */
function status(){
 const host=document.getElementById('om-status');if(!host||!st)return;
 const {t,glyph,n}=ctx,m=st.mining,b=st.boost,k=boostOn()?'b':m.running?'r':'i';
 if(host.dataset.k!==k){host.dataset.k=k;
  const activity=k==='b'?`<span class="om-badge"><i>${glyph('bolt')}</i><b id="om-badge-t">×${b.multiplier} · ${clock(b.active.ends_ms-now())}</b></span>`
   :k==='r'?`<span class="om-live run"><i aria-hidden="true"></i><span id="om-state-t"></span></span>`:'';
  host.innerHTML=`${activity}<span class="om-live"><i aria-hidden="true"></i><span id="om-live-t"></span></span>`;}
 set('om-live-t',t('om_now',{n:n(st.mining_now)}));
 document.getElementById('om-live-t')?.closest('.om-live')?.classList.toggle('empty',Number(st.mining_now)<=0);
 if(k==='r')set('om-state-t',t('om_active_saved'));
}
/** The timer chip (a static 05:00 preview while idle, the authoritative time left while mining) and the pace card. */
function panel(){
 const host=document.getElementById('om-panel');if(!host)return;const {t,glyph,n}=ctx,m=st.mining;
 if(m.running){const target=Math.max(3000,Math.min(5000,Number(m.global_score_target)||5000));host.innerHTML=`<div class="om-chipbox"><span class="om-tchip run">${glyph('clock')}<b id="om-time">${clock(m.ends_ms-now())}</b><span>${t('om_left')}</span></span><div class="om-score-run" id="om-score-run" role="progressbar" aria-valuemin="1" aria-valuemax="${target}" aria-valuenow="1" aria-label="${t('om_global_score')}"><small>${t('om_global_score')}</small><b>+<span id="om-score-current">1</span><i> / <span id="om-score-target">${n(target)}</span></i></b><span class="om-score-track" aria-hidden="true"><i id="om-score-bar"></i></span></div></div><figure class="om-pace" id="om-pace"></figure>`;pace();}
 else host.innerHTML=`<div class="om-chipbox"><span class="om-tchip">${glyph('clock')}<b id="om-time">${clock(m.session_seconds*1000)}</b></span><small class="om-xp">${t('om_five')} · ${t('om_xp',{a:m.xp_min,b:m.xp_max})}</small></div>`;
}
/** The last two minutes of real earnings (units per second in 5-second steps); boosted steps glow cyan. */
function pace(){
 const fig=document.getElementById('om-pace');if(!fig)return;
 const pts=(st.mining.pace||[]).map(Number),b=st.boost,Wd=300,H=64,n=pts.length,cap=`<figcaption>${ctx.t('om_pace')}</figcaption>`;
 if(n<2){fig.innerHTML=`${cap}<div class="om-graph-box"><svg class="om-graph" viewBox="0 0 ${Wd} ${H}" preserveAspectRatio="none" aria-hidden="true"><path class="om-g-wait" d="M0 ${H-8}H${Wd}"/></svg></div>`;return;}
 const max=Math.max(...pts,1)*1.18,step=Wd/23,x0=Wd-(n-1)*step,xy=pts.map((v,i)=>[x0+i*step,H-8-(v/max)*(H-18)]);
 // a soft cardinal curve through the samples
 let line=`M${xy[0][0].toFixed(1)} ${xy[0][1].toFixed(1)}`;
 for(let i=1;i<n;i++){const p0=xy[Math.max(0,i-2)],p1=xy[i-1],p2=xy[i],p3=xy[Math.min(n-1,i+1)],c1=[p1[0]+(p2[0]-p0[0])/6,p1[1]+(p2[1]-p0[1])/6],c2=[p2[0]-(p3[0]-p1[0])/6,p2[1]-(p3[1]-p1[1])/6];line+=`C${c1[0].toFixed(1)} ${c1[1].toFixed(1)} ${c2[0].toFixed(1)} ${c2[1].toFixed(1)} ${p2[0].toFixed(1)} ${p2[1].toFixed(1)}`;}
 const area=`${line}L${Wd} ${H}L${xy[0][0].toFixed(1)} ${H}Z`,win=b.active?[b.active.starts_ms,b.active.ends_ms]:null;
 const stops=xy.map((p,i)=>{const at=st.now_ms-(n-1-i)*5000,on=win&&at>win[0]&&at-5000<win[1];return `<stop offset="${(p[0]/Wd*100).toFixed(2)}%" stop-color="${on?'#55DDF8':'#A99BFF'}"/>`;}).join('');
 const last=xy[n-1];
 fig.innerHTML=`${cap}<div class="om-graph-box"><svg class="om-graph" viewBox="0 0 ${Wd} ${H}" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="om-pl" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="${Wd}" y2="0">${stops}</linearGradient><linearGradient id="om-pa" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${win?'#55DDF8':'#8B8CF8'}" stop-opacity=".3"/><stop offset="1" stop-color="#8B8CF8" stop-opacity="0"/></linearGradient></defs><path d="${area}" fill="url(#om-pa)"/><path class="om-g-glow" d="${line}" stroke="url(#om-pl)"/><path d="${line}" fill="none" stroke="url(#om-pl)" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg><i class="om-g-dot${b.active?' b':''}" style="left:${(last[0]/Wd*100).toFixed(2)}%;top:${(last[1]/H*100).toFixed(2)}%"></i></div>`;
}

/** Primary control, "Progress saved", the boost control and Convert | Wallet. */
function acts(){
 const host=document.getElementById('om-acts');if(!host)return;
 const {t,glyph,esc}=ctx,m=st.mining,b=st.boost,q=st.quote,run=!!m.running,cooling=coolEnd>now();
 const off=(g,label)=>`<button class="btn btn-lg btn-block om-cta is-off" type="button" disabled>${glyph(g)}<span>${esc(label)}</span></button>`;
 let main='',note='';
 if(!st.level_ok)main=`<div class="om-lock"><span class="om-lock-ic">${ctx.levelFx(ctx.levelTier(st.min_level),40,{still:true})}</span><div><b>${t('om_locked',{n:st.min_level})}</b><p>${t('om_locked_sub',{n:st.level})}</p></div></div><button class="btn btn-soft btn-lg btn-block om-cta" type="button" data-route="home">${glyph('gamepad')}<span>${t('om_back_games')}</span></button>`;
 else if(q)main=`<button class="btn btn-primary btn-lg btn-block om-cta" id="om-main" type="button">${glyph(q.ready?'play':'chevron')}<span>${t(q.ready?(run?'om_add':'om_start'):(run?'om_act_title_add':'om_act_title'))}</span>${q.ready?'':`<em class="om-cta-n">${(q.ad_done?1:0)+(q.task_required&&q.task_done?1:0)}/${q.task_required?2:1}</em>`}</button>`;
 else if(m.day_complete||!m.can_add)main=`${off('check',t('om_day_done'))}<p class="om-cap" id="om-reset">${t('om_resets',{t:hm(m.reset_ms-now())})}</p>`;
 else if(cooling)main=`<button class="btn btn-lg btn-block om-cta is-off" type="button" disabled>${glyph('timer')}<span id="om-cd">${t(run?'om_add_in':'om_cooldown',{t:clock(coolEnd-now())})}</span></button>`;
 else if(!m.ads_ready){main=off('video',t(run?'om_add':'om_start'));note=t('om_ads_off');}
 else main=`<button class="btn btn-primary btn-lg btn-block om-cta" id="om-main" type="button">${glyph(run?'plus':'play')}<span>${t(run?'om_add':'om_start')}</span></button>`;
 host.innerHTML=`${main}${note?`<p class="om-note">${glyph('info','xs')}<span>${esc(note)}</span></p>`:''}${b.enabled&&st.level_ok?boostBtn():''}
  <div class="om-duo"><button id="om-conv" type="button">${glyph('swap')}<span>${t('om_convert')}</span></button><i aria-hidden="true"></i><button id="om-wal" type="button">${glyph('wallet')}<span>${t('om_wallet')}</span></button></div>`;
 ctx.wire(host);
 host.querySelector('#om-main')?.addEventListener('click',e=>activate(e.currentTarget));
 host.querySelector('#om-boost')?.addEventListener('click',e=>boostOpen(e.currentTarget));
 host.querySelector('#om-conv').onclick=()=>{convFrom=null;convert();};
 host.querySelector('#om-wal').onclick=()=>wallet();
}
/** Locked "Start mining to unlock" → ready to prepare (spinning cyan edge) → armed → active countdown (not a second boost). */
function boostBtn(){
 const {t,glyph}=ctx,b=st.boost,mins=Math.max(1,Math.round(b.seconds/60)),count=`<em class="om-boost-n">${t('om_boost_left',{a:b.remaining,b:b.daily})}</em>`;
 if(boostOn())return `<button class="om-boost on" id="om-boost" type="button"><span class="om-boost-c">${glyph('bolt')}<b>${t('om_boost_lit')}</b><b class="om-bcd" id="om-bcd">${clock(b.active.ends_ms-now())}</b></span><i class="om-boost-bar" id="om-bbar"></i></button>`;
 // One pill, two lines (title + its condition) — no caption row under it.
 const pill=(cls,g,title,cap,extra='')=>`<button class="om-boost ${cls}" id="om-boost" type="button"${cls.includes('locked')||cls.includes('spent')?' aria-disabled="true"':''}><span class="om-boost-c">${glyph(g)}<span class="om-boost-t"><b>${title}</b><small>${cap}</small></span></span>${count}${extra}</button>`;
 if(!b.unlocked)return pill('locked','lock',t('om_boost'),t('om_boost_unlock'));
 if(b.remaining<=0&&!b.ticket)return pill('spent','bolt',t('om_boost'),t('om_boost_none_short'));
 const tk=b.ticket,ready=!!tk?.ready,cap=ready?t('om_boost_ready_cap',{m:mins}):tk?t('om_boost_prep',{a:tk.prepared,b:mins}):t('om_boost_tap',{m:mins});
 return pill('om-rdy'+(ready?' armed':''),'bolt',ready?t('om_boost_go'):t('om_boost'),cap);
}

// ---------------------------------------------------------------- live clock (≈10 fps text, never a forecast)
function tick(ts){
 raf=0;if(!st||!document.getElementById('om'))return;
 raf=requestAnimationFrame(tick);
 if(ts-lastTick<95)return;lastTick=ts;
 const T=now(),m=st.mining,b=st.boost,{t}=ctx;
 if(m.running){
  const left=m.ends_ms-T;set('om-time',clock(left));
  if(left<=0&&Date.now()-ending>4000){ending=Date.now();setTimeout(()=>load(true),800);}
  // Between two server answers the run's own last pace carries the counter (slightly under it, so a real answer
  // rarely has to wait for it); it never goes back.
  const p=m.pace?.length?Number(m.pace[m.pace.length-1]):0,over=b.active&&b.active.ends_ms<=T,rate=over?p/Math.max(1,b.multiplier):p;
  const v=Math.max(shown,Number(m.earned||0)+rate*Math.max(0,Math.min(6000,T-st.now_ms))/1000*.94);shown=v;set('om-earned',obs(BigInt(Math.floor(v))));
  const target=Math.max(3000,Math.min(5000,Number(m.global_score_target)||5000)),duration=Math.max(1,Number(m.session_seconds||300)*1000),progress=Math.max(0,Math.min(1,(T-Number(m.score_started_ms||T))/duration)),current=Math.min(target,Math.max(1,Math.floor(target*progress)));
  set('om-score-current',ctx.n(current));set('om-score-target',ctx.n(target));const scoreBar=document.getElementById('om-score-bar'),scoreProgress=document.getElementById('om-score-run');if(scoreBar)scoreBar.style.transform=`scaleX(${progress.toFixed(4)})`;scoreProgress?.setAttribute('aria-valuenow',String(current));
 }
 if(b.active){
  const left=b.active.ends_ms-T,dur=Math.max(1,b.active.ends_ms-b.active.starts_ms);
  set('om-badge-t',`×${b.multiplier} · ${clock(left)}`);set('om-bcd',clock(left));
  const bar=document.getElementById('om-bbar');if(bar)bar.style.transform=`scaleX(${Math.max(0,Math.min(1,left/dur)).toFixed(4)})`;
  if(left<=0&&Date.now()-ending>4000){ending=Date.now();setTimeout(()=>load(true),600);}
 }
 if(coolEnd){const left=coolEnd-T;if(left<=0){coolEnd=0;sig='';acts();}else set('om-cd',t(m.running?'om_add_in':'om_cooldown',{t:clock(left)}));}
 if(m.day_complete)set('om-reset',t('om_resets',{t:hm(m.reset_ms-T)}));
 // The break between boost steps: its countdown runs on the open boost sheet, and the button comes back when it ends.
 const tk=b?.ticket;if(tk&&(Number(tk.next_ad_ms)>T-1500||Number(tk.next_task_ms)>T-1500)&&document.querySelector('.om-sh[data-kind="boost"]'))boostSync();
}

// ---------------------------------------------------------------- effects
/** ≤12 particles at any time: the 4 ambient motes plus at most 8 burst shards. */
function burst(count,kind){
 if(reduced())return;const box=document.getElementById('om-parts');if(!box)return;
 const free=Math.max(0,12-box.childElementCount);count=Math.min(count,free);
 for(let i=0;i<count;i++){
  const a=(i/count)*Math.PI*2+Math.random()*.6,d=78+Math.random()*64,el=document.createElement('i');
  el.className='om-p '+kind+(i%2?' sh':'');
  el.style.cssText=`--dx:${(Math.cos(a)*d).toFixed(1)}px;--dy:${(Math.sin(a)*d*.8).toFixed(1)}px;--s:${(.7+Math.random()*.8).toFixed(2)};--r:${Math.round(Math.random()*360)}deg;--t:${Math.round(560+Math.random()*360)}ms`;
  el.addEventListener('animationend',()=>el.remove(),{once:true});box.append(el);
 }
}
/** Mining starts: rings draw in, the shard lifts, violet chips fly. */
function launch(){
 const root=document.getElementById('om');ctx.audio.play('go');ctx.haptic?.('ok');if(!root||reduced())return;
 root.classList.remove('om-launch');void root.offsetWidth;root.classList.add('om-launch');burst(8,'v');
 setTimeout(()=>root.classList.remove('om-launch'),1100);
}
/** Boost ignition (~650 ms): the violet halo compresses, a flash and two shock rings, the cyan fractures spread from
 *  the core over the violet art, a burst of shards, then the boosted glow, the third orbit and faster tracers stay on. */
function ignite(){
 const root=document.getElementById('om');ctx.haptic?.('ok');ctx.audio.play('whoosh');if(!root)return;
 if(reduced()){root.classList.add('is-boosted');ctx.audio.play('win');return;}
 root.classList.remove('om-ignite');void root.offsetWidth;root.classList.add('om-ignite');
 setTimeout(()=>{root.classList.add('is-boosted');burst(8,'c');},170);
 setTimeout(()=>ctx.audio.play('win'),280);
 setTimeout(()=>root.classList.remove('om-ignite'),820);
}
function gain(d){
 const host=document.querySelector('.om-bal');if(!host)return;ctx.audio.play('coin');
 const tt=host.querySelector('.om-bal-tt');tt?.classList.remove('pop');void tt?.offsetWidth;tt?.classList.add('pop');
 if(reduced())return;const el=document.createElement('span');el.className='om-gain';el.textContent='+'+obs(d);host.append(el);
 el.addEventListener('animationend',()=>el.remove(),{once:true});
}
function nudge(el){if(!el||reduced())return;el.classList.remove('om-nudge');void el.offsetWidth;el.classList.add('om-nudge');}
/** A run ended: its real receipts (base + boost, XP) from the history. */
async function complete(){
 try{
  const h=await ctx.api('obs.history'),rows=(h.mining||[]).filter(r=>Number(r.at_ms)>seenAt);if(!rows.length)return;
  seenAt=Math.max(...rows.map(r=>Number(r.at_ms)));let sum=0n,xp=0,score=0;for(const r of rows){sum+=big(r.earned)+big(r.boost);xp+=Number(r.xp||0);score+=Number(r.global_score||0);}
  ctx.audio.play('reward');ctx.toast(ctx.t('om_complete',{n:obs(sum),x:xp,g:ctx.n(score)}),{art:'obsedian',silent:true});ctx.refresh?.().catch?.(()=>{});
 }catch{}
}

// ---------------------------------------------------------------- activation (1 confirmed ad = 5 minutes; a configured AdsGram task is an extra step)
async function activate(btn){
 const {api,pending}=ctx;if(!st?.level_ok)return;
 await pending(btn,async()=>{
  if(!st.quote){try{st.quote=(await api('obs.quote')).quote;}catch(e){load(true);throw Error(strip(e.message));}}
  if(st.quote.ready){await commit(null);return;}
  actSheet();load(true);
 });
}
function actSheet(){
 const {openSheet,t,glyph}=ctx,q=st.quote;if(!q)return;const run=!!st.mining.running;
 // Minimal: what you get (5:00 · XP), only the requirements active for this quote, one button.
 openSheet({title:t(run?'om_act_title_add':'om_act_title'),cls:'om-sheet om-sheet-act',body:`<div class="om-sh" data-kind="act">
  <div class="om-act-top">${gemArt(false,40)}<span class="om-chip">${glyph('clock','xs')}${clock(st.mining.session_seconds*1000)}</span><span class="om-chip soft">${t('om_xp_short',{a:st.mining.xp_min,b:st.mining.xp_max})}</span></div>
  <div class="om-steps"><div class="om-step" id="om-s-ad"><span class="om-step-ic"><i>1</i>${glyph('check','xs')}</span><span class="tt"><b>${t('om_watch')}</b><small id="om-s-ad-sub">${t('om_watch_sub')}</small></span><em class="om-step-n" id="om-s-ad-n"></em><span class="om-step-act" id="om-s-ad-act"></span></div>
  ${q.task_required?`<div class="om-step" id="om-s-task"><span class="om-step-ic"><i>2</i>${glyph('check','xs')}</span><span class="tt"><b>${t('om_task')}</b><small>AdsGram</small></span><em class="om-step-n" id="om-s-task-n"></em><span class="om-step-act" id="om-s-task-act"></span></div>`:''}</div>
  <div class="om-task-host" id="om-task-host"></div>
 </div>`,foot:`<button class="btn btn-lg btn-block om-go" id="om-go" type="button" disabled></button>`});
 actSync();schedule();
 document.getElementById('om-go').onclick=e=>commit(e.currentTarget);
}
function actSync(){
 const box=document.querySelector('.om-sh[data-kind="act"]');if(!box||!st)return;
 const {t,glyph}=ctx,q=st.quote;if(!q){ctx.closeSheet();return;}
 const ok=`<em class="om-ok">${glyph('check','xs')}${t('om_done')}</em>`;
 document.getElementById('om-s-ad')?.classList.toggle('done',!!q.ad_done);document.getElementById('om-s-task')?.classList.toggle('done',!!q.task_done);
 set('om-s-ad-n',(q.ad_done?1:0)+'/1');if(q.task_required)set('om-s-task-n',(q.task_done?1:0)+'/1');
 const a=document.getElementById('om-s-ad-act');
 if(a&&a.dataset.k!==String(q.ad_done)){a.dataset.k=String(q.ad_done);a.innerHTML=q.ad_done?ok:`<button class="btn btn-primary btn-sm" id="om-ad" type="button">${t('om_watch_btn')}</button>`;a.querySelector('#om-ad')?.addEventListener('click',e=>watch('base',e.currentTarget));}
 set('om-s-ad-sub',!q.ad_done&&q.pair_half?.first_done?t('om_watch_next',{a:2,b:2,net:q.pair_half.next==='monetag'?'Monetag':'AdsGram'}):t('om_watch_sub'));
 const k=q.task_required?document.getElementById('om-s-task-act'):null;
 if(k&&k.dataset.k!==String(q.task_done)){k.dataset.k=String(q.task_done);k.innerHTML=q.task_done?ok:`<button class="btn btn-primary btn-sm" id="om-task" type="button">${t('om_task_btn')}</button>`;k.querySelector('#om-task')?.addEventListener('click',e=>task('base',e.currentTarget));if(q.task_done){const h=document.getElementById('om-task-host');if(h)h.innerHTML='';}}
 const go=document.getElementById('om-go'),key=String(!!q.ready);
 if(go&&go.dataset.k!==key){go.dataset.k=key;go.disabled=!q.ready;go.classList.toggle('btn-primary',!!q.ready);go.classList.toggle('om-rdy',!!q.ready);go.innerHTML=q.ready?`${glyph('play')}<span>${t(st.mining.running?'om_add_5':'om_start_5')}</span>`:`<span>${t(q.task_required?'om_both':'om_watch')}</span>`;}
}
async function commit(btn){
 const {api,t,toast,closeSheet}=ctx;
 const run=async()=>{
  const id=st?.quote?.id;if(!id)return;const was=!!st.mining.running;
  try{await api('obs.commit',{quote:id});}catch(e){load(true);throw Error(strip(e.message));}
  st.quote=null;closeSheet();launch();toast(t(was?'om_added':'om_started'),{art:'obsedian',silent:true});await load(true);
 };
 if(btn)return ctx.pending(btn,run);
 try{await run();}catch(e){toast(e.message,{tone:'error'});}
}
/** One canonical ad = Monetag + AdsGram (the shell's pair flow). Credit is confirmed by the ad networks' servers.
 *  2026-11-18 (owner): the player never waits for that confirmation — the button is free again after a short check,
 *  the open sheet keeps refreshing (5 s) and ticks the step when the network confirms; tapping again plays only the
 *  missing video (the server replaces a stuck half instead of refusing with "awaiting confirmation"). */
async function watch(purpose,btn){
 const {api,watchPair,toast,t,pending,audio}=ctx;
 await pending(btn,async()=>{
  const p=await watchPair(()=>api('obs.ad',{purpose}).catch(e=>{throw Error(strip(e.message));}),{requestVar:'obsidian',quick:true});
  await load(true);
  if(!p.ok){
   if(p.pending&&!p.half&&!p.error){toast(t('om_confirming'));confirmLater(purpose);return;}
   toast(p.half?t('pair_half'):strip(p.error?.message)||t('ad_not_confirmed'));return;
  }
  audio.play('ticket');ctx.haptic?.('tap');
 });
}
/** A watched video still being confirmed: look again a few times in the background and celebrate when it lands. */
let confirmSeq=0;
async function confirmLater(purpose){
 const run=++confirmSeq,count=()=>purpose==='base'?(st?.quote?.ad_done?1:0):Number(st?.boost?.ticket?.ads||0),before=count();
 for(const wait of [4000,6000,10000,15000,25000]){
  await sleep(wait);if(run!==confirmSeq||!document.getElementById('om'))return;
  await load(true);if(run!==confirmSeq)return;
  if(count()>before||(purpose==='base'&&!st?.quote)){ctx.audio.play('ticket');ctx.haptic?.('tap');return;}
 }
}
let sdkP=null,taskArmQueue=Promise.resolve(),taskRequestSeq=0;
function loadSdk(url){
 if(window.customElements?.get('adsgram-task'))return Promise.resolve();if(sdkP)return sdkP;
 if(!/^https:\/\//.test(url||''))return Promise.reject(Error('sdk'));
 sdkP=new Promise((res,rej)=>{const s=document.createElement('script');s.src=url;s.async=true;const tm=setTimeout(()=>{sdkP=null;rej(Error('timeout'));},12000);
  s.onload=()=>{clearTimeout(tm);res();};s.onerror=()=>{clearTimeout(tm);sdkP=null;s.remove();rej(Error('load'));};document.head.append(s);});
 return sdkP;
}
/** The mining AdsGram task block: armed on our server first, then AdsGram's official <adsgram-task> shows the task;
 *  only AdsGram's signed Reward URL counts it (the component's own event just starts a short check).
 *  2026-11-18: AdsGram refreshes a block at most every 2 minutes and shows its cached "done" until then (Start mining →
 *  Boost landed there). The shared WaizTaskCards (shared/waiz-task-cards.js) names the blocks this page would see as
 *  done, the server picks another mining block or lends another PaldEarn block for this step, and a stale/no-inventory
 *  result offers a rewarded-video fallback for this mining step. */
let taskPool=[];
async function task(purpose,btn){
 const {api,t,pending,glyph}=ctx;
 const request=++taskRequestSeq;
 document.getElementById('om-task-host')?.replaceChildren();
 const W=window.WaizTaskCards;
 await pending(btn,async()=>{
  const arm=avoid=>{const p=taskArmQueue.then(()=>api('obs.task',{purpose,avoid}));taskArmQueue=p.then(()=>undefined,()=>undefined);return p;};
  let r;try{
   r=await arm(W?W.busy(taskPool):[]);
  }catch(e){if(request!==taskRequestSeq)return;load(true);throw Error(strip(e.message));}
  if(request!==taskRequestSeq)return;
  if(Array.isArray(r.pool))taskPool=r.pool;
  const host=document.getElementById('om-task-host');if(!host)return;
  const before=taskCount(purpose);
  // Capture progress before AdsGram opens. Its signed server callback can land
  // before the component emits `reward`; sampling only in that event loses the
  // change and leaves the old checker waiting forever.
  const none=(message=t('om_task_error'))=>{if(request===taskRequestSeq){host.replaceChildren();taskStatus(host,message,purpose,before,true,request,true);}};
  if(r.demo){
   host.innerHTML=`<div class="om-task-demo"><span>${glyph('sparkle','xs')}${t('om_task_demo_sub')}</span><button class="btn btn-primary btn-sm" id="om-task-demo" type="button">${glyph('check','xs')}${t('om_task_demo')}</button></div>`;
   host.querySelector('#om-task-demo').onclick=e=>{if(request!==taskRequestSeq)return;pending(e.currentTarget,async()=>{
    if(request!==taskRequestSeq)return;const demo=taskArmQueue.then(()=>api('obs.task.demo',{block_id:r.block_id}));taskArmQueue=demo.then(()=>undefined,()=>undefined);await demo;
    if(request===taskRequestSeq)await waitTask(purpose,before,request);
   });};return;
  }
  try{await (W?W.loadSdk(r.sdk_url):loadSdk(r.sdk_url).then(()=>Promise.race([customElements.whenDefined('adsgram-task'),sleep(8000).then(()=>{throw Error('timeout');})])));}catch{if(request===taskRequestSeq)none();return;}
  if(request!==taskRequestSeq||!host.isConnected)return;
  const html=`<span slot="reward" class="om-task-rw">${glyph(purpose==='base'?'clock':'bolt','xs')}${purpose==='base'?t('om_act_dur'):'×'+st.boost.multiplier}</span><button type="button" slot="button" class="om-task-btn">${t('om_task_go')}</button><button type="button" slot="claim" class="om-task-btn claim">${t('om_task_check')}</button><span slot="done" class="om-task-done">${t('om_done')}</span>`;
  if(!W){ // shared helper missing (partial upload): the previous behaviour
   const el=document.createElement('adsgram-task');el.setAttribute('data-block-id',r.block_id);el.className='om-task-el';el.innerHTML=html;
   el.addEventListener('reward',()=>{if(request===taskRequestSeq)waitTask(purpose,before,request);});
   el.addEventListener('onBannerNotFound',()=>none());el.addEventListener('onError',()=>none(t('om_task_error')));el.addEventListener('onTooLongSession',()=>none(t('om_task_session')));
   el.addEventListener('click',()=>ctx.audio.play('tap'));
   host.innerHTML='<div class="om-task-brand"><img src="../images/adsgram.svg" alt="AdsGram" width="26" height="26"><b>AdsGram task</b></div><div class="om-task-mount"></div>';host.querySelector('.om-task-mount')?.append(el);return;
  }
  const tried=[],labels={loading:t('om_task_loading'),next:t('om_task_next'),none:t('om_task_none_t'),error:t('om_task_error'),session:t('om_task_session'),retry:t('om_task_retry')};
  // One card at a time; a cached "done" (or an empty block) moves this step to a block that opens on "Go".
  const show=(res,last)=>{
   if(request!==taskRequestSeq||!host.isConnected)return;
   host.innerHTML='<div class="om-task-brand"><img src="../images/adsgram.svg" alt="AdsGram" width="26" height="26"><b>AdsGram task</b></div><div class="om-task-mount"></div>';const mount=host.querySelector('.om-task-mount');
   const rotate=info=>{
    if(last||request!==taskRequestSeq)return false;
    tried.push(info.block);const next=W.pick(taskPool,tried);
    if(!next||W.wait(next)>0)return false;   // no fresh provider block: offer this step's rewarded-video fallback
    arm([...new Set([...tried,...W.busy(taskPool)])]).then(n=>{if(Array.isArray(n.pool))taskPool=n.pool;show(n,tried.includes(n.block_id));},()=>show(res,true));
    return true;
   };
   W.mount(mount,{block:res.block_id,className:'om-task-el',html,labels,onStale:info=>{if(rotate(info))return true;none();return true;},onNone:info=>{if(rotate(info))return true;none();return true;},onError:kind=>{none(kind==='session'?t('om_task_session'):t('om_task_error'));return true;},onRetry:()=>show(res,last),
    onReward:()=>{if(request===taskRequestSeq)waitTask(purpose,before,request);}});
   mount.addEventListener('click',()=>ctx.audio.play('tap'));
  };
  show(r,false);
 });
}
function taskCount(purpose){return purpose==='base'?(st?.quote?.task_done?1:0):Number(st?.boost?.ticket?.tasks||0);}
function ensureTaskBrand(host){
 if(host.querySelector('.om-task-brand'))return;
 const brand=document.createElement('div');brand.className='om-task-brand';
 brand.innerHTML='<img src="../images/adsgram.svg" alt="AdsGram" width="26" height="26"><b>AdsGram task</b>';
 host.prepend(brand);
}
function taskStatus(host,message,purpose,before,showRetry,request,fallback=false){
 ensureTaskBrand(host);
 let note=host.querySelector('.om-task-status');
 if(!note){note=document.createElement('p');note.className='om-note om-task-status';note.setAttribute('role','status');note.setAttribute('aria-live','polite');const text=document.createElement('span');note.append(text);host.append(note);}
 let text=note.querySelector('span');if(!text){text=document.createElement('span');note.prepend(text);}text.textContent=message;
 let retry=note.querySelector('button');
 if(!showRetry){retry?.remove();return;}
 if(!retry){retry=document.createElement('button');retry.type='button';retry.className='btn btn-soft btn-sm';note.append(retry);}
 retry.textContent=fallback?ctx.t('om_watch_btn'):ctx.t('om_task_check_again');retry.onclick=()=>fallback?watchTaskFallback(purpose,before,request,retry):waitTask(purpose,before,request);
}
async function watchTaskFallback(purpose,before,request,button){
 const host=document.getElementById('om-task-host'),{api,watchPair,pending,t}=ctx;if(!host||request!==taskRequestSeq)return;
 await pending(button,async()=>{
  const result=await watchPair(()=>api('obs.task.ad',{purpose}),{requestVar:'obsidian',quick:true});
  if(request!==taskRequestSeq||!host.isConnected)return;
  await load(true);if(request!==taskRequestSeq)return;
  if(taskCount(purpose)>before){host.replaceChildren();return;}
  if(result.ok||result.pending){taskStatus(host,t('om_task_wait'),purpose,before,true,request,false);return;}
  taskStatus(host,result.half?ctx.t('pair_half'):(result.error?.message||t('om_task_error')),purpose,before,true,request,true);
 });
}
async function waitTask(purpose,before,request=taskRequestSeq){
 const run=++taskWaitSeq,current=()=>request===taskRequestSeq&&run===taskWaitSeq;
 const host=document.getElementById('om-task-host'),el=host?.querySelector('.om-task-el');
 if(!host)return;
 const deadline=Date.now()+180000,waits=[2000,3000,4000,5000,6000,8000];let attempt=0;
 if(el)el.style.pointerEvents='none';taskStatus(host,ctx.t('om_task_checking'),purpose,before,false,request);
 while(Date.now()<deadline){
   if(!current())return;
   if(taskCount(purpose)>before){ctx.audio.play('ticket');ctx.haptic?.('tap');host.replaceChildren();return;}
   await sleep(waits[Math.min(attempt++,waits.length-1)]);if(!current()||!host.isConnected||!document.getElementById('om'))return;
   await load(true);
   if(!current())return;
   if(taskCount(purpose)>before){ctx.audio.play('ticket');ctx.haptic?.('tap');host.replaceChildren();return;}
 }
 if(current()){if(el)el.style.pointerEvents='';taskStatus(host,ctx.t('om_task_wait'),purpose,before,true,request);}
}

// ---------------------------------------------------------------- ×5 boost (3 ads + 3 tasks, only while mining runs)
async function boostOpen(btn){
 const {api,t,toast,pending}=ctx,b=st?.boost;if(!b?.enabled)return;
 if(boostOn()){toast(t('om_boost_running'),{art:'obsedian-boosted'});return;}
 if(!b.unlocked){toast(t('om_boost_unlock'));nudge(btn);return;}
 if(b.remaining<=0&&!b.ticket){toast(t('om_boost_none'));return;}
 await pending(btn,async()=>{
  if(!b.ticket){try{st.boost.ticket=(await api('obs.boost.prepare')).ticket;}catch(e){load(true);throw Error(strip(e.message));}}
  boostSheet();load(true);
 });
}
function boostSheet(){
 const {openSheet,t,glyph}=ctx,b=st.boost;if(!b.ticket)return;const mins=Math.max(1,Math.round(b.seconds/60));needTime=false;
 openSheet({title:'',cls:'om-sheet om-sheet-b',body:`<div class="om-sh" data-kind="boost">
  <div class="om-bh">${gemArt(true,64)}<div class="om-bh-tt"><b>${t('om_boost_title')}</b><small id="om-b-sub"></small></div></div>
  <div class="om-segs" id="om-segs" style="--n:${mins}">${Array.from({length:mins},(_,i)=>`<i style="--i:${i}"><b>${glyph('check','xs')}</b></i>`).join('')}</div>
  <p class="om-segs-l" id="om-segs-l"></p>
  <div class="om-steps"><div class="om-step" id="om-b-ad"><span class="om-step-ic">${glyph('play')}</span><span class="tt"><b>${t('om_boost_ads')}</b><small>${t('om_boost_pair')}</small></span><em class="om-step-n" id="om-b-ad-n"></em><span class="om-step-act" id="om-b-ad-act"></span></div>
  <div class="om-step" id="om-b-task"><span class="om-step-ic">${glyph('gift')}</span><span class="tt"><b>${t('om_boost_tasks')}</b><small>AdsGram</small></span><em class="om-step-n" id="om-b-task-n"></em><span class="om-step-act" id="om-b-task-act"></span></div></div>
  <div class="om-task-host" id="om-task-host"></div>
  <p class="om-note center" id="om-b-note"><span>${t('om_boost_help')}</span></p>
  <p class="om-note center om-gap" id="om-b-gap"${b.gap_s>0?'':' hidden'}>${glyph('timer','xs')}<span>${gapText(b.gap_s)}</span></p>
 </div>`,foot:`<button class="btn btn-lg btn-block om-ign" id="om-bgo" type="button" disabled></button>`});
 boostSync();schedule();
 document.getElementById('om-bgo').onclick=e=>boostGo(e.currentTarget);
}
/** A boost step's button — or, during the break between steps, its countdown (disabled until the server allows it). */
function stepBtn(id,label,idle,wait){const {t,glyph,esc}=ctx;
 return wait>0?`<button class="btn btn-soft btn-sm om-wait" id="${id}" type="button" disabled aria-label="${esc(t('om_boost_wait',{s:clock(wait)}))}">${glyph('timer','xs')}<span id="${id}-w">${clock(wait)}</span></button>`
  :`<button class="btn btn-primary btn-sm" id="${id}" type="button"${idle?' disabled':''}>${label}</button>`;}
const gapText=g=>{g=Number(g)||0;return g%60===0?ctx.t('om_boost_gap_m',{n:g/60}):ctx.t('om_boost_gap_s',{n:g});};
function boostSync(){
 const box=document.querySelector('.om-sh[data-kind="boost"]');if(!box||!st)return;
 const {t,glyph}=ctx,b=st.boost,tk=b.ticket;
 if(!tk||boostOn()){ctx.closeSheet();return;}
 const mins=Math.max(1,Math.round(b.seconds/60)),idle=!b.unlocked,ok=`<em class="om-ok">${glyph('check','xs')}</em>`;
 const segs=document.getElementById('om-segs');if(segs){segs.style.setProperty('--p',String(mins>1?Math.max(0,tk.prepared-1)/(mins-1):tk.prepared?1:0));segs.querySelectorAll('i').forEach((s,i)=>s.classList.toggle('on',i<tk.prepared));}
 set('om-segs-l',t('om_boost_prep',{a:tk.prepared,b:mins}));set('om-b-sub',t('om_boost_sub',{m:mins,a:b.remaining,b:b.daily}));
 set('om-b-ad-n',`${Math.min(tk.ads,b.need_ads)} / ${b.need_ads}`);set('om-b-task-n',`${Math.min(tk.tasks,b.need_tasks)} / ${b.need_tasks}`);
 const adsDone=tk.ads>=b.need_ads,tasksDone=tk.tasks>=b.need_tasks;
 document.getElementById('om-b-ad')?.classList.toggle('done',adsDone);document.getElementById('om-b-task')?.classList.toggle('done',tasksDone);
 // The break between boost steps (2026-11-14): until the server's next_ad_ms / next_task_ms the button is a countdown.
 const T=now(),aw=adsDone?0:Math.max(0,Number(tk.next_ad_ms||0)-T),tw=tasksDone?0:Math.max(0,Number(tk.next_task_ms||0)-T);
 const a=document.getElementById('om-b-ad-act'),ka=adsDone+'|'+idle+'|'+(aw>0);
 if(a&&a.dataset.k!==ka){a.dataset.k=ka;a.innerHTML=adsDone?ok:stepBtn('om-bad',t('om_watch_btn'),idle,aw);a.querySelector('#om-bad:not([disabled])')?.addEventListener('click',e=>watch('boost',e.currentTarget));}
 if(aw>0)set('om-bad-w',clock(aw));
 const k=document.getElementById('om-b-task-act'),kt=tasksDone+'|'+idle+'|'+(tw>0);
 if(k&&k.dataset.k!==kt){k.dataset.k=kt;k.innerHTML=tasksDone?ok:stepBtn('om-btask',t('om_task_btn'),idle,tw);k.querySelector('#om-btask:not([disabled])')?.addEventListener('click',e=>task('boost',e.currentTarget));}
 if(tw>0)set('om-btask-w',clock(tw));
 const note=document.getElementById('om-b-note');
 if(note&&!needTime){note.classList.toggle('warn',idle);set(note.lastElementChild,idle?t('om_boost_idle'):t('om_boost_help'));}
 const go=document.getElementById('om-bgo'),kg=tk.ready+'|'+idle,live=tk.ready&&!idle;
 if(go&&go.dataset.k!==kg){go.dataset.k=kg;go.disabled=!live;go.classList.toggle('om-rdy',live);go.innerHTML=live?`${glyph('bolt')}<span>${t('om_boost_go')}</span>`:`<span>${t(idle?'om_boost_unlock':'om_boost_complete')}</span>`;}
}
async function boostGo(btn){
 const {api,t,pending,closeSheet,glyph}=ctx;
 await pending(btn,async()=>{
  const id=st?.boost?.ticket?.id;if(!id)return;
  try{await api('obs.boost.activate',{ticket:id});}
  catch(e){
   const code=codeOf(e);await load(true);
   if(code==='NEEDS_TIME'){needTime=true;const n=document.getElementById('om-b-note');if(n){n.classList.add('warn');n.innerHTML=`${glyph('timer','xs')}<span>${t('om_boost_need_time')}</span><button class="btn btn-soft btn-sm" id="om-b-add" type="button">${glyph('plus','xs')}${t('om_add')}</button>`;n.querySelector('#om-b-add').onclick=()=>{closeSheet();setTimeout(()=>{const m=document.getElementById('om-main');if(m)activate(m);},240);};}return;}
   throw Error(strip(e.message));
  }
  closeSheet();ignite();await load(true);
 });
}

// ---------------------------------------------------------------- convert (Points / Gold → OBS)
// One form per place it shows — the Obsidian sheet, or inline on the Convert page's Obsidian tab (2026-11-14). Each keeps
// its own elements and asset in F = {host, go, inline, asset}, so the two never touch each other, even while both are open.
let convFrom=null,convMoney=null;
function convert(){
 const {openSheet,t}=ctx;
 openSheet({title:convFrom?t(convAsset==='gold'?'cv_title_gold':'cv_title_points'):t('om_conv_title'),cls:'om-sheet'+(convFrom?' cv-sheet':''),body:`<div class="om-sh" data-kind="conv" id="om-c"></div>`,foot:`<button class="btn btn-primary btn-lg btn-block" id="om-crev" type="button" disabled>${t('om_review')}</button>`});
 convPaint({host:document.querySelector('#sheet-body #om-c'),go:document.querySelector('#sheet-foot #om-crev'),inline:false,asset:convAsset});
}
function convRate(a){const r=st?.rates||{points_per_obs:12500,gold_per_obs:125};return a==='points'?BigInt(r.points_per_obs):BigInt(r.gold_per_obs)*1000n;}
function convPaint(F){
 const {t,art,glyph,n,esc}=ctx,host=F.host;if(!host||!host.isConnected)return;
 const S=ctx.state(),bal=S?.balances||{},a=F.asset,rate=convRate(a),min=rate/10n,dp=a==='points'?0:3;
 const have=a==='points'?big(bal.points):big(bal.gold),haveTxt=a==='points'?n(String(have)):ctx.countAsset('gold',String(have));
 const rateTxt=a==='points'?(Number(rate)===12500?t('om_rate_points'):`${n(Number(rate))} Points = 1 OBS`):(Number(rate)===125000?t('om_rate_gold'):`1,000 Gold = ${n(1e6/Number(rate),4)} OBS`);
 const tabs=!F.inline&&convFrom&&convMoney?convMoney.destTabs(a,'obs'):'';
 host.innerHTML=`${tabs||`<div class="om-seg" role="tablist">${['points','gold'].map(k=>`<button type="button" role="tab" data-asset="${k}" aria-selected="${k===a}">${art(k,20)}<span>${t(k==='points'?'om_points':'om_gold')}</span></button>`).join('')}</div>`}
  <label class="om-field"><span>${t('om_amount')}</span><span class="om-in">${art(a,24)}<input id="om-camt" inputmode="${dp?'decimal':'numeric'}" autocomplete="off" placeholder="${a==='points'?n(Number(rate)):'125'}" aria-describedby="om-cbal"><button type="button" class="om-max" id="om-cmax">${t('om_max')}</button></span><small id="om-cbal">${t('om_balance_of',{n:haveTxt})}</small></label>
  <div class="om-arrow" aria-hidden="true">${glyph('arrow')}</div>
  <div class="om-out"><small>${t('om_you_get')}</small><b>${gemArt(false,30)}<span id="om-cout">0${DOT}0000</span><em>OBS</em></b><small id="om-cfx">${esc(fx(0))}</small></div>
  <p class="om-rate">${glyph('info','xs')}<span>${esc(rateTxt)}</span></p><p class="om-err" id="om-cerr" hidden></p>`;
 if(tabs)convMoney.wireDestTabs(host,a);
 host.querySelectorAll('[data-asset]').forEach(b=>b.onclick=()=>{if(F.asset===b.dataset.asset)return;F.asset=b.dataset.asset;if(!F.inline)convAsset=F.asset;ctx.audio.play('tap');convPaint(F);});
 const inp=host.querySelector('#om-camt'),go=F.go,err=host.querySelector('#om-cerr'),out=host.querySelector('#om-cout'),local=host.querySelector('#om-cfx');
 const read=()=>parseDec(inp.value,dp);
 const paint=()=>{const v=read();let msg='';if(inp.value&&v===null)msg=t('om_conv_bad');else if(v!==null&&v>0n&&v<min)msg=t('om_conv_min',{n:a==='points'?n(String(min)):ctx.countAsset('gold',String(min))});else if(v!==null&&v>have)msg=t('om_conv_short');
  const units=v&&v>0n?v*U/rate:0n;set(out,obs(units));set(local,fx(units));err.hidden=!msg;err.textContent=msg;if(go){go.disabled=!!msg||!v||v<=0n;go.textContent=t('om_review');}};
 inp.oninput=paint;
 host.querySelector('#om-cmax').onclick=()=>{inp.value=plain(have,dp);paint();};
 if(go)go.onclick=e=>ctx.pending(e.currentTarget,async()=>{const v=read();if(v===null||v<=0n)return;const q=await ctx.api('obs.convert.quote',{asset:a,amount:String(v)});convReview(q,F);});
 paint();if(!F.inline)setTimeout(()=>inp.focus({preventScroll:true}),260);   // inline on a page: no keyboard popping up on a tab tap
}
function convReview(q,F){
 const {t,art,glyph,n,esc}=ctx,host=F.host,go=F.go;if(!host||!go||!host.isConnected)return;
 const from=q.from==='points'?`${n(q.debit)} ${t('om_points')}`:`${ctx.countAsset('gold',q.debit)} ${t('om_gold')}`;
 host.innerHTML=`<div class="om-review"><div class="om-rv-pair"><span>${art(q.from,34)}<b>${esc(from)}</b></span><i>${glyph('arrow')}</i><span>${gemArt(false,34)}<b>${obs(q.credit)} OBS</b></span></div>
  <div class="om-rv-row"><span>${t('om_you_get')}</span><b>${obs(q.credit)} OBS</b></div><div class="om-rv-row"><span>${t('om_local')}</span><b>${esc(fx(q.credit))}</b></div>
  <button class="btn btn-soft btn-md btn-block" id="om-cback" type="button">${glyph('back','xs')}${t('om_change')}</button></div>`;
 host.querySelector('#om-cback').onclick=()=>convPaint(F);
 go.disabled=false;go.textContent=t('om_confirm');
 go.onclick=e=>ctx.pending(e.currentTarget,async()=>{const r=await ctx.api('obs.convert.confirm',{id:q.id});if(!F.inline)ctx.closeSheet();ctx.toast(t('om_converted',{n:obs(r.credit)}),{art:'obsedian',silent:true});
  if(F.inline){try{await ctx.refresh?.();}catch{}convPaint(F);return;}   // the Convert page's tab: a fresh form with the new balance
  ctx.refresh?.().catch?.(()=>{});await load(true);});
}

// ---------------------------------------------------------------- wallet & withdrawal (USDT on TON only)
function wallet(){
 const {openSheet,t}=ctx;
 openSheet({title:t('om_wallet_title'),cls:'om-sheet',body:`<div class="om-sh" data-kind="wallet" id="om-w"><div class="sx-sk" style="height:92px;border-radius:18px"></div><div class="sx-sk" style="height:150px;margin-top:10px;border-radius:18px"></div></div>`});
 walletLoad();
}
async function walletLoad(){
 try{W=await ctx.api('obs.wallet');}catch(e){const h=document.getElementById('om-w');if(h)ctx.loadError(h,e,walletLoad);return;}
 walletPaint();
}
/* The payout method shown in the wallet (2026-11-14): USDT on TON for everyone; GCash, Maya and PayPal for players on the
   PH server (w.methods from the server), paid by hand by the team, at least ₱20 (w.ewallet.min_units at today's rate). */
let WM='TON',ewEdit=false;
const EW_MARK={GCash:'gcash.webp',Maya:'maya.webp',PayPal:'paypal.webp'};
const ewMark=(m,size=20)=>`<img class="om-ewm" src="../images/wallet-methods/${EW_MARK[m]||'wallet.svg'}" alt="" width="${size}" height="${size}" decoding="async">`;
/** OBS units → the peso amount the player receives, at the payout rate the server quoted (floored to the centavo). */
const pesoOf=(units,rate)=>{const minor=(big(units)/1000n)*BigInt(rate||0)/10000000000n;return '₱'+(Number(minor)/100).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});};
const minorPeso=m=>'₱'+(Number(m||0)/100).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
function walletPaint(review=null,edit=false){
 const {t,glyph,esc}=ctx,w=W,host=document.getElementById('om-w');if(!host||!w)return;
 const methods=Array.isArray(w.methods)&&w.methods.length?w.methods:['TON'];
 if(!methods.includes(WM))WM='TON';
 const bal=st?.balance||{available:w.available,pending:'0',held:'0'};
 const trio=`<div class="om-trio"><div class="a"><small>${t('om_available')}</small><b>${obs(w.available)}</b><em>${esc(fx(w.available))}</em></div><div><small>${t('om_pending')}</small><b>${obs(bal.pending)}</b></div><div><small>${t('om_hold')}</small><b>${obs(bal.held)}</b></div></div>`;
 const picker=methods.length>1?`<div class="om-mpick" role="tablist" aria-label="${esc(t('om_method'))}">${methods.map(m=>`<button type="button" role="tab" class="om-mp${m===WM?' on':''}" data-om-m="${esc(m)}" aria-selected="${m===WM}">${m==='TON'?`<span class="om-usdt-ton sm">${USDT_IC}${TON_IC}</span><span>USDT</span>`:`${ewMark(m)}<span>${esc(m)}</span>`}</button>`).join('')}</div>`:'';
 const list=w.withdrawals?.length?`<h4 class="om-h4">${t('om_w_list')}</h4><ul class="om-wl">${w.withdrawals.map(r=>{const hand=r.method&&r.method!=='TON';
   return `<li><span class="om-wl-ic">${hand?ewMark(r.method,26):USDT_IC}</span><span class="tt"><b>${hand&&r.payout_minor!=null?esc(minorPeso(r.payout_minor)):usdt(r.net_micro)}</b><small>${hand?esc(r.method)+' · ':''}${esc(r.address_masked)} · ${esc(when(r.created_at))}</small></span><span class="om-st st-${esc(r.status)}">${esc(hand&&r.status==='held'?t('om_st_hand'):stName(r.status))}</span></li>`;}).join('')}</ul>`:'';
 const bindPicker=()=>host.querySelectorAll('[data-om-m]').forEach(b=>b.addEventListener('click',()=>{if(WM===b.dataset.omM)return;WM=b.dataset.omM;ewEdit=false;walletPaint();}));
 if(WM!=='TON'){host.innerHTML=trio+picker+ewHtml(review)+list;bindPicker();ewBind(host,review);return;}
 // 2026-11-13: the TON logo next to USDT, so players see at once which network to use — and the guide right under it.
 const method=`<div class="om-method"><span class="om-usdt-ton">${USDT_IC}${TON_IC}</span><span><small>${t('om_method')}</small><b>${t('om_usdt')}</b><em class="om-net">${TON_IC}${t('om_ton_network')}</em></span>${methods.length>1?'':`<span class="om-only">${t('om_only')}</span>`}</div>
  <button type="button" class="om-guide-row" id="om-redeem-how">${glyph('help','xs')}<span><b>${t('om_rg_title')}</b><small>${t('om_rg_row_sub')}</small></span>${glyph('chevron','xs')}</button>`;
 const form=`<form class="om-addr-f" id="om-addr-f" novalidate><label class="om-field"><span>${t('om_address')}</span><input class="field mono" name="address" required minlength="48" maxlength="70" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="UQ… / EQ…"></label><label class="om-field"><span>${t('om_memo')}</span><input class="field" name="memo" maxlength="120" autocomplete="off"></label><div class="res-actions">${w.address?`<button class="btn btn-soft btn-md" id="om-addr-cancel" type="button">${t('back')}</button>`:''}<button class="btn btn-primary btn-md" type="submit">${glyph('check','xs')}${t('om_save')}</button></div></form>`;
 const addr=w.address&&!edit?`<div class="om-addr"><span class="tt"><small>${t('om_address')}</small><b class="mono">${esc(w.address.masked)}</b>${w.address.memo?`<small>${t('om_memo_set')}</small>`:''}</span><button class="btn btn-soft btn-sm" id="om-addr-edit" type="button">${glyph('edit','xs')}${t('om_edit')}</button></div>`:form;
 let wd='';
 if(!w.enabled||!w.fee_ready)wd=`<p class="om-note">${glyph('info','xs')}<span>${t('om_w_soon')}</span></p>`;
 else if(review)wd=`<div class="om-review"><h4 class="om-h4">${t('om_w_review')}</h4>
  <div class="om-rv-row"><span>${t('om_w_obs')}</span><b>${obs(review.units)} OBS</b></div><div class="om-rv-row"><span>${t('om_w_gross')}</span><b>${usdt(review.gross_micro)}</b></div><div class="om-rv-row"><span>${t('om_w_fee')}</span><b>${usdt(review.fee_micro)}</b></div>
  <div class="om-rv-row big"><span>${t('om_w_net')}</span><b>${usdt(review.net_micro)}</b></div><div class="om-rv-row"><span>${t('om_w_to')}</span><b class="mono">${esc(review.destination)}</b></div>
  <div class="om-rv-row"><span>${t('om_method')}</span><b>${t('om_usdt')}</b></div><p class="om-note subtle">${glyph('info','xs')}<span>${t('om_min')}</span></p>${big(review.remainder_units)>0n?`<p class="om-note subtle">${t('om_w_remainder',{n:obs(review.remainder_units)})}</p>`:''}
  <div class="res-actions"><button class="btn btn-soft btn-md" id="om-wback" type="button">${t('back')}</button><button class="btn btn-primary btn-md" id="om-wgo" type="button">${glyph('send','xs')}${t('om_w_confirm')}</button></div></div>`;
 else wd=`<label class="om-field"><span>${t('om_w_amount')}</span><span class="om-in">${gemArt(false,24)}<input id="om-wamt" inputmode="decimal" autocomplete="off" placeholder="10${DOT}0000"${w.address?'':' disabled'}><button type="button" class="om-max" id="om-wmax"${w.address?'':' disabled'}>${t('om_max')}</button></span><small id="om-wnote">${t('om_min')}</small></label>
  <p class="om-err" id="om-werr" hidden></p><button class="btn btn-primary btn-lg btn-block" id="om-wrev" type="button" disabled>${glyph('wallet','xs')}${t('om_w_review')}</button>${w.sending?'':`<p class="om-note subtle">${glyph('shield','xs')}<span>${t('om_w_wait')}</span></p>`}`;
 host.innerHTML=trio+picker+method+addr+wd+list;
 bindPicker();
 const f=host.querySelector('#om-addr-f');
 if(f)f.onsubmit=e=>{e.preventDefault();const b=f.querySelector('[type=submit]');ctx.pending(b,async()=>{const d=Object.fromEntries(new FormData(f));const r=await ctx.api('obs.wallet.save',{address:String(d.address||'').trim(),memo:String(d.memo||'').trim()});ctx.audio.play('coin');
  // A new or changed wallet: payouts to it wait for a short safety review (2026-11-13 payout guard).
  if(Number(r?.review_hours)>0)ctx.toast(ctx.t('om_w_new_addr',{n:Number(r.review_hours)}));await walletLoad();});};
 host.querySelector('#om-addr-cancel')?.addEventListener('click',()=>walletPaint());
 host.querySelector('#om-addr-edit')?.addEventListener('click',()=>walletPaint(null,true));
 host.querySelector('#om-redeem-how')?.addEventListener('click',()=>redeemGuide());
 const inp=host.querySelector('#om-wamt'),rev=host.querySelector('#om-wrev'),err=host.querySelector('#om-werr');
 if(inp&&rev){
  const avail=big(w.available),minU=big(w.min_units);
  const read=()=>{const v=parseDec(inp.value,4);return v===null?null:v*1000n;};
  const paint=()=>{const u=read();let msg='';if(inp.value&&u===null)msg=t('om_conv_bad');else if(u!==null&&u>0n&&u<minU)msg=t('om_min');else if(u!==null&&u>avail)msg=t('om_w_short');err.hidden=!msg;err.textContent=msg;rev.disabled=!w.address||!!msg||!u||u<=0n;};
  inp.oninput=paint;
  host.querySelector('#om-wmax').onclick=()=>{inp.value=plain(avail/1000n,4);paint();};
  rev.onclick=e=>ctx.pending(e.currentTarget,async()=>{const u=read();if(!u)return;walletPaint(await ctx.api('obs.withdraw.quote',{units:String(u)}));});
  paint();
 }
 host.querySelector('#om-wback')?.addEventListener('click',()=>walletPaint());
 host.querySelector('#om-wgo')?.addEventListener('click',e=>ctx.pending(e.currentTarget,async()=>{const r=await ctx.api('obs.withdraw.confirm',{id:review.id});ctx.audio.play('reward');ctx.toast(t(r?.by_hand?'om_w_hand':r?.status==='held'?'om_w_held':'om_w_queued'),{art:'obsedian',silent:true});await load(true);await walletLoad();}));
}
/** GCash / Maya / PayPal: the saved account (or a short form to add one), the amount with its live peso value, the review. */
function ewHtml(review){
 const {t,glyph,esc}=ctx,w=W,m=WM,E=w.ewallet||{};
 const saved=(w.ewallets||[]).filter(d=>d.method===m),dest=saved[0]||null,minU=big(E.min_units||'0');
 const minLine=t('om_ew_min',{p:minorPeso(Number(E.min_php||20)*100),n:obs(minU,4)});
 const head=`<div class="om-method"><span class="om-ew-big">${ewMark(m,34)}</span><span><small>${t('om_method')}</small><b>${esc(m)}</b><em class="om-net">${esc(minLine)}</em></span></div>`;
 const add=`<form class="om-addr-f" id="om-ew-f" novalidate><label class="om-field"><span>${m==='PayPal'?t('om_ew_email'):t('om_ew_number',{m})}</span><input class="field${m==='PayPal'?'':' mono'}" name="account" required ${m==='PayPal'?'type="email" maxlength="190" autocomplete="email" placeholder="name@example.com"':'inputmode="tel" maxlength="13" autocomplete="tel" placeholder="09XXXXXXXXX"'}></label><label class="om-field"><span>${t('om_ew_name')}</span><input class="field" name="name" required minlength="2" maxlength="120" autocomplete="name"></label><p class="om-err" id="om-ew-err" hidden></p><div class="res-actions">${dest?`<button class="btn btn-soft btn-md" id="om-ew-cancel" type="button">${t('back')}</button>`:''}<button class="btn btn-primary btn-md" type="submit">${glyph('check','xs')}${t('om_ew_save')}</button></div></form>`;
 const pick=saved.length>1?`<select class="field" id="om-ew-pick">${saved.map(d=>`<option value="${esc(d.id)}">${esc(d.masked)} · ${esc(d.name)}</option>`).join('')}</select>`:'';
 const card=dest&&!ewEdit?`<div class="om-addr"><span class="tt"><small>${esc(t('om_ew_to',{m}))}</small><b class="mono">${esc(dest.masked)}</b><small>${esc(dest.name)}</small></span><button class="btn btn-soft btn-sm" id="om-ew-edit" type="button">${glyph('edit','xs')}${t('om_edit')}</button></div>${pick}`:add;
 let wd='';
 if(!w.enabled)wd=`<p class="om-note">${glyph('info','xs')}<span>${t('om_w_soon')}</span></p>`;
 else if(review)wd=`<div class="om-review"><h4 class="om-h4">${t('om_w_review')}</h4>
  <div class="om-rv-row"><span>${t('om_w_obs')}</span><b>${obs(review.units)} OBS</b></div>
  <div class="om-rv-row big"><span>${t('om_w_net')}</span><b>${esc(minorPeso(review.payout_minor))}</b></div><div class="om-rv-row"><span>${t('om_w_to')}</span><b class="mono">${esc(review.destination)}</b></div>
  <div class="om-rv-row"><span>${t('om_ew_name')}</span><b>${esc(review.name||'')}</b></div><div class="om-rv-row"><span>${t('om_method')}</span><b>${esc(review.method)}</b></div>
  <p class="om-note subtle">${glyph('shield','xs')}<span>${esc(t('om_ew_note',{m:review.method}))}</span></p>${big(review.remainder_units)>0n?`<p class="om-note subtle">${t('om_w_remainder',{n:obs(review.remainder_units)})}</p>`:''}
  <div class="res-actions"><button class="btn btn-soft btn-md" id="om-wback" type="button">${t('back')}</button><button class="btn btn-primary btn-md" id="om-wgo" type="button">${glyph('send','xs')}${t('om_w_confirm')}</button></div></div>`;
 else wd=`<label class="om-field"><span>${t('om_w_amount')}</span><span class="om-in">${gemArt(false,24)}<input id="om-wamt" inputmode="decimal" autocomplete="off" placeholder="${esc(plain(minU,4))}"${dest?'':' disabled'}><button type="button" class="om-max" id="om-wmax"${dest?'':' disabled'}>${t('om_max')}</button></span><small id="om-wnote">${esc(minLine)}</small></label>
  <p class="om-ew-peso" id="om-ew-peso" aria-live="polite"></p><p class="om-err" id="om-werr" hidden></p><button class="btn btn-primary btn-lg btn-block" id="om-wrev" type="button" disabled>${glyph('wallet','xs')}${t('om_w_review')}</button><p class="om-note subtle">${glyph('shield','xs')}<span>${esc(t('om_ew_note',{m}))}</span></p>`;
 return head+card+wd;
}
function ewBind(host,review){
 const {t}=ctx,w=W,m=WM,E=w.ewallet||{};
 const saved=(w.ewallets||[]).filter(d=>d.method===m);let dest=saved[0]||null;
 const f=host.querySelector('#om-ew-f');
 if(f)f.onsubmit=e=>{e.preventDefault();const b=f.querySelector('[type=submit]'),err=host.querySelector('#om-ew-err');if(!f.reportValidity())return;
  ctx.pending(b,async()=>{const d=Object.fromEntries(new FormData(f));try{await ctx.api('wallet.save',{method:m,account:String(d.account||'').trim(),name:String(d.name||'').trim()});}catch(x){err.textContent=strip(x.message);err.hidden=false;return;}
   ctx.audio.play('coin');ewEdit=false;await walletLoad();});};
 host.querySelector('#om-ew-edit')?.addEventListener('click',()=>{ewEdit=true;walletPaint();});
 host.querySelector('#om-ew-cancel')?.addEventListener('click',()=>{ewEdit=false;walletPaint();});
 const sel=host.querySelector('#om-ew-pick');if(sel)sel.onchange=()=>{dest=saved.find(d=>d.id===sel.value)||dest;};
 const inp=host.querySelector('#om-wamt'),rev=host.querySelector('#om-wrev'),err=host.querySelector('#om-werr'),peso=host.querySelector('#om-ew-peso');
 if(inp&&rev){
  const avail=big(w.available),minU=big(E.min_units||'0');
  const read=()=>{const v=parseDec(inp.value,4);return v===null?null:v*1000n;};
  const paint=()=>{const u=read();let msg='';if(inp.value&&u===null)msg=t('om_conv_bad');else if(u!==null&&u>0n&&u<minU)msg=t('om_ew_min',{p:minorPeso(Number(E.min_php||20)*100),n:obs(minU,4)});else if(u!==null&&u>avail)msg=t('om_w_short');
   err.hidden=!msg;err.textContent=msg;if(peso)peso.textContent=u&&u>0n?'≈ '+pesoOf(u,E.rate_million):'';rev.disabled=!dest||!!msg||!u||u<=0n;};
  inp.oninput=paint;
  host.querySelector('#om-wmax').onclick=()=>{inp.value=plain(avail/1000n,4);paint();};
  rev.onclick=e=>ctx.pending(e.currentTarget,async()=>{const u=read();if(!u||!dest)return;walletPaint(await ctx.api('obs.withdraw.quote',{units:String(u),method:m,wallet_id:dest.id}));});
  paint();
 }
 host.querySelector('#om-wback')?.addEventListener('click',()=>walletPaint());
 host.querySelector('#om-wgo')?.addEventListener('click',e=>ctx.pending(e.currentTarget,async()=>{const r=await ctx.api('obs.withdraw.confirm',{id:review.id});ctx.audio.play('reward');ctx.toast(t('om_w_hand'),{art:'obsedian',silent:true});await load(true);await walletLoad();}));
}
function stName(s){const k='om_st_'+s,v=ctx.t(k);return v&&v!==k?v:s;}

// ---------------------------------------------------------------- receipts & terms
async function receipts(){
 const {openSheet,t}=ctx;
 openSheet({title:t('om_hist_title'),cls:'om-sheet',body:`<div class="om-sh" data-kind="hist" id="om-h"><div class="sx-sk" style="height:64px;border-radius:16px"></div><div class="sx-sk" style="height:64px;margin-top:8px;border-radius:16px"></div><div class="sx-sk" style="height:64px;margin-top:8px;border-radius:16px"></div></div>`});
 let h;try{h=await ctx.api('obs.history');}catch(e){const host=document.getElementById('om-h');if(host)ctx.loadError(host,e,receipts);return;}
 const host=document.getElementById('om-h');if(!host)return;
 const {art,esc,n}=ctx,ms=v=>Date.parse(String(v||'').replace(' ','T')+'Z');
 const rows=[...(h.mining||[]).map(r=>({at:Number(r.at_ms),k:'m',r})),...(h.conversions||[]).map(r=>({at:ms(r.at),k:'c',r})),...(h.withdrawals||[]).map(r=>({at:ms(r.created_at),k:'w',r}))].sort((a,b)=>b.at-a.at);
 const row=({at,k,r})=>{
  if(k==='m'){const boost=big(r.boost);return `<li>${gemArt(boost>0n,36)}<span class="tt"><b>${t('om_hist_mined')}${boost>0n?` <i class="om-tag-b">×5</i>`:''}</b><small>${esc(when(at))}</small></span><span class="v"><b>+${obs(big(r.earned)+boost)}</b><small>+${n(r.xp)} XP · +${n(r.global_score||0)} ${t('om_global_short')}</small></span></li>`;}
  if(k==='c')return `<li><span class="om-hl-ic">${art(r.from==='gold'?'gold':'points',30)}</span><span class="tt"><b>${t('om_hist_conv')}</b><small>${r.from==='gold'?ctx.countAsset('gold',r.debit)+' '+t('om_gold'):n(r.debit)+' '+t('om_points')} · ${esc(when(at))}</small></span><span class="v"><b>+${obs(r.credit)}</b><small>OBS</small></span></li>`;
  return `<li><span class="om-hl-ic">${USDT_IC}</span><span class="tt"><b>${t('om_withdraw')} · ${esc(stName(r.status))}</b><small>${esc(r.address_masked)} · ${esc(when(at))}</small></span><span class="v"><b>−${obs(r.units)}</b><small>${usdt(r.net_micro)}</small></span></li>`;
 };
 host.innerHTML=rows.length?`<ul class="om-hl">${rows.map(row).join('')}</ul>`:`<div class="om-empty">${gemArt(false,64)}<p>${t('om_hist_empty')}</p></div>`;
}
/** "How it works" as five visual slides (owner, 2026-11-12: a visual example, not a wall of text). The exact terms
 *  stay one tap away under "Rules & limits". */
function help(){
 const {helpSheet,t,esc,art,glyph,n}=ctx,T=st?.terms||{},S=ctx.state(),cur=S?.fx?.usable?S.fx.currency:'USD',m=st?.mining||{},b=st?.boost||{},r=st?.rates||{};
 const daily=T.daily_minutes??100,full=T.full_minutes??50,segs=20,on=Math.round(segs*full/Math.max(1,daily)),bm=Math.max(1,Math.round((b.seconds??180)/60));
 const gem=(boost,s)=>`<img class="omv-gem${boost?' b':''}" src="${esc(src(boost))}" alt="" width="${s}" height="${s}" draggable="false">`;
 const tile=(g,label)=>`<span class="omv-tile">${glyph(g)}<small>${esc(label)}</small></span>`;
 const v1=`<div class="gv-om omv omv-1">${tile('play',t('om_v_ad'))}<b class="omv-op">+</b>${tile('gift',t('om_v_task'))}<b class="omv-op">=</b><span class="omv-res">${gem(false,62)}<i>${glyph('clock','xs')}5:00</i></span></div>`;
 const v2=`<div class="gv-om omv omv-2"><span class="omv-orbit"></span>${gem(false,78)}<svg class="omv-pace" viewBox="0 0 120 36" aria-hidden="true"><path d="M2 28C12 10 22 30 34 18S56 6 68 20 92 10 104 16 114 12 118 12"/></svg><span class="omv-xp">+${m.xp_min??5}–${m.xp_max??10} XP</span></div>`;
 const v3=`<div class="gv-om omv omv-3"><div class="omv-bar">${Array.from({length:segs},(_,i)=>`<i class="${i<on?'on':'half'}" style="--i:${i}"></i>`).join('')}</div><div class="omv-lab"><span>0</span><span>${full} min</span><span>${daily} min</span></div><div class="omv-leg"><span class="on">${esc(t('om_v_full'))}</span><span class="half">${esc(t('om_v_half'))}</span></div><span class="omv-ads">${glyph('play','xs')}${esc(t('om_v_ads',{n:T.high_ads??30}))}</span></div>`;
 const v4=`<div class="gv-om omv omv-4"><div class="omv-mins">${Array.from({length:bm},()=>`<span class="omv-min"><i>${glyph('play','xs')}${glyph('gift','xs')}</i><small>1 min</small></span>`).join('')}</div><b class="omv-op">→</b><span class="omv-res b">${gem(true,62)}<i>${glyph('bolt','xs')}×${b.multiplier??5} · ${bm}:00</i></span></div>`;
 const row=(left,right)=>`<span class="omv-cv"><span class="l">${left}</span><b class="omv-op">→</b><span class="r">${right}</span></span>`;
 const v5=`<div class="gv-om omv omv-5">${row(`${art('points',22)}<b>${n(r.points_per_obs??12500)}</b>`,`${gem(false,24)}<b>1</b>`)}${row(`${art('gold',22)}<b>1,000</b>`,`${gem(false,24)}<b>${n(1000/Math.max(1,r.gold_per_obs??125),4)}</b>`)}${row(`${gem(false,24)}<b>100</b>`,`${USDT_IC}<b>$1</b><small>TON</small>`)}</div>`;
 helpSheet({title:t('om_help_title'),steps:[{vis:v1,t:t('om_v1t'),d:t('om_v1d')},{vis:v2,t:t('om_v2t'),d:t('om_v2d')},{vis:v3,t:t('om_v3t',{m:daily}),d:t('om_v3d',{f:full,a:T.high_ads??30})},{vis:v4,t:t('om_v4t',{n:b.daily??3}),d:t('om_v4d',{m:bm})},{vis:v5,t:t('om_v5t'),d:t('om_v5d')}],
  rules:[{t:t('om_rules'),html:`<ul><li>${esc(t('om_h3d',{m:daily,f:full,b:obs(T.base_units??1000000,2),a:T.high_ads??30}))}</li>${(T.max_minutes??0)>daily?`<li>${esc(t('om_h3e',{d:daily,m:T.max_minutes}))}</li>`:''}${T.busy_guard?`<li>${esc(t('om_h3f'))}</li>`:''}<li>${esc(t('om_r1'))}</li><li>${esc(t('om_r2'))}</li><li>${esc(t('om_r3'))}</li><li>${esc(t('om_r4'))}</li><li>${esc(t('om_local_note',{c:cur}))}</li></ul>`}]});
}
/** Points / Gold → Obsidian from anywhere: the "Change Points to Gold" and "Change Gold to Blue" sheets link here. */
/** opts.from==='change' (2026-11-13): opened from the Points or Gold change sheet — the source is fixed, so the sheet
 *  shows that sheet's destination switch (Gold | Obsidian or Blue | Obsidian) instead of the Points | Gold tabs. */
export async function convertSheet(asset='points',opts={}){
 convAsset=asset==='gold'?'gold':'points';
 convFrom=opts&&opts.from==='change'?'change':null;
 if(convFrom&&!convMoney){try{convMoney=await ctx.view('money');}catch{convFrom=null;}}
 if(!st?.rates){try{const s=await ctx.api('obs.state');if(!st)st=s;else st.rates=s.rates;}catch{}}
 convert();
}
/** The Convert page's Obsidian tab (2026-11-14): the same Points / Gold → OBS form, inline in `host` (no sheet). */
export async function convertInto(host,asset='points'){
 if(!host)return;
 if(!st?.rates){try{const s=await ctx.api('obs.state');if(!st)st=s;else st.rates=s.rates;}catch{}}
 if(!host.isConnected)return;
 host.innerHTML=`<div class="om-sh" data-kind="conv" id="om-c"></div><button class="btn btn-primary btn-lg btn-block om-inline-go" id="om-crev" type="button" disabled>${ctx.t('om_review')}</button>`;
 convPaint({host:host.querySelector('#om-c'),go:host.querySelector('#om-crev'),inline:true,asset:asset==='gold'?'gold':'points'});
}
/** The Obsidian wallet (balance, USDT withdrawal, receipts) — opened from the main Wallet page's Redeem button. */
export function walletSheet(){wallet();}

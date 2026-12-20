// Spin Wheel: tickets → spins on a funded wheel. The server draws every result
// (WheelService); this view only animates to it. While the server answers, the wheel already spins, then it eases
// onto the drawn slice. Ticks follow the slices passing the pointer, with sound, haptics and a win reveal.
let ctx,st=null,busy=false,rot=0,tab='top',tick=0,coolUntil=0;
/** m:ss for the 2-minute video cooldown (2026-10-29). */
const mmss=ms=>{const s=Math.max(0,Math.ceil(ms/1000));return Math.floor(s/60)+':'+String(s%60).padStart(2,'0');};
export function init(c){ctx=c;}
const TAU=360;
const rid=()=>{const a=new Uint8Array(16);crypto.getRandomValues(a);return [...a].map(b=>b.toString(16).padStart(2,'0')).join('');};
// The jackpot slice shows the live pool, or the 100 Blue its round is building (2026-10-30: no locks on the wheel).
const jackShown=()=>st?.jackpot?.show_blue_micro??st?.jackpot?.blue_micro??0;
const amountOf=s=>{const {countAsset,n}=ctx;if(s.kind==='points'||s.kind==='iron')return n(s.amount);if(s.kind==='gold')return countAsset('gold',s.amount);if(s.kind==='blue'||s.kind==='item')return countAsset('blue',s.amount);if(s.kind==='jackpot')return countAsset('blue',jackShown());if(s.kind==='ticket')return '+'+s.amount;return '';};
const unitOf=s=>({points:'points',iron:'irons',gold:'gold',blue:'blue',item:'blue',jackpot:'blue',ticket:'wh_tickets'}[s.kind]||'');
const iconOf=s=>s.icon||({points:'points',iron:'iron',gold:'gold',blue:'blue',jackpot:'blue',ticket:'ticket',item:'blue'}[s.kind]);
const pct=ppm=>{const v=Number(ppm||0)/10000;return v>=1?v.toFixed(v>=10?0:1)+'%':v>=0.01?v.toFixed(2)+'%':v>0?v.toFixed(3)+'%':'0%';};
// Presentation only: fixed default percentages, independent of the server's draw and funding state.
const DEFAULT_ODDS={gold25a:'5%',wdp:'0.01%',pts250a:'43.593%',starlight:'0.004%',iron100:'2%',gold25b:'5%',jackpot:'0.3%',pts250b:'43.593%',blue3:'0.5%'};
const displayOdds=x=>DEFAULT_ODDS[x.key]||({gold:'5%',item:'0.01%',points:'43.593%',iron:'2%',jackpot:'0.3%',blue:'0.5%',ticket:'1%'}[x.kind]||'0.01%');
function left(iso){const ms=Date.parse(iso)-Date.now()-(st?.skew||0),s=Math.max(0,Math.floor(ms/1000)),d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60);return d?`${d}d ${h}h`:h?`${h}h ${m}m`:`${m}m ${s%60}s`;}
const ago=iso=>{const s=Math.max(0,(Date.now()-Date.parse(String(iso).replace(' ','T')+'Z'))/1000);return s<60?ctx.t('now')||'now':s<3600?Math.floor(s/60)+'m':s<86400?Math.floor(s/3600)+'h':Math.floor(s/86400)+'d';};

// ---------------------------------------------------------------- wheel artwork (inline SVG)
function wheelAmount(s){const {artSrc,esc}=ctx,blue=s.kind==='item';return `${blue?`<image class="wh-blue-unit" href="${esc(artSrc('blue')||'images/icons/bluediamond.ico')}" x="166" y="36" width="18" height="18" preserveAspectRatio="xMidYMid meet"/>`:''}<text class="wh-amt" x="${blue?211:200}" y="54" text-anchor="middle">${esc(amountOf(s))}</text>`;}
function wheelSvg(slices){
 const {artSrc,esc}=ctx,n=slices.length,seg=TAU/n,R=184,cx=200,cy=200;
 const pt=(a,r)=>{const t=(a-90)*Math.PI/180;return [cx+r*Math.cos(t),cy+r*Math.sin(t)];};
 const wedge=i=>{const a0=i*seg-seg/2,a1=i*seg+seg/2,[x0,y0]=pt(a0,R),[x1,y1]=pt(a1,R);return `M${cx} ${cy}L${x0.toFixed(2)} ${y0.toFixed(2)}A${R} ${R} 0 ${seg>180?1:0} 1 ${x1.toFixed(2)} ${y1.toFixed(2)}Z`;};
 const fill=(s,i)=>s.kind==='jackpot'?'url(#whJ)':s.kind==='item'?'url(#whI)':s.kind==='iron'?'url(#whS)':i%2?'url(#whB)':'url(#whA)';
 const icon=(s)=>{const src=artSrc(iconOf(s));return src?`<image href="${esc(src)}" x="-27" y="-27" width="54" height="54" preserveAspectRatio="xMidYMid meet"/>`:`<circle r="22" fill="rgba(255,255,255,.12)"/>`;};
 const leds=Array.from({length:24},(_,i)=>{const [x,y]=pt(i*15,194);return `<circle class="wh-led" style="--i:${i}" cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="3.6"/>`;}).join('');
 return `<svg class="wh-svg" viewBox="0 0 400 400" aria-hidden="true"><defs>
  <radialGradient id="whA" cx="50%" cy="50%" r="60%"><stop offset="0" stop-color="#3F2FA6"/><stop offset="1" stop-color="#22175F"/></radialGradient>
  <radialGradient id="whB" cx="50%" cy="50%" r="60%"><stop offset="0" stop-color="#7B67F5"/><stop offset="1" stop-color="#4B37C9"/></radialGradient>
  <radialGradient id="whI" cx="50%" cy="50%" r="62%"><stop offset="0" stop-color="#9A5CF0"/><stop offset="1" stop-color="#4A1F8F"/></radialGradient>
  <radialGradient id="whJ" cx="50%" cy="50%" r="62%"><stop offset="0" stop-color="#3EC8FF"/><stop offset="1" stop-color="#1550C8"/></radialGradient>
  <radialGradient id="whS" cx="50%" cy="50%" r="62%"><stop offset="0" stop-color="#7C8BB0"/><stop offset="1" stop-color="#2E3A5E"/></radialGradient>
  <linearGradient id="whRim" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFE7A0"/><stop offset=".5" stop-color="#F3B33D"/><stop offset="1" stop-color="#B86A12"/></linearGradient>
 </defs>
 <circle cx="200" cy="200" r="198" fill="url(#whRim)"/><circle cx="200" cy="200" r="188" fill="#160F43"/>
 ${slices.map((s,i)=>`<path class="wh-slice" d="${wedge(i)}" fill="${fill(s,i)}"/>`).join('')}
 ${slices.map((s,i)=>{const [x,y]=pt(i*seg-seg/2,R);return `<line x1="200" y1="200" x2="${x.toFixed(1)}" y2="${y.toFixed(1)}" class="wh-sep"/>`;}).join('')}
 ${slices.map((s,i)=>`<g transform="rotate(${(i*seg).toFixed(3)} 200 200)"><g class="wh-lab${s.kind==='jackpot'?' jp':''}" transform="translate(200 ${200-106})">${icon(s)}</g>${wheelAmount(s)}</g>`).join('')}
 <circle cx="200" cy="200" r="188" fill="none" stroke="rgba(255,255,255,.14)" stroke-width="2"/>
 ${leds}
 </svg>`;
}

// ---------------------------------------------------------------- page
export async function wheel(){
 const {page,t}=ctx;
 page({title:t('wh_title'),help:help,active:'wheel',body:`<div class="wh" id="wh"><div class="wh-stage sk"><div class="sx-sk" style="height:340px;border-radius:50%"></div></div><div class="sx-sk" style="height:120px"></div></div>`});
 clearInterval(tick);ctx.onRouteChange(()=>{clearInterval(tick);busy=false;});
 await load();
}
async function load(){
 const host=document.getElementById('wh');
 try{st=await ctx.api('wheel');st.skew=Date.parse(st.server_time)-Date.now();}catch(e){if(host)ctx.loadError(host,e,load);return;}
 if(!document.getElementById('wh'))return;
 paint();
}
function paint(){
 const {art,glyph,esc,t,n,countAsset}=ctx,host=document.getElementById('wh');if(!host||!st)return;
 const s=st,nt=s.next_ticket,jp=s.jackpot,big=Math.max(0,s.pity_target-s.pity);
 // The next ticket as one plain line (operator 2026-10-31): "Watch ads 1/2 = +1 ticket", not a row of boxes.
 const adsDone=nt.ads_done??Math.floor(nt.watched/2);
 const pairs=`<span class="ad-eq" role="img" aria-label="${esc(t('wh_eq_ads',{a:adsDone,b:nt.ads}))} = +1">${glyph('video','xs')}<b>${t('wh_eq_ads',{a:n(adsDone),b:n(nt.ads)})}</b><i class="op">=</i><b class="r">+1</b>${art('ticket',16)}</span>`;
 const capped=nt.tickets_today>=nt.cap;coolUntil=(s.ad_wait||0)>0?Date.now()+s.ad_wait*1000:0;const cooling=coolUntil>Date.now();
 const g=s.goal_tickets,goal=(k,route)=>{const claimed=g[k+'_claimed'],ready=g[k+'_ready'];return `<button class="wh-goal${claimed?' done':ready?' ready':''}" data-go="${route}"><span class="wh-goal-ic">${art(k==='daily'?'daily-goals':'weekly-goals',22)}</span><span><b>+${g[k]} ${art('ticket',14)}</b><small>${t('wh_'+k)}</small></span>${claimed?glyph('check','xs'):ready?`<em>${t('wh_ready')}</em>`:glyph('chevron','xs')}</button>`;};
 host.innerHTML=`
 <div class="wh-grid">
 <section class="wh-main">
  <div class="wh-stats">
   <button class="wh-stat tk" data-scroll="tk" aria-label="${t('wh_tickets')}"><span class="ic">${art('ticket',30)}</span><b id="wh-tk-n">${n(s.tickets)}</b><small>${t('wh_tickets')}</small></button>
   <div class="wh-stat pity" style="--p:${Math.round(s.pity/s.pity_target*100)}" title="${esc(t('wh_guar_note',{n:s.pity_target}))}"><span class="ring"><span class="ic">${art('blue',22)}</span></span><b>${big<=1?t('wh_big_now'):t('wh_big_in',{n:big})}</b><small>${s.pity}/${s.pity_target}</small></div>
   <button class="wh-stat jp${jp.live?' live':''}" data-tab="odds" aria-label="${t('wh_jackpot')}"><span class="ic">${art('blue',30)}</span><b>${countAsset('blue',jackShown())}</b><small>${jp.live?`<i class="wh-live">${t('wh_live')}</i>`:t('wh_jackpot')}</small></button>
  </div>
  <div class="wh-stage" id="wh-stage">
   <div class="wh-halo" aria-hidden="true"></div>
   <div class="wh-wheel" id="wh-wheel"><div class="wh-rot" id="wh-rot" style="transform:rotate(${rot}deg)">${wheelSvg(s.slices)}</div>
    <div class="wh-pointer" id="wh-pointer" aria-hidden="true"><i></i></div>
    <button class="wh-hub" id="wh-hub" aria-label="${t('wh_spin')}"><span class="wh-hub-in"><b>${t('wh_spin')}</b><small>${art('ticket',14)}${n(s.tickets)}</small></span></button>
   </div>
  </div>
  <button class="btn btn-primary btn-lg btn-block wh-go${s.tickets?'':' is-empty'}" id="wh-go">${s.tickets?`${glyph('refresh')}<span>${t('wh_spin')}</span><span class="wh-go-n">${art('ticket',20)}×${n(s.tickets)}</span>`:`${glyph('video')}<span>${t('wh_get')}</span>`}</button>
 </section>
 <section class="wh-side">
  <div class="wh-card wh-tk" id="wh-tk">
   <div class="wh-tk-top"><span class="wh-tk-ic">${art('ticket',34)}</span><span class="tt"><b>${t('wh_next',{n:nt.cycle_pos+1})}</b><small>${glyph('video','xs')}${t('wh_pair')}</small></span><span class="wh-tk-today${capped?' cap':''}">${t('wh_today',{a:nt.tickets_today,b:nt.cap})}</span></div>
   <div class="wh-tk-row">${pairs}<button class="btn btn-primary btn-sm wh-watch" id="wh-watch" ${capped||!s.ads_ready||cooling?'disabled':''}>${glyph(cooling&&!capped?'timer':'video')}${capped?t('wh_done_today'):cooling?`<span id="wh-cd">${t('wh_next_in',{t:mmss(coolUntil-Date.now())})}</span>`:t('wh_watch')}</button></div>
   <div class="wh-goals">${goal('daily','goals/daily')}${goal('weekly','goals/weekly')}</div>
  </div>
  <div class="wh-card wh-tabs-card">
   <div class="wh-tabs" role="tablist">${[['top','trophy'],['wins','sparkle'],['odds','chart'],['mine','history']].map(([k,gl])=>`<button role="tab" data-tab="${k}" aria-selected="${tab===k}">${k==='top'?art('trophy',18):glyph(gl,'xs')}<span>${t('wh_tab_'+k)}</span></button>`).join('')}</div>
   <div class="wh-panel" id="wh-panel">${panel()}</div>
  </div>
  <div id="wh-task"></div>
 </section>
 </div>`;
 ctx.wire(host);
 host.querySelector('#wh-hub').onclick=()=>spin();host.querySelector('#wh-go').onclick=()=>s.tickets?spin():watch();
 const w=host.querySelector('#wh-watch');if(w)w.onclick=()=>watch();
 host.querySelectorAll('[data-tab]').forEach(b=>b.onclick=()=>{tab=b.dataset.tab;host.querySelectorAll('[role=tab]').forEach(x=>x.setAttribute('aria-selected',String(x.dataset.tab===tab)));document.getElementById('wh-panel').innerHTML=panel();ctx.audio.play('tap');if(b.classList.contains('wh-stat'))document.querySelector('.wh-tabs-card')?.scrollIntoView({behavior:'smooth',block:'nearest'});});
 host.querySelectorAll('[data-go]').forEach(b=>b.onclick=()=>ctx.go(b.dataset.go));
 host.querySelector('[data-scroll="tk"]').onclick=()=>document.getElementById('wh-tk')?.scrollIntoView({behavior:'smooth',block:'center'});
 clearInterval(tick);tick=setInterval(()=>{const el=document.getElementById('wh-ends');if(!el)return clearInterval(tick);el.textContent=left(st.window.ends_at);
  if(coolUntil){const ms=coolUntil-Date.now(),cd=document.getElementById('wh-cd');if(ms<=0){coolUntil=0;if(!busy)paint();}else if(cd)cd.textContent=ctx.t('wh_next_in',{t:mmss(ms)});}},1000);
 import('../partner-task.js?v='+window.PALD_PUBLIC.version).then(m=>m.mount(document.getElementById('wh-task'),ctx,{compact:true,slot:1,scope:'wheel'})).catch(()=>{});
}
function panel(){
 const {art,esc,t,n,countAsset,glyph}=ctx,s=st;
 if(tab==='top'){const w=s.window,ld=s.last_draw;
  return `<div class="wh-top-head"><span>${glyph('clock','xs')}<b id="wh-ends">${left(w.ends_at)}</b></span><span>${n(w.spins)} ${t('wh_spins')} · ${n(w.players)} ${glyph('users','xs')}</span></div>
   ${ld?`<p class="wh-draw">${art('blue',16)}<span>${esc(t('wh_last_draw',{name:ld.self?t('wh_you'):ld.name,p:countAsset('blue',ld.blue_micro)+' '+t('blue'),s:n(ld.winner_spins),t:n(ld.spins)}))}</span></p>`:''}
   ${w.top.length?`<ol class="wh-rank">${w.top.map(r=>`<li class="${r.self?'me':''}"><span class="wh-rank-position">${r.rank<=3?['🥇','🥈','🥉'][r.rank-1]:r.rank}</span><b>${esc(r.self?t('wh_you'):r.name)}</b><span class="wh-rank-spins">${n(r.spins)} ${t('wh_spins')}</span><span class="wh-rank-chance">${pct(r.chance_ppm)}</span></li>`).join('')}</ol>`:`<p class="wh-empty">${art('ticket',40)}<span>${t('wh_no_spins')}</span></p>`}
   ${w.excluded?`<p class="wh-mine">${t('wh_you')} · ${n(w.my_spins)} ${t('wh_spins')} · ${t('wh_excluded')}</p>`:w.my_spins&&!w.my_rank?`<p class="wh-mine">${t('wh_you')} · ${n(w.my_spins)} ${t('wh_spins')} · ${pct(w.spins?Math.round(w.my_spins*1e6/w.spins):0)}</p>`:''}
   <p class="wh-note">${glyph('info','xs')}<span>${t('wh_draw_rule')}</span></p>`;}
 if(tab==='wins')return s.recent.length?`<ul class="wh-feed">${s.recent.map(r=>`<li class="${r.big?'big':''}${r.self?' me':''}">${art(r.kind==='jackpot'?'blue':r.icon||'points',28)}<span class="tt"><b>${esc(r.self?t('wh_you'):r.name)}</b><small>${esc(r.kind==='jackpot'?t('wh_jackpot'):r.label)}</small></span><span class="v">+${prizeText(r)}</span><time>${ago(r.at)}</time></li>`).join('')}</ul>`:`<p class="wh-empty">${art('trophy',40)}<span>${t('wh_no_wins')}</span></p>`;
 // Default display percentages only; actual draw probabilities stay server-side.
 if(tab==='odds')return `<ul class="wh-odds">${s.slices.map(x=>`<li>${art(iconOf(x),26)}<span class="tt"><b>${esc(x.kind==='jackpot'?`${x.label} · ${countAsset('blue',jackShown())} ${t('blue')}`:x.label)}</b></span><span class="v">${displayOdds(x)}</span></li>`).join('')}</ul><p class="wh-note">${glyph('shield','xs')}<span>${t('wh_guar_note',{n:s.pity_target})} ${t('wh_odds_note')}</span></p>`;
 return s.history.length?`<ul class="wh-feed">${s.history.map(r=>`<li class="${r.big?'big':''}">${art(r.kind==='jackpot'?'blue':r.icon||'points',28)}<span class="tt"><b>${esc(r.kind==='jackpot'?t('wh_jackpot'):r.label)}</b><small>${r.outcome==='guarantee'?t('wh_guaranteed'):''}</small></span><span class="v">+${prizeText(r)}</span><time>${ago(r.at)}</time></li>`).join('')}</ul>`:`<p class="wh-empty">${art('ticket',40)}<span>${t('wh_no_mine')}</span></p>`;
}
function prizeText(r){const {countAsset,n,art}=ctx;if(r.kind==='points')return n(r.amount)+art('points',13);if(r.kind==='iron')return n(r.amount)+art('iron',13);if(r.kind==='gold')return countAsset('gold',r.amount)+art('gold',13);if(r.kind==='ticket')return r.amount+art('ticket',13);return countAsset('blue',r.amount)+art('blue',13);}

// ---------------------------------------------------------------- spin
async function spin(){
 const {api,t,toast,audio}=ctx;
 if(busy)return;if(!st?.tickets){toast(t('wh_need_ticket'));document.getElementById('wh-tk')?.scrollIntoView({behavior:'smooth',block:'center'});ctx.audio.play('error');return;}
 busy=true;document.getElementById('wh')?.classList.add('spinning');
 const go=document.getElementById('wh-go');if(go){go.disabled=true;go.innerHTML=`${ctx.glyph('refresh')}<span>${t('wh_spinning')}</span>`;}
 // Never await audio here: AudioContext.resume() can wait for a user gesture forever. The engine unlocks on every tap.
 audio.unlock?.().catch?.(()=>{});audio.play('spin');
 const n=st.slices.length,seg=TAU/n,el=document.getElementById('wh-rot'),ptr=document.getElementById('wh-pointer');
 let angle=rot,vel=0,last=performance.now(),lastIdx=Math.floor((angle+seg/2)/seg),result=null,error=null,stopAt=null;
 const V=1080; // °/s cruise
 const id=rid();
 const ask=async()=>{for(let i=0;i<2;i++){try{return await api('wheel.spin',{id});}catch(e){if(i===0&&['NETWORK','TIMEOUT','INVALID_RESPONSE'].includes(e.code))continue;throw e;}}};
 const req=ask().then(r=>{result=r;},e=>{error=e;});
 await new Promise(resolve=>{
  const frame=now=>{const dt=Math.min(.05,(now-last)/1000);last=now;
   if(!stopAt){vel=Math.min(V,vel+V*dt*2.4);angle+=vel*dt;
    if((result||error)&&vel>=V*.98){
     // Ease from the current angle and speed onto the drawn slice: cubic ease-out, initial speed = cruise speed.
     let target;if(result){const k=result.spin.slot,jitter=(Math.random()-.5)*seg*.62;const base=-k*seg+jitter;target=angle+((base-angle)%TAU+TAU)%TAU+TAU*4;}else target=angle+TAU*1.2;
     const dist=target-angle,dur=Math.max(1.8,3*dist/Math.max(1,vel));stopAt={from:angle,dist,dur,t0:now};
    }
   }else{const p=Math.min(1,(now-stopAt.t0)/1000/stopAt.dur),e=1-Math.pow(1-p,3);angle=stopAt.from+stopAt.dist*e;if(p>=1){el.style.transform=`rotate(${angle}deg)`;rot=angle%TAU;el.style.transform=`rotate(${rot}deg)`;return resolve();}}
   el.style.transform=`rotate(${angle}deg)`;
   const idx=Math.floor((angle+seg/2)/seg);if(idx!==lastIdx){lastIdx=idx;audio.play('wtick');ptr?.classList.remove('kick');void ptr?.offsetWidth;ptr?.classList.add('kick');}
   requestAnimationFrame(frame);};
  requestAnimationFrame(frame);
 });
 await req;busy=false;document.getElementById('wh')?.classList.remove('spinning');
 if(error){ctx.toast(error.message,{tone:'error'});await load();return;}
 const r=result;Object.assign(st,{tickets:r.tickets,spins:r.spins,pity:r.pity});const S=ctx.state();if(S){S.balances=r.balances;if(S.wheel)S.wheel.tickets=r.tickets;}
 win(r);
 load();
}
function win(r){
 const {openSheet,closeSheet,art,t,esc,audio,haptic,go,glyph}=ctx,sp=r.spin,slice=st.slices[sp.slot]||{},jack=sp.kind==='jackpot',big=sp.big||jack;
 audio.play(jack?'jackpot':big?'reward':'coin');haptic?.('ok');
 const icon=jack?'blue':iconOf(slice),amount=sp.kind==='points'||sp.kind==='iron'?ctx.n(sp.amount):sp.kind==='gold'?ctx.countAsset('gold',sp.amount):sp.kind==='ticket'?sp.amount:ctx.countAsset('blue',sp.amount);
 const unit=sp.kind==='ticket'?t('wh_tickets'):sp.kind==='iron'?t('irons'):t(sp.kind==='item'||jack?'blue':sp.kind);
 const conf=big?Array.from({length:22},(_,i)=>`<i style="--x:${(i*16.5)%100}%;--d:${(i%7)*.08}s;--h:${(i*47)%360}"></i>`).join(''):'';
 openSheet({title:'',cls:'wh-win-sheet',body:`<div class="whw${big?' big':''}${jack?' jack':''}"><div class="whw-rays" aria-hidden="true"></div><div class="whw-conf" aria-hidden="true">${conf}</div><b class="whw-k">${jack?t('wh_jackpot_won'):t('wh_won')}</b><span class="whw-art">${art(icon,118)}</span><div class="whw-amt">+${amount}<small>${esc(unit)}</small></div>${sp.kind==='item'||jack?`<p>${esc(sp.kind==='item'?slice.label:t('wh_jackpot'))}</p>`:''}${sp.outcome==='guarantee'?`<span class="tag gold">${glyph('shield','xs')}${t('wh_guaranteed')}</span>`:''}</div>`,
  foot:`<div class="res-actions">${sp.kind==='item'?`<button class="btn btn-soft btn-md" id="whw-redeem">${art('mlbb',18)}${t('wh_redeem_now')}</button>`:`<button class="btn btn-soft btn-md" data-x="close">${t('wh_close')}</button>`}<button class="btn btn-primary btn-md" id="whw-again" ${r.tickets?'':'disabled'}>${glyph('refresh')}${t('wh_again')} · ${art('ticket',16)}${r.tickets}</button></div>`});
 document.getElementById('whw-again').onclick=()=>{closeSheet();setTimeout(spin,260);};
 const rd=document.getElementById('whw-redeem');if(rd)rd.onclick=()=>{closeSheet();go('redeem/mlbb/'+(slice.item||''));};
}

// ---------------------------------------------------------------- tickets from videos
/** One tap = two videos (Monetag, then AdsGram) = one wheel ad toward the next ticket. */
async function watch(){
 const {api,toast,t,pending,audio,watchPair}=ctx,btn=document.getElementById('wh-watch');
 if(coolUntil>Date.now()){toast(t('wh_next_in',{t:mmss(coolUntil-Date.now())}),{art:'ad'});return;}
 if(!btn||btn.disabled)return;
 await pending(btn,async()=>{
  const before=st?.tickets||0;
  const p=await watchPair(()=>api('wheel.ad'),{requestVar:'wheel'});
  if(!p.ok){toast(p.half?t('pair_half'):(p.error?.message||t('wh_not_confirmed')));if(p.half)await load();return;}
  await load();
  if((st?.tickets||0)>before){audio.play('ticket');toast(t('wh_ticket_added'),{art:'ticket',silent:true});const chip=document.querySelector('.wh-stat.tk');chip?.classList.add('pop');setTimeout(()=>chip?.classList.remove('pop'),900);}
  else{audio.play('tap');toast(t('wh_video_ok'),{art:'ad',silent:true});}
  ctx.refresh().catch(()=>{});
 });
}

// ---------------------------------------------------------------- how it works
function help(){
 const {helpSheet,t}=ctx,c=st?.next_ticket?.cap??10;
 helpSheet({title:t('wh_title'),steps:[{vis:'flow:ad>ticket',t:t('wh_h1'),d:t('wh_h1d')},{vis:'pop:ticket:+5',t:t('wh_h2'),d:t('wh_h2d')},{vis:'pop:points:250',t:t('wh_h3'),d:t('wh_h3d')},{vis:'pop:blue:10',t:t('wh_h4'),d:t('wh_h4d')},{vis:'pop:blue:LIVE',t:t('wh_h5'),d:t('wh_h5d')}],
  rules:[{t:t('wh_r_limits'),html:`<ul><li>${t('wh_r_l1',{n:c})}</li><li>${t('wh_r_l2')}</li><li>${t('wh_r_l3')}</li><li>${t('wh_r_l4',{m:Math.max(1,Math.round((st?.ad_cooldown??120)/60))})}</li></ul>`},{t:t('wh_tab_odds'),html:st?`<table>${st.slices.map(x=>`<tr><td>${ctx.esc(x.label)}</td><td>${displayOdds(x)}</td></tr>`).join('')}</table><p>${t('wh_odds_note')}</p>`:''},{t:t('wh_r_fair'),html:`<p>${t('wh_r_f3')}</p>`}]});
}

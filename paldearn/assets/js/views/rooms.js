// Room Ranking (Key Rooms, 2026-10-29; redesigned 2026-10-30). A daily ranking for Level 10+ players,
// available from the shared Rankings tabs. Eight 3-hour rooms a day (Manila); one room a day per player: JOIN the open
// room first (before that there is no video button and no key), then room ads (one tap = Monetag + AdsGram = 1 ad)
// collect keys at a rising cost. 3 keys put you in the room's ranking and when the room closes the top 10 by keys win:
// the default prizes (5, 4, 3, 2, 1, 0.5, 0.4, 0.3, 0.2, 0.1 Blue + Iron), reserved when the room opens, plus an equal
// share of what this room's own ads add (1,000 ads = the Watch Value, $0.60 by default).
// Page: status chips (my keys, next ad) · the live room (its #1 prize, players, the Join / Watch action) · today's
// eight rooms as a grid with live/start countdowns · the live ranking · my earnings and record.
let ctx;
export function init(c){ctx=c;}
const pad=v=>String(v).padStart(2,'0');
const T=iso=>iso?Date.parse(iso):0;
let st=null,skew=0,tickT=0,pollT=0,leaving=true,watching=false,readyAt=0,inflight=false,keyTaskMounting=false,keyTaskChecking=false,roomTaskSdk=null,roomTaskInit=false,roomTaskPool=[];
const now=()=>Date.now()+skew;
const $=id=>document.getElementById(id);
const setText=(el,v)=>{if(el&&el.textContent!==v)el.textContent=v;};
function clock(ms){const s=Math.max(0,Math.ceil(ms/1000)),h=Math.floor(s/3600),m=Math.floor(s%3600/60),x=s%60;return h?`${h}:${pad(m)}:${pad(x)}`:`${m}:${pad(x)}`;}
/** hh:mm:ss for the room tiles: every tile counts the same way, so the grid reads like a departure board. */
function hms(ms){const s=Math.max(0,Math.ceil(ms/1000));return `${pad(Math.floor(s/3600))}:${pad(Math.floor(s%3600/60))}:${pad(s%60)}`;}
const hour=iso=>new Intl.DateTimeFormat(undefined,{timeZone:'Asia/Manila',hour:'numeric'}).format(new Date(iso));
const range=r=>`${hour(r.starts_at)}–${hour(r.ends_at)}`;
const dayLabel=d=>{try{return new Intl.DateTimeFormat(undefined,{month:'short',day:'numeric',timeZone:'UTC'}).format(new Date(d+'T00:00:00Z'));}catch{return d;}};
function blue(micro){const v=Number(micro||0)/1e6;return new Intl.NumberFormat(undefined,{maximumFractionDigits:v>=100?0:2}).format(v);}
function stop(){clearInterval(tickT);clearTimeout(pollT);tickT=0;pollT=0;}
const face=(p,size)=>ctx.pface({name:p.name,user_id:p.user_id,photo:p.photo,level:Math.max(1,Number(p.level||1))},size);
/** Gold, silver and bronze cups for the top 3, the number after that. */
function medal(rank){return rank<=3?`<span class="rr-medal m${rank}" aria-label="#${rank}">${ctx.art('trophy',22)}<b>${rank}</b></span>`:`<span class="rr-rank">${rank}</span>`;}
/** A prize: Blue always, Iron when the place has it — icons first. */
function prizeHtml(p,size=14){const {art,n}=ctx;return `<span class="rr-prize">${art('blue',size)}<b>${blue(p.blue_micro)}</b>${p.iron?`<em>${art('iron',size-1)}${n(p.iron)}</em>`:''}</span>`;}
const levelCrest=(level,size)=>ctx.levelFx(ctx.levelTier(level),size);

export async function rooms(){
 const {page,t}=ctx;stop();leaving=false;st=null;inflight=false;keyTaskMounting=false;keyTaskChecking=false;roomTaskInit=false;
 page({title:t('rooms_title'),help:howItWorks,body:`<div class="rr-ranking-hub">${ctx.rankTabs('rooms')}<div class="rr" id="rm"><div class="sk rr-sk1"></div><div class="sk rr-sk2"></div><div class="sk rr-sk3"></div></div></div>`});
 ctx.wireRankTabs($('rm').parentElement);
 const onVisible=()=>{if(!document.hidden&&!leaving)load();};document.addEventListener('visibilitychange',onVisible);
 ctx.onRouteChange(()=>{leaving=true;stop();document.removeEventListener('visibilitychange',onVisible);});
 await load();
 // Keep both task hosts inside the live room, beneath its ad action. The room renderer
 // updates stable sections so AdsGram's custom element is not disconnected on refresh.
 if(!leaving&&st?.enabled&&!st?.locked)try{const m=await import('../partner-task.js?v='+window.PALD_PUBLIC.version);await m.mount($('rr-task'),ctx,{compact:true,slot:2,scope:'room_ranking_bonus'});}catch{}
 roomTaskInit=true;if(!leaving)renderKeyTask();
}
async function load(){
 if(leaving||inflight)return;inflight=true;let s;
 try{s=await ctx.api('rooms');}catch(e){inflight=false;const el=$('rm');if(el&&!st)el.innerHTML=`<div class="notice bad">${ctx.glyph('info')}<span>${ctx.esc(e.message)}</span></div>`;schedule(10000);return;}
 inflight=false;if(leaving||!$('rm'))return;
 skew=T(s.now)-Date.now();st=s;render();
}
function schedule(ms){clearTimeout(pollT);if(!leaving)pollT=setTimeout(load,ms);}

function render(){
 const el=$('rm'),s=st,{t,art}=ctx;if(!el)return;
 if(!s.enabled){el.dataset.layout='closed';clearInterval(tickT);tickT=0;el.innerHTML=`<section class="rr-closed">${art('room',72)}<b>${t('rooms_off')}</b><small>${t('rooms_off_sub')}</small></section>`;return;}
 if(s.locked){const need=s.rules.min_level,level=s.me.level;el.dataset.layout='closed';clearInterval(tickT);tickT=0;el.innerHTML=`<section class="rr-closed rr-locked">${levelCrest(need,72)}<b>${t('rooms_level_need',{n:need})}</b><small>${t('rooms_level_you',{a:level,b:Math.max(0,need-level)})}</small><button class="btn btn-primary" type="button" data-route="levels">${t('rooms_level_go')}</button></section>`;ctx.wire(el);return;}
 const live=s.rooms[s.current];readyAt=Date.now()+(s.me.wait||0)*1000;
 if(el.dataset.layout!=='active'){
  el.dataset.layout='active';
  el.innerHTML=`<div id="rr-top"></div>
   <section class="rr-live" id="rr-live"><span class="rm-grid" aria-hidden="true"></span><div id="rr-hero"></div>
    <div class="rr-task-stack"><div class="rr-key-task-host" id="rr-key-task"></div><div class="pt-host" id="rr-task"></div></div>
   </section>
   <div id="rr-grid"></div><div id="rr-board"></div><div id="rr-earn"></div>`;
 }
 const liveHost=$('rr-live');if(liveHost)liveHost.dataset.state=s.me.joined?'in':s.me.can_join?'open':'shut';
 const top=$('rr-top'),heroHost=$('rr-hero'),gridHost=$('rr-grid'),boardHost=$('rr-board'),earnHost=$('rr-earn');
 if(top)top.innerHTML=topBar(s);
 if(heroHost)heroHost.innerHTML=hero(s,live);
 if(gridHost)gridHost.innerHTML=grid(s);
 if(boardHost)boardHost.innerHTML=board(s,live);
 if(earnHost)earnHost.innerHTML=earnings(s);
 wire();renderKeyTask();
 clearInterval(tickT);tickT=setInterval(tick,1000);tick();
 const ends=T(live.ends_at)-now();schedule(ends>0&&ends<20000?ends+2500:15000);
}
function keyTaskCard(task,body='',state='locked'){
 const {t,art}=ctx;const count=Number(task.progress||0);
 const detail=task.done?t('rooms_keytask_done'):task.unlocked?(task.available?t('rooms_keytask_ready'):t('rooms_keytask_unavailable')):t('rooms_keytask_locked');
 return `<section class="rr-keytask ${state}" aria-live="polite"><div class="rr-keytask-head"><img class="rr-keytask-logo" src="../images/adsgram.svg" alt="AdsGram" width="26" height="26"><span class="rr-keytask-title"><b>${t('rooms_keytask_title',{n:task.key_no})}</b><small>${detail}</small></span><b class="rr-keytask-count">${count}/1</b></div>${body?`<div class="rr-keytask-body">${body}</div>`:''}</section>`;
}
function loadRoomTaskSdk(url){
 if(window.customElements?.get('adsgram-task'))return Promise.resolve();if(roomTaskSdk)return roomTaskSdk;
 if(!/^https:\/\//.test(url||''))return Promise.reject(Error('sdk url'));
 roomTaskSdk=new Promise((resolve,reject)=>{const s=document.createElement('script');s.src=url;s.async=true;const timer=setTimeout(()=>{roomTaskSdk=null;reject(Error('sdk timeout'));},12000);
  s.onload=()=>{clearTimeout(timer);resolve();};s.onerror=()=>{clearTimeout(timer);roomTaskSdk=null;s.remove();reject(Error('sdk load'));};document.head.append(s);});return roomTaskSdk;
}
async function renderKeyTask(){
 const host=$('rr-key-task'),task=st?.me?.key_task;if(!host)return;
 if(!roomTaskInit)return;
 if(!st?.me?.joined||!task||!task.required){host.innerHTML='';host.dataset.key='';return;}
 // The block is not part of the identity: a lent block (2026-11-18) must not re-render (and re-arm) the open card.
 const identity=[st.rooms?.[st.current]?.id||0,task.key_no,task.done?1:0,task.unlocked?1:0,task.available?1:0].join(':');
 if(host.dataset.key===identity&&(host.querySelector('adsgram-task')||host.innerHTML||keyTaskMounting))return;
 if(keyTaskMounting)return;host.dataset.key=identity;
 if(task.done){host.innerHTML=keyTaskCard(task,'','done');return;}
 if(!task.unlocked){host.innerHTML=keyTaskCard(task,'','locked');return;}
 if(!task.available){host.innerHTML=keyTaskCard(task,`<button class="btn btn-soft btn-sm rr-keytask-retry" type="button">${ctx.t('rooms_keytask_refresh')}</button>`,'unavailable');host.querySelector('.rr-keytask-retry').onclick=()=>load();return;}
 if(task.demo){host.innerHTML=keyTaskCard(task,`<button class="btn btn-primary btn-sm rr-keytask-demo" type="button">${ctx.t('rooms_keytask_demo')}</button>`,'ready');
  host.querySelector('.rr-keytask-demo').onclick=e=>ctx.pending(e.currentTarget,async()=>{const armed=await ctx.api('room.task.arm');await ctx.api('room.task.demo',{block_id:armed.block_id});await load();});return;}
 // "Open task" → the AdsGram card with its "Go" (2026-11-18). AdsGram is asked for a task only on this tap, so a page
 // re-render never spends the block's 2-minute refresh window.
 host.innerHTML=keyTaskCard(task,`<button class="btn btn-primary btn-sm rr-keytask-open" type="button">${ctx.art('gift',16)}<span>${ctx.t('rooms_keytask_go')}</span></button>`,'ready');
 host.querySelector('.rr-keytask-open').onclick=e=>ctx.pending(e.currentTarget,()=>openRoomKeyTask(host,task,identity));
}
async function openRoomKeyTask(host,task,identity){
 const W=window.WaizTaskCards,t=ctx.t;
 keyTaskMounting=true;
 let taskArmed=false;
 try{
  const armed=await ctx.api('room.task.arm',{avoid:W?W.busy(roomTaskPool):[]});if(!armed?.armed)throw Error('task arm');taskArmed=true;
  if(Array.isArray(armed.pool))roomTaskPool=armed.pool;
  if(leaving||!host.isConnected||host.dataset.key!==identity)return;
  if(W)await W.loadSdk('https://sad.adsgram.ai/js/sad.min.js');
  else{await loadRoomTaskSdk('https://sad.adsgram.ai/js/sad.min.js');await Promise.race([customElements.whenDefined('adsgram-task'),new Promise((_,reject)=>setTimeout(()=>reject(Error('component timeout')),8000))]);}
  if(leaving||!host.isConnected||host.dataset.key!==identity)return;
  const html=`<span slot="reward" class="rr-keytask-reward">${t('rooms_keytask_title',{n:task.key_no})}</span><button type="button" slot="button" class="rr-keytask-go">${t('rooms_keytask_goa')}</button><button type="button" slot="claim" class="rr-keytask-go claim">${t('rooms_keytask_check')}</button><span slot="done" class="rr-keytask-finished">${t('rooms_keytask_done')}</span>`;
  if(!W){ // shared helper missing (partial upload): the previous behaviour
   host.innerHTML=keyTaskCard(task,`<span class="rr-keytask-status">${t('rooms_keytask_open')}</span>`,'ready');
   const el=document.createElement('adsgram-task');el.setAttribute('data-block-id',armed.block_id);el.className='rr-keytask-ad';el.innerHTML=html;
   host.querySelector('.rr-keytask-body').append(el);el.addEventListener('click',()=>ctx.audio.play('tap'));
   el.addEventListener('reward',()=>checkRoomKeyTask(task.key_no,identity));
   el.addEventListener('onBannerNotFound',()=>showRoomTaskError(host,task,identity,t('rooms_keytask_error')));
   el.addEventListener('onError',()=>showRoomTaskError(host,task,identity,t('rooms_keytask_error')));
   el.addEventListener('onTooLongSession',()=>showRoomTaskError(host,task,identity,t('rooms_task_session')));
   return;
  }
  const tried=[],labels={loading:t('rooms_task_loading'),next:t('rooms_task_next'),none:t('rooms_task_none'),error:t('rooms_keytask_error'),session:t('rooms_task_session'),retry:t('rooms_keytask_retry')};
  // A cached "done" or an empty block moves this key to a fresh block when possible; otherwise offer Watch ad.
  const show=(res,last)=>{
   if(leaving||!host.isConnected||host.dataset.key!==identity)return;
   host.innerHTML=keyTaskCard(task,`<span class="rr-keytask-status">${t('rooms_keytask_open')}</span><div class="rr-keytask-mount"></div>`,'ready');
   const mount=host.querySelector('.rr-keytask-mount');
   const rotate=info=>{
    if(last||leaving)return false;
    tried.push(info.block);const next=W.pick(roomTaskPool,tried);
    if(!next||W.wait(next)>0)return false;
    ctx.api('room.task.arm',{avoid:[...new Set([...tried,...W.busy(roomTaskPool)])]}).then(n=>{if(Array.isArray(n.pool))roomTaskPool=n.pool;show(n,tried.includes(n.block_id));},()=>show(res,true));
    return true;
   };
   W.mount(mount,{block:res.block_id,className:'rr-keytask-ad',html,labels,onStale:info=>{if(rotate(info))return true;showRoomTaskError(host,task,identity,t('rooms_keytask_error'));return true;},onNone:info=>{if(rotate(info))return true;showRoomTaskError(host,task,identity,t('rooms_keytask_error'));return true;},onError:kind=>{showRoomTaskError(host,task,identity,kind==='session'?t('rooms_task_session'):t('rooms_keytask_error'));return true;},onRetry:()=>show(res,last),onReward:()=>checkRoomKeyTask(task.key_no,identity)});
   mount.addEventListener('click',()=>ctx.audio.play('tap'));
  };
  show(armed,false);
 }catch{if(!leaving&&host.isConnected&&host.dataset.key===identity)showRoomTaskError(host,task,identity,ctx.t('rooms_keytask_error'),taskArmed);}
 finally{keyTaskMounting=false;}
}
function showRoomTaskError(host,task,identity,message=ctx.t('rooms_keytask_error'),showWatch=true){
 if(!host?.isConnected||host.dataset.key!==identity)return;
 host.innerHTML=keyTaskCard(task,`<span class="rr-keytask-status">${ctx.esc(message)}</span>${showWatch?`<button class="btn btn-primary btn-sm rr-keytask-watch" type="button">${ctx.t('rooms_keytask_watch')}</button>`:''}<button class="btn btn-soft btn-sm rr-keytask-retry" type="button">${ctx.t('rooms_keytask_retry')}</button>`,'ready');
 const watch=host.querySelector('.rr-keytask-watch');if(watch)watch.onclick=e=>ctx.pending(e.currentTarget,()=>watchRoomTaskFallback(host,task,identity,e.currentTarget));
 host.querySelector('.rr-keytask-retry').onclick=()=>{host.dataset.key='';renderKeyTask();};
}
async function watchRoomTaskFallback(host,task,identity,button){
 const result=await ctx.watchPair(()=>ctx.api('room.task.ad'),{requestVar:'room_task',quick:true});
 if(leaving||!host?.isConnected||host.dataset.key!==identity)return;
 if(result.ok){await load();return;}
 const message=result.pending?'The rewarded ad is being confirmed. Check Room Ranking again in a moment.':result.half?'One video is confirmed. Watch the remaining video to finish this task.':(result.error?.message||ctx.t('rooms_keytask_error'));
 showRoomTaskError(host,task,identity,message,!result.pending);
 if(result.pending)setTimeout(()=>{if(!leaving&&host.isConnected&&host.dataset.key===identity)load();},3000);
}
async function checkRoomKeyTask(keyNo,identity){
 if(keyTaskChecking||leaving)return;keyTaskChecking=true;
 const host=$('rr-key-task'),status=host?.querySelector('.rr-keytask-status');if(status)status.textContent=ctx.t('rooms_keytask_checking');
 try{
  for(const delay of [1000,1500,2500,4000,6000,8000,10000]){
   await new Promise(resolve=>setTimeout(resolve,delay));if(leaving||!host?.isConnected)return;
   try{const fresh=await ctx.api('rooms');if(leaving)return;st=fresh;skew=T(fresh.now)-Date.now();render();
    if((fresh.me?.keys||0)>=keyNo)return;
   }catch{}
  }
  const current=$('rr-key-task');if(current?.dataset.key===identity){const msg=current.querySelector('.rr-keytask-status');if(msg)msg.textContent=ctx.t('rooms_keytask_wait');
   let button=current.querySelector('.rr-keytask-refresh');if(!button){button=document.createElement('button');button.className='btn btn-soft btn-sm rr-keytask-refresh';button.type='button';button.textContent=ctx.t('rooms_keytask_refresh');current.querySelector('.rr-keytask-body')?.append(button);}
   button.onclick=()=>load();}
 }finally{keyTaskChecking=false;}
}
/** My keys in the room I joined, and when my next room ad is ready. */
function topBar(s){const {t,art,glyph,n,esc}=ctx;const me=s.me;
 return `<header class="rr-top">
  <div class="rr-brand"><span class="rr-brand-ic">${art('room',30)}</span><span><b>${t('rooms_brand')}</b><small>${t('rooms_brand_sub',{n:s.rules.winners,l:s.rules.min_level||10})}</small></span></div>
  <div class="rr-chips">
   <span class="rr-chip keys" title="${esc(t('rooms_my_keys'))}">${art('key',18)}<span><b id="rr-keys">${n(me.joined?me.keys:0)}</b><small>${t('rooms_my_keys')}</small></span></span>
   <span class="rr-chip cool" title="${esc(t('rooms_next_ad'))}">${glyph('timer','xs')}<span><b id="rr-cool">${me.joined?'…':'—'}</b><small>${t('rooms_next_ad')}</small></span></span>
  </div></header>`;}
/** The live room's changing content. Its parent and task hosts stay mounted across state refreshes. */
function hero(s,live){const {t,art,glyph,n,esc}=ctx;const r=s.rules,top=(live.prizes||[])[0]||{blue_micro:0,iron:0};
 const lobby=(s.lobby||[]).slice(0,5),more=Math.max(0,Number(live.players||0)-lobby.length);
 return `<div class="rr-live-head">
   <div class="rr-emblem" aria-hidden="true"><i class="rr-em-halo"></i><i class="rr-em-orbit"></i><span class="rr-em-ic">${art('room',60)}</span><b class="rr-em-no">${live.no}</b></div>
   <div class="rr-live-t"><span class="rr-tag live"><i></i>${t('rooms_tile_live')} · ${t('rooms_room_n',{n:live.no})}</span><b>${range(live)}</b>
    ${lobby.length?`<span class="rr-lobby">${lobby.map(p=>face(p,22)).join('')}${more?`<em>+${n(more)}</em>`:''}</span>`:''}<small class="rr-joined">${t(live.players===1?'rooms_joined_1':'rooms_joined_n',{n:n(live.players)})}</small></div>
   <div class="rr-timer"><svg viewBox="0 0 64 64" aria-hidden="true"><circle class="trk" cx="32" cy="32" r="28"/><circle class="fil" id="rm-ring" cx="32" cy="32" r="28" pathLength="100"/></svg><b id="rm-cd">${clock(T(live.ends_at)-now())}</b><small>${t('rooms_left')}</small></div>
  </div>
  <button class="rr-pool" id="rm-pool" type="button" aria-label="${esc(t('rooms_prizes_title',{n:live.no}))}">
   <span class="rr-pool-l"><small>${t('rooms_first_prize')}</small>${prizeHtml(top,20)}</span>
   <span class="rr-pool-r">${(live.prizes||[]).slice(1,4).map(p=>`<span class="rr-pp"><i>#${p.place}</i>${art('blue',12)}<b>${blue(p.blue_micro)}</b></span>`).join('')}<span class="rr-pp more">${t('rooms_top_win',{n:r.winners})}${glyph('chevron','xs')}</span></span>
  </button>
  ${action(s,live)}`;}
function action(s,live){const {t,glyph,art,n,esc}=ctx;const me=s.me,r=s.rules;
 if(me.blocked)return `<p class="rr-note">${glyph('info','xs')}${t('rooms_blocked')}</p>`;
 if(me.played_room)return `<div class="rr-done">${art('key',26)}<span><b>${t('rooms_played',{n:me.played_room})}</b><small>${t('rooms_played_sub')}</small></span></div>`;
 if(!me.joined&&!me.level_ok){const lv=Math.max(1,Number(me.level||1)),need=Number(r.min_level||10);
  return `<div class="rr-level"><span class="rr-level-ic">${levelCrest(need,46)}</span><span class="rr-level-t"><b>${t('rooms_level_need',{n:need})}</b><small>${t('rooms_level_you',{a:lv,b:Math.max(0,need-lv)})}</small><i class="rr-level-bar" style="--p:${Math.min(100,lv/need*100).toFixed(1)}%"></i></span><button class="btn btn-soft btn-sm" type="button" data-route="levels">${t('rooms_level_go')}</button></div>`;}
 if(!me.joined)return `<button class="btn btn-primary btn-lg btn-block rr-join" id="rm-join" type="button" ${me.can_join?'':'disabled'}><span class="rr-join-ic">${art('key',20)}</span><span>${me.can_join?t('rooms_join',{n:live.no}):t('rooms_join_closed',{n:live.no})}</span>${glyph('chevron')}</button><p class="rr-hint">${me.can_join?t('rooms_join_hint',{n:r.min_keys}):t('rooms_join_closed_sub')}</p>`;
 // The next key as one plain line (operator 2026-10-31): "Watch ads 1/2 = +1 key", not a row of boxes.
 const eq=`<span class="ad-eq" role="img" aria-label="${esc(t('rooms_next_label',{a:me.progress,b:me.next}))}">${glyph('video','xs')}<b>${t('rooms_eq_ads',{a:n(me.progress),b:n(me.next)})}</b><i class="op">=</i><b class="r">+1</b>${art('key',16)}</span>`;
 const taskLine=me.key_task?.required?`<small class="rr-task-progress">${glyph('gift','xs')}${t('rooms_task_bonus',{a:n(me.key_task.progress),b:n(me.key_task.required)})}</small>`:'';
 const place=me.rank?`<span class="rr-place">#${me.rank}<small>/${n(live.qualified)}</small></span>`:`<span class="rr-place need">${n(me.keys)}/${r.min_keys}${art('key',12)}</span>`;
 return `<div class="rr-me">
   <div class="rr-me-k"><span class="rr-k-ic${me.keys?' lit':''}">${art('key',32)}</span><b id="rm-k">${n(me.keys)}</b><small>${t('rooms_keys')}</small></div>
   <div class="rr-me-p">${eq}${taskLine}${me.prize?`<span class="rr-me-prize">${t('rooms_now_win')} ${prizeHtml(me.prize,13)}</span>`:`<span class="rr-me-prize none">${t(me.keys>=r.min_keys?'rooms_out_of_top':'rooms_need_keys',{n:Math.max(0,r.min_keys-me.keys)})}</span>`}</div>
   ${place}
  </div>
  <button class="btn btn-primary btn-lg btn-block rr-watch" id="rm-watch" type="button" ${me.ready&&me.can_play?'':'disabled'}>${glyph('video')}<span id="rm-watch-t">${t(me.pair?'rooms_finish':'rooms_watch')}</span><em>${art('key',16)}</em></button>`;}
/** Today's eight rooms: live counts down to its end, upcoming to its start, closed ones show their winner. */
function grid(s){const {t}=ctx;return `<section class="rr-rooms"><div class="rr-sec-h"><b>${t('rooms_today')}</b><small>${t('rooms_one_a_day')}</small></div><div class="rr-grid">${s.rooms.map(tile).join('')}</div></section>`;}
function tile(x){const {t,art,esc}=ctx,w=x.winners?.[0];
 const state=x.status==='live'?`<span class="rr-tc live"><em><i></i>${t('rooms_tile_live')}</em><b data-cd="${x.ends_at}">${hms(T(x.ends_at)-now())}</b></span>`
  :x.status==='upcoming'?`<span class="rr-tc soon"><em>${t('rooms_tile_starts')}</em><b data-cd="${x.starts_at}">${hms(T(x.starts_at)-now())}</b></span>`
  :`<span class="rr-tc end"><em>${t('rooms_tile_ended')}</em><b>${w?esc(w.self?t('you'):w.name):'—'}</b></span>`;
 return `<button class="rr-tile ${x.status}${x.mine?' mine':''}" type="button" data-slot="${x.slot}" aria-label="${esc(t('rooms_room_n',{n:x.no})+' · '+range(x)+' · '+t('rooms_status_'+x.status))}">
  <span class="rr-tile-no">${x.no}</span>${x.mine?`<span class="rr-you">${t('rooms_you_tag')}</span>`:''}
  <span class="rr-tile-ic">${art('room',30)}${x.status==='ended'&&w?`<span class="rr-tile-w">${face(w,18)}</span>`:''}</span>
  <small class="rr-tile-time">${range(x)}</small>${state}</button>`;}
/** The live room's ranking: everyone with min_keys keys or more, their keys and what their place pays now. */
function board(s,live){const {t,art}=ctx;const rows=s.board||[],w=s.rules.winners,prizes=live.prizes||[],open=Math.max(0,w-rows.length),next=prizes[rows.length];
 return `<section class="rr-board"><div class="rr-sec-h"><b>${t('rooms_board',{n:live.no})}</b><small>${t('rooms_board_sub',{n:s.rules.min_keys})}</small></div>
  ${rows.length?`<ol class="rr-rows">${rows.map(p=>row(p)).join('')}</ol>`:`<p class="rr-empty">${art('key',22)}<span>${t('rooms_board_empty',{n:s.rules.min_keys})}</span></p>`}
  ${open&&next?`<div class="rr-open"><span>${t('rooms_open_places',{n:open})}</span>${prizeHtml(next,13)}</div>`:''}
  ${s.me.rank&&s.me.rank>w?`<ol class="rr-rows pin">${row({rank:s.me.rank,self:true,name:t('you'),user_id:0,level:ctx.state().profile.level,photo:ctx.state().profile.photo_url,keys:s.me.keys},true)}</ol>`:''}</section>`;}
function row(p,noPrize=false){const {t,art,n,esc}=ctx;
 return `<li class="rr-row p${p.rank}${p.self?' me':''}">${medal(p.rank)}${face(p,32)}<span class="rr-who"><b>${esc(p.self?t('you'):p.name)}</b></span><span class="rr-keyc" aria-label="${esc(t('rooms_keys_n',{n:p.keys}))}">${art('key',15)}<b>${n(p.keys)}</b></span>${noPrize?'':prizeHtml(p,13)}</li>`;}
function earnings(s){const {t,art,n,glyph}=ctx;const rc=s.record||{rooms:0,blue_micro:0,iron:0,best:null};
 return `<section class="rr-earn"><span class="rr-earn-ic">${art('blue',30)}</span><span class="rr-earn-t"><small>${t('rooms_earn')}</small><b>${blue(rc.blue_micro)} <em>${t('blue')}</em>${rc.iron?`<i>${art('iron',14)}${n(rc.iron)}</i>`:''}</b><small>${t('rooms_earn_sub',{r:n(rc.rooms||0),b:rc.best?'#'+rc.best:'—'})}</small></span><button class="btn btn-soft btn-sm rr-rec" id="rm-rec" type="button">${glyph('history','xs')}${t('rooms_record')}</button></section>`;}

function wire(){
 const w=$('rm-watch');if(w)w.onclick=()=>watch(w);
 const j=$('rm-join');if(j)j.onclick=()=>joinSheet();
 $('rm-how')?.addEventListener('click',()=>howItWorks());
 $('rm-pool')?.addEventListener('click',()=>prizeSheet(st.rooms[st.current]));
 $('rm-rec')?.addEventListener('click',()=>recordSheet());
 document.querySelectorAll('#rm [data-slot]').forEach(b=>b.onclick=()=>roomSheet(st.rooms[Number(b.dataset.slot)]));
 ctx.wire($('rm'));
}
function tick(){const s=st;if(!s||leaving||!s.enabled)return;const live=s.rooms[s.current],left=T(live.ends_at)-now();
 setText($('rm-cd'),clock(left));const ring=$('rm-ring');if(ring)ring.style.strokeDashoffset=String(100-100*Math.max(0,Math.min(1,left/(T(live.ends_at)-T(live.starts_at)))));
 document.querySelectorAll('#rm [data-cd]').forEach(el=>setText(el,hms(T(el.dataset.cd)-now())));
 document.querySelectorAll('[data-cd-sheet]').forEach(el=>setText(el,clock(left)));
 if(left<=0){load();return;}
 const wait=readyAt-Date.now();if(s.me.joined)setText($('rr-cool'),wait>0?clock(wait):ctx.t('rooms_ready'));
 const b=$('rm-watch'),bt=$('rm-watch-t');if(b&&bt&&!watching&&s.me.can_play){
  if(wait>0){b.disabled=true;b.classList.add('cool');setText(bt,ctx.t('rooms_next_video',{t:clock(wait)}));}
  else {b.classList.remove('cool');b.disabled=!s.me.ready;setText(bt,ctx.t(s.me.pair?'rooms_finish':'rooms_watch'));}}}
/** One tap = two videos (Monetag, then AdsGram) = one room ad toward the next key. */
async function watch(btn){const {api,toast,t,pending,watchPair}=ctx;if(!btn||btn.disabled||watching)return;watching=true;
 try{await pending(btn,async()=>{
  const before=st?.me?.keys||0;
  const p=await watchPair(()=>api('room.ad'),{requestVar:'room'});
  if(!p.ok){toast(p.half?t('pair_half'):(p.error?.message||t('rooms_not_confirmed')));return;}
  watching=false;await load();const k=st?.me?.keys||0;
  if(k>before){ctx.audio.play('ticket');ctx.haptic?.('ok');toast(t(k===st.rules.min_keys?'rooms_on_board':'rooms_key_added',{n:k}),{art:'key',silent:true});const ic=document.querySelector('.rr-k-ic');ic?.classList.add('pop');setTimeout(()=>ic?.classList.remove('pop'),900);}
  else toast(t('rooms_video_counted',{a:st.me.progress,b:st.me.next}),{art:'ad',silent:true});
 });}finally{if(watching){watching=false;load();}}}

// ---------------------------------------------------------------- sheets
/** Join the live room: what it takes (keys, level), who is in, the ranking with each place's prize, then Join. */
function joinSheet(){const s=st,{openSheet,t,art,glyph,n,esc}=ctx;if(!s)return;const live=s.rooms[s.current],me=s.me,r=s.rules,rows=s.board||[];
 const list=(live.prizes||[]).map((pz,i)=>{const p=rows[i];return `<li class="rr-row p${i+1}${p?.self?' me':''}${p?'':' open'}">${medal(i+1)}${p?face(p,30):`<span class="rr-seat" aria-hidden="true">${glyph('user','xs')}</span>`}<span class="rr-who"><b>${p?esc(p.self?t('you'):p.name):t('rooms_open_place')}</b></span>${p?`<span class="rr-keyc">${art('key',15)}<b>${n(p.keys)}</b></span>`:'<span class="rr-keyc none">—</span>'}${prizeHtml(pz,13)}</li>`;}).join('');
 const lobby=(s.lobby||[]).slice(0,8);
 const foot=me.joined?`<button class="btn btn-primary btn-lg btn-block" data-x="close">${art('key',20)}${t('rooms_in_room')}</button>`
  :!me.level_ok?`<button class="btn btn-primary btn-lg btn-block" type="button" disabled>${levelCrest(r.min_level,22)}${t('rooms_level_need',{n:r.min_level})}</button>`
  :`<button class="btn btn-primary btn-lg btn-block" id="rr-js-join" type="button" ${me.can_join?'':'disabled'}>${art('key',20)}${me.can_join?t('rooms_join',{n:live.no}):t('rooms_join_closed',{n:live.no})}</button>`;
 openSheet({title:'',cls:'rr-sheet',body:`<div class="rr-js">
   <div class="rr-js-h"><span class="rr-emblem sm" aria-hidden="true"><span class="rr-em-ic">${art('room',38)}</span><b class="rr-em-no">${live.no}</b></span><span><b>${t('rooms_join_title2',{n:live.no})}</b><small><span class="rr-tag live sm"><i></i>${t('rooms_tile_live')}</span> ${range(live)} · <span data-cd-sheet>${clock(T(live.ends_at)-now())}</span> ${t('rooms_left')}</small></span></div>
   <div class="rr-js-req"><span><small>${t('rooms_required')}</small><span class="rr-js-keys">${Array.from({length:r.min_keys},()=>art('key',22)).join('')}</span><b>${t('rooms_req_keys',{n:r.min_keys})}</b></span><span><small>${t('rooms_level_short_t')}</small><span class="rr-js-keys">${levelCrest(r.min_level,28)}</span><b>${t('rooms_level_short',{n:r.min_level})}</b></span></div>
   <div class="rr-js-pl">${lobby.length?`<span class="rr-lobby">${lobby.map(p=>face(p,24)).join('')}</span>`:''}<b>${t(live.players===1?'rooms_joined_1':'rooms_joined_n',{n:n(live.players)})}</b></div>
   <ol class="rr-rows rr-js-list">${list}</ol>
   <p class="rr-fine">${t('rooms_join_detail2')}</p>
  </div>`,foot});
 const b=$('rr-js-join');if(b)b.onclick=()=>doJoin(b);}
async function doJoin(btn){const {t,api,toast,audio,haptic,closeSheet,pending}=ctx;const s=st;if(!s?.me?.can_join)return;const live=s.rooms[s.current];
 await pending(btn,async()=>{const r=await api('room.join');closeSheet();if(leaving)return;skew=T(r.now)-Date.now();st=r;render();
  audio.play('open');haptic?.('ok');toast(t('rooms_joined',{n:live.no}),{art:'room',silent:true});
  const g=document.querySelector('.rr-live');g?.classList.add('enter');setTimeout(()=>g?.classList.remove('enter'),1100);});}
function prizeTable(x){const {t}=ctx;return `<ol class="rr-rows rr-ptable">${(x.prizes||[]).map(p=>`<li class="rr-row p${p.place}">${medal(p.place)}<span class="rr-who"><b>${t('rooms_place_n',{n:p.place})}</b>${p.share_micro?`<small>${blue(p.base_micro)} + ${blue(p.share_micro)} ${t('rooms_from_ads')}</small>`:''}</span>${prizeHtml(p,13)}</li>`).join('')}</ol>`;}
function prizeSheet(x){const {openSheet,t,art,n,glyph}=ctx;const r=st.rules,per=Number(r.per_video_nano||1000000)*r.growth_pct/100,thousand=per*1000/1e9;
 openSheet({title:t('rooms_prizes_title',{n:x.no}),cls:'rr-sheet',body:`<div class="rr-js">${prizeTable(x)}
  <div class="rr-fund"><span>${art('blue',16)}<b>${t('rooms_fund_base')}</b><small>${x.funded?t('rooms_fund_ok'):t('rooms_fund_short')}</small></span><span>${glyph('video','xs')}<b>${t('rooms_fund_growth',{n:n(x.videos)})}</b><small>${t('rooms_fund_rate',{usd:thousand.toFixed(2)})}</small></span></div>
  <p class="rr-fine">${t('rooms_split_note')}</p></div>`});}
/** An upcoming room (when it opens, what it pays) or a closed one (its winners). The live room opens the Join sheet. */
function roomSheet(x){if(x.status==='live')return joinSheet();const {openSheet,t,art,n,esc}=ctx;
 const head=`<div class="rr-js-h"><span class="rr-emblem sm ${x.status}" aria-hidden="true"><span class="rr-em-ic">${art('room',38)}</span><b class="rr-em-no">${x.no}</b></span><span><b>${t('rooms_room_n',{n:x.no})} · ${range(x)}</b><small>${x.status==='upcoming'?t('rooms_opens_in',{t:clock(T(x.starts_at)-now())}):t('rooms_status_ended')}${x.players?' · '+t(x.players===1?'rooms_joined_1':'rooms_joined_n',{n:n(x.players)}):''}</small></span></div>`;
 const body=x.status==='ended'?(x.winners?.length?`<div class="rr-sec-h"><b>${t('rooms_winners')}</b></div><ol class="rr-rows">${x.winners.map(w=>`<li class="rr-row p${w.rank}${w.self?' me':''}">${medal(w.rank)}${face(w,30)}<span class="rr-who"><b>${esc(w.self?t('you'):w.name)}</b></span><span class="rr-keyc">${art('key',15)}<b>${n(w.keys)}</b></span>${prizeHtml(w,13)}</li>`).join('')}</ol>`:`<p class="rr-empty">${t('rooms_no_winners')}</p>`)
  :`<div class="rr-sec-h"><b>${t('rooms_prize_places')}</b></div>${prizeTable(x)}${x.funded?'':`<p class="rr-fine">${t('rooms_fund_short')}</p>`}`;
 openSheet({title:'',cls:'rr-sheet',body:`<div class="rr-js">${head}${body}</div>`});}
function recordSheet(){const {openSheet,t,art,n}=ctx;const rc=st.record||{},rows=rc.recent||[];
 openSheet({title:t('rooms_record_title'),cls:'rr-sheet',body:`<div class="rr-js"><div class="rr-rec-sum"><span><b>${n(rc.rooms||0)}</b><small>${t('rooms_rec_rooms')}</small></span><span><b>${n(rc.prizes||0)}</b><small>${t('rooms_rec_prizes')}</small></span><span><b>${rc.best?'#'+rc.best:'—'}</b><small>${t('rooms_rec_best')}</small></span><span><b>${art('blue',14)}${blue(rc.blue_micro)}</b><small>${t('blue')}</small></span></div>
  ${rows.length?`<ol class="rr-rows rr-rec-list">${rows.map(x=>`<li class="rr-row${x.rank?' p'+x.rank:''}"><span class="rr-rec-d"><b>${t('rooms_room_n',{n:x.no})}</b><small>${dayLabel(x.day)}</small></span><span class="rr-who"><small>${x.status==='live'?t('rooms_playing'):x.rank?t('rooms_place_n',{n:x.rank}):t('rooms_no_prize')}</small></span><span class="rr-keyc">${art('key',15)}<b>${n(x.keys)}</b></span>${x.rank?prizeHtml(x,13):'<span class="rr-prize none">—</span>'}</li>`).join('')}</ol>`:`<p class="rr-empty">${art('room',26)}<span>${t('rooms_rec_none')}</span></p>`}</div>`});}
function howItWorks(){const {helpSheet,t}=ctx;const r={min_keys:3,min_level:10,winners:10,cooldown:80,costs:[1,2,2,3,4,4,3,4,3,4],...st?.rules};
 helpSheet({title:t('rooms_how_title'),steps:[
  {vis:'rooms:3',t:t('rooms_h0'),d:t('rooms_h0d',{n:r.min_level})},
  {vis:'rooms:0',t:t('rooms_h1'),d:t('rooms_h1d',{c:Math.round(r.cooldown)})},
  {vis:'rooms:1',t:t('rooms_h2',{n:r.min_keys}),d:t('rooms_h2d',{n:r.min_keys,list:(r.costs||[]).slice(0,10).join(' · ')})},
  {vis:'rooms:2',t:t('rooms_h3'),d:t('rooms_h3d',{n:r.winners})}],
  rules:[{t:t('rooms_r_title'),html:`<ul><li>${t('rooms_r7',{n:r.min_level})}</li><li>${t('rooms_r1')}</li><li>${t('rooms_r2',{c:Math.round(r.cooldown)})}</li><li>${t('rooms_r3',{list:(r.costs||[]).slice(0,19).join(', ')})}</li><li>${t('rooms_r4',{n:r.min_keys,w:r.winners})}</li><li>${t('rooms_r5')}</li><li>${t('rooms_r6')}</li></ul>`}]});}

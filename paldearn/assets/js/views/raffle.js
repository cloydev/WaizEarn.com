// Pald Raffle (2026-10-29 · crystal box). One free weekly live draw.
//  Join: finish the weekly goals → one free ticket. Bonus: N raffle ads + M bonus tasks (2026-10-31: 20 + 5, each ad
//  5–10 min apart) add a ticket — the player's capsule appears twice, three times… (capped). Every ticket is a capsule with
//  the player's face inside a glass box (raffle-box.js). Live: the room opens when entries close; 10 s before each reveal
//  time the box shakes and air-mixes, then — once the server reveals the winner — the claw lifts exactly the drawn ticket.
//  One player alone wins the solo prize automatically. The server draws the winners; the animation never decides anything.
//  (2026-10-31: the fingerprint / public-random panels and the on-phone check are no longer shown.)
let ctx;
export function init(c){ctx=c;}
const pad=v=>String(v).padStart(2,'0');
const T=iso=>iso?Date.parse(iso):0;
const MEDAL=['🥇','🥈','🥉','🏅','🏅','🏅','🏅','🏅','🏅','🏅'];
const wait=ms=>new Promise(r=>setTimeout(r,ms));
let st=null,box=null,skew=0,pollT=0,tickT=0,phaseNow='',shown=new Set(),queue=[],busy=false,busyNo=0,mixP=null,mixFor=0,lastCount=0,replaying=false,leaving=true,watching=false,adReadyAt=0,revealSkip=null,tipT=0,inflight=false;
const now=()=>Date.now()+skew;

function stop(){clearTimeout(pollT);clearInterval(tickT);pollT=0;tickT=0;}
function cleanup(){leaving=true;stop();clearTimeout(tipT);try{box?.destroy();}catch{}box=null;ctx?.setRaffleLive(false);}
function phase(s){if(!s?.enabled)return 'closed';if(s.status==='locked'||(s.status==='open'&&now()>=T(s.lobby_at)))return 'live';if(s.status==='open')return 'open';if(s.status==='done')return 'done';return 'off';}
function prize(s){return ctx.moneyAsset('blue',s.prize_blue_micro).replace(/[.,]00(?!\d)/,'');}
function when(iso,o){return new Intl.DateTimeFormat(undefined,{timeZone:'Asia/Manila',...o}).format(new Date(iso));}
const dayTime=iso=>iso?when(iso,{weekday:'short',hour:'numeric',minute:'2-digit'}):'—';
const hm=iso=>iso?when(iso,{hour:'numeric',minute:'2-digit'}):'—';
function clock(ms){const s=Math.max(0,Math.ceil(ms/1000)),d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60),x=s%60;return d?`${d}d ${pad(h)}:${pad(m)}:${pad(x)}`:h?`${h}:${pad(m)}:${pad(x)}`:`${m}:${pad(x)}`;}
const reducedMotion=()=>document.documentElement.classList.contains('reduce-motion')||document.body.classList.contains('reduce-motion')||matchMedia('(prefers-reduced-motion: reduce)').matches;
const setText=(el,v)=>{if(el&&el.textContent!==v)el.textContent=v;};
const $=id=>document.getElementById(id);

export async function raffle(){
 const {page,t}=ctx;cleanup();leaving=false;st=null;shown=new Set();queue=[];busy=false;busyNo=0;mixP=null;mixFor=0;replaying=false;phaseNow='';inflight=false;
 page({title:t('rf_title'),help:howItWorks,body:`<div class="rx" id="rf"><div class="sk rx-sk1"></div><div class="sk rx-sk2"></div></div><div class="pt-host" id="rx-task"></div>`});
 ctx.onRouteChange(cleanup);
 await load();
 // Partner task slot 3 is under the raffle and outside #rf, so draw refreshes never touch its card.
 if(!leaving)import('../partner-task.js?v='+window.PALD_PUBLIC.version).then(m=>m.mount($('rx-task'),ctx,{compact:true,slot:3,scope:'raffle'})).catch(()=>{});
}
async function load(){
 if(leaving||inflight)return;inflight=true;let s;
 try{s=await ctx.api('raffle');}catch(e){inflight=false;const el=$('rf');if(el&&!st)el.innerHTML=`<div class="notice bad">${ctx.glyph('info')}<span>${ctx.esc(e.message)}</span></div>`;schedule(8000);return;}
 inflight=false;if(leaving||!$('rf'))return;
 skew=T(s.now)-Date.now();
 if(!s.enabled){cleanup();ctx.toast(ctx.t('rf_closed'));ctx.go('home',{replace:true});return;}
 const prev=st;st=s;render(prev);
}
function schedule(ms){clearTimeout(pollT);if(!leaving)pollT=setTimeout(load,ms);}
function nextEvent(s){if(s.status==='open')return now()<T(s.lobby_at)?T(s.lobby_at):now()+1500;const pending=(s.reveals||[]).slice((s.winners_revealed||[]).length,s.drawn||s.winners).map(T).filter(Boolean);return pending.length?pending[0]:null;}

// ---------------------------------------------------------------- render
/** The server marks the draw done at the last reveal: the room stays live until that winner's show has played. */
function viewPhase(s){const p=phase(s);if(p!=='done')return p;const unseen=(s.winners_revealed||[]).filter(w=>!shown.has(w.draw_no));
 if(phaseNow==='live'&&(busy||queue.length||unseen.length))return 'live';
 if(phaseNow===''&&unseen.some(w=>now()-T(w.reveal_at)<=45000))return 'live';
 return p;}
function render(prev){
 const el=$('rf');if(!el)return;const s=st,p=viewPhase(s),from=phaseNow;
 ctx.setRaffleLive(p==='live'&&s.joined);
 // Winners revealed long before this visit are listed without a show; fresh ones get the claw.
 if(!replaying)for(const w of s.winners_revealed||[])if(!shown.has(w.draw_no)&&busyNo!==w.draw_no&&!queue.some(q=>q.draw_no===w.draw_no)&&(p!=='live'||now()-T(w.reveal_at)>45000))shown.add(w.draw_no);
 if(!el.querySelector('.rx-stage')){phaseNow=p;el.className='rx '+p;el.innerHTML=`<div class="rx-l">${stage(s,p)}</div><div class="rx-r" id="rx-r">${side(s,p)}</div>`;wire(s,p);mountBox(s,p);}
 else if(p!==from){phaseNow=p;el.className='rx '+p;restage(s,p);refreshSide(s,p);syncBox(false);if(p==='live'&&from==='open')ctx.audio.play('rx_seal');}
 else{updateStage(s,p);if(!watching&&!busy)refreshSide(s,p);syncBox(false);}
 if(p==='live')freshWinners(s);
 clearInterval(tickT);tickT=setInterval(tickUi,p==='live'?250:1000);tickUi();
 const next=nextEvent(s);
 schedule(p==='live'?(waitingResult(s)?1000:Math.max(900,Math.min(4000,(next??now()+4000)-now()+120))):next&&next-now()<70000?Math.max(800,next-now()+300):20000);
}
function waitingResult(s){const r=(s.winners_revealed||[]).length,total=s.drawn||s.winners;return s.status==='open'||(r<total&&now()>=T((s.reveals||[])[r])-300);}
function side(s,p){return (p==='live'||p==='done'?slots(s,p):'')+(p==='open'?me(s):p==='live'?mine(s):'')+trust(s,p)+(p==='done'||p==='off'?nextCard(s,p):'')+list(s)+history(s)+howRow();}
function refreshSide(s,p){const r=$('rx-r');if(!r)return;r.innerHTML=side(s,p);wireSide(s,p);}

// ---------------------------------------------------------------- the stage (machine)
function stage(s,p){const {t,art,glyph,n}=ctx;const b=boxCounts(s);
 return `<section class="rx-stage" data-p="${p}" id="rx-stage">
  <span class="rx-beams" aria-hidden="true"><i></i><i></i></span><span class="rx-dust" aria-hidden="true">${'<i></i>'.repeat(12)}</span>
  <header class="rx-head">
   ${p==='live'?`<span class="rx-live"><i></i>LIVE</span>`:`<span class="rx-tag">${glyph('ticket','xs')}${t('rf_weekly')}</span>`}
   <span class="rx-prize" title="${ctx.esc(t('rf_each',{n:s.winners,b:n(s.prize_blue_micro/1e6)}))}">${art('blue',18)}<b>${n(s.prize_blue_micro/1e6)}</b><small>× ${s.winners}</small><em>${ctx.esc(prize(s))}</em></span>
   <button class="rx-sound" id="rx-sound" type="button" hidden>${glyph('mute','xs')}<span>${t('rf_tap_sound')}</span></button>
  </header>
  <div class="rx-machine${p==='live'||p==='done'?' sealed':''}" id="rx-machine">
   <div class="rx-crown"><span class="rx-leds" aria-hidden="true">${'<i></i>'.repeat(6)}</span><b class="rx-brand">${art('blue',15)}<span>PALD RAFFLE</span></b><span class="rx-leds r" aria-hidden="true">${'<i></i>'.repeat(6)}</span></div>
   <div class="rx-glass" id="rx-glass" role="img" aria-label="${ctx.esc(t('rf_box_label',{p:n(b.players||0),t:n(b.tickets||0)}))}">
    <canvas></canvas><i class="rx-glass-fx" aria-hidden="true"></i><i class="rx-glare" aria-hidden="true"></i><i class="rx-lid" aria-hidden="true">${glyph('lock','xs')}</i>
    <span class="rx-bed-n" id="rx-bed-n" hidden></span>
    <div class="rx-empty" id="rx-empty" hidden>${glyph('sparkle')}<b>${t('rf_box_empty')}</b><small>${t('rf_box_empty_sub')}</small></div>
    <div class="rx-tip" id="rx-tip" hidden></div>
    <div class="rx-newjoin" id="rx-newjoin" role="status" hidden></div>
    <div class="rx-reveal" id="rx-reveal" hidden></div>
   </div>
   <div class="rx-base"><div class="rx-display" id="rx-display"><small id="rx-d-l">&nbsp;</small><b id="rx-d-v">&nbsp;</b></div>
    <div class="rx-counts"><span><b id="rx-c-p">${n(b.players||0)}</b><small>${t('rf_players')}</small></span><span><b id="rx-c-t">${n(b.tickets||0)}</b><small>${t('rf_tickets')}</small></span></div></div>
  </div>
  <span class="rx-floor" aria-hidden="true"></span>
  ${p==='done'?rewatchHtml(s):''}
 </section>`;}
function updateStage(s,p){const b=boxCounts(s);setText($('rx-c-p'),ctx.n(b.players));setText($('rx-c-t'),ctx.n(b.tickets));$('rx-glass')?.setAttribute('aria-label',ctx.t('rf_box_label',{p:ctx.n(b.players),t:ctx.n(b.tickets)}));}
/** Phase change without rebuilding the machine (the capsules stay where they are). */
function restage(s,p){const {t,glyph}=ctx;const stg=$('rx-stage');if(!stg)return;stg.dataset.p=p;
 const first=stg.querySelector('.rx-head')?.firstElementChild;if(first)first.outerHTML=p==='live'?`<span class="rx-live"><i></i>LIVE</span>`:`<span class="rx-tag">${glyph('ticket','xs')}${t('rf_weekly')}</span>`;
 $('rx-machine')?.classList.toggle('sealed',p==='live'||p==='done');
 const rp=$('rx-rewatch');if(p==='done'&&!rp){stg.insertAdjacentHTML('beforeend',rewatchHtml(s));wireRewatch();}else if(p!=='done'&&rp)rp.remove();
 updateStage(s,p);}

// ---------------------------------------------------------------- the side cards
function me(s){const {t,glyph,n,art}=ctx;
 if(s.entry_blocked)return `<section class="rx-card rx-me"><p class="rx-warn">${glyph('info')}<span>${t('rf_entry_blocked')}</span></p></section>`;
 if(s.joined){const tk=s.my_tickets||1,total=Math.max(1,s.box?.tickets||1),share=tk/total*100;
  return `<section class="rx-card rx-me in">
   <div class="rx-me-top"><span class="rx-stack" aria-hidden="true">${Array.from({length:Math.min(3,tk)},(_,i)=>`<i style="--i:${i}">${art('ticket',30)}</i>`).join('')}</span>
    <div class="rx-me-t"><b>${t(tk>1?'rf_in_n':'rf_in_1',{n:n(tk)})}</b><small>${t('rf_entry_share',{no:s.entry_no,a:n(tk),b:n(total),p:share>=10?share.toFixed(0):share.toFixed(1)})}</small></div>
    <span class="rx-ok">${glyph('check')}</span></div>
   ${s.ads?.enabled?bonus(s):''}${s.daily?.enabled?daily(s):''}</section>`;}
 if(s.eligible)return `<section class="rx-card rx-me ready"><button class="btn btn-lg btn-block rx-join" id="rx-join" type="button">${glyph('ticket')}${t('rf_join')}</button><small class="rx-note">${s.ads?.tasks_per_ticket?t('rf_join_sub_t',{n:s.ads.per_ticket,t:s.ads.tasks_per_ticket}):t('rf_join_sub2',{n:s.ads?.per_ticket||20})}</small></section>`;
 const w=s.weekly||{done:0,total:5,tasks:[]};const pct=w.done/Math.max(1,w.total);
 return `<section class="rx-card rx-me goals"><div class="rx-goal-h"><span class="rx-ring sm" style="--p:${pct.toFixed(3)}"><b>${w.done}/${w.total}</b></span><div><b>${t('rf_need_goals')}</b><small>${t('rf_need_goals_sub')}</small></div></div>
  <div class="rx-tasks">${(w.tasks||[]).map(x=>`<span class="${x.have>=x.need?'ok':''}">${x.have>=x.need?glyph('check','xs'):''}${t('rf_task_'+x.key,{a:n(x.have),b:n(x.need)})}</span>`).join('')}</div>
  <button class="btn btn-soft btn-md btn-block" data-route="goals/weekly" type="button">${glyph('target')}${t('rf_go_goals')}</button></section>`;}
/** The next bonus ticket as one plain line (operator 2026-10-31): "Watch ads 1/20 + Bonus tasks 0/5 = +1 ticket". */
function bonus(s){const {t,glyph,n,art}=ctx;const a=s.ads,per=a.per_ticket,need=a.tasks_per_ticket||0,prog=a.capped?per:a.progress,tp=a.capped?need:(a.task_progress||0);
 adReadyAt=Date.now()+(a.wait||0)*1000;
 const part=(ok,ic,label)=>`<span class="rx-eq-c${ok?' ok':''}">${ok?glyph('check','xs'):ic}<b>${label}</b></span>`;
 const btn=!a.open?`<span class="rx-wbtn off">${glyph('lock','xs')}${t('rf_bonus_closed')}</span>`:a.capped?`<span class="rx-wbtn max">${glyph('check','xs')}${t('rf_bonus_max')}</span>`:!a.ready?`<span class="rx-wbtn off">${glyph('video','xs')}${t('rf_videos_off')}</span>`
  :a.ads_full?`<button class="btn btn-soft btn-md rx-watch" id="rx-totask" type="button">${art('gift',18)}<span>${t('rf_ads_full')}</span></button>`
  :`<button class="btn btn-primary btn-md rx-watch" id="rx-watch" type="button">${glyph('video')}<span id="rx-watch-t">${t('rf_watch')}</span></button>`;
 return `<div class="rx-bonus2">
  <div class="rx-eq" role="img" aria-label="${ctx.esc(t('rf_eq_ads',{a:prog,b:per})+(need?' + '+t('rf_eq_tasks',{a:tp,b:need}):'')+' = '+t('rf_eq_ticket'))}">${part(prog>=per,glyph('video','xs'),t('rf_eq_ads',{a:n(prog),b:per}))}${need?`<i class="op">+</i>${part(tp>=need,art('gift',16),t('rf_eq_tasks',{a:n(tp),b:need}))}`:''}<i class="op">=</i><span class="rx-eq-r">+1 ${art('ticket',18)}</span></div>
  <small class="rx-eq-sub">${glyph('ticket','xs')}${t('rf_bonus_sub',{a:a.bonus,b:a.max_bonus})} · ${glyph('timer','xs')}${t('rf_wait_range',{a:Math.round((a.cooldown_min||300)/60),b:Math.round((a.cooldown_max||600)/60)})}</small>
  ${need?`<small class="rx-eq-tip">${t('rf_tasks_hint')}</small>`:''}${btn}</div>`;}
/** Today's goal as one line (operator 2026-11-06): "Watch ads 3/10 + Bonus tasks 1/5 = +1 ticket", once a day. */
function daily(s){const {t,glyph,n,art}=ctx;const d=s.daily;
 const part=(ok,ic,label)=>`<span class="rx-eq-c${ok?' ok':''}">${ok?glyph('check','xs'):ic}<b>${label}</b></span>`;
 const status=d.earned_today?`<span class="rx-wbtn max">${glyph('check','xs')}${t('rf_daily_done')}</span>`:!d.open?`<span class="rx-wbtn off">${glyph('lock','xs')}${t('rf_bonus_closed')}</span>`:'';
 return `<div class="rx-bonus2 rx-daily">
  <b class="rx-daily-t">${glyph('target','xs')}${t('rf_daily_title')}</b>
  <div class="rx-eq" role="img" aria-label="${ctx.esc(t('rf_eq_ads',{a:d.ads,b:d.ads_need})+(d.tasks_need?' + '+t('rf_eq_tasks',{a:d.tasks,b:d.tasks_need}):'')+' = '+t('rf_eq_ticket'))}">${part(d.ads>=d.ads_need,glyph('video','xs'),t('rf_eq_ads',{a:n(d.ads),b:d.ads_need}))}${d.tasks_need?`<i class="op">+</i>${part(d.tasks>=d.tasks_need,art('gift',16),t('rf_eq_tasks',{a:n(d.tasks),b:d.tasks_need}))}`:''}<i class="op">=</i><span class="rx-eq-r">+1 ${art('ticket',18)}</span></div>
  <small class="rx-eq-sub">${glyph('ticket','xs')}${t('rf_daily_sub',{n:n(d.earned||0)})}</small>${status}</div>`;}
function mine(s){const {t,glyph,n}=ctx,won=winnerOut(s.entry_no);return `<section class="rx-card rx-mine${s.joined?' in':''}">${s.joined?`${glyph(won?'check':'ticket')}<span>${t(won?'rf_winner_out':'rf_live_mine',{n:n(boxCounts(s).my_tickets)})}</span>`:`${glyph('eye')}<span>${t('rf_watching')}</span>`}</section>`;}
function slots(s,p){const {t,glyph,esc}=ctx;const total=s.drawn||s.winners;
 // One player alone in the box wins the solo prize automatically (operator 2026-10-31).
 const solo=s.solo?`<p class="rx-solo">${ctx.art('ticket',18)}<span>${t(s.joined&&s.entry_no&&(s.winners_revealed||[]).some(w=>w.self)?'rf_solo_you':'rf_solo',{p:esc(soloPrize(s))})}</span></p>`:'';
 return `<section class="rx-card rx-slots"><div class="rx-row-h"><b>${glyph('crown','xs')}${t('rf_winners')}</b>${p==='done'||s.solo?'':`<small>${t('rf_one_per',{s:s.gap||60})}</small>`}</div>
  ${solo}<ol class="rx-wl" id="rx-wl">${total?Array.from({length:total},(_,i)=>slot(s,i)).join(''):`<li class="none">${t('rf_no_winners')}</li>`}</ol>${p==='done'&&(s.winners_revealed||[]).some(w=>w.self)?`<p class="rx-you-won">${t('rf_you_won_line',{p:esc(s.solo?soloPrize(s):prize(s))})}</p>`:''}</section>`;}
function slot(s,i){const {t,esc,n,art,glyph,avatarArt}=ctx;const w=(s.winners_revealed||[]).find(x=>x.draw_no===i+1);
 if(w&&shown.has(w.draw_no))return `<li class="won${w.self?' me':''}"><span class="medal">${MEDAL[i]}</span><span class="face">${avatarArt({name:w.name,id:w.no,photo_url:w.photo},34)}</span><span class="who"><b>${esc(w.name)}${w.self?` <em>${t('rf_you')}</em>`:''}</b><small>#${w.no}${w.ticket?` · ${t('rf_ticket_k',{k:w.ticket})}`:''}</small></span><span class="pz">${art('blue',16)}<b>${n(w.prize_blue_micro/1e6)}</b>${w.paid_at?`<i class="paid" title="${esc(t('rf_paid_at',{t:hm(w.paid_at)}))}">${glyph('check','xs')}</i>`:''}</span></li>`;
 const live=busyNo===i+1;return `<li class="wait${live?' now':''}"><span class="medal n">${i+1}</span><span class="face q">${live?glyph('sparkle','xs'):'?'}</span><span class="who"><b>${live?t('rf_d_picking'):t('rf_drawing_at',{t:hm((s.reveals||[])[i]||s.draw_at)})}</b></span></li>`;}
function paintSlots(){const s=st;const wl=$('rx-wl');if(!s||!wl)return;const total=s.drawn||s.winners;if(total)wl.innerHTML=Array.from({length:total},(_,i)=>slot(s,i)).join('');}
/** Prize sponsorship and the rules (2026-10-31: the fingerprint and public-random tiles are no longer shown; the server's
 *  draw is unchanged and its full record stays in the dashboard). */
function trust(s,p){const {t,glyph,art,esc}=ctx;
 const tile=(id,ic,title,val,sub,cls='')=>`<button class="rx-tile ${cls}" id="${id}" type="button"><span class="ic">${ic}</span><span class="tx"><small>${title}</small><b>${val}</b><em>${sub}</em></span></button>`;
 return `<section class="rx-trust two" aria-label="${esc(t('rf_t_rules'))}">
  ${tile('rx-t-fund',art('blue',22),t('rf_t_fund'),t('rf_t_fund_ok'),p==='done'?t('rf_t_fund_paid'):t('rf_t_fund_low'),'ok')}
  ${tile('rx-t-rules',glyph('book'),t('rf_t_rules'),s.permit?esc(s.permit):t('rf_t_free'),t('rf_t_rules_sub'),'rl')}
 </section>`;}
function nextCard(s,p){const {t,glyph,esc}=ctx;return `<section class="rx-card rx-next"><span class="rx-next-ic">${glyph('calendar')}</span><div><b>${t('rf_next_title')}</b><small>${t('rf_next_sub',{d:dayTime(s.next_draw_at||s.draw_at)})}</small>${p==='off'&&s.note?`<small class="rx-note">${esc(s.note)}</small>`:''}</div></section>`;}
function list(s){const {t,glyph,n,avatarArt}=ctx;const es=s.box?.entries||[],b=boxCounts(s);if(!es.length)return '';
 return `<button class="rx-card rx-list" id="rx-list" type="button"><span class="rx-faces">${es.filter(e=>!winnerOut(e.no)).slice(0,6).map(e=>`<i class="${e.self?'me':''}">${avatarArt({name:e.name,id:e.no,photo_url:e.photo},28)}</i>`).join('')}${b.players>6?`<i class="more">+${n(b.players-6)}</i>`:''}</span><span class="tx"><b>${t('rf_entry_list')}</b><small>${t('rf_list_sub',{p:n(b.players),t:n(b.tickets)})}</small></span>${glyph('chevron','chev')}</button>`;}
function history(s){const {t,glyph,esc}=ctx;const h=(s.history||[]).filter(x=>x.status==='done'&&(x.winners||[]).length).slice(0,4);if(!h.length)return '';
 return `<section class="rx-card rx-hist"><div class="rx-row-h"><b>${glyph('history','xs')}${t('rf_past')}</b></div>${h.map(x=>`<div class="rx-h-row"><span class="d"><b>${when(x.draw_at,{month:'short',day:'numeric'})}</b><small>${t('rf_h_entries',{n:ctx.n(x.entries)})}</small></span><span class="w">${x.winners.map((w,i)=>`<i class="${w.self?'me':''}">${MEDAL[i]} ${esc(w.name)}</i>`).join('')}</span></div>`).join('')}</section>`;}
function howRow(){const {t,glyph}=ctx;return `<button class="howto-row rx-how" id="rx-how" type="button"><span class="rx-how-vis" aria-hidden="true">${ctx.scene('raffle:3')}</span><span>${t('how_it_works')}<small>${t('rf_how_sub2')}</small></span>${glyph('chevron','chev')}</button>`;}

// ---------------------------------------------------------------- wiring
function wire(s,p){
 const sound=$('rx-sound');if(sound)sound.onclick=()=>{ctx.audio.unlock();setTimeout(()=>soundChip(phaseNow),300);};
 wireRewatch();
 wireSide(s,p);
}
function wireSide(s,p){const {t,pending,api,toast,haptic}=ctx;
 const j=$('rx-join');if(j)j.onclick=e=>pending(e.currentTarget,async()=>{const r=await api('raffle.join');haptic?.('ok');ctx.audio.play('reward');toast(t('rf_joined_toast',{n:r.entry_no}),{art:'ticket'});try{await ctx.refresh();}catch{}await load();});
 const w=$('rx-watch');if(w)w.onclick=()=>watch(w);
 // Every raffle ad is watched: the rest of the next ticket is bonus tasks — the task card is under the raffle.
 const tk=$('rx-totask');if(tk)tk.onclick=()=>{const host=$('rx-task');if(host?.firstElementChild)host.scrollIntoView({behavior:'smooth',block:'center'});else ctx.toast(t('rf_no_task'));};
 $('rx-t-fund')?.addEventListener('click',rulesSheet);
 $('rx-t-rules')?.addEventListener('click',rulesSheet);
 $('rx-list')?.addEventListener('click',entriesSheet);
 $('rx-how')?.addEventListener('click',()=>howItWorks());
 ctx.wire($('rx-r'));
 // First visit: the tutorial opens once by itself.
 if(p==='open'){let seen=false;try{seen=localStorage.getItem('pald-rf-tut2')==='1';localStorage.setItem('pald-rf-tut2','1');}catch{seen=true;}if(!seen)setTimeout(()=>{if($('rf')&&phase(st)==='open')howItWorks();},900);}
}
/** One tap = two videos (Monetag, then AdsGram) = one raffle ad toward the next bonus ticket. */
async function watch(btn){const {api,toast,t,pending,watchPair}=ctx;if(!btn||btn.disabled||watching)return;watching=true;
 try{await pending(btn,async()=>{
  const before=st?.my_tickets||1;
  const p=await watchPair(()=>api('raffle.ad'),{requestVar:'raffle'});
  if(!p.ok){toast(p.half?t('pair_half'):(p.error?.message||t('rf_not_confirmed')));return;}
  watching=false;await load();
  if((st?.my_tickets||1)>before){ctx.audio.play('ticket');toast(t('rf_bonus_added',{n:st.my_tickets}),{art:'ticket',silent:true});ctx.haptic?.('ok');}
  else toast(t('rf_video_counted',{a:st?.ads?.progress||0,b:st?.ads?.per_ticket||20}),{art:'ad',silent:true});
 });}finally{if(watching){watching=false;load();}}}
function tickUi(){const s=st;if(!s||leaving)return;const p=viewPhase(s),{t}=ctx;const L=$('rx-d-l'),V=$('rx-d-v');
 if(p!==phaseNow){load();return;}
 if(p==='open'){const left=T(s.lobby_at)-now();setText(L,t('rf_d_live_in'));setText(V,clock(left));if(left<=0){load();return;}
  const b=$('rx-watch'),bt=$('rx-watch-t');if(b&&bt&&!watching){const w=adReadyAt-Date.now();if(w>0){b.disabled=true;b.classList.add('cool');setText(bt,t('rf_next_video',{t:clock(w)}));}else if(b.classList.contains('cool')){b.disabled=false;b.classList.remove('cool');setText(bt,t('rf_watch'));}}}
 else if(p==='live')liveTick(s,L,V);
 else if(p==='done'){if(!replaying&&!busy){setText(L,t('rf_d_done'));setText(V,'✓');}}
 else{setText(L,t('rf_d_next'));setText(V,dayTime(s.next_draw_at||s.draw_at));}
 soundChip(p);
}
function soundChip(p){const c=$('rx-sound');if(!c)return;const want=(p==='live'||replaying)&&ctx.audio.enabled?.()!==false&&!ctx.audio.ready?.();if(c.hidden===!!want)c.hidden=!want;}

// ---------------------------------------------------------------- the box
async function mountBox(s,p){
 const glass=$('rx-glass');if(!glass)return;try{box?.destroy();}catch{}box=null;
 let mod;try{mod=await import('../raffle-box.js?v='+window.PALD_PUBLIC.version);}catch{return;}
 if(leaving||!glass.isConnected)return;
 box=mod.createBox(glass,{audio:ctx.audio,reduced:reducedMotion(),shakeEl:$('rx-machine'),onState:boxState,bedTicket:key=>bedTicket(key),levelSrc:tier=>ctx.artSrc('level:'+tier)||''});
 syncBox(true);
 glass.addEventListener('pointerdown',tap);
 if(phaseNow==='live')freshWinners(st);
}
/** Tickets for the capsules: all of mine, then every player's first ticket, then second tickets… up to what fits —
 *  newest players first (2026-10-30), so a player who just joined always falls into the box (the oldest circle shown
 *  makes room and joins the glitter bed). */
function ticketsOf(s,{all=false}={}){
 // Few enough circles that each player's name ("J***s") stays readable and there is room to tumble; the glitter bed
 // under them stands for every other ticket (the counter says how many).
 const cap=innerWidth<640?48:84,out=[],es=(s.box?.entries||[]).filter(e=>all||!winnerOut(e.no)).sort((a,b)=>b.no-a.no);
 const tk=(e,k)=>({key:e.no+':'+k,no:e.no,k,n:e.tickets,name:e.name,self:!!e.self,photo:e.photo||null,level:e.level||1,seed:e.no});
 for(const e of es)if(e.self)for(let k=1;k<=e.tickets;k++)out.push(tk(e,k));
 for(let k=1,more=true;more&&out.length<cap;k++){more=false;for(const e of es){if(e.self||e.tickets<k)continue;more=true;if(out.length<cap)out.push(tk(e,k));}}
 const removed=(s.box?.entries||[]).filter(e=>!all&&winnerOut(e.no)).reduce((a,e)=>a+e.tickets,0);
 return {list:out,bed:Math.max(0,(s.box?.tickets||0)-removed-out.length)};
}
function winnerOut(no){return (st?.winners_revealed||[]).some(w=>w.no===no&&shown.has(w.draw_no));}
/** Only tickets still eligible for the next pick belong in the live counters. Original entries stay in the proof. */
function boxCounts(s){const removed=(s.box?.entries||[]).filter(e=>winnerOut(e.no));return {players:Math.max(0,(s.box?.players||0)-removed.length),tickets:Math.max(0,(s.box?.tickets||0)-removed.reduce((n,e)=>n+e.tickets,0)),my_tickets:winnerOut(s.entry_no)?0:(s.my_tickets||0)};}
function syncBox(pour,all=false){if(!box||!st)return;const {list,bed}=ticketsOf(st,{all});const added=box.set(list,{bed,pour,quiet:pour});
 const em=$('rx-empty');if(em)em.hidden=list.length>0||boxCounts(st).players>0;
 const bn=$('rx-bed-n');if(bn){bn.hidden=!bed;if(bed)bn.textContent=ctx.t('rf_bed_more',{n:ctx.n(bed)});}
 return added;}
function bedTicket(key){const [no,k]=key.split(':').map(Number);const w=(st.winners_revealed||[]).find(x=>x.no===no);const e=(st.box?.entries||[]).find(x=>x.no===no);const src=w||e;if(!src)return null;return {key,no,k,n:e?.tickets||k,name:src.name,self:!!src.self,photo:src.photo||null,level:src.level||1,seed:no};}
function tap(e){if(!box||busy)return;const r=e.currentTarget.getBoundingClientRect(),x=e.clientX-r.left,y=e.clientY-r.top;const c=box.hit(x,y);const tip=$('rx-tip');if(!c||!tip)return;
 ctx.audio.play('tap');const {t,esc}=ctx;tip.innerHTML=`<b>${esc(c.name)}${c.self?` · ${t('rf_you')}`:''}</b><small>${esc(t('level_n',{n:c.level||1}))} · #${c.no} · ${t('rf_ticket_of',{k:c.k,n:c.n})}</small>`;
 tip.hidden=false;tip.style.left=Math.max(70,Math.min(r.width-70,c.x))+'px';tip.style.top=Math.max(34,c.y-c.r-6)+'px';clearTimeout(tipT);tipT=setTimeout(()=>{tip.hidden=true;},2400);}
function display(l,v){setText($('rx-d-l'),l);setText($('rx-d-v'),v);}
/** "J***s joined" (2026-10-30): a new player's circle falls into the box; a pill with their framed face names them. */
let joinQ=[],joinT=0;
function showJoin(d){if(d)joinQ.push(d);const el=$('rx-newjoin');if(!el||joinT||!joinQ.length)return;const j=joinQ.shift(),{t,esc,pface}=ctx;
 el.innerHTML=`${pface({name:j.name,level:j.level,photo:j.photo},24)}<span><b>${esc(j.self?t('rf_you'):j.name)}</b> ${esc(j.self?t('rf_joined_you'):t('rf_joined_box'))}</span>`;el.classList.toggle('me',!!j.self);el.hidden=false;el.classList.remove('go');void el.offsetWidth;el.classList.add('go');
 joinT=setTimeout(()=>{joinT=0;el.hidden=true;showJoin(null);},2300);}
function boxState(name,d){if(name==='join'){showJoin(d);return;}const st2=$('rx-stage');if(!st2)return;if(name==='mix')st2.dataset.show='mix';else if(name==='travel'||name==='lower'||name==='grip'||name==='lift')st2.dataset.show='pick';else if(name==='present')st2.dataset.show='win';else if(name==='park'&&!busy)delete st2.dataset.show;}

// ---------------------------------------------------------------- live show
function liveTick(s,L,V){const {t}=ctx;
 if(busy)return;
 const revealed=(s.winners_revealed||[]).length,total=s.drawn||s.winners,next=revealed+1;
 if(s.status==='open'){display(t('rf_d_sealing'),'🔒');return;}
 if(next>total||!total){display(t('rf_d_done'),'✓');return;}
 const at=T((s.reveals||[])[next-1]),left=at-now();
 if(left<=10000&&mixFor!==next&&box&&!replaying){mixFor=next;lastCount=0;mixP=box.mix(Math.max(1200,left),{hold:true});}
 if(mixFor===next){const sec=Math.ceil(left/1000);display(t('rf_d_mixing'),left>0?String(sec):'…');if(left>0&&sec!==lastCount){lastCount=sec;if(sec<=5)ctx.audio.play('count');}
  // The reveal is late (network): keep mixing, but never forever.
  if(left<-12000&&box?.mixing){box.release(null);}}
 else display(t('rf_d_winner_in',{n:next}),clock(left));
}
function freshWinners(s){if(!box)return;for(const w of s.winners_revealed||[]){if(shown.has(w.draw_no)||busyNo===w.draw_no||queue.some(q=>q.draw_no===w.draw_no))continue;queue.push(w);}queue.sort((a,b)=>a.draw_no-b.draw_no);runQueue();}
async function runQueue(){
 if(busy||!box||leaving)return;
 if(!queue.length){if(phaseNow==='live'&&phase(st)==='done')render(st);return;}
 const w=queue.shift();await present(w,{});if(leaving)return;
 if(!queue.length&&phase(st)==='done')render(st);else{refreshSide(st,phaseNow);runQueue();}}
async function present(w,o){
 busy=true;busyNo=w.draw_no;paintSlots();const key=w.no+':'+(w.ticket||1),stg=$('rx-stage'),{t}=ctx;
 try{
  if(mixFor===w.draw_no&&box.mixing&&mixP){box.release(box.has(key)?key:null);await mixP;}
  else{display(t('rf_d_mixing'),'…');const p=box.mix(o.replay?3400:2800,{hold:true});setTimeout(()=>box?.release(box.has(key)?key:null),o.replay?2900:2300);await p;}
  mixFor=0;mixP=null;if(leaving||!box)return;
  display(t('rf_d_picking'),'…');
  await box.grab(key);if(leaving||!box)return;
  display(t('rf_d_winner',{n:w.draw_no}),'★');
  ctx.audio.play('rx_win');ctx.haptic?.(w.self?'success':'ok');
  showReveal(w,o);box.pop();
  await Promise.race([wait(o.replay?2800:4600),new Promise(r=>{revealSkip=r;})]);
  hideReveal();shown.add(w.draw_no);paintSlots();
  if(w.self&&!o.replay)wonSheet(w);
 }catch(e){console.warn('raffle show',e);shown.add(w.draw_no);hideReveal();paintSlots();}
 finally{if(!leaving&&box){box.remove(w.no);syncBox(false);updateStage(st,phaseNow);refreshSide(st,phaseNow);}busy=false;busyNo=0;revealSkip=null;if(stg)delete stg.dataset.show;}
}
function showReveal(w,o){const el=$('rx-reveal');if(!el)return;const {t,esc,n,art,avatarArt,glyph}=ctx;
 const cols=['#FFD776','#F7C54E','#BFE6FF','#7CC8FF','#FF8A84','#8B8CF8','#5EE6C8'];
 const conf=Array.from({length:reducedMotion()?0:36},(_,i)=>`<i style="--x:${(Math.random()*2-1).toFixed(2)};--d:${(1.1+Math.random()*1.1).toFixed(2)}s;--w:${(Math.random()*.35).toFixed(2)}s;--r:${(Math.random()*900-450)|0}deg;--c:${cols[i%cols.length]};left:${(Math.random()*100).toFixed(1)}%"></i>`).join('');
 el.innerHTML=`<span class="rx-rays" aria-hidden="true"></span><span class="rx-conf" aria-hidden="true">${conf}</span>
  <div class="rx-rev${w.self?' me':''}" role="status">
   <span class="rx-rev-no">${MEDAL[w.draw_no-1]} ${t('rf_winner_n',{n:w.draw_no})}</span>
   <span class="rx-rev-cap"><i class="h1"></i><i class="h2"></i><span class="rx-rev-face">${avatarArt({name:w.name,id:w.no,photo_url:w.photo},76)}</span></span>
   <b class="rx-rev-name">${w.self?t('rf_you_caps'):esc(w.name)}</b>
   <span class="rx-rev-meta">#${w.no}${w.ticket?` · ${t('rf_ticket_k',{k:w.ticket})}`:''}</span>
   <span class="rx-rev-prize">${art('blue',20)}<b>${n(w.prize_blue_micro/1e6)} Blue</b><small>≈ ${esc(prize(st))}</small></span>
   <span class="rx-rev-paid">${glyph('check','xs')}${w.paid_at?t('rf_paid_at',{t:hm(w.paid_at)}):t('rf_paid_now')}</span>
  </div>`;
 el.hidden=false;el.onclick=()=>revealSkip?.();void el.offsetWidth;el.classList.add('on');}
function hideReveal(){const el=$('rx-reveal');if(!el||el.hidden)return;el.classList.remove('on');el.classList.add('off');setTimeout(()=>{el.hidden=true;el.classList.remove('off');el.innerHTML='';},360);}
function wonSheet(w){const {openSheet,t,art,esc,n,closeSheet}=ctx;
 openSheet({title:'',cls:'reveal',body:`<div class="rf-won"><span class="rf-won-fx" aria-hidden="true"></span><span class="rf-won-gem">${art('blue',110)}</span><h2>${t('rf_you_won')}</h2><b class="rf-won-amt">${n(w.prize_blue_micro/1e6)} Blue</b><p>${t('rf_you_won_sub',{p:esc(prize(st))})}</p></div>`,foot:`<button class="btn btn-primary btn-lg btn-block" id="rf-won-ok" type="button">${t('rf_great')}</button>`});
 $('rf-won-ok').onclick=()=>closeSheet();}
/** After the draw (operator 2026-10-29): one Rewatch button per winner. Each one replays that pick from the box as it
 *  was at that moment — earlier winners already out, this winner's capsules still inside. */
function rewatchHtml(s){const {t,glyph}=ctx;const ws=[...(s.winners_revealed||[])].sort((a,b)=>a.draw_no-b.draw_no);if(!ws.length)return '';
 return `<div class="rx-rewatch" id="rx-rewatch"><span class="rx-rw-l">${glyph('refresh','xs')}${t('rf_rewatch')}</span>${ws.map(w=>`<button class="rx-rw" type="button" data-rw="${w.draw_no}" aria-label="${ctx.esc(t('rf_rewatch')+' · '+t('rf_winner_n',{n:w.draw_no}))}"><i>${MEDAL[w.draw_no-1]}</i><span>${t('rf_winner_n',{n:w.draw_no})}</span></button>`).join('')}</div>`;}
function wireRewatch(){document.querySelectorAll('#rx-rewatch [data-rw]').forEach(b=>b.onclick=()=>replayOne(Number(b.dataset.rw),b));}
async function replayOne(n,btn){if(replaying||busy||!box||!st)return;const ws=[...(st.winners_revealed||[])].sort((a,b)=>a.draw_no-b.draw_no);const w=ws.find(x=>x.draw_no===n);if(!w)return;
 replaying=true;document.querySelectorAll('#rx-rewatch [data-rw]').forEach(b=>{b.classList.toggle('on',b===btn);b.disabled=true;});const keep=new Set(shown);
 shown=new Set(ws.filter(x=>x.draw_no<n).map(x=>x.draw_no));paintSlots();syncBox(false);updateStage(st,phaseNow);soundChip('done');
 try{await wait(650);if(!leaving&&box)await present(w,{replay:true});}
 finally{replaying=false;shown=keep;paintSlots();syncBox(false);updateStage(st,phaseNow);document.querySelectorAll('#rx-rewatch [data-rw]').forEach(b=>{b.classList.remove('on');b.disabled=false;});}}

// ---------------------------------------------------------------- sheets
function entriesSheet(){const {openSheet,t,esc,n,avatarArt}=ctx;const s=st,es=s.box?.entries||[],b=boxCounts(s);
 openSheet({title:t('rf_entry_list'),body:`<div class="rx-ents"><p class="muted">${t('rf_list_sub',{p:n(b.players),t:n(b.tickets)})}${s.box.shown<s.box.players?' · '+t('rf_list_sample',{n:n(s.box.shown)}):''}</p>
  <ol>${es.map(e=>`<li class="${e.self?'me':''}"><span class="no">#${e.no}</span><span class="fc">${avatarArt({name:e.name,id:e.no,photo_url:e.photo},30)}</span><b>${esc(e.name)}${e.self?` <em>${t('rf_you')}</em>`:''}${winnerOut(e.no)?` <em>${t('rf_winner_removed')}</em>`:''}</b><span class="tk" aria-label="${winnerOut(e.no)?0:e.tickets}">${'<i></i>'.repeat(winnerOut(e.no)?0:Math.min(6,e.tickets))}<small>×${winnerOut(e.no)?0:e.tickets}</small></span></li>`).join('')}</ol></div>`});}
function rulesSheet(){const {openSheet,t}=ctx;openSheet({title:t('rf_r_title'),body:`<div class="rx-rules">${rulesHtml()}</div>`});}

// ---------------------------------------------------------------- how it works
// In the player's own language (tl) with their flag (2026-10-31). Bonus tickets: ads + bonus tasks; one player alone wins.
function soloPrize(s){return ctx.n((s.solo_prize_blue_micro||s.prize_blue_micro||0)/1e6)+' Blue';}
function rulesHtml(){const {tl,esc}=ctx;const s=st||{};const a=s.ads||{per_ticket:20,tasks_per_ticket:5,max_bonus:5,cooldown_min:300,cooldown_max:600};const lobbyMin=Math.round(((s.winners||3)*(s.gap||60))/60);
 const wait=`${Math.round((a.cooldown_min||300)/60)}–${Math.round((a.cooldown_max||600)/60)}`;
 return `<ul>
   <li>${tl('rf_r1b',{d:s.lobby_at?dayTime(s.lobby_at):'Sun 7:30 PM',m:lobbyMin})}</li><li>${tl('rf_r2b')}</li>
   <li>${a.tasks_per_ticket?tl('rf_r3c',{n:a.per_ticket,t:a.tasks_per_ticket,a:Math.round((a.cooldown_min||300)/60),b:Math.round((a.cooldown_max||600)/60),m:a.max_bonus}):tl('rf_r3b',{n:a.per_ticket,c:wait,m:a.max_bonus})}</li>${s.daily?.enabled?`<li>${s.daily.tasks_need?tl('rf_daily_r',{a:s.daily.ads_need,t:s.daily.tasks_need}):tl('rf_daily_r_ads',{a:s.daily.ads_need})}</li>`:''}<li>${tl('rf_r4b')}</li>${s.solo_prize_blue_micro?`<li>${tl('rf_r5c',{p:esc(soloPrize(s))})}</li>`:''}<li>${tl('rf_r3')}</li><li>${tl('rf_r4')}</li>
   ${s.permit?`<li>${tl('rf_r_permit',{p:esc(s.permit)})}</li>`:''}</ul>`;}
function howItWorks(){const {helpSheet,tl,art}=ctx;const s=st||{};const a=s.ads||{per_ticket:20,tasks_per_ticket:5,max_bonus:5};
 const solo=`<div class="gv-flow"><span class="gv-i">${art('ticket',34)}<b>1</b></span><i class="gv-arr" aria-hidden="true"></i><span class="gv-i" style="--d:.45s">${art('blue',34)}<b>${ctx.esc(soloPrize(s))}</b></span></div>`;
 helpSheet({local:true,title:tl('rf_how_title'),steps:[
  {vis:'raffle:0',t:tl('rf_h1'),d:tl('rf_h1d')},
  {vis:'raffle:1',t:tl('rf_h2'),d:tl('rf_h2d')},
  {vis:'raffle:3',t:a.tasks_per_ticket?tl('rf_h3c'):tl('rf_h3b'),d:a.tasks_per_ticket?tl('rf_h3cd',{n:a.per_ticket,t:a.tasks_per_ticket,m:a.max_bonus}):tl('rf_h3bd',{n:a.per_ticket,m:a.max_bonus})},
  ...(s.daily?.enabled?[{vis:'raffle:3',t:tl('rf_h3d'),d:s.daily.tasks_need?tl('rf_h3dd',{a:s.daily.ads_need,t:s.daily.tasks_need}):tl('rf_h3dd_ads',{a:s.daily.ads_need})}]:[]),
  {vis:'raffle:2',t:tl('rf_h4b'),d:tl('rf_h4bd',{p:s.prize_blue_micro?prize(s):'$2'})},
  ...(s.solo_prize_blue_micro?[{vis:solo,t:tl('rf_h5c'),d:tl('rf_h5cd',{p:soloPrize(s)})}]:[])],
  rules:[{t:tl('rf_r_title'),html:rulesHtml()}]});}

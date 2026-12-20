// Progress (V3 compact · overview 15 + 17): Goals & check-in, Levels, History, Profile.
// Every number comes from the server snapshot (bootstrap.missions, progress.state, history deltas); copy holds no rates.
let ctx;
export function init(context){ctx=context;}

const DAY=86400000,MANILA=8*3600000;
const TIERS=[{r:'I',from:1,to:9,bonus:0},{r:'II',from:10,to:19,bonus:5,unlock:'lv_unlock_2'},{r:'III',from:20,to:29,bonus:10,unlock:'lv_unlock_3'},{r:'IV',from:30,to:39,bonus:15,unlock:'lv_unlock_4'},{r:'V',from:40,to:49,bonus:20,unlock:'lv_unlock_5'},{r:'VI',from:50,to:50,bonus:25,unlock:'lv_unlock_6'}];
const tierOf=level=>level>=50?6:Math.floor(level/10)+1;
const num=v=>Number(v||0);
let goalClock={stamp:'',offset:0};
/** Server-owned reset times also work when the phone clock or timezone is wrong. */
function untilReset(kind){const m=ctx.state().missions||{};
 if(m.now&&goalClock.stamp!==m.now&&Number.isFinite(Date.parse(m.now)))goalClock={stamp:m.now,offset:Date.parse(m.now)-Date.now()};
 const now=Date.now()+(m.now?goalClock.offset:0),target=Date.parse(kind==='week'?m.resets_at:m.daily_resets_at);
 if(Number.isFinite(target))return target-now;
 const local=now+MANILA,start=Math.floor(local/DAY)*DAY;let next=start+DAY;if(kind==='week'){const mon=(new Date(start).getUTCDay()+6)%7;next=start+(7-mon)*DAY;}return next-MANILA-now;}
function left(ms){const s=Math.max(0,Math.floor(ms/1000)),d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60);return d?`${d}d ${h}h`:h?`${h}h ${m}m`:`${m}m`;}
const amt=(asset,v,size=18)=>`<span class="amt-s">${ctx.art(asset,size)}${ctx.countAsset(asset,v)}</span>`;
const ring=(have,need)=>{const p=need?Math.min(100,Math.round(have/need*100)):0;return have>=need?`<span class="ring done">${ctx.glyph('check')}</span>`:`<span class="ring" style="--p:${p}"></span>`;};

// ---------- Goals & check-in ----------
let goalTab='daily';
// Goals (2026-10-31): every task has an icon and a short visual guide in the player's own language (tl), so a first-time
// player sees what to do and where. The flow card shows how goals connect: daily goals → weekly goal → Pald Raffle
// ticket, and goal days → Level 10 → Room Ranking.
const ICON={active:'timer',games:'ranked',chests:'chest',chests_alt:'ranked',bonus_tasks:'gift',ads_or_games:'ad',runs:'ranked',tasks:'gift',games_w:'practice',missions:'daily-goals',checkins:'checkin',spins:'ticket',invite:'invite'};
const OK=()=>`<span class="gv-ok">${ctx.glyph('check')}</span>`;
/** A row of icons joined by moving arrows; an item is an art key, [art key, label] or ready HTML. */
const vis=(...items)=>`<div class="gv-flow">${items.map((x,i)=>{const [k,l]=Array.isArray(x)?x:[x,''];return `${i?'<i class="gv-arr" aria-hidden="true"></i>':''}<span class="gv-i" style="--d:${(i*.45).toFixed(2)}s">${String(k).startsWith('<')?k:ctx.art(k,56)}${l!==''?`<b>${ctx.esc(String(l))}</b>`:''}</span>`;}).join('')}</div>`;
/** A drawn example of an AdsGram task card — never a sponsor's artwork; the real card shows the sponsor's own task. */
function mockTask(slot){const {tl,art,glyph,n,esc}=ctx;const c=(ctx.state().missions?.task_cards||[]).find(x=>x.slot===slot)||{points:slot===1?1000:100,daily:slot===1?5:10};
 return `<div class="gv-task s${slot}"><div class="gv-task-h"><span class="gv-task-ic">${art(slot===2?'points':'gift',18)}</span><b>${esc(tl(slot===1?'g_bonus_card':slot===2?'g_quick_card':'g_sponsor_card'))}</b><em>+${n(c.points)}${art('points',12)}</em></div><div class="gv-task-b"><span class="gv-sp">${glyph('gift','xs')}</span><span class="gv-tx"><b>${esc(tl('g_sponsor_t'))}</b><small>+${n(c.points)}</small></span><span class="gv-go">${esc(tl('gl_go'))}</span></div><small class="gv-task-f">${esc(tl('g_today',{a:0,b:c.daily}))}</small></div>`;}
const cards=(...slots)=>`<div class="gv-cards">${slots.map(mockTask).join('')}</div>`;
/** Steps of each task's guide: [visual, string key] — the key's title, and its description under key+'d'. */
const GUIDE={
 active:()=>[[vis('ranked'),'ga_1'],[vis('ranked','timer'),'ga_2'],[vis(['timer','30:00'],OK()),'ga_3']],
 games:n=>[[vis('ranked'),'gg_1'],[vis(['ranked','45s'],'xp'),'gg_2'],[vis(['ranked',n+'×'],OK()),'gg_3']],
 chests:n=>[[vis('ranked'),'gc_1'],[vis('ranked','chest'),'gc_2'],[vis('chest','ad','points'),'gc_3'],[vis(['chest',n+'×'],OK()),'gc_4']],
 chests_alt:n=>[[vis('ranked'),'gg_1'],[vis(['ranked','+'+n],OK()),'gc_alt']],
 bonus_tasks:n=>[[cards(1),'gb_1'],[vis('gift','users'),'gb_2'],[vis('gift','points',[OK(),n+'×']),'gb_3']],
 ads_or_games:n=>[[vis('ad',['points','+']),'gx_1'],[vis(['ranked','+'+n]),'gx_2']],
 runs:n=>[[vis('ranked'),'gr_1'],[vis(['ranked',n+'×'],OK()),'gr_2']],
 tasks:n=>[[cards(1,2),'gt_1'],[vis('daily-goals','lounge','ticket','trophy','room','raffle','piggy'),'gt_2'],[vis(['gift',n+'×'],OK()),'gt_3']],
 games_w:n=>[[vis('ranked','practice','ranked','practice'),'gw_1'],[vis(['ranked',n+'×'],OK()),'gr_2']],
 missions:n=>[[vis('daily-goals',OK()),'gm_1'],[vis(['daily-goals','1/'+n],'weekly-goals'),'gm_2']],
 checkins:n=>[[vis('checkin'),'gk_1'],[vis(['checkin',n+'×'],OK()),'gk_2']],
 spins:n=>[[vis('ad','ticket'),'gs_1'],[vis('ticket','points'),'gs_2'],[vis(['ticket',n+'×'],OK()),'gs_3']],
 invite:n=>[[vis('invite','friends'),'gi_1'],[vis('friends','ranked'),'gi_2'],[vis(['friends',String(n)],'league-star'),'gi_3']],
};
function guide(key,label,need){const {helpSheet,tl}=ctx;const g=GUIDE[key];if(!g)return;const v={n:need};
 const steps=g(need).map(([html,k])=>({vis:html.startsWith('<div class="gv-')?html:`<div class="gv-flow">${html}</div>`,t:tl(k,v),d:tl(k+'d',v)}));
 if(steps.length===1)steps.push({vis:vis(OK()),t:tl('gl_done'),d:''});
 helpSheet({local:true,title:label,steps});}
/* Days of daily goals the weekly goal needs (raised to 6 on 2026-11-23) — read from the server's targets, never fixed. */
function weeklyDays(m){return num((m.weekly_tasks||[]).find(x=>x.key==='missions')?.need)||num(m.goal_rewards?.weekly_targets?.missions)||5;}
function goalsHelp(){const {helpSheet,tl}=ctx,m=ctx.state().missions||{},f=m.flow||{},need=num(f.room_level)||10,days=num(f.level_days)||7;
 const gr=m.goal_rewards||{daily:{points:500},weekly:{points:5000,iron:8}};
 helpSheet({local:true,title:tl('gf_title'),steps:[
  {vis:vis('daily-goals',['xp','+'+(gr.daily.xp||100)],'league-star','ticket'),t:tl('gfh_1'),d:tl('gfh_1d')},
  {vis:vis(['daily-goals',weeklyDays(m)+'×'],'weekly-goals'),t:tl('gfh_2'),d:tl('gfh_2d',{n:weeklyDays(m)})},
  {vis:vis('weekly-goals','raffle'),t:tl('gfh_3'),d:tl('gfh_3d')},
  {vis:vis(['daily-goals',days+'×'],['level:2','Lv '+need],'room'),t:tl('gfh_4',{n:need}),d:tl('gfh_4d',{n:need,d:days})}],
  rules:[{t:tl('gl_r_daily'),html:`<ul><li>${tl('gl_r_d1')}</li><li>${tl('gl_r_d2')}</li><li>${tl('gl_r_d3')}</li><li>${tl('gl_r_d4')}</li></ul>`},{t:tl('gl_r_weekly'),html:`<ul><li>${tl('gl_r_w1')}</li><li>${tl('gl_r_w3')}</li><li>${tl('gl_r_w2',{p:ctx.n(gr.weekly.points),i:gr.weekly.iron})}</li></ul>`},{t:tl('gl_r_invite'),html:`<ul><li>${tl('gl_r_i1')}</li><li>${tl('gl_r_i2')}</li></ul>`},{t:tl('gl_r_checkin'),html:`<ul><li>${tl('gl_r_c1')}</li><li>${tl('gl_r_c2')}</li><li>${tl('gl_r_c3')}</li></ul>`},{t:tl('gl_r_fund'),html:`<p>${tl('gl_r_f1')}</p>`}]});}
/** How goals connect, at a glance: two short chains with the player's own progress on them. */
function flowCard(m,dt,wt){const {t,art,glyph,esc}=ctx,p=ctx.state().profile||{},f=m.flow||{},lv=num(p.level)||1,need=num(f.room_level)||10,days=num(f.level_days)||7,gd=num(f.goal_days);
 const wDone=m.weekly_claimed?wt.length:wt.filter(x=>num(x.have)>=num(x.need)).length,rf=m.raffle_entry||{},open=lv>=need;
 const node=(icon,label,sub,on)=>`<span class="gf-n${on?' on':''}">${art(icon,30)}<b>${esc(label)}</b><small>${esc(sub)}</small></span>`,arr='<i class="gf-arr" aria-hidden="true"></i>';
 return `<button class="sx-tray gf-card" id="gf-card" type="button" aria-label="${esc(t('gf_title'))}"><span class="gf-h"><b>${glyph('sparkle','xs')}${esc(t('gf_title'))}</b>${glyph('help','xs')}</span>
  <span class="gf-row">${node('daily-goals',t('gf_daily'),`${num(dt.done_count)}/${(dt.tasks||[]).length||4}`,dt.done)}${arr}${node('weekly-goals',t('gf_weekly'),`${wDone}/${wt.length||5}`,wDone>=(wt.length||5))}${arr}${node('raffle',t('gf_raffle'),rf.joined?'#'+rf.entry_no:t('gf_free'),!!rf.joined)}</span>
  <span class="gf-row">${node('daily-goals',t('gf_days'),`${Math.min(gd,days)}/${days}`,gd>=days)}${arr}${node('level:2',t('gf_level',{n:need}),t('gf_you',{n:lv}),open)}${arr}${node('room',t('gf_rooms'),open?t('gf_open'):'🔒',open)}</span></button>`;}
export async function missions(focus){
 const {page,t,tl,art,glyph,api,pending,refresh,go,n,$,$$,toast,esc}=ctx;
 if(focus==='checkin')goalTab='daily';else if(focus==='weekly')goalTab='weekly';else if(focus==='daily')goalTab='daily';
 try{ctx.state().missions=await api('mission.state');}catch(e){if(!ctx.state().missions)throw e;}
 const s=ctx.state(),m=s.missions||{},d=m.daily||{},w=m.weekly||{},dt=m.daily_tasks||{tasks:[]};
 const daily=goalTab==='daily';
 const wt=m.weekly_tasks||Object.entries(m.goal_rewards?.weekly_targets||{runs:50,tasks:30,missions:5,checkins:5,spins:30}).filter(([key])=>!['games','games_rounds'].includes(key)).map(([key,need])=>({key,need,have:num(w[key])}));
 const rows=daily?dt.tasks.map(x=>{const have=num(x.have),need=num(x.need),key=x.key;
   if(key==='active')return {key,have,need,label:t('gl_active'),val:`${Math.floor(have/60)}/${Math.round(need/60)} ${t('min')}`,go:'games'};
   if(key==='games')return {key,have,need,label:t('gl_games',{n:need}),val:`${have}/${need}`,go:'games'};
   if(key==='chests')return {key,have,need,label:t('gl_chests',{n:need}),val:`${have}/${need}`,go:'games'};
   if(key==='chests_alt')return {key,have,need,label:t('gl_chests_alt',{n:need}),val:`${have}/${need}`,go:'games',sub:t('gl_chests_alt_sub')};
   if(key==='bonus_tasks')return {key,have,need,label:t('gl_bonus_tasks',{n:need}),val:`${have}/${need}`,go:'task'};
   return {key,have,need,label:t('gl_ads_or_games',{n:need}),val:`${have}/${need}`,go:'games',alt:{ads:num(x.ads),games:num(x.extra_games),need}};})
  :wt.map(x=>{const labels={runs:'gl_w_runs',tasks:'gl_w_tasks',games:'gl_w_games5',missions:'gl_w_daily',checkins:'gl_w_checkins',spins:'gl_w_spins'};
   return {key:x.key==='games'?'games_w':x.key,have:num(x.have),need:num(x.need),done:!!x.done,label:t(labels[x.key],{n:x.key==='games'?m.goal_rewards?.weekly_targets?.games_rounds||5:x.need}),go:x.key==='missions'?'tab-daily':x.key==='checkins'?'checkin':x.key==='spins'?'wheel':x.key==='tasks'?'task':'games',val:`${Math.min(num(x.have),num(x.need))}/${x.need}`};});
 const okRow=r=>r.done||r.have>=r.need;
 const ready=rows.length>0&&rows.every(okRow),claimed=daily?!!num(d.mission_claimed):!!m.weekly_claimed;
 const gr=m.goal_rewards||{daily:{points:500,xp:100,stars:1},weekly:{points:5000,iron:8,stars:2}};
 const tk=n=>Number(n)>0?`<span class="amt-s gl-tk" title="${t('spin_wheel')}">${art('ticket',20)}+${n}</span>`:'';
 // The weekly goal's free Pald Raffle ticket shows only while this week's raffle takes entries.
 const rfTk=!daily&&Number(gr.weekly.raffle)>0?`<span class="amt-s gl-rf" title="${esc(t('gl_raffle_tk'))}">${art('raffle',20)}+1<small>${t('gl_raffle_tk')}</small></span>`:'';
 const gets=daily?`${amt('points',gr.daily.points)}${amt('xp',gr.daily.xp)}<span class="amt-s">${art('league-star',18)}${gr.daily.stars}</span>${tk(gr.daily.tickets)}`
  :`${amt('points',gr.weekly.points)}${amt('iron',gr.weekly.iron)}<span class="amt-s">${art('league-star',18)}${gr.weekly.stars}</span>${tk(gr.weekly.tickets)}${rfTk}`;
 // Invite friends (optional) sits in its own card, apart from the four daily goals: 1/5 friends = +1 star.
 const inv=m.invites,invCard=daily&&inv?`<section class="sx-tray gl-inv${inv.complete?' done':''}" aria-label="${esc(t('gl_inv_title'))}">
   <div class="gl-inv-h" data-guide="invite" data-need="${inv.target}" role="button" tabindex="0"><span class="gl-ic">${art('invite',30)}</span><span class="tt"><b>${t('gl_inv_title')} <span class="sx-tag opt">${t('optional')}</span></b><small>${t('gl_inv_sub')}</small></span><span class="gl-q" aria-hidden="true">${glyph('help','xs')}</span></div>
   <div class="gl-inv-eq"><span class="gl-eq">${inv.complete?`<b>${t('gl_inv_done')}</b>`:`<b>${Math.min(inv.count,inv.target)}/${inv.target}</b><span>${t('gl_inv_friends')}</span><i>=</i><b>+1</b>${art('league-star',20)}`}</span>${inv.ready?`<button class="sx-mini solid" id="inv-claim">${glyph('video')}${t('gl_claim_star')}</button>`:inv.complete?`<span class="sx-mini done">${glyph('check')}</span>`:`<button class="sx-mini" data-go="invite">${t('gl_inv_go')}</button>`}</div>
   <span class="inv-ladder">${inv.ladder.map((x,i)=>`<i class="${i<inv.claimed?'on':i===inv.claimed&&!inv.complete?'now':''}">${x}</i>`).join('')}</span></section>`:'';
 const done=rows.filter(okRow).length;
 // Check-in tray: the current streak day, claimed days before it, future days dim; day 7 is Gold.
 const rewards=m.rewards||[100,150,200,250,300,400,10],cur=num(m.checkin_day)||1,checked=!!m.checked_in;
 const cells=rewards.map((v,i)=>{const day=i+1,claimedDay=day<cur||(day===cur&&checked),today=day===cur&&!checked;return `<div class="ci-day${claimedDay?' claimed':''}${today?' today':''}${!claimedDay&&!today?' next':''}${day===7?' gold7':''}" aria-label="${t('ci_day',{n:day})}: ${claimedDay?t('ci_claimed'):today?t('ci_today'):t('ci_later')}, ${n(v)} ${day===7?t('gold'):t('points')}">${t('ci_d',{n:day})}${art(day===7?'checkin-7':'points',day===7?24:20)}<b>${n(v)}</b></div>`;}).join('');
 const todayReward=rewards[cur-1]??rewards[0];
 // Each goal: its icon, a thin progress bar, and a tap opens its visual guide (Go still goes straight there).
 const row=r=>{const ok=okRow(r),p=r.need?Math.min(100,r.have/r.need*100):0;return `<div class="sx-row gl-task gl-k-${r.key}${ok?' done':''}" data-guide="${r.key}" data-need="${r.need}" role="button" tabindex="0" aria-label="${esc(r.label)} · ${esc(t('gl_how'))}"><span class="gl-ic">${art(ICON[r.key]||'daily-goals',30)}${ok?`<i class="gl-okb">${glyph('check','xs')}</i>`:''}</span><span class="tt"><b>${r.label}</b>${r.alt?`<span class="alt"><span class="${r.alt.ads>=r.alt.need?'on':''}">${glyph('video','xs')}${t('gl_alt_ads',{a:Math.min(r.alt.ads,r.alt.need),b:r.alt.need})}</span><span class="${r.alt.games>=r.alt.need?'on':''}">${glyph('gamepad','xs')}${t('gl_alt_games',{a:Math.min(r.alt.games,r.alt.need),b:r.alt.need})}</span></span>`:r.sub?`<small>${r.sub}</small>`:''}<span class="gl-bar" aria-hidden="true"><i style="--v:${p.toFixed(0)}%"></i></span></span><span class="val">${r.val}</span><span class="gl-q" aria-hidden="true">${glyph('help','xs')}</span>${ok?`<span class="sx-mini done" aria-label="${t('gl_done')}">${glyph('check')}</span>`:`<button class="sx-mini" data-go="${r.go}">${t('gl_go')}</button>`}</div>`;};
 page({title:t('gl_title'),help:goalsHelp,body:`<div class="sx">
  <div class="sx-seg" role="tablist" aria-label="${t('gl_title')}"><button role="tab" data-gtab="daily" aria-selected="${daily}">${art('daily-goals',18)}${t('gl_daily')}</button><button role="tab" data-gtab="weekly" aria-selected="${!daily}">${art('weekly-goals',18)}${t('gl_weekly')}</button></div>
  <section class="sx-tray" aria-label="${daily?t('gl_daily'):t('gl_weekly')}">
   <p class="gl-tip">${glyph('hand','xs')}<span>${t('gl_tap_how')}</span></p>
   ${rows.map(row).join('')}
   <div class="gl-reward"><div><small>${claimed?t('gl_claimed'):t('gl_finish_all',{a:done,b:rows.length})}</small><div class="gets">${gets}</div></div><button class="btn btn-primary btn-sm" id="goal-claim" ${claimed||!ready?'disabled':''}>${claimed?glyph('check'):glyph('video')}${claimed?t('gl_done'):t('watch_claim')}</button></div>
   <div class="gl-reset"><span>${daily?t('gl_resets_day'):t('gl_resets_week')}</span><b data-reset="${daily?'day':'week'}">${left(untilReset(daily?'day':'week'))}</b></div>
   ${!daily?`<button class="howto-row" data-go="raffle">${art('raffle',30)}<span>${t('gf_raffle')}<small>${m.raffle_entry?.joined?t('gl_raffle_entered',{n:m.raffle_entry.entry_no}):t('gl_raffle_auto')}</small></span>${glyph('chevron')}</button>`:''}
  </section>
  ${invCard}
  <div id="gl-task"></div>
  ${flowCard(m,dt,wt)}
  <section class="sx-tray" id="checkin-panel" aria-label="${t('ci_title')}">
   <div class="ci-head">${art('checkin',30)}<div><b>${t('ci_title')}</b><small class="ci-streak">${art('streak',14)}${checked?t('ci_back_in',{time:left(untilReset('day'))}):t('ci_day_of',{n:cur})}</small></div><button class="sx-help" id="ci-help">${glyph('help')}${t('how_it_works')}</button></div>
   <div class="ci-tray">${cells}</div>
   <button class="btn btn-primary btn-md btn-block ci-claim" id="checkin-claim" ${checked?'disabled':''}>${checked?`${glyph('check')}${t('ci_checked')}`:`${t('ci_claim',{n:cur})} · ${art(cur===7?'gold':'points',18)}${n(todayReward)}`}</button>
   <p class="ci-rule">${glyph('info')}<span>${t('ci_rule')}</span></p>
  </section>
 </div>`});
 import('../partner-task.js?v='+window.PALD_PUBLIC.version).then(m=>m.mount(document.getElementById('gl-task'),ctx,{compact:true,slot:1,scope:'goals'})).catch(()=>{});
 $$('[data-gtab]').forEach(b=>b.onclick=()=>{goalTab=b.dataset.gtab;go('goals/'+goalTab);});
 // Go goes straight to the place; the Bonus task card is on this page (when AdsGram has no task right now, say so).
 $$('[data-go]').forEach(b=>b.onclick=e=>{e.stopPropagation();const g=b.dataset.go;if(g==='task'){const host=$('#gl-task');if(host&&host.firstElementChild)host.scrollIntoView({behavior:'smooth',block:'center'});else toast(tl('g_no_task'));}else if(g==='checkin')$('#checkin-panel').scrollIntoView({behavior:'smooth',block:'center'});else if(g==='tab-daily'){goalTab='daily';go('goals/daily');}else go(g);});
 const openGuide=el=>{const key=el.dataset.guide,label=el.querySelector('b')?.textContent?.trim()||t('gl_title');guide(key,label,num(el.dataset.need));};
 $$('[data-guide]').forEach(el=>{el.onclick=e=>{if(e.target.closest('button'))return;openGuide(el);};el.onkeydown=e=>{if((e.key==='Enter'||e.key===' ')&&!e.target.closest('button')){e.preventDefault();openGuide(el);}};});
 $('#gf-card').onclick=goalsHelp;
 $('#ci-help').onclick=goalsHelp;const ic=$('#inv-claim');if(ic)ic.onclick=e=>{e.stopPropagation();pending(e.currentTarget,async()=>{const r=await api('mission.claim',{kind:'invite_star'});await refresh();toast(r?.next?t('gl_star_next',{n:r.next}):t('gl_star_added'),{art:'league-star'});missions();});};
 $('#goal-claim').onclick=e=>pending(e.currentTarget,async()=>{const r=await api('mission.claim',{kind:goalTab});await refresh();toast(Number(r?.tickets)>0?`${t('reward_added')} · +${r.tickets} ${t('tickets')}`:t('reward_added'),{art:Number(r?.tickets)>0?'ticket':'points'});missions();});
 $('#checkin-claim').onclick=e=>pending(e.currentTarget,async()=>{await api('mission.claim',{kind:'checkin'});await refresh();toast(t('ci_added',{n:n(todayReward)}),{art:cur===7?'gold':'points'});missions();});
 const tick=setInterval(()=>{const el=document.querySelector('[data-reset]');if(!el)return clearInterval(tick);el.textContent=left(untilReset(el.dataset.reset));},30000);ctx.onRouteChange(()=>clearInterval(tick));
 if(focus==='checkin')requestAnimationFrame(()=>$('#checkin-panel')?.scrollIntoView({block:'center'}));
 // First visit: the "how goals help you" guide opens once by itself.
 else{let seen=true;try{seen=localStorage.getItem('pald-gl-flow1')==='1';localStorage.setItem('pald-gl-flow1','1');}catch{}if(!seen)setTimeout(()=>{if($('#gf-card'))goalsHelp();},700);}
}

// ---------- Levels ----------
function levelsHelp(st){const {helpSheet,t}=ctx;const g=st?.level_gates||{2:1,10:7,20:21,30:45,40:75,50:120};
 helpSheet({title:t('lv_how'),steps:[{vis:'xp',t:t('lv_h1'),d:t('lv_h1d',{a:st?.xp_per_round??25,b:st?.xp_per_daily??100})},{vis:'level:2',t:t('lv_h2'),d:t('lv_h2d')},{vis:'level:5',t:t('lv_h3'),d:t('lv_h3d')}],
  rules:[{t:t('lv_r_xp'),html:`<ul><li>${t('lv_r_xp1',{a:st?.xp_per_round??25})}</li><li>${t('lv_r_xp2',{a:st?.xp_per_daily??100})}</li><li>${t('lv_r_xp3',{a:st?.xp_referral??200,b:ctx.n(st?.referral_xp_week_cap??2000)})}</li><li>${t('lv_r_xp4')}</li></ul>`},
   {t:t('lv_r_gates'),html:`<ul><li>${t('lv_r_g1')}</li><li>${t('lv_r_g2',{a:g[10],b:g[20],c:g[30],d:g[40],e:g[50]})}</li><li>${t('lv_r_g3')}</li></ul>`},
   {t:t('lv_r_50'),html:`<ul><li>${t('lv_r_50a')}</li><li>${t('lv_r_50b')}</li><li>${t('lv_r_50c')}</li></ul>`},
   {t:t('lv_r_bonus'),html:`<ul><li>${t('lv_r_b1')}</li><li>${t('lv_r_b2')}</li></ul>`}]});}
function tierSheet(i,level,st){const {openSheet,t,art,glyph}=ctx,x=TIERS[i],g=st?.level_gates||{};const unlocked=level>=x.from;
 openSheet({title:t('lv_tier',{r:x.r}),body:`<div class="sx"><div class="lv-hero"><div class="lv-badge" aria-label="${t('lv_tier',{r:x.r})}">${ctx.profilePortrait({...ctx.state().profile,level:unlocked&&ctx.levelTier(level)===i+1?level:x.from},76,{preview:true})}</div><div><h2>${x.from===x.to?t('lv_level_n',{n:x.from}):t('lv_levels_range',{a:x.from,b:x.to})}</h2><p class="tier-caption ${unlocked?'earned':''}">${glyph(unlocked?'check':'lock')}${t(unlocked?'badge_earned':'badge_locked',{n:x.from})}</p></div></div><div class="badge-inspect"><p>${t('badge_motion_note')}</p><button class="btn btn-soft" id="badge-replay">${glyph('sparkle')}${t(unlocked?'badge_replay':'badge_preview')}</button></div>
  <section class="sx-tray"><div class="sx-row lv-req${unlocked?' met':''}">${unlocked?`<span class="ring done">${glyph('check')}</span>`:'<span class="ring"></span>'}<span class="tt"><b>${t('lv_reach',{n:x.from})}</b>${g[x.from]?`<small>${t('lv_gate_days',{n:g[x.from]})}</small>`:''}</span><span class="v"></span></div>
  <div class="sx-row">${art('chest',24)}<span class="tt"><b>${t('lv_bonus_n',{n:x.bonus})}</b><small>${t('lv_bonus_sub')}</small></span><span class="v"></span></div>
  ${x.unlock?`<div class="sx-row">${glyph('sparkle')}<span class="tt"><b>${t(x.unlock)}</b><small>${unlocked?t('lv_unlocked'):t('lv_preview')}</small></span><span class="v"></span></div>`:''}</section></div>`,foot:`<button class="btn btn-primary btn-md btn-block" data-x="close">${t('got_it')}</button>`});const emblem=document.querySelector('#sheet .portrait-frame');ctx.revealBadge(emblem);document.getElementById('badge-replay').onclick=async()=>{ctx.revealBadge(emblem);await ctx.audio.unlock();ctx.audio.play('promotion','',i+1);};}
export async function progress(){
 const {page,t,art,glyph,api,n,$,$$,go}=ctx,p=ctx.state().profile;
 page({title:t('levels'),help:()=>levelsHelp(null),body:`<div class="sx" id="lv"><div class="sx-sk" style="height:120px"></div><div class="sx-sk" style="height:70px"></div><div class="sx-sk" style="height:160px"></div></div>`});
 const host=$('#lv');let st;try{st=await api('progress.state');if(!host.isConnected)return;}catch(e){ctx.loadError(host,e,progress);return;}
 const level=num(p.level),tier=tierOf(level),max=level>=50,target=Math.min(50,level+1),g=st.level_gates||{};
 const floor=num(p.xp_floor),next=num(p.xp_next),have=Math.max(0,num(p.xp)-floor),need=Math.max(1,next-floor);
 const needRounds=20*(target-1),gate=g[target]||0;
 const reqs=max?[]:[
  {met:num(p.xp)>=next,label:t('lv_req_xp',{n:n(need)}),val:`${n(Math.min(have,need))}/${n(need)}`},
  {met:num(st.lifetime_rounds)>=needRounds,label:t('lv_req_rounds',{n:n(needRounds)}),val:`${n(Math.min(num(st.lifetime_rounds),needRounds))}/${n(needRounds)}`},
  ...(gate?[{met:num(st.mission_days)>=gate,label:gate===1?t('lv_req_days_1'):t('lv_req_days',{n:gate}),val:`${Math.min(num(st.mission_days),gate)}/${gate}`}]:[]),
  ...(target===50?[{met:num(st.first_weeks)>=5||num(st.mastery)>=500,label:t('lv_req_route'),val:t('lv_req_route_v')}]:[])];
 const byGame=st.mastery_by_game&&typeof st.mastery_by_game==='object'?Object.values(st.mastery_by_game).map(Number):[];const games50=byGame.filter(v=>v>=50).length;
 const perks=[TIERS[tier-1].bonus?`<span class="sx-tag action">${art('chest',14)}${t('lv_bonus_n',{n:TIERS[tier-1].bonus})}</span>`:`<span class="sx-tag">${art('chest',14)}${t('lv_no_bonus')}</span>`,...TIERS.slice(1,tier).map(x=>`<span class="sx-tag mint">${glyph('check','xs')}${t(x.unlock)}</span>`)];
 $('#lv').innerHTML=`
  <section class="sx-tray"><div class="lv-hero"><div class="lv-badge" aria-label="${t('lv_tier',{r:TIERS[tier-1].r})}">${art('level:'+tier,76)}</div><div><h2>${t('lv_level_n',{n:level})}</h2><p class="sub">${max?t('lv_top'):t('lv_to_next',{n:n(Math.max(0,next-num(p.xp))),l:target})}</p><div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="${need}" aria-valuenow="${Math.min(have,need)}"><i style="--v:${max?100:Math.min(100,have/need*100)}%"></i></div><div class="lv-xp"><span><b>${n(max?num(p.xp):have)}</b> / ${max?'—':n(need)} XP</span><span>${max?'VI':t('lv_level_n',{n:target})}</span></div></div></div></section>
  <section class="sx-tray" aria-label="${t('lv_journey')}"><div class="lv-tiers">${TIERS.map((x,i)=>`<button class="lv-tier ${i+1===tier?'on':level>=x.from?'':'locked'}" data-tier="${i}" aria-current="${i+1===tier?'step':'false'}" aria-label="${t('lv_tier',{r:x.r})}">${level<x.from?glyph('lock','tier-lock'):''}${art('level:'+(i+1),38)}${x.r}<small>${x.from}</small></button>`).join('')}</div></section>
  ${max?'':`<div class="sx-h"><h2>${t('lv_next_title',{n:target})}</h2></div><section class="sx-tray flush">${reqs.map(r=>`<div class="sx-row lv-req${r.met?' met':''}">${r.met?`<span class="ring done">${glyph('check')}</span>`:'<span class="ring"></span>'}<span class="tt"><b>${r.label}</b></span><span class="v">${r.val}</span></div>`).join('')}</section>`}
  <div class="sx-h"><h2>${t('lv_unlocked_title')}</h2></div><div class="lv-perks">${perks.join('')}</div>
  <div class="sx-h"><h2>${t('lv_50_title')}</h2><button class="lnk" id="lv-help">${t('how_it_works')}</button></div>
  <section class="sx-tray flush"><div class="lv-path"><b>${t('lv_50a')}</b><span class="v">${Math.min(5,num(st.first_weeks))}/5</span><small>${t('lv_50a_sub')}</small><div class="meter"><i style="--v:${Math.min(100,num(st.first_weeks)/5*100)}%"></i></div></div><div class="lv-or">${t('or')}</div><div class="lv-path"><b>${t('lv_50b')}</b><span class="v">${n(Math.min(500,num(st.mastery)))}/500</span><small>${t('lv_50b_sub',{n:Math.min(4,games50)})}</small><div class="meter mint"><i style="--v:${Math.min(100,num(st.mastery)/500*100)}%"></i></div></div></section>
  <section class="sx-tray flush"><button class="sx-row" data-route="league">${art('league:'+p.league,26)}<span class="tt"><b>${t('lv_league_link')}</b><small>${ctx.esc(p.league)} · ${n(p.stars)}/${n(p.next_stars||0)} ${ctx.art('league-star',14)}</small></span>${glyph('chevron','chev')}</button><button class="sx-row" data-route="missions">${art('checkin',26)}<span class="tt"><b>${t('gl_title')}</b><small>${t('lv_goal_days',{n:num(st.mission_days)})}</small></span>${glyph('chevron','chev')}</button></section>`;
 ctx.wire($('#lv'));$('#page-help').onclick=()=>levelsHelp(st);$('#lv-help').onclick=()=>levelsHelp(st);
 $$('.lv-tier[data-tier]').forEach(b=>b.onclick=()=>tierSheet(Number(b.dataset.tier),level,st));
}

// ---------- History ----------
const KIND={game_chest:['chest','hx_chest'],game_irons:['iron','hx_irons'],ad_bonus:['ad','hx_ad'],welcome:['welcome-gift','hx_welcome'],checkin:['checkin','hx_checkin'],daily_mission:['daily-goals','hx_daily'],weekly_mission:['weekly-goals','hx_weekly'],ranking_award:['trophy','hx_ranking'],league_award:['league-star','hx_league'],team_award:['piggy','hx_team'],piggy_award:['piggy','hx_team'],referral_commission:['invite','hx_referral'],referral_level:['iron','hx_referral_level'],convert:['convert-pg','hx_convert'],shop:['shop','hx_shop'],withdrawal_hold:['wallet','hx_wd_hold'],withdrawal_refund:['wallet','hx_wd_refund'],withdrawal_paid:['wallet','hx_wd_paid'],admin_adjustment:['history','hx_adjust'],wheel_prize:['ticket','hx_wheel'],wheel_jackpot:['blue','hx_wheel_jackpot'],partner_task:['gift','hx_task'],
 // Obsidian Mining (2026-11-13): these rows showed their raw kind ("obs mining") in the wallet and History.
 obs_mining:['obsedian','hx_obs_mining'],obs_boost:['obsedian','hx_obs_boost'],obs_convert:['obsedian','hx_obs_convert'],
 obs_withdrawal_hold:['wallet','hx_obs_wd_hold'],obs_withdrawal_refund:['wallet','hx_obs_wd_refund'],obs_withdrawal_paid:['wallet','hx_obs_wd_paid']};
let histTab='money';
function dayLabel(iso){const d=new Date(iso.replace(' ','T')+'Z'),today=new Date(),y=new Date(Date.now()-DAY);const same=(a,b)=>a.toDateString()===b.toDateString();return same(d,today)?ctx.t('today'):same(d,y)?ctx.t('yesterday'):d.toLocaleDateString(undefined,{weekday:'short',month:'short',day:'numeric'});}
export function transactions(rows,groups={last:''}){const {t,art,esc,countAsset}=ctx;
 return rows.map(x=>{let data={};try{data=JSON.parse(x.data_json||'{}');}catch{}const [icon,key]=KIND[x.kind]||['history',''];const deltas=Object.entries(x.deltas||{}).filter(([,v])=>String(v)!=='0');
  if(x.kind==='convert'&&data.to==='blue')data.icon='convert-gb';
  const amounts=deltas.length?deltas.map(([a,v])=>{const neg=String(v).startsWith('-');return `<span class="hx-amt ${neg?'minus':'plus'}">${neg?'−':'+'}${countAsset(a,String(v).replace('-',''))}${art(a,16)}</span>`;}).join(''):x.kind==='withdrawal_paid'?`<span class="wd-status paid">${t('wd_paid')}</span>`:'';
  const day=dayLabel(x.created_at),head=day!==groups.last?`<div class="hx-day">${esc(day)}</div>`:'';groups.last=day;
  return `${head}<div class="sx-tray flush"><div class="sx-row hx-row">${art(data.icon||icon,30)}<span class="tt"><b>${esc(key?t(key):x.kind.replaceAll('_',' '))}</b><small>${new Date(x.created_at.replace(' ','T')+'Z').toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'})} · #${esc(x.id)}${data.reference?` · ${esc(data.reference)}`:''}</small></span><span class="v" style="display:grid;justify-items:end;gap:2px">${amounts}</span></div></div>`;}).join('');}
export async function history(){
 const {page,t,api,art,esc,n,$,$$,pending,gameMeta,glyph}=ctx;
 page({title:t('history'),body:`<div class="sx"><div class="sx-seg" role="tablist"><button role="tab" data-htab="money" aria-selected="${histTab==='money'}">${t('hx_money')}</button><button role="tab" data-htab="games" aria-selected="${histTab==='games'}">${t('hx_games')}</button></div><div id="hx" class="sx"><div class="sx-sk"></div><div class="sx-sk"></div><div class="sx-sk"></div></div></div>`});
 $$('[data-htab]').forEach(b=>b.onclick=()=>{histTab=b.dataset.htab;history();});
 const historyHost=$('#hx');let d;try{d=await api('history');if(!historyHost.isConnected)return;}catch(e){ctx.loadError(historyHost,e,history);return;}
 if(histTab==='money'){const groups={last:''};$('#hx').innerHTML=d.transactions.length?transactions(d.transactions,groups)+(d.transactions.length===30?`<button class="sx-mini hx-more" id="hx-more">${t('load_more')}</button>`:''):`<div class="sx-tray"><div class="sx-empty">${art('empty-wallet',64)}<b>${t('hx_empty')}</b><p>${t('hx_empty_sub')}</p></div></div>`;
  const more=()=>{const btn=$('#hx-more');if(!btn)return;btn.onclick=e=>pending(e.currentTarget,async()=>{const x=await api('history',{before:Number(d.transactions.at(-1).id)});btn.insertAdjacentHTML('beforebegin',transactions(x.transactions,groups));d.transactions=x.transactions;if(x.transactions.length<30)btn.remove();});};more();}
 else{const runs=d.runs||[];$('#hx').innerHTML=runs.length?`<section class="sx-tray flush">${runs.map(r=>{const meta=gameMeta(r.game)||{};return `<button class="sx-row hx-row" data-route="game/${esc(r.game)}">${art('icon:'+r.game,32)}<span class="tt"><b>${esc(meta.name||r.game)}</b><small>${r.mode==='practice'?t('hx_practice'):r.valid?t('hx_valid_'+(r.mode==='boosted'?'boosted':'ranked')):t('hx_not_counted')} · ${r.finished_at?dayLabel(r.finished_at):t('hx_unfinished')}</small></span><span class="v">${n(r.metric)}<small>${esc(meta.score_name||t('score'))}</small></span></button>`;}).join('')}</section>`:`<div class="sx-tray"><div class="sx-empty">${art('practice',64)}<b>${t('hx_no_rounds')}</b><p>${t('hx_no_rounds_sub')}</p><button class="btn btn-primary btn-sm" data-route="games">${t('find_game')}</button></div></div>`;ctx.wire($('#hx'));}
}

// ---------- Profile ----------
export function profile(){
 const {page,t,esc,n,art,glyph,copy,confirmAction,api,signedOut,$,avatarArt}=ctx,s=ctx.state(),p=s.profile,b=s.balances||{};
 const row=(route,key,label,sub='')=>`<button class="sx-row" data-route="${route}">${art(key,26)}<span class="tt"><b>${esc(label)}</b>${sub?`<small>${esc(sub)}${key==='league-star'?art('league-star',14):''}</small>`:''}</span>${glyph('chevron','chev')}</button>`;
 page({title:t('profile'),body:`<div class="sx">
  <section class="sx-tray"><div class="pf-head"><span class="profile-portrait">${ctx.profilePortrait(p,54)}</span><div><h2>${esc(p.name)}</h2><p><span class="sx-tag action">${t('lv_level_n',{n:p.level})} · ${esc(p.roman)}</span><span class="sx-tag gold">${esc(p.league)} · ${n(p.stars)}${ctx.art('league-star',14)}</span></p></div><button class="icon-btn sm" id="pf-code" aria-label="${t('pf_copy_code')}">${glyph('copy')}</button></div>
   <div class="pf-stats">${[['points','points'],['gold','gold'],['blue','blue'],['iron','iron']].map(([a,l])=>`<div class="pf-stat">${art(a,20)}<b>${ctx.compact(Number(b[a]||0)/({gold:1000,blue:1e6}[a]||1))}</b>${t(l==='iron'?'irons':l)}</div>`).join('')}</div></section>
  <section class="sx-tray flush">${row('levels','level:'+tierOf(num(p.level)),t('levels'),t('lv_level_n',{n:p.level}))}${row('league','league-star',t('pf_league'),`${p.league} · ${n(p.stars)}/${n(p.next_stars||0)}`)}${row('missions','checkin',t('gl_title'))}${row('history','history',t('history'))}</section>
  ${(()=>{const r=s.my_review;if(!r)return '';const st='\u2605'.repeat(r.stars)+'\u2606'.repeat(5-r.stars);return `<section class="sx-tray pf-review"><small>Your review · ${esc(r.date)}</small><b class="pf-review-stars" aria-label="${r.stars} / 5">${st}</b>${r.title?`<strong>${esc(r.title)}</strong>`:''}${r.body?`<p>${esc(r.body)}</p>`:''}<em>${r.status==='hidden'?'Hidden by moderation':(r.points_back?`+${n(r.points_back)} Points back ${r.points_state==='credited'?'received':'on the way'}`:'Published')}</em><a href="https://waizearn.com/reviews.php" target="_blank" rel="noopener">See all reviews</a></section>`;})()}
  <section class="sx-tray flush">${row('wallet','wallet',t('wallet'))}${row('invite','invite',t('invite'))}${row('friends','friends',t('friends'))}${row('settings','profile',t('settings'))}${row('help','chat',t('help'))}</section>
 </div>`});
 $('#pf-code').onclick=()=>copy(p.code);
}

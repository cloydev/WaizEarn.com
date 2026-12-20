// Play view (Pald Arcade V2): game overview → get ready → stage (games.js) → results.
// Per-game copy, HUD, result sections and podiums come from assets/js/games/<key>.js.
const version=window.PALD_PUBLIC.version;
let ctx;
export function init(context){ctx=context;}
const shell=()=>ctx.bounded(import(`../games.js?v=${version}`));
async function game(key){return (await shell()).loadGame(key,ctx.registerStrings);}
const store={get:(k,d)=>{try{return localStorage.getItem('pald-'+k)??d;}catch{return d;}},set:(k,v)=>{try{localStorage.setItem('pald-'+k,v);}catch{}}};

const FACTS={
 'trace-trail':[['clock','50 sec'],['layers','3 paths'],['heart','3 hearts','heart']],
 'pop-quiz':[['ticket','10 questions'],['timer','12 sec each']],
 'piano-rush':[['clock','50 sec'],['music','80 notes'],['chart','4 lanes']],
 'pair-peek':[['clock','50 sec'],['layers','8 pairs'],['grid','2 boards']],
 'hue-hunt':[['clock','45 sec'],['grid','20 grids'],['x','3 mistakes end it']],
 'stack-snap':[['clock','50 sec'],['layers','30 blocks'],['heart','3 lives','heart']],
 'orbit-tap':[['clock','45 sec'],['target','36 gates'],['x','5 misses end it']],
 'slide-path':[['clock','60 sec'],['grid','3 puzzles'],['undo','Fewer moves score more']],
};
const WIN={'trace-trail':'Nice run!','pop-quiz':'Quiz complete!','piano-rush':'Great play!','pair-peek':'Great game!','hue-hunt':'Round complete!','stack-snap':'Nice stack!','orbit-tap':'Great timing!','slide-path':'Path complete!'};

export async function howTo(key,{onStart}={}){const {helpSheet,gameMeta,t}=ctx;const mod=await game(key);const g=gameMeta(key);const rules=ctx.state().arcade?.rules?.common?{...ctx.state().arcade.rules.common,...(ctx.state().arcade.rules.games?.[key]||{})}:{};const {helpRules}=await shell();
 helpSheet({title:g.name,steps:(mod.tutorial||[]).map((s,i)=>({vis:key+':'+i,t:s.title||s.t,d:s.text||s.d})),rules:helpRules(mod,rules,t),cta:onStart?t('start_game'):t('got_it'),onDone:onStart||null});}

export async function gameOverview(key){
 const {page,t,esc,art,glyph,go,$,n,gameMeta,prizeOf,api,energy,openSheet,state:S}=ctx,state=S();
 if(!state.games[key]||state.games[key].resting)return go('home');   // paused by the operator: no game page (2026-11-14)
 const g=gameMeta(key),pz=prizeOf(key),mod=await game(key);
 let mode=store.get('mode-'+key,'ranked');
 const [slots,stats]=await Promise.all([api('game.slots',{game:key}).catch(()=>null),api('game.stats',{game:key}).catch(()=>null)]);
 if(slots?.energy)state.arcade.energy=slots.energy;
 const adPer=Number(state.ad_boost?.rules?.games?.[key]||0);const facts=(FACTS[key]||[]).map(([gl,label,cls])=>`<span class="gp-fact${cls?' '+cls:''}">${gl==='clock'||gl==='timer'?art('timer',16):glyph(gl,'xs')}${esc(t(label))}</span>`).join('')+(adPer?`<span class="gp-fact adb" title="${esc(t('ad_per_title'))}">${glyph('play','xs')}${esc(t('ad_per',{n:n(adPer)}))}</span>`:'');
 const wk=Math.min(10,slots?.week_ranked??stats?.week_ranked??0);
 const tiles=[
  {id:'rank',art:'trophy',label:t('rankings'),badge:wk>=10?'✓':`${wk}/10`},
  {id:'energy',art:'energy',label:t('energy'),badge:`${energy().energy}/${energy().cap}`},
  {id:'tools',art:'ad',label:t('ad_tools')},
  {id:'stats',art:'accuracy',label:t('my_stats')},
 ];
 page({title:g.name,help:()=>howTo(key),active:'home',body:`<div class="gp">
  <section class="gp-hero g-${key}"><span class="gc-bg" aria-hidden="true"></span><span class="gp-sparks" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span><span class="gp-art" aria-hidden="true">${ctx.cover(key)}</span><div class="gp-id"><h2>${esc(g.name)}</h2><p>${esc(g.mech)}</p></div><button class="gc-more" id="game-more" aria-label="${t('more_options')}">${glyph('more')}</button></section>
  <div class="gp-facts">${facts}</div>
  <button class="gp-prize" data-route="rankings/${key}">${art('gold',48)}<span class="pv"><span class="k">${t('total_prizes')} · ${t('this_week')}</span>${pz.poolFunded?`<b class="num">${n(pz.totalGold,3)}</b>`:`<span class="none">${t('prize_not_ready')}</span>`}</span>${glyph('chevron','chev')}</button>
  <div class="gp-mode" role="radiogroup" aria-label="${t('mode')}"><button role="radio" data-mode="ranked"><span class="mi">${art('ranked',30)}</span><span><b>${t('ranked')}</b><small>${t('mode_ranked_sub')}</small></span></button><button role="radio" data-mode="practice"><span class="mi">${art('practice',30)}</span><span><b>${t('practice')}</b><small>${t('mode_practice_sub')}</small></span></button></div>
  <button class="btn btn-primary btn-block gp-play" id="ov-play"></button>
  <p class="gp-meta" id="ov-meta"></p>
  <div id="ov-note"></div>
  <nav class="gp-tiles" aria-label="${esc(g.name)}">${tiles.map(x=>`<button class="gp-tile" data-tile="${x.id}">${x.badge?`<span class="badge">${x.badge}</span>`:''}${x.art?art(x.art,30):`<span class="art" style="width:30px;height:30px">${glyph(x.glyph)}</span>`}<span>${esc(x.label)}</span></button>`).join('')}</nav>
  <button class="gp-how" data-tile="help">${art('help',26)}<span>${t('how_it_works')}<small>${t('how_sub')}</small></span>${glyph('chevron','chev')}</button>
 </div>`});
 $('#game-more').onclick=()=>ctx.gameMenu(key);
 const paint=()=>{const e=energy(),ranked=mode==='ranked';document.querySelectorAll('[data-mode]').forEach(b=>b.setAttribute('aria-checked',String(b.dataset.mode===mode)));
  let label=`${glyph('bolt','bolt')}${t('play_cost')}`,disabled=false,note='',warn=false;
  if(g.resting){disabled=true;label=`${art('maintenance',20)}${t('resting')}`;note=t('resting_note');warn=true;}
  else if(slots&&!slots.active){disabled=true;note=t('opens_monday');}
  else if(!ranked){label=`${glyph('gamepad')}${t('practice_free')}`;note=t('practice_no_rewards');}
  else if(slots&&slots.ranked_left<=0){disabled=true;note=t('ranked_used');warn=true;}
  else if(e.energy<1){label=`${glyph('bolt','bolt')}${t('get_energy')}`;note=t('no_energy_sub');warn=true;}
  else if(slots&&(!slots.funded||slots.rewarded_left<=0)){label=`${glyph('bolt','bolt')}${t('score_only')}`;note=!slots.funded?t('rewards_paused'):t('reward_rounds_used');warn=true;}
  else if(slots)note=t('chest_line',{a:slots.chest_range[0],b:slots.chest_range[1]});
  const chestGoal=ranked&&slots?t('chest_goal',{target:n(slots.chest_score_target||1000),left:n(slots.chest_quota?.left??30),limit:n(slots.chest_quota?.limit??30)}):'';
  const btn=$('#ov-play');btn.innerHTML=label;btn.disabled=disabled;
  $('#ov-meta').innerHTML=slots?[`<span><b>${slots.ranked_left}/${slots.ranked_cap}</b> ${t('ranked_left')}</span>`,`<span><b>${slots.funded?slots.rewarded_left:0}/${slots.rewarded_cap}</b> ${t('reward_rounds')}</span>`,`<span>${art('energy',14)}<b>${e.energy}/${e.cap}</b></span>`].join('<i>·</i>'):'';
  $('#ov-note').innerHTML=(note?`<div class="gp-note${warn?' warn':''}">${glyph(warn?'info':'sparkle','sm')}<span>${esc(note)}</span></div>`:'')+(chestGoal?`<p class="gp-chest-goal">${art('chest',22)}<span>${esc(chestGoal)}</span></p>`:'');};
 document.querySelectorAll('[data-mode]').forEach(b=>b.onclick=()=>{mode=b.dataset.mode;store.set('mode-'+key,mode);paint();});
 $('#ov-play').onclick=()=>{if(mode==='ranked'&&energy().energy<1)return noEnergySheet(key);go(`play/${key}/${mode}`);};
 document.querySelectorAll('[data-tile]').forEach(b=>b.onclick=()=>{const id=b.dataset.tile;
  if(id==='rank')return go('rankings/'+key);
  if(id==='help')return howTo(key);
  if(id==='energy')return go('energy');
  if(id==='tools'){const tools=Object.entries(state.arcade?.rules?.games?.[key]?.tools||{});openSheet({title:t('ad_tools'),body:`<p class="muted small" style="margin-bottom:12px">${esc(t('tools_intro'))}</p><div class="list">${tools.map(([tk,label])=>{const m=mod.tools?.[tk]||{};return `<div class="list-row">${art('ad',30)}<span class="label">${esc(t(m.label||label))} · ${t('ad')}<small>${esc(m.help||'')}</small></span></div>`;}).join('')}</div><div class="notice warn" style="margin-top:12px">${glyph('info')}<span><b>${t('boosted_title')}</b>${esc(t('tools_boost'))}</span></div>`,foot:`<button class="btn btn-soft btn-md btn-block" data-x="close">${t('got_it')}</button>`});return;}
  if(id==='stats'){const s=stats||{best:0,week_best:0,week_ranked:0,last:[]};openSheet({title:t('my_stats'),body:`<div class="stat-strip" style="--cols:3"><div><div class="k">${t('best_score')}</div><div class="v">${n(s.best)}</div></div><div><div class="k">${t('this_week')}</div><div class="v">${n(s.week_best)}</div></div><div><div class="k">${t('ranked_rounds')}</div><div class="v">${Math.min(10,s.week_ranked)}/10</div></div></div><h4 style="margin:16px 2px 8px">${t('recent_rounds')}</h4>${s.last?.length?`<div class="list">${s.last.map(r=>`<div class="list-row"><span class="label">${n(r.metric)} <small>${esc(g.score_name||t('score'))}</small></span><span class="tag ${r.mode==='ranked'?'action':r.mode==='boosted'?'gold':''}">${t(r.mode)}</span><span class="value">${new Date(String(r.at).replace(' ','T')).toLocaleDateString()}</span></div>`).join('')}</div>`:`<p class="muted">${t('no_rounds_yet')}</p>`}`});}
 });
 paint();
}

function noEnergySheet(key){const {openSheet,t,art,glyph,go,energy,fmtTime}=ctx;const e=energy();openSheet({title:t('no_energy'),body:`<div class="energy-hero">${art('energy',72)}<div class="big">${e.energy}/${e.cap}</div><div class="sub">${t('plus_one_in',{t:fmtTime(e.next_in||0)})}</div></div><p class="reason">${t('energy_ads_used',{a:e.ads_used||0,b:e.ad_grants||10})}</p>`,foot:`<div class="stack tight"><button class="btn btn-soft btn-lg btn-block" id="ne-energy">${glyph('video')}${t('get_energy')}</button><button class="btn btn-primary btn-lg btn-block" id="ne-practice">${glyph('gamepad')}${t('practice_free')}</button><p class="reason">${t('practice_no_rewards')}</p></div>`});document.getElementById('ne-energy').onclick=()=>go('energy');document.getElementById('ne-practice').onclick=()=>{store.set('mode-'+key,'practice');go(`play/${key}/practice`);};}

/** #play/<key>[/<mode>]: resume an unfinished run, else prepare (free) → ready → ack (spends energy) → stage. */
export async function startGame(key,modeArg){
 const {api,t,go,toast,state:S}=ctx;const state=S();
 if(!state.games[key]||state.games[key].resting)return go('home');   // paused by the operator: no game page (2026-11-14)
 try{const cur=await api('game.current');if(cur?.run){if(cur.run.game===key)return launch(cur.run,true);const pick=await unfinished(cur.run.game,key);if(pick==='resume')return launch(cur.run,true);if(pick==='end'){await api('game.finish',{id:cur.run.id,abandon:true});}else return gameOverview(key);}}catch{}
 const mode=modeArg==='practice'||modeArg==='ranked'?modeArg:store.get('mode-'+key,'ranked');
 if(mode==='ranked'&&ctx.energy().energy<1){await gameOverview(key);return noEnergySheet(key);}
 if(!store.get('seen-'+key)){await gameOverview(key);store.set('seen-'+key,'1');return howTo(key,{onStart:()=>go(`play/${key}/${mode}`)});}
 let prep;try{prep=await api('game.prepare',{game:key,mode});}catch(e){toast(e.message);return gameOverview(key);}
 await getReady(key,mode);
 let run;try{run=await api('game.ack',{preparation:prep.preparation});}catch(e){toast(e.message);return gameOverview(key);}
 if(run.energy){state.arcade.energy=run.energy;}
 return launch(run,false);
}
function unfinished(other,key){const {openSheet,closeSheet,t,esc,gameMeta}=ctx;const o=gameMeta(other),g=gameMeta(key);return new Promise(resolve=>{let done=false;const fin=v=>{if(done)return;done=true;closeSheet();resolve(v);};openSheet({title:t('unfinished_title'),body:`<p class="muted">${esc(t('unfinished_sub',{game:o.name}))}</p>`,foot:`<div class="stack tight"><button class="btn btn-primary btn-lg btn-block" id="uf-resume">${esc(t('resume_game',{game:o.name}))}</button><button class="btn btn-soft btn-lg btn-block" id="uf-end">${esc(t('end_and_play',{game:g.name}))}</button></div>`});document.getElementById('uf-resume').onclick=()=>fin('resume');document.getElementById('uf-end').onclick=()=>fin('end');ctx.state();const d=document.getElementById('sheet');d.addEventListener('close',()=>fin('cancel'),{once:true});});}
async function launch(run,resumed){const {toast,t,go}=ctx;const mod=await shell();
 const controller=await mod.play(run,{...ctx,finish:async result=>{ctx.setRoute('result/'+result.id);await resultPage(result);ctx.refresh().catch(()=>{});},cancel:()=>go('game/'+run.game)});
 ctx.setGame(controller);if(resumed)toast(t('resumed'));}
function getReady(key,mode){return new Promise(resolve=>{const root=document.getElementById('app'),g=ctx.gameMeta(key);document.body.classList.add('playing');root.innerHTML=`<div class="play g-${key}"><div class="ready"><span class="ready-art st-${key}">${ctx.cover(key)}</span><h2>${ctx.esc(g.name)}</h2><p>${mode==='practice'?ctx.t('practice_note'):ctx.t('ranked_sub')}</p><div class="count" id="ready-n">3</div></div></div>`;let n=3;ctx.audio.play('count');const step=()=>{n--;const el=document.getElementById('ready-n');if(!el)return resolve();if(n<=0){el.textContent=ctx.t('go');ctx.audio.play('go',key);setTimeout(resolve,350);}else{el.textContent=n;ctx.audio.play('count');setTimeout(step,600);}};setTimeout(step,600);});}

// ----- results -----
const clock=s=>`${Math.floor(s/60)}:${String(s%60).padStart(2,'0')}`;
let resultSound='';
export async function resultPage(r){
 const {page,t,esc,art,glyph,n,pending,api,refresh,toast,$,cover,gameMeta,haptic}=ctx,state=ctx.state();
 const g=gameMeta(r.game);let mod={};try{mod=await game(r.game);}catch{}
 const s=r.summary||{};const won=r.valid&&!/time|left|three|ended|fail|miss|fell|lost/i.test(String(r.reason||''))||r.valid&&s.completed;
 const title=r.valid?(won?WIN[r.game]||t('round_complete'):t('round_over')):(r.mode==='practice'?t('practice_done'):t('round_over'));
 const stats=(mod.stats?mod.stats(r):[{k:t('score'),v:n(r.metric)},{k:t('global_score'),v:n(r.normalized)+'/1000'},{k:t('mode'),v:t(!r.valid&&r.mode!=='practice'?'not_completed':r.mode)}]);
 const detail=(()=>{try{return mod.result?mod.result(r,{escape:esc,esc,art,glyph,t,n}):'';}catch{return '';}})();
 const cv=r.chest||null;if(cv?.state==='opened'&&!r.chest_claimed)r={...r,chest_claimed:true,chest_points:cv.points};
 const wait=cv?.state==='waiting'?Number(cv.unlock_in||0):0,unit=g.score_name||t('score'),chestOpen=!!(r.chest_id&&!r.chest_claimed&&cv?.state!=='gone');
 const iron=Number(r.reward_iron||4),adGame=Number(state.ad_boost?.rules?.games?.[r.game]||0),adGlobal=Number(state.ad_boost?.rules?.global||0);
 // Rewards, the round's own first: its Irons (one video collects them), the XP already added, then the chest.
 const tiles=[
  r.reward_ready?`<div class="reward-tile rt-ready">${art('iron',44)}<b>+${n(iron)}</b><small>${t('res_ready')}</small></div>`:r.iron?`<div class="reward-tile rt-done">${art('iron',44)}<b>+${n(r.iron)}</b><small>${t('res_claimed')}</small></div>`:`<div class="reward-tile off">${art('iron',44)}<b>—</b><small>${t('irons')}</small></div>`,
  r.xp?`<div class="reward-tile rt-done">${art('xp',44)}<b>+${n(r.xp)}</b><small>XP</small></div>`:`<div class="reward-tile off">${art('xp',44)}<b>—</b><small>XP</small></div>`,
  chestOpen?`<div class="reward-tile chest-tile rt-ready">${art('chest',44)}<b>${t('chest')}</b><button class="btn btn-primary btn-sm" id="res-chest" ${wait>0?`disabled data-wait="${Date.now()+wait*1000}"`:''}>${wait>0?t('chest_wait_btn',{t:clock(wait)}):glyph('video')+t('open')}</button></div>`
  :r.chest_points?`<div class="reward-tile rt-done">${art('points',44)}<b>+${n(r.chest_points)}</b><small>${t('points')}</small></div>`
  :cv?.state==='gone'?`<div class="reward-tile off">${art('chest',44)}<b>${t('chest_gone_short')}</b><small>${t('chest_given_up')}</small></div>`
  :`<div class="reward-tile off">${art('chest',44)}<b>${t('no_chest')}</b><small>${t('res_chest_hint',{target:n(ctx.state().arcade?.rules?.games?.[r.game]?.chest_score_target||ctx.state().arcade?.rules?.common?.chest_score_target||1000)})}</small></div>`];
 const status=r.mode==='practice'?`<div class="notice">${glyph('gamepad')}<span><b>${t('practice')}</b>${t('practice_no_rewards')}</span></div>`:r.ranked?`<div class="notice ok">${glyph('check')}<span><b>${t('score_saved_title')}</b>${t('score_saved_ranked')}</span></div>`:r.mode==='boosted'&&r.valid?`<div class="notice warn">${glyph('bolt')}<span><b>${t('boosted_title')}</b>${t('boosted_result')}</span></div>`:'';
 const boostNote=r.boosted&&r.ranked?`<div class="notice ok boost">${glyph('bolt')}<span><b>${t('boosted_title')}</b>${t('boosted_result')}</span></div>`:'';
 const reason=!r.valid&&r.mode!=='practice'?`<div class="notice bad">${glyph('info')}<span><b>${t('not_completed')}</b>${esc(r.reason||t('not_completed_sub'))}</span></div>`:'';
 // What every claim video also earns on the rankings (the server credits it once the video is confirmed).
 const bonus=(r.reward_ready||chestOpen)&&(adGame||adGlobal)?`<p class="rs-bonus">${art('ad',22)}<span>${t('res_bonus',{a:n(adGame),unit:esc(unit),g:n(adGlobal)})}</span></p>`:'';
 page({title:g.name,backTo:'home',help:()=>howTo(r.game),body:`<div class="res rs2 g-${r.game}">
  <section class="rs-hero"><div class="confetti" aria-hidden="true">${won?confetti():''}</div><span class="res-art st-${r.game}">${cover(r.game)}</span><div class="rs-tt"><h2>${esc(title)}</h2>${r.reason&&r.reason!==title?`<p>${esc(r.reason)}</p>`:''}<div class="rs-score"><small>${esc(unit)}</small><b>${n(r.metric)}</b></div></div></section>
  <section class="rs-rewards${r.reward_ready||chestOpen?' is-ready':''}"><div class="rs-head"><h3>${t('rewards')}</h3>${r.reward_ready?`<span class="tag gold">${t('res_ready')}</span>`:r.iron?`<span class="tag mint">${glyph('check','xs')}${t('res_claimed')}</span>`:''}</div><div class="reward-tiles">${tiles.join('')}</div>${r.reward_ready?`<button class="btn btn-primary btn-lg btn-block rs-claim" id="round-claim">${glyph('video')}<span>${t('res_claim_btn')}</span><span class="rs-claim-amt">${art('iron',22)}+${n(iron)}</span></button>`:''}${bonus}${r.reward_ready?`<p class="rs-safe">${glyph('check','xs')}<span>${t('res_saved_note')}</span></p>`:''}${r.reward_ready&&r.score_reward?`<p class="rs-safe rs-earned">${art('iron',18)}<span>${t('res_score_earned',{target:n(r.reward_target||1000)})}</span></p>`:''}</section>
  <div class="stat-strip" style="--cols:${stats.length}">${stats.map(x=>`<div><div class="k">${esc(x.k)}</div><div class="v ${x.cls||''}">${esc(x.v)}</div></div>`).join('')}</div>
  <div class="res-status">${reason}${status}${boostNote}</div>
  <div class="res-actions"><button class="btn btn-soft btn-md" data-route="rankings/${r.game}">${glyph('chart')}${t('view_ranking')}</button><button class="btn btn-primary btn-md" data-route="play/${r.game}">${glyph('bolt','bolt')}${t('play_again')}</button></div>
  ${detail?`<div class="res-detail">${detail}</div>`:''}
  <a class="link-btn" style="justify-content:center;width:100%" href="#home" data-route="home">${glyph('home')}${t('back_to_games')}</a></div>`});
 if(won)haptic?.('ok');
 if(resultSound!==r.id){resultSound=r.id;ctx.audio.play(won?'win':r.valid?'correct':'timeout',r.game);}
 const claimButton=$('#round-claim');if(claimButton)claimButton.onclick=e=>pending(e.currentTarget,async()=>{const result=await api('game.reward',{id:r.id});await resultPage(result);refresh().catch(()=>{});toast(t('res_claimed_toast'),{art:'iron'});});
 const wb=$('#res-chest[data-wait]');if(wb){const until=Number(wb.dataset.wait);const iv=setInterval(()=>{if(!wb.isConnected)return clearInterval(iv);const left=Math.max(0,Math.ceil((until-Date.now())/1000));if(left>0){wb.textContent=t('chest_wait_btn',{t:clock(left)});return;}clearInterval(iv);wb.disabled=false;wb.removeAttribute('data-wait');wb.textContent=t('open');wb.classList.add('ready-pulse');ctx.audio.play('chest',r.game);},1000);}
 const ch=$('#res-chest');if(ch)ch.onclick=e=>pending(e.currentTarget,async()=>{const c=await api('chest.claim',{id:r.chest_id});await refresh();revealChest(c.points);resultPage({...r,chest_claimed:true,chest_points:c.points});});
 const pr=r.promotion;const promoKey='pald-promotion:'+r.id;let seen=false;try{seen=!!sessionStorage.getItem(promoKey);}catch{}if(!seen&&pr&&(pr.level_to>pr.level_from||pr.league_to>pr.league_from)){try{sessionStorage.setItem(promoKey,'1');}catch{}setTimeout(()=>promotion(pr),900);}
}
function confetti(){const cols=['#8B8CF8','#79D7C3','#F39E9B','#F6C85A','#DFA4B4'];return Array.from({length:18},(_,i)=>`<i style="left:${5+i*5}%;background:${cols[i%5]};--dx:${(i%2?1:-1)*(10+i*3)}px;--dy:${70+i*4}px;--rot:${120+i*30}deg;animation-delay:${i*25}ms"></i>`).join('');}
function revealChest(points,then){const {openSheet,art,t,n,closeSheet}=ctx;ctx.audio.play('chest');openSheet({title:'',cls:'reveal',body:`<div class="chest-reveal"><span class="cr-closed">${art('chest',120)}</span><span class="cr-open">${art('chest-open',120)}</span><div class="cr-amt">+${n(points)} ${art('points',30)}</div><p class="muted">${t('added_to_points')}</p></div>`,foot:`<button class="btn btn-primary btn-lg btn-block" id="cr-ok">${t('nice')}</button>`});document.getElementById('cr-ok').onclick=()=>{closeSheet();setTimeout(then,220);};}
function promotion(pr){const {openSheet,art,t,esc}=ctx;const state=ctx.state();const lv=pr.level_to>pr.level_from;ctx.audio.play('promotion','',ctx.levelTier(pr.level_to));const LEAG=['D5','D4','D3','D2','D1','C5','C4','C3','C2','C1','B5','B4','B3','B2','B1','A5','A4','A3','A2','A1'];
 openSheet({title:'',cls:'reveal',body:`<div class="promo">${lv?art('level:'+(1+Math.min(5,Math.floor(pr.level_to/10))),120):art('league:'+LEAG[pr.league_to],120)}<h2>${lv?t('level_up',{n:pr.level_to}):t('league_up',{l:LEAG[pr.league_to]})}</h2><p class="muted">${lv?t('level_up_sub'):t('league_up_sub')}</p></div>`,foot:`<button class="btn btn-primary btn-lg btn-block" data-route="${lv?'progress':'league'}">${t('see_progress')}</button>`});ctx.revealBadge(document.querySelector('#sheet .level-emblem'));}

export async function savedResult(id){const result=await ctx.api('game.result',{id});return resultPage(result);}

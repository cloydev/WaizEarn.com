// Game shell (Pald Arcade V2): full-page dark stage, HUD tiles, board, chest pop, ad-tool dock, exit/finish.
// Boards live in ./games/<key>.js and export: tutorial, rules, tools, hud(c,h), sub(c,h), mount(h), result(r,h),
// stats(r), podium(rows,meta,h). The server validates every input, owns timers, chests and tools.
const P=window.PALD_PUBLIC,version=P.version;
const loaded=new Map();
const escape=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

function gameModuleTimeout(promise){let timer;return Promise.race([promise,new Promise((_,reject)=>{timer=setTimeout(()=>reject(Error('The game files could not load. Reconnect and retry.')),15000);})]).finally(()=>clearTimeout(timer));}
export function loadGame(key,registerStrings){
 if(!loaded.has(key))loaded.set(key,gameModuleTimeout(Promise.all([
  import(`./games/${key}.js?v=${version}`),
  import(`./i18n/game-${key}.js?v=${version}`).catch(()=>null),
 ])).then(([mod,pack])=>{if(pack&&registerStrings)registerStrings(pack.default||pack);return mod;}).catch(e=>{loaded.delete(key);throw e;}));
 return loaded.get(key);
}

const TOOL_GLYPH={wider:'widen',guide:'lightbulb',correct:'wand',double:'fast',slow:'snail',revive:'refresh',peek:'eye',find:'shuffle',time:'timer',narrow:'search',width:'widen',next:'lightbulb',undo:'undo'};
// The operator's 3D tool art where a tool has one (2026-10-20): hints, more time, continue.
const TOOL_ART={guide:'hint',correct:'hint',next:'hint',peek:'hint',find:'hint',narrow:'hint',time:'more-time',slow:'more-time',revive:'skip'};

/** Start the stage for a server run payload. ctx comes from views/play.js (app ctx + finish/cancel). */
export async function play(run,ctx){
 const {api,t,art,glyph,toast,openSheet,closeSheet,helpSheet,runAd,waitAd,haptic,pending}=ctx;
 const mod=await loadGame(run.game,ctx.registerStrings);
 const g=ctx.gameMeta(run.game);const root=document.getElementById('app');
 const rules=run.rules||{},durationMs=Number(rules.duration_s||run.duration||50)*1000;
 let challenge=run.challenge||{},ended=false,busy=false,raf=0,lastHud=0,boosted=run.mode==='boosted',mode=run.mode;
 let startPerf=performance.now()-Number(run.elapsed||0),pausedAt=null,pausedBase=0,pauseReason='',finishInFlight=false;
 const ticks=[],cleanups=[],updates=[],pauses=[],resumes=[],finishHooks=[];let scorePreview=null;let lastFrame=-1000,hudCache='',subCache='';let completing=false,chestId=run.chest_id||null,chestProgressCache='';
 const chestTarget=Math.max(1,Number(rules.chest_score_target)||1000);
 document.body.classList.add('playing');root.scrollTo(0,0);
 const practice=run.mode==='practice';
 root.innerHTML=`<div class="play g-${run.game}"><div class="play-wrap"><div class="play-main">
  <header class="phead on-stage"><button class="icon-btn" id="play-exit" aria-label="${t('leave')}">${glyph('back')}</button><h1>${escape(g.name)}</h1><button class="sound-control" id="play-sound" aria-label="Game sound" aria-pressed="${ctx.audio.enabled()}">${glyph('music')}</button><button class="icon-btn" id="play-help" aria-label="${t('how_it_works')}">${glyph('help')}</button></header>
  <div class="hud" id="hud" style="--cols:${mod.hud?mod.hudCols||3:1}"></div>
  <div class="hud-sub" id="hud-sub"></div>
  <div class="chest-progress" id="chest-progress" hidden><span class="chest-progress-icon">${art('chest',22)}</span><span class="chest-progress-body"><span id="chest-progress-label"></span><progress id="chest-progress-meter" max="${chestTarget}" value="0"></progress></span></div>
  <div class="board-area"><div id="chest-slot"></div><div class="board" id="board"></div><p class="board-feedback" id="feedback" role="status" aria-live="polite"></p></div>
  ${practice?`<div class="boost-note">${glyph('gamepad')}<span>${t('practice_note')}</span></div>`:`<div class="boost-note${boosted?' on':''}" id="boost-note">${glyph('bolt')}<span>${boosted?t('boosted_on'):t('boosted_hint')}</span>${glyph('info','sm')}</div><div class="tool-dock" id="tools"></div>`}
 </div><aside class="play-side"><div class="panel"><h3 style="font-size:16px;margin-bottom:10px">${t('how_to_play')}</h3><div class="howto-steps">${(mod.tutorial||[]).slice(0,3).map((s,i)=>`<div class="howto-step" style="background:transparent;box-shadow:none;padding:6px 0"><span class="n">${i+1}</span><div><b style="color:#fff">${escape(s.title||s.t)}</b><p style="color:var(--stage-ink-2)">${escape(s.text||s.d||'')}</p></div></div>`).join('')}</div></div></aside></div></div>`;
 const $=s=>root.querySelector(s);const board=$('#board'),fb=$('#feedback');
 const elapsedMs=()=>pausedAt!==null?pausedBase:Math.max(0,performance.now()-startPerf);
 const timeLeftMs=()=>Math.max(0,durationMs-elapsedMs());

 function paintHud(force=false){const now=performance.now();if(!force&&now-lastHud<120)return;lastHud=now;try{const tiles=mod.hud?mod.hud(challenge,h):[{k:t('time_left'),v:Math.ceil(timeLeftMs()/1000)+'s',cls:'timer'+(timeLeftMs()<10000?' low':'')}];const hudMarkup=tiles.map(x=>`<div class="hud-tile${x.tile?' '+x.tile:''}"><span class="k">${escape(x.k)}</span><span class="v ${x.cls||''}">${x.html??escape(x.v)}</span></div>`).join('');if(hudCache!==hudMarkup){$('#hud').innerHTML=hudMarkup;hudCache=hudMarkup;}const sub=mod.sub?mod.sub(challenge,h):'';const el=$('#hud-sub');if(subCache!==(sub||'')){el.innerHTML=sub||'';subCache=sub||'';}el.hidden=!sub;paintChestProgress();}catch(e){console.warn(e);}}
 function paintChestProgress(){const panel=$('#chest-progress');const quota=ctx.state()?.chest_quota;panel.hidden=practice||!!chestId||Number(quota?.left??1)<=0;if(panel.hidden)return;const score=Math.min(chestTarget,Math.max(0,Number(challenge.score)||0));const label=t('chest_progress',{score:ctx.n(score),target:ctx.n(chestTarget)});if(label===chestProgressCache)return;chestProgressCache=label;$('#chest-progress-label').textContent=label;const meter=$('#chest-progress-meter');meter.value=score;meter.setAttribute('aria-label',label);}
 async function send(input){if(ended||busy||pausedAt!==null)return null;busy=true;const request={...input,client_ms:Math.round(elapsedMs()),request_id:Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('')};const syncing=setTimeout(()=>feedback('Syncing your move…'),3000);try{const before=challenge;let r;try{r=await api('game.action',{id:run.id,input:request});}catch(error){if(!['NETWORK','INVALID_RESPONSE'].includes(error.code))throw error;r=await api('game.action',{id:run.id,input:request});}challenge=r.challenge;sonify(r,input,before);if(r.chest_ready)chestReady(r.chest_id,r.chest,true,r.elapsed);if(r.chest_id)chestId=r.chest_id;paintHud(true);return r;}catch(e){feedback(e.message,'bad');return null;}finally{clearTimeout(syncing);busy=false;}}
 function sonify(r,input,before){const f=r.feedback||{},c=r.challenge||{},hit=String(f.hit||'');let kind='';if(f.timeout)kind='timeout';else if(f.correct===false||f.score_delta<0||/^(Miss|Off-note|Gate expired)/.test(hit))kind='miss';else if(hit.startsWith('Perfect'))kind='perfect';else if(f.correct===true||f.score_delta>0||hit.startsWith('Good'))kind='correct';else if(f.solved)kind='solved';else if((c.score||0)>(before.score||0))kind='correct';else if((c.hearts??3)<(before.hearts??3)||(c.misses||0)>(before.misses||0))kind='miss';else if(!input.tick&&run.game==='pair-peek')kind='flip';else if(!input.tick&&run.game==='slide-path')kind='move';if(kind)ctx.audio.play(kind,run.game);}
 function feedback(text,cls=''){fb.textContent=text||'';fb.className='board-feedback'+(cls?' '+cls:'');}
 function pauseStage(reason,elapsed){
  const first=pausedAt===null;pausedBase=Number.isFinite(elapsed)?elapsed:elapsedMs();pausedAt=performance.now();pauseReason=reason;
  $('.play').classList.add('is-paused');$('.play').dataset.pauseReason=reason;board.inert=true;
  for(const el of root.querySelectorAll('.phead,#tools,.play-side,#chest-slot'))el.inert=true;
  ctx.audio.setPaused(true);if(first)for(const fn of pauses)try{fn();}catch{}
  paintHud(true);
 }
 function resumeStage(elapsed){
  if(ended)return;startPerf=performance.now()-(Number.isFinite(elapsed)?elapsed:pausedBase);pausedAt=null;pauseReason='';
  $('.play').classList.remove('is-paused');delete $('.play').dataset.pauseReason;board.inert=false;
  for(const el of root.querySelectorAll('.phead,#tools,.play-side,#chest-slot'))el.inert=false;
  ctx.audio.setPaused(false);for(const fn of resumes)try{fn();}catch{}paintHud(true);
  if(completing)setTimeout(()=>{if(!ended&&pausedAt===null)finish();},250);
 }
 // ----- inline chest: watch and claim now, or give up without using the daily quota -----
 let chest=null;
 const chestBonus=Number(ctx.state()?.ad_boost?.rules?.games?.[run.game]||0);
 function chestReady(id,view,fresh=true,elapsed){chestId=id||chestId;chest={...chest,...view,id:chestId};if(chest.state==='opened'||chest.state==='gone'||!fresh)return;showOffer(elapsed);}
 function showOffer(elapsed){
  if(ended||!chest)return;document.getElementById('chest-modal')?.remove();pauseStage('chest',elapsed);
  const quota=ctx.state()?.chest_quota,globalBonus=Number(ctx.state()?.ad_boost?.rules?.global||0);
  // The chest popup (2026-10-23): a reward moment — the chest in light, what it holds, one clear claim; giving up is
  // the quiet second choice and never uses today's chests.
  document.body.insertAdjacentHTML('beforeend',`<dialog class="chest-modal" id="chest-modal" aria-modal="true" aria-labelledby="co-t"><div class="coffer cx"><span class="co-paused">${glyph('pause','xs')}${t('co_paused')}</span><div class="cx-hero" aria-hidden="true"><span class="co-rays"></span><span class="cx-glow"></span><i class="cx-sp s1"></i><i class="cx-sp s2"></i><i class="cx-sp s3"></i><i class="cx-sp s4"></i><span class="co-art">${art('chest',104)}</span><span class="cx-burst">${Array.from({length:10},(_,i)=>`<i style="--a:${i*36}deg"></i>`).join('')}</span></div><span class="cx-badge">${glyph('check','xs')}${t('co_reached',{target:ctx.n(chestTarget)})}</span><b id="co-t">${t('co_unlocked')}</b><div class="co-value">${art('points',28)}<strong>+${ctx.n(chest.points||0)}</strong><span>${t('points')}</span></div><p class="co-hint">${t('co_watch')}</p>${chestBonus||globalBonus?`<p class="co-bonus">${art('ad',20)}<span>${t('co_bonus',{a:ctx.n(chestBonus),unit:escape(g.score_name||t('score')),g:ctx.n(globalBonus)})}</span></p>`:''}<p class="co-error" role="alert" hidden></p><div class="co-act cx-act"><button class="co-btn gold cx-claim" data-co="claim">${glyph('video')}<span>${t('res_claim_btn')}</span></button><button class="co-btn cx-give" data-co="give">${t('co_give')}</button></div>${quota?`<p class="co-quota">${t('co_quota_keep',{left:ctx.n(quota.left),limit:ctx.n(quota.limit)})}</p>`:''}</div></dialog>`);
  const modal=document.getElementById('chest-modal');let settling=false;
  async function decide(decision){if(settling||ended)return;settling=true;modal.querySelectorAll('button').forEach(b=>b.disabled=true);modal.querySelector('.co-error').hidden=true;
   try{
    if(decision==='keep'){const receipt=await api('chest.claim',{id:chest.id});chest={...chest,state:'opened',points:receipt.points};ctx.audio.play('reward',run.game);const q=ctx.state()?.chest_quota;if(q&&!receipt.already_claimed){q.claimed=Number(q.claimed||0)+1;q.left=Math.max(0,Number(q.left||0)-1);}
     // The chest opens on screen before the round resumes; the round clock stays paused meanwhile.
     const box=modal.querySelector('.coffer'),v=modal.querySelector('.co-value strong'),tt=modal.querySelector('#co-t');if(v)v.textContent='+'+ctx.n(receipt.points||chest.points||0);if(tt)tt.textContent=t('co_kept',{n:ctx.n(receipt.points||chest.points||0)});box?.classList.add('cx-opened');ctx.haptic?.('ok');await new Promise(r=>setTimeout(r,850));}
    const r=await api('game.chest.resolve',{run_id:run.id,chest_id:chest.id,decision});challenge=r.challenge;chest=r.chest;modal.remove();resumeStage(r.elapsed);h.redraw(r);
    feedback(decision==='keep'?t('co_kept',{n:ctx.n(chest?.points||0)}):t('co_given'));
   }catch(error){if(!ended){const el=modal.querySelector('.co-error');el.textContent=error.message;el.hidden=false;modal.querySelectorAll('button').forEach(b=>b.disabled=false);}}
   finally{settling=false;}
  }
  const give=()=>{if(settling)return;const title=modal.querySelector('#co-t');if(title.dataset.confirm==='1')return decide('give_up');title.dataset.confirm='1';title.textContent=t('co_give_confirm');modal.querySelector('.coffer')?.classList.add('confirm');modal.querySelector('[data-co="give"]').textContent=t('co_give_yes');};
  modal.querySelector('[data-co="give"]').onclick=give;modal.querySelector('[data-co="claim"]').onclick=()=>decide('keep');
  modal.addEventListener('cancel',event=>{event.preventDefault();give();});modal.showModal();
 }
 cleanups.push(()=>document.getElementById('chest-modal')?.remove());
 function float(text,x,y,cls=''){const el=document.createElement('span');el.className='float-score '+cls;el.textContent=text;const area=$('.board-area').getBoundingClientRect();el.style.left=(x??area.width/2)+'px';el.style.top=(y??area.height/2)+'px';$('.board-area').append(el);setTimeout(()=>el.remove(),850);}
 function burst(text,cls=''){const el=document.createElement('span');el.className='play-toast '+cls;el.textContent=text;$('.board-area').append(el);setTimeout(()=>el.remove(),600);}
 function loop(){if(ended)return;const now=performance.now();if(now-lastFrame<32){raf=requestAnimationFrame(loop);return;}lastFrame=now;const ms=elapsedMs();if(pausedAt===null&&!completing&&!finishInFlight)for(const fn of ticks){try{fn(ms);}catch(e){console.warn(e);}}paintHud();const end=run.game==='piano-rush'?Number(challenge.deadline_ms||durationMs):run.game==='pair-peek'?Number(challenge.deadline_ms||durationMs):durationMs;if(pausedAt===null&&ms>=end&&!challenge.revive_offer&&!completing)complete(0);raf=requestAnimationFrame(loop);}
 const h={board,run,rules,art,glyph,t,escape,esc:escape,assisted:practice,mode:()=>mode,
  challenge:()=>challenge,setChallenge:c=>{challenge=c;paintHud(true);},send,feedback,info:()=>{},elapsedMs,timeLeftMs,durationMs,busy:()=>busy||pausedAt!==null,isEnded:()=>ended,isPaused:()=>pausedAt!==null,
  onBeforeFinish:fn=>{finishHooks.push(fn);},previewScore:value=>{scorePreview=value;paintHud();},viewScore:()=>scorePreview,
  onTick:fn=>{ticks.push(fn);},onCleanup:fn=>{cleanups.push(fn);},onUpdate:fn=>{updates.push(fn);},onPause:fn=>{pauses.push(fn);},onResume:fn=>{resumes.push(fn);},
  redraw:(r)=>{for(const fn of updates){try{fn(r);}catch(e){console.warn(e);}}},complete:(delay=1100)=>complete(delay),float,burst,haptic:k=>haptic?.(k),
  sound:()=>ctx.audio.enabled(),note:lane=>ctx.audio.play('piano',run.game,lane),reduceMotion:()=>document.documentElement.classList.contains('reduce-motion')||matchMedia('(prefers-reduced-motion: reduce)').matches};
 function complete(delay=1100){if(completing||ended)return;completing=true;setTimeout(()=>{if(!ended&&pausedAt===null)finish();},delay);}
 function cleanup(){if(ended)return;ended=true;cancelAnimationFrame(raf);document.removeEventListener('visibilitychange',onVis);for(const fn of cleanups){try{fn();}catch{}}}
 async function finish(abandon=false){if((ended&&!abandon)||finishInFlight||(!abandon&&pausedAt!==null))return;finishInFlight=true;try{if(!abandon)for(const hook of finishHooks)await hook();const result=await api('game.finish',{id:run.id,abandon});cleanup();ctx.setGame(null);await ctx.finish(result);return result;}catch(e){completing=true;toast(e.message);feedback(e.message);const retry=document.createElement('button');retry.className='btn btn-primary btn-sm';retry.textContent=t('watch_claim');retry.onclick=()=>{retry.remove();finish();};fb.append(retry);}finally{finishInFlight=false;}}
 function onVis(){if(document.hidden){for(const fn of pauses)try{fn();}catch{}}else if(pausedAt===null){for(const fn of resumes)try{fn();}catch{}}}
 document.addEventListener('visibilitychange',onVis);

 // ----- exit & help -----
 const confirmExit=()=>{openSheet({title:t('leave_round'),body:`<p class="muted">${t('leave_round_detail')}</p>${chestId&&chest?.state!=='gone'?`<div class="notice ok" style="margin-top:12px">${glyph('check')}<span>${t(chest?.state==='opened'?'chest_opened_game':'chest_kept',{n:ctx.n(chest?.points||0)})}</span></div>`:''}`,foot:`<div class="res-actions"><button class="btn btn-soft btn-md" data-x="close">${t('keep_playing')}</button><button class="btn btn-danger btn-md" id="leave-now">${t('leave')}</button></div>`});document.getElementById('leave-now').onclick=e=>pending(e.currentTarget,async()=>{closeSheet();await finish(true);});};
 $('#play-exit').onclick=confirmExit;
 $('#play-sound').onclick=async()=>{const u=ctx.state().ui_preferences;u.sound=!ctx.audio.enabled();ctx.audio.sync();$('#play-sound').setAttribute('aria-pressed',String(u.sound));const piano=$('#pr-sound');if(piano)piano.checked=u.sound;try{await api('ui.preferences',{sound:u.sound});if(u.sound){await ctx.audio.unlock();ctx.audio.play('tap');}}catch(e){toast(e.message);}};
 $('#play-help').onclick=()=>helpSheet({title:g.name,steps:(mod.tutorial||[]).map(s=>({t:s.title||s.t,d:s.text||s.d})),rules:helpRules(mod,rules,t)});

 // ----- tools (server-owned ad tools; any use makes the round Boosted) -----
 const toolDefs=rules.tools||{};let toolState={};const usedTools=new Set();
 async function loadTools(){if(practice)return;try{toolState=await api('tool.status',{game:run.game});}catch{toolState={};}paintTools();}
 function paintTools(){const dock=$('#tools');if(!dock)return;dock.innerHTML=Object.entries(toolDefs).map(([key,label])=>{const st=toolState[key]||{},used=usedTools.has(key);const left=Number(st.left??3);const credit=!!st.credit;const meta=mod.tools?.[key]||{};return `<button class="tool${used?' armed':''}" data-tool="${key}" ${used||(!credit&&left<=0)?'disabled':''}><span class="tl">${!meta.glyph&&TOOL_ART[key]?art(TOOL_ART[key],24):glyph(meta.glyph||TOOL_GLYPH[key]||'sparkle')}${escape(t(meta.label||label))}</span><span class="ad-tag">${glyph('play')}${credit?t('saved_tool'):t('ad')}</span><small>${used?t('used_this_round'):credit?t('credit_ready'):t('left_today',{n:left})}</small></button>`;}).join('');dock.querySelectorAll('[data-tool]').forEach(b=>b.onclick=()=>useTool(b.dataset.tool,b));}
 async function useTool(key,btn){if(ended||pausedAt!==null)return;const label=t((mod.tools?.[key]||{}).label||toolDefs[key]);const go=async()=>pending(btn,async()=>{let offer;try{offer=await api('arcade.ad',{placement:'tool',run_id:run.id,tool:key});}catch(e){toast(e.message);return;}
   if(!offer.saved){mode='boosted';boosted=true;markBoosted();}pauseStage('tool');
   let creditId=offer.saved?offer.credit:null;
   if(!creditId){const r=await runAd(offer,'tool');if(r.delivered||r.pending||P.demo){feedback(t('checking_reward'));const s=await waitAd(offer.ymid);creditId=s?.credit?.id||null;if(s?.ad_score)ctx.adToast?.(s);}}
   if(creditId){try{const r=await api('tool.activate',{run_id:run.id,credit:creditId});challenge=r.challenge;resumeStage(r.elapsed);mode='boosted';boosted=true;usedTools.add(key);markBoosted();if(r.chest_ready)chestReady(r.chest_id,r.chest,true,r.elapsed);feedback(r.feedback?.hit||t('tool_on',{tool:label}));h.redraw(r);}catch(e){toast(e.message);await resume();}}
   else{toast(t('no_ad_nothing_used'));await resume();}
   paintHud(true);loadTools();});
  if(!boosted&&mode==='ranked'){openSheet({title:label,body:`<div class="notice warn">${glyph('info')}<span><b>${t('boost_warn_title')}</b>${t('boost_warn')}</span></div><p class="muted" style="margin-top:12px">${escape((mod.tools?.[key]||{}).help||'')}</p>`,foot:`<div class="res-actions"><button class="btn btn-soft btn-md" data-x="close">${t('cancel')}</button><button class="btn btn-primary btn-md" id="tool-go">${glyph('video')}${t('watch_ad')}</button></div>`});document.getElementById('tool-go').onclick=()=>{closeSheet();go();};}else go();}
 async function resume(){try{const r=await api('tool.resume',{run_id:run.id});challenge=r.challenge;resumeStage(r.elapsed);mode=r.mode||mode;boosted=mode==='boosted';if(boosted)markBoosted();h.redraw(r);}catch{}}
 function markBoosted(){const n=$('#boost-note');if(n){n.classList.add('on');n.querySelector('span').textContent=t('boosted_on');}}

 // ----- mount -----
 try{mod.mount(h);}catch(e){console.error(e);try{await api('game.refund',{id:run.id});toast(t('refunded'));}catch{}cleanup();ctx.setGame(null);ctx.cancel();return null;}
 const pianoSound=$('#pr-sound');if(pianoSound)pianoSound.onchange=()=>{if(pianoSound.checked!==ctx.audio.enabled())$('#play-sound').click();};
 if(chestId)chestReady(chestId,run.chest,!!run.chest_pause,run.elapsed);
 paintHud(true);loadTools();raf=requestAnimationFrame(loop);
 // The round screen fits the phone: when it is taller than the viewport the board (whose height follows its width)
 // narrows just enough, so nothing scrolls under a finger mid-round. A board that does not get shorter keeps its size.
 // First the screen tightens (smaller gaps, the info note hidden), then the board narrows if that is still not enough.
 const fitBoard=()=>{if(ended||!board.isConnected)return;const shell=root.querySelector('.play');shell?.classList.remove('tight');board.style.maxWidth='';
  const over=()=>root.scrollHeight-root.clientHeight;if(over()>1)shell?.classList.add('tight');const o=over();if(o<=1)return;
  const w=board.offsetWidth,bh=board.offsetHeight;if(w<200||bh<160)return;board.style.maxWidth=Math.max(200,Math.floor(w-o*w/bh)-2)+'px';
  if(over()>=o)board.style.maxWidth='';};
 const refit=()=>requestAnimationFrame(fitBoard);addEventListener('resize',refit);cleanups.push(()=>removeEventListener('resize',refit));
 refit();setTimeout(refit,450);setTimeout(refit,1400);
 return {hash:location.hash,abandon:async()=>{const r=await finish(true);return r;}};
}

/** Expanded rules for a game's How it works sheet (numbers from the run's rule snapshot). */
export function helpRules(mod,rules,t){const r={...(mod.rules||{}),chest:t('chest_target_rule',{target:Number(rules.chest_score_target||1000).toLocaleString('en-US'),limit:30})};const rows=[['scoring',t('rule_scoring')],['chest',t('rule_chest')],['valid',t('rule_valid')],['assisted',t('rule_tools')],['ranking',t('rule_ranking')],['mastery',t('rule_mastery')]];const out=rows.filter(([k])=>r[k]).map(([k,title])=>({t:title,html:`<p>${escape(r[k])}</p>`}));out.push({t:t('rule_limits'),html:`<ul><li>${t('limit_rewarded',{n:rules.caps?.rewarded_per_game??5,total:rules.caps?.rewarded_total??20})}</li><li>${t('limit_ranked',{n:rules.caps?.ranked_per_game??20})}</li><li>${t('limit_xp',{n:rules.caps?.xp_runs??40})}</li><li>${t('limit_tools')}</li><li>${t('limit_boosted')}</li></ul>`});return out;}

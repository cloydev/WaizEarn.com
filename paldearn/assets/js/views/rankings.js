// Rankings hub (Pald Arcade V3): Global / Games / League, This week / Last week, live countdown,
// one prize snapshot, each game's own podium, Prize on every row, pinned own row, honest empty states.
let ctx;
export function init(context){ctx=context;}
const GAMES=['trace-trail','pop-quiz','piano-rush','pair-peek','hue-hunt','stack-snap','orbit-tap','slide-path'];
const LEAGUES=['D5','D4','D3','D2','D1','C5','C4','C3','C2','C1','B5','B4','B3','B2','B1','A5','A4','A3','A2','A1'];
let timer=0,wTimer=0;
const gold=milli=>Number(milli||0)/1000;
function fmtGold(milli){const g=gold(milli);return new Intl.NumberFormat(undefined,{maximumFractionDigits:3}).format(g);}
/** League prizes are paid in Blue (operator 2026-10-30) at the same value: 1,000 Gold = 10 Blue (1 milli-Gold = 10 micro-Blue). */
function fmtBlueOfGold(milli){return new Intl.NumberFormat(undefined,{maximumFractionDigits:2}).format(Number(milli||0)/100000);}
const prizeOf=(board,milli,size=14)=>board==='league'?`${ctx.art('blue',size)}${fmtBlueOfGold(milli)}`:`${ctx.art('gold',size)}${ctx.n(Number(milli||0)/1000,3)}`;
/** A place's prize as it is paid (owner, 2026-11-25): on a Gold board with the Iron split the server sends pay_gold_milli
    and iron (half the value in whole Iron); otherwise the full value in Gold — or Blue on the League. */
function paidPrize(board,r,size=14){if(board==='league'||r?.pay_gold_milli==null)return prizeOf(board,r?.total_gold_milli??r?.gold_milli??0,size);
 return `${ctx.art('gold',size)}${fmtGold(r.pay_gold_milli)}${Number(r.iron)>0?`<span class="pz-iron">+${ctx.art('iron',size)}${ctx.n(r.iron)}</span>`:''}`;}
function countdown(endsAt){const left=Math.max(0,Math.floor((new Date(endsAt).getTime()-Date.now())/1000));const d=Math.floor(left/86400),h=Math.floor(left%86400/3600),m=Math.floor(left%3600/60),s=left%60;return left<=0?ctx.t('rk_closing'):d?`${d}d ${h}h ${m}m`:h?`${h}h ${m}m ${s}s`:`${m}m ${s}s`;}
function secondary(board,r){const q=Number(r.quality||0);switch(board){case 'pop-quiz':return q?`${Math.round(q/10000)}% ${ctx.t('rk_accurate')}`:'';case 'stack-snap':return `${q} high · ${Number(r.quality2||0)} ${ctx.t('rk_perfect')}`;case 'piano-rush':case 'orbit-tap':return `${q} ${ctx.t('rk_perfect')}`;case 'hue-hunt':case 'pair-peek':return `${Math.round(-q/10000)}% ${ctx.t('rk_errors')}`;case 'slide-path':return `${q} solved · ${(Math.max(0,-Number(r.quality2||0))/1000000).toFixed(1)} excess moves`;case 'trace-trail':return `${Math.round(q/10000)}% ${ctx.t('rk_accurate')}`;case 'global':return `${r.rounds} ${ctx.t('rk_rounds')}${Number(r.mining_score)>0?` · +${ctx.n(r.mining_score)} ${ctx.t('rk_mining_score_short')}`:''}`;case 'league':return `${r.stars||0} ${ctx.t('stars')} · ${r.days||0} ${ctx.t('rk_days')}`;default:return `${r.rounds||0} ${ctx.t('rk_rounds')}`;}}

// Animated hero scenes, one per board (pure SVG + CSS; static under reduced motion).
const TRACE='M6 66C34 66 26 34 56 32S88 56 110 38 132 12 156 14';
const MOTIF={
 'trace-trail':`<svg viewBox="0 0 160 80"><path class="mt-glow" d="${TRACE}"/><path class="mt-dash" d="${TRACE}"/><circle class="mt-gate" cx="56" cy="32" r="7"/><circle class="mt-gate" cx="110" cy="38" r="7"/><circle class="mt-dot" r="4.5"><animateMotion dur="3.6s" repeatCount="indefinite" path="${TRACE}"/></circle></svg>`,
 'pop-quiz':`<svg viewBox="0 0 160 80"><g class="mq"><rect x="64" y="30" width="36" height="28" rx="9"/><text x="82" y="50">?</text></g><g class="mq b2"><rect x="110" y="8" width="32" height="26" rx="8"/><text x="126" y="27">!</text></g><g class="mq b3"><rect x="114" y="44" width="30" height="24" rx="8"/><text x="129" y="61">A</text></g></svg>`,
 'piano-rush':`<svg viewBox="0 0 160 80">${[0,1,2,3,4,5,6].map(i=>`<rect class="wk" x="${34+i*17}" y="24" width="15" height="52" rx="3" style="animation-delay:${(i*.2).toFixed(1)}s"/>`).join('')}${[0,1,3,4,5].map(i=>`<rect class="bk" x="${44+i*17}" y="24" width="9" height="30" rx="2"/>`).join('')}<circle class="mn" cx="52" cy="11" r="3"/><circle class="mn b2" cx="104" cy="7" r="2.5"/></svg>`,
 'pair-peek':`<svg viewBox="0 0 160 80">${[0,1,2,3].map(i=>`<rect class="mcd" x="${40+i*29}" y="${i%2?30:16}" width="24" height="34" rx="5" style="animation-delay:${(i*.45).toFixed(2)}s"/>`).join('')}</svg>`,
 'hue-hunt':`<svg viewBox="0 0 160 80">${Array.from({length:12},(_,i)=>{const x=70+(i%4)*22,y=6+Math.floor(i/4)*24;return `<rect class="mh${i===6?' odd':''}" x="${x}" y="${y}" width="19" height="20" rx="5"/>`;}).join('')}</svg>`,
 'stack-snap':`<svg viewBox="0 0 160 80"><rect class="ms" x="74" y="64" width="64" height="11" rx="3"/><rect class="ms" x="78" y="51" width="58" height="11" rx="3"/><rect class="ms" x="80" y="38" width="52" height="11" rx="3"/><rect class="ms top" x="84" y="22" width="46" height="11" rx="3"/></svg>`,
 'orbit-tap':`<svg viewBox="0 0 160 80"><ellipse class="mo" cx="112" cy="40" rx="40" ry="15"/><ellipse class="mo" cx="112" cy="40" rx="22" ry="32"/><circle class="mo-core" cx="112" cy="40" r="7"/><g class="mo-spin"><circle cx="146" cy="40" r="4"/></g><g class="mo-spin s2"><circle cx="112" cy="12" r="3.2"/></g></svg>`,
 'slide-path':`<svg viewBox="0 0 160 80">${Array.from({length:9},(_,i)=>i===5?'':`<rect class="msl" x="${86+(i%3)*23}" y="${6+Math.floor(i/3)*23}" width="20" height="20" rx="4"/>`).join('')}<rect class="msl move" x="109" y="29" width="20" height="20" rx="4"/><path class="msl-arrow" d="M90 70h60"/></svg>`,
 glob:`<svg viewBox="0 0 160 80"><g class="mg-rays">${Array.from({length:12},(_,i)=>`<path d="M118 40L${(118+70*Math.cos(i*Math.PI/6)).toFixed(1)} ${(40+70*Math.sin(i*Math.PI/6)).toFixed(1)}L${(118+70*Math.cos(i*Math.PI/6+.18)).toFixed(1)} ${(40+70*Math.sin(i*Math.PI/6+.18)).toFixed(1)}Z"/>`).join('')}</g><circle class="mg-star" cx="74" cy="16" r="2.4"/><circle class="mg-star b2" cx="150" cy="66" r="2"/><circle class="mg-star b3" cx="88" cy="64" r="1.8"/></svg>`,
};
function hero(board,meta,unit){const {art,esc,t}=ctx;const g=!!meta;return `<section class="rk-hero"><span class="rh-motif" aria-hidden="true">${MOTIF[g?board:'glob']||''}</span>${g?`<span class="rh-ic">${art('icon:'+board,46)}</span>`:`<span class="rh-ic rh-trophy"><i class="hg-halo" aria-hidden="true"></i>${art('trophy',46)}<i class="hg-spark s1" aria-hidden="true"></i><i class="hg-spark s2" aria-hidden="true"></i><i class="hg-spark s3" aria-hidden="true"></i></span>`}<span class="rh-tt"><small>${g?t('rk_weekly_game'):t('rk_weekly_all')}</small><b>${esc(g?meta.name:t('rk_global'))}</b><em>${g?`${esc(unit)} · ${t('rk_top',{n:30})}`:t('rk_global_sub')}</em></span></section>`;}
// The original brief's ranking tip: PH accounts read it in Filipino beside a code-drawn PH flag; others in their language.
const PH_FLAG='<svg class="ph-flag" viewBox="0 0 30 15" aria-hidden="true"><rect width="30" height="7.5" fill="#0038A8"/><rect y="7.5" width="30" height="7.5" fill="#CE1126"/><path d="M0 0 13 7.5 0 15z" fill="#fff"/><circle cx="4.4" cy="7.5" r="1.9" fill="#FCD116"/><circle cx="1.4" cy="2" r=".75" fill="#FCD116"/><circle cx="1.4" cy="13" r=".75" fill="#FCD116"/><circle cx="10.6" cy="7.5" r=".75" fill="#FCD116"/></svg>';
// 2026-10-31: only a player detected in the Philippines gets the PH flag; others get their own country's flag.
function rankHint(){const p=ctx.state()?.preferences||{},known=ctx.countryKnown?.();const mark=ctx.isPH?.()?PH_FLAG:known?`<i class="loc-flag sm" aria-hidden="true">${ctx.flag(p.country)}</i>`:ctx.glyph('sparkle','xs');return `<p class="hint-glow rk-hint">${mark}<span>${ctx.esc(ctx.hint?ctx.hint('hint_rank'):ctx.t('hint_rank'))}</span></p>`;}
export async function rankings(board='global',which){
 const {page,t,esc,art,glyph,go,n,api,avatarArt,gameMeta,$,$$}=ctx;
 if(board==='league'&&which==null)return league();
 // A paused game has no board here (2026-11-14): no chip, and its board pays nothing while it is paused.
 const live=GAMES.filter(k=>!ctx.state()?.games?.[k]?.resting);
 if(board!=='global'&&board!=='league'&&!live.includes(board))board=live[0]||'global';
 const previous=which==='last';const tab=board==='global'?'global':board==='league'?'league':'games';
 page({title:t('rankings'),help:()=>howItWorks(board),body:`<div class="rk" id="rk"><div class="sk" style="height:300px"></div></div><div class="pt-host" id="rk-task"></div>`});
 // Partner task slot 2 (+100 Points) uses PaldEarn's shared Task block; keep its card outside the board so re-renders preserve it.
 import('../partner-task.js?v='+window.PALD_PUBLIC.version).then(m=>m.mount(document.getElementById('rk-task'),ctx,{compact:true,slot:2,scope:'rankings'})).catch(()=>{});
 let d;try{d=await api('ranking',{board,previous});}catch(e){$('#rk').innerHTML=`<div class="notice bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 const meta=GAMES.includes(board)?gameMeta(board):null;
 const rows=d.rows||[],me=d.personal||{},need=d.required||10,have=Math.min(need,Number(d.qualifying_rounds||0));
 const funded=Number(d.pool_nano||0)>0;const poolGold=Math.floor(Number(d.pool_nano||0)/100);
 // Gold boards with the Iron split (2026-11-25): the total stays the pool's full value (as on Home and the game cards);
 // the card says how it is paid and every place shows its exact Gold + Iron.
 const ps=d.iron_split?true:null;
 const top=rows.slice(0,3).map(r=>({...r,secondary:secondary(board,r)}));
 const unit=meta?(meta.score_name||t('score')):board==='global'?t('rk_global_score'):t('rk_league');
 const listed=rows.some(r=>r.self);
 const mine=!listed?`<div class="rk-pin"><ul class="rk-rows">${rankRow(board,{rank:me.rank,username:t('you'),self:true,user_id:me.user_id,score:me.score||0,ad_score:me.ad_score||0,mining_score:me.mining_score||0,rounds:me.rounds,gold_milli:me.gold_milli,pay_gold_milli:me.pay_gold_milli,iron:me.iron,quality:0})}</ul></div>`:'';
 const chips=tab==='games'?`<nav class="rk-chips" aria-label="${t('rk_choose_game')}">${live.map(k=>`<button class="rk-chip st-${k}" data-board="${k}" aria-pressed="${k===board}" aria-label="${esc(gameMeta(k).name)}">${art('icon:'+k,30)}</button>`).join('')}</nav>`:'';
 const cta=!rows.length?`<div class="rk-cta"><span class="rk-cta-ic">${art('empty-ranking',32)}</span><span><b>${t('rk_join_title',{n:need})}</b><small>${t('rk_join_sub')}</small></span></div>`:'';
 const poolSub=d.status==='settled'?t('rk_paid'):!funded?t('rk_not_funded_sub'):Number(d.confirmed_ads)>0?t('rk_from_ads',{n:n(d.confirmed_ads)}):'';
 // The podium shows places 1–3; the list continues from 4 (all rows when there is no podium yet).
 const rest=rows.length>3?rows.slice(3):[];
 $('#rk').className='rk rkt rkt-'+(meta?board:'glob');
 $('#rk').innerHTML=`
  ${ctx.rankTabs(tab)}
  ${chips}
  ${hero(board,meta,unit)}
  <div class="rk-period"><div class="rk-week" role="tablist"><button role="tab" aria-selected="${!previous}" data-week="this">${t('this_week')}</button><button role="tab" aria-selected="${previous}" data-week="last">${t('last_week')}</button></div><span class="countdown" id="rk-cd">${glyph('clock')}${previous?t('rk_status_'+(d.status||'settled')):countdown(d.ends_at)}</span></div>
  <button class="pool-card" id="rk-pool" aria-label="${t('rk_total_prizes')}: ${funded?n(poolGold/1000,3)+(ps?' · '+t('rk_iron_split'):''):t('rk_not_funded')}">${art('gold',34)}<span><small class="pc-k">${t('rk_total_prizes')}</small>${funded?`<b>${n(poolGold/1000,3)}</b>${ps?`<small class="pc-split">${art('iron',14)}${t('rk_iron_split')}</small>`:''}`:`<b class="np">${t('rk_not_funded')}</b>`}${poolSub?`<small>${poolSub}</small>`:''}</span>${glyph('chevron')}</button>
  <div class="rk-stage${rows.length?'':' is-empty'}">${topThree(top,board)}</div>
  ${cta}
  <div class="qual-card"><div class="row between"><b>${have>=need?t('rk_joined'):t('rk_progress',{a:have,b:need})}</b><small class="muted">${have>=need?t(board==='global'?'rk_global_scores_count':'rk_scores_count'):t('rk_scores_saved')}</small></div><div class="meter mint"><i style="--v:${Math.round(have/need*100)}%"></i></div></div>
  ${board!=='league'?`<section class="rk-boost">${adBanner(board,me)}${!previous?watchCard(board,meta,unit,d.ranking_ads):''}</section>`:''}
  ${rest.length?`<div class="rk-list"><div class="rk-head"><span>#</span><span>${t('rk_player')}</span><span>${esc(unit)} · ${t('rk_prize')}</span></div><ul class="rk-rows">${rest.map(r=>rankRow(board,r)).join('')}</ul></div>`:''}
  ${mine}
  ${!rows.length&&!funded&&!d.fixed_funded?`<div class="prizes-later"><span class="ic">${glyph('trophy')}</span><div><b>${t('rk_prizes_later')}</b><p class="muted small">${t('rk_prizes_later_sub')}</p></div></div>`:''}
  ${meta?`<button class="btn btn-primary btn-md btn-block" data-route="game/${board}">${glyph('bolt','bolt')}${t('rk_play_game',{game:meta.name})}</button>`:''}
  ${rankHint()}
  <button class="howto-row" id="rk-how">${art('help',26)}<span>${t('how_it_works')}<small>${t('rk_how_sub')}</small></span>${glyph('chevron','chev')}</button>`;
 ctx.wire($('#rk'));
 ctx.wireRankTabs($('#rk'));
 $$('[data-board]').forEach(b=>b.onclick=()=>go('rankings/'+b.dataset.board+(previous?'/last':'')));
 $$('[data-week]').forEach(b=>b.onclick=()=>go('rankings/'+board+(b.dataset.week==='last'?'/last':'')));
 armWatch(board,meta,d.ranking_ads);
 $('#rk-pool').onclick=()=>prizeTable(board,d);const adb=$('#rk-adb');if(adb)adb.onclick=()=>adHelp(board);$('#rk-how').onclick=()=>howItWorks(board);
 $('.rk-chip[aria-pressed="true"]')?.scrollIntoView?.({block:'nearest',inline:'center'});
 clearInterval(timer);if(!previous)timer=setInterval(()=>{const el=document.getElementById('rk-cd');if(!el){clearInterval(timer);return;}el.innerHTML=glyph('clock')+countdown(d.ends_at);},1000);
 ctx.onRouteChange(()=>{clearInterval(timer);clearInterval(wTimer);});
}

/* Ranking videos (2026-10-30): Monetag and AdsGram take turns on one button (the server keeps the turn and moves a
   no-fill to the other network); 10 a day, a short gap between them, apart from every other ad button. The card shows
   which network plays next, today's 10 as dots and the gap as a ring — never a dead button. */
let W=null;
function watchCard(board,meta,unit,L){if(!L)return '';const {t,glyph,n,esc}=ctx;const per=adPer(board);
 const lim=Math.max(1,Number(L.daily_limit||10)),used=Math.min(lim,Number(L.daily_used||0)),half=!!L.pair;
 // One tap = Monetag + AdsGram = one ad: both networks lit; after a half pair the AdsGram half is the one still to come.
 const net=k=>`<i class="rkw-p ${k==='monetag'?'m':'a'} on${half&&k==='monetag'?' done':''}">${k==='monetag'?'Monetag':'AdsGram'}</i>`;
 // What one ad gives, in plain words (operator 2026-10-31): "Watch ad = +1,000 score" & bigger prizes for this ranking.
 const label=half?t('rk_w_finish'):t('rk_w_eq',{n:n(per)}),sub=t('rk_w_eq_sub');
 return `<div class="rkw" id="rkw" data-state="ready"><button class="rkw-go" id="rk-watch" type="button" ${ctx.state().ads_ready?'':'disabled'}><span class="rkw-ring" aria-hidden="true"><svg viewBox="0 0 40 40"><circle class="trk" cx="20" cy="20" r="17"/><circle class="fil" id="rkw-ring" cx="20" cy="20" r="17" pathLength="100"/></svg><span class="rkw-ic">${glyph('video')}</span></span><span class="rkw-tt"><b id="rkw-t" data-label="${esc(label)}">${esc(label)}</b><small id="rkw-s" data-label="${esc(sub)}">${esc(sub)}</small></span></button>
  <div class="rkw-side"><span class="rkw-net" aria-label="${esc(t('rk_w_turns'))}">${net('monetag')}<b aria-hidden="true">+</b>${net('adsgram')}</span><span class="rkw-dots" role="img" aria-label="${esc(t('rk_w_today',{a:used,b:lim}))}">${Array.from({length:lim},(_,i)=>`<i class="${i<used?'on':''}"></i>`).join('')}</span><small class="rkw-n">${t('rk_w_today',{a:used,b:lim})}</small></div></div>`;}
function armWatch(board,meta,L){clearInterval(wTimer);const b=document.getElementById('rk-watch');if(!b||!L)return;
 W={board,meta,gap:Math.max(1,Number(L.cooldown_period_seconds||120)),until:Date.now()+Math.max(0,Number(L.cooldown_seconds||0))*1000,done:Number(L.daily_remaining??1)<=0,busy:false,reset:Number(L.daily_reset_at||0)*1000};
 b.onclick=()=>rankWatch(b);paintWatch();wTimer=setInterval(paintWatch,500);}
function paintWatch(){const {t,fmtTime}=ctx;const b=document.getElementById('rk-watch'),card=document.getElementById('rkw');if(!b||!card||!W){clearInterval(wTimer);return;}
 const left=Math.max(0,W.until-Date.now()),ring=document.getElementById('rkw-ring'),T=document.getElementById('rkw-t'),S=document.getElementById('rkw-s');
 const st=W.busy?'busy':W.done?'done':left>0?'cool':'ready';if(card.dataset.state!==st)card.dataset.state=st;
 b.disabled=st!=='ready'||!ctx.state().ads_ready;
 if(ring)ring.style.strokeDashoffset=String(st==='cool'?Math.min(100,100*left/(W.gap*1000)):0);
 const text=st==='cool'?t('rk_w_next',{t:fmtTime(Math.ceil(left/1000))}):st==='done'?t('rk_w_done'):T?.dataset.label||'';if(T&&text&&T.textContent!==text)T.textContent=text;
 const sub=st==='done'?t('rk_w_reset'):S?.dataset.label||'';if(S&&sub&&S.textContent!==sub)S.textContent=sub;}
/** One tap = two videos (Monetag, then AdsGram) = one ranking ad: +score, +25 Points and the prize growth once. */
async function rankWatch(btn){const {api,toast,t,pending,refresh,adToast,navigate,watchPair}=ctx;if(!W||W.busy||btn.disabled)return;
 // busy is set inside pending(): pending() skips a button that is already disabled.
 try{await pending(btn,async()=>{W.busy=true;paintWatch();
  const p=await watchPair(async()=>{try{return await api('ad.attempt',{...(W.meta?{game:W.board}:{}),button:'ranking:'+W.board});}
   catch(e){const m=String(e.message||'').match(/ready in (\d+) seconds/i);if(m)W.until=Date.now()+Number(m[1])*1000;if(/All 10 ranking videos/i.test(String(e.message||'')))W.done=true;throw e;}},{requestVar:W.meta?'ranking_'+W.board:'ranking_global'});
  if(p.ok){W.until=Date.now()+W.gap*1000;await refresh().catch(()=>{});adToast(p.status,'+25 '+t('points'));navigate();return;}
  toast(p.half?t('pair_half'):(p.error?.message||t('ad_not_confirmed')));if(p.half)navigate();
 });}finally{if(W){W.busy=false;paintWatch();}}}
/** One list row: place · photo, name and detail · score with the prize under it. */
/** A player's photo with their level crest as a small badge (2026-10-29: icon only, the number is in the tooltip). */
function face(r,size){const lv=Math.max(1,Number(r.self&&!r.level?ctx.state().profile.level:r.level||1));return ctx.pface({name:r.username,user_id:r.user_id,photo_url:r.photo_url,level:lv},size,{live:size>=58});}
function rankRow(board,r){const {t,esc,n,art,glyph}=ctx;
 return `<li class="rk-row${r.self?' me':''}"${r.self?' aria-current="true"':''}><span class="place">${r.rank??'—'}</span><span class="who">${face(r,36)}<span><b>${esc(r.self?t('you'):r.username)}</b><small>${esc(secondary(board,r))}${Number(r.ad_score)>0?`<em class="adb">${glyph('play','xs')}+${n(r.ad_score)}</em>`:''}</small></span></span><span class="val"><b class="score">${n(r.score)}</b>${Number(r.gold_milli)>0?`<span class="prize${Number(r.iron)>0?' has-iron':''}">${paidPrize(board,r,15)}</span>`:`<span class="prize none" title="${t('rk_no_prize_title')}">—</span>`}</span></li>`;}

/* Top 3 (2026-10-22): the same podium on every board — each player's Telegram photo in a gold, silver or bronze ring, a
   crown over 1st, score and prize, and stepped blocks tinted by the board's colours. Places stay in 1-2-3 order for
   screen readers; the grid puts 2nd left and 3rd right. */
const CROWN='<svg class="t3-crown" viewBox="0 0 48 30" aria-hidden="true"><defs><linearGradient id="t3-crown-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFF1B8"/><stop offset=".55" stop-color="#F7C54E"/><stop offset="1" stop-color="#C98A12"/></linearGradient></defs><path d="M4 27 1.5 7.5l11.5 9L24 1.5l11 15 11.5-9L44 27z" fill="url(#t3-crown-g)" stroke="#8A5E0E" stroke-width="1.3" stroke-linejoin="round"/><circle cx="24" cy="19" r="3" fill="#FF8FB1"/><circle cx="12.5" cy="21" r="2" fill="#8FE6FF"/><circle cx="35.5" cy="21" r="2" fill="#8FE6FF"/></svg>';
function topThree(top,board){const {t,esc,n,art,avatarArt}=ctx;
 const col=(p,place)=>!p?`<li class="t3-col p${place} empty"><span class="t3-ava"><span class="t3-q" aria-hidden="true">?</span></span><b class="t3-nm">${t('open_place')}</b><span class="t3-step" aria-hidden="true"><span>${place}</span></span></li>`
  :`<li class="t3-col p${place}${p.self?' me':''}" aria-label="#${place} ${esc(p.self?t('you'):p.username)}">${place===1?CROWN:''}<span class="t3-ava">${face(p,place===1?74:58)}</span><b class="t3-nm">${esc(p.self?t('you'):p.username)}</b><span class="t3-sc">${n(p.score)}</span>${p.secondary?`<small class="t3-sub">${esc(p.secondary)}</small>`:''}${Number(p.gold_milli)>0?`<span class="t3-pz${Number(p.iron)>0?' has-iron':''}">${paidPrize(board,p,16)}</span>`:`<span class="t3-pz none">—</span>`}<span class="t3-step" aria-hidden="true"><span>${place}</span></span></li>`;
 return `<ol class="t3" aria-label="${t('rk_top3')}">${[0,1,2].map(i=>col(top[i]||null,i+1)).join('')}</ol>`;}
// The "Funded prizes" block is gone from the ranking pages (operator 2026-10-30): each place already shows its prize
// and the pool card opens the full table.
function fixedPrizeTable(d){
 const {openSheet,t,art,n}=ctx;
 const lg=d.board==='league',v=m=>lg?fmtBlueOfGold(m):n(Number(m)/1000,3);
 openSheet({title:t('rk_prize_table'),body:`${funding(d)}<p class="muted small">${t('rk_fixed_note')}</p><div class="rules"><table><tr><th>${t('rk_place')}</th><th>${t('rk_fixed_base')}</th><th>${t('rk_bonus_pool')}</th><th>${t('rk_total_prize')}</th></tr>${(d.prize_schedule||[]).map(p=>`<tr><td>#${p.rank}</td><td>${v(p.base_gold_milli)}</td><td>+${v(p.bonus_gold_milli)}</td><td>${lg?`${art('blue',14)} ${v(p.total_gold_milli)}`:paidPrize(d.board,p)}</td></tr>`).join('')}</table></div>${d.iron_split?`<p class="muted small">${t('rk_iron_split')}</p>`:''}<p class="muted small">${t('rk_fixed_more')}</p>`});
}
/** Where this board's prizes come from: the ads counted for it this week and what 1,000 ads add (server constants). */
function funding(d){const {t,art,n,esc,gameMeta}=ctx,r=d.ad_rates;if(!r)return '';const g=milli=>`<b class="fd-g">${art('gold',14)}${n(Number(milli||0)/1000,3)}</b>`;const game=GAMES.includes(d.board)?gameMeta(d.board):null;
 return `<section class="rk-fund"><h3>${t('rk_funding')}</h3>${d.status!=='settled'?`<div class="fd-row"><span>${t('rk_fund_ads_here')}<small>${t('rk_from_ads',{n:n(d.confirmed_ads||0)})}</small></span>${g(Math.floor(Number(d.ad_nano||0)/100))}</div>`:''}<p>${game?t('rk_fund_game',{game:esc(game.name),a:g(r.game_milli),b:g(r.global_from_game_milli)}):t('rk_fund_global',{a:g(r.global_milli),b:g(r.global_from_game_milli)})}</p><p class="muted small">${t('rk_fund_value',{p:r.ranking_pct})} ${t('rk_ads_only_watched')}</p><p class="muted small">${t('rk_global_rate',{n:r.daily_ads==null?'—':n(r.daily_ads),p:n(r.daily_funding_pct||0)})}</p></section>`;}
function prizeTable(board,d){
 if(d.fixed_funded)return fixedPrizeTable(d);
 const {openSheet,t,art,n}=ctx,pool=Math.floor(Number(d.pool_nano||0)/100),cap=board==='global'||board==='league'?50:30;
 // Use the server's allocation, including its exact remainder distribution.
 const entries=(d.rows||[]).length?(d.rows||[]).map((row,i)=>`<tr><td>#${Number(row.rank||i+1)}</td><td>${paidPrize(board,row)}</td></tr>`).join('')
  :[[1,3],[4,cap]].map(([a,b])=>`<tr><td>#${a}–${b}</td><td>—</td></tr>`).join('');
 openSheet({title:t('rk_prize_table'),body:`${funding(d)}<p class="muted small">${pool>0?t('rk_prize_table_sub'):t('rk_not_funded_sub')}</p><p class="muted small">${t('rk_r_split3')}</p><div class="rules" style="margin-top:12px"><table><tr><th>${t('rk_place')}</th><th>${t('rk_total_prize')}</th></tr>${entries}</table></div><p class="muted small" style="margin-top:10px">${t('rk_split_note')}</p>${d.iron_split?`<p class="muted small">${t('rk_iron_split')}</p>`:''}`});
}

/** Ranking points a confirmed ad adds to this board (config: each game's ad_score, global boost). */
function adPer(board){const r=ctx.state().ad_boost?.rules||{global:1000,games:{}};return board==='global'?Number(r.global||0):Number(r.games?.[board]||0);}
function adBanner(board,me){if(board==='league')return '';const {t,glyph,n,scene,state}=ctx;const per=adPer(board);if(!per)return '';const b=state().ad_boost||{};const mine=board==='global'?Number(b.global||0):Number(b.games?.[board]||0);
 const k=per>=1000?`+${(Math.round(per/100)/10).toString().replace(/\.0$/,'')}K`:`+${n(per)}`;
 return `<button class="rk-adb" id="rk-adb" type="button"><span class="rk-adb-vis" aria-hidden="true"><span class="adm"><span class="adm-ad">${ctx.art('ad',18)}</span><i class="adm-arr"></i><span class="adm-cup">${ctx.art('trophy',20)}</span><b class="adm-plus">${k}</b></span></span><span class="rk-adb-tt"><b>${t('rk_ads_title',{n:n(per)})}</b><small>${mine?t('rk_ads_mine',{n:n(mine)}):t(board==='global'?'rk_ads_sub_g':'rk_ads_sub')}</small></span>${glyph('chevron','chev')}</button>`;}
function adHelp(board){const {helpSheet,t,n,gameMeta}=ctx;const g=GAMES.includes(board)?gameMeta(board):null;const unit=g?(g.score_name||t('score')):t('rk_global_score');
 helpSheet({title:t('rk_ads_how'),steps:[{vis:'pop:ad:▶',t:t('rk_ads_h1'),d:t('rk_ads_h1d')},{vis:'adrank:x:+'+n(adPer(board)),t:t('rk_ads_h2',{n:n(adPer(board)),unit}),d:t('rk_ads_h2d',{g:n(adPer('global'))})},{vis:'podium',t:t('rk_ads_h3'),d:t('rk_ads_h3d')}],rules:[{t:t('rk_ads_rules'),html:`<ul><li>${t('rk_ads_r1')}</li><li>${t('rk_ads_r2')}</li><li>${t('rk_ads_r3',{n:10,m:Math.max(1,Math.round((W?.gap||120)/60))})}</li><li>${t('rk_ads_r4',{n:ctx.state().ad_boost?.rules?.star_ads||10})}</li></ul>`}]});}
function howItWorks(board){const {helpSheet,t,gameMeta}=ctx;const g=GAMES.includes(board)?gameMeta(board):null;const unit=g?(g.score_name||t('score')):t('rk_global_score');
 helpSheet({title:t('rk_how_title'),steps:[{vis:'pop:history:10×',t:t('rk_h1'),d:t('rk_h1d')},{vis:'podium',t:t('rk_h2',{unit}),d:g?t('rk_h2g'):t('rk_h2global')},{vis:'adrank:x:+'+ctx.n(adPer(board)),t:t('rk_h_ads',{n:ctx.n(adPer(board)),unit}),d:t('rk_h_adsd',{g:ctx.n(adPer('global'))})},{vis:'flow:trophy>gold',t:t('rk_h3',{n:board==='global'?50:30})},{vis:'pop:gold:+',t:t('rk_h4')}],rules:[
  {t:t('rk_r_entry'),html:`<ul><li>${t('rk_r_entry1')}</li><li>${t('rk_r_entry2')}</li><li>${t('rk_r_entry3')}</li></ul>`},
  {t:t('rk_r_ties'),html:`<p>${t('rk_r_ties1')}</p>`},
  {t:t('rk_r_split'),html:`<ul><li>${t('rk_r_split1')}</li><li>${t('rk_r_split2')}</li><li>${t('rk_r_split3')}</li><li>${t('rk_r_split4')}</li>${board!=='league'?`<li>${t('rk_r_split5')}</li>`:''}</ul>`},
  {t:t('rk_r_when'),html:`<ul><li>${t('rk_r_when1')}</li><li>${t('rk_r_when2')}</li></ul>`},
  {t:t('rk_r_fund'),html:`<p>${t('rk_r_fund1')}</p>`}]});}

/** League page: current badge, star progress, ladder, monthly entry and prize board. */
export async function league(which){
 const {page,t,esc,art,glyph,n,api,avatarArt,$,$$,go}=ctx;const s=ctx.state();const p=s.profile;const idx=Math.max(0,LEAGUES.indexOf(p.league));const next=LEAGUES[Math.min(19,idx+1)];
 page({title:t('rk_league'),help:()=>leagueHelp(),body:`<div class="rk" id="lg"><div class="sk" style="height:260px"></div></div>`});
 let d;try{d=await api('ranking',{board:'league',previous:which==='last'});}catch(e){d={rows:[],personal:{},pool_nano:0,ends_at:new Date().toISOString(),required:50};}
 const stars=Number(p.stars||0),needS=Number(p.next_stars||0);const funded=Number(d.pool_nano||0)>0;
 $('#lg').innerHTML=`${ctx.rankTabs('league')}
  <section class="lg-hero">${art('league:'+p.league,88)}<div><span class="muted small">${t('rk_your_league')}</span><h2>${esc(p.league)}</h2><div class="meter"><i style="--v:${idx>=19?100:Math.round(stars/Math.max(1,needS)*100)}%"></i></div><small class="muted">${idx>=19?t('rk_top_league',{n:stars}):t('rk_to_next',{a:stars,b:needS,next})}</small></div></section>
  <nav class="lg-ladder" aria-label="${t('rk_league')}">${['D','C','B','A'].map(letter=>`<div class="lg-group${p.league[0]===letter?' cur':''}">${art('league:'+letter+(p.league[0]===letter?p.league[1]:'5'),40)}<span>${letter}</span></div>`).join('')}</nav>
  <div class="rk-period"><span class="muted small">${t('rk_month')}</span><span class="countdown">${glyph('clock')}${countdown(d.ends_at)}</span></div>
  <button class="pool-card" id="lg-pool">${art('blue',34)}<span>${funded?`<small class="pc-k">${t('rk_monthly_prize')}</small><b>${fmtBlueOfGold(Math.floor(d.pool_nano/100))} ${t('blue')}</b>`:`<b class="np">${t('rk_not_funded')}</b><small>${t('rk_not_funded_sub')}</small>`}</span>${glyph('chevron')}</button>
  <div class="qual-card"><div class="row between"><b>${t('rk_month_entry')}</b><small class="muted">${t('rk_month_entry_sub')}</small></div><div class="meter mint"><i style="--v:${Math.min(100,Math.round(Number(d.qualifying_rounds||0)/50*100))}%"></i></div><small class="muted">${t('rk_month_rounds',{a:Math.min(50,Number(d.qualifying_rounds||0))})}</small></div>
  ${(d.rows||[]).length?`<div class="rk-list"><div class="rk-head"><span>#</span><span>${t('rk_player')}</span><span>${t('rk_league')} · ${t('rk_prize')}</span></div><ul class="rk-rows">${d.rows.map(r=>`<li class="rk-row${r.self?' me':''}"><span class="place">${r.rank}</span><span class="who">${face(r,36)}<span><b>${esc(r.self?t('you'):r.username)}</b><small>${r.stars||0}${ctx.art('league-star',14)} ${t('rk_this_month')}</small></span></span><span class="val"><b class="score">${LEAGUES[Math.min(19,Number(r.score||0))]}</b>${Number(r.gold_milli)>0?`<span class="prize">${art('blue',15)}${fmtBlueOfGold(r.gold_milli)}</span>`:'<span class="prize none">—</span>'}</span></li>`).join('')}</ul></div>`:`<div class="prizes-later"><span class="ic">${art('empty-ranking',32)}</span><div><b>${t('rk_league_empty')}</b><p class="muted small">${t('rk_league_empty_sub')}</p></div></div>`}
  <button class="howto-row" id="lg-how">${art('help',26)}<span>${t('how_it_works')}<small>${t('rk_league_how_sub')}</small></span>${glyph('chevron','chev')}</button>`;
 ctx.wire($('#lg'));ctx.wireRankTabs($('#lg'));
 $('#lg-how').onclick=leagueHelp;$('#lg-pool').onclick=()=>prizeTable('league',d);
}
function leagueHelp(){const {helpSheet,t}=ctx;helpSheet({title:t('rk_league'),steps:[{vis:'pop:league-star:+1',t:t('lg_h1'),d:t('lg_h1d')},{vis:'ladder',t:t('lg_h2'),d:t('lg_h2d')},{vis:'podium',t:t('lg_h3'),d:t('lg_h3d')}],rules:[{t:t('lg_r_stars'),html:`<ul><li>${t('lg_s1')}</li><li>${t('lg_s2')}</li><li>${t('lg_s3')}</li><li>${t('lg_s4')}</li></ul>`},{t:t('lg_r_costs'),html:`<p>${t('lg_costs')}</p>`},{t:t('lg_r_month'),html:`<ul><li>${t('lg_m1')}</li><li>${t('lg_m2')}</li><li>${t('lg_m3')}</li></ul>`}]});}

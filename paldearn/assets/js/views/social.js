// Social (V3 compact · overview 14, 20, 21, 22): Piggy Boink team, Invite, Friends, Chat, Notifications.
// Real data only: empty seats say "Open seat", chat never invents messages, notifications show their real read state.
let ctx;
export function init(context){ctx=context;ctx.onRouteChange?.(()=>clearTimeout(chatTimer));}
const DAY=86400000,MANILA=8*3600000;
let chatTimer=0;
function untilMonday(){const now=Date.now(),local=now+MANILA,start=Math.floor(local/DAY)*DAY,mon=(new Date(start).getUTCDay()+6)%7;return start+(7-mon)*DAY-MANILA-now;}
function left(ms){const s=Math.max(0,Math.floor(ms/1000)),d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60);return d?`${d}d ${h}h`:h?`${h}h ${m}m`:`${m}m`;}
const ago=iso=>{const s=Math.max(0,(Date.now()-new Date(String(iso).replace(' ','T')+'Z').getTime())/1000);const t=ctx.t;return s<60?t('now'):s<3600?t('ago_m',{n:Math.floor(s/60)}):s<86400?t('ago_h',{n:Math.floor(s/3600)}):t('ago_d',{n:Math.floor(s/86400)});};
const face=(p,size)=>`<span class="face">${ctx.avatarArt({name:p.name||p.username||'?',id:p.id},size)}</span>`;
const goldMilli=nano=>Math.floor(Number(nano||0)/100);
// When a member last played a ranked game or watched a team ad (2026-10-23) — the facts a removal vote is about.
const activeTxt=h=>{const t=ctx.t;if(h===null||h===undefined)return t('pg_never_played');h=Number(h);return h<1?t('pg_active_now'):h<24?t('pg_active_h',{n:h}):t('pg_active_d',{n:Math.floor(h/24)});};
const reasonTxt=r=>ctx.t('pg_reason_'+String(r).replace(/\s+/g,'_'))||r;

// ---------- Piggy Boink ----------
let teamRender=0;
/** Team cards (2026-10-29; pictures 2026-10-30): every team, full ones too (marked Full), with its picture, its members'
 *  framed faces, total earned and this week's pool. A tap opens the team; Join shows only where a seat is open and the
 *  viewer has no team. Players without a team see every team this way. */
function teamCards(list,canJoin){
 const {t,art,esc,countAsset,glyph,teamCrest,pface}=ctx;
 return `<section class="pg-cards">${list.map((x,i)=>{const earned=goldMilli(x.earned_nano),pool=goldMilli(x.pool_nano),faces=x.faces||[];
  return `<article class="pg-card${x.full?' full':''}" style="--i:${i}" data-team="${Number(x.id)}" role="button" tabindex="0" aria-label="${esc(x.name)}"><div class="pg-card-top">${teamCrest(x,46)}<span class="tt"><b>${esc(x.name)}</b><small>${x.full?`<span class="pg-full">${glyph('lock','xs')}${t('pg_full')}</span>`:t(x.open_seats===1?'pg_seat_open':'pg_seats_open',{n:x.open_seats})}</small></span><span class="pg-card-count">${x.members}/5</span></div>
   <div class="pg-card-faces" aria-label="${t('pg_members',{n:x.members})}">${Array.from({length:5},(_,k)=>faces[k]?`<span class="pg-face">${pface(faces[k],22)}</span>`:`<span class="pg-face open">${glyph('userPlus','xs')}</span>`).join('')}</div>
   <div class="pg-card-earned"><small>${t('pg_total_earned')}</small><span class="amt-s">${art('gold',18)}${countAsset('gold',earned)}</span></div><small class="pg-card-pool">${pool?`${t('pg_pool_week')}: ${countAsset('gold',pool)}`:t('pg_pool_week_none')}</small>
   ${canJoin&&!x.full?`<button class="btn btn-primary btn-sm btn-block" data-join="${esc(x.code)}">${t('pg_join')}</button>`:x.full?`<span class="pg-card-full">${glyph('check','xs')}${t('pg_full_team')}</span>`:''}</article>`;}).join('')}</section>`;
}
/** Tap a team card → its sheet (the Join button inside a card keeps its own action). */
function wireTeamCards(scope){scope?.querySelectorAll('[data-team]').forEach(c=>{const open=e=>{if(e.target.closest('[data-join]'))return;teamSheet(Number(c.dataset.team));};c.onclick=open;c.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();open(e);}};});}
/** One team as everyone sees it (2026-10-30): picture, players (framed faces, level crests), this week, open seats. */
export async function teamSheet(id){const {openSheet,api,t,esc,n,art,glyph,pface,teamCrest,countAsset,pending,toast,closeSheet}=ctx;if(!id)return;
 openSheet({title:'',cls:'pg-tsheet',body:`<div class="pg-ts" id="pg-ts"><div class="sx-sk" style="height:200px"></div></div>`});
 let d;try{d=await api('team.view',{id});}catch(e){const el=document.getElementById('pg-ts');if(el)el.innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 const el=document.getElementById('pg-ts');if(!el)return;const ring=d.rank&&d.rank<=3?['gold','silver','bronze'][d.rank-1]:'glow';
 el.innerHTML=`<div class="pg-ts-hero"><i class="pg-ts-glow" aria-hidden="true"></i>${teamCrest(d,104,{ring})}<b class="pg-ts-name">${esc(d.name)}</b><span class="pg-ts-tags">${d.rank?`<span class="pg-ts-tag hot">${d.rank<=3?['🥇','🥈','🥉'][d.rank-1]:'#'+d.rank}<em>${n(d.points)} ${t('pg_pts')}</em></span>`:`<span class="pg-ts-tag">${t('pg_ts_unranked')}</span>`}<span class="pg-ts-tag${d.full?'':' open'}">${d.full?`${glyph('lock','xs')}${t('pg_full')}`:t(d.open_seats===1?'pg_seat_open':'pg_seats_open',{n:d.open_seats})}</span></span></div>
  <div class="pg-ts-members">${d.members.map(m=>`<div class="pg-ts-m${m.self?' me':''}">${pface(m,44,{live:true})}<small>${esc(m.self?t('you'):m.name)}</small>${m.owner?`<em>${t('pg_owner')}</em>`:''}</div>`).join('')}${Array.from({length:Math.max(0,5-d.members.length)},()=>`<div class="pg-ts-m open"><span class="pg-ts-open">${glyph('userPlus','xs')}</span><small>${t('pg_open_seat')}</small></div>`).join('')}</div>
  <div class="pg-ts-stats"><span><small>${t('pg_ts_week')}</small><b>${n(d.points)} ${t('pg_pts')}</b></span><span><small>${t('pg_total_earned')}</small><b>${art('gold',15)}${countAsset('gold',goldMilli(d.earned_nano))}</b></span></div>
  ${d.can_join?`<button class="btn btn-primary btn-lg btn-block" id="pg-ts-join" type="button">${glyph('userPlus')}${t('pg_join')}</button>`:d.mine?`<p class="pg-ts-note">${glyph('check','xs')}${t('pg_ts_yours')}</p>`:''}
  ${!d.mine?`<button class="lnk pg-ts-report" id="pg-ts-report" type="button">${glyph('flag','xs')}${t('pg_ts_report')}</button>`:''}`;
 const j=document.getElementById('pg-ts-join');if(j)j.onclick=e=>pending(e.currentTarget,async()=>{await api('team.join',{code:d.code});closeSheet();ctx.audio.play('reward');toast(t('pg_joined'));if((location.hash.slice(1)||'home')==='team')team();else ctx.go('team');});
 const r=document.getElementById('pg-ts-report');if(r)r.onclick=()=>report('team',d.id);}
/** The owner's team picture: preview, choose (the phone crops it square), remove. */
function pictureSheet(tm){const {openSheet,t,glyph,teamCrest,pending,api,closeSheet,toast}=ctx;
 openSheet({title:t('pg_pic_change'),body:`<div class="pg-pic"><div class="pg-pic-prev">${teamCrest(tm,128,{ring:'glow'})}</div><p class="pg-pic-sub">${t('pg_pic_sub')}</p><p class="pg-pic-rule">${glyph('shield','xs')}<span>${t('pg_pic_rules')}</span></p></div>`,
  foot:`<div class="stack tight"><button class="btn btn-primary btn-md btn-block" id="pg-pic-pick" type="button">${glyph('plus')}${t(tm.image?'pg_pic_new':'pg_pic_set')}</button>${tm.image?`<button class="btn btn-soft btn-md btn-block" id="pg-pic-del" type="button">${glyph('trash')}${t('pg_pic_remove')}</button>`:''}</div>`});
 document.getElementById('pg-pic-pick').onclick=()=>pickPicture(tm);
 const del=document.getElementById('pg-pic-del');if(del)del.onclick=e=>pending(e.currentTarget,async()=>{await api('team.image',{image:''});closeSheet();toast(t('pg_pic_removed'));team();});}
function pickPicture(tm){const {t,toast}=ctx;const input=document.createElement('input');input.type='file';input.accept='image/png,image/jpeg,image/webp,image/*';input.hidden=true;document.body.append(input);
 input.onchange=async()=>{const f=input.files?.[0];input.remove();if(!f)return;let data;try{data=await squarePicture(f,320);}catch{toast(t('pg_pic_bad'));return;}previewPicture(tm,data);};
 input.click();}
/** Centre square → 320 px on the phone (WebP, or JPEG where WebP cannot be written); the server checks it again. */
async function squarePicture(file,size){if(file.size>25*1024*1024)throw Error('big');const url=URL.createObjectURL(file);
 try{const img=await new Promise((res,rej)=>{const i=new Image();i.onload=()=>res(i);i.onerror=rej;i.src=url;});const w=img.naturalWidth,h=img.naturalHeight,s=Math.min(w,h);if(s<64)throw Error('small');
  const c=document.createElement('canvas');c.width=c.height=size;const g=c.getContext('2d');g.imageSmoothingEnabled=true;g.imageSmoothingQuality='high';g.drawImage(img,(w-s)/2,(h-s)/2,s,s,0,0,size,size);
  let out=c.toDataURL('image/webp',.86);if(!out.startsWith('data:image/webp'))out=c.toDataURL('image/jpeg',.88);return out;}finally{URL.revokeObjectURL(url);}}
function previewPicture(tm,data){const {openSheet,t,glyph,esc,pending,api,closeSheet,toast}=ctx;
 openSheet({title:t('pg_pic_change'),body:`<div class="pg-pic"><div class="pg-pic-prev"><span class="tcrest has-img glow" style="--s:140px"><img src="${esc(data)}" alt=""></span></div><p class="pg-pic-sub">${esc(tm.name)}</p><p class="pg-pic-rule">${glyph('shield','xs')}<span>${t('pg_pic_rules')}</span></p></div>`,
  foot:`<div class="res-actions"><button class="btn btn-soft btn-md" id="pg-pic-again" type="button">${t('pg_pic_other')}</button><button class="btn btn-primary btn-md" id="pg-pic-save" type="button">${glyph('check')}${t('pg_pic_save')}</button></div>`});
 document.getElementById('pg-pic-again').onclick=()=>pickPicture(tm);
 document.getElementById('pg-pic-save').onclick=e=>pending(e.currentTarget,async()=>{await api('team.image',{image:data});closeSheet();ctx.audio.play('reward');toast(t('pg_pic_saved'),{art:'piggy-team'});team();});}
// PHP's empty database row can arrive as []; it is truthy in JavaScript but is not a team.
const membershipTeam=value=>value&&!Array.isArray(value)&&Number.isSafeInteger(Number(value.id))&&Number(value.id)>0?value:null;
async function leaveTeam(){
 const result=await ctx.api('team.leave');
 const state=result.state||await ctx.api('team');
 if(!state||!Object.prototype.hasOwnProperty.call(state,'team')||membershipTeam(state.team)||membershipTeam(state.next_team))throw new Error(ctx.t('pg_leave_not_confirmed'));
 ctx.closeSheet();
 await team(state);
 ctx.toast(ctx.t('pg_left'));
}
function piggyHelp(){const {helpSheet,t}=ctx;helpSheet({title:t('pg_how'),steps:[{vis:'pop:piggy-team',t:t('pg_h1'),d:t('pg_h1d')},{vis:'flow:ad>piggy',t:t('pg_h2'),d:t('pg_h2d')},{vis:'pop:piggy-pool:÷5',t:t('pg_h3'),d:t('pg_h3d')}],
 rules:[{t:t('pg_r_pool'),html:`<ul><li>${t('pg_r1')}</li><li>${t('pg_r2')}</li><li>${t('pg_r3')}</li></ul>`},{t:t('pg_r_qualify'),html:`<ul><li>${t('pg_r4')}</li><li>${t('pg_r5')}</li><li>${t('pg_r6')}</li></ul>`},{t:t('pg_r_roster'),html:`<ul><li>${t('pg_r7')}</li><li>${t('pg_r8')}</li><li>${t('pg_r9')}</li></ul>`},{t:t('pg_r_votes'),html:`<ul><li>${t('pg_r10')}</li><li>${t('pg_r11')}</li><li>${t('pg_r12')}</li></ul>`},{t:t('pg_r_example'),html:`<p>${t('pg_r13')}</p>`}]});}
/** The weekly team ranking at a glance (2026-10-29): my team's place, the pool, a tap opens the full ranking. */
function rankCard(d){const {t,art,n,esc}=ctx;const r=d.rank;if(!r)return '';const pool=Number(r.pool_nano||0)/1e7;
 return `<button class="pg-rank" type="button" data-route="teams"><span class="pg-rank-rk">${r.mine?'#'+r.mine.rank:art('trophy',26)}</span><span><b>${t('pg_rank_title')}</b><small>${r.mine?t('pg_rank_mine',{p:n(r.mine.points),r:r.mine.rank}):t('pg_rank_sub',{n:r.places})}</small></span><span class="pg-rank-pool"><b>${art('blue',16)}${n(Math.floor(pool))}</b><small>${t('pg_rank_pool')}</small></span></button>`;}
export async function team(confirmedState=null){
 const {page,t,api,art,glyph,esc,$,$$,pending,copy,countAsset,moneyAsset,confirmAction,openSheet,closeSheet,toast,go,n}=ctx;
 const render=++teamRender;
 page({title:t('piggy'),help:piggyHelp,body:`<div class="sx" id="pg"><div class="sx-sk" style="height:190px"></div><div class="sx-sk" style="height:180px"></div></div><div class="pt-host" id="pg-task"></div>`});
 // Partner task slot 3 is on the Piggy Boink page, outside #pg so re-renders keep its card.
 import('../partner-task.js?v='+window.PALD_PUBLIC.version).then(m=>m.mount(document.getElementById('pg-task'),ctx,{compact:true,slot:3,scope:'piggy_boink'})).catch(()=>{});
 const host=$('#pg');
 let d;try{d=confirmedState&&typeof confirmedState==='object'&&Object.prototype.hasOwnProperty.call(confirmedState,'team')?confirmedState:await api('team');}catch(e){if(render!==teamRender||$('#pg')!==host)return;host.innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}${e.ref?`<small>Ref ${esc(e.ref)}</small>`:''}</span></div><button type="button" class="btn btn-soft btn-md btn-block" id="pg-retry">${t('retry')}</button>`;$('#pg-retry').onclick=()=>team();return;}
 if(render!==teamRender||!host||$('#pg')!==host)return;
 const me=ctx.state().profile.id,tm=membershipTeam(d.team);
 d={...d,team:tm,next_team:membershipTeam(d.next_team)};
 if(!tm&&d.next_team){
  $('#pg').innerHTML=`<section class="sx-tray"><div class="pg-start">${art('piggy-team',56)}<div><b>${esc(d.next_team.name)}</b><p>${t('pg_next_week',{name:esc(d.next_team.name)})}</p></div></div><p class="sx-note left">${t('pg_pending_note')}</p><button class="btn btn-soft btn-md btn-block" id="pg-pending-leave">${t('pg_leave')}</button></section>`;
  $('#pg-pending-leave').onclick=()=>confirmAction(t('pg_leave_q'),t('pg_leave_detail'),leaveTeam,{danger:true,label:t('pg_leave')});
  return;
 }
 if(!tm){
  $('#pg').innerHTML=`<section class="pg-tray"><div class="pg-start">${art('piggy',64)}<div><b>${t('pg_join_title')}</b><p>${t('pg_join_sub')}</p></div></div><button class="sx-help" id="pg-how" style="margin-top:6px">${glyph('help')}${t('how_it_works')}</button></section>
   ${d.next_team?.name?`<div class="sx-warn info">${glyph('calendar')}<span>${t('pg_next_week',{name:esc(d.next_team.name)})}</span></div>`:''}
   <section class="sx-tray"><form class="sx-form" id="team-create"><label>${t('pg_create_label')}<span class="sx-inline"><input class="field" name="name" minlength="3" maxlength="48" required placeholder="${t('pg_name_ph')}"><button class="btn btn-primary btn-md">${t('pg_create')}</button></span></label></form></section>
   <section class="sx-tray"><form class="sx-form" id="team-join"><label>${t('pg_code_label')}<span class="sx-inline"><input class="field" name="code" minlength="12" maxlength="12" required autocomplete="off" placeholder="${t('pg_code_ph')}"><button class="btn btn-soft btn-md">${t('pg_join')}</button></span></label></form></section>
   ${rankCard(d)}${d.discover?.length?`<div class="sx-h"><h2>${t('pg_discover')}</h2><span class="sx-tag">${d.discover.length}</span></div>${teamCards(d.discover,true)}`:''}`;
  $('#pg-how').onclick=piggyHelp;
  for(const [id,action] of [['team-create','team.create'],['team-join','team.join']])$('#'+id).onsubmit=e=>{e.preventDefault();pending(e.submitter,async()=>{await api(action,Object.fromEntries(new FormData(e.target)));toast(action==='team.create'?t('pg_created'):t('pg_joined'));team();});};
  $$('[data-join]').forEach(b=>b.onclick=e=>{e.stopPropagation();pending(e.currentTarget,async()=>{await api('team.join',{code:b.dataset.join});toast(t('pg_joined'));team();});});
  wireTeamCards($('#pg'));
  return;}
 const members=d.members||[],mine=members.find(m=>m.id==me),qualified=members.filter(m=>m.qualified).length,pool=goldMilli(d.pool_nano);
 const share=mine?.qualified&&qualified?Math.floor(pool/qualified):0;
 const need=mine?Math.max(0,10-Number(mine.runs||0)):10;
 const seats=Array.from({length:5},(_,i)=>{const m=members[i];return m?`<div class="pg-seat"><span class="pg-seat-f">${ctx.pface(m,40)}${m.qualified?`<span class="ok">${glyph('check')}</span>`:''}</span><span>${m.id==me?t('you'):esc(String(m.name).split(' ')[0])}</span></div>`:`<div class="pg-seat open"><span class="face">${glyph('userPlus')}</span><span>${t('pg_open_seat')}</span></div>`;}).join('');
 const owner=Number(tm.owner_id)===Number(me);
 const votes=(d.votes||[]).map(v=>{const target=members.find(m=>m.id==v.target_id);const canVote=v.target_id!=me,ev=v.evidence||{},need=Math.max(1,Number(v.needed||1));
  return `<section class="sx-tray pg-vote"><div class="sx-row" style="padding:0">${art('piggy-vote',28)}<span class="tt"><b>${t('pg_vote_title',{name:esc(target?.name||'?')})}</b><small>${esc(reasonTxt(v.reason))} · ${t('pg_vote_ends',{time:left(new Date(String(v.expires_at).replace(' ','T')+'Z').getTime()-Date.now())})}</small></span><span></span></div>
   ${v.note?`<p class="pg-vote-note">“${esc(v.note)}”</p>`:''}
   <p class="pg-vote-ev">${glyph('info','xs')}${esc(t('pg_vote_evidence',{g:Math.min(10,Number(ev.runs||0)),a:Number(ev.ads||0)}))} · ${esc(activeTxt(ev.idle_hours))}</p>
   <div class="meter pg-vote-meter" role="progressbar" aria-valuemin="0" aria-valuemax="${need}" aria-valuenow="${Number(v.yes||0)}"><i style="--v:${Math.min(100,Number(v.yes||0)/need*100)}%"></i></div><small class="pg-vote-count">${t('pg_vote_count',{y:Number(v.yes||0),n:need,no:Number(v.no||0)})}</small>
   ${!canVote?`<p class="sx-note left">${t('pg_vote_you')}</p>`:v.my_ballot?`<p class="sx-note left">${t(v.my_ballot==='yes'?'pg_voted_yes':'pg_voted_no')}</p>`:`<div class="sx-actions"><button class="btn btn-soft btn-sm" data-ballot="${v.id}" data-no="1">${t('pg_vote_no')}</button><button class="btn btn-primary btn-sm" data-ballot="${v.id}" data-no="0">${t('pg_vote_yes')}</button></div>`}
   <small class="pg-vote-effect">${t('pg_vote_effect')}</small></section>`;}).join('');
 $('#pg').innerHTML=`
  <section class="pg-tray"><div class="pg-top"><button class="pg-crest" id="pg-pic" type="button" aria-label="${esc(t(owner?'pg_pic_change':'pg_ts_view'))}">${ctx.teamCrest(tm,74,{ring:'glow'})}${owner?`<i class="pg-crest-ed" aria-hidden="true">${glyph('edit','xs')}</i>`:''}</button><div style="min-width:0"><span class="team">${esc(tm.name)}</span><small>${t('pg_pool')}</small><div class="pg-pool"><span class="amt-s lg">${ctx.art('gold',26)}${countAsset('gold',pool)}</span></div>${pool?`<span class="local">≈ ${moneyAsset('gold',pool)}</span>`:''}<span class="pg-earned">${t('pg_total_earned')} <b>${art('gold',14)}${countAsset('gold',goldMilli(tm.earned_nano))}</b></span></div><span class="pg-clock" title="${t('pg_week_ends')}">${glyph('clock')}${left(untilMonday())}</span></div>
   <div class="pg-seats">${seats}</div>
   <div class="pg-me">${mine?.qualified?`<span>${glyph('check','xs')} <b>${t('pg_you_qualify')}</b></span><span>${t('pg_your_share')} <b>${share?countAsset('gold',share)+' '+t('gold'):'—'}</b></span>`:`<span>${t('pg_qualify_how',{n:need})}</span><button class="lnk" style="color:var(--action-ink);font-weight:700" data-route="games">${t('pg_play')}</button>`}</div></section>
  ${d.locked?`<div class="sx-warn info">${glyph('lock')}<span>${t('pg_locked')}</span></div>`:''}
  ${d.next_team?.name?`<div class="sx-warn info">${glyph('calendar')}<span>${t('pg_next_week',{name:esc(d.next_team.name)})}</span></div>`:''}
  ${!pool?`<div class="sx-warn">${glyph('info')}<span>${t('pg_no_pool')}</span></div>`:''}
  ${votes}
  ${rankCard(d)}
  <div class="sx-actions"><button class="btn btn-primary btn-md" id="pg-help-team">${glyph('heart')}${t('pg_help_team')}</button><button class="btn btn-soft btn-md" data-route="chat/0/${tm.id}">${glyph('chat')}${t('pg_chat')}</button></div>
  <div class="sx-h"><h2>${t('pg_members',{n:members.length})}</h2><button class="lnk" id="pg-how">${t('how_it_works')}</button></div>
  <section class="sx-tray flush">${members.map(m=>`<div class="sx-row pg-member">${ctx.pface(m,34)}<span class="tt"><b>${esc(m.name)}${m.id==me?` · ${t('you')}`:''}${m.id==tm.owner_id?` <span class="sx-tag">${t('pg_owner')}</span>`:''}</b><small>${t('pg_member_line',{g:Math.min(10,Number(m.runs||0)),a:Number(m.ads||0)})} · ${esc(activeTxt(m.idle_hours))}</small></span>${m.qualified?`<span class="sx-tag mint">${t('pg_qualified')}</span>`:`<span class="sx-tag">${t('pg_not_yet')}</span>`}${m.id!=me&&(members.length>=3||tm.owner_id==me)?`<button class="icon-btn sm" data-member="${m.id}" aria-label="${t('pg_member_options')}">${glyph('more')}</button>`:''}</div>`).join('')}</section>
  ${d.discover?.length?`<div class="sx-h"><h2>${t('pg_other_teams')}</h2><span class="sx-tag">${d.discover.length}</span></div>${teamCards(d.discover,false)}`:''}
  <section class="sx-tray flush"><button class="sx-row" id="pg-code">${art('invite',26)}<span class="tt"><b>${t('pg_code')}</b><small style="font-family:ui-monospace,Consolas,monospace">${esc(tm.code)}</small></span>${glyph('copy','chev')}</button>${tm.owner_id==me?`<button class="sx-row" id="pg-manage">${glyph('settings')}<span class="tt"><b>${t('pg_manage')}</b></span>${glyph('chevron','chev')}</button>`:''}<button class="sx-row" id="pg-leave">${glyph('logout')}<span class="tt"><b>${t('pg_leave')}</b><small>${t('pg_leave_sub')}</small></span>${glyph('chevron','chev')}</button></section>`;
 ctx.wire($('#pg'));$('#pg-how').onclick=piggyHelp;$('#pg-code').onclick=()=>copy(tm.code);wireTeamCards($('#pg'));
 $('#pg-pic').onclick=()=>owner?pictureSheet(tm):teamSheet(Number(tm.id));
 $('#pg-help-team').onclick=()=>{openSheet({title:t('pg_help_team'),body:`<div class="sx"><p class="sx-note left">${t('pg_help_sub')}</p><section class="sx-tray flush"><button class="sx-row" data-route="games">${ctx.toneTile('practice')}<span class="tt"><b>${t('pg_help_play')}</b><small>${t('pg_help_play_sub')}</small></span>${glyph('chevron','chev')}</button><button class="sx-row" data-route="lounge">${ctx.toneTile('lounge')}<span class="tt"><b>${t('pg_help_ad')}</b><small>${t('pg_help_ad_sub')}</small></span>${glyph('chevron','chev')}</button><button class="sx-row" id="pg-invite">${ctx.toneTile('invite')}<span class="tt"><b>${t('pg_help_invite')} <span class="sx-tag opt">${t('optional')}</span></b><small>${t('pg_help_invite_sub')}</small></span>${glyph('chevron','chev')}</button></section></div>`});$('#pg-invite').onclick=()=>{closeSheet();copy(tm.code);};};
 $('#pg-leave').onclick=()=>confirmAction(t('pg_leave_q'),t('pg_leave_detail'),leaveTeam,{danger:true,label:t('pg_leave')});
 if($('#pg-manage'))$('#pg-manage').onclick=()=>{openSheet({title:t('pg_manage'),body:`<section class="sx-tray inset" style="margin-bottom:10px"><div class="sx-row" style="padding:0">${ctx.teamCrest(tm,40)}<span class="tt"><b>${t('pg_pic_change')}</b><small>${t('pg_pic_sub')}</small></span><button class="sx-mini" id="pg-pic2" type="button">${t('pg_pic_edit')}</button></div></section><form class="sx-form" id="pg-rename"><label>${t('pg_create_label')}<input class="field" name="name" value="${esc(tm.name)}" minlength="3" maxlength="48" required></label></form><section class="sx-tray inset" style="margin-top:10px"><div class="sx-row" style="padding:0">${glyph('refresh')}<span class="tt"><b>${t('pg_rotate')}</b><small>${t('pg_rotate_sub')}</small></span><button class="sx-mini" id="pg-rotate">${t('pg_rotate_go')}</button></div></section>`,foot:`<button class="btn btn-primary btn-md btn-block" id="pg-save">${t('save')}</button>`});
  $('#pg-save').onclick=e=>{const f=$('#pg-rename');if(!f.reportValidity())return;pending(e.currentTarget,async()=>{await api('team.manage',{name:new FormData(f).get('name')});closeSheet();team();});};
  $('#pg-rotate').onclick=e=>pending(e.currentTarget,async()=>{await api('team.manage',{rotate:true});closeSheet();toast(t('pg_rotated'));team();});
  $('#pg-pic2').onclick=()=>pictureSheet(tm);};
 $$('[data-member]').forEach(b=>b.onclick=()=>{const m=members.find(x=>x.id==b.dataset.member);ctx.contextMenu({head:`<div class="ctx-head">${face(m,48)}<div><b>${esc(m.name)}</b><small>${t('pg_member_line',{g:Math.min(10,Number(m.runs||0)),a:Number(m.ads||0)})}</small></div></div>`,items:[
  // The owner can remove a member directly (2026-10-30); everyone (owner included) can start a removal vote.
  ...(tm.owner_id==me?[{label:t('pg_kick'),glyph:'logout',danger:true,run:()=>confirmAction(t('pg_kick_q',{name:m.name}),t('pg_kick_detail'),async()=>{await api('team.kick',{target:Number(m.id)});ctx.closeSheet();toast(t('pg_kicked',{name:m.name}));team();},{danger:true,label:t('pg_kick')})}]:[]),
  ...(members.length>=3?[{label:t('pg_start_vote'),glyph:'flag',run:()=>voteSheet(m)}]:[]),
  {label:t('pg_chat'),glyph:'chat',run:()=>go('chat/0/'+tm.id)}]});});
 $$('[data-ballot]').forEach(b=>b.onclick=e=>pending(e.currentTarget,async()=>{await api('team.vote',{vote_id:Number(b.dataset.ballot),no:b.dataset.no==='1'});toast(t('pg_voted'));team();}));
 function voteSheet(m){const R=m.reasons||{},why=k=>R[k]&&R[k].ok===false?t('pg_why_'+R[k].why):'';
  const opts=[['inactive','pg_reason_inactive','pg_reason_inactive_d'],['not contributing','pg_reason_not_contributing','pg_reason_not_contributing_d'],['conduct','pg_reason_conduct','pg_reason_conduct_d']],first=(opts.find(([k])=>!why(k))||[])[0];
  openSheet({title:t('pg_start_vote'),body:`<form class="sx-form" id="pg-kick"><p class="sx-note left">${t('pg_vote_rules')}</p><p class="pg-vote-ev">${glyph('info','xs')}${esc(m.name)}: ${esc(t('pg_vote_evidence',{g:Math.min(10,Number(m.runs||0)),a:Number(m.ads||0)}))} · ${esc(activeTxt(m.idle_hours))}</p><div class="pg-reasons" role="radiogroup" aria-label="${t('pg_reason')}">${opts.map(([k,l,dsc])=>{const w=why(k);return `<label class="pg-reason${w?' off':''}"><input type="radio" name="reason" value="${k}" ${w?'disabled':''} ${k===first?'checked':''}><span><b>${t(l)}</b><small>${esc(w||t(dsc))}</small></span></label>`;}).join('')}</div><label class="pg-note" ${first==='conduct'?'':'hidden'}>${t('pg_note_label')}<input class="field" name="note" minlength="5" maxlength="160" placeholder="${t('pg_note_ph')}"></label></form>`,foot:`<button class="btn btn-primary btn-md btn-block" id="pg-kick-go" ${first?'':'disabled'}>${t('pg_start_vote_for',{name:esc(m.name)})}</button>`});
  const f=$('#pg-kick');f.onchange=()=>{f.querySelector('.pg-note').hidden=new FormData(f).get('reason')!=='conduct';};
  $('#pg-kick-go').onclick=e=>{const fd=new FormData(f);if(!fd.get('reason'))return;pending(e.currentTarget,async()=>{await api('team.vote',{target:Number(m.id),reason:fd.get('reason'),note:String(fd.get('note')||'')});closeSheet();toast(t('pg_vote_started'));team();});};}
}

// ---------- Invite ----------
export async function invite(){
 const {page,t,api,art,glyph,esc,$,copy,n,pending,refresh,toast}=ctx;
 const helpInvite=()=>ctx.helpSheet({title:t('iv_how'),steps:[{vis:'invite',t:t('iv_h1'),d:t('iv_h1d')},{vis:'pop:friends:✓',t:t('iv_h2'),d:t('iv_h2d')},{vis:'pop:points:+3%',t:t('iv_h3'),d:t('iv_h3d')}],rules:[{t:t('iv_r_example'),html:`<p>${t('iv_r1')}</p>`},{t:t('iv_r_counts'),html:`<ul><li>${t('iv_r2')}</li><li>${t('iv_r3')}</li><li>${t('iv_r4')}</li></ul>`}]});
 page({title:t('invite'),help:helpInvite,body:`<div class="sx" id="iv"><div class="sx-sk" style="height:150px"></div><div class="sx-sk" style="height:64px"></div></div>`});
 let d;try{d=await api('referrals');}catch(e){const host=$('#iv');if(host)host.innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 if(!$('#iv'))return;
 const rewards=d.rewards||{},daily=d.daily_invites;
 const dailyCard=!daily?'':`<section class="sx-tray iv-daily"><div class="iv-section-head">${art('league-star',30)}<div><b>${t('iv_daily_title')} <span class="sx-tag opt">${t('optional')}</span></b><small>${t('iv_daily_sub')}</small></div><span class="sx-tag gold">${n(daily.claimed)}/${n(daily.max)}</span></div>
  <div class="inv-ladder iv-ladder">${daily.ladder.map((target,i)=>`<span class="iv-rung ${i<daily.claimed?'on':i===daily.claimed&&!daily.complete?'now':''}"><b>${n(target)}</b><small>${art('league-star',16)}+${n(daily.stars_per_claim||1)}</small>${i<daily.claimed?glyph('check','xs'):''}</span>`).join('')}</div>
  <div class="iv-progress-label"><b>${daily.complete?t('gl_inv_done'):t('iv_daily_progress',{a:n(Math.min(daily.count,daily.target)),b:n(daily.target)})}</b><span>${n(daily.count)} ${t('iv_playing_today')}</span></div>
  <progress class="iv-progress" max="${Math.max(1,Number(daily.target))}" value="${Math.min(daily.count,daily.target)}" aria-label="${t('iv_daily_title')}"></progress>
  <p class="sx-note left">${t('iv_daily_rules')}</p>
  ${daily.ready?`<button class="btn btn-primary btn-md btn-block" id="iv-claim-star">${glyph('video')}${art('league-star',20)}${t('iv_claim_star')}</button>`:daily.complete?`<p class="iv-done">${glyph('check')}${t('gl_inv_done')}</p>`:`<p class="sx-note">${t('iv_daily_remaining',{n:n(Math.max(0,daily.target-daily.count))})}</p>`}
  <button class="sx-help" data-route="missions">${glyph('target')}${t('daily_goals')}${glyph('chevron')}</button></section>`;
 $('#iv').innerHTML=`<section class="sx-tray"><div class="iv-top">${art('invite',50)}<div><b>${t('iv_title')} <span class="sx-tag opt">${t('optional')}</span></b><p>${t('iv_sub')}</p></div></div><div class="iv-link"><code>${esc(d.link)}</code><button class="sx-mini" id="iv-copy">${glyph('copy')}${t('copy')}</button></div><button class="btn btn-primary btn-md btn-block" id="iv-share" style="margin-top:10px">${glyph('share')}${t('iv_share')}</button></section><button class="wpo-entry" type="button" data-waiz-promote="paldearn" data-country="${ctx.isPH?.()?'PH':''}" data-lang="${String(ctx.localLang?.()||'').replace(/[^a-z]/g,'')}"></button>
  <section class="sx-tray iv-rewards"><h2>${t('iv_each_friend')}</h2><p class="sx-note left">${t('iv_qualify_rule',{games:n(rewards.qualifying_games||0),days:n(rewards.qualifying_days||0)})}</p><div class="iv-reward-grid">
  <div class="iv-reward">${art('points',32)}<b>+${n(rewards.points_percent||0)}% ${t('points')}</b><small>${t('iv_points_reward')}</small><p>${t('iv_points_example',{n:n(rewards.points_percent||0)})}</p></div>
  <div class="iv-reward">${art('iron',32)}<b>+${n(rewards.irons_per_level||0)} ${t('irons')}</b><small>${t('iv_iron_reward',{level:n(rewards.first_reward_level||2)})}</small><p>${t('iv_rewards_after_qualify')}</p></div></div></section>
  <div class="iv-stats"><div class="iv-stat"><b>${n(d.qualified)}</b>${t('iv_qualified')}</div><div class="iv-stat"><b>${n(d.pending)}</b>${t('iv_pending')}</div><div class="iv-stat"><b>${art('points',16)}${n(d.earned)}</b>${t('iv_earned')}</div><div class="iv-stat"><b>${art('iron',16)}${n(d.earned_irons||0)}</b>${t('iv_irons_earned')}</div></div>
  ${dailyCard}
  ${(d.friends||[]).length?`<section class="sx-tray flush"><div class="iv-list-title"><h2>${t('iv_your_invites')}</h2><small>${t('iv_latest_invites')}</small></div>${d.friends.map(friend=>`<article class="sx-row iv-friend">${face({name:friend.username,id:friend.id},36)}<span class="tt"><b>${esc(friend.username)}</b><small>${Number(friend.qualified)?t('iv_qualified'):t('iv_friend_progress',{games:n(Math.min(Number(friend.games),Number(rewards.qualifying_games))),days:n(Math.min(Number(friend.days),Number(rewards.qualifying_days)))})} · ${t('lv_level_n',{n:n(friend.level)})}</small></span><span class="iv-friend-earned"><span>${art('points',16)}+${n(friend.earned_points)}</span><span>${art('iron',16)}+${n(friend.earned_irons)}</span></span></article>`).join('')}</section>`:''}
  <section class="sx-tray flush"><button class="sx-row" data-route="friends">${art('friends',26)}<span class="tt"><b>${t('friends')}</b><small>${t('iv_friends_sub')}</small></span>${glyph('chevron','chev')}</button><button class="sx-row" id="iv-how">${glyph('help')}<span class="tt"><b>${t('how_it_works')}</b><small>${t('iv_how_sub')}</small></span>${glyph('chevron','chev')}</button></section><p class="sx-note">${t('iv_optional')}</p>`;
 ctx.wire($('#iv'));$('#iv-copy').onclick=()=>copy(d.link);$('#iv-how').onclick=helpInvite;
 $('#iv-share').onclick=()=>{const url='https://t.me/share/url?url='+encodeURIComponent(d.link)+'&text='+encodeURIComponent(t('iv_share_text'));const tg=window.Telegram?.WebApp;if(tg?.openTelegramLink)tg.openTelegramLink(url);else window.open(url,'_blank','noopener');};
 const claim=$('#iv-claim-star');if(claim)claim.onclick=e=>pending(e.currentTarget,async()=>{const result=await api('mission.claim',{kind:'invite_star'});await refresh();toast(result?.next?t('gl_star_next',{n:result.next}):t('gl_star_added'),{art:'league-star'});invite();});
}

// ---------- Friends ----------
export async function friends(){
 const {page,t,api,art,glyph,esc,$,$$,pending,copy,go,confirmAction,closeSheet,toast}=ctx,me=ctx.state().profile.id;
 page({title:t('friends'),body:`<div class="sx" id="fr"><div class="sx-sk"></div><div class="sx-sk"></div></div>`});
 let d;try{d=await api('friends');}catch(e){$('#fr').innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 const status=f=>f.status==='accepted'?(f.unread?`<small class="unread">${t('fr_unread',{n:f.unread})}</small>`:f.muted?`<small>${t('fr_muted')}</small>`:`<small class="on">${t('fr_connected')}</small>`):f.requester==me?`<small>${t('fr_sent')}</small>`:`<small class="unread">${t('fr_wants')}</small>`;
 const rows=d.friends.map(f=>`<div class="sx-row fr-row">${face({name:f.username,id:f.id},40)}<span class="tt"><b>${esc(f.username)}</b>${status(f)}</span>${f.status==='accepted'?`<button class="sx-mini" data-chat="${f.id}">${t('fr_chat')}</button>`:f.requester==me?'<span></span>':`<button class="sx-mini solid" data-accept="${f.id}">${t('fr_accept')}</button>`}<button class="icon-btn" data-more="${f.id}" aria-label="${t('fr_options',{name:esc(f.username)})}">${glyph('more')}</button></div>`).join('');
 $('#fr').innerHTML=`${d.friends.length?`<section class="sx-tray flush">${rows}</section>`:`<section class="sx-tray"><div class="sx-empty">${art('friends',56)}<b>${t('fr_empty')}</b><p>${t('fr_empty_sub')}</p></div></section>`}
  <section class="sx-tray"><form class="sx-form" id="fr-add"><label>${t('fr_add_label')}<span class="sx-inline"><input class="field" name="code" required minlength="32" maxlength="32" autocomplete="off" placeholder="${t('fr_code_ph')}"><button class="btn btn-soft btn-md">${t('fr_add')}</button></span></label></form><button class="sx-help" id="fr-mycode" style="margin-top:4px">${glyph('copy')}${t('fr_copy_mine')}</button></section>
  <button class="btn btn-primary btn-md btn-block" data-route="invite">${glyph('userPlus')}${t('fr_invite')}</button>
  ${d.blocked.length?`<div class="sx-h"><h2>${t('fr_blocked')}</h2></div><section class="sx-tray flush">${d.blocked.map(x=>`<div class="sx-row">${glyph('shield')}<span class="tt"><b>${esc(x.username)}</b></span><button class="sx-mini ghost" data-unblock="${x.target_id}">${t('fr_unblock')}</button></div>`).join('')}</section>`:''}`;
 ctx.wire($('#fr'));
 $('#fr-add').onsubmit=e=>{e.preventDefault();pending(e.submitter,async()=>{await api('friend',{operation:'request',code:new FormData(e.target).get('code').trim()});toast(t('fr_request_sent'));friends();});};
 $('#fr-mycode').onclick=()=>copy(ctx.state().profile.code);
 $$('[data-chat]').forEach(b=>b.onclick=()=>go('chat/'+b.dataset.chat));
 $$('[data-accept]').forEach(b=>b.onclick=e=>pending(e.currentTarget,async()=>{await api('friend',{operation:'accept',target:Number(b.dataset.accept)});friends();}));
 $$('[data-unblock]').forEach(b=>b.onclick=e=>pending(e.currentTarget,async()=>{await api('friend',{operation:'unblock',target:Number(b.dataset.unblock)});friends();}));
 $$('[data-more]').forEach(b=>b.onclick=()=>{const f=d.friends.find(x=>x.id==b.dataset.more),op=f.status==='accepted'?'remove':f.requester==me?'cancel':'decline';
  ctx.contextMenu({head:`<div class="ctx-head">${face({name:f.username,id:f.id},48)}<div><b>${esc(f.username)}</b></div></div>`,items:[
   ...(f.status==='accepted'?[{label:t('fr_chat'),glyph:'chat',run:()=>go('chat/'+f.id)},{label:f.muted?t('fr_unmute'):t('fr_mute'),glyph:f.muted?'volume':'mute',run:async()=>{await api('conversation.mute',{peer:Number(f.id),muted:!f.muted});friends();}}]:[]),
   {label:t('fr_op_'+op),glyph:'x',run:()=>confirmAction(t('fr_op_'+op)+'?',t('fr_op_detail',{name:f.username}),async()=>{await api('friend',{operation:op,target:Number(f.id)});closeSheet();friends();})},
   {label:t('fr_block'),glyph:'shield',run:()=>confirmAction(t('fr_block_q',{name:f.username}),t('fr_block_detail'),async()=>{await api('friend',{operation:'block',target:Number(f.id)});closeSheet();friends();},{danger:true,label:t('fr_block')})},
   {label:t('fr_report'),glyph:'flag',run:()=>report('user',f.id)}]});});
}
function report(type,target){const {openSheet,t,api,pending,closeSheet,toast,$}=ctx;
 openSheet({title:t('fr_report'),body:`<form class="sx-form" id="rp"><p class="sx-note left">${t('rp_sub')}</p><label>${t('rp_reason')}<textarea class="field" name="reason" minlength="5" maxlength="2000" required></textarea></label></form>`,foot:`<button class="btn btn-primary btn-md btn-block" id="rp-go">${t('rp_send')}</button>`});
 $('#rp-go').onclick=e=>{const f=$('#rp');if(!f.reportValidity())return;pending(e.currentTarget,async()=>{await api('report',{type,target:Number(target)||0,reason:new FormData(f).get('reason')});closeSheet();toast(t('rp_done'));});};}

// ---------- Chat ----------
const EMOJI=['😀','😂','😊','😍','🥳','😎','🤔','😅','👍','👏','🙏','💪','🔥','🎉','🎮','🏆','⭐','💎','🐷','❤️','😢','😮','👀','✅'];
function parseBody(body){const m=/^↳ ([^:\n]{1,40}): ([^\n]*)\n([\s\S]*)$/.exec(body);return m?{quote:{name:m[1],text:m[2]},text:m[3]}:{quote:null,text:body};}
export async function chat(peer=0,team=0){
 const {page,t,api,glyph,esc,$,pending,toast,copy,confirmAction,closeSheet,go}=ctx,me=ctx.state().profile.id;
 clearTimeout(chatTimer);let title=t('chat'),muted=false,teamInfo=null;
 try{if(team){const d=await api('team');title=d.team?.name||t('pg_chat');teamInfo=d.team?d:null;}else{const d=await api('friends');const f=d.friends.find(x=>x.id==peer);title=f?.username||t('chat');muted=!!f?.muted;}}catch{}
 const menu=()=>ctx.contextMenu({items:team?[{label:t('ch_report_team'),glyph:'flag',run:()=>report('team',team)}]:[{label:muted?t('fr_unmute'):t('fr_mute'),glyph:muted?'volume':'mute',run:async()=>{await api('conversation.mute',{peer,muted:!muted});muted=!muted;toast(muted?t('fr_muted'):t('ch_unmuted'));}},{label:t('ch_delete_conv'),glyph:'trash',run:()=>confirmAction(t('ch_delete_conv_q'),t('ch_delete_conv_detail'),async()=>{await api('conversation.delete',{peer});closeSheet();chat(peer,0);},{danger:true,label:t('ch_delete')})},{label:t('fr_block'),glyph:'shield',run:()=>confirmAction(t('fr_block_q',{name:title}),t('fr_block_detail'),async()=>{await api('friend',{operation:'block',target:Number(peer)});closeSheet();go('friends');},{danger:true,label:t('fr_block')})},{label:t('fr_report'),glyph:'flag',run:()=>report('user',peer)}]});
 // Team chat header (2026-10-23): who is in the team, this week's pool and what the team earned — one tap back to the team.
 const strip=teamInfo?`<div class="ch-team"><span class="ch-team-faces">${(teamInfo.members||[]).slice(0,5).map(m=>face({name:m.name,id:m.id},26)).join('')}</span><span class="ch-team-tx"><b>${t('pg_members',{n:(teamInfo.members||[]).length})}</b><small>${t('pg_pool_week')}: ${ctx.countAsset('gold',goldMilli(teamInfo.pool_nano))} · ${t('pg_total_earned')}: ${ctx.countAsset('gold',goldMilli(teamInfo.team.earned_nano))}</small></span><button type="button" class="sx-mini" id="ch-team-go">${t('piggy')}</button></div>`:'';
 page({title,action:{glyph:'more',label:t('ch_options'),run:menu},body:`<div class="ch">${strip}<button class="sx-mini ghost ch-older" id="ch-older" hidden>${t('ch_older')}</button><div class="ch-list" id="ch-list" role="log" aria-live="polite" aria-label="${esc(title)}"></div>
  <div class="ch-compose"><div class="ch-reply" id="ch-reply" hidden><span></span><button class="icon-btn sm" id="ch-reply-x" aria-label="${t('close')}">${glyph('close')}</button></div><div class="ch-emoji" id="ch-emoji" hidden>${EMOJI.map(e=>`<button type="button" data-emoji="${e}" aria-label="${e}">${e==='⭐'?ctx.art('league-star',20):e}</button>`).join('')}</div>
   <form class="ch-bar" id="ch-form"><button type="button" class="icon-btn" id="ch-emoji-btn" aria-label="${t('ch_emoji')}" aria-expanded="false">${glyph('smile')}</button><input class="field" name="body" maxlength="2000" autocomplete="off" placeholder="${t('ch_placeholder')}" aria-label="${t('ch_placeholder')}"><button class="ch-send" id="ch-send" aria-label="${t('ch_send')}" disabled>${glyph('send')}</button></form></div></div>`});
 const list=$('#ch-list'),form=$('#ch-form'),input=form.querySelector('input'),send=$('#ch-send'),replyBox=$('#ch-reply');let after=0,reply=null,idle=0;
 const bubble=m=>{const mine=m.sender_id==me,b=parseBody(m.body);const node=document.createElement('div');node.className='ch-msg'+(mine?' me':'');node.dataset.id=m.id;node.dataset.sender=String(m.sender_id);node.dataset.ts=String(new Date(String(m.created_at).replace(' ','T')+'Z').getTime()||Date.now());
  node.innerHTML=`${mine?'':face({name:m.username,id:m.sender_id},30)}<div class="ch-b"><div class="ch-meta"><b></b><span></span></div>${b.quote?'<span class="ch-quote"></span>':''}<span class="txt"></span><button class="ch-more" type="button" aria-label="${t('ch_msg_options')}">${glyph('more')}</button></div>`;
  node.querySelector('.ch-meta b').textContent=m.username;node.querySelector('.ch-meta span').textContent=new Date(String(m.created_at).replace(' ','T')+'Z').toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'});
  if(b.quote)node.querySelector('.ch-quote').textContent=`${b.quote.name}: ${b.quote.text}`;node.querySelector('.txt').textContent=b.text;
  const open=()=>ctx.contextMenu({items:[{label:t('ch_reply'),glyph:'undo',run:()=>{reply={name:m.username,text:b.text.replace(/\s+/g,' ').slice(0,80)};replyBox.hidden=false;replyBox.querySelector('span').innerHTML=`<b></b> ${''}`;replyBox.querySelector('span b').textContent=reply.name+': ';replyBox.querySelector('span').append(reply.text);input.focus();}},{label:t('ch_copy'),glyph:'copy',run:()=>copy(b.text)},{label:t('ch_delete_me'),glyph:'trash',run:()=>confirmAction(t('ch_delete_me_q'),t('ch_delete_me_detail'),async()=>{await api('message.hide',{id:Number(m.id)});closeSheet();node.remove();},{danger:true,label:t('ch_delete')})}]});
  node.querySelector('.ch-more').onclick=open;ctx.longPress(node.querySelector('.ch-b'),open);return node;};
 // Day separators and grouped messages (2026-10-23): one name and face per run from the same person within 5 minutes.
 const tidy=()=>{list.querySelectorAll('.ch-day').forEach(n=>n.remove());let prev=null;const today=new Date().toDateString(),yest=new Date(Date.now()-86400000).toDateString();
  list.querySelectorAll('.ch-msg').forEach(n=>{const ts=Number(n.dataset.ts||0),d=new Date(ts),day=d.toDateString();
   if(!prev||day!==prev.day){const s=document.createElement('div');s.className='ch-day';s.setAttribute('role','separator');s.textContent=day===today?t('today'):day===yest?t('yesterday'):d.toLocaleDateString(undefined,{weekday:'short',month:'short',day:'numeric'});n.before(s);}
   n.classList.toggle('cont',!!prev&&day===prev.day&&n.dataset.sender===prev.sender&&ts-prev.ts<300000);prev={day,sender:n.dataset.sender,ts};});};
 const atBottom=()=>document.getElementById('app').clientHeight+document.getElementById('app').scrollTop>=document.getElementById('app').scrollHeight-80;
 async function load(){if(!list.isConnected)return;if(document.hidden){chatTimer=setTimeout(load,15000);return;}
  try{const first=after===0,stick=first||atBottom();const d=await api('messages',{peer,team,after});if(!list.isConnected)return;if(first){$('#ch-older').hidden=!d.has_older;if(!d.messages.length)list.innerHTML=`<div class="sx-empty" id="ch-empty">${ctx.art('empty-chat',56)}<b>${t('ch_empty')}</b><p>${t('ch_empty_sub')}</p></div>`;}
   if(d.messages.length){$('#ch-empty')?.remove();list.querySelectorAll('.ch-msg.sending').forEach(n=>n.remove());for(const m of d.messages){if(!list.querySelector(`[data-id="${m.id}"]`))list.append(bubble(m));after=Math.max(after,Number(m.id));}tidy();if(stick)document.getElementById('app').scrollTo(0,document.getElementById('app').scrollHeight);idle=0;}else idle++;}
  catch(e){if(after===0)list.innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;}
  clearTimeout(chatTimer);chatTimer=setTimeout(load,Math.min(30000,5000*(1+Math.min(idle,5))));}
 if($('#ch-team-go'))$('#ch-team-go').onclick=()=>go('team');
 await load();if(!list.isConnected)return;
 $('#ch-older').onclick=e=>pending(e.currentTarget,async()=>{const before=Number(list.querySelector('.ch-msg')?.dataset.id||0);const d=await api('messages',{peer,team,before});const h=document.getElementById('app').scrollHeight;const frag=document.createDocumentFragment();d.messages.forEach(m=>frag.append(bubble(m)));list.prepend(frag);tidy();document.getElementById('app').scrollBy(0,document.getElementById('app').scrollHeight-h);e.target.hidden=!d.has_older;});
 input.oninput=()=>{send.disabled=!input.value.trim();};
 $('#ch-reply-x').onclick=()=>{reply=null;replyBox.hidden=true;};
 $('#ch-emoji-btn').onclick=e=>{const box=$('#ch-emoji');box.hidden=!box.hidden;e.currentTarget.setAttribute('aria-expanded',String(!box.hidden));};
 $('#ch-emoji').onclick=e=>{const b=e.target.closest('[data-emoji]');if(!b)return;const s=input.selectionStart??input.value.length;input.value=input.value.slice(0,s)+b.dataset.emoji+input.value.slice(input.selectionEnd??s);input.focus();send.disabled=false;};
 form.onsubmit=async e=>{e.preventDefault();const text=input.value.trim();if(!text)return;const body=reply?`↳ ${reply.name}: ${reply.text}\n${text}`:text;
  const temp=bubble({id:'tmp'+Date.now(),sender_id:me,username:ctx.state().profile.name,body,created_at:new Date().toISOString().slice(0,19).replace('T',' ')});temp.classList.add('sending');$('#ch-empty')?.remove();list.append(temp);tidy();document.getElementById('app').scrollTo(0,document.getElementById('app').scrollHeight);
  input.value='';send.disabled=true;reply=null;replyBox.hidden=true;$('#ch-emoji').hidden=true;
  const attempt=async()=>{try{await api('message.send',{peer,team,body});clearTimeout(chatTimer);await load();}catch(err){temp.classList.remove('sending');temp.classList.add('failed');if(!temp.querySelector('.ch-fail')){const f=document.createElement('button');f.className='ch-fail';f.type='button';f.textContent=t('ch_failed',{e:err.message});f.onclick=()=>{f.remove();temp.classList.remove('failed');temp.classList.add('sending');attempt();};temp.append(f);}}};attempt();};
}

// ---------- Notifications ----------
function noteArt(x){const s=(x.title+' '+x.body).toLowerCase();return /withdraw|payment|payout/.test(s)?'wallet':/gold/.test(s)?'gold':/rank|place|prize/.test(s)?'trophy':/team|piggy/.test(s)?'piggy':/level|league|star/.test(s)?'league-star':/friend|message|chat/.test(s)?'chat':/goal|check/.test(s)?'checkin':/points/.test(s)?'points':'bell';}
export async function notifications(){
 const {page,t,api,art,glyph,esc,$,$$,toast}=ctx;
 page({title:t('notifications'),body:`<div class="sx" id="nt"><div class="sx-sk"></div><div class="sx-sk"></div></div>`});
 let d;try{d=await api('notifications');}catch(e){$('#nt').innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 const rows=d.notifications||[];const unread=rows.filter(x=>!Number(x.is_read)).length;ctx.state().unread=unread;
 const today=new Date().toDateString(),recent=rows.filter(x=>new Date(String(x.created_at).replace(' ','T')+'Z').toDateString()===today),earlier=rows.filter(x=>!recent.includes(x));
 const row=x=>`<div class="sx-row nt-row${Number(x.is_read)?'':' unread'}" data-n="${x.id}" role="button" tabindex="0">${art(noteArt(x),28)}<span class="tt"><b>${esc(x.title)}</b><small>${esc(x.body)}</small></span><span class="nt-side"><span class="nt-time">${ago(x.created_at)}</span>${Number(x.is_read)?'':'<span class="nt-dot" aria-label="'+t('nt_unread')+'"></span>'}<button class="icon-btn" data-nmore="${x.id}" aria-label="${t('nt_options')}">${glyph('more')}</button></span></div>`;
 $('#nt').innerHTML=rows.length?`<div class="sx-h"><h2>${unread?t('nt_unread_n',{n:unread}):t('nt_all_read')}</h2>${unread?`<button class="lnk" id="nt-all">${t('nt_mark_all')}</button>`:''}</div>${recent.length?`<div class="hx-day">${t('nt_recent')}</div><section class="sx-tray flush">${recent.map(row).join('')}</section>`:''}${earlier.length?`<div class="hx-day">${t('nt_earlier')}</div><section class="sx-tray flush">${earlier.map(row).join('')}</section>`:''}`
  :`<section class="sx-tray"><div class="sx-empty">${art('bell',56)}<b>${t('nt_empty')}</b><p>${t('nt_empty_sub')}</p></div></section>`;
 const markRead=async id=>{const x=rows.find(r=>r.id==id);if(!x||Number(x.is_read))return;x.is_read=1;await api('notification.manage',{id:Number(id),operation:'read'}).catch(()=>{});notifications();};
 $$('[data-n]').forEach(el=>{el.onclick=e=>{if(e.target.closest('[data-nmore]'))return;markRead(el.dataset.n);};el.onkeydown=e=>{if(e.key==='Enter')markRead(el.dataset.n);};});
 $$('[data-nmore]').forEach(b=>b.onclick=()=>{const id=Number(b.dataset.nmore),x=rows.find(r=>r.id==id);ctx.contextMenu({items:[...(Number(x.is_read)?[]:[{label:t('nt_mark_read'),glyph:'check',run:()=>markRead(id)}]),{label:t('nt_remove'),glyph:'trash',run:async()=>{await api('notification.manage',{id,operation:'remove'});toast(t('nt_removed'));notifications();}}]});});
 if($('#nt-all'))$('#nt-all').onclick=async e=>{e.currentTarget.disabled=true;await api('notification.manage',{operation:'read_all'});notifications();};
}

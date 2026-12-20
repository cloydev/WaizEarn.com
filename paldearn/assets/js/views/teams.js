// Piggy Boink team ranking (2026-10-29; 2026-10-30: team pictures, a stage podium, point bars, tap a team to see it):
// weekly, the configured Top N (maximum 30) win Blue + Iron from the Piggy pool (5% of videos outside teams + 5% of deposits + operator
// top-ups). Places follow the configured tiers; Iron = 4 for every 200 team points; each team's prize is
// shared equally by all its members ("20 × 5"). Every player sees each team's picture (or its generated crest).
let ctx;
export function init(c){ctx=c;}
const MEDAL=['🥇','🥈','🥉'],RING=['gold','silver','bronze'];
let timer=0;
const $=id=>document.getElementById(id);
function blue(micro){const v=Number(micro||0)/1e6;return new Intl.NumberFormat(undefined,{maximumFractionDigits:v>=100?0:2}).format(v);}
function left(iso){const s=Math.max(0,Math.floor((Date.parse(iso)-Date.now())/1000)),d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60);return d?`${d}d ${h}h`:h?`${h}h ${m}m`:`${m}m`;}

export async function teams(which){
 const {page,t,api,esc,glyph}=ctx;const previous=which==='last';clearInterval(timer);
 page({title:t('tr_title'),help:howItWorks,body:`<div class="tr" id="tr">${ctx.rankTabs('teams')}<div class="sk tr-sk1"></div><div class="sk tr-sk2"></div></div>`});
 ctx.wireRankTabs($('tr'));ctx.onRouteChange(()=>clearInterval(timer));
 let d;try{d=await api('team.rank',{previous});}catch(e){const el=$('tr');if(el){el.innerHTML=ctx.rankTabs('teams')+`<div class="notice bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;ctx.wireRankTabs(el);}return;}
 const el=$('tr');if(!el)return;
 if(!d.enabled){el.innerHTML=ctx.rankTabs('teams')+`<section class="rm-closed">${ctx.art('piggy',72)}<b>${t('tr_off')}</b></section>`;ctx.wireRankTabs(el);return;}
 render(el,d);
}
/** Members' faces: photo in each player's level frame + level crest (no number). */
function faces(list,size){return `<span class="tr-faces">${(list||[]).map(p=>`<i class="${p.self?'me':''}">${ctx.pface({name:p.name,id:p.id,photo:p.photo,level:p.level},size)}</i>`).join('')}</span>`;}
const crest=(x,size,ring)=>ctx.teamCrest({id:x.team_id??x.id,name:x.name,image:x.image},size,{ring});
/** "20 × 5": what each member gets, times the members it is shared by. */
function prize(r,big=false){const {art,n,t}=ctx;if(!r.blue_micro&&!r.iron)return `<span class="tr-pz none">—</span>`;
 return `<span class="tr-pz${big?' big':''}"><span class="b">${art('blue',big?18:14)}<b>${blue(r.each_blue_micro)}</b><small>× ${r.split}</small></span>${r.iron?`<span class="i">${art('iron',big?15:12)}<b>${n(r.iron)}</b><small>÷ ${r.split}</small></span>`:''}<em>${t('tr_team_total',{b:blue(r.blue_micro)})}</em></span>`;}
function render(el,d){const {t,art,glyph,n,esc}=ctx;const rows=d.rows||[],r=d.rules;
 const topPts=Math.max(1,...rows.map(x=>Number(x.points||0)));
 const top=rows.filter(x=>x.rank<=3),rest=rows.filter(x=>x.rank>3);
 // The stage: #2 · #1 · #3 on stepped pedestals, each team's picture framed in its medal colour.
 const card=x=>`<li class="tr-card p${x.rank}${x.mine?' mine':''}" data-team="${x.team_id}" role="button" tabindex="0" aria-label="#${x.rank} ${esc(x.name)}">
  ${x.rank===1?'<i class="tr-rays" aria-hidden="true"></i>':''}<span class="tr-medal" aria-hidden="true">${MEDAL[x.rank-1]}</span>
  <span class="tr-crest">${crest(x,x.rank===1?70:56,RING[x.rank-1])}</span><b class="tr-name">${esc(x.name)}</b>${faces(x.faces,x.rank===1?20:18)}
  <span class="tr-pts">${n(x.points)}<small>${t('tr_pts')}</small></span>${prize(x,true)}<span class="tr-step" aria-hidden="true"><span>${x.rank}</span></span></li>`;
 const row=(x,i)=>`<li class="tr-row${x.mine?' mine':''}" data-team="${x.team_id}" role="button" tabindex="0" style="--i:${i}"><span class="tr-rk">${x.rank}</span>${crest(x,40,x.mine?'glow':'')}<span class="tr-who"><b>${esc(x.name)}</b><span class="tr-bar" aria-hidden="true"><i style="--w:${Math.max(4,Math.round(Number(x.points||0)/topPts*100))}%"></i></span><span class="tr-sub">${faces(x.faces,16)}<em>${n(x.points)} ${t('tr_pts')}</em></span></span>${prize(x)}</li>`;
 const groups=[];for(const tier of r.tiers.filter(([f])=>f>3)){const list=rest.filter(x=>x.rank>=tier[0]&&x.rank<=tier[1]);groups.push(`<section class="tr-tier"><div class="tr-tier-h"><b>#${tier[0]}${tier[1]>tier[0]?'–'+tier[1]:''}</b><small>${t('tr_tier_pct',{p:tier[2]})}</small></div>${list.length?`<ol class="tr-rows">${list.map(row).join('')}</ol>`:`<p class="tr-open">${t('tr_tier_open')}</p>`}</section>`);}
 const mine=d.mine&&!rows.some(x=>x.mine)?`<ol class="tr-rows pin">${row(d.mine,0)}</ol>`:'';
 const myCard=d.my_team?(d.mine?`<section class="tr-mine" data-team="${d.mine.team_id}" role="button" tabindex="0">${crest(d.mine,52,'glow')}<div><span class="tr-mine-k">#${d.mine.rank}</span><b>${esc(d.mine.name)}</b><small>${t('tr_mine_sub',{p:n(d.mine.points),q:d.mine.qualified,m:d.mine.members})}</small></div>${prize(d.mine)}</section>`
   :`<section class="tr-mine none" data-team="${d.my_team.id}" role="button" tabindex="0">${crest({id:d.my_team.id,name:d.my_team.name,image:d.my_team.image},52)}<div><span class="tr-mine-k">—</span><b>${esc(d.my_team.name)}</b><small>${t('tr_mine_none',{n:r.places})}</small></div></section>`)
  :`<section class="tr-mine join"><span class="tr-mine-pig">${art('piggy',38)}</span><div><b>${t('tr_join')}</b><small>${t('tr_join_sub')}</small></div><button class="btn btn-primary btn-sm" data-route="team" type="button">${t('tr_join_go')}</button></section>`;
 el.innerHTML=`${ctx.rankTabs('teams')}
  <section class="tr-hero"><span class="rm-grid" aria-hidden="true"></span><span class="tr-hero-pig">${art('piggy',58)}</span><div class="tr-hero-t"><b>${t('tr_title')}</b><small>${t('tr_sub',{n:r.places})}</small><span class="tr-hero-n">${n(d.teams||rows.length)} ${t('tr_teams')}</span></div>
   <button class="tr-pool" id="tr-pool" type="button">${art('blue',20)}<b>${blue(Math.floor(d.pool_nano/10))}</b><small>${t(d.previous?'tr_pool_paid':'tr_pool')}</small></button></section>
  <div class="rk-period"><div class="rk-week" role="tablist"><button role="tab" aria-selected="${!d.previous}" data-week="this" type="button">${t('this_week')}</button><button role="tab" aria-selected="${d.previous}" data-week="last" type="button">${t('last_week')}</button></div><span class="countdown" id="tr-cd">${glyph('clock')}${d.previous?t(d.status==='settled'?'tr_paid':'tr_none'):left(d.ends_at)}</span></div>
  <div class="tr-rules"><span>${glyph('gamepad','xs')}+${r.points_round}<small>${t('tr_per_round')}</small></span><span>${glyph('video','xs')}+${r.points_video}<small>${t('tr_per_video')}</small></span><span>${art('iron',17)}${r.iron_per_200}<small>${t('tr_iron_rule')}</small></span><button class="tr-rules-i" id="tr-how2" type="button" aria-label="${esc(t('how_it_works'))}">${glyph('help','xs')}</button></div>
  ${myCard}
  ${top.length?`<ol class="tr-podium">${top.map(card).join('')}</ol>`:`<p class="tr-open big">${art('piggy',40)}${t('tr_empty')}</p>`}
  ${groups.join('')}${mine}
  <button class="howto-row tr-all" data-route="team" type="button">${art('piggy-team',28)}<span>${t('tr_all_teams')}<small>${t('tr_all_teams_sub')}</small></span>${glyph('chevron','chev')}</button>
  <button class="howto-row" id="tr-how" type="button">${art('help',26)}<span>${t('how_it_works')}<small>${t('tr_how_sub')}</small></span>${glyph('chevron','chev')}</button>`;
 ctx.wireRankTabs(el);ctx.wire(el);
 el.querySelectorAll('[data-week]').forEach(b=>b.onclick=()=>ctx.go(b.dataset.week==='last'?'teams/last':'teams'));
 el.querySelectorAll('[data-team]').forEach(c=>{const open=()=>openTeam(Number(c.dataset.team));c.onclick=open;c.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();open();}};});
 $('tr-how').onclick=()=>howItWorks(d);$('tr-how2').onclick=()=>howItWorks(d);$('tr-pool').onclick=()=>tierSheet(d);
 clearInterval(timer);if(!d.previous)timer=setInterval(()=>{const c=$('tr-cd');if(!c){clearInterval(timer);return;}c.innerHTML=glyph('clock')+left(d.ends_at);},30000);
}
/** A team's own sheet: its picture, members, this week and a Join button when a seat is open (views/social.js). */
async function openTeam(id){if(!id)return;ctx.audio.play('open');try{(await ctx.view('social')).teamSheet(id);}catch(e){ctx.toast(e.message);}}
function tierSheet(d){const {openSheet,t,art}=ctx;const r=d.rules;const pool=Number(d.pool_nano||0),iron=Math.min(pool,Number(d.iron_nano||0)),rest=pool-iron;
 openSheet({title:t('tr_split_title'),body:`<div class="rm-sheet"><p class="rm-fine">${iron>0?t('tr_split_lead_iron',{b:blue(Math.floor(pool/10)),i:blue(Math.floor(iron/10))}):t('tr_split_lead',{b:blue(Math.floor(pool/10))})}</p><ol class="rm-ptable">${r.tiers.map(([f,to,p])=>`<li><span class="rk">${f<=3?MEDAL[f-1]:'#'+f+(to>f?'–'+to:'')}</span><span class="pz">${art('blue',14)}<b>${p}%</b><small>${t('tr_each_place')}</small></span><span class="ir">${art('blue',13)}${blue(Math.floor(Math.floor(rest*p/100)/10))}</span></li>`).join('')}</ol><p class="rm-fine">${t('tr_split_note',{i:r.iron_per_200})}</p></div>`});}
function howItWorks(d){const {helpSheet,t}=ctx;const r=d?.rules||{points_round:10,points_video:15,cap_rounds:40,cap_videos:40,iron_per_200:4,places:30};
 helpSheet({title:t('tr_how_title'),steps:[
  {vis:'pop:piggy-team',t:t('tr_h1'),d:t('tr_h1d',{r:r.points_round,v:r.points_video,cr:r.cap_rounds,cv:r.cap_videos})},
  {vis:'podium',t:t('tr_h2'),d:t('tr_h2d',{n:r.places})},
  {vis:'pop:blue:×5',t:t('tr_h3'),d:t('tr_h3d')},
  {vis:'pop:iron:+4',t:t('tr_h4'),d:t('tr_h4d',{i:r.iron_per_200})}],
  rules:[{t:t('tr_r_title'),html:`<ul><li>${t('tr_r1')}</li><li>${t('tr_r2')}</li><li>${t('tr_r3')}</li><li>${t('tr_r4')}</li><li>${t('tr_r5')}</li></ul>`}]});}

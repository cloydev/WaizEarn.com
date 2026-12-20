/* Mini App + offline practice. Scores and demo credits come only from District. */
'use strict'
window.TraceExpress=function({header,icon,caseIcon,entry,primary,fine,esc,amount,progression,account,run,show,view,refresh,tick}){
 const names=['Tram','Parcel','Lantern','Crane','Lock'],milestones=[12,24,36,48,60]
 const current=()=>account()?.express
 const e=()=>current()?.entry
 const ready=()=>!!current()&&progression().joined
 let practice=null,deadline=0,preview=0,pending=false,lastSync=0
 function sync(){deadline=Date.now()+1000*(current()?.remaining||0)}
 function clock(){
  const n=Math.max(0,Math.ceil((deadline-Date.now())/1000))
  return [Math.floor(n/3600),Math.floor(n/60)%60,n%60].map(v=>('0'+v).slice(-2)).join(':')
 }
 function badges(p){
  const num=Math.min(5,Math.floor(p.level/12))
  return '<section class="nx-badges" aria-label="Detective badges"><div><b>'+num+'/5 detective badges</b><span>'+(num<5?(milestones[num]-p.level)+' to next':'Complete')+'</span></div><div>'+
   milestones.map((v,i)=>'<span class="'+(p.level>=v?'stamped':num===i?'next':'')+'">'+caseIcon(i)+'<b>'+(p.level>=v?'✓ ':'')+'Lv '+v+'</b></span>').join('')+'</div></section>'
 }
 function hub(){
  const r=current(),p=progression(),done=e()?.cleared||0
  const title=r?(done===3?'View results':e()?'Continue board '+(done+1):'Play Night Express'):'Try Night Express'
  return header('Rankings')+'<div class="nx-ticket"><small>3-HOUR CUP  ·  '+(r?'<time data-nx-time>'+clock()+'</time>':'PRACTICE')+'</small><strong>Night Express</strong><span>'+
    (r?amount(r.pool)+' Points · Top 10': 'Spot three matching seals')+'</span></div>'+
    primary(title,'data-view="express"')+'<div class="stack nx-list">'+
    entry(icon('cup'),'Monthly league',p.score+' score · '+p.ranked.length+'/5 today','data-view="monthly"')+
    entry(icon('badge'),'My badges','All 5 unlocked · Level '+p.level,'data-view="talents"')+'</div>'+fine('Monthly scores and three-hour prizes are separate.')
 }
 function intro(){
  const r=current(),a=e(),can=ready(),done=a?.cleared===3,old=r?.last
  return header('Night Express')+
   '<div class="nx-ticket"><small>'+(r?'ENDS IN  ·  <time data-nx-time>'+clock()+'</time>':'DEVICE PRACTICE')+'</small><strong>'+(can&&a?a.score+' / 30 score':'Find the seals')+'</strong><span>'+
   (r?r.count+' joined · '+amount(r.pool)+' Points · Top 10':'Three boards · No prizes')+'</span></div>'+
   (done?'<div class="nx-result">3/3 cleared · Score saved</div>':'<p class="sub">Find three seals on each of three boards. Start at 10 per board. Each miss costs 1, down to 1.</p>'+primary(can?(a?'Resume board '+(a.cleared+1):'Start ranked round'):'Try a practice round','data-nx="'+(can?'start':'practice')+'"'))+
   (done? (account()?.sponsors?'<button class="nx-quiet" data-view="sponsors">Optional sponsor bonus →</button>':r.previewDone?fine('Preview bonus collected today.'):r.remaining>10?'<button class="nx-quiet" data-nx="preview">5s demo · +25 Points once daily</button>':''):'')+
   (r?'<div class="nx-pair"><button data-view="nxStandings">Live top 10</button><button data-view="nxPrizes">Prizes & rules</button></div>':'')+
   (old?fine('Last round · '+(old.place_no?'#'+old.place_no+' · +'+old.award+' Points':'Outside top 10')+' · '+esc(old.starts_at.slice(5,16))):'')+
   fine(!can?'Join at Level 60 in Rankings. Practice never affects your rank.':'Manila time · Credits post after close. No cash value.')
 }
 function table(n,prizes){
  const r=current(),list=prizes?r.shares:r.leaders
  n=n===1?1:0
  return header(prizes?'Prizes & rules':'Live top 10')+'<div class="nx-row"><b>Night Express</b><time data-nx-time>'+clock()+'</time></div>'+
   '<div class="nx-rows">'+(list.length?list.slice(n*5,n*5+5).map((x,i)=>{
     const place=n*5+i+1
     return '<div><em>'+place+'</em><b>'+(prizes?('Place '+place):'@'+esc(x.name))+'</b><span>'+(prizes?x+' Points':x.score+' score')+'</span></div>'
   }).join(''):fine('No scores yet. Clear one board to enter.'))+'</div>'+
   (list.length>5?'<button class="nx-quiet" data-view="'+(prizes?'nxPrizes':'nxStandings')+'" data-num="'+(1-n)+'">'+(n?'← Places 1–5':'Places 6–10 →')+'</button>':'')+
   fine(prizes?'Every three hours from midnight Manila. Highest score wins. Ties favor the earlier score, then lower player ID. Only occupied places earn Points.':'Score posts after each cleared board. Refresh to see new results.')+
   (prizes?'':'<button class="nx-quiet" data-nx="refresh">Refresh scores</button>')
 }
 function newBoard(turn=0,score=0){
  if(turn===3){practice={score,cleared:3};return}
  const id=turn?(Number(practice.board[0])+1+Math.floor(Math.random()*4))%5:Math.floor(Math.random()*5)
  const tiles=[id,id,id,...Array.from({length:[6,9,13][turn]},()=> (id+1+Math.floor(Math.random()*4))%5)]
  for(let i=tiles.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[tiles[i],tiles[j]]=[tiles[j],tiles[i]]}
  practice={board:id+tiles.join(''),picks:0,cleared:turn,score}
 }
 function counts(a){
  let hits=0,miss=0
  for(let k=0;k<a.board.length-1;k++)if(a.picks&(1<<k)){if(a.board[0]===a.board[k+1])hits++;else miss++}
  return {hits,miss}
 }
 function game(){
  const a=practice||e()
  if(!a||a.cleared===3)return intro()
  const {hits,miss}=counts(a),id=Number(a.board[0])
  return header(practice?'Practice':'Night Express')+'<div class="nx-row"><b>Board '+(a.cleared+1)+'/3</b><span>'+a.score+' score</span>'+(practice?'':'<time data-nx-time>'+clock()+'</time>')+'</div>'+
   '<div class="nx-target" role="status">'+caseIcon(id)+'<span><b>Tap 3 '+names[id].toLowerCase()+'s</b><small>Board value · '+Math.max(1,10-miss)+'</small></span><strong>'+hits+'/3</strong></div>'+
   '<div class="nx-grid'+(a.board.length>10?' wide':'')+'">'+[...a.board.slice(1)].map((v,i)=>{
    const picked=(a.picks&(1<<i))!==0
    return '<button data-nx="pick" data-cell="'+i+'" aria-label="'+names[v]+', tile '+(i+1)+'" '+(picked?'disabled class="'+(+v===id?'hit':'miss')+'"':'')+'>'+caseIcon(+v)+(picked?'<b>'+(+v===id?'✓':'×')+'</b>':'')+'</button>'
   }).join('')+'</div>'+fine(practice?'Practice only · Mistakes cost 1 score each.':'Picks saved · Resume before the timer ends.')
 }
 function endPractice(){
  return header('Practice complete')+'<div class="nx-ticket"><small>THREE BOARDS</small><strong>'+practice.score+' / 30</strong><span>Practice · No rank change</span></div>'+
   primary('Back to rankings','data-view="league"')+'<button class="nx-quiet" data-nx="practice">Try again</button>'
 }
 function reel(){
  return header('Demo preview')+'<div class="nx-ticket nx-reel"><small>LOCAL PREVIEW · NO LIVE AD</small><strong>Midnight District</strong><span>Depot → Market → Pier</span>'+caseIcon(0)+'</div>'+
   fine('One demo bonus per Manila day. This cannot change your rank.')+
   '<button class="primary" disabled data-nx="collect">Watch · 5s</button><button class="nx-quiet" data-view="express">Skip preview</button>'
 }
 async function act(b){
  if(pending)return
  const op=b.dataset.nx,src=view(),period=current()?.start
  const paint=(key)=>{if(src===view())show(key)}
  pending=true
  try{
   if(op==='practice'){newBoard();return paint('nxGame')}
   if(op==='refresh'){await run('state');return paint('nxStandings')}
   if(op==='start'){practice=null;await run('expressStart',{period});return paint(e()?.cleared===3?'express':'nxGame')}
   if(op==='preview'){
    await run('previewStart',{period});preview=performance.now()+5000;return paint('nxReel')
   }
   if(op==='collect'){await run('previewClaim',{period});return paint('express')}
   if(op!=='pick')return
   const tile=Number(b.dataset.cell),a=practice||e()
   if(!a||a.cleared===3)return paint('express')
   const turn=a.cleared
   if(practice){
    a.picks|=1<<tile
    const {hits,miss}=counts(a)
    if(hits===3)newBoard(turn+1,a.score+Math.max(1,10-miss))
   }else await run('expressPick',{period,tile,turn})
   if(src!==view())return
   tick()
   const next=practice||e()
   if(!next||next.cleared===3)return paint(practice?'nxFinish':'express')
   if(next.cleared!==turn)return paint('nxGame')
   // Refresh only the picked tile and count. Keep the other targets steady.
   const box=document.createElement('div');box.innerHTML=game()
   b.replaceWith(box.querySelector('[data-cell="'+tile+'"]'))
   document.querySelector('.nx-target').replaceWith(box.querySelector('.nx-target'))
   if(document.body.matches(':focus-within')===false)document.querySelector('.nx-grid button:enabled')?.focus({preventScroll:true})
  }finally{pending=false}
 }
 setInterval(()=>{
  if(document.hidden)return
  const t=document.querySelector('[data-nx-time]')
  if(t&&view()){
   t.textContent=clock()
   if(current()&&Date.now()>=deadline&&!pending&&Date.now()-lastSync>5000){lastSync=Date.now();refresh()}
  }
  if(view()==='nxReel'){
   const b=document.querySelector('[data-nx="collect"]')
   if(!b)return
   const left=Math.max(0,Math.ceil((preview-performance.now())/1000))
   b.disabled=left>0;b.textContent=left?'Watch · '+left+'s':'Collect 25 Points'
  }
 },400)
 return {sync,badges,hub,act,views:{express:intro,nxGame:game,nxFinish:endPractice,nxReel:reel,nxStandings:n=>table(n,false),nxPrizes:n=>table(n,true)}}
}

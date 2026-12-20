/* Player, demo and practice clients. Nothing in this file authorizes a wallet credit, ad claim or payout. */
(()=>{
'use strict'
const $=s=>document.querySelector(s), all=s=>Array.from(document.querySelectorAll(s))
const arcade=window.TraceArcade, panel=$('#sheet'), page=$('#page')
const stops=['Depot','Night Market','Pier']
const cases=[
 {title:'The Silent Tram',loc:0,game:2,image:'depot',action:'Connect the rails',text:'The last tram has stalled. Turn the tracks to guide it to the star.'},
 {title:'The Missing Parcel',loc:1,game:1,image:'market',action:'Sort the parcels',text:'Three deliveries lost their way. Match each parcel to its seal.'},
 {title:'Lantern Code',loc:1,game:3,image:'market',action:'Light the lanterns',text:'A signal flashes above the stalls. Tap the lanterns in the same order.'},
 {title:'Lost at the Pier',loc:2,game:0,image:'pier',action:'Take the controls',text:'The tide is coming in. Use the dock crane to lift the glowing cargo.'},
 {title:'The Brass Lock',loc:2,game:4,image:'pier',action:'Open the vault',text:'The last clue is inside. Tap the keyhole when the needle reaches gold.'},
 {title:'The Hidden Bells',loc:0,game:5,image:'depot',action:'Clear the glass',text:'The window has fogged over. Swipe the three glints to uncover the bells.'},
 {title:'River Run',loc:2,game:6,image:'canal',action:'Steer the boat',text:'Follow the lanterns home. Tap or drag to sail through all three.'}
]
const params=new URLSearchParams(location.search)
const localDemo=params.get('demo')==='1',player=!localDemo&&params.get('practice')!=='1'
// Both connected modes use server state. Only localDemo accepts a named test player.
const connected=localDemo||player,slot=params.get('player')||'default'
const key=player?'tracearn.player.preferences':localDemo?'tracearn.district.preferences.'+(new URLSearchParams(location.search).get('player')||'default'):'tracearn.district.practice.v1'
let state={},temporary=false,view='',chosen=0,visibleDay='',telegram
const amount=n=>n.toLocaleString('en-US')
function restore(){
 try{state=JSON.parse(localStorage.getItem(key))||{}}catch{temporary=true}
 if(!state||typeof state!=='object'||Array.isArray(state))state={}
 if(!state.solved||typeof state.solved!=='object'||Array.isArray(state.solved))state.solved={}
 if(!Array.isArray(state.stamps))state.stamps=[]
 state.stamps=[...new Set(state.stamps.filter(n=>typeof n==='string'&&/^\d{4}-\d\d-\d\d$/.test(n)))].sort()
 if(!Array.isArray(state.finals))state.finals=[]
 state.finals=[...new Set(state.finals.filter(i=>Number.isInteger(i)&&i>0&&i<=Math.floor(state.stamps.length/5)))]
}
function save(){try{localStorage.setItem(key,JSON.stringify(state))}catch{temporary=true}}
restore()
const iso=t=>new Date(t).toISOString().slice(0,10)
function clock(now=Date.now()){
 if(account)return account.calendar
 const manila=now+8*3600000
 return {day:iso(manila),monday:iso(manila-((new Date(manila).getUTCDay()+6)%7)*86400000)}
}
const solves=()=>account?.solved||state.solved,stamps=()=>account?.stamps||state.stamps,finals=()=>account?.finals||state.finals
const getDay=d=>Array.isArray(solves()[d])?[...new Set(solves()[d].filter(i=>Number.isInteger(i)&&i>=0&&i<5))]:[]
const today=()=>getDay(clock().day)
const week=()=>new Set(Object.keys(solves()).filter(d=>d>=clock().monday&&d<=clock().day).flatMap(getDay))
// Connected accounts use the server's receipt. Browser practice stays on this device.
function progression(){
 if(account)return account.progress
 const day=clock().day,log=state.rounds||{},ticks=state.rankedDays||{}
 const wins=log[day]||[0,0,0,0,0]
 const level=Object.values(log).reduce((sum,d)=>sum+d.reduce((a,b)=>a+b,0),0)
 const score=Object.keys(ticks).filter(d=>d.slice(0,7)===day.slice(0,7)).reduce((sum,d)=>sum+ticks[d].length,0)
 return {wins,level,xp:5*level,joined:!!state.joined&&level>=60,score,ranked:ticks[day]||[],claimed:state.claims?.[day]||0,
         goal:60,limit:4,perWin:{points:25,cash:5,xp:5}}
}
const winCount=p=>p.wins.reduce((x,y)=>x+y,0)
const lit=p=>Math.floor(winCount(p)/5)
const canRank=(p,i)=>p.joined&&i<5&&!p.ranked.includes(i)
const paidCase=(p,i)=>i<5&&p.wins[i]<p.limit
const points=()=>account?.points??(stamps().length*200+finals().length*1000+25*(progression().level+Object.values(state.claims||{}).reduce((n,k)=>n+k,0)))
const traceCash=()=>account?.cash??(progression().level*5)
const shortNames=['Rails','Sort','Lights','Crane','Lock']
function nextGame(p,place){
 const list=[0,1,2,3,4].filter(i=>!paused(i)&&(place==null||cases[i].loc===place)&&(paidCase(p,i)||canRank(p,i)))
 return list.sort((a,b)=>Number(canRank(p,b))-Number(canRank(p,a))||Number(week().has(a))-Number(week().has(b))||p.wins[a]-p.wins[b]||a-b)[0]??-1
}
function lootRow(p){
 return '<span class="xpMark">✦ +'+p.perWin.xp+' XP</span><span>'+bill('points')+' +'+p.perWin.points+' Points</span><span>'+bill('cash')+' +'+p.perWin.cash+' Cash</span>'
}
function levelPaint(p){
 $('#levelNo').textContent='Level '+amount(p.level)
 $('#levelFill').style.width=Math.min(100,p.level/p.goal*100)+'%'
 $('#xpRead').textContent=amount(p.xp)+' XP'
 $('#rankAt').textContent=p.joined?'Rankings':p.level>=p.goal?'Join now':'Rank at Lv. '+p.goal
 $('.level-line').setAttribute('aria-label','Level '+p.level+' · '+p.xp+' XP · '+(p.joined?'Rankings':'Join rankings at Level '+p.goal))
 const n=lit(p),ready=n-p.claimed
 $('#dailyNote').textContent=ready?'Claim +25 Points':n===4?'All collected':(5-winCount(p)%5)+(winCount(p)%5===4?' win':' wins')+' → 25 pts'
 $('#dailyBars').innerHTML=[0,1,2,3].map(i=>'<i class="'+(i<n?'filled':'')+'"></i>').join('')
 $('.daily-goal').classList.toggle('ready-goal',ready>0)
}
function practiceRound(i,day){
 const p=progression(),paid=paidCase(p,i),ranked=canRank(p,i)
 if(paid){
  state.rounds??={}
  const counts=[...p.wins];counts[i]++;state.rounds[day]=counts
 }
 if(ranked){
  state.rankedDays??={}
  state.rankedDays[day]=[...p.ranked,i]
 }
 return {paid,ranked}
}
function practiceLedger(){
 const rows=[]
 for(const [day,wins] of Object.entries(state.rounds||{})){
  const n=wins.reduce((sum,num)=>sum+num,0)
  rows.push({event_type:'case_win',created_at:day,amount:n*25,unit:'Points'},{event_type:'case_win',created_at:day,amount:n*5,unit:'Trace Cash'})
 }
 for(const [day,n] of Object.entries(state.claims||{}))rows.push({event_type:'lantern',created_at:day,amount:n*25,unit:'Points'})
 for(const d of stamps())rows.push({event_type:'weekly_stamp',created_at:d+' · week',amount:200,unit:'Points'})
 for(const i of finals())rows.push({event_type:'finale',created_at:stamps()[5*i-1]||'Finale',amount:1000,unit:'Points'})
 return rows.sort((a,b)=>b.created_at.localeCompare(a.created_at))
}
function finale(){
 for(let i=1;i<=Math.floor(stamps().length/5);i++)if(!finals().includes(i))return i
 return 0
}
function applyOptions(){
 document.documentElement.classList.toggle('still',!!state.still)
 arcade?.sound(state.sound!==false)
}
applyOptions()
document.addEventListener('game-sound',e=>{state.sound=e.detail;save()})
function particles(){
 all('.motes').forEach((el,k)=>{
  el.innerHTML=Array.from({length:k?13:23},(_,i)=>`<i style="left:${(i*51+7)%98}%;bottom:${(i*23+11)%80}%;width:${i%3+1}px;height:${i%3+1}px;animation-delay:-${i*.47}s"></i>`).join('')
 })
}
const icon=id=>`<i aria-hidden="true" class="icon ${id}"></i>`
const path=d=>`<svg class="arrow" aria-hidden="true" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="${d}"/></svg>`
const nextArrow=path('M5 16H27M17 6L27 16 17 26')
const star='<svg aria-hidden="true" viewBox="0 0 40 40"><path fill="#fff2cd" d="M20 0Q23 17 40 20Q23 23 20 40Q17 23 0 20Q17 17 20 0"/></svg>'
const caseIcon=i=>'<i aria-hidden="true" class="icon item" style="background-position:'+(i%3*50)+'% '+(Math.floor(i/3)*50)+'%"></i>'
const marker=i=>caseIcon([0,1,7][i])
// The carousel follows unsolved cases until the player deliberately picks one.
const lobby=$('#lobby'),stage=$('#spotlight'),strip=$('#strip'),mapView=$('#mapView')
const motionOK=()=>!state.still&&!matchMedia('(prefers-reduced-motion:reduce)').matches
const compact=n=>Math.abs(n)>=10000?Intl.NumberFormat('en',{notation:'compact',maximumFractionDigits:1}).format(n):amount(n)
const paused=i=>account&&(account.status!=='active'||+account.settings.paused||+account.cases.find(c=>+c.id===i)?.enabled===0)
let selected=0,dayKey='',gesture=null
function screen(map){
 lobby.hidden=map
 mapView.hidden=!map
 $('#district').classList.toggle('explore',map)
 backButton()
 const focus=map?$('#guide'):$('[data-screen=map]')
 focus.focus({preventScroll:true})
 if(motionOK())(map?$('#map'):lobby).animate([{opacity:.45},{opacity:1}],{duration:220})
}
function paintHome(){
 const p=progression(),key=[clock().day,p.wins.join('.'),p.joined,p.ranked.join('.')].join(':')
 if(dayKey!==key){
  dayKey=key
  const next=nextGame(p)
  if(next!==-1)selected=next
 }
 if(!strip.children.length){
  strip.innerHTML=cases.slice(0,5).map((_,i)=>'<button data-pick="'+i+'">'+caseIcon(i)+'<b>'+shortNames[i]+'</b></button>').join('')
 }
 $('#dayDone').textContent=winCount(p)+'/'+p.limit*5+' wins'
 $('#dayDone').setAttribute('aria-label',winCount(p)+' rewarded wins today out of '+p.limit*5)
 $('#cashCount').textContent=compact(traceCash())
 $('#balance').textContent=compact(points())
 levelPaint(p)
 const pending=finale(),earned=stamps().includes(clock().monday),n=week().size
 $('#weekTitle').textContent=pending?'Finale ready':earned?'Task complete':'Weekly task'
 $('#weekDesc').textContent=pending?'+'+rate('finale',1000)+' Points':earned?'Stamp saved':n+'/5 · +'+rate('weekly',200)+' pts'
 $('#weekBars').innerHTML=Array.from({length:5},(_,i)=>'<i class="'+(i<n||pending?'filled':'')+'"></i>').join('')
 $('.week-pass').setAttribute('aria-label',pending?'Play finale for '+rate('finale',1000)+' Points':earned?'Weekly task complete. Stamp collected.':'Weekly task · '+n+' of 5 different cases for '+rate('weekly',200)+' Points')
 $('#lobby [data-view=bonus]').classList.toggle('unlocked',!!pending||account?.dispatch?.tickets>=100)
 selectCase(selected)
}
function selectCase(i,direction=0){
 selected=(i+5)%5
 const c=cases[selected],p=progression(),paid=paidCase(p,selected),rank=canRank(p,selected),off=paused(selected)
 const art=$('#cover')
 if(art.getAttribute('src')!=='assets/'+c.image+'.webp')art.src='assets/'+c.image+'.webp'
 stage.dataset.selected=selected
 $('#cardTag').textContent='Case 0'+(selected+1)+' · '+p.wins[selected]+'/4 wins'
 $('#spotTitle').textContent=c.title
 $('#spotTitle').title=c.title
 $('#oneLine').textContent=off?'Check your profile or try again later.':arcade.list[c.game][1]
 $('#roundOffer').innerHTML=off?'':paid?lootRow(p):rank?'+1 rank score · Daily rewards complete':'Practice · Rewards reset at midnight'
 $('#playNow span').textContent=off?'Paused':rank?'Play ranked case':paid?'Play case':'Play for practice'
 $('#playNow').disabled=!!off
 $('#playNow').setAttribute('aria-label',$('#playNow span').textContent+' · '+c.title)
 $('#brief').setAttribute('aria-label','How to play · '+c.title)
 Array.from(strip.children).forEach((b,id)=>{
  b.classList.toggle('checked',!paidCase(p,id))
  b.dataset.times=p.wins[id]+'/4'
  b.setAttribute('aria-pressed',String(selected===id))
  b.setAttribute('aria-label',cases[id].title+' · '+p.wins[id]+' of 4 wins')
 })
 if(direction)arcade.tick?.()
 if(direction&&motionOK()){
  art.animate([{opacity:.35,translate:(Math.sign(direction)*13)+'% 0'},{opacity:1,translate:'0 0'}],{duration:285,easing:'ease-out'})
  $('.story-caption').animate([{opacity:.5,translate:'0 8px'},{opacity:1,translate:'0 0'}],{duration:225})
 }
}
$('#brief').textContent='How to play'
$('#brief').onclick=()=>show('gameHelp',selected)
$('#playNow').onclick=()=>play(selected)
stage.addEventListener('pointerdown',e=>{
 if(e.isPrimary&&e.button===0&&!e.target.closest('button')){
  gesture={x:e.clientX,y:e.clientY,id:e.pointerId}
  stage.setPointerCapture(e.pointerId)
 }
})
stage.addEventListener('pointerup',e=>{
 if(e.pointerId!==gesture?.id)return
 const dx=gesture.x-e.clientX,dy=gesture.y-e.clientY
 gesture=null
 if(Math.abs(dx)>32&&Math.abs(dx)>Math.abs(dy)*1.25)selectCase(selected+Math.sign(dx),dx)
})
stage.addEventListener('lostpointercapture',()=>{gesture=null})
document.addEventListener('keydown',e=>{
 if(document.querySelector('dialog[open]')||!document.body.classList.contains('ready'))return
 if(!mapView.hidden&&e.key==='Escape'){screen(false);return}
 if(lobby.hidden||e.altKey||e.metaKey||e.ctrlKey)return
 const dir=e.key==='ArrowRight'?1:e.key==='ArrowLeft'?-1:0
 if(dir){
  e.preventDefault()
  selectCase(selected+dir,dir)
  if(strip.contains(document.activeElement))strip.children[selected].focus({preventScroll:true})
 }
})
function more(){
 return header('More')+'<div class="stack">'+
 entry(icon('book'),'All cases','Stories and game guides','data-view="journal"')+
 entry(icon('lens'),'Tutorials','Watch and try','data-view="tutorials"')+
 entry(icon('badge'),'Badges','Your detective collection','data-view="badges"')+
 (connected?entry(icon('friends'),'Inbox & support',account.messages.length+' messages','data-view="inbox"'):'')+
 entry(icon('compass'),'How to play','Guide, sound and motion','data-view="guide"')+'</div>'+fine(mode())
}
function sideWins(){
 if(connected)return account.sideGames||[]
 return state.sideDay===clock().day&&Array.isArray(state.sideGames)?[5,6].filter(id=>state.sideGames.includes(id)):[]
}
const rideReady=()=>connected&&account.ride.eligible&&!account.ride.claimed
function extras(){
 const wins=sideWins(),blocked=[5,6].some(id=>!wins.includes(id)&&paused(id))
 return header('Extra games')+
  feature('badge',wins.length===2?'Harbor Scout earned':wins.length+' / 2 games',wins.length===2?'Your badge is active today.':blocked?'The badge challenge is paused.':'Finish both games today for the Harbor Scout badge.')+
  '<div class="stack">'+cases.slice(5).map((c,k)=>{
   const id=5+k
   return entry(caseIcon(id),esc(c.title),paused(id)?'Paused':id===5&&finale()?'Finale · +'+rate('finale',1000)+' Points':id===6&&rideReady()?'Tram 50 · 100 Points · '+account.ride.seats+' left':arcade.list[c.game][1],'data-case="'+id+'"',wins.includes(id)?'✓':'→')
  }).join('')+'</div>'+linkBack('badges','My badges')+fine('Daily badge resets at midnight in Manila. Extra games do not raise your rank.')
}
function bonus(){
 if(player)return dispatch.bonus()
 const ready=finale(),earned=stamps().includes(clock().monday)
 return header('Bonus')+'<div class="stack">'+
 entry(caseIcon(8),'Weekly task',earned?'Stamp collected':week().size+'/5 different cases · +'+rate('weekly',200)+' Points','data-view="weekly"')+
 entry(caseIcon(5),'The Hidden Bells',ready?'Play for '+rate('finale',1000)+' Points':stamps().length%5+'/5 weekly stamps · '+rate('finale',1000)+' Points',ready?'data-case="5"':'data-view="weekly"')+
 (connected?entry(icon('tram'),'Tram 50',account.ride.claimed?'Ride complete · +100 Points':account.tram+' / 50 finishers · '+(account.ride.seats?'Ride for 100 Points':'Badge only'),'data-view="crew"'):'')+
 (connected?entry(icon('friends'),'Detective duo',account.partner.claimed?'Duo bonus collected':'Two first badges · +250 Points','data-view="partner"'):entry(icon('badge'),'Badges','See your milestones','data-view="badges"'))+
 entry(caseIcon(6),'Extra games',sideWins().length+'/2 today · Harbor Scout badge','data-view="extras"')+'</div>'+
 fine(connected?'Local demo · No real payouts.':'Practice Points stay on this device.')
}
function badges(){
 const total=account?.total??Object.keys(solves()).reduce((n,d)=>n+getDay(d).length,0)
 const goals=[['lens','First clue','Solve your first case',total,1],['book','Case closer','Solve 5 cases in one week',stamps().length?5:week().size,5],['cup','Night shift','Solve 10 cases in total',total,10],['badge','Inspector','Finish a ticket finale',finals().length,1]]
 goals.push(['compass','Harbor Scout','Win both extras today',sideWins().length,2])
 if(connected)goals.push(['tram','Conductor','Get a stamp with 50 finishers',account.tram>=50&&stamps().includes(clock().monday)?1:0,1])
 return header('Badges')+'<div class="stack medals">'+goals.map(([id,title,text,n,max])=>stat(icon(id),title,text,n>=max?'<span class="earnedMark">✓ Earned</span>':n+'/'+max)).join('')+'</div>'+linkBack('bonus','Bonus')
}

function draw(){
 const p=progression(),next=nextGame(p)
 visibleDay=clock().day
 $('#count').textContent=winCount(p)+' / 20 wins today'
 paintPlayer()
 paintHome()
 const pending=finale()
 all('.pin').forEach((el,k)=>{
  const at=nextGame(p,k)
  const complete=at===-1, active=at===next&&!complete
  el.classList.toggle('active',active)
  el.classList.toggle('complete',complete)
  el.setAttribute('aria-label',stops[k]+' · '+(complete?'Complete, replay':cases[at].title))
  el.querySelector('.landmark').innerHTML=complete?path('M6 17L13 24 26 8'):active?star:marker(k)
 })
 const nextBtn=$('#next')
 if(pending||next!==-1){
  const id=pending?5:next,c=cases[id]
  $('#nextlabel').textContent=pending?'Return ticket · Finale':'Next case'
  $('#nextname').textContent=c.title
  $('#nextplace').textContent=stops[c.loc]
  nextBtn.onclick=()=>show('case',id)
 }else{
  $('#nextlabel').textContent='Today’s route complete'
  $('#nextname').textContent='All aboard'
  $('#nextplace').textContent='Open your weekly ticket'
  nextBtn.onclick=()=>show('weekly')
 }
 $('.rail [data-view="bonus"]').classList.toggle('available',!!pending||account?.dispatch?.tickets>=100)
}
const closeBtn='<button class="dismiss glass" aria-label="Close" data-close>×</button>'
const trail=[]
function previous(){
 const dest=trail.pop()
 if(dest)show(dest.key,dest.id,true)
 else close()
}
const header=title=>`<div class="sheethead">${trail.length?'<button class="sheet-prev glass" data-prev aria-label="Back">‹</button>':''}<h2 id="heading">${title}</h2>${closeBtn}</div>`
const entry=(symbol,title,desc,attr,end='→')=>`<button class="choice" ${attr}>${symbol}<span><b>${title}</b><small>${desc}</small></span><em>${end}</em></button>`
const stat=(symbol,title,desc,extra='')=>`<div class="stat">${symbol}<span><b>${title}</b><small>${desc}</small></span><em>${extra}</em></div>`
const feature=(id,big,caption)=>`<div class="feature">${icon(id)}<b>${big}</b><small>${caption}</small></div>`
const fine=t=>`<p class="fine">${t}</p>`
const primary=(label,attr)=>`<button class="primary" ${attr}>${label} ${nextArrow}</button>`
const bill=id=>`<img src="assets/${id}.webp" alt="">`
function journal(){
 const progress=progression()
 return header('Case book')+'<div class="stack files">'+cases.slice(0,5).map((c,i)=>entry(caseIcon(i),esc(c.title),c.action,'data-case="'+i+'"',progress.wins[i]+'/4')).join('')+
 entry(caseIcon(6),'Extra games','Bells and boats','data-view="extras"')+'</div>'
}
function story(i){
 const c=cases[i],p=progression(),again=!paidCase(p,i),final=i===5&&finale()
 const tag=final?'Ticket finale':i===6&&rideReady()?'Tram 50 · 100 Points · '+account.ride.seats+' left':canRank(p,i)?'Ranked · '+stops[c.loc]:again?'Practice · '+stops[c.loc]:'Case 0'+(i+1)+' · '+stops[c.loc]
 return `<div class="story"><img src="assets/${c.image}.webp" alt="">
 <div class="bar"><button class="glass" data-prev>← ${trail.length?'Back':lobby.hidden?'Map':'Home'}</button><button class="glass" data-view="journal">${icon('book')} Cases</button></div>
 <section><div class="eyebrow">${tag}</div><h2 id="heading">${esc(c.title)}</h2>
 <p class="sub">${esc(c.text)}</p><button class="learn-link" data-view="gameHelp" data-num="${i}">How to play →</button>
 <button class="primary" data-start="${i}" ${paused(i)?'disabled':''}>${caseIcon(i)} ${paused(i)?'Paused':c.action}</button></section></div>`
}
function weekly(){
 const n=week().size,stamped=stamps().includes(clock().monday),last=finale(),num=last?5:stamps().length%5
 const missing=cases.findIndex((c,i)=>i<5&&!paused(i)&&!week().has(i))
 return header('Weekly task')+feature('item ticket',last?'Finale unlocked':stamped?'Stamp earned':n+' / 5 cases',last?'Solve '+esc(cases[5].title)+' for '+rate('finale',1000)+' Points.':stamped?'Weekly Points saved.':'Solve 5 different cases this week for '+rate('weekly',200)+' Points.')+
 `<div class="stamp-label">Weekly stamps · ${num} / 5</div><div class="meter" aria-label="${num} stamps out of five">${Array.from({length:5},(_,i)=>`<span class="${i<num?'yes':''}">${i<num?'✓':i+1}</span>`).join('')}</div>
 <p class="sub">Earn one stamp a week. Save 5 to play for ${rate("finale",1000)} Points. Stamps never expire.</p>`+
 (last?primary('Play the finale','data-case="5"'):stamped?primary('Open wallet','data-view="wallet"'):missing>=0?primary('Play '+shortNames[missing],'data-start="'+missing+'"'):fine('The remaining cases are paused.'))+
 fine(connected?'Resets Monday in Manila. Game Points.':'Resets Monday in Manila. Practice only.')
}

let account=null,token='',busy=false,updateTimer,ref='',saving=null,refreshing=false
const esc=t=>String(t??'').replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';')
const namePlate=()=>account?.name||state.name||'Guest Detective'
const username=()=>account?.username||state.username||'local_guest'
const initials=()=>Array.from(namePlate().trim().split(/\s+/u).slice(0,2),s=>Array.from(s)[0]).join('').toUpperCase()
const cash=()=>amount(traceCash())
const rate=(k,fallback)=>amount(+(account?.settings[k]||fallback))
function notify(msg){
 const el=panel.open?($('#panelnotice')||page.appendChild(Object.assign(document.createElement('p'),{id:'panelnotice',role:'status'}))):$('#update')
 el.textContent=msg;el.hidden=false;clearTimeout(updateTimer);updateTimer=setTimeout(()=>{el.hidden=true},4000)
}
async function api(action,fields={}){
 const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),8500)
 try{
  const start=player&&!token?{invite:params.get('invite')||'',launch:window.Telegram?.WebApp?.initData||new URLSearchParams(location.hash.slice(1)).get('tgWebAppData')||''}:{}
  const r=await fetch(player?'player.php':'demo.php',{method:'POST',headers:{'Content-Type':'application/json',[player?'X-Tracearn-Player':'X-Tracearn-Demo']:'1'},body:JSON.stringify({action,slot:localDemo?slot:undefined,token,...start,...fields}),signal:controller.signal})
  const data=await r.json()
  if(!r.ok||data.error)throw Error(data.error||'Unable to load player.')
  token=data.token;account=data.state;express.sync()
  for(const c of account.cases){if(cases[c.id]){cases[c.id].title=c.title;cases[c.id].text=c.hint}}
  draw()
  return data
 }finally{clearTimeout(timer)}
}
async function refresh(){
 if(!connected||!account||busy||saving||refreshing||$('.ta[open]')||document.hidden)return
 refreshing=true
 try{
  const last=account.express.start
  await api('state')
  if(panel.open&&last!==account.express.start&&['nxGame','nxReel','nxPrizes','nxStandings','express'].includes(view))show('express')
  else if(panel.open&&['wallet','profile','weekly','league','journal','bonus','badges','crew','more','extras','daily','leaders','express','monthly','nxStandings','partner'].includes(view))show(view,chosen)
 }
 catch{notify('Unable to refresh. Check your connection.')}
 finally{refreshing=false}
}
function portrait(){
 const src=account?.avatar
 return /^\/[a-zA-Z0-9_\/-]*uploads\/avatars\/admin_tracearn_\w+\.(?:webp|png|gif|jpg)$/.test(src)?'<img alt="" src="'+esc(src)+'">':esc(initials())
}
function paintPlayer(){
 $('#name').textContent=namePlate()
 $('#username').textContent='@'+username()
 $('#avatar').innerHTML=portrait()
 $('.pilot').setAttribute('aria-label','Profile · '+namePlate()+' @'+username())
 $('.pilot').classList.toggle('mail',!!account?.messages.length&&state.lastRead!==account.messages[0].created_at)
 $('.pocket').setAttribute('aria-label','Wallet · '+amount(points())+' Points · '+cash()+' Trace Cash')
}
const mode=()=>player?(account.telegram?'Telegram':'This browser')+' · #'+account.id:connected?'Local demo · #'+account.id:temporary?'Session only':'Device practice'
const linkBack=(key,label)=>trail[trail.length-1]?.key===key?'':'<button class="goBack" data-view="'+key+'">'+label+' →</button>'
const pager=(key,n,next)=>'<div class="pages"><button '+(n?'data-view="'+key+'" data-num="'+(n-1)+'"':'disabled')+'>← Previous</button><span>'+(n+1)+'</span><button '+(next?'data-view="'+key+'" data-num="'+(n+1)+'"':'disabled')+'>Next →</button></div>'
const titleBar=()=>'<div class="identity"><span class="seal">'+portrait()+'</span><span><b>'+esc(namePlate())+'</b><small>@'+esc(username())+'</small></span><button class="glass edit" data-view="edit">Edit</button></div>'
function profile(){
 return header('Profile')+titleBar()+
 '<div class="triple"><span><b>'+progression().level+'</b>Level</span><span><b>'+stamps().length+'</b>Stamps</span><span><b>'+finals().length+'</b>Finales</span></div>'+
 '<div class="stack personal">'+entry(icon('wallet'),'Wallet','Points and Trace Cash','data-view="wallet"')+
 (connected?entry(icon('book'),'Inbox & support',account.messages.length+' messages','data-view="inbox"'):'')+
 entry(icon('compass'),'Field guide','Sound and motion','data-view="guide"')+'</div>'+
 fine(mode()+(connected?' · '+esc(account.status):''))+
 (player&&!account.telegram?'<a class="goBack" href="?practice=1">Open device practice ↗</a>':'')+
 (!connected&&['127.0.0.1','localhost'].includes(location.hostname)?'<a class="goBack" href="?demo=1">Open local demo ↗</a>':'')
}
function edit(){
 return header('Edit profile')+'<form class="details" data-edit="profile"><label>Display name<input name="name" required maxlength="32" value="'+esc(namePlate())+'"></label><label>Username<input name="username" required maxlength="20" pattern="[a-zA-Z][a-zA-Z0-9_]{2,19}" value="'+esc(username())+'"></label>'+fine('Use 3–20 letters, numbers or underscores. Start with a letter.')+primary('Save profile','type="submit"')+'</form>'+linkBack('profile','Profile')
}
function wallet(){
 const order=account?.orders[0]
 return header('Wallet')+'<div class="vault"><div>'+bill('points')+'<b>'+amount(points())+'</b><small>Points</small></div><div>'+bill('cash')+'<b>'+cash()+'</b><small>Trace Cash</small></div></div>'+
 '<div class="stack personal">'+entry(icon('book'),'Activity','Credits and debits','data-view="history"')+
 entry(caseIcon(8),'Return ticket',stamps().length+' stamps collected','data-view="weekly"')+
 (connected?entry(icon('wallet'),player&&account.passes.n&&!account.orders.some(o=>o.status==='pending')?'My souvenir pass':player?'Prize desk':'Demo redemption',order?'Last request · '+esc(order.status):rate('ticket_size',200)+ (player?' Points · Ticket review':' Points per test'),player&&account.passes.n&&!account.orders.some(o=>o.status==='pending')?'data-view="pass"':'data-view="redeem"'):'')+
 '</div>'+fine(mode()+' · No real payout or transfers.')+linkBack('profile','Profile')
}
function ledgerLine(e){
 const labels={ticket_vault:'Ticket vault',bonus_task:'Sponsor task',sponsor_video:'Sponsor video',case_win:'Case wins',lantern:'Lantern bonus',weekly_stamp:'Weekly stamp',admin_adjust:'Adjustment',admin_topup:player?'Adjustment':'Demo balance',demo_hold:player?'Prize desk':'Demo request',demo_return:'Returned',finale:'Finale',night_express:'Night Express',demo_preview:'Preview bonus',tram_ride:'Tram 50 ride'}
 return stat(bill(e.unit==='Points'?'points':'cash'),esc(e.event_type==='partner_badge'?'Detective duo':labels[e.event_type]||e.event_type),esc(e.created_at)+' · '+esc(e.unit),(e.amount>0?'+':'')+amount(+e.amount))
}
let historyRows=[]
function history(n=0){
 const rows=connected?(n===0?account.history:historyRows):practiceLedger().slice(4*n,4*n+5)
 return header('Activity')+(rows.length?'<div class="stack">'+rows.slice(0,4).map(ledgerLine).join('')+'</div>':feature('book','No entries','Win your first daily case to earn Points and Cash.'))+
 (rows.length>4||n?pager('history',n,rows.length>4):'')+linkBack('wallet','Wallet')
}
function redeem(){
 const size=+account.settings.ticket_size,order=account.orders[0],pending=order?.status==='pending'
 ref=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('')
 return header(player?'Prize desk':'Demo redemption')+feature('wallet',amount(size)+' Points','Available · '+amount(points())+' Points')+
 fine(player?'Request a souvenir pass. Points are held for review and returned if declined. No real payout.':'Local simulation only. Points are held during review and returned if declined. No cash is sent.')+
 (order?'<p class="note">Request #'+order.id+' · '+esc(order.status)+' · '+amount(order.amount)+' Points<br>'+esc(order.note)+'</p>':'')+
 primary(pending?'Awaiting review':!+account.settings.tickets?'Requests paused':points()<size?'Need '+amount(size-points())+' more':player?'Request pass':'Submit demo request',pending||!+account.settings.tickets||points()<size?'disabled':'data-request')+linkBack('wallet','Wallet')
}
function inbox(n){
 const a=account.messages,m=a[n]
 if(a.length){state.lastRead=a[0].created_at;save();paintPlayer()}
 return header('Inbox')+(m?'<article class="note"><b>'+esc(m.title)+'</b><p>'+esc(m.body)+'</p><small>'+esc(m.created_at)+'</small></article>'+pager('inbox',n,n+1<a.length):feature('book','All clear','New district notices will appear here.'))+primary('Player support','data-view="support"')+linkBack('profile','Profile')
}
function support(){
 const ticket=account.support
 return header('Support')+(ticket&&!ticket.reply?'<div class="note"><b>Awaiting reply</b><p>'+esc(ticket.message)+'</p></div>':!+account.settings.support?fine('Support is closed.'):'<form class="details" data-edit="support"><label>How can we help?<textarea name="message" maxlength="160" required rows="3"></textarea></label>'+fine('Leave out passwords and payment details.')+primary('Send local ticket','type="submit"')+'</form>')+linkBack('inbox','Inbox')
}
async function submit(action,data,key){
 if(busy)return
 busy=true
 try{
  if(connected)await api(action,data)
  else if(action==='join'){
   if(progression().level<60)throw Error('Reach Level 60 first.')
   state.joined=true;save();draw()
  }else if(action==='lantern'){
   const p=progression()
   if(data.day!==clock().day||data.slotNo!==p.claimed+1||data.slotNo>lit(p))throw Error('Check your daily goals again.')
   state.claims??={};state.claims[data.day]=data.slotNo;save();draw()
  }else if(action==='profile'){
   if(!data.name.trim()||/[<>]/.test(data.name))throw Error('Enter a name using plain text.')
   state.name=data.name.trim();state.username=data.username.toLowerCase();save();draw()
  }
  show(key)
 }catch(err){notify(err.message)}finally{busy=false}
}
page.addEventListener('submit',e=>{
 e.preventDefault()
 const action=e.target.dataset.edit
 if(action)submit(action,Object.fromEntries(new FormData(e.target)),action)
})
async function navigate(btn){
 const key=btn.dataset.view,n=Number(btn.dataset.num||0)
 if(key==='history'&&connected&&n){
  try{historyRows=(await api('history',{offset:n*4})).rows}catch(e){notify(e.message);return}
 }
 show(key,n)
}
function partner(){
 const p=account.partner,own=Math.min(12,progression().level),next=nextGame(progression())
 return header('Detective duo')+
 '<div class="nx-ticket"><small>OPTIONAL · ONCE PER INVITER</small><strong>250 Points</strong><span>Earn a first badge together</span></div>'+
 '<div class="stack nx-list">'+stat(caseIcon(0),'You','Rewarded wins',own+'/12')+
 stat(icon('friends'),'Your invited detective',p.invited?'Best of '+p.invited+' active invites':'No active invites',p.best+'/12')+'</div>'+
 (p.claimed?fine('Collected · View the receipt in Wallet → Activity.'):own===12&&p.best===12?primary('Collect 250 Points','data-duo'):own<12&&next>=0?primary('Play next case','data-start="'+next+'"'):fine('Your partner needs '+(12-p.best)+' more wins.'))+
 (player?dispatch.invite():fine('Test using Demo players → Invited by. Both need 12 wins. Invitations never affect withdrawals or rankings.'))
}
function crew(){
 const n=account.tram,earned=n>=50&&stamps().includes(clock().monday)
 return header('Tram 50')+feature(earned?'badge':'tram',earned?'Conductor':amount(n)+' / 50',earned?'Your conductor badge is active this week.':n>=50?'Earn this week’s stamp to unlock your badge.':'Weekly finishers · District 01')+
 '<div class="seats" aria-hidden="true">'+Array.from({length:50},(_,i)=>'<i class="'+(i<n?'litSeat':'')+'"></i>').join('')+'</div>'+
 fine('At 50 finishers, stamp holders can win River Run for 100 Points. First 50 rides, one per player. Resets Monday in Manila.')+
 (account.ride.claimed?fine('Ride complete · 100 Points added to your wallet.'):!stamps().includes(clock().monday)?primary('Earn a weekly stamp','data-view="weekly"'):account.ride.eligible?primary('Play River Run · '+account.ride.seats+' left','data-start="6" '+(paused(6)?'disabled':'')):fine(account.ride.seats?'Waiting for the district.':'All ride rewards collected.'))+
 fine('Crew · '+account.crew.qualified+' of '+account.crew.invited+' invited players solved a case. Invites are optional.')
}
function leaders(n){
 const a=account.leaders
 return header('Local standings')+'<div class="stack">'+(a.length?a.slice(n*4,n*4+4).map(u=>stat(icon('cup'),'@'+esc(u.username),'Rank '+(1+a.filter(v=>+v.score>+u.score).length),amount(+u.score))).join(''):fine('Join at Level 60 and win a case to appear here.'))+'</div>'+pager('leaders',n,n*4+4<a.length)+linkBack('rules','Scoring rules')
}

function daily(){
 const p=progression(),total=winCount(p),n=lit(p),slot=p.claimed+1,ready=slot<=n
 const next=nextGame(p)
 return header('Daily goals')+
 '<div class="goal-banner"><b>Lantern Trail</b><span>'+total+' / 20 wins today</span></div>'+
 '<div class="lanterns">'+[1,2,3,4].map(k=>'<div class="'+(n>=k?'lit ':'')+(p.claimed>=k?'collected':'')+'">'+caseIcon(2)+'<b>'+k*5+' wins</b><small>'+(p.claimed>=k?'✓ Saved':k<=n?'Ready':'+25 pts')+'</small></div>').join('')+'</div>'+
 '<p class="sub">Every 5 rewarded wins light a lantern. Claim 25 extra Points for each one before midnight in Manila.</p>'+
 (ready?primary('Claim 25 Points','data-lantern="'+slot+'" data-day="'+clock().day+'"'):next>=0?primary('Play next case','data-start="'+next+'"'):primary('View wallet','data-view="wallet"'))+
 fine('4 rewarded wins per case each day. '+p.claimed*25+' bonus Points collected today.')
}
function league(){return progression().joined?express.hub():talents()}
function monthly(){
 if(!progression().joined)return talents()
 return talents(true)
}
function talents(month=false){
 const p=progression(),left=Math.max(0,p.goal-p.level),next=nextGame(p)
 const label=p.joined?'Monthly rankings':left?'Unlock rankings':'You’re eligible'
 const bar='<div class="level-card">'+icon('cup')+'<div><strong>Level '+amount(p.level)+'</strong><small>'+amount(p.xp)+' XP'+(left?' / '+amount(p.goal*p.perWin.xp)+' XP':'')+'</small></div></div>'
 if(p.joined&&month){
  const rankCase=[0,1,2,3,4].find(i=>!p.ranked.includes(i)&&!paused(i))
  return header(label)+bar+'<div class="triple"><span><b>'+p.score+'</b>This month</span><span><b>'+p.ranked.length+'/5</b>Today</span><span><b>'+winCount(p)+'/20</b>Wins today</span></div>'+
  '<p class="sub">Each different case you win today adds 1 to your rank score. Repeat wins can still earn XP.</p>'+
  (rankCase!=null?primary('Play '+shortNames[rankCase]+' · +1 rank','data-start="'+rankCase+'"'):fine(p.ranked.length===5?'All five scored. Play again tomorrow.':'Remaining ranked cases are paused.'))+
  (connected?entry(icon('cup'),'Standings','Monthly top 30','data-view="leaders"'):fine('Practice mode · Only your score is saved.'))+
  linkBack('rules','Scoring rules')
 }
 return header(p.joined?'My badges':label)+express.badges(p)+
 '<div class="nx-row"><b>Lv '+p.level+' · '+p.xp+' XP</b><span>'+winCount(p)+' / 20 today</span></div>'+
 '<p class="sub">Earn a badge every 12 wins. All five unlock rankings at Level 60. Each case counts four times a day. Keep your progress across days.</p>'+
 (left?(next>=0?primary('Play next case','data-start="'+next+'"'):primary('Check daily goals','data-view="daily"')):p.joined?primary('Go to rankings','data-view="league"'):primary('Join rankings','data-join'))+
 '<button class="nx-quiet" data-view="express">Night Express · '+(connected?'Top 10 every 3 hours':'Try a practice round')+' →</button>'
}
function rules(){
 return header('Ranking rules')+'<div class="stack">'+stat(icon('badge'),'Reach Level 60','Earn 300 XP. Tap Join rankings once.')+stat(icon('book'),'5 scores per day','After joining, win each daily case once for 1 rank score per case.')+stat(icon('cup'),'Monthly standings','Highest score leads. Ties share a place. Scores reset on the first in Manila.')+'</div>'+primary('My progress','data-view="league"')+fine('Bonus games, ads and invitations do not add rank scores. No cash prizes.')
}
function guide(){
 const pref=(title,key,active)=>`<button class="option" data-toggle="${key}" aria-pressed="${active}"><b>${title}</b><em>${active?'On':'Off'}</em></button>`
 return header('Field guide')+
 '<p class="sub">Win a daily case for 5 XP, 25 Points and 5 Trace Cash. Each win adds 1 level. Join rankings at Level 60.</p><div class="stack">'+
 entry(icon('book'),'Tutorials','Watch and try each activity','data-view="tutorials"')+
 entry(icon('wallet'),'Wallet','View Points and Trace Cash','data-view="wallet"')+
 pref('Sound effects','sound',state.sound!==false)+pref('Reduce motion','still',!!state.still)+'</div>'+
 fine(temporary?'Device storage unavailable. Progress lasts until you close this page.':player?'Progress saved to your profile.':connected?'Local demo · Progress stays on this server.':'Local practice · Saved on this device. The system motion setting also applies.')
}
let lessonPlayer=null,language=window.WaizTutor?.lang()==='fil'?'fil':'en'
const lessons=(window.TraceLessons||[]).filter(x=>player||x.id!=='dispatch')
const lessonIcons=[()=>caseIcon(0),()=>caseIcon(2),()=>caseIcon(8),()=>icon('cup'),()=>icon('wallet'),()=>caseIcon(1)]
function tutorials(){
 return header('Tutorials')+'<div class="stack tutorial-index">'+lessons.map((film,i)=>
 entry(lessonIcons[i](),film.title[language],film.sub[language],'data-view="lesson" data-num="'+i+'"','▶')).join('')+
 '</div><div class="lesson-foot"><button data-language>'+ (language==='en'?'Filipino':'English')+'</button><button data-view="journal">Game guides →</button></div>'
}
function lesson(i){
 const film=lessons[i]
 const actions=[['Try Rails','data-start="0"'],['Open daily goals','data-view="daily"'],['Open weekly task','data-view="weekly"'],['See my progress','data-view="league"'],['Open wallet','data-view="wallet"'],['Play Depot Dispatch','data-view="dispatch"']]
 const labels=['Laruin ang Rails','Daily goals','Weekly task','Rankings','Wallet','Laruin ang Dispatch']
 const video=motionOK()&&window.WaizTutor?.has('tracearn')
 const body=video?'<div id="lesson-frame" class="wtu-th-tr"></div>':'<ol class="film-steps">'+film.scenes.map(s=>'<li>'+s.cap[language]+'</li>').join('')+'</ol>'
 return header(film.title[language])+'<div class="lesson-grid">'+body+'<div>'+
 (video?'<div id="lesson-caption" aria-live="polite"></div>':'')+
 primary(language==='fil'?labels[i]:actions[i][0],actions[i][1])+
 '<div class="lesson-foot"><button data-language>'+(language==='en'?'Filipino':'English')+'</button><button data-view="tutorials">All lessons</button></div></div></div>'
}
function mountLesson(i){
 const box=$('#lesson-frame')
 if(!box)return
 const film=lessons[i]
 lessonPlayer=WaizTutor.single('tracearn',film.id,language)
 box.append(lessonPlayer.root)
 const showStep=k=>{if(film.scenes[k])$('#lesson-caption').textContent=(k+1)+' / '+film.scenes.length+'  ·  '+film.scenes[k].cap[language]}
 lessonPlayer.onScene=showStep
 showStep(0);lessonPlayer.ready();lessonPlayer.play()
}
function stopLesson(){if(lessonPlayer){lessonPlayer.destroy();lessonPlayer=null}}
const how=[
 ['Tap a track to turn it a quarter turn.','Join the light on the left to the star on the right.'],
 ['Drag a parcel onto the dock with the same symbol.','Deliver all three parcels to finish.'],
 ['Watch which lanterns glow. Tap them in that order.','Repeat two patterns. Use replay if you miss one.'],
 ['Move the claw above the gold ring with the arrows.','Press down to grab it. Lift all marked items.'],
 ['Watch the needle and wait for the gold arc.','Tap the keyhole on gold. Open all three locks.'],
 ['Look for bright glints in the fog.','Wipe or tap each one to uncover three bells.'],
 ['Tap a glowing lantern to steer toward it.','Guide the boat through all three lights.']
]
function gameHelp(i){
 const p=progression()
 return header(esc(cases[i].title))+'<div class="help-demo ex'+i+'" aria-hidden="true"><div class="demo-action">'+
 ['<i></i><i></i><i></i>','<i>◆</i><b>◆</b>','<i>1</i><i>2</i><i>3</i>','<i>↓</i><b>◉</b>','<i></i>','<i>✦</i><i>✦</i><i>✦</i>','<i>➤</i><b>✦</b>'][i]+
 '</div></div><ol class="film-steps">'+how[i].map(s=>'<li>'+s+'</li>').join('')+'</ol>'+
 primary(paused(i)?'Paused':cases[i].action,'data-start="'+i+'" '+(paused(i)?'disabled':''))+
 fine(i<5?(p.wins[i]+' / 4 rewarded wins today'+(paidCase(p,i)?' · +5 XP, +25 Points, +5 Cash':canRank(p,i)?' · +1 rank score':' · Practice only')):i===5&&finale()?'Finale · +'+rate('finale',1000)+' Points':i===6&&rideReady()?'Tram 50 · 100 Points for the first 50 stamp holders to finish.':'Bonus game · Play for a badge')
}

const dispatch=window.TraceDispatch({account:()=>account,header,icon,caseIcon,entry,primary,fine,esc,run:api,show,notify,view:()=>panel.open?view:'',tick:()=>arcade.tick?.(),sideWins})
const express=window.TraceExpress({header,icon,caseIcon,entry,primary,fine,esc,amount,progression,account:()=>account,
 run:api,show,view:()=>panel.open?view:'',refresh,tick:()=>arcade.tick?.()})
const views={
 ...(player?dispatch.views:{}),...express.views,monthly,talents,partner,
 more,bonus,badges,journal,case:story,weekly,wallet,guide,league,profile,edit,history,redeem,inbox,support,leaders,crew,
 extras,
 daily,rules,tutorials,lesson,gameHelp
}
function show(key,id=0,returning=false){
 if(!views[key])return
 if(!panel.open)trail.length=0
 else if(!returning&&view&&key!==view&&!['nxGame','nxReel','nxFinish'].includes(view)){
  const index=trail.findIndex(item=>item.key===key)
  if(index>=0)trail.length=index
  else trail.push({key:view,id:chosen})
 }
 stopLesson()
 view=key;chosen=id
 panel.className=key==='case'?'case':(['express','league','talents','partner','dispatch','sponsors','ticket','pass'].includes(key)||key.startsWith('nx'))?'nx':''
 page.innerHTML=views[key](id)
 if(!panel.open)panel.showModal()
 else if(!document.documentElement.classList.contains('still')&&!matchMedia('(prefers-reduced-motion:reduce)').matches)page.animate([{opacity:.58,transform:'translateY(4px)'},{opacity:1,transform:'none'}],{duration:190})
 if(key==='lesson')mountLesson(id)
 const target=page.querySelector('button')
 target?.focus({preventScroll:true})
 panel.scrollTop=0
 backButton()
}
function close(){
 stopLesson();panel.close();view='';backButton()
}
function resultNote(i,result,previous,receipt={}){
 const note=$('.ta[open] .ta-summary')
 if(!note)return
 const p=progression(),parts=[]
 if(receipt.paid)parts.push('Level '+p.level+' · +5 XP\n+25 Points · +5 Trace Cash')
 if(receipt.ranked)parts.push('+1 rank score')
 if(result==='Tram ride complete')parts.push('Tram 50 · +100 Points')
 if(result==='Stamp earned'||result==='Finale solved'){
  const award=account?.history.find(row=>row.event_type===(result==='Stamp earned'?'weekly_stamp':'finale'))
  const n=connected?award?.amount:result==='Stamp earned'?200:1000
  parts.push((result==='Stamp earned'?'Weekly task':'Finale')+(n?' · +'+amount(+n)+' Points':''))
 }else if(i>=5){
  parts.push(sideWins().length===2?(previous?'Harbor Scout already earned':'Harbor Scout badge earned'):'1 / 2 extra games today')
 }else if(!receipt.paid&&!receipt.ranked){
  parts.push('Practice · Daily rewards collected for this case')
 }
 if(receipt.paid&&p.level===60)parts.push('Rankings unlocked!')
 else if(receipt.paid&&p.level<60&&p.level%12===0)parts.push('Detective badge '+p.level/12+' of 5 earned')
 else if(receipt.paid&&winCount(p)%5===0)parts.push('Lantern ready · Open Daily goals')
 else if(receipt.paid)parts.push(winCount(p)+' / 20 wins today · '+(5-winCount(p)%5)+' to next lantern')
 note.textContent=parts.join('\n')
 const follow=$('.ta[open] [data-follow]'),next=nextGame(p)
 if(i<5&&next>=0&&!winMilestone(p,receipt)&&follow){
  follow.textContent='Play '+shortNames[next]+' →'
  follow.hidden=false
  $('.ta[open] .ta-done [data-exit]').textContent='Home'
 }
}
function winMilestone(p,receipt){
 return receipt?.paid&&(p.level===60||lit(p)>p.claimed&&winCount(p)%5===0)
}
function afterWin(i,receipt,follow){
 if(follow&&receipt){
  const next=nextGame(progression())
  if(next>=0){play(next);return}
 }
 if(receipt?.paid&&progression().level===60)show('league')
 else if(receipt?.paid&&lit(progression())>progression().claimed&&winCount(progression())%5===0)show('daily')
 else if(receipt?.label==='Finale solved')show('wallet')
 else if(i>=5)show('extras')
}
async function play(i){
 if(busy||saving){notify('Saving progress…');return}
 if(i<5)selectCase(i)
 const previous=sideWins().length===2,fromDetails=panel.open
 const round=progression().wins[i]||0
 const leave=()=>{if(fromDetails)show('case',i);else backButton()}
 if(connected){
  busy=true
  try{
   const attempt=await api('begin',{case:i})
   let result
   close()
   arcade.open(cases[i].game,async follow=>{
    const res=await result
    afterWin(i,res,follow)
   },'Case solved',leave,moves=>{
     result=saving=api('finish',{ref:attempt.ref,moves:player?moves:undefined}).then(data=>{
      const box=$('.ta[open] .ta-done b')
      if(box){box.textContent=data.label;resultNote(i,data.label,previous,data)}
      return data
     }).catch(()=>{const box=$('.ta[open] .ta-done b');if(box)box.textContent='Could not confirm';notify('Refresh to check your score.');return null})
     saving.then(()=>{saving=null})
     return 'Saving…'
   },cases[i].title,attempt.variant??round)
   backButton()
  }catch(err){notify(err.message)}finally{busy=false}
  return
 }
 const current=clock(),bonus=i===5?finale():0
 close()
 let receipt={}
 arcade.open(cases[i].game,follow=>{draw();afterWin(i,receipt,follow)},'Case solved',leave,()=>{
  if(clock().day!==current.day){draw();return 'New day · Play again'}
  if(i>=5){
   state.sideGames=[...new Set([...sideWins(),i])]
   state.sideDay=clock().day
   if(bonus&&!state.finals.includes(bonus))state.finals.push(bonus)
   receipt.label=bonus?'Finale solved':'Practice complete'
  }else{
   receipt=practiceRound(i,current.day)
   receipt.label=receipt.paid?'Case solved':receipt.ranked?'Ranked win':'Practice complete'
   state.solved[current.day]=[...new Set([...getDay(current.day),i])]
   if(week().size===5&&!state.stamps.includes(current.monday)){
    state.stamps.push(current.monday);receipt.label='Stamp earned'
   }
  }
  save();draw();resultNote(i,receipt.label,previous,receipt)
  return receipt.label
 },cases[i].title,round)
 backButton()
}
function backButton(){
 try{telegram?.BackButton?.[(document.querySelector('dialog[open]')||!mapView.hidden)?'show':'hide']()}catch{}
}
function attach(){
 const tg=window.Telegram?.WebApp
 if(!tg||tg===telegram)return
 telegram=tg
 const insets=()=>{
  for(const k of ['top','bottom']){
   const v=Math.max(0,+tg.safeAreaInset?.[k]||0)+Math.max(0,+tg.contentSafeAreaInset?.[k]||0)
   document.documentElement.style.setProperty('--tg-'+k,Math.min(v,130)+'px')
  }
 }
 try{tg.ready();tg.expand();insets();tg.onEvent('safeAreaChanged',insets);tg.onEvent('contentSafeAreaChanged',insets)
 tg.BackButton?.onClick(()=>{if($('.ta[open]'))$('.ta-toolbar [data-exit]')?.click();else if(panel.open)previous();else if(!mapView.hidden)screen(false)})}catch{}
}
attach()
document.addEventListener('district-telegram',attach)
panel.addEventListener('close',()=>{if(!panel.open)stopLesson();backButton()})
panel.addEventListener('click',e=>{
 if(e.target===panel){const b=panel.getBoundingClientRect();if(e.clientX<b.left||e.clientX>b.right||e.clientY<b.top||e.clientY>b.bottom)close()}
})
document.addEventListener('click',e=>{
 const btn=e.target.closest('button')
 if(!btn||btn.closest('.ta'))return
 const d=btn.dataset
 if(btn.closest('#lobby')&&!('pick' in d||'shift' in d))arcade.tick?.()
 if(d.screen)screen(d.screen==='map')
 if(d.shift)selectCase(selected+Number(d.shift),Number(d.shift))
 if('pick' in d)selectCase(+d.pick,+d.pick-selected)
 if('prev' in d)previous()
 if('close' in d)close()
 if('language' in d){language=language==='en'?'fil':'en';show(view,chosen)}
 if(d.view)navigate(btn)
 if(player&&('seal' in d||'sponsor' in d||'invite' in d||'chest' in d))dispatch.act(btn).catch(err=>notify(err.message))
 if(d.nx)express.act(btn).catch(async err=>{await refresh();notify(err.message)})
 if('join' in d)submit('join',{},'league')
 if('duo' in d)submit('partner',{},'partner')
 if(d.lantern)submit('lantern',{slotNo:+d.lantern,day:d.day},'daily')
 if('request' in d)submit('redeem',{ref,amount:+account.settings.ticket_size},'redeem')
 if(d.case)show('case',+d.case)
 if(d.start)play(+d.start)
 if(d.stop){
  const k=+d.stop,group=cases.slice(0,5).map((_,i)=>i).filter(i=>cases[i].loc===k)
  const next=nextGame(progression(),k);show('case',next>=0?next:group[0])
 }
 if(d.toggle){
  state[d.toggle]=btn.getAttribute('aria-pressed')!=='true'
  save();applyOptions()
  btn.setAttribute('aria-pressed',String(state[d.toggle]))
  btn.querySelector('em').textContent=state[d.toggle]?'On':'Off'
 }
})
function updateDay(){
 if(clock().day!==visibleDay){draw();if(panel.open&&view)show(view,chosen)}
}
if(connected){setInterval(()=>{if(!panel.open)refresh()},45000);window.addEventListener('focus',refresh)}
else setInterval(updateDay,30000)
document.addEventListener('visibilitychange',()=>{
 document.body.classList.toggle('sleep',document.hidden)
 if(!document.hidden)connected?refresh():updateDay()
})
window.addEventListener('storage',e=>{if(!connected&&e.key===key){restore();applyOptions();draw();if(panel.open&&view)show(view,chosen)}})
async function boot(){
 const launch=$('#launch'),step=$('#step'),start=performance.now()
 particles()
 if(!arcade){step.textContent='The games did not load.';$('#retry').hidden=false;return}
 if(connected){
  try{await api('state')}
  catch(err){step.textContent=err.message;$('#retry').hidden=false;return}
 }
 draw()
 let done=0
 const needed=[$('#portrait'),$('#canal'),'tools','cases','points','depot']
 function ready(item){
  const img=typeof item==='string'?new Image():item
  if(typeof item==='string')img.src='assets/'+item+'.webp'
  return img.decode?img.decode():new Promise((ok,fail)=>{
   if(img.complete){img.naturalWidth?ok():fail();return}
   img.onload=ok;img.onerror=fail
  })
 }
 try{
  await Promise.all(needed.map(item=>ready(item).then(()=>{
    const pct=Math.round(++done*100/needed.length)
    $('#progress').style.transform='scaleX('+pct/100+')'
    $('#percent').textContent=pct+'%'
    if(pct>=60)step.textContent='Opening the case book…'
  })))
 }catch{step.textContent='District art unavailable.';$('#retry').hidden=false;return}
 step.textContent='District ready'
 $('#retry').hidden=true
 let entered=false
 function enter(){
  if(entered)return
  entered=true
  document.body.classList.add('ready')
  launch.classList.add('leave')
  $('#district').inert=false
  if(params.get('tutorial')==='1')show('tutorials')
  else if(params.get('activity')==='express')show('express')
  else if(params.get('activity')==='bonus')show('bonus')
  else if(player&&['dispatch','partner','ticket','sponsors','wallet'].includes(params.get('activity')))show(params.get('activity'))
  setTimeout(()=>launch.hidden=true,480)
  for(const src of ['market','pier']){const img=new Image();img.src='assets/'+src+'.webp'}
 }
 launch.addEventListener('click',enter,{once:true})
 setTimeout(enter,Math.max(250,(state.still||matchMedia('(prefers-reduced-motion:reduce)').matches?300:2200)-(performance.now()-start)))
}
boot()
})()

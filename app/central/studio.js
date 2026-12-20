"use strict";
// SlumberLoot. The overnight clock is wall time. Keep it independent of the active view.
const guests=[['Ducky','Warm'],['Mochi','Quiet'],['Pip','Moonlit'],['Bean','Warm'],['Lumi','Moonlit'],['Poppy','Quiet']];
const rooms=[['Hearth','Warm'],['Library','Quiet'],['Roof','Moonlit']];
function sleepStatus(){
 const q=state.sl, n=q.night;
 if(!n)return '';
 const left=Math.max(0,Math.ceil((n.end-Date.now())/1000));
 return '<div class="stack">'+row(left?'Guests are asleep':'Both guests are awake',left?'<span id="countdown">'+pad(Math.floor(left/60))+':'+pad(left%60)+'</span>':'Ready')+progress(30-left,30)+
 (left?hint('You can play another app or close this page. Return after the timer finishes.')+'<div class="two">'+btn('Visit hub','go:home','primary')+btn('Skip demo clock','skip')+'</div>':btn('Check out guests','checkout','primary'))+'</div>'
}
function plush(n){return '<span class="plush"><img alt="" src="art/plush.png" style="left:'+(-100*n)+'%"></span>'}
function innYield(){
 const q=state.sl;let stars=0,happy=0;
 q.guests.forEach((r,j)=>{const ok=guests[(q.nights*2+j)%6][1]===rooms[r][1];happy+=+ok;stars+=(ok?8:4)+(q.upgrade[r]?3:0)});
 return {stars,happy}
}
function innEvent(act,i){
 const q=state.sl;
 if(act==='pillow'&&!q.night&&q.stars>=12&&!q.upgrade[i]){q.stars-=12;q.upgrade[i]=true}
 if(act==='rest'&&!q.night)q.night={end:Date.now()+30000,...innYield()};
 if(act==='skip'&&q.night)q.night.end=Date.now();
 if(act==='checkout'&&q.night&&q.night.end<=Date.now()){
   roomSupplies(q);const n=q.night;q.night=null;q.nights++;q.happy+=n.happy;q.stars+=n.stars;
   const first=n.happy===2&&credit('inn');say('+'+n.stars+' Stardust · '+n.happy+' happy guests'+(first?' · Perfect stay badge':''))
 }
}
// FusEarn. Integrate a free flight in metres in small bounded time steps.
const surfaces=[['Toast',1,.021,0],['Fan',1.09,.048,1.2],['Umbrella',.88,.065,3.6]];
const routes=[['Bakery roof',30,0,0,3],['Windy pier',36,-2,0,3],['Soup run',22,1,4.7,2]];
function flight(){
 const q=state.fu,[,target,wind,gap,tol]=routes[q.stage],[,boost,drag,lift]=surfaces[q.wing];
 const theta=q.angle*Math.PI/180,v=(9+q.power*.165)*boost,points=[];
 let x=0,y=1.2,vx=v*Math.cos(theta),vy=v*Math.sin(theta),hit=false;
 for(let i=0;i<650;i++){
   points.push([x,y]);const ox=x,oy=y;
   vx+=(wind-drag*vx)*.016;vy+=(lift-9.81-drag*vy)*.016;x+=vx*.016;y+=vy*.016;
   if(gap&&ox<11&&x>=11&&y<gap){hit=true;break}
   if(y<=0){x=ox+(x-ox)*oy/(oy-y);y=0;break}
 }
 points.push([x,y]);return {points,x,hit,success:!hit&&Math.abs(x-target)<=tol}
}
function airplane(){
 return '<g id="pilot" transform="translate(26,178)"><path fill="#ffc031" stroke="#784311" stroke-width="1.5" d="M-14 -6Q-6 -4 0 -6A7 7 0 1 1 10 0Q6 10 -9 5Z"/><circle cx="6" cy="-9" r="1.6"/><path fill="#fa5620" d="M11 -8l7 3-8 2Z"/><path stroke="#3b3430" stroke-width="1.4" fill="#e98840" d="M-15 4H15L10 10H-12Z"/>'+['<path d="M-13 1L-6 -10H1L-2 1Z" fill="#dba455" stroke="#865224" stroke-width="2"/>','<circle r="8" cx="-12" cy="0" fill="#469aff" stroke="#243d84" stroke-width="2"/><path d="M-18 0H-6M-12 -6V6" stroke="white" stroke-width="2"/>','<path stroke="#333" d="M-5 -8V-21"/><path d="M-22 -19Q-6 -37 12 -19Z" fill="#488cde" stroke="#182942" stroke-width="2"/>'][state.fu.wing]+'</g>'
}
function flightView(){
 const q=state.fu,[,t,,wall,tol]=routes[q.stage],last=q.last[q.stage],scale=7;
 return '<svg class="rangeview" viewBox="0 0 400 225" role="img" aria-label="Test range, target at '+t+' metres"><defs><pattern id="graph" width="14" height="14" patternUnits="userSpaceOnUse"><path d="M14 0H0V14" fill="none" stroke="#334240" stroke-width="1"/></pattern><clipPath id="cut"><rect id="progress" width="0" height="220"/></clipPath></defs><rect width="400" height="225" fill="#192a2b"/><rect width="400" height="190" fill="url(#graph)"/><path d="M0 190H400" stroke="#92ad90"/>'+
 [0,10,20,30,40,50].map(x=>'<text x="'+(26+x*scale)+'" y="210" text-anchor="middle" fill="#a8bbad" font-size="11">'+x+'m</text>').join('')+
 (wall?'<rect x="'+(26+11*scale)+'" y="'+(190-wall*scale)+'" width="5" height="'+wall*scale+'" fill="#fa794a"/>':'')+
 '<g transform="translate('+(26+t*scale)+',190)"><rect x="'+(-tol*scale)+'" y="-7" width="'+(tol*2*scale)+'" height="8" fill="#ffcc43"/><path d="M0 0V-42" stroke="#ffdfa8" stroke-width="2"/><path d="M0 -42L22 -35L0 -28Z" fill="#ff6e35"/></g>'+
 gateSvg()+(last?'<polyline points="'+last.path+'" fill="none" stroke="#8cbdbf" stroke-dasharray="3 4" stroke-width="2"/>':'')+
 '<polyline id="actual" clip-path="url(#cut)" fill="none" stroke="#ffd048" stroke-width="2.5"/>'+airplane()+'</svg>'
}
let flying=false;
function launch(){
 if(flying)return;flying=true;
 const q=state.fu,f=flight(),r=routes[q.stage],xy=f.points.map(([x,y])=>[26+7*x,190-y*7]),t0=performance.now(),points=xy.map(a=>a.map(x=>x.toFixed(1)).join(',')).join(' ');
 $('actual').setAttribute('points',points);$('launch').disabled=true;document.querySelectorAll('.bench input,.bench button').forEach(el=>el.disabled=true);$('flightText').textContent='Flight test in progress…';
 document.querySelectorAll('.device input,.device .opt').forEach(b=>b.disabled=true);
 function tick(now){
   const prog=reduce()?1:Math.min(1,(now-t0)/1150),[x,y]=xy[Math.floor(prog*(xy.length-1))];
   $('pilot').setAttribute('transform','translate('+x+','+(y-7)+')');$('progress').setAttribute('width',x);
   if(prog<1){anim=requestAnimationFrame(tick);return}
   flying=false;
   const result=f.hit?'Wall collision. Raise the launch angle.':f.x.toFixed(1)+' m · '+(f.success?'Delivered! Blueprint saved.':Math.abs(f.x-r[1]).toFixed(1)+' m '+(f.x<r[1]?'short. Add power.':'long. Ease the spring.'));
   q.last[q.stage]={path:points,result:result+mailResult(q,f)};
   if(f.success&&!state.badges.license)say('First blueprint saved');
   if(f.success){q.prints[q.stage]={wing:q.wing,power:q.power,angle:q.angle};credit('license')}
   save();draw()
 }
 anim=requestAnimationFrame(tick)
}
function fuseEvent(act,i){
 if(flying)return true;
 const q=state.fu;
 if(act==='route')q.stage=i;
 if(act==='wing')q.wing=i;
 if(act==='blueprint'&&q.prints[q.stage])Object.assign(q,q.prints[q.stage]);
 if(act==='launch'){launch();return true}
}
// Tracearn. Each point is registered to the actual image window displayed.
const cases=[
 {title:'The Silent Tram',id:15,who:'The conductor',end:'He took the tram bell home. Apparently, knocking was too mainstream.',result:[9,2,17,56],locations:[['Cabin',[9,1,17.5,36]],['Platform',[9,1,37.6,56]]],
 clues:[['Bitten carrot',0,60,72,'A snack on the control desk.'],['Capybara paw',0,26,69,'The conductor’s paw on the controls.'],['Brass bell',1,48,66,'The missing bell hangs from his bag.'],['Station lamps',1,83,36,'The lights were on.']],
 lies:['“I never touched the controls.”','“My bag was empty.”'],proof:[1,2]},
 {title:'The Last Flan',id:14,who:'The bakery duck',end:'The missing dessert was a very short-lived hat.',result:[4,2,16,52],locations:[['Counter',[4,1,14,56]],['Portrait',[4,2,16,53]]],
 clues:[['Beak in the doorway',0,34,31,'The duck was inside the bakery.'],['Display flan',0,82,55,'Dessert before closing.'],['Caramel hat',1,51,19,'The stolen flan is on his head.'],['Orange bill',1,66,57,'An ordinary duck bill.']],
 lies:['“I never entered the bakery.”','“Nothing was on my head.”'],proof:[0,2]}
];
let lens={x:50,y:50};
function spot(){
 const q=state.tr;return cases[q.which].clues.findIndex(([,scene,x,y])=>scene===q.scene&&Math.hypot((x-lens.x)*1.1,y-lens.y)<17)
}
function scan(){
 if(!$('glass'))return;const q=state.tr,i=spot(),c=cases[q.which],p=q.pins[q.which];
 $('glass').style.left=lens.x+'%';$('glass').style.top=lens.y+'%';$('glass').classList.toggle('hit',i>=0);
 $('scantext').textContent=i<0?'Move the lens…':c.clues[i][0]+(p.includes(i)?' ✓':'')
}
function setupLens(){
 const el=$('negative');if(!el)return;scan();
 const seek=e=>{const r=el.getBoundingClientRect();lens.x=Math.max(0,Math.min(100,100*(e.clientX-r.left)/r.width));lens.y=Math.max(0,Math.min(100,100*(e.clientY-r.top)/r.height));scan()};
 el.onpointerdown=e=>{el.setPointerCapture(e.pointerId);seek(e)};el.onpointermove=e=>{if(el.hasPointerCapture(e.pointerId))seek(e)};
 el.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();action('pin');$('negative')?.focus();return}
 const d={ArrowUp:[0,-5],ArrowLeft:[-5,0],ArrowRight:[5,0],ArrowDown:[0,5]}[e.key];if(d){e.preventDefault();lens.x=Math.max(0,Math.min(100,lens.x+d[0]));lens.y=Math.max(0,Math.min(100,lens.y+d[1]));scan()}}
}
function traceEvent(act,i){
 const q=state.tr,k=q.which,p=q.pins[k],c=cases[k];
 if(act==='scene'||act==='switchCase'){lens={x:50,y:50};q.scene=i||0;if(act==='switchCase')q.which=1-k}
 if(act==='pin'){const idx=spot();if(idx<0)return say('Look for a highlighted detail');if(!p.includes(idx))p.push(idx);else say('Already pinned')}
 if(act==='hint'){const target=c.clues.find((a,j)=>!p.includes(j)&&q.scene===a[1]);if(target)lens={x:target[2],y:target[3]};else say('Check the other photograph')}
 if(act==='confront'){
   if(c.proof.every((v,j)=>q.links[k][j]===v)){q.done[k]=true;traceTab=0;if(q.done.every(Boolean))credit('proof')}
   else say('One statement still needs direct evidence. Check the pinned notes.')
 }
}

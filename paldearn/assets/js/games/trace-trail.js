// Trace Trail (V2): three server paths × 40 ordered checkpoints, 50 s, three hearts. Server: services/Arcade/TraceTrail.php
export const tutorial=[
 {title:'Hold the start dot',text:'Touch the first checkpoint and keep holding.'},
 {title:'Follow the path without lifting',text:'Pass the checkpoints in order. Lifting or leaving the line costs a heart.'},
 {title:'Stay inside the line',text:'Three mistakes end the run. Reach 1,000 game score to find a chest.'},
];
export const rules={
 summary:'Draw the path, hit checkpoints, avoid leaving the trail.',
 scoring:'10 per checkpoint. Each finished path adds up to 400 for accuracy and 100 if no heart was lost there. Each lost heart costs 50. Perfect run: 2,700.',
 chest:'Reach 1,000 game score in a ranked round to earn one chest. Watch an ad to claim now, or give up without using your daily quota. Maximum 30 successful claims per day.',
 valid:'Reach at least 20 checkpoints with real, ordered tracing. Quitting early does not count.',
 assisted:'Wider path · Ad makes the current path 30% wider. Show guide · Ad plays a 2-second ghost trace. Both keep the round ranked; each confirmed ad adds ranking score.',
 ranking:'Weekly board: total Trail score, then corridor accuracy.',
 mastery:'All three paths, at least 95% accuracy and no hearts lost, without tools.',
};
export const tools={wider:{label:'Wider path',glyph:'widen',help:'The current path becomes 30% wider until it ends.'},guide:{label:'Show guide',glyph:'lightbulb',help:'A ghost traces the next part of the path for two seconds.'}};
export const hudCols=3;
const HEART='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5s-8-4.9-8-11a4.4 4.4 0 0 1 8-2.6 4.4 4.4 0 0 1 8 2.6c0 6.1-8 11-8 11Z"/></svg>';
const st=c=>({...c,path:c.path??Math.min(2,Math.floor((c.next||0)/40)),checkpoint:c.checkpoint??((c.next||0)%40)});
export function hud(c,h){const s=st(c);const left=Math.max(0,Math.ceil(((s.deadline_ms||50000)-h.elapsedMs())/1000));return [
 {k:'Score',v:Number(h.viewScore?.()??s.score??0).toLocaleString()},{k:'Time left',v:left+'s',cls:'timer'+(left<=10?' low':'')},
 {k:'Hearts',tile:'hearts',html:`<span class="tt-hearts" aria-label="${s.hearts??3} hearts">${[0,1,2].map(i=>`<i class="${i<(s.hearts??3)?'':'lost'}">${HEART}</i>`).join('')}</span>`}];}
export function sub(c){const s=st(c);return `<span class="pill">Path ${Math.min(3,s.path+1)} of 3 <span class="dots-prog">${[0,1,2].map(i=>`<i class="${i<s.path?'on':i===s.path?'cur':''}"></i>`).join('')}</span></span>`;}

export function mount(h){
 const {board}=h;
 board.innerHTML=`<div class="tt-readout"><b id="tt-quality">Ready to trace</b><span id="tt-progress">0 / 40</span></div><div class="tt-stage"><svg viewBox="0 0 1000 1000" preserveAspectRatio="xMidYMid meet" tabindex="0" role="img" aria-label="Hold the start circle and follow the path to the star"></svg><span class="tt-status" id="tt-status" role="status">Hold the start circle</span></div><p class="tt-note">Hold ● → follow the line → reach <img class="glyph league-star-icon" src="images/icons/league-star.ico" width="16" height="16" alt="finish star"> · Space + arrows also work</p>`;
 const svg=board.querySelector('svg'),samples=[],ink=[];
 let down=false,closed=false,complete=false,lastTick=-1000,tip=null,lastHearts=3,pointerId=null,sequence=Number(h.challenge().last_input_seq||0),retryAt=0,lastFrame=-1000,pathKey='';
 const start=h.challenge().paths?.[0]?.[0]||{x:90,y:500},keyboard={...start};
 const distance=(a,b)=>(a.x-b.x)**2+(a.y-b.y)**2;
 function segmentDistance(p,a,b){const dx=b.x-a.x,dy=b.y-a.y,t=Math.max(0,Math.min(1,((p.x-a.x)*dx+(p.y-a.y)*dy)/Math.max(1,dx*dx+dy*dy)));return (p.x-a.x-dx*t)**2+(p.y-a.y-dy*t)**2;}
 const width=s=>s.path===st(h.challenge()).path?(s.corridor_width||44):[44,34,28][Math.min(2,s.path)];
 // Replay only unacknowledged evidence over the latest server state for immediate feedback.
 function view(){
  const state=st(h.challenge());if(state.done)return state;const v={...state};let previous=state.stroke?state.last_point:null;
  for(const p of samples){
   const path=v.paths?.[v.path];if(!path)break;
   const w=width(v),radius=Math.ceil(w*1.35);
   if(!previous){const anchor=path[Math.max(0,v.checkpoint-1)];if(distance(p,anchor)>w*w)continue;previous=p;v.stroke=true;}
   let inside=false;for(let i=Math.max(0,v.checkpoint-3);i<Math.min(39,v.checkpoint+3);i++)if(segmentDistance(p,path[i],path[i+1])<=w*w){inside=true;break;}
   if(inside)while(v.checkpoint<40&&segmentDistance(path[v.checkpoint],previous,p)<=radius**2){v.checkpoint++;v.next++;v.score=(v.score||0)+10;}
   if(v.checkpoint===40){v.stroke=false;if(v.path===2)break;v.path++;v.checkpoint=0;previous=null;}else previous=p;
   if(p.end||p.cancel){previous=null;v.stroke=false;}
  }
  return v;
 }
 const data=p=>p.map((q,i)=>(i?'L':'M')+q.x+' '+q.y).join(' ');
 function draw(ms=h.elapsedMs()){
  const s=view(),path=s.paths?.[Math.min(2,s.path)];if(!path)return;const w=width(s),key=JSON.stringify([s.path,w,path]);
  if(key!==pathKey){pathKey=key;ink.length=0;
   const goal=path[39];
   svg.innerHTML=`<defs><pattern id="tt-grid" width="80" height="80" patternUnits="userSpaceOnUse"><path d="M80 0H0V80" fill="none" stroke="#A2EBDC" stroke-opacity=".08" stroke-width="2"/></pattern></defs><rect width="1000" height="1000" fill="#092D30"/><rect width="1000" height="1000" fill="url(#tt-grid)"/><path d="${data(path)}" fill="none" stroke="#2C736B" stroke-width="${w*2}" stroke-linecap="round" stroke-linejoin="round"/><path d="${data(path)}" fill="none" stroke="#9CE7CE" stroke-width="4" stroke-dasharray="9 14"/><path id="tt-confirmed" fill="none" stroke="#8FF1D4" stroke-width="${Math.max(8,w*.55)}" stroke-linecap="round"/><path id="tt-ink" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>${[10,20,30].map(i=>`<circle data-cp="${i}" cx="${path[i].x}" cy="${path[i].y}" r="${w*.38}" fill="#123F40" stroke="#B9F6E6" stroke-width="4"/>`).join('')}<circle id="tt-resume" r="${w*.7}" fill="#F3FFF9" stroke="#143E3B" stroke-width="7"/><image href="images/icons/league-star.ico" x="${goal.x-24}" y="${goal.y-24}" width="48" height="48" aria-label="Finish"/><circle id="tt-tip" r="15" fill="#fff" stroke="#9CE7CE" stroke-width="5" visibility="hidden"/><circle id="tt-ghost" r="14" fill="#fff" visibility="hidden"/>`;
  }
  svg.querySelector('#tt-confirmed').setAttribute('d',data(path.slice(0,Math.max(1,s.checkpoint))));
  svg.querySelector('#tt-ink').setAttribute('d',data(ink));
  svg.querySelectorAll('[data-cp]').forEach(c=>c.setAttribute('fill',Number(c.dataset.cp)<s.checkpoint?'#A3F4D8':'#123F40'));
  const anchor=path[Math.min(39,Math.max(0,s.checkpoint-1))],resume=svg.querySelector('#tt-resume');
  resume.setAttribute('cx',anchor.x);resume.setAttribute('cy',anchor.y);resume.setAttribute('visibility',s.stroke?'hidden':'visible');
  let nearest=Infinity;if(tip)for(let i=Math.max(0,s.checkpoint-3);i<Math.min(39,s.checkpoint+3);i++)nearest=Math.min(nearest,segmentDistance(tip,path[i],path[i+1]));
  const quality=!down?'Ready to trace':nearest>w*w?'Return to the line':nearest>w*w*.36?'Keep centered':'On the path';
  board.querySelector('#tt-quality').textContent=quality;board.querySelector('#tt-quality').dataset.quality=down&&nearest>w*w?'bad':'good';
  board.querySelector('#tt-progress').textContent=`${Math.min(40,s.checkpoint)} / 40`;
  const cursor=svg.querySelector('#tt-tip');cursor.setAttribute('visibility',tip&&down?'visible':'hidden');if(tip){cursor.setAttribute('cx',tip.x);cursor.setAttribute('cy',tip.y);cursor.setAttribute('stroke',nearest>w*w?'#FF8B87':'#9CE7CE');}
  const ghost=svg.querySelector('#tt-ghost');ghost.setAttribute('visibility',s.guide_until_ms>ms?'visible':'hidden');if(s.guide_until_ms>ms){const q=Math.max(0,Math.min(1,1-(s.guide_until_ms-ms)/2000))*39,a=path[Math.floor(q)],b=path[Math.ceil(q)],f=q%1;ghost.setAttribute('cx',a.x+(b.x-a.x)*f);ghost.setAttribute('cy',a.y+(b.y-a.y)*f);}
  board.querySelector('#tt-status').textContent=s.done?s.reason:down?quality:s.reason||'Hold the white circle · finish at the star';
  if((s.hearts??3)<lastHearts){h.feedback('Trace interrupted · resume at the white circle','bad');h.haptic('tap');ink.length=0;}
  lastHearts=s.hearts??3;
  if(s.done&&!complete){complete=true;down=false;h.complete(1300);}
 }
 function point(e){const r=svg.getBoundingClientRect();return {x:Math.round(Math.max(0,Math.min(1000,(e.clientX-r.left)/r.width*1000))),y:Math.round(Math.max(0,Math.min(1000,(e.clientY-r.top)/r.height*1000))),t:Math.max(0,Math.round(h.elapsedMs()-(e.timeStamp>0&&e.timeStamp<=performance.now()?Math.min(1000,performance.now()-e.timeStamp):0)))};}
 function add(p,force=false){tip=p;const last=samples.at(-1);if(!force&&last&&p.t-last.t<28&&distance(p,last)<18**2)return;
  samples.push({...p,seq:++sequence});ink.push(p);if(ink.length>900)ink.splice(1,450,...ink.slice(1,451).filter((_,i)=>i%2===0));h.previewScore?.(view().score||0);
 }
 svg.style.touchAction='none';
 svg.onpointerdown=e=>{if(pointerId!==null||st(h.challenge()).done||h.isEnded()||h.isPaused())return;e.preventDefault();const p=point(e),s=view(),anchor=s.paths?.[s.path]?.[Math.max(0,s.checkpoint-1)];if(!anchor||distance(p,anchor)>width(s)**2){h.feedback('Start on the white circle.');return;}pointerId=e.pointerId;down=true;ink.length=0;try{svg.setPointerCapture(e.pointerId);}catch{}add(p,true);draw();pump();};
 svg.onpointermove=e=>{if(down&&e.pointerId===pointerId){e.preventDefault();const events=e.getCoalescedEvents?.()||[];for(const event of events.length?events:[e])add(point(event));}};
 const lift=(e,cancel=false)=>{if(!down||pointerId!==null&&e.pointerId!==undefined&&e.pointerId!==pointerId)return;
  const p=Number.isFinite(e.clientX)?point(e):tip;down=false;pointerId=null;if(p)add({...p,t:Math.max(p.t,Math.round(h.elapsedMs())),end:!cancel,cancel},true);draw();pump();};
 svg.onpointerup=e=>lift(e);svg.onpointercancel=e=>lift(e,true);svg.onlostpointercapture=e=>lift(e,true);
 svg.onkeydown=e=>{if(h.isPaused())return;if(e.code==='Space'){e.preventDefault();if(!down){down=true;const current=view(),p=current.paths?.[current.path]?.[Math.max(0,current.checkpoint-1)];if(p)Object.assign(keyboard,p);add({...keyboard,t:Math.round(h.elapsedMs())},true);pump();}return;}const d={ArrowLeft:[-12,0],ArrowRight:[12,0],ArrowUp:[0,-12],ArrowDown:[0,12]}[e.key];if(!d)return;e.preventDefault();if(!down)return;keyboard.x=Math.max(0,Math.min(1000,keyboard.x+d[0]));keyboard.y=Math.max(0,Math.min(1000,keyboard.y+d[1]));add({...keyboard,t:Math.round(h.elapsedMs())});};
 svg.onkeyup=e=>{if(e.code==='Space'){e.preventDefault();lift(e);}};svg.onblur=e=>{if(down)lift(e,true);};
 async function pump(){
  if(h.challenge().done){samples.length=0;return;}
  if(closed||h.isEnded()||h.busy()||!samples.length||performance.now()<retryAt)return;
  const batch=samples.slice(0,240),r=await h.send({samples:batch});
  if(!r){retryAt=performance.now()+600;return;}
  const acknowledged=Number(r.challenge?.last_input_seq||0);while(samples.length&&samples[0].seq<=acknowledged)samples.shift();
  h.previewScore?.(view().score||0);draw();if(samples.length)queueMicrotask(pump);
 }
 const timer=setInterval(()=>{if(!closed)pump();},100);
 h.onTick(ms=>{if(ms-lastFrame>=30){draw(ms);lastFrame=ms;}const current=st(h.challenge());if(!h.busy()&&!samples.length&&(ms>=(current.deadline_ms||50000)||(current.stroke&&ms-lastTick>=400))&&!current.done){lastTick=ms;h.send({tick:true,ms:Math.round(ms)}).then(()=>draw());}});
 h.onPause(()=>{if(down)lift({},true);pointerId=null;tip=null;});
 h.onUpdate(()=>{const acknowledged=Number(h.challenge().last_input_seq||0);while(samples.length&&samples[0].seq<=acknowledged)samples.shift();h.previewScore?.(view().score||0);draw();});
 h.onBeforeFinish?.(async()=>{const deadline=performance.now()+15000;while(samples.length||h.busy()){if(performance.now()>deadline)throw Error('Your trace is still syncing. Reconnect and retry collecting this round.');await pump();await new Promise(r=>setTimeout(r,25));}});
 h.onCleanup(()=>{closed=true;clearInterval(timer);});draw();
}

export function stats(r){const s=r.summary||{};return [{k:'Accuracy',v:(s.accuracy??0)+'%'},{k:'Paths',v:(s.paths??0)+'/3'},{k:'Hearts lost',v:s.mistakes??0,cls:(s.mistakes?'bad':'')}];}
export function result(r,h){const s=r.summary||{},e=h.escape,paths=s.template||[],trace=s.trace||[];
 return `<div class="tt-result"><svg viewBox="0 0 1000 1000" role="img" aria-label="Your trace over the path">${paths.map(p=>`<polyline points="${p.map(q=>`${+q.x},${+q.y}`).join(' ')}" fill="none" stroke="#5FD0B5" stroke-width="54" stroke-linecap="round" stroke-linejoin="round" opacity=".55"/>`).join('')}${[0,1,2].map(i=>{const pts=trace.filter(p=>p.path===i);return pts.length?`<polyline points="${pts.map(p=>`${+p.x},${+p.y}`).join(' ')}" fill="none" stroke="#F5FFFC" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"/>`:'';}).join('')}${trace.filter(p=>p.out).map(p=>`<circle cx="${+p.x}" cy="${+p.y}" r="10" fill="#F06A63"/>`).join('')}</svg><div class="tt-legend"><span><i class="on"></i>On path</span><span><i class="miss"></i>Missed</span></div></div>
 <div class="card"><p><b>${e(s.reason||'Round finished.')}</b></p><p class="muted small" style="margin-top:4px">${e(s.tip||'Slow down at sharp turns.')}</p></div>`;}

/** Ranking podium: a winding trail with the top three pinned to checkpoints. */
export function podium(top,h){const spots=[{x:50,y:5,p:1},{x:17,y:29,p:2},{x:83,y:33,p:3}];return `<div class="pod-trace"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="M-5 92C20 92 8 66 30 62S60 78 66 58 50 32 50 24 72 8 105 10" fill="none" stroke="#5FD0B5" stroke-width="9" stroke-linecap="round" opacity=".55"/><path d="M-5 92C20 92 8 66 30 62S60 78 66 58 50 32 50 24 72 8 105 10" fill="none" stroke="#E9FFF8" stroke-width="1" stroke-dasharray="2 3"/></svg>${spots.map(sp=>{const p=top[sp.p-1];return `<div class="tp tp-${sp.p}${p?'':' empty'}" style="left:${sp.x}%;top:${sp.y}%"><span class="face">${p?h.avatar(p):''}<span class="medal">${sp.p}</span></span>${p?`<b class="nm">${h.esc(p.name)}</b><span class="sc">${h.n(p.score)}</span>${h.prize(p)}`:`<small>${h.t('open_place')}</small>`}</div>`;}).join('')}</div>`;}

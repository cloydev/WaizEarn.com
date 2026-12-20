// Piano Rush (V2): 80 server-scheduled notes over 50 s on four lanes. Server: services/Arcade/PianoRush.php
const KEYS=['D','F','J','K'];
export const tutorial=[
 {title:'Tap a lane when a note reaches the line',text:'Tap the lane or its bottom key, or use D F J K on a keyboard.'},
 {title:'Accurate hits score more',text:'Perfect beats Good. Keep your combo for a bonus.'},
 {title:'Four missed notes in a row end the song',text:'Reach 1,000 game score to earn a chest while the song plays on.'},
];
export const rules={
 summary:'50 seconds · 80 notes · 4 lanes. Tap on the line, or use D F J K.',
 scoring:'Perfect (within 60 ms): 120. Good (within 150 ms): 70. Every 10 hits in a row adds 10% (up to +50%). A tap with no note costs 30. Perfect song: 12,600.',
 chest:'Reach 1,000 game score in a ranked round to earn one chest. Watch an ad to claim now, or give up without using your daily quota. Maximum 30 successful claims per day.',
 valid:'Attempt at least 20 different notes spread through the song. Idle misses do not count.',
 assisted:'Slow notes · Ad plays the next 8 seconds at 85% speed. Continue song · Ad resumes once after four misses in a row. Both keep the round ranked; each confirmed ad adds ranking score.',
 ranking:'Weekly board: total Rhythm score, then Perfect notes.',
 mastery:'At least 76 hits including 64 Perfect, without tools.',
};
export const tools={slow:{label:'Slow notes',glyph:'snail',help:'The next eight seconds of notes play at 85% speed.'},revive:{label:'Continue song',glyph:'refresh',help:'After four misses in a row, carry on from the next note. Earlier misses stay.'}};
export const hudCols=3;
export function hud(c,h){const left=Math.max(0,Math.ceil(((c.deadline_ms||50000)-h.elapsedMs())/1000));return [{k:'Score',v:Number(h.viewScore?.()??c.score??0).toLocaleString()},{k:'Time left',v:left+'s',cls:'timer'+(left<=10?' low':'')},{k:'Combo',v:c.streak||0,cls:'accent'}];}

export function mount(h){
 const {board}=h;
 board.innerHTML=`<div class="pr"><div class="pr-prog"><i></i></div><div class="pr-lanes">${KEYS.map((k,i)=>`<div class="pr-lane" data-lane-bg="${i}"></div>`).join('')}<div class="pr-strike" aria-hidden="true"></div><div class="pr-judge" id="pr-judge" role="status" aria-live="polite"></div>
  <div class="pr-pause" hidden><h3>Song paused</h3><p>Four missed notes in a row.</p><button class="btn btn-soft btn-md" id="pr-results">See results</button></div></div>
  <div class="pr-keys">${KEYS.map((k,i)=>`<button class="pr-key" data-lane="${i}" aria-label="Lane ${i+1}, key ${k}"><span>${k}</span></button>`).join('')}</div>
  <div class="pr-foot"><span class="miss-dots" id="pr-miss" aria-label="Miss streak">Miss <i></i><i></i><i></i><i></i></span><label class="pr-sound"><input type="checkbox" id="pr-sound"${h.sound()?' checked':''}> Sound</label></div></div>`;
 const lanes=board.querySelector('.pr-lanes'),judge=board.querySelector('#pr-judge');
 const queue=[],optimistic=new Set(),predicted=new Map();let closed=false,finishing=false,audio=null,lastTick=-1000,lastHits=0,judgeAt=0,sequence=Number(h.challenge().last_input_seq||0),retryAt=0;
 const tones=[261.63,329.63,392,523.25];
 function sound(lane){if(board.querySelector('#pr-sound')?.checked)h.note(lane);}
 function flash(lane,cls){const k=board.querySelector(`.pr-key[data-lane="${lane}"]`),bg=board.querySelector(`[data-lane-bg="${lane}"]`);k?.classList.add('down');bg?.classList.add(cls||'hit');setTimeout(()=>{k?.classList.remove('down');bg?.classList.remove('hit','perfect','miss');},140);}
 function preview(){h.previewScore?.(Number(h.challenge().score||0)+[...predicted.values()].reduce((sum,p)=>sum+p.points,0));}
 function tap(lane,timeStamp=performance.now()){
  const s=h.challenge();if(closed||h.isEnded()||h.isPaused()||s.done||s.revive_offer||document.hidden)return;
  if(queue.length>=256){h.feedback('Connection is catching up. Your taps are saved.','bad');return;}
  const input={lane,ms:Math.max(0,Math.round(h.elapsedMs()-(timeStamp>0&&timeStamp<=performance.now()?Math.min(1000,performance.now()-timeStamp):0))),seq:++sequence};queue.push(input);flash(lane);sound(lane);
  let best=-1,distance=151;const used=new Set([...predicted.values()].map(p=>p.note));
  (s.notes||[]).forEach((note,i)=>{const d=Math.abs(note.ms+(s.calibration_ms||0)-input.ms);if(note.lane===lane&&(s.resolved||{})[i]===undefined&&!used.has(i)&&d<distance){best=i;distance=d;}});
  if(best>=0){const perfect=distance<=60,combo=Number(s.streak||0)+predicted.size;const points=Math.floor((perfect?120:70)*(100+10*Math.min(5,Math.floor(combo/10)))/100);predicted.set(input.seq,{note:best,points});optimistic.add(best);show(perfect?'Perfect':'Good',perfect?'perfect':'good');preview();}
  pump();
 }
 function show(text,kind){judge.textContent=text;judge.dataset.kind=kind;judge.classList.remove('pop');void judge.offsetWidth;judge.classList.add('pop');judgeAt=h.elapsedMs();}
 async function pump(){
  if(closed||h.isEnded()||h.busy()||!queue.length||performance.now()<retryAt)return;
  const events=queue.slice(0,64),r=await h.send({events});
  if(!r){retryAt=performance.now()+600;return;}
  const acknowledged=Number(r.challenge?.last_input_seq||events.at(-1).seq);
  while(queue.length&&queue[0].seq<=acknowledged){const event=queue.shift();predicted.delete(event.seq);}
  optimistic.clear();for(const p of predicted.values())optimistic.add(p.note);preview();
  const hit=r.feedback?.hit||'';
  if(hit){const kind=hit.startsWith('Perfect')?'perfect':hit.startsWith('Good')?'good':'miss';show(kind==='perfect'?'Perfect':kind==='good'?'Good':'Miss',kind);if(r.feedback.score_delta>0)h.float('+'+r.feedback.score_delta);}
  draw(h.elapsedMs());if(queue.length)queueMicrotask(pump);
 }
 board.querySelectorAll('.pr-key').forEach(el=>{el.addEventListener('pointerdown',e=>{e.preventDefault();tap(+el.dataset.lane,e.timeStamp);});el.addEventListener('click',e=>{if(e.detail===0)tap(+el.dataset.lane,e.timeStamp);});});
 lanes.addEventListener('pointerdown',e=>{
  if(e.target.closest('button,input,label'))return;
  e.preventDefault();const rect=lanes.getBoundingClientRect();
  tap(Math.max(0,Math.min(3,Math.floor((e.clientX-rect.left)/Math.max(1,rect.width)*4))),e.timeStamp);
 });
 const keyboard=e=>{if(e.repeat||e.target instanceof HTMLInputElement)return;const lane={d:0,f:1,j:2,k:3}[e.key.toLowerCase()];if(lane===undefined)return;e.preventDefault();tap(lane,e.timeStamp);};document.addEventListener('keydown',keyboard);
 board.querySelector('#pr-results').onclick=()=>h.complete(0);
 function draw(ms){if(closed)return;const s=h.challenge(),resolved=s.resolved||{},cal=+s.calibration_ms||0,notes=s.notes||[];const height=lanes.clientHeight||380,strike=height*.82,travel=Math.max(140,strike-10);const span=s.slow_until_ms>ms?1900:1600;
  const visible=new Set();notes.forEach((n,i)=>{if(resolved[i]!==undefined||optimistic.has(i))return;const d=n.ms+cal-ms;if(d>span||d<-180)return;visible.add(String(i));let el=lanes.querySelector(`[data-note="${i}"]`);if(!el){el=document.createElement('i');el.className='pr-note';el.dataset.note=String(i);el.setAttribute('aria-hidden','true');lanes.append(el);}el.style.left=`calc(${n.lane*25}% + 7px)`;el.style.transform=`translateY(${strike-d/span*travel-11}px)`;});
  lanes.querySelectorAll('[data-note]').forEach(el=>{if(!visible.has(el.dataset.note))el.remove();});
  board.querySelector('.pr-prog i').style.width=Math.min(100,ms/Math.max(1,s.deadline_ms||50000)*100)+'%';
  board.querySelectorAll('#pr-miss i').forEach((d,i)=>d.classList.toggle('on',i<(s.miss_chain||0)));
  board.querySelector('.pr-pause').hidden=!s.revive_offer;
  if((s.hits||0)>lastHits)lastHits=s.hits;if(ms-judgeAt>900&&!s.done){judge.textContent=s.slow_until_ms>ms?'85% speed':'';}
  if(s.done&&!s.revive_offer&&!finishing){finishing=true;h.complete(1100);}}
 h.onTick(ms=>{draw(ms);pump();const s=h.challenge();if(s.done||h.busy()||queue.length)return;const overdue=(s.notes||[]).some((n,i)=>(s.resolved||{})[i]===undefined&&n.ms+(s.calibration_ms||0)+150<ms);if((overdue||ms>=(s.deadline_ms||50000))&&ms-lastTick>=120){lastTick=ms;h.send({tick:true,ms:Math.round(ms)}).then(r=>{if(r?.feedback?.hit==='Miss'||(r&&(r.challenge?.misses||0)>(h.challenge().misses||0)))show('Miss','miss');draw(h.elapsedMs());});}});
 h.onPause(()=>{audio?.suspend?.();});h.onResume(()=>{audio?.resume?.();});
 h.onUpdate(()=>{const ack=Number(h.challenge().last_input_seq||0);while(queue.length&&queue[0].seq<=ack){predicted.delete(queue.shift().seq);}optimistic.clear();for(const p of predicted.values())optimistic.add(p.note);preview();draw(h.elapsedMs());});
 h.onBeforeFinish?.(async()=>{const deadline=performance.now()+15000;while(queue.length||h.busy()){if(performance.now()>deadline)throw Error('Your notes are still syncing. Reconnect and retry collecting this round.');await pump();await new Promise(r=>setTimeout(r,25));}});
 h.onCleanup(()=>{h.previewScore?.(null);closed=true;document.removeEventListener('keydown',keyboard);audio?.close?.();});draw(h.elapsedMs());
}

export function stats(r){const s=r.summary||{};return [{k:'Perfect',v:s.perfect??0,cls:'ok'},{k:'Good',v:s.good??0},{k:'Miss',v:s.misses??0,cls:'bad'},{k:'Total',v:80}];}
export function result(r,h){const s=r.summary||{},e=h.escape;const perf=s.performance||[];
 return `<div class="card"><h4>Performance</h4><div class="pr-strip" aria-label="Every note in order">${perf.map(o=>`<i class="${e(o)}"></i>`).join('')}</div></div>
 <div class="card"><h4>Lane accuracy</h4><div class="lane-bars">${KEYS.map((k,i)=>{const hit=s.lane_hits?.[i]||0,miss=s.lane_misses?.[i]||0,p=Math.round(hit/Math.max(1,hit+miss)*100);return `<div><b>${p}%</b><i style="height:${Math.max(8,p)}%"></i><small>Lane ${i+1}</small></div>`;}).join('')}</div></div>
 <div class="stat-strip" style="--cols:2"><div><div class="k">Highest combo</div><div class="v">${s.best_combo??0}</div></div><div><div class="k">Off-note taps</div><div class="v">${s.off_taps??0}</div></div></div>
 <p class="muted small" style="text-align:center">${e(s.reason||'Song finished.')}</p>`;}

/** Ranking podium: three equalizer columns of different heights. */
export function podium(top,h){const order=[[top[1],2,62],[top[0],1,88],[top[2],3,48]];return `<div class="pod-piano">${order.map(([p,place,ht])=>`<div class="eq eq-${place}${p?'':' empty'}"><span class="face">${p?h.avatar(p):''}<span class="medal">${place}</span></span>${p?`<b class="nm">${h.esc(p.name)}</b>`:''}<div class="col" style="height:${ht}%">${Array.from({length:9},(_,i)=>`<i style="opacity:${.35+i*.07}"></i>`).join('')}</div><div class="foot">${p?`<span class="sc">${h.n(p.score)}</span>${h.prize(p)}`:`<small>${h.t('open_place')}</small>`}</div></div>`).join('')}</div>`;}

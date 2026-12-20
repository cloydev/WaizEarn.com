// Pop Quiz (V2): ten questions, twelve seconds each. Server: services/Arcade/PopQuiz.php
// Only the current question is ever sent; the right answer arrives after you answer.
export const tutorial=[
 {title:'Answer before 12 seconds ends',text:'Each question has its own timer. The next one starts after a short pause.'},
 {title:'Correct and faster answers score more',text:'100 for a correct answer, up to 60 for speed and up to 60 for a streak.'},
 {title:'Reach 1,000 score to unlock a chest',text:'Your chest appears during play. Keep going for a higher score.'},
];
export const rules={
 summary:'10 questions · 12s each. Pick one of four answers before the timer ends.',
 scoring:'Correct manual answer: 100 + up to 60 speed bonus + 20 for each answer in your current streak (up to 60). Wrong or timed out: 0 and the streak resets. Perfect run: 2,080.',
 chest:'Reach 1,000 game score in a ranked round to earn one chest. Watch an ad to claim now, or give up without using your daily quota. Maximum 30 successful claims per day.',
 valid:'Answer at least five questions, at least four of them yourself. Timeouts alone do not count.',
 assisted:'Correct · Ad answers the current question for 100 score (no speed or streak bonus). ×2 score · Ad doubles one correct manual answer; a wrong answer uses it up. One tool per question. Using a tool keeps the round ranked; each confirmed ad adds ranking score.',
 ranking:'Weekly board: total Quiz score, then manual accuracy.',
 mastery:'At least 9 of 10 answered correctly by yourself, without tools.',
};
export const tools={correct:{label:'Correct',glyph:'wand',help:'After the ad, the current question is answered correctly for 100 score.'},double:{label:'×2 score',glyph:'fast',help:'After the ad, your next correct answer on this question scores double. A wrong answer uses it up.'}};
export const hudCols=3;
const L='ABCD';
export function hud(c,h){const i=Math.min(9,c.index??0);return [
 {k:`Question ${Math.min(10,i+1)} of 10`,tile:'qz-q',html:`<span class="qz-segs">${Array.from({length:10},(_,n)=>`<i class="${n<(c.index??0)?'done':n===i&&!c.done?'cur':''}"></i>`).join('')}</span>`},
 {k:'Score',v:Number(c.score||0).toLocaleString()},
 {k:'Streak',html:`<span class="qz-streak">${h.glyph('sparkle','sm')}${c.streak||0}</span>`}];}

export function mount(h){
 const {board,escape:e}=h;let shownIndex=-1,lastFb=null,lastTick=-9999,completed=false;
 board.innerHTML=`<div class="qz"><div class="qz-timer" id="qz-timer" role="timer" aria-label="Seconds left"><svg viewBox="0 0 100 100" aria-hidden="true"><circle class="trk" cx="50" cy="50" r="44"/><circle class="arc" id="qz-arc" cx="50" cy="50" r="44"/></svg><b id="qz-sec">12</b><span class="u">s</span></div><article class="qz-ticket" id="qz-ticket"></article></div>`;
 const ticket=board.querySelector('#qz-ticket'),arc=board.querySelector('#qz-arc'),sec=board.querySelector('#qz-sec'),timer=board.querySelector('#qz-timer');
 const C=2*Math.PI*44;arc.style.strokeDasharray=C;
 function draw(){const c=h.challenge();if(c.done){if(!completed){completed=true;h.complete(1200);}return;}
  if(shownIndex===c.index)return;shownIndex=c.index;lastFb=null;
  ticket.innerHTML=`<span class="qz-cat">Question ${c.index+1} of 10${c.category?' · '+e(c.category):''}</span>${c.armed_double?'<span class="qz-armed">×2 armed</span>':''}<h2>${e(c.question)}</h2><div class="qz-answers">${(c.choices||[]).map((v,i)=>`<button data-choice="${i}" aria-label="${L[i]}: ${e(v)}"><span class="l">${L[i]}</span><span class="t">${e(v)}</span><span class="mark" aria-hidden="true"></span></button>`).join('')}</div>`;
  ticket.classList.remove('in');void ticket.offsetWidth;ticket.classList.add('in');
  ticket.querySelectorAll('[data-choice]').forEach(b=>b.onclick=async()=>{const c2=h.challenge();if(h.busy()||h.isEnded()||h.elapsedMs()<(c2.started_ms||0))return;lock(true);b.classList.add('picked');const r=await h.send({choice:+b.dataset.choice});if(r)reveal(r.feedback,+b.dataset.choice);else lock(false);});}
 function lock(on){ticket.querySelectorAll('[data-choice]').forEach(b=>b.disabled=on);}
 function reveal(f,chosen){if(!f||f.question==null)return draw();lastFb=f;lock(true);const bs=ticket.querySelectorAll('[data-choice]');if(bs[f.answer])bs[f.answer].classList.add('right');if(!f.correct&&chosen!=null&&bs[chosen])bs[chosen].classList.add('wrong');
  if(f.timeout)h.feedback("Time’s up",'bad');else if(f.automatic)h.feedback('Answered with Correct · Ad','ok');else h.feedback(f.correct?`+${f.score_delta} Quiz score`:'Not this time','' );
  if(f.correct&&f.score_delta)h.float('+'+f.score_delta);h.haptic(f.correct?'ok':'tap');
  setTimeout(()=>{shownIndex=-1;draw();},460);}
 function clock(ms){const c=h.challenge();if(c.done)return;const start=c.started_ms||0,dl=c.deadline_ms??((c.index+1)*12000);const rem=Math.max(0,dl-Math.max(ms,start));const p=Math.min(1,rem/12000);arc.style.strokeDashoffset=String(C*(1-p));sec.textContent=String(Math.ceil(rem/1000));timer.classList.toggle('urgent',rem<=3000);
  const waiting=ms<start;if(!lastFb)ticket.querySelectorAll('[data-choice]').forEach(b=>b.disabled=waiting||rem<=0||h.busy());
  if(rem<=0&&!h.busy()&&ms-lastTick>350){lastTick=ms;h.send({tick:true}).then(r=>{if(r?.feedback?.timeout)reveal(r.feedback,null);else if(r)draw();});}}
 h.onTick(clock);
 h.onUpdate(r=>{if(r?.feedback?.automatic){reveal(r.feedback,null);return;}shownIndex=-1;draw();if(r?.feedback?.hit)h.feedback(r.feedback.hit,'ok');});
 draw();
}

export function stats(r){const s=r.summary||{};return [{k:'Correct',v:s.correct??r.correct??0,cls:'ok'},{k:'Wrong',v:s.wrong??0,cls:'bad'},{k:'Timed out',v:s.timeouts??0}];}
export function result(r,h){const s=r.summary||{},e=h.escape,rev=s.review||r.review||[];
 const rows=rev.map((q,i)=>`<tr><td>${q.timeout?'<span class="bad">⏱</span>':q.correct?'<span class="ok">✓</span>':'<span class="bad">✕</span>'}</td><td>Q${i+1}</td><td class="${q.correct?'ok':'bad'}">${q.timeout?'Timed out':q.automatic?'Assisted':q.correct?'Correct':'Wrong'}</td><td class="muted small">${q.correct&&!q.automatic?`${q.base}+${q.speed}${q.streak?'+'+q.streak:''}${q.double?' ×2':''}`:''}</td><td>+${q.score||0}</td></tr>`).join('');
 return `<div class="card"><h4>Question results</h4><table class="rows-table">${rows}</table>${rev.length?`<details class="qz-review"><summary>Review answers</summary>${rev.map((q,i)=>`<div class="qz-rv"><small>Q${i+1}</small><b>${e(q.question)}</b><p>${e((q.choices||[])[q.answer]??'')} · ${e(q.explanation||'')}</p></div>`).join('')}</details>`:''}</div>
 <div class="card"><h4>Score breakdown</h4><table class="rows-table"><tr><td>Correct answers</td><td>${s.base??0}</td></tr><tr><td>Speed bonus</td><td>${s.speed_bonus??0}</td></tr><tr><td>Streak bonus</td><td>${s.streak_bonus??0}</td></tr>${s.double_bonus?`<tr><td>×2 score</td><td>${s.double_bonus}</td></tr>`:''}<tr><td>Manual accuracy</td><td>${s.manual_attempts?Math.round(100*(s.manual_correct||0)/s.manual_attempts):0}%</td></tr></table></div>`;}

/** Ranking podium: three overlapping quiz tickets. rows: [{name,score,secondary,prize,avatar}] */
export function podium(top,h){const order=[top[1],top[0],top[2]];return `<div class="pod-quiz">${order.map((p,i)=>{const place=[2,1,3][i];return `<div class="qt qt-${place}${p?'':' empty'}"><span class="crown">${place===1?h.glyph('crown'):place}</span>${p?`<span class="face">${h.avatar(p)}</span><b class="nm">${h.esc(p.name)}</b><span class="sc">${h.n(p.score)}</span><small>${p.secondary||''}</small>${h.prize(p)}`:`<span class="face"></span><small>${h.t('open_place')}</small>`}</div>`;}).join('')}</div>`;}

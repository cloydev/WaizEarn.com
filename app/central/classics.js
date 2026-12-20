"use strict";
const topics=['Fractions','Percentages','Patterns'];
const lessons=[
 ['Which fraction equals one half?',['2/3','4/8','3/5'],1,'Divide both parts of 4/8 by four to get 1/2.'],
 ['What is 1/4 + 2/4?',['3/4','3/8','2/4'],0,'The pieces are the same size. Add only the numerators.'],
 ['What is 3/5 of 20?',['15','10','12'],2,'Divide 20 by 5 to get 4. Multiply 4 by 3.'],
 ['What is 25% of 80?',['25','20','40'],1,'25% is one quarter. Divide 80 by four.'],
 ['A 50-point score rises by 10%. What is the new score?',['55','60','45'],0,'10% of 50 is 5. Add 5 to the original score.'],
 ['Which value is 0.08 as a percentage?',['80%','0.8%','8%'],2,'Multiply by 100 to write a decimal as a percentage.'],
 ['Continue the doubling pattern. 3, 6, 12, …',['18','24','30'],1,'Every term is twice the previous one.'],
 ['Which term comes next? 1, 4, 9, 16, …',['25','20','23'],0,'Each number is a square. The next is 5 × 5.'],
 ['Continue the alternating steps. 2, 5, 4, 7, 6, …',['8','5','9'],2,'Add three, subtract one, repeat. Six plus three makes nine.']
];
function learnEvent(act,i){
 const q=state.le;
 if(act==='topic'||act==='lessonStart'){if(act==='topic')q.topic=i;q.explain=null;const ids=[0,1,2].map(x=>x+q.topic*3),todo=ids.filter(x=>!q.learned.includes(x));q.queue=todo.length?todo:ids}
 if(act==='answer'&&q.explain===null&&q.queue.length)q.explain=i;
 if(act==='lessonNext'&&q.explain!==null){
  const j=q.queue.shift();if(q.explain===lessons[j][2]){if(!q.learned.includes(j))q.learned.push(j)}else q.queue.push(j);
  q.explain=null
 }
}
// Pulse preview. Original oscillator phrases and four independent key lanes.
const sets=[['Afterglow',88,[0,1,2,3,2,0,1,3,2,1,0,3]],['Pier lights',116,[3,1,2,0,1,3,1,0,2,3,2,1,3,1,2,0]]];
let audio=null,pulse=null,beatReport=null;
function stopBeat(){
 pulse=null;
 if(audio){audio.close().catch(()=>{});audio=null}
}
function playBeat(){
 if(pulse){stopBeat();return draw()}
 const q=state.he,[name,bpm,notes]=sets[q.track],d=60000/bpm;
 try{audio=new AudioContext();audio.resume().catch(()=>{})}catch{audio=null}
 const chart=notes.map((v,i)=>({v,t:1550+i*d,result:''}));
 pulse={chart,start:performance.now(),streak:0};
 $('startBeat').textContent='Stop session';$('hit').textContent='Get ready';$('combo').textContent='0 hits';
 if(audio)chart.forEach(({v,t})=>{
  const osc=audio.createOscillator(),gain=audio.createGain(),at=audio.currentTime+t/1000;
  osc.frequency.value=[261.63,329.63,392,523.25][v];osc.type='sine';osc.connect(gain);gain.connect(audio.destination);
  gain.gain.setValueAtTime(.0001,at);gain.gain.exponentialRampToValueAtTime(.14,at+.008);gain.gain.exponentialRampToValueAtTime(.0001,at+.31);osc.start(at);osc.stop(at+.34)
 });
 const frame=()=>{
  if(!pulse)return;const now=performance.now()-pulse.start;
  chart.forEach((n,i)=>{
   const delta=n.t-now;
   if(delta< -220&&!n.result){n.result='miss';pulse.streak=0;$('hit').textContent='Miss';$('combo').textContent='0 streak'}
   const dot=$('n'+i);dot.style.visibility=n.result||delta>1500?'hidden':'visible';
   dot.style.top=reduce()?'83%':(83-delta/17)+'%';dot.style.opacity=reduce()&&delta>200?0:1
  });
  if(now<chart.at(-1).t+450){anim=requestAnimationFrame(frame);return}
  const perfect=chart.filter(n=>n.result==='perfect').length,good=chart.filter(n=>n.result==='good').length,accuracy=Math.round((perfect+good*.6)*100/chart.length);
  q.best[q.track]=Math.max(q.best[q.track]||0,accuracy);beatReport=accuracy+'% score · '+perfect+' perfect · '+good+' good · '+(chart.length-good-perfect)+' missed';stopBeat();save();draw()
 };
 frame()
}
function beat(i){
 if(!pulse)return;
 const now=performance.now()-pulse.start,n=pulse.chart.find(a=>!a.result&&Math.abs(a.t-now)<=220);
 if(!n||i!==n.v){$('hit').textContent='Off beat';pulse.streak=0;$('combo').textContent='0 streak';if(n)n.result='miss';return}
 n.result=Math.abs(n.t-now)<=90?'perfect':'good';pulse.streak++;$('hit').textContent=n.result==='perfect'?'Perfect':'Good';$('combo').textContent=pulse.streak+' streak';
 if(!reduce())document.querySelectorAll('.beat')[i].animate([{filter:'brightness(2.5)'},{filter:'brightness(1)'}],180)
}
// Pair Peek. A local board for practice, unrelated to live scores.
const motifs=['bolt','wallet','case','puff','music','home','star','shop'];
let peekUntil=0;
function shuffleBoard(dark=false){
 const q=state.pa;q.deck=Array.from({length:16},(_,i)=>i%8);
 for(let i=15;i>0;i--){const j=Math.floor(Math.random()*(i+1));[q.deck[i],q.deck[j]]=[q.deck[j],q.deck[i]]}
 q.open=[];q.moves=0;q.got=[];q.dark=dark;peekUntil=dark?0:Date.now()+1500
}
function flip(i){
 const q=state.pa;if(!q.deck.length||Date.now()<peekUntil||q.open.length>1||q.open.includes(i)||q.got.includes(q.deck[i]))return;
 q.open.push(i);if(q.open.length===2){q.moves++;if(q.deck[q.open[0]]===q.deck[i]){q.got.push(q.deck[i]);q.open=[];if(q.got.length===8){q.rounds++;if(q.dark)q.darkBest=Math.min(q.darkBest||Infinity,q.moves);else q.best=Math.min(q.best||Infinity,q.moves)}}}
}
function boardClock(){
 const q=state.pa;if(q.open.length===2)screenTimer=setTimeout(()=>{q.open=[];save();draw()},850);
 else if(peekUntil>Date.now())screenTimer=setTimeout(draw,peekUntil-Date.now()+10)
}

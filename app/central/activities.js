"use strict";
// Each activity has one durable local achievement. It is never a currency.
function stamps(){
 return [
  ['learn','Tutor','Correct a worked example',!!state.le.tutor?.length,'tutor'],
  ['hear','By ear','Echo a five-note phrase',!!state.he.echo,'echo'],
  ['pald','Night shift','Clear a board without a preview',!!state.pa.darkBest,'blackout'],
  ['sleep','Weaver','Deliver a Dream Order',!!state.sl.orders?.delivered,'orders'],
  ['fuse','Air mail','Fly through a gate and land',!!Object.keys(state.fu.mail||{}).length,'gateGuide'],
  ['trace','Archivist','Rebuild a timeline',!!state.tr.archive?.some(Boolean),'timeline']
 ]
}
function passport(group=collection){
 const list=stamps(),end=list.filter(x=>x[3]).length;
 moonDialog('Activity passport',row('Local stamps',end+' / 6')+progress(end,6)+
 '<div class="two">'+btn('Apps','stampGroup:0','ghost'+conf(0,group))+btn('Lab','stampGroup:1','ghost'+conf(1,group))+'</div>'+
 list.slice(3*group,3*group+3).map(([id,t,desc,done],i)=>btn('<i>'+ic(done?'check':['book','music','bolt','puff','launch','case'][i+group*3])+'</i><span class="grow"><b>'+apps[id][0]+' · '+t+'</b><small>'+desc+'</small></span>'+ic('go'),'tryStamp:'+(3*group+i),'stamp'+(done?' complete':''))).join('')+
 hint('Progress stays on this device. Stamps never transfer into wallet balances.')+btn('Pick by mood','discover','text'),'passport')
}
function stampLink(){
 const n=stamps().filter(x=>x[3]).length;
 return btn(ic('star',18)+' Passport <b>'+n+'/6</b>','passport','find booklink')
}
// Flight accuracy is computed on the actual sampled trajectory, interpolating
// the crossing at a fixed distance. The wall collision and landing still apply.
const gates=[[14,4.9,1.05],[16,6.6,1.05],[11,5.4,1.05]];
function gateCheck(q,f){
 const [gx,gy,r]=gates[q.stage],idx=f.points.findIndex(p=>p[0]>=gx);
 if(idx<1)return {through:false,delta:null};
 const [x,y]=f.points[idx-1],[nx,ny]=f.points[idx];
 const delta=y+(ny-y)*(gx-x)/(nx-x)-gy;
 return {through:Math.abs(delta)<=r,delta}
}
function gateSvg(){
 const [x,y,r]=gates[state.fu.stage],ax=26+7*x,ay=190-7*y;
 return '<g transform="translate('+ax+' '+ay+')"><ellipse rx="4" ry="'+r*7+'" stroke="#68fce6" stroke-width="2.5" fill="#54e8d620"/><path d="M0 -12v-14" stroke="#68fce6" stroke-dasharray="2,2"/><text text-anchor="middle" y="-30" fill="#8fefdf" font-size="11">'+y+'m</text></g>'
}
function mailResult(q,f){
 const g=gateCheck(q,f);
 if(!g.through)return g.delta===null?'':(' · Gate '+Math.abs(g.delta).toFixed(1)+' m '+(g.delta>0?'high':'low'));
 if(!f.success)return ' · Gate cleared';
 q.mail??={};
 if(!q.mail[q.stage]||Math.abs(g.delta)<q.mail[q.stage].off)
  q.mail[q.stage]={off:Math.abs(g.delta),wing:q.wing,angle:q.angle,power:q.power};
 return ' · Air mail ✓'
}
function gateGuide(){
 const q=state.fu,[x,y,tol]=gates[q.stage],saved=q.mail?.[q.stage];
 moonDialog('Air mail',label('Bonus contract · '+routes[q.stage][0])+
 '<div class="gateGraphic"><i></i><span>+'+y+' m</span></div>'+
 row('Pass the ring','At '+x+' m')+row('Altitude',y+' m ± '+tol+' m')+
 hint('Cross the mint ring and land on the flag in one flight. A normal landing still saves your blueprint.')+
 (saved?row('Best offset',saved.off.toFixed(2)+' m')+btn('Load precision plan','mailPlan'):'')+
 btn('Open bench','mailBench','primary'),'gate')
}
// Deduction after a case, using relative order rather than another clue hunt.
const records=[
 [['Film of the platform','The tram stops after the bell rings.'],['Bell recording','Recorded after the controls moved.'],['Control log','The conductor starts braking.']],
 [['Witness portrait','The caramel hat appears after closing.'],['Counter photo','The flan was here before the door opened.'],['Door sensor','The bakery duck walks in at closing.']]
];
let sequence=[],sequenceCase=-1;
function timeline(reset=false,msg=''){
 const tr=state.tr,k=tr.which;
 if(!tr.done[k]){moonDialog('Sealed archive',label(cases[k].title)+hint('Close this case first. Pin evidence from both scenes and question the witness to unlock three timeline records.')+btn('Investigate','inspectFile','primary'),'case');return}
 if(reset||k!==sequenceCase){sequence=[];sequenceCase=k}
 const won=tr.archive?.[k];
 if(won&&!reset&&!sequence.length)sequence=k?[1,2,0]:[2,1,0];
 const done=sequence.length===3,correct=done&&sequence.join('')===(k?'120':'210');
 if(correct){tr.archive??=[false,false];tr.archive[k]=true;save();draw()}
 moonDialog('Reconstruct the night',label('File 0'+cases[k].id+' · '+(correct?'Archived':'Earliest to latest'))+
 (correct?'<p class="verdict">Sequence verified. Archivist stamp earned.</p>':hint(msg||'Select the three records in chronological order.'))+
 records[k].map(([t,desc],j)=>btn('<i>'+(sequence.includes(j)?sequence.indexOf(j)+1:'·')+'</i><span class="grow"><b>'+t+'</b><small>'+desc+'</small></span>','sequence:'+j,'record',sequence.includes(j)?'disabled':'')).join('')+
 (done&&!correct?hint('These records conflict. Compare what happened before and after.'): '')+
 '<div class="two">'+btn('Clear order','resetTime')+btn(correct?'Case index':'Back to file',correct?'cases':'close','primary')+'</div>','case')
}
const teach=[
 ['½ + ¼','2/6','3/4','The student added the denominators.','The student forgot to multiply both fractions.','Use fourths first. Two fourths plus one fourth makes three fourths.'],
 ['25% of 80','25','20','They should add 25 to 80.','They treated the percentage as a quantity.','One quarter of 80 is 20.'],
 ['1, 4, 9, 16, …','23','25','They repeated +7 instead of continuing with +9.','They skipped a doubling step.','Squares grow by successive odd numbers.']
];
function tutor(answer=-1){
 const q=state.le,i=q.topic,[task,mistake,solution,a,b,why]=teach[i],ok=answer===[0,1,0][i];
 if(ok){q.tutor??=[];if(!q.tutor.includes(i))q.tutor.push(i);save()}
 moonDialog('Mark the paper',label(topics[i]+' · '+(q.tutor?.length||0)+'/3 corrected')+
 '<div class="schoolPaper"><b>'+task+'</b><del>'+mistake+'</del>'+(ok?'<strong>'+solution+'</strong>':'')+'</div>'+
 (ok?hint(why)+btn('Next subject','nextPaper','primary'):hint(answer<0?'Which mistake did the student make?':'Try another explanation.')+
 [a,b].map((text,j)=>btn(text,'grade:'+j,'reason',answer===j?'disabled':'')).join(''))+btn('Back to class','close','text'),'paper')
}
let echoAudio,echoToken=0,melody=[],answerNotes=[],echoOpen=false;
function silenceNotes(){
 ++echoToken;echoOpen=false;
 if(echoAudio){echoAudio.close().catch(()=>{});echoAudio=null}
}
function tone(i){
 if(!echoAudio)return;
 const ctx=echoAudio,o=ctx.createOscillator(),g=ctx.createGain(),at=ctx.currentTime;
 o.frequency.value=[261.63,329.63,392,523.25][i];
 o.connect(g);g.connect(ctx.destination);
 g.gain.setValueAtTime(.001,at);g.gain.exponentialRampToValueAtTime(.11,at+.012);g.gain.exponentialRampToValueAtTime(.001,at+.29);
 o.start(at);o.stop(at+.31)
}
function echoPanel(msg='',allow=false){
 moonDialog('Echo room',label('Listen · Remember · Play back')+
 '<div class="echoLights">'+[0,1,2,3,4].map((_,j)=>'<i class="'+(j<answerNotes.length?'lit':'')+'">'+(j<answerNotes.length?answerNotes[j]+1:'·')+'</i>').join('')+'</div>'+
 '<div id="echoMsg" role="status">'+(msg||'Remember the five notes, then repeat them. The keys light up for silent play.')+'</div>'+
 '<div class="echoKeys">'+[0,1,2,3].map(j=>btn(j+1,'echoKey:'+j,'ek',allow?'':'disabled')).join('')+'</div>'+
 (allow?'':btn('Play phrase','echoPlay','primary'))+hint('No timer on your answer. Correct phrases earn a local stamp.'),'music')
}
function playEcho(){
 silenceNotes();answerNotes=[];
 try{echoAudio=new AudioContext();echoAudio.resume().catch(()=>{})}catch{}
 const token=echoToken;
 melody=Array.from({length:5},()=>Math.floor(Math.random()*4));
 echoPanel('Listen and watch…');
 const buttons=[...document.querySelectorAll('.echoKeys button')];
 $('pop').querySelector('[data-do="echoPlay"]').disabled=true;
 const active=()=>token===echoToken&&$('pop').open&&!!$('echoMsg');
 melody.forEach((n,i)=>setTimeout(()=>{
   if(!active())return;
   tone(n);buttons[n].classList.add('playing');$('echoMsg').textContent='Note '+(i+1)+' of 5 · Key '+(n+1);
   setTimeout(()=>buttons[n].classList.remove('playing'),380)
 },575*i+200));
 setTimeout(()=>{if(active()){echoOpen=true;echoPanel('Your turn. Repeat all five notes.',true)}},3100)
}
$('pop').addEventListener('close',silenceNotes);
document.addEventListener('visibilitychange',()=>{if(document.hidden&&$('echoMsg')){silenceNotes();$('pop').close()}});
function extraEvent(act,k){
 const i=Number(k);
 if(moonEvent(act,i))return true;
 if(act==='passport'||act==='stampGroup'){passport(act==='passport'?collection:i);return true}
 if(act==='tryStamp'){
   const [key,,,,cmd]=stamps()[i];
   collection=i<3?0:1;openPage(key);draw();action(cmd);return true
 }
 switch(page+'-'+act){
 case 'fuse-gateGuide':gateGuide();break;
 case 'fuse-mailPlan':{
    const q=state.fu,{wing,angle,power}=q.mail[q.stage];Object.assign(q,{wing,angle,power})
 }
 // fall through
 case 'fuse-mailBench':$('pop').close();scene='game';draw();break;
 case 'trace-timeline':timeline(true);break;
 case 'trace-resetTime':timeline(true);break;
 case 'trace-sequence':if(!sequence.includes(i)&&sequence.length<3)sequence.push(i);timeline();break;
 case 'trace-inspectFile':$('pop').close();scene='game';traceTab=0;draw();break;
 case 'learn-grade':tutor(i);break;
 case 'learn-tutor':tutor();break;
 case 'learn-nextPaper':state.le.topic=(state.le.topic+1)%3;state.le.queue=[];state.le.explain=null;save();draw();tutor();break;
 case 'hear-echo':silenceNotes();answerNotes=[];echoPanel();break;
 case 'hear-echoPlay':playEcho();break;
 case 'hear-echoKey':
    if(!echoOpen)return true;
    tone(i);answerNotes.push(i);
    if(answerNotes.length<5){echoPanel('Your turn · '+answerNotes.length+' / 5',true);break}
    echoOpen=false;
    if(melody.join()===answerNotes.join()){state.he.echo=true;save();echoPanel('Perfect echo. By ear stamp earned!')}
    else echoPanel('The phrase was '+melody.map(j=>j+1).join('  –  ')+'. Try a fresh phrase.');
    break;
 case 'pald-blackout':moonDialog('Night shift',label('Memory · No preview')+hint('Turn over pairs without seeing the initial board. Finish in any number of moves to earn the stamp. Starting replaces the current board.')+row('Best',state.pa.darkBest?state.pa.darkBest+' moves':'Unplayed')+btn('Start night shift','startDark','primary')+btn('Back','close'),'arcade');break;
 case 'pald-startDark':$('pop').close();scene='game';shuffleBoard(true);save();draw();break;
 default:return false
 }
 return true
}

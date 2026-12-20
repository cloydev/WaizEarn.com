"use strict";
const screens={sleep:sleepPage,fuse:fusePage,trace:tracePage,learn:learnPage,hear:hearPage,pald:paldPage};
const other={home,wallet:walletPage,affiliate:affiliatePage,guide:guidePage};
function draw(){
 clearTimeout(screenTimer);cancelAnimationFrame(anim);flying=false;if(pulse)stopBeat();
 topBar();$('main').innerHTML=apps[page]?modulePage(page,screens[page]()):other[page]();
 document.body.dataset.view=page;document.title='Member desk';
 if(page==='pald'&&scene==='game')boardClock();
 if(page==='sleep'&&state.sl.night?.end>Date.now())screenTimer=setInterval(()=>{const left=Math.max(0,Math.ceil((state.sl.night.end-Date.now())/1000));if(!left){draw();return}if($('countdown'))$('countdown').textContent='00:'+pad(left);const meter=document.querySelector('#rest .meter i');if(meter)meter.style.width=((30-left)/30*100)+'%'},1000);
 
 if(page==='trace')setupLens();fit()
}

function fit(){
 if($('pop').open)fitPopup();
 const node=$('main').firstElementChild;if(!node)return;
 node.style.zoom=1;
 const h=$('main').clientHeight,w=$('main').clientWidth;
 const scale=Math.min(1,h/Math.max(node.scrollHeight,node.offsetHeight),w/node.offsetWidth);
 if(scale<.998)node.style.zoom=scale;
}
function openPage(id){
 if(![...areas,...Object.keys(other)].includes(id))return;
 if((apps[id]&&page!==id)||(id==='home'&&apps[page]))splash(id);
 page=id;scene='lobby';traceTab=0;
 $('pop').close();$('status').textContent='';if(location.hash!=='#'+page)location.hash=page
}
function action(cmd){
 const [act,k]=cmd.split(':'),i=Number(k);
 if(act==='close'){$('pop').close();return}
 if(extraEvent(act,k))return;
 if(memberAction(act,k))return;
 if(appMenu(act,i)!==false)return;
 if(act==='go'){openPage(k)}else if(act==='dock'){showBottom=!showBottom;try{localStorage.setItem('central-dock',showBottom?'yes':'no')}catch{}}
 else if(act==='openGame'||act==='lobby'){scene=act==='lobby'?'lobby':'game';traceTab=0;beatReport=null}
 else if(page==='sleep'){$('pop').close();innEvent(act,i)}
 else if(page==='fuse'){
   if(act==='loadPlan'){$('pop').close();state.fu.stage=i;scene='game';fuseEvent('blueprint',i)}
   else if(fuseEvent(act,i))return
 }
 else if(page==='trace'){
   if(act==='witness')traceTab=1;
   else if(act==='inspect')traceTab=0;
   else if(act==='file'){$('pop').close();traceTab=0;scene='game';state.tr.which=i;state.tr.scene=0;lens={x:50,y:50}}
   else traceEvent(act,i)
 }
 else if(page==='learn'){
  if(act==='subject'){if(state.le.topic!==i){state.le.topic=i;state.le.queue=[];state.le.explain=null}}
  else if(act==='beginLesson'){scene='game';if(!state.le.queue.length)learnEvent('lessonStart')}
  else {learnEvent(act,i);if(!state.le.queue.length){scene='lobby';say('Lesson complete!')}}
 }
 else if(page==='hear'){
  if(act==='music'){if(!pulse)$('beatText').textContent='Cross the line · D F J K';playBeat();return}
  if(act==='beat'){beat(i);return}
  if(act==='track'){stopBeat();beatReport=null;state.he.track=i}
 }
 else if(page==='pald'){
   if(act==='playPairs'){$('pop').close();scene='game';if(!state.pa.deck.length||state.pa.got.length===8)shuffleBoard()}
   else if(act==='shuffle')shuffleBoard(!!state.pa.dark);else if(act==='flip')flip(i)
 }

 save();draw()
}
function fromHash(){
 const id=location.hash.slice(1),valid=[...areas,...Object.keys(other)].includes(id)?id:'home';
 if(page!==valid){openPage(valid);draw()}
}
window.addEventListener('hashchange',fromHash);
document.addEventListener('click',e=>{
 const b=e.target.closest('button[data-do]');if(!b||b.disabled)return;const k=b.dataset.do;
 if(k.startsWith('beat:')&&e.detail>0)return;
 action(k);
 if(e.detail===0&&!$('pop').open){const next=document.querySelector('[data-do="'+k+'"]:not(:disabled)');if(next)next.focus({preventScroll:true})}
});
document.addEventListener('pointerdown',e=>{const b=e.target.closest('.beat');if(b&&e.button===0)beat(Number(b.dataset.do.split(':')[1]))});
document.addEventListener('keydown',e=>{if(page==='hear'&&pulse&&!e.repeat&&!e.metaKey&&!e.altKey&&!e.ctrlKey){const idx=['d','f','j','k'].indexOf(e.key.toLowerCase());if(idx!==-1){e.preventDefault();beat(idx)}}});
document.addEventListener('visibilitychange',()=>{if(document.hidden&&pulse){stopBeat();beatReport='Paused when you left. Restart to record a full take.';draw()}});
document.addEventListener('input',e=>{
 const k=e.target.dataset.slide;if(!k||flying)return;state.fu[k]=Number(e.target.value);$(k).textContent=e.target.value+(k==='angle'?'°':'%');save()
});
document.addEventListener('change',e=>{
 const el=e.target;
 if(el.hasAttribute('data-room')){
  const n=+el.dataset.room,v=+el.value,a=state.sl.guests;
  if(a[1-n]===v)a[1-n]=a[n];a[n]=v
 }else if(el.hasAttribute('data-proof')){
  const a=state.tr.links[state.tr.which],n=el.dataset.proof;
  if(!el.value)delete a[n];else a[n]=+el.value
 }else return;
 save();draw()
});
window.addEventListener('resize',fit);
window.visualViewport?.addEventListener('resize',fit);
fromHash();draw();if(page==='home')splash('home');connectMember();

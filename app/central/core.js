"use strict";
const $=i=>document.getElementById(i);
const path={home:'M3 10L12 3L21 10V21H15V14H9V21H3Z',wallet:'M21 8H5Q1 8 4 5L17 2V8M3 6V18Q3 21 6 21H21V8M21 12H16V16H21',go:'M4 12H20M13 5L20 12L13 19',back:'M20 12H4M11 5L4 12L11 19',cross:'M5 5L19 19M5 19L19 5',star:'M12 2L15 9L22 10L17 15L18 22L12 18L6 22L7 15L2 10L9 9Z',case:'M17 10A7 7 0 1 1 3 10A7 7 0 1 1 17 10M15 15L21 21M7 10Q7 7 10 7',shop:'M3 4H21L22 10Q19 14 15 10Q12 14 9 10Q5 14 2 10ZM4 13V21H20V13M10 21V15H14V21',info:'M22 12A10 10 0 1 1 2 12A10 10 0 1 1 22 12M12 11V17M12 7V7.2',check:'M4 12L10 18L20 6',launch:'M5 19L19 5M6 5H19V18',music:'M10 17V5L20 3V15M10 17A3 3 0 1 1 4 17A3 3 0 1 1 10 17M20 15A3 3 0 1 1 14 15A3 3 0 1 1 20 15',eye:'M2 12Q12 -3 22 12Q12 27 2 12ZM15 12A3 3 0 1 1 9 12A3 3 0 1 1 15 12',bolt:'M14 2L4 14H11L10 22L20 9H13Z',puff:'M20 16A10 10 0 0 1 9 3A9.5 9.5 0 1 0 20 16ZM17 3V9M14 6H20',clock:'M22 12A10 10 0 1 1 2 12A10 10 0 1 1 22 12M12 6V12L16 14',reset:'M3 5V11H9M3 11A9 9 0 1 1 5 18'};
const ic=(k,w=18)=>'<svg width="'+w+'" height="'+w+'" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="'+path[k]+'"/></svg>';
const btn=(t,a,c='ghost',extra='')=>'<button type="button" data-do="'+a+'" class="'+c+'" '+extra+'>'+t+'</button>';
const pic=(file,cls='')=>'<img class="'+cls+'" alt="" src="art/'+file+'">';
const art=(n,col,top,end,cl='')=>'<div class="art '+cl+'" style="aspect-ratio:48/'+(end-top)+'"><img src="art/'+n+'.png" alt="" style="left:'+(-104.16667*col-2.0833)+'%;transform:translateY(-'+top+'%)"></div>';
const label=t=>'<div class="eyebrow">'+t+'</div>',row=(t,v)=>'<div class="row"><span>'+t+'</span><b>'+v+'</b></div>',hint=t=>'<p class="hint">'+t+'</p>',pad=n=>String(n).padStart(2,'0');
const progress=(a,b)=>'<div class="meter"><i style="width:'+Math.min(100,100*a/b)+'%"></i></div>';
const conf=(v,t)=>v===t?' selected':'';
const apps={
 learn:['Learnify','Master a lesson','learnify-logo.webp','#74e6f7','Lesson lab','Work through short math lessons. A missed concept comes back with a worked example before you try again.','Mastery by topic'],
 hear:['Hearnify','Play the beat','hearnify-logo.webp','#ff96d1','Pulse session','Follow an original beat across four lanes. Tap near the strike line. Every hit is graded by actual timing.','Timing accuracy'],
 pald:['PaldEarn','Match pairs','pald-earn-symbol.webp','#ffbd61','Pair Peek','Memorize the tiles, then uncover matching pairs in as few moves as possible. Each shuffle changes their positions.','Moves per board'],
 sleep:['SlumberLoot','Host & craft orders','nap.png','#e8aaff','Lumi’s Inn','Settle guests into rooms they love. The clock keeps running when you leave. Collect materials at checkout and craft orders. Moon phases show the optional video milestones.','Happy guests per stay'],
 fuse:['FusEarn','Fly precision routes',null,'#ff9467','Duckworks','Build a courier out of household scrap. Choose a flight surface, aim the launcher and test a real trajectory. Save a blueprint for each delivery.','Landing precision'],
 trace:['Tracearn','Investigate',null,'#cfadff','Evidence room','Move your lens over two scenes. Collect physical evidence and pin a contradiction to each part of a witness statement.','Cases proven']
};
const old=['learn','hear','pald'],areas=Object.keys(apps);
const blank=()=>({sl:{guests:[0,1],night:null,nights:0,stars:0,upgrade:[false,false,false],happy:0},fu:{wing:0,angle:31,power:55,stage:0,prints:{},last:{}},tr:{which:0,scene:0,pins:[[],[]],links:[{},{}],done:[false,false]},le:{topic:0,learned:[],queue:[],explain:null},he:{track:0,best:[null,null]},pa:{best:null,rounds:0,deck:[],open:[],got:[],moves:0},badges:{},tours:{},pin:null});
const storage='waiz-members-v3';let state=blank(),persistent=true;
try{
 const prev=JSON.parse(localStorage.getItem(storage));
 if(prev?.sl&&prev?.tours)state=prev;
 else {
  const oldSave=JSON.parse(localStorage.getItem('waiz-central-ep2-1'));
  if(oldSave) for (const key of ['sl','fu','tr','le','pa','he'])if(oldSave[key])state[key]=oldSave[key]
 }
}catch{persistent=false}
function save(){try{localStorage.setItem(storage,JSON.stringify(state))}catch{persistent=false}}
let page='home',noticeTimer,screenTimer,anim,subtab=0;
const reduce=()=>matchMedia('(prefers-reduced-motion: reduce)').matches;
function say(t){clearTimeout(noticeTimer);$('status').textContent=t;noticeTimer=setTimeout(()=>$('status').textContent='',3500)}
function ask(t,html){delete $('pop').dataset.skin;$('pop').style.zoom='';$('pop').innerHTML='<div class="stack"><div class="row"><h2 id="modal">'+t+'</h2>'+btn(ic('cross'),'close','circle','aria-label="Close"')+'</div>'+html+'</div>';if(!$('pop').open)$('pop').showModal();fitPopup()}
function credit(k){if(state.badges[k])return false;state.badges[k]=true;save();return true}
function receipt(k){return state.badges[k]?'<div class="proof center">'+ic('check')+' '+({inn:'Perfect stay',license:'Flight certified',proof:'Curator badge'})[k]+'</div>':''}
function score(k){
 const {sl,fu,tr,le,he,pa}=state;
 return {sleep:sl.orders?.active&&canCraft(sl.orders.active.item)?'Order ready':sl.night?(Date.now()>=sl.night.end?'Guests awake':'Guests sleeping'):sl.nights+' stays',fuse:Object.keys(fu.prints).length+'/3 blueprints',trace:tr.done.filter(Boolean).length+'/2 solved',learn:le.learned.length+'/9 mastered',hear:he.best.some(x=>x!==null)?Math.max(...he.best)+'% best':'4 lanes',pald:pa.best?'Best '+pa.best+' moves':'8 pairs'}[k]
}
function symbol(k){
 if(k==='learn')return '<span class="studyIcon">¾</span>';
 if(k==='hear')return '<span class="recordIcon">'+ic('music',19)+'</span>';
 if(k==='pald')return '<span class="pairIcon"><i></i><b>'+ic('bolt',21)+'</b></span>';
 if(k==='sleep')return plush(0);
 
 return k==='fuse'?art(3,2,17,51,'symbol'):'<span aria-hidden="true" class="silverLens"><i></i></span>'
}

const appMarks={home:'waiz-logo.webp',learn:'learnify-logo.webp',hear:'hearnify-logo.webp',pald:'pald-earn-symbol.webp',sleep:'nap.png'};
let scene='lobby',traceTab=0,showBottom=true;
try{showBottom=localStorage.getItem('central-dock')!=='no'}catch{}
function splash(k){
 const src=appMarks[k];
 if(!src&&!apps[k])return;
 const logo=src?pic(src):k==='fuse'?art(3,2,16,57,'splashart'):art(9,0,27,60,'splashart');
 const container=$('splash');
 container.innerHTML=logo+'<strong>'+(apps[k]?.[0]||'WaizEarn')+'</strong><i></i>';
 container.hidden=false;clearTimeout(splash.timer);
 splash.timer=setTimeout(()=>{container.hidden=true;container.innerHTML=''},reduce()?180:800)
}
function topBar(){$('head').innerHTML=''}
function head(t,back='go:home',side=''){
 return '<div class="bar">'+btn(ic('back')+(back==='go:home'?' Hub':' Back'),back,'text')+'<strong>'+t+'</strong>'+(side||btn(ic('info')+' More','more','text'))+'</div>'
}
function modulePage(k,screen){
 return '<section class="device '+k+'" style="--color:'+apps[k][3]+'">'+screen+'</section>'
}
function detailsForApp(){
 const k=page,a=apps[k];
 ask('How it works','<p>'+a[5]+'</p>'+row(a[6],score(k))+hint('Practice progress stays on this device. Only the linked apps can issue real rewards.')+btn('Step-by-step tutorial','tour:'+k,'primary')+btn('All apps','go:home'))
}


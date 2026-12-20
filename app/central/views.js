"use strict";
function learnPage(){
 const q=state.le,t=q.topic,a=q.queue[0],l=lessons[a],n=q.learned.filter(i=>Math.floor(i/3)===t).length;
 const colors=['#105bdd','#973349','#28725a'];
 if(scene==='lobby')return '<div class="classroom" style="--pen:'+colors[t]+'"><div class="row">'+btn(ic('back')+' Hub','go:home','text')+btn(ic('check')+' Mark a paper','tutor','text teachTab')+btn(ic('info')+' Help','more','text')+'</div>'+
 '<h1>Today’s lesson</h1>'+row('Course mastery',q.learned.length+' / 9')+progress(q.learned.length,9)+
 '<div class="pages"><div class="rail">'+topics.map((v,i)=>btn('<b>'+['½','%','∑'][i]+'</b><small>'+['Parts','Rates','Series'][i]+'</small>','subject:'+i,'tab'+conf(t,i))).join('')+'</div><div class="sheet">'+label('Unit '+pad(t+1))+'<div class="math">'+['¾','25%','1 4 9'][t]+'</div><h2>'+topics[t]+'</h2><p>'+['Divide a whole into equal parts.','Compare any amount to 100.','Find the rule behind a sequence.'][t]+'</p><b>'+n+' of 3 mastered</b></div></div>'+
 btn((l?'Resume':n===3?'Practice again':'Start lesson')+' '+ic('go'),'beginLesson','primary')+'</div>';
 return head(topics[t],'lobby')+'<div class="pad study stack">'+row('Concept '+pad(a%3+1),n+' / 3 mastered')+progress(n,3)+
 (l?'<div class="paper stack"><h2>'+l[0]+'</h2>'+l[1].map((x,i)=>btn('<span>'+String.fromCharCode(65+i)+'</span>'+x,'answer:'+i,'answer '+(q.explain!==null?i===l[2]?'right':q.explain===i?'wrong':'':''),q.explain!==null?'disabled':'')).join('')+'</div>'+
 (q.explain===null?hint('A missed concept returns for a second attempt.'):'<div class="explain"><b>'+(q.explain===l[2]?'Correct':'Revisit this idea')+'</b><p>'+l[3]+'</p></div>'+btn(q.queue.length===1&&q.explain===l[2]?'Finish lesson':'Next question','lessonNext','primary')):'')+'</div>'
}
function hearPage(){
 const q=state.he,t=q.track,r=sets[t];
 if(scene==='lobby')return head('Sound room')+'<div class="pad musicHome"><div class="recordStage">'+btn(ic('music')+' Echo room','echo','echoSwitch')+'<div class="vinyl disc'+t+'"><div>'+ic('music',42)+'</div></div></div>'+
 '<div class="row">'+btn('‹','track:'+(1-t),'circle','aria-label="Previous track"')+'<div class="center"><h1>'+r[0]+'</h1><small>'+r[1]+' BPM · '+r[2].length+' beats · '+(t+1)+' / 2</small></div>'+btn('›','track:'+(1-t),'circle','aria-label="Next track"')+'</div>'+
 '<div class="audioBars" aria-hidden="true">'+Array.from({length:46},(_,i)=>'<i style="height:'+(20+75*Math.pow(Math.sin(i*1.8),2)*Math.abs(Math.cos(i/4)))+'%"></i>').join('')+'</div>'+
 '<div class="console">'+btn(ic('info')+' Rules','more','text')+btn('▶ Pulse','openGame','primary')+btn('Best '+(q.best[t]===null?'—':q.best[t]+'%'),'records','text')+'</div></div>';
 return head(r[0],'lobby')+'<div class="pad stack player"><div class="row"><b id="hit">Ready</b><b id="combo">'+(q.best[t]===null?'Four lanes':'Best '+q.best[t]+'%')+'</b></div>'+
 '<div class="stage"><div class="strikeline"></div><div class="lanes">'+[0,1,2,3].map(i=>'<div class="lane">'+r[2].map((v,j)=>v===i?'<i class="note" id="n'+j+'" style="top:'+((4-j%5)*17)+'%"></i>':'').join('')+'</div>').join('')+'</div></div>'+
 '<div class="pads">'+['D','F','J','K'].map((x,i)=>btn(x,'beat:'+i,'beat','aria-label="Lane '+(i+1)+', key '+x+'"')).join('')+'</div>'+
 '<div id="beatText">'+(beatReport?'<div class="explain">'+beatReport+'</div>':hint('Tap a pad or press D F J K as its note crosses the line. Sound starts on Play.'))+'</div>'+
 btn(ic('music')+' Play '+r[2].length+' beats','music','primary','id="startBeat"')+'</div>'
}
function paldPage(){
 const q=state.pa,show=Date.now()<peekUntil,done=q.got.length===8;
 if(scene==='lobby')return '<div class="cabinet"><div class="row">'+btn(ic('back')+' Hub','go:home','text')+btn('Explore ≡','arcadeMenu','ghost')+'</div><div class="arcadetitle">'+btn(ic('eye')+' Night shift','blackout','nightShift')+'<h1>PAIR<br>PEEK<span>.</span></h1></div><div class="arcadeart">'+['star','bolt','star'].map(k=>'<div>'+ic(k,49)+'</div>').join('')+'</div><div class="arcadestats"><div>'+label('Best')+'<b>'+(q.best||'—')+' moves</b></div><div>'+label('Boards')+'<b>'+pad(q.rounds)+'</b></div>'+btn('Rules','more','ghost')+'</div>'+btn(q.deck.length&&!done?'Continue board':'Start game '+ic('go'),'playPairs','primary')+'</div>';
 return head(q.dark?'Night shift':'Pair Peek','lobby')+'<div class="pad stack arcade"><div class="row"><b>'+q.got.length+'/8 pairs</b><b>'+q.moves+' moves</b></div>'+progress(q.got.length,8)+
 '<div class="deck">'+Array.from({length:16},(_,i)=>{
 const j=q.deck[i],ok=q.got.includes(j),open=ok||show||q.open.includes(i);
 return btn(open?ic(motifs[j],29):'<span>?</span>','flip:'+i,'memory '+(ok?'found':open?'turned':''),(show||ok||!q.deck.length||open?'disabled ':'')+'aria-label="Card '+(i+1)+(open?' '+motifs[j]:'')+'"')
 }).join('')+'</div>'+
 (done?'<div class="explain">Cleared in '+q.moves+' moves. Best • '+(q.dark?q.darkBest:q.best)+' moves.</div>':hint(show?'Memorize the board…':q.open.length===2?'These two will flip back.':'Flip two cards. Matching pairs stay face up.'))+
 btn(done?'Play another board':'Shuffle & restart','shuffle','primary')+'</div>'
}
function sleepPage(){
 const q=state.sl,n=q.night;
 const pair=[guests[(q.nights*2)%6],guests[(q.nights*2+1)%6]];
 return '<div class="sleepstage"><div class="innScene">'+pic('moon-inn.png','innPainting')+(n?'<span class="zzz">z z Z</span>':'')+'<div class="skybar">'+btn(ic('back')+' Hub','go:home','text')+btn(ic('star')+' '+q.stars,'pillows','text')+'</div><div class="innLabel">'+label('Night '+pad(q.nights+1))+'<h1>Lumi’s Inn</h1></div></div>'+moonRibbon()+
 '<div class="innpaper stack">'+(n?'<div id="rest">'+sleepStatus()+'</div>':row('Match your guests',innYield().stars+' Stardust')+
 pair.map(([who,likes],j)=>'<div class="guest">'+innArt(3+(q.nights*2+j)%6)+'<div class="grow"><b>'+who+'</b><small>'+likes+'</small></div><select data-room="'+j+'" aria-label="Room for '+who+'">'+rooms.map(([r,idea],i)=>'<option value="'+i+'" '+(q.guests[j]===i?'selected':'')+'>'+r+' · '+idea+'</option>').join('')+'</select></div>').join('')+btn('Tuck them in · 30s','rest','primary'))+'</div>'+
 '<div class="innDock">'+[['Rooms','pillows',0],['Guestbook','guestBook',1],[q.orders?.active?(canCraft(q.orders.active.item)?'Deliver':'In progress'):'Orders','orders',2],['Wallet','go:wallet',4]].map(([t,a,i])=>btn(plush(i)+t,a,'innKey')).join('')+'</div></div>'
}
function fusePage(){
 const q=state.fu,last=q.last[q.stage],r=routes[q.stage];
 if(scene==='lobby')return '<div class="workshop"><div class="row">'+btn(ic('back')+' Hub','go:home','text')+btn('Plans '+Object.keys(q.prints).length+'/3','plans','ghost')+'</div><div><div class="tape">OPEN ORDERS</div><h1>Duckworks</h1></div>'+
 '<div class="jobposter">'+art(q.stage===2?8:3,0,22,51)+'<div class="postertext">'+label('Job '+pad(q.stage+1)+' / 03')+'<h2>'+r[0]+'</h2><p>'+['Deliver toast without losing the butter.','Fight the headwind on the pier.','Fly soup over a wall. Keep it dry.'][q.stage]+'</p></div></div>'+
 '<div class="jobselector">'+btn('‹','route:'+((q.stage+2)%3),'circle','aria-label="Previous order"')+btn('Open bench '+ic('gear' in path?'gear':'bolt'),'openGame','primary')+btn('›','route:'+((q.stage+1)%3),'circle','aria-label="Next order"')+'</div>'+'<div class="dispatch">'+btn(ic('launch')+' Air mail · '+Object.keys(q.mail||{}).length+'/3','gateGuide','airmail')+btn('Manual','more','text')+'</div>'+'</div>';
 return head(r[0],'lobby')+'<div class="pad stack bench"><div class="row details"><b>Land at '+r[1]+'m ± '+r[4]+'m</b><span>'+(r[3]?'4.7m wall · ':'')+(r[2]===0?'Still air':r[2]<0?'Headwind':'Tailwind')+'</span></div>'+flightView()+
 '<div id="flightText" class="explain">'+(last?last.result:'Choose your wing. Aim for the yellow landing pad.')+'</div>'+
 '<div class="three">'+surfaces.map(([x],i)=>btn(x,'wing:'+i,'opt'+conf(i,q.wing))).join('')+'</div>'+
 [['angle','Angle',15,70,'°'],['power','Power',10,100,'%']].map(([k,t,min,max,unit])=>'<label class="slider">'+t+'<input type="range" min="'+min+'" max="'+max+'" value="'+q[k]+'" data-slide="'+k+'"><output id="'+k+'">'+q[k]+unit+'</output></label>').join('')+
 '<div class="two">'+btn('Plans','plans')+btn('Launch '+ic('go'),'launch','primary','id="launch"')+'</div></div>'
}
function tracePage(){
 const q=state.tr,k=q.which,c=cases[k],v=c.locations[q.scene],pins=q.pins[k],links=q.links[k];
 if(scene==='lobby')return '<div class="noir"><div class="row">'+btn(ic('back')+' Hub','go:home','text')+btn('Case index '+ic('stack' in path?'stack':'case'),'cases','text')+'</div>'+
 '<div class="cover">'+art(k?4:9,0,29,65)+'<div class="noirtype">'+label('FILE 0'+c.id+'   /   '+(q.done[k]?'CLOSED':'OPEN'))+'<h1>'+c.title+'</h1></div></div>'+
 '<div class="stack"><p>'+(k?'A dessert vanished during the night shift.':'The tram arrived at midnight without its bell.')+'</p><div class="row"><small>2 scenes · '+pins.length+' clues pinned</small>'+btn(ic('clock')+(q.archive?.[k]?' Archived':' Timeline'),'timeline','timelineBtn')+'</div>'+
 btn(q.done[k]?'Read verdict':pins.length?'Resume case':'Open file '+ic('go'),'openGame','primary')+'</div></div>';
 return head('File 0'+c.id,'lobby',btn('Case index','cases','text'))+'<div class="pad stack casepad">'+
 (q.done[k]?art(...c.result)+'<h2>Case closed</h2><p>'+c.end+'</p>'+row('Investigation',q.done.filter(Boolean).length+' / 2 cases')+receipt('proof')+btn(ic('clock')+' Rebuild timeline','timeline','timelineBtn')+btn(q.done.every(Boolean)?'View other verdict':'Take next case','switchCase','primary'):
 traceTab===1?'<h2>Witness board</h2>'+hint('Use the pinned evidence to contradict each statement.')+
 c.lies.map((lie,j)=>'<label class="witness">'+lie+'<select aria-label="Proof for statement '+(j+1)+'" data-proof="'+j+'"><option value="">Choose evidence</option>'+pins.map(i=>'<option value="'+i+'" '+(links[j]===i?'selected':'')+'>'+c.clues[i][0]+'</option>').join('')+'</select></label>').join('')+
 btn('Confront witness','confront','primary',links[0]===undefined||links[1]===undefined?'disabled':'')+btn('Back to photographs','inspect'):
 '<div class="two">'+c.locations.map(([name],i)=>btn(name,'scene:'+i,'opt'+conf(i,q.scene))).join('')+'</div>'+
 '<div id="negative" tabindex="0" role="group" aria-label="Scan the photograph with touch or arrow keys. Enter pins a highlighted clue.">'+art(...v[1])+'<i id="glass"></i>'+pins.filter(i=>c.clues[i][1]===q.scene).map(i=>'<b class="evidencePoint" style="left:'+c.clues[i][2]+'%;top:'+c.clues[i][3]+'%">'+(pins.indexOf(i)+1)+'</b>').join('')+'</div>'+
 '<div class="row"><strong id="scantext">Search the photograph</strong>'+btn('Hint','hint','text')+'</div>'+
 btn(ic('case')+' Pin evidence · '+pins.length+'/4','pin','primary')+hint('Drag the lens or use arrow keys. Collect proof from both photographs.')+'<div class="two">'+btn('Notes','notes')+btn('Question witness','witness','ghost',pins.length<2?'disabled':'')+'</div>')+'</div>'
}
function appMenu(act,i){
 const {sl,fu,tr,he}=state;
 switch(act){
 case 'more':detailsForApp();return;
 case 'records':ask('Personal bests',sets.map(([t],n)=>row(t,he.best[n]===null?'Unplayed':he.best[n]+'%')).join('')+hint('Each perfect tap earns full score. A good tap earns 60%.'));return;
 case 'arcadeMenu':ask('Explore',btn('Play Pair Peek','playPairs','primary')+btn('How to play','more')+btn('Wallet','go:wallet'));return;
 case 'plans':ask('Blueprints',routes.map(([x],n)=>btn(x+(fu.prints[n]?' · Load plan':' · Try order'),'loadPlan:'+n)).join('')+receipt('license')+hint('Toast glides. Fan adds thrust. Umbrella slows descent. The dotted line is your last flight.'));return;
 case 'guestBook':ask('Guestbook',row('Nights hosted',sl.nights)+row('Happy guests',sl.happy)+hint('Match the room to the guest for double Stardust. Selecting an occupied room swaps both guests.')+receipt('inn')+btn('Hosting guide','more'));return;
 case 'pillows':ask('Room upgrades',hint('Spend 12 Stardust on pillows for +3 per stay. You have '+sl.stars+'. Upgrade between stays.')+rooms.map(([r],n)=>btn(r+(sl.upgrade[n]?' · Upgraded':' · 12 stars'),'pillow:'+n,'ghost',sl.night||sl.upgrade[n]||sl.stars<12?'disabled':'')).join(''));return;
 case 'notes':ask('Evidence notes',tr.pins[tr.which].map(n=>hint(cases[tr.which].clues[n][4])).join('')||hint('Pin a clue to open a field note.'));return;
 case 'cases':ask('Case index',cases.map((c,n)=>btn(c.title+(tr.done[n]?' · Closed':' · Open'),'file:'+n)).join('')+receipt('proof')+btn('Timeline','timeline')+btn('How to investigate','more'));return;
 }
 return false
}

"use strict";
Object.assign(path,{
 gift:'M3 8H21V12H3ZM5 12V21H19V12M12 8V21M12 8C1 9 5 -3 12 8C19 -3 23 9 12 8Z',
 invite:'M7 11A4 4 0 1 1 7 3A4 4 0 0 1 7 11M1 20Q1 14 7 14T14 20M18 6V14M14 10H22',
 book:'M2 5Q7 3 12 6Q17 3 22 5V20Q17 18 12 21Q7 18 2 20ZM12 6V21',
 tune:'M3 7H7M12 7H21M3 17H13M18 17H21M7 7A2.5 2.5 0 1 1 12 7A2.5 2.5 0 1 1 7 7M13 17A2.5 2.5 0 1 1 18 17A2.5 2.5 0 1 1 13 17',
 compass:'M22 12A10 10 0 1 1 2 12A10 10 0 1 1 22 12M16 7L14 14L8 17L10 10Z',
 pin:'M6 3H18V21L12 16L6 21Z',
 copy:'M8 8H21V21H8ZM16 4H4V16',
 lock:'M5 10H19V21H5ZM8 10V7A4 4 0 1 1 16 7V10M12 14V17'
});
const tours={
 learn:[['Pick a subject','Open Study room and choose Parts, Rates or Series. Each has three short challenges.'],['Check an answer','Pick the answer and read the worked example before continuing.'],['Master the idea','Missed questions return. Try Mark a paper to correct a student’s mistake.']],
 hear:[['Pick a track','Choose a track and turn on sound if you like. Open the player, then start the beat.'],['Play the lanes','Tap each lane when its note reaches the line. A keyboard works too. Use D, F, J and K.'],['Check your timing','Compare your accuracy with your best. Try Echo room to play a phrase from memory.']],
 pald:[['Study the board','Start Pair Peek. Look for the locations of matching tiles during the preview.'],['Find the pairs','Turn over two tiles at a time. Matching tiles stay revealed.'],['Beat your best','Clear eight pairs. Night shift skips the preview. OBS Mining and redemption stay in the original app.']],
 sleep:[['Read the guests','Match each guest’s favorite room. Choosing the occupied room swaps both guests.'],['Start a stay','Let the guests sleep. You can leave and return once their stay is over.'],['Improve the inn','Checkout supplies let you craft Dream Orders. Verified videos boost only new funded orders at 1,000, 2,000 and 5,000. Try the sample calculator under Moon phases.']],
 fuse:[['Choose an order','Each delivery has a different landing zone. Open the bench and choose a wing.'],['Test a launch','Adjust the angle and power. Watch where the courier lands relative to the target.'],['Keep a blueprint','Landing saves your plan. Pass the mint ring and land on the flag in one run to earn an Air mail stamp.']],
 trace:[['Open the case','Study the witness account. Inspect both scenes with the movable lens.'],['Pin the evidence','Move to a clue and pin it. Check Evidence notes whenever you need to compare details.'],['Test the story','Match each statement to the clue that contradicts it. Submit both links, then rebuild the timeline.']]
};
const bonusInfo={
 learn:['Daily Mission','Find the Bonus task in Daily Mission or use the floating gift when it appears. Finish the task and check the mission count.'],
 hear:['Daily & weekly goals','Open the floating task card when available. Check your daily and weekly totals after completion. The next card has its own cooldown.'],
 pald:['Bonus tasks','Find Bonus in the daily checklist. Follow the selected task’s instructions. Submit proof only when the app asks for it.']
};
const sample=!document.querySelector('meta[name="member-endpoint"]');
let member=null,mode=sample?'Preview':'Connecting',collection=0,invite='learn',copyType=0;
const linked=k=>member?.apps[k]?.linked===true;
const safeTG=url=>typeof url==='string'&&/^https:\/\/t\.me\/[a-z0-9_]+(?:\/[a-z0-9_]+)?(?:\?(?:startapp|start)=[a-z0-9_-]*)?$/i.test(url);
const value=n=>typeof n==='number'&&Number.isFinite(n)?n.toLocaleString('en-PH',{maximumFractionDigits:5}):'Unavailable';
const ext=(title,url,c='primary')=>safeTG(url)?'<a class="'+c+'" href="'+url+'" target="_blank" rel="noopener noreferrer">'+title+' '+ic('launch',16)+'</a>':'';
const memberLink=(k,field='open',t='Open app',cls='primary')=>ext(t,member?.apps[k]?.[field],cls);
const statusOf=k=>sample?'Practice':mode==='Connecting'?'Connecting':!member?'Reconnect':member.apps[k]?.open?'Open app':'Unavailable';
async function connectMember(){
 if(sample)return;
 const tg=window.Telegram?.WebApp;
 tg?.ready?.();
 if(!tg?.initData){mode='Guest';if(!apps[page])draw();return}
 const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),9000);
 try{
  const res=await fetch('account.php',{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams({initData:tg.initData}),signal:controller.signal});
  if(!res.ok)throw Error();
  const info=await res.json();
  if(!info.apps)throw Error();
  member=info;mode='Connected';
  if(info.tutorials&&page==='home')openPage('guide')
 }catch{mode='Reconnect'}finally{clearTimeout(timer)}
 if(!apps[page]||page==='sleep')draw()
}
function settings(){
 ask('Display',hint('Keep shortcuts on screen or use the controls on each page.')+
 btn(ic('eye')+(showBottom?'Hide bottom navigation':'Show bottom navigation'),'dock','ghost')+
 (sample?hint('Local preview. Game progress and tutorial steps stay on this device.'):hint('Wallet and invites require a verified Telegram launch. Reopen the hub in Telegram if your session expires.'))+
 (!sample?btn(ic('reset')+' Refresh account','sync','primary'):'')+
 (persistent?'':hint('Storage is unavailable. Progress lasts for this visit only.')))
}
const pathLink=(id,t,ico)=>btn(ic(ico,20)+t,'go:'+id,'railItem'+conf(page,id),page===id?'aria-current="page"':'');
function nav(){
 return showBottom?'<nav aria-label="Shortcuts" class="memberNav">'+pathLink('home','Home','home')+pathLink('wallet','Wallet','wallet')+pathLink('affiliate','Affiliate','invite')+pathLink('guide','Tutorials','book')+'</nav>':''
}
function memberPage(title,content){
 return '<section class="desk"><header>'+(page==='home'?'':btn(ic('back'),'go:home','round','aria-label="Back to home"'))+'<h1>'+title+'</h1><span class="session">'+mode+'</span>'+btn(ic('tune',19),'display','round','aria-label="Display settings"')+'</header><div class="sheetBody">'+content+'</div>'+nav()+'</section>'
}
function engraving(){
 const rings=Array.from({length:32},(_,n)=>'<ellipse rx="56" ry="80" transform="rotate('+n*5.625+')" />').join('');
 const waves=Array.from({length:25},(_,n)=>'<path d="M-20 '+(94+n*3.8)+' C110 '+(140+n*2)+' 185 '+(32+n*6)+' 262 '+(105+n*2)+' S360 '+(65+n*4)+' 440 '+(86+n*2.8)+'"/>').join('');
 return '<svg class="etch" aria-hidden="true" viewBox="0 0 400 180" preserveAspectRatio="xMaxYMid meet" fill="none" stroke="currentColor" stroke-width=".65"><g transform="translate(310 76)"><g class="sun">'+rings+'</g><circle r="48" stroke-width="1.5"/><circle r="44" stroke-dasharray="1 3" stroke-width="4"/><circle r="35"/><path d="M-29 2Q-6 1 0 -30Q7 1 29 2Q6 3 0 30Q-7 3 -29 2" fill="currentColor"/></g><g opacity=".56">'+waves+'</g></svg>'
}
function pass(){
 const n=old.filter(linked).length;
 return btn(engraving()+'<span class="folio">'+label('My wallet')+'<strong>'+(member?n+' of 3 linked':'Your balances')+'</strong><span>'+(member?'View by app':'View account details')+' '+ic('go',16)+'</span></span>','go:wallet','pass')
}
function quick(t,ico,action){return btn('<i>'+ic(ico,23)+'</i>'+t,action,'service')}
function gameRow(k,guide=false){
 const a=apps[k],progress=Number(state.tours[k]||0);
 const target=guide?'tour:'+k:old.includes(k)&&!sample?'visit:'+k:'go:'+k;
 const desc=guide?(progress>=3?'Completed · Replay':progress?'Resume · Step '+(progress+1):'Start · 3 steps'):a[1];
 return btn('<span class="medal '+k+'">'+symbol(k)+'</span><span class="grow"><b>'+a[0]+'</b><small>'+desc+'</small></span>'+(guide?'':old.includes(k)?'<em>'+statusOf(k)+'</em>':'<em>'+score(k)+'</em>')+ic(guide?'book':!sample&&old.includes(k)?'launch':'go',17),target,'launchRow','style="--tint:'+a[3]+'"')
}
function switches(){return '<div class="switch">'+['Apps','Lab'].map((t,n)=>btn(t,'collect:'+n,'switchKey'+conf(collection,n),'aria-pressed="'+(collection===n)+'"')).join('')+'</div>'}
function shelf(guide=false){
 const list=collection?areas.slice(3):old;
 return '<section class="shelf"><div class="row"><h2>'+(collection?'Practice games':guide?'Choose a guide':'Your apps')+'</h2>'+switches()+'</div><div class="library">'+list.map(k=>gameRow(k,guide)).join('')+'</div></section>'
}
function home(){
 return memberPage('Overview','<div class="landing"><section class="topper">'+pass()+'<div class="services">'+quick('Affiliate','invite','go:affiliate')+quick('Bonus','gift','bonus:learn')+quick('Tutorials','book','go:guide')+'</div></section>'+shelf()+
 (old.includes(state.pin)?'<div class="pinned withpin">'+btn(ic('pin')+' '+apps[state.pin][0]+' bonus','bonus:'+state.pin,'find')+btn(ic('compass',20),'discover','find','aria-label="Find activity"')+stampLink()+'</div>':'<div class="pinned">'+btn(ic('compass',18)+' Find activity','discover','find')+stampLink()+'</div>')+'</div>')
}
function walletPage(){
 return memberPage('Wallet','<div class="pageStack">'+label('Account summary')+'<h2 class="serif">Balances by app</h2>'+hint(member?'Each app sets its own redemption rules.':'Your linked balances appear when the hub opens inside Telegram.')+
 '<div class="library">'+old.map(k=>{const a=member?.apps[k];return btn('<span class="medal '+k+'">'+symbol(k)+'</span><span class="grow"><b>'+apps[k][0]+'</b><small>'+(linked(k)?value(a.points)+' '+['points','Hearn Coin','points'][old.indexOf(k)]:member?'Account unavailable':'Sign in via Telegram')+'</small></span>'+ic(linked(k)?'go':'lock'),'account:'+k,'launchRow','style="--tint:'+apps[k][3]+'"')}).join('')+'</div>'+
 btn('How withdrawals work '+ic('info'),'cashHelp','find')+'</div>')
}
function account(k){
 const a=member?.apps[k];
 ask(apps[k][0],(linked(k)?row(k==='hear'?'Hearn Coin':'Points',value(a.points))+(k!=='pald'?row(k==='hear'?'Hearn Cash':'Waiz Cash',value(a.cash)):hint('Check Blue in Redeem. Other items and account value may be ineligible.')):hint(member?'No balance could be verified here. Check the account in the original app.':'Your account appears only after a verified Telegram launch.'))+hint('Use the original app to check its current minimum, fees and withdrawal history.')+(memberLink(k)||btn('View tutorial','tour:'+k)))
}
function guidePage(){
 const n=areas.filter(k=>state.tours[k]===3).length;
 return memberPage('Tutorials','<div class="pageStack"><div class="lessonIntro">'+label('Practice guides')+'<h2 class="serif">'+n+' of 6 complete</h2>'+progress(n,6)+hint('Resume anytime or replay a guide. Open an app’s full tutorial for its current rewards and rules.')+'</div>'+shelf(true)+'</div>')
}
function tutorial(k,step){
 const part=step??(state.tours[k]===3?0:state.tours[k]||0);
 const [t,detail]=tours[k][part];
 ask('Practice guide',label('Step '+(part+1)+' of 3')+progress(part+1,3)+'<h2>'+t+'</h2><p>'+detail+'</p><div class="two">'+btn(part?'Previous':'All guides',part?'step:'+k+(part-1):'go:guide')+btn(part<2?'Next':'Finish','step:'+k+(part+1),'primary')+'</div>'+memberLink(k,'tutorial','Full app tutorial','ghost'))
}
function choices(sel,prefix){
 return '<div class="three">'+old.map(k=>btn(apps[k][0],prefix+':'+k,'opt'+conf(sel,k),'aria-pressed="'+(sel===k)+'"')).join('')+'</div>'
}
function bonus(k){
 const [title,body]=bonusInfo[k],n=member?.apps[k]?.claims;
 const info=Number.isInteger(n)?row({learn:'Custom bonuses claimed',hear:'Bonus cards claimed',pald:'Ad bonus records'}[k],value(n)):'';
 ask('Bonus',choices(k,'bonus')+label('Where to find it')+'<h2>'+title+'</h2><p>'+body+'</p>'+info+hint('The app checks availability and credits completed tasks.')+'<div class="two">'+btn(ic('pin',16)+(state.pin===k?'Unpin':'Pin to home'),'bonusPin:'+k)+(memberLink(k)||btn('Practice guide','tour:'+k,'primary'))+'</div>')
}

const captions={
 learn:['Try a short math challenge with me. Can you master all three topics?','Have a minute? Pick one lesson and try the worked examples.'],
 hear:['Challenge my timing in Pulse. Which track will you pick?','Try a song and follow the notes across four lanes.'],
 pald:['Play Pair Peek with me. Can you beat my move count?','Try one memory board. Find eight matching pairs at your own pace.']
};
function affiliatePage(){
 const url=member?.apps[invite]?.invite,ok=safeTG(url),refs=member?.apps[invite]?.referrals;
 return memberPage('Affiliate','<div class="pageStack">'+label('Personal invitations')+'<h2 class="serif">Make an invite</h2>'+choices(invite,'affiliate')+(Number.isInteger(refs)?row('Recorded referrals', value(refs)):'')+
 '<section class="noteCard"><div class="row">'+label('Message '+(copyType+1)+' / 2')+btn('Change '+ic('reset',15),'swapText','text')+'</div><p>'+captions[invite][copyType]+'</p><small>'+(ok?(invite==='hear'?'Your Telegram ID appears in this invite.':'Includes your personal referral link.'):member?'Personal link unavailable. Open this app to check.':'Telegram sign-in required for a personal link.')+'</small></section>'+
 '<div class="two">'+btn(ic('copy')+(ok?'Copy invite':'Copy text'),'copyInvite','primary')+btn(ic('info')+' Rules','rules')+'</div>'+
 '<div class="two">'+btn(ic('compass',18)+' Results','refResults','find inviteStats')+btn('Promoters '+ic('go',15),'promoters','find inviteStats')+'</div>'+'</div>')
}
function affiliateRules(){
 const desc={learn:'A Learnify member code identifies the inviter.',hear:'The signed launch carries the inviter’s Telegram ID. The link reveals that ID to its recipient.',pald:'A PaldEarn profile code identifies the inviter on a new registration.'};
 ask('Invite rules','<p>'+desc[invite]+'</p>'+hint('Share with people who want an invitation. Your app decides eligibility and credit. A copied message or click alone earns nothing. Disclose any referral benefit.')+btn('Got it','close','primary'))
}
function copyInvite(){
 const url=member?.apps[invite]?.invite;
 const copy=captions[invite][copyType]+(safeTG(url)?'\nI may receive a referral benefit.\n'+url:'');
 function manual(){
  ask('Copy manually','<textarea readonly aria-label="Invite text" id="copyText"></textarea>'+btn('Close','close','primary'));
  $('copyText').value=copy;$('copyText').select()
 }
 if(!navigator.clipboard?.writeText){manual();return}
 navigator.clipboard.writeText(copy).then(()=>say(safeTG(url)?'Personal invite copied':'Text copied without a referral link'),manual)
}
function fitPopup(){
 const pop=$('pop'),box=pop.firstElementChild;if(!box||!pop.open)return;
 box.style.zoom=1;
 const h=pop.clientHeight-parseFloat(getComputedStyle(pop).paddingTop)*2-2;
 if(box.scrollHeight>h)box.style.zoom=Math.min(1,h/box.scrollHeight)
}
function memberAction(act,k){
 switch(act){
 case 'display':settings();break;
 case 'sync':$('pop').close();location.reload();break;
 case 'visit':ask(apps[k][0],(memberLink(k)||hint(!member?'Reopen this hub from Telegram to connect.':'Launch is unavailable right now.'))+btn('Practice locally','go:'+k)+(memberLink(k,'tutorial','Full app tutorial','ghost')||btn('Practice tutorial','tour:'+k)));break;
 case 'account':account(k);break;
 case 'cashHelp':ask('Withdrawals','<p>Open the app that holds the reward. In its wallet or Redeem screen, check eligibility, fees and the final amount before confirming.</p>'+hint('This overview cannot move money or convert balances. Each app keeps its own request history.')+btn('Got it','close','primary'));break;
 case 'swapText':copyType=1-copyType;draw();break;
 case 'rules':affiliateRules();break;
 case 'copyInvite':copyInvite();break;
 case 'refResults':ask('Referral results',label('Recorded by app')+old.map(id=>row(apps[id][0],value(member?.apps[id]?.referrals))).join('')+hint('These are referral records. Eligibility and commissions are calculated separately in each app. The same person can appear in more than one app.')+btn('Done','close','primary'));break;
 case 'promoters':ask('Promoters','<p>Manage community campaigns and agent links separately from personal invites.</p>'+hint('Use the Promoters bot to check your membership, rules and campaign results.')+(ext('Open Promoters',member?.promoters)||btn('Close','close','primary')));break;
 case 'affiliate':invite=k;draw();break;
 case 'bonus':bonus(k);break;
 case 'bonusPin':state.pin=state.pin===k?null:k;save();$('pop').close();draw();say(state.pin?'Bonus shortcut pinned to home':'Shortcut removed');break;
 case 'tour':tutorial(k);break;
 case 'step':{
  const id=k.slice(0,-1),n=Number(k.slice(-1));state.tours[id]=n;save();
  if(page==='guide')draw();
  if(n<3)tutorial(id,n);
  else ask('Guide complete',hint('You can replay these steps any time.')+(memberLink(id)||btn('Practice now','go:'+id,'primary'))+btn('Other guides','go:guide'));
  break}
 case 'discover':ask('What sounds good?',hint('Choose a mood to compare two activities.')+['A quick challenge','A slower pace','Solve a puzzle'].map((name,i)=>btn(name,'mood:'+i)).join(''));break;
 case 'mood':ask('Your picks',[['hear','pald'],['sleep','learn'],['trace','fuse']][Number(k)].map(x=>gameRow(x)).join('')+btn('Choose again','discover'));break;
 case 'collect':collection=Number(k);draw();break;
 case 'dock':$('pop').close();return false;
 default:return false
 }
 return true
}




"use strict";
// Local inn simulation. No network, wallet or verification operations live here.
const moonTiers = [[0,10,'New moon'],[1000,11,'Crescent'],[2000,12,'Half moon'],[5000,13,'Full moon']];
const moonBook = [
 ['Dream Pillow',100000,12,6,'Cotton',1],
 ['Star Lantern',200000,20,10,'Shell',1],
 ['Sleeping Crown',300000,28,14,'Feather',2]
];
// Fractional positions leave a gutter around each hand-placed collectible.
function innArt(n){
 const x=[2.9,50,96.2][n%3], y=[2.7,50.1,97][Math.floor(n/3)];
 return '<span class="plush tokenArt" aria-hidden="true" style="background-position:'+x+'% '+y+'%"></span>'
}
function nightSave(){
 const sl=state.sl;
 return sl.orders??={count:0,bag:[2,0,0,1],active:null,delivered:0,lp:0,xp:0,receipt:null};
}
const countView=n=>n.toLocaleString('en-US');
const factorName=t=>(t/10).toFixed(2)+'×';
function tierFor(n){
 const i=moonTiers.reduce((j,[threshold],k)=>n>=threshold?k:j,0);
 const [start,t,name]=moonTiers[i], next=moonTiers[i+1];
 return {i,start,t,name,next,progress:next?(n-start)/(next[0]-start):1};
}
const lpText=n=>(n/1000000).toFixed(3)+' LP';
function quoteFor(n,item){
 const base=moonBook[item][1],t=tierFor(n).t,bonus=base/10*(t-10);
 return {count:n,item,t,base,bonus,total:base+bonus};
}
// Verified totals can only originate in a successful Telegram projection. The
// simulator has its own number, even for a member with real credited units.
function memberCount(){
 const n=member?.moon?.verified;
 return Number.isSafeInteger(n)&&n>=0?n:null
}
function moonRibbon(){
 const m=nightSave(),live=memberCount(),n=live??m.count,{next,t,progress:frac}=tierFor(n);
 return btn(plush(2)+'<span class="mooncop"><span><b>'+factorName(t)+' orders</b><small>'+(live===null?'Demo':'Verified')+' · '+countView(n)+(next?' / '+countView(next[0]):' · MAX')+'</small></span><i><em style="width:'+100*frac+'%"></em></i></span>'+ic('go',16),'moon','moonbar','aria-label="Rewarded video milestones and order multiplier"')
}
function moonDialog(title,html,kind='moon'){
 ask(title,html);$('pop').dataset.skin=kind;fitPopup()
}
function trackMoon(live=memberCount()!==null){
 const m=nightSave(),n=live?memberCount():m.count;
 if(n===null)return trackMoon(false);
 const {i,t,name,next}=tierFor(n);
 const steps=moonTiers.map(([v,f,s],j)=>'<div class="'+(j<=i?'earned ':'')+(i===j?'now':'')+'" '+(i===j?'aria-current="step"':'')+'><i class="phase phase'+j+'"></i><strong>'+factorName(f)+'</strong><small>'+countView(v)+'</small></div>').join('');
 moonDialog('Moon phases',
 '<div class="moonhero">'+label(live?'Lifetime · Verified videos':'Practice · Sample watches')+
 '<strong>'+factorName(t)+'</strong><b>'+name+' · '+countView(n)+'</b><small>'+(next?countView(next[0]-n)+' more to '+factorName(next[1]):'Highest level reached')+'</small></div>'+
 '<div class="phases">'+steps+'</div>'+
 hint((member&&!live&&memberCount()===null?'Verified progress unavailable. ':'')+'Each verified SlumberLoot rewarded video counts once. New funded orders use the unlocked rate. Withdrawals need no level. Demo LP has no cash value.')+
 (live?btn('Try the practice calculator','moonDemo'):btn('Test the milestones','moonLab'))+
 btn('Practice Dream Orders','orders','primary'))
}
function moonLab(){
 const m=nightSave(),n=m.count,q=quoteFor(n,0),active=m.active;
 moonDialog('Try a milestone',label('Practice only · No ads or payouts')+
 '<div class="quote"><div class="row"><b>Sample watches</b><strong>'+countView(n)+'</strong></div>'+row('New rate',factorName(q.t))+row('Pillow • base + bonus',lpText(q.total))+'</div>'+
 hint('Choose a sample count or add one to test the next unlock. This never changes verified totals.')+
 '<div class="samples">'+[0,999,1999,4999].map(v=>btn(countView(v),'previewCount:'+v,'ghost'+conf(v,n))).join('')+'</div>'+
 btn(n===5000?'Top level reached':'Add 1 sample watch','previewCount:'+Math.min(5000,n+1),'primary',n===5000?'disabled':'')+
 (active?hint('Current order stays at '+factorName(active.t)+' · '+lpText(active.total)+'.'):'')+
 '<div class="two">'+btn('Moon phases','moonDemo')+btn('Orders','orders')+'</div>')
}
function orders(){
 const m=nightSave(),a=m.active;
 if(a)return orderPage(a.item);
 moonDialog('Dream Orders',label('Practice · '+factorName(tierFor(m.count).t)+' new orders')+
 '<div class="row resource"><b>'+lpText(m.lp)+' demo</b><span>'+m.xp+' XP · '+m.delivered+' sent</span></div>'+
 moonBook.map(([name],i)=>btn(innArt(i)+'<span class="grow"><b>'+name+'</b><small>'+lpText(quoteFor(m.count,i).total)+' · '+(canCraft(i)?'Ready to craft':'Needs supplies')+'</small></span>'+ic('go'),'inspectOrder:'+i,'orderpick')).join('')+
 '<div class="two">'+btn('Supplies','supplies')+btn('Order rate','moonDemo')+'</div>'+
 (m.receipt?btn('View last receipt','lastOrder','text'):hint('Practice Loot Points (LP) have no cash value.')))
}
function canCraft(item){const m=nightSave();return m.bag[item]>=2&&m.bag[3]>=moonBook[item][5]&&(item!==2||state.sl.upgrade.some(Boolean))}
function supplies(){
 const b=nightSave().bag;
 moonDialog('Room supplies',hint('A happy guest leaves two materials from their room. Each checkout adds one thread. A perfect match gives two threads.')+
 rooms.map(([place,like],i)=>row(place+' · '+like,b[i]+' '+moonBook[i][4])).join('')+row('Thread',b[3])+
 hint('Upgrade any room to craft a crown. Spend Stardust on pillows under Rooms.')+
 '<div class="two">'+btn('Orders','orders')+btn('Return to inn','close','primary')+'</div>')
}
function orderPage(i){
 const m=nightSave(),a=m.active,q=a||quoteFor(m.count,i),[name,,dust,xp,material,thread]=moonBook[q.item];
 const ok=canCraft(q.item),locked=q.item===2&&!state.sl.upgrade.some(Boolean);
 moonDialog(name,label(a?'Practice · Accepted at '+factorName(a.t):'Funded order preview · Practice')+
 '<div class="quote">'+row('Base',lpText(q.base))+row(factorName(q.t)+' bonus','+'+lpText(q.bonus))+row('Total',lpText(q.total))+'</div>'+
 row(material+' '+m.bag[q.item]+'/2','Thread '+m.bag[3]+'/'+thread)+
 hint((locked?'Upgrade any room first. ':!ok?'Check supplies to find materials. ':'')+'Also gives '+dust+' Stardust and '+xp+' XP. Only the LP gets a boost.')+
 (!a?btn('Accept at '+factorName(q.t),'takeOrder:'+i,'primary',locked?'disabled':''):ok?btn('Craft & deliver','deliverOrder','primary'):btn('Find materials','supplies','primary'))+
 '<div class="two">'+btn(a?'Return to inn':'Other orders',a?'close':'orders')+btn(a?'Check rate':'Supplies',a?'moonDemo':'supplies')+'</div>'+
 (a?btn('Release order','dropOrder','text'):''))
}
function orderReceipt(){
 const m=nightSave(),r=m.receipt;
 if(!r)return orders();
 const [name,,dust,xp]=moonBook[r.item];
 moonDialog('Delivered',label('Practice receipt · '+pad(m.delivered))+'<div class="parcel">'+innArt(r.item)+'<b>'+name+'</b></div>'+
 row('Base',lpText(r.base))+row('Locked at '+countView(r.count)+' · '+factorName(r.t),'+'+lpText(r.bonus))+row('Practice total',lpText(r.total))+
 hint('+'+dust+' Stardust · +'+xp+' XP. Demo points stay on this device.')+btn('Back to inn','close','primary')+btn('Next order','orders'))
}
function roomSupplies(sl){
 const m=nightSave();
 sl.guests.forEach((r,j)=>{if(guests[(sl.nights*2+j)%6][1]===rooms[r][1])m.bag[r]+=2});
 m.bag[3]+=sl.night.happy===2?2:1;
}
function moonEvent(act,i){
 if(page!=='sleep')return false;
 const m=nightSave();
 switch(act){
 case 'moon':trackMoon();break;
 case 'moonDemo':trackMoon(false);break;
 case 'moonLab':moonLab();break;
 case 'previewCount':
    if([0,999,1999,4999].includes(i)||i===m.count+1&&i<=5000){m.count=i;save();draw()}
    moonLab();break;
 case 'orders':orders();break;
 case 'supplies':supplies();break;
 case 'inspectOrder':orderPage(i);break;
 case 'takeOrder':
    if(!m.active&&moonBook[i]&&(i!==2||state.sl.upgrade.some(Boolean)))m.active=quoteFor(m.count,i);
    save();draw();orders();break;
 case 'dropOrder':moonDialog('Release order?',hint('No supplies will be spent. Your next order uses the current rate.')+btn('Keep order','orders','primary')+btn('Release','dropConfirmed'));break;
 case 'dropConfirmed':m.active=null;save();draw();orders();break;
 case 'deliverOrder':{
    const a=m.active;
    if(!a||!canCraft(a.item)){orders();break}
    const [,,dust,xp]=moonBook[a.item];
    m.bag[a.item]-=2;m.bag[3]-=moonBook[a.item][5];
    m.lp+=a.total;m.xp+=xp;m.delivered++;state.sl.stars+=dust;
    m.receipt=a;m.active=null;save();draw();orderReceipt();break}
 case 'lastOrder':orderReceipt();break;
 default:return false
 }
 return true
}

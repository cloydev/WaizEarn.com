'use strict'
window.TraceDispatch=function({account,header,icon,caseIcon,entry,primary,fine,esc,run,show,view,notify,tick,sideWins}){
 let selected=-1,revision=0,pending=false
 const seals=['','Parcel','Lantern','Tram','Crane']
 const emblems=[0,1,2,0,3]
 const line=(art,label,sub,key)=>entry(art,label,sub,'data-view="'+key+'"')
 function bonus(){
  const a=account(),d=a.dispatch,r=a.ride
  return header('Bonus')+'<div class="stack">'+
   line(caseIcon(1),'Depot Dispatch',d.tickets>=100?'Open vault · +800 Points':d.sent===4?'Done today · '+d.tickets+' tickets':'Match seals · '+d.sent+'/4 sent today','dispatch')+
   line(icon('tram'),'Tram 50',r.claimed?'Ride complete · +100 Points':a.tram+' / 50 weekly stamps · +100 Points','crew')+
   line(icon('friends'),'Detective duo',a.partner.claimed?'Bonus collected':'Two first badges · +250 Points','partner')+
   line(caseIcon(6),'Extra games',sideWins().length+'/2 today · Harbor Scout','extras')+
   line(icon('present'),'Sponsor stop',Object.keys(a.sponsors.blocks).length?'Optional · Up to 10 daily':'View bonus rules','sponsors')+'</div>'+
   fine('Optional bonuses · Game balances only.')
 }
 function invite(){
  return (account().link?'<button class="nx-quiet" data-invite>Copy invite link</button>':'')+
    fine('A new detective must open your link first. Both need 12 wins. Invites are optional.')
 }
 function depot(){
  const d=account().dispatch
  selected=-1;revision=d.revision
  const cells=Array.from(d.tiles,(n,i)=>+n?'<button data-seal="'+i+'" data-kind="'+n+'" aria-pressed="false" aria-label="'+seals[n]+' '+(i+1)+'">'+caseIcon(emblems[n])+'</button>':'<span></span>').join('')
  return header('Depot Dispatch')+
   '<div class="dp-track"><b>'+d.sent+'/4 delivered</b><button class="dp-lesson" data-view="lesson" data-num="5">▶ How to play</button></div>'+
   (!+account().settings.dispatch?fine('The depot is paused. Your tickets are saved.'):d.sent===4?
     '<div class="nx-ticket"><small>ALL ABOARD</small><strong>+20 tickets</strong><span>Next delivery at midnight in Manila</span></div>':
    '<div class="dp-crate">'+cells+'</div><p class="dp-hint" aria-live="polite">Tap two identical icons. Match the same gold pair to deliver.</p>')+
   '<button class="dp-vault" data-view="ticket">'+caseIcon(8)+'<span><b>Ticket vault · 800 Points</b><progress value="'+Math.min(100,d.tickets)+'" max="100"></progress><small>'+(d.tickets>=100?'Ready to open':d.tickets+'/100 tickets · +5 per delivery')+'</small></span><strong>›</strong></button>'
 }
 function pass(){
  const p=account().passes
  return header('Souvenir pass')+'<div class="nx-ticket"><small>ISSUED · Nº '+p.latest+'</small><strong>Midnight District</strong><span>@'+esc(account().username)+' · '+p.n+' collected</span></div>'+
   fine('Your collectible pass is saved to this account. It has no cash value or ranking advantage.')+primary('View prize desk','data-view="redeem"')
 }
 function vault(){
  const d=account().dispatch
  return header('Ticket vault')+'<section class="nx-ticket"><small>'+d.chests+' OPENED</small><strong>800 Points</strong><span>'+d.tickets+' tickets saved</span></section>'+
    fine('Each delivery earns 5 tickets. Save 100 to open the vault. Tickets carry over. No spin, ads or invites required.')+
    (d.tickets>=100?primary('Use 100 tickets','data-chest'):primary(d.sent===4?'Back to bonuses':'Play Depot Dispatch',d.sent===4?'data-view="bonus"':'data-view="dispatch"'))
 }
 const ads={monetag:'Monetag video',video:'AdsGram video',task:'AdsGram task'}
 function sponsors(){
  const s=account().sponsors,keys=Object.keys(s.blocks),v=s.videos>=1000?11:10
  return header('Sponsor stop')+'<div class="dp-track"><b>'+s.today+'/10 today</b><span>'+(v===11?'1.10×':'1×')+' video</span></div>'+
   '<div class="stack">'+Object.entries(ads).map(([k,n],i)=>entry(caseIcon([0,2,1][i]),n,!keys.includes(k)?'Unavailable':('+'+(k==='task'?10:v)+' Points · '+(k==='monetag'?'Video':'Once daily')),keys.includes(k)&&s.today<10?'data-sponsor="'+k+'"':'disabled',keys.includes(k)?'→':'—')).join('')+
   '</div><div id="sponsorTask"></div>'+fine(s.videos+' verified videos · After 1,000, future videos give 11 instead of 10 Points. Tasks stay at 10. Only confirmed rewards count. No effect on rank.')
 }
 const scripts={}
 function sdk(key,id){
  const name=key==='monetag'?key:'adsgram'
  if(!scripts[name])scripts[name]=new Promise((ok,no)=>{
   const el=document.createElement('script')
   el.src=name==='monetag'?'https://libtl.com/sdk.js':'https://sad.adsgram.ai/js/sad.min.js'
   if(name==='monetag'){el.dataset.zone=id;el.dataset.sdk='show_'+id}
   el.onload=ok;el.onerror=()=>{delete scripts[name];no(Error('Sponsor unavailable. Try later.'))}
   document.head.append(el)
  })
  return scripts[name]
 }
 async function verify(n){
  for(const ms of [600,1600,3600]){
   await new Promise(ok=>setTimeout(ok,ms))
   if(view()!=='sponsors')return
   await run('state')
   if(account().sponsors.today>n){show('sponsors');notify('Confirmed · Check Wallet');return}
  }
  notify('Awaiting confirmation. Check Wallet later.')
 }
 async function sponsor(k){
  const s=account().sponsors,id=s.blocks[k]
  if(!id)return
  await sdk(k,id)
  if(view()!=='sponsors')return
  const r=await run('sponsor',{placement:k})
  if(view()!=='sponsors')return
  if(k==='task'){
   const el=document.createElement('adsgram-task')
   el.dataset.blockId=id
   el.innerHTML='<span slot="reward">10 Points</span><b slot="button">Start</b><b slot="claim">Claim</b><b slot="done">Done</b>'
   el.addEventListener('reward',()=>verify(s.today).catch(e=>notify(e.message)),{once:true})
   for(const name of ['onError','onBannerNotFound','onTooLongSession'])el.addEventListener(name,()=>notify('No task available.'))
   document.querySelector('#sponsorTask').replaceChildren(el)
   return
  }
  if(k==='monetag')await window['show_'+id]({ymid:r.receipt})
  else await window.Adsgram.init({blockId:id}).show()
  await verify(s.today)
 }
 async function act(btn){
  if(pending)return
  const b=btn.dataset
  if('invite' in b){
   const link=new URL(account().link,location.href).href
   try{await navigator.clipboard.writeText(link);notify('Invite link copied')}
   catch{const i=document.createElement('input');i.readOnly=true;i.value=link;i.className='nx-quiet';i.setAttribute('aria-label','Invite link');btn.replaceWith(i);i.select()}
   return
  }
  if('sponsor' in b){
   pending=true
   try{await sponsor(b.sponsor)}catch(e){notify(e instanceof Error?e.message:'Sponsor unavailable.')}finally{pending=false}
   return
  }
  const d=account().dispatch,idx=+b.seal,key=view()
  if('seal' in b){
   tick()
   const prev=document.querySelector('[data-seal][aria-pressed="true"]')
   if(prev)prev.setAttribute('aria-pressed','false')
   if(selected===idx){selected=-1;return}
   if(selected<0||d.tiles[selected]!==d.tiles[idx]){
    selected=idx;btn.setAttribute('aria-pressed','true')
    document.querySelector('.dp-hint').textContent='Now tap the other '+seals[d.tiles[idx]].toLowerCase()+'.'
    return
   }
  }
  pending=true
  try{
   const result=await run('chest' in b?'chest':'merge','chest' in b?{revision}:{revision,a:selected,b:idx})
   if(view()===key){
    show('dispatch')
    if(result.message)notify(result.message)
    else{
     const tile=document.querySelector('[data-seal="'+idx+'"]')
     tile?.focus({preventScroll:true})
     if(!document.documentElement.classList.contains('still')&&!matchMedia('(prefers-reduced-motion:reduce)').matches)
       tile?.animate([{transform:'scale(.8) rotate(-9deg)'},{transform:'scale(1.1)'},{transform:'none'}],{duration:285,easing:'ease-out'})
    }
   }
   tick()
  }catch(err){
   await run('state')
   if(view()===key){show('dispatch');notify(err.message)}
  }finally{pending=false}
 }
 return {bonus,invite,act,views:{dispatch:depot,ticket:vault,sponsors,pass}}
}

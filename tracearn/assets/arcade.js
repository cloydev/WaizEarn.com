/* Tracearn • visual cases. All playable artwork, particles and audio run locally. */
(()=>{
'use strict'
const NS='http://www.w3.org/2000/svg'
const svg=(tag,attrs={})=>{const n=document.createElementNS(NS,tag);for(const [a,b] of Object.entries(attrs))n.setAttribute(a,b);return n}
const list=[
 ['Harbor crane','Move the claw. Lift the glowing prize.','claw'],
 ['Parcel rush','Slide each parcel to its matching dock.','parcel'],
 ['Night express','Turn the rails to connect both lights.','tram'],
 ['Lantern echo','Tap the lanterns in the glowing order.','lantern'],
 ['Vault 17','Stop the needle inside the gold arc.','vault'],
 ['The hidden bells','Wipe away the mist. Find three bells.','lens'],
 ['River run','Steer the boat through the three lanterns.','boat']
]
const assetsBase=new URL('./',document.currentScript.src||location.href)
const art={canal:new URL('canal.webp',assetsBase).href,detective:new URL('depot.webp',assetsBase).href}
const point=(x,y)=>`translate(${x} ${y})`
const use=(id,x=0,y=0,k=1,angle=0)=>`<use href="#ta-${id}" transform="translate(${x} ${y}) rotate(${angle}) scale(${k})"/>`
const steel='url(#ta-metal)',gold='url(#ta-gold)',violet='url(#ta-violet)'
const ring=(x,y,r,c,w)=>`<circle cx="${x}" cy="${y}" r="${r}" fill="none" stroke="${c}" stroke-width="${w}"/>`
const plate=(x,y,w,h,r=14)=>`<rect x="${x}" y="${y+3}" width="${w}" height="${h}" rx="${r}" fill="#070517" stroke="#81748d" stroke-width="1.5"/><rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="url(#ta-glass)" stroke="#c6b6e6" stroke-opacity=".5" stroke-width="1.2"/>`
const names=['Star','Moon','Heart']
const tones=['#ffcc62','#77f5ed','#ff7eaf']
const symbols=['star','moon','heart']
const parts=(n,fn)=>Array.from({length:n},(_,i)=>fn(i)).join('')
function defs(){
 const grad=(id,colors,attrs='x2=".78" y2=".85"')=>`<linearGradient id="ta-${id}" ${attrs}>${colors.split(' ').map((c,i,all)=>`<stop offset="${i/(all.length-1)}" stop-color="#${c}"/>`).join('')}</linearGradient>`
 return `<defs>
 ${grad('metal','626581 fdfcff 9696b2 eee9ff 545678 27253e a593c6 ffffff')}
 ${grad('chrome','38304e b1acc3 ffffff 78788c 383449 898395 f4e4ff 50436d','x2="1" y2="0"')}
 ${grad('gold','a34e20 ffcc56 fffada ffd875 cf731a 984212 ffdb72')}
 ${grad('brass','663108 ed8417 ffd059 fffcca feaf26 9a4112 b95107 ffd163','x2="1" y2="0"')}
 ${grad('violet','4b1394 d28cff 8e38ff 421089 1b0633 b75dff')}
 ${grad('glass','605777 2d2947 19162b 120e22 37314a','x2=".15" y2="1"')}
 ${grad('burgundy','fb8a68 c43155 751236 260e29')}
 ${grad('aqua','edffff 8efbf6 19cccd 0a627b 98ffff')}
 ${grad('pink','ffe3fa ff94ce ff448a 9b1248 f788c7')}
 ${grad('crate','ffe3a0 d18a49 983a27 542133')}
 ${grad('gem','e7dfff fac3ff a25ffd 4c1eb3 25134f')}
 <radialGradient id="ta-light"><stop stop-color="#fff7b4" stop-opacity=".93"/><stop offset=".3" stop-color="#ffc046" stop-opacity=".54"/><stop offset="1" stop-color="#ff8216" stop-opacity="0"/></radialGradient>
 <radialGradient id="ta-lilac"><stop stop-color="#ecd0ff"/><stop offset=".27" stop-color="#ab6eff" stop-opacity=".6"/><stop offset="1" stop-color="#8039ed" stop-opacity="0"/></radialGradient>
 <g id="ta-star"><path d="M0-32Q6-6 30 0Q6 5 0 32Q-6 6-30 0Q-6-5 0-32Z" fill="${gold}" stroke="#fff5ca" stroke-width="2"/><path d="M0-21Q3-3 17 0Q2 3 0 18Z" fill="#fff8c4"/></g>
 <g id="ta-moon"><path d="M4-29A30 30 0 1 0 29 11A25 25 0 0 1 4-29" fill="url(#ta-aqua)" stroke="#adf7ff" stroke-width="2"/></g>
 <g id="ta-heart"><path d="M0 28C-4 24-38 5-29-16Q-19-36 0-18Q19-36 29-16C38 4 6 24 0 28Z" fill="url(#ta-pink)" stroke="#ffb4da" stroke-width="2"/><path d="M-23-10Q-19-22-10-18" stroke="white" stroke-width="4" fill="none" stroke-linecap="round"/></g>
 <g id="ta-bell">
 ${ring(0,-32,8,gold,5)}<circle r="9" cy="26" fill="${gold}" stroke="#7a380d" stroke-width="2"/>
 <path d="M-34 24C-34 14-24 15-23-4Q-22-29 0-29T23-4C24 15 34 14 34 24Q2 34-34 24Z" fill="url(#ta-brass)" stroke="#ffe298" stroke-width="1.5"/>
 <path d="M-27 13Q0 20 27 13M-33 23Q0 32 33 23" stroke="#5c2216" stroke-width="2" fill="none"/>
 <path d="M-30 18Q0 26 30 18" stroke="${gold}" stroke-width="4" fill="none"/>
 <path d="M-17 3Q-17-16-10-18" fill="none" stroke="#fffadd" stroke-linecap="round" stroke-width="3" opacity=".9"/>
 ${use('star',3,-1,.36)}
 </g>
 <g id="ta-parcel">
 <path d="M-37-18L0-36L37-18V19L0 38L-37 19Z" fill="url(#ta-crate)" stroke="#f0b07c" stroke-width="1.5" stroke-linejoin="round"/>
 <path d="M-37-18L0-36L37-18L0 0Z" fill="#ffcf88"/><path d="M0 0L37-18V19L0 38Z" fill="#813b29"/>
 <path d="M-19-27L19-9V28M19-27L-19-9V28" fill="none" stroke="${violet}" stroke-width="8"/>
 <circle cy="4" r="16" fill="${gold}"/><circle cy="4" r="13" fill="#351238"/>${use('star',0,4,.36)}
 </g>
 <g id="ta-lens" stroke-linecap="round">
 <path d="M17 17L37 37" stroke="${steel}" stroke-width="14"/><path d="M26 26L37 37" stroke="${violet}" stroke-width="13"/>
 <circle cx="-5" cy="-5" r="27" fill="#371a6399" stroke="${steel}" stroke-width="9"/>${ring(-5,-5,22,violet,2)}
 <path d="M-22-11Q-18-23-5-23" fill="none" stroke="#fcfcff" stroke-width="4"/>${use('star',2,1,.34)}
 </g>
 <g id="ta-tram">
 <path d="M-16-28L0-43L16-28M-25-42H25" stroke="${steel}" stroke-width="4" fill="none"/>
 <rect x="-34" y="-30" width="68" height="62" rx="13" fill="url(#ta-burgundy)" stroke="${gold}" stroke-width="3"/>
 <rect x="-27" y="-23" width="54" height="28" rx="6" fill="#1b2039" stroke="${steel}" stroke-width="2"/>
 <path d="M-25-20H-3L-24 0M3-20H24L4-2" fill="#adcbff77"/><path d="M0-23V5M-34 9H34" stroke="${gold}" stroke-width="3"/>
 <path d="M-17 32L-27 43M17 32L27 43" stroke="${steel}" stroke-width="6"/>
 ${[-21,21].map(x=>`<circle cx="${x}" cy="19" r="16" fill="url(#ta-light)"/><circle cx="${x}" cy="19" r="5" fill="#ffffcc"/>`).join('')}
 ${use('star',0,18,.27)}
 </g>
 <g id="ta-vault"><circle r="40" fill="${steel}"/><circle r="33" fill="${violet}"/><circle r="26" fill="url(#ta-glass)" stroke="${gold}" stroke-width="2"/>
 ${parts(12,i=>`<path d="M0-23V-18" transform="rotate(${i*30})" stroke="white" stroke-width="2"/>`)}
 <circle r="14" fill="${steel}"/><path d="M0-7V8" stroke="#281842" stroke-width="6" stroke-linecap="round"/></g>
 <g id="ta-lantern">
 <path d="M-4 23V44M4 23V44" stroke="${gold}" stroke-width="4"/>
 <rect x="-19" y="-37" width="38" height="73" rx="7" fill="${gold}"/>
 <rect x="-33" y="-30" width="66" height="60" rx="24" fill="url(#ta-burgundy)" stroke="#ff9e6b" stroke-width="2"/>
 <ellipse rx="23" ry="30" fill="${violet}" stroke="${gold}"/>${use('star',0,0,.62)}</g>
 <g id="ta-claw">
 <path d="M0-42V-24" stroke="url(#ta-chrome)" stroke-width="9"/>
 <path d="M-14-10Q-49 13-17 34M14-10Q49 13 17 34" stroke="${steel}" stroke-width="10" stroke-linecap="round" fill="none"/>
 <rect x="-24" y="-26" width="48" height="24" rx="8" fill="url(#ta-chrome)" stroke="white"/>
 <circle r="12" cy="-12" fill="${violet}" stroke="${gold}" stroke-width="2"/>${use('star',0,-12,.27)}
 </g>
 <g id="ta-boat">
 <path d="M-38 4Q0 10 38 4L25 29H-24Z" fill="url(#ta-burgundy)" stroke="url(#ta-gold)" stroke-width="3" stroke-linejoin="round"/>
 <path d="M-30 11Q0 17 31 11" stroke="#d8d4ff" stroke-width="4" fill="none"/>
 <path d="M0-34V5" stroke="#f9d38d" stroke-width="4"/>
 <path d="M-4-32L-31-3H-4ZM5-26Q24-19 26 0L5-3Z" fill="url(#ta-metal)" stroke="white"/>
 <path d="M-33 31Q-11 37 5 31T35 29" stroke="#91f8ff" stroke-width="3" fill="none"/>
 </g>
 <g id="ta-touch"><path d="M-1 30L-14 13C-18 7-11 3-7 8L-3 12V-5C-3-12 5-12 5-5V4C9 0 13 4 13 6C17 3 20 7 20 9C26 8 27 15 23 26L21 30Z" stroke="#351952" stroke-width="2" fill="#fff8fa"/></g>
 </defs>`
}
const svgIcon=(i)=>`<svg viewBox="-50 -50 100 100" width="48" height="48" aria-hidden="true">${use(list[i][2])}</svg>`
const style=document.createElement('style')
style.textContent=`
.ta {box-sizing:border-box; padding:0; border:1px solid #c8a0ff66;border-radius:28px; color:#fbfaff; background:#110d1e;margin:auto;top:var(--top);bottom:var(--bottom);--free:calc(100dvh - var(--top) - var(--bottom));width:min(450px,96vw,66dvh,calc((var(--free) - 135px)*.83));max-width:98vw;max-height:var(--free);overflow:hidden;box-shadow:0 35px 150px #04020fee;font:16px/1.3 "Segoe UI",sans-serif}
.ta::backdrop{background:rgba(4,2,12,.88);backdrop-filter:blur(8px)}
.ta [hidden]{display:none!important}
.ta *{box-sizing:border-box}
.ta .ta-shell{display:grid;position:relative;isolation:isolate;grid-template-rows:auto auto auto;align-content:space-between}
.ta-bg{position:absolute;inset:0;background-size:255% auto;background-position:51% 58%;z-index:-2;filter:blur(2px)}
.ta-shell:after{content:"";position:absolute;z-index:-1;inset:0;background:linear-gradient(180deg,#0b0715f0,#161025b3 40%,#160c24c4 63%,#0c0b19)}
.ta-toolbar{display:flex;align-items:center;gap:5px;padding:9px 11px 0;justify-content:space-between}
.ta-title{font-family:District,Georgia,serif;font-size:clamp(18px,min(5.7vw,3.6dvh),28px);text-align:center;letter-spacing:-.04em}
.ta-tool,.ta-done button{display:grid;place-items:center;min-height:44px;min-width:44px;border:1px solid #ffffff30;color:#fbf6ff;background:#1c172cba;padding:0;border-radius:50%;cursor:pointer}
.ta-tool svg,.ta-done svg{width:23px;height:23px}
.ta [role=button]{cursor:pointer;outline:none;touch-action:manipulation}
.ta [role=button]:focus-visible{outline:3px solid #fffacd;outline-offset:2px}
.ta button:focus-visible{outline:3px solid #fffacd}
.ta-field{width:100%;height:auto;display:block;overflow:visible;touch-action:none;user-select:none;-webkit-user-select:none;-webkit-tap-highlight-color:transparent}
.ta-belt{min-height:58px;display:grid;justify-items:center;align-content:center;gap:6px;padding:0 12px 14px;text-align:center}
.ta .ta-belt{position:relative;padding-right:80px;padding-left:10px;min-height:63px}
.ta .ta-coach{position:absolute;top:1px;right:10px;min-height:44px;min-width:59px;border:1px solid #ecd0ff63;background:#402957;color:#fff0cb;font:700 14px system-ui;border-radius:16px}
.ta .ta-cue{stroke:#fff5aa;fill:#fff6a311;stroke-width:4;stroke-dasharray:7 5;pointer-events:none;filter:drop-shadow(0 0 4px #e57c36)}
@media(max-height:520px) and (orientation:landscape){
 .ta .ta-belt{padding:0 10px 6px}
 .ta .ta-coach{position:static}
}
.ta-dots{display:flex;gap:7px;justify-content:center}
.ta-dots i{height:7px;width:18px;background:#ffffff30;border-radius:6px}
.ta-dots i.on{background:linear-gradient(90deg,#ffe6a4,#ffb05a);box-shadow:0 0 11px #ffb05170}
.ta-hint{color:#e5ddf5;font-size:clamp(13px,min(3.6vw,2.4dvh),16px);font-weight:500}
.ta-done{position:absolute;inset:0;display:grid;place-items:center;align-content:center;gap:16px;background:#0d071aba;backdrop-filter:blur(6px);z-index:4}
.ta-done b{font:normal 38px Georgia,serif;color:#fff2d9;letter-spacing:-.04em}
.ta-done button{width:66px;height:66px;color:#1b0a29;background:linear-gradient(135deg,#fff3fc,#ce9cff);box-shadow:0 0 40px #c173ff55}
.ta-done button svg{width:31px;height:31px}
.ta-done .ta-relic{width:44%;height:auto;filter:drop-shadow(0 5px 15px #d78dff88)}
.ta-burst{position:absolute;inset:0;pointer-events:none;z-index:5;overflow:hidden}
.ta-burst i{position:absolute;border-radius:30%;transform-origin:center}
.ta-bob{animation:ta-bob 1.9s ease-in-out infinite alternate}@keyframes ta-bob{to{transform:translateY(-5px) rotate(5deg)}}
.ta-halo{transform-box:fill-box;transform-origin:center;animation:ta-pulse 1.5s ease-in-out infinite alternate}
.ta-nudge{animation:ta-nudge 1.55s ease-in-out 3 both}
.ta .is-live{stroke-dasharray:6 8;animation:ta-flow 1.2s linear infinite}
@keyframes ta-flow{to{stroke-dashoffset:-28}}
.ta .ta-belt-light{animation:ta-flow 1.45s linear infinite}
.ta-field .ta-prize{transform-origin:center;transform-box:fill-box;animation:ta-prize 2.3s ease-in-out infinite alternate}
@keyframes ta-prize{to{transform:translateY(-4px) rotate(5deg)}}
.ta .ta-roller{animation:ta-roller 1.45s ease-in-out infinite alternate}
@keyframes ta-roller{to{opacity:.38}}
.ta .ta-beacon{animation:ta-beacon 1.3s linear infinite alternate}
@keyframes ta-beacon{to{opacity:.32}}
.ta [role=button]:active{filter:brightness(1.35)}
.ta .ta-hint{min-height:1.4em}
.ta .ta-dots i{transition:background .16s,box-shadow .3s}
.ta .ta-done b{font-size:clamp(24px,7dvw,36px)}
@media(max-height:480px) and (orientation:landscape){.ta .ta-done{gap:5px}.ta .ta-done .ta-relic{width:26dvh}.ta .ta-done button{width:54px;height:54px}}

@keyframes ta-pulse{to{opacity:.43;transform:scale(.92)}}
@keyframes ta-nudge{0%,100%{opacity:0;transform:translateY(9px)}35%,65%{opacity:1;transform:translateY(-2px)}}
.ta-freeze *{animation-play-state:paused!important}
@media(prefers-reduced-motion:reduce){.ta *{animation:none!important;transition:none!important}.ta-nudge{display:none}}
@media(max-height:520px) and (orientation:landscape){
.ta{width:min(96vw,calc(var(--free)*1.32));border-radius:16px}
.ta .ta-shell{grid-template-columns:1fr min(58vw,calc(var(--free)*.74));grid-template-rows:auto 1fr;align-items:center}
.ta-field{grid-column:2;grid-row:1/3}
.ta-toolbar{display:flex;flex-wrap:wrap;justify-content:center}
.ta-title{order:-1;width:100%}.ta-belt{align-content:center}
}
`
document.head.append(style)
const library=svg('svg',{width:0,height:0,'aria-hidden':'true',style:'position:absolute;pointer-events:none'})
library.innerHTML=defs()
document.body.append(library)
const glyph=d=>`<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><path d="${d}"/></svg>`
const backIcon=glyph('M15 4L7 12L15 20'),nextIcon=glyph('M4 12H20M13 5L20 12L13 19')
const vol=on=>glyph('M3 9H7L12 5V19L7 15H3Z '+(on?'M16 8Q20 12 16 16 M19 5Q26 12 19 19':'M16 9L22 15M16 15L22 9'))
let sound=true,ac,current=null
function audio(){
 if(!sound)return
 try{if(!ac&&window.AudioContext)ac=new AudioContext();if(ac?.state==='suspended')ac.resume().catch(()=>{})}catch{}
}
function note(hz=440,len=.13,delay=0,type='sine',end=hz){
 if(!ac||!sound||document.hidden)return
 const t=ac.currentTime+delay,o=ac.createOscillator(),v=ac.createGain()
 o.type=type;o.frequency.setValueAtTime(hz,t);o.frequency.exponentialRampToValueAtTime(end,t+len)
 v.gain.setValueAtTime(.0001,t);v.gain.exponentialRampToValueAtTime(.07,t+.008);v.gain.exponentialRampToValueAtTime(.0001,t+len)
 o.connect(v);v.connect(ac.destination);o.start(t);o.stop(t+len+.02)
}
const good=()=>{note(659,.18);note(988,.26,.08)}
const soft=()=>note(320,.12,0,'triangle',125)
const modal=document.createElement('dialog')
modal.className='ta';modal.setAttribute('aria-labelledby','ta-title');modal.setAttribute('aria-describedby','ta-instruction')
document.body.append(modal)
function open(index,onWin,label='Case solved',onExit,onSolved,storyName,variant=0){
 if(current||!list[index])return
 audio()
 const [title,brief,mark]=list[index],reduced=document.documentElement.classList.contains('still')||matchMedia('(prefers-reduced-motion:reduce)').matches
 const moves=[]
 const roundIndex=Math.min(3,Math.max(0,Math.trunc(variant)||0))
 const session={won:false};current=session
 modal.innerHTML=`<div class="ta-shell"><div class="ta-bg"></div>
 <div class="ta-toolbar"><button class="ta-tool" data-exit aria-label="Back to cases">${backIcon}</button><div id="ta-title" class="ta-title">${title}</div><button class="ta-tool" data-sound aria-label="Sound">${vol(sound)}</button></div>
 <svg class="ta-field" viewBox="0 0 360 430" aria-label="${title}" role="group"></svg>
 <div class="ta-belt"><div class="ta-dots"></div><div class="ta-hint" id="ta-instruction" aria-live="polite"></div><button type="button" class="ta-coach" aria-label="Show a hint">Hint</button></div>
 <div class="ta-done" hidden><svg class="ta-relic" viewBox="-50 -50 100 100" aria-hidden="true">${use(mark)}</svg><b aria-live="polite"></b><span class="ta-summary"></span><div class="ta-actions"><button data-exit>Continue ${nextIcon}</button><button data-follow hidden></button></div></div><div class="ta-burst"></div></div>`
 const q=sel=>modal.querySelector(sel),field=q('.ta-field'),ctrl=new AbortController(),signal=ctrl.signal,timers=new Set()
 if(storyName){
  q('#ta-title').textContent=storyName
  field.setAttribute('aria-label',storyName)
 }
 const alive=()=>current===session&&!signal.aborted
 const on=(el,event,fn,opts={})=>el.addEventListener(event,fn,{...opts,signal})
 const later=(fn,ms)=>{const id=setTimeout(()=>{timers.delete(id);if(alive())fn()},ms);timers.add(id);return id}
 const anim=(el,frames,ms,easing='cubic-bezier(.2,.74,.22,1)')=>reduced?null:el.animate(frames,{duration:ms,easing})
 const hint=(s=brief)=>q('.ta-hint').textContent=s
 // Each hint reads the current position. It never plays a move or awards a win.
 let guide
 const coach=read=>{guide=read}
 const clearCue=()=>{
  if(!q('.ta-cue'))return
  field.querySelectorAll('.ta-cue').forEach(el=>el.remove())
  hint()
 }
 on(field,'pointerdown',clearCue,{capture:true})
 on(field,'keydown',clearCue,{capture:true})
 on(q('.ta-coach'),'click',()=>{
  if(session.won)return
  clearCue()
  const move=guide?.()
  if(!move)return
  const [text,...marks]=move
  hint(text)
  for(const [cx,cy,r] of marks){
   const cue=svg('circle',{cx,cy,r,class:'ta-cue','aria-hidden':true})
   field.append(cue)
   anim(cue,[{opacity:.25},{opacity:1}],210)
  }
 })
 function dots(n,total){q('.ta-dots').innerHTML=parts(total,i=>`<i class="${i<n?'on':''}"></i>`)}
 const at=e=>new DOMPoint(e.clientX,e.clientY).matrixTransform(field.getScreenCTM().inverse())
 function bursts(x=180,y=210,n=15){
  if(reduced)return
  const rect=field.getBoundingClientRect(),r=modal.getBoundingClientRect()
  for(let i=0;i<n;i++){
   const p=document.createElement('i'),angle=i*2.4,amp=30+Math.random()*(n>24?175:60)
   p.style.cssText=`left:${rect.left-r.left+x*rect.width/360}px;top:${rect.top-r.top+y*rect.height/430}px;width:${4+i%5}px;height:${4+i%8}px;background:${['#fff5af','#ffbc4d','#fff','#cc8fff','#7affef'][i%5]}`
   q('.ta-burst').append(p)
   const a=anim(p,[{transform:'scale(.2)'},{opacity:1,offset:.36},{opacity:0,transform:`translate(${Math.cos(angle)*amp}px,${Math.sin(angle)*amp+30}px) rotate(${angle}rad)`}],620+Math.random()*400,'cubic-bezier(.08,.65,.5,1)')
   a.onfinish=()=>p.remove()
  }
 }
 const act=(el,label,fn)=>{
   el.setAttribute('role','button');el.setAttribute('tabindex',0);el.setAttribute('aria-label',label)
   on(el,'click',e=>{if(!session.won)fn(e)})
   on(el,'keydown',e=>{if((e.key==='Enter'||e.key===' ')&&!e.repeat){e.preventDefault();if(!session.won)fn(e)}})
 }
 const stop=(event)=>{
  if(!alive())return
  current=null;ctrl.abort();timers.forEach(clearTimeout);modal.getAnimations({subtree:true}).forEach(a=>a.cancel())
  modal.close();modal.innerHTML='';modal.classList.remove('ta-freeze')
  if(session.won)onWin(event?.currentTarget?.hasAttribute("data-follow")===true);else onExit?.()
 }
 function win(){
  if(!alive()||session.won)return
  session.won=true;field.setAttribute('inert','');q('.ta-belt').setAttribute('inert','');q('.ta-toolbar').setAttribute('inert','');q('.ta-done').hidden=false
  q('.ta-done b').textContent=onSolved?.(moves)||label
  anim(q('.ta-done .ta-relic'),[{transform:'translateY(40px) rotate(-18deg) scale(.4)'},{transform:'scale(1.14)',offset:.7},{transform:'scale(1)'}],580)
  bursts(180,152,55)
  ;[523,659,784,1047].forEach((f,i)=>note(f,.39,.09*i))
  q('.ta-done button').focus({preventScroll:true})
 }
 modal.querySelectorAll('[data-exit],[data-follow]').forEach(b=>on(b,'click',stop))
 on(modal,'cancel',e=>{e.preventDefault();stop()})
 const speaker=q('[data-sound]')
 function update(){speaker.setAttribute('aria-pressed',String(sound));speaker.innerHTML=vol(sound)}
 update()
 on(speaker,'click',()=>{sound=!sound;document.dispatchEvent(new CustomEvent('game-sound',{detail:sound}));audio();if(!sound&&ac)ac.suspend().catch(()=>{});update();note(880)})
 on(document,'visibilitychange',()=>modal.classList.toggle('ta-freeze',document.hidden))
 q('.ta-bg').style.backgroundImage='url("'+(index===5?art.detective:index===6?art.canal:new URL(['pier','market','depot','market','pier'][index]+'.webp',assetsBase).href)+'")'
 hint();modal.showModal()
 anim(q('.ta-shell'),[{opacity:.4,transform:'translateY(12px)'},{opacity:1,transform:'none'}],260)
 ;[crane,parcels,tracks,echo,vault,fog,river][index]({q,field,later,on,act,at,anim,hint,dots,bursts,win,alive,reduced,signal,coach,roundIndex,moves})
}
window.TraceArcade={open,list,tick:()=>{audio();note(580,.08,0,'sine',360)},icon:svgIcon,sound:(v)=>{sound=!!v}}


const pad=(x,y,content,r=33,active=false)=>`<g transform="${point(x,y)}"><circle cy="4" r="${r+2}" fill="#0e0718"/><circle r="${r}" fill="${active?violet:'url(#ta-glass)'}" stroke="${steel}" stroke-width="3"/>${ring(0,0,r-4,'#dbb5ff66',1)}${content}</g>`
const arrow=rotation=>`<path d="M-14 0H14M3-12L15 0 3 12" transform="rotate(${rotation})" fill="none" stroke="#fff6ff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>`
const shine=(x,y,r,lav=false)=>`<circle class="ta-halo" cx="${x}" cy="${y}" r="${r}" fill="url(#ta-${lav?'lilac':'light'})"/>`
function crane({moves,roundIndex,coach,q,field,later,on,act,at,anim,hint,dots,bursts,win,reduced}){
 const prizes=['bell','parcel','lens'],x=i=>70+110*i
 let column=1,busy=false,score=0
 const order=[[0,2,1],[2,1,0],[0,1,2],[2,0,1]][roundIndex]
 field.innerHTML=`<rect x="13" y="24" width="334" height="288" rx="24" fill="#1b112955" stroke="${steel}" stroke-width="5"/>
 ${plate(11,15,338,33,13)}${parts(15,i=>`<circle class="ta-beacon" style="animation-delay:-${i*.17}s" cx="${26+22*i}" cy="31" r="4" fill="${i%2?'#d998ff':'#ffda97'}"/>`)}
 <path d="M23 53L23 271M336 77V260" stroke="#fffcff33" stroke-width="6" stroke-linecap="round"/>
 ${plate(9,284,342,28,11)}${parts(18,i=>`<circle r="3" cx="${27+i*18}" cy="298" fill="#ccb7ff"/>`)}
 <g id="ta-target" pointer-events="none">${shine(0,246,73)}${ring(0,246,43,'#ffdb89',2)}<g transform="translate(0 183)"><g class="ta-nudge">${arrow(90)}</g></g></g>
 ${parts(3,i=>`<g data-prize="${i}" transform="${point(x(i),246)}"><circle r="46" fill="transparent"/><g class="item"><g class="ta-prize" style="animation-delay:-${i*.71}s">${use(prizes[i],0,0,.88)}</g></g></g>`)}
 <g id="crane" pointer-events="none"><path stroke="#e5cfff" stroke-dasharray="4 6" stroke-width="2" d="M0 132V206"/><rect x="-6" y="41" width="12" height="42" fill="url(#ta-chrome)"/>
 ${use('claw',0,102,1.18)}</g>
 <rect x="120" y="0" width="120" height="42" fill="transparent" pointer-events="none"/>
 ${parts(3,i=>`<g data-arm="${i}">${pad(84+96*i,368,arrow([180,90,0][i]),i===1?39:31,i===1)}</g>`)}`
 const arm=q('#crane')
 const cable=arm.querySelector('rect'),tool=arm.querySelector('use'),guide=arm.querySelector('path')
 function aim(i){
  if(busy||i===column)return
  const old=column;column=i
  arm.setAttribute('transform',point(x(i),0))
  anim(arm,[{transform:`translateX(${x(old)}px)`},{transform:`translateX(${x(i)}px)`}],145)
  note(390+i*60,.09)
 }
 coach(()=>{
  if(busy||score>=3)return
  const dest=order[score],dir=dest===column?1:dest<column?0:2
  return [dir===1?'Tap down to lift the prize.':'Move toward the gold ring.',[84+96*dir,368,43],[x(dest),246,55]]
 })
 function target(){
  dots(score,3)
  if(score===3){win();return}
  q('#ta-target').setAttribute('transform',point(x(order[score]),0))
  for(let i=0;i<3;i++)q('[data-prize="'+i+'"]').setAttribute('aria-label',(order[score]===i?'Glowing ':'')+prizes[i])
 }
 function drop(){
  if(busy)return
  busy=true;guide.style.opacity=0
  const ok=column===order[score],prize=q('[data-prize="'+column+'"] .item'),dur=reduced?60:355
  note(500,.3,0,'triangle',180)
  const move=(a,b)=>{
    tool.setAttribute('transform',`translate(0 ${b}) scale(1.18)`)
    anim(tool,[a,b].map(y=>({transform:`translateY(${y}px) scale(1.18)`})),dur)
    cable.setAttribute('height',b-60)
    anim(cable,[a,b].map(y=>({height:(y-60)+'px'})),dur)
  }
  move(102,236)
  later(()=>{
   if(ok){
    bursts(x(column),246);good()
    anim(prize,[{transform:'translateY(0)'},{transform:'translateY(-134px)',opacity:1,offset:.8},{transform:'translateY(-134px) scale(.1)',opacity:0}],dur)
   }else{soft();hint('Line up with the gold ring.')}
   move(236,102)
   later(()=>{
    guide.style.opacity=1;busy=false
    if(ok){prize.parentNode.style.display='none';moves.push(column);score++;hint();target()}
   },dur)
  },dur)
 }
 arm.setAttribute('transform',point(x(1),0))
 for(let i=0;i<3;i++){
  act(q('[data-arm="'+i+'"]'),['Move left','Drop claw','Move right'][i],()=>i===1?drop():aim(Math.max(0,Math.min(2,column+i-1))))
  act(q('[data-prize="'+i+'"]'),prizes[i],()=>aim(i))
 }
 const slide=e=>{const pt=at(e);if(pt.y<310)aim(pt.x<125?0:pt.x>235?2:1)}
 on(field,'pointerdown',e=>{if(at(e).y<310){slide(e);field.setPointerCapture(e.pointerId)}})
 on(field,'pointermove',e=>{if(field.hasPointerCapture(e.pointerId))slide(e)})
 target()
}
function parcels({moves,roundIndex,coach,q,field,later,on,act,at,anim,hint,dots,bursts,win}){
 const x=i=>71+109*i,ord=[[1,2,0],[2,0,1],[1,0,2],[2,1,0]][roundIndex]
 let selected=-1,drag=null,n=0
 const done=new Set()
 field.innerHTML=`${plate(11,70,338,96,28)}${parts(11,i=>`<rect class="ta-roller" style="animation-delay:-${i*.27}s" fill="url(#ta-chrome)" x="${19+i*30}" y="86" width="21" height="65" rx="10"/>`)}
 ${parts(3,i=>`<g data-bay="${i}" transform="${point(x(i),320)}">${plate(-48,-48,96,96,17)}
 <rect x="-40" y="-40" width="80" height="80" rx="12" fill="#0c091a" stroke="${tones[ord[i]]}" stroke-dasharray="5 5" stroke-width="2"/>
 ${use(symbols[ord[i]],0,0,.82)}<g class="seal"></g></g>`)}
 ${parts(3,i=>`<g data-pack="${i}" transform="${point(x(i),106)}"><circle r="52" fill="transparent"/><g class="lit" opacity="0">${shine(0,0,64,true)}${ring(0,0,49,'white',2)}</g>
 ${use('parcel',0,-5,1.16)}<circle cy="7" r="25" fill="#261332" stroke="${tones[i]}" stroke-width="2"/>${use(symbols[i],0,7,.57)}</g>`)}
 <g id="ta-demo" pointer-events="none"><path class="ta-belt-light" d="M${x(0)} 161 Q80 209 ${x(ord.indexOf(0))} 260" fill="none" stroke="#ffe9ad" stroke-width="3" stroke-dasharray="3 7" stroke-linecap="round"/>
 <g transform="translate(${(x(0)+x(ord.indexOf(0)))/2} 201)"><g class="ta-nudge">${use('touch',0,0,.97)}</g></g></g>`
 coach(()=>{
  const i=selected>=0?selected:[0,1,2].find(j=>!done.has(j))
  if(i==null)return
  return ['Match the two circled symbols.',[x(i),106,51],[x(ord.indexOf(i)),320,49]]
 })
 const box=i=>q('[data-pack="'+i+'"]')
 const select=i=>{
  if(done.has(i))return
  q('#ta-demo').style.display='none'
  selected=i;note(410+i*45,.08)
  for(let j=0;j<3;j++)box(j).querySelector('.lit').setAttribute('opacity',j===i?1:0)
 }
 function settle(j){
  const i=selected
  if(i<0||done.has(i))return
  const obj=box(i),m=obj.transform.baseVal.consolidate().matrix
  if(j<0||ord[j]!==i){
   soft();hint('Match the shape on the parcel.')
   obj.setAttribute('transform',point(x(i),106))
   anim(obj,[{transform:`translate(${m.e}px,${m.f}px)`},{transform:`translate(${x(i)}px,106px)`}],260)
   return
  }
  moves[j]=i;selected=-1;done.add(i);hint();good();dots(++n,3)
  obj.setAttribute('tabindex','-1');obj.style.pointerEvents='none'
  obj.setAttribute('transform',point(x(j),320));obj.querySelector('.lit').setAttribute('opacity',0)
  anim(obj,[{transform:`translate(${m.e}px,${m.f}px)`},{transform:`translate(${x(j)}px,320px) scale(.84)`}],245)
  later(()=>{
   obj.style.display='none';bursts(x(j),320)
   q('[data-bay="'+j+'"] .seal').innerHTML=`<circle r="32" fill="#173b38"/><path d="M-14 0L-4 11 15-12" fill="none" stroke="#9affd5" stroke-width="6" stroke-linecap="round"/>`
   if(done.size===3)later(win,300)
  },245)
 }
 for(let i=0;i<3;i++){
  const el=box(i)
  act(el,names[i]+' parcel',e=>{if(e.type==='keydown'||e.detail===0)select(i)})
  act(q('[data-bay="'+i+'"]'),names[ord[i]]+' dock',()=>{if(!drag)settle(i)})
  on(el,'pointerdown',e=>{
   if(drag||done.has(i))return
   select(i);el.setPointerCapture(e.pointerId);drag={id:e.pointerId,i}
  })
  on(el,'pointermove',e=>{
   if(drag?.id!==e.pointerId||drag.i!==i)return
   const p=at(e)
   el.setAttribute('transform',point(Math.max(46,Math.min(314,p.x)),Math.max(52,Math.min(376,p.y))))
  })
  const release=e=>{
   if(drag?.id!==e.pointerId)return
   drag=null;const p=at(e)
   if(e.type==='pointerup'&&p.y>=246&&p.y<=402)settle(Math.round((p.x-71)/109))
   else el.setAttribute('transform',point(x(i),106))
  }
  on(el,'pointerup',release);on(el,'pointercancel',release);on(el,'lostpointercapture',release)
 }
 dots(0,3)
}



function tracks({moves,roundIndex,coach,q,field,act,anim,hint,dots,bursts,win,later,reduced}){
 const cx=i=>80+i%3*100,cy=i=>115+Math.floor(i/3)*100
 // Use a known connected route. Every variant is a set of quarter turns away from it.
 const routeTurns=[0,0,0,3,0,1,2,0,0]
 const scramble=[[1],[1,5,7],[1,2,3,5,7],[0,2,3,4,6,8]][roundIndex]
 const turns=routeTurns.map((turn,i)=>scramble.includes(i)?(turn+3)%4:turn)
 const elbow=[2,3,5,6],dirs=['north','east','south','west']
 const exits=i=>[(3+turns[i])%4,((elbow.includes(i)?2:1)+turns[i])%4]
 let riding=false
 field.innerHTML=`${plate(19,54,322,322,27)}
 ${parts(9,i=>{
  const path=elbow.includes(i)?'M-50 0 A50 50 0 0 1 0 50':'M-50 0H50'
  return `<g transform="${point(cx(i),cy(i))}" data-track="${i}">
  ${plate(-47,-47,94,94,14)}
  <g class="track"><path d="${path}" fill="none" stroke="#936453" stroke-width="32" stroke-dasharray="6 7"/>
  <path d="${path}" fill="none" stroke="#c4b9d7" stroke-width="23"/>
  <path class="rail" d="${path}" fill="none" stroke="#110f24" stroke-width="14"/>
  <path class="power" d="${path}" fill="none" stroke="#fff4b3" stroke-width="3" opacity="0"/></g></g>`
 })}
 ${shine(21,115,30)}${pad(21,115,`<g transform="scale(.67)">${arrow(0)}</g>`,16,true)}
 ${shine(339,315,30)}${pad(339,315,use('star',0,0,.41),16)}
 <g id="ta-ride" pointer-events="none">${use('tram',0,0,.71)}</g>`
 coach(()=>{
  if(riding)return
  const i=routeTurns.findIndex((turn,j)=>(turns[j]-turn)%(elbow.includes(j)?4:2)!==0)
  if(i===-1)return
  return ['Tap the circled track to rotate it.',[cx(i),cy(i),48]]
 })
 const tile=i=>q('[data-track="'+i+'"]')
 function evaluate(){
  let i=0,entry=3
  const route=[]
  while(i>=0&&i<9&&route.length<9){
   const [a,b]=exits(i)
   if(entry!==a&&entry!==b)break
   const d=entry===a?b:a
   route.push({i,reverse:entry===b})
   if(i===8&&d===1){riding=true;break}
   if(d===1&&i%3===2||d===3&&i%3===0)break
   i+=[-3,1,3,-1][d];entry=(d+2)%4
  }
  for(let j=0;j<9;j++){
   const lit=route.some(t=>t.i===j)
   tile(j).querySelector('.power').setAttribute('opacity',lit?1:0)
   tile(j).querySelector('.power').classList.toggle('is-live',lit)
   tile(j).querySelector('.rail').setAttribute('stroke',lit?'#b56a23':'#110f24')
   tile(j).setAttribute('aria-label','Rail '+(j+1)+', '+exits(j).map(n=>dirs[n]).join(' to ')+(lit?', connected':''))
  }
  if(riding){
    moves.push(...turns.map(t=>t%4))
   hint('All aboard!');good();dots(1,1)
   const ride=q('#ta-ride'),frames=[]
   for(const {i,reverse} of route){
    const path=tile(i).querySelector('.rail'),length=path.getTotalLength()
    for(let z=0;z<9;z++){
     const pt=path.getPointAtLength(length*(reverse?1-z/8:z/8))
     const p=new DOMPoint(pt.x,pt.y).matrixTransform(new DOMMatrix().rotate(turns[i]*90))
     frames.push({transform:`translate(${cx(i)+p.x}px,${cy(i)+p.y}px)`})
    }
   }
   ride.setAttribute('transform',point(330,315))
   anim(ride,frames,1300,'linear')
   later(()=>{bursts(324,315);later(win,260)},reduced?50:1300)
  }else{
   const last=route[route.length-1]
   q('#ta-ride').setAttribute('transform',last?point(cx(last.i),cy(last.i)-19):point(27,76))
  }
 }
 for(let i=0;i<9;i++){
  const rot=tile(i).querySelector('.track')
  rot.setAttribute('transform',`rotate(${turns[i]*90})`)
  act(tile(i),'Rotate rail',()=>{
   if(riding)return
   const t=turns[i]++*90
   rot.setAttribute('transform',`rotate(${t+90})`)
   anim(rot,[{transform:`rotate(${t}deg)`},{transform:`rotate(${t+90}deg)`}],180)
   note(290,.11,0,'triangle',510);evaluate()
  })
 }
 dots(0,1);evaluate()
 if(!roundIndex){hint("Tap the circled rail to join the tracks.");q(".ta-coach").click()}
}
function echo({moves,roundIndex,coach,q,field,act,later,anim,hint,dots,bursts,win}){
 const patterns=[[[0,2,1],[1,0,2,0]],[[1,2,0],[2,0,1,2]],[[2,0,1],[0,2,1,0]],[[1,0,2],[0,1,2,1]]][roundIndex]
 let seq=patterns[0],step=0,round=0,locked=false
 const x=i=>67+113*i,y=i=>i===1?221:174,f=[440,554,659]
 coach(()=>locked?['Watch the lights.']:['Tap the circled lantern next.',[x(seq[step]),y(seq[step]),59]])
 const lamp=i=>q('[data-lamp="'+i+'"]')
 field.innerHTML=`<path d="M-4 52Q180 130 364 52" stroke="${gold}" stroke-width="4" fill="none"/>
 ${parts(3,i=>`<g data-lamp="${i}" transform="${point(x(i),y(i))}">
 <path d="M0 -${y(i)-[76,91,76][i]}V-60M-4 55V90 M1 55V97 M6 55V90" stroke="#e8ae59" stroke-width="3"/>
 <g class="light" opacity="0"><circle r="77" fill="${tones[i]}" opacity=".29"/>${shine(0,0,92)}</g>
 <g class="body">
 <rect x="-26" y="-66" width="52" height="129" rx="8" fill="url(#ta-brass)"/>
 <rect x="-47" y="-54" width="94" height="108" rx="38" fill="url(#ta-${['burgundy','aqua','pink'][i]})" stroke="${gold}" stroke-width="2"/>
 ${parts(7,j=>`<path d="M-43 ${-36+j*12}Q0 ${-29+j*12} 43 ${-36+j*12}" stroke="#331546" opacity=".28" stroke-width="2" fill="none"/>`)}
 <circle r="34" fill="#241436" stroke="${gold}" stroke-width="3"/>${use(symbols[i],0,0,.76)}</g></g>`)}
 <g id="ta-notes"></g>
 <g id="ta-replay">${pad(180,380,'<path d="M-13-8A15 15 0 1 1-14 7M-13-19V-7H-1" stroke="white" fill="none" stroke-width="4" stroke-linecap="round"/>',29)}</g>`
 const render=()=>{q('#ta-notes').innerHTML=seq.map((v,j)=>`<g transform="${point(180+(j-(seq.length-1)/2)*49,36)}"><circle r="20" fill="#0e0b1e" stroke="${j<step?'#83ffcd':'#ab95d6'}" stroke-width="2"/>${j<step?'<path d="M-8 0L-2 6 9-6" stroke="#83ffcd" stroke-width="4" fill="none"/>':use(symbols[v],0,0,.43)}</g>`).join('')}
 function flash(i){
  const a=lamp(i)
  note(f[i],.35);a.querySelector('.light').setAttribute('opacity',1)
  anim(a.querySelector('.body'),[{transform:'scale(1)'},{transform:'scale(1.11) rotate(4deg)'},{transform:'scale(1)'}],370)
  later(()=>a.querySelector('.light').setAttribute('opacity',0),366)
 }
 function demo(){
  if(locked)return
  locked=true;step=0;render();dots(round,2);hint('Watch the lights.')
  seq.forEach((v,i)=>later(()=>flash(v),260+i*570))
  later(()=>{locked=false;hint('Tap the lanterns in the order above.')},seq.length*570+190)
 }
 for(let i=0;i<3;i++)act(lamp(i),names[i]+' lantern',()=>{
  if(locked)return
  if(i!==seq[step]){soft();hint('Follow the shapes above.');return}
  moves[round*3+step]=i;flash(i);bursts(x(i),y(i),9);step++;render()
  if(step===seq.length){
   locked=true;dots(++round,2)
   if(round===2){later(win,415);return}
   hint('Next pattern…');seq=patterns[1];later(()=>{locked=false;demo()},490)
  }
 })
 act(q('#ta-replay'),'Replay the lights',demo)
 demo()
}



function vault({moves,roundIndex,coach,q,field,act,on,signal,later,anim,hint,dots,bursts,win,reduced}){
 let level=0,angle=195,busy=false,last=0,raf=0
 const targets=[[0,100,255],[40,180,335],[310,55,195],[355,155,275]][roundIndex],widths=[42,36,31]
 field.innerHTML=`${shine(180,193,188,true)}
 <g transform="translate(180 192)">
 <circle r="146" fill="url(#ta-glass)" stroke="${steel}" stroke-width="11"/>
 ${ring(0,0,132,'#887597',2)}
 ${parts(60,i=>`<path transform="rotate(${6*i})" d="M0 -121V${i%5?-114:-103}" stroke="${i%5?'#8f829f':'#f5dbe5'}" stroke-width="${i%5?2:4}" stroke-linecap="round"/>`)}
 <g id="ta-gate"><path stroke="#ffb63f" stroke-width="21" fill="none" stroke-linecap="round"/><path stroke="#fff7c6" stroke-width="4" fill="none" stroke-linecap="round"/></g>
 <g id="ta-pointer"><path d="M-11-65L0-129L11-65Z" stroke="#f5e8ff" stroke-width="2" fill="${violet}"/></g>
 <g id="ta-key">${pad(0,0,`<circle r="44" fill="url(#ta-glass)" stroke="${gold}" stroke-width="2"/><path d="M-6 4A15 15 0 1 1 6 4L12 24H-12Z" fill="${gold}"/>`,66,true)}</g>
 </g>
 <g id="ta-locks"></g>
 <g transform="translate(209 205)" pointer-events="none"><g class="ta-nudge">${use('touch',0,0,1.2)}</g></g>`
 coach(()=>busy?null:[reduced?'Tap the gold arc.':'Tap the keyhole when the needle reaches gold.',[180,192,72]])
 const hand=q('#ta-pointer'),gate=q('#ta-gate')
 function dial(){
  const a=widths[level]*Math.PI/180,x=Math.sin(a)*115,y=-Math.cos(a)*115
  gate.setAttribute('transform',`rotate(${targets[level]})`)
  gate.querySelectorAll('path').forEach(el=>el.setAttribute('d',`M${-x} ${y} A115 115 0 0 1 ${x} ${y}`))
  q('#ta-locks').innerHTML=parts(3,i=>pad(122+i*58,384,i<level?use('star',0,0,.52):use('vault',0,0,.47),23,i<level))
  dots(level,3)
  if(reduced){hint('Tap the gold arc to open each lock.');angle=targets[level];hand.setAttribute('transform',`rotate(${angle})`)}
 }
 function draw(time){
  if(!busy&&!document.hidden&&last)angle=(angle+Math.min(time-last,55)*[.102,.129,.15][level])%360
  last=time
  hand.setAttribute('transform',`rotate(${angle})`)
  raf=requestAnimationFrame(draw)
 }
 function stop(){
  if(busy)return
  if(Math.abs(((angle-targets[level]+540)%360)-180)>widths[level]){
   soft();hint('Wait for gold, then tap the keyhole.')
   anim(q('#ta-key'),[{transform:'translateX(-4px)'},{transform:'translateX(5px)'},{transform:'translateX(0)'}],160)
   return
  }
  moves.push((angle+360)%360);busy=true;good();bursts(180,192,23);level++;dots(level,3)
  anim(q('#ta-key'),[{transform:'rotate(0)'},{transform:'rotate(90deg)'},{transform:'rotate(0)'}],440)
  if(level===3){cancelAnimationFrame(raf);later(win,400);return}
  hint();dial();later(()=>{busy=false},440)
 }
 act(q('#ta-key'),'Unlock the safe',stop)
 act(gate,'Gold arc',stop)
 dial()
 if(!reduced)raf=requestAnimationFrame(draw)
 on(document,'visibilitychange',()=>{last=0})
 signal.addEventListener('abort',()=>cancelAnimationFrame(raf),{once:true})
}
function fog({moves,coach,field,act,q,on,at,later,bursts,anim,hint,dots,win}){
 const spots=[[86,119],[274,205],[145,337]],found=new Set()
 field.innerHTML=`<defs>
 <clipPath id="ta-clip"><rect x="15" y="15" width="330" height="400" rx="24"/></clipPath>
 <mask id="ta-mist" maskUnits="userSpaceOnUse" x="0" y="0" width="360" height="430"><rect width="360" height="430" fill="white"/><g id="ta-clear" fill="black"></g></mask>
 <linearGradient id="ta-haze" x2=".2" y2="1"><stop stop-color="#bccaf3"/><stop offset=".47" stop-color="#694693"/><stop offset="1" stop-color="#2b1e50"/></linearGradient></defs>
 <g clip-path="url(#ta-clip)"><image href="${art.detective}" x="15" y="15" width="330" height="400" preserveAspectRatio="xMidYMid slice"/>
 <g mask="url(#ta-mist)"><rect width="360" height="430" fill="url(#ta-haze)" opacity=".86"/>
 ${parts(114,i=>`<ellipse cx="${(i*37)%360}" cy="${(i*29)%435}" rx="${i%4+1}" ry="${i%6+3}" fill="url(#ta-metal)" opacity=".38"/>`)}</g>
 ${spots.map(([x,y],i)=>`<g data-spot="${i}" transform="${point(x,y)}"><circle r="48" fill="transparent"/><g class="glint">${shine(0,0,48)}${use('star',0,0,.48)}</g></g>`).join('')}</g>
 <rect x="15" y="15" width="330" height="400" rx="24" fill="none" stroke="${steel}" stroke-width="3" pointer-events="none"/>
 <g id="ta-finger" pointer-events="none" transform="translate(98 123)"><g class="ta-nudge">${use('touch')}</g></g>`
 coach(()=>{
  const next=spots.find((_,i)=>!found.has(i))
  return next?['Wipe or tap the circled glint.',[...next,44]]:null
 })
 const cleared=new Set(),clear=q('#ta-clear')
 function wipe(x,y){
  const cell=Math.round(x/14)+'_'+Math.round(y/14)
  if(!cleared.has(cell)){
   cleared.add(cell);clear.append(svg('circle',{cx:x,cy:y,r:46}))
   q('#ta-finger').style.opacity=0
  }
  spots.forEach(([a,b],i)=>{
   if(found.has(i)||Math.hypot(x-a,y-b)>44)return
   moves[i]=[x,y];found.add(i);dots(found.size,3);bursts(a,b);note(526+i*130,.45)
   const el=q('[data-spot="'+i+'"]')
   el.setAttribute('tabindex','-1');el.setAttribute('aria-label','Bell found')
   el.innerHTML=shine(0,0,61)+`<g>${use('bell',0,0,.94)}</g>`
   clear.append(svg('circle',{cx:a,cy:b,r:58}))
   anim(el.querySelector('g'),[{transform:'scale(.3)'},{transform:'scale(1.17) rotate(16deg)'},{transform:'scale(1)'}],400)
   if(found.size===3){
    q('[mask]').style.opacity=0
    later(win,720)
   }
  })
 }
 let id=null
 function draw(e){const p=at(e);wipe(p.x,p.y)}
 on(field,'pointerdown',e=>{if(id===null){id=e.pointerId;field.setPointerCapture(id);draw(e)}})
 on(field,'pointermove',e=>{if(e.pointerId===id)draw(e)})
 on(field,'lostpointercapture',e=>{if(e.pointerId===id)id=null})
 spots.forEach(([x,y],i)=>act(q('[data-spot="'+i+'"]'),'Glint '+(i+1),()=>wipe(x,y)))
 dots(0,3)
}


function river({moves,coach,q,field,act,on,signal,at,later,dots,bursts,win,reduced}){
 let pos=[77,353],dest=pos,ptr=null,raf=0,last=0
 const targets=[[74,95],[281,185],[231,342]],caught=new Set()
 field.innerHTML=`<defs><linearGradient id="ta-river" x2="0" y2="1">
 <stop stop-color="#271138"/><stop offset=".5" stop-color="#17335b"/><stop offset="1" stop-color="#120b2a"/>
 </linearGradient></defs>
 <rect x="12" y="14" width="336" height="402" rx="34" fill="url(#ta-river)" fill-opacity=".77" stroke="${steel}" stroke-width="4"/>
 ${parts(93,i=>`<path d="M${24+i*59%274} ${47+i*83%342} q8 6 15 1t15 0" stroke="${['#ffc070','#bfa1ff','#8bf7ff'][i%3]}" opacity=".24" stroke-width="${1+i%3}" stroke-linecap="round" fill="none"/>`)}
 <path d="M78 310Q56 218 73 141" stroke="#fdecb9" stroke-width="3" stroke-dasharray="3 10" stroke-linecap="round" fill="none" opacity=".7" id="ta-wake-line"/>
 ${targets.map(([x,y],i)=>`<g transform="${point(x,y)}" data-light="${i}">
 <ellipse rx="34" ry="7" cy="34" fill="none" stroke="#ffe0b9" opacity=".55"/>${shine(0,0,64)}
 <g class="ta-bob" style="animation-delay:-${i*.57}s">${use('lantern',0,0,.8)}</g></g>`).join('')}
 <g id="ta-wake" pointer-events="none"></g>
 <g id="ta-skiff" transform="${point(...pos)}" pointer-events="none"><g class="ta-bob">${use('boat',0,0,1.04)}</g></g>`
 const boat=q('#ta-skiff'),wake=q('#ta-wake')
 dots(0,3)
 function move(t){
  raf=0
  const dx=dest[0]-pos[0],dy=dest[1]-pos[1],d=Math.hypot(dx,dy)
  const ds=Math.min(40,last?t-last:16)*.52
  last=t
  const f=d<1||reduced?1:Math.min(1,ds/d)
  pos=[pos[0]+dx*f,pos[1]+dy*f];boat.setAttribute('transform',point(...pos))
  if(!reduced){
   const a=svg('ellipse',{cx:pos[0],cy:pos[1]+26,rx:17,ry:6,fill:'none',stroke:'#97edff'})
   wake.append(a)
   a.animate([{opacity:.5},{opacity:0}],484).onfinish=()=>a.remove()
  }
  targets.forEach(([x,y],i)=>{
   if(caught.has(i)||Math.hypot(x-pos[0],y-pos[1])>41)return
   moves[i]=pos.slice();caught.add(i);dots(caught.size,3);bursts(x,y);note(448+i*120,.35)
   q('[data-light="'+i+'"]').style.display='none'
   if(caught.size===3)later(win,440)
  })
  if(f<1&&caught.size<3)raf=requestAnimationFrame(move)
 }
 function steer(pt){
  q('#ta-wake-line').style.display='none'
  dest=[Math.max(52,Math.min(308,pt[0])),Math.max(56,Math.min(372,pt[1]))]
  if(reduced&&caught.size<3){move(performance.now());return}
  if(!raf&&caught.size<3){last=0;raf=requestAnimationFrame(move)}
 }
 coach(()=>{
  const next=targets.find((_,i)=>!caught.has(i))
  return next?['Tap this light to guide your boat.',[...next,42]]:null
 })
 targets.forEach((pt,i)=>act(q('[data-light="'+i+'"]'),'Lantern '+(i+1),()=>steer(pt)))
 on(field,'pointerdown',e=>{ptr=e.pointerId;field.setPointerCapture(ptr);const {x,y}=at(e);steer([x,y])})
 on(field,'pointermove',e=>{if(e.pointerId===ptr){const {x,y}=at(e);steer([x,y])}})
 on(field,'lostpointercapture',()=>{ptr=null})
 signal.addEventListener('abort',()=>cancelAnimationFrame(raf),{once:true})
}
})()

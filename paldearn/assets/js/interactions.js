// Native interaction primitives. Decorative state never changes rewards or progression.
export const levelTier=level=>Math.min(6,Math.max(1,Number(level)>=50?6:Math.floor(Number(level||1)/10)+1));
const point=(angle,radius)=>{const a=(angle-90)*Math.PI/180;return `${(50+Math.cos(a)*radius).toFixed(2)},${(50+Math.sin(a)*radius).toFixed(2)}`;};
function frame(tier){
 if(tier===1)return '<circle cx="50" cy="50" r="45"/>';
 if(tier===2)return '<circle cx="50" cy="50" r="45"/><circle class="crest-inset" cx="50" cy="50" r="40"/>';
 if(tier===3)return '<circle class="crest-segments" cx="50" cy="50" r="44" stroke-dasharray="80 12" transform="rotate(-18 50 50)"/><circle class="crest-inset" cx="50" cy="50" r="39"/>';
 if(tier===4)return `<polygon points="${Array.from({length:6},(_,i)=>point(i*60,46)).join(' ')}"/><ellipse class="crest-inset" cx="50" cy="50" rx="47" ry="32" transform="rotate(-35 50 50)"/>`;
 if(tier===5)return '<circle cx="50" cy="50" r="44" stroke-dasharray="55 14"/><path class="crest-inset" d="M50 2 56 9 50 16 44 9Z M98 50 91 56 84 50 91 44Z M50 98 44 91 50 84 56 91Z M2 50 9 44 16 50 9 56Z"/>';
 return `<polygon points="${Array.from({length:24},(_,i)=>point(i*15,i%2?43:48)).join(' ')}"/><circle class="crest-inset" cx="50" cy="50" r="37"/><circle cx="50" cy="50" r="44" stroke-dasharray="28 18"/>`;
}
export function badgeFrame(tier){const safe=Math.min(6,Math.max(1,Number(tier)||1));return `<span class="crest-aura" aria-hidden="true"></span><svg class="crest-frame" viewBox="0 0 100 100" aria-hidden="true">${frame(safe)}</svg><span class="crest-sparks" aria-hidden="true">${Array.from({length:6},(_,i)=>{const a=i*60*Math.PI/180;return `<i style="--spark-x:${(50+Math.cos(a)*45).toFixed(1)}%;--spark-y:${(50+Math.sin(a)*45).toFixed(1)}%;--spark-delay:${i*35}ms"></i>`;}).join('')}</span>`;}
export function reducedMotion(){return document.documentElement.classList.contains('reduce-motion')||matchMedia('(prefers-reduced-motion: reduce)').matches;}
const revealTimers=new WeakMap();
export function revealBadge(element){
 if(!element||!element.isConnected)return;
 clearTimeout(revealTimers.get(element));element.classList.remove('crest-reveal');
 // A synchronous style flush restarts a finite, user-requested reveal only.
 void element.offsetWidth;element.classList.add('crest-reveal');
 revealTimers.set(element,setTimeout(()=>element.classList.remove('crest-reveal'),1350));
}
export function installPressFeedback(audio){
 const selector='.btn,.icon-btn,.capsule,.avatar-btn,.gcard .top,.hcard.is-active .hc-art,.hc-search,.hc-all,.gc-more,.tile,.goal-card,.pills button,.st-energy,.st-league,.ex-row,.crow .top,.gp-tile,.lv-tier,.sx-mini,.sx-row[data-route]';
 const timers=new WeakMap();let pressed=null,startX=0,startY=0;
 const clear=()=>{if(pressed){pressed.classList.remove('press-active');pressed=null;}};
 const press=(el,x,y)=>{if(!el||el.disabled||el.getAttribute('aria-busy')==='true')return;clear();pressed=el;
  const r=el.getBoundingClientRect();el.style.setProperty('--press-x',`${Math.max(0,Math.min(r.width,x-r.left))}px`);el.style.setProperty('--press-y',`${Math.max(0,Math.min(r.height,y-r.top))}px`);
  clearTimeout(timers.get(el));el.classList.remove('press-flash');void el.offsetWidth;el.classList.add('press-active','press-flash');timers.set(el,setTimeout(()=>el.classList.remove('press-flash'),360));
 };
 document.addEventListener('pointerdown',e=>{if(e.button!==0)return;const el=e.target.closest(selector);if(!el)return;startX=e.clientX;startY=e.clientY;press(el,e.clientX,e.clientY);},{passive:true});
 document.addEventListener('pointermove',e=>{if(pressed&&Math.hypot(e.clientX-startX,e.clientY-startY)>10)clear();},{passive:true});
 for(const name of ['pointerup','pointercancel','visibilitychange'])document.addEventListener(name,clear,{passive:true});
 document.addEventListener('keydown',e=>{if(e.repeat||!['Enter',' '].includes(e.key))return;const el=e.target.closest(selector);if(el){const r=el.getBoundingClientRect();press(el,r.left+r.width/2,r.top+r.height/2);}});
 document.addEventListener('keyup',clear);
 document.addEventListener('click',e=>{if(e.target.closest('[data-route],.lv-tier,#badge-replay'))audio?.play('tap');},{passive:true});
}

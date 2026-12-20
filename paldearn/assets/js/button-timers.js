// Each repeatable offer owns its own deadline. There is no global ad deadline.
export function createAdButtonCooldowns({now=()=>Date.now(),storage}={}){
 if(storage===undefined)try{storage=globalThis.localStorage;}catch{storage=null;}
 const prefix='pald-ad-button:',memory=new Map();
 const remaining=key=>{let until=memory.get(key)||0;try{until=Math.max(until,Number(storage?.getItem(prefix+key)||0));}catch{}return Math.max(0,Math.ceil((until-now())/1000));};
 function start(key,seconds){const until=now()+Math.max(0,Number(seconds)||0)*1000;memory.set(key,until);try{storage?.setItem(prefix+key,String(until));}catch{}return until;}
 function bind(button,key,limits=null){
  const original=button.innerHTML,unavailable=button.disabled;
  const paint=()=>{if(!button.isConnected){clearInterval(timer);return;}
   const exhausted=limits&&Number(limits.daily_remaining)===0&&now()<Number(limits.daily_reset_at)*1000;
   const left=remaining(key);button.disabled=unavailable||exhausted||left>0||button.dataset.adBusy==='1';
   if(exhausted){button.textContent='Daily limit · 10/10';button.setAttribute('aria-label','Daily ranking video limit reached. Resets at midnight Manila.');}
   else if(left>0){button.textContent=`Ready in ${Math.floor(left/60)}:${String(left%60).padStart(2,'0')}`;button.setAttribute('aria-label',`This ad button is ready in ${left} seconds`);}
   else if(button.dataset.adTimer==='1'){button.innerHTML=original;button.removeAttribute('aria-label');}
   button.dataset.adTimer=left>0||exhausted?'1':'0';
  };
  const timer=setInterval(paint,250);paint();return paint;
 }
 return {remaining,start,bind};
}

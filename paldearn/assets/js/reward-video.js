// Provider SDKs are loaded once. Reward balances are changed only by the server.
// Adsgram (docs.adsgram.ai): show() resolves only when a Rewarded video was watched to the end and rejects when it was
// skipped, failed or had no banner. When Adsgram has nothing to show (a block still in moderation, or no fill), the same
// tap moves to Monetag (server-side ad.rebind) instead of failing — so an unapproved block never costs a player a reward.
// RichAds (2026-10-24): its SDK and the shared adapter (shared/waiz-richads.js) are in the page head (AdService::headTags);
// WaizRichAds.showRewarded() reports a creative it drew and finished. With no RichAds ad the tap moves on the same way.
const sdkLoads=new Map(),controllers=new Map();
let playing=false;
const completionKey=id=>'pald-reward-completion:'+id;
function savedCompletion(id){try{return JSON.parse(sessionStorage.getItem(completionKey(id))||'null');}catch{return null;}}
function saveCompletion(id,proof){try{sessionStorage.setItem(completionKey(id),JSON.stringify(proof));}catch{}}
function forgetCompletion(id){try{sessionStorage.removeItem(completionKey(id));}catch{}}
async function confirmAdsgram(offer,proof,api){
 saveCompletion(offer.ymid,proof);
 const wait=Math.max(0,Math.min(5000,Number(proof.not_before||0)-Date.now()));
 if(wait)await new Promise(resolve=>setTimeout(resolve,wait));
 for(let n=0;n<2;n++){
  try{const status=await api('ad.complete',{id:offer.ymid,proof});forgetCompletion(offer.ymid);return status;}
  catch(error){if(error?.status>=400&&error.status<500&&error.status!==429){forgetCompletion(offer.ymid);throw error;}if(n===1)throw error;}
 }
}

function sdkReady(provider,zone){
 return provider==='adsgram'?typeof window.Adsgram?.init==='function':typeof window['show_'+zone]==='function';
}
async function loadSdk(provider,offer){
 // RichAds is loaded by the page head; warming only starts its controller.
 if(provider==='richads'){try{await window.WaizRichAds?.ready?.();}catch{}return;}
 const zone=String(offer.zone||'11249225');
 if(sdkReady(provider,zone))return;
 const url=provider==='adsgram'?offer.adsgram_sdk_url:offer.sdk_url;
 if(!url||!/^https:\/\//.test(url))throw Error('Rewarded video is unavailable.');
 const key=provider+':'+url+':'+zone;
 if(!sdkLoads.has(key))sdkLoads.set(key,new Promise((resolve,reject)=>{
  const script=document.createElement('script');script.src=url;script.async=true;
  script.dataset.paldProvider=provider;
  if(provider==='monetag'){script.dataset.zone=zone;script.dataset.sdk='show_'+zone;}
  const finish=error=>{clearTimeout(timer);script.onload=script.onerror=null;if(error){script.remove();reject(error);}else resolve();};
  const timer=setTimeout(()=>finish(Error('The video service did not load. Please try again.')),12000);
  script.onload=()=>finish(sdkReady(provider,zone)?null:Error('The video service is unavailable.'));
  script.onerror=()=>finish(Error('The video service could not load.'));
  document.head.append(script);
 }).catch(e=>{sdkLoads.delete(key);throw e;}));
 await sdkLoads.get(key);
}

export async function warmRewardVideo(config){
 if(!config)return;
 await Promise.allSettled((config.providers||[]).map(provider=>loadSdk(provider,config)));
}

/** One Adsgram attempt. {fallback:true} = nothing was shown, so another provider may take this tap. */
async function playAdsgram(offer,{api,demo}){
 const block=String(offer.block_id||'');
 const startedAt=Date.now();
 let started=false,completed=false,skipped=false,rewarded=false,noBanner=false,controller=null;
 const onStart=()=>{started=true;},onSkip=()=>{skipped=true;},onReward=()=>{rewarded=true;},onBannerNotFound=()=>{noBanner=true;};
 const events={onStart,onSkip,onReward,onBannerNotFound};
 try{
  if(!/^\d+$/.test(block))return {fallback:true,reason:'no_block'};
  await loadSdk('adsgram',offer);
  if(!controllers.has(block))controllers.set(block,window.Adsgram.init({blockId:block,debug:false}));
  controller=controllers.get(block);
  // Listening for onBannerNotFound replaces Adsgram's own "no ads" alert: this tap falls back to Monetag instead.
  for(const [name,fn] of Object.entries(events))controller.addEventListener?.(name,fn);
  let result;
  try{result=await controller.show();}
  catch(rejected){
   if(!started&&!skipped)return {fallback:true,reason:noBanner?'no_fill':'load_error'};
   await api('ad.failed',{id:offer.ymid,reason:skipped?'closed':'incomplete'}).catch(()=>{});
   return {delivered:false,provider:'adsgram',error:Error('Watch the video to the end to receive the reward.')};
  }
  if(skipped||result?.done!==true||result?.error!==false){
   await api('ad.failed',{id:offer.ymid,reason:'incomplete'}).catch(()=>{});
   return {delivered:false,provider:'adsgram',error:Error('Watch the video to the end to receive the reward.')};
  }
  completed=true;
  if(demo){await api('ad.demo_postback',{id:offer.ymid});return {delivered:true,pending:true,provider:'adsgram',result};}
  const proof={block_id:block,done:true,error:false,state:String(result.state||''),rewarded,not_before:startedAt+Math.min(5,Number(offer.adsgram_min_seconds)||0)*1000};
  const status=await confirmAdsgram(offer,proof,api);
  return {delivered:!!status?.credited,pending:!status?.credited,provider:'adsgram',result};
 } catch(error){
  if(!started&&!completed)return {fallback:true,reason:'load_error',error};
  if(error?.status>=400&&error.status<500&&error.status!==429){await api('ad.failed',{id:offer.ymid,reason:'completion_rejected'}).catch(()=>{});return {delivered:false,provider:'adsgram',error};}
  // Once a video has started, a transport error can precede the server's confirmation.
  return {delivered:false,pending:true,provider:'adsgram',error:null};
 } finally {
  if(controller)for(const [name,fn] of Object.entries(events))controller.removeEventListener?.(name,fn);
 }
}

/** One RichAds attempt. {fallback:true} = nothing was drawn, so another provider may take this tap. */
async function playRichads(offer,{api}){
 const rich=window.WaizRichAds;
 if(!rich||!rich.enabled||typeof rich.showRewarded!=='function')return {fallback:true,reason:'no_sdk'};
 const startedAt=Date.now();
 let r;
 try{r=await rich.showRewarded({placement:'paldearn',ymid:offer.ymid});}
 catch(error){return {fallback:true,reason:'load_error',error};}
 if(!r?.filled){
  if(r?.dismissed){await api('ad.failed',{id:offer.ymid,reason:'closed'}).catch(()=>{});return {delivered:false,provider:'richads',error:Error('Watch the ad to the end to receive the reward.')};}
  // A request the SDK still holds could draw late on top of another provider's video: end this tap instead.
  if(r?.pending||r?.busy){await api('ad.failed',{id:offer.ymid,reason:'richads_busy'}).catch(()=>{});return {delivered:false,provider:'richads',error:Error('The ad is still loading. Please try again in a moment.')};}
  return {fallback:true,reason:'no_fill'};
 }
 // The server pays a completion no sooner than RICHADS_MIN_SECONDS after it issued the attempt.
 const wait=Math.max(0,Math.min(6000,(Number(offer.richads_min_seconds)||5)*1000+400-(Date.now()-startedAt)));
 if(wait)await new Promise(resolve=>setTimeout(resolve,wait));
 const proof={filled:true,format:String(r.format||''),duration_ms:Number(r.duration_ms)||0};
 saveCompletion(offer.ymid,proof);
 return confirmRichads(offer,proof,api);
}
/** The watched creative is confirmed with a few patient retries: a dropped request must not leave the attempt open. */
async function confirmRichads(offer,proof,api){
 for(const pause of [0,1500,4000,8000]){
  if(pause)await new Promise(resolve=>setTimeout(resolve,pause));
  try{const status=await api('ad.complete',{id:offer.ymid,proof});forgetCompletion(offer.ymid);return {delivered:!!status?.credited,pending:!status?.credited,provider:'richads'};}
  catch(error){
   if(error?.status>=400&&error.status<500&&error.status!==429){forgetCompletion(offer.ymid);await api('ad.failed',{id:offer.ymid,reason:'completion_rejected'}).catch(()=>{});return {delivered:false,provider:'richads',error};}
  }
 }
 return {delivered:false,pending:true,provider:'richads',error:null};
}

async function playMonetag(offer,{api,demo,requestVar}){
 let loaded=false;
 try {
  await loadSdk('monetag',offer);
  loaded=true;
  const result=await window['show_'+offer.zone]({type:'end',ymid:offer.ymid,requestVar,catchIfNoFeed:true,timeout:30});
  if(demo&&result?.reward_event_type==='valued')await api('ad.demo_postback',{id:offer.ymid});
  if(result?.reward_event_type==='non_valued'){
   const status=await api('ad.failed',{id:offer.ymid,reason:'non_valued'});
   return status.credited?{delivered:true,provider:'monetag',result}:{delivered:false,error:Error('This ad did not qualify for a reward.')};
  }
  // Older Monetag zones can resolve without metadata. Poll the server callback.
  return {delivered:result?.reward_event_type==='valued',pending:true,provider:'monetag',result};
 } catch(error){
  // SDK timeout only covers preloading. Never replace an ad after a skip or an ambiguous completion.
  if(!loaded||/empty feed|no (?:ad|feed)|timeout/i.test(String(error?.message||error)))return {fallback:true,reason:'no_fill',provider:'monetag',error};
  try{const status=await api('ad.failed',{id:offer.ymid,reason:'sdk_error'});if(status.credited)return {delivered:true,provider:'monetag'};}catch{}
  return {delivered:false,error,provider:'monetag'};
 }
}

export async function playRewardVideo(offer,{api,demo=false,requestVar='app'}={}){
 if(playing)return {delivered:false,error:Error('A rewarded video is already open.')};
 playing=true;
 try {
  const proof=savedCompletion(offer.ymid);
  if(!demo&&offer.provider==='richads'&&proof?.filled===true)return await confirmRichads(offer,proof,api);
  if(!demo&&offer.provider==='adsgram'&&proof&&proof.block_id===String(offer.block_id)){
   try{const status=await confirmAdsgram(offer,proof,api);return {delivered:!!status?.credited,pending:!status?.credited,provider:'adsgram'};}
   catch(error){if(error?.status>=400&&error.status<500&&error.status!==429){await api('ad.failed',{id:offer.ymid,reason:'completion_rejected'}).catch(()=>{});return {delivered:false,provider:'adsgram',error};}return {delivered:false,pending:true,provider:'adsgram',error:null};}
  }
  let current=offer;
  for(let turn=0;turn<2;turn++){
   const from=current.provider||'monetag';
   const r=from==='adsgram'?await playAdsgram(current,{api,demo}):from==='richads'?await playRichads(current,{api}):await playMonetag(current,{api,demo,requestVar});
   if(!r.fallback)return r;
   if(turn===0){try{current={...current,...await api('ad.rebind',{id:current.ymid,from,reason:r.reason})};continue;}catch{}}
   try{const s=await api('ad.failed',{id:current.ymid,reason:'no_fill'});if(s.credited)return {delivered:true,provider:from};}catch{}
   return {delivered:false,provider:from,error:Error('No video is available right now. Your reward stays ready. Please try again.')};
  }
 } finally {
  playing=false;
 }
}

// PaldEarn Task slots share the single active AdsGram Task block; the server stores the reward slot with each arm. The
// official <adsgram-task> component shows the sponsor task; AdsGram's signed Reward URL pays the Points on our server
// (PartnerTaskService). Clicking or the component's own 'reward' event never pays — they only start a short check for
// the server credit. The task is armed only after the player explicitly taps Open task. No inventory or a provider
// error offers a rewarded-video fallback for this task scope.
let sdk=null;
const escText=value=>String(value==null?'':value).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const STR={en:{pt_title:'Bonus task',pt_title2:'Quick task',pt_title3:'Sponsor task',pt_go:'Go',pt_open:'Open task',pt_continue:'Continue task',pt_check:'Check',pt_done:'Done',pt_today:'{a}/{b} today',pt_checking:'Checking your task…',pt_added:'+{n} Points for your task!',pt_wait:'Your task is being confirmed. Points arrive in a moment.',pt_demo:'Complete (local demo)',pt_demo_sub:'Local stand-in for the AdsGram task — the real card shows a sponsor task.',
  pt_loading:'Loading task…',pt_next:'New task in {t}',pt_none:'No new task yet — next check in {t}',pt_error:'The task could not load.',pt_unavailable:'No task is available right now. Try again shortly.',pt_complete:'You completed today’s sponsor tasks.',pt_session:'Close and reopen PaldEarn to load tasks again.',pt_retry:'Retry',pt_watch:'Watch ad',pt_ad_error:'The rewarded ad did not complete. Try again.'},
 fil:{pt_title:'Bonus task',pt_title2:'Mabilis na task',pt_title3:'Sponsor task',pt_go:'Gawin',pt_open:'Buksan ang task',pt_continue:'Ituloy ang task',pt_check:'Suriin',pt_done:'Tapos',pt_today:'{a}/{b} ngayon',pt_checking:'Sinusuri ang task mo…',pt_added:'+{n} Points para sa task mo!',pt_wait:'Kinukumpirma pa ang task mo. Darating ang Points maya-maya.',
  pt_loading:'Nilo-load ang task…',pt_next:'Bagong task sa loob ng {t}',pt_none:'Wala pang bagong task — susuriin ulit sa {t}',pt_error:'Hindi ma-load ang task.',pt_unavailable:'Walang task na available sa ngayon. Subukan ulit mamaya.',pt_complete:'Natapos mo na ang sponsor tasks ngayong araw.',pt_session:'Isara at buksan muli ang PaldEarn para ma-load ulit ang tasks.',pt_retry:'Subukan ulit',pt_watch:'Manood ng ad',pt_ad_error:'Hindi nakumpleto ang rewarded ad. Subukan ulit.'},
 // 2026-10-31: players in Indonesia, Thailand and Malaysia get the card in their own language too.
 id:{pt_title:'Bonus task',pt_title2:'Quick task',pt_title3:'Sponsor task',pt_go:'Mulai',pt_open:'Buka tugas',pt_continue:'Lanjutkan tugas',pt_check:'Cek',pt_done:'Selesai',pt_today:'{a}/{b} hari ini',pt_checking:'Memeriksa tugasmu…',pt_added:'+{n} Points untuk tugasmu!',pt_wait:'Tugasmu sedang dikonfirmasi. Points masuk sebentar lagi.',
  pt_loading:'Memuat tugas…',pt_next:'Tugas baru dalam {t}',pt_none:'Belum ada tugas baru — cek lagi dalam {t}',pt_error:'Tugas tidak dapat dimuat.',pt_unavailable:'Belum ada tugas yang tersedia. Coba lagi nanti.',pt_complete:'Tugas sponsor hari ini sudah selesai.',pt_session:'Tutup lalu buka lagi PaldEarn untuk memuat tugas.',pt_retry:'Coba lagi'},
 th:{pt_title:'Bonus task',pt_title2:'Quick task',pt_title3:'Sponsor task',pt_go:'ไป',pt_open:'เปิดงาน',pt_continue:'ทำงานต่อ',pt_check:'ตรวจสอบ',pt_done:'เสร็จ',pt_today:'{a}/{b} วันนี้',pt_checking:'กำลังตรวจสอบงานของคุณ…',pt_added:'+{n} Points สำหรับงานของคุณ!',pt_wait:'กำลังยืนยันงานของคุณ Points จะเข้าในอีกสักครู่',
  pt_loading:'กำลังโหลดภารกิจ…',pt_next:'ภารกิจใหม่ใน {t}',pt_none:'ยังไม่มีภารกิจใหม่ — ตรวจอีกครั้งใน {t}',pt_error:'โหลดภารกิจไม่ได้',pt_unavailable:'ยังไม่มีภารกิจให้ทำ ลองอีกครั้งภายหลัง',pt_complete:'ทำภารกิจสปอนเซอร์วันนี้ครบแล้ว',pt_session:'ปิดแล้วเปิด PaldEarn ใหม่เพื่อโหลดภารกิจอีกครั้ง',pt_retry:'ลองอีกครั้ง',pt_watch:'ดูโฆษณา',pt_ad_error:'โฆษณารางวัลเล่นไม่จบ ลองอีกครั้ง'},
 ms:{pt_title:'Bonus task',pt_title2:'Quick task',pt_title3:'Sponsor task',pt_go:'Mula',pt_open:'Buka tugasan',pt_continue:'Sambung tugasan',pt_check:'Semak',pt_done:'Selesai',pt_today:'{a}/{b} hari ini',pt_checking:'Menyemak tugasan anda…',pt_added:'+{n} Points untuk tugasan anda!',pt_wait:'Tugasan anda sedang disahkan. Points masuk sebentar lagi.',
  pt_loading:'Memuatkan tugasan…',pt_next:'Tugasan baharu dalam {t}',pt_none:'Belum ada tugasan baharu — semak semula dalam {t}',pt_error:'Tugasan tidak dapat dimuatkan.',pt_unavailable:'Tiada tugasan tersedia buat masa ini. Cuba lagi nanti.',pt_complete:'Tugasan penaja hari ini telah selesai.',pt_session:'Tutup dan buka semula PaldEarn untuk memuatkan tugasan.',pt_retry:'Cuba lagi',pt_watch:'Tonton iklan',pt_ad_error:'Iklan ganjaran tidak selesai. Cuba lagi.'}};
function loadSdk(url){
 if(window.customElements?.get('adsgram-task'))return Promise.resolve();
 if(sdk)return sdk;
 if(!/^https:\/\//.test(url||''))return Promise.reject(Error('no sdk'));
 sdk=new Promise((resolve,reject)=>{const s=document.createElement('script');s.src=url;s.async=true;const timer=setTimeout(()=>{sdk=null;reject(Error('timeout'));},12000);
  s.onload=()=>{clearTimeout(timer);resolve();};s.onerror=()=>{clearTimeout(timer);sdk=null;s.remove();reject(Error('load'));};document.head.append(s);});
 return sdk;
}
function card(ctx,st,inner,compact){
 const {art,t,n}=ctx,title=t(st.slot===2?'pt_title2':st.slot===3?'pt_title3':'pt_title');
 return `<section class="ptask${compact?' compact':''} slot${st.slot||1}" aria-label="${title}"><span class="ptask-glow" aria-hidden="true"></span><div class="ptask-head"><img class="ptask-logo" src="../images/adsgram.svg" alt="AdsGram" width="28" height="28"><b>${title}</b><span class="ptask-pts">+${n(st.points)}${art('points',16)}</span></div><div class="ptask-body">${inner}</div><small class="ptask-foot">${t('pt_today',{a:st.done_today,b:st.daily})}</small></section>`;
}
function taskStatus(host,ctx,st,message,opts,retry=true,fallback=false){
 const body=`<div class="ptask-status" role="status" aria-live="polite">${escText(message)}</div>`+
  (retry?`<button class="ptask-retry" type="button">${escText(fallback?ctx.t('pt_watch'):ctx.t('pt_retry'))}</button>`:'');
 if(st){host.innerHTML=card(ctx,st,body,opts.compact);}
 else{host.innerHTML=`<div class="ptask-fallback" role="status" aria-live="polite"><span>${escText(message)}</span>`+
  (retry?`<button class="ptask-retry" type="button">${escText(fallback?ctx.t('pt_watch'):ctx.t('pt_retry'))}</button>`:'')+'</div>';}
 const button=host.querySelector('.ptask-retry');
 if(button)button.onclick=()=>{if(button.disabled)return;button.disabled=true;if(fallback)Promise.resolve(watchFallback(host,ctx,st,opts,button)).catch(()=>{});else Promise.resolve(mount(host,ctx,opts)).catch(()=>{});};
}
async function waitCredit(ctx,host,before,opts){
 const {api,t,toast}=ctx;toast(t('pt_checking'));
 for(const wait of [2000,3000,4000,5000,6000,8000,10000,12000,15000,20000]){
  await new Promise(r=>setTimeout(r,wait));
  let st;try{st=await api('task',taskArgs(opts));}catch{continue;}
  if(st.last_credited_at&&String(st.last_credited_at)!==before){document.dispatchEvent(new CustomEvent('waiz:bonus-complete',{detail:{source:'partner-task'}}));ctx.audio.play('reward');toast(t('pt_added',{n:ctx.n(st.points)}),{art:'points',silent:true});ctx.refresh().then(()=>{}).catch(()=>{});mount(host,ctx,opts);return;}
 }
 toast(t('pt_wait'));
}
async function watchFallback(host,ctx,st,opts,button){
 const {watchPair,api,t,toast}=ctx,before=String(st?.last_credited_at||'');
 if(typeof watchPair!=='function'){taskStatus(host,ctx,st,t('pt_ad_error'),opts,true,true);return;}
 try{
  const result=await watchPair(()=>api('task.ad',taskArgs(opts)),{requestVar:'partner_task',quick:true});
  if(result.ok||result.pending){
   await waitCredit(ctx,host,before,opts);
   let latest=null;try{latest=await api('task',taskArgs(opts));}catch{}
   if(host.isConnected&&latest&&String(latest.last_credited_at||'')===before)taskStatus(host,ctx,latest,t('pt_wait'),opts,true,true);
   return;
  }
  const message=result.half?t('pt_wait'):(result.error?.message||t('pt_ad_error'));
  taskStatus(host,ctx,st,message,opts,true,true);
 }catch(error){taskStatus(host,ctx,st,error.message||t('pt_ad_error'),opts,true,true);}
}
function taskArgs(opts){return {slot:Number(opts.slot||1),scope:String(opts.scope||'watch_lounge')};}
function showUnavailable(host,ctx,st,opts){
 if(!host.isConnected)return;
 if(Number(st?.cooldown_seconds)>0){showCooldown(host,ctx,st,opts);return;}
 const complete=!!st&&Number(st.daily)>0&&Number(st.done_today)>=Number(st.daily);
 const disabled=!!st&&st.enabled===false;
 const message=!st?ctx.t('pt_error'):complete?ctx.t('pt_complete'):ctx.t('pt_unavailable');
 taskStatus(host,ctx,st,message,opts,!complete&&!disabled,false);
}
function showOpenTask(host,ctx,st,opts,args){
 const button=`<button class="ptask-retry ptask-open" type="button">${escText(ctx.t('pt_open'))}</button>`;
 host.innerHTML=card(ctx,st,button,opts.compact);
 const el=host.querySelector('.ptask-open');if(!el)return;
 el.onclick=e=>ctx.pending(e.currentTarget,async()=>{
  let armed;try{armed=await ctx.api('task.arm',args);}catch{if(host.isConnected)taskStatus(host,ctx,st,ctx.t('pt_error'),opts,true,false);return;}
  if(!host.isConnected)return;
  if(!armed?.available||!armed?.armed){showUnavailable(host,ctx,armed,opts);return;}
  await renderAdsTask(host,ctx,armed,opts);
 });
}
async function renderAdsTask(host,ctx,st,opts){
 const W=window.WaizTaskCards;
 // The server arms this task only after the player's explicit Open task tap, before AdsGram is mounted.
 try{if(W)await W.loadSdk(st.sdk_url);else{await loadSdk(st.sdk_url);await Promise.race([customElements.whenDefined('adsgram-task'),new Promise((_,r)=>setTimeout(()=>r(Error('timeout')),8000))]);}}catch{if(host.isConnected)taskStatus(host,ctx,st,ctx.t('pt_error'),opts,true,true);return;}
 if(!host.isConnected)return;
 host.innerHTML=card(ctx,st,'',opts.compact);
 const html=`<span slot="reward" class="ptask-reward">+${ctx.n(st.points)}</span><button type="button" slot="button" class="ptask-btn">${ctx.t('pt_go')}</button><button type="button" slot="claim" class="ptask-btn claim">${ctx.t('pt_check')}</button><span slot="done" class="ptask-done">${ctx.t('pt_done')}</span>`;
 const before=String(st.last_credited_at||'');let checking=false;
 const reward=()=>{if(checking)return;checking=true;waitCredit(ctx,host,before,opts);};
 const body=host.querySelector('.ptask-body');
 if(!W){ // shared helper missing (partial upload): the previous behaviour
  const el=document.createElement('adsgram-task');el.setAttribute('data-block-id',st.block_id);el.className='ptask-el';el.innerHTML=html;
  el.addEventListener('reward',reward);
  el.addEventListener('onBannerNotFound',()=>taskStatus(host,ctx,st,ctx.t('pt_unavailable'),opts,true,true));
  el.addEventListener('onError',()=>taskStatus(host,ctx,st,ctx.t('pt_error'),opts,true,true));
  el.addEventListener('onTooLongSession',()=>taskStatus(host,ctx,st,ctx.t('pt_session'),opts,true,true));
  el.addEventListener('click',()=>{ctx.audio.play('tap');});
  body.append(el);return;
 }
 // Provider cache time is not a placement cooldown. A stale cached task or no inventory offers the verified video
 // fallback on this card; server cooldowns are checked against args.scope only.
 W.mount(body,{block:st.block_id,className:'ptask-el',html,onReward:reward,
  labels:{loading:ctx.t('pt_loading'),next:ctx.t('pt_next'),none:ctx.t('pt_none'),error:ctx.t('pt_error'),session:ctx.t('pt_session'),retry:ctx.t('pt_retry')},
  onStale:()=>{taskStatus(host,ctx,st,ctx.t('pt_unavailable'),opts,true,true);return true;},
  onNone:info=>{taskStatus(host,ctx,st,ctx.t('pt_unavailable'),opts,true,true);return true;},
  onError:kind=>{taskStatus(host,ctx,st,kind==='session'?ctx.t('pt_session'):ctx.t('pt_error'),opts,true,true);return true;}});
 body.addEventListener('click',()=>{ctx.audio.play('tap');});
}
function showCooldown(host,ctx,st,opts){
 if(host._ptaskCooldownTimer)clearInterval(host._ptaskCooldownTimer);
 let until=Date.now()+Math.max(0,Number(st.cooldown_seconds)||0)*1000;
 host.innerHTML=card(ctx,st,`<div class="ptask-status" role="status" aria-live="polite"></div><button class="ptask-retry" type="button" disabled></button>`,opts.compact);
 const note=host.querySelector('.ptask-status'),button=host.querySelector('.ptask-retry');
 const paint=()=>{const left=Math.max(0,Math.ceil((until-Date.now())/1000)),time=Math.floor(left/60)+':'+String(left%60).padStart(2,'0');
  note.textContent=left?'This task button is cooling down.':'AdsGram task ready.';
  button.textContent=left?ctx.t('pt_next',{t:time}):ctx.t('pt_open');
  if(!left){clearInterval(host._ptaskCooldownTimer);host._ptaskCooldownTimer=0;mount(host,ctx,opts);}
 };
 paint();if(until>Date.now())host._ptaskCooldownTimer=setInterval(paint,1000);
}
export async function mount(host,ctx,opts={}){
 if(!host)return;if(host._ptaskCooldownTimer)clearInterval(host._ptaskCooldownTimer);ctx.registerStrings(STR);const {t,glyph,pending}=ctx;const args=taskArgs(opts);
 let st;try{st=await ctx.api('task',args);}catch{taskStatus(host,ctx,null,t('pt_error'),opts);return;}
 if(!host.isConnected)return;
 if(st&&Number(st.cooldown_seconds)>0){showCooldown(host,ctx,st,opts);return;}
 if(!st||!st.available){
  showUnavailable(host,ctx,st,opts);return;
 }
 if(st.demo){
  host.innerHTML=card(ctx,st,`<div class="ptask-demo"><span>${glyph('sparkle','xs')}${t('pt_demo_sub')}</span><button class="btn btn-primary btn-sm ptask-demo-go" type="button">${glyph('check','xs')}${t('pt_demo')}</button></div>`,opts.compact);
  host.querySelector('.ptask-demo-go').onclick=e=>pending(e.currentTarget,async()=>{const before=String(st.last_credited_at||'');await ctx.api('task.arm',args);await ctx.api('task.demo',args);await waitCredit(ctx,host,before,opts);});
  return;
 }
 // A pending task on this placement is resumed; a fresh task is armed only after an explicit tap.
 if(st.armed){await renderAdsTask(host,ctx,st,opts);return;}
 showOpenTask(host,ctx,st,opts,args);
}

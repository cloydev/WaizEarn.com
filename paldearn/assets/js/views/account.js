// Account (V3 compact · overview 19, 23): Help & support, Settings, Watch Lounge, Other apps.
// Settings save on change; Watch Lounge offers available ads within the shared daily limits and cooldown.
let ctx;
export function init(context){ctx=context;}
const LANGS={en:'English',fil:'Filipino',id:'Bahasa Indonesia',th:'ไทย',ms:'Bahasa Melayu'};
// Regions/currencies match the server lists (config/app.php + waiz-locale country map). Names come from the browser.
const REGION_CODES=['PH','ID','TH','MY','VN','KH','SG','IN','JP','KR','CN','HK','AE','SA','TR','GB','DE','FR','IT','ES','NL','IE','AU','NZ','CA','US'];
const CC_CUR={PH:'PHP',KH:'KHR',TH:'THB',VN:'VND',ID:'IDR',IN:'INR',GB:'GBP',AU:'AUD',NZ:'USD',SG:'SGD',MY:'MYR',KR:'KRW',CN:'CNY',HK:'HKD',AE:'AED',SA:'SAR',JP:'JPY',TR:'TRY',CA:'USD',US:'USD',DE:'EUR',AT:'EUR',FR:'EUR',IT:'EUR',ES:'EUR',NL:'EUR',BE:'EUR',PT:'EUR',IE:'EUR',FI:'EUR',GR:'EUR'};
const CURRENCIES=['PHP','USD','IDR','THB','MYR','VND','KHR','SGD','INR','JPY','KRW','CNY','HKD','AED','SAR','TRY','EUR','GBP','AUD','CAD'];
const regionName=cc=>{try{return new Intl.DisplayNames([document.documentElement.lang||'en'],{type:'region'}).of(cc)||cc;}catch{return cc;}};
const curLabel=c=>{try{const sym=new Intl.NumberFormat('en',{style:'currency',currency:c,currencyDisplay:'narrowSymbol'}).formatToParts(0).find(p=>p.type==='currency')?.value||'';return sym&&sym!==c?`${c} · ${sym}`:c;}catch{return c;}};
const tile=key=>ctx.toneTile(key);

// ---------- Help & support ----------
export async function help(){
 const {page,t,api,art,glyph,esc,$,$$,pending,toast,go}=ctx;
 const topics=[['energy','energy',t('hp_t_energy'),t('hp_t_energy_sub')],['rankings','trophy',t('hp_t_rank'),t('hp_t_rank_sub')],['levels','level:1',t('hp_t_levels'),t('hp_t_levels_sub')],['missions','checkin',t('hp_t_goals'),t('hp_t_goals_sub')],['convert','wallet',t('hp_t_money'),t('hp_t_money_sub')],['team','piggy',t('hp_t_piggy'),t('hp_t_piggy_sub')],['invite','friends',t('hp_t_invite'),t('hp_t_invite_sub')],['lounge','lounge',t('hp_t_lounge'),t('hp_t_lounge_sub')]];
 // Minimal: the 4-step journey is one animated tutorial (not four stacked cards), topics are an icon grid, and the
 // support form opens in a sheet — the whole page fits one phone screen.
 const journey=[[t('hp_s1'),t('hp_s1d'),'pop:points:+250'],[t('hp_s2'),t('hp_s2d'),'flow:points>gold'],[t('hp_s3'),t('hp_s3d'),'ladder'],[t('hp_s4'),ctx.isPH()?t('hp_s4d'):t('hp_s4d_intl',{v:ctx.money(Number(ctx.state()?.money_rules?.min_withdraw_micro||100000000)*10)}),'flow:blue>wallet']];
 page({title:t('help'),body:`<div class="sx" id="hp">
  <button class="hp-tour" id="hp-tour"><span class="hp-tour-fx" aria-hidden="true"></span><span class="hp-tour-path" aria-hidden="true">${['points','gold','trophy','blue'].map((a,i)=>`${i?'<i></i>':''}<span style="--d:${i*.35}s">${art(a,26)}</span>`).join('')}</span><span class="tt"><b>${t('hp_how')}</b><small>${t('hp_tour_sub')}</small></span><span class="hp-play">${glyph('play')}</span></button>
  <div class="sx-h"><h2>${t('hp_topics')}</h2></div>
  <section class="hp-grid">${topics.map(([r,a,l])=>`<button class="hp-tile" data-route="${r}">${art(a,40)}<b>${l}</b></button>`).join('')}<button class="hp-tile" id="hp-privacy">${glyph('shield')}<b>${t('hp_t_privacy')}</b></button></section>
  <section class="sx-tray flush"><button class="sx-row" id="hp-contact">${glyph('chat')}<span class="tt"><b>${t('hp_contact')}</b><small>${t('hp_contact_sub')}</small></span>${glyph('chevron','chev')}</button></section>
  <div id="hp-tickets"></div></div>`});
 $('#hp-tour').onclick=()=>ctx.helpSheet({title:t('hp_how'),steps:journey.map(([a,b,v])=>({vis:v,t:a,d:b}))});
 $('#hp-privacy').onclick=()=>ctx.helpSheet({title:t('hp_t_privacy'),steps:[{vis:'pop:profile',t:t('hp_p1'),d:t('hp_p1d')},{vis:'pop:wallet:••••',t:t('hp_p2'),d:t('hp_p2d')},{vis:'pop:chat:No PIN',t:t('hp_p3'),d:t('hp_p3d')}]});
 const loadTickets=async()=>{try{const d=await api('support');$('#hp-tickets').innerHTML=d.tickets.length?`<div class="sx-h"><h2>${t('hp_tickets')}</h2></div><section class="sx-tray flush">${d.tickets.map(x=>`<div class="sx-row tk-row"><span class="tt"><b>#${esc(x.id)} · ${esc(x.subject)}</b><small>${esc(x.message)}</small>${x.reply?`<small style="color:var(--ink);margin-top:4px"><b style="display:inline;font-size:12.5px">${t('hp_reply')}:</b> ${esc(x.reply)}</small>`:''}</span><span class="sx-tag ${x.status==='closed'||x.reply?'mint':'action'}">${esc(t('hp_status_'+x.status)||x.status)}</span></div>`).join('')}</section>`:'';}catch{}};
 loadTickets();
 $('#hp-contact').onclick=()=>{ctx.openSheet({title:t('hp_contact'),body:`<form class="sx-form" id="hp-form"><label>${t('hp_subject')}<input class="field" name="subject" minlength="3" maxlength="120" required></label><label>${t('hp_message')}<textarea class="field" name="message" minlength="10" maxlength="2000" required placeholder="${t('hp_message_ph')}"></textarea></label><button class="btn btn-primary btn-md">${t('hp_send')}</button></form>`});
  $('#hp-form').onsubmit=e=>{e.preventDefault();pending(e.submitter,async()=>{await api('support',Object.fromEntries(new FormData(e.target)));ctx.closeSheet();toast(t('hp_sent'));loadTickets();});};};
}

// ---------- Settings ----------
export function settings(){
 const {page,t,api,glyph,esc,$,$$,refresh,toast}=ctx,s=ctx.state(),p=s.preferences||{},u=s.ui_preferences||{};
 const sel=(name,opts,val)=>`<select name="${name}" aria-label="${t('st_'+name)}">${opts.map(([k,v])=>`<option value="${esc(k)}" ${val===k?'selected':''}>${esc(v)}</option>`).join('')}</select>`;
 page({title:t('settings'),body:`<div class="sx" id="st">
  <div class="sx-h"><h2>${t('st_look')}</h2></div>
  <section class="sx-tray flush">
   <div class="sx-row st-row">${tile('settings')}<span class="tt"><b>${t('st_theme')}</b></span><span class="st-seg" role="group" aria-label="${t('st_theme')}">${['system','light','dark'].map(v=>`<button data-theme-set="${v}" aria-pressed="${(p.theme||'system')===v}">${v==='system'?t('st_theme_default'):t('st_theme_'+v)}</button>`).join('')}</span></div>
   <div class="sx-row st-row">${tile('streak')}<span class="tt"><b>${t('st_motion')}</b><small>${t('st_motion_sub')}</small></span>${sel('motion',[['system',t('st_motion_system')],['reduce',t('st_motion_reduce')],['full',t('st_motion_full')]],u.motion||'system')}</div></section>
  <div class="sx-h"><h2>${t('st_feel')}</h2></div>
  <section class="sx-tray flush">
   <label class="sx-row st-row">${tile('lounge')}<span class="tt"><b>${t('st_sound')}</b><small>${t('st_sound_sub')}</small></span><input type="checkbox" class="switch" name="sound" ${u.sound!==false?'checked':''}></label>
   <label class="sx-row st-row"><span class="st-pad" aria-hidden="true"></span><span class="tt"><b>${t('st_volume')}</b><small id="volume-value">${u.volume??65}%</small></span><input class="volume-control" type="range" min="0" max="100" name="volume" value="${u.volume??65}" aria-label="Game sound volume"></label>
   <div class="sx-row sound-preview"><span class="tt"><b>${t('sound_preview')}</b><small>${t('sound_preview_sub')}</small></span><button type="button" class="btn btn-soft" id="sound-test" ${u.sound===false||Number(u.volume??65)===0?'disabled':''}>${glyph('music')}${t('sound_test')}</button></div>
   <label class="sx-row st-row">${tile('practice')}<span class="tt"><b>${t('st_haptics')}</b><small>${t('st_haptics_sub')}</small></span><input type="checkbox" class="switch" name="haptics" ${u.haptics?'checked':''}></label></section>
  <div class="sx-h"><h2>${t('notifications')}</h2></div>
  <section class="sx-tray flush">
   <label class="sx-row st-row">${tile('bell')}<span class="tt"><b>${t('st_bot_updates')}</b><small>${t('st_bot_updates_sub')}</small></span><input type="checkbox" class="switch" name="bot_updates" data-bot-updates ${s.bot_updates!==false?'checked':''}></label></section>
  <div class="sx-h"><h2>${t('st_region_title')}</h2></div>
  <section class="sx-tray flush">
   <div class="sx-row st-row">${tile('apps')}<span class="tt"><b>${t('st_language')}</b></span>${sel('language',Object.entries(LANGS),p.language||'en')}</div>
   <div class="sx-row st-row">${tile('friends')}<span class="tt"><b>${t('st_country')}</b></span>${sel('country',[...new Set([...REGION_CODES,p.country||'PH'])].map(c=>[c,regionName(c)]).sort((a,b)=>a[1].localeCompare(b[1])),p.country||'PH')}</div>
   <div class="sx-row st-row">${tile('convert')}<span class="tt"><b>${t('st_currency')}</b><small>${esc(({'USD base':t('st_fx_src_usd'),'Waiz published rate':t('st_fx_src_waiz'),'No rate available':t('st_fx_src_none')})[s.fx?.source]||s.fx?.source||'')}${s.fx?.as_of?' · '+new Date(s.fx.as_of).toLocaleDateString():''}</small></span>${sel('currency',[...new Set([...CURRENCIES,p.currency||'USD'])].map(c=>[c,curLabel(c)]),p.currency||'USD')}</div></section>
  <p class="sx-note">${t('st_fx_note')}</p>
  <div class="sx-h"><h2>${t('st_community')}</h2></div>
  <section class="sx-tray flush"><button class="sx-row" id="st-cashouts" data-waiz-payouts><img class="st-ext" src="images/cashouts.webp" alt="" width="34" height="34" loading="lazy"><span class="tt"><b>PAYOUTS</b><small>${t('st_cashouts_sub')}</small></span>${glyph('external','chev')}</button></section>
  <section class="sx-tray flush"><button class="sx-row" id="st-tutorial" data-waiz-tutorials="paldearn">${tile('help')}<span class="tt"><b>${t('st_tutorial')}</b><small>${t('st_tutorial_sub')}</small></span>${glyph('play','chev')}</button></section>
  <section class="sx-tray flush"><button class="sx-row" data-route="profile">${tile('profile')}<span class="tt"><b>${t('profile')}</b></span>${glyph('chevron','chev')}</button><button class="sx-row" data-route="help">${tile('help')}<span class="tt"><b>${t('help')}</b></span>${glyph('chevron','chev')}</button></section>
  <div class="sx-h"><h2>${t('st_about')}</h2></div>
  <section class="sx-tray flush"><button class="sx-row" id="st-recover">${tile('profile')}<span class="tt"><b>${t('st_recover')}</b><small>${t('st_recover_sub')}</small></span>${glyph('chevron','chev')}</button></section></div>`});
 ctx.wire($('#st'));
 // PAYOUTS (formerly CASHOUTS; operator 2026-10-23, renamed 2026-11-26): the public Telegram channel where sent payouts'
 // receipts are posted. Never required — shown only here in Settings and on the Withdraw page.
 // Settings › About › Recover my old account (2026-11-28, shared/account-recovery.js via app.js peRecovery()).
 $('#st-recover').onclick=()=>{const W=window.peRecovery?.();if(W)W.open();};
 $('#st-cashouts').onclick=()=>{const u='https://t.me/+WrL7WGJPEqdhM2U1',tg=window.Telegram?.WebApp;if(tg?.initData&&tg.openTelegramLink)tg.openTelegramLink(u);else window.open(u,'_blank','noopener');};
 const save=async(kind,data)=>{try{await api(kind,data);await refresh();toast(t('st_saved'));}catch(e){toast(e.message);settings();}};
 $$('[data-theme-set]').forEach(b=>b.onclick=async()=>{$$('[data-theme-set]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));await save('preferences',{theme:b.dataset.themeSet});});
 $$('#st select').forEach(el=>el.onchange=()=>el.name==='motion'?save('ui.preferences',{motion:el.value}):save('preferences',el.name==='country'?{country:el.value,currency:CC_CUR[el.value]||'USD'}:{[el.name]:el.value}).then(()=>{if(el.name==='language'||el.name==='country')settings();}));
 const volume=$('#st [name=volume]');volume.oninput=()=>{$('#volume-value').textContent=volume.value+'%';ctx.state().ui_preferences.volume=Number(volume.value);ctx.audio.sync();$('#sound-test').disabled=!ctx.audio.enabled()||Number(volume.value)===0;};volume.onchange=()=>save('ui.preferences',{volume:Number(volume.value)});
 $('#sound-test').onclick=async e=>{await ctx.audio.unlock();ctx.audio.play('promotion','',3);};
 // Notifications (2026-11-26): @paldearn_bot's automatic updates (raffle, rankings, events) — saved for the bot, not the screen.
 const notify=$('#st [data-bot-updates]');if(notify)notify.onchange=async()=>{const want=notify.checked;notify.disabled=true;
  try{const r=await api('bot.updates',{on:want?1:0});const on=typeof r?.on==='boolean'?r.on:want;notify.checked=on;ctx.state().bot_updates=on;toast(t(on?'st_bot_updates_on':'st_bot_updates_off'));}
  catch(e){notify.checked=!want;toast(e.message);}finally{notify.disabled=false;}};
 $$('#st .switch:not([data-bot-updates])').forEach(el=>el.onchange=async()=>{ctx.state().ui_preferences[el.name]=el.checked;ctx.audio.sync();await save('ui.preferences',{[el.name]:el.checked});const test=$('#sound-test');if(test)test.disabled=!ctx.audio.enabled()||Number(ctx.state().ui_preferences.volume??65)===0;});
}

// ---------- Watch Lounge ----------
export function lounge(){
 const {page,t,art,glyph,pending,watchAd,go,$}=ctx,s=ctx.state(),ads=s.arcade?.rules?.ads||{attempts:15,cooldown_seconds:90},en=s.arcade?.energy||{};
 const used=Number(en.attempts_used||0),cool=0,left=Math.max(0,(ads.attempts||15)-used);
 const ready=s.ads_ready&&left>0&&cool<=0;
 const why=!s.ads_ready?t('lw_no_ads'):!left?t('lw_cap'):cool>0?t('lw_cool',{n:cool}):'';
 page({title:t('lounge'),help:()=>ctx.helpSheet({title:t('lw_how'),steps:[{vis:'pop:lounge',t:t('lw_h1'),d:t('lw_h1d')},{vis:'pop:ad:▶',t:t('lw_h2'),d:t('lw_h2d')},{vis:'pop:points:+25',t:t('lw_h3'),d:t('lw_h3d')},{vis:'adrank:x:+1,000',t:t('lw_h4'),d:t('lw_h4d')}],rules:[{t:t('lw_r_limits'),html:`<ul><li>Optional ads have a daily quota of ${ads.attempts||15}. Each button has its own 90-second timer; other ad buttons remain available.</li><li>${t('lw_r2')}</li><li>${t('lw_r3')}</li></ul>`}]}),body:`<div class="sx">
  <p class="hint-glow">${glyph('sparkle','xs')}<span>${ctx.hint?ctx.hint('hint_ads'):''}</span></p>
  <div class="lw-cards">
   <article class="lw-card"><div class="lw-media">${art('lounge',58)}<span class="lw-play">${glyph('play')}</span></div><div class="lw-body"><b>${t('lw_points')}</b><small>${t('lw_points_sub')}</small><button class="btn btn-primary" id="lw-watch" ${ready?'':'disabled'}>${glyph('video')}${t('lw_watch')}</button></div></article>
   <article class="lw-card"><div class="lw-media alt">${art('energy',58)}<span class="lw-play">${glyph('play')}</span></div><div class="lw-body"><b>${t('lw_energy')}</b><small>${t('lw_energy_sub',{a:Number(en.ads_used||0),b:Number(en.ad_grants||10)})}</small><button class="btn btn-soft" data-route="energy">${glyph('bolt')}${t('lw_get_energy')}</button></div></article>
   ${s.wheel?.enabled?`<article class="lw-card lw-wheel"><div class="lw-media wheel">${art('ticket',58)}<span class="lw-play">${glyph('play')}</span></div><div class="lw-body"><b>${t('spin_wheel')}</b><small>${art('ticket',14)}×${ctx.n(s.wheel.tickets||0)} · ${art('blue',14)}${s.wheel.jackpot_blue_micro!=null?ctx.countAsset('blue',s.wheel.jackpot_blue_micro):'—'}</small><button class="btn btn-soft" data-route="wheel">${glyph('refresh')}${t('spin')}</button></div></article>`:''}
  </div>
  <div id="lw-task"></div>
  ${why?`<div class="sx-warn">${glyph('info')}<span>${why}</span></div>`:''}
  <div class="lw-limits"><div><b>${left}</b>${t('lw_left')}</div><div><b>${t('lw_gap',{n:Number(ads.cooldown_seconds)||90})}</b>${t('lw_between')}</div><div><b>+25</b>${t('lw_per_ad')}</div></div>
  <p class="sx-note">${t('lw_honest')}</p></div>`});
 ctx.wire(document.querySelector('.sx'));
 ctx.bindAdButton($('#lw-watch'),'lounge',()=>watchAd());
 import('../partner-task.js?v='+window.PALD_PUBLIC.version).then(m=>m.mount(document.getElementById('lw-task'),ctx,{slot:1,scope:'watch_lounge'})).catch(()=>{});
}

// ---------- Other apps ----------
export function apps(){
 const {page,t,esc,glyph,$$}=ctx,list=ctx.state().other_apps||[];
 page({title:t('other_apps'),body:`<div class="sx"><section class="sx-tray flush">${list.length?list.map((x,i)=>`<button class="sx-row ap-row" data-app="${i}"><span class="ap-logo">${x.logo?`<img src="${esc(x.logo)}" alt="" width="46" height="46" loading="lazy">`:`<span class="ap-mark">${esc(String(x.name).slice(0,1))}</span>`}</span><span class="tt"><b>${esc(x.name)}</b><small>${esc(x.description||'')}</small></span><span class="ap-open">${glyph('external','xs')}${t('ap_open')}</span></button>`).join(''):`<div class="sx-empty"><b>${t('ap_none')}</b></div>`}</section><p class="sx-note">${t('ap_note_bot')}</p></div>`});
 $$('[data-app]').forEach(b=>b.onclick=()=>{const x=list[Number(b.dataset.app)];const url=x.bot?`https://t.me/${x.bot}`:x.url;const tg=window.Telegram?.WebApp;if(tg?.openTelegramLink&&/^https:\/\/t\.me\//.test(url))tg.openTelegramLink(url);else window.open(url,'_blank','noopener');});
}

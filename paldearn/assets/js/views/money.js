// Money (V3 compact · overview 12, 13, 18): Wallet, Convert (sheet + page), quote review, Withdraw,
// Withdrawal history, Shopoints and the legacy balance. Server quotes are the only authority; previews say so.
let ctx;
export function init(c){ctx=c;}

const DEC={points:0,gold:3,blue:6,iron:0};
const RULES={points_to_gold_milli:10,gold_milli_to_blue_micro:10,min_points:10000,min_gold_milli:1000000,min_withdraw_micro:100000000,fee:0,quote_seconds:300,base_points_per_iron:50,payout_currency:'PHP'};
const R=()=>({...RULES,...(ctx.state().money_rules||{})});
// Pald Earn weekly allowance (2026-12-16): counted in pesos by the server and shown in pesos, or in dollars for a player
// whose currency is USD — the same choice as the server's refusal message (WalletService::weeklyRoom).
const weekUsd=()=>String(ctx.state()?.preferences?.currency||'').toUpperCase()==='USD';
const fixed2=v=>(Math.round(v*100)/100).toLocaleString(undefined,{minimumFractionDigits:Number.isInteger(v)?0:2,maximumFractionDigits:2});
const weekMoney=(php,a)=>{const v=Number(php)||0;return weekUsd()?'$'+fixed2(Math.round(v/(Number(a?.php_per_usd)||60)*100)/100):'₱'+fixed2(v);};
const weekStack=(top,sub)=>`<span style="display:inline-flex;flex-direction:column;align-items:flex-end;line-height:1.25;text-align:right">${top}<small style="font-weight:600;font-size:11.5px;opacity:.78">${sub}</small></span>`;
const weekReset=iso=>{const d=new Date(iso);return isNaN(d)?'':d.toLocaleString(undefined,{weekday:'short',hour:'numeric',minute:'2-digit'});};
const weekOn=a=>!!a&&!a.unlimited&&!a.unavailable&&Number(a.limit_php??a.base_php)>0;
const weekRule=r=>{const a=r.weekly_allowance;return a&&Number(a.base_php)>0?`<li>${ctx.t('wd_week_rule',{b:weekMoney(a.base_php,a),f:weekMoney(a.per_friend_php,a),days:a.friend_days,m:weekMoney(a.max_php,a)})}</li>`:'';};
const lostAnswer=e=>['NETWORK','TIMEOUT','INVALID_RESPONSE'].includes(e?.code)||Number(e?.status)>=500;
const name=a=>ctx.t({points:'points',gold:'gold',blue:'blue',iron:'irons'}[a]||a);
const amt=(a,v,size=18)=>`<span class="amt-s">${ctx.art(a,size)}${ctx.countAsset(a,v)}</span>`;
const MARK={TON:'ton.svg',GCash:'gcash.webp',Maya:'maya.webp',PayPal:'paypal.webp'};
const mark=m=>`<span class="wl-mark" aria-hidden="true"><img src="../images/wallet-methods/${MARK[m]||'wallet.svg'}" alt="" width="32" height="32"></span>`;
export function parseUnits(value,decimals){const raw=String(value).trim().replace(/,/g,'');if(!new RegExp('^\\d+(?:\\.\\d{1,'+Math.max(1,decimals)+'})?$').test(raw))throw Error(ctx.t('mn_bad_amount'));const [whole,fraction='']=raw.split('.');if(!decimals&&fraction)throw Error(ctx.t('mn_whole_points'));return (BigInt(whole)*10n**BigInt(decimals)+BigInt(fraction.padEnd(decimals,'0')||'0')).toString();}
const plain=(a,units)=>{const d=DEC[a]||0,v=BigInt(String(units||0)),f=10n**BigInt(d);return (v/f).toString()+(d&&v%f?'.'+String(v%f).padStart(d,'0').replace(/0+$/,''):'');};

// ---------- help ----------
function help(topic){const {helpSheet,t,n,countAsset}=ctx,r=R();
 const rate1=countAsset('gold',10000*r.points_to_gold_milli),rate2=countAsset('blue',1000000*r.gold_milli_to_blue_micro);
 if(topic==='shop')return helpSheet({title:t('sp_how'),steps:[{vis:'pop:iron:+4',t:t('sp_h1'),d:t('sp_h1d')},{vis:'flow:iron>points',t:t('sp_h2'),d:t('sp_h2d')},{vis:'pop:shop:✓',t:t('sp_h3'),d:t('sp_h3d')}],rules:[{t:t('sp_r_packs'),html:`<table><tr><th>${t('irons')}</th><th>${t('points')}</th><th>${t('sp_limit')}</th></tr>${(ctx.state().packs||[]).map(([i,p,f])=>`<tr><td>${n(i)}</td><td>${n(p)}</td><td>${f==='week'?t('sp_once_week'):t('sp_once_day')}</td></tr>`).join('')}</table>`},{t:t('sp_r_rules'),html:`<ul><li>${t('sp_r1',{n:r.base_points_per_iron})}</li><li>${t('sp_r2')}</li><li>${t('sp_r3')}</li><li>${t('sp_r4')}</li></ul>`}]});
 if(topic==='withdraw')return helpSheet({title:t('wd_how'),steps:[{vis:'pop:wallet',t:t('wd_h1'),d:t(ctx.isPH()?'wd_h1d':'wd_h1d_intl')},{vis:'pop:blue:'+countAsset('blue',r.min_withdraw_micro)+'+',t:t('wd_h2',{n:countAsset('blue',r.min_withdraw_micro)}),d:t('wd_h2d')},{vis:'flow:blue>wallet',t:t('wd_h3'),d:t('wd_h3d')},{vis:'pop:history:✓',t:t('wd_h4'),d:t('wd_h4d')}],rules:[{t:t('wd_r_status'),html:`<ul><li><b>${t('wd_s_requested')}</b> · ${t('wd_sd_requested')}</li><li><b>${t('wd_s_under_review')}</b> · ${t('wd_sd_review')}</li><li><b>${t('wd_s_approved')}</b> · ${t('wd_sd_approved')}</li><li><b>${t('wd_s_processing')}</b> · ${t('wd_sd_sending')}</li><li><b>${t('wd_s_paid')}</b> · ${t('wd_sd_paid')}</li><li><b>${t('wd_s_rejected')}</b> / <b>${t('wd_s_cancelled')}</b> · ${t('wd_sd_back')}</li><li><b>${t('wd_s_failed')}</b> · ${t('wd_sd_help')}</li></ul>`},{t:t('wd_r_rules'),html:`<ul><li>${t('wd_r1',{n:countAsset('blue',r.min_withdraw_micro)})}</li><li>${Number(r.withdraw_fee_percent||0)>0?t('wd_r2',{p:Number(r.withdraw_fee_percent)}):t('wd_r2_free')}</li>${weekRule(r)}<li>${t('wd_r3')}</li><li>${t('wd_r4')}</li></ul>`}]});
 helpSheet({title:t('cv_how'),steps:[{vis:'pop:points:+',t:t('cv_h1'),d:t('cv_h1d')},{vis:'flow:points>gold',t:t('cv_h2'),d:t('cv_h2d',{a:n(10000),b:rate1})},{vis:'flow:gold>blue',t:t('cv_h3'),d:t('cv_h3d',{a:n(1000),b:rate2})},{vis:'flow:blue>wallet',t:t('cv_h4'),d:t('cv_h4d',{n:countAsset('blue',r.min_withdraw_micro)})}],rules:[{t:t('cv_r_limits'),html:`<ul><li>${t('cv_r1',{a:n(r.min_points),b:countAsset('gold',r.min_gold_milli)})}</li><li>${t('cv_r2')}</li><li>${t('cv_r3',{n:Math.round(r.quote_seconds/60)})}</li><li>${t('cv_r4')}</li></ul>`},{t:t('cv_r_local'),html:`<p>${t('cv_r5')}</p>`}]});}

// ---------- convert (sheet from a balance capsule, or #convert page) ----------
function convertMarkup(asset,inPage){const {t,art,glyph,countAsset}=ctx,b=ctx.state().balances||{},r=R(),to=asset==='points'?'gold':'blue',min=asset==='points'?r.min_points:r.min_gold_milli;
 const rate=asset==='points'?`${ctx.n(10000)} ${name('points')} = ${countAsset('gold',10000*r.points_to_gold_milli)} ${name('gold')}`:`${ctx.n(1000)} ${name('gold')} = ${countAsset('blue',1000000*r.gold_milli_to_blue_micro)} ${name('blue')}`;
 const start=BigInt(String(b[asset]||0))>=BigInt(min)?plain(asset,min):plain(asset,min);
 return `<div class="cv" id="cv">
  <label class="cv-box">${art(asset,38)}<span><small>${t('cv_give')} · ${name(asset)}</small><input id="cv-in" inputmode="decimal" autocomplete="off" value="${start}" aria-label="${t('cv_give')} ${name(asset)}"></span><button type="button" class="sx-mini" id="cv-max">${t('max')}</button></label>
  <div class="cv-mid" aria-hidden="true"><span>${glyph('arrow')}</span></div>
  <div class="cv-box">${art(to,38)}<span><small>${t('cv_get')} · ${name(to)}</small><b class="get" id="cv-out">—</b></span><span class="cv-side" id="cv-local"></span></div>
  <div class="cv-err" id="cv-err" role="alert"></div>
  <div class="cv-facts"><div><span>${t('cv_balance')}</span><b>${amt(asset,b[asset]||0,16)}</b></div><div><span>${t('cv_rate')}</span><b>${rate}</b></div><div><span>${t('cv_min')}</span><b>${countAsset(asset,min)} ${name(asset)}</b></div><div><span>${t('cv_fee')}</span><b>${r.fee?r.fee:t('cv_no_fee')}</b></div></div>
  <button class="btn btn-primary btn-md btn-block" id="cv-go">${asset==='points'?t('cv_to_gold'):t('cv_to_blue')}</button>
  ${inPage?'':`<button class="sx-help" id="cv-help" style="justify-self:center">${glyph('help')}${t('how_it_works')}</button>`}
 </div>`;}
function wireConvert(asset){const {t,countAsset,money,api,pending,$}=ctx,b=ctx.state().balances||{},r=R(),to=asset==='points'?'gold':'blue',min=BigInt(asset==='points'?r.min_points:r.min_gold_milli),factor=BigInt(asset==='points'?r.points_to_gold_milli:r.gold_milli_to_blue_micro);
 const input=$('#cv-in'),out=$('#cv-out'),err=$('#cv-err'),go=$('#cv-go'),local=$('#cv-local');
 const check=()=>{let units;try{units=BigInt(parseUnits(input.value,DEC[asset]));}catch(e){out.textContent='—';local.textContent='';err.textContent=input.value.trim()?e.message:'';go.disabled=true;return null;}
  const credit=units*factor;out.textContent=countAsset(to,credit.toString());local.textContent=to==='blue'?'≈ '+money(Number(credit)*10):'';
  const have=BigInt(String(b[asset]||0));err.textContent=units<min?t('cv_below_min',{n:countAsset(asset,min.toString())}):units>have?t('cv_need_more',{n:countAsset(asset,(units-have).toString()),a:name(asset)}):'';go.disabled=!!err.textContent;return units;};
 input.oninput=check;check();
 $('#cv-max').onclick=()=>{input.value=plain(asset,b[asset]||0);check();};
 $('#cv-help')&&($('#cv-help').onclick=()=>help('convert'));
 go.onclick=e=>{const units=check();if(units==null)return;pending(e.currentTarget,async()=>reviewQuote(await api('quote',{kind:'convert',asset,amount:units.toString()})));};}
/** Points / Gold → Obsidian is offered while Obsidian Mining is on and its conversion is not paused (homeCard.convert). */
const obsOn=()=>{const m=ctx.state()?.mining;return !!m?.enabled&&m.convert!==false;};
/** Where the change goes (2026-11-13): one switch at the top of both change sheets — Points → Gold | Obsidian,
 *  Gold → Blue | Obsidian — each choice with its rate. Obsidian swaps in views/obsidian.js convertSheet (same sheet,
 *  no close/open); its switch brings the player back here. Only while Obsidian Mining is on. */
export function destTabs(asset,active){const {t,art,countAsset}=ctx;if(!obsOn())return '';const r=R(),first=asset==='points'?'gold':'blue';
 const rate=k=>k==='obs'?t(asset==='gold'?'cv_obs_gold_rate':'cv_obs_pts_rate'):asset==='points'?`${ctx.n(10000)} ${name('points')} = ${countAsset('gold',10000*r.points_to_gold_milli)} ${name('gold')}`:`${ctx.n(1000)} ${name('gold')} = ${countAsset('blue',1000000*r.gold_milli_to_blue_micro)} ${name('blue')}`;
 return `<div class="cv-dest" role="tablist" aria-label="${t('cv_dest_label')}">${[first,'obs'].map(k=>`<button type="button" role="tab" data-cv-dest="${k}" aria-selected="${k===active}"><span class="cv-dest-art">${art(k==='obs'?'obsedian':k,30)}</span><span class="cv-dest-tx"><small>${t('cv_dest_to')}</small><b>${k==='obs'?t('cv_dest_obs'):name(k)}</b><em>${rate(k)}</em></span></button>`).join('')}</div>`;}
export function wireDestTabs(root,asset){root?.querySelectorAll('[data-cv-dest]').forEach(b=>b.onclick=async()=>{if(b.getAttribute('aria-selected')==='true')return;try{ctx.audio?.play?.('tap');}catch{}
 if(b.dataset.cvDest==='obs'){try{const m=await ctx.view('obsidian');await m.convertSheet(asset,{from:'change'});}catch(e){ctx.toast(e.message);}}else conversion(asset);});}
export function conversion(asset='points'){if(asset==='points-gold')asset='points';if(asset==='gold-blue')asset='gold';if(!['points','gold'].includes(asset))asset='points';
 const {openSheet,t,art,glyph,countAsset,moneyAsset}=ctx,b=ctx.state().balances||{};
 // With the destination switch the balance already shows under the amount (Your balance), so the old head row goes.
 const tabs=destTabs(asset,asset==='points'?'gold':'blue');
 const head=tabs||`<div class="sx-row" style="border:0;padding-top:0">${art(asset,30)}<span class="tt"><b>${amt(asset,b[asset]||0)} ${name(asset)}</b><small>${asset==='gold'?`≈ ${moneyAsset('gold',b.gold||0)} (${t('cv_estimate')})`:t('cv_points_sub')}</small></span><span></span></div>`;
 const links=asset==='points'?`<div class="sx-actions" style="margin-top:4px"><button class="btn btn-soft btn-sm" data-route="games">${glyph('gamepad')}${t('cv_play')}</button><button class="btn btn-soft btn-sm" data-route="shop">${art('iron',18)}${t('cv_use_irons')}</button></div>`:`<div class="sx-actions" style="margin-top:4px"><button class="btn btn-soft btn-sm" data-route="rankings">${glyph('trophy')}${t('rankings')}</button><button class="btn btn-soft btn-sm" data-route="wallet">${glyph('wallet')}${t('wallet')}</button></div>`;
 openSheet({title:tabs?t(asset==='points'?'cv_title_points':'cv_title_gold'):asset==='points'?t('cv_title_pg'):t('cv_title_gb'),cls:'cv-sheet',body:`${head}${convertMarkup(asset,false)}${links}`});wireConvert(asset);wireDestTabs(document.getElementById('sheet-body'),asset);}
/** The Convert page: Points to Gold | Gold to Blue | Obsidian (2026-11-14, owner: "add the converting of Obsidian in the
 *  Convert modal"). The Obsidian tab is the same Points / Gold → OBS form as the Obsidian sheet, inline on the page
 *  (views/obsidian.js convertInto) — the server quote and its daily limits decide, as before. */
export function convertPage(asset='points'){if(asset==='obsidian')asset='obs';if(!['points','gold','obs'].includes(asset)||(asset==='obs'&&!obsOn()))asset='points';
 const {page,t,art,glyph,$$}=ctx,tabs=[['points',t('cv_tab_pg')],['gold',t('cv_tab_gb')],...(obsOn()?[['obs',`${art('obsedian',18)}${t('cv_dest_obs')}`]]:[])];
 const rows=[['points','gold','cv_tab_pg'],['gold','blue','cv_tab_gb']].filter(([a])=>a!==asset).map(([a,to,k])=>`<button class="sx-row cv-switch" data-cv="${a}"><span class="cv-pair">${art(a,24)}${glyph('arrow')}${art(to,24)}</span><span class="tt"><b>${t(k)}</b></span><span></span>${glyph('chevron','chev')}</button>`).join('');
 page({title:t('cv_page'),help:()=>help('convert'),body:`<div class="sx"><div class="sx-seg" role="tablist">${tabs.map(([k,l])=>`<button role="tab" data-cv="${k}" aria-selected="${asset===k}">${l}</button>`).join('')}</div>
  ${asset==='obs'?`<section class="sx-tray cv-obs-tray" id="cv-obs"><div class="sx-sk" style="height:300px;border-radius:18px"></div></section>`:`<section class="sx-tray">${convertMarkup(asset,true)}</section>`}
  <section class="sx-tray flush">${rows}<button class="sx-row" data-route="wallet">${art('wallet',24)}<span class="tt"><b>${t('wallet')}</b></span>${glyph('chevron','chev')}</button></section></div>`});
 $$('[data-cv]').forEach(b=>b.onclick=()=>{if(b.getAttribute('aria-selected')!=='true')convertPage(b.dataset.cv);});
 if(asset==='obs')ctx.view('obsidian').then(m=>m.convertInto(document.getElementById('cv-obs'))).catch(e=>ctx.toast(e.message));else wireConvert(asset);}

// ---------- quote review (convert, Shopoints, withdraw) ----------
export async function reviewQuote(q){const {openSheet,t,esc,pending,api,refresh,closeSheet,toast,go,glyph,countAsset,n,$}=ctx,d=q.details,b=ctx.state().balances||{};
 const after=d.from&&b[d.from]!=null?(BigInt(String(b[d.from]))-BigInt(String(d.debit))).toString():null;
 const rows=d.to?[[t('qt_use'),amt(d.from,d.debit)],[t('qt_get'),amt(d.to,d.credit)],...(after!=null?[[t('qt_left',{a:name(d.from)}),amt(d.from,after)]]:[]),[t('cv_fee'),t('cv_no_fee')]]
  :[[t('qt_use'),amt('blue',d.debit)],[t('qt_to'),`${mark(d.method)}<span>${esc(d.method)} · ${esc(d.masked)}</span>`],
   /* Withdrawal fee (2026-11-30): the quote fixes it, so the payout below is exactly what is sent. */
   ...(Number(d.fee_minor||0)>0?[[t('qt_gross'),`${esc(d.currency)} ${n(Number(d.gross_minor||0)/100,2)}`],[t('qt_fee'),`${esc(String(d.fee_percent??''))}% · ${esc(d.currency)} ${n(Number(d.fee_minor)/100,2)}`]]:[]),
   [t('qt_payout'),`${esc(d.currency)} ${n(Number(d.payout_minor)/100,2)}`],...(weekOn(d.allowance)?[[t('qt_week_after'),weekStack(weekMoney(d.allowance.after_php,d.allowance),esc(t('wd_week_resets',{d:weekReset(d.allowance.resets_at)})))]]:[]),[t('qt_rate'),`<span style="font-weight:600;font-size:12.5px">${esc(d.fx?.source||'')} · ${d.fx?.as_of?new Date(d.fx.as_of).toLocaleString():''}</span>`],...(Number(d.fee_minor||0)>0?[]:[[t('cv_fee'),t('cv_no_fee')]])];
 const ends=Date.now()+(q.expires_in||300)*1000;
 openSheet({title:q.kind==='withdraw'?t('qt_title_wd'):q.kind==='shop'?t('qt_title_shop'):t('qt_title_cv'),body:`<div class="qt">${rows.map(([k,v])=>`<div><span>${k}</span><b>${v}</b></div>`).join('')}</div><p class="qt-exp" id="qt-exp"></p>${q.kind==='withdraw'?`<div class="sx-warn info" style="margin-top:8px">${glyph('info')}<span>${t('qt_wd_note')}</span></div>`:''}`,foot:`<button class="btn btn-primary btn-md btn-block" id="quote-confirm">${t('confirm')}</button>`});
 const exp=$('#qt-exp'),btn=$('#quote-confirm');const timer=setInterval(()=>{if(!exp.isConnected)return clearInterval(timer);const s=Math.max(0,Math.ceil((ends-Date.now())/1000));exp.textContent=s?t('qt_valid',{time:`${Math.floor(s/60)}:${String(s%60).padStart(2,'0')}`}):t('qt_expired');if(!s){clearInterval(timer);btn.disabled=true;}},500);
 btn.onclick=e=>pending(e.currentTarget,async()=>{
  // Payout repair (2026-12-16): confirming the same quote again is safe (the server answers with what it stored, never a
  // second request). A lost answer is asked once more; if that is lost too the player checks the history instead of
  // starting over. A stale or expired quote closes this sheet. A failed refresh never turns a saved request into an error.
  try{await api('quote.confirm',{id:q.id});}
  catch(x){const why=x?.payload?.reason;if(why==='QUOTE_STALE'||why==='QUOTE_EXPIRED'){closeSheet();throw x;}if(!lostAnswer(x))throw x;
   await new Promise(r=>setTimeout(r,1200));
   try{await api('quote.confirm',{id:q.id});}catch(y){if(!lostAnswer(y))throw y;closeSheet();toast(t('qt_check_history'));if(q.kind==='withdraw')go('withdrawals');return;}}
  try{await refresh();}catch(_){/* saved: the next screen loads fresh */}
  closeSheet();toast(q.kind==='withdraw'?t('qt_wd_done'):q.kind==='shop'?t('qt_shop_done',{n:countAsset('points',d.credit)}):t('qt_cv_done',{n:countAsset(d.to,d.credit),a:name(d.to)}),{art:d.to||'blue'});if(q.kind==='withdraw')go('withdrawals');else ctx.navigate();});}

// ---------- wallet ----------
export async function wallet(){
 const {api,page,t,art,glyph,esc,countAsset,moneyAsset,contextMenu,confirmAction,toast,$,$$,closeSheet,n}=ctx;
 page({title:t('wallet'),help:()=>help('convert'),active:'wallet',body:`<div class="sx" id="wl"><div class="sx-sk" style="height:190px"></div><div class="sx-sk" style="height:44px"></div><div class="sx-sk" style="height:200px"></div></div>`});
 let w,h;try{[w,h]=await Promise.all([api('wallet'),api('history').catch(()=>({transactions:[]}))]);}catch(e){$('#wl').innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 const s=ctx.state();s.balances=w.balances;s.fx=w.fx;const prog=await ctx.view('progress');
 $('#wl').innerHTML=`
  <section class="sx-tray flush" aria-label="${t('wl_balances')}">${['points','gold','blue','obs','iron'].map(a=>{if(a==='obs')return obsWalletRow(w,s);const route={points:'convert/points',gold:'convert/gold',blue:'withdraw',iron:'shop'}[a],label=t(a==='iron'?'wl_buy':a==='blue'?'wd_withdraw':'cv_convert');return `<div class="sx-row wl-cur">${art(a,26)}<span class="tt"><b>${name(a)}</b>${a==='blue'?`<small>≈ ${moneyAsset('blue',w.balances.blue)}</small>`:''}</span><span class="v">${countAsset(a,w.balances[a])}</span><button type="button" class="sx-mini wl-currency-action" data-route="${route}" aria-label="${esc(label+' · '+name(a))}">${glyph(a==='iron'?'bag':a==='blue'?'wallet':'arrow')}<span>${label}</span></button></div>`;}).join('')}
   ${Number(w.held_blue||0)>0?`<div class="wl-held"><span>${t('wl_on_hold')}</span><b>${amt('blue',w.held_blue,16)}</b></div>`:''}
   <div class="sx-actions wl-actions" style="padding-bottom:12px"><button class="btn btn-primary btn-md" id="wl-convert">${t('cv_convert')}</button><button class="btn btn-soft btn-md" data-route="withdraw">${t('wd_withdraw')}</button></div></section>
  <section class="sx-tray flush"><button class="sx-row" data-route="withdrawals">${art('wallet',26)}<span class="tt"><b>${t('wd_history')}</b><small>${t('wl_history_sub')}</small></span>${glyph('chevron','chev')}</button></section>
  <section class="sx-tray wl-live" aria-label="${t('wl_live_title')}"><div class="wl-live-head"><h2>${t('wl_live_title')}</h2><span>${t('wl_live')}</span></div><div id="wl-live">${liveRows(w.live_withdrawals||[])}</div></section>
  <div class="sx-h"><h2>${t('history')}</h2><button class="lnk" data-route="history">${t('see_all')}</button></div>
  ${h.transactions.length?prog.transactions(h.transactions.slice(0,4)):`<section class="sx-tray"><div class="sx-empty">${art('empty-wallet',56)}<b>${t('hx_empty')}</b><p>${t('hx_empty_sub')}</p></div></section>`}
  ${s.profile.legacy_points?`<section class="sx-tray flush"><button class="sx-row" data-route="legacy">${art('points',26)}<span class="tt"><b>${t('lg_legacy')}</b><small>${n(s.profile.legacy_points)} ${name('points')}</small></span>${glyph('chevron','chev')}</button></section>`:''}`;
 const liveTimer=setInterval(async()=>{const el=document.querySelector('#wl-live');if(!el||document.hidden)return;try{const d=await api('withdrawals.live');if(el.isConnected)el.innerHTML=liveRows(d.withdrawals||[]);}catch{}},30000);ctx.onRouteChange(()=>clearInterval(liveTimer));
 ctx.wire($('#wl'));$('#wl-obs')?.addEventListener('click',async()=>{try{(await ctx.view('obsidian')).walletSheet();}catch(e){toast(e.message);}});$('#wl-convert').onclick=()=>conversion(BigInt(String(w.balances.gold||0))>=BigInt(R().min_gold_milli)&&BigInt(String(w.balances.points||0))<BigInt(R().min_points)?'gold':'points');
}
/** Obsidian in the wallet (2026-11-13): the balance and a Redeem button that opens the Obsidian wallet sheet
 *  (USDT on TON — every safety gate stays on the server). Shown while mining is on, or whenever OBS is held. */
function obsWalletRow(w,s){const {t,art,esc}=ctx,units=Number(w.balances?.obsidian||0);if(!s?.mining?.enabled&&units<=0)return '';
 // Truncated, never rounded up — the same 4 decimals as the Obsidian wallet (a balance must never read higher than it is).
 const obs4=Math.floor(units/1e3)/1e4,obsTxt=obs4.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:4}),usd=Math.floor(units/1e5)/1e4;
 const usdt=usd.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:usd>0&&usd<1?4:2});
 return `<div class="sx-row wl-cur wl-obs">${art('obsedian',26)}<span class="tt"><b>${t('cv_dest_obs')}</b><small>≈ ${usdt} USDT</small></span><span class="v">${obsTxt}</span><button type="button" class="sx-mini wl-currency-action" id="wl-obs" aria-label="${esc(t('wd_withdraw')+' · '+t('cv_dest_obs'))}">${ctx.glyph('wallet')}<span>${t('wd_withdraw')}</span></button></div>`;}
/** A payout in the viewer's own money (2026-10-31): pesos only for a viewer in the Philippines; anyone else sees their currency. */
function payoutAmount(x){const {n}=ctx,cur=String(x.currency||'PHP');if(ctx.isPH()||cur===(ctx.state().fx?.usable?ctx.state().fx.currency:'USD')){try{return new Intl.NumberFormat(undefined,{style:'currency',currency:cur,currencyDisplay:'narrowSymbol',maximumFractionDigits:2}).format(Number(x.payout_minor)/100);}catch{return cur+' '+n(Number(x.payout_minor)/100,2);}}return ctx.money(Number(x.usd_nano||0));}
function liveRows(rows){const {esc,n,art,t}=ctx;return rows.length?rows.map(x=>x.item?`<div class="sx-row wl-live-row">${art(x.item.icon||'wallet',32)}<span class="tt"><b>${esc(x.name)}</b><small>${esc(x.item.label)} · ${x.status==='paid'?t('wl_delivered'):t('wl_approved')}</small></span><span class="v">${art(x.item.category==='mlbb'?'mlbb':x.item.category==='codm'?'codm':'roblox',22)}</span></div>`:`<div class="sx-row wl-live-row">${mark(x.method)}<span class="tt"><b>${esc(x.name)}</b><small>${esc(x.method)} · ${x.status==='paid'?t('wl_paid'):t('wl_approved')}</small></span><span class="v">${esc(payoutAmount(x))}</span></div>`).join(''):`<p class="sx-note left">${t('wl_live_empty')}</p>`;}
export function destination(method,saved=null,after=null){const {openSheet,t,api,pending,closeSheet,toast,esc,$}=ctx;
 const label=method==='TON'?t('wl_f_ton'):method==='PayPal'?t('wl_f_paypal'):t('wl_f_mobile'),hint=method==='TON'?t('wl_h_ton'):method==='PayPal'?t('wl_h_paypal'):t('wl_h_mobile');
 const qrOn=saved?.mode==='qr';
 openSheet({title:t('wl_details_for',{m:methodName(method)}),body:`<form class="sx-form" id="dest-form"><div class="sx-warn info">${ctx.glyph('shield')}<span>${t('wl_safe')}</span></div><label>${t('wl_f_name')}<input class="field" name="name" maxlength="120" value="${esc(saved?.account_name||'')}" autocomplete="name" required></label><div id="dest-qr"></div><label id="dest-acc"${qrOn?' hidden':''}>${label}<input class="field" name="account" type="${method==='PayPal'?'email':'text'}" maxlength="190" inputmode="${method==='GCash'||method==='Maya'?'tel':'text'}" autocomplete="off"${qrOn?'':' required'} placeholder="${esc(hint)}"></label>${saved&&!qrOn?`<p class="sx-note left">${t('wl_reenter')}</p>`:''}<div class="sx-warn" role="note">${ctx.glyph('info')}<span>${t('wl_no_refund')}</span></div></form>`,foot:`<button class="btn btn-primary btn-md btn-block" id="dest-save">${t('wl_save')}</button>`});
 // Account details or a QR code (2026-10-22): the QR replaces the account field for this method.
 const accBox=$('#dest-acc'),accIn=accBox.querySelector('input');let qr=null;
 if(window.WaizPayoutQr){const host=$('#dest-qr');host.innerHTML=WaizPayoutQr.switchHtml(qrOn?'qr':'details',{details:t('wl_mode_details'),qr:t('wl_mode_qr')})+WaizPayoutQr.boxHtml({url:saved?.qr||'',hidden:!qrOn,title:t('wl_qr_title',{m:method}),hint:t('wl_qr_hint',{m:method}),change:t('wl_qr_change')});qr=WaizPayoutQr.bind(host,{change:t('wl_qr_change'),onMode:m=>{accBox.hidden=m==='qr';accIn.required=m!=='qr';}});}
 $('#dest-save').onclick=e=>{const f=$('#dest-form'),qrMode=!!(qr&&qr.mode()==='qr');if(qrMode&&!qr.hasImage()){qr.error(t('wl_qr_needed'));return;}if(!f.reportValidity())return;pending(e.currentTarget,async()=>{const data=Object.fromEntries(new FormData(f));if(qrMode){delete data.account;Object.assign(data,{mode:'qr',qr:qr.image()});}await api('wallet.save',{method,...(saved?{id:saved.id}:{}),...data});closeSheet();toast(t('wl_saved'));if(typeof after==='function')setTimeout(after,220);else if(/^#(withdraw|redeem)/.test(location.hash))ctx.go('redeem/cash');else wallet();});};}

/** Every TON payout is USDT on TON (owner, 2026-11-24): the stored method stays 'TON', players read "USDT on TON". */
const methodName=m=>m==='TON'?'USDT on TON':m;
/** Add payout details: pick TON, PayPal, GCash or Maya, then enter your own account. */
export function methodPicker(w,after=null){const {openSheet,t,esc,glyph}=ctx;openSheet({title:t('wd_pick_title'),body:`<p class="sx-note left" style="margin:0 2px 10px">${t('wd_pick_sub')}</p><section class="sx-tray flush">${Object.entries(w.methods||{}).map(([m,on])=>{const saved=(w.wallets||[]).find(x=>x.method===m);return `<button class="sx-row wl-method${on?'':' off'}" data-pick="${esc(m)}" ${on?'':'disabled'}>${mark(m)}<span class="tt"><b>${esc(methodName(m))}</b><small class="${saved?'wl-saved':''}">${saved?esc(saved.masked)+' · '+t('wd_saved'):on?t(m==='TON'?'wd_m_ton':m==='PayPal'?'wd_m_paypal':'wd_m_mobile'):t('wl_unavailable')}</small></span>${glyph(saved?'edit':'chevron','chev')}</button>`;}).join('')}</section><div class="sx-warn info" style="margin-top:10px">${glyph('shield')}<span>${t('wl_safe')}</span></div>`});document.querySelectorAll('[data-pick]').forEach(b=>b.onclick=async()=>{const m=b.dataset.pick,saved=(w.wallets||[]).find(x=>x.method===m);try{await ctx.api('wallet.select',{method:m});}catch{}destination(m,saved||null,after);});}
// ---------- withdraw ----------
export async function withdraw(){
 const {api,page,t,art,glyph,esc,countAsset,money,pending,$,$$}=ctx;
 page({title:t('wd_withdraw'),help:()=>help('withdraw'),body:`<div class="sx" id="wd"><div class="sx-sk" style="height:90px"></div><div class="sx-sk" style="height:150px"></div></div>`});
 let w;try{w=await api('wallet');}catch(e){$('#wd').innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 const s=ctx.state();s.balances=w.balances;s.fx=w.fx;if(w.money_rules)s.money_rules=w.money_rules;const r=R(),blue=BigInt(String(w.balances.blue||0)),min=BigInt(r.min_withdraw_micro),max=BigInt(r.max_withdraw_micro);
 const pick=w.wallets.find(x=>x.method===w.selected)||w.wallets[0];
 // Withdrawal fee (2026-11-30, Pald Earn admin › Redeem › Withdrawal fee): shown here, fixed exactly in the quote.
 const feePct=Math.max(0,Number(r.withdraw_fee_percent||0)),feeMin=Math.max(0,Number(r.withdraw_fee_min_php||0)),{n}=ctx;
 $('#wd').innerHTML=`
  <section class="sx-tray"><small class="muted" style="font-size:12.5px;font-weight:700">${t('wd_available')}</small><div class="row between" style="margin-top:2px"><span class="amt-s lg">${art('blue',28)}${countAsset('blue',w.balances.blue)}</span><span class="muted small">≈ ${money(Number(w.balances.blue||0)*10)}</span></div>${Number(w.held_blue||0)>0?`<div class="wl-held"><span>${t('wl_on_hold')}</span><b>${amt('blue',w.held_blue,16)}</b></div>`:''}</section>
  <div class="sx-h"><h2>${t('wd_send_to')}</h2><button class="lnk" id="wd-add-top">${glyph('plus','xs')}${t('wd_add_method')}</button></div>
  ${w.wallets.length?`<div class="wd-dest" role="radiogroup" aria-label="${t('wd_send_to')}">${w.wallets.map(x=>`<div class="wd-item"><label class="wd-opt">${mark(x.method)}<span class="tt"><b style="font-size:14px">${esc(x.method)}</b><small style="display:block;font-size:12px;color:var(--ink-2)">${esc(x.masked)}</small></span><input type="radio" name="wd-wallet" value="${esc(x.id)}" ${pick&&x.id===pick.id?'checked':''}></label><button type="button" class="icon-btn sm wd-more" data-more="${esc(x.id)}" aria-label="${t('wd_manage_one',{m:x.method})}">${glyph('more')}</button></div>`).join('')}</div>`
   :`<div class="sx-warn">${glyph('info')}<span>${t('wd_no_dest')}</span></div><button class="btn btn-soft btn-md btn-block" id="wd-add">${glyph('plus')}${t('wd_add_dest')}</button>`}
  <section class="sx-tray"><label class="cv-box">${art('blue',38)}<span><small>${t('wd_amount')}</small><input id="wd-in" inputmode="decimal" autocomplete="off" value="${plain('blue',r.min_withdraw_micro)}"></span><button type="button" class="sx-mini" id="wd-max">${t('max')}</button></label><div class="cv-err" id="wd-err" role="alert"></div>
   <div class="cv-facts"><div><span>${t('cv_min')}</span><b>${countAsset('blue',r.min_withdraw_micro)} ${name('blue')} · ${money(r.min_withdraw_micro*10)}</b></div><div><span>${t('wd_maximum')}</span><b>${countAsset('blue',max.toString())} ${name('blue')} · ${money(Number(max)*10)}</b></div><div><span>${t('cv_fee')}</span><b>${feePct>0?`${feePct}%${feeMin>0?' · min ₱'+n(feeMin,2):''}`:t('cv_no_fee')}</b></div>${weekOn(w.allowance)?`<div><span>${t('wd_week_left')}</span><b>${weekStack(weekMoney(w.allowance.left_php,w.allowance),esc(t('wd_week_resets',{d:weekReset(w.allowance.resets_at)})))}</b></div>`:''}<div><span>${t('wd_you_get')}</span><b id="wd-get">—</b></div></div></section>
  <button class="btn btn-primary btn-md btn-block" id="wd-review" ${w.wallets.length?'':'disabled'}>${t('wd_review')}</button>
  <p class="sx-note">${t('wd_no_gates')}</p>`;
 ctx.wire($('#wd'));$$('#wd-add,#wd-add-top').forEach(b=>b.onclick=()=>methodPicker(w));
 $$('[data-more]').forEach(b=>b.onclick=e=>{e.preventDefault();const saved=w.wallets.find(x=>String(x.id)===b.dataset.more);if(!saved)return;ctx.contextMenu({items:[{label:t('wl_edit'),glyph:'edit',run:()=>destination(saved.method,saved)},{label:t('wl_remove'),glyph:'trash',run:()=>ctx.confirmAction(t('wl_remove_q',{m:saved.method}),t('wl_remove_detail'),async()=>{await api('wallet.remove',{id:saved.id});ctx.closeSheet();ctx.toast(t('wl_removed'));withdraw();},{danger:true,label:t('wl_remove')})}]});});
 const input=$('#wd-in'),err=$('#wd-err'),btn=$('#wd-review'),get=$('#wd-get');
 const check=()=>{let u;try{u=BigInt(parseUnits(input.value,6));}catch(e){err.textContent=input.value.trim()?e.message:'';get.textContent='—';btn.disabled=true;return null;}get.textContent='≈ '+money(Number(u)*10*(1-feePct/100));err.textContent=u<min?t('cv_below_min',{n:countAsset('blue',min.toString())}):u>max?t('wd_above_max',{n:countAsset('blue',max.toString())}):u>blue?t('cv_need_more',{n:countAsset('blue',(u-blue).toString()),a:name('blue')}):'';btn.disabled=!!err.textContent||!w.wallets.length;return u;};
 input.oninput=check;check();$('#wd-max').onclick=()=>{input.value=plain('blue',(blue<max?blue:max).toString());check();};
 btn.onclick=e=>{const u=check();const id=document.querySelector('input[name="wd-wallet"]:checked')?.value;if(u==null||!id)return;pending(e.currentTarget,async()=>reviewQuote(await api('quote',{kind:'withdraw',wallet_id:id,amount:u.toString()})));};
}
const STATUS=['requested','under_review','approved','processing','paid','failed','rejected','cancelled','refunded'];
const statusName=s=>ctx.t(STATUS.includes(s)?'wd_s_'+s:'wd_s_requested');
export async function withdrawals(){
 const {api,page,t,art,esc,n,glyph,openSheet,confirmAction,refresh,countAsset,$,$$,closeSheet}=ctx;
 page({title:t('wd_history'),help:()=>help('withdraw'),body:`<div class="sx" id="wh"><div class="sx-sk"></div><div class="sx-sk"></div></div>`});
 let w;try{w=await api('wallet');}catch(e){$('#wh').innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 $('#wh').innerHTML=w.withdrawals.length?`<section class="sx-tray flush">${w.withdrawals.map(x=>`<button class="sx-row r4" data-wd="${esc(x.public_id)}">${mark(x.method)}<span class="tt"><b>${esc(x.currency)} ${n(Number(x.payout_minor)/100,2)}</b><small>${x.legacy_points!=null?n(x.legacy_points)+' Points':countAsset('blue',x.blue_micro)+' '+name('blue')} · ${new Date(x.created_at.replace(' ','T')+'Z').toLocaleDateString()}</small></span><span class="wd-status ${esc(x.status)}">${statusName(x.status)}</span>${glyph('chevron','chev')}</button>`).join('')}</section>`
  :`<section class="sx-tray"><div class="sx-empty">${art('empty-wallet',56)}<b>${t('wd_none')}</b><p>${t('wd_none_sub')}</p><button class="btn btn-primary btn-sm" data-route="withdraw">${t('wd_withdraw')}</button></div></section>`;
 ctx.wire($('#wh'));
 $$('[data-wd]').forEach(b=>b.onclick=()=>{const x=w.withdrawals.find(r=>r.public_id===b.dataset.wd);openSheet({title:statusName(x.status),body:`<div class="qt"><div><span>${t('wd_request')}</span><b style="font-size:12.5px">${esc(x.public_id)}</b></div><div><span>${t('qt_use')}</span><b>${x.legacy_points!=null?n(x.legacy_points)+' Points':amt('blue',x.blue_micro)}</b></div><div><span>${t('qt_payout')}</span><b>${esc(x.currency)} ${n(Number(x.payout_minor)/100,2)}</b></div><div><span>${t('qt_to')}</span><b>${esc(x.method+' · '+x.destination_masked)}</b></div>${x.payment_ref?`<div><span>${t('wd_reference')}</span><b>${esc(x.payment_ref)}</b></div>`:''}</div>${x.reason?`<div class="sx-warn" style="margin-top:8px">${glyph('info')}<span>${esc(x.reason)}</span></div>`:''}<p class="sx-note" style="margin-top:8px">${t('wd_approved_note')}</p>`,foot:x.status==='requested'&&x.legacy_points==null?`<button class="btn btn-danger btn-md btn-block" id="wd-cancel">${t('wd_cancel')}</button>`:''});
  const c=$('#wd-cancel');if(c)c.onclick=()=>confirmAction(t('wd_cancel_q'),t('wd_cancel_detail'),async()=>{await api('withdraw.cancel',{id:x.public_id});await refresh();closeSheet();withdrawals();},{danger:true,label:t('wd_cancel')});});
}

// ---------- Shopoints ----------
export async function shop(){
 const {page,t,art,glyph,countAsset,n,api,pending,esc,$,$$}=ctx,s=ctx.state(),r=R();
 page({title:t('shopoints'),help:()=>help('shop'),body:`<div class="sx" id="sp"><div class="sx-sk" style="height:100px"></div><div class="sx-sk" style="height:300px"></div></div>`});
 let st;try{st=await api('shop.state');}catch{st={packs:(s.packs||[]).map(([iron,points,frequency],index)=>({index,iron,points,frequency,used:false}))};}
 const iron=BigInt(String(s.balances?.iron||0));
 const leftTo=iso=>{const ms=new Date(iso).getTime()-Date.now(),h=Math.floor(ms/3600000),m=Math.floor(ms%3600000/60000);return h>=24?`${Math.floor(h/24)}d ${h%24}h`:h?`${h}h ${m}m`:`${Math.max(1,m)}m`;};
 $('#sp').innerHTML=`
  <section class="sx-tray"><div class="sp-top">${art('shop',46)}<div><b>${t('sp_title')}</b><small>${t('sp_sub')}</small></div></div><div class="sp-bal"><span>${art('iron',20)}${countAsset('iron',s.balances?.iron||0)} ${name('iron')}</span><span>${art('points',20)}${countAsset('points',s.balances?.points||0)} ${name('points')}</span><button class="sx-help" id="sp-irons">${glyph('help')}${t('sp_get_irons')}</button></div></section>
  <section class="sx-tray flush">${st.packs.map(p=>{const extra=Math.round((p.points/(p.iron*(st.base_points_per_iron||r.base_points_per_iron))-1)*100),short=BigInt(p.iron)-iron;return `<div class="sx-row sp-pack${p.used?' used':''}">${art('points',34)}<span class="tt"><b><span>${n(p.points)} ${name('points')}</span>${extra>0?` <span class="sx-tag mint">${t('sp_extra',{n:extra})}</span>`:''}</b><small><span class="sp-cost">${art('iron',14)}${t('sp_cost',{n:n(p.iron)})}</span><span>${p.frequency==='week'?t('sp_once_week'):t('sp_once_day')}</span></small></span>${p.used?`<span class="sx-tag">${t(p.frequency==='week'?'sp_used_week':'sp_used_day')} · ${leftTo(p.resets_at)}</span>`:`<button class="sx-mini solid" data-pack="${p.index}" ${short>0n?`disabled aria-describedby="need-${p.index}"`:''}>${t('sp_buy')}<span class="sp-buy-cost">${n(p.iron)} ${name('iron')}</span></button>`}</div>${!p.used&&short>0n&&iron>0n?`<p class="sx-note left" id="need-${p.index}" style="margin:-6px 0 6px 46px;font-size:11.5px">${t('sp_need',{n:n(short.toString())})}</p>`:''}`;}).join('')}</section>
  <p class="sx-note">${t('sp_note')}</p>`;
 if(iron===0n)$('#sp .sx-tray').insertAdjacentHTML('beforeend',`<div class="sx-warn info" style="margin-top:10px">${glyph('info')}<span>${t('sp_no_irons')}</span></div>`);
 $('#sp-irons').onclick=()=>help('shop');
 $$('[data-pack]').forEach(b=>b.onclick=e=>pending(e.currentTarget,async()=>reviewQuote(await api('quote',{kind:'shop',pack:Number(b.dataset.pack)}))));
}

// ---------- legacy balance (pre-V2 Points kept at their original value) ----------
export async function legacy(){
 const {api,page,t,n,glyph,art,esc,pending,refresh,confirmAction,closeSheet,$,$$}=ctx;
 page({title:t('lg_legacy'),body:`<div class="sx" id="lgc"><div class="sx-sk" style="height:120px"></div></div>`});
 let held;try{held=await api('legacy.holds');}catch(e){$('#lgc').innerHTML=`<div class="sx-warn bad">${glyph('info')}<span>${esc(e.message)}</span></div>`;return;}
 const pts=Number(ctx.state().profile.legacy_points||0);
 // Legacy Points keep their peso value (1,000 = ₱1); outside the Philippines it is shown in the player's own money (₱60 = $1).
 const legacyValue=p=>ctx.isPH()?'₱'+n(p/1000,2):'≈ '+ctx.money(p/1000/60*1e9);
 $('#lgc').innerHTML=`<section class="sx-tray"><div class="row between"><span class="amt-s lg">${art('points',28)}${n(pts)}</span><span class="muted small">${esc(legacyValue(pts))}</span></div><p class="sx-note left" style="margin-top:6px">${t('lg_rate',{v:esc(legacyValue(1000))})}</p></section>
  ${(held.holds||[]).map(h=>`<section class="sx-tray"><div class="row between"><span>${n(h.points_held)} ${t('lg_held')}</span><button class="sx-mini" data-release="${esc(h.id)}">${t('lg_release')}</button></div></section>`).join('')}
  <section class="sx-tray"><form class="sx-form" id="lg-form"><label>${name('points')}<input class="field" name="points" type="number" min="100000" max="${R().max_legacy_points}" step="1" value="100000" required></label><label>${t('lg_method')}<select class="field" name="method"><option>GCash</option><option>Maya</option><option>PayPal</option><option>TON</option></select></label><label>${t('wl_f_name')}<input class="field" name="name" required maxlength="120"></label><label>${t('lg_destination')}<input class="field" name="account" required maxlength="190"></label><button class="btn btn-primary btn-md" ${pts<100000?'disabled':''}>${t('lg_request')}</button></form>${pts<100000?`<p class="sx-note" style="margin-top:6px">${t('lg_min')}</p>`:''}</section>`;
 $$('[data-release]').forEach(b=>b.onclick=e=>pending(e.currentTarget,async()=>{await api('legacy.release',{id:Number(b.dataset.release)});await refresh();legacy();}));
 $('#lg-form').onsubmit=e=>{e.preventDefault();const f=Object.fromEntries(new FormData(e.target));confirmAction(t('lg_legacy'),t('lg_confirm',{a:n(f.points),b:legacyValue(Number(f.points))}),async()=>{await api('legacy.withdraw',f);await refresh();closeSheet();wallet();});};
}

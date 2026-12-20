// Redeem with Blue (2026-10-29) — replaces "Withdraw". Categories: Cash · MLBB · CODM · Roblox.
// Cash keeps the payout-details + quote flow (WalletService); items send their details once (RedeemService::request).
// The server re-checks every price, balance and field; this screen only helps the player get them right first time.
let ctx,data=null,cat='cash';
export function init(c){ctx=c;}
const CATS=['cash','mlbb','codm','roblox'];
const CAT_ART={cash:'wallet',mlbb:'mlbb',codm:'codm',roblox:'roblox'};
const MARK={TON:'ton.svg',GCash:'gcash.webp',Maya:'maya.webp',PayPal:'paypal.webp'};
const mark=m=>`<span class="wl-mark" aria-hidden="true"><img src="../images/wallet-methods/${MARK[m]||'wallet.svg'}" alt="" width="32" height="32"></span>`;
const blueMicro=o=>BigInt(o.blue)*1000000n;
const have=()=>BigInt(String(data?.balances?.blue||0));
function phpOf(o){const fx=data?.php_fx,rate=Number(fx?.rate_million||60000000)/1e6;return o.php||(o.cat==='cash'?Math.round(o.usd*rate):0);}
// Cash options in the player's own money (2026-10-31): pesos in the Philippines, their local currency elsewhere
// (with the US$ payout underneath), plain US$ for a player whose currency is the dollar.
const usdOnly=()=>!(ctx.state().fx?.usable)||ctx.state().fx.currency==='USD';
function title(o){const {n}=ctx;if(o.cat==='cash')return data.ph?'₱'+n(phpOf(o)):usdOnly()?'$'+n(o.usd):ctx.money(o.usd*1e9);return o.label;}
function sub(o){const {n}=ctx;if(o.cat==='cash')return data.ph||!usdOnly()?'$'+n(o.usd):'';if(o.cat==='roblox'&&data.ph&&o.php)return '₱'+n(o.php);if(o.cat==='codm'&&o.cp)return '= '+n(o.cp)+' CP';return o.alt||'';}
/** The small line under an option; CODM shows its COD Points with the CP coin (cp.ico). */
function subHtml(o,size=16){const {esc,n,art}=ctx;if(o.cat==='codm'&&o.cp)return `<span class="rd-cp">= ${art('codm-cp',size)}<b>${n(o.cp)}</b> CP</span>`;return esc(sub(o));}
function statusKey(r){return r.status==='paid'&&r.item?'delivered':r.status;}

export async function redeem(category,optionId){
 const {page,t}=ctx;if(CATS.includes(category))cat=category;
 page({title:t('rd_title'),help:help,active:'wallet',body:`<div class="rd" id="rd"><div class="sx-sk" style="height:84px"></div><div class="sx-sk" style="height:52px"></div><div class="sx-sk" style="height:260px"></div></div>`});
 await load();
 if(optionId&&data){const o=data.catalog.options.find(x=>x.id===optionId&&x.active);if(o){cat=o.cat;paint();open(o);}}
}
async function load(){
 const host=document.getElementById('rd');
 try{data=await ctx.api('redeem');}catch(e){if(host)ctx.loadError(host,e,load);return;}
 const s=ctx.state();if(s){s.balances=data.balances;}
 paint();
}
function paint(){
 const {art,glyph,esc,t,countAsset,money,n}=ctx,host=document.getElementById('rd');if(!host||!data)return;
 const cats=data.catalog.categories.filter(c=>c.active);if(!cats.find(c=>c.id===cat))cat=cats[0]?.id||'cash';
 const opts=data.catalog.options.filter(o=>o.cat===cat&&o.active);
 host.innerHTML=`
  <section class="rd-bal"><span class="rd-bal-ic">${art('blue',40)}</span><span class="tt"><small>${t('rd_only_blue')}</small><b>${countAsset('blue',data.balances.blue)} <em>${t('rd_blue')}</em></b><small>≈ ${money(Number(data.balances.blue||0)*10)}${Number(data.held_blue)>0?` · ${t('rd_on_hold')} ${countAsset('blue',data.held_blue)}`:''}</small></span><button class="rd-hist" data-route="withdrawals" aria-label="${t('rd_history')}">${glyph('history')}</button></section>
  <nav class="rd-cats" role="tablist" aria-label="${t('rd_title')}">${cats.map(c=>`<button role="tab" data-cat="${c.id}" aria-selected="${c.id===cat}" class="rd-cat c-${c.id}"><span class="rd-cat-ic">${art(CAT_ART[c.id]||c.icon,30)}</span><span>${esc(t('rd_cat_'+c.id))}</span></button>`).join('')}</nav>
  <div class="rd-grid c-${cat}" id="rd-grid">${opts.map((o,i)=>{const short=blueMicro(o)>have();return `<button class="rd-opt${short?' short':''}" data-opt="${esc(o.id)}" style="--i:${i}"><span class="rd-opt-art">${art(o.icon||CAT_ART[o.cat],o.cat==='cash'?34:46)}</span><b class="rd-opt-name${title(o).length>15?' longer':title(o).length>12?' long':''}">${esc(title(o))}</b>${sub(o)?`<small class="rd-opt-sub">${subHtml(o)}</small>`:''}<span class="rd-opt-cost">${art('blue',14)}${n(o.blue)}</span>${short?`<span class="rd-opt-need">${t('rd_need',{n:countAsset('blue',(blueMicro(o)-have()).toString())})}</span>`:''}</button>`;}).join('')}</div>
  <button class="sx-row rd-row" data-route="withdrawals">${art('history',26)}<span class="tt"><b>${t('rd_history')}</b></span>${glyph('chevron','chev')}</button>
  <button class="sx-row rd-row rd-proof" id="rd-payouts" data-waiz-payouts><img class="st-ext" src="images/cashouts.webp" alt="" width="34" height="34" loading="lazy"><span class="tt"><b>PAYOUTS</b><small>${t('rd_payouts_sub')}</small></span>${glyph('external','chev')}</button>`;
 ctx.wire(host);
 // PAYOUTS (owner 2026-11-26, formerly CASHOUTS): proof of payouts on Telegram — only here and in Settings, never required.
 host.querySelector('#rd-payouts').onclick=()=>{const u='https://t.me/+WrL7WGJPEqdhM2U1',tg=window.Telegram?.WebApp;if(tg?.initData&&tg.openTelegramLink)tg.openTelegramLink(u);else window.open(u,'_blank','noopener');};
 host.querySelectorAll('[data-cat]').forEach(b=>b.onclick=()=>{if(cat===b.dataset.cat)return;cat=b.dataset.cat;ctx.audio.play('tap');ctx.setRoute('redeem/'+cat);paint();});
 host.querySelectorAll('[data-opt]').forEach(b=>b.onclick=()=>{const o=data.catalog.options.find(x=>x.id===b.dataset.opt);if(o)open(o);});
}
function head(o){const {art,esc,n}=ctx;return `<div class="rd-pick"><span class="rd-pick-art">${art(o.icon||CAT_ART[o.cat],56)}</span><span class="tt"><b>${esc(title(o))}</b>${sub(o)?`<small>${subHtml(o,16)}</small>`:''}</span><span class="rd-pick-cost">${art('blue',18)}${n(o.blue)}</span></div>`;}
function open(o){
 const {t,toast,countAsset}=ctx;
 if(blueMicro(o)>have()){toast(t('rd_need',{n:countAsset('blue',(blueMicro(o)-have()).toString())})+' Blue',{art:'blue'});return;}
 if(o.cat==='cash')return cashSheet(o);
 const cat=data.catalog.categories.find(c=>c.id===o.cat);return itemSheet(o,cat.delivery);
}

// ---------------------------------------------------------------- cash → saved destination → quote
async function cashSheet(o){
 const {openSheet,t,esc,glyph,pending,api}=ctx,money=await ctx.view('money');
 const w=data.wallets||[],pick=w.find(x=>x.method===data.selected)||w[0];
 // Withdrawal fee (2026-11-30): said before the player picks a destination; the quote then fixes the exact amounts.
 const fee=Math.max(0,Number(data.money_rules?.withdraw_fee_percent||0)),feeMin=Math.max(0,Number(data.money_rules?.withdraw_fee_min_php||0));
 const feeLine=fee>0?`<div class="sx-warn info" style="margin:10px 0 2px">${glyph('info')}<span>${esc(t('qt_fee'))}: ${esc(String(fee))}%${feeMin>0?' · min ₱'+esc(String(feeMin)):''} · ${esc(t('qt_payout'))} ≈ ${esc(ctx.money(Number(o.blue)*1e7*(1-fee/100)))}</span></div>`:'';
 // Weekly allowance (2026-12-16): what is left this week, before the player picks a destination.
 const wk=data.allowance,weekLine=wk&&!wk.unlimited&&!wk.unavailable&&Number(wk.limit_php)>0?`<div class="sx-warn info" style="margin:6px 0 2px">${glyph('info')}<span>${esc(t('wd_week_left'))}: ${esc(String(ctx.state()?.preferences?.currency||'').toUpperCase()==='USD'?'$'+((Number(wk.left_php)||0)/(Number(wk.php_per_usd)||60)).toFixed(2):'₱'+(Number(wk.left_php)||0).toLocaleString(undefined,{maximumFractionDigits:2}))} · ${esc(t('wd_week_resets',{d:new Date(wk.resets_at).toLocaleString(undefined,{weekday:'short',hour:'numeric',minute:'2-digit'})}))}</span></div>`:'';
 openSheet({title:t('rd_cat_cash'),cls:'rd-sheet',body:`${head(o)}${feeLine}${weekLine}<div class="sx-h"><h2>${t('rd_pick_dest')}</h2><button class="lnk" id="rd-add">${glyph('plus','xs')}${t('rd_add_dest')}</button></div>
  ${w.length?`<div class="wd-dest" role="radiogroup">${w.map(x=>`<label class="wd-opt">${mark(x.method)}<span class="tt"><b style="font-size:14px">${esc(x.method)}</b><small style="display:block;font-size:12px;color:var(--ink-2)">${esc(x.masked)}</small></span><input type="radio" name="rd-wallet" value="${esc(x.id)}" ${pick&&x.id===pick.id?'checked':''}></label>`).join('')}</div>`:`<div class="sx-warn">${glyph('info')}<span>${t(data.ph?'rd_no_dest':'rd_no_dest_intl')}</span></div>`}`,
  foot:`<button class="btn btn-primary btn-md btn-block" id="rd-review" ${w.length?'':'disabled'}>${t('rd_review')}</button>`});
 document.getElementById('rd-add').onclick=()=>money.methodPicker({methods:data.methods,wallets:data.wallets},()=>{load().then(()=>cashSheet(o));});
 document.getElementById('rd-review').onclick=e=>{const id=document.querySelector('input[name="rd-wallet"]:checked')?.value;if(!id)return;pending(e.currentTarget,async()=>money.reviewQuote(await api('quote',{kind:'withdraw',wallet_id:id,amount:blueMicro(o).toString()})));};
}

// ---------------------------------------------------------------- game items
function itemSheet(o,delivery){
 const {openSheet,t,glyph,pending,api,esc,art}=ctx;
 const form=delivery==='mlbb'?`<div class="rd-two"><label>${t('rd_mlbb_id')}<input class="field" name="game_id" inputmode="numeric" autocomplete="off" maxlength="12" placeholder="12345678" required></label><label>${t('rd_mlbb_zone')}<input class="field" name="zone" inputmode="numeric" autocomplete="off" maxlength="6" placeholder="1234" required></label></div>
   <label>${t('rd_mlbb_confirm')}<span class="rd-match"><input class="field" name="confirm_id" inputmode="numeric" autocomplete="off" maxlength="12" required><i id="rd-match" aria-live="polite"></i></span></label>
   <p class="rd-hint">${glyph('info','xs')}<span>${t('rd_mlbb_where')}</span></p>
   <label class="rd-check"><input type="checkbox" name="accept" required><span>${t('rd_mlbb_accept')}</span></label>`
  :delivery==='email'?`<label>${t('rd_email')}<input class="field" name="email" type="email" autocomplete="email" maxlength="190" required></label><label>${t('rd_email_confirm')}<span class="rd-match"><input class="field" name="confirm_email" type="email" autocomplete="off" maxlength="190" required><i id="rd-match" aria-live="polite"></i></span></label><p class="rd-hint warn">${glyph('info','xs')}<span>${t('rd_email_note')}</span></p>`
  :`<div class="sx-seg rd-seg" role="radiogroup"><button type="button" role="radio" data-ch="gcash" aria-checked="true">${t('rd_rbx_gcash')}</button><button type="button" role="radio" data-ch="load" aria-checked="false">${t('rd_rbx_load')}</button></div><input type="hidden" name="channel" value="gcash">
   <label>${t('rd_rbx_number')}<input class="field" name="number" inputmode="tel" autocomplete="tel" maxlength="16" placeholder="09XXXXXXXXX" required></label>
   <label class="rd-gcash">${t('rd_rbx_name')}<input class="field" name="name" autocomplete="name" maxlength="120"></label>
   <label class="rd-load" hidden>${t('rd_rbx_network')}<select class="field" name="network"><option>Globe/TM</option><option>Smart/TNT</option><option>DITO</option></select></label>
   <p class="rd-hint">${glyph('info','xs')}<span>${t('rd_rbx_note')}</span></p>`;
 openSheet({title:t('rd_cat_'+o.cat),cls:'rd-sheet',body:`${head(o)}<form class="sx-form rd-form" id="rd-form" novalidate>${form}<p class="rd-err" id="rd-err" role="alert"></p></form>`,foot:`<button class="btn btn-primary btn-md btn-block" id="rd-send">${t('rd_redeem_for',{n:''})}${art('blue',18)}${ctx.n(o.blue)}</button>`});
 const f=document.getElementById('rd-form'),err=document.getElementById('rd-err'),match=document.getElementById('rd-match');
 const sync=()=>{if(!match)return;const a=delivery==='mlbb'?f.game_id.value.trim():f.email.value.trim().toLowerCase(),b=delivery==='mlbb'?f.confirm_id.value.trim():f.confirm_email.value.trim().toLowerCase();match.className=b?(a===b?'ok':'bad'):'';match.textContent=b?(a===b?'✓':'✕'):'';match.title=b?t(a===b?'rd_mlbb_match':'rd_mlbb_nomatch'):'';};
 f.addEventListener('input',e=>{err.textContent='';if(delivery==='mlbb'&&['game_id','zone','confirm_id'].includes(e.target.name))e.target.value=e.target.value.replace(/\D+/g,'');sync();});
 f.querySelectorAll('[data-ch]').forEach(b=>b.onclick=()=>{f.channel.value=b.dataset.ch;f.querySelectorAll('[data-ch]').forEach(x=>x.setAttribute('aria-checked',String(x===b)));f.querySelector('.rd-gcash').hidden=b.dataset.ch!=='gcash';f.querySelector('.rd-load').hidden=b.dataset.ch!=='load';ctx.audio.play('tap');});
 document.getElementById('rd-send').onclick=e=>{const d=Object.fromEntries(new FormData(f));if(delivery==='mlbb')d.accept=f.accept.checked?1:0;
  pending(e.currentTarget,async()=>{try{const r=await api('redeem.request',{option:o.id,details:d});await ctx.refresh().catch(()=>{});sent(o,r);load();}catch(x){err.textContent=x.message;throw x;}});};
}
function steps(o){const {t,esc}=ctx;const list=o.cat==='codm'?t('rd_codm_steps'):o.cat==='roblox'?t('rd_rbx_steps'):t('rd_mlbb_steps');return `<div class="rd-steps"><h3>${t('rd_steps')}</h3>${o.cat==='roblox'?`<p>${esc(t('rd_rbx_steps_title'))}</p>`:''}<ol>${(Array.isArray(list)?list:[]).map(s=>`<li>${esc(s)}</li>`).join('')}</ol></div>`;}
function sent(o,r){
 const {openSheet,t,esc,art,glyph,go,closeSheet,audio}=ctx;audio.play('reward');
 openSheet({title:'',cls:'rd-sheet rd-done',body:`<div class="rd-ok"><span class="rd-ok-art">${art(o.icon||CAT_ART[o.cat],86)}</span><b>${t('rd_sent')}</b><p>${esc(t('rd_sent_sub',{item:r.label||o.label}))}</p></div>${steps(o)}`,foot:`<div class="res-actions"><button class="btn btn-soft btn-md" id="rd-hist2">${glyph('history')}${t('rd_history')}</button><button class="btn btn-primary btn-md" data-x="close">${t('got_it')}</button></div>`});
 document.getElementById('rd-hist2').onclick=()=>{closeSheet();go('withdrawals');};
}

// ---------------------------------------------------------------- history
export async function history(){
 const {page,t,art,esc,n,glyph,openSheet,confirmAction,api,countAsset,closeSheet}=ctx;
 page({title:t('rd_history'),help:help,active:'wallet',body:`<div class="sx" id="rdh"><div class="sx-sk"></div><div class="sx-sk"></div></div>`});
 try{data=await api('redeem');}catch(e){ctx.loadError(document.getElementById('rdh'),e,history);return;}
 const rows=data.history||[],host=document.getElementById('rdh');if(!host)return;
 const icon=r=>r.item?art(r.item.icon||CAT_ART[r.item.category]||'wallet',34):mark(r.method);
 const label=r=>r.item?esc(r.item.label):`${esc(r.currency)} ${n(Number(r.payout_minor)/100,2)} · ${esc(r.method)}`;
 host.innerHTML=rows.length?`<section class="sx-tray flush">${rows.map(r=>`<button class="sx-row r4 rd-h" data-h="${esc(r.public_id)}">${icon(r)}<span class="tt"><b>${label(r)}</b><small>${r.legacy_points!=null?n(r.legacy_points)+' Points':countAsset('blue',r.blue_micro)+' Blue'} · ${new Date(String(r.created_at).replace(' ','T')+'Z').toLocaleDateString()}</small></span><span class="wd-status ${esc(r.status)}">${esc(t('rd_s_'+statusKey(r)))}</span>${glyph('chevron','chev')}</button>`).join('')}</section>`
  :`<section class="sx-tray"><div class="sx-empty">${art('empty-wallet',56)}<b>${t('rd_none')}</b><p>${t('rd_none_sub')}</p><button class="btn btn-primary btn-sm" data-route="redeem">${t('rd_title')}</button></div></section>`;
 ctx.wire(host);
 host.querySelectorAll('[data-h]').forEach(b=>b.onclick=()=>{const r=rows.find(x=>x.public_id===b.dataset.h);if(!r)return;const o=r.item?{cat:r.item.category,label:r.item.label}:null;
  openSheet({title:t('rd_s_'+statusKey(r)),cls:'rd-sheet',body:`<div class="qt"><div><span>${t('rd_title')}</span><b>${label(r)}</b></div><div><span>${t('rd_used')}</span><b>${r.legacy_points!=null?n(r.legacy_points)+' Points':countAsset('blue',r.blue_micro)+' Blue'}</b></div><div><span>${t('rd_to')}</span><b>${esc(r.destination_masked||r.method)}</b></div>${r.payment_ref?`<div><span>${t('rd_ref')}</span><b>${esc(r.payment_ref)}</b></div>`:''}</div>${r.reason?`<div class="sx-warn" style="margin-top:8px">${glyph('info')}<span>${esc(r.reason)}</span></div>`:''}${o&&o.cat!=='cash'?steps(o):''}`,
   foot:r.status==='requested'&&r.legacy_points==null?`<button class="btn btn-danger btn-md btn-block" id="rd-cancel">${t('rd_cancel')}</button>`:''});
  const c=document.getElementById('rd-cancel');if(c)c.onclick=()=>confirmAction(t('rd_cancel_q'),t('rd_cancel_d'),async()=>{await api('withdraw.cancel',{id:r.public_id});await ctx.refresh();closeSheet();history();},{danger:true,label:t('rd_cancel')});});
}
function help(){const {helpSheet,t}=ctx;helpSheet({title:t('rd_how'),steps:[{vis:'flow:gold>blue',t:t('rd_h1'),d:t('rd_h1d')},{vis:'pop:mlbb',t:t('rd_h2'),d:t('rd_h2d')},{vis:'pop:wallet',t:t('rd_h3'),d:t('rd_h3d')},{vis:'pop:history:✓',t:t('rd_h4'),d:t('rd_h4d')}],
 rules:[{t:t('rd_rules'),html:`<ul><li>${t('rd_r1',{ph:data?.ph?' = ₱120':''})}</li><li>${t('rd_r2')}</li><li>${t('rd_r3')}</li><li>${t('rd_r4')}</li></ul>`}]});}

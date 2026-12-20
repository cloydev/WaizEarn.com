/* Pald Earn dashboard · Obsidian Mining (2026-11-12). Loaded before admin.js, which calls mining()/ops with its
   helpers. The operator sees policy versions, reward controls, today's counts, liability,
   the payout mode and every payout, sessions and the worker
   heartbeat. Every change is a new audited policy version or an audited funding/payout action. */
(()=>{'use strict';
 let H=null;
 const obs=u=>(Number(u||0)/1e7).toLocaleString(undefined,{minimumFractionDigits:4,maximumFractionDigits:4})+' OBS';
 const usdt=m=>(Number(m||0)/1e6).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:6})+' USDT';
 const when=ms=>ms?new Intl.DateTimeFormat('en',{timeZone:'Asia/Manila',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'}).format(new Date(Number(ms))):'—';
 const yes=v=>v?'On':'Off';
 // [key, label, help, kind] — kind: 'flag' | 'int' | 'text' | 'fee'
 const FIELDS=[
  ['enabled_boost','Boost preparation & activation','','flag'],
  ['enabled_convert','Points / Gold → Obsidian conversion','','flag'],
  ['enabled_withdraw','Obsidian withdrawals (USDT on TON)','Payout sending is separate: config/obsidian-payout.local.php.','flag'],
  ['min_level','Minimum level to mine','Every level can open the page.','int'],
  ['daily_sessions','Daily 5-minute sessions','20 = 100 minutes a day.','int'],
  ['full_sessions','Sessions at the normal pace','Later sessions use the factor below.','int'],
  ['high_ads','Daily watched-ad count for the factor','Account-wide canonical watched ads (a Monetag + AdsGram pair = 1).','int'],
  ['factor_bp','Later / high-activity factor (basis points)','5000 = 50%. Never stacks to 25%.','int'],
  // Owner, 2026-11-18: "after the 20 sessions of user the random obsidian mining is decrease".
  ['extra_sessions','Extra sessions after the daily sessions','Each pays a random, shrinking share (below). 20 = up to 40 sessions a day · 0 = mining stops after the daily sessions.','int'],
  ['extra_step','Extra sessions per smaller step','10: sessions 21–30 use the range below, 31–40 half of it, and so on.','int'],
  ['extra_low_pct','Extra sessions — lowest share of the normal reward (%)','First step. Deterministic per player, day and session.','int'],
  ['extra_high_pct','Extra sessions — highest share of the normal reward (%)','','int'],
  ['busy_guard','Busy-day guard for mining','Every session × the busy-day rate of the combined ads of all apps (Company › Watch Value).','flag'],
  ['value_cap','Cap a session at its ads\' value','A session never pays more than its own ad (+ task, counted as one more ad) is worth to players (Watch Value users\' share).','flag'],
  ['user_decay','Player slowdown after their first ads','After the free ads of a player\'s day, every session pays less and less (background only — players never see it).','flag'],
  ['decay_free','Full-value ads per player per day','10 = the first 10 ads of a player\'s day mine in full.','int'],
  ['decay_half','Ads that halve a session','20 = 20 ads past the free ones pay half, 40 a quarter, and so on.','int'],
  ['decay_floor','Lowest session value (%)','A session never drops below this share of its normal value.','int'],
  ['base_units','Normal reward per 5 minutes (units)','1 OBS = 10,000,000 units · 1,000,000 = 0.1000 OBS. Never shown on the player page.','int'],
  ['cooldown_seconds','Activation cooldown (seconds)','','int'],
  ['xp_min','XP per finished session — min','','int'],['xp_max','XP per finished session — max','','int'],
  ['boost_multiplier','Boost multiplier','×5 = base + 4× extra.','int'],['boost_seconds','Boost duration (seconds)','','int'],
  ['boost_daily','Boosts per day','','int'],['boost_ads','Watched ads per boost','','int'],['boost_tasks','AdsGram tasks per boost','','int'],
  ['boost_gap_seconds','Wait between boost steps (seconds)','After each boost video before the next one, and after each boost task before the next one. 60 = 1 minute · 0 = no wait.','int'],
  ['task_gap_seconds','Minimum seconds between task callbacks','Anti-replay pacing for the block.','int'],
  ['ad_share_pct','Share of a mining ad\'s value into the mining funds (%)','After the watch-value funding curve.','int'],
  ['points_per_obs','Points per 1 OBS','12,500.','int'],['gold_per_obs','Gold per 1 OBS','125 (= 1,000 Gold → 8 OBS).','int'],
  ['min_withdraw_units','Minimum withdrawal (units)','100,000,000 = 10 OBS = US$0.10.','int'],
  ['fee_mode','Withdrawal fee policy','unset = withdrawals closed · operator = you pay gas, no fee · fixed = USDT micro-units · percent = basis points.','fee'],
  ['fee_value','Fee value','fixed: USDT micro-units (100000 = 0.10 USDT) · percent: basis points (100 = 1%).','int'],
  ['max_request_micro','Largest single withdrawal (USDT micro-units)','0 = no limit.','int'],['max_daily_micro','All withdrawals per day (USDT micro-units)','0 = no limit.','int'],
  ['card_up_to','Home card "UP TO" figure (whole OBS)','Display headline on the home card only — not a per-session promise.','int'],
  // Auto-payout safety (2026-11-13): limits + the review gate that holds a payout for you instead of auto-sending it.
  ['user_daily_requests','Withdrawals per player per day','Default 1.','int'],
  ['user_daily_micro','Withdrawal total per player per day (USDT micro-units)','5000000 = 5 USDT. 0 = no limit.','int'],
  ['convert_user_daily_units','Points/Gold → OBS per player per day (units)','500000000 = 50 OBS. Stops inflated balances from becoming a fast cash-out.','int'],
  ['convert_all_daily_units','Points/Gold → OBS for everyone per day (units)','100000000000 = 10,000 OBS (US$100).','int'],
  // Owner, 2026-11-13: a withdrawal is approved automatically when the system sends it — these three are Off by default.
  ['review_first_payout','Hold every player\'s FIRST payout for review','Off by default (payouts are approved automatically). On = you check first payouts by hand.','flag'],
  ['review_above_micro','Hold payouts above (USDT micro-units)','0 = never by size (default). 2000000 = hold above 2 USDT.','int'],
  ['review_new_account_days','Hold payouts of accounts younger than (days)','0 = off (default).','int'],
  // Payout guard (2026-11-13): account takeover, multi-accounts, bursts — and a master switch for automatic sending.
  ['address_cooldown_hours','Hold payouts to a NEW or changed address for (hours)','Default 24. Stops a stolen account from changing the address and cashing out at once.','int'],
  ['hold_shared_address','Hold payouts to an address another account also uses','Recommended On (multi-account farming).','flag'],
  ['hourly_all_micro','Hold when everyone together requests more than this per hour (USDT micro-units)','30000000 = 30 USDT. 0 = off.','int'],
  ['auto_send','Send automatically after the checks','Off = every new payout waits for your Review → Release.','flag'],
  // Owner, 2026-11-14: GCash, Maya and PayPal for players on the PH server, at least ₱20 — always paid by hand.
  ['enabled_ewallet','GCash / Maya / PayPal for players on the PH server','Paid by you by hand (Payouts below → Pay by hand). The system wallet never sends them.','flag'],
  ['ewallet_min_php','Minimum for GCash / Maya / PayPal (whole pesos)','Default 20. Converted to OBS at the PHP payout rate.','int'],
 ];
 const peso=m=>'₱'+(Number(m||0)/100).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
 const amountOf=x=>x.method&&x.method!=='TON'&&x.payout_minor!=null?peso(x.payout_minor):usdt(x.net_micro);
 /* A payout the system wallet has NOT sent — held, queued, waiting for funds, proven never sent — may be paid by hand. */
 const handPayable=s=>['held','queued','needs_funding','rejected_before_send'].includes(s);
 function mining(d,h){
  H=h;const {esc,num,usd,btn,card,stat,table}=h;
  /* Full destination with Copy (2026-12-19, no "Show account" step): sent by the server for the main admin only. */
  const destBox=(name,full,memo,kind,id)=>{const cp=(w,t)=>`<button type="button" class="pa-button pa-dest-copy" data-op="mine_copy" data-id="${kind}:${Number(id)}:${w}" title="${t}">Copy</button>`;
   return `<div class="pa-dest">${name?`<span class="pa-dest-row"><b>${esc(name)}</b>${cp('name','Copy the account name')}</span>`:''}<span class="pa-dest-row"><code>${esc(full)}</code>${cp('acct','Copy the account number or address')}</span>${memo?`<span class="pa-dest-row"><small>Memo</small><code>${esc(memo)}</code>${cp('memo','Copy the memo')}</span>`:''}</div>`;};
  if(!d||!d.policy)return card('Obsidian Mining','<div class="pa-empty">Mining data is unavailable.</div>');
  const p=d.policy,t=d.today||{},po=d.payout||{},w=d.worker||{};
  const age=w.last_sweep_ms?Math.max(0,Math.round((w.now_ms-w.last_sweep_ms)/1000)):null;
  const fee=p.fee_mode==='unset'?'<b class="pa-warn">unset — withdrawals closed</b>':p.fee_mode==='operator'?'operator pays gas · no fee':p.fee_mode==='fixed'?usdt(p.fee_value)+' per withdrawal':(p.fee_value/100).toFixed(2)+'%';
  const sweep=age===null?'<b class="pa-warn">never ran</b>':age>900?`<b class="pa-warn">${num(Math.round(age/60))} min ago</b>`:`${num(age)} s ago`;
  const rows=FIELDS.map(([k,label,help,kind])=>({label,help,value:kind==='flag'?yes(p[k]):kind==='fee'?fee:k==='base_units'?`${num(p[k])} (${obs(p[k])})`:k==='min_withdraw_units'?`${num(p[k])} (${obs(p[k])})`:k==='task_block_ids'?esc((p[k]||[]).join(', ')):esc(String(p[k]??''))}));
  const open=(d.payouts||[]).filter(x=>!['paid','refunded','rejected'].includes(x.status)).length;
  return `<div class="pa-grid">`
  +walletCard(d.wallet||{},h,p)
  +card('Obsidian Mining today',`<div class="pa-stats">${stat('Activations',p.enabled?'Open':'<span class="pa-warn">Paused</span>',p.task_block_ids?.length?`Task blocks ${esc(p.task_block_ids.join(', '))}`:'<span class="pa-warn">No mining task block yet</span>')}${stat('Mining now',num(t.miners_now),'Real players with a running session')}${stat('Sessions today',num(t.sessions),`${num(t.half_rate)} at the later/high-activity factor`)}${stat('Boosts today',num(t.boosts))}${stat('Watched ads today',num(t.ads),`${num(t.tasks)} AdsGram tasks · a pair counts once`)}${stat('Players\' Obsidian',obs(d.liability_units),usd(Number(d.liability_units||0))+' at 100 OBS = US$1')}${stat('On withdrawal hold',obs(d.held_units),`${num(open)} open payouts`)}${stat('Worker sweep',sweep,'Settles finished sessions and runs payouts')}</div>`)
  +card(`Policy · version ${num(p.version)}`,`<div class="pa-toolbar"><p>Each save is a new version for future quotes only; running sessions keep the version they were funded under.</p>${btn('Edit policy','obs_policy')}</div>${table(rows,[['Setting',r=>`<b>${esc(r.label)}</b>${r.help?`<br><small>${esc(r.help)}</small>`:''}`],['Value',r=>r.value]])}`)
  +card('AdsGram mining tasks',(d.task_reward_urls||[]).length?`<p>Install this signed Reward URL once in PaldEarn's shared Task block. Mining and other task features route the completion to the action the player armed.</p>${d.task_reward_urls.map(x=>`<div class="pa-url"><b>${esc(x.block_id)}</b>${x.url?`<br><code>${esc(x.url)}</code>`:'<br><small class="pa-warn">The callback secret is not configured on this server.</small>'}</div>`).join('')}`:`<p>Configure the shared AdsGram Task block under PaldEarn → Partner tasks → Task 1.</p>`)
  /* Obsidian payouts (2026-11-14): GCash / Maya / PayPal (PH server) are always paid by hand; a TON payout is paid by
     hand when payouts are set to your own wallet, or when the system wallet has no balance. The main admin sees
     the full number or address, the name and the memo on each row with Copy (2026-12-19); "Show account" remains only
     where the server could not read it. "Pay by hand" records the reference or your transaction hash. */
  +card('Payouts · USDT on TON · GCash · Maya · PayPal',`<div class="pa-stats">${stat('Mode',po.mode==='live'?'<b class="pa-warn">LIVE</b>':esc(po.mode||'disabled'),'config/obsidian-payout.local.php (outside the repository)')}${stat('Network',esc(po.network||'—'))}${stat('Signer',esc(po.signer||'—'))}${stat('Fee policy',fee)}${stat('Waiting for you',num(d.by_hand||0),'held: pay by hand, release or refund')}</div>`
   +table(d.payouts,[['Payout',x=>`#${x.id}<br><small>${esc(String(x.public_id).slice(0,10))}…</small>`],['Player','user_id'],['OBS',x=>obs(x.units)],['Method · amount',x=>`<b>${esc(x.method||'TON')}</b> · ${esc(amountOf(x))}${x.method&&x.method!=='TON'?`<br><small>${esc(usdt(x.net_micro))}</small>`:`<br><small>gross ${usdt(x.gross_micro)} · fee ${usdt(x.fee_micro)}</small>`}`],['To',x=>x.address_full?destBox(x.address_name||x.account_name||'',x.address_full,x.address_memo||'','obs',x.id):`${esc(x.address_masked||'')}${x.account_name?`<br><small>${esc(x.account_name)}</small>`:''}`],['Status',x=>`<b>${esc(x.status)}</b>${x.paid_by?`<br><small>${esc(x.paid_by)}</small>`:''}${x.last_error?`<br><small>${esc(x.last_error)}</small>`:''}`],['Tx / reference',x=>x.tx_hash?`<code>${esc(String(x.tx_hash).slice(0,14))}${String(x.tx_hash).length>14?'…':''}</code>`:'—'],['Created','created_at'],['Act',x=>(handPayable(x.status)?(x.address_full?'':btn('Show account','obs_reveal',x.id)+' ')+btn('Pay by hand','obs_manual',x.id)+' ':'')+(['held','uncertain','confirming','signing','submitted','needs_funding','failed_confirmed','rejected_before_send'].includes(x.status)?btn(x.status==='held'?'Review':'Resolve','obs_payout',x.id):(handPayable(x.status)?'':'—'))]]))
  /* Other apps' TON payouts on this wallet: Hearnify's Withdraw now (2026-11-13) and TON payouts an operator approved with
     "Send on TON" in the Redeem center. A job waiting for funds (or still queued) can be paid from your own wallet. */
  +card('Other apps · same wallet (Hearnify Withdraw now · Send on TON)',`<p>Sent by this wallet one at a time. A job is <b>paid</b> only when the chain shows the USDT arriving; one the network refuses is <b>returned</b> to the player by itself. If the wallet has no balance, a job stays <b>needs_funding</b>: top the wallet up — or <b>Pay from my wallet</b> (send the USDT yourself, then paste the transaction). Resolve a job in <b>signing / confirming / uncertain</b> only after checking the wallet's history in Tonviewer.</p>`
   +table(d.jobs,[['Job',x=>`#${x.id}<br><small>${esc(x.app)} · ${esc(String(x.ref).slice(0,14))}…</small>`],['USDT',x=>usdt(x.net_micro)],['To',x=>x.address_full?destBox('',x.address_full,x.address_memo||'','job',x.id):esc(x.masked||'')],['Status',x=>`<b>${esc(x.status)}</b>${x.source==='manual'?'<br><small>paid by hand</small>':''}${x.last_error?`<br><small>${esc(x.last_error)}</small>`:''}`],['Tx',x=>x.tx_hash?`<code>${esc(String(x.tx_hash).slice(0,14))}…</code>`:'—'],['Created (UTC)','created_at'],['Act',x=>(['queued','needs_funding'].includes(x.status)?(x.address_full?'':btn('Show address','ton_job_reveal',x.id)+' ')+btn('Pay from my wallet','ton_job_manual',x.id)+' ':'')+(['needs_funding','signing','confirming','uncertain','rejected_before_send'].includes(x.status)?btn('Resolve','ton_job',x.id):'')]]))
  +card('Recent sessions',table(d.sessions,[['Player',x=>`${esc(x.username||'')}<br><small>#${esc(x.user_id)}</small>`],['Day / ordinal',x=>`${esc(x.day)} · #${num(x.ordinal)}`],['Factor',x=>x.factor_bp<10000?`${(x.factor_bp/100).toFixed(0)}%`:'100%'],['Reward',x=>obs(x.base_units)],['Runs',x=>`${when(x.starts_ms)} → ${when(x.ends_ms)}`],['XP',x=>x.settled_ms?num(x.xp):'—'],['Settled',x=>x.settled_ms?when(x.settled_ms):'running']]))
  +`</div>`;
 }
 /* The system payout wallet (2026-11-13): connected here, signed by the app itself. Shows Active / Failed to connect,
    the live TON (fees) and USDT balances, Test or LIVE mode, and what needs attention. The recovery words are typed
    once in Connect; the server keeps only the encrypted key and never sends it back.
    Who pays (owner, 2026-11-14: "admin can choose either the system wallet or a manual wallet — if the system wallet
    has no balance the admin uses his own"): System wallet = sent automatically while Live; My own wallet = nothing is
    sent automatically, every TON payout waits for you to send it and paste its transaction (Pay by hand). */
 function sourceBlock(w,h){
  const {btn}=h,mine=w.source==='manual';
  return `<div class="pa-detail"><span>Who pays TON payouts</span><b>${mine?'My own wallet — I send each payout by hand':'System wallet — sent automatically'+(w.connected&&w.mode==='live'?'':' (once it is connected and LIVE)')}</b></div>`
   +`<p><small>${mine?'Nothing leaves the system wallet. New Obsidian, Hearnify Withdraw now and approved TON payouts wait for you: open each one, <b>Show account</b>, send the USDT from your wallet, then <b>Pay by hand</b> with the transaction link. Payouts already on their way still settle on chain.':'Use <b>My own wallet</b> when the system wallet has no balance or you want to pay by hand for a while. A single payout can also be paid by hand at any time while it has not been sent.'}</small></p>`
   +`<div class="pa-toolbar">${btn(mine?'Use the system wallet':'Use my own wallet (pay by hand)','obs_wallet_source')}</div>`;
 }
 function walletCard(w,h,p){
  const {esc,num,btn,card,stat}=h,c=w.check||null,ago=c&&c.at?Math.max(0,Math.round((Date.now()-Date.parse(c.at))/60000)):null;
  const ok='color:#3ddc97;font-weight:800',bad='color:#ff6b81;font-weight:800';
  const tonFmt=n=>(Number(n||0)/1e9).toLocaleString(undefined,{maximumFractionDigits:3})+' TON';
  if(!w.connected)return card('System payout wallet · USDT on TON',`<p><b style="${bad}">Not connected</b> — ${w.source==='manual'?'payouts are set to your own wallet: you pay each one by hand.':'Obsidian withdrawals are only queued until a wallet is connected (or choose your own wallet below).'}</p>`
   +(w.sodium?'':'<p class="pa-warn">Turn on the PHP "sodium" extension on this server first (hosting panel → PHP extensions).</p>')
   +`<p>Use a small hot wallet (Tonkeeper W5 is fine) holding only a few dollars of USDT and about 0.5–1 TON for fees. Connect checks that the recovery words really belong to the address, keeps only the encrypted key, and starts in <b>Test mode</b> (every payout is built, signed and checked by the wallet contract — nothing is sent).</p>`
   +sourceBlock(w,h)
   +`<div class="pa-toolbar">${btn('Connect wallet','obs_wallet_connect')}</div>`);
  const status=!c?'<b class="pa-warn">Not checked yet</b>':c.status==='active'?`<b style="${ok}">● Active</b>`:`<b style="${bad}">● Failed to connect</b><br><small>${esc(c.error||'')}</small>`;
  const mode=w.source==='manual'?`<b style="${bad}">MY OWN WALLET — nothing sent automatically</b>`:w.mode==='live'?`<b style="${bad}">LIVE — sends automatically</b>`:'<b>Test mode</b><br><small>checked by the wallet contract, nothing sent</small>';
  const warn=(c&&c.warnings||[]).map(x=>`<li>${esc(x)}</li>`).join('');
  const short=c&&c.status==='active'&&Number(c.usdt_micro||0)<Number(c.waiting_micro||0);
  return card('System payout wallet · USDT on TON',`<div class="pa-stats">${stat('Status',status,ago===null?'':`checked ${num(ago)} min ago`)}${stat('Mode',mode)}`
   +`${stat('TON for fees',c&&c.status==='active'?esc(tonFmt(c.ton_nano)):'—',c&&c.state?esc(c.state):'')}${stat('USDT',c&&c.status==='active'?(short?`<b style="${bad}">`:'<b>')+esc((Number(c.usdt_micro||0)/1e6).toFixed(2))+' USDT</b>':'—',c?`waiting payouts ${esc((Number(c.waiting_micro||0)/1e6).toFixed(2))} USDT`:'')}</div>`
   +(short&&w.source!=='manual'?`<p class="pa-warn">The wallet holds less USDT than the payouts waiting. Top it up — or switch to <b>My own wallet</b> and pay them by hand.</p>`:'')
   +`<p>Address <code>${esc(w.address)}</code> · ${w.version==='v5r1'?'W5':'v4'} · ${w.scheme==='bip39'?'12/24-word phrase':'24-word TON phrase'} · ${esc(w.network)}${w.api_key?' · API key set':''}<br><small>Connected ${esc(String(w.connected_at||'').slice(0,16).replace('T',' '))} by ${esc(w.connected_by||'')}. Send USDT and TON to this address from your main wallet; keep only small amounts here.</small></p>`
   +(warn?`<ul class="pa-warn">${warn}</ul>`:'')
   +(p&&p.fee_mode==='unset'?'<p class="pa-warn">The withdrawal fee policy is still "unset", so players cannot withdraw yet (Edit policy).</p>':'')
   +sourceBlock(w,h)
   +`<div class="pa-toolbar">${btn('Check now','obs_wallet_check')}${btn(w.mode==='live'?'Back to Test mode':'Switch to LIVE','obs_wallet_mode')}${btn('API key','obs_wallet_apikey')}${btn('Replace wallet','obs_wallet_connect')}${btn('Disconnect','obs_wallet_disconnect')}</div>`);
 }
 const ops={
  obs_wallet_connect:()=>H.form('Connect the system payout wallet','obs_wallet_connect',[
   {label:'Network',name:'network',options:[['mainnet','Mainnet — real USDT'],['testnet','Testnet — test tokens']]},
   {label:'Wallet address (UQ… or EQ…)',name:'address'},
   {label:'Recovery phrase — the 12 or 24 words (checked against the address, used once to make the key, never stored or shown again)',name:'phrase',type:'password'},
   {label:'Toncenter API key — optional, from @tonapibot (faster checks)',name:'api_key',optional:true},
   {label:'Testnet only: the test jetton master address',name:'jetton_master',optional:true}],{network:'mainnet'}),
  obs_wallet_check:()=>H.form('Check the payout wallet now','obs_wallet_check',[],{}),
  obs_wallet_mode:()=>{const live=(H.data().wallet||{}).mode==='live';H.form(live?'Back to Test mode':'Switch to LIVE sending','obs_wallet_mode',[{label:'Mode',name:'mode',options:live?[['test','Test mode — build and check every payout, send nothing']]:[['live','LIVE — send USDT automatically after every safety check'],['test','Stay in Test mode']]}]);},
  obs_wallet_apikey:()=>H.form('Toncenter API key','obs_wallet_apikey',[{label:'API key (leave empty to remove)',name:'api_key',optional:true}]),
  obs_wallet_disconnect:()=>H.form('Disconnect the payout wallet','obs_wallet_disconnect',[],{}),
  obs_policy:()=>{const p=H.data().policy||{};H.form('Obsidian Mining policy','obs_policy',FIELDS.map(([k,label,,kind])=>kind==='flag'?{label,name:k,options:[['1','On'],['0','Off']]}:kind==='fee'?{label,name:k,options:[['unset','Unset — withdrawals closed'],['operator','Operator pays gas · no fee'],['fixed','Fixed fee (USDT micro-units)'],['percent','Percent (basis points)']]}:{label,name:k,type:kind==='text'?'text':'number',step:'1',optional:kind==='text'}),Object.fromEntries(FIELDS.map(([k])=>[k,k==='task_block_ids'?(p.task_block_ids||[]).join(', '):String(p[k]??'')])));},
  obs_payout:id=>{const row=(H.data().payouts||[]).find(x=>String(x.id)===String(id))||{},held=row.status==='held',ton=(row.method||'TON')==='TON',manual=(H.data().wallet||{}).source==='manual';
   const options=[];
   if(held){if(ton&&!manual)options.push(['release','Approve and send from the system wallet']);else options.push(['approve','Approve for payment from the operator wallet']);}
   if(handPayable(row.status))options.push(['manual',ton?'Mark paid by hand — enter the TON transaction':'Mark paid by hand — enter the '+row.method+' reference']);
   if(ton)options.push(['requeue','Retry a payout that was never sent'],['paid','Mark paid — enter the reconciled transaction hash']);
   options.push(['refund',held?'Decline — return Obsidian; no payment was sent':'Refund — reconciliation confirmed no payment']);
   const fields=[{label:'Payout id',name:'id',type:'number',step:'1'},{label:'Resolution',name:'op',options},
    {label:ton?'Transaction hash or Tonviewer link':(row.method||'')+' payment reference',name:'tx_hash',optional:true}];
   if(!held)fields.push({label:'Reconciled (refund only): type yes',name:'reconciled',optional:true});
   const initial=held?(ton&&!manual?'release':'approve'):(ton?'requeue':'manual');
   H.form((held?'Review payout #':'Resolve payout #')+id,'obs_payout',fields,{id:String(id),op:initial});},
  ton_job:id=>{const row=(H.data().jobs||[]).find(x=>String(x.id)===String(id))||{};
   H.form('Resolve TON job #'+id,'ton_job',[{label:'Job id',name:'id',type:'number',step:'1'},{label:'Resolution',name:'op',options:[...(['queued','needs_funding'].includes(row.status)?[['manual','Paid from my own wallet — paste the transaction (the system wallet will not send it)']]:[]),['retry','Retry — it was waiting for funds, or was never sent'],['paid','Mark paid — enter the reconciled transaction hash'],['failed','Never sent — reconciliation ruled out a transfer (the listener gets the amount back)']]},{label:'Transaction hash or Tonviewer link',name:'tx_hash',optional:true},{label:'Reconciled (never sent only): type yes',name:'reconciled',optional:true}],{id:String(id),op:['needs_funding','rejected_before_send'].includes(row.status)?'retry':'paid'});},
  // Paying by hand (2026-11-14).
  obs_wallet_source:()=>{const mine=(H.data().wallet||{}).source==='manual';H.form(mine?'Use the system wallet again':'Pay TON payouts from my own wallet','obs_wallet_source',[{label:'Who pays TON payouts',name:'source',options:mine?[['system','System wallet — send automatically while it is LIVE'],['manual','Stay on my own wallet']]:[['manual','My own wallet — nothing is sent automatically; I pay each payout by hand'],['system','Stay on the system wallet']]}],{source:mine?'system':'manual'});},
  mine_copy:async id=>{const[k,i,w]=String(id).split(':');const row=((k==='job'?H.data().jobs:H.data().payouts)||[]).find(x=>String(x.id)===i)||{};
   const v=String(w==='name'?(row.address_name||row.account_name||''):w==='memo'?(row.address_memo||''):(row.address_full||''));if(!v)return;
   try{await navigator.clipboard.writeText(v);H.notice((w==='name'?'Name copied: ':w==='memo'?'Memo copied: ':'Copied: ')+v);}catch{H.notice('Copy failed: select the text and copy it by hand.');}},
  obs_reveal:id=>H.form('Show the account of payout #'+id,'obs_reveal',[],{id:Number(id)},r=>H.modal(`Payout #${id} · ${r.method} · ${r.amount}`,`<div class="pa-note">This access was recorded. Send exactly the amount shown, then use "Pay by hand".</div><div class="pa-detail"><span>${r.method==='TON'?'TON address (USDT)':r.method+' account'}</span><b>${H.esc(r.account||'—')}</b></div>${r.name?`<div class="pa-detail"><span>Name</span><b>${H.esc(r.name)}</b></div>`:''}${r.memo?`<div class="pa-detail"><span>Memo / comment</span><b>${H.esc(r.memo)}</b></div>`:''}${r.qr?`<div class="pa-detail"><span>QR code</span><b><a href="${H.esc(r.qr)}" target="_blank" rel="noopener">Open the QR code</a></b></div>`:''}<div class="pa-detail"><span>Amount</span><b>${H.esc(r.amount)}</b></div>`)),
  obs_manual:id=>{const row=(H.data().payouts||[]).find(x=>String(x.id)===String(id))||{},ton=(row.method||'TON')==='TON';
   H.form(`Pay payout #${id} by hand · ${row.method||'TON'} · ${amountOf(row)}`,'obs_payout',[{label:ton?'Transaction hash or Tonviewer link of the USDT you sent':(row.method||'')+' reference number of the payment you sent',name:'tx_hash'}],{id:String(id),op:'manual'});},
  ton_job_reveal:id=>H.form('Show the TON address of job #'+id,'ton_job_reveal',[],{id:Number(id)},r=>H.modal(`Job #${id} · ${r.app} · ${r.usdt} USDT`,`<div class="pa-note">This access was recorded. Send exactly ${H.esc(r.usdt)} USDT on TON, then use "Pay from my wallet".</div><div class="pa-detail"><span>TON address</span><b>${H.esc(r.address||'—')}</b></div>${r.memo?`<div class="pa-detail"><span>Memo</span><b>${H.esc(r.memo)}</b></div>`:''}`)),
  ton_job_manual:id=>{const row=(H.data().jobs||[]).find(x=>String(x.id)===String(id))||{};
   H.form(`Pay job #${id} from my own wallet · ${usdt(row.net_micro)}`,'ton_job',[{label:'Transaction hash or Tonviewer link of the USDT you sent',name:'tx_hash'}],{id:String(id),op:'manual'});},
 };
 window.PaldAdminMining={mining,ops};
})();

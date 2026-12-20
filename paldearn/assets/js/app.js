// Pald Earn — app shell (Pald Arcade V2 redesign, 2026-10-18).
// Owns: boot, auth, routing, header/home/catalog, Explore menu, energy page, sheets, help sheets,
// context menus, toasts and the shared ad runner. Feature screens live in ./views/*.js and receive ctx.
const P=window.PALD_PUBLIC;
const [claims,locale,ART,HV,audioModule,interactions,portraits,cooldownModule,extraStrings,wzsStrings,nov13Strings,recStrings]=await Promise.all([
 import('./reward-claims.js?v='+P.version),
 import('./locale.js?v='+P.version),import('./art.js?v='+P.version),import('./howto-art.js?v='+P.version),
 import('./audio.js?v='+P.version),import('./interactions.js?v='+P.version),import('./profile-ring.js?v='+P.version),
 import('./button-timers.js?v='+P.version),
 import('./i18n/_extra.js?v='+P.version).catch(()=>({default:{}})),
 import('./i18n/wzs-social.js?v='+P.version).catch(()=>({default:{},PHRASES:{}})),
 import('./i18n/nov13.js?v='+P.version).catch(()=>({default:{}})),
 import('./i18n/recovery.js?v='+P.version).catch(()=>({default:{},PHRASES:{}}))
]);
// Reward providers are optional to opening the app. Load their adapter only when needed.
let videoModule;
const getVideo=()=>{if(videoModule)return videoModule;let timer;
 return videoModule=Promise.race([import('./reward-video.js?v='+P.version),new Promise((_,reject)=>{timer=setTimeout(()=>reject(Error('The video files could not load. Reconnect and retry.')),12000);})])
  .finally(()=>clearTimeout(timer)).catch(error=>{videoModule=null;throw error;});
};
const playRewardVideo=async(offer,options)=>{let video;
 try{video=await getVideo();}catch{
  // Playback never began. Release the watch so missing files cannot block every other button.
  await requestApi('ad.failed',{id:offer.ymid,reason:'adapter_unavailable'}).catch(()=>{});
  return {delivered:false,pending:false,error:Error('The video files could not load. Reconnect and retry.')};
 }
 return video.playRewardVideo(offer,options);
};
const warmRewardVideo=(...args)=>getVideo().then(video=>video.warmRewardVideo(...args)).catch(()=>{});
const {isRewardClaim,createRewardClaims}=claims,{translations}=locale;
const {glyph,drawArt,avatar:avatarSvg,toneTile}=ART,{createAudio}=audioModule;
const audio=createAudio(()=>state?.ui_preferences);
const {levelTier,badgeFrame,revealBadge,installPressFeedback}=interactions;
installPressFeedback(audio);
const {profileRing,portraitLevel}=portraits;
const adButtons=cooldownModule.createAdButtonCooldowns();
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
const root=$('#app'),dialog=$('#sheet');
if(navigator.connection?.saveData||Number(navigator.deviceMemory||8)<=4||Number(navigator.hardwareConcurrency||8)<=4)document.documentElement.classList.add('performance-lite');
try{if(localStorage.getItem('pald-lite')==='1')document.documentElement.classList.add('performance-lite');}catch{}
export function bounded(promise,ms=15000){let timer;return Promise.race([promise,new Promise((_,reject)=>{timer=setTimeout(()=>reject(Error('This screen could not load. Check your connection and retry.')),ms);})]).finally(()=>clearTimeout(timer));}
let touchStart=null;
document.addEventListener('touchstart',event=>{if(event.touches.length===1)touchStart={x:event.touches[0].clientX,y:event.touches[0].clientY};else touchStart=null;},{passive:true});
document.addEventListener('touchmove',event=>{
 if(!touchStart||event.touches.length!==1)return;const touch=event.touches[0],dy=touch.clientY-touchStart.y,dx=touch.clientX-touchStart.x;
 if(Math.abs(dx)>=Math.abs(dy)||Math.abs(dy)<2)return;
 for(let node=event.target?.nodeType===1?event.target:event.target?.parentElement;node&&node!==document.body;node=node.parentElement){
  const overflow=getComputedStyle(node).overflowY;if(!/auto|scroll/.test(overflow)||node.scrollHeight<=node.clientHeight+1)continue;
  if(dy>0&&node.scrollTop>0||dy<0&&node.scrollTop+node.clientHeight<node.scrollHeight-1)return;
 }
 if(event.cancelable)event.preventDefault();
},{passive:false});

let state=null,token='',routeSerial=0,gameController=null,lastInteraction=Date.now(),opening=null,energyTimer=0,energyFetched=0,lastGame=null,adGuardStarted=false,adGuardWait=0;
function startAdGuard(){if(adGuardStarted)return;/* 2026-11-18: starts right after sign-in, during the loading screen (it used to wait for the profile). */if(!token||!window.WaizAdGuard){if(adGuardWait++<80)setTimeout(startAdGuard,250);return;}const guard=window.__waizAdGuard;if(!guard)return;const p=state?.profile||{},country=String(p.country||'').toUpperCase(),language=String(p.language||window.Telegram?.WebApp?.initDataUnsafe?.user?.language_code||'').toLowerCase();guard.locale_hint=country==='PH'||country==='PHILIPPINES'?'tl':country==='ID'||country==='INDONESIA'?'id':country==='TH'||country==='THAILAND'?'th':/^(tl|fil)(-|$)/.test(language)?'tl':/^(id|in)(-|$)/.test(language)?'id':/^th(-|$)/.test(language)?'th':'en';guard.headers=()=>token?{Authorization:'Bearer '+token}:{};adGuardStarted=true;window.WaizAdGuard?.start(guard);}
const leaveHooks=[],views=new Map(),sheetHooks=[];let sheetCloseTimer=0;
let tg=null;
// The Telegram script loads async so a slow telegram.org never blocks the app. Inside Telegram the launch
// parameters are in the URL hash (tgWebAppData=…); we wait briefly for the script and, if it never arrives,
// sign in with the raw launch data ourselves.
const launchParams=(()=>{const h=location.hash.slice(1);if(!/tgWebApp(Data|Version|Platform)=/.test(h)){try{return new URLSearchParams(sessionStorage.getItem('pald-tg-launch')||'');}catch{return new URLSearchParams();}}try{sessionStorage.setItem('pald-tg-launch',h);}catch{}return new URLSearchParams(h);})();
const inTelegram=()=>!!(window.Telegram?.WebApp?.initData||launchParams.get('tgWebAppData')||window.TelegramWebviewProxy);
function telegramReady(ms=5000){return new Promise(done=>{const ready=()=>window.Telegram?.WebApp;if(!inTelegram())return done(null);if(ready())return done(ready());const s=document.querySelector('script[src*="telegram-web-app.js"]'),t0=Date.now();let iv=0;const end=()=>{clearInterval(iv);done(ready()||null);};iv=setInterval(()=>{if(ready()||Date.now()-t0>ms)end();},40);s?.addEventListener('load',end,{once:true});s?.addEventListener('error',end,{once:true});});}

// ---------- text ----------
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const SHELL={
 en:{room_ranking:'Room Ranking',hr_room:'Room {n}',hr_level:'Lv {n}+',hr_sub:'{n} joined · daily · top 10 win Blue',hr_first:'PRIZE UP TO',hr_ends:'Ends in',hr_join:'JOIN ROOM',hr_collect:'COLLECT KEYS',hr_view:'VIEW ROOMS',pair_video:'Video {a} of {b} · {net}',pair_half:'First video counted — tap again to watch the second one',pair_one_ad:'1 ad = Monetag + AdsGram',demo_raffle:'Pald Raffle (local)',demo_rf_enable:'Enable',demo_rf_ready:'Goals done + join',demo_rf_live:'Live in 30 s',demo_rf_reset:'Reset week',demo_rf_close:'Close raffle',demo_rf_page:'Open raffle page',next:'Next',skip:'Skip',rules_limits:'Rules & limits',rf_fab_title:'Pald Raffle',rf_fab_live:'LIVE now · tap to watch',rf_fab_next:'Next draw soon',resting:'Resting',resting_note:'This game is resting for a moment. Try another game.',wg_title:'Welcome to Pald Earn!',wg_sub:'Your welcome gift is already in your balance.',wg_go:'Let’s play',rf_fab_open:'{n} joined · {d}',rf_fab_join:'Join free · {d}',rf_fab_in:'You’re in · {d}',rf_fab_in_n:'You’re in ×{n} · {d}',key_rooms:'Room Ranking',team_rank:'Team ranking',rk_global:'Global',rk_games:'Games',rk_league:'League',rk_teams:'Teams',rk_rooms:'Rooms',rf_fab_hide:'Hide raffle button',rf_fab_show:'Show raffle button',rf_stay:'The draw is live — stay for the results!',global_score_short:'Global score',league_star_short:'league star',chests_ready:'{n} chests ready to open',chest_ready_one:'1 chest ready to open',chest_waiting_one:'1 chest waiting',chest_tap_open:'Tap to open your Points',chest_next_in:'Next chest opens in',chest_queue_rule:'Chests open one by one, 60 seconds apart.',hint_chest:'Open chests for Points — the bonus ad grows the ranking prizes!',hint_ads:'Watch ads to grow the ranking prizes and your Piggy Boink!',hint_rank:'More players = bigger ranking prizes! Invite friends (optional) and team up in Piggy Boink (5 players).',bw_you:'You won {p}!',bw_other:'{name} won {p}',bw_ranking:'{game} ranking',bw_global:'Global ranking',bw_team:'Piggy Boink team',bw_raffle:'Pald Raffle',bw_rooms:'Room Ranking',bw_teamrank:'Piggy Boink ranking',ci_pop_title:'Daily check-in',ci_pop_day:'Day {n} reward is ready',ci_pop_sub:'Check in every day. Day 7 gives 10 Gold.',ci_d:'Day {n}',ci_claim:'Check in · Day {n}',ci_rule:'Miss a day and the next check-in starts again at Day 1. Rewards you got stay yours.',ci_added:'+{n} added',ci_saved_unfunded:'Checked in · streak saved',later:'Later',suggest_title:'Suggest a Game',suggest_sub:'Tell us a game you would love to play here. We read every idea.',suggest_name:'Game name',suggest_name_ph:'e.g. Color Rush',suggest_idea:'How does it play?',suggest_idea_ph:'Describe the goal, how you tap or swipe, and what makes it fun.',suggest_send:'Send idea',suggest_thanks:'Thanks! Your idea was sent.',new_tag:'New',boot_connect:'Connecting…',boot_profile:'Loading your profile',boot_games:'Preparing your games',boot_ready:'Ready! Let’s play',boot_s1:'Connect',boot_s2:'Profile',boot_s3:'Games',boot_s4:'Ready',tip_1:'Play 10 ranked rounds to join this week’s ranking.',tip_2:'Watching ads grows the ranking prize pool.',tip_3:'Reach 1,000 game score in a ranked round for a chest. Claim up to 30 daily.',tip_4:'Finish all daily goals for 500 Points, XP and a star.',tip_5:'Practice is free and never uses energy.',tip_6:'Higher levels unlock a bigger chest bonus.',landing_sub:'Play. Rank. Earn. — open it in Telegram',boot_fail:'Pald Earn couldn’t open',boot_fail_sub:'Your account and balances are safe. Try again in a moment.',ref_code:'Ref',demo_tools:'Demo tools',local_only:'Local only',demo_tools_sub:'Local Demo Center only. These change this local test player and the local reward pools — never live data.',demo_wheel:'Spin Wheel test',demo_wheel_sub:'+10 tickets, funded wheel, live jackpot',demo_fund:'Fund reward pools',demo_fund_sub:'Adds a local US$50 test deposit (prizes, chests, goals)',demo_balances:'Add test balances',demo_balances_sub:'50,000 Points · 25,000 Gold · 600 Blue · 5,000 Irons',demo_energy:'Refill energy',demo_energy_sub:'Back to 15/15',demo_day:'Reset today',demo_day_sub:'Check-in and daily goals start again',demo_maint:'Run maintenance',demo_maint_sub:'Close stale rounds and settle finished weeks',demo_level:'Set demo level',not_ready:'Not ready',round:'Round',earn_more:'Earn more',more_games:'More games',checked_today:'Done today',goals_complete:'All done today',no_games_filter:'No games in this group yet.',pinned:'Pinned',energy_ads_sub:'Watch an ad for +1 energy',energy_ad_checking:'Your previous energy ad is still being checked.',energy_attempts_used:'All of today’s ad tries are used.',energy_next_ad:'Next ad in {t}',badge_replay:'Replay effect',badge_preview:'Preview effect',badge_earned:'Unlocked at Level {n}',badge_locked:'Preview · unlocks at Level {n}',badge_motion_note:'A frame for every level. Reduce motion in Settings for a still version.',loading_route:'Opening…',load_failed:'Couldn’t load this screen',read_timeout:'This is taking longer than expected. Please try again.',write_timeout:'Confirmation is delayed. Check this action’s status before trying again.',connection_back:'Back online. Your progress is saved.',sound_preview:'Test game sounds',sound_preview_sub:'A short sample at your selected volume.',sound_test:'Test sound',points_balance:'Points balance, {n} Points',gold_balance:'Gold balance, {n} Gold',prize_not_ready:'Prize not ready',play:'Play',open_game:'Open {game}',quick_links:'Quick links',find_game:'Find a game',cat_all:'All',cat_quick:'Quick',cat_think:'Think',cat_timing:'Timing',prize_note:'Total funded prizes for all ranking winners in each game this week.',choose_game:'Choose a game',goals:'Goals',all_games:'All 8 games',all:'All',quick:'Quick',puzzle:'Puzzle',rhythm:'Rhythm',energy:'Energy',energy_word:'energy',full:'Full',plus_one_in:'+1 in {t}',play_cost:'Play · 1 energy',practice:'Practice',practice_free:'Practice free',practice_no_rewards:'Practice gives no rewards.',first_prize:'1st prize',estimate:'Estimate',not_funded:'Prize pool not funded yet',not_funded_short:'Not funded',how_to_play:'How to play',view_rankings:'View rankings',pin_top:'Pin to top',unpin:'Unpin',close:'Close',got_it:'Got it',explore:'Explore',sec_play:'Play & progress',sec_earn:'Earn & exchange',sec_team:'Friends & team',sec_account:'Account & help',daily_goals:'Daily goals',check_in:'Check-in',levels:'Levels',league:'League',rankings:'Rankings',wallet:'Wallet',shopoints:'Shopoints',piggy:'Piggy',piggy_boink:'Piggy Boink',invite_friends:'Invite friends',friends_chat:'Friends & chat',watch_lounge:'Watch Lounge',other_apps:'Other apps',settings:'Settings',help:'Help',notifications:'Notifications',history:'History',get_rewards:'Get rewards',done_of:'{a} of {b} done',day_n:'Day {n}',level_n:'Level {n}',points:'Points',gold:'Gold',blue:'Blue',irons:'Irons',watch_energy_ad:'Watch ad · +1 energy',energy_ads_used:'{a}/{b} energy ads used today',energy_full:'Your energy is full.',energy_limit:'Daily limit reached',energy_limit_sub:'New energy ads tomorrow.',no_ad:'No ad ready. Try later.',claim_refill:'Claim saved refill',refill_saved:'Your refill is saved.',energy_added:'+1 energy added',checking_reward:'Checking your reward…',ad_not_confirmed:'The ad was not confirmed. Nothing was used.',no_energy:'No energy right now',more_options:'More options',back:'Back',offline:'You’re offline. Reconnect to continue.',retry:'Retry',slow:'Connection is slow',slow_sub:'Some content may take longer to load.',loading_profile:'Getting your games ready',chests_waiting:'{n} chests waiting',open:'Open',checkin_ready:'Check-in ready · Day {n}',open_telegram:'Open in Telegram',stars:'stars',go:'Go',ad:'Ad',left_today:'{n} left today',demo:'Local demo',play_today:'Play today',games:'Games',view:'View',no_games:'No games in this group yet.',how_it_works:'How it works',confirm:'Confirm',copied:'Copied',copy:'Copy',leave_round:'Leave this game?',leave_round_detail:'Your energy is not returned. A chest you already earned stays yours.',keep_playing:'Keep playing',leave:'Leave',something_wrong:'Something went wrong',safe_retry:'Nothing was changed. Try again.',reward_added:'Reward added',optional_bonus:'Your reward is added. You can watch one optional ad for +25 Points.',watch_bonus:'Watch ad · +25 Points',maybe_later:'Maybe later',your_chests:'Your chests',no_chests:'No chests waiting',play_for_chests:'Reach a game milestone to earn one.',expires:'Claim before',mech_trace_trail:'Stay on the path'},
 fil:{room_ranking:'Room Ranking',hr_room:'Room {n}',hr_level:'Lv {n}+',hr_sub:'{n} ang sumali · araw-araw · top 10 panalo ng Blue',hr_first:'PREMYO HANGGANG',hr_ends:'Matatapos sa',hr_join:'SUMALI SA ROOM',hr_collect:'MAG-IPON NG SUSI',hr_view:'TINGNAN ANG ROOMS',pair_video:'Video {a} sa {b} · {net}',pair_half:'Bilang na ang unang video — i-tap ulit para sa pangalawa',pair_one_ad:'1 ad = Monetag + AdsGram',next:'Susunod',skip:'Laktawan',rules_limits:'Patakaran at limitasyon',rf_fab_live:'LIVE na · i-tap para manood',rf_fab_next:'Malapit na ang susunod',resting:'Nagpapahinga',resting_note:'Nagpapahinga muna ang larong ito. Subukan ang ibang laro.',wg_title:'Welcome sa Pald Earn!',wg_sub:'Nasa balance mo na ang welcome gift mo.',wg_go:'Tara, laro na',rf_fab_open:'{n} ang sumali · {d}',rf_fab_join:'Sumali, libre · {d}',rf_fab_in:'Kasali ka · {d}',rf_fab_in_n:'Kasali ka ×{n} · {d}',key_rooms:'Room Ranking',team_rank:'Ranking ng team',rk_global:'Global',rk_games:'Mga laro',rk_league:'League',rk_teams:'Mga team',rk_rooms:'Rooms',rf_fab_hide:'Itago ang raffle button',rf_fab_show:'Ipakita ang raffle button',rf_stay:'Live na ang bunutan — manatili para sa resulta!',global_score_short:'Global score',chests_ready:'{n} chest na pwedeng buksan',chest_ready_one:'1 chest na pwedeng buksan',chests_waiting:'{n} chest na naghihintay',chest_waiting_one:'1 chest na naghihintay',chest_tap_open:'I-tap para buksan ang Points mo',chest_next_in:'Mabubuksan ang susunod sa',chest_queue_rule:'Isa-isang nabubuksan ang mga chest, bawat 60 segundo.',hint_chest:'I-claim ang chest + manood ng bonus ad para madagdagan ang reward sa ranking!',hint_ads:'Manood ng ads para madagdagan ang reward sa ranking at sa inyong Piggy Boink!',hint_rank:'Mas maraming players, mas malaki ang reward sa ranking! Mag-invite ng friends (opsyonal) at mag-team sa Piggy Boink (5 players).',bw_you:'Nanalo ka ng {p}!',bw_other:'Nanalo si {name} ng {p}',bw_ranking:'Ranking ng {game}',bw_global:'Global ranking',bw_team:'Piggy Boink team',bw_raffle:'Pald Raffle',bw_rooms:'Room Ranking',bw_teamrank:'Piggy Boink ranking',ci_pop_title:'Araw-araw na check-in',ci_pop_day:'Handa na ang reward ng Araw {n}',ci_pop_sub:'Mag-check in araw-araw. 10 Gold sa Araw 7.',ci_d:'Araw {n}',ci_claim:'Mag-check in · Araw {n}',later:'Mamaya',suggest_title:'Magmungkahi ng Laro',suggest_send:'Ipadala',suggest_thanks:'Salamat! Naipadala ang ideya mo.',new_tag:'Bago',boot_connect:'Kumokonekta…',boot_profile:'Kinukuha ang profile mo',boot_games:'Inihahanda ang mga laro',boot_ready:'Handa na! Laro na',boot_s1:'Konek',boot_s2:'Profile',boot_s3:'Laro',boot_s4:'Handa',tip_1:'Maglaro ng 10 ranked rounds para sumali sa ranking ngayong linggo.',tip_2:'Ang panonood ng ads ay nagpapalaki ng premyo sa ranking.',tip_3:'Abutin ang 1,000 game score sa ranked round para sa chest. Hanggang 30 claim bawat araw.',tip_4:'Tapusin ang daily goals para sa 500 Points, XP at star.',tip_5:'Libre ang Practice at hindi gumagamit ng energy.',tip_6:'Mas mataas na level, mas malaking chest bonus.',landing_sub:'Laro. Ranggo. Kita. — buksan sa Telegram',boot_fail:'Hindi mabuksan ang Pald Earn',boot_fail_sub:'Ligtas ang account at balances mo. Subukan ulit maya-maya.',ref_code:'Ref',not_ready:'Hindi pa handa',round:'Round',earn_more:'Kumita pa',more_games:'Iba pang laro',checked_today:'Tapos ngayon',goals_complete:'Tapos lahat ngayon',prize_not_ready:'Wala pang premyo',play:'Laro',find_game:'Maghanap ng laro',cat_all:'Lahat',cat_think:'Isip',cat_timing:'Tiyempo',choose_game:'Pumili ng laro',goals:'Goals',all_games:'Lahat ng 8 laro',all:'Lahat',practice:'Practice',practice_free:'Libreng practice',practice_no_rewards:'Walang reward ang practice.',first_prize:'1st prize',estimate:'Tantya',not_funded:'Wala pang pondo',how_to_play:'Paano laruin',view_rankings:'Tingnan ang rankings',pin_top:'I-pin sa taas',unpin:'Alisin ang pin',close:'Isara',got_it:'Sige',explore:'Explore',daily_goals:'Daily goals',check_in:'Check-in',levels:'Levels',league:'League',rankings:'Rankings',wallet:'Wallet',invite_friends:'Mag-invite ng kaibigan',friends_chat:'Kaibigan at chat',other_apps:'Ibang apps',settings:'Settings',help:'Tulong',notifications:'Notifications',history:'History',get_rewards:'Kumuha ng reward',done_of:'{a} sa {b} tapos',day_n:'Araw {n}',level_n:'Level {n}',energy_full:'Puno ang energy mo.',energy_limit:'Naabot ang limit ngayong araw',energy_limit_sub:'May bagong energy ads bukas.',no_ad:'Walang ad ngayon. Subukan mamaya.',back:'Bumalik',retry:'Subukan ulit',play_cost:'Laro · 1 energy',watch_energy_ad:'Manood ng ad · +1 energy'},
 id:{choose_game:'Pilih game',all_games:'Semua 8 game',all:'Semua',practice_free:'Latihan gratis',first_prize:'Hadiah ke-1',estimate:'Perkiraan',not_funded:'Belum didanai',how_to_play:'Cara bermain',view_rankings:'Lihat peringkat',pin_top:'Sematkan',close:'Tutup',got_it:'Mengerti',settings:'Pengaturan',help:'Bantuan',back:'Kembali',retry:'Coba lagi',play_cost:'Main · 1 energi',watch_energy_ad:'Tonton iklan · +1 energi'},
 th:{choose_game:'เลือกเกม',all_games:'ทั้ง 8 เกม',all:'ทั้งหมด',practice_free:'ฝึกฟรี',first_prize:'รางวัลที่ 1',estimate:'ประมาณการ',not_funded:'ยังไม่มีเงินรางวัล',how_to_play:'วิธีเล่น',view_rankings:'ดูอันดับ',pin_top:'ปักหมุด',close:'ปิด',got_it:'เข้าใจแล้ว',settings:'ตั้งค่า',help:'ช่วยเหลือ',back:'กลับ',retry:'ลองอีกครั้ง',play_cost:'เล่น · 1 พลังงาน',watch_energy_ad:'ดูโฆษณา · +1 พลังงาน'},
 ms:{choose_game:'Pilih permainan',all_games:'Semua 8 permainan',all:'Semua',practice_free:'Latihan percuma',first_prize:'Hadiah pertama',estimate:'Anggaran',not_funded:'Belum dibiayai',how_to_play:'Cara bermain',view_rankings:'Lihat kedudukan',pin_top:'Semat ke atas',close:'Tutup',got_it:'Faham',settings:'Tetapan',help:'Bantuan',back:'Kembali',retry:'Cuba lagi',play_cost:'Main · 1 tenaga',watch_energy_ad:'Tonton iklan · +1 tenaga'},
};
export function registerStrings(pack){if(!pack||typeof pack!=='object')return;for(const [lang,strings] of Object.entries(pack))if(strings&&typeof strings==='object')translations[lang]=Object.assign(translations[lang]||{},strings);}
registerStrings(SHELL);
registerStrings(extraStrings.default||{}); // translations for keys the packs had only in English (i18n/_extra.js)
registerStrings(wzsStrings.default||{}); // the shared Social & apps modal (i18n/wzs-social.js), reached through wzsTx
registerStrings(nov13Strings.default||{}); // keys that were still English-only on screen (i18n/nov13.js)
registerStrings(recStrings.default||{}); // receipt email + account recovery (i18n/recovery.js), reached through recTx (2026-11-28)
// Demo tools › Video recording (local demo only, 2026-11-14).
registerStrings({en:{demo_goals_reset:'Reset goals for another take',demo_goals_reset_sub:'Today’s and this week’s goals open again',demo_rec:'Video recording',demo_goals_d:'Finish today’s goals',demo_goals_d_sub:'All 4 daily tasks done — then claim in Goals',demo_goals_w:'Finish this week’s goals',demo_goals_w_sub:'All 5 weekly tasks done — then claim in Goals',demo_rank_fill:'Show demo players',demo_rank_fill_sub:'Fill this week’s rankings — you are #2',demo_rank_end:'End the ranking now',demo_rank_end_sub:'Pays your place on the board below, with the reward popup',demo_rank_clear:'Remove demo players',demo_rank_clear_sub:'The rankings show only real players again',demo_board:'Board',rk_end_title:'Ranking ended!',rk_end_place:'You placed #{n} in {board}',rk_end_added:'Your reward is in your balance.',rk_end_ok:'Awesome!'},
 fil:{demo_goals_reset:'I-reset ang goals para sa bagong take',demo_goals_reset_sub:'Bukas ulit ang goals ngayon at ngayong linggo',demo_rec:'Pang-video recording',demo_goals_d:'Tapusin ang goals ngayon',demo_goals_d_sub:'Tapos ang 4 daily tasks — i-claim sa Goals',demo_goals_w:'Tapusin ang goals ngayong linggo',demo_goals_w_sub:'Tapos ang 5 weekly tasks — i-claim sa Goals',demo_rank_fill:'Ipakita ang demo players',demo_rank_fill_sub:'Punuin ang rankings — ikaw ang #2',demo_rank_end:'Tapusin ang ranking ngayon',demo_rank_end_sub:'Babayaran ang puwesto mo sa board sa ibaba, may reward popup',demo_rank_clear:'Alisin ang demo players',demo_rank_clear_sub:'Totoong players lang ulit sa rankings',demo_board:'Board',rk_end_title:'Tapos na ang ranking!',rk_end_place:'Ikaw ang #{n} sa {board}',rk_end_added:'Nasa balance mo na ang reward.',rk_end_ok:'Ang galing!'},
 id:{demo_goals_reset:'Reset target untuk take berikutnya',demo_goals_reset_sub:'Target hari ini dan minggu ini terbuka lagi',demo_rec:'Rekaman video',demo_goals_d:'Selesaikan target hari ini',demo_goals_d_sub:'4 tugas harian selesai — lalu klaim di Target',demo_goals_w:'Selesaikan target minggu ini',demo_goals_w_sub:'5 tugas mingguan selesai — lalu klaim di Target',demo_rank_fill:'Tampilkan pemain demo',demo_rank_fill_sub:'Isi peringkat minggu ini — kamu #2',demo_rank_end:'Akhiri peringkat sekarang',demo_rank_end_sub:'Membayar posisimu di papan di bawah, dengan popup hadiah',demo_rank_clear:'Hapus pemain demo',demo_rank_clear_sub:'Peringkat kembali hanya pemain asli',demo_board:'Papan',rk_end_title:'Peringkat berakhir!',rk_end_place:'Kamu peringkat #{n} di {board}',rk_end_added:'Hadiahmu sudah masuk saldo.',rk_end_ok:'Mantap!'},
 th:{demo_goals_reset:'รีเซ็ตเป้าหมายเพื่อถ่ายใหม่',demo_goals_reset_sub:'เป้าหมายวันนี้และสัปดาห์นี้เปิดอีกครั้ง',demo_rec:'บันทึกวิดีโอ',demo_goals_d:'ทำเป้าหมายวันนี้ให้เสร็จ',demo_goals_d_sub:'งานรายวันครบ 4 อย่าง — แล้วรับรางวัลที่เป้าหมาย',demo_goals_w:'ทำเป้าหมายสัปดาห์นี้ให้เสร็จ',demo_goals_w_sub:'งานรายสัปดาห์ครบ 5 อย่าง — แล้วรับรางวัลที่เป้าหมาย',demo_rank_fill:'แสดงผู้เล่นตัวอย่าง',demo_rank_fill_sub:'เติมอันดับสัปดาห์นี้ — คุณอยู่อันดับ 2',demo_rank_end:'ปิดอันดับตอนนี้',demo_rank_end_sub:'จ่ายรางวัลตามอันดับของคุณในบอร์ดด้านล่าง พร้อมป๊อปอัป',demo_rank_clear:'ลบผู้เล่นตัวอย่าง',demo_rank_clear_sub:'อันดับแสดงเฉพาะผู้เล่นจริงอีกครั้ง',demo_board:'บอร์ด',rk_end_title:'ปิดอันดับแล้ว!',rk_end_place:'คุณได้อันดับ {n} ใน {board}',rk_end_added:'รางวัลเข้ายอดเงินของคุณแล้ว',rk_end_ok:'สุดยอด!'},
 ms:{demo_goals_reset:'Set semula matlamat untuk rakaman baharu',demo_goals_reset_sub:'Matlamat hari ini dan minggu ini dibuka semula',demo_rec:'Rakaman video',demo_goals_d:'Selesaikan matlamat hari ini',demo_goals_d_sub:'4 tugasan harian selesai — kemudian tuntut di Matlamat',demo_goals_w:'Selesaikan matlamat minggu ini',demo_goals_w_sub:'5 tugasan mingguan selesai — kemudian tuntut di Matlamat',demo_rank_fill:'Tunjuk pemain demo',demo_rank_fill_sub:'Penuhkan kedudukan minggu ini — anda #2',demo_rank_end:'Tamatkan kedudukan sekarang',demo_rank_end_sub:'Membayar kedudukan anda di papan di bawah, dengan popup ganjaran',demo_rank_clear:'Buang pemain demo',demo_rank_clear_sub:'Kedudukan kembali hanya pemain sebenar',demo_board:'Papan',rk_end_title:'Kedudukan tamat!',rk_end_place:'Anda di tempat #{n} dalam {board}',rk_end_added:'Ganjaran anda sudah dalam baki.',rk_end_ok:'Hebat!'}});
// The welcome gift is claimed with one tap — no video (owner, 2026-11-14).
registerStrings({en:{claim_gift:'Claim gift',welcome_free_detail:'A gift for joining Pald Earn — tap Claim gift and the Points are yours.'},
 fil:{claim_gift:'I-claim ang regalo',welcome_free_detail:'Regalo sa pagsali sa Pald Earn — i-tap ang I-claim at sa iyo na ang Points.'},
 id:{claim_gift:'Klaim hadiah',welcome_free_detail:'Hadiah karena bergabung dengan Pald Earn — ketuk Klaim hadiah dan Points jadi milikmu.'},
 th:{claim_gift:'รับของขวัญ',welcome_free_detail:'ของขวัญสำหรับการเข้าร่วม Pald Earn — แตะรับของขวัญ แล้ว Points จะเป็นของคุณ'},
 ms:{claim_gift:'Tuntut hadiah',welcome_free_detail:'Hadiah kerana menyertai Pald Earn — ketik Tuntut hadiah dan Points menjadi milik anda.'}});
const wzsTx=(s,vars)=>{const k=(wzsStrings.PHRASES||{})[s];return k?t(k,vars):s;};
// Receipt email + account recovery (2026-11-28): the shared module (shared/account-recovery.js) in Pald Earn's languages,
// set up on first use — Settings › About › Recover my old account, the email sheet a withdrawal opens, "Welcome back".
const recTx=(s,vars)=>{const k=(recStrings.PHRASES||{})[s];return k?t(k,vars):s;};
function peRecovery(){const W=window.WaizRecovery;if(!W)return null;if(!peRecovery.done){peRecovery.done=true;W.init({app:'paldearn',name:'Pald Earn',tx:recTx,call:(op,d)=>api('recovery',{operation:op,...d})});}return W;}
window.peRecovery=peRecovery;
// This module waits for its imports first, so the page may already be loaded here: start now, or at load.
if(document.readyState==='complete')setTimeout(()=>{try{peRecovery();}catch{}},0);else window.addEventListener('load',()=>{try{peRecovery();}catch{}});
// Game card lines in every language (2026-11-12) + Explore's "Social & apps" + Spin Wheel.
registerStrings({en:{mech_trace_trail:'Stay on the path',mech_pop_quiz:'Think fast',mech_piano_rush:'Tap to the beat',mech_pair_peek:'Match the pairs',mech_hue_hunt:'Spot the odd tile',mech_stack_snap:'Build the stack',mech_orbit_tap:'Tap in time',mech_slide_path:'Slide to connect',dur_trace_trail:'50 sec',dur_pop_quiz:'12s each',dur_piano_rush:'50 sec',dur_pair_peek:'50 sec',dur_hue_hunt:'45 sec',dur_stack_snap:'50 sec',dur_orbit_tap:'45 sec',dur_slide_path:'60 sec',social_apps:'Social & apps'},
 fil:{mech_trace_trail:'Manatili sa daan',mech_pop_quiz:'Mag-isip nang mabilis',mech_piano_rush:'I-tap sa beat',mech_pair_peek:'Ipares ang magkapareha',mech_hue_hunt:'Hanapin ang kakaibang tile',mech_stack_snap:'Itayo ang patong',mech_orbit_tap:'I-tap sa tamang oras',mech_slide_path:'I-slide para ikonekta',dur_trace_trail:'50 seg',dur_pop_quiz:'12s bawat isa',dur_piano_rush:'50 seg',dur_pair_peek:'50 seg',dur_hue_hunt:'45 seg',dur_stack_snap:'50 seg',dur_orbit_tap:'45 seg',dur_slide_path:'60 seg',social_apps:'Social at apps'},
 id:{mech_trace_trail:'Tetap di jalur',mech_pop_quiz:'Berpikir cepat',mech_piano_rush:'Ketuk sesuai irama',mech_pair_peek:'Cocokkan pasangan',mech_hue_hunt:'Temukan ubin yang beda',mech_stack_snap:'Susun tumpukan',mech_orbit_tap:'Ketuk tepat waktu',mech_slide_path:'Geser untuk menyambung',dur_trace_trail:'50 dtk',dur_pop_quiz:'12 dtk per soal',dur_piano_rush:'50 dtk',dur_pair_peek:'50 dtk',dur_hue_hunt:'45 dtk',dur_stack_snap:'50 dtk',dur_orbit_tap:'45 dtk',dur_slide_path:'60 dtk',social_apps:'Sosial & aplikasi',spin_wheel:'Roda Putar'},
 th:{mech_trace_trail:'อยู่บนเส้นทาง',mech_pop_quiz:'คิดให้ไว',mech_piano_rush:'แตะตามจังหวะ',mech_pair_peek:'จับคู่ให้ตรง',mech_hue_hunt:'หาช่องที่สีต่าง',mech_stack_snap:'ต่อกองให้สูง',mech_orbit_tap:'แตะให้ทันจังหวะ',mech_slide_path:'เลื่อนเพื่อเชื่อม',dur_trace_trail:'50 วินาที',dur_pop_quiz:'ข้อละ 12 วิ',dur_piano_rush:'50 วินาที',dur_pair_peek:'50 วินาที',dur_hue_hunt:'45 วินาที',dur_stack_snap:'50 วินาที',dur_orbit_tap:'45 วินาที',dur_slide_path:'60 วินาที',social_apps:'โซเชียลและแอป',spin_wheel:'วงล้อหมุน'},
 ms:{mech_trace_trail:'Kekal di laluan',mech_pop_quiz:'Fikir pantas',mech_piano_rush:'Ketik ikut rentak',mech_pair_peek:'Padankan pasangan',mech_hue_hunt:'Cari jubin yang berbeza',mech_stack_snap:'Bina timbunan',mech_orbit_tap:'Ketik tepat pada masanya',mech_slide_path:'Leret untuk sambung',dur_trace_trail:'50 saat',dur_pop_quiz:'12s setiap satu',dur_piano_rush:'50 saat',dur_pair_peek:'50 saat',dur_hue_hunt:'45 saat',dur_stack_snap:'50 saat',dur_orbit_tap:'45 saat',dur_slide_path:'60 saat',social_apps:'Sosial & aplikasi',spin_wheel:'Roda Putar'}});
registerStrings({en:{spin_wheel:'Spin Wheel',spin:'Spin',tickets:'Tickets',redeem:'Redeem',optional:'Optional'},fil:{spin_wheel:'Spin Wheel',spin:'Iikot',tickets:'Tickets',redeem:'Redeem',optional:'Opsyonal'},id:{optional:'Opsional',redeem:'Tukar'},th:{optional:'ไม่บังคับ'},ms:{optional:'Pilihan'}});
// 2026-10-31: guides and hints in Indonesian, Thai and Malay too (players there no longer get English or Filipino by default).
registerStrings({id:{next:'Lanjut',skip:'Lewati',rules_limits:'Aturan & batas',watch_claim:'Tonton & klaim',tickets:'Tiket',min:'mnt',spin_wheel:'Spin Wheel',hint_ads:'Tonton iklan untuk memperbesar hadiah peringkat dan Piggy Boink-mu!',hint_rank:'Lebih banyak pemain = hadiah peringkat lebih besar! Undang teman (opsional) dan bentuk tim di Piggy Boink (5 pemain).'},
 th:{next:'ถัดไป',skip:'ข้าม',rules_limits:'กติกาและขีดจำกัด',watch_claim:'ดูวิดีโอและรับ',tickets:'ตั๋ว',min:'นาที',spin_wheel:'Spin Wheel',hint_ads:'ดูโฆษณาเพื่อเพิ่มรางวัลอันดับและ Piggy Boink ของคุณ!',hint_rank:'ผู้เล่นยิ่งมาก รางวัลอันดับยิ่งใหญ่! ชวนเพื่อน (ไม่บังคับ) และรวมทีมใน Piggy Boink (5 คน)'},
 ms:{next:'Seterusnya',skip:'Langkau',rules_limits:'Peraturan & had',watch_claim:'Tonton & tuntut',tickets:'Tiket',min:'min',spin_wheel:'Spin Wheel',hint_ads:'Tonton iklan untuk menambah hadiah kedudukan dan Piggy Boink anda!',hint_rank:'Lebih ramai pemain = hadiah kedudukan lebih besar! Jemput rakan (pilihan) dan bentuk pasukan dalam Piggy Boink (5 pemain).'}});
registerStrings({en:{global_ranking:'Global ranking',total_prizes:'Total prizes',watch_claim:'Watch video & claim',reward_video_detail:'Watch a rewarded video to collect your round rewards. Skipped or failed videos do not claim the reward.',round_complete:'Round complete',daily_reward_ready:'Daily goals ready · watch a video to claim',welcome_ready:'Your welcome gift is ready',welcome_claim_detail:'Watch a rewarded video to claim your welcome Points.',keep_chest:'Keep chest'},fil:{global_ranking:'Global ranking',total_prizes:'Kabuuang premyo',watch_claim:'Manood at i-claim',reward_video_detail:'Manood hanggang matapos para ma-claim ang reward ng round.',round_complete:'Tapos na ang round',daily_reward_ready:'Handa na ang daily goals · manood para i-claim',welcome_ready:'Handa na ang welcome gift mo',welcome_claim_detail:'Manood para ma-claim ang welcome Points mo.',keep_chest:'Itabi ang chest'}});
registerStrings({en:{hr_unlock:'GET LEVEL {n} TO UNLOCK',hr_get:'GET',hr_to_unlock:'TO UNLOCK',hr_schedule:'Ranking',hr_every:'Every {n} hours'},fil:{hr_unlock:'ABUTIN ANG LEVEL {n} PARA BUMUKAS',hr_get:'ABUTIN',hr_to_unlock:'PARA BUMUKAS',hr_schedule:'Ranking',hr_every:'Bawat {n} oras'}});
// Obsidian Mining home card + Explore row (2026-11-12); the page's own strings load with views/obsidian.js.
registerStrings({en:{om_card:'Obsidian Mining',om_card_sub:'Mine Obsidian in 5-minute sessions',om_card_explore:'EXPLORE',om_card_level:'Earn from level {n}',hm_up_to:'UP TO',hm_session:'Session',hm_5min:'5 min',hm_until:'Mining until',hm_live:'MINING',hm_boost:'×5 BOOST',hm_ready:'READY TO MINE',hm_mine:'MINE NOW',hm_view:'VIEW MINING'},fil:{om_card:'Obsidian Mining',om_card_sub:'Magmina ng Obsidian sa 5 minutong session',om_card_explore:'SILIPIN',om_card_level:'Kumita mula level {n}',hm_up_to:'HANGGANG',hm_session:'Session',hm_5min:'5 min',hm_until:'Nagmimina hanggang',hm_live:'NAGMIMINA',hm_boost:'×5 BOOST',hm_ready:'HANDANG MAGMINA',hm_mine:'MAGMINA NA',hm_view:'TINGNAN'}});
const lang=()=>state?.preferences?.language||'en';
const t=(k,vars)=>{let s=(translations[lang()]||translations.en)[k]??translations.en[k]??k;if(vars)for(const [a,b] of Object.entries(vars))s=s.replaceAll('{'+a+'}',b);return s;};
// ---------- where the player is (2026-10-31) ----------
// Instructions speak the player's own language: the one they chose in Settings, else their country's language when
// Pald Earn has it (PH → Filipino, ID → Indonesian, TH → Thai, MY → Malay), else the app language. A country that is not
// detected yet is never treated as the Philippines: no pesos, no Filipino.
const LOCAL_LANG={PH:'fil',ID:'id',TH:'th',MY:'ms',BN:'ms'},LANG_NAME={en:'English',fil:'Filipino',id:'Bahasa Indonesia',th:'ไทย',ms:'Bahasa Melayu'};
const prefs=()=>state?.preferences||{};
const countryKnown=()=>!!prefs().country_known;
const isPH=()=>countryKnown()&&prefs().country==='PH';
const localLang=()=>Number(prefs().lang_auto??1)===0?lang():(countryKnown()&&LOCAL_LANG[prefs().country])||lang();
const tl=(k,vars)=>{let s=(translations[localLang()]||{})[k]??t(k);if(vars)for(const [a,b] of Object.entries(vars))s=s.replaceAll('{'+a+'}',b);return s;};
const tUi=t;
const flag=cc=>/^[A-Z]{2}$/.test(cc||'')?String.fromCodePoint(...[...cc].map(c=>0x1F1E6+c.charCodeAt(0)-65)):'🌐';
const curCode=()=>state?.fx?.usable?state.fx.currency:'USD';
const curSymbol=(c=curCode())=>{try{return new Intl.NumberFormat('en',{style:'currency',currency:c,currencyDisplay:'narrowSymbol'}).formatToParts(0).find(p=>p.type==='currency')?.value||c;}catch{return c;}};
/** Flag · language · money of the instructions, so the player sees the app knows where they are. */
const localeChip=()=>{const cc=countryKnown()?prefs().country:'',c=curCode(),sym=curSymbol(c);return `<span class="loc-chip"><i class="loc-flag" aria-hidden="true">${flag(cc)}</i><b>${esc(LANG_NAME[localLang()]||'English')}</b><em>${esc(sym===c?c:sym+' '+c)}</em></span>`;};

// ---------- numbers & money ----------
const n=(v,d=0)=>{const raw=String(v||0);if(/^[-]?\d+$/.test(raw)&&!Number.isSafeInteger(Number(raw)))return new Intl.NumberFormat().format(BigInt(raw));return new Intl.NumberFormat(undefined,{maximumFractionDigits:d}).format(Number(v||0));};
export const compact=v=>{v=Number(v||0);if(Math.abs(v)<10000)return n(v,v%1?2:0);return new Intl.NumberFormat(undefined,{notation:'compact',maximumFractionDigits:1}).format(v);};
const money=nano=>{const fx=state?.fx;const usable=fx?.usable;const currency=usable?fx.currency:'USD';const amount=Number(nano)/1e9*(usable?Number(fx.rate_million)/1e6:1),abs=Math.abs(amount);const digits=abs>0&&abs<.01?4:abs>=1000?0:2;try{return new Intl.NumberFormat(undefined,{style:'currency',currency,currencyDisplay:'narrowSymbol',minimumFractionDigits:digits?Math.min(2,digits):0,maximumFractionDigits:digits}).format(amount);}catch{return new Intl.NumberFormat(undefined,{style:'currency',currency,maximumFractionDigits:digits}).format(amount);}};
const moneyAsset=(asset,amount)=>money(Number(amount)*({points:500,iron:14000,gold:100,blue:10}[asset]||0));
const countAsset=(asset,amount)=>{const digits=asset==='gold'?3:asset==='blue'?6:0;try{const value=BigInt(String(amount||0)),factor=10n**BigInt(digits),whole=value/factor,rest=value%factor;const integer=new Intl.NumberFormat().format(whole);return rest?integer+'.'+String(rest).padStart(digits,'0').replace(/0+$/,''):integer;}catch{return n(amount);}};
const goldOf=milli=>Number(milli||0)/1000;
const fmtTime=s=>{s=Math.max(0,Math.ceil(s));const m=Math.floor(s/60),x=s%60;return m>=60?`${Math.floor(m/60)}h ${m%60}m`:`${m}:${String(x).padStart(2,'0')}`;};

// ---------- artwork ----------
const artFallbacks=new Map();
export function registerArt(key,render){if(typeof render==='function')artFallbacks.set(key,render);}
// Semantic art key -> manifest names (v2 first, then v1). Only operator files under images/ count; old fallback SVGs are replaced by art.js drawings.
const ART_ALIAS={iron:'iron',irons:'iron',golddiamond:'gold',bluediamond:'blue','chest-closed':'chest','piggy-boink':'piggy','weekly-ranking':'trophy',shopoints:'shop'};
const ROMAN_KEY=['i','ii','iii','iv','v','vi'];
const CAND={ticket:['ticket'],mlbb:['mlbblogo'],codm:['codmlogo'],roblox:['robloxlogo'],robux:['robux'],'mlbb-dias':['mlbbdias'],'mlbb-more-dias':['mlbbmoredias'],'mlbb-wdp':['weeklydiamondpass'],'mlbb-starlight':['starlight'],'mlbb-premium-starlight':['premiumstarlight'],'garena-shells':['garenashells'],'codm-cp':['cp'],'codm-cp-many':['manycp'],points:['stone','points'],gold:['golddiamond','gold'],blue:['bluediamond','blue'],iron:['iron','irons'],xp:['xp'],energy:['energy-v2','energy'],chest:['chest-closed-v2','chest-closed'],'chest-open':['chest-open-v2','chest-open'],trophy:['trophy-v2','weekly-ranking','trophy'],piggy:['piggy-boink','piggy'],shop:['shopoints-v2','shopoints'],wallet:['wallet'],logo:['logo-mark','logo'],'app-icon':['logo-180','logo'],wordmark:['logo'],ad:['rewarded-ad-v2','rewarded-ad'],avatarGhost:['profile1','profile'],checkin:['check-in-v2','daily-checkin'],bell:['notifications-read-v2','notifications-read'],history:['history-v2','history'],friends:['friends'],invite:['invite'],chat:['chat'],profile:['profile'],lounge:['watch-lounge'],'league-star':['league-star'],'piggy-team':['piggy-team'],'piggy-vote':['piggy-vote'],'piggy-pool':['piggy-shared-reward'],'piggy-add':['piggy-contribution'],'convert-pg':['convert-points-gold-v2','convert-points-gold'],'convert-gb':['convert-gold-blue-v2','convert-gold-blue'],raffle:['pald-raffle'],timer:['timer-v2','boost-time'],accuracy:['accuracy-v2'],practice:['practice-v2'],ranked:['ranked-play-v2'],'daily-goals':['daily-goals-v2'],'weekly-goals':['weekly-missions'],help:['help-v2'],streak:['streak-v2'],hint:['boost-hint'],skip:['boost-skip'],'more-time':['boost-time','timer-v2'],'checkin-7':['checkin-day-seven'],'welcome-gift':['welcome-gift'],'chest-locked':['chest-locked','chest-closed'],'empty-chat':['empty-chat'],'empty-ranking':['empty-ranking'],'empty-wallet':['empty-wallet-history'],offline:['state-connection'],maintenance:['state-maintenance']};
function candidates(key){if(CAND[key])return CAND[key];const [kind,arg]=key.split(':');if(!arg)return [key];if(kind==='cover')return [arg+'-cover-v2',arg+'-cover',arg+'-icon',arg+'-v2'];if(kind==='icon')return [arg+'-icon',arg+'-v2',arg+'-cover-v2',arg+'-cover'];if(kind==='level'){const n=Math.max(1,Math.min(6,+arg||1)),r=ROMAN_KEY[n-1];return ['level-'+r+'-v2','level'+n,'level-'+r];}if(kind==='league'){const x=arg.toLowerCase();return ['league-'+x];}if(kind==='motif')return ['pair-peek-'+arg];return [key];}
const realFile=a=>a&&/^images\//.test(a)&&/\.(png|webp|jpe?g|ico)(\?|$)/i.test(a)?a:null;
export const artSrc=key=>{if(key==='star'||key==='league-star')return 'images/icons/league-star.ico';for(const c of candidates(ART_ALIAS[key]||key)){const a=realFile(P.files?.[c])||realFile(P.assets?.[c]);if(a)return a;}return null;};
/** Premium art (2026-10-20): the trophy and the raffle ticket float, catch a light sweep masked to their own
 *  shape (--m, an absolute URL: a relative url() in a CSS variable resolves against the stylesheet) and twinkle. */
const ART_FX=new Set(['trophy','raffle']);
export function art(key,size=40,alt='',premium=false){
 key=String(key);if(key.startsWith('level:'))return levelFx(Number(key.split(':')[1])||1,size,{label:alt});
 const src=artSrc(key),fx=!!src&&size>=24&&(ART_FX.has(key)||premium),box=`style="width:${size}px;height:${size}px${fx?`;--m:url('${new URL(src,document.baseURI).href}')`:''}"`,lbl=alt?` role="img" aria-label="${esc(alt)}"`:'';
 if(src)return `<span class="art${fx?' fx-shine':''}" ${box}${lbl}><img src="${esc(src)}" alt="${esc(alt)}" width="${size}" height="${size}" loading="lazy" decoding="async" draggable="false"></span>`;
 if(key.startsWith('league:')){const star=artSrc('league-star');if(star){const code=key.slice(7).toUpperCase();return `<span class="art lgb lgb-${esc(code[0])}" ${box}${lbl}><img src="${esc(star)}" alt="" width="${size}" height="${size}" decoding="async" draggable="false"><b>${esc(code)}</b></span>`;}}
 let content='';const fb=artFallbacks.get(key);if(fb)try{content=fb(size,key);}catch{}if(!content)content=drawArt(ART_ALIAS[key]||key)||drawArt('logo');
 return `<span class="art" ${box}${lbl}>${content}</span>`;
}
/** Level crest: the operator's images/icons/level{1-6}.ico with effects masked to the crest's own pixels.
 *  Higher tiers add more: I–II aura + shine · III segment ring · IV orbiting light · V gold sparks · VI rays + iridescence. */
const TIER_ROMAN=['I','II','III','IV','V','VI'];
export function levelFx(tier,size=40,{label='',still=size<=26}={}){
 tier=Math.min(6,Math.max(1,Math.round(+tier)||1));const src=artSrc('level:'+tier),abs=src?new URL(src,document.baseURI).href:'';
 const img=src?`<img src="${esc(src)}" alt="" width="${size}" height="${size}" decoding="async" draggable="false">`:drawArt('level:'+tier);
 const under='<i class="fx-aura"></i>'+(tier>=3?'<i class="fx-ring"></i>':'')+(tier>=6?'<i class="fx-rays"></i>':'');
 const over=(src?'<i class="fx-shine"></i>':'')+(tier>=4?'<i class="fx-orbit"><b></b></i>':'')+(tier>=5?`<i class="fx-sparks">${'<b></b>'.repeat(tier>=6?6:4)}</i>`:'');
 const lbl=label?` role="img" aria-label="${esc(label)}"`:' aria-hidden="true"';
 return `<span class="art level-emblem lvfx t${tier}${still?' still':''}" data-tier="${tier}" style="width:${size}px;height:${size}px;--s:${size}px${abs?`;--mask:url('${esc(abs)}')`:''}"${lbl}>${under}${img}${over}</span>`;
}
const cover=key=>{const src=artSrc(`cover:${key}`);return src?`<span class="art"><img src="${esc(src)}" alt="" loading="lazy" decoding="async"></span>`:`<span class="art">${drawArt('cover:'+key)}</span>`;};
const avatarArt=(p=state?.profile,size=48)=>{const photo=p?.photo_url||(p&&state&&Number(p.id)===Number(state.profile.id)?state.profile.photo_url:null),fallback=avatarSvg(p?.name||'?',p?.id||0);
 return photo&&/^https:\/\//i.test(photo)?`<span class="art avatar-photo" style="width:${size}px;height:${size}px">${fallback}<img src="${esc(photo)}" alt="" data-profile-photo referrerpolicy="no-referrer" loading="lazy" decoding="async"></span>`:`<span class="art" style="width:${size}px;height:${size}px">${fallback}</span>`;};
document.addEventListener('error',event=>{if(event.target?.matches?.('img[data-profile-photo]'))event.target.remove();},true);
/** A player as everyone else sees them (2026-10-30): their photo inside their level frame with the level crest only (the
 *  number stays in the tooltip). Rankings, rooms, teams and other public lists. Small faces get a light rim instead of
 *  the full frame. Takes {name|username, id|user_id, photo|photo_url, level}. */
const pface=(p={},size=36,{live=false}={})=>{const level=portraitLevel(p?.level),tier=levelTier(level),q={name:p?.name??p?.username??'?',id:p?.id??p?.user_id??0,photo_url:p?.photo_url??p?.photo??null};
 const b=Math.max(12,Math.round(size*.54));
 return `<span class="pface portrait-frame t${tier}${live?' live':''}${size<26?' sm':''}" style="--av:${size}px;--b:${b}px" title="${esc(q.name+' · '+t('level_n',{n:level}))}">${size<26?'<i class="pf-rim" aria-hidden="true"></i>':profileRing(level)}<span class="face">${avatarArt(q,size)}</span><span class="av-badge" aria-hidden="true">${levelFx(tier,b,{still:true})}</span></span>`;};
/** A Piggy Boink team's picture (2026-10-30): the owner's upload, or a generated crest in the team's colours with its
 *  initials. Only paths the server writes (uploads/teams/…) are ever shown. ring: gold | silver | bronze | glow. */
const CREST=[['#FF8FB1','#B44CFF'],['#4FD8FF','#5B5CF0'],['#FFD776','#F08A24'],['#5EE6C8','#1E9E8A'],['#A78BFA','#5B3FD1'],['#FF8A84','#D9445E'],['#7CC8FF','#2C6FE0'],['#C6F06A','#4FA83A']];
const teamCrest=(tm={},size=44,{ring=''}={})=>{const name=String(tm?.name||'Team').trim(),id=Number(tm?.id??tm?.team_id??0)||0;let h=id;for(const c of name)h=(h*31+c.codePointAt(0))>>>0;const [a,b]=CREST[h%CREST.length];
 const ini=(name.split(/\s+/).filter(Boolean).slice(0,2).map(w=>Array.from(w)[0]).join('')||'P').toUpperCase(),src=typeof tm?.image==='string'&&/^uploads\/teams\/t\d+-[a-f0-9]{24}\.(?:webp|jpg|png)$/.test(tm.image)?tm.image:'';
 return `<span class="tcrest${src?' has-img':''}${ring?' '+ring:''}" style="--s:${size}px;--c1:${a};--c2:${b}" aria-hidden="true">${src?`<img src="${esc(src)}" alt="" loading="lazy" decoding="async">`:`<b>${esc(Array.from(ini).slice(0,2).join(''))}</b>`}</span>`;};
const profilePortrait=(p,size=44,{preview=false}={})=>{const level=portraitLevel(p.level),tier=levelTier(level),lv=t('level_n',{n:level})+' · '+TIER_ROMAN[tier-1],tag=preview?'span':'button';return `<${tag} class="avatar-btn portrait-frame t${tier}${preview?' portrait-preview':''}" data-tier="${tier}" data-level="${level}" ${preview?'role="img"':'data-route="profile"'} style="--av:${size}px" aria-label="${esc(p.name)}, ${esc(lv)}">${profileRing(level)}<span class="face">${avatarArt(p,size)}</span><span class="av-badge" aria-hidden="true">${levelFx(tier,Math.round(size*.55),{still:true})}</span><span class="av-level" aria-hidden="true">${level}</span></${tag}>`;};
export const icon=name=>glyph({wallet:'wallet',shop:'bag',trophy:'trophy',bell:'bell',more:'more',back:'back',arrow:'arrow',help:'help',settings:'settings',history:'history',play:'play',gift:'gift',friends:'users',chat:'chat',apps:'grid',piggy:'piggy',iron:'bag',check:'check',close:'close'}[name]||name);

// ---------- feedback ----------
export function toast(message,opts={}){const box=$('#toasts');if(!box)return;box.replaceChildren();const el=document.createElement('div');el.className='toast';el.setAttribute('role','status');el.innerHTML=`${opts.art?art(opts.art,24):''}<span>${esc(message)}</span>`;box.append(el);if(opts.art&&!opts.silent)audio.play(['points','gold','blue','iron','xp','chest'].includes(opts.art)?'coin':'tap');else if(opts.tone)audio.play(opts.tone);setTimeout(()=>{el.classList.add('leave');setTimeout(()=>el.remove(),220);},opts.ms||4200);}
const haptic=kind=>{if(!state?.ui_preferences?.haptics)return;try{tg?.HapticFeedback?.[kind==='ok'?'notificationOccurred':'impactOccurred']?.(kind==='ok'?'success':'light');}catch{}};

// ---------- api ----------
const READ_ACTIONS=new Set(['obs.state','obs.history','obs.wallet','wheel','redeem','task','raffle.draw','rooms','team.rank','bootstrap','energy','game.current','game.result','game.slots','game.stats','tool.status','progress.state','history','ranking','referrals','wallet','team','friends','messages','notifications','ad.status','legacy.holds']);
export async function api(action,input={}){
 if(isRewardClaim(action,input)&&!input.ad_id)return rewardedClaim(action,input);
 try{const out=await requestApi(action,input);if(out&&out.receipt&&out.receipt.to){try{if(peRecovery())window.WaizRecovery.receipt(out.receipt);}catch{}}return out;}
 catch(e){
  // Receipt email (2026-11-28): a withdrawal answered "add your email" before anything changed — ask once in the
  // shared sheet (shared/account-recovery.js), then send the very same request again.
  if(e&&e.emailRequired&&!input.__wzr&&peRecovery()&&await window.WaizRecovery.askEmail())return api(action,{...input,__wzr:true});
  throw e;
 }
}
const rewardedClaim=createRewardClaims({request:requestApi,play:runAd,wait:waitAd,consent:rewardConsent});
async function requestApi(action,input={}){
 if(!navigator.onLine)throw Object.assign(Error(t('offline')),{code:'OFFLINE',action});
 const controller=new AbortController(),read=READ_ACTIONS.has(action),timer=setTimeout(()=>controller.abort(),read?12000:20000);
 try{const response=await fetch('api/index.php',{method:'POST',headers:{'Content-Type':'application/json',...(token?{Authorization:'Bearer '+token}:{})},body:JSON.stringify({action,...input}),cache:'no-store',signal:controller.signal});
  let result;try{result=await response.json();}catch{throw Object.assign(Error(read?t('read_timeout'):t('write_timeout')),{code:'INVALID_RESPONSE',action,status:response.status});}
  if(!result.ok){if(result.join_required)window.WaizSocial?.requireJoin();if(response.status===401&&action!=='auth'&&action!=='demo.auth')token='';throw Object.assign(Error(result.error?.message||t('safe_retry')),{code:result.error?.code||'REQUEST_FAILED',status:response.status,action,ref:String(result.request_id||'').slice(0,8),emailRequired:!!result.receipt_email_required,payload:result.error||{}});}return result.data;
 }catch(error){if(error.name==='AbortError')throw Object.assign(Error(read?t('read_timeout'):t('write_timeout')),{code:'TIMEOUT',action});if(error instanceof TypeError)throw Object.assign(Error(read?t('offline'):t('write_timeout')),{code:'NETWORK',action});throw error;}finally{clearTimeout(timer);}
}

function rewardConsent(){return new Promise(resolve=>{
 let done=false;
 const finish=ok=>{if(done)return;done=true;dialog.removeEventListener('close',cancel);resolve(ok);};
 const cancel=()=>finish(false);
 openSheet({title:t('round_complete'),body:`<p>${esc(t('reward_video_detail'))}</p>`,foot:`<button class="btn btn-primary btn-lg btn-block" id="round-reward-video">${glyph('video')}${esc(t('watch_claim'))}</button><button class="btn btn-quiet btn-block" id="round-reward-later">${esc(t('later'))}</button>`});
 dialog.addEventListener('close',cancel,{once:true});
 $('#round-reward-video').onclick=()=>{finish(true);closeSheet();};
 $('#round-reward-later').onclick=()=>{finish(false);closeSheet();};
});}

// ---------- sheets (one modal layer) ----------
let sheetRevision=0;
function sheetMarkup({title='',body='',foot='',kicker=''}){sheetRevision++;dialog.querySelectorAll('video,audio').forEach(m=>m.pause());$('#sheet-title').textContent=title;const k=$('#sheet-kicker');if(k)k.textContent=kicker;$('#sheet-body').innerHTML=body;const f=$('#sheet-foot');f.innerHTML=foot;f.hidden=!foot;}
// First-run tour (2026-11-15): a sheet that opens by itself while the tour runs (a timer, a push) is built now but shown
// only when the tour ends. A modal <dialog> sits above every z-index and makes the rest of the page inert, so showing
// it mid-tour would cover the tour and freeze its buttons. closeSheet() before then drops the held sheet.
let tourHeldRev=0,tourHeldTimer=0;
function holdForTour(){tourHeldRev=sheetRevision;if(tourHeldTimer)return;tourHeldTimer=setInterval(()=>{if(window.WaizTour?.running)return;clearInterval(tourHeldTimer);tourHeldTimer=0;setTimeout(()=>{if(tourHeldRev&&tourHeldRev===sheetRevision&&!dialog.open&&!window.WaizTour?.running){dialog.showModal();audio.play('open');}tourHeldRev=0;},420);},400);}
export function openSheet(opts){clearTimeout(sheetCloseTimer);if(!dialog.open)opening=document.activeElement;sheetMarkup(opts);dialog.className='sheet'+(opts.cls?' '+opts.cls:'');if(!dialog.open){if(window.WaizTour?.running)holdForTour();else{dialog.showModal();audio.play('open');}}$('#sheet-body').scrollTop=0;wire($('#sheet-body'));wire($('#sheet-foot'));return $('#sheet-body');}
export function sheet(title,body,kicker=''){return openSheet({title,body,kicker});}
export function closeSheet(){if(!dialog.open){tourHeldRev=0;return;}audio.play('close');dialog.querySelectorAll('video,audio').forEach(m=>m.pause());dialog.classList.add('closing');clearTimeout(sheetCloseTimer);sheetCloseTimer=setTimeout(()=>{dialog.classList.remove('closing');if(dialog.open)dialog.close();},170);}
const close=closeSheet;
dialog.addEventListener('close',()=>{for(const fn of sheetHooks.splice(0))try{fn();}catch{}opening?.focus?.();});
dialog.addEventListener('click',e=>{if(e.target===dialog){const r=dialog.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)closeSheet();}});
$('#sheet-close').onclick=closeSheet;

/** "How it works" sheet: short numbered steps, then expandable exact rules, then Got it. */
/** local: the steps were written with tl() — the sheet speaks the player's own language and shows its flag · language · money. */
export function helpSheet({title,steps=[],rules=[],cta,onDone,local=false}){if(steps.length>1&&steps.every(s=>s.vis))return tutorialSheet({title,steps,rules,cta,onDone,local});const T=local?tl:t;const body=`${local?`<div class="loc-row">${localeChip()}</div>`:''}<div class="howto-steps">${steps.map((s,i)=>{const v=s.vis?(String(s.vis).startsWith('<')?s.vis:HV.scene(s.vis,art)):'';return `<div class="howto-step${v?' has-vis':''}">${v?`<div class="hv-wrap"><span class="n">${i+1}</span>${v}</div>`:`<span class="n">${i+1}</span>`}<div><b>${esc(s.t)}</b>${s.d?`<p>${esc(s.d)}</p>`:''}${s.ex?`<span class="ex tag action">${esc(s.ex)}</span>`:''}</div></div>`;}).join('')}</div>${rules.length?`<div class="rules">${rules.map(r=>`<details><summary>${esc(r.t)}</summary><div class="rb">${r.html}</div></details>`).join('')}</div>`:''}`;openSheet({title:title||T('how_it_works'),body,foot:`<button class="btn btn-primary btn-lg btn-block" data-x="close">${esc(cta||T('got_it'))}</button>`});if(onDone){const b=document.querySelector('#sheet-foot .btn');if(b)b.onclick=()=>{closeSheet();setTimeout(onDone,200);};}}
/** How it works as a tutorial: one animated example per slide (swipe, dots, Next), rules folded away. Used whenever
 *  every step has a visual, so the reader watches the step instead of reading a page of text. */
function tutorialSheet({title,steps,rules=[],cta,onDone,local=false}){
 const t=local?tl:tUi;
 const slides=steps.map((s,i)=>{const v=String(s.vis).startsWith('<')?s.vis:HV.scene(s.vis,art);return `<section class="tut-slide" role="group" aria-roledescription="slide" aria-label="${i+1} / ${steps.length}"><div class="tut-vis"><span class="tut-box${String(s.vis).startsWith('<div class="gv-')?' raw':''}">${v}</span></div><div class="tut-copy"><span class="tut-n">${i+1}</span><b>${esc(s.t)}</b>${s.d?`<p>${esc(s.d)}</p>`:''}</div></section>`;}).join('');
 const body=`<div class="tut">${local?`<div class="loc-row">${localeChip()}</div>`:''}<div class="tut-track" id="tut-track">${slides}</div><div class="tut-dots" id="tut-dots">${steps.map((_,i)=>`<button type="button" class="${i?'':'on'}" data-tut="${i}" aria-label="${i+1}"></button>`).join('')}</div>${rules.length?`<button class="tut-rules-btn" id="tut-rules" type="button" aria-expanded="false">${glyph('book','xs')}<span>${esc(t('rules_limits'))}</span>${glyph('chevron','xs')}</button><div class="rules tut-rules" id="tut-rules-box" hidden>${rules.map(r=>`<details><summary>${esc(r.t)}</summary><div class="rb">${r.html}</div></details>`).join('')}</div>`:''}</div>`;
 openSheet({title:title||t('how_it_works'),cls:'tut-sheet',body,foot:`<div class="tut-foot">${onDone?`<button class="btn btn-quiet btn-md" id="tut-skip">${esc(t('skip'))}</button>`:`<button class="btn btn-soft btn-md" id="tut-prev" aria-label="${esc(t('back'))}" disabled>${glyph('back','xs')}</button>`}<button class="btn btn-primary btn-md" id="tut-next"></button></div>`});
 const track=$('#tut-track'),dots=[...document.querySelectorAll('#tut-dots button')],prev=$('#tut-prev'),next=$('#tut-next');let idx=0;
 const done=()=>{closeSheet();if(onDone)setTimeout(onDone,200);};
 const paint=()=>{dots.forEach((d,i)=>d.classList.toggle('on',i===idx));if(prev)prev.disabled=idx===0;next.innerHTML=idx===steps.length-1?`${glyph('check','xs')}${esc(cta||t('got_it'))}`:`${esc(t('next'))}${glyph('chevron','xs')}`;};
 const set=i=>{idx=Math.max(0,Math.min(steps.length-1,i));track.scrollTo({left:idx*track.clientWidth,behavior:document.documentElement.classList.contains('reduce-motion')?'auto':'smooth'});paint();};
 track.addEventListener('scroll',()=>{const i=Math.round(track.scrollLeft/Math.max(1,track.clientWidth));if(i!==idx){idx=i;paint();}},{passive:true});
 dots.forEach(d=>d.onclick=()=>set(+d.dataset.tut));if(prev)prev.onclick=()=>set(idx-1);const skip=$('#tut-skip');if(skip)skip.onclick=done;
 next.onclick=()=>{if(idx>=steps.length-1)return done();audio.play('tap');set(idx+1);};
 const rb=$('#tut-rules');if(rb)rb.onclick=()=>{const box=$('#tut-rules-box');box.hidden=!box.hidden;rb.setAttribute('aria-expanded',String(!box.hidden));if(!box.hidden)box.scrollIntoView({block:'nearest',behavior:'smooth'});};
 paint();
}


/** Context menu sheet (same actions as the visible More button). */
export function contextMenu({head='',items=[]}){openSheet({title:'',body:`${head}<div class="ctx-list list">${items.map((it,i)=>`<button class="list-row" data-ctx="${i}">${glyph(it.glyph||'chevron')}<span class="label">${esc(it.label)}</span>${glyph('chevron','chev')}</button>`).join('')}</div>`,foot:`<button class="btn btn-soft btn-lg btn-block" data-x="close">${t('close')}</button>`});$$('#sheet-body [data-ctx]').forEach(b=>b.onclick=()=>{const it=items[+b.dataset.ctx];closeSheet();setTimeout(()=>it.run?.(),180);});}

/** Long press (450 ms, 8 px tolerance) + right click + Shift+F10 / ContextMenu key. Never the only path. */
export function longPress(el,run){let timer=0,x=0,y=0,fired=false;const cancel=()=>{clearTimeout(timer);timer=0;el.classList.remove('holding');};
 el.addEventListener('pointerdown',e=>{if(e.button!==0)return;fired=false;x=e.clientX;y=e.clientY;el.classList.add('press-hold','holding');timer=setTimeout(()=>{fired=true;cancel();haptic('tap');run();},450);});
 el.addEventListener('pointermove',e=>{if(timer&&Math.hypot(e.clientX-x,e.clientY-y)>8)cancel();});
 ['pointerup','pointercancel','pointerleave','scroll'].forEach(ev=>el.addEventListener(ev,cancel,{passive:true}));
 el.addEventListener('click',e=>{if(fired){e.preventDefault();e.stopImmediatePropagation();fired=false;}},true);
 el.addEventListener('contextmenu',e=>{e.preventDefault();run();});
 el.addEventListener('keydown',e=>{if(e.key==='ContextMenu'||(e.shiftKey&&e.key==='F10')){e.preventDefault();run();}});}

export function confirmAction(title,text,fn,{label,danger=false}={}){openSheet({title,body:`<p class="muted">${esc(text)}</p>`,foot:`<div class="res-actions"><button class="btn btn-soft btn-md" data-x="close">${t('close')}</button><button class="btn ${danger?'btn-danger':'btn-primary'} btn-md" id="confirm-action">${esc(label||t('confirm')||'Confirm')}</button></div>`});$('#confirm-action').onclick=e=>pending(e.currentTarget,fn);}
export async function pending(el,fn){
 if(el?.disabled||el?.classList.contains('is-loading'))return;
 const canDisable=el&&'disabled' in el;if(el){el.classList.remove('is-rejected');el.classList.add('is-loading');el.setAttribute('aria-busy','true');if(canDisable)el.disabled=true;}
 try{return await fn();}catch(e){if(el?.isConnected){el.classList.add('is-rejected');setTimeout(()=>el.classList.remove('is-rejected'),1200);}toast(e.message,{tone:'error'});}
 finally{if(el?.isConnected){el.classList.remove('is-loading');el.removeAttribute('aria-busy');if(canDisable)el.disabled=false;}}
}
function loadError(host,error,retry){if(!host?.isConnected)return;host.innerHTML=`<section class="view-state" role="status">${art(error?.code==='NETWORK'?'offline':'maintenance',88)}<h2>${t('load_failed')}</h2><p>${esc(error.message||t('offline'))}</p><button class="btn btn-soft" data-load-retry>${glyph('refresh')}${t('retry')}</button></section>`;host.querySelector('[data-load-retry]').onclick=retry;}
async function copy(text){try{await navigator.clipboard.writeText(text);toast(t('copied')||'Copied');}catch{openSheet({title:t('copy')||'Copy',body:`<input class="field" style="width:100%" value="${esc(text)}" readonly aria-label="Copy this value">`});$('#sheet-body input').select();}}

// ---------- wiring ----------
function wire(scope=document){scope.querySelectorAll('[data-route]').forEach(el=>{if(el.dataset.wired)return;el.dataset.wired='1';el.addEventListener('click',e=>{e.preventDefault();go(el.dataset.route,'section' in el.dataset?{section:true}:{});});});scope.querySelectorAll('[data-x="close"]').forEach(el=>el.onclick=closeSheet);scope.querySelectorAll('[data-do]').forEach(el=>{if(el.dataset.wired)return;el.dataset.wired='1';el.addEventListener('click',()=>doAction(el.dataset.do,el));});}
export function bind(selector,event,callback){document.querySelectorAll(selector).forEach(el=>el.addEventListener(event,async e=>{try{await callback(e,el);}catch(err){toast(err.message);}}));}
const wireCommon=()=>wire(document);

// ---------- theme & motion ----------
function theme(){const pref=state?.preferences?.theme||'system';const mode=pref==='light'?'light':'dark';document.documentElement.dataset.theme=mode;document.documentElement.lang=lang();audio.sync();document.documentElement.classList.toggle('reduce-motion',state?.ui_preferences?.motion==='reduce');if(state?.ui_preferences?.motion==='full'){document.documentElement.classList.remove('performance-lite');try{localStorage.removeItem('pald-lite');}catch{}}try{tg?.setHeaderColor?.(mode==='dark'?'#111525':'#F4F5FE');tg?.setBackgroundColor?.(mode==='dark'?'#111525':'#F4F5FE');}catch{}}

// ---------- page frames ----------
const sideNav=active=>`<nav class="side" aria-label="Main"><a class="brand" href="#home" data-route="home" data-section>${art('logo',34)}Pald Earn</a>${[['home','gamepad','Play'],['wheel','ticket',t('spin_wheel')],['rooms','key',t('key_rooms')],['progress','chart','Progress'],['wallet','wallet',t('wallet')],['team','users','Team'],['settings','settings',t('settings')]].map(([r,g,l])=>`<a href="#${r}" data-route="${r}" data-section ${active===r?'aria-current="page"':''}>${r==='wheel'?`<span class="side-wheel">${miniWheel()}</span>`:r==='rooms'?`<span class="side-key">${art('key',22)}</span>`:glyph(g)}${esc(l)}${r==='wheel'&&Number(state.wheel?.tickets)>0?`<em class="side-badge">${Number(state.wheel.tickets)}</em>`:''}</a>`).join('')}<a class="me" href="#profile" data-route="profile">${avatarArt(state.profile,40)}<span><b>${esc(state.profile.name)}</b><br><small class="muted">${t('level_n',{n:state.profile.level})}</small></span></a></nav>`;
/** Shrink a number's font (down to 10px) until it fits its box, so large balances never overlap. */
function fitNumbers(scope=root){scope.querySelectorAll('.capsule .v,.gc-m b,.st-energy .t,.pf-stat b,.wl-cur .v,.sx-row .v,.amt-s.lg,.en-big,.gp-prize b,.iv-stat b,.lw-limits b,.bx-pct,[data-fit]').forEach(el=>{el.style.fontSize='';let fs=parseFloat(getComputedStyle(el).fontSize)||14,guard=0;const box=el.parentElement;while(guard++<14&&fs>10&&(el.scrollWidth>el.clientWidth+1||(box&&box.scrollWidth>box.clientWidth+1))){fs-=1;el.style.fontSize=fs+'px';}});}
let fitTimer=0;new MutationObserver(()=>{clearTimeout(fitTimer);fitTimer=setTimeout(()=>fitNumbers(root),90);}).observe(root,{childList:true,subtree:true});addEventListener('resize',()=>{clearTimeout(fitTimer);fitTimer=setTimeout(()=>fitNumbers(root),120);});
function frame(content,{active='',home=false}={}){document.body.classList.remove('playing');root.innerHTML=`<div class="with-side">${sideNav(active)}<main class="shell${home?' is-home':''}"><div class="view">${content}</div></main></div>`;wire(root);root.scrollTo(0,0);}
/** Sub page with Back / title / optional help. Back-compat: page(title, subtitle, body). */
export function page(title,subtitle='',body='',opts={}){if(typeof title==='object'){opts=title;title=opts.title;subtitle=opts.subtitle||'';body=opts.body||'';}const act=opts.action||(opts.help?{glyph:'help',label:t('how_it_works'),run:opts.help}:null);const help=act?`<button class="icon-btn help" id="page-help" aria-label="${esc(act.label)}">${glyph(act.glyph)}</button>`:'<span></span>';frame(`<header class="phead"><button class="icon-btn" id="page-back" aria-label="${t('back')}">${glyph('back')}</button><h1>${esc(title)}</h1>${help}</header>${subtitle?`<div class="page-intro"><p>${esc(subtitle)}</p></div>`:''}${body}`,{active:opts.active||''});$('#page-back').onclick=()=>back(opts.backTo);if(act)$('#page-help').onclick=act.run;}
/** Back = the previous page in this app (tabs inside a page never count). Telegram's back button uses the same rule.
 *  2026-10-30: every history entry carries its depth (history.state.pd), so the app's stack and the browser's stay in
 *  step. Going to a page that is already below unwinds to it instead of stacking a copy, a "back to" target is reached by
 *  going back (never by adding a page), menu sections (side bar, Explore) sit right above Home, and tabs replace — so
 *  Back always goes one real step back and can never bounce between the page you left and the one before it. */
const navStack=[];let navDepth=0,navInit=false,navAfter=null,navHash='';
const navPath=()=>location.hash.slice(1)||'home';
const navState=d=>({...(history.state&&typeof history.state==='object'?history.state:{}),pd:d});
/** Rename the page we are on (no new history step): a finished round becomes its result, a tab its sub-page. */
function setRoute(path){try{history.replaceState(navState(navDepth),'','#'+path);}catch{}navStack[navDepth]=path;navHash=location.hash;}
/** Put a page back on top (a guard that refuses to leave: the live raffle, a running round). */
function pushRoute(path){const d=(Number.isInteger(history.state?.pd)?history.state.pd:navDepth)+1;try{history.pushState({pd:d},'','#'+path);}catch{}navDepth=d;navStack.length=d;navStack[d]=path;navHash=location.hash;}
function back(to){if(raffleLive){toast(t('rf_stay'));return;}if(dialog.open){closeSheet();return;}
 if(to){const i=navStack.lastIndexOf(to);if(i>=0&&i<navDepth){history.go(i-navDepth);return;}go(to,{replace:true});return;}
 if(navDepth>0)history.back();else if(navPath()!=='home')go('home',{replace:true});}
const empty=(title,detail='',key='trophy')=>`<div class="empty">${art(key,96)}<h3>${esc(title)}</h3>${detail?`<p>${esc(detail)}</p>`:''}</div>`;
const button=(label,act,style='btn-primary')=>`<button class="btn ${style}" data-do="${act}">${label}</button>`;

// ---------- header & rail ----------
const games=()=>state.games||{};
const MECH={'trace-trail':'Stay on the path','pop-quiz':'Think fast','piano-rush':'Tap to the beat','pair-peek':'Match the pairs','hue-hunt':'Spot the odd tile','stack-snap':'Build the stack','orbit-tap':'Tap in time','slide-path':'Slide to connect'};
const SHORT_DUR={'trace-trail':'50 sec','pop-quiz':'12s each','piano-rush':'50 sec','pair-peek':'50 sec','hue-hunt':'45 sec','stack-snap':'50 sec','orbit-tap':'45 sec','slide-path':'60 sec'};
// Game keys use hyphens (trace-trail) and string keys underscores (mech_trace_trail): normalise, or no language
// ever reached the cards (2026-11-12).
const tOr=(k,fallback)=>{const v=t(k);return v!==k?v:fallback;};
export const gameMeta=key=>({key,...games()[key],mech:tOr('mech_'+String(key).replace(/-/g,'_'),MECH[key]),short:tOr('dur_'+String(key).replace(/-/g,'_'),SHORT_DUR[key]||games()[key]?.duration_label||'')});
export function prizeOf(key){const s=(key==='global'?state?.global_prize:games()[key]?.prize_snapshot)||{};const milli=Number(s.first_gold_milli||0);return {totalGold:goldOf(Math.floor(Math.max(0,Number(s.pool_nano||0))/100)),poolFunded:Number(s.pool_nano||0)>0,gold:goldOf(milli),milli,funded:milli>0&&(Number(s.pool_nano||0)>0||!!s.potential),potential:!!s.potential,status:s.status||'',eligible:Number(s.eligible_count||0),snapshot:s};}
function energy(){return state?.arcade?.energy||{energy:0,cap:15,next_in:0,ad_grants:10,ads_used:0};}
function energyLine(){const e=energy();const left=Math.max(0,Number(e.next_in||0)-(Date.now()-energyFetched)/1000);return e.energy>=e.cap?`<b>${e.energy}/${e.cap}</b> <span class="t">${t('energy_word')} <span class="sep">·</span> ${t('full')}</span>`:`<b>${e.energy}/${e.cap}</b> <span class="t">${t('energy_word')} <span class="sep">·</span> ${t('plus_one_in',{t:fmtTime(left)})}</span>`;}
function tickChests(){const el=$('[data-chest-timer]');if(!el)return;const q=chestQueue();if(q.ready.length){if(!el.closest('.ready')){const box=$('.context-note');if(box){box.innerHTML=homeNotice();wire(box);}}return;}el.textContent=fmtTime(q.left);}
function tickEnergy(){clearInterval(energyTimer);energyTimer=setInterval(async()=>{const el=$('#energy-line');const e=energy();if(!el&&!$('#energy-page')){return;}if(e.energy<e.cap&&Number(e.next_in||0)-(Date.now()-energyFetched)/1000<=0){await refreshEnergy();}if(el)el.innerHTML=energyLine();const ep=$('#energy-page');if(ep)paintEnergy();},1000);}
async function refreshEnergy(){try{const e=await api('energy');state.arcade.energy=e;energyFetched=Date.now();}catch{}}
function header(){const p=state.profile,b=state.balances,e=energy();const pts=Number(b.points||0),gold=goldOf(b.gold),fill=Math.min(100,Math.round(Number(e.energy||0)/Math.max(1,Number(e.cap||15))*100));return `<div class="topbar" id="topbar"><div class="hdr"><button class="icon-btn hd-btn menu-btn" data-do="explore" aria-label="${t('explore')}">${glyph('menu')}</button><button class="capsule pts" data-do="points" aria-label="${t('points_balance',{n:n(pts)})}"><span class="cap-ic">${art('points',26)}</span><span class="v">${compact(pts)}</span><span class="cap-plus" aria-hidden="true">${glyph('plus')}</span></button>${profilePortrait(p,44)}<button class="capsule gold" data-do="gold" aria-label="${t('gold_balance',{n:n(gold,3)})}"><span class="cap-ic">${art('gold',26)}</span><span class="v">${compact(gold)}</span><span class="cap-plus" aria-hidden="true">${glyph('plus')}</span></button><button class="icon-btn hd-btn bell" data-route="notifications" aria-label="${t('notifications')}${state.unread?` (${state.unread})`:''}">${glyph('bell')}${state.unread?'<span class="dot"></span>':''}</button></div><div class="status-row"><button class="st-energy${e.energy>=e.cap?' full':''}" data-route="energy" aria-label="${t('energy')}" style="--e:${fill}%"><span class="st-bolt">${art('energy',22)}</span><span id="energy-line" class="t">${energyLine()}</span><i class="st-fill" aria-hidden="true"></i></button><button class="st-league" data-route="league" aria-label="${t('league')} ${esc(p.league)}">${art('league:'+p.league,24)}<span>${esc(p.league)}</span>${glyph('chevron')}</button><button class="st-chat" type="button" data-waiz-chat="paldearn" aria-label="Chat"></button></div></div>`;}

// ---------- home ----------
const FILTERS=['all','Quick','Puzzle','Rhythm'];
const getPref=(k,d)=>{try{return sessionStorage.getItem('pald-'+k)??d;}catch{return d;}},setPref=(k,v)=>{try{sessionStorage.setItem('pald-'+k,v);}catch{}};
function orderedGames(filter='all'){const pins=state.ui_preferences?.pins||[];const keys=Object.keys(games());keys.sort((a,b)=>(pins.includes(a)?pins.indexOf(a):99)-(pins.includes(b)?pins.indexOf(b):99));return keys.filter(k=>!games()[k].resting&&(filter==='all'||games()[k].category===filter));}/* a paused game has no card (2026-11-14) */
function gameCard(key,catalog=false){const g=gameMeta(key),pz=prizeOf(key),pinned=(state.ui_preferences?.pins||[]).includes(key);const prize=pz.poolFunded?`<b class="gold">${art('gold',16)}${n(pz.totalGold,3)}</b>`:`<b class="na">${t('not_ready')}</b>`;
 if(catalog)return `<article class="crow g-${key}" data-game="${key}"><a class="top" href="#game/${key}" data-route="game/${key}"><span class="crow-art"><span class="gc-bg" aria-hidden="true"></span>${art('icon:'+key,58)}</span><span class="tt"><b class="name">${esc(g.name)}</b><span class="mech">${esc(g.mech)} · ${esc(g.short)}</span><span class="crow-prize"><small>${t('total_prizes')}</small>${prize}</span></span></a><button class="btn btn-primary btn-sm gc-play" data-open="${key}" aria-label="${t('open_game',{game:g.name})}">${t('play')}</button></article>`;
 return `<article class="gcard g-${key}${pinned?' pinned':''}${g.resting?' resting':''}" data-game="${key}"><a class="gc-art top" href="#game/${key}" data-route="game/${key}" aria-label="${esc(g.name)} · ${esc(g.mech)}"><span class="gc-bg" aria-hidden="true"></span>${cover(key)}<span class="gc-glint" aria-hidden="true"></span>${g.resting?`<span class="gc-rest">${art('maintenance',18)}${t('resting')}</span>`:''}${pinned?`<span class="gc-pin" aria-label="${t('pinned')}">${glyph('pin')}</span>`:''}</a><button class="gc-more" data-menu="${key}" aria-label="${t('more_options')}: ${esc(g.name)}">${glyph('more')}</button><div class="gc-body"><b class="gc-name">${esc(g.name)}</b><span class="gc-sub">${esc(g.mech)}</span><div class="gc-meta"><span class="gc-m"><small>${t('total_prizes')}</small>${prize}</span><span class="gc-m"><small>${t('round')}</small><b>${art('timer',15)}${esc(g.short)}</b></span></div><button class="btn btn-primary gc-play" data-open="${key}" aria-label="${t('open_game',{game:g.name})}">${g.resting?t('resting'):glyph('play')+t('play')}</button></div></article>`;}
/** The server's own checklist (the fourth task is the Bonus task since 2026-10-31); the old count only for a cached copy. */
function goalsDone(){const dt=state.missions?.daily_tasks;if(dt&&Number.isFinite(+dt.done_count))return +dt.done_count;const d=state.missions?.daily||{};let k=0;if(+d.active_seconds>=1800)k++;if(+d.runs>=10)k++;if(+d.chests>=10)k++;if(+d.ads>=5||+d.runs>=15)k++;return k;}
/** Hints speak the player's own language (Filipino only for a player detected in the Philippines). */
const hint=k=>tl(k);
function homeNotice(){if(state.welcome?.claimable)return `<button class="notice" data-do="welcome">${art('welcome-gift',38)}<span>${esc(t('welcome_ready'))}</span>${glyph('gift')}</button>`;const m=state.missions||{};if(!m.checked_in&&m.checkin_funded)return `<button class="notice" data-route="missions" style="width:100%;text-align:left">${toneTile('checkin')}<span><b>${t('checkin_ready',{n:m.checkin_day||1})}</b></span></button>`;return '';}
const deskMQ=matchMedia('not all');/* the phone layout on every screen (2026-12-08); was (min-width:1024px) */
deskMQ.addEventListener?.('change',()=>{const h=location.hash.slice(1);if(state&&(!h||h==='home'))home();});
const SHORTCUTS=[['rankings','gold','global_ranking'],['team','piggy','piggy'],['shop','shop','shopoints'],['wallet','wallet','wallet']];
/** A small drawn wheel (home chip, side nav): 8 alternating slices, gold rim, hub. CSS turns it. */
function miniWheel(){const s=8,seg=360/s,p=(a,r)=>{const t=(a-90)*Math.PI/180;return [(20+r*Math.cos(t)).toFixed(2),(20+r*Math.sin(t)).toFixed(2)];};
 return `<svg viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="19.5" fill="#F3B33D"/><g class="mw-rot">${Array.from({length:s},(_,i)=>{const [x0,y0]=p(i*seg,17),[x1,y1]=p((i+1)*seg,17);return `<path d="M20 20L${x0} ${y0}A17 17 0 0 1 ${x1} ${y1}Z" fill="${['#5B47E0','#2C2178','#8B7BFF','#2C2178','#3EC8FF','#2C2178','#8B7BFF','#2C2178'][i]}"/>`;}).join('')}</g><circle cx="20" cy="20" r="5.2" fill="#FFB547" stroke="#FFE7A0" stroke-width="1.4"/><path d="M20 1.2l3.2 5.4h-6.4z" fill="#FFF3C4"/></svg>`;}
function spinChip(){const w=state.wheel;if(!w||!w.enabled)return '';const k=Number(w.tickets||0);
 return `<a class="spin-chip${k?' has':''}${w.jackpot_live?' jp':''}" href="#wheel" data-route="wheel" aria-label="${esc(t('spin_wheel'))} · ${k} ${esc(t('tickets'))}"><span class="spin-mini">${miniWheel()}</span><span class="spin-tt"><b>${t('spin')}</b><small>${art('ticket',15)}<span>×${n(k)}</span></small></span>${k?'<i class="spin-dot" aria-hidden="true"></i>':''}</a>`;}
function goalsCard(){const m=state.missions||{},done=Math.min(4,Number(m.daily_tasks?.done_count??goalsDone())),claimed=!!Number(m.daily?.mission_claimed);return `<a class="goal-card${claimed?' done':''}" href="#missions" data-route="missions" aria-label="${t('daily_goals')}: ${t('done_of',{a:done,b:4})}"><span class="goal-ring" style="--p:${claimed?100:done*25}" aria-hidden="true">${claimed?glyph('check'):art('accuracy',22)}</span><span class="gtxt"><b>${t('daily_goals')}</b><small>${claimed?t('goals_complete'):t('done_of',{a:done,b:4})}</small></span><span class="segs" aria-hidden="true">${[0,1,2,3].map(i=>`<i class="${i<done?'on':''}"></i>`).join('')}</span><span class="gview">${t('view')}${glyph('chevron')}</span></a>`;}
function filterBar(filter){return `<div class="pills" role="tablist" aria-label="${t('games')}">${FILTERS.map(f=>`<button role="tab" aria-selected="${f===filter}" data-filter="${f}">${t(f.toLowerCase())}</button>`).join('')}</div>`;}
const cardsHtml=keys=>keys.map((k,i)=>gameCard(k).replace('<article ',`<article style="--i:${i}" `)).join('')||`<p class="cat-note">${t('no_games_filter')}</p>`;
/* Home (2026-10-22): a FIXED page — nothing scrolls vertically. Play today stays compact on top and the games are one
   swipeable carousel of big cards: the centred card is full size, its neighbours peek in at the sides (scaled down),
   each swipe snaps to exactly one game, the dots show where you are, and Search / All games open the full list. */
function carouselCard(key,i){const g=gameMeta(key),pz=prizeOf(key);const prize=pz.poolFunded?`<b class="gold">${art('gold',18)}${n(pz.totalGold,3)}</b>`:`<b class="na">${t('not_ready')}</b>`;
 return `<article class="hcard g-${key}${g.resting?' resting':''}" data-game="${key}" data-i="${i}"><a class="hc-art top" href="#game/${key}" data-route="game/${key}" aria-label="${esc(g.name)} · ${esc(g.mech)}"><span class="gc-bg" aria-hidden="true"></span>${cover(key)}<span class="gc-glint" aria-hidden="true"></span>${g.resting?`<span class="gc-rest">${art('maintenance',18)}${t('resting')}</span>`:''}</a><button class="gc-more" data-menu="${key}" aria-label="${t('more_options')}: ${esc(g.name)}">${glyph('more')}</button><div class="hc-body"><b class="hc-name">${esc(g.name)}</b><span class="hc-sub">${esc(g.mech)}</span><div class="hc-meta"><span class="hc-m"><small>${t('total_prizes')}</small>${prize}</span><span class="hc-m"><small>${t('round')}</small><b>${art('timer',15)}${esc(g.short)}</b></span></div><button class="btn btn-primary hc-play" data-open="${key}" aria-label="${t('open_game',{game:g.name})}">${g.resting?t('resting'):glyph('play')+t('play')}</button></div></article>`;}
function wireCarousel(start=0){const track=$('#hc-track');if(!track)return;const cards=[...track.querySelectorAll('.hcard')],dots=$$('[data-dot]'),steps=$$('[data-hc-step]');let raf=0,active=-1,geo=[],half=0,wheelAt=0;
 // Layout positions are cached (they never include the scale/lean transforms below), so a scroll frame reads only
 // scrollLeft: --d is the distance from the centre in card widths (0..1) and --s the same distance with its side.
 const measure=()=>{half=track.clientWidth/2;geo=cards.map(c=>({mid:c.offsetLeft+c.offsetWidth/2,w:Math.max(1,c.offsetWidth)}));};
 const center=(i,smooth=true)=>{const c=cards[i];if(!c)return;track.scrollTo({left:c.offsetLeft-(track.clientWidth-c.offsetWidth)/2,behavior:smooth&&!document.documentElement.classList.contains('reduce-motion')?'smooth':'auto'});};
 const paint=()=>{raf=0;const mid=track.scrollLeft+half;let best=0,bd=Infinity;
  for(let i=0;i<cards.length;i++){const d=(geo[i].mid-mid)/geo[i].w,a=Math.min(1,Math.abs(d));cards[i].style.setProperty('--d',a.toFixed(3));cards[i].style.setProperty('--s',Math.max(-1,Math.min(1,d)).toFixed(3));if(Math.abs(d)<bd){bd=Math.abs(d);best=i;}}
  if(best!==active){active=best;cards.forEach((c,i)=>c.classList.toggle('is-active',i===best));dots.forEach((d,i)=>d.setAttribute('aria-selected',String(i===best)));setPref('home-card2',String(best));}
  const max=track.scrollWidth-track.clientWidth;steps.forEach(b=>b.disabled=Number(b.dataset.hcStep)<0?track.scrollLeft<=4:track.scrollLeft>=max-4);};
 track.addEventListener('scroll',()=>{if(!raf)raf=requestAnimationFrame(paint);},{passive:true});
 // A card cut off at the edge is brought to the centre by a tap; a card fully in view (the centred one, or every
 // card on a wide screen) opens its game.
 cards.forEach((c,i)=>c.addEventListener('click',e=>{if(i===active)return;const r=c.getBoundingClientRect(),b=track.getBoundingClientRect();if(r.left<b.left-1||r.right>b.right+1){e.preventDefault();e.stopPropagation();audio.play('tap');center(i);}},true));
 dots.forEach(d=>d.onclick=()=>center(Number(d.dataset.dot)));
 /* Desktop (2026-10-23): ‹ › page through the row and the mouse wheel moves it one game per notch — a mouse cannot
    swipe, and the row used to end in a half-faded card with no way across but the dots. */
 const smooth=()=>document.documentElement.classList.contains('reduce-motion')?'auto':'smooth',cardStep=()=>(cards[0]?.offsetWidth||280)+parseFloat(getComputedStyle(track).columnGap||'12');
 steps.forEach(b=>b.onclick=()=>track.scrollBy({left:Number(b.dataset.hcStep)*Math.max(cardStep(),Math.floor(track.clientWidth/cardStep())*cardStep()),behavior:smooth()}));
 track.addEventListener('wheel',e=>{if(!deskMQ.matches||Math.abs(e.deltaY)<=Math.abs(e.deltaX))return;e.preventDefault();const now=Date.now();if(now-wheelAt<240)return;wheelAt=now;track.scrollBy({left:Math.sign(e.deltaY)*cardStep(),behavior:smooth()});},{passive:false});
 track.addEventListener('keydown',e=>{if(e.key!=='ArrowRight'&&e.key!=='ArrowLeft')return;e.preventDefault();center(Math.max(0,Math.min(cards.length-1,active+(e.key==='ArrowRight'?1:-1))));});
 const onResize=()=>{if(!track.isConnected)return window.removeEventListener('resize',onResize);measure();center(Math.max(0,active),false);paint();};window.addEventListener('resize',onResize);
 requestAnimationFrame(()=>{measure();center(Math.max(0,Math.min(cards.length-1,start)),false);paint();});}
/* The home never scrolls, so where the screen is short (or Telegram's fullscreen bars take the top) it compacts step
   by step until the centred card's artwork has room: fit-1 drops the drawn "Play today" heading, fit-2 tightens the
   tiles and cards, fit-3 uses smaller icons with readable labels, and fit-4 (landscape, tiny screens) lets the page scroll. */
const HOME_FIT=[150,128,108,84];
function fitHome(){const shell=$('.shell.is-home'),art=shell?.querySelector('.hc-art');if(!art)return;
 shell.classList.remove('fit-1','fit-2','fit-3','fit-4');
 for(let i=0;i<HOME_FIT.length&&art.offsetHeight<HOME_FIT[i];i++)shell.classList.add('fit-'+(i+1));}
// Re-fit when the room changes: a resize, or Telegram's safe areas (they change the shell's padding, not the window).
function watchHomeFit(){const shell=$('.shell.is-home');if(!shell||typeof ResizeObserver!=='function')return;let raf=0,key='';
 const ro=new ResizeObserver(()=>{if(!shell.isConnected)return ro.disconnect();const cs=getComputedStyle(shell),k=innerHeight+'|'+innerWidth+'|'+cs.paddingTop+'|'+cs.paddingBottom;
  if(k===key)return;key=k;cancelAnimationFrame(raf);raf=requestAnimationFrame(()=>{if(shell.isConnected)fitHome();});});
 ro.observe(shell);}
/** Room Ranking card (2026-10-30): the first card of the home carousel — the room open now with its top prize and the
 *  reward icons, who joined, and JOIN ROOM instead of Play. Level 10+ (the rooms page explains the rest). */
// 2026-11-13: the crest follows the needed level's tier (ProgressionService::roman — I for 0–9, II for 10–19 …);
// the owner asked for the crest alone, without a number on it.
function roomUnlockLabel(need){const lv=Math.max(1,Number(need)||1),tier=Math.min(6,Math.floor(lv/10)+1);return `<span class="hr-unlock"><span>${esc(t('hr_get'))}</span><img class="hr-unlock-crest" src="images/icons/level${tier}.ico" width="24" height="24" alt="${esc(t('level_n',{n:lv}))}" decoding="async"><span>${esc(t('hr_to_unlock'))}</span></span>`;}
function roomCard(){const r=state.rooms;if(!r?.enabled)return '';
 const need=Math.max(1,Number(r.min_level||10)),open=Number(state.profile?.level||1)>=need,artTag=open?'a':'div';
 const left=Math.max(0,Date.parse(r.ends_at)-Date.now()),minutes=Math.ceil(left/60000),h=Math.floor(minutes/60),m=minutes%60;
 return `<article class="hcard hcard-room${r.joined?' joined':''}${open?'':' level-locked'}" data-room>
  <${artTag} class="hc-art top hr-art"${open?' href="#rooms" data-route="rooms"':''} aria-label="${esc(t('room_ranking'))} · ${esc(t(open?'hr_room':'hr_unlock',{n:open?r.no:need}))}">
   <span class="hr-bg" aria-hidden="true"><i class="hr-grid"></i><i class="hr-glow"></i></span>
   <span class="hr-live">${open?'<i></i>LIVE · '+esc(t('hr_room',{n:r.no})):roomUnlockLabel(need)}</span>
   <span class="hr-lv">${levelFx(levelTier(need),18,{still:true})}${esc(t('hr_level',{n:need}))}</span>
   <span class="hr-emblem">${art('room',96)}${open?`<b>${r.no}</b>`:''}</span>
   <span class="hr-pods" aria-hidden="true"><i class="p2">${art('blue',20)}</i><i class="p1">${art('trophy',28)}</i><i class="p3">${art('iron',20)}</i></span>
  </${artTag}>
  <div class="hc-body"><b class="hc-name">${esc(t('room_ranking'))}</b><span class="hc-sub">${esc(t('hr_sub',{n:n(r.players||0)}))}</span>
   <div class="hc-meta"><span class="hc-m"><small>${t('hr_first')}</small><b class="hr-prize" aria-label="${esc(t('hr_first'))} ${n(15000)} ${esc(t('blue'))}">${art('blue',24,'',true)}<span class="hr-prize-value">${n(15000)}</span></b></span><span class="hc-m"><small>${t(open?'hr_ends':'hr_schedule')}</small><b class="hr-time">${art('timer',15)}${open?`${h}h ${String(m).padStart(2,'0')}m`:esc(t('hr_every',{n:r.hours||3}))}</b></span></div>
   <button class="btn btn-primary hc-play hr-join" type="button" ${open?'data-route="rooms"':'disabled aria-disabled="true"'}>${open?art('key',18)+(r.joined?t('hr_collect'):r.played?t('hr_view'):t('hr_join')):roomUnlockLabel(need)}</button></div></article>`;}
/** Obsidian Mining card (2026-11-12): right after Room Ranking. Every level can open it (Explore); mining itself needs
 *  level 10. "UP TO [obsidian] 10,000" is the owner's headline (Dashboard → PaldEarn → Mining: card headline). */
function miningCard(){const m=state.mining;if(!m?.enabled)return '';
 const need=Math.max(1,Number(m.min_level||10)),open=!!m.level_ok,run=!!m.running,boost=run&&Number(m.boost_ends_ms)>Number(m.now_ms),up=Number(m.up_to??10000);
 const base=artSrc('obsedian'),hot=artSrc('obsedian-boosted'),until=run?new Date(Number(m.ends_ms)).toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'}):'';
 const chip=run?`<i></i>${esc(t(boost?'hm_boost':'hm_live'))}`:open?`<i></i>${esc(t('hm_ready'))}`:roomUnlockLabel(need);
 return `<article class="hcard hcard-mine${run?' running':''}${boost?' boosted':''}${open?'':' level-locked'}" data-mine>
  <a class="hc-art top hm-art" href="#mining" data-route="mining" aria-label="${esc(t('om_card'))}">
   <span class="hm-bg" aria-hidden="true"></span><i class="hm-orbit" aria-hidden="true"><b></b></i><i class="hm-orbit b" aria-hidden="true"><b></b></i>
   <span class="hr-live hm-live">${chip}</span>
   <span class="hr-lv">${levelFx(levelTier(need),18,{still:true})}${esc(t('hr_level',{n:need}))}</span>
   <span class="hm-gem" aria-hidden="true"${base?` style="--hm-m:url('${new URL(base,document.baseURI).href}')"`:''}>${base?`<img src="${esc(base)}" alt="" decoding="async" draggable="false">`:art('blue',96)}${hot?`<img class="b" src="${esc(hot)}" alt="" decoding="async" draggable="false">`:''}${base?'<i></i>':''}</span>
  </a>
  <div class="hc-body"><b class="hc-name">${esc(t('om_card'))}</b><span class="hc-sub">${esc(open?t('om_card_sub'):t('om_card_level',{n:need}))}</span>
   <div class="hc-meta"><span class="hc-m"><small>${t('hm_up_to')}</small><b class="hm-up" aria-label="${esc(t('hm_up_to'))} ${n(up)} Obsidian">${art('obsedian',24)}<span class="hm-up-v">${n(up)}</span></b></span><span class="hc-m"><small>${t(run?'hm_until':'hm_session')}</small><b class="hm-time">${art('timer',15)}${esc(run?until:t('hm_5min'))}</b></span></div>
   <button class="btn btn-primary hc-play hm-go" type="button" data-route="mining">${art('obsedian',20)}${esc(t(run?'hm_view':open?'hm_mine':'om_card_explore'))}</button></div></article>`;}
function homeShortcuts(){return SHORTCUTS.map(([route,asset,label])=>{
 const global=route==='rankings',total=global?n(prizeOf('global').totalGold,3):'';
 const icon=global?`<span class="tile-ic home-global-trophy" aria-hidden="true"><i class="hg-halo"></i>${art('trophy',42)}<i class="hg-spark s1"></i><i class="hg-spark s2"></i><i class="hg-spark s3"></i></span>`:`<span class="tile-ic" aria-hidden="true">${art(asset,42)}</span>`;
 return `<a class="tile${global?' tile-global':''}" href="#${route}" data-route="${route}"${global?` aria-label="${esc(t(label))} · ${esc(t('total_prizes'))}: ${total}"`:''}>${icon}<span class="tile-label"><span class="tile-name">${esc(t(label))}</span>${global?`<b class="home-global-prize" data-global-prize>${art('gold',14)}<span>${total}</span></b>`:''}</span></a>`;
 }).join('');}
function home(){const keys=orderedGames('all'),start=Number(getPref('home-card2','0'))||0,note=homeNotice(),room=state.rooms?.enabled?1:0,mine=state.mining?.enabled?1:0;
 frame(`${header()}<section class="h-sec h-today" aria-labelledby="h-today"><h2 class="h-title" id="h-today">${t('play_today')}</h2><div class="h-row">${goalsCard()}${spinChip()}</div><nav class="tiles" aria-label="${t('quick_links')}">${homeShortcuts()}</nav></section><section class="h-sec h-play" aria-labelledby="h-games"><div class="h-head"><h2 class="h-title" id="h-games">${t('games')}</h2><span class="hc-navs"><button type="button" class="hc-nav" data-hc-step="-1" aria-label="${t('hc_prev')}">${glyph('back')}</button><button type="button" class="hc-nav" data-hc-step="1" aria-label="${t('hc_next')}">${glyph('chevron')}</button></span><a class="hc-search" href="#games" data-route="games" aria-label="${t('find_game')}">${glyph('search')}</a><a class="hc-all" href="#games" data-route="games">${t('all_games')}${glyph('chevron')}</a></div><div class="hc" id="home-carousel" role="region" aria-roledescription="carousel" aria-label="${t('games')}"><div class="hc-track" id="hc-track" tabindex="0">${roomCard()}${miningCard()}${keys.map((k,i)=>carouselCard(k,i+room+mine)).join('')}</div></div><div class="hc-dots" role="tablist" aria-label="${t('games')}">${room?`<button role="tab" data-dot="0" class="dot-room" aria-label="${esc(t('room_ranking'))}" aria-selected="false"></button>`:''}${mine?`<button role="tab" data-dot="${room}" class="dot-mine" aria-label="${esc(t('om_card'))}" aria-selected="false"></button>`:''}${keys.map((k,i)=>`<button role="tab" data-dot="${i+room+mine}" aria-label="${esc(gameMeta(k).name)}" aria-selected="false"></button>`).join('')}</div></section>${note?`<div class="context-note">${note}</div>`:''}`,{active:'home',home:true});
 document.body.classList.toggle('has-rfab',!!state.raffle);wireHome();fitHome();watchHomeFit();wireCarousel(start);mountRaffleFab();setTimeout(()=>{if((!location.hash||location.hash==='#home')&&!dialog.open)checkinPopup();},1500);}
function catalog(){const filter=getPref('cat','all');const CAT={all:null,quick:['trace-trail','hue-hunt'],think:['pop-quiz','pair-peek','slide-path'],timing:['piano-rush','stack-snap','orbit-tap']};const keys=orderedGames().filter(k=>!CAT[filter]||CAT[filter].includes(k));page({title:t('all_games'),active:'home',body:`<label class="cat-search">${glyph('search')}<input id="catalog-search" type="search" placeholder="${t('find_game')}" aria-label="${t('find_game')}"></label><div class="cat-filter" role="tablist" aria-label="${t('games')}">${['all','quick','think','timing'].map(f=>`<button role="tab" aria-selected="${f===filter}" data-cat="${f}">${t('cat_'+f)}</button>`).join('')}</div><p class="cat-note">${t('prize_note')}</p><div class="cat-list">${keys.map(k=>gameCard(k,true)).join('')}</div>`});wireHome(true);$('#catalog-search').oninput=e=>{const q=e.target.value.trim().toLowerCase();$$('.cat-list [data-game]').forEach(c=>{c.hidden=!!q&&!gameMeta(c.dataset.game).name.toLowerCase().includes(q);});};}
function bindCards(scope=document){scope.querySelectorAll('[data-game] .top').forEach(a=>longPress(a,()=>gameMenu(a.closest('[data-game]').dataset.game)));scope.querySelectorAll('[data-open]').forEach(b=>b.onclick=()=>{setPref('home-y',String(root.scrollTop));go('game/'+b.dataset.open);});scope.querySelectorAll('[data-menu]').forEach(b=>b.onclick=e=>{e.preventDefault();gameMenu(b.dataset.menu);});}
function wireHome(isCatalog=false){$$('[data-cat]').forEach(b=>b.onclick=()=>{setPref('cat',b.dataset.cat);catalog();});
 $$('[data-filter]').forEach(b=>b.onclick=()=>{const f=b.dataset.filter;if(b.getAttribute('aria-selected')==='true')return;setPref('filter',f);audio.play('tap');$$('[data-filter]').forEach(x=>x.setAttribute('aria-selected',String(x===b)));const box=$('#home-games');box.classList.remove('swap');box.innerHTML=cardsHtml(orderedGames(f));void box.offsetWidth;box.classList.add('swap');wire(box);bindCards(box);});
 bindCards(document);const tb=$('#topbar');if(tb){const on=()=>tb.classList.toggle('scrolled',root.scrollTop>4);on();root.onscroll=on;}}
async function gameMenu(key){const g=gameMeta(key);const pins=state.ui_preferences?.pins||[];const pinned=pins.includes(key);contextMenu({head:`<div class="ctx-head"><span class="thumb st-${key}">${cover(key)}</span><span><b>${esc(g.name)}</b><small>${esc(g.mech)}</small></span></div>`,items:[{label:t('how_to_play'),glyph:'gamepad',run:async()=>(await view('play')).howTo(key)},{label:t('view_rankings'),glyph:'chart',run:()=>go('rankings/'+key)},{label:pinned?t('unpin'):t('pin_top'),glyph:'pin',run:async()=>{const next=pinned?pins.filter(k=>k!==key):[key,...pins.filter(k=>k!==key)].slice(0,8);try{await api('ui.preferences',{pins:next});state.ui_preferences.pins=next;navigate();}catch(e){toast(e.message);}}}]});}

// ---------- daily check-in popup (once a day while today's check-in is unclaimed) ----------
const manilaDay=()=>new Date(Date.now()+8*3600000).toISOString().slice(0,10);
function checkinPopup(force=false){const m=state.missions||{};if(m.checked_in)return;if(window.WaizTour?.running){const w=setInterval(()=>{if(window.WaizTour?.running)return;clearInterval(w);setTimeout(()=>{if(!dialog.open&&/^#?(home)?$/.test(location.hash))checkinPopup(force);},900);},500);return;}if(dialog.open){dialog.addEventListener('close',()=>setTimeout(()=>{if(!dialog.open&&/^#?(home)?$/.test(location.hash))checkinPopup(force);},700),{once:true});return;}const key='pald-ci-pop:'+manilaDay();if(!force){try{if(localStorage.getItem(key))return;localStorage.setItem(key,'1');}catch{}}
 const rewards=m.rewards||[100,150,200,250,300,400,10],cur=Number(m.checkin_day)||1;
 openSheet({title:t('ci_pop_title'),cls:'ci-pop',body:`<div class="cip"><div class="cip-hero">${art('checkin',58)}<div><b>${t('ci_pop_day',{n:cur})}</b><small>${t('ci_pop_sub')}</small></div></div><div class="ci-tray">${rewards.map((v,i)=>{const day=i+1;return `<div class="ci-day${day<cur?' claimed':''}${day===cur?' today':''}${day>cur?' next':''}${day===7?' gold7':''}">${t('ci_d',{n:day})}${art(day===7?'checkin-7':'points',day===7?24:20)}<b>${n(v)}</b></div>`;}).join('')}</div><p class="ci-rule">${glyph('info')}<span>${t('ci_rule')}</span></p></div>`,foot:`<button class="btn btn-primary btn-lg btn-block" id="cip-claim">${t('ci_claim',{n:cur})} · ${art(cur===7?'gold':'points',18)}${n(rewards[cur-1]??0)}</button><button class="btn btn-quiet btn-block" data-x="close">${t('later')}</button>`});
 $('#cip-claim').onclick=e=>pending(e.currentTarget,async()=>{await api('mission.claim',{kind:'checkin'});await refresh();closeSheet();audio.play('reward');toast(t('ci_added',{n:n(rewards[cur-1]??0)}),{art:cur===7?'gold':'points',silent:true});if(!location.hash||location.hash==='#home')home();});}
// ---------- Suggest a Game ----------
function suggestSheet(){openSheet({title:t('suggest_title'),body:`<form class="sx-form" id="sg-form"><div class="sg-hero">${art('hint',48)}<p>${t('suggest_sub')}</p></div><label>${t('suggest_name')}<input class="field" name="title" minlength="3" maxlength="80" required placeholder="${t('suggest_name_ph')}"></label><label>${t('suggest_idea')}<textarea class="field" name="idea" minlength="10" maxlength="1000" required placeholder="${t('suggest_idea_ph')}"></textarea></label></form>`,foot:`<button class="btn btn-primary btn-md btn-block" id="sg-send">${glyph('send')}${t('suggest_send')}</button>`});$('#sg-send').onclick=e=>{const f=$('#sg-form');if(!f.reportValidity())return;pending(e.currentTarget,async()=>{await api('suggest',Object.fromEntries(new FormData(f)));closeSheet();audio.play('coin');toast(t('suggest_thanks'),{silent:true});});};}

// ---------- Explore (profile) sheet ----------
function explore(){const p=state.profile,b=state.balances,m=state.missions||{},tier=levelTier(p.level),done=Math.min(4,Number(m.daily_tasks?.done_count??goalsDone()));
 const row=(route,ico,label,value='',extra='')=>`<button class="ex-row" data-route="${route}" data-section><span class="ex-ic">${ico}</span><span>${esc(label)}</span><span class="ex-v">${extra}${value?esc(value):''}</span>${glyph('chevron','chev')}</button>`;
 openSheet({title:t('explore'),cls:'explore',body:`<div class="ex-head">${profilePortrait(p,78)}<h3>${esc(p.name)}</h3><p>${t('level_n',{n:p.level})} · ${esc(p.roman)} · ${esc(p.league)}</p><div class="ex-bal"><button class="capsule" data-do="points" aria-label="${t('points_balance',{n:n(b.points)})}"><span class="cap-ic">${art('points',24)}</span><span class="v">${compact(b.points)}</span><span class="cap-plus" aria-hidden="true">${glyph('plus')}</span></button><button class="capsule" data-do="gold" aria-label="${t('gold_balance',{n:n(goldOf(b.gold),3)})}"><span class="cap-ic">${art('gold',24)}</span><span class="v">${compact(goldOf(b.gold))}</span><span class="cap-plus" aria-hidden="true">${glyph('plus')}</span></button></div></div>
 <h3 class="ex-title">${t('explore')}</h3>
 <div class="ex-list">${row('missions',art('daily-goals',28),t('daily_goals'),t('done_of',{a:done,b:4}))}${row('checkin',art('checkin',28),t('check_in'),m.checked_in?t('checked_today'):t('day_n',{n:m.checkin_day||1}))}<i class="ex-sep"></i>${row('levels',levelFx(tier,28,{still:true}),t('levels'),`${t('level_n',{n:p.level})} · ${p.roman}`)}${row('league',art('league:'+p.league,28),t('league'),p.league)}${row('rankings',art('trophy',28),t('rankings'))}${row('rooms',art('room',28),t('key_rooms'))}${row('teams',art('piggy',28),t('team_rank'))}${state.wheel?.enabled?row('wheel',art('ticket',28),t('spin_wheel'),'',Number(state.wheel.tickets)?`<span class="tag gold">×${n(state.wheel.tickets)}</span>`:''):''}${state.mining?.enabled?row('mining',art('obsedian',28),t('om_card'),state.mining.running?t('hm_live'):''):''}${state.raffle?row('raffle',art('raffle',28),t('rf_fab_title'),raffleWhen(state.raffle)):''}<i class="ex-sep"></i>${row('invite',art('invite',28),t('invite_friends'),'',`<span class="tag">${t('optional')}</span>`)}${row('friends',art('chat',28),t('friends_chat'))}${row('team',art('piggy',28),t('piggy_boink'))}<i class="ex-sep"></i>${row('lounge',art('lounge',28),t('watch_lounge'),t('earn_more'))}${row('wallet',art('wallet',28),t('wallet'))}${row('redeem',art('blue',28),t('redeem'))}${row('shop',art('shop',28),t('shopoints'))}${row('history',art('history',28),t('history'))}${row('notifications',art('bell',28),t('notifications'),state.unread?String(state.unread):'')}<i class="ex-sep"></i><button type="button" class="ex-row" data-waiz-social-open><span class="ex-ic">${glyph('users')}</span><span>${esc(t('social_apps'))}</span>${glyph('chevron','chev')}</button>${row('apps',toneTile('apps'),t('other_apps'),t('more_games'))}<button class="ex-row" data-do="suggest"><span class="ex-ic">${art('hint',28)}</span><span>${t('suggest_title')}</span><span class="ex-v"><span class="tag action">${t('new_tag')}</span></span>${glyph('chevron','chev')}</button>${row('settings',toneTile('settings'),t('settings'))}${row('help',art('help',28),t('help'))}${P.demo?`<i class="ex-sep"></i><button class="ex-row" data-do="demo-tools"><span class="ex-ic">${toneTile('welcome')}</span><span>${t('demo_tools')}</span><span class="ex-v"><span class="tag gold">${t('local_only')}</span></span>${glyph('chevron','chev')}</button>`:''}</div>`});}

/** Local Demo Center tools (shown only in ?demo=1 on a local database; the server refuses them anywhere else). */
/** Demo tools › End the ranking (local demo only, 2026-11-14): the ranking-reward moment for a recording — place, board
 *  and the Gold now in the balance (paid by DemoService::rankEnd through the ledger). */
function demoRankPopup(p){const gold=Number(p.gold_milli||0)/1000;
 openSheet({title:'',cls:'welcome-pop demo-rank-pop',body:`<div class="wg"><span class="wg-art">${art('trophy',148)}</span><b class="wg-t">${esc(t('rk_end_title'))}</b><p style="margin:2px 0 8px">${esc(t('rk_end_place',{n:p.rank,board:p.board_name}))}</p><span class="wg-amt">${art('gold',28)}<b>+${n(gold,gold%1?3:0)}</b></span><p>${esc(t('rk_end_added'))}</p></div>`,foot:`<button class="btn btn-primary btn-lg btn-block" data-x="close">${t('rk_end_ok')}</button>`});
 try{audio.play('reward');}catch{}}
function demoTools(){const tools=[['wheel','ticket','demo_wheel','demo_wheel_sub'],['fund','gold','demo_fund','demo_fund_sub'],['balances','points','demo_balances','demo_balances_sub'],['energy','energy','demo_energy','demo_energy_sub'],['day','checkin','demo_day','demo_day_sub'],['maintenance','maintenance','demo_maint','demo_maint_sub']];
 openSheet({title:t('demo_tools'),body:`<p class="sx-note left" style="margin-bottom:10px">${t('demo_tools_sub')}</p><section class="sx-tray flush">${tools.map(([op,a,l,s])=>`<button class="sx-row" data-demo="${op}">${art(a,26)}<span class="tt"><b>${t(l)}</b><small>${t(s)}</small></span>${glyph('chevron','chev')}</button>`).join('')}</section><div class="sx-h" style="margin:14px 2px 8px"><h2>${t('demo_rec')}</h2></div><section class="sx-tray flush">${[['goals_daily','daily-goals','demo_goals_d','demo_goals_d_sub'],['goals_weekly','checkin','demo_goals_w','demo_goals_w_sub'],['goals_reset','checkin','demo_goals_reset','demo_goals_reset_sub'],['rank_fill','rankings','demo_rank_fill','demo_rank_fill_sub'],['rank_end','trophy','demo_rank_end','demo_rank_end_sub'],['rank_clear','rankings','demo_rank_clear','demo_rank_clear_sub']].map(([op,a,l,s])=>`<button class="sx-row" data-demo="${op}">${art(a,26)}<span class="tt"><b>${t(l)}</b><small>${t(s)}</small></span>${glyph('chevron','chev')}</button>`).join('')}<label class="sx-row demo-board"><span class="tt"><b>${t('demo_board')}</b></span><select class="field" id="demo-board"><option value="global">${t('global_ranking')}</option>${Object.entries(state.games||{}).filter(([,g])=>!g.resting).map(([k,g])=>`<option value="${esc(k)}">${esc(g.name||k)}</option>`).join('')}</select></label></section><div class="sx-h" style="margin:14px 2px 8px"><h2>${t('demo_raffle')}</h2></div><div class="demo-raffle">${[['enable','demo_rf_enable'],['ready','demo_rf_ready'],['live','demo_rf_live'],['reset','demo_rf_reset'],['close','demo_rf_close']].map(([s,l])=>`<button class="btn btn-soft btn-sm" data-demo="raffle" data-step="${s}">${t(l)}</button>`).join('')}${state.raffle?`<button class="btn btn-primary btn-sm" data-route="raffle">${t('demo_rf_page')}</button>`:''}</div><div class="sx-h" style="margin:14px 2px 8px"><h2>${t('demo_level')}</h2></div><div class="demo-levels">${[1,10,20,30,40,50].map(l=>`<button class="demo-lv${state.profile.level===l?' on':''}" data-demo="level" data-level="${l}" aria-label="${t('level_n',{n:l})}">${levelFx(levelTier(l),40)}<small>${l}</small></button>`).join('')}</div><div class="demo-level-picker"><label for="demo-level-select">${t('demo_level')}</label><select class="field" id="demo-level-select">${Array.from({length:50},(_,i)=>i+1).map(l=>`<option value="${l}" ${Number(state.profile.level)===l?'selected':''}>${t('level_n',{n:l})}</option>`).join('')}</select><button class="btn btn-primary btn-sm" data-demo="level" data-level-select="demo-level-select">${t('confirm')}</button></div>`});
 $$('#sheet-body [data-demo]').forEach(b=>b.onclick=e=>pending(e.currentTarget,async()=>{const op=b.dataset.demo,lv=Number(b.dataset.levelSelect?$('#'+b.dataset.levelSelect).value:b.dataset.level||0);const r=await api('demo.tool',{op,level:lv,step:b.dataset.step||'',board:$('#demo-board')?.value||'global'});await refresh();closeSheet();navigate();if(r.popup?.kind==='rank'){setTimeout(()=>demoRankPopup(r.popup),260);return;}toast(r.message,{art:op==='level'?'level:'+levelTier(lv):op==='energy'?'energy':op.startsWith('rank')?'trophy':'points'});if(op==='level')setTimeout(()=>{const el=$('.hdr .portrait-frame');if(el)revealBadge(el);audio.play('promotion','',levelTier(lv));},450);}));}

// ---------- energy ----------
function energyPage(){page({title:t('energy'),help:energyHelp,body:`<div id="energy-page"></div>`});paintEnergy();refreshEnergy().then(paintEnergy);}
function paintEnergy(){const el=$('#energy-page');if(!el)return;const e=energy();const left=Math.max(0,Number(e.next_in||0)-(Date.now()-energyFetched)/1000);const used=+e.ads_used||0,max=+e.ad_grants||10;const full=e.energy>=e.cap,limit=used>=max;const cooldown=Math.max(0,Number(e.cooldown_in||0)-(Date.now()-energyFetched)/1000);const reason=e.owed?t('refill_saved'):full?t('energy_full'):e.pending_ads?t('energy_ad_checking'):limit?t('energy_limit'):Number(e.attempts_used)>=(+e.attempts_cap||15)?t('energy_attempts_used'):cooldown>0?t('energy_next_ad',{t:fmtTime(cooldown)}):!state.ads_ready?t('no_ad'):'';
 const segs=Array.from({length:e.cap},(_,i)=>`<i class="${i<e.energy?'on':''}" style="--a:${(i*360/e.cap).toFixed(2)}deg"></i>`).join('');
 const html=`<div class="en-hero${full?' full':''}"><div class="en-orb"><span class="en-segs" aria-hidden="true">${segs}</span><span class="en-core">${art('energy',56)}</span></div><div class="en-big" aria-label="${e.energy} / ${e.cap}"><b>${e.energy}</b>/${e.cap}</div><div class="en-sub">${full?t('full'):t('plus_one_in',{t:fmtTime(left)})}</div></div>
 <p class="hint-glow">${glyph('sparkle','xs')}<span>${esc(hint('hint_ads'))}</span></p>
 <section class="sx-tray flush"><button class="sx-row" id="energy-ads">${art('ad',30)}<span class="tt"><b>${t('energy_ads_used',{a:used,b:max})}</b><small>${t('energy_ads_sub')}</small></span>${glyph('chevron','chev')}</button></section>
 ${e.owed?`<button class="btn btn-primary btn-md btn-block" id="energy-claim">${glyph('bolt','bolt')}${t('claim_refill')}</button>`:`<button class="btn btn-soft btn-md btn-block" id="energy-ad" ${reason?'disabled':''}>${glyph('video')}${t('watch_energy_ad')}</button>`}
 ${reason?`<p class="en-reason">${esc(reason)}${limit&&!full?`<small>${t('energy_limit_sub')}</small>`:''}</p>`:''}
 <div class="en-div"></div><a class="btn btn-primary btn-md btn-block" href="#games" data-route="games">${t('practice_free')}${glyph('chevron')}</a><p class="en-note">${t('practice_no_rewards')}</p>`;
 const sig=[e.energy,e.cap,e.owed,used,max,full,limit,reason].join('|');const sub=el.querySelector('.en-sub');if(el.dataset.sig===sig){if(sub)sub.textContent=full?t('full'):t('plus_one_in',{t:fmtTime(left)});return;}{el.dataset.sig=sig;el.innerHTML=html;wire(el);$('#energy-ads').onclick=energyHelp;const ad=$('#energy-ad');if(ad)ad.onclick=e2=>pending(e2.currentTarget,watchEnergyAd);const cl=$('#energy-claim');if(cl)cl.onclick=e2=>pending(e2.currentTarget,async()=>{state.arcade.energy=await api('energy.claim');energyFetched=Date.now();audio.play('chest');toast(t('energy_added'),{art:'energy'});paintEnergy();});}}
function energyHelp(){const r=state.arcade?.rules||{};const en=r.energy||{},ad=r.ads||{};helpSheet({title:t('energy'),steps:[{vis:'pop:energy:−1',t:'A game uses 1 energy.',d:'Practice is free, with no rewards.'},{vis:'energy',t:`You get 1 back every ${Math.round((en.refill_seconds||1800)/60)} minutes, up to ${en.cap||15}.`,d:'Energy refills while you are away. It does not reset at midnight.'},{vis:'adrank:x:+1',t:`Watch an ad for 1 more, up to ${en.ad_grants||10} energy ads a day.`,d:`The energy is added after the ad is confirmed. Energy ads are ${Math.round((ad.energy_cooldown_seconds||180)/60)} minutes apart.`}],rules:[{t:'Shared ad limits',html:`<ul><li>All ad offers share ${ad.attempts||15} attempts per day.</li><li>Each repeatable ad button has its own 90-second timer. Other ad buttons remain available.</li><li>If no ad is ready, nothing is used.</li></ul>`},{t:'Resets and refunds',html:`<ul><li>Energy ad counts reset at 00:00 ${esc(state.timezone||'Asia/Manila')}.</li><li>If a game fails to load before you play, its energy comes back once.</li><li>Quitting or losing after you start does not refund energy.</li><li>If an ad confirms while you are full, the refill is saved for later.</li></ul>`}]});}
async function watchEnergyAd(){const offer=await api('arcade.ad',{placement:'energy',game:lastGame&&Date.now()-lastGame.at<15*60000?lastGame.key:''});const r=await runAd(offer,'energy');if(r.error&&!r.delivered){toast(t('ad_not_confirmed'));return;}toast(t('checking_reward'));const s=await waitAd(offer.ymid);await refreshEnergy();paintEnergy();if(s?.status==='credited'){haptic('ok');adToast(s,t('energy_added'));}else toast(t('ad_not_confirmed'));}

// ---------- ads (shared runner; reward authority is the server postback) ----------
export async function runAd(offer,requestVar='app'){
 const revision=sheetRevision,reopen=dialog.open&&!dialog.classList.contains('closing');
 // Native modal dialogs sit in the top layer, ABOVE every SDK overlay regardless of z-index — the sheet and any
 // other open modal (the in-game chest offer) are hidden while the video plays and come back after it.
 if(dialog.open){clearTimeout(sheetCloseTimer);dialog.classList.remove('closing');dialog.close();}
 const others=[...document.querySelectorAll('dialog[open]')].filter(d=>d!==dialog);
 for(const d of others){d.dataset.adHidden='1';try{d.close();}catch{}}
 audio.setPaused(true);
 try{return await playRewardVideo(offer,{api,demo:!!P.demo,requestVar});}
 finally{audio.setPaused(false);if(reopen&&revision===sheetRevision&&!dialog.open)dialog.showModal();
  for(const d of others){delete d.dataset.adHidden;if(d.isConnected&&!d.open){try{d.showModal();}catch{}}}}
}
export async function waitAd(id,waits=[0,1200,2000,3000,5000,8000,12000,15000]){for(const w of waits){await new Promise(r=>setTimeout(r,w));try{const s=await requestApi('ad.status',{id});if(s.global_prize&&state)state.global_prize=s.global_prize;if(s.status==='credited'||s.status==='rejected'||s.status==='non_valued'||s.status==='failed'||s.status==='expired')return s;}catch{}}return null;}
/** One tap = two rewarded videos — Monetag, then AdsGram — that count as ONE ad (operator, 2026-10-30): Watch Lounge,
 *  the ranking pages, Spin Wheel, Pald Raffle and Key Rooms. request() asks the button's own endpoint for a video; the
 *  server keeps the open pair, so the second call returns the pair's second video (no cooldown in between). The reward
 *  is paid once, when both videos are confirmed. Game ads stay one video, alternating networks.
 *  Returns {ok, half, status, error} — half: the first video counted and the next tap plays the second one. */
export async function watchPair(request,{requestVar='app',quick=false}={}){
 let offer=await request(),last=null;
 for(let i=0;i<2&&offer;i++){
  // pair.last (2026-11-18): this video completes the pair — e.g. the server replaced a half whose confirmation never
  // came — so it is shown as the last video and nothing more plays on this tap.
  const seq=Number(offer.pair?.seq||1),of=Number(offer.pair?.of||1),end=!!offer.pair?.last;
  if(of>1)toast(t('pair_video',{a:end?of:seq,b:of,net:offer.provider==='adsgram'?'AdsGram':'Monetag'}),{art:'ad',silent:true});
  const r=await runAd(offer,requestVar);
  if(!r.delivered&&!r.pending)return {ok:false,half:end||seq>1,error:r.error||Error(t('ad_not_confirmed'))};
  last=offer;if(!offer.pair||seq>=of||end)break;
  try{offer=await request();}catch(e){return {ok:false,half:true,error:e};}
 }
 toast(t('checking_reward'));
 // quick: the page keeps checking by itself, so its button is free again within seconds instead of waiting up to a
 // minute for a network's confirmation (a tap never waits on the server either since 2026-11-18).
 let s=await waitAd(last.ymid,quick?[0,1200,2000,3000]:undefined);
 // The pair pays once both are confirmed. Monetag confirms from its own server, so the first video may need a moment more.
 if(s?.status==='credited'&&s.pair&&!s.pair.complete&&s.pair.first&&s.pair.first!==last.ymid){
  await waitAd(s.pair.first,quick?[0,1500,2500]:[0,1500,2500,4000,6000,9000]);s=await requestApi('ad.status',{id:last.ymid}).catch(()=>s)||s;}
 const credited=s?.status==='credited';
 return {ok:credited&&(!s.pair||s.pair.complete),half:credited&&!!s.pair&&!s.pair.complete,pending:!s||s.status==='pending',status:s};
}
const adButtonKey=key=>String(state?.profile?.id||'player')+':'+(key.startsWith('ranking:')?'ranking':key);
function bindAdButton(button,key,action,limits=null){
 const storageKey=adButtonKey(key);
 if(limits)adButtons.start(storageKey,Math.max(0,Number(limits.cooldown_until)*1000-Date.now())/1000);
 const paint=adButtons.bind(button,storageKey,limits);
 button.onclick=async()=>{
  if(button.disabled||adButtons.remaining(storageKey)>0)return;
  button.dataset.adBusy='1';paint();
  try{await action();}catch(error){const match=String(error.message||'').match(/This button is ready in (\d+) seconds/);if(match)adButtons.start(storageKey,Number(match[1]));if(limits&&String(error.message||'').includes('All 10 ranking videos')){limits.daily_remaining=0;limits.daily_used=10;}toast(error.message);}
  finally{delete button.dataset.adBusy;paint();}
 };
}
async function watchAd(chest_id,game='',button='lounge'){
 if(!chest_id){
  // Watch Lounge (and ranking callers): one tap = Monetag + AdsGram = one ad; the button's own timer starts after it.
  let cool=90;const p=await watchPair(async()=>{const o=await api('ad.attempt',{...(game?{game}:{}),button});cool=Number(o.button_cooldown_seconds??90);return o;},{requestVar:game?'ranking_'+game:button==='ranking:global'?'ranking_global':'lounge'});
  if(p.ok){adButtons.start(adButtonKey(button),cool);await refresh();adToast(p.status,'+25 '+t('points'));closeSheet();navigate();return;}
  toast(p.half?t('pair_half'):(p.error?.message||t('ad_not_confirmed')));return;
 }
 const offer=await api('ad.attempt',{...(chest_id?{chest_id}:{}),...(game?{game}:{}),button});
 if(!chest_id)adButtons.start(adButtonKey(button),Number(offer.button_cooldown_seconds??90));
 const r=await runAd(offer,chest_id?'chest':game?'ranking_'+game:button==='ranking:global'?'ranking_global':'lounge');
 if(!r.delivered&&r.error){if(!chest_id)adButtons.start(adButtonKey(button),0);toast(r.error.message||t('ad_not_confirmed'));return;}
 toast(t('checking_reward'));const result=await waitAd(offer.ymid);
 if(result?.status==='credited'){await refresh();adToast(result,'+25 '+t('points'));closeSheet();navigate();}else toast(t('ad_not_confirmed'));
}


// ---------- Pald Raffle: sticky home button (slides in from the left; × tucks it away behind a › tab) ----------
const TICKET_SVG='<svg viewBox="0 0 48 48" aria-hidden="true"><defs><linearGradient id="rfg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFE7A0"/><stop offset=".55" stop-color="#F7C54E"/><stop offset="1" stop-color="#E08A1E"/></linearGradient></defs><path fill="url(#rfg)" d="M6 14a4 4 0 0 1 4-4h28a4 4 0 0 1 4 4v5a5 5 0 0 0 0 10v5a4 4 0 0 1-4 4H10a4 4 0 0 1-4-4v-5a5 5 0 0 0 0-10z"/><path d="M18 12v24" stroke="#8A4B07" stroke-width="2" stroke-dasharray="3 3"/><path fill="#8A4B07" d="m30 17 1.9 3.9 4.3.6-3.1 3 .7 4.3-3.8-2-3.8 2 .7-4.3-3.1-3 4.3-.6z"/></svg>';
function raffleIsLive(r){if(!r||!['open','locked'].includes(r.status))return false;const now=Date.now()+raffleSkew;return now>=Date.parse(r.lobby_at)&&now<Date.parse(r.draw_at)+90000;}
/** The raffle's one-line status (home button and Explore). Open all week: anyone can look at who joined;
 *  players join once their weekly goals are done. */
function raffleWhen(r){const live=raffleIsLive(r),open=r.status==='open';const day=new Intl.DateTimeFormat(undefined,{timeZone:'Asia/Manila',weekday:'short',hour:'numeric',minute:'2-digit'}).format(new Date(r.lobby_at||r.draw_at));
 return live?t('rf_fab_live'):open?(r.joined?(Number(r.tickets)>1?t('rf_fab_in_n',{n:n(r.tickets),d:day}):t('rf_fab_in',{d:day})):Number(r.entries)>0?t('rf_fab_open',{n:n(r.entries),d:day}):t('rf_fab_join',{d:day})):t('rf_fab_next');}
function raffleFab(){const r=state.raffle;if(!r)return '';let hidden=false;try{hidden=localStorage.getItem('pald-rfab:'+r.draw_at)==='1';}catch{}
 const live=raffleIsLive(r),open=r.status==='open';const prize=moneyAsset('blue',r.prize_blue_micro).replace(/[.,]00(?!\d)/,'');
 const when=raffleWhen(r);
 return `<div class="rfab${hidden?' gone':''}${live?' live':''}${r.joined?' joined':''}" id="rfab"><button class="rfab-main" data-route="raffle" aria-label="${esc(t('rf_fab_title'))}"><span class="rfab-ic">${artSrc('raffle')?art('raffle',42):TICKET_SVG}${live?'<i class="rfab-live">LIVE</i>':''}</span><span class="rfab-tt"><b>${esc(t('rf_fab_title'))}</b><small>${esc(when)}</small></span><span class="rfab-float" aria-hidden="true">${art('blue',14)}${esc(prize)}</span></button><button class="rfab-x" id="rfab-x" type="button" aria-label="${esc(t('rf_fab_hide'))}">${glyph('close','xs')}</button></div><button class="rfab-tab${hidden?' on':''}" id="rfab-tab" type="button" aria-label="${esc(t('rf_fab_show'))}">${glyph('chevron','xs')}</button>`;}
/** Mounted on <body>: the page view animates with a transform, which would pin a fixed child to the view instead of the screen. */
function mountRaffleFab(){const route=routeSerial;view('campaigns').then(m=>{if(route===routeSerial)m.mount();}).catch(()=>{});document.getElementById('rfab-root')?.remove();if(!state.raffle)return;const host=document.createElement('div');host.id='rfab-root';host.innerHTML=raffleFab();document.body.append(host);document.body.classList.add('has-rfab');leaveHooks.push(()=>{host.remove();document.body.classList.remove('has-rfab');});wire(host);wireRaffleFab();}
function wireRaffleFab(){const fab=$('#rfab'),tab=$('#rfab-tab'),r=state.raffle;if(!fab||!tab||!r)return;const key='pald-rfab:'+r.draw_at;
 $('#rfab-x').onclick=e=>{e.stopPropagation();fab.classList.add('gone');tab.classList.add('on');audio.play('close');try{localStorage.setItem(key,'1');}catch{}};
 tab.onclick=()=>{fab.classList.remove('gone');fab.classList.add('back');setTimeout(()=>fab.classList.remove('back'),700);tab.classList.remove('on');audio.play('open');try{localStorage.removeItem(key);}catch{}};}
/** Joined players are brought into the live room when it opens (never during a game round). */
let raffleSkew=0,raffleTimer=0,raffleLive=false;
function raffleWatch(){clearInterval(raffleTimer);raffleTimer=setInterval(()=>{const r=state?.raffle;if(!r||!r.joined||raffleLive||gameController||document.body.classList.contains('playing')||!raffleIsLive(r))return;if((location.hash.slice(1)||'home').split('/')[0]!=='raffle'){if(dialog.open)closeSheet();go('raffle');}},2000);}
/** One tab bar for every ranking page (2026-10-29): Global · Games · League · Teams (Piggy Boink) · Rooms (Key Rooms). */
const RANK_TABS=[['global','trophy','rk_global'],['games','gamepad','rk_games'],['league','star','rk_league'],['teams','piggy','rk_teams'],['rooms','key','rk_rooms']];
function rankTabs(active){return `<nav class="rk-seg rk-tabs" role="tablist" aria-label="${esc(t('rankings'))}">${RANK_TABS.map(([k,ic,l])=>`<button role="tab" type="button" aria-selected="${k===active}" data-rtab="${k}"><span class="rt-ic" aria-hidden="true">${ic==='piggy'||ic==='key'?art(ic,18):glyph(ic,'xs')}</span><span class="rt-l">${esc(t(l))}</span></button>`).join('')}</nav>`;}
function wireRankTabs(host){host?.querySelectorAll('[data-rtab]').forEach(b=>b.onclick=()=>{if(b.getAttribute('aria-selected')==='true')return;audio.play('nav');const k=b.dataset.rtab;go(k==='global'?'rankings':k==='league'?'league':k==='games'?'rankings/trace-trail':k==='rooms'?'rankings/rooms':k,{replace:true});});}
function setRaffleLive(v){raffleLive=!!v;document.body.classList.toggle('raffle-live',raffleLive);try{tg?.BackButton?.[raffleLive?'hide':'show']?.();}catch{}}
/** One toast for a confirmed ad: the reward plus the ranking boost it earned (game board and global). */
function adToast(s,base=''){const a=s?.ad_score;const parts=base?[base]:[];if(a?.game&&a.score){const g=gameMeta(a.game);parts.push(`+${n(a.score)} ${g.score_name||g.name}`);}if(a?.global)parts.push(`+${n(a.global)} ${t('global_score_short')}`);if(a?.star)parts.push(`+1 ${t('league_star_short')}`);if(parts.length)toast(parts.join(' · '),{art:a?.star?'league-star':a?'trophy':'points',tone:'reward'});}
/** startapp=<page> links from the bot open that page once after boot (referral codes stay with the server). */
function openStartPage(){const sp=String(tg?.initDataUnsafe?.start_param||launchParams.get('tgWebAppStartParam')||'');if(/^(raffle|rankings|wallet|withdraw|redeem|wheel|spin|energy|goals|lounge|shop|invite)$/.test(sp))go(sp);}
// ---------- chests sheet ----------
function chestsSheet(){toast('Chests are claimed inside ranked rounds at 50% score.');}

// ---------- actions ----------
async function doAction(name,el){if(name==='welcome')return welcomePop(true);if(name==='demo-tools')return demoTools();if(name==='suggest')return suggestSheet();if(name==='checkin-pop')return checkinPopup(true);if(name==='explore'||name==='me')return explore();if(name==='more')return explore();if(name==='points'||name==='gold')return (await view('money')).conversion(name);if(name==='chests')return chestsSheet();if(name==='checkin')return pending(el,async()=>{await api('mission.claim',{kind:'checkin'});await refresh();toast(t('reward_added')||'Reward added');navigate();});if(name==='end-active')return pending(el,async()=>{await api('game.finish',{id:state.active_run.id,abandon:true});await refresh();navigate();});}

// ---------- views ----------
const ctx={state:()=>state,api,t,bounded,registerStrings,page,sheet,openSheet,close,closeSheet,toast,icon,glyph,art,cover,avatarArt,pface,teamCrest,setRoute,watchPair,toneTile,drawArt,n,compact,money,moneyAsset,countAsset,goldOf,fmtTime,esc,empty,button,bind,go,back,refresh,navigate,pending,confirmAction,helpSheet,contextMenu,longPress,watchAd,bindAdButton,runAd,waitAd,chestsSheet,copy,wireCommon,wire,registerArt,artSrc,gameMeta,prizeOf,energy,refreshEnergy,energyHelp,haptic,frame,header,audio,gameMenu,levelTier,revealBadge,profilePortrait,loadError,hint,scene:k=>HV.scene(k,art),setRaffleLive,adToast,levelFx,rankTabs,wireRankTabs,
 tl,localLang,localeChip,flag,isPH,countryKnown,curSymbol,
 chat:async(...a)=>(await view('social')).chat(...a),view:name=>view(name),onRouteChange:fn=>{leaveHooks.push(fn);},$,$$,setGame:c=>{gameController=c;},signedOut:()=>{token='';closeSheet();landing();}};
function view(name){if(!views.has(name))views.set(name,bounded(Promise.all([import(`./views/${name}.js?v=${P.version}`),import(`./i18n/${name}.js?v=${P.version}`).catch(()=>null)])).then(([mod,pack])=>{if(pack)registerStrings(pack.default||pack);mod.init?.(ctx);return mod;}).catch(e=>{views.delete(name);throw e;}));return views.get(name);}
ctx.uploadBonus=async(id,file)=>{const body=new FormData();body.append('bonus_id',id);body.append('proof',file);const response=await fetch('api/bonus-proof.php',{method:'POST',headers:{Authorization:'Bearer '+token},body,cache:'no-store'});let result;try{result=await response.json();}catch{throw Error('Upload could not finish. Please try again.');}if(!result.ok)throw Error(result.error?.message||'Upload failed. Please retry.');return result.data;};
const V=(name,fn,...a)=>view(name).then(m=>(m[fn]||(()=>{throw Error('Missing view '+name+'.'+fn);}))(...a));
const ROUTES={
 home:()=>home(),games:(slug,sub)=>slug?(sub==='play'?V('play','startGame',slug,null):V('play','gameOverview',slug)):catalog(),energy:()=>energyPage(),
 result:id=>V('play','savedResult',id),game:k=>V('play','gameOverview',k),play:(k,mode)=>V('play','startGame',k,mode||null),
 rankings:(b,w)=>b==='rooms'?V('rooms','rooms'):b==='league'?V('rankings','league',w):V('rankings','rankings',b||'global',w==null?null:w),league:w=>V('rankings','league',w),
 missions:focus=>V('progress','missions',focus),goals:focus=>V('progress','missions',focus),checkin:()=>V('progress','missions','checkin'),progress:()=>V('progress','progress'),levels:()=>V('progress','progress'),history:()=>V('progress','history'),profile:()=>V('progress','profile'),
 shop:()=>V('money','shop'),wallet:()=>V('money','wallet'),withdraw:()=>V('redeem','redeem','cash'),withdrawals:()=>V('redeem','history'),redeem:(c,o)=>V('redeem','redeem',c||'',o||''),
 wheel:()=>V('wheel','wheel'),spin:()=>V('wheel','wheel'),mining:()=>V('obsidian','mining'),obsidian:()=>V('obsidian','mining'),legacy:()=>V('money','legacy'),convert:a=>V('money','convertPage',a==='gold-blue'||a==='gold'?'gold':a==='obsidian'||a==='obs'?'obs':'points'),
 chat:(id,team)=>V('social','chat',Number(id)||0,Number(team)||0),team:()=>V('social','team'),piggy:()=>V('social','team'),invite:()=>V('social','invite'),invites:()=>V('social','invite'),friends:()=>V('social','friends'),notifications:()=>V('social','notifications'),
 raffle:()=>V('raffle','raffle'),rooms:()=>V('rooms','rooms'),keys:()=>V('rooms','rooms'),teams:w=>V('teams','teams',w),
 lounge:()=>V('account','lounge'),apps:()=>V('account','apps'),settings:()=>V('account','settings'),help:()=>V('account','help'),
};
export function go(path,opts={}){if(dialog.open)closeSheet();path=String(path||'home');const cur=navPath();if(cur===path){navigate();return;}
 // A page already below this one: unwind to it — no second copy, so Back can never bounce between two pages.
 const i=navStack.lastIndexOf(path);if(i>=0&&i<navDepth){history.go(i-navDepth);return;}
 // A menu section (side bar, Explore) sits right above Home: from deeper pages, unwind to that step and swap it.
 const top=navStack[0]==='home';
 if(opts.section&&path!=='home'&&top&&navDepth>1){navAfter=path;history.go(1-navDepth);return;}
 if(opts.replace||(opts.section&&top&&navDepth===1)||(cur.split('/')[0]===path.split('/')[0]&&path!=='home')){try{history.replaceState(navState(navDepth),'','#'+path);}catch{}navigate();return;}
 location.hash=path;}
/** Where this history entry sits (its depth), recorded once per entry and read back on Back/Forward. */
function trackNav(){const p=navPath();let d=Number.isInteger(history.state?.pd)?history.state.pd:null;
 if(d===null){d=navInit?navDepth+1:0;try{history.replaceState(navState(d),'');}catch{}}
 navInit=true;navDepth=d;navStack.length=d;navStack[d]=p;navHash=location.hash;}
async function navigate(){if(!state)return;
 if(navAfter){const p=navAfter;navAfter=null;try{history.replaceState(navState(Number.isInteger(history.state?.pd)?history.state.pd:1),'','#'+p);}catch{}}
 const want=navPath().split('/');if(raffleLive&&want[0]!=='raffle'){pushRoute('raffle');toast(t('rf_stay'));return;}if(['game','play','games'].includes(want[0])&&want[1])lastGame={key:want[1],at:Date.now()};trackNav();const serial=++routeSerial;root.removeAttribute('aria-busy');document.getElementById('navigation-progress')?.remove();for(const fn of leaveHooks.splice(0))try{fn();}catch{}
 if(gameController){const c=gameController;openSheet({title:t('leave_round')||'Leave this game?',body:`<p class="muted">${esc(t('leave_round_detail')||'Your energy is not returned. Any chest you already earned stays yours.')}</p>`,foot:`<div class="res-actions"><button class="btn btn-soft btn-md" id="stay-round">${esc(t('keep_playing')||'Keep playing')}</button><button class="btn btn-danger btn-md" id="leave-round">${esc(t('leave')||'Leave')}</button></div>`});$('#stay-round').onclick=()=>{closeSheet();pushRoute(String(c.hash||location.hash).replace(/^#/,''));};$('#leave-round').onclick=e=>pending(e.currentTarget,async()=>{await c.abandon();gameController=null;closeSheet();navigate();});return;}
 const [name,...args]=(location.hash.slice(1)||'home').split('/');
 try{tg?.BackButton?.[name==='home'||!name?'hide':'show']?.();}catch{}
 const fn=ROUTES[name]||ROUTES.home;
 const busyTimer=setTimeout(()=>{if(serial!==routeSerial)return;root.setAttribute('aria-busy','true');const marker=document.createElement('div');marker.className='navigation-progress';marker.id='navigation-progress';marker.setAttribute('role','status');marker.innerHTML='<span class="sr-only">'+t('loading_route')+'</span><i></i>';document.getElementById('navigation-progress')?.remove();document.body.append(marker);},120);
 try{await fn(...args.map(decodeURIComponent));if(serial!==routeSerial)return;}catch(e){if(serial!==routeSerial)return;page({title:t('something_wrong')||'Something went wrong',body:`<div class="card">${empty(e.message,t('safe_retry')||'Nothing was changed. Try again.','help')}<button class="btn btn-primary btn-lg btn-block" id="retry-route">${t('retry')}</button></div>`});$('#retry-route').onclick=navigate;}finally{clearTimeout(busyTimer);if(serial===routeSerial){root.removeAttribute('aria-busy');document.getElementById('navigation-progress')?.remove();}}
 tickEnergy();}
async function refresh(){state=await api('bootstrap');if(Array.isArray(state?.review_points_back)&&state.review_points_back.length){const pts=state.review_points_back.reduce((a,r)=>a+(Number(r.points)||0),0);toast('\u2B50 +'+pts.toLocaleString()+' Points back for your review. Thank you!',{art:'points'});}if(state.ads_ready)warmRewardVideo(state.rewarded_ads);energyFetched=Date.now();if(state.raffle?.now)raffleSkew=Date.parse(state.raffle.now)-Date.now();theme();return state;}

// ---------- announcement ----------
let annRetry=0,annShown=false;
async function showAnnouncement(){
 const a=state.announcement;if(!a?.enabled)return;const key='pald-announcement:'+(a.version||a.title);
 try{if(sessionStorage.getItem(key))return;}catch{}
 if(popupsBlocked()&&!raffleLive){clearTimeout(annRetry);annRetry=setTimeout(showAnnouncement,8000);return;}
 // Never cover the live raffle room: a joined player (or anyone watching) sees the announcement after the draw.
 clearTimeout(annRetry);if(raffleLive||raffleIsLive(state.raffle)&&(state.raffle.joined||(location.hash.slice(1)||'home').split('/')[0]==='raffle')){annRetry=setTimeout(showAnnouncement,30000);return;}
 // 2026-11-26: the shared Popup Studio renderer (shared/popup-studio.js) — the same popup as Learnify and Hearnify, with
 // the admin's entrance/exit animation, modal effect, burst and button effects. It waits until nothing else is open.
 if(window.WaizPopup){if(annShown||document.querySelector('dialog.wpf'))return;const base=location.pathname.split('/paldearn/')[0];
  const ctl=window.WaizPopup.show({version:a.version,title:a.title||'Announcement',mobile:a.layout_mobile||[],desktop:a.layout_desktop||[],fx:a.fx||{}},{ready:()=>!popupsBlocked(),
   mediaUrl:src=>{try{let s=String(src||'');if(base&&s.startsWith('/uploads/'))s=base+s;const u=new URL(s,location.href);return ['https:','http:'].includes(u.protocol)?u.href:'';}catch{return '';}},
   onClose:()=>{try{sessionStorage.setItem(key,'1');}catch{}}});
  if(ctl){annShown=true;return;}}
 try{const m=await import('./popup.js?v='+P.version);
  const render=()=>{openSheet({title:a.title||'Announcement',body:'<div id="announcement-layout"></div>'});const desktop=false;/* phone layout everywhere: was innerWidth>=900&&a.layout_desktop?.length */const items=desktop?a.layout_desktop:a.layout_mobile;
   m.renderPopup(document.getElementById('announcement-layout'),items||[],(item,media)=>{
    openSheet({title:item.title||a.title||'Announcement',body:'<button class="btn btn-soft" id="announcement-back">'+glyph('back')+t('back')+'</button><div id="announcement-detail"></div>'});
    const host=document.getElementById('announcement-detail');if(item.src)media(item,host);if(item.desc||item.text){const p=document.createElement('p');p.textContent=item.desc||item.text;host.append(p);}document.getElementById('announcement-back').onclick=render;
   },desktop);};render();try{sessionStorage.setItem(key,'1');}catch{}
 }catch(e){console.warn('Announcement could not be shown',e);}
}
// ---------- news popups (original brief): your own new notice (ranking reward, withdrawal, raffle), then one "big win" ----------
// A small card slides down for ~6 s; tap opens the page, × just closes. Never over a game round, a sheet or the live raffle.
let newsTimer=0;
// Automatic popups never cover a round — including its 3-2-1 countdown, when body.playing is already set but the game
// controller does not exist yet — nor its result screen, an open sheet or the live raffle.
const popupsBlocked=()=>raffleLive||!!gameController||dialog.open||!!window.WaizTour?.running||document.body.classList.contains('playing')||/^#(play|result)\//.test(location.hash);
// The first-run "How to earn" tour (shared/app-tour.js + shared/tour-paldearn.js, 2026-11-14) reads the app through this.
/* The bonus bubble (shared/bonus-bubble.js, owner 2026-11-20): Pald Earn's own partner task card (slot 1, the one the
   daily "Bonus task" goal counts) offered on any screen, never over a game, a sheet, the raffle or the tour. */
window.PaldBonusHost=Object.freeze({ready:()=>!!state&&!document.getElementById('boot-v2')&&!!document.querySelector('.hdr'),busy:()=>popupsBlocked()||!!document.querySelector('.waiz-ann-overlay.show'),
 userId:()=>String(state?.profile?.id||''),
 check:async()=>{const st=await api('task',{slot:1,scope:'bonus_bubble'});return {available:!!st?.available&&!st?.demo&&Number(st?.done_today||0)<Number(st?.daily||5),cooldown:Number(st?.cooldown_seconds||0),reward:'+'+n(st?.points||0)+' '+t('points')};},
 mount:host=>{import('./partner-task.js?v='+window.PALD_PUBLIC.version).then(m=>m.mount(host,ctx,{compact:true,slot:1,scope:'bonus_bubble'})).catch(()=>{});return()=>{host.innerHTML='';};},
 bottom:()=>{const s=document.querySelector('nav.side');const r=s&&s.getBoundingClientRect();return r&&r.height&&r.top>innerHeight/2&&r.bottom>=innerHeight-60?innerHeight-r.top+6:16;},
 // Owner, 2026-11-24: the task pop-up only on a few pages without their own task card (never in a game, mining, rankings, rooms, wheel, raffle, goals or lounge).
 allowed:()=>{const [r,,sub]=(navPath()||'home').split('/');return r==='games'?sub!=='play':['home','wallet','profile','progress','levels','notifications'].includes(r);}});
window.PaldTourHost=Object.freeze({ready:()=>!!state&&!document.getElementById('boot-v2')&&!!document.querySelector('.hdr'),idle:()=>!!state&&!document.getElementById('boot-v2')&&!popupsBlocked()&&/^#?(home)?$/.test(location.hash),home:async()=>{const wait=ms=>new Promise(r=>setTimeout(r,ms)),atHome=()=>/^#?(home)?$/.test(location.hash)&&!!document.querySelector('.hdr .capsule.pts');if(dialog.open){closeSheet();await wait(240);}if(!/^#?(home)?$/.test(location.hash))go('home');for(let i=0;i<25&&!atHome();i++){if(i===12&&!/^#?(home)?$/.test(location.hash))go('home',{replace:true});await wait(100);}},isNew:()=>!!state?.profile?.tour_new,userId:()=>String(state?.profile?.id||''),lang:()=>state?.preferences?.language||'',games:()=>go('games')});
/** Show an unpaid offer as available; only an actual ledger receipt says the bonus was added. */
function welcomePop(force=false){const w=state?.welcome;if(!w||!(Number(w.points)>0))return;const key='pald-welcome:'+(state.profile?.id||'');if(!force){try{if(localStorage.getItem(key)&&!w.claimable)return;}catch{return;}}
 // Opened by itself it waits for Home (which also shows the gift card); a tap on that card opens it anywhere.
 if(popupsBlocked()||!force&&!/^#?(home)?$/.test(location.hash)){setTimeout(()=>welcomePop(force),4000);return;}
 openSheet({title:'',cls:'welcome-pop',body:`<div class="wg"><span class="wg-art">${art('welcome-gift',148)}</span><b class="wg-t">${esc(t(w.claimable?'welcome_ready':'wg_title'))}</b><span class="wg-amt">${art('points',28)}<b>${w.paid?'+':''}${n(w.points)}</b></span><p>${esc(t(w.claimable?'welcome_free_detail':'wg_sub'))}</p></div>`,foot:w.claimable?`<button class="btn btn-primary btn-lg btn-block" id="welcome-claim">${glyph('gift')}${esc(t('claim_gift'))}</button>`:`<button class="btn btn-primary btn-lg btn-block" data-x="close">${t('wg_go')}</button>`});
 if(w.claimable)$('#welcome-claim').onclick=e=>pending(e.currentTarget,async()=>{const receipt=await api('welcome.claim');await refresh();if(!receipt?.paid&&!state.welcome?.paid)throw Error('Your reward confirmation is still being checked. Try again shortly.');try{localStorage.setItem(key,'1');}catch{}closeSheet();toast(t('reward_added'),{art:'points'});navigate();});
 else{try{localStorage.setItem(key,'1');}catch{}audio.play('reward');}}
function newsPop(){
 clearTimeout(newsTimer);if(!state)return;
 if(popupsBlocked()){newsTimer=setTimeout(newsPop,20000);return;}
 const get=k=>{try{return Number(localStorage.getItem(k)||0);}catch{return 0;}},put=(k,v)=>{try{localStorage.setItem(k,String(v));}catch{}};
 const queue=[],lastN=get('pald-pop-n'),mine=(state.notices||[]).filter(x=>+x.id>lastN);
 if(mine.length){const x=mine[0];queue.push({art:'notifications-read',title:x.title,sub:x.body,route:'notifications'});put('pald-pop-n',Math.max(...mine.map(m=>+m.id)));}
 const lastW=get('pald-pop-w'),wins=(state.big_wins||[]).filter(w=>+w.id>lastW&&!w.self);
 if(wins.length){const w=wins[0];const asset=w.blue>0?'blue':'gold',units=asset==='blue'?w.blue:w.gold;
  const p=`${countAsset(asset,units)} ${t(asset)}`,where=w.kind==='raffle_prize'?t('bw_raffle'):w.kind==='team_award'?t('bw_team'):w.kind==='room_prize'?t('bw_rooms'):w.kind==='team_rank_prize'?t('bw_teamrank'):w.board==='global'?t('bw_global'):t('bw_ranking',{game:gameMeta(w.board)?.name||w.board});
  queue.push({art:asset==='blue'?'blue':'trophy',tone:'win',title:w.self?t('bw_you',{p}):t('bw_other',{name:w.name,p}),sub:`${where} · ≈ ${moneyAsset(asset,units).replace(/[.,]00(?!\d)/,'')}`,route:w.kind==='raffle_prize'?'raffle':w.kind==='team_award'?'team':w.kind==='room_prize'?'rooms':w.kind==='team_rank_prize'?'teams':'rankings'});
  put('pald-pop-w',Math.max(...wins.map(x=>+x.id)));}
 const next=()=>{const p=queue.shift();if(p)showNewsPop(p,()=>{newsTimer=setTimeout(next,900);});};next();
}
function showNewsPop(p,done){document.getElementById('npop')?.remove();const el=document.createElement('button');el.type='button';el.id='npop';el.className='npop'+(p.tone?' '+p.tone:'');
 el.innerHTML=`<span class="npop-ic">${art(p.art,30)}</span><span class="npop-tt"><b>${esc(p.title)}</b><small>${esc(p.sub)}</small></span><i class="npop-x" aria-label="${esc(t('close')||'Close')}">${glyph('close','xs')}</i>`;
 document.body.append(el);requestAnimationFrame(()=>requestAnimationFrame(()=>el.classList.add('in')));audio.play(p.tone==='win'?'reward':'open');
 let gone=false;const close=()=>{if(gone)return;gone=true;el.classList.remove('in');el.classList.add('out');setTimeout(()=>{el.remove();done?.();},340);};
 el.onclick=e=>{const x=e.target.closest('.npop-x');close();if(!x&&p.route)go(p.route);};setTimeout(close,6500);}

// ---------- landing & boot ----------
// ---------- loading screen: real steps (connect → profile → games → ready), smooth %, tips, then the reveal ----------
const bootArtStyle=()=>P.bootArt?` style="background-image:url('${esc(P.bootArt)}')"`:'';
function bootFail(error){document.body.classList.remove('playing');document.querySelectorAll('body>#boot-v2').forEach(n=>n.remove());const ref=error?.ref||'';
 root.innerHTML=`<div class="boot bx bx-landing bx-fail"><div class="bx-art" aria-hidden="true"${bootArtStyle()}></div><div class="bx-shade" aria-hidden="true"></div><div class="bx-panel" role="alert"><div class="bx-head"><img class="bx-mark" src="${esc(P.mark||'')}" alt="" width="34" height="34"><div class="bx-copy"><b>${esc(t('boot_fail'))}</b><small>${esc(t('boot_fail_sub'))}</small></div></div><div class="notice bad">${art(['NETWORK','OFFLINE','TIMEOUT'].includes(error?.code)?'offline':'maintenance',30)}<span>${esc(error?.message||t('safe_retry'))}</span></div><button class="btn btn-primary btn-lg btn-block" id="bx-retry">${glyph('refresh')}${t('retry')}</button>${tg?.close?`<button class="btn btn-ghost btn-md btn-block" id="bx-close">${t('close')}</button>`:''}${ref?`<small class="bx-ref">${esc(t('ref_code'))} ${esc(ref)}</small>`:''}</div></div>`;
 $('#bx-retry').onclick=e=>{e.currentTarget.disabled=true;location.reload();};const c=$('#bx-close');if(c)c.onclick=()=>{try{tg.close();}catch{}};}
function landing(error=''){document.body.classList.remove('playing');document.querySelectorAll('body>#boot-v2').forEach(n=>n.remove());root.innerHTML=`<div class="boot bx bx-landing"><div class="bx-art" aria-hidden="true"${bootArtStyle()}></div><div class="bx-shade" aria-hidden="true"></div><div class="bx-panel"><div class="bx-head"><img class="bx-mark" src="${esc(P.mark||'')}" alt="" width="34" height="34"><div class="bx-copy"><b>Pald Earn</b><small>${esc(t('landing_sub'))}</small></div></div><a class="btn btn-primary btn-lg btn-block" href="https://t.me/${esc(P.bot)}?startapp">${t('open_telegram')} ${glyph('arrow')}</a>${error?`<div class="notice bad">${art('offline',30)}<span>${esc(error)}</span></div>`:''}</div></div>`;}
let bootPct=0,bootTarget=6,bootRaf=0,tipTimer=0;
function bootScreen(step=1){let el=$('#boot-v2');if(!el){root.innerHTML=`<div class="boot bx" id="boot-v2" role="status" aria-live="polite"><div class="bx-art" aria-hidden="true"${bootArtStyle()}></div><div class="bx-shade" aria-hidden="true"></div><div class="bx-panel"><div class="bx-head"><img class="bx-mark" src="${esc(P.mark||'')}" alt="" width="34" height="34"><div class="bx-copy"><b id="bx-step"></b><small id="bx-tip"></small></div><span class="bx-pct" id="bx-pct">0%</span></div><div class="bar bx-bar"><i style="--v:6%"></i></div><ol class="bx-steps" aria-hidden="true">${['boot_s1','boot_s2','boot_s3','boot_s4'].map(k=>`<li><span></span>${esc(t(k))}</li>`).join('')}</ol></div><div id="boot-slow"></div></div>`;el=$('#boot-v2');}
 step=Math.max(1,Math.min(4,step));bootTarget=Math.max(bootTarget,[0,30,64,90,100][step]);
 el.querySelectorAll('.bx-steps li').forEach((li,i)=>{li.classList.toggle('done',i<step-1||step===4);li.classList.toggle('on',i===step-1&&step<4);if(li.childNodes[1])li.childNodes[1].textContent=t(['boot_s1','boot_s2','boot_s3','boot_s4'][i]);});
 const label=$('#bx-step');if(label)label.textContent=t(['boot_connect','boot_profile','boot_games','boot_ready'][step-1]);
 if(!bootRaf){const tick=()=>{const bar=$('#boot-v2 .bx-bar i'),pct=$('#bx-pct');if(!bar){bootRaf=0;return;}bootPct=Math.min(bootTarget,bootPct+Math.max(.35,(bootTarget-bootPct)*.1));bar.style.setProperty('--v',Math.max(6,bootPct).toFixed(1)+'%');if(pct)pct.textContent=Math.round(bootPct)+'%';bootRaf=bootPct<bootTarget?requestAnimationFrame(tick):0;};bootRaf=requestAnimationFrame(tick);}
 if(!tipTimer){let k=0;const tip=$('#bx-tip');if(tip&&!tip.dataset.on){tip.dataset.on='1';tip.textContent=t('tip_1');}tipTimer=setInterval(()=>{const el2=$('#bx-tip');if(!el2){clearInterval(tipTimer);tipTimer=0;return;}el2.classList.add('swap');setTimeout(()=>{k=k%6+1;el2.textContent=t('tip_'+k);el2.classList.remove('swap');},250);},2600);}}
/** Hand-off: 100% + Ready, then the art pushes in and dissolves while home rises underneath (reduced motion: instant). */
async function revealApp(bx){if(!bx)return;bootScreen(4);const reduce=document.documentElement.classList.contains('reduce-motion')||matchMedia('(prefers-reduced-motion: reduce)').matches;
 await new Promise(r=>setTimeout(r,reduce?0:420));bx.classList.add('bx-ready');if(reduce){bx.remove();return;}
 document.body.classList.add('intro');bx.classList.add('bx-out');clearInterval(tipTimer);tipTimer=0;
 setTimeout(()=>{bx.remove();},1000);setTimeout(()=>document.body.classList.remove('intro'),1400);}
/** Local money follows where the player is (until they choose in Settings). Runs after the app is shown, never blocks boot. */
function autoLocale(){api('locale.auto').then(r=>{if(!r?.changed)return;state.preferences={...state.preferences,country:r.country,currency:r.currency,...(r.language?{language:r.language}:{}),...(r.country_known!==undefined?{country_known:!!r.country_known}:{})};if(r.fx)state.fx=r.fx;if(r.language)document.documentElement.lang=r.language;if(!gameController)navigate();}).catch(()=>{});}
/** Behind the loading screen (2026-10-19): every tab's code and strings, the art the tabs use and every image
 *  the home shows are fetched and decoded BEFORE the app is revealed, so on slow mobile data a tab opens at once
 *  instead of loading in front of the player. 8 s at most; anything still on its way keeps loading behind the app. */
function warmUp(){
 const connection=navigator.connection;if(connection?.saveData||/2g/.test(connection?.effectiveType||''))return;
 const load=()=>{if(!gameController)view('play').catch(()=>{});};
 if(window.requestIdleCallback)requestIdleCallback(load,{timeout:5000});else setTimeout(load,2000);
}

/** A phone that cannot hold its frame rate gets the lighter look (decorative loops, glass blur and big glows off) —
 *  measured once, for two seconds on screen after the app appears, and remembered on this device. Settings › Motion ›
 *  Full turns it back on. */
function watchFrames(){const html=document.documentElement;if(html.classList.contains('performance-lite')||state?.ui_preferences?.motion==='full')return;
 let first=0,last=0,frames=0,slow=0;
 const tick=now=>{if(document.hidden||gameController)return;if(!first)first=last=now;else{frames++;if(now-last>40)slow++;last=now;}
  if(now-first<2000)return void requestAnimationFrame(tick);
  if(frames>=20&&slow/frames>.3){html.classList.add('performance-lite');try{localStorage.setItem('pald-lite','1');}catch{}}};
 requestAnimationFrame(tick);}
const transient=e=>['NETWORK','TIMEOUT','INVALID_RESPONSE','OFFLINE'].includes(e?.code)||Number(e?.status)>=500;
async function retrying(fn,tries=2){for(let i=1;;i++){try{return await fn();}catch(e){if(i>=tries||!transient(e))throw e;await new Promise(r=>setTimeout(r,i*1500));}}}
async function boot(){window.__paldBootStarted=true;bootScreen(1);const slow=setTimeout(()=>{const s=$('#boot-slow');if(s)s.innerHTML=`<div class="slow-banner">${glyph('info')}<span><b>${t('slow')}</b><small>${t('slow_sub')}</small></span><button class="btn btn-ghost btn-sm" onclick="location.reload()">${t('retry')}</button></div>`;},7000);
 tg=await telegramReady();if(tg){try{tg.ready?.();tg.expand?.();tg.BackButton?.onClick?.(()=>{back();});tg.onEvent?.('themeChanged',()=>{if(state?.preferences?.theme==='system')theme();});}catch{}}
 const raw=tg?.initData||launchParams.get('tgWebAppData')||'',demo=P.demo;if(/tgWebApp(Data|Version|Platform)=/.test(location.hash)){try{if(!sessionStorage.getItem('__telegram__initParams'))sessionStorage.setItem('__telegram__initParams',JSON.stringify(Object.fromEntries(launchParams)));}catch{}history.replaceState(null,'',location.pathname+location.search+'#home');}if(!raw&&!demo){clearTimeout(slow);landing();return;}
 try{const result=raw?await retrying(()=>api('auth',{init_data:raw}),1):await api('demo.auth',{as:demo.as});token=result.token;startAdGuard();bootScreen(2);await retrying(refresh);bootScreen(3);clearTimeout(slow);const bx=$('#boot-v2');if(bx)document.body.append(bx);await navigate();await revealApp(bx);await window.WaizSocial.mount({app:'paldearn',tx:wzsTx,request:(operation,task_key)=>api('social',{operation,task_key}),onRefresh:async()=>{await refresh();navigate();}});warmUp();setTimeout(watchFrames,2500);showAnnouncement();autoLocale();raffleWatch();openStartPage();setTimeout(welcomePop,900);newsTimer=setTimeout(newsPop,2600);if(P.demo)toast(t('demo')+' · '+state.profile.name);}
 catch(e){clearTimeout(slow);if(raw)bootFail(e);else landing(e.message);}}
// Every history step renders once: popstate covers Back/Forward (also onto the first page, which has no #fragment and
// fires no hashchange); hashchange covers the address changes popstate did not already render.
window.addEventListener('popstate',()=>navigate());
window.addEventListener('hashchange',()=>{if(location.hash!==navHash)navigate();});
// The top bar turns solid once the page scrolls under it (the .scrolled styles existed; nothing set the class).
root.addEventListener('scroll',()=>{const tb=document.querySelector('.topbar');if(tb)tb.classList.toggle('scrolled',root.scrollTop>8);},{passive:true});
let reconnectTimer=0;window.addEventListener('offline',()=>{clearTimeout(reconnectTimer);const b=$('#offline');if(b){b.hidden=false;b.classList.remove('restored');b.textContent=t('offline');}});window.addEventListener('online',()=>{const b=$('#offline');if(b){b.hidden=false;b.classList.add('restored');b.textContent=t('connection_back');reconnectTimer=setTimeout(()=>{b.hidden=true;b.classList.remove('restored');},2600);}});document.addEventListener('visibilitychange',()=>document.body.classList.toggle('is-background',document.hidden));
['pointerdown','keydown','touchstart'].forEach(ev=>document.addEventListener(ev,()=>{lastInteraction=Date.now();},{passive:true}));
setInterval(()=>{
 if(token&&!document.hidden&&Date.now()-lastInteraction<30000){
  const onGoals=/^#(?:goals|missions|checkin)(?:\/|$)/.test(location.hash),route=location.hash;
  api('heartbeat',{active:true,goals:onGoals}).then(async r=>{
   if(r.missions)state.missions=r.missions;
   if(r.mission_completed){if(!r.missions)await refresh();toast(t('daily_reward_ready'));}
   if(!gameController&&!dialog.open&&location.hash===route&&(onGoals||r.mission_completed&&['#home',''].includes(route))){const top=root.scrollTop;await navigate();root.scrollTop=top;}
  }).catch(()=>{});
 }
},30000);
boot();

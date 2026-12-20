<?php
/**
 * Learnify — Rewards Manager.
 *
 * Every part of the economy is a card that opens its own modal, and long
 * sections are split into tabs inside that modal, so the admin never scrolls a
 * wall of inputs. Reads and writes the SAME config the legacy manager used
 * (get_reward_settings / save_reward_settings), so behaviour is unchanged.
 * Saves are partial: only the section you edited is submitted.
 */
?>
<div class="module-head"><div><span class="hero-kicker">LEARNIFY ECONOMY</span><h2>Rewards Manager</h2><p>Quiz payouts, BrainPass, Get Code, withdrawal, Waiz Cash, 1v1 battle, daily missions, bonus cards and tricks. Every change applies instantly across the app.</p></div><span class="badge safe" id="rwBadge">LOADING</span></div>

<div class="rw-grid" id="rwGrid"><div class="directory-loading"><span></span>Loading reward configuration…</div></div>

<div class="dash-modal rw-modal" id="rwModal" aria-hidden="true">
  <div class="modal-backdrop" data-rw-close></div>
  <section class="modal-dialog rw-dialog" role="dialog" aria-modal="true" aria-labelledby="rwModalTitle">
    <header><div><span>LEARNIFY ECONOMY</span><h3 id="rwModalTitle">Edit</h3></div>
      <button type="button" class="icon-button" data-rw-close aria-label="Close">×</button></header>
    <nav class="rw-tabs" id="rwTabs" hidden></nav>
    <div class="rw-modal-body"><p class="rw-note" id="rwModalNote"></p>
      <form id="rwForm" autocomplete="off"><div id="rwPanes"></div></form>
    </div>
    <footer class="rw-modal-foot">
      <span class="form-message" id="rwMsg"></span>
      <button class="button ghost" type="button" data-rw-close>Cancel</button>
      <button class="button primary" id="rwSave" type="submit" form="rwForm">Save changes</button>
    </footer>
  </section>
</div>

<div class="dash-modal rw-modal" id="cbModal" aria-hidden="true"><div class="modal-backdrop" data-cb-close></div>
<section class="modal-dialog rw-dialog" role="dialog" aria-modal="true"><header><div><span>APP BONUS MODAL</span><h3>Bonus cards</h3></div><button type="button" class="icon-button" data-cb-close aria-label="Close">×</button></header>
<div class="rw-modal-body"><div id="cbList" class="rw-list"></div></div>
<footer class="rw-modal-foot"><span class="form-message"></span><button class="button primary" type="button" id="cbAdd">＋ New bonus card</button></footer></section></div>

<div class="dash-modal rw-modal" id="cbEdit" aria-hidden="true"><div class="modal-backdrop" data-cbe-close></div>
<section class="modal-dialog rw-dialog" role="dialog" aria-modal="true"><header><div><span>BONUS CARD</span><h3 id="cbEditTitle">New bonus</h3></div><button type="button" class="icon-button" data-cbe-close aria-label="Close">×</button></header>
<nav class="rw-tabs" id="cbTabs"></nav>
<form id="cbForm" class="rw-modal-body" autocomplete="off"><input type="hidden" id="cbId" value="0">
 <div class="rw-pane" data-pane="0"><div class="rw-fields">
   <label class="rw-field"><span>Bonus type</span><select id="cbType"><option value="task">Task goals (auto-verified, user claims)</option><option value="download">Download app (proof review)</option></select></label>
   <label class="rw-field"><span>Title</span><input id="cbTitle" maxlength="140" required placeholder="e.g. Download App &amp; Reach Level 10"></label>
   <label class="rw-field wide"><span>Short description <small>Shown on the card and detail modal</small></span><textarea id="cbDesc" rows="2" maxlength="500" placeholder="One or two lines the user sees first."></textarea></label>
   <label class="rw-field"><span>App logo / icon <small>Square works best</small></span><input type="file" id="cbImage" accept="image/*"></label>
   <label class="rw-field"><span>Reward display text <small>Optional — display only</small></span><input id="cbRwDisplay" maxlength="120" placeholder="e.g. 5,000{point} {arrow} 1,000,000{points}"></label>
   <p class="rw-note wide">When filled, the display text replaces and hides actual reward amounts in the app. Users still receive the exact rewards below. Icons: {point}, {points}, {arrow}, {wc}, {waizcash}, {cash}, {peso}, {ticket}, {easyticket}, {token}, {xp}.</p>
   <div class="rw-head wide"><b>Cards inside the modal <small>Optional</small></b><small>Each card opens its own mini-modal with its title, text, image/video, and button.</small></div>
   <div class="rw-list wide" id="cbInnerCards"></div><button class="button ghost wide" type="button" id="cbInnerAdd">＋ Add Card</button>
   <label class="rw-check wide"><input type="checkbox" id="cbAnim" checked><span><b>One-time guided animation</b><small>Opens this card after the announcement; turning it off then on resets it.</small></span></label>
   <label class="rw-check wide"><input type="checkbox" id="cbActive" checked><span><b>Active</b><small>Visible in the app.</small></span></label>
   <label class="rw-check wide"><input type="checkbox" id="cbPaldearn"><span><b>Show in Paldearn</b><small>Download bonuses only. 5,000 Learnify Points = 500 Gold in Paldearn. One approval per Telegram account; proof is reviewed in Task requests.</small></span></label>
 </div></div>
 <div class="rw-pane" data-pane="1" hidden><div class="rw-fields">
   <div class="rw-head"><b>Reward paid on claim</b></div>
   <label class="rw-field"><span>Reward: Points</span><input id="cbRwPts" type="number" min="0" value="0"></label>
   <label class="rw-field"><span>Reward: Waiz Cash</span><input id="cbRwWc" type="number" min="0" step="0.01" value="0"></label>
   <input id="cbRwTk" type="hidden" value="0">
   
   <div class="rw-head wide"><b>Requirements</b><small>Each enabled requirement has its own app progress bar; Claim unlocks only when every requirement is met.</small></div>
   <label class="rw-field"><span>Require: invites <small>0 = off</small></span><input id="cbRqInv" type="number" min="0" value="0"></label>
   <label class="rw-field"><span>Require: own correct answers</span><input id="cbRqCor" type="number" min="0" value="0"></label>
   <label class="rw-field"><span>Require: friends' correct answers</span><input id="cbRqFc" type="number" min="0" value="0"></label>
   <label class="rw-field"><span>Require: points earned this week</span><input id="cbRqWp" type="number" min="0" value="0"></label>
 </div></div>
 <div class="rw-pane" data-pane="2" hidden>
   <p class="rw-note">Download cards only. The player submits a screenshot; approving it in Task Requests credits the reward.</p>
   <div class="rw-fields">
     <label class="rw-field"><span>Download URL</span><input id="cbDlUrl" placeholder="https://…"></label>
     <label class="rw-field"><span>Promo code</span><input id="cbPromo" maxlength="60"></label>
     <label class="rw-field wide"><span>Instructions</span><textarea id="cbInstr" rows="2" maxlength="800"></textarea></label>
     <label class="rw-field"><span>Example title</span><input id="cbExTitle" maxlength="140"></label>
     <label class="rw-field"><span>Example description</span><input id="cbExDesc" maxlength="300"></label>
     <label class="rw-field wide"><span>Example proof media</span><input type="file" id="cbExMedia" accept="image/*,video/*"></label>
   </div>
 </div>
</form>
<footer class="rw-modal-foot"><span class="form-message" id="cbMsg"></span><button class="button ghost" type="button" data-cbe-close>Cancel</button><button class="button primary" type="submit" form="cbForm">Save Bonus</button></footer></section></div>

<div class="dash-modal rw-modal" id="tkModal" aria-hidden="true"><div class="modal-backdrop" data-tk-close></div>
<section class="modal-dialog rw-dialog" role="dialog" aria-modal="true"><header><div><span>ENGAGEMENT</span><h3>Tricks &amp; Boost Points</h3></div><button type="button" class="icon-button" data-tk-close aria-label="Close">×</button></header>
<div class="rw-modal-body"><div id="tkList" class="rw-list"></div></div>
<footer class="rw-modal-foot"><span class="form-message"></span><button class="button primary" type="button" id="tkAdd">＋ Add trick</button></footer></section></div>

<div class="dash-modal rw-modal" id="tkEdit" aria-hidden="true"><div class="modal-backdrop" data-tke-close></div>
<section class="modal-dialog rw-dialog" role="dialog" aria-modal="true"><header><div><span>TRICK POST</span><h3 id="tkEditTitle">Edit Trick</h3></div><button type="button" class="icon-button" data-tke-close aria-label="Close">×</button></header>
<form id="tkForm" class="rw-modal-body" autocomplete="off"><input type="hidden" id="tkId" value="0"><div class="rw-fields">
   <input type="hidden" id="tkMode" value="post"><div class="rw-head wide"><b>Card layout</b></div>
   <div class="tk-layout-picker wide"><button type="button" class="tk-layout-choice" data-tk-mode="post"><b>Announcement layout</b><small>Build a post from heading, text, image, video, and button blocks. Opens inside the app.</small></button><button type="button" class="tk-layout-choice" data-tk-mode="link"><b>Link only</b><small>A minimal card that opens a URL directly when tapped — no post or blocks.</small></button></div>
   <label class="rw-field"><span>Title</span><input id="tkTitle" maxlength="160" required></label>
   <label class="rw-field wide"><span>Short description <small>Shown on the card</small></span><input id="tkShort" maxlength="240"></label>
   <label class="rw-field wide" id="tkLinkWrap" hidden><span>Link URL</span><input id="tkLink" type="url" placeholder="https://…"></label>
   <div class="rw-field wide" id="tkBlocksWrap"><span>Content blocks <small>Top to bottom, like a post</small></span><div class="rw-list" id="tkBlockList"></div><div class="tk-block-actions"><button type="button" class="button ghost" data-tk-add="heading">＋ Heading</button><button type="button" class="button ghost" data-tk-add="text">＋ Text</button><button type="button" class="button ghost" data-tk-add="image">＋ Image</button><button type="button" class="button ghost" data-tk-add="video">＋ Video</button><button type="button" class="button ghost" data-tk-add="button">＋ Button</button></div></div>
   <input id="tkMediaUpload" type="file" accept="image/*,video/*" hidden>
   <label class="rw-check wide"><input type="checkbox" id="tkActive" checked><span><b>Visible in the app</b><small>Hidden tricks stay saved but are not shown to players.</small></span></label>
</div></form>
<footer class="rw-modal-foot"><span class="form-message" id="tkMsg"></span><button class="button ghost" type="button" data-tke-close>Cancel</button><button class="button primary" type="submit" form="tkForm">Save trick</button></footer></section></div>

<script>
(()=>{
let cfg=null, bonuses=[], tricks=[], current=null, bonusCards=[], trickBlocks=[], trickUploadIndex=null;
const $=id=>document.getElementById(id);
const esc=s=>{const d=document.createElement('div');d.textContent=String(s??'');return d.innerHTML;};
/* Stored paths are either relative to the web root (uploads/x.png) or already absolute (/learnify/images/...). Prefixing ../ onto an absolute one produced /waiz//waiz/... and a broken image. */
const asset=p=>{p=String(p||'');return /^(https?:)?\/\//i.test(p)||p.startsWith('/')||p.startsWith('data:')?p:'../'+p.replace(/^\.\.\//,'');};
async function wz(action,payload={},fd=null){
  fd=fd||new FormData(); fd.append('admin_action',action);
  Object.entries(payload).forEach(([k,v])=>fd.append(k,v));
  const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});
  const t=await r.text();
  try{return JSON.parse(t);}catch(_){return {success:false,message:'Unexpected response from the dashboard.'};}
}
const openM=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeM=id=>{const m=$(id);m.classList.remove('open');m.setAttribute('aria-hidden','true');
  if(!document.querySelector('.dash-modal.open'))document.body.classList.remove('modal-open');};

/* ---------- field builders. `path` is dot-notation into the config ---------- */
const num =(path,label,help='',step='1')=>({t:'num',path,label,help,step});
const chk =(path,label,help='')=>({t:'chk',path,label,help});
const txt =(path,label,help='')=>({t:'txt',path,label,help});
const head=(label,help='')=>({t:'head',label,help});
const info=(label,value)=>({t:'info',label,value});

/* Quiz payout is points-per-correct x questions. max_points is derived and
   waiz_cash is forced to 0 server-side, so both are read-outs, not inputs. */
const quizPane=k=>({name:(cfg?.quiz?.[k]?.label)||k, fields:[
  info('Question bank', cfg?.quiz?.[k]?.bank||'—'),
  info('Max points per session','—'),
  num(`quiz.${k}.per_correct`,'Points per correct answer'),
  num(`quiz.${k}.questions`,'Questions per session'),
  num(`quiz.${k}.cost`,'BrainPass cost'),
  num(`quiz.${k}.time_limit`,'Timer (seconds / question)','5–120 seconds.'),
  num(`quiz.${k}.exp`,'XP on completion'),
]});

const SECTIONS=[
 {id:'quiz', icon:'❓', name:'Quiz Rewards', desc:'Take a Quiz — questions, timer, BrainPass cost, the progress reward and the ad beat.',
  note:'Take a Quiz is the one quiz in the new Learnify app. Points come only from the reward circle: each time a player reaches the correct-answer target they collect the circle reward with one rewarded ad. A rewarded ad is also required every N answered questions (timeouts never count), and a round cannot be resumed after the player leaves the app.',
  panes:()=>[{name:'Session', fields:[
      head('Take a Quiz','Operator default: 20 questions, 12 seconds each, 1 BrainPass.'),
      num('take_quiz.questions','Questions per session','1–200.'),
      num('take_quiz.time_limit','Timer (seconds / question)','5–120 seconds.'),
      num('take_quiz.cost','BrainPass cost per session')]},
    {name:'Progress reward', fields:[
      head('Progress reward','A FIXED reward each time the player reaches the correct-answer target, collected with one verified rewarded ad. Default: 20 correct = +50 Points +5 XP. WaizCash is optional and defaults to 0. No partial reward is shown in the app or paid.'),
      num('take_quiz.meter_target','Correct answers per reward','1–100.'),
      num('take_quiz.bundle_points','Points per reward'),
      num('take_quiz.bundle_waiz_cash','WaizCash per reward','WaizCash credited with the same verified collect ad. Set 0 to disable.','0.01'),
      num('take_quiz.bundle_xp','XP per reward')]},
    {name:'Ads', fields:[
      head('Answer ad beat','A rewarded ad before the next answer, every N answered questions.'),
      num('take_quiz.ad_every','Rewarded ad every N answered questions','Default 12. 0 turns it off.')]},
    {name:'Bonus question', fields:[
      head('Bonus question','While a round runs, a bonus question cuts in every N seconds. Choosing an answer plays one rewarded Monetag ad; a correct answer pays the points below. It never counts toward the progress reward or the weekly ranking.'),
      chk('take_quiz.bonus_enabled','Bonus question enabled','Shows the bonus question during Take a Quiz.'),
      num('take_quiz.bonus_every','Seconds between bonus questions','Default 60. 20–3600.'),
      num('take_quiz.bonus_points','Points for a correct bonus answer','Default 25.'),
      num('take_quiz.bonus_daily','Bonus questions per player per day','Default 20.')]}]},

 {id:'cashbonus', icon:'💵', name:'Quiz Cash Bonus', desc:'Three sequential cash tasks shown inside the Bonus modal.',
  note:'Turning the campaign off and back on resets every unfinished tier to 0. Answers earned while it was paused never count. Completed withdrawals are preserved.',
  panes:()=>[{name:'Campaign', fields:[
      chk('quiz_cash_bonus.enabled','Campaign enabled','Show the quiz cash bonus and count new correct answers.'),
      chk('quiz_cash_bonus.animation_enabled','One-time guided animation','Guides each player from the Bonus button to this feature once.')]},
    ...[0,1,2].map(i=>({name:`Tier ${i+1}`, fields:[
      head(`Tier ${i+1}`, i===0?'Unlocks first.':'Unlocks after the previous tier is withdrawn.'),
      num(`quiz_cash_bonus.tiers.${i}.amount`,'Cash reward (PHP)','',"0.01"),
      num(`quiz_cash_bonus.tiers.${i}.required`,'New correct answers required')]}))]},

 {id:'brainpass', icon:'🧠', name:'BrainPass & Pages', desc:'Energy pool, recharge speed and the Get-BrainPass funnel.',
  note:'Recharge 3600 = one charge per hour. Per claim is the BrainPass granted each time a player finishes the funnel.',
  panes:()=>[{name:'BrainPass', fields:[
      num('brainpass.max','Maximum charges'),
      num('brainpass.recharge_seconds','Recharge seconds per +1'),
      num('brainpass.claim_amount','BrainPass granted per claim'),
      num('brainpass.funnel_steps','Get BrainPass pages','2–6 pages.'),
      num('brainpass.daily_limit','Get BrainPass daily limit')]}]},

 {id:'getcode', icon:'🎟', name:'Get Code', desc:'Reward and funnel length for the Get Code flow.',
  note:'Paid once every "Codes per reward" codes, up to "Rewards per day" (Funnel tab) — e.g. 3 codes = 1 reward, 5 rewards a day.',
  panes:()=>[{name:'Reward', fields:[
      num('getcode.reward_points','Points'), num('getcode.reward_xp','XP'),
      num('getcode.reward_wc','Waiz Cash','',"0.01")]},
    {name:'Funnel', fields:[
      num('getcode.funnel_pages','Ad pages before a code','Every page uses Monetag. 1–6.'),
      num('getcode.countdown_seconds','Seconds on each page','A page cannot be passed sooner, even if the ad closes early.'),
      num('getcode.cooldown_seconds','Cooldown between codes (seconds)','60 = one code a minute. 0 turns it off.'),
      num('getcode.codes_per_token','Codes per reward','3 = the reward above is paid once for every 3 claimed codes.'),
      num('getcode.reward_limit','Rewards per day','5 = at most 5 rewards a day. The daily code limit follows automatically: codes per reward × rewards per day.'),
      ]}]},

 {id:'economy', icon:'🏦', name:'Economy & Bankruptcy Guard', desc:'Withdrawal minimums, and the hard ceiling on what the app can mint per day.',
  note:'THE GUARD IS NEW (2026-09-04). Learnify previously had NO upper bound on Points: every reward path added to the balance with nothing stopping a stacking bug, an exploited funnel or a mis-set multiplier from minting an unbounded balance. PaldEarn has had this ceiling since its rebuild; Learnify now has the same one, at the single credit chokepoint. It CLAMPS rather than rejects, and everything non-cash — XP, tickets, rank progress — keeps flowing past it, so play continues and only the money stops. The Conversion Journey release is deliberately exempt: those Points were already bought with Waiz Cash and clamping them would destroy money rather than bound it.',
  panes:()=>[{name:'Withdrawal', fields:[
      num('economy.min_redeem','Points required per redeem'),
      num('economy.intl_min_usd','International minimum (USD)','',"0.01")]},
    {name:'Daily ceiling', fields:[
      head('Maximum Points one player can be credited per day'),
      num('economy.daily_earn_cap','Daily Points ceiling','1,500 since 2026-11-30 (was 20,000): 200 ads, the most one player can watch in a day, are worth about 1,200 Points to players at 3,000 ads ≈ $1. Ranking prizes are outside it. 0 disables the guard entirely.')]}]},

 {id:'season', icon:'📅', name:'Weekly Task & Home Object', desc:'The Weekly Task reward (Waiz Cash) and its targets, and the 3D orb payout.',
  note:'The app calls this the Weekly Task. A player must hit the correct-answer goal on N days, finish the Daily Mission on N days and collect the weekly points target; the reward below is paid once when every task is done. The one-time safe defaults (2026-11-24) never overwrite what you save here.',
  panes:()=>[{name:'Weekly Task', fields:[
      num('season_task.reward_wc','Weekly Task reward (Waiz Cash)','Paid once a week when every Weekly Task is complete. 1,000 WC = $1.',"0.01"),
      num('season_task.points_target','Weekly points target'),
      num('season_task.correct_target','Correct answers per day'),
      num('season_task.correct_days','Correct-answer days required','1–7.'),
      num('season_task.mission_days','Daily Mission days required','1–7.')]},
    {name:'Home object', fields:[
      head('Home Object (3D orb)','Ad-gated points for dragging the object on the home page.'),
      num('hero_drag.points','Points per drag'),
      num('hero_drag.cooldown','Cooldown between drags (seconds)'),
      num('hero_drag.daily_cap','Daily reward cap')]}]},

 {id:'battle', icon:'⚔️', name:'1v1 Quiz Marathon', desc:'Match length, rewarded ad cadence, per-outcome rewards and the Freeze power-up.',
  note:'200-question marathon. At the default of one ad per 20 answers, a full match offers ten ad beats per player. Each player can watch at most 200 ads a day in Learnify (Ad Management). Keep per-match rewards balanced against actual ad revenue; the XP, Easy Tickets and ladder position also make a 30-minute match worth playing.',
  panes:()=>[{name:'Match', fields:[
      chk('battle_1v1.enabled','1v1 battle enabled','Shows the battle entry point inside the app.'),
      num('battle_1v1.questions','Questions per match','200 = the marathon. 0 falls back to the solo Long Quiz length.'),
      num('battle_1v1.time_per_question','Seconds per question','200 × this ÷ 60 is the worst-case match length shown to the player before they queue.'),
      num('battle_1v1.checkpoint_every','Checkpoint every N questions','Progress landmarks along the match bar. Pays nothing — it is what stops a 30-minute match feeling endless. 0 hides the marathon strip.'),
      num('battle_1v1.ads_every','Rewarded ad every N answers','0 disables the in-match ad beat. 20 over 200 questions = 10 beats, just under the daily governor cap. Low values are silently skipped by the governor rather than shown.'),
      num('battle_1v1.prep_seconds','Pre-match chat / prep seconds'),
      num('battle_1v1.cooldown_seconds','Cooldown after each match (seconds)')]},
    {name:'🏆 Winner', fields:[head('Winner reward'),
      num('battle_1v1.rewards.win.points','Points'), num('battle_1v1.rewards.win.wc','Waiz Cash','',"0.01"),
      num('battle_1v1.rewards.win.xp','XP')]},
    {name:'💤 Loser', fields:[head('Loser reward','Keeps a losing match from feeling wasted.'),
      num('battle_1v1.rewards.lose.points','Points'), num('battle_1v1.rewards.lose.wc','Waiz Cash','',"0.01"),
      num('battle_1v1.rewards.lose.xp','XP')]},
    {name:'🤝 Tie', fields:[head('Tie reward','Paid to both players.'),
      num('battle_1v1.rewards.tie.points','Points'), num('battle_1v1.rewards.tie.wc','Waiz Cash','',"0.01"),
      num('battle_1v1.rewards.tie.xp','XP')]},
    {name:'Power-ups', fields:[
      head('Freeze power-up'),
      chk('battle_1v1.freeze_enabled','Freeze enabled','Reaching the streak earns one Freeze to use on the opponent.'),
      num('battle_1v1.freeze_streak_needed','Correct-answer streak needed'),
      num('battle_1v1.freeze_duration_sec','Freeze duration (seconds)'),
      head('+Time ad button'),
      chk('battle_1v1.ad_time_bonus_enabled','+Time ad enabled','The player watches a rewarded ad for extra seconds on the current question.'),
      num('battle_1v1.ad_time_bonus_sec','Seconds added per ad')]}]},

 {id:'friends', icon:'🤝', name:'Send Points to Friends', desc:'Peer-to-peer point gifting limits.',
  note:'A straight gift with no fee. The transfer is atomic and balance-checked server-side, and both players get a points-history entry.',
  panes:()=>[{name:'Sending', fields:[
      chk('friends_send.enabled','Sending enabled','Shows the Send button in each confirmed friend row.'),
      num('friends_send.min_amount','Minimum points per send'),
      num('friends_send.max_amount','Maximum points per send')]}]},

 {id:'ranks', icon:'🏅', name:'Rank Ladder', desc:'XP needed for each rank, and what claiming it pays.',
  note:'FUNDING RULE. Ad income varies with player activity and feature-specific reward rules; Learnify caps each player at 200 ads a day (Ad Management). Use observed revenue and ad-view metrics instead of a cap-based estimate. The 2026-09-04 ladder costs 246,000 Points up to Cash Master and puts the remaining 1,000,000 behind Waiz Titan at 1,800,000 XP, roughly a six-year climb, so the big number is an aspiration rather than a payout line. RANK NEVER DROPS: raising a threshold cannot demote anyone who already earned that rank.',
  panes:()=>(cfg?.rank_tiers?Object.keys(cfg.rank_tiers):[]).map(k=>({
      name:(cfg.rank_tiers[k]?.name)||k,
      fields:[
        head(`${(cfg.rank_tiers[k]?.name)||k}`,'XP is CUMULATIVE lifetime XP, not per-rank. Thresholds must ascend — a value below the rank before it is pushed up on save.'),
        num(`rank_tiers.${k}.xp`,'XP required'),
        num(`rank_tiers.${k}.points`,'Points paid on claim'),
        num(`rank_tiers.${k}.cash`,'Waiz Cash paid on claim','Only becomes spendable through the Conversion Journey.',"0.01"),
      ]})),
 },

 {id:'holdrelease', icon:'🔓', name:'Held points release', desc:'What the daily mission and each completed ad or task release from points on hold.',
  note:'Converted points on hold come back a little at a time: once a day with the Daily Mission, and with each completed ad or AdsGram task (up to 3 ads, 3 tasks and 5 releases a day, 2 minutes apart). Since 2026-11-30 the amounts fit the ad income (3,000 ads ≈ $1); they used to be 500 each.',
  panes:()=>[{name:'Release', fields:[
      num('points_hold.mission','Daily mission release (Points)','Once a day.'),
      num('points_hold.ad','Release per completed ad or task (Points)','Each watch-ad or AdsGram task release.')]}]},

 {id:'invites', icon:'👥', name:'Invite milestones', desc:'Waiz Cash for reaching each number of qualified friends.',
  note:'A friend counts once they pass the invite guard and watch their own rewarded ads (Waiz Cash page). Each milestone is claimed once. Since 2026-11-30 the defaults are a tenth of the old ladder so a milestone fits the ads its friends bring (1,000 WC = $1).',
  panes:()=>[{name:'Milestones', fields:Object.keys(cfg?.invite_milestones||{}).map(t=>num(`invite_milestones.${t}`,`${Number(t).toLocaleString('en-US')} friends (Waiz Cash)`))}]},

 {id:'missions', icon:'⭐', name:'Daily Mission Rewards', desc:'What each completion tier pays out.',
  panes:()=>[1,2,3,4,5].map(t=>({name:`Tier ${t}`, fields:[
      head(`Tier ${t} · ${cfg?.missions?.[t]?.percent??'—'}% of daily stars`),
      num(`missions.${t}.points`,'Points'), num(`missions.${t}.exp`,'XP'),
      num(`missions.${t}.waiz_cash`,'Waiz Cash','',"0.01"),
      txt(`missions.${t}.label`,'Label shown in the app')]}))},
];

/* ---------- config path helpers ---------- */
const get=(o,p)=>p.split('.').reduce((a,k)=>(a==null?undefined:a[k]),o);
const set=(o,p,v)=>{const k=p.split('.');let n=o;
  for(let i=0;i<k.length-1;i++){if(n[k[i]]==null||typeof n[k[i]]!=='object')n[k[i]]={};n=n[k[i]];}
  n[k[k.length-1]]=v;};

/* ---------- grid ---------- */
function renderGrid(){
  $('rwGrid').innerHTML=SECTIONS.map(s=>`<button type="button" class="rw-card" data-rw-open="${s.id}">
      <span class="rw-ico">${s.icon}</span>
      <span class="rw-copy"><b>${esc(s.name)}</b><small>${esc(s.desc)}</small></span>
      <em>Edit</em></button>`).join('')
  +`<a class="rw-card" href="?page=waizearn-waiz-cash" style="text-decoration:none;color:inherit"><span class="rw-ico">💵</span>
      <span class="rw-copy"><b>Waiz Cash</b><small>1,000 WC = $1. Withdrawals from ₱30, the daily 5/5 set, the invite ladder and Convert all.</small></span>
      <em>Open</em></a>`
  +`<button type="button" class="rw-card" data-rw-bonus><span class="rw-ico">🎁</span>
      <span class="rw-copy"><b>Bonus Cards</b><small>Every card in the Bonus modal — task goals or download-with-proof.</small></span>
      <em id="cbCount">Open</em></button>`
  +`<button type="button" class="rw-card" data-rw-tricks><span class="rw-ico">💡</span>
      <span class="rw-copy"><b>Tricks &amp; Boost Points</b><small>Point-boosting guides and link cards shown in the mini app.</small></span>
      <em id="tkCount">Open</em></button>`;
  document.querySelectorAll('[data-rw-open]').forEach(b=>b.onclick=()=>openSection(b.dataset.rwOpen));
  document.querySelector('[data-rw-bonus]').onclick=()=>{loadBonuses();openM('cbModal');};
  document.querySelector('[data-rw-tricks]').onclick=()=>{loadTricks();openM('tkModal');};
}

/* ---------- section modal ---------- */
function fieldHTML(f){
  if(f.t==='head') return `<div class="rw-head"><b>${esc(f.label)}</b>${f.help?`<small>${esc(f.help)}</small>`:''}</div>`;
  if(f.t==='info') return `<div class="rw-readout"><span>${esc(f.label)}</span><b>${esc(f.value)}</b></div>`;
  const v=get(cfg,f.path);
  if(f.t==='chk') return `<label class="rw-check wide"><input type="checkbox" data-rw="${f.path}" data-type="chk" ${v?'checked':''}><span><b>${esc(f.label)}</b>${f.help?`<small>${esc(f.help)}</small>`:''}</span></label>`;
  if(f.t==='txt') return `<label class="rw-field wide"><span>${esc(f.label)}</span><input type="text" data-rw="${f.path}" data-type="txt" value="${esc(v??'')}">${f.help?`<small>${esc(f.help)}</small>`:''}</label>`;
  return `<label class="rw-field"><span>${esc(f.label)}</span><input type="number" step="${f.step||'1'}" data-rw="${f.path}" data-type="num" value="${Number(v??0)}">${f.help?`<small>${esc(f.help)}</small>`:''}</label>`;
}
function paneHTML(p,i){
  return `<div class="rw-pane" data-pane="${i}"${i?' hidden':''}><div class="rw-fields">${p.fields.map(fieldHTML).join('')}</div></div>`;
}
function selectTab(i){
  document.querySelectorAll('#rwPanes .rw-pane').forEach(p=>{p.hidden=Number(p.dataset.pane)!==i;});
  document.querySelectorAll('#rwTabs button').forEach(b=>b.classList.toggle('on',Number(b.dataset.tab)===i));
}
function openSection(id){
  const s=SECTIONS.find(x=>x.id===id); if(!s||!cfg)return; current=s;
  const panes=s.panes();
  $('rwModalTitle').textContent=s.name;
  $('rwModalNote').textContent=s.note||'';
  $('rwModalNote').hidden=!s.note;
  $('rwPanes').innerHTML=panes.map(paneHTML).join('');
  const tabs=$('rwTabs');
  tabs.hidden=panes.length<2;
  tabs.innerHTML=panes.length<2?'':panes.map((p,i)=>`<button type="button" data-tab="${i}" class="${i?'':'on'}">${esc(p.name)}</button>`).join('');
  tabs.querySelectorAll('button').forEach(b=>b.onclick=()=>selectTab(Number(b.dataset.tab)));
  $('rwPanes').oninput=(id==='quiz')?syncQuizMax:null;
  if(id==='quiz')syncQuizMax();
  $('rwMsg').textContent='';$('rwMsg').className='form-message';
  selectTab(0);
  openM('rwModal');
}
function syncQuizMax(){
  document.querySelectorAll('#rwPanes .rw-pane').forEach(p=>{
    const pc=p.querySelector('[data-rw$=".per_correct"]'), q=p.querySelector('[data-rw$=".questions"]');
    const outs=p.querySelectorAll('.rw-readout b');
    if(pc&&q&&outs.length>1)outs[1].textContent=(Number(pc.value||0)*Number(q.value||0)).toLocaleString()+' pts';
  });
}
$('rwForm').onsubmit=async e=>{
  e.preventDefault(); if(!cfg||!current)return;
  const msg=$('rwMsg'),btn=$('rwSave');
  // Only the top-level sections this modal actually edits are submitted, so a
  // save can never re-write a section the admin did not open.
  const merged=JSON.parse(JSON.stringify(cfg)); const touched=new Set();
  document.querySelectorAll('#rwPanes [data-rw]').forEach(el=>{
    const path=el.dataset.rw;
    touched.add(path.split('.')[0]);
    set(merged,path, el.dataset.type==='chk'?el.checked
                   : el.dataset.type==='txt'?el.value
                   : Number(el.value||0));
  });
  if(!touched.size){closeM('rwModal');return;}
  const payload={}; touched.forEach(k=>{payload[k]=merged[k];});
  msg.className='form-message'; msg.textContent='';
  const outcome=await WaizUX.run({
    trigger:btn,
    label:'Saving',done:'Rewards saved and live',fail:'Could not save these rewards',
    working:`${touched.size} setting${touched.size===1?'':'s'} changed`,
    task:async()=>{
      const j=await wz('save_reward_settings',{settings_json:JSON.stringify(payload)});
      if(!j.success)throw new Error(j.message||'Save failed.');
      // Re-read so derived values (max_points, clamped ranges) reflect reality.
      const fresh=await wz('get_reward_settings');
      cfg=(fresh.success&&fresh.config)?fresh.config:merged;
      normaliseCfg();
      return j;
    },
    after:()=>setTimeout(()=>closeM('rwModal'),700),
  });
  if(outcome.ok){msg.className='form-message success';msg.textContent=outcome.result?.message||'Saved and live.';}
  else if(outcome.error){msg.className='form-message error';msg.textContent=outcome.error.message;}
};
document.querySelectorAll('[data-rw-close]').forEach(b=>b.onclick=()=>closeM('rwModal'));

/* ---------- bonus cards ---------- */
function paintBonuses(){
  $('cbList').innerHTML=bonuses.length?bonuses.map((b,i)=>`<article class="rw-item">
      <span class="rw-item-art">${b.image?`<img src="${esc(asset(b.image))}" alt="" onerror="this.remove()">`:'🎁'}</span>
      <span class="rw-item-copy"><b>${esc(b.title||'Bonus')}</b><small>${esc(String(b.btype||'task').toUpperCase())} · ${Number(b.claim_count||0)} claimed${Number(b.pending_proofs||0)?` · ${Number(b.pending_proofs)} awaiting proof`:''}</small></span>
      <span class="rw-item-act"><span class="cloud-pill ${Number(b.active)?'connected':'failed'}">${Number(b.active)?'ACTIVE':'OFF'}</span>
        <button type="button" class="button ghost" data-cb-edit="${i}">Edit</button>
        <button type="button" class="button ghost danger-text" data-cb-del="${i}">Delete</button></span></article>`).join('')
    :`<p class="rw-empty">No bonus cards yet. The Bonus modal stays empty until you add one.</p>`;
  const c=$('cbCount'); if(c)c.textContent=`${bonuses.length} card${bonuses.length===1?'':'s'}`;
  document.querySelectorAll('[data-cb-edit]').forEach(b=>b.onclick=()=>openBonus(bonuses[Number(b.dataset.cbEdit)]));
  document.querySelectorAll('[data-cb-del]').forEach(b=>b.onclick=()=>{
    const x=bonuses[Number(b.dataset.cbDel)],card=b.closest('article, .panel');
    WaizUX.run({
      trigger:b,scope:card,
      label:'Deleting',done:'Bonus card deleted',fail:'Could not delete the bonus card',
      confirm:{
        tone:'danger',icon:'trash',kicker:'PERMANENT DELETE',
        title:`Delete “${x.title}”?`,
        message:'The card disappears from the bonus modal and the progress players built toward it is removed with it.',
        confirmText:'Delete bonus card',
        note:'Rewards already claimed stay credited.',
      },
      task:()=>WaizUX.legacyAction('delete_custom_bonus',{bonus_id:x.id}),
      after:async()=>{if(card)await WaizUX.exitElement(card);loadBonuses();},
    });
  });
}
async function loadBonuses(){
  const j=await wz('get_custom_bonuses');
  bonuses=Array.isArray(j.bonuses)?j.bonuses:[];
  if(!j.success)$('cbList').innerHTML=`<p class="rw-empty">${esc(j.message||'Could not load bonus cards.')}</p>`;
  else paintBonuses();
}
function cbTab(i){
  document.querySelectorAll('#cbForm .rw-pane').forEach(p=>{p.hidden=Number(p.dataset.pane)!==i;});
  document.querySelectorAll('#cbTabs button').forEach(b=>b.classList.toggle('on',Number(b.dataset.tab)===i));
}
function cbSyncType(){
  // The proof tab only applies to download cards.
  const dl=$('cbType').value==='download';
  $('cbPaldearn').disabled=!dl;
  if(!dl)$('cbPaldearn').checked=false;
  const proofTab=document.querySelector('#cbTabs button[data-tab="2"]');
  proofTab.hidden=!dl;
  if(!dl&&proofTab.classList.contains('on'))cbTab(0);
}
function renderBonusCards(){
  const box=$('cbInnerCards'); if(!box)return;
  box.innerHTML=bonusCards.length?bonusCards.map((card,i)=>`<article class="rw-item cb-inner-card">
    <span class="rw-item-art">${card.face?`<img src="${esc(asset(card.face))}" alt="">`:'🃏'}</span>
    <span class="rw-item-copy"><div class="rw-fields">
      <label class="rw-field"><span>Card layout</span><select data-cb-card-mode="${i}"><option value="post" ${(card.mode||'post')!=='link'?'selected':''}>Announcement layout</option><option value="link" ${(card.mode||'post')==='link'?'selected':''}>Link only</option></select></label>
      <label class="rw-field"><span>Card title</span><input data-cb-card-field="title" data-cb-card="${i}" maxlength="120" value="${esc(card.title||'')}"></label>
      <label class="rw-field"><span>Face image</span><input id="cbCardFace_${i}" type="file" accept="image/*"></label>
      ${(card.mode||'post')==='link'
        ? `<label class="rw-field wide"><span>Link HTTPS URL</span><input data-cb-card-field="button_url" data-cb-card="${i}" type="url" required placeholder="https://…" value="${esc(card.button_url||'')}"></label>`
        : `<label class="rw-field"><span>Button name <small>Optional</small></span><input data-cb-card-field="button_label" data-cb-card="${i}" maxlength="60" value="${esc(card.button_label||'')}"></label>
           <label class="rw-field wide"><span>Card text</span><textarea data-cb-card-field="text" data-cb-card="${i}" rows="2" maxlength="2000">${esc(card.text||'')}</textarea></label>
           <label class="rw-field"><span>Image or video</span><input id="cbCardMedia_${i}" type="file" accept="image/*,video/*"></label>
           <label class="rw-field wide"><span>Button HTTPS URL <small>Optional</small></span><input data-cb-card-field="button_url" data-cb-card="${i}" type="url" placeholder="https://…" value="${esc(card.button_url||'')}"></label>`}
    </div></span>
    <span class="rw-item-act"><button class="button ghost danger-text" type="button" data-cb-card-remove="${i}">Remove</button></span>
  </article>`).join(''):'<p class="rw-empty">No cards yet.</p>';
  box.querySelectorAll('[data-cb-card-field]').forEach(input=>input.oninput=()=>{const card=bonusCards[Number(input.dataset.cbCard)];if(card)card[input.dataset.cbCardField]=input.value;});
  box.querySelectorAll('[data-cb-card-mode]').forEach(input=>input.onchange=()=>{const card=bonusCards[Number(input.dataset.cbCardMode)];if(!card)return;card.mode=input.value==='link'?'link':'post';if(card.mode==='link'){card.text='';card.media='';}renderBonusCards();});
  box.querySelectorAll('[data-cb-card-remove]').forEach(button=>button.onclick=()=>{bonusCards.splice(Number(button.dataset.cbCardRemove),1);renderBonusCards();});
}
function openBonus(b){
  $('cbEditTitle').textContent=b?'Edit bonus card':'New bonus card';
  const v=(id,val)=>{$(id).value=val??'';};
  $('cbId').value=b?.id||0; $('cbType').value=b?.btype||'task';
  v('cbTitle',b?.title); v('cbDesc',b?.description);
  v('cbRwPts',b?.reward_points||0); v('cbRwWc',b?.reward_wc||0);
  v('cbRwTk',b?.reward_tickets||0);
  v('cbRwDisplay',b?.reward_display);
  v('cbRqInv',b?.req_invites||0); v('cbRqCor',b?.req_correct||0);
  v('cbRqFc',b?.req_friend_correct||0); v('cbRqWp',b?.req_weekly_points||0);
  v('cbDlUrl',b?.download_url); v('cbPromo',b?.promo_code); v('cbInstr',b?.instructions);
  v('cbExTitle',b?.example_title); v('cbExDesc',b?.example_desc);
  $('cbActive').checked=b?Number(b.active)!==0:true;
  $('cbPaldearn').checked=!!Number(b?.paldearn_enabled||0);
  $('cbAnim').checked=b?Number(b.animation_enabled)!==0:true;
  bonusCards=Array.isArray(b?.cards)?JSON.parse(JSON.stringify(b.cards)):[];renderBonusCards();
  $('cbImage').value=''; $('cbExMedia').value='';
  $('cbMsg').textContent=''; $('cbMsg').className='form-message';
  const f=$('cbForm');
  f.dataset.img=b?.image||''; f.dataset.exm=b?.example_media||''; f.dataset.exmt=b?.example_media_type||'';
  cbSyncType();
  // These are deliberately two different entry experiences. A new card begins
  // on Card (task-goals setup); an existing download card opens its Proof tab
  // so the URL, instructions and example proof are immediately editable.
  cbTab(b && b.btype==='download' ? 2 : 0);
  openM('cbEdit');
}
$('cbTabs').innerHTML=['Card','Reward &amp; goals','Proof'].map((n,i)=>`<button type="button" data-tab="${i}" class="${i?'':'on'}">${n}</button>`).join('');
$('cbTabs').querySelectorAll('button').forEach(b=>b.onclick=()=>cbTab(Number(b.dataset.tab)));
$('cbType').onchange=cbSyncType;
$('cbAdd').onclick=()=>openBonus(null);
$('cbInnerAdd').onclick=()=>{if(bonusCards.length>=8){$('cbMsg').className='form-message error';$('cbMsg').textContent='A bonus can have up to 8 inside-modal cards.';return;}bonusCards.push({mode:'post',face:'',title:'',text:'',media:'',media_type:'image',button_label:'',button_url:''});renderBonusCards();};
$('cbForm').onsubmit=async e=>{
  e.preventDefault();
  const m=$('cbMsg'); m.className='form-message'; m.textContent='Saving…';
  for(const card of bonusCards){
    const label=String(card.button_label||'').trim(),url=String(card.button_url||'').trim();
    if(card.mode==='link'&&!url){m.className='form-message error';m.textContent='Each link-only inside-modal card needs an HTTPS URL.';return;}
    if(card.mode!=='link'&&((!label)!==(!url))){m.className='form-message error';m.textContent='Each inside-modal card button needs both a name and an HTTPS URL.';return;}
    if(url&&!/^https:\/\//i.test(url)){m.className='form-message error';m.textContent='Inside-modal card buttons must use HTTPS URLs.';return;}
  }
  const fd=new FormData();
  if($('cbImage').files?.length)fd.append('image',$('cbImage').files[0]);
  if($('cbExMedia').files?.length)fd.append('example_media',$('cbExMedia').files[0]);
  fd.append('cards_json',JSON.stringify(bonusCards));
  bonusCards.forEach((card,i)=>{
    const face=$('cbCardFace_'+i),media=$('cbCardMedia_'+i);
    if(face?.files?.length)fd.append('card_face_'+i,face.files[0]);
    if(media?.files?.length)fd.append('card_media_'+i,media.files[0]);
  });
  const f=$('cbForm');
  const j=await wz('save_custom_bonus',{
    id:$('cbId').value, btype:$('cbType').value, title:$('cbTitle').value.trim(),
    description:$('cbDesc').value.trim(), image_existing:f.dataset.img||'',
    reward_points:$('cbRwPts').value, reward_wc:$('cbRwWc').value,
    reward_tickets:$('cbRwTk').value,
    reward_display:$('cbRwDisplay').value.trim(),
    req_invites:$('cbRqInv').value, req_correct:$('cbRqCor').value,
    req_friend_correct:$('cbRqFc').value, req_weekly_points:$('cbRqWp').value,
    download_url:$('cbDlUrl').value.trim(), promo_code:$('cbPromo').value.trim(),
    instructions:$('cbInstr').value.trim(), example_title:$('cbExTitle').value.trim(),
    example_desc:$('cbExDesc').value.trim(), example_media_existing:f.dataset.exm||'',
    example_media_type_existing:f.dataset.exmt||'',
    active:$('cbActive').checked?1:0, animation_enabled:$('cbAnim').checked?1:0,
    paldearn_enabled:$('cbPaldearn').checked?1:0
  },fd);
  if(!j.success){m.className='form-message error';m.textContent=j.message||'Save failed.';return;}
  closeM('cbEdit'); loadBonuses();
};
document.querySelectorAll('[data-cb-close]').forEach(b=>b.onclick=()=>closeM('cbModal'));
document.querySelectorAll('[data-cbe-close]').forEach(b=>b.onclick=()=>closeM('cbEdit'));

/* ---------- tricks ---------- */
function paintTricks(){
  $('tkList').innerHTML=tricks.length?tricks.map((t,i)=>`<article class="rw-item">
      <span class="rw-item-art">${t.card_mode==='link'?'🔗':'💡'}</span>
      <span class="rw-item-copy"><b>${esc(t.title)}</b><small>${esc(t.card_mode==='link'?(t.link_url||'Link card'):(t.short_desc||'Announcement post'))}</small></span>
      <span class="rw-item-act"><span class="cloud-pill ${Number(t.active)?'connected':'failed'}">${Number(t.active)?'LIVE':'OFF'}</span>
        <button type="button" class="button ghost" data-tk-edit="${i}">Edit</button>
        <button type="button" class="button ghost danger-text" data-tk-del="${i}">Delete</button></span></article>`).join('')
    :'<p class="rw-empty">No tricks yet.</p>';
  const c=$('tkCount'); if(c)c.textContent=`${tricks.length} trick${tricks.length===1?'':'s'}`;
  document.querySelectorAll('[data-tk-edit]').forEach(b=>b.onclick=()=>openTrick(tricks[Number(b.dataset.tkEdit)]));
  document.querySelectorAll('[data-tk-del]').forEach(b=>b.onclick=()=>{
    const t=tricks[Number(b.dataset.tkDel)],card=b.closest('article, .panel');
    WaizUX.run({
      trigger:b,scope:card,
      label:'Deleting',done:'Post deleted',fail:'Could not delete the post',
      confirm:{tone:'danger',icon:'trash',kicker:'PERMANENT DELETE',title:`Delete “${t.title}”?`,message:'The announcement post is removed from the app immediately.',confirmText:'Delete post'},
      task:()=>WaizUX.legacyAction('tricks_delete',{id:t.id}),
      after:async()=>{if(card)await WaizUX.exitElement(card);loadTricks();},
    });
  });
}
async function loadTricks(){
  const j=await wz('tricks_admin_list');
  tricks=Array.isArray(j.tricks)?j.tricks:[];
  if(!j.success)$('tkList').innerHTML=`<p class="rw-empty">${esc(j.message||'Could not load tricks.')}</p>`;
  else paintTricks();
}
function tkSyncMode(){
  const link=$('tkMode').value==='link';
  $('tkLinkWrap').hidden=!link;
  $('tkBlocksWrap').hidden=link;
  document.querySelectorAll('[data-tk-mode]').forEach(button=>button.classList.toggle('active',button.dataset.tkMode===(link?'link':'post')));
}
function renderTrickBlocks(){
  const box=$('tkBlockList');if(!box)return;
  const move=(i)=>`<span class="tk-block-tools"><button type="button" data-tk-move="${i}" data-tk-dir="-1" title="Move up">↑</button><button type="button" data-tk-move="${i}" data-tk-dir="1" title="Move down">↓</button><button type="button" data-tk-remove="${i}" title="Remove">✕</button></span>`;
  box.innerHTML=trickBlocks.length?trickBlocks.map((block,i)=>{
    const title=String(block.type||'').replace(/^./,c=>c.toUpperCase());
    let body='';
    if(block.type==='heading')body=`<input data-tk-block-field="text" data-tk-block="${i}" maxlength="160" value="${esc(block.text||'')}" placeholder="Section heading">`;
    else if(block.type==='text')body=`<textarea data-tk-block-field="text" data-tk-block="${i}" rows="3" maxlength="4000" placeholder="Paragraph text">${esc(block.text||'')}</textarea>`;
    else if(block.type==='button')body=`<input data-tk-block-field="text" data-tk-block="${i}" maxlength="80" value="${esc(block.text||'')}" placeholder="Button label"><input data-tk-block-field="href" data-tk-block="${i}" type="url" value="${esc(block.href||'')}" placeholder="https://…">`;
    else {const video=block.type==='video',preview=block.src?(video?`<video src="${esc(block.src)}" muted playsinline controls></video>`:`<img src="${esc(block.src)}" alt="">`):'<span class="rw-empty">No media yet.</span>';body=`<div class="tk-media-preview">${preview}</div><button type="button" class="button ghost" data-tk-upload="${i}">${block.src?'Replace media':'Upload image / video'}</button>`+(video?`<div class="tk-video-options"><label><input data-tk-video="autoplay" data-tk-block="${i}" type="checkbox" ${block.autoplay?'checked':''}> Autoplay</label><label><input data-tk-video="loop" data-tk-block="${i}" type="checkbox" ${block.loop?'checked':''}> Loop</label><label><input data-tk-video="controls" data-tk-block="${i}" type="checkbox" ${block.controls===undefined||block.controls?'checked':''}> Controls</label></div>`:'');}
    return `<article class="rw-item tk-block"><span class="rw-item-copy"><div class="tk-block-head"><b>${title}</b>${move(i)}</div><div class="tk-block-body">${body}</div></span></article>`;
  }).join(''):'<p class="rw-empty">No blocks yet. Add a heading or text below.</p>';
  box.querySelectorAll('[data-tk-block-field]').forEach(input=>input.oninput=()=>{const block=trickBlocks[Number(input.dataset.tkBlock)];if(block)block[input.dataset.tkBlockField]=input.value;});
  box.querySelectorAll('[data-tk-video]').forEach(input=>input.onchange=()=>{const block=trickBlocks[Number(input.dataset.tkBlock)];if(block)block[input.dataset.tkVideo]=input.checked?1:0;});
  box.querySelectorAll('[data-tk-move]').forEach(button=>button.onclick=()=>{const i=Number(button.dataset.tkMove),to=i+Number(button.dataset.tkDir);if(to<0||to>=trickBlocks.length)return;[trickBlocks[i],trickBlocks[to]]=[trickBlocks[to],trickBlocks[i]];renderTrickBlocks();});
  box.querySelectorAll('[data-tk-remove]').forEach(button=>button.onclick=()=>{trickBlocks.splice(Number(button.dataset.tkRemove),1);renderTrickBlocks();});
  box.querySelectorAll('[data-tk-upload]').forEach(button=>button.onclick=()=>{trickUploadIndex=Number(button.dataset.tkUpload);$('tkMediaUpload').click();});
}
function openTrick(t){
  $('tkEditTitle').textContent=t?'Edit trick':'New trick';
  $('tkId').value=t?.id||0;
  $('tkMode').value=(t?.card_mode==='link')?'link':'post';
  $('tkTitle').value=t?.title||''; $('tkShort').value=t?.short_desc||'';
  $('tkLink').value=t?.link_url||'';
  trickBlocks=t&&Array.isArray(t.blocks)?JSON.parse(JSON.stringify(t.blocks)):[];renderTrickBlocks();
  $('tkActive').checked=t?Number(t.active)!==0:true;
  $('tkMsg').textContent=''; $('tkMsg').className='form-message';
  tkSyncMode(); openM('tkEdit');
}
document.querySelectorAll('[data-tk-mode]').forEach(button=>button.onclick=()=>{$('tkMode').value=button.dataset.tkMode==='link'?'link':'post';tkSyncMode();});
document.querySelectorAll('[data-tk-add]').forEach(button=>button.onclick=()=>{const type=button.dataset.tkAdd,block={type};if(type==='video')Object.assign(block,{autoplay:0,loop:0,controls:1});trickBlocks.push(block);renderTrickBlocks();});
$('tkMediaUpload').onchange=async e=>{const file=e.target.files?.[0],index=trickUploadIndex;e.target.value='';if(!file||index===null||!trickBlocks[index])return;const m=$('tkMsg');m.className='form-message';m.textContent='Uploading media…';const fd=new FormData();fd.append('file',file);const j=await wz('upload_announcement_media',{},fd);if(!j.success){m.className='form-message error';m.textContent=j.message||'Media upload failed.';return;}const block=trickBlocks[index];block.src=j.url;block.type=j.kind==='video'?'video':'image';if(block.type==='video')Object.assign(block,{autoplay:block.autoplay?1:0,loop:block.loop?1:0,controls:block.controls===undefined?1:block.controls?1:0});trickUploadIndex=null;m.textContent='Media uploaded.';renderTrickBlocks();};
$('tkAdd').onclick=()=>openTrick(null);
$('tkForm').onsubmit=async e=>{
  e.preventDefault();
  const m=$('tkMsg'); m.className='form-message';
  const mode=$('tkMode').value==='link'?'link':'post';
  if(mode==='link'&&!$('tkLink').value.trim()){m.className='form-message error';m.textContent='Link-only cards need a URL.';return;}
  m.textContent='Saving…';
  const j=await wz('tricks_save',{
    id:$('tkId').value, title:$('tkTitle').value.trim(), short_desc:$('tkShort').value.trim(),
    card_mode:mode, link_url:$('tkLink').value.trim(),
    blocks:JSON.stringify(mode==='link'?[]:trickBlocks), active:$('tkActive').checked?1:0});
  if(!j.success){m.className='form-message error';m.textContent=j.message||'Save failed.';return;}
  closeM('tkEdit'); loadTricks();
};
document.querySelectorAll('[data-tk-close]').forEach(b=>b.onclick=()=>closeM('tkModal'));
document.querySelectorAll('[data-tke-close]').forEach(b=>b.onclick=()=>closeM('tkEdit'));

document.addEventListener('keydown',e=>{
  if(e.key!=='Escape')return;
  const open=[...document.querySelectorAll('.rw-modal.open')].pop();
  if(open)closeM(open.id);
});

/* ---------- boot ---------- */
function normaliseCfg(){
  // The cash-bonus editor addresses three fixed tiers, so make sure they exist.
  cfg.quiz_cash_bonus=cfg.quiz_cash_bonus||{};
  const tiers=Array.isArray(cfg.quiz_cash_bonus.tiers)?cfg.quiz_cash_bonus.tiers.slice():[];
  while(tiers.length<3)tiers.push({amount:0,required:0});
  cfg.quiz_cash_bonus.tiers=tiers;
}
(async()=>{
  const j=await wz('get_reward_settings');
  if(!j.success||!j.config){
    $('rwGrid').innerHTML=`<div class="notice danger">${esc(j.message||'Could not load reward settings.')}</div>`;
    $('rwBadge').textContent='ERROR'; $('rwBadge').className='badge danger'; return;
  }
  cfg=j.config; normaliseCfg();
  $('rwBadge').textContent='LIVE';
  renderGrid(); loadBonuses(); loadTricks();
})();
})();
</script>

// Strings for views/account.js (Help & support, Settings, Watch Lounge, Other apps).
const base={
 en:{
  hp_how:'How Pald Earn works',hp_tour_sub:'4 steps · watch the 30-second tutorial',hp_contact_sub:'Send a message — the reply appears here',hp_s1:'Play games',hp_s1d:'Earn Points, Irons and XP in eight short games.',hp_s2:'Convert',hp_s2d:'Change Points to Gold, then Gold to Blue.',hp_s3:'Join the league',hp_s3d:'Earn stars, climb from D5 to A1 and compete each month.',hp_s4:'Withdraw',hp_s4d:'Send Blue to GCash, Maya, PayPal or TON from 100 Blue ($1).',
  hp_topics:'Help topics',hp_t_energy:'Energy',hp_t_energy_sub:'Refills, energy ads and Practice',hp_t_rank:'Rankings',hp_t_rank_sub:'Entry, scores, ties and prizes',hp_t_levels:'Levels',hp_t_levels_sub:'XP, level goals and benefits',hp_t_goals:'Goals & check-in',hp_t_goals_sub:'Daily, weekly and the 7-day tray',
  hp_t_money:'Money & withdrawals',hp_t_money_sub:'Rates, minimums and statuses',hp_t_piggy:'Piggy Boink',hp_t_piggy_sub:'Teams, qualifying and shares',hp_t_invite:'Invites',hp_t_invite_sub:'The 3% bonus and what counts',hp_t_lounge:'Watch Lounge',hp_t_lounge_sub:'Optional ads and limits',hp_t_privacy:'Privacy & safety',hp_t_privacy_sub:'What we store and what we never ask',
  hp_p1:'We store what the app needs',hp_p1d:'Your Telegram ID and name, progress, balances and payout details you save.',hp_p2:'Payout details are encrypted',hp_p2d:'Only masked values are shown. Past requests keep the details they were sent with.',hp_p3:'We never ask for secrets',hp_p3d:'No passwords, PINs, private keys or recovery phrases, ever.',
  hp_contact:'Contact support',hp_subject:'Subject',hp_message:'Message',hp_message_ph:'Tell us what happened, with dates or request numbers if you have them.',hp_send:'Send to support',hp_sent:'Message sent. We reply here.',hp_tickets:'Your messages',hp_reply:'Support',hp_status_open:'Open',hp_status_answered:'Answered',hp_status_closed:'Closed',
  st_look:'Look',st_theme:'Theme',st_theme_system:'Auto',st_theme_light:'Light',st_theme_dark:'Dark',st_motion:'Motion',st_motion_sub:'Animations and effects',st_motion_system:'Follow device',st_motion_reduce:'Reduce',st_motion_full:'Full',
  st_feel:'Sound & touch',st_sound:'Game sound',st_sound_sub:'Short sounds during games',st_haptics:'Vibration',st_haptics_sub:'Where your phone supports it',
  st_region_title:'Language & region',st_community:'Community',st_cashouts_sub:'Proof of payouts · Telegram channel',st_language:'Language',st_country:'Region',st_currency:'Show money in',st_fx_note:'Local money amounts are estimates from a dated exchange rate. Your balances never change with the display currency.',st_saved:'Saved',
  lounge:'Watch Lounge',other_apps:'Other apps',
  lw_points:'Rewarded ad',lw_points_sub:'+25 Points once both videos are confirmed · 1 ad = Monetag + AdsGram.',lw_watch:'Watch ad',lw_energy:'Energy ad',lw_energy_sub:'+1 energy · {a}/{b} used today',lw_get_energy:'Get energy',
  lw_no_ads:'No ad ready. Try again later.',lw_cap:'You used all ad tries for today. They reset at midnight (Asia/Manila).',lw_cool:'Next ad in {n}s.',
  lw_left:'ad tries left today',lw_between:'between ads',lw_per_ad:'Points per confirmed ad',lw_honest:'Watching ordinary videos or scrolling never adds Points. Rewards are added only after the ad network confirms the ad.',
  lw_how:'How Watch Lounge works',lw_h1:'Choose an available ad',lw_h1d:'It is always optional and uses no game energy.',lw_h2:'Watch both videos to the end',lw_h2d:'One tap plays 2 videos — Monetag, then AdsGram — and counts as 1 ad. Closing early or no ad being available never costs you anything.',lw_h4:'+1,000 global ranking score',lw_h4d:'Every confirmed ad also lifts your global ranking and grows this week’s prize pool.',lw_h3:'Get your reward once',lw_h3d:'+25 Points, added once both videos are confirmed.',
  lw_r_limits:'Limits',lw_r1:'All ad offers share {n} tries a day, with {s} seconds between ads.',lw_r2:'If a confirmation is delayed, your reward is kept and added when it arrives.',lw_r3:'Watch Lounge rounds never count for rankings.',
  ap_none:'No other apps right now',ap_open:'Open',ap_note_bot:'Opens the app’s Telegram bot. Your Pald Earn progress stays saved.',ap_note:'Other Waiz apps open in this window. Your Pald Earn progress stays saved.',
 },
 fil:{hp_how:'Paano gumagana ang Pald Earn',st_community:'Komunidad',st_cashouts_sub:'Patunay ng mga payout · Telegram channel',hp_tour_sub:'4 hakbang · panoorin ang 30-segundong tutorial',hp_contact_sub:'Magpadala ng mensahe — dito lalabas ang sagot',hp_s1:'Maglaro',hp_s2:'Mag-convert',hp_s3:'Sumali sa league',hp_s4:'Mag-withdraw',hp_contact:'Kontakin ang support',hp_send:'Ipadala',st_theme:'Tema',st_language:'Wika',st_sound:'Tunog ng laro',st_haptics:'Vibration',st_saved:'Na-save',lw_watch:'Manood ng ad',lw_get_energy:'Kumuha ng energy',lw_no_ads:'Walang ad ngayon. Subukan ulit mamaya.'},
 id:{hp_how:'Cara kerja Pald Earn',st_theme:'Tema',st_language:'Bahasa',st_saved:'Tersimpan',lw_watch:'Tonton iklan'},
 th:{hp_how:'Pald Earn ทำงานอย่างไร',st_theme:'ธีม',st_language:'ภาษา',st_saved:'บันทึกแล้ว',lw_watch:'ดูโฆษณา'},
 ms:{hp_how:'Cara Pald Earn berfungsi',st_theme:'Tema',st_language:'Bahasa',st_saved:'Disimpan',lw_watch:'Tonton iklan'},
};
// 2026-10-31: outside the Philippines the payout methods are PayPal and TON, and the amount shows in the player's money.
const account31={
 en:{hp_s4d_intl:'Send Blue to PayPal or TON from 100 Blue ({v}).'},
 fil:{hp_s4d_intl:'Ipadala ang Blue sa PayPal o TON mula 100 Blue ({v}).'},
 id:{hp_s4d_intl:'Kirim Blue ke PayPal atau TON mulai 100 Blue ({v}).'},
 th:{hp_s4d_intl:'ส่ง Blue ไปที่ PayPal หรือ TON ตั้งแต่ 100 Blue ({v})'},
 ms:{hp_s4d_intl:'Hantar Blue ke PayPal atau TON bermula 100 Blue ({v}).'},
};
for(const [lang,strings] of Object.entries(account31))base[lang]=Object.assign(base[lang]||{},strings);
// 2026-11-15: Settings › Tutorial replays the first-run "How to earn" tour (shared/app-tour.js).
const account1115={
 en:{st_tutorial:'Tutorial',st_tutorial_sub:'How to earn · short videos'},
 fil:{st_tutorial:'Tutorial',st_tutorial_sub:'Paano kumita · maiikling video'},
 id:{st_tutorial:'Tutorial',st_tutorial_sub:'Cara menghasilkan · video singkat'},
 th:{st_tutorial:'บทแนะนำ',st_tutorial_sub:'วิธีหารายได้ · วิดีโอสั้น'},
 ms:{st_tutorial:'Tutorial',st_tutorial_sub:'Cara menjana · video pendek'},
};
for(const [lang,strings] of Object.entries(account1115))base[lang]=Object.assign(base[lang]||{},strings);
// 2026-11-26: Settings › Notifications — @paldearn_bot's automatic updates on/off (on by default).
const account1126={
 en:{st_bot_updates:'Bot updates',st_bot_updates_sub:'Raffle, rankings and events from @paldearn_bot',st_bot_updates_on:'Notifications on',st_bot_updates_off:'Notifications off · receipts still arrive'},
 fil:{st_bot_updates:'Mga update ng bot',st_bot_updates_sub:'Raffle, ranking at mga event mula sa @paldearn_bot',st_bot_updates_on:'Naka-on ang notifications',st_bot_updates_off:'Naka-off ang notifications · darating pa rin ang mga resibo'},
 id:{st_bot_updates:'Pembaruan bot',st_bot_updates_sub:'Raffle, peringkat, dan acara dari @paldearn_bot',st_bot_updates_on:'Notifikasi aktif',st_bot_updates_off:'Notifikasi nonaktif · tanda terima tetap dikirim'},
 th:{st_bot_updates:'อัปเดตจากบอท',st_bot_updates_sub:'ลุ้นรางวัล อันดับ และกิจกรรมจาก @paldearn_bot',st_bot_updates_on:'เปิดการแจ้งเตือนแล้ว',st_bot_updates_off:'ปิดการแจ้งเตือนแล้ว · ยังได้รับใบเสร็จ'},
 ms:{st_bot_updates:'Kemas kini bot',st_bot_updates_sub:'Cabutan bertuah, kedudukan dan acara daripada @paldearn_bot',st_bot_updates_on:'Pemberitahuan dihidupkan',st_bot_updates_off:'Pemberitahuan dimatikan · resit tetap dihantar'},
};
for(const [lang,strings] of Object.entries(account1126))base[lang]=Object.assign(base[lang]||{},strings);
export default base;

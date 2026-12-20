// Spin Wheel strings (2026-10-29). Short labels: the page leans on icons.
const base={
 en:{wh_title:'Spin Wheel',wh_spin:'Spin',wh_spin_n:'Spin · {n}',wh_spinning:'Spinning…',wh_get:'Get a ticket',wh_tickets:'Tickets',wh_ticket:'Ticket',wh_big_in:'Big in {n}',wh_big_now:'Big reward next!',wh_guarantee:'Guarantee',
  wh_jackpot:'Jackpot',wh_live:'LIVE',
  wh_next:'Ticket {n}/10',wh_watch:'Watch',wh_next_in:'Next ad in {t}',wh_r_l4:'One wheel ad every {m} min (one tap = Monetag + AdsGram), counted from your last finished ad.',wh_watch_n:'Watch · {a}/{b}',wh_today:'{a}/{b} today',wh_done_today:'Video tickets done today',wh_pair:'1 ad = Monetag + AdsGram',
  wh_daily:'Daily goals',wh_weekly:'Weekly goals',wh_claimed:'Claimed',wh_ready:'Ready',
  wh_tab_top:'Top 3 days',wh_tab_wins:'Wins',wh_tab_odds:'Odds',wh_tab_mine:'Mine',
  wh_ends:'Ends in {t}',wh_spins:'spins',wh_chance:'chance',wh_you:'You',wh_no_spins:'No spins yet in this window. Be the first!',wh_no_wins:'Wins will appear here.',wh_no_mine:'Your spins will appear here.',
  wh_last_draw:'{name} won {p} · {s} of {t} spins',wh_excluded:'test account · not in the draw',wh_draw_rule:'At the end of each 3 days, a live jackpot is drawn among spinners — 1 chance per spin.',
  wh_odds_note:'Default prize percentages are shown. Actual chances may vary.',wh_guar_note:'A big reward (3 Blue or more) is guaranteed within every {n} spins.',
  wh_won:'You won!',wh_jackpot_won:'JACKPOT!',wh_guaranteed:'Guaranteed reward',wh_again:'Spin again',wh_redeem_now:'Redeem now',wh_close:'Nice',
  wh_need_ticket:'You need a ticket to spin.',wh_ticket_added:'+1 ticket!',wh_video_ok:'Ad counted',wh_checking:'Checking your video…',wh_not_confirmed:'The video was not confirmed. Nothing was used.',
  wh_resting:'The wheel is resting. Please check back soon.',
  wh_h1:'Watch videos for tickets',wh_h1d:'1 ad = a Monetag video + an AdsGram video. 10 tickets need 30 ads (1, 2, 2, 4, 2 … ).',wh_h2:'Goals give tickets',wh_h2d:'Daily goals +1 · weekly goals +5.',
  wh_h3:'Spin to win',wh_h3d:'Most spins give 250 Points. Gold, 100 Iron, Blue and MLBB prizes are rarer — default percentages are shown in Odds.',
  wh_h4:'Big reward in 10 spins',wh_h4d:'After 9 small prizes in a row, the 10th spin pays 3 Blue.',wh_h5:'Blue Jackpot',wh_h5d:'Check the displayed jackpot and default percentages. Land on the jackpot to win, or take part in the 3-day draw.',
  wh_r_limits:'Limits',wh_r_l1:'Up to {n} video tickets a day (resets 00:00 Manila).',wh_r_l2:'One spin uses one ticket. Tickets never expire.',wh_r_l3:'Wheel videos never use your 15 optional ad tries.',
  wh_r_fair:'Draw records',wh_r_f3:'Every spin stores its random seed; draws record theirs too.'},
 fil:{wh_title:'Spin Wheel',wh_spin:'Iikot',wh_spin_n:'Iikot · {n}',wh_spinning:'Umiikot…',wh_get:'Kumuha ng ticket',wh_tickets:'Tickets',wh_big_in:'Malaki sa {n}',wh_big_now:'Malaking premyo na!',
  wh_jackpot:'Jackpot',wh_live:'LIVE',
  wh_odds_note:'Default na porsyento ng bawat premyo ang ipinapakita. Maaaring mag-iba ang aktuwal na tsansa.',
  wh_next:'Ticket {n}/10',wh_watch:'Manood',wh_next_in:'Susunod na ad sa {t}',wh_r_l4:'Isang wheel ad bawat {m} minuto (isang tap = Monetag + AdsGram), mula sa huling natapos na ad mo.',wh_today:'{a}/{b} ngayon',wh_done_today:'Tapos na ang video tickets ngayong araw',wh_pair:'1 ad = Monetag + AdsGram',
  wh_daily:'Daily goals',wh_weekly:'Weekly goals',wh_claimed:'Nakuha na',wh_ready:'Handa na',
  wh_tab_top:'Top 3 araw',wh_tab_wins:'Panalo',wh_tab_odds:'Tsansa',wh_tab_mine:'Akin',wh_ends:'Matatapos sa {t}',wh_you:'Ikaw',
  wh_won:'Nanalo ka!',wh_jackpot_won:'JACKPOT!',wh_again:'Iikot ulit',wh_redeem_now:'I-redeem',wh_close:'Ayos',wh_need_ticket:'Kailangan mo ng ticket para umikot.',wh_ticket_added:'+1 ticket!',
  wh_h1:'Manood para sa tickets',wh_h1d:'1 ad = isang Monetag video + isang AdsGram video. 10 tickets = 30 ads.',wh_h2:'May tickets din ang goals',wh_h2d:'Daily goals +1 · weekly goals +5.',
  wh_h3:'Iikot para manalo',wh_h3d:'Kadalasan 250 Points. Mas bihira ang Gold, 100 Iron, Blue at MLBB.',wh_h4:'Malaki sa loob ng 10',wh_h4d:'Pagkatapos ng 9 na maliit, 3 Blue ang ika-10.',wh_h5:'Blue Jackpot',wh_h5d:'Tingnan ang jackpot at default na porsyento. Tumapat sa jackpot para manalo, o sumali sa bunutan tuwing 3 araw.',wh_r_fair:'Talaan ng bunutan'},
};
// 2026-10-31: the next ticket as one plain line — "Watch ads 1/2 = +1 ticket".
const wheel31={en:{wh_eq_ads:'Watch ads {a}/{b}'},fil:{wh_eq_ads:'Manood ng ads {a}/{b}'},id:{wh_eq_ads:'Tonton iklan {a}/{b}'},th:{wh_eq_ads:'ดูโฆษณา {a}/{b}'},ms:{wh_eq_ads:'Tonton iklan {a}/{b}'}};
for(const [lang,strings] of Object.entries(wheel31))base[lang]=Object.assign(base[lang]||{},strings);
export default base;

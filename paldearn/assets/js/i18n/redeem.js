// Redeem with Blue (2026-10-29): Cash, MLBB, CODM, Roblox.
const base={
 en:{rd_title:'Redeem',rd_only_blue:'Only Blue can be redeemed',rd_blue:'Blue',rd_on_hold:'On hold',rd_history:'Redeem history',rd_payouts_sub:'Proof of payouts · Telegram channel',rd_cat_cash:'Cash',rd_cat_mlbb:'MLBB',rd_cat_codm:'CODM',rd_cat_roblox:'Roblox',
  rd_need:'Need {n} more',rd_redeem_for:'Redeem · {n}',rd_pick_dest:'Send to',rd_add_dest:'Add payout details',rd_review:'Review',rd_no_dest:'Add GCash, Maya, PayPal or TON details first.',
  rd_mlbb_id:'MLBB ID',rd_mlbb_zone:'Server',rd_mlbb_confirm:'Type your ID again',rd_mlbb_accept:'My ID and server are correct. Wrong IDs cannot be refunded.',rd_mlbb_where:'Find it in MLBB: tap your avatar — the number is your ID, the one in brackets is your server. Example: 12345678 (1234).',
  rd_mlbb_match:'IDs match',rd_mlbb_nomatch:'IDs do not match',
  rd_email:'E-mail',rd_email_confirm:'Type your e-mail again',rd_email_note:'Make sure your e-mail address is correct, we will use it to deliver your voucher code.',
  rd_rbx_how:'Receive as',rd_rbx_gcash:'GCash',rd_rbx_load:'Mobile load',rd_rbx_number:'Mobile number',rd_rbx_name:'GCash account name',rd_rbx_network:'SIM network',rd_rbx_note:'We send the amount as GCash or load. Use it to buy Robux in the Roblox app with Google Play or App Store.',
  rd_sent:'Request sent',rd_sent_sub:'{item} is in the review queue. You will get a notification when it is approved.',rd_steps:'How to use it',
  rd_codm_steps:['Go to the Top-Up Site: Open your browser and go to the Garena Topup Center.','Select the Game: Choose Call of Duty: Mobile - Garena from the game list.','Log In: Sign in using the account method linked to your CODM game account (Garena account or Facebook).','Enter the Code: Select Garena Prepaid Card or Shell redemption option, input your 16-digit voucher PIN, and click Confirm.','Check CODM: Open Call of Duty: Mobile on your device to see your credited COD Points (CP).'],
  rd_rbx_steps_title:'In-App Purchase (iOS / Android / Samsung):',rd_rbx_steps:['Open the Roblox app and tap the Robux icon near the top right.','Select your desired Robux package (e.g., 40 Robux, 80 Robux, or larger bundles).','Complete the transaction using linked payment methods in your app store account (such as credit/debit cards, GCash via Google Play/App Store, or mobile carrier billing).'],
  rd_mlbb_steps:['We top up your MLBB account after approval.','Open MLBB to see your Diamonds, Weekly Diamond Pass or Starlight.'],
  rd_s_requested:'In queue',rd_s_under_review:'In review',rd_s_approved:'Approved',rd_s_processing:'Sending',rd_s_paid:'Paid',rd_s_delivered:'Delivered',rd_s_failed:'Failed',rd_s_rejected:'Declined · refunded',rd_s_cancelled:'Cancelled · refunded',rd_s_refunded:'Refunded',
  rd_none:'No redeems yet',rd_none_sub:'Your redeems appear here.',rd_ref:'Reference',rd_to:'To',rd_used:'Used',rd_cancel:'Cancel request',rd_cancel_q:'Cancel this request?',rd_cancel_d:'The held Blue returns to your balance.',
  rd_rules:'Rules',rd_r1:'1 Blue = US$0.01. Cash starts at $1 (100 Blue){ph}.',rd_r2:'Blue is held while a request is reviewed; a declined request returns it.',rd_r3:'Game items arrive after approval. Double-check IDs and e-mails — wrong details cannot be refunded.',rd_r4:'Convert Points → Gold → Blue in Wallet.',
  rd_how:'How redeem works',rd_h1:'Earn Blue',rd_h1d:'Convert Gold to Blue in Wallet, or win Blue on the wheel.',rd_h2:'Pick a reward',rd_h2d:'Cash, MLBB Diamonds, CODM Shells or Robux.',rd_h3:'Send your details',rd_h3d:'Payout details, MLBB ID, e-mail or GCash/load number.',rd_h4:'Approved & delivered',rd_h4d:'Track every request in Redeem history.'},
 fil:{rd_title:'Redeem',rd_only_blue:'Blue lang ang pwedeng i-redeem',rd_on_hold:'Naka-hold',rd_history:'Redeem history',rd_payouts_sub:'Patunay ng mga payout · Telegram channel',rd_need:'Kulang ng {n}',rd_redeem_for:'I-redeem · {n}',rd_pick_dest:'Ipadala sa',rd_add_dest:'Magdagdag ng payout details',rd_review:'Suriin',
  rd_mlbb_confirm:'I-type ulit ang ID',rd_mlbb_accept:'Tama ang ID at server ko. Hindi na maibabalik kapag mali ang ID.',rd_mlbb_match:'Magkatugma',rd_mlbb_nomatch:'Hindi magkatugma',rd_email_confirm:'I-type ulit ang e-mail',
  rd_sent:'Naipadala ang request',rd_sent_sub:'Nasa review queue na ang {item}.',rd_steps:'Paano gamitin',rd_none:'Wala pang redeem',rd_cancel:'I-cancel ang request'},
};
// 2026-10-31: outside the Philippines the cash payout methods are PayPal and TON.
const redeem31={
 en:{rd_no_dest_intl:'Add your PayPal or TON details first.'},
 fil:{rd_no_dest_intl:'Idagdag muna ang PayPal o TON details mo.'},
 id:{rd_no_dest_intl:'Tambahkan detail PayPal atau TON-mu dulu.'},
 th:{rd_no_dest_intl:'เพิ่มรายละเอียด PayPal หรือ TON ของคุณก่อน'},
 ms:{rd_no_dest_intl:'Tambah butiran PayPal atau TON anda dahulu.'},
};
for(const [lang,strings] of Object.entries(redeem31))base[lang]=Object.assign(base[lang]||{},strings);
export default base;

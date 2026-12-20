/* Waiz Promoters Mini App (2026-11-19). Vanilla, one file, no framework: low-end phones open it fast.
   Screens: Home · Clips · Invite · Wallet (each fits one screen; long lists scroll inside their card) + bottom sheets. */
(function () {
  'use strict';
  var BOOT = {};
  try { BOOT = JSON.parse(document.getElementById('pm-boot').textContent || '{}'); } catch (e) {}
  var tg = window.Telegram && window.Telegram.WebApp;
  var app = document.getElementById('app');
  var S = { token: '', me: null, tab: 'home', lang: 'en', clips: null, invite: null, wallet: null, stats: null, gallery: null,
    clipSeg: 'mine', walletSeg: 'income', counted: false, pollT: 0, homeT: 0, sheetClose: null };

  /* ------------------------------------------------------------------ words */
  var L = {
    en: {
      tab_home: 'Home', tab_clips: 'Clips', tab_invite: 'Invite', tab_wallet: 'Wallet',
      total: 'Total earned', available: 'Available', hold: 'On hold', withdrawn: 'Withdrawn', live: 'Earning now', today: 'today',
      next_payout: 'Next payout', of: 'of', tiktok_views: 'TikTok views', invites: 'Invites', you_earn: 'You earn',
      sleep_t: 'Earn up to {v}', sleep_s: 'even while you sleep — your friends’ ads keep paying you',
      daily: 'Daily', weekly: 'Weekly', invite_n: 'Invite {n} friends', more: '{n} more', resets: 'Resets at midnight',
      claim: 'Claim', claimed: 'Claimed', friends_ab: '{a} / {b} friends', mon_sun: 'Mon–Sun',
      goals: 'Your goals', goals_note: 'The daily goal resets at midnight and the weekly goal every Monday (Manila time). Claim each one once it is reached.',
      connect_tt: 'Connect TikTok', settings: 'Settings', build_btn: '$100 · Build your own app/game', build_btn_s: 'Contact support · request to build your idea', build_title: 'Build your own app or game', build_price: 'US$100 to build it', build_down: 'Down payment: $50 (half) to start', build_ads: 'Your app or game earns from ads — AdsGram, RichAds and Monetag — paid every 15 to 30 days, all year.', build_how: 'Inquire now: describe your idea and add photos if you like. The team reviews it and gives you a Telegram contact to start.', build_ph: 'Describe your app or game idea…', build_photos: 'Add photos (optional, up to 4)', build_send: 'Send a message', build_sent: 'Sent — the team will answer here and in the bot.', build_pending: 'Your request is with the team. You will get an answer here and in the bot.', build_ok: 'Approved — contact {c} on Telegram to start.', build_contact: 'Contact {c}', build_no: 'Not approved this time.', build_again: 'You can send a new request below.', build_short: 'Describe your idea (at least 10 characters).', build_too_many: 'Up to 4 photos.', build_bad_photo: 'One photo could not be read — choose a PNG, JPG or WebP image.', build_remove: 'Remove photo', language: 'Language', currency: 'Show money in', notifications: 'Bot notifications',
      how: 'How it works', member_since: 'Member since {d}',
      clips_t: 'TikTok clips', submit_clip: 'Submit a clip', my_clips: 'My clips', top_clips: 'Top clips',
      r_account: 'Your verified account', r_bio: 'Apps.WaizEarn.com in bio', r_rate: '{v} views = $1', r_age: 'Posted ≤ {d} days',
      no_clips: 'No clips yet. Post a TikTok about Waiz Earn, then submit its link.', no_top: 'Approved clips appear here — watch and learn the style.',
      st_review: 'In review', st_approved: 'Approved', st_declined: 'Declined', st_recount: 'Recount', views: 'views',
      verify_t: 'Prove it’s your TikTok', verify_s: 'Put your code in your TikTok bio — we read it automatically.',
      verify_btn: 'Verify my TikTok', step1: 'Copy your code', step2: 'Paste it in your TikTok bio', step2s: 'TikTok › Profile › Edit profile › Bio › Save',
      step3: 'Your TikTok username', handle_ph: '@username or profile link', check_bio: 'Check my bio', copy: 'Copy', copied: 'Copied',
      reviewing: 'Checking @{h}…', reviewing_s: 'TikTok can take about 3 minutes to show a new bio. We keep checking for 30 minutes — even if you close the app.',
      admin_s: 'We could not read it in time, so a reviewer is checking your profile. Keep the code in your bio.',
      check_now: 'Check now', keep_code: 'Keep the code in your bio until it’s approved.', declined: 'Not approved', try_again: 'Try again',
      approved_bio: 'Verified! You can change your bio now — keep this in it to submit clips:', bio_line: 'Your bio link',
      paste: 'Paste', clip_link: 'TikTok video link', clip_ph: 'https://www.tiktok.com/@you/video/…', submit: 'Submit for review',
      submitted: 'Submitted! A reviewer checks the views soon.', recount: 'Ask for a recount', recount_ok: 'Recount requested.',
      open_tt: 'Open in TikTok', from_you: 'From @{h} (your verified account)', public_recent: 'Public, posted in the last {d} days',
      rate_line: '{v} views = $1 · max {m} per clip', campaign: 'Campaign',
      invite_t: 'Invite & earn', agent: 'Agent', member: 'Member', manager: 'Manager', l_join: 'Joined', l_friends: '{n} friends', l_apply: 'Apply', l_agent: 'Agent',
      tg_link: 'Telegram link', bio_link: 'TikTok bio link', share: 'Share', edit: 'Edit', set_name: 'Pick your link name',
      tg_link_code: 'Link · code {c}', share_code: 'Link not opening? Send the code {c} to {hub}.',
      rate_t: '1,000 friend ads = {v}', rate_tier: '{f}+ TikTok followers: {v}',
      f1: 'Friend opens a Waiz app', f2: 'watches ads', f3: 'you earn',
      counted: 'Counted', pending: 'Pending', flagged: 'Not counted', apply_btn: 'Apply as agent', apply_more: 'Invite {n} more to apply',
      applied: 'Your application is being reviewed', earning_today: 'Earning today', ads_by_friends: '{n} ads by friends',
      recent: 'Recent friends', no_invites: 'Share your link — friends appear here when they start {hub} or open an app.',
      st_counted: 'Counted', st_pending: 'Watching ads', st_waiting: 'Not opened yet', st_flagged: 'Not counted',
      why_flag: { same_device: 'your own device', same_phone: 'your phone', same_network: 'your internet', multi_account: 'a shared phone', emulator: 'an emulator', existing_user: 'already a Waiz user', admin: 'review' },
      qualify: 'A friend counts after opening an app and watching {n} ads.',
      share_text: 'Earn with Waiz Earn apps — open my link:',
      apply_t: 'Become a Waiz agent', where: 'Where will you share your link?', plan: 'How will you invite people?', plan_ph: 'e.g. I post TikToks daily and share in my Facebook groups',
      region: 'Your city / region', agree: 'I will not use fake accounts or invite myself. Self-invites never count and can end my agent access.', send: 'Send application',
      sent_app: 'Application sent! We review it soon.', handle_t: 'Your link name', handle_n: 'You can change it once a week. The old link stops working.', save: 'Save',
      wallet_t: 'Wallet', payout_t: 'Automatic payout', period: '{a} – {b}', paid_on: 'paid {d}', arrives: 'Arrives by {d} · {n} business days',
      to_next: '{a} of {b} to the next payout', rolls: 'Below {v}, your balance rolls to the next payout.', min_ok: 'Ready for the next payout',
      method: 'Payout method', add_method: 'Add payout method', change: 'Change', income: 'Income', history: 'History',
      lg_ads: 'Friends’ ads', lg_clips: 'Clips', lg_miss: 'Missions', no_hist: 'Your earnings and payouts appear here.',
      m_email: 'PayPal email', m_mobile: 'Mobile number', m_name: 'Account name', m_ton: 'USDT on TON wallet address', m_ton_n: 'USDT on TON (mainnet) address. Check it carefully — a payout sent to a wrong address cannot be refunded.',
      saved: 'Saved', open_tg: 'Open in Telegram', open_tg_s: 'Promoters works inside Telegram. Open it from the bot.',
      h1t: 'Post TikTok clips', h1s: 'Verify your TikTok, post about Waiz Earn and submit the link. {v} views = $1.',
      h2t: 'Invite friends', h2s: 'Every friend who opens a Waiz app counts once. As an agent you earn from the ads they watch — day and night.',
      h3t: 'Get paid automatically', h3s: 'Paid on the 1st and 16th via PayPal, GCash, Maya or TON when your available balance reaches {v}.',
      next: 'Next', done: 'Got it', kind_ads: 'Friends’ ads', kind_clip: 'TikTok clip', kind_mission: 'Mission', kind_payout: 'Payout', kind_payout_ret: 'Payout returned', kind_legacy: 'Previous programme', kind_adjust: 'Adjustment',
      p_scheduled: 'Scheduled', p_review: 'Checking', p_processing: 'Sending', p_paid: 'Paid', p_returned: 'Returned', est: 'today so far', releases: 'releases {d}',
      err: 'Something went wrong. Try again.', offline: 'No connection. Check your internet.',
      ns_title: 'Get started', ns_tiktok: 'Verify TikTok', ns_share: 'Share your link', ns_wallet: 'Add payout', see_all: 'See all',
      last7: 'Last 7 days', quick: 'Quick actions', qa_clip: 'Submit clip', qa_verify: 'Verify TikTok', qa_invite: 'Invite', qa_payout: 'Payout',
      pay_ready: 'Ready for the next payout', pay_to_go: '{v} more to the next payout', min_is: 'min {v}',
      support: 'Support', support_s: 'Write to the team — questions, payouts or becoming an agent.', support_ph: 'Write your message…', send_msg: 'Send',
      topic_general: 'General', topic_agent: 'Become an agent', topic_tiktok: 'TikTok', topic_tiktok_change: 'Change TikTok account', topic_clip: 'Clips', topic_payout: 'Payouts',
      team: 'Waiz team', you: 'You', no_msgs: 'No messages yet. The team replies here and in the bot.', sent_msg: 'Sent — the team replies here and in the bot.',
      ask_team: 'Can’t reach {n} friends? Ask the team', agent_req: 'Hi! I’d like to become a Waiz agent. This is how I will invite people: ',
      first_bonus: '+{v}', claim_first: 'Claim {v} bonus', too_short: 'Write a little more for the team.',
      ic_locked: 'The invite card is only for managers the Waiz Earn team selects.',
      ic_title: 'Your invite card', ic_btn: 'Edit invite card', ic_lead: 'Make the card you send to groups and channels. Every button opens your own invite link.',
      ic_t: 'Title', ic_t_ph: 'e.g. Earn with me on Waiz Earn', ic_d: 'Description', ic_d_ph: 'Tell people why they should join…',
      ic_img: 'Image (optional)', ic_img_add: 'Add image', ic_img_change: 'Change image', ic_img_remove: 'Remove image',
      ic_buttons: 'Buttons', ic_btn_text: 'Button text', ic_btn_ph: 'e.g. 🚀 Join now', ic_link: 'Opens', ic_add: 'Add button', ic_remove: 'Remove button',
      ic_k_invite: 'My Invite Link', ic_k_page: 'My Apps Page', ic_pv: 'Preview', ic_fwd: '📤 Forward',
      ic_fwd_n: 'Forward shows only under your card in the bot — the copy you send carries just your buttons.',
      ic_save: 'Save card', ic_saved: 'Saved! Send /myinvite in the bot to get your card.', ic_open_bot: 'Open the bot',
      ic_need_title: 'Give your card a title.', ic_need_btn: 'Add at least one button.',
      // the manager desk (2026-11-27)
      dk_title: 'Manager desk', dk_sub: 'Learnify · Hearnify · Pald Earn', dk_open_s: 'Pay withdrawals · earn {v} per $1', dk_back: 'Back', dk_lock: 'Lock desk',
      dk_off: 'The manager desk is only for managers the Waiz Earn team selects.', dk_del: 'Delete',
      dk_new_pin: 'Create your desk PIN', dk_new_pin_s: '4 digits only you know. You enter them every time you open the desk.',
      dk_confirm_pin: 'Enter the same PIN again', dk_mismatch: 'The PINs are not the same. Start again.',
      dk_enter_pin: 'Enter your PIN', dk_enter_pin_s: 'The desk locks itself when you close it or after 20 idle minutes.',
      dk_locked_out: 'Too many wrong PINs. Try again in {n} min.', dk_forgot: 'Forgot your PIN? Ask the team to reset it in Support.',
      dk_waiting: 'Waiting', dk_to_pay: '{v} to pay', dk_week_paid: 'Paid this week', dk_n_paid: '{n} paid · {m} asked', dk_you_paid: 'You paid',
      dk_n_week: '{n} this week', dk_you_earned: 'You earned', dk_earn_sub: 'this week · {v} in all', dk_pts: 'pts',
      dk_pin_help: 'Hi! Please reset my manager desk PIN.',
      dk_t_wd: 'Withdrawals', dk_t_users: 'Players', dk_t_log: 'My log', dk_all: 'All',
      dk_search_wd: 'Name, @, ID or number', dk_search_users: 'Name, @username or ID',
      dk_none: 'Nothing is waiting. New withdrawals appear here.', dk_none_q: 'No withdrawal matches.', dk_more: 'The oldest {a} of {b} are shown.',
      dk_no_users: 'No player matches.', dk_no_log: 'Withdrawals you pay or decline appear here.', dk_unreach: '{a} cannot be reached right now.',
      dk_wd1: 'Withdrawal', dk_requested: 'Requested {d}', dk_show_acc: 'Show account', dk_acc: 'Account', dk_name: 'Name', dk_qr: 'Pay to this QR code',
      dk_step1: 'Send {v} with {m} to this account.', dk_step2: 'Enter the last 4 digits of the transfer reference.',
      dk_last4: 'Last 4 digits of the reference', dk_mark_paid: 'Mark paid', dk_confirm_paid: 'Tap again to confirm · ****{c}', dk_earn: 'You earn {v}',
      dk_decline: 'Decline', dk_decline_s: 'The player gets the balance back and reads your reason.', dk_reason: 'Reason', dk_reason_ph: 'e.g. The GCash name does not match',
      dk_decline_go: 'Decline and refund', dk_reason_short: 'Write the reason (at least 5 characters).',
      dk_paid_ok: 'Paid — {v} added to your available balance', dk_declined_ok: 'Declined — the player got the balance back',
      dk_only_pay: 'Pald Earn already approved this payout — it can only be paid.',
      dk_points: 'Points', dk_cash: 'Cash', dk_wds: 'Withdrawals', dk_joined: 'Joined {d}', dk_seen: 'Seen {d}',
      dk_readonly: 'View only — nothing can be added or changed here.', dk_empty_hist: 'Nothing yet.',
      dk_paid: 'Paid', dk_declined: 'Declined', dk_open_st: 'Open', dk_ref: 'Ref', dk_ago_m: '{n} min ago', dk_ago_h: '{n} h ago', dk_ago_d: '{n} d ago', dk_now: 'just now',
      // Promote your link (2026-11-29) — the explanation (pr_lead … pr_note) also has a Tagalog switch of its own
      pr_home_t: 'Promote your link', pr_home_s: 'Your referral link or app in our {n} communities · from {p}/post', pr_title: 'Promote your link',
      pr_lead: 'Have a referral link or an app? We post it in our Telegram communities — with your images, a title and a button that opens your link.',
      pr_per_post: 'per post', pr_per_post_s: 'One post in each community you choose. Our support team confirms the total.', pr_how: 'How it works',
      pr_s1: 'Send your request below — your link, a title, a short description, the button text and up to {m} images.',
      pr_s2: 'Our support team checks it and messages you on Telegram with the total and how to pay.',
      pr_s3: 'We post it in the communities you chose. People tap your button and open your link.',
      pr_ex_h: 'Example', pr_ex: 'A Melolo referral link in all {n} communities = {n} posts × {p} = {t}',
      pr_note: 'Every post is checked first. Misleading or unsafe offers are declined.',
      pr_form: 'Your request', pr_kind_ref: 'Referral link', pr_kind_app: 'App', pr_name: 'App or referral name', pr_name_ph: 'e.g. Melolo',
      pr_link: 'Your link', pr_link_ph: 'https://…', pr_title_f: 'Post title', pr_title_ph: 'e.g. Watch short dramas and earn',
      pr_body: 'Description (optional)', pr_body_ph: 'What should people know about it?', pr_btn: 'Button text', pr_imgs: 'Add images (optional, up to {m})',
      pr_where: 'Post in', pr_channel: 'Channel', pr_group: 'Group', pr_est: '{n} posts × {p} = {t}', pr_est1: '1 post × {p} = {t}', pr_est_s: 'Estimate · the support team confirms the total',
      pr_send: 'Send request', pr_sent: 'Sent — the support team will answer here and in the bot.',
      pr_pending: 'Your request for {x} is with the support team. You will get the answer here and in the bot.',
      pr_ok: 'Approved — message {c} on Telegram to pay and schedule your posts.', pr_contact: 'Message {c}', pr_no: 'Your request for {x} was not approved.',
      pr_again: 'You can send a new request below.', pr_ask: 'Questions? Ask support', pr_support_msg: 'Hi! I have a question about promoting my link: ',
      pr_need_name: 'Enter the name of the app or referral.', pr_need_link: 'Enter your full link, starting with https://', pr_need_title: 'Write a post title (at least 4 characters).',
      pr_need_com: 'Choose at least one community.', pr_too_many: 'Up to {m} images.', pr_bad_img: 'One image could not be read — choose a PNG, JPG or WebP image.', pr_remove: 'Remove image',
      topic_promote: 'Promote my link',
      // My admin anonymity (01-WaizEarn kit part 4, 2026-12-19): Settings › My communities
      an_title: 'My communities', an_open_s: 'Your own “Remain anonymous” in Waiz groups',
      an_hero: 'Post as yourself or as the group', an_hero_s: 'Only your own admin setting changes — never the bot, other admins or the group. Nobody is told in the group.',
      an_on: 'Anonymous · you appear as the group', an_off: 'Visible · you appear as yourself',
      an_t_supergroup: 'Group', an_t_channel: 'Channel', an_t_group: 'Basic group', an_t_other: 'Chat',
      an_sw: 'Remain anonymous in {c}', an_more: 'Check more groups', an_refresh: 'Refresh', an_open: 'Open in Telegram',
      an_empty: 'No groups to show', an_empty_s: 'A group appears here when you are its admin and @waizearn_bot is connected to it.',
      an_loaded: '{n} communities loaded',
      an_reopen_note: 'For your safety, changes need a fresh launch: close Promoters and open it again from Telegram.',
      an_reopen: 'Close Promoters and open it again from Telegram, then try again.', an_reopen_btn: 'Close Promoters',
      an_unchecked: 'Telegram did not answer for {n} group(s). Refresh to check them again.',
      an_wait: 'Telegram asked us to wait {s} s. Try again after that.',
      an_on_t: 'Remain anonymous in {c}?', an_off_t: 'Show your name in {c}?',
      an_on_1: 'Your new messages in this group will show the group’s name instead of yours.',
      an_off_1: 'Your new messages in this group will show your name and profile.',
      an_warn: 'Turning this off can reveal who you are: members may connect your name with messages you posted while anonymous.',
      an_sep: 'Channel post signatures and choosing who you “send as” are separate settings — they stay as they are.',
      an_only: 'Only this one switch changes. Your other admin rights and your title stay exactly the same.',
      an_do_on: 'Remain anonymous', an_do_off: 'Turn off and show my name', an_cancel: 'Cancel', an_back: 'Back to my communities',
      an_saving: 'Saving and checking with Telegram…',
      an_done_on: 'Done — you appear as the group in {c}.', an_done_off: 'Done — you appear as yourself in {c}.',
      an_pending: 'Telegram has not confirmed it yet. Refresh in a moment to see the result.',
      an_conflict: 'Your admin rights changed while we were saving, so this switch is paused. The team has been told privately.',
      an_busy: 'A change for this group is still being checked. Try again in a moment.',
      an_native_h: 'Prefer Telegram’s own settings?',
      an_native: 'Open the group › tap its name › Administrators › choose the admin › “Remain anonymous”. The owner, or the admin who added that person, can change it there.',
      an_r_owner: 'You own this group. Owners set this in Telegram: Administrators › your name › Remain anonymous.',
      an_r_not_editable: 'Someone other than @waizearn_bot made you an admin, so Telegram only lets the owner or that admin change it.',
      an_r_bot_not_admin: '@waizearn_bot is not an admin here.',
      an_r_bot_cannot_promote: '@waizearn_bot needs the “Add new admins” right here.',
      an_r_bot_missing_rights: '@waizearn_bot is missing some of your rights here, so a change could remove them. Ask the owner to give it the same rights.',
      an_r_bot_not_in_chat: '@waizearn_bot is no longer in this group.',
      an_r_basic_group: 'Basic groups have no anonymous admins — Telegram offers it in supergroups.',
      an_r_channel: 'In a channel, posts already show the channel’s name. Signatures are a separate channel setting.',
      an_r_unsupported: 'This kind of chat is not supported.',
      an_r_migrated: 'This group moved to a new supergroup. Connect @waizearn_bot there to see it here.',
      an_r_frozen: 'Paused for a check by the team after your rights changed during a save. You can still change it in Telegram.',
      an_r_unknown_right: 'Telegram shows a right this app does not know yet, so it won’t touch your settings. Use Telegram instead.',
      an_r_incompatible: 'Your rights here look unusual, so the app won’t touch them. Use Telegram instead.',
      an_r_no_rights: 'A change here would remove your admin role, so it is locked. Use Telegram instead.',
      an_r_not_admin: 'You are not an admin of this group.',
      an_r_bot_target: 'This switch is for people, not bots.',
      an_r_wrong_bot: 'The server is not connected to @waizearn_bot right now.',
      an_r_not_configured: 'This feature is not set up yet.',
      an_r_telegram_unreachable: 'Telegram could not be reached. Your setting did not change.',
      an_r_telegram_refused: 'Telegram did not accept the change. Your setting did not change.',
      an_r_telegram_error: 'Telegram returned an error. Your setting did not change.',
      an_r_chat_not_found: 'Telegram cannot find this group anymore.',
      an_r_stale: 'This changed in Telegram after you opened the list — we refreshed it. Check it, then try again.',
      an_r_rate_limited: 'Telegram asked us to slow down. Try again in a moment.',
    },
    fil: {
      tab_home: 'Home', tab_clips: 'Clips', tab_invite: 'Invite', tab_wallet: 'Wallet',
      total: 'Kabuuang kita', available: 'Available', hold: 'Naka-hold', withdrawn: 'Na-withdraw', live: 'Kumikita ngayon', today: 'ngayon',
      next_payout: 'Susunod na payout', of: 'sa', tiktok_views: 'TikTok views', invites: 'Mga invite', you_earn: 'Kita mo',
      sleep_t: 'Kumita hanggang {v}', sleep_s: 'kahit tulog ka — tuloy ang kita mula sa ads ng mga kaibigan mo',
      daily: 'Araw-araw', weekly: 'Lingguhan', invite_n: 'Mag-invite ng {n}', more: '{n} pa', resets: 'Magre-reset sa hatinggabi',
      claim: 'I-claim', claimed: 'Na-claim', friends_ab: '{a} / {b} kaibigan', mon_sun: 'Lunes–Linggo',
      goals: 'Mga goal mo', goals_note: 'Nare-reset ang daily goal tuwing hatinggabi at ang weekly goal tuwing Lunes (oras sa Maynila). I-claim ang bawat isa kapag naabot na.',
      connect_tt: 'I-connect ang TikTok', settings: 'Settings', build_btn: '$100 · Magpagawa ng sariling app/game', build_btn_s: 'Kontakin ang support · i-request ang idea mo', build_title: 'Magpagawa ng sariling app o game', build_price: 'US$100 ang pagpapagawa', build_down: 'Down payment: $50 (kalahati) para magsimula', build_ads: 'Kikita ang app o game mo sa ads — AdsGram, RichAds at Monetag — bayad kada 15 hanggang 30 araw, buong taon.', build_how: 'Mag-inquire na: ilarawan ang idea mo at magdagdag ng litrato kung gusto mo. Susuriin ito ng team at bibigyan ka ng Telegram contact para magsimula.', build_ph: 'Ilarawan ang idea mo para sa app o game…', build_photos: 'Magdagdag ng litrato (opsyonal, hanggang 4)', build_send: 'Magpadala ng mensahe', build_sent: 'Naipadala — sasagot ang team dito at sa bot.', build_pending: 'Nasa team na ang request mo. Makakatanggap ka ng sagot dito at sa bot.', build_ok: 'Aprubado — i-message si {c} sa Telegram para magsimula.', build_contact: 'I-message si {c}', build_no: 'Hindi naaprubahan ngayon.', build_again: 'Puwede kang magpadala ng bagong request sa ibaba.', build_short: 'Ilarawan ang idea mo (hindi bababa sa 10 character).', build_too_many: 'Hanggang 4 na litrato lang.', build_bad_photo: 'Hindi mabasa ang isang litrato — pumili ng PNG, JPG o WebP.', build_remove: 'Alisin ang litrato', language: 'Wika', currency: 'Ipakita ang pera sa', notifications: 'Mga abiso ng bot',
      how: 'Paano ito gumagana', member_since: 'Miyembro mula {d}',
      clips_t: 'TikTok clips', submit_clip: 'Mag-submit ng clip', my_clips: 'Mga clip ko', top_clips: 'Top clips',
      r_account: 'Verified mong account', r_bio: 'Apps.WaizEarn.com sa bio', r_rate: '{v} views = $1', r_age: 'Posted ≤ {d} araw',
      no_clips: 'Wala pang clip. Mag-post ng TikTok tungkol sa Waiz Earn, saka i-submit ang link.', no_top: 'Dito lalabas ang mga aprubadong clip — panoorin at gayahin ang style.',
      st_review: 'Sinusuri', st_approved: 'Aprubado', st_declined: 'Hindi aprubado', st_recount: 'Recount', views: 'views',
      verify_t: 'Patunayan na sa iyo ang TikTok', verify_s: 'Ilagay ang code mo sa TikTok bio — kusa naming babasahin.',
      verify_btn: 'I-verify ang TikTok ko', step1: 'Kopyahin ang code', step2: 'I-paste sa TikTok bio mo', step2s: 'TikTok › Profile › Edit profile › Bio › Save',
      step3: 'TikTok username mo', handle_ph: '@username o link ng profile', check_bio: 'Suriin ang bio ko', copy: 'Kopyahin', copied: 'Nakopya',
      reviewing: 'Sinusuri ang @{h}…', reviewing_s: 'Mga 3 minuto bago lumabas sa TikTok ang bagong bio. Tuloy-tuloy kaming susuri nang 30 minuto — kahit isara mo ang app.',
      admin_s: 'Hindi namin ito nabasa agad, kaya isang reviewer ang sumusuri. Huwag munang alisin ang code sa bio.',
      check_now: 'Suriin ngayon', keep_code: 'Huwag alisin ang code sa bio hanggang maaprubahan.', declined: 'Hindi naaprubahan', try_again: 'Subukan ulit',
      approved_bio: 'Verified! Puwede mo nang palitan ang bio — panatilihin ito para makapag-submit ng clip:', bio_line: 'Link sa bio mo',
      paste: 'I-paste', clip_link: 'Link ng TikTok video', clip_ph: 'https://www.tiktok.com/@ikaw/video/…', submit: 'I-submit para masuri',
      submitted: 'Na-submit! Susuriin ng reviewer ang views.', recount: 'Humingi ng recount', recount_ok: 'Na-request ang recount.',
      open_tt: 'Buksan sa TikTok', from_you: 'Galing sa @{h} (verified mong account)', public_recent: 'Public, na-post sa loob ng {d} araw',
      rate_line: '{v} views = $1 · hanggang {m} bawat clip', campaign: 'Campaign',
      invite_t: 'Mag-invite at kumita', agent: 'Agent', member: 'Miyembro', manager: 'Manager', l_join: 'Sumali', l_friends: '{n} kaibigan', l_apply: 'Mag-apply', l_agent: 'Agent',
      tg_link: 'Telegram link', bio_link: 'Link para sa TikTok bio', share: 'I-share', edit: 'I-edit', set_name: 'Pumili ng pangalan ng link',
      tg_link_code: 'Link · code {c}', share_code: 'Hindi bumubukas ang link? I-send ang code {c} sa {hub}.',
      rate_t: '1,000 ads ng kaibigan = {v}', rate_tier: '{f}+ TikTok followers: {v}',
      f1: 'Bubuksan ng kaibigan ang Waiz app', f2: 'manonood ng ads', f3: 'kikita ka',
      counted: 'Bilang', pending: 'Hinihintay', flagged: 'Hindi bilang', apply_btn: 'Mag-apply bilang agent', apply_more: 'Mag-invite pa ng {n} para makapag-apply',
      applied: 'Sinusuri ang application mo', earning_today: 'Kita ngayong araw', ads_by_friends: '{n} ads ng mga kaibigan',
      recent: 'Mga bagong kaibigan', no_invites: 'I-share ang link mo — lalabas dito ang mga kaibigan kapag nag-start sila sa {hub} o nagbukas ng app.',
      st_counted: 'Bilang', st_pending: 'Nanonood ng ads', st_waiting: 'Hindi pa nagbukas', st_flagged: 'Hindi bilang',
      why_flag: { same_device: 'sarili mong device', same_phone: 'sarili mong phone', same_network: 'sarili mong internet', multi_account: 'shared na phone', emulator: 'emulator', existing_user: 'Waiz user na dati', admin: 'review' },
      qualify: 'Bibilang ang kaibigan kapag nagbukas ng app at nanood ng {n} ads.',
      share_text: 'Kumita gamit ang Waiz Earn apps — buksan ang link ko:',
      apply_t: 'Maging Waiz agent', where: 'Saan mo ishe-share ang link?', plan: 'Paano ka mag-iinvite ng tao?', plan_ph: 'hal. Nagpo-post ako ng TikTok araw-araw at nagshe-share sa FB groups',
      region: 'Lungsod / rehiyon mo', agree: 'Hindi ako gagamit ng pekeng account o mag-iinvite ng sarili. Hindi bilang ang self-invite at puwedeng mawala ang agent access ko.', send: 'Ipadala',
      sent_app: 'Naipadala! Susuriin namin ito agad.', handle_t: 'Pangalan ng link mo', handle_n: 'Isang beses kada linggo lang puwedeng palitan. Hindi na gagana ang lumang link.', save: 'I-save',
      wallet_t: 'Wallet', payout_t: 'Awtomatikong payout', period: '{a} – {b}', paid_on: 'babayaran {d}', arrives: 'Darating bago {d} · {n} business days',
      to_next: '{a} sa {b} para sa susunod na payout', rolls: 'Kapag kulang sa {v}, lilipat ang balance sa susunod na payout.', min_ok: 'Handa na para sa susunod na payout',
      method: 'Payout method', add_method: 'Magdagdag ng payout method', change: 'Palitan', income: 'Kita', history: 'History',
      lg_ads: 'Ads ng kaibigan', lg_clips: 'Clips', lg_miss: 'Missions', no_hist: 'Dito lalabas ang mga kita at payout mo.',
      m_email: 'PayPal email', m_mobile: 'Mobile number', m_name: 'Pangalan sa account', m_ton: 'USDT on TON wallet address', m_ton_n: 'USDT on TON (mainnet) address. Siguraduhing tama — hindi na maibabalik ang payout na naipadala sa maling address.',
      saved: 'Na-save', open_tg: 'Buksan sa Telegram', open_tg_s: 'Sa loob ng Telegram gumagana ang Promoters. Buksan mula sa bot.',
      h1t: 'Mag-post ng TikTok clips', h1s: 'I-verify ang TikTok, mag-post tungkol sa Waiz Earn at i-submit ang link. {v} views = $1.',
      h2t: 'Mag-invite ng kaibigan', h2s: 'Bawat kaibigang magbukas ng Waiz app ay isang bilang. Bilang agent, kikita ka sa ads na pinapanood nila — araw at gabi.',
      h3t: 'Awtomatikong bayad', h3s: 'Bayad tuwing ika-1 at ika-16 sa PayPal, GCash, Maya o TON kapag umabot sa {v} ang available balance.',
      next: 'Susunod', done: 'Sige', kind_ads: 'Ads ng kaibigan', kind_clip: 'TikTok clip', kind_mission: 'Mission', kind_payout: 'Payout', kind_payout_ret: 'Bumalik na payout', kind_legacy: 'Dating programa', kind_adjust: 'Adjustment',
      p_scheduled: 'Naka-schedule', p_review: 'Sinusuri', p_processing: 'Ipinapadala', p_paid: 'Bayad na', p_returned: 'Ibinalik', est: 'ngayong araw', releases: 'available sa {d}',
      err: 'May nagkamali. Subukan ulit.', offline: 'Walang koneksyon. Tingnan ang internet mo.',
      ns_title: 'Simulan', ns_tiktok: 'I-verify ang TikTok', ns_share: 'I-share ang link', ns_wallet: 'Mag-add ng payout', see_all: 'Tingnan lahat',
      last7: 'Huling 7 araw', quick: 'Mabilis na aksyon', qa_clip: 'Mag-submit', qa_verify: 'I-verify TikTok', qa_invite: 'Mag-invite', qa_payout: 'Payout',
      pay_ready: 'Handa na sa susunod na payout', pay_to_go: '{v} pa para sa susunod na payout', min_is: 'min {v}',
      support: 'Support', support_s: 'Sumulat sa team — tanong, payout o pagiging agent.', support_ph: 'Isulat ang mensahe mo…', send_msg: 'Ipadala',
      topic_general: 'Pangkalahatan', topic_agent: 'Maging agent', topic_tiktok: 'TikTok', topic_tiktok_change: 'Palitan ang TikTok account', topic_clip: 'Clips', topic_payout: 'Payout',
      team: 'Waiz team', you: 'Ikaw', no_msgs: 'Wala pang mensahe. Dito at sa bot sasagot ang team.', sent_msg: 'Naipadala — dito at sa bot sasagot ang team.',
      ask_team: 'Hindi maabot ang {n} kaibigan? Magtanong sa team', agent_req: 'Hi! Gusto kong maging Waiz agent. Ganito ako mag-iinvite: ',
      first_bonus: '+{v}', claim_first: 'I-claim ang {v} bonus', too_short: 'Dagdagan pa nang kaunti ang mensahe.',
      ic_locked: 'Para lang sa mga manager na pinili ng Waiz Earn team ang invite card.',
      ic_title: 'Invite card mo', ic_btn: 'I-edit ang invite card', ic_lead: 'Gawin ang card na ipapadala mo sa mga group at channel. Bawat button ay bubukas sa sarili mong invite link.',
      ic_t: 'Title', ic_t_ph: 'hal. Kumita kasama ko sa Waiz Earn', ic_d: 'Description', ic_d_ph: 'Sabihin kung bakit sila dapat sumali…',
      ic_img: 'Larawan (opsyonal)', ic_img_add: 'Magdagdag ng larawan', ic_img_change: 'Palitan ang larawan', ic_img_remove: 'Alisin ang larawan',
      ic_buttons: 'Mga button', ic_btn_text: 'Text ng button', ic_btn_ph: 'hal. 🚀 Sumali na', ic_link: 'Bubuksan', ic_add: 'Magdagdag ng button', ic_remove: 'Alisin ang button',
      ic_k_invite: 'My Invite Link', ic_k_page: 'My Apps Page', ic_pv: 'Preview', ic_fwd: '📤 Forward',
      ic_fwd_n: 'Sa bot lang lalabas ang Forward sa ilalim ng card mo — ang kopyang ipapadala mo ay may mga button mo lang.',
      ic_save: 'I-save ang card', ic_saved: 'Na-save! I-send ang /myinvite sa bot para makuha ang card mo.', ic_open_bot: 'Buksan ang bot',
      ic_need_title: 'Lagyan ng title ang card mo.', ic_need_btn: 'Magdagdag ng kahit isang button.',
      // the manager desk (2026-11-27)
      dk_title: 'Manager desk', dk_sub: 'Learnify · Hearnify · Pald Earn', dk_open_s: 'Magbayad ng withdrawal · kumita ng {v} bawat $1', dk_back: 'Bumalik', dk_lock: 'I-lock ang desk',
      dk_off: 'Para lang sa mga manager na pinili ng Waiz Earn team ang manager desk.', dk_del: 'Burahin',
      dk_new_pin: 'Gumawa ng desk PIN', dk_new_pin_s: '4 na digit na ikaw lang ang nakakaalam. Ilalagay mo ito tuwing bubuksan ang desk.',
      dk_confirm_pin: 'Ilagay ulit ang parehong PIN', dk_mismatch: 'Hindi magkapareho ang PIN. Ulitin.',
      dk_enter_pin: 'Ilagay ang PIN mo', dk_enter_pin_s: 'Kusang nagla-lock ang desk kapag isinara mo o pagkalipas ng 20 minutong hindi ginagamit.',
      dk_locked_out: 'Sobrang daming maling PIN. Subukan ulit sa loob ng {n} min.', dk_forgot: 'Nakalimutan ang PIN? Magpa-reset sa team sa Support.',
      dk_waiting: 'Naghihintay', dk_to_pay: '{v} na babayaran', dk_week_paid: 'Bayad ngayong linggo', dk_n_paid: '{n} bayad · {m} hiniling', dk_you_paid: 'Binayaran mo',
      dk_n_week: '{n} ngayong linggo', dk_you_earned: 'Kinita mo', dk_earn_sub: 'ngayong linggo · {v} lahat', dk_pts: 'pts',
      dk_pin_help: 'Hi! Pakireset po ang PIN ng manager desk ko.',
      dk_t_wd: 'Withdrawals', dk_t_users: 'Mga player', dk_t_log: 'Log ko', dk_all: 'Lahat',
      dk_search_wd: 'Pangalan, @, ID o numero', dk_search_users: 'Pangalan, @username o ID',
      dk_none: 'Walang naghihintay. Dito lalabas ang mga bagong withdrawal.', dk_none_q: 'Walang tugmang withdrawal.', dk_more: 'Ipinapakita ang pinakamatandang {a} sa {b}.',
      dk_no_users: 'Walang tugmang player.', dk_no_log: 'Dito lalabas ang mga withdrawal na binayaran o tinanggihan mo.', dk_unreach: 'Hindi maabot ang {a} ngayon.',
      dk_wd1: 'Withdrawal', dk_requested: 'Hiniling {d}', dk_show_acc: 'Ipakita ang account', dk_acc: 'Account', dk_name: 'Pangalan', dk_qr: 'Magbayad sa QR code na ito',
      dk_step1: 'Ipadala ang {v} gamit ang {m} sa account na ito.', dk_step2: 'Ilagay ang huling 4 na digit ng reference ng transfer.',
      dk_last4: 'Huling 4 na digit ng reference', dk_mark_paid: 'Markahang bayad', dk_confirm_paid: 'Pindutin ulit para kumpirmahin · ****{c}', dk_earn: 'Kikita ka ng {v}',
      dk_decline: 'Tanggihan', dk_decline_s: 'Babalik sa player ang balance at mababasa niya ang dahilan mo.', dk_reason: 'Dahilan', dk_reason_ph: 'hal. Hindi tugma ang pangalan sa GCash',
      dk_decline_go: 'Tanggihan at i-refund', dk_reason_short: 'Isulat ang dahilan (hindi bababa sa 5 letra).',
      dk_paid_ok: 'Bayad na — {v} ang nadagdag sa available balance mo', dk_declined_ok: 'Tinanggihan — naibalik ang balance ng player',
      dk_only_pay: 'Aprubado na ng Pald Earn ang payout na ito — puwede na lang itong bayaran.',
      dk_points: 'Points', dk_cash: 'Cash', dk_wds: 'Withdrawals', dk_joined: 'Sumali {d}', dk_seen: 'Nakita {d}',
      dk_readonly: 'Pagtingin lang — walang maidadagdag o mababago rito.', dk_empty_hist: 'Wala pa.',
      dk_paid: 'Bayad', dk_declined: 'Tinanggihan', dk_open_st: 'Bukas', dk_ref: 'Ref', dk_ago_m: '{n} min na', dk_ago_h: '{n} oras na', dk_ago_d: '{n} araw na', dk_now: 'ngayon lang',
      // Promote your link (2026-11-29)
      pr_home_t: 'I-promote ang link mo', pr_home_s: 'Referral link o app mo sa {n} community namin · mula {p}/post', pr_title: 'I-promote ang link mo',
      pr_lead: 'May referral link o app ka ba? Ipo-post namin ito sa mga Telegram community namin — kasama ang mga larawan mo, title at button na magbubukas ng link mo.',
      pr_per_post: 'kada post', pr_per_post_s: 'Isang post sa bawat community na pipiliin mo. Kukumpirmahin ng support team ang kabuuang bayad.', pr_how: 'Paano ito gumagana',
      pr_s1: 'Ipadala ang request mo sa ibaba — ang link mo, title, maikling description, text ng button at hanggang {m} larawan.',
      pr_s2: 'Susuriin ito ng aming support team at ime-message ka sa Telegram kung magkano ang kabuuan at paano magbayad.',
      pr_s3: 'Ipo-post namin ito sa mga community na pinili mo. Pipindutin ng mga tao ang button mo at bubukas ang link mo.',
      pr_ex_h: 'Halimbawa', pr_ex: 'Melolo referral link sa {n} community = {n} post × {p} = {t}',
      pr_note: 'Sinusuri muna ang bawat post. Hindi tinatanggap ang mapanlinlang o delikadong alok.',
      pr_form: 'Ang request mo', pr_kind_ref: 'Referral link', pr_kind_app: 'App', pr_name: 'Pangalan ng app o referral', pr_name_ph: 'hal. Melolo',
      pr_link: 'Link mo', pr_link_ph: 'https://…', pr_title_f: 'Title ng post', pr_title_ph: 'hal. Manood ng short drama at kumita',
      pr_body: 'Description (opsyonal)', pr_body_ph: 'Ano ang dapat malaman ng mga tao?', pr_btn: 'Text ng button', pr_imgs: 'Magdagdag ng larawan (opsyonal, hanggang {m})',
      pr_where: 'I-post sa', pr_channel: 'Channel', pr_group: 'Group', pr_est: '{n} post × {p} = {t}', pr_est1: '1 post × {p} = {t}', pr_est_s: 'Tantiya · kukumpirmahin ng support team ang kabuuan',
      pr_send: 'Ipadala ang request', pr_sent: 'Naipadala — sasagot ang support team dito at sa bot.',
      pr_pending: 'Nasa support team na ang request mo para sa {x}. Makakatanggap ka ng sagot dito at sa bot.',
      pr_ok: 'Aprubado — i-message si {c} sa Telegram para magbayad at i-schedule ang mga post mo.', pr_contact: 'I-message si {c}', pr_no: 'Hindi naaprubahan ang request mo para sa {x}.',
      pr_again: 'Puwede kang magpadala ng bagong request sa ibaba.', pr_ask: 'May tanong? Magtanong sa support', pr_support_msg: 'Hi! May tanong ako tungkol sa pag-promote ng link ko: ',
      pr_need_name: 'Ilagay ang pangalan ng app o referral.', pr_need_link: 'Ilagay ang buong link mo, nagsisimula sa https://', pr_need_title: 'Sumulat ng title ng post (hindi bababa sa 4 na letra).',
      pr_need_com: 'Pumili ng kahit isang community.', pr_too_many: 'Hanggang {m} larawan lang.', pr_bad_img: 'Hindi mabasa ang isang larawan — pumili ng PNG, JPG o WebP.', pr_remove: 'Alisin ang larawan',
      topic_promote: 'I-promote ang link ko',
      an_title: 'Aking mga community', an_open_s: 'Sarili mong “Remain anonymous” sa Waiz groups',
      an_hero: 'Mag-post bilang ikaw o bilang group', an_hero_s: 'Ang sarili mong admin setting lang ang nagbabago — hindi ang bot, ibang admin o ang group. Walang aabisuhan sa group.',
      an_on: 'Anonymous · lalabas ka bilang group', an_off: 'Kita · lalabas ka bilang ikaw',
      an_t_supergroup: 'Group', an_t_channel: 'Channel', an_t_group: 'Basic group', an_t_other: 'Chat',
      an_sw: 'Remain anonymous sa {c}', an_more: 'Tingnan ang iba pang group', an_refresh: 'I-refresh', an_open: 'Buksan sa Telegram',
      an_empty: 'Walang group na maipapakita', an_empty_s: 'Lalabas dito ang isang group kapag admin ka nito at naka-connect dito ang @waizearn_bot.',
      an_loaded: '{n} community ang na-load',
      an_reopen_note: 'Para sa kaligtasan mo, kailangan ng bagong bukas: isara ang Promoters at buksan ulit mula sa Telegram.',
      an_reopen: 'Isara ang Promoters at buksan ulit mula sa Telegram, saka subukan ulit.', an_reopen_btn: 'Isara ang Promoters',
      an_unchecked: 'Hindi sumagot ang Telegram para sa {n} group. I-refresh para masuri ulit.',
      an_wait: 'Pinaghihintay tayo ng Telegram nang {s} segundo. Subukan ulit pagkatapos.',
      an_on_t: 'Mag-anonymous sa {c}?', an_off_t: 'Ipakita ang pangalan mo sa {c}?',
      an_on_1: 'Ang mga bago mong mensahe sa group na ito ay magpapakita ng pangalan ng group sa halip na sa iyo.',
      an_off_1: 'Ang mga bago mong mensahe sa group na ito ay magpapakita ng pangalan at profile mo.',
      an_warn: 'Kapag pinatay ito, puwedeng makilala ka: maaaring maiugnay ng mga member ang pangalan mo sa mga mensaheng ipinost mo noong anonymous ka.',
      an_sep: 'Hiwalay na setting ang channel post signatures at ang pagpili kung sino ang “send as” — mananatili ang mga iyon.',
      an_only: 'Itong isang switch lang ang magbabago. Mananatili ang iba mong admin rights at ang title mo.',
      an_do_on: 'Mag-anonymous', an_do_off: 'Patayin at ipakita ang pangalan ko', an_cancel: 'Kanselahin', an_back: 'Bumalik sa mga community ko',
      an_saving: 'Sine-save at sinusuri sa Telegram…',
      an_done_on: 'Tapos — lalabas ka bilang group sa {c}.', an_done_off: 'Tapos — lalabas ka bilang ikaw sa {c}.',
      an_pending: 'Hindi pa ito kinukumpirma ng Telegram. I-refresh maya-maya para makita ang resulta.',
      an_conflict: 'Nagbago ang admin rights mo habang nagse-save, kaya naka-pause ang switch na ito. Pribadong naabisuhan ang team.',
      an_busy: 'Sinusuri pa ang isang pagbabago para sa group na ito. Subukan ulit maya-maya.',
      an_native_h: 'Mas gusto ang sariling settings ng Telegram?',
      an_native: 'Buksan ang group › i-tap ang pangalan nito › Administrators › piliin ang admin › “Remain anonymous”. Ang owner, o ang admin na nagdagdag sa taong iyon, ang puwedeng magbago nito roon.',
      an_r_owner: 'Ikaw ang owner ng group na ito. Sa Telegram ito sine-set ng owner: Administrators › pangalan mo › Remain anonymous.',
      an_r_not_editable: 'Hindi ang @waizearn_bot ang gumawa sa iyong admin, kaya ang owner o ang admin na iyon lang ang pinapayagan ng Telegram na magbago nito.',
      an_r_bot_not_admin: 'Hindi admin dito ang @waizearn_bot.',
      an_r_bot_cannot_promote: 'Kailangan ng @waizearn_bot ang “Add new admins” na right dito.',
      an_r_bot_missing_rights: 'Kulang ang @waizearn_bot sa ilan sa mga right mo rito, kaya puwedeng maalis ang mga iyon. Hilingin sa owner na bigyan ito ng parehong rights.',
      an_r_bot_not_in_chat: 'Wala na sa group na ito ang @waizearn_bot.',
      an_r_basic_group: 'Walang anonymous admin sa basic group — sa supergroup lang ito inaalok ng Telegram.',
      an_r_channel: 'Sa channel, pangalan na ng channel ang lumalabas sa mga post. Hiwalay na channel setting ang signatures.',
      an_r_unsupported: 'Hindi suportado ang ganitong chat.',
      an_r_migrated: 'Lumipat na ang group na ito sa bagong supergroup. I-connect doon ang @waizearn_bot para makita ito rito.',
      an_r_frozen: 'Naka-pause para masuri ng team dahil nagbago ang rights mo habang nagse-save. Puwede mo pa rin itong baguhin sa Telegram.',
      an_r_unknown_right: 'May right na ipinapakita ang Telegram na hindi pa kilala ng app, kaya hindi nito gagalawin ang settings mo. Sa Telegram na lang.',
      an_r_incompatible: 'Kakaiba ang rights mo rito, kaya hindi ito gagalawin ng app. Sa Telegram na lang.',
      an_r_no_rights: 'Maaalis ang admin role mo kapag binago rito, kaya naka-lock ito. Sa Telegram na lang.',
      an_r_not_admin: 'Hindi ka admin ng group na ito.',
      an_r_bot_target: 'Para sa tao ang switch na ito, hindi sa bot.',
      an_r_wrong_bot: 'Hindi naka-connect ngayon ang server sa @waizearn_bot.',
      an_r_not_configured: 'Hindi pa naka-set up ang feature na ito.',
      an_r_telegram_unreachable: 'Hindi maabot ang Telegram. Walang nagbago sa setting mo.',
      an_r_telegram_refused: 'Hindi tinanggap ng Telegram ang pagbabago. Walang nagbago sa setting mo.',
      an_r_telegram_error: 'Nag-error ang Telegram. Walang nagbago sa setting mo.',
      an_r_chat_not_found: 'Hindi na mahanap ng Telegram ang group na ito.',
      an_r_stale: 'Nagbago ito sa Telegram matapos mong buksan ang listahan — ni-refresh na namin. Tingnan, saka subukan ulit.',
      an_r_rate_limited: 'Pinababagal tayo ng Telegram. Subukan ulit maya-maya.',
    }
  };
  function t(k, v) {
    var s = (L[S.lang] && L[S.lang][k] != null ? L[S.lang][k] : L.en[k]);
    if (s == null) return k;
    if (typeof s !== 'string') return s;
    if (v) for (var x in v) s = s.split('{' + x + '}').join(String(v[x]));
    // {hub}: the bot that opens the hub now — @waizearn_bot, or @ChooseWaizEarn_Bot after the move (2026-12-19).
    if (s.indexOf('{hub}') >= 0) s = s.split('{hub}').join('@' + (BOOT.hub || 'waizearn_bot'));
    return s;
  }

  /* ------------------------------------------------------------------ dom & icons */
  function h(tag, a) {
    var el = document.createElement(tag);
    if (a) for (var k in a) {
      var v = a[k];
      if (v == null || v === false) continue;
      if (k === 'class') el.className = v;
      else if (k === 'text') el.textContent = v;
      else if (k === 'html') el.innerHTML = v;
      else if (k === 'on') for (var ev in v) el.addEventListener(ev, v[ev]);
      else if (k === 'style') el.setAttribute('style', v);
      else el.setAttribute(k, v === true ? '' : v);
    }
    for (var i = 2; i < arguments.length; i++) add(el, arguments[i]);
    return el;
  }
  function add(el, c) {
    if (c == null || c === false) return;
    if (Array.isArray(c)) { c.forEach(function (x) { add(el, x); }); return; }
    el.appendChild(c instanceof Node ? c : document.createTextNode(String(c)));
  }
  var P = {
    home: '<path d="M3 11 12 4l9 7"/><path d="M5.5 10v10h13V10"/>', play: '<path d="M8 5.5v13l11-6.5z"/>', users: '<circle cx="9" cy="8" r="3.2"/><path d="M3 20v-1.5A5 5 0 0 1 8 13.5h2a5 5 0 0 1 5 5V20"/><path d="M16 4.8a3 3 0 0 1 0 6M17.5 13.6A4.6 4.6 0 0 1 21 18v2"/>',
    wallet: '<path d="M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h11"/><path d="M15.5 12.5h4.5v4h-4.5a2 2 0 0 1 0-4Z"/>',
    gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
    music: '<path d="M9 18V5l11-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/>', check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>', x: '<path d="M6 6l12 12M18 6 6 18"/>',
    link: '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1.2 1.2"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1.2-1.2"/>',
    dollar: '<path d="M12 2.5v19"/><path d="M17 6.5c-1-1.3-2.7-2-5-2-2.8 0-4.5 1.4-4.5 3.4 0 4.8 10 2.4 10 7.4 0 2.1-1.9 3.6-5 3.6-2.4 0-4.4-.8-5.5-2.4"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>', copy: '<rect x="8" y="8" width="12" height="12" rx="2.5"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
    share: '<path d="M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7"/><path d="M12 3v13M7.5 7.5 12 3l4.5 4.5"/>', edit: '<path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/>',
    send: '<path d="M21 3 3 10.5l7 3 3 7z"/><path d="m10 13.5 4-4"/>', phone: '<rect x="6.5" y="2.5" width="11" height="19" rx="2.5"/><path d="M11 18h2"/>',
    coin: '<circle cx="12" cy="12" r="8.5"/><path d="M14.8 9.4c-.6-.8-1.6-1.2-2.8-1.2-1.7 0-2.7.9-2.7 2 0 2.8 5.9 1.4 5.9 4.3 0 1.2-1.1 2.1-2.9 2.1-1.4 0-2.6-.5-3.2-1.4M12 6.5v11"/>',
    star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>', info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
    shield: '<path d="M12 3 4.5 6v6c0 4.2 3.2 7.7 7.5 9 4.3-1.3 7.5-4.8 7.5-9V6z"/><path d="m9 12 2 2 4-4"/>', cal: '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M8 3v4M16 3v4M3.5 10h17"/>',
    arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>', back: '<path d="M15 5l-7 7 7 7"/>', bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
    eye: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>', refresh: '<path d="M20 11a8 8 0 0 0-14.3-4.8L4 8"/><path d="M4 4v4h4M4 13a8 8 0 0 0 14.3 4.8L20 16"/><path d="M20 20v-4h-4"/>',
    chat: '<path d="M4.5 5.5h15a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H9.5L5 20v-3.5h-.5a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1z"/><path d="M8 10h8M8 13h5"/>',
    gift: '<rect x="3.5" y="8" width="17" height="12.5" rx="2"/><path d="M12 8v12.5M3.5 12.5h17M12 8C9.5 8 7.5 6.8 7.5 5.2 7.5 3.6 9.6 3.2 12 8c2.4-4.8 4.5-4.4 4.5-2.8C16.5 6.8 14.5 8 12 8"/>',
    rocket: '<path d="M5 15c-1.5 1-2 4-2 6 2 0 5-.5 6-2"/><path d="M9 15 6 12c1-4 4.5-8.5 12-9-.5 7.5-5 11-9 12z"/><circle cx="15" cy="9" r="1.5"/>',
    // the manager desk (2026-11-27)
    desk: '<rect x="3.5" y="4" width="17" height="16" rx="2.5"/><path d="M3.5 9.5h17M9.5 9.5V20"/>', lock: '<rect x="5" y="10.5" width="14" height="10" rx="2.5"/><path d="M8.5 10.5V7.8a3.5 3.5 0 0 1 7 0v2.7"/>',
    search: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>', del: '<path d="M9 5h10a1.5 1.5 0 0 1 1.5 1.5v11A1.5 1.5 0 0 1 19 19H9l-5.5-7z"/><path d="m12 9.5 5 5M17 9.5l-5 5"/>',
    // Promote your link (2026-11-29)
    mega: '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/>',
    image: '<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="m20.5 16-4.5-4.5L6 19.5"/>'
  };
  function icon(n, cls) { var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('class', 'i' + (cls ? ' ' + cls : '')); s.setAttribute('aria-hidden', 'true'); s.innerHTML = P[n] || ''; return s; }
  function tikIcon() { var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('class', 'i s'); s.setAttribute('aria-hidden', 'true'); s.innerHTML = '<path d="M14 3v11.5a3.5 3.5 0 1 1-3-3.46" /><path d="M14 3c.4 2.6 2.1 4.3 5 4.6"/>'; return s; }

  /* ------------------------------------------------------------------ money & dates */
  function usd(micro) {
    var v = (micro || 0) / 1e6, a = Math.abs(v);
    var dp = a > 0 && a < 0.1 ? 3 : 2;
    return (v < 0 ? '-' : '') + '$' + a.toLocaleString('en-US', { minimumFractionDigits: dp, maximumFractionDigits: dp });
  }
  function phpOf(micro) { var r = (S.me && S.me.money && S.me.money.usd_per_php) || (1 / 60); return (micro || 0) / 1e6 / r; }
  function local(micro) {
    if (!S.me || S.me.member.currency !== 'PHP') return '';
    var p = phpOf(micro);
    return '≈ ₱' + p.toLocaleString('en-US', { minimumFractionDigits: p < 100 ? 2 : 0, maximumFractionDigits: p < 100 ? 2 : 0 });
  }
  function rewardText(amount, cur) { return cur === 'USD' ? '$' + Number(amount).toFixed(amount % 1 ? 2 : 0) : '₱' + Number(amount).toLocaleString('en-US'); }
  /** A price in US dollars: "US$2", "US$2.50". */
  function usdP(v) { v = Number(v) || 0; return 'US$' + (Math.round(v * 100) % 100 ? v.toFixed(2) : String(Math.round(v))); }
  function day(d, opts) { if (!d) return ''; var dt = new Date(d.length <= 10 ? d + 'T12:00:00+08:00' : d.replace(' ', 'T') + 'Z'); return dt.toLocaleDateString(S.lang === 'fil' ? 'fil-PH' : 'en-US', opts || { month: 'short', day: 'numeric' }); }
  function num(n) { return Number(n || 0).toLocaleString('en-US'); }
  function compact(n) { n = Number(n || 0); var f = function (v, d) { return v.toFixed(d).replace(/\.0$/, ''); }; return n >= 1e6 ? f(n / 1e6, n >= 1e7 ? 0 : 1) + 'M' : n >= 1e3 ? f(n / 1e3, n >= 1e4 ? 0 : 1) + 'K' : String(n); }

  /* ------------------------------------------------------------------ api */
  function api(route, body) {
    var opts = { method: body === undefined ? 'GET' : 'POST', headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' };
    if (S.token) opts.headers['X-Pm-Session'] = S.token;
    if (body !== undefined) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    // 'anon&cursor=10': the route, then query fields the caller already encoded (2026-12-19).
    var qi = route.indexOf('&'), path = qi > 0 ? route.slice(0, qi) : route, query = qi > 0 ? route.slice(qi) : '';
    var url = BOOT.api + (BOOT.api.indexOf('?') < 0 ? '?' : '&') + 'r=' + encodeURIComponent(path) + query;
    return fetch(url, opts).then(function (r) { return r.json().catch(function () { return { ok: false, error: { code: 'HTTP_' + r.status, message: t('err') } }; }); }, function () {
      throw { code: 'OFFLINE', message: t('offline') };
    }).then(function (j) {
      if (j && j.ok) return j.data;
      var e = (j && j.error) || {}; var err = { code: e.code || 'ERROR', message: e.message || t('err'), fields: e.field_errors || e.fields || {}, details: e.details || {} };
      if ((err.code === 'AUTH_EXPIRED' || err.code === 'AUTH_REQUIRED') && route !== 'auth' && tg && tg.initData && !api._retry) {
        api._retry = true;
        return signIn().then(function () { api._retry = false; return api(route, body); });
      }
      throw err;
    });
  }
  function fieldError(err) { if (!err) return t('err'); var f = err.fields || {}; for (var k in f) return f[k]; return err.message || t('err'); }

  /* ------------------------------------------------------------------ feedback */
  var toastEl = null, toastT = 0;
  function toast(msg, kind) {
    if (!toastEl) { toastEl = h('div', { class: 'toast', role: 'status' }); document.body.appendChild(toastEl); }
    toastEl.className = 'toast ' + (kind || 'ok'); toastEl.innerHTML = '';
    add(toastEl, [icon(kind === 'bad' ? 'info' : 'check', 's'), h('span', { text: msg })]);
    requestAnimationFrame(function () { toastEl.classList.add('on'); });
    clearTimeout(toastT); toastT = setTimeout(function () { toastEl.classList.remove('on'); }, 2600);
    haptic(kind === 'bad' ? 'error' : 'success');
  }
  function haptic(k) { try { if (!tg || !tg.HapticFeedback) return; if (k === 'success' || k === 'error' || k === 'warning') tg.HapticFeedback.notificationOccurred(k); else tg.HapticFeedback.impactOccurred(k || 'light'); } catch (e) {} }
  function busy(btn, p) { btn.classList.add('busy'); return p.then(function (r) { btn.classList.remove('busy'); return r; }, function (e) { btn.classList.remove('busy'); throw e; }); }
  function copyText(s) {
    haptic('light');
    var done = function () { toast(t('copied')); };
    if (navigator.clipboard && navigator.clipboard.writeText) return navigator.clipboard.writeText(s).then(done, function () { fallback(); });
    fallback();
    function fallback() { var ta = h('textarea', { style: 'position:fixed;opacity:0;top:0' }); ta.value = s; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); done(); } catch (e) {} ta.remove(); }
  }
  function shareLink(url, text) {
    var u = 'https://t.me/share/url?url=' + encodeURIComponent(url) + '&text=' + encodeURIComponent(text);
    if (tg && tg.openTelegramLink) tg.openTelegramLink(u); else window.open(u, '_blank');
  }
  function openExt(url) { if (tg && tg.openLink) tg.openLink(url); else window.open(url, '_blank', 'noopener'); }

  /* ------------------------------------------------------------------ sheet */
  function sheet(title, build) {
    closeSheet(true);
    var scrim = h('div', { class: 'scrim' }), body = h('div', { class: 'sb' });
    var box = h('div', { class: 'sheet', role: 'dialog', 'aria-modal': 'true', 'aria-label': title },
      h('div', { class: 'grab' }), h('div', { class: 'sh' }, h('h3', { text: title }), h('button', { class: 'icon-btn', 'aria-label': 'Close', on: { click: function () { closeSheet(); } } }, icon('x', 's'))), body);
    document.body.appendChild(scrim); document.body.appendChild(box);
    scrim.addEventListener('click', function () { closeSheet(); });
    var close = function (instant) {
      if (S.sheetClose !== close) return;
      S.sheetClose = null;
      S.sheetShut = Date.now();
      box.classList.remove('on'); scrim.classList.remove('on');
      // Over the manager desk the Back button stays: it closes the desk next.
      if (tg && tg.BackButton) { try { tg.BackButton.offClick(onBack); if (!D.el) tg.BackButton.hide(); } catch (e) {} }
      setTimeout(function () { box.remove(); scrim.remove(); }, instant ? 0 : 300);
      if (box._onClose) box._onClose();
    };
    function onBack() { closeSheet(); }
    S.sheetClose = close;
    if (tg && tg.BackButton) { try { tg.BackButton.onClick(onBack); tg.BackButton.show(); } catch (e) {} }
    build(body, close, box);
    requestAnimationFrame(function () { scrim.classList.add('on'); box.classList.add('on'); });
    return box;
  }
  function closeSheet(instant) { if (S.sheetClose) S.sheetClose(instant); }

  /* ------------------------------------------------------------------ frame */
  var TABS = [['home', 'home'], ['clips', 'play'], ['invite', 'users'], ['wallet', 'wallet']];
  function frame(screen) {
    app.innerHTML = '';
    app.appendChild(screen);
    var bar = h('nav', { class: 'tabs', role: 'tablist' });
    TABS.forEach(function (tb) {
      var b = h('button', { class: 'tab', role: 'tab', 'aria-selected': S.tab === tb[0] ? 'true' : 'false', on: { click: function () { if (S.tab !== tb[0]) { haptic('light'); go(tb[0]); } } } },
        icon(tb[1]), h('span', { text: t('tab_' + tb[0]) }));
      bar.appendChild(b);
    });
    app.appendChild(bar);
  }
  function go(tab) {
    S.tab = tab; clearTimeout(S.pollT); clearTimeout(S.homeT);
    ({ home: renderHome, clips: renderClips, invite: renderInvite, wallet: renderWallet })[tab]();
  }

  /* ------------------------------------------------------------------ home */
  function renderHome() {
    var me = S.me, m = me.money, mb = me.member;
    var scr = h('section', { class: 'screen home' });
    var n = 0, rise = function (el) { el.style.setProperty('--i', String(n++)); return el; };
    var verified = me.tiktok.status === 'approved';
    // 1 · who: photo (ring once TikTok is verified), name, @username, TikTok and the settings button
    var ava = h('div', { class: 'ava' + (verified ? ' ring' : '') });
    if (mb.photo) ava.appendChild(h('img', { src: mb.photo, alt: '', referrerpolicy: 'no-referrer', on: { error: function () { ava.textContent = (mb.first_name || 'P').charAt(0); } } }));
    else ava.textContent = (mb.first_name || mb.name || 'P').charAt(0).toUpperCase();
    var ttc = verified
      ? h('span', { class: 'tt', title: t('tiktok_views') }, tikIcon(), h('span', { class: 'ell', text: '@' + me.tiktok.handle }))
      : h('button', { class: 'tt off', on: { click: function () { go('clips'); } } }, tikIcon(), h('span', { text: t('connect_tt') }));
    scr.appendChild(rise(h('header', { class: 'top' }, ava,
      h('div', { class: 'who' }, h('b', { class: 'ell', text: mb.name }), h('div', { class: 'meta' }, mb.tg_username ? h('span', { class: 'un ell', text: '@' + mb.tg_username }) : null, ttc)),
      // Promote your link on phones where its card does not fit one screen (fitPromo): the same sheet, a dot until opened once
      h('button', { class: 'icon-btn pm-promo-ic', 'aria-label': t('pr_home_t'), on: { click: function () { promoteSheet(); } } }, icon('mega'),
        promoSeen() ? null : h('span', { class: 'udot', 'aria-hidden': 'true' })),
      me.agent && me.agent.desk ? h('button', { class: 'icon-btn dk-entry', 'aria-label': t('dk_title'), on: { click: deskOpen } }, icon('desk')) : null,
      h('button', { class: 'icon-btn', 'aria-label': t('settings'), on: { click: settingsSheet } }, icon('gear'),
        me.support && me.support.unread ? h('span', { class: 'udot', 'aria-label': t('support') }) : null))));
    // 2 · income: the total, its 7-day trend, where it comes from (TikTok views + invites) and the next payout
    var big = h('div', { class: 'big', text: usd(0) });
    var sched = m.schedule, prog = Math.max(0, Math.min(1, sched.progress || 0));
    var todayMicro = me.today && me.today.micro || 0;
    var live = (me.agent.earns || me.agent.status === 'approved') && me.today && me.today.ads > 0;
    var toGo = Math.max(0, (sched.min_micro || 0) - m.available);
    scr.appendChild(rise(h('div', { class: 'money' },
      h('div', { class: 'mhead' }, h('span', { class: 'lbl', text: t('total') }), live ? h('span', { class: 'live' }, h('i'), t('live')) : h('span', { class: 'lbl2', text: t('last7') })),
      h('div', { class: 'mmain' },
        h('div', { class: 'mnum' }, big, h('span', { class: 'loc', text: [local(m.earned), todayMicro > 0 ? '+' + usd(todayMicro) + ' ' + t('today') : ''].filter(Boolean).join(' · ') })),
        spark(me.trend || [])),
      h('div', { class: 'formula', role: 'img', 'aria-label': t('tiktok_views') + ' ' + usd(m.clips) + ' + ' + t('invites') + ' ' + usd(m.invites) + ' = ' + usd(m.earned) },
        h('div', { class: 'part c' }, h('span', { class: 'pi' }, icon('play', 's')), h('span', { class: 'pt' }, h('small', { text: t('tiktok_views') }), h('b', { class: 'num', text: usd(m.clips) }))),
        h('span', { class: 'op', 'aria-hidden': 'true', text: '+' }),
        h('div', { class: 'part v' }, h('span', { class: 'pi' }, icon('users', 's')), h('span', { class: 'pt' }, h('small', { text: t('invites') }), h('b', { class: 'num', text: usd(m.invites) })))),
      h('button', { class: 'pay', on: { click: function () { go('wallet'); } } },
        h('span', { class: 'ps' }, h('small', { text: t('available') }), h('b', { class: 'num mint', text: usd(m.available) })),
        h('span', { class: 'ps' }, h('small', { text: t('hold') }), h('b', { class: 'num gold', text: usd(m.hold) })),
        h('span', { class: 'ps end' }, h('small', { text: t('next_payout') }), h('b', null, day(sched.run), icon('arrow', 's'))),
        h('span', { class: 'pbar', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': String(Math.round(prog * 100)), 'aria-label': t('next_payout') },
          h('i', { style: 'transform:scaleX(' + Math.max(0.02, prog).toFixed(3) + ')' })),
        h('span', { class: 'pcap' }, h('span', { text: sched.ready ? t('pay_ready') : t('pay_to_go', { v: usd(toGo) }) }), h('span', { class: 'num', text: t('min_is', { v: usd(sched.min_micro) }) }))))));
    countUp(big, m.earned);
    // 3 · quick actions (what a member does most; a dot marks what still needs them)
    var qa = [
      [verified ? 'play' : 'shield', verified ? t('qa_clip') : t('qa_verify'), function () { if (verified) submitSheet(); else go('clips'); }, 'c', !verified],
      ['users', t('qa_invite'), function () { go('invite'); }, 'v', false],
      ['wallet', t('qa_payout'), function () { go('wallet'); }, 'm', !sched.wallet],
      ['chat', t('support'), function () { supportSheet('general'); }, 's', !!(me.support && me.support.unread)],
    ];
    scr.appendChild(rise(h('nav', { class: 'qa', 'aria-label': t('quick') }, qa.map(function (q) {
      return h('button', { class: 'q ' + q[3], on: { click: q[2] } }, h('span', { class: 'qi' }, icon(q[0]), q[4] ? h('i', { class: 'qd', 'aria-hidden': 'true' }) : null), h('span', { class: 'ql', text: q[1] }));
    }))));
    // 4 · earn while you sleep
    scr.appendChild(rise(h('button', { class: 'sleep', on: { click: function () { howSheet(1); } } },
      h('div', { class: 'art', 'aria-hidden': 'true' }, h('span', { class: 'z', text: 'z' }), h('span', { class: 'z', text: 'z' }), h('span', { class: 'z', text: 'Z' }), sleepArt()),
      h('div', { class: 'st' }, h('b', { text: t('sleep_t', { v: '$' + me.config.earn_up_to_usd }) }), h('span', { text: t('sleep_s') })),
      h('span', { class: 'go' }, icon('arrow', 's')))));
    // 5 · goals: today's and this week's goal in one compact card — the details and the claim buttons open in a sheet
    var ms = me.missions, d = ms.daily, w = ms.weekly;
    var goalRow = function (kind, g, title, icn) {
      var pct = Math.max(0.02, Math.min(1, g.progress / Math.max(1, g.target)));
      var state = g.claimed ? h('span', { class: 'gc ok', text: '✓ ' + t('claimed') })
        : (g.claimable ? h('span', { class: 'gc go', text: t('claim') }) : h('span', { class: 'gc num', text: num(g.progress) + '/' + num(g.target) }));
      return h('button', { class: 'goal ' + kind, 'aria-label': t(kind === 'd' ? 'daily' : 'weekly') + ' · ' + title, on: { click: goalsSheet } },
        h('span', { class: 'gi' }, icon(icn)),
        h('span', { class: 'gt' }, h('small', { text: t(kind === 'd' ? 'daily' : 'weekly') }), h('b', { text: title }),
          h('span', { class: 'gbar' }, h('i', { style: 'transform:scaleX(' + pct.toFixed(3) + ')' }))),
        h('span', { class: 'ge' }, h('span', { class: 'rw', text: rewardText(g.reward, g.currency) }), state));
    };
    scr.appendChild(rise(h('div', { class: 'goals' },
      goalRow('d', d, t('invite_n', { n: d.target }), 'users'),
      goalRow('w', w, t('friends_ab', { a: num(w.progress), b: num(w.target) }), 'star'))));
    // 6 · Promote your link (owner, 2026-11-29): the team posts a member's referral link or app in our communities
    var pc = me.config || {};
    scr.appendChild(rise(h('button', { class: 'promo-cta', on: { click: function () { promoteSheet(); } } },
      h('span', { class: 'pci', 'aria-hidden': 'true' }, icon('mega')),
      h('span', { class: 'pct' }, h('b', { text: t('pr_home_t') }),
        h('small', { text: t('pr_home_s', { n: pc.promo_communities || 5, p: usdP(pc.promo_post_usd != null ? pc.promo_post_usd : 2) }) })),
      h('span', { class: 'go', 'aria-hidden': 'true' }, icon('arrow', 's')))));
    // 7 · approved clips everyone can watch to learn the style (tall screens; always in Clips › Top clips)
    var row = h('div', { class: 'tsrow' });
    var strip = h('div', { class: 'topstrip' }, h('div', { class: 'hd' }, h('small', { text: t('top_clips') }),
      h('button', { class: 'see', on: { click: function () { S.clipSeg = 'top'; go('clips'); } } }, t('see_all'), icon('arrow', 's'))), row);
    scr.appendChild(rise(strip));
    var fill = function (clips) {
      row.innerHTML = '';
      clips.slice(0, 8).forEach(function (c) { row.appendChild(clipTile(c)); });
      if (!clips.length) strip.style.display = 'none';
    };
    if (S.gallery) fill(S.gallery); else api('gallery').then(function (r) { S.gallery = r.clips; if (row.isConnected) { fill(r.clips); fitPromo(scr); } }, function () { strip.style.display = 'none'; });
    frame(scr);
    requestAnimationFrame(function () { fitPromo(scr); });
    S.homeT = setTimeout(function () { if (S.tab === 'home' && !S.sheetClose) refreshMe().then(function () { if (S.tab === 'home' && !S.sheetClose) renderHome(); }, function () {}); }, 60000);
  }
  /* The home stays one screen (owner): the "Promote your link" card shows when it fits; otherwise it hides and the
     megaphone in the header opens the same sheet. Measured on the real layout, so large system text is covered too. */
  function fitPromo(scr) {
    if (!scr || !scr.isConnected) return;
    scr.classList.remove('promo-tight');
    if (scr.scrollHeight > scr.clientHeight + 1) scr.classList.add('promo-tight');
  }
  function promoSeen() { try { return localStorage.getItem('pm_promo_seen') === '1'; } catch (e) { return true; } }
  /* A clip card that never looks empty: the cover when TikTok gave one, otherwise a designed placeholder. */
  function clipTile(c) {
    var b = h('button', { class: 'tc', 'aria-label': '@' + c.author + ' · ' + compact(c.views) + ' ' + t('views'), on: { click: function () { playerSheet(c); } } },
      h('span', { class: 'tcg', 'aria-hidden': 'true' }, tikIcon()));
    if (c.thumb) b.appendChild(h('img', { src: c.thumb, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer', on: { error: function (e) { e.target.remove(); } } }));
    b.appendChild(h('span', { class: 'tcp', 'aria-hidden': 'true' }, icon('play', 's')));
    b.appendChild(h('span', { class: 'tcm' }, h('b', { class: 'num' }, icon('eye', 's'), compact(c.views)), h('small', { class: 'ell', text: '@' + c.author })));
    return b;
  }
  /* The 7-day income line of the home card: a quiet line, today's point in mint (tap → the wallet's full chart). */
  function spark(days) {
    var vals = days.map(function (d) { return Number(d.micro) || 0; });
    var wrap = h('div', { class: 'spark', role: 'img', 'aria-label': t('last7') + ': ' + days.map(function (d) { return day(d.day) + ' ' + usd(d.micro); }).join(', ') });
    if (vals.length < 2) return wrap;
    var W = 108, H = 40, P = 5, max = Math.max.apply(null, vals.concat([1]));
    var pts = vals.map(function (v, i) { return [P + i * (W - 2 * P) / (vals.length - 1), H - P - (v / max) * (H - 2 * P)]; });
    var line = pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }).join(' ');
    var area = line + ' L' + pts[pts.length - 1][0].toFixed(1) + ' ' + (H - 1) + ' L' + pts[0][0].toFixed(1) + ' ' + (H - 1) + ' Z';
    var last = pts[pts.length - 1];
    wrap.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" aria-hidden="true"><defs><linearGradient id="spf" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3CF2C4" stop-opacity=".22"/><stop offset="1" stop-color="#3CF2C4" stop-opacity="0"/></linearGradient></defs>'
      + '<path d="' + area + '" fill="url(#spf)"/><path class="sl" d="' + line + '" fill="none" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>'
      + '<circle cx="' + last[0].toFixed(1) + '" cy="' + last[1].toFixed(1) + '" r="4.5" class="sd"/></svg>';
    return wrap;
  }
  function countUp(el, micro) {
    if (S.counted || !micro) { el.textContent = usd(micro); return; }
    S.counted = true;
    var t0 = performance.now(), dur = 900;
    (function step(now) { var k = Math.min(1, (now - t0) / dur); k = 1 - Math.pow(1 - k, 3); el.textContent = usd(Math.round(micro * k)); if (k < 1) requestAnimationFrame(step); })(t0);
  }
  function sleepArt() {
    var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('viewBox', '0 0 62 56'); s.setAttribute('aria-hidden', 'true');
    s.innerHTML = '<defs><linearGradient id="mn" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFF4C2"/><stop offset="1" stop-color="#FFC857"/></linearGradient></defs>' +
      '<path d="M30 6a20 20 0 1 0 20 25A16 16 0 0 1 30 6z" fill="url(#mn)"/>' +
      '<circle class="tw" cx="52" cy="10" r="1.6" fill="#fff"/><circle class="tw2" cx="8" cy="12" r="1.2" fill="#fff"/><circle class="tw" cx="56" cy="38" r="1.1" fill="#C9C2FF"/>' +
      '<g class="coin"><circle cx="46" cy="46" r="7.5" fill="#3CF2C4"/><path d="M48.4 43.6c-.5-.6-1.3-1-2.4-1-1.4 0-2.2.7-2.2 1.6 0 2.3 4.8 1.1 4.8 3.5 0 1-.9 1.7-2.4 1.7-1.1 0-2.1-.4-2.6-1.1M46 41.2v9.6" fill="none" stroke="#04130E" stroke-width="1.4" stroke-linecap="round"/></g>';
    return s;
  }
  /* Today's and this week's goal in full (owner, 2026-11-20: widgets open in a sheet; Home keeps one compact card). */
  function goalsSheet() {
    sheet(t('goals'), function (body) {
      var ms = S.me.missions, d = ms.daily, w = ms.weekly;
      var C = 2 * Math.PI * 19, off = C * (1 - Math.min(1, d.progress / d.target));
      var ring = h('div', { class: 'ring', html: '<svg viewBox="0 0 46 46" aria-hidden="true"><circle class="tr" cx="23" cy="23" r="19" fill="none" stroke-width="5"/><circle class="pr" cx="23" cy="23" r="19" fill="none" stroke-width="5" stroke-linecap="round" stroke-dasharray="' + C.toFixed(1) + '" stroke-dashoffset="' + C.toFixed(1) + '"/></svg>' });
      ring.appendChild(h('b', { class: 'num', text: d.progress + '/' + d.target }));
      setTimeout(function () { var pr = ring.querySelector('.pr'); if (pr) pr.style.strokeDashoffset = off.toFixed(1); }, 80);
      var dBtn = d.claimed ? h('span', { class: 'chip ok' }, icon('check', 's'), t('claimed')) :
        h('button', { class: 'btn xs ' + (d.claimable ? 'primary' : ''), disabled: !d.claimable, on: { click: function (e) { claim('daily', e.currentTarget); } } }, t('claim') + ' ' + rewardText(d.reward, d.currency));
      var wBtn = w.claimed ? h('span', { class: 'chip ok' }, icon('check', 's'), t('claimed')) :
        (w.claimable ? h('button', { class: 'btn xs primary', on: { click: function (e) { claim('weekly', e.currentTarget); } } }, t('claim') + ' ' + rewardText(w.reward, w.currency)) : h('span', { class: 'mfoot', text: t('mon_sun') }));
      body.appendChild(h('div', { class: 'miss' },
        h('div', { class: 'card' }, h('div', { class: 'hd' }, h('small', { text: t('daily') }), h('span', { class: 'rw', text: rewardText(d.reward, d.currency) })),
          h('div', { class: 'row' }, ring, h('div', { class: 'col grow', style: 'gap:2px' }, h('span', { class: 'h3', text: t('invite_n', { n: d.target }) }), h('span', { class: 'mfoot', text: d.claimed ? t('resets') : t('more', { n: Math.max(0, d.target - d.progress) }) }))),
          dBtn),
        h('div', { class: 'card' }, h('div', { class: 'hd' }, h('small', { text: t('weekly') }), h('span', { class: 'rw', text: rewardText(w.reward, w.currency) })),
          h('span', { class: 'h3 num', text: t('friends_ab', { a: num(w.progress), b: num(w.target) }) }),
          h('div', { class: 'mbar' }, h('i', { style: 'transform:scaleX(' + Math.max(0.01, Math.min(1, w.progress / w.target)).toFixed(3) + ')' })),
          wBtn)));
      body.appendChild(h('p', { class: 'sub', text: t('goals_note') }));
    });
  }
  function claim(kind, btn) {
    busy(btn, api('missions/claim', { mission: kind })).then(function (r) {
      S.me.missions = r.missions; S.me.money = r.money; toast(t('claimed') + ' ✓'); closeSheet(); renderHome();
    }, function (e) { toast(fieldError(e), 'bad'); });
  }

  /* ------------------------------------------------------------------ clips */
  function renderClips() {
    var me = S.me, tt = me.tiktok;
    var scr = h('section', { class: 'screen' });
    if (tt.status !== 'approved') {
      scr.appendChild(verifyHero(tt));
      scr.appendChild(h('span', { class: 'h3', text: t('top_clips') }));
      var g = h('div', { class: 'gal' });
      scr.appendChild(g);
      fillGallery(g);
      frame(scr);
      if (tt.check && tt.check.status === 'checking') pollTiktok();
      return;
    }
    var rules = me.config;
    scr.appendChild(h('div', { class: 'row between' }, h('h2', { class: 'h2', text: t('clips_t') }),
      h('span', { class: 'tt' }, tikIcon(), h('span', { class: 'ell', text: '@' + tt.handle }), icon('check', 's'))));
    scr.appendChild(h('div', { class: 'rules' },
      h('div', null, icon('shield'), t('r_account')), h('div', null, icon('link'), t('r_bio')),
      h('div', null, icon('dollar'), t('r_rate', { v: compact(rules.views_per_usd) })), h('div', null, icon('clock'), t('r_age', { d: 14 }))));
    scr.appendChild(h('button', { class: 'btn coral block', on: { click: submitSheet } }, icon('send', 's'), t('submit_clip')));
    var seg = h('div', { class: 'seg', role: 'tablist' });
    [['mine', t('my_clips')], ['top', t('top_clips')]].forEach(function (s) {
      seg.appendChild(h('button', { 'aria-pressed': S.clipSeg === s[0] ? 'true' : 'false', on: { click: function () { S.clipSeg = s[0]; renderClips(); } } }, s[1]));
    });
    scr.appendChild(seg);
    var area = h('div', { class: S.clipSeg === 'top' ? 'gal' : 'list', style: 'flex:1' });
    scr.appendChild(area);
    frame(scr);
    if (S.clipSeg === 'top') { fillGallery(area); return; }
    area.appendChild(h('div', { class: 'skel', style: 'height:84px' }));
    api('clips').then(function (r) { S.clips = r; if (S.tab !== 'clips' || S.clipSeg !== 'mine') return; area.innerHTML = ''; fillMine(area, r.mine); }, function (e) { area.innerHTML = ''; area.appendChild(h('div', { class: 'empty', text: e.message })); });
  }
  function fillMine(area, list) {
    if (!list.length) { area.appendChild(h('div', { class: 'empty' }, icon('play'), h('span', { text: t('no_clips') }))); return; }
    list.forEach(function (c) {
      var st = { review: ['wait', t('st_review')], approved: ['ok', t('st_approved')], declined: ['bad', t('st_declined')], recount: ['info', t('st_recount')] }[c.status] || ['', c.status];
      var th = h('div', { class: 'thumb' }); if (c.thumb) th.appendChild(h('img', { src: c.thumb, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' })); else th.appendChild(icon('play'));
      var right = c.status === 'approved' ? h('div', { class: 'col', style: 'align-items:flex-end' }, h('b', { class: 'num mint', text: usd(c.reward_micro) }), h('span', { class: 'tiny num', text: compact(c.views) + ' ' + t('views') })) : null;
      var row = h('div', { class: 'clip' }, th, h('div', { class: 'col grow' }, h('span', { class: 'chip ' + st[0], text: st[1] }), h('span', { class: 'sub ell', text: c.caption || c.url }),
        c.status === 'declined' && c.reason ? h('span', { class: 'tiny coral ell', text: c.reason }) : null,
        c.can_recount ? h('button', { class: 'btn xs', style: 'align-self:flex-start', on: { click: function (e) { e.stopPropagation(); busy(e.currentTarget, api('clips/recount', { id: c.id })).then(function () { toast(t('recount_ok')); renderClips(); }, function (er) { toast(fieldError(er), 'bad'); }); } } }, icon('refresh', 's'), t('recount')) : null), right);
      row.addEventListener('click', function () { playerSheet(c); });
      area.appendChild(row);
    });
  }
  function fillGallery(g) {
    var paint = function (clips) {
      g.innerHTML = '';
      if (!clips.length) { g.style.display = 'flex'; g.appendChild(h('div', { class: 'empty', style: 'grid-column:1/-1' }, icon('star'), h('span', { text: t('no_top') }))); return; }
      clips.forEach(function (c) {
        var b = h('button', { 'aria-label': '@' + c.author + ' ' + compact(c.views) + ' ' + t('views'), on: { click: function () { playerSheet(c); } } });
        if (c.thumb) b.appendChild(h('img', { src: c.thumb, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' }));
        if (c.featured) b.appendChild(h('span', { class: 'feat', text: '★' }));
        b.appendChild(h('span', { class: 'pl' }, icon('play')));
        b.appendChild(h('div', { class: 'ov' }, h('b', { class: 'num' }, icon('eye', 's'), compact(c.views)), h('small', { text: '@' + c.author })));
        g.appendChild(b);
      });
    };
    if (S.gallery) { paint(S.gallery); return; }
    for (var i = 0; i < 6; i++) g.appendChild(h('div', { class: 'skel', style: 'aspect-ratio:9/14' }));
    api('gallery').then(function (r) { S.gallery = r.clips; paint(r.clips); }, function () { g.innerHTML = ''; });
  }
  function verifyHero(tt) {
    var c = tt.check, code = c ? c.code : 'WAIZ-000000', st = c ? c.status : 'none';
    var hero = h('div', { class: 'hero' });
    if (tt.status === 'approved') {
      hero.appendChild(h('div', { class: 'scan' }, h('div', { class: 'c' }, tikIcon())));
      hero.appendChild(h('h2', { class: 'h2', text: 'TikTok @' + tt.handle + ' is verified' }));
      hero.appendChild(h('p', { class: 'sub', style: 'margin:0', text: 'To connect a different account, ask support to reopen verification. The new account must pass the same bio check.' }));
      hero.appendChild(h('button', { class: 'btn coral block', on: { click: function () {
        supportSheet('tiktok_change', 'Please help me change my verified TikTok account from @' + tt.handle + '. Please reopen verification so I can connect my new account.');
      } } }, icon('chat', 's'), 'Request TikTok account change'));
      return hero;
    }
    if (st === 'checking' || st === 'admin') {
      hero.appendChild(h('div', { class: 'scan' }, h('div', { class: 'r1' }), h('div', { class: 'r2' }), h('div', { class: 'pulse' }), h('div', { class: 'c' }, tikIcon())));
      hero.appendChild(h('h2', { class: 'h2', text: t('reviewing', { h: c.handle }) }));
      hero.appendChild(h('p', { class: 'sub', style: 'margin:0', text: st === 'admin' ? t('admin_s') : t('reviewing_s') }));
      hero.appendChild(h('span', { class: 'chip vio' }, icon('shield', 's'), code));
      if (st === 'checking') hero.appendChild(h('button', { class: 'btn sm', on: { click: function (e) { busy(e.currentTarget, api('tiktok/check', {})).then(function (r) { S.me.tiktok = r; if (r.status === 'approved') { toast('✓ @' + r.handle); refreshMe().then(function () { go('clips'); }); } else renderClips(); }, function (er) { toast(fieldError(er), 'bad'); }); } } }, icon('refresh', 's'), t('check_now')));
      return hero;
    }
    hero.appendChild(phoneArt(code));
    hero.appendChild(h('h2', { class: 'h2', text: t('verify_t') }));
    hero.appendChild(h('p', { class: 'sub', style: 'margin:0', text: t('verify_s') }));
    if (st === 'declined' || tt.status === 'declined') hero.appendChild(h('span', { class: 'chip bad' }, icon('info', 's'), (c && c.reason) || t('declined')));
    hero.appendChild(h('button', { class: 'btn coral block', on: { click: verifySheet } }, tikIcon(), st === 'declined' ? t('try_again') : t('verify_btn')));
    return hero;
  }
  function phoneArt(code) {
    var bio = h('div', { class: 'bio' }, 'Hi! I share Waiz Earn ✨ ', h('span', { class: 'code' }), h('span', { class: 'caret' }), h('span', { class: 'tag', text: 'BIO' }));
    var ph = h('div', { class: 'phone', 'aria-hidden': 'true' },
      h('div', { class: 'pa' }, h('div', { class: 'pav' }), h('div', { class: 'ph', text: '@yourname' }),
        h('div', { class: 'pst' }, h('span', null, h('b', { text: '128' }), 'Following'), h('span', null, h('b', { text: '9.4K' }), 'Followers'), h('span', null, h('b', { text: '52K' }), 'Likes')),
        h('div', { class: 'pbtn', text: 'Edit profile' })), bio);
    var el = bio.querySelector('.code'), i = 0;
    (function type() { if (!ph.isConnected && i > 0) return; el.textContent = code.slice(0, i); i = i > code.length + 6 ? 0 : i + 1; setTimeout(type, i === 0 ? 900 : 140); })();
    return ph;
  }
  function pollTiktok() {
    clearTimeout(S.pollT);
    S.pollT = setTimeout(function () {
      if (S.tab !== 'clips') return;
      api('tiktok').then(function (r) {
        var was = S.me.tiktok.check && S.me.tiktok.check.status;
        S.me.tiktok = r;
        if (r.status === 'approved') { toast('✓ @' + r.handle); haptic('success'); refreshMe().then(function () { if (S.tab === 'clips') { renderClips(); approvedSheet(); } }); return; }
        if (S.tab === 'clips' && !S.sheetClose && (r.check && r.check.status) !== was) renderClips();
        if (r.check && r.check.status === 'checking') pollTiktok();
      }, function () { pollTiktok(); });
    }, 12000);
  }
  function verifySheet() {
    api('tiktok/code', {}).then(function (st) {
      S.me.tiktok = st;
      var code = st.check ? st.check.code : '';
      sheet(t('verify_t'), function (body, close) {
        var inp = h('input', { class: 'input', type: 'text', autocomplete: 'off', autocapitalize: 'off', spellcheck: 'false', placeholder: t('handle_ph'), value: (st.check && st.check.handle) || '' });
        var err = h('div', { class: 'err' });
        var go2 = h('button', { class: 'btn coral block' }, tikIcon(), t('check_bio'));
        go2.addEventListener('click', function () {
          err.textContent = '';
          if (!inp.value.trim()) { err.textContent = t('handle_ph'); inp.focus(); return; }
          busy(go2, api('tiktok/submit', { handle: inp.value.trim() })).then(function (r) {
            S.me.tiktok = r; close();
            if (r.status === 'approved') { refreshMe().then(function () { go('clips'); approvedSheet(); }); }
            else { go('clips'); pollTiktok(); }
          }, function (e) { err.textContent = fieldError(e); haptic('error'); });
        });
        add(body, [
          h('div', { class: 'steps' },
            h('div', { class: 'step' }, h('span', { class: 'sn', text: '1' }), h('div', { class: 'col grow' }, h('b', { text: t('step1') }),
              h('div', { class: 'codebox' }, h('b', { text: code }), h('button', { class: 'btn sm', on: { click: function () { copyText(code); } } }, icon('copy', 's'), t('copy'))))),
            h('div', { class: 'step' }, h('span', { class: 'sn', text: '2' }), h('div', { class: 'col grow' }, h('b', { text: t('step2') }), h('span', { class: 'tiny', text: t('step2s') }))),
            h('div', { style: 'display:flex;justify-content:center' }, phoneArt(code)),
            h('div', { class: 'step' }, h('span', { class: 'sn', text: '3' }), h('div', { class: 'col grow' }, h('b', { text: t('step3') }), inp, err))),
          go2, h('p', { class: 'tiny', style: 'margin:0;text-align:center', text: t('reviewing_s') })]);
      });
    }, function (e) { toast(fieldError(e), 'bad'); });
  }
  function approvedSheet() {
    var a = S.me.agent.links;
    sheet('✓ TikTok @' + S.me.tiktok.handle, function (body) {
      add(body, [h('p', { class: 'sub', style: 'margin:0', text: t('approved_bio') }),
        h('div', { class: 'codebox' }, h('b', { style: 'font-size:17px', text: a.bio }), h('button', { class: 'btn sm', on: { click: function () { copyText(a.bio); } } }, icon('copy', 's'), t('copy'))),
        h('button', { class: 'btn primary block', on: { click: function () { closeSheet(); } } }, t('done'))]);
    });
  }
  function submitSheet() {
    var me = S.me, rules = me.config;
    sheet(t('submit_clip'), function (body, close) {
      var inp = h('input', { class: 'input', type: 'url', inputmode: 'url', autocomplete: 'off', placeholder: t('clip_ph') });
      var err = h('div', { class: 'err' });
      var camps = (S.clips && S.clips.campaigns) || [];
      var sel = camps.length > 1 ? h('select', { class: 'input' }, camps.map(function (c) { return h('option', { value: c.id, text: c.title }); })) : null;
      var pasteBtn = navigator.clipboard && navigator.clipboard.readText ? h('button', { class: 'btn sm', on: { click: function () { navigator.clipboard.readText().then(function (v) { inp.value = (v || '').trim(); }, function () {}); } } }, t('paste')) : null;
      var btn = h('button', { class: 'btn coral block' }, icon('send', 's'), t('submit'));
      btn.addEventListener('click', function () {
        err.textContent = '';
        if (!/tiktok\.com/i.test(inp.value)) { err.textContent = t('clip_ph'); inp.focus(); return; }
        busy(btn, api('clips/submit', { url: inp.value.trim(), campaign: sel ? Number(sel.value) : 0 })).then(function (r) {
          close(); toast(t('submitted')); S.clipSeg = 'mine'; renderClips();
        }, function (e) { err.textContent = fieldError(e); haptic('error'); });
      });
      var rl = function (ic, txt) { return h('div', { class: 'row' }, h('span', { class: 'chip ok', style: 'width:30px;justify-content:center;padding:0' }, icon(ic, 's')), h('span', { class: 'sub', text: txt })); };
      add(body, [h('div', { class: 'col', style: 'gap:8px' }, rl('shield', t('from_you', { h: me.tiktok.handle })), rl('link', t('r_bio')),
          rl('clock', t('public_recent', { d: rules.max_age_days || 14 })), rl('dollar', t('rate_line', { v: num(rules.views_per_usd), m: '$' + Number(rules.max_usd || 50) }))),
        sel ? h('div', { class: 'field' }, h('label', { text: t('campaign') }), sel) : null,
        h('div', { class: 'field' }, h('label', { text: t('clip_link') }), h('div', { class: 'row' }, inp, pasteBtn), err), btn]);
      setTimeout(function () { try { inp.focus(); } catch (e) {} }, 350);
    });
  }
  function playerSheet(c) {
    sheet('@' + c.author, function (body) {
      var pl = h('div', { class: 'player' });
      pl.appendChild(h('iframe', { src: 'https://www.tiktok.com/player/v1/' + encodeURIComponent(c.video_id) + '?autoplay=1&description=1&music_info=1&rel=0', allow: 'autoplay; fullscreen; encrypted-media', allowfullscreen: true, title: 'TikTok' }));
      add(body, [pl, h('div', { class: 'row between' }, h('span', { class: 'chip' }, icon('eye', 's'), compact(c.views) + ' ' + t('views')),
        c.reward_micro ? h('span', { class: 'chip ok', text: usd(c.reward_micro) }) : null,
        h('button', { class: 'btn sm', on: { click: function () { openExt(c.url); } } }, tikIcon(), t('open_tt')))]);
    });
  }

  /* ------------------------------------------------------------------ invite */
  function renderInvite() {
    var scr = h('section', { class: 'screen' });
    var paint = function (inv) {
      var ag = inv.agent, cnt = ag.invites, st = ag.status, fm = (inv.missions || {}).first;
      scr.innerHTML = '';
      // Managers (2026-11-26): selected by the team, agent or not — they hold the invite card and earn from friends' ads.
      scr.appendChild(h('div', { class: 'row between' }, h('h2', { class: 'h2', text: t('invite_t') }),
        ag.manager ? h('span', { class: 'chip ok' }, icon('star', 's'), t('manager') + (st === 'approved' ? ' · ' + t('agent') : ''))
          : h('span', { class: 'chip ' + (st === 'approved' ? 'ok' : 'vio') }, st === 'approved' ? icon('check', 's') : icon('users', 's'), st === 'approved' ? t('agent') : t('member'))));
      // ladder
      var stage = st === 'approved' ? 4 : (st === 'applied' ? 3 : (ag.eligible ? 3 : 2));
      var lad = h('div', { class: 'ladder' }, h('div', { class: 'fill', style: 'width:' + (76 * Math.min(1, (stage - 1 + (stage === 2 ? Math.min(1, cnt.counted / Math.max(1, ag.need)) : 0)) / 3)) + '%' }));
      [[t('l_join')], [t('l_friends', { n: ag.need })], [t('l_apply')], [t('l_agent')]].forEach(function (x, i) {
        var n = i + 1, cls = n < stage ? 'done' : (n === stage ? 'cur' : '');
        lad.appendChild(h('div', { class: cls }, h('span', { class: 'n' }, n < stage ? icon('check', 's') : (n === 2 && stage === 2 ? String(cnt.counted) : String(n))), x[0],
          n === 2 && fm && fm.reward_micro > 0 ? h('small', { class: 'lb' + (fm.claimed ? ' ok' : ''), text: fm.claimed ? '✓ ' + usd(fm.reward_micro) : t('first_bonus', { v: usd(fm.reward_micro) }) }) : null));
      });
      scr.appendChild(lad);
      // links
      var L2 = ag.links;
      // The invite code (2026-11-27): a friend whose link lost it on the way (TikTok's in-app browser) sends it to
      // @waizearn_bot — shown beside "Telegram link" (no extra row: the screen stays one screen) and added to the shared text.
      var code = String(L2.code || '').toUpperCase();
      var linkCard = h('div', { class: 'card tight col', style: 'gap:8px' },
        h('div', { class: 'link' }, h('span', { class: 'k tg' }, icon('send', 's')), h('div', { class: 'grow', style: 'min-width:0' }, h('small', { text: code ? t('tg_link_code', { c: code }) : t('tg_link') }), h('code', { text: L2.bot.replace('https://', '') })),
          h('button', { class: 'icon-btn', 'aria-label': t('copy'), on: { click: function () { copyText(L2.bot); } } }, icon('copy', 's')),
          h('button', { class: 'icon-btn', 'aria-label': t('share'), on: { click: function () { shareLink(L2.bot, t('share_text') + (code ? '\n' + t('share_code', { c: code }) : '')); } } }, icon('share', 's'))),
        h('div', { class: 'link' }, h('span', { class: 'k bio' }, tikIcon()), h('div', { class: 'grow', style: 'min-width:0' }, h('small', { text: t('bio_link') }), h('code', { text: L2.handle ? L2.bio : t('set_name') })),
          L2.handle ? h('button', { class: 'icon-btn', 'aria-label': t('copy'), on: { click: function () { copyText(L2.bio); } } }, icon('copy', 's')) : null,
          h('button', { class: 'icon-btn', 'aria-label': t('edit'), on: { click: function () { handleSheet(L2.handle); } } }, icon('edit', 's'))),
        // The invite card (/editinvite, /myinvite in the bot) — managers only (2026-11-26): title, description, image and buttons with their own links.
        ag.card ? h('div', { class: 'link' }, h('span', { class: 'k ic' }, icon('share', 's')), h('div', { class: 'grow', style: 'min-width:0' }, h('small', { text: t('ic_title') }), h('code', { text: '/myinvite' })),
          h('button', { class: 'icon-btn', 'aria-label': t('ic_btn'), on: { click: function () { inviteCardSheet(); } } }, icon('edit', 's'))) : null);
      scr.appendChild(linkCard);
      // rate + flow
      var tier = (ag.tiers || [])[0];
      scr.appendChild(h('div', { class: 'rate' }, h('span', { class: 'chip vio', style: 'width:34px;height:34px;justify-content:center;padding:0;border-radius:11px' }, icon('coin', 's')),
        h('div', { class: 'col grow', style: 'gap:1px' }, h('b', { text: t('rate_t', { v: usd(ag.rate_micro) }) }), tier ? h('span', { class: 'tiny', text: t('rate_tier', { f: compact(tier.followers), v: '$' + Number(tier.usd).toFixed(2) }) }) : null)));
      scr.appendChild(h('div', { class: 'flow' }, h('div', null, h('span', { class: 'b v' }, icon('phone')), t('f1')), h('span', { class: 'ar' }, h('i')),
        h('div', null, h('span', { class: 'b c' }, icon('play')), t('f2')), h('span', { class: 'ar' }, h('i')), h('div', null, h('span', { class: 'b m' }, icon('coin')), t('f3'))));
      // stats + cta
      scr.appendChild(h('div', { class: 'stats3' }, h('div', null, h('small', { text: t('counted') }), h('b', { class: 'num mint', text: num(cnt.counted) })),
        h('div', null, h('small', { text: t('pending') }), h('b', { class: 'num gold', text: num(cnt.pending + cnt.waiting) })), h('div', null, h('small', { text: t('flagged') }), h('b', { class: 'num coral', text: num(cnt.flagged) }))));
      if (fm && fm.claimable) scr.appendChild(h('button', { class: 'btn primary block', on: { click: function (e) { claimFirst(e.currentTarget); } } }, icon('gift', 's'), t('claim_first', { v: usd(fm.reward_micro) })));
      if (ag.earns) scr.appendChild(h('div', { class: 'card tight row today' }, h('span', { class: 'live' }, h('i'), t('earning_today')), h('span', { class: 'grow' }),
        h('div', { class: 'col', style: 'align-items:flex-end;gap:0' }, h('b', { class: 'num mint', text: '+' + usd(inv.today.micro) }), h('span', { class: 'tiny', text: t('ads_by_friends', { n: num(inv.today.ads) }) }))));
      else if (st === 'applied' || (ag.application && ag.application.status === 'pending')) scr.appendChild(h('span', { class: 'chip wait', style: 'align-self:center' }, icon('clock', 's'), t('applied')));
      else if (ag.eligible) scr.appendChild(h('button', { class: 'btn vio block', on: { click: applySheet } }, icon('rocket', 's'), t('apply_btn')));
      else {
        scr.appendChild(h('div', { class: 'tiny', style: 'text-align:center', text: t('apply_more', { n: Math.max(0, ag.need - cnt.counted) }) + ' · ' + t('qualify', { n: ag.qualify_min_ads }) }));
        scr.appendChild(h('button', { class: 'linkbtn', on: { click: function () { supportSheet('agent', t('agent_req')); } } }, icon('chat', 's'), t('ask_team', { n: ag.need })));
      }
      // recent
      var list = h('div', { class: 'card tight list', style: 'flex:1;gap:0' });
      if (!inv.list.length) list.appendChild(h('div', { class: 'empty' }, icon('users'), h('span', { text: t('no_invites') })));
      inv.list.forEach(function (i) {
        var chip = { counted: ['ok', t('st_counted')], pending: ['wait', t('st_pending')], waiting: ['', t('st_waiting')], flagged: ['bad', t('st_flagged')] }[i.state] || ['', i.state];
        var why = i.state === 'flagged' ? (t('why_flag')[i.reason] || '') : (i.apps.length ? i.apps.join(' · ') : '');
        list.appendChild(h('div', { class: 'inv' }, h('span', { class: 'av2', text: (i.name || 'F').charAt(0) }), h('div', { class: 'col grow', style: 'gap:1px' }, h('span', { class: 'h3 ell', text: i.name }), h('span', { class: 'tiny ell', text: why })),
          i.ads ? h('span', { class: 'tiny num', text: num(i.ads) + (i.ads === 1 ? ' ad' : ' ads') }) : null, h('span', { class: 'chip ' + chip[0], text: chip[1] })));
      });
      scr.appendChild(list);
    };
    frame(scr);
    if (S.invite) paint(S.invite); else scr.appendChild(h('div', { class: 'skel', style: 'flex:1' }));
    api('invite').then(function (r) { S.invite = r; S.me.agent = r.agent; S.me.missions = r.missions; if (S.tab === 'invite') paint(r); }, function (e) { if (!S.invite) { scr.innerHTML = ''; scr.appendChild(h('div', { class: 'empty', text: e.message })); } });
  }
  function claimFirst(btn) {
    busy(btn, api('missions/claim', { mission: 'first' })).then(function (r) {
      S.me.missions = r.missions; S.me.money = r.money; if (S.invite) S.invite.missions = r.missions;
      toast(t('claimed') + ' ✓'); haptic('success'); renderInvite();
    }, function (e) { toast(fieldError(e), 'bad'); });
  }
  /* Support: one conversation with the team (replies also arrive in the bot). */
  function supportSheet(topic, prefill) {
    sheet(t('support'), function (body) {
      var cur = topic || 'general';
      var chips = h('div', { class: 'row', style: 'flex-wrap:wrap;gap:6px' });
      ['general', 'agent', 'tiktok', 'tiktok_change', 'clip', 'payout', 'promote'].forEach(function (k) {
        var b = h('button', { class: 'chip' + (k === cur ? ' ok' : ''), 'aria-pressed': k === cur ? 'true' : 'false', text: t('topic_' + k) });
        b.addEventListener('click', function () {
          cur = k;
          Array.prototype.forEach.call(chips.children, function (x) { x.className = 'chip'; x.setAttribute('aria-pressed', 'false'); });
          b.className = 'chip ok'; b.setAttribute('aria-pressed', 'true');
        });
        chips.appendChild(b);
      });
      var log = h('div', { class: 'chat', role: 'log', 'aria-live': 'polite' }, h('div', { class: 'skel', style: 'height:56px' }));
      var inp = h('textarea', { class: 'input', rows: 3, maxlength: 1000, placeholder: t('support_ph'), 'aria-label': t('support_ph') });
      if (prefill) inp.value = prefill;
      var err = h('div', { class: 'err' });
      var btn = h('button', { class: 'btn primary block' }, icon('send', 's'), t('send_msg'));
      var paint = function (th) {
        log.innerHTML = '';
        if (!th.messages.length) log.appendChild(h('div', { class: 'tiny', style: 'text-align:center;padding:10px 4px', text: t('no_msgs') }));
        th.messages.forEach(function (m) {
          log.appendChild(h('div', { class: 'msg ' + (m.author === 'team' ? 'them' : 'me') }, h('p', { text: m.body }),
            h('small', { text: (m.author === 'team' ? t('team') : t('you')) + ' · ' + day(m.at, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) })));
        });
        log.scrollTop = log.scrollHeight;
      };
      btn.addEventListener('click', function () {
        var v = inp.value.trim();
        if (v.length < 3) { err.textContent = t('too_short'); return; }
        busy(btn, api('support/send', { body: v, topic: cur })).then(function (th) { inp.value = ''; err.textContent = ''; paint(th); haptic('success'); toast(t('sent_msg')); },
          function (e) { err.textContent = fieldError(e); haptic('error'); });
      });
      add(body, [h('p', { class: 'sub', style: 'margin:0', text: t('support_s') }), chips, log, h('div', { class: 'field' }, inp, err), btn]);
      api('support').then(function (th) { paint(th); if (S.me && S.me.support) S.me.support.unread = 0; }, function () { log.innerHTML = ''; });
    });
  }
  function handleSheet(cur) {
    sheet(t('handle_t'), function (body, close) {
      var inp = h('input', { class: 'input', type: 'text', autocomplete: 'off', autocapitalize: 'off', spellcheck: 'false', value: cur || '', maxlength: 24 });
      var prev = h('code', { style: 'font:700 13px ui-monospace,Menlo,monospace;color:var(--mint)', text: 'Apps.WaizEarn.com/' + (cur || '') });
      inp.addEventListener('input', function () { inp.value = inp.value.toLowerCase().replace(/[^a-z0-9_.]/g, ''); prev.textContent = 'Apps.WaizEarn.com/' + inp.value; });
      var err = h('div', { class: 'err' });
      var btn = h('button', { class: 'btn primary block', text: t('save') });
      btn.addEventListener('click', function () {
        busy(btn, api('invite/handle', { handle: inp.value })).then(function (r) { S.invite = null; S.me.agent = r.agent; close(); toast(t('saved')); renderInvite(); }, function (e) { err.textContent = fieldError(e); });
      });
      add(body, [h('div', { class: 'codebox', style: 'padding:12px' }, prev), h('div', { class: 'field' }, inp, err), h('p', { class: 'tiny', style: 'margin:0', text: t('handle_n') }), btn]);
    });
  }
  function applySheet() {
    sheet(t('apply_t'), function (body, close) {
      var where = [];
      var chips = h('div', { class: 'row', style: 'flex-wrap:wrap;gap:6px' });
      ['TikTok', 'Facebook', 'Telegram', 'Friends & family', 'Other'].forEach(function (w) {
        var b = h('button', { class: 'chip', 'aria-pressed': 'false', text: w });
        b.addEventListener('click', function () { var i = where.indexOf(w); if (i < 0) where.push(w); else where.splice(i, 1); b.className = 'chip' + (where.indexOf(w) >= 0 ? ' ok' : ''); });
        chips.appendChild(b);
      });
      var plan = h('textarea', { class: 'input', rows: 3, maxlength: 600, placeholder: t('plan_ph') });
      var region = h('input', { class: 'input', type: 'text', maxlength: 80 });
      var agree = h('input', { type: 'checkbox' });
      var err = h('div', { class: 'err' });
      var btn = h('button', { class: 'btn vio block' }, icon('rocket', 's'), t('send'));
      btn.addEventListener('click', function () {
        busy(btn, api('agent/apply', { answers: { where: where.join(', '), plan: plan.value, region: region.value, agree: agree.checked } })).then(function (r) {
          S.invite = null; S.me.agent = r.agent; close(); toast(t('sent_app')); renderInvite();
        }, function (e) { err.textContent = fieldError(e); haptic('error'); });
      });
      add(body, [h('div', { class: 'field' }, h('label', { text: t('where') }), chips), h('div', { class: 'field' }, h('label', { text: t('plan') }), plan),
        h('div', { class: 'field' }, h('label', { text: t('region') }), region), h('label', { class: 'check' }, agree, h('span', { text: t('agree') })), err, btn]);
    });
  }

  /* ------------------------------------------------------------------ wallet */
  var MARK = { paypal: 'paypal.webp', gcash: 'gcash.webp', maya: 'maya.webp', ton: 'ton.svg' };
  function markImg(m) { return h('span', { class: 'mk' }, h('img', { src: '../../images/wallet-methods/' + (MARK[m] || 'wallet.svg'), alt: '' })); }
  function renderWallet() {
    var scr = h('section', { class: 'screen' });
    var paint = function (w) {
      var m = w.money, sc = m.schedule;
      scr.innerHTML = '';
      scr.appendChild(h('h2', { class: 'h2', text: t('wallet_t') }));
      scr.appendChild(h('div', { class: 'bal' }, h('div', { class: 'lbl' }, h('span', { text: t('available') }), h('span', { class: 'tiny', text: local(m.available) })),
        h('div', { class: 'big num mint', text: usd(m.available) }),
        h('div', { class: 'trio', style: 'grid-template-columns:1fr 1fr' }, h('div', null, h('small', { text: t('hold') }), h('b', { class: 'num gold', text: usd(m.hold) }), m.next_release ? h('span', { class: 'tiny', text: t('releases', { d: day(m.next_release) }) }) : null),
          h('div', null, h('small', { text: t('withdrawn') }), h('b', { class: 'num', text: usd(m.withdrawn + (m.in_payout || 0)) })))));
      // schedule calendar
      var cal = h('div', { class: 'cal', 'aria-hidden': 'true' });
      var s0 = Number(sc.period_start.slice(8)), e0 = Number(sc.period_end.slice(8)), todayN = Number(new Date(Date.now() + 8 * 3600000).toISOString().slice(8, 10));
      var dim = new Date(Number(sc.period_end.slice(0, 4)), Number(sc.period_end.slice(5, 7)), 0).getDate();
      for (var dd = 1; dd <= 31; dd++) { var cls = dd > dim ? '' : (dd === 16 || dd === 1 ? 'pay' : (dd === todayN ? 'now' : (dd >= s0 && dd <= e0 ? 'in' : ''))); cal.appendChild(h('i', { class: cls, style: dd > dim ? 'opacity:0' : '' })); }
      var minM = sc.min_micro, need = Math.max(0, minM - m.available);
      scr.appendChild(h('div', { class: 'card tight col', style: 'gap:7px' },
        h('div', { class: 'row between' }, h('span', { class: 'h3', text: t('payout_t') }), h('span', { class: 'chip ' + (sc.ready ? 'ok' : 'vio') }, icon('cal', 's'), day(sc.period_start) + ' – ' + day(sc.period_end) + ' → ' + day(sc.run))),
        cal, h('div', { class: 'calk' }, h('span', { text: '1' }), h('span', { text: '16 • ' + t('next_payout') }), h('span', { text: String(dim) })),
        h('div', { class: 'next', style: 'margin-top:0' }, h('span', { class: 'bar' }, h('i', { style: 'transform:scaleX(' + Math.max(0.02, sc.progress) + ')' })), h('span', { class: 'tiny num', text: usd(m.available) + ' / ' + usd(minM) })),
        h('span', { class: 'tiny', text: sc.ready ? t('min_ok') + ' · ' + t('arrives', { d: day(sc.arrive), n: sc.business_days }) : t('rolls', { v: usd(minM) }) })));
      // method
      var wl = w.wallet;
      scr.appendChild(h('div', { class: 'card tight method' }, wl ? markImg(wl.method) : h('span', { class: 'mk', style: 'background:var(--card3)' }, icon('wallet')),
        h('div', { class: 'col grow', style: 'gap:1px' }, h('span', { class: 'h3', text: wl ? wl.label : t('method') }), h('span', { class: 'tiny ell', text: wl ? wl.mask + (wl.name ? ' · ' + wl.name : '') : t('add_method') })),
        h('button', { class: 'btn sm ' + (wl ? '' : 'primary'), on: { click: function () { methodSheet(w); } } }, wl ? t('change') : t('add_method'))));
      // income / history
      var seg = h('div', { class: 'seg' });
      [['income', t('income')], ['history', t('history')]].forEach(function (s) { seg.appendChild(h('button', { 'aria-pressed': S.walletSeg === s[0] ? 'true' : 'false', on: { click: function () { S.walletSeg = s[0]; paint(w); } } }, s[1])); });
      scr.appendChild(seg);
      var area = h('div', { class: 'card tight ' + (S.walletSeg === 'history' ? 'list' : 'col'), style: 'flex:1;min-height:0' + (S.walletSeg === 'history' ? ';gap:0' : '') });
      scr.appendChild(area);
      if (S.walletSeg === 'history') fillHistory(area, w); else fillChart(area);
    };
    frame(scr);
    if (S.wallet) paint(S.wallet); else scr.appendChild(h('div', { class: 'skel', style: 'flex:1' }));
    api('wallet').then(function (r) { S.wallet = r; S.me.money = r.money; if (S.tab === 'wallet' && !S.sheetClose) paint(r); }, function (e) { toast(e.message, 'bad'); });
  }
  function fillChart(area) {
    var draw = function (st) {
      area.innerHTML = '';
      var s = st.series, max = 1;
      s.forEach(function (d) { max = Math.max(max, d.ads + d.clips + d.missions); });
      var info = h('div', { class: 'row between' }, h('span', { class: 'h3', text: t('income') + ' · 14d' }), h('b', { class: 'num mint', text: usd(st.totals.ads + st.totals.clips + st.totals.missions) }));
      var detail = h('span', { class: 'tiny', text: '' });
      var ch = h('div', { class: 'chart', role: 'img', 'aria-label': t('income') });
      s.forEach(function (d) {
        var tot = d.ads + d.clips + d.missions;
        var b = h('button', { 'aria-pressed': 'false', 'aria-label': d.day + ' ' + usd(tot) });
        [['m', d.missions], ['c', d.clips], [d.estimate ? 'a est' : 'a', d.ads]].forEach(function (p) { if (p[1] > 0) b.appendChild(h('span', { class: p[0], style: 'height:' + (p[1] / max * 100).toFixed(1) + '%' })); });
        b.addEventListener('click', function () { [].forEach.call(ch.children, function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); detail.textContent = day(d.day, { weekday: 'short', month: 'short', day: 'numeric' }) + ' · ' + usd(tot) + (d.estimate ? ' (' + t('est') + ')' : '') + ' · ' + num(d.invite_ads) + ' ads'; haptic('light'); });
        ch.appendChild(b);
      });
      add(area, [info, ch, h('div', { class: 'row between' }, h('div', { class: 'legend' }, h('span', null, h('i', { style: 'background:var(--violet)' }), t('lg_ads')), h('span', null, h('i', { style: 'background:var(--coral)' }), t('lg_clips')), h('span', null, h('i', { style: 'background:var(--gold)' }), t('lg_miss')))), detail]);
      var last = ch.lastChild; if (last) last.click();
    };
    if (S.stats) draw(S.stats); else area.appendChild(h('div', { class: 'skel', style: 'flex:1' }));
    api('stats').then(function (r) { S.stats = r; if (S.tab === 'wallet' && S.walletSeg === 'income' && area.isConnected) draw(r); }, function () {});
  }
  function fillHistory(area, w) {
    var rows = [];
    w.payouts.forEach(function (p) { rows.push({ at: p.created_at, kind: 'payout', amount: -p.amount_micro, note: (MARK[p.method] ? p.method.toUpperCase() : p.method) + ' ' + p.mask, state: p.status, p: true }); });
    w.history.forEach(function (x) { if (x.kind !== 'payout') rows.push({ at: x.at, kind: x.kind, amount: x.amount_micro, note: x.note, state: x.state }); });
    rows.sort(function (a, b) { return a.at < b.at ? 1 : -1; });
    if (!rows.length) { area.appendChild(h('div', { class: 'empty' }, icon('wallet'), h('span', { text: t('no_hist') }))); return; }
    var ic = { ads: ['users', 'violet'], clip: ['play', 'coral'], mission: ['gift', 'gold'], payout: ['wallet', 'mint'], payout_ret: ['refresh', 'sky'], legacy: ['star', 'gold'], adjust: ['dollar', 'muted'] };
    rows.slice(0, 60).forEach(function (r) {
      var k = ic[r.kind] || ['dollar', 'muted'];
      var chip = r.p ? h('span', { class: 'chip ' + ({ paid: 'ok', returned: 'bad', review: 'wait' }[r.state] || 'info'), text: t('p_' + r.state) }) :
        (r.state === 'hold' ? h('span', { class: 'chip wait', text: t('hold') }) : (r.state === 'void' ? h('span', { class: 'chip bad', text: '✕' }) : null));
      area.appendChild(h('div', { class: 'hist' }, h('span', { class: 'hk ' + k[1] }, icon(k[0], 's')), h('div', { class: 'col grow', style: 'gap:1px' }, h('span', { class: 'h3 ell', text: t('kind_' + r.kind) }), h('span', { class: 'tiny ell', text: day(r.at) + (r.note ? ' · ' + r.note : '') })),
        h('div', { class: 'col', style: 'align-items:flex-end;gap:3px' }, h('b', { class: 'num ' + (r.amount < 0 ? '' : 'mint'), text: (r.amount > 0 ? '+' : '') + usd(r.amount) }), chip)));
    });
  }
  function methodSheet(w) {
    var cur = (w.wallet && w.wallet.method) || (S.me.member.country === 'PH' ? 'gcash' : 'paypal');
    sheet(t('method'), function (body, close) {
      var grid = h('div', { class: 'mgrid' }), fields = h('div', { class: 'col', style: 'gap:10px' }), err = h('div', { class: 'err' });
      var acc, nm;
      var draw = function () {
        [].forEach.call(grid.children, function (b) { b.setAttribute('aria-pressed', b.dataset.m === cur ? 'true' : 'false'); });
        fields.innerHTML = '';
        if (cur === 'paypal') acc = h('input', { class: 'input', type: 'email', inputmode: 'email', autocomplete: 'email', placeholder: 'you@example.com' });
        else if (cur === 'ton') acc = h('input', { class: 'input', type: 'text', autocomplete: 'off', spellcheck: 'false', placeholder: 'UQ… / EQ…' });
        else acc = h('input', { class: 'input', type: 'tel', inputmode: 'numeric', autocomplete: 'tel', placeholder: '09XX XXX XXXX' });
        nm = cur === 'ton' ? null : h('input', { class: 'input', type: 'text', autocomplete: 'name', placeholder: S.me.member.name });
        add(fields, [h('div', { class: 'field' }, h('label', { text: cur === 'paypal' ? t('m_email') : cur === 'ton' ? t('m_ton') : t('m_mobile') }), acc),
          nm ? h('div', { class: 'field' }, h('label', { text: t('m_name') }), nm) : h('p', { class: 'tiny', style: 'margin:0', text: t('m_ton_n') })]);
      };
      (w.methods || []).forEach(function (m) {
        var b = h('button', { 'data-m': m.key, 'aria-pressed': 'false' }, markImg(m.key), m.label);
        b.addEventListener('click', function () { cur = m.key; draw(); haptic('light'); });
        grid.appendChild(b);
      });
      draw();
      var btn = h('button', { class: 'btn primary block', text: t('save') });
      btn.addEventListener('click', function () {
        err.textContent = '';
        busy(btn, api('wallet/save', { method: cur, account: acc.value, name: nm ? nm.value : '' })).then(function (r) {
          S.wallet = null; S.me.money = r.money; close(); toast(t('saved')); renderWallet();
        }, function (e) { err.textContent = fieldError(e); haptic('error'); });
      });
      add(body, [grid, fields, err, btn]);
    });
  }

  /* ------------------------------------------------------------------ how it works & settings */
  function howSheet(start) {
    var c = S.me.config;
    sheet(t('how'), function (body, close) {
      var arts = [
        '<svg class="big-art" viewBox="0 0 300 150"><rect x="104" y="8" width="92" height="134" rx="16" fill="#10141F" stroke="rgba(255,255,255,.12)"/><rect x="116" y="22" width="68" height="92" rx="8" fill="#1B1430"/><path d="M142 52v26l22-13z" fill="#FF5A79"/><rect x="116" y="122" width="40" height="6" rx="3" fill="#2A3350"/><circle cx="244" cy="60" r="26" fill="rgba(60,242,196,.14)"/><text x="244" y="66" text-anchor="middle" font-size="17" font-weight="800" fill="#3CF2C4" font-family="system-ui">$1</text><text x="244" y="100" text-anchor="middle" font-size="11" fill="#A6AEC4" font-family="system-ui">' + compact(c.views_per_usd) + ' views</text><path d="M200 66h14" stroke="#3CF2C4" stroke-width="2" stroke-dasharray="3 3"/></svg>',
        '<svg class="big-art" viewBox="0 0 300 150"><circle cx="150" cy="70" r="30" fill="rgba(139,124,255,.18)" stroke="#8B7CFF"/><circle cx="150" cy="62" r="9" fill="#8B7CFF"/><path d="M134 86a16 12 0 0 1 32 0" fill="#8B7CFF"/><g fill="#151A28" stroke="rgba(255,255,255,.14)"><circle cx="60" cy="40" r="17"/><circle cx="52" cy="108" r="17"/><circle cx="246" cy="40" r="17"/><circle cx="250" cy="108" r="17"/></g><g stroke="#3CF2C4" stroke-width="1.6" stroke-dasharray="3 4"><path d="M76 46l46 14M70 100l52-20M230 46l-50 14M234 102l-56-22"/></g><g font-size="11" font-weight="800" fill="#3CF2C4" font-family="system-ui"><text x="60" y="44" text-anchor="middle">$</text><text x="52" y="112" text-anchor="middle">$</text><text x="246" y="44" text-anchor="middle">$</text><text x="250" y="112" text-anchor="middle">$</text></g></svg>',
        '<svg class="big-art" viewBox="0 0 300 150"><rect x="40" y="30" width="220" height="92" rx="16" fill="#10141F" stroke="rgba(60,242,196,.35)"/><text x="62" y="62" font-size="12" fill="#A6AEC4" font-family="system-ui">1st · 16th</text><text x="62" y="96" font-size="28" font-weight="850" fill="#3CF2C4" font-family="system-ui">$' + Number(c.min_payout_usd).toFixed(0) + '+</text><g transform="translate(184 52)"><rect width="56" height="40" rx="10" fill="#fff"/><text x="28" y="25" text-anchor="middle" font-size="11" font-weight="800" fill="#0074e0" font-family="system-ui">GCash</text></g></svg>'
      ];
      var titles = [[t('h1t'), t('h1s', { v: num(c.views_per_usd) })], [t('h2t'), t('h2s')], [t('h3t'), t('h3s', { v: '$' + Number(c.min_payout_usd).toFixed(0) })]];
      var sl = h('div', { class: 'slides' }), dots = h('div', { class: 'dots' });
      titles.forEach(function (x, i) { sl.appendChild(h('div', null, h('div', { html: arts[i] }), h('h3', { class: 'h2', text: x[0] }), h('p', { class: 'sub', style: 'margin:0;max-width:320px', text: x[1] }))); dots.appendChild(h('i')); });
      var btn = h('button', { class: 'btn primary block', text: t('next') });
      var idx = 0;
      var set = function (i) { idx = i; [].forEach.call(dots.children, function (d, k) { d.className = k === i ? 'on' : ''; }); btn.textContent = i === titles.length - 1 ? t('done') : t('next'); };
      sl.addEventListener('scroll', function () { var i = Math.round(sl.scrollLeft / sl.clientWidth); if (i !== idx) set(i); });
      btn.addEventListener('click', function () { if (idx >= titles.length - 1) { close(); return; } sl.scrollTo({ left: sl.clientWidth * (idx + 1), behavior: 'smooth' }); });
      add(body, [sl, dots, btn]);
      set(0);
      if (start) setTimeout(function () { sl.scrollLeft = sl.clientWidth * start; set(start); }, 30);
    });
  }
  /* ------------------------------------------------------------------ build your own app/game (owner, 2026-11-24)
     The offer (US$100, US$50 down payment, earns from AdsGram / RichAds / Monetag ads every 15–30 days), the member's
     request — the idea and up to 4 optional photos, each shrunk to a 1280 px JPEG on the phone before sending — and the
     team's answer: the Telegram contact who builds it (approved) or a note (declined). */
  function shrinkPhoto(f) {
    return new Promise(function (res, rej) {
      if (!f || !/^image\/(png|jpe?g|webp)$/i.test(f.type || '')) { rej(new Error('type')); return; }
      var url = URL.createObjectURL(f), img = new Image();
      img.onload = function () {
        try {
          var w = img.naturalWidth, hh = img.naturalHeight, k = Math.min(1, 1280 / Math.max(w, hh, 1));
          var c = document.createElement('canvas'); c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(hh * k));
          var x = c.getContext('2d'); x.fillStyle = '#FFFFFF'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
          URL.revokeObjectURL(url); res(c.toDataURL('image/jpeg', 0.82));
        } catch (e) { URL.revokeObjectURL(url); rej(e); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); rej(new Error('read')); };
      img.src = url;
    });
  }
  function buildSheet() {
    sheet(t('build_title'), function (body) {
      var MAX = 4, pics = [];
      var offer = h('div', { class: 'build-offer' },
        h('div', { class: 'build-price' }, icon('rocket'), h('b', { text: t('build_price') })),
        h('ul', { class: 'build-list' },
          h('li', null, icon('dollar', 's'), h('span', { text: t('build_down') })),
          h('li', null, icon('coin', 's'), h('span', { text: t('build_ads') })),
          h('li', null, icon('chat', 's'), h('span', { text: t('build_how') }))));
      var stateBox = h('div', { class: 'build-state', role: 'status', 'aria-live': 'polite' });
      var inp = h('textarea', { class: 'input', rows: 4, maxlength: 2000, placeholder: t('build_ph'), 'aria-label': t('build_ph') });
      var file = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp', multiple: true, class: 'build-file', 'aria-hidden': 'true', tabindex: '-1' });
      var thumbs = h('div', { class: 'build-thumbs' });
      var addBtn = h('button', { class: 'btn block', type: 'button' }, icon('share', 's'), t('build_photos'));
      var err = h('div', { class: 'err', role: 'alert' });
      var send = h('button', { class: 'btn primary block', type: 'button' }, icon('send', 's'), t('build_send'));
      var form = h('div', { class: 'build-form' }, h('div', { class: 'field' }, inp), thumbs, addBtn, file, err, send);
      function paintThumbs() {
        thumbs.innerHTML = '';
        pics.forEach(function (src, i) {
          var x = h('button', { type: 'button', 'aria-label': t('build_remove') }, icon('x', 's'));
          x.addEventListener('click', function () { pics.splice(i, 1); paintThumbs(); });
          thumbs.appendChild(h('div', { class: 'build-thumb' }, h('img', { src: src, alt: '' }), x));
        });
        addBtn.disabled = pics.length >= MAX;
        addBtn.style.display = pics.length >= MAX ? 'none' : '';
      }
      addBtn.addEventListener('click', function () { file.value = ''; file.click(); });
      file.addEventListener('change', function () {
        var files = Array.prototype.slice.call(file.files || []);
        if (pics.length + files.length > MAX) err.textContent = t('build_too_many');
        files = files.slice(0, Math.max(0, MAX - pics.length));
        Promise.all(files.map(function (f) { return shrinkPhoto(f).catch(function () { return null; }); })).then(function (list) {
          list.forEach(function (d) { if (d && pics.length < MAX) pics.push(d); });
          if (list.some(function (d) { return !d; })) err.textContent = t('build_bad_photo');
          paintThumbs();
        });
      });
      function paint(st) {
        stateBox.innerHTML = '';
        var r = (st.requests || [])[0];
        if (r) {
          if (r.status === 'pending') {
            stateBox.className = 'build-state wait';
            add(stateBox, [icon('clock', 's'), h('span', { text: t('build_pending') })]);
          } else if (r.status === 'approved') {
            stateBox.className = 'build-state ok';
            var handle = String(r.contact || '').replace(/^@/, '');
            var go = h('button', { class: 'btn primary', type: 'button' }, icon('send', 's'), t('build_contact', { c: r.contact }));
            go.addEventListener('click', function () { var u = 'https://t.me/' + encodeURIComponent(handle); if (tg && tg.openTelegramLink) tg.openTelegramLink(u); else window.open(u, '_blank', 'noopener'); });
            add(stateBox, [h('div', { class: 'row', style: 'gap:8px;align-items:flex-start' }, icon('check', 's'), h('span', { text: t('build_ok', { c: r.contact }) })),
              r.note ? h('p', { class: 'tiny', style: 'margin:0', text: r.note }) : null, go]);
          } else {
            stateBox.className = 'build-state no';
            add(stateBox, [h('div', { class: 'row', style: 'gap:8px;align-items:flex-start' }, icon('info', 's'), h('span', { text: t('build_no') + (r.note ? ' ' + r.note : '') })),
              h('p', { class: 'tiny', style: 'margin:0', text: t('build_again') })]);
          }
        }
        stateBox.hidden = !r;
        form.hidden = !st.can_send;
      }
      send.addEventListener('click', function () {
        var v = inp.value.trim();
        if (v.length < 10) { err.textContent = t('build_short'); haptic('error'); return; }
        err.textContent = '';
        busy(send, api('build/send', { message: v, images: pics })).then(function (st) {
          inp.value = ''; pics = []; paintThumbs(); paint(st); haptic('success'); toast(t('build_sent'));
        }, function (e) { err.textContent = fieldError(e); haptic('error'); });
      });
      stateBox.hidden = true;
      add(body, [offer, stateBox, form]);
      paintThumbs();
      api('build').then(paint, function () { /* the form still works; the answer shows on the next open */ });
    });
  }

  /* ------------------------------------------------------------------ promote your link (owner, 2026-11-29)
     The team posts a member's referral link or app in our Telegram communities — their images, a title and a button that
     opens the link — at US$ promo_post_usd per post, one post per community. The explanation reads Tagalog first for
     members in the Philippines (its own TL/EN switch, kept on the phone); the form sends the kind, name, link, title,
     description, button text, communities and up to 3 images (shrunk like Build's). The support team answers with the
     Telegram contact who takes the payment and schedules the posts, or a note. API: promo, promo/send (src/Promo.php). */
  var PR_LANG_KEY = 'pm_promo_lang';
  function promoteSheet() {
    try { localStorage.setItem('pm_promo_seen', '1'); } catch (e) {}
    var dot = document.querySelector('.pm-promo-ic .udot'); if (dot) dot.remove();
    sheet(t('pr_title'), function (body) {
      var cfg = S.me.config || {};
      var offer = { price_usd: Number(cfg.promo_post_usd != null ? cfg.promo_post_usd : 2), max_images: 3, communities: [] };
      var xl = 'en';
      try { var saved = localStorage.getItem(PR_LANG_KEY); xl = saved === 'en' || saved === 'fil' ? saved : ''; } catch (e) { xl = ''; }
      if (!xl) xl = (String(S.me.member.country || '').toUpperCase() === 'PH' || S.lang === 'fil') ? 'fil' : 'en';
      function px(k, v) { var s = (L[xl] && L[xl][k] != null ? L[xl][k] : L.en[k]); if (s == null) return k; if (v) for (var x in v) s = s.split('{' + x + '}').join(String(v[x])); return s; }

      // 1 · the explanation (English / Tagalog)
      var explain = h('div', { class: 'pr-explain' });
      function paintExplain() {
        explain.innerHTML = '';
        explain.setAttribute('lang', xl === 'fil' ? 'tl' : 'en');
        var n = offer.communities.length || cfg.promo_communities || 5, p = usdP(offer.price_usd);
        var seg = h('div', { class: 'pr-lang', role: 'group', 'aria-label': t('language') });
        [['fil', 'TL', 'Tagalog'], ['en', 'EN', 'English']].forEach(function (l) {
          seg.appendChild(h('button', { type: 'button', class: xl === l[0] ? 'on' : null, 'aria-pressed': xl === l[0] ? 'true' : 'false', 'aria-label': l[2],
            on: { click: function () { if (xl === l[0]) return; xl = l[0]; try { localStorage.setItem(PR_LANG_KEY, xl); } catch (e) {} haptic('light'); paintExplain(); } } }, l[1]));
        });
        add(explain, [
          h('div', { class: 'pr-offer' },
            h('div', { class: 'pr-top' }, h('span', { class: 'pr-mark', 'aria-hidden': 'true' }, icon('mega')),
              h('div', { class: 'pr-price' }, h('b', { class: 'num', text: p }), h('span', { text: px('pr_per_post') })), seg),
            h('p', { class: 'pr-lead', text: px('pr_lead') }),
            h('p', { class: 'pr-sub', text: px('pr_per_post_s') })),
          h('div', { class: 'pr-sec', text: px('pr_how') }),
          h('ol', { class: 'pr-steps' }, ['pr_s1', 'pr_s2', 'pr_s3'].map(function (k, i) {
            return h('li', null, h('span', { class: 'n', text: String(i + 1) }), h('span', { text: px(k, { m: offer.max_images }) }));
          })),
          h('div', { class: 'pr-ex' }, h('b', { text: px('pr_ex_h') }), h('span', { text: px('pr_ex', { n: n, p: p, t: usdP(n * offer.price_usd) }) })),
          h('p', { class: 'pr-note' }, icon('shield', 's'), h('span', { text: px('pr_note') }))
        ]);
      }

      // 2 · the team's answer to the latest request
      var stateBox = h('div', { class: 'build-state', role: 'status', 'aria-live': 'polite', hidden: true });
      // 3 · the request form
      var kind = 'referral', pics = [], chosen = {};
      var segK = h('div', { class: 'seg' });
      var nameIn = h('input', { class: 'input', maxlength: 60, placeholder: t('pr_name_ph'), autocomplete: 'off', 'aria-label': t('pr_name') });
      var linkIn = h('input', { class: 'input', type: 'url', inputmode: 'url', maxlength: 500, placeholder: t('pr_link_ph'), autocomplete: 'off', spellcheck: 'false', 'aria-label': t('pr_link') });
      var titleIn = h('input', { class: 'input', maxlength: 100, placeholder: t('pr_title_ph'), 'aria-label': t('pr_title_f') });
      var bodyIn = h('textarea', { class: 'input', rows: 3, maxlength: 600, placeholder: t('pr_body_ph'), 'aria-label': t('pr_body') });
      var btnIn = h('input', { class: 'input', maxlength: 24, placeholder: 'Join now', 'aria-label': t('pr_btn') });
      var file = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp', multiple: true, class: 'build-file', 'aria-hidden': 'true', tabindex: '-1' });
      var thumbs = h('div', { class: 'build-thumbs' });
      var addLbl = h('span');
      var addBtn = h('button', { class: 'btn block', type: 'button' }, icon('image', 's'), addLbl);
      var coms = h('div', { class: 'pr-coms', role: 'group', 'aria-label': t('pr_where') });
      var est = h('div', { class: 'pr-est', 'aria-live': 'polite' });
      var err = h('div', { class: 'err', role: 'alert' });
      var send = h('button', { class: 'btn primary block', type: 'button' }, icon('send', 's'), t('pr_send'));
      var form = h('div', { class: 'build-form pr-form', hidden: true },
        h('div', { class: 'pr-sec', text: t('pr_form') }),
        segK,
        h('div', { class: 'field' }, h('label', { text: t('pr_name') }), nameIn),
        h('div', { class: 'field' }, h('label', { text: t('pr_link') }), linkIn),
        h('div', { class: 'field' }, h('label', { text: t('pr_title_f') }), titleIn),
        h('div', { class: 'field' }, h('label', { text: t('pr_body') }), bodyIn),
        h('div', { class: 'field' }, h('label', { text: t('pr_btn') }), btnIn),
        thumbs, addBtn, file,
        h('div', { class: 'field' }, h('label', { text: t('pr_where') }), coms),
        est, err, send);
      var loading = h('div', { class: 'skel', style: 'height:120px' });
      var ask = h('button', { class: 'linkbtn', type: 'button', on: { click: function () { supportSheet('promote', t('pr_support_msg')); } } }, icon('chat', 's'), t('pr_ask'));

      function paintKind() {
        segK.innerHTML = '';
        [['referral', t('pr_kind_ref')], ['app', t('pr_kind_app')]].forEach(function (k) {
          segK.appendChild(h('button', { type: 'button', 'aria-pressed': kind === k[0] ? 'true' : 'false', on: { click: function () { kind = k[0]; paintKind(); } } }, k[1]));
        });
        btnIn.placeholder = kind === 'app' ? 'Download' : 'Join now';
      }
      function paintThumbs() {
        thumbs.innerHTML = '';
        pics.forEach(function (src, i) {
          var x = h('button', { type: 'button', 'aria-label': t('pr_remove') }, icon('x', 's'));
          x.addEventListener('click', function () { pics.splice(i, 1); paintThumbs(); });
          thumbs.appendChild(h('div', { class: 'build-thumb' }, h('img', { src: src, alt: '' }), x));
        });
        addLbl.textContent = t('pr_imgs', { m: offer.max_images });
        addBtn.style.display = pics.length >= offer.max_images ? 'none' : '';
      }
      function paintEst() {
        var n = offer.communities.filter(function (c) { return chosen[c.key]; }).length, p = usdP(offer.price_usd);
        est.innerHTML = '';
        add(est, [h('b', { class: 'num', text: n === 1 ? t('pr_est1', { p: p, t: usdP(offer.price_usd) }) : t('pr_est', { n: n, p: p, t: usdP(n * offer.price_usd) }) }), h('small', { text: t('pr_est_s') })]);
      }
      function paintComs() {
        coms.innerHTML = '';
        offer.communities.forEach(function (c) {
          var on = !!chosen[c.key];
          var b = h('button', { type: 'button', class: 'pr-com' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false',
              'aria-label': c.name + ' · ' + c.handle + ' · ' + t(c.kind === 'group' ? 'pr_group' : 'pr_channel') },
            h('span', { class: 'ck', 'aria-hidden': 'true' }, icon('check', 's')),
            h('span', { class: 'ct' }, h('b', { class: 'ell', text: c.name }), h('small', { class: 'ell', text: c.handle })));
          b.addEventListener('click', function () { chosen[c.key] = !chosen[c.key]; haptic('light'); paintComs(); paintEst(); });
          coms.appendChild(b);
        });
      }
      function paintState(st) {
        stateBox.innerHTML = '';
        var r = (st.requests || [])[0];
        if (r && r.status === 'pending') {
          stateBox.className = 'build-state wait';
          add(stateBox, [icon('clock', 's'), h('span', { text: t('pr_pending', { x: r.name }) })]);
        } else if (r && r.status === 'approved') {
          stateBox.className = 'build-state ok';
          var handle = String(r.contact || '').replace(/^@/, '');
          var go = h('button', { class: 'btn primary', type: 'button' }, icon('send', 's'), t('pr_contact', { c: r.contact }));
          go.addEventListener('click', function () { var u = 'https://t.me/' + encodeURIComponent(handle); if (tg && tg.openTelegramLink) tg.openTelegramLink(u); else window.open(u, '_blank', 'noopener'); });
          add(stateBox, [h('div', { class: 'row', style: 'gap:8px;align-items:flex-start' }, icon('check', 's'), h('span', { text: t('pr_ok', { c: r.contact }) })),
            r.note ? h('p', { class: 'tiny', style: 'margin:0', text: r.note }) : null, go]);
        } else if (r) {
          stateBox.className = 'build-state no';
          add(stateBox, [h('div', { class: 'row', style: 'gap:8px;align-items:flex-start' }, icon('info', 's'), h('span', { text: t('pr_no', { x: r.name }) + (r.note ? ' ' + r.note : '') })),
            h('p', { class: 'tiny', style: 'margin:0', text: t('pr_again') })]);
        }
        stateBox.hidden = !r;
        form.hidden = !st.can_send;
      }
      function paint(st) {
        if (st.communities && st.communities.length) {
          var first = !offer.communities.length;
          offer.communities = st.communities;
          if (first) st.communities.forEach(function (c) { chosen[c.key] = true; });   // all five to start; tap to leave one out
        }
        if (st.price_usd != null) offer.price_usd = Number(st.price_usd);
        if (st.max_images) offer.max_images = Number(st.max_images);
        loading.remove();
        paintExplain(); paintState(st); paintComs(); paintEst(); paintThumbs();
      }
      function fail(msg, input) { err.textContent = msg; haptic('error'); if (input) input.focus(); }

      addBtn.addEventListener('click', function () { file.value = ''; file.click(); });
      file.addEventListener('change', function () {
        var files = Array.prototype.slice.call(file.files || []);
        if (pics.length + files.length > offer.max_images) err.textContent = t('pr_too_many', { m: offer.max_images });
        files = files.slice(0, Math.max(0, offer.max_images - pics.length));
        Promise.all(files.map(function (f) { return shrinkPhoto(f).catch(function () { return null; }); })).then(function (list) {
          list.forEach(function (d) { if (d && pics.length < offer.max_images) pics.push(d); });
          if (list.some(function (d) { return !d; })) err.textContent = t('pr_bad_img');
          paintThumbs();
        });
      });
      send.addEventListener('click', function () {
        var name = nameIn.value.trim(), link = linkIn.value.trim(), title = titleIn.value.trim();
        var list = offer.communities.filter(function (c) { return chosen[c.key]; }).map(function (c) { return c.key; });
        if (name.length < 2) return fail(t('pr_need_name'), nameIn);
        if (!/^https:\/\/[^\s/]+\.[^\s]+$/i.test(link)) return fail(t('pr_need_link'), linkIn);
        if (title.length < 4) return fail(t('pr_need_title'), titleIn);
        if (!list.length) return fail(t('pr_need_com'));
        err.textContent = '';
        busy(send, api('promo/send', { kind: kind, name: name, link: link, title: title, body: bodyIn.value.trim(), button: btnIn.value.trim(), communities: list, images: pics })).then(function (st) {
          [nameIn, linkIn, titleIn, bodyIn, btnIn].forEach(function (i) { i.value = ''; });
          pics = []; paint(st); body.scrollTop = 0; haptic('success'); toast(t('pr_sent'));
        }, function (e) { err.textContent = fieldError(e); haptic('error'); });
      });

      paintKind(); paintExplain();
      add(body, [stateBox, explain, loading, form, ask]);
      api('promo').then(paint, function (e) { loading.remove(); form.hidden = true; add(body, h('div', { class: 'err', text: (e && e.message) || t('err') })); });
    });
  }

  /* ------------------------------------------------------------------ invite card (owner, 2026-11-25)
     /editinvite in the bot opens this editor; /myinvite sends the saved card with a Forward button. Each button opens
     one of the member's own links, picked from a list (never typed); the image is shrunk to a 1280 px JPEG first. */
  function inviteCardSheet() {
    sheet(t('ic_title'), function (body) {
      var st = null, img = 'keep', imgSrc = '', btns = [];
      var pv = h('div', { class: 'icard-pv', role: 'img', 'aria-label': t('ic_pv') });
      var title = h('input', { class: 'input', type: 'text', maxlength: 80, placeholder: t('ic_t_ph'), 'aria-label': t('ic_t') });
      var desc = h('textarea', { class: 'input', rows: 4, maxlength: 800, placeholder: t('ic_d_ph'), 'aria-label': t('ic_d') });
      var file = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp', class: 'build-file', 'aria-hidden': 'true', tabindex: '-1' });
      var imgRow = h('div', { class: 'icard-img' });
      var list = h('div', { class: 'icard-btns' });
      var addB = h('button', { class: 'btn block', type: 'button' }, icon('link', 's'), t('ic_add'));
      var err = h('div', { class: 'err', role: 'alert' });
      var save = h('button', { class: 'btn primary block', type: 'button' }, icon('check', 's'), t('ic_save'));
      var done = h('div', { class: 'build-state ok', role: 'status', hidden: true });
      function paintPv() {
        pv.innerHTML = '';
        if (imgSrc) pv.appendChild(h('img', { class: 'icard-pv-img', src: imgSrc, alt: '' }));
        var txt = h('div', { class: 'icard-pv-text' }, h('b', { text: title.value.trim() || t('ic_t') }));
        if (desc.value.trim()) txt.appendChild(h('p', { text: desc.value.trim() }));
        pv.appendChild(txt);
        var kb = h('div', { class: 'icard-pv-kb' });
        btns.forEach(function (b) { if (b.text.trim()) kb.appendChild(h('span', { text: b.text.trim() })); });
        kb.appendChild(h('span', { class: 'fwd', text: t('ic_fwd') }));
        pv.appendChild(kb);
      }
      function paintImg() {
        imgRow.innerHTML = '';
        if (imgSrc) {
          var rm = h('button', { type: 'button', 'aria-label': t('ic_img_remove') }, icon('x', 's'));
          rm.addEventListener('click', function () { img = ''; imgSrc = ''; paintImg(); paintPv(); });
          imgRow.appendChild(h('div', { class: 'build-thumb' }, h('img', { src: imgSrc, alt: '' }), rm));
        }
        var pick = h('button', { class: 'btn', type: 'button' }, icon('share', 's'), imgSrc ? t('ic_img_change') : t('ic_img_add'));
        pick.addEventListener('click', function () { file.value = ''; file.click(); });
        imgRow.appendChild(pick);
      }
      function paintBtns() {
        list.innerHTML = '';
        btns.forEach(function (b, i) {
          var tx = h('input', { class: 'input', type: 'text', maxlength: 40, placeholder: t('ic_btn_ph'), 'aria-label': t('ic_btn_text') + ' ' + (i + 1) });
          tx.value = b.text;
          tx.addEventListener('input', function () { b.text = tx.value; paintPv(); });
          var sel = h('select', { class: 'input icard-sel', 'aria-label': t('ic_link') + ' ' + (i + 1) });
          sel.appendChild(h('option', { value: 'invite', text: '🔗 ' + t('ic_k_invite') }));
          if (st.links.page) sel.appendChild(h('option', { value: 'page', text: '🌐 ' + t('ic_k_page') }));
          sel.value = b.kind === 'page' && st.links.page ? 'page' : 'invite';
          b.kind = sel.value;
          sel.addEventListener('change', function () { b.kind = sel.value; });
          var rm = h('button', { class: 'icon-btn', type: 'button', 'aria-label': t('ic_remove') + ' ' + (i + 1) }, icon('x', 's'));
          rm.disabled = btns.length <= 1;
          rm.addEventListener('click', function () { btns.splice(i, 1); paintBtns(); paintPv(); });
          list.appendChild(h('div', { class: 'icard-row' }, h('div', { class: 'icard-row-top' }, h('span', { class: 'icard-n', text: String(i + 1) }), tx, rm), sel));
        });
        addB.style.display = btns.length >= ((st && st.limits && st.limits.buttons) || 4) ? 'none' : '';
      }
      function load(r) {
        st = r; img = 'keep'; imgSrc = r.card.image || '';
        title.value = r.card.title || ''; desc.value = r.card.body || '';
        btns = (r.card.buttons || []).map(function (b) { return { text: b.text, kind: b.kind }; });
        if (!btns.length) btns = [{ text: '', kind: 'invite' }];
        paintImg(); paintBtns(); paintPv();
      }
      title.addEventListener('input', paintPv);
      desc.addEventListener('input', paintPv);
      addB.addEventListener('click', function () {
        btns.push({ text: '', kind: 'invite' }); paintBtns(); paintPv();
        var last = list.querySelectorAll('input'); if (last.length) last[last.length - 1].focus();
      });
      file.addEventListener('change', function () {
        var f = (file.files || [])[0];
        if (!f) return;
        shrinkPhoto(f).then(function (d) { img = d; imgSrc = d; err.textContent = ''; paintImg(); paintPv(); }, function () { err.textContent = t('build_bad_photo'); haptic('error'); });
      });
      save.addEventListener('click', function () {
        var payload = { title: title.value.trim(), body: desc.value.trim(), image: img,
          buttons: btns.filter(function (b) { return b.text.trim(); }).map(function (b) { return { text: b.text.trim(), kind: b.kind }; }) };
        if (payload.title.length < 2) { err.textContent = t('ic_need_title'); haptic('error'); title.focus(); return; }
        if (!payload.buttons.length) { err.textContent = t('ic_need_btn'); haptic('error'); return; }
        err.textContent = ''; done.hidden = true;
        busy(save, api('invitecard/save', payload)).then(function (r) {
          load(r);
          done.innerHTML = '';
          var openBot = h('button', { class: 'btn primary', type: 'button' }, icon('send', 's'), t('ic_open_bot'));
          openBot.addEventListener('click', function () { var u = 'https://t.me/' + (r.bot || BOOT.bot || 'waizearnpromoters_bot'); if (tg && tg.openTelegramLink) tg.openTelegramLink(u); else window.open(u, '_blank', 'noopener'); });
          add(done, [h('div', { class: 'row', style: 'gap:8px;align-items:flex-start' }, icon('check', 's'), h('span', { text: t('ic_saved') })), openBot]);
          done.hidden = false; haptic('success'); toast(t('saved'));
        }, function (e) { err.textContent = fieldError(e); haptic('error'); });
      });
      var form = h('div', { class: 'icard-form', hidden: true },
        h('p', { class: 'sub', style: 'margin:0', text: t('ic_lead') }), pv, h('p', { class: 'tiny', style: 'margin:0', text: t('ic_fwd_n') }),
        h('div', { class: 'field' }, h('label', { text: t('ic_t') }), title),
        h('div', { class: 'field' }, h('label', { text: t('ic_d') }), desc),
        h('div', { class: 'field' }, h('label', { text: t('ic_img') }), imgRow, file),
        h('div', { class: 'field' }, h('label', { text: t('ic_buttons') }), list, addB),
        err, save, done);
      var wait = h('div', { class: 'skel', style: 'height:180px' });
      add(body, [wait, form]);
      api('invitecard').then(function (r) { wait.remove(); form.hidden = false; load(r); },
        function (e) { wait.remove(); body.appendChild(h('div', { class: 'empty', text: e.message || t('err') })); });
    });
  }

  function settingsSheet() {
    var mb = S.me.member;
    sheet(t('settings'), function (body, close) {
      var segL = h('div', { class: 'seg' }), segC = h('div', { class: 'seg' });
      [['en', 'English'], ['fil', 'Filipino']].forEach(function (l) { segL.appendChild(h('button', { 'aria-pressed': S.lang === l[0] ? 'true' : 'false', on: { click: function () { save({ locale: l[0] }); } } }, l[1])); });
      [['PHP', '₱ PHP'], ['USD', '$ USD']].forEach(function (c) { segC.appendChild(h('button', { 'aria-pressed': mb.currency === c[0] ? 'true' : 'false', on: { click: function () { save({ currency: c[0] }); } } }, c[1])); });
      var nt = h('input', { type: 'checkbox', checked: mb.notify });
      nt.addEventListener('change', function () { save({ notify: nt.checked }, true); });
      function save(p, quiet) { api('prefs', p).then(function (me) { S.me = me; S.lang = me.member.locale; if (!quiet) { close(); go(S.tab); } toast(t('saved')); }, function (e) { toast(fieldError(e), 'bad'); }); }
      add(body, [h('div', { class: 'field' }, h('label', { text: t('language') }), segL), h('div', { class: 'field' }, h('label', { text: t('currency') }), segC),
        h('label', { class: 'check', style: 'align-items:center' }, nt, h('span', { text: t('notifications') })),
        S.me.agent && S.me.agent.desk ? h('button', { class: 'btn block build-cta dk-cta', on: { click: function () { deskOpen(); } } }, icon('desk', 's'),
          h('span', { class: 'build-cta-t' }, h('b', { text: t('dk_title') }), h('small', { text: t('dk_open_s', { v: '$' + Number((S.me.config && S.me.config.desk_pay_usd) || 0.2).toFixed(2) }) }))) : null,
        S.me.config && S.me.config.admin_anon ? h('button', { class: 'btn block build-cta an-cta', on: { click: function () { communitiesSheet(); } } }, icon('shield', 's'),
          h('span', { class: 'build-cta-t' }, h('b', { text: t('an_title') }), h('small', { text: t('an_open_s') }))) : null,
        h('button', { class: 'btn block build-cta', on: { click: function () { buildSheet(); } } }, icon('rocket', 's'), h('span', { class: 'build-cta-t' }, h('b', { text: t('build_btn') }), h('small', { text: t('build_btn_s') }))),
        h('button', { class: 'btn block', on: { click: function () { supportSheet('general'); } } }, icon('chat', 's'), t('support'),
          S.me.support && S.me.support.unread ? h('span', { class: 'chip bad', style: 'margin-left:6px', text: String(S.me.support.unread) }) : null),
        h('button', { class: 'btn block', on: { click: function () { howSheet(0); } } }, icon('info', 's'), t('how')),
        h('p', { class: 'tiny', style: 'margin:0;text-align:center', text: t('member_since', { d: day(mb.since, { month: 'short', day: 'numeric', year: 'numeric' }) }) + ' · #' + mb.id })]);
    });
  }

  /* ------------------------------------------------------------------ my communities (01-WaizEarn kit part 4, 2026-12-19)
     The member's OWN "Remain anonymous" in the groups connected to @waizearn_bot (API anon + anon/set, promoters/src/Anonymity.php).
     Only chats where Telegram confirms the member is an admin are listed. Every change is an explicit state with one
     idempotency key per confirmation, and it is shown as done only after the server read Telegram back. */
  var AN_NATIVE = { owner: 1, not_editable: 1, frozen: 1, unknown_right: 1, incompatible: 1, no_rights: 1, bot_missing_rights: 1, bot_cannot_promote: 1 };
  function anKey() {
    var a = new Uint8Array(12);
    try { crypto.getRandomValues(a); } catch (e) { for (var i = 0; i < a.length; i++) a[i] = Math.floor(Math.random() * 256); }
    return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
  }
  function anReason(r, v) { var k = 'an_r_' + r, s = t(k, v); return s === k ? t('err') : s; }
  function anOpen(u) { if (tg && tg.openTelegramLink) tg.openTelegramLink(u); else window.open(u, '_blank', 'noopener'); }
  function anLetter(c) { return (String(c.title || '?').trim().charAt(0) || '?').toUpperCase(); }
  function communitiesSheet() {
    var st = { chats: [], next: null, fresh: true, busy: false };
    sheet(t('an_title'), function (body) {
      var live = h('div', { class: 'sr', role: 'status', 'aria-live': 'polite' });
      var listV = h('div', { class: 'an-view' }), confV = h('div', { class: 'an-view', hidden: true });
      var note = h('div', { class: 'an-note', hidden: true });
      var list = h('div', { class: 'an-list', role: 'list', 'aria-label': t('an_title') });
      var more = h('button', { class: 'btn sm block', hidden: true, on: { click: function () { load(st.next, true); } } }, t('an_more'));
      var refresh = h('button', { class: 'btn sm', on: { click: function () { load(0, false); } } }, icon('refresh', 's'), t('an_refresh'));
      add(listV, [
        h('div', { class: 'an-hero' }, h('span', { class: 'an-hero-i' }, icon('shield', 'l')), h('div', null, h('b', { text: t('an_hero') }), h('small', { text: t('an_hero_s') }))),
        note, list, more, h('div', { class: 'an-foot' }, refresh),
        h('details', { class: 'an-native' }, h('summary', { text: t('an_native_h') }), h('p', { text: t('an_native') }))]);
      add(body, [live, listV, confV]);
      function say(s) { live.textContent = ''; setTimeout(function () { live.textContent = s; }, 40); }
      function show(v) {
        listV.hidden = v !== listV; confV.hidden = v !== confV;
        v.classList.remove('an-in'); void v.offsetWidth; v.classList.add('an-in');
        body.scrollTop = 0;
      }
      function paintNote(extra) {
        var parts = [];
        if (!st.fresh) parts.push(t('an_reopen_note'));
        if (extra) parts.push(extra);
        note.innerHTML = '';
        note.hidden = !parts.length;
        if (parts.length) add(note, [icon('info', 's'), h('span', { text: parts.join(' ') })]);
      }
      function typeLabel(x) { return t('an_t_' + (x === 'supergroup' || x === 'channel' || x === 'group' ? x : 'other')); }
      function row(c) {
        var locked = !c.editable, off = locked || !st.fresh;
        var sw = h('button', { class: 'an-sw', role: 'switch', 'aria-checked': c.anonymous ? 'true' : 'false', 'aria-label': t('an_sw', { c: c.title }),
          'aria-disabled': off ? 'true' : null, on: { click: function () {
            if (locked) { toast(anReason(c.reason), 'bad'); return; }
            if (!st.fresh) { toast(t('an_reopen'), 'bad'); return; }
            haptic('light'); ask(c);
          } } }, h('span', { class: 'an-track' }, h('span', { class: 'an-knob' })));
        var meta = h('div', { class: 'an-meta' }, h('b', { class: 'ell', text: c.title }),
          h('small', null, typeLabel(c.type), ' · ', h('span', { class: 'an-st' + (c.anonymous ? ' on' : ''), text: c.anonymous ? t('an_on') : t('an_off') })));
        if (locked && c.reason) meta.appendChild(h('small', { class: 'an-why' }, icon('lock', 's'), h('span', { text: anReason(c.reason) })));
        if (locked && c.link && AN_NATIVE[c.reason]) meta.appendChild(h('button', { class: 'an-link', on: { click: function () { anOpen(c.link); } } }, icon('arrow', 's'), t('an_open')));
        return h('div', { class: 'an-row' + (locked ? ' locked' : '') + (c.anonymous ? ' anon' : ''), role: 'listitem', 'data-ref': c.ref },
          h('span', { class: 'an-av an-' + c.type, 'aria-hidden': 'true', text: anLetter(c) }), meta, sw);
      }
      function put(c) {
        for (var i = 0; i < st.chats.length; i++) if (st.chats[i].ref === c.ref) st.chats[i] = c;
        var old = list.querySelector('[data-ref="' + c.ref + '"]'), el = row(c);
        if (old) old.parentNode.replaceChild(el, old); else list.appendChild(el);
      }
      function focusRow(ref) { var s = list.querySelector('[data-ref="' + ref + '"] .an-sw'); if (s) s.focus(); }
      function load(cursor, append) {
        if (st.busy) return;
        st.busy = true; refresh.disabled = true; more.hidden = true; list.setAttribute('aria-busy', 'true');
        if (!append) { st.chats = []; list.innerHTML = ''; }
        for (var i = 0; i < 3; i++) list.appendChild(h('div', { class: 'skel an-skel' }));
        api('anon&cursor=' + encodeURIComponent(String(cursor || 0))).then(function (r) {
          st.busy = false; refresh.disabled = false; list.setAttribute('aria-busy', 'false');
          [].slice.call(list.querySelectorAll('.an-skel, .empty')).forEach(function (x) { x.parentNode.removeChild(x); });
          st.fresh = r.fresh !== false;
          (r.chats || []).forEach(function (c) { st.chats.push(c); list.appendChild(row(c)); });
          if (!st.fresh) [].forEach.call(list.querySelectorAll('.an-sw'), function (b) { b.setAttribute('aria-disabled', 'true'); });
          st.next = r.next;
          more.hidden = r.next == null;
          paintNote(r.retry_after > 0 ? t('an_wait', { s: r.retry_after }) : (r.unchecked ? t('an_unchecked', { n: r.unchecked }) : ''));
          if (!st.chats.length && r.next == null) list.appendChild(h('div', { class: 'empty' }, icon('users'), h('b', { text: t('an_empty') }), h('span', { text: t('an_empty_s') })));
          say(t('an_loaded', { n: st.chats.length }));
        }, function (e) {
          st.busy = false; refresh.disabled = false; list.setAttribute('aria-busy', 'false');
          [].slice.call(list.querySelectorAll('.an-skel')).forEach(function (x) { x.parentNode.removeChild(x); });
          if (append) { toast(fieldError(e), 'bad'); more.hidden = st.next == null; return; }
          list.appendChild(h('div', { class: 'empty' }, icon('info'), h('span', { text: fieldError(e) }),
            h('button', { class: 'btn sm', on: { click: function () { load(0, false); } } }, t('try_again'))));
        });
      }
      function ask(c) {
        var want = !c.anonymous, key = anKey();   // one key per confirmation: a double tap or a retry is the same request
        confV.innerHTML = '';
        var msg = h('p', { class: 'an-msg', role: 'status', 'aria-live': 'polite' });
        var go = h('button', { class: 'btn block ' + (want ? 'vio' : 'coral') }, icon(want ? 'shield' : 'eye', 's'), t(want ? 'an_do_on' : 'an_do_off'));
        var back = h('button', { class: 'btn block ghost', on: { click: function () { show(listV); focusRow(c.ref); } } }, t('an_cancel'));
        add(confV, [
          h('div', { class: 'an-ch' }, h('span', { class: 'an-av an-' + c.type, 'aria-hidden': 'true', text: anLetter(c) }),
            h('div', { class: 'an-meta' }, h('b', { class: 'ell', text: c.title }), h('small', { text: c.anonymous ? t('an_on') : t('an_off') }))),
          h('h4', { class: 'an-ct', text: t(want ? 'an_on_t' : 'an_off_t', { c: c.title }) }),
          want ? null : h('div', { class: 'an-warn', role: 'note' }, icon('eye', 's'), h('span', { text: t('an_warn') })),
          h('ul', { class: 'an-pts' }, h('li', { text: t(want ? 'an_on_1' : 'an_off_1') }), h('li', { text: t('an_only') }), h('li', { text: t('an_sep') })),
          msg, go, back,
          c.link ? h('button', { class: 'an-link an-link-c', on: { click: function () { anOpen(c.link); } } }, icon('arrow', 's'), t('an_open')) : null]);
        show(confV);
        go.focus();
        go.addEventListener('click', function () {
          go.disabled = true; back.disabled = true; msg.className = 'an-msg'; msg.textContent = t('an_saving');
          busy(go, api('anon/set', { chat: c.ref, anonymous: want, expect: c.anonymous, version: c.version, key: key })).then(function (r) {
            go.disabled = false; back.disabled = false;
            var now = r.chat || null;
            if (now) put(now);
            if (r.ok) {
              var done = t((now ? now.anonymous : want) ? 'an_done_on' : 'an_done_off', { c: c.title });
              toast(done); say(done); show(listV); focusRow(c.ref);
              return;
            }
            if (r.outcome === 'stale') { paintNote(anReason('stale')); show(listV); say(anReason('stale')); focusRow(c.ref); return; }
            if (r.outcome === 'conflict') { paintNote(t('an_conflict')); toast(t('an_conflict'), 'bad'); show(listV); say(t('an_conflict')); return; }
            if (r.outcome === 'pending') {
              msg.className = 'an-msg wait'; msg.textContent = t('an_pending'); go.hidden = true; back.textContent = t('an_back');
              back.addEventListener('click', function () { load(0, false); });
              return;
            }
            msg.className = 'an-msg bad';
            msg.textContent = r.outcome === 'rate_limited' ? t('an_wait', { s: r.retry_after || 5 }) : anReason(r.reason);
            if (r.outcome === 'refused' && !r.retry) { go.hidden = true; back.textContent = t('an_back'); }
          }, function (e) {
            go.disabled = false; back.disabled = false; msg.className = 'an-msg bad';
            if (e.code === 'RECENT_AUTH_REQUIRED') {
              st.fresh = false; paintNote(); msg.textContent = t('an_reopen'); go.hidden = true;
              if (tg && tg.close) confV.insertBefore(h('button', { class: 'btn block', on: { click: function () { tg.close(); } } }, t('an_reopen_btn')), back);
              [].forEach.call(list.querySelectorAll('.an-sw'), function (b) { b.setAttribute('aria-disabled', 'true'); });
            } else msg.textContent = e.code === 'BUSY' ? t('an_busy') : fieldError(e);
          });
        });
      }
      load(0, false);
    });
  }

  /* ------------------------------------------------------------------ manager desk (2026-11-27)
     Managers the team selects (Dashboard › Promoters › Members › Manager desk) pay Learnify, Hearnify and Pald Earn
     withdrawals here behind their own 4-digit PIN and look players up (view only). API: ../desk/ (promoters/src/Desk.php).
     The desk token lives in memory only: closing the desk (or the app) locks it. */
  var DESK_URL = BOOT.desk || String(BOOT.api || '').replace(/api\/(index\.php)?$/, 'desk/index.php');
  var D = { el: null, token: '', state: null, sum: null, tab: 'wd', app: 'all', q: '', uapp: 'all', uq: '', idleT: 0, keyFn: null, reloadWd: null };
  var DAPP = { waiz: ['Learnify', '../../learnify/images/learnify-logo-64.png'], hear: ['Hearnify', '../../hearnify/images/hearnify-logo-64.png'],
    pald: ['Pald Earn', '../../paldearn/assets/fallback/logo.svg'] };

  function deskApi(route, data, post) {
    var opts = { method: post ? 'POST' : 'GET', headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' };
    if (S.token) opts.headers['X-Pm-Session'] = S.token;
    if (D.token) opts.headers['X-Desk-Token'] = D.token;
    var url = DESK_URL + (DESK_URL.indexOf('?') < 0 ? '?' : '&') + 'r=' + encodeURIComponent(route);
    if (post) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(data || {}); }
    else if (data) for (var k in data) if (data[k] !== '' && data[k] != null) url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(data[k]);
    return fetch(url, opts).then(function (r) { return r.json().catch(function () { return { ok: false, error: { code: 'HTTP_' + r.status, message: t('err') } }; }); }, function () {
      throw { code: 'OFFLINE', message: t('offline') };
    }).then(function (j) {
      if (j && j.ok) { deskIdle(); return j.data; }
      var e = (j && j.error) || {};
      var err = { code: e.code || 'ERROR', message: e.message || t('err'), fields: e.field_errors || {}, details: e.details || {} };
      if ((err.code === 'AUTH_EXPIRED' || err.code === 'AUTH_REQUIRED') && tg && tg.initData && !deskApi._retry) {
        deskApi._retry = true;
        return signIn().then(function () { deskApi._retry = false; return deskApi(route, data, post); }, function (x) { deskApi._retry = false; throw x; });
      }
      if (err.code === 'DESK_PIN' && D.el && route !== 'state') { D.token = ''; closeSheet(true); deskPin(); }
      if (err.code === 'DESK_OFF') { if (S.me && S.me.agent) S.me.agent.desk = false; deskClose(); toast(err.message, 'bad'); }
      throw err;
    });
  }
  /** Lock on the server too (a closed desk never stays open somewhere). */
  function deskForget(token) {
    if (!token) return;
    var h2 = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Desk-Token': token };
    if (S.token) h2['X-Pm-Session'] = S.token;
    try { fetch(DESK_URL + (DESK_URL.indexOf('?') < 0 ? '?' : '&') + 'r=lock', { method: 'POST', headers: h2, body: '{}', credentials: 'same-origin', keepalive: true }).catch(function () {}); } catch (e) {}
  }
  /** The server locks after 20 idle minutes; the screen follows a little earlier. */
  function deskIdle() {
    clearTimeout(D.idleT);
    if (D.token) D.idleT = setTimeout(function () { D.token = ''; if (D.el) { closeSheet(true); deskPin(); } }, Math.max(60, ((D.state && D.state.idle) || 1200) - 15) * 1000);
  }
  function deskBack() { if (S.sheetClose || Date.now() - (S.sheetShut || 0) < 400) return; deskClose(); }

  function deskOpen() {
    if (!S.me || !S.me.agent || !S.me.agent.desk) { toast(t('dk_off'), 'bad'); return; }
    closeSheet(true);
    if (D.el) { D.el.remove(); D.el = null; }
    var el = h('section', { class: 'desk', role: 'dialog', 'aria-modal': 'true', 'aria-label': t('dk_title') });
    D.el = el;
    document.body.appendChild(el);
    if (tg && tg.BackButton) { try { tg.BackButton.onClick(deskBack); tg.BackButton.show(); } catch (e) {} }
    requestAnimationFrame(function () { el.classList.add('on'); });
    deskFrame().appendChild(h('div', { class: 'skel', style: 'flex:1;margin-bottom:6px' }));
    deskApi('state').then(function (st) { D.state = st; if (st.unlocked && D.token) deskMain(); else deskPin(); },
      function (e) { if (e.code !== 'DESK_OFF') { deskClose(); toast(e.message || t('err'), 'bad'); } });
  }
  function deskClose() {
    var el = D.el;
    if (!el) return;
    D.el = null; D.reloadWd = null;
    clearTimeout(D.idleT);
    if (D.keyFn) { document.removeEventListener('keydown', D.keyFn); D.keyFn = null; }
    var tk = D.token; D.token = ''; deskForget(tk);
    closeSheet(true);
    if (tg && tg.BackButton) { try { tg.BackButton.offClick(deskBack); tg.BackButton.hide(); } catch (e) {} }
    el.classList.remove('on');
    setTimeout(function () { el.remove(); }, 260);
  }
  function deskFrame() {
    var el = D.el;
    el.innerHTML = '';
    if (D.keyFn) { document.removeEventListener('keydown', D.keyFn); D.keyFn = null; }
    var body = h('div', { class: 'dk-body' });
    add(el, [h('header', { class: 'dk-top' },
      h('button', { class: 'icon-btn', 'aria-label': t('dk_back'), on: { click: function () { deskClose(); } } }, icon('back')),
      h('div', { class: 'col grow', style: 'gap:0' }, h('b', { class: 'dk-t ell', text: t('dk_title') }), h('span', { class: 'tiny ell', text: t('dk_sub') })),
      D.token ? h('button', { class: 'icon-btn', 'aria-label': t('dk_lock'), on: { click: function () { var tk = D.token; D.token = ''; clearTimeout(D.idleT); deskForget(tk); haptic('medium'); deskPin(); } } }, icon('lock')) : null), body]);
    return body;
  }

  /* ---- the PIN: create (twice) or enter it; 5 wrong in a row lock the desk for 15 minutes */
  function deskPin() {
    if (!D.el) return;
    var body = deskFrame(), st = D.state || {};
    var mode = st.pin_set ? 'enter' : 'new', first = '', val = '', wait = false;
    var title = h('h2', { class: 'h2 dk-ph' }), sub = h('p', { class: 'dk-ps' }), dots = h('div', { class: 'dk-dots', 'aria-hidden': 'true' });
    var msg = h('p', { class: 'dk-pmsg', role: 'alert' }), pad = h('div', { class: 'dk-pad' });
    for (var i = 0; i < 4; i++) dots.appendChild(h('i'));
    function paint() {
      title.textContent = t(mode === 'new' ? 'dk_new_pin' : mode === 'confirm' ? 'dk_confirm_pin' : 'dk_enter_pin');
      sub.textContent = t(mode === 'enter' ? 'dk_enter_pin_s' : 'dk_new_pin_s');
      for (var j = 0; j < 4; j++) dots.children[j].className = j < val.length ? 'on' : '';
    }
    function shake(text) {
      msg.textContent = text || ''; msg.className = 'dk-pmsg bad';
      dots.classList.remove('shake'); void dots.offsetWidth; dots.classList.add('shake');
      haptic('error'); val = ''; paint();
    }
    function lockedOut(sec) {
      wait = true; pad.classList.add('off');
      var end = Date.now() + sec * 1000;
      (function tick() {
        if (!pad.isConnected) return;
        if (Date.now() >= end) { wait = false; pad.classList.remove('off'); msg.textContent = ''; return; }
        msg.className = 'dk-pmsg bad'; msg.textContent = t('dk_locked_out', { n: Math.max(1, Math.ceil((end - Date.now()) / 60000)) });
        setTimeout(tick, 5000);
      })();
    }
    function submit() {
      if (mode === 'new') { first = val; val = ''; mode = 'confirm'; msg.textContent = ''; paint(); return; }
      if (mode === 'confirm' && val !== first) { mode = 'new'; first = ''; shake(t('dk_mismatch')); return; }
      wait = true; pad.classList.add('busy');
      var p = mode === 'confirm' ? deskApi('pin', { pin: first, confirm: val }, true) : deskApi('unlock', { pin: val }, true);
      p.then(function (r) { wait = false; D.token = r.token; D.state = r; haptic('success'); deskIdle(); deskMain(); }, function (e) {
        wait = false; pad.classList.remove('busy');
        if (e.code === 'DESK_LOCKED_OUT') { val = ''; paint(); haptic('error'); lockedOut(Number(e.details && e.details.retry_after) || 900); return; }
        if (e.code === 'VERSION_CONFLICT') { st.pin_set = true; mode = 'enter'; first = ''; }   // created on another phone meanwhile
        else if (mode === 'confirm') { mode = 'new'; first = ''; }
        shake(fieldError(e));
      });
    }
    function press(k) {
      if (wait) return;
      if (k === 'del') val = val.slice(0, -1); else if (val.length < 4) val += k;
      if (val.length === 1 && msg.className.indexOf('bad') >= 0) msg.textContent = '';
      haptic('light'); paint();
      if (val.length === 4) { wait = true; setTimeout(function () { wait = false; submit(); }, 150); }
    }
    ['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', 'del'].forEach(function (k) {
      pad.appendChild(k === '' ? h('span') : h('button', { type: 'button', class: k === 'del' ? 'del' : '', 'aria-label': k === 'del' ? t('dk_del') : k,
        on: { click: function () { press(k); } } }, k === 'del' ? icon('del') : k));
    });
    D.keyFn = function (ev) { if (S.sheetClose) return; if (/^[0-9]$/.test(ev.key)) press(ev.key); else if (ev.key === 'Backspace') press('del'); };
    document.addEventListener('keydown', D.keyFn);
    add(body, h('div', { class: 'dk-pin' }, h('span', { class: 'dk-mark' }, icon('lock', 'l')), title, sub, dots, msg, pad,
      st.pin_set ? h('button', { type: 'button', class: 'linkbtn', on: { click: function () { supportSheet('general', t('dk_pin_help')); } } }, icon('chat', 's'), t('dk_forgot')) : null));
    paint();
    if (st.retry_after > 0) lockedOut(st.retry_after);
  }

  /* ---- the open desk: four numbers, then Withdrawals · Players · My log */
  function deskMain() {
    if (!D.el) return;
    var body = deskFrame();
    var kp = h('div', { class: 'dk-kpis' }), seg = h('div', { class: 'seg dk-seg', role: 'tablist' }), area = h('div', { class: 'dk-area' });
    [['wd', 'dk_t_wd'], ['users', 'dk_t_users'], ['log', 'dk_t_log']].forEach(function (x) {
      seg.appendChild(h('button', { type: 'button', role: 'tab', 'aria-pressed': D.tab === x[0] ? 'true' : 'false', on: { click: function () {
        if (D.tab === x[0]) return;
        D.tab = x[0]; haptic('light');
        for (var i = 0; i < seg.children.length; i++) seg.children[i].setAttribute('aria-pressed', seg.children[i] === this ? 'true' : 'false');
        deskTab(area);
      } } }, t(x[1])));
    });
    add(body, [kp, seg, area]);
    deskKpis(kp);
    deskTab(area);
  }
  function deskTab(area) { D.reloadWd = null; ({ wd: deskWd, users: deskUsers, log: deskLog })[D.tab](area); }
  function deskRefresh() {
    D.sum = null;
    if (!D.el || !D.token) return;
    var kp = D.el.querySelector('.dk-kpis');
    if (kp) deskKpis(kp);
    if (D.reloadWd) D.reloadWd();
  }
  function deskKpis(kp) {
    function tile(cls, label, value, sub) { return h('div', { class: 'dk-k ' + cls }, h('small', { text: label }), h('b', { class: 'num', text: value }), h('span', { text: sub })); }
    function paint(s) {
      var w = s.week || {}, me = s.me || {}, open = s.open || {};
      kp.innerHTML = '';
      add(kp, [tile('wait', t('dk_waiting'), num(open.count || 0), t('dk_to_pay', { v: dollars(open.usd) })),
        tile('week', t('dk_week_paid'), dollars(w.paid ? w.paid.usd : 0), t('dk_n_paid', { n: num(w.paid ? w.paid.count : 0), m: num(w.requested ? w.requested.count : 0) })),
        tile('you', t('dk_you_paid'), dollars((me.paid_usd_micro || 0) / 1e6), t('dk_n_week', { n: num(me.paid || 0) })),
        tile('earn', t('dk_you_earned'), '+' + usd(me.earn_micro || 0), t('dk_earn_sub', { v: usd(me.earn_all_micro || 0) }))]);
    }
    if (D.sum) paint(D.sum);
    else { kp.innerHTML = ''; for (var i = 0; i < 4; i++) kp.appendChild(h('div', { class: 'dk-k skel' })); }
    deskApi('summary').then(function (s) { D.sum = s; if (kp.isConnected) paint(s); }, function () {});
  }

  function dollars(v) { return '$' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function dkMoney(amount, cur) {
    cur = String(cur || 'PHP').toUpperCase();
    var n = Number(amount || 0);
    if (cur === 'USDT') return n.toFixed(2) + ' USDT';
    try { return new Intl.NumberFormat('en-US', { style: 'currency', currency: cur, minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n); } catch (e) { return n.toFixed(2) + ' ' + cur; }
  }
  /** "5 min ago" from a Manila time (the apps), or from UTC with zone 'Z' (the desk's own log). */
  function dkAgo(at, zone) {
    if (!at) return '';
    var s = (Date.now() - new Date(String(at).replace(' ', 'T') + (zone || '+08:00')).getTime()) / 1000;
    if (!isFinite(s)) return '';
    if (s < 60) return t('dk_now');
    if (s < 3600) return t('dk_ago_m', { n: Math.floor(s / 60) });
    if (s < 86400) return t('dk_ago_h', { n: Math.floor(s / 3600) });
    return t('dk_ago_d', { n: Math.floor(s / 86400) });
  }
  function dkLogo(app) {
    var a = DAPP[app] || [String(app), ''], s = h('span', { class: 'dk-app ' + app, title: a[0] });
    if (a[1]) s.appendChild(h('img', { src: a[1], alt: '', loading: 'lazy', on: { error: function () { s.textContent = a[0].charAt(0); } } }));
    else s.textContent = a[0].charAt(0);
    return s;
  }
  function dkEmpty(text, ic) { return h('div', { class: 'empty' }, icon(ic || 'info'), h('span', { text: text })); }
  function dkSkel(list) { list.innerHTML = ''; for (var i = 0; i < 4; i++) list.appendChild(h('div', { class: 'skel dk-sk' })); }
  function dkFail(e, box) {
    if (!e || e.code === 'DESK_PIN' || e.code === 'DESK_OFF') return;
    if (box && box.isConnected) { box.innerHTML = ''; box.appendChild(dkEmpty(e.message || t('err'))); } else toast(e.message || t('err'), 'bad');
  }
  /** App chips (with counts) + a search box above a scrolling list; reload() repaints the list. */
  function dkFilter(area, key, qKey, placeholder, reload) {
    var chips = h('div', { class: 'dk-chips', role: 'group' }), q = h('input', { class: 'input', type: 'search', placeholder: placeholder, enterkeyhint: 'search', autocomplete: 'off', 'aria-label': placeholder });
    q.value = D[qKey];
    var counts = {}, deb = 0;
    function paint() {
      chips.innerHTML = '';
      [['all', t('dk_all')], ['waiz', 'Learnify'], ['hear', 'Hearnify'], ['pald', 'Pald Earn']].forEach(function (c) {
        // An app chip is its logo; its name shows when it is chosen (or on a wide screen), so four chips fit a 320px phone.
        chips.appendChild(h('button', { type: 'button', class: c[0] === 'all' ? 'all' : '', title: c[1], 'aria-label': c[1], 'aria-pressed': D[key] === c[0] ? 'true' : 'false',
          on: { click: function () { if (D[key] === c[0]) return; D[key] = c[0]; haptic('light'); paint(); reload(); } } },
          c[0] !== 'all' ? dkLogo(c[0]) : null, h('span', { class: 'nm', text: c[1] }), counts[c[0]] != null ? h('i', { text: num(counts[c[0]]) }) : null));
      });
    }
    q.addEventListener('input', function () { clearTimeout(deb); deb = setTimeout(function () { var v = q.value.trim(); if (v === D[qKey]) return; D[qKey] = v; reload(); }, 380); });
    paint();
    add(area, [chips, h('label', { class: 'dk-search' }, icon('search', 's'), q)]);
    return { counts: function (c) { counts = c; paint(); } };
  }

  /* ---- Withdrawals: open requests paid by hand, oldest first */
  function deskWd(area) {
    area.innerHTML = '';
    var list = h('div', { class: 'card tight dk-list' }), note = h('p', { class: 'tiny dk-note' }), seq = 0;
    var f = dkFilter(area, 'app', 'q', t('dk_search_wd'), load);
    add(area, [list, note]);
    function load() {
      var my = ++seq;
      dkSkel(list); note.textContent = '';
      deskApi('queue', { app: D.app, q: D.q }).then(function (r) {
        if (my !== seq || !list.isConnected) return;
        if (D.app === 'all' && !D.q) { var c = { all: r.total }; for (var k in r.apps) c[k] = r.apps[k].count; f.counts(c); }
        list.innerHTML = '';
        if (!r.rows.length) list.appendChild(dkEmpty(D.q ? t('dk_none_q') : t('dk_none'), 'check'));
        r.rows.forEach(function (x) { list.appendChild(wdRow(x)); });
        var notes = (r.errors || []).slice();
        if (r.total > r.rows.length) notes.push(t('dk_more', { a: num(r.rows.length), b: num(r.total) }));
        note.textContent = notes.join(' · ');
      }, function (e) { if (my === seq) dkFail(e, list); });
    }
    D.reloadWd = load;
    load();
  }
  function wdRow(r) {
    // Who gets paid, on which wallet, to which number (in full since 2026-12-19) — readable before the sheet opens.
    return h('button', { type: 'button', class: 'dk-row', on: { click: function () { wdSheet(r); } } }, dkLogo(r.app),
      h('div', { class: 'col grow', style: 'gap:1px;min-width:0' }, h('b', { class: 'ell', text: r.name ? r.name : r.user }),
        h('span', { class: 'tiny ell', text: [r.method, r.account, r.name ? r.user : '', dkAgo(r.at)].filter(Boolean).join(' · ') })),
      h('div', { class: 'dk-amt' }, h('b', { class: 'num', text: dkMoney(r.amount, r.currency) }), h('span', { class: 'tiny num', text: '≈ ' + dollars(r.usd) })));
  }
  function wdSheet(r) {
    var pay = Number((D.sum && D.sum.pay_usd) || (S.me.config && S.me.config.desk_pay_usd) || 0.2), earn = Math.round(Number(r.usd || 0) * 1e6 * pay);
    sheet((DAPP[r.app] || [r.app])[0] + ' · ' + t('dk_wd1'), function (body, close) {
      var amount = dkMoney(r.amount, r.currency);
      var extra = r.cash_units ? num(r.cash_units) + ' ' + r.cash_name : (r.points ? num(r.points) + ' ' + t('dk_points').toLowerCase() : '');
      var hero = h('div', { class: 'dk-hero' }, dkLogo(r.app),
        h('div', { class: 'col grow', style: 'gap:2px;min-width:0' }, h('b', { class: 'dk-big num ell', text: amount }), h('span', { class: 'tiny ell', text: '≈ ' + dollars(r.usd) + ' · ' + r.method })),
        earn > 0 ? h('span', { class: 'chip ok', text: t('dk_earn', { v: usd(earn) }) }) : null);
      var who = h('div', { class: 'dk-who' }, h('span', { class: 'av2', text: (r.user || 'P').charAt(0).toUpperCase() }),
        h('div', { class: 'col grow', style: 'gap:1px;min-width:0' }, h('b', { class: 'ell', text: r.user }),
          h('span', { class: 'tiny ell', text: t('dk_requested', { d: dkAgo(r.at) }) + (extra ? ' · ' + extra : '') })));
      // where the money goes — in full, one tap to copy (owner, 2026-12-19: "do not add like reveal full … easy to copy
      // account number or address and see user account name"). Tapping the number itself copies it too.
      var acc = h('div', { class: 'dk-acc' });
      var line = function (label, value, mono) {
        return h('div', { class: 'dk-line' }, h('div', { class: 'col grow', style: 'gap:1px;min-width:0' }, h('small', { text: label }),
            h('b', { class: (mono ? 'num ' : '') + 'dk-sel dk-tap', role: 'button', tabindex: '0', title: t('copy'), on: { click: function () { copyText(value); }, keydown: function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); copyText(value); } } }, text: value })),
          h('button', { type: 'button', class: 'icon-btn', 'aria-label': t('copy') + ' · ' + label, on: { click: function () { copyText(value); } } }, icon('copy', 's')));
      };
      if (r.qr && r.qr_url) acc.appendChild(h('div', { class: 'dk-qr' }, h('small', { text: t('dk_qr') }), h('img', { src: r.qr_url, alt: t('dk_qr') })));
      else if (r.account) acc.appendChild(line(t('dk_acc') + ' · ' + r.method, r.account, true));
      if (r.name) acc.appendChild(line(t('dk_name'), r.name, false));
      if (!acc.children.length) acc.appendChild(h('p', { class: 'tiny', style: 'margin:0', text: '—' }));
      // paid: the last 4 digits of the transfer reference, then a second tap to confirm
      var l4 = h('input', { class: 'input dk-l4 num', inputmode: 'numeric', pattern: '[0-9]*', maxlength: '4', autocomplete: 'off', placeholder: '• • • •', 'aria-label': t('dk_last4') });
      var err = h('p', { class: 'err dk-err', role: 'alert' });
      var lbl = h('span', { text: t('dk_mark_paid') });
      var paid = h('button', { type: 'button', class: 'btn primary block', disabled: true }, icon('check', 's'), lbl);
      var armed = 0;
      l4.addEventListener('input', function () { var v = l4.value.replace(/\D+/g, '').slice(0, 4); if (v !== l4.value) l4.value = v; paid.disabled = v.length !== 4; armed = 0; lbl.textContent = t('dk_mark_paid'); err.textContent = ''; });
      paid.addEventListener('click', function () {
        var v = l4.value;
        if (v.length !== 4) return;
        if (!armed || Date.now() - armed > 6000) { armed = Date.now(); lbl.textContent = t('dk_confirm_paid', { c: v }); haptic('warning'); return; }
        armed = 0;
        busy(paid, deskApi('decide', { app: r.app, ref: r.ref, action: 'paid', last4: v }, true)).then(function (res) {
          close(); toast(t('dk_paid_ok', { v: usd(res.earn_micro || 0) })); deskRefresh();
        }, function (e) {
          lbl.textContent = t('dk_mark_paid');
          if (e.code === 'DESK_PIN' || e.code === 'DESK_OFF') return;
          err.textContent = fieldError(e); haptic('error');
          if (e.code === 'DESK_REFUSED' || e.code === 'VERSION_CONFLICT') deskRefresh();
        });
      });
      // decline: a reason the player reads; the balance goes back
      var decl;
      if (r.can_decline !== false) {
        var reason = h('textarea', { class: 'input dk-reason', rows: '2', maxlength: '200', placeholder: t('dk_reason_ph'), 'aria-label': t('dk_reason') });
        var derr = h('p', { class: 'err dk-err', role: 'alert' });
        var go = h('button', { type: 'button', class: 'btn coral block' }, icon('x', 's'), t('dk_decline_go'));
        var panel = h('div', { class: 'dk-decl', hidden: true }, h('p', { class: 'tiny', style: 'margin:0', text: t('dk_decline_s') }), reason, derr, go);
        go.addEventListener('click', function () {
          var why = reason.value.trim();
          if (why.length < 5) { derr.textContent = t('dk_reason_short'); return; }
          busy(go, deskApi('decide', { app: r.app, ref: r.ref, action: 'declined', note: why }, true)).then(function () { close(); toast(t('dk_declined_ok')); deskRefresh(); }, function (e) {
            if (e.code === 'DESK_PIN' || e.code === 'DESK_OFF') return;
            derr.textContent = fieldError(e); haptic('error');
            if (e.code === 'DESK_REFUSED' || e.code === 'VERSION_CONFLICT') deskRefresh();
          });
        });
        decl = h('div', { class: 'col', style: 'gap:8px' }, h('button', { type: 'button', class: 'linkbtn dk-declbtn', on: { click: function () { panel.hidden = !panel.hidden; if (!panel.hidden) reason.focus(); } } }, icon('x', 's'), t('dk_decline')), panel);
      } else decl = h('p', { class: 'tiny', style: 'margin:0;text-align:center', text: t('dk_only_pay') });
      add(body, [hero, who, acc, h('ol', { class: 'dk-steps' }, h('li', { text: t('dk_step1', { v: amount, m: r.method }) }), h('li', { text: t('dk_step2') })),
        h('div', { class: 'field' }, h('label', { text: t('dk_last4') }), l4), err, paid, decl]);
    });
  }

  /* ---- Players: search the three apps; a player's balances and history are view only */
  function deskUsers(area) {
    area.innerHTML = '';
    var list = h('div', { class: 'card tight dk-list' }), note = h('p', { class: 'tiny dk-note' }), seq = 0;
    dkFilter(area, 'uapp', 'uq', t('dk_search_users'), load);
    add(area, [list, note]);
    function load() {
      var my = ++seq;
      dkSkel(list); note.textContent = '';
      deskApi('users', { app: D.uapp, q: D.uq }).then(function (r) {
        if (my !== seq || !list.isConnected) return;
        list.innerHTML = '';
        if (!r.rows.length) list.appendChild(dkEmpty(t('dk_no_users'), 'users'));
        r.rows.forEach(function (u) { list.appendChild(userRow(u)); });
        note.textContent = (r.errors || []).join(' · ');
      }, function (e) { if (my === seq) dkFail(e, list); });
    }
    load();
  }
  function userRow(u) {
    return h('button', { type: 'button', class: 'dk-row', on: { click: function () { userSheet(u); } } }, dkLogo(u.app),
      h('div', { class: 'col grow', style: 'gap:1px;min-width:0' }, h('b', { class: 'ell', text: u.name }),
        h('span', { class: 'tiny ell', text: [u.tg ? 'TG ' + u.tg : '#' + u.id, u.last_seen ? t('dk_seen', { d: dkAgo(u.last_seen) }) : ''].filter(Boolean).join(' · ') })),
      h('div', { class: 'dk-amt' }, h('b', { class: 'num', text: compact(u.points) + ' ' + t('dk_pts') }),
        u.cash != null ? h('span', { class: 'tiny num', text: compact(Math.round(u.cash)) + ' ' + (u.cash_name === 'Hearn Cash' ? 'HC' : 'WC') }) : null));
  }
  function userSheet(u) {
    sheet(u.name, function (body) {
      var wait = h('div', { class: 'skel', style: 'height:200px;flex:none' });
      body.appendChild(wait);
      deskApi('user', { app: u.app, id: u.id }).then(function (d) {
        wait.remove();
        var tags = h('div', { class: 'dk-tags' }, h('span', { class: 'chip' }, dkLogo(d.app), d.app_name), d.tg ? h('span', { class: 'chip', text: 'TG ' + d.tg }) : null,
          h('span', { class: 'chip', text: '#' + d.id }), d.status && d.status !== 'active' ? h('span', { class: 'chip bad', text: d.status }) : null);
        var when = [d.joined ? t('dk_joined', { d: day(String(d.joined).slice(0, 10), { month: 'short', day: 'numeric', year: 'numeric' }) }) : '', d.last_seen ? t('dk_seen', { d: dkAgo(d.last_seen) }) : ''];
        var bal = h('div', { class: 'dk-bal' });
        (d.balances || []).forEach(function (b) {
          bal.appendChild(h('div', null, h('small', { text: b.label }), h('b', { class: 'num', text: Number(b.value || 0).toLocaleString('en-US', { maximumFractionDigits: b.unit === 'Blue' ? 2 : b.unit === 'Gold' ? 3 : 0 }) })));
        });
        var kinds = [['points', t('dk_points')]];
        if (d.app !== 'pald') kinds.push(['cash', t('dk_cash')]);
        kinds.push(['withdrawals', t('dk_wds')]);
        var cur = 'points', seg = h('div', { class: 'seg' }), hist = h('div', { class: 'dk-hist' });
        function show() {
          for (var i = 0; i < seg.children.length; i++) seg.children[i].setAttribute('aria-pressed', kinds[i][0] === cur ? 'true' : 'false');
          hist.innerHTML = '';
          var rows = d[cur] || [];
          if (!rows.length) hist.appendChild(dkEmpty(t('dk_empty_hist'), 'clock'));
          rows.forEach(function (x) { hist.appendChild(cur === 'withdrawals' ? wdHistRow(x) : histRow(x)); });
        }
        kinds.forEach(function (k) { seg.appendChild(h('button', { type: 'button', on: { click: function () { cur = k[0]; haptic('light'); show(); } } }, k[1])); });
        add(body, [tags, h('p', { class: 'tiny', style: 'margin:0', text: when.filter(Boolean).join(' · ') }), bal,
          h('p', { class: 'tiny dk-ro' }, icon('eye', 's'), h('span', { text: t('dk_readonly') })), seg, hist]);
        show();
      }, function (e) { wait.remove(); dkFail(e, body); });
    });
  }
  function histRow(x) {
    var a = x.amount;
    var right = x.text ? h('span', { class: 'tiny dk-parts', text: x.text })
      : h('b', { class: 'num ' + (a > 0 ? 'mint' : a < 0 ? 'coral' : ''), text: (a > 0 ? '+' : '') + Number(a || 0).toLocaleString('en-US', { maximumFractionDigits: 2 }) + (x.unit ? ' ' + x.unit : '') });
    return h('div', { class: 'dk-h' }, h('div', { class: 'col grow', style: 'gap:1px;min-width:0' }, h('span', { class: 'ell', text: x.what }),
      h('span', { class: 'tiny', text: dkAgo(x.at) + (x.state && x.state !== 'success' ? ' · ' + x.state : '') })), right);
  }
  function wdHistRow(x) {
    var c = x.bucket === 'paid' ? ['ok', t('dk_paid')] : x.bucket === 'declined' ? ['bad', t('dk_declined')] : ['wait', t('dk_open_st')];
    return h('div', { class: 'dk-h' }, h('div', { class: 'col grow', style: 'gap:1px;min-width:0' }, h('b', { class: 'num', text: dkMoney(x.amount, x.currency) }),
      h('span', { class: 'tiny ell', text: [x.method, dkAgo(x.at)].filter(Boolean).join(' · ') })), h('span', { class: 'chip ' + c[0], text: c[1] }));
  }

  /* ---- My log: what this manager paid or declined, with the earnings */
  function deskLog(area) {
    area.innerHTML = '';
    var list = h('div', { class: 'card tight dk-list' });
    area.appendChild(list);
    dkSkel(list);
    deskApi('log').then(function (r) {
      if (!list.isConnected) return;
      list.innerHTML = '';
      if (!r.rows.length) list.appendChild(dkEmpty(t('dk_no_log'), 'clock'));
      r.rows.forEach(function (x) {
        var paid = x.action === 'paid';
        list.appendChild(h('div', { class: 'dk-row' }, dkLogo(x.app),
          h('div', { class: 'col grow', style: 'gap:1px;min-width:0' }, h('b', { class: 'ell', text: x.user || '—' }),
            h('span', { class: 'tiny ell', text: [x.method, paid && x.ref4 ? t('dk_ref') + ' ****' + x.ref4 : x.note, dkAgo(x.at, 'Z')].filter(Boolean).join(' · ') })),
          h('div', { class: 'dk-amt' }, h('b', { class: 'num', text: dkMoney(x.amount, x.currency) }),
            paid ? h('span', { class: 'tiny num mint', text: '+' + usd(x.earn_micro) }) : h('span', { class: 'tiny coral', text: t('dk_declined') }))));
      });
    }, function (e) { dkFail(e, list); });
  }
  // Back from paying in GCash or Maya: the numbers and the list are fresh again.
  document.addEventListener('visibilitychange', function () { if (!document.hidden && D.el && D.token) deskRefresh(); });

  /* ------------------------------------------------------------------ boot */
  function refreshMe() { return api('me').then(function (me) { S.me = me; S.lang = me.member.locale || 'en'; return me; }); }
  function signIn() {
    if (tg && tg.initData) return api('auth', { initData: tg.initData }).then(function (r) { S.token = r.token; S.me = r.me; S.start = r.start; return r; });
    if (BOOT.demo) return api('auth/demo', {}).then(function (r) { S.token = r.token; S.me = r.me; return r; });
    return Promise.reject({ code: 'NO_TELEGRAM' });
  }
  function gate() {
    app.innerHTML = '';
    app.appendChild(h('div', { class: 'gate' }, h('div', { class: 'boot-mark', html: document.querySelector('.boot-mark') ? document.querySelector('.boot-mark').innerHTML : '' }),
      h('h2', { class: 'h2', text: 'Waiz Promoters' }), h('p', { class: 'sub', style: 'margin:0;max-width:280px', text: t('open_tg_s') }),
      h('a', { class: 'btn primary', href: 'https://t.me/' + (BOOT.bot || 'waizearnpromoters_bot') + '?startapp=home' }, icon('send', 's'), t('open_tg'))));
  }
  function hideBoot() { var b = document.getElementById('boot'); if (!b) return; b.classList.add('out'); setTimeout(function () { b.remove(); }, 400); }
  function start() {
    if (tg) {
      try { tg.ready(); tg.expand(); if (tg.setHeaderColor) tg.setHeaderColor('#F2F5FB'); if (tg.setBackgroundColor) tg.setBackgroundColor('#F2F5FB'); if (tg.setBottomBarColor) tg.setBottomBarColor('#FFFFFF'); if (tg.disableVerticalSwipes) tg.disableVerticalSwipes(); } catch (e) {}
    }
    // Telegram tells low-performance Android phones apart in the user agent: they get fewer effects (Telegram's guideline).
    if (/Performance class:\s*LOW/i.test(navigator.userAgent || '')) document.documentElement.classList.add('lite');
    var t0 = Date.now();
    signIn().then(function () {
      S.lang = (S.me.member.locale === 'fil') ? 'fil' : 'en';
      document.documentElement.lang = S.lang === 'fil' ? 'fil' : 'en';
      var sp = String(S.start || BOOT.start || (tg && tg.initDataUnsafe && tg.initDataUnsafe.start_param) || '');
      var tab = { clips: 'clips', tiktok: 'clips', invite: 'invite', agent: 'invite', wallet: 'wallet', invitecard: 'invite' }[sp] || 'home';
      setTimeout(function () {
        go(tab); hideBoot();
        if (sp === 'tiktok' && S.me.tiktok.status !== 'approved') verifySheet();
        if (sp === 'support') supportSheet('general');
        if (sp === 'invitecard') {   // the bot's /editinvite → "Edit Invite" (managers only, 2026-11-26)
          if (S.me.agent && S.me.agent.card) inviteCardSheet(); else toast(t('ic_locked'));
        }
        if (sp === 'desk') deskOpen();   // the bot's "desk unlocked" message (2026-11-27)
        if (sp === 'promote') promoteSheet();   // the apps' invite screens and the bot's answer (2026-11-29)
      }, Math.max(0, 650 - (Date.now() - t0)));
    }, function (e) {
      hideBoot();
      if (e && e.code === 'NO_TELEGRAM') { gate(); return; }
      gate(); toast((e && e.message) || t('err'), 'bad');
    });
  }
  start();
})();

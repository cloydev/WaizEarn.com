<?php
/**
 * Hearnify interface strings.
 *
 * Until now Hearnify had no translation layer at all: switching language moved
 * the currency correctly and left every word in English, which is why it kept
 * reading as "language switching does not work". It genuinely did work — there
 * was simply nothing for it to switch.
 *
 * SCOPE, deliberately: this covers the interface vocabulary a player actually
 * navigates by — screens, menus, buttons, panel titles. It does NOT translate
 * payout terms, suspension notices, dispute or balance wording. Getting those
 * subtly wrong in a money app is worse than showing them in English, so they
 * fall back to English until a native speaker supplies them.
 *
 * Anything with no entry for a language falls back to English automatically, so
 * a partial dictionary is always safe to ship.
 */
declare(strict_types=1);

function hfStringTable(): array
{
    return [
        'english' => [
            'home' => 'Home', 'discover' => 'Discover', 'library' => 'Library',
            'ranking' => 'Ranking', 'profile' => 'Profile', 'invite' => 'Invite',
            'streak' => 'Streak', 'daily_task' => 'Daily task', 'points' => 'Points',
            'cash_out' => 'Cash out', 'settings' => 'Settings', 'language' => 'Language',
            'inbox' => 'Inbox', 'earnings_record' => 'Earnings Record',
            'withdrawal_history' => 'Withdrawal History', 'feedback' => 'Feedback',
            'about_us' => 'About us', 'my' => 'My', 'your_profile' => 'YOUR PROFILE',
            'your_wallet' => 'YOUR WALLET', 'payout_method' => 'Payout method',
            'your_points' => 'YOUR POINTS', 'worth' => 'WORTH',
            'daily_mission' => 'Daily mission', 'resets_every_day' => 'RESETS EVERY DAY',
            'bonus_beats' => 'Bonus beats', 'extra_tasks' => 'Extra tasks',
            'claim' => 'Claim', 'close' => 'Close', 'back' => 'Back', 'save' => 'Save',
            'cancel' => 'Cancel', 'loading' => 'Loading…', 'listen' => 'Listen',
            'watch' => 'Watch', 'boost' => 'Boost', 'search' => 'Search',
            'favorites' => 'Favorites', 'find_your_sound' => 'FIND YOUR SOUND',
            'your_music' => 'YOUR MUSIC', 'language_updated' => 'Language updated.',
            'account_field' => 'Account number or email',
            'your_account' => 'YOUR ACCOUNT',
            'season_task' => 'Weekly Task',
            'this_season' => 'THIS WEEK',
            'hearn_cash' => 'Hearn Cash',
            'withdrawable' => 'WITHDRAWABLE',
            'tempo' => 'TEMPO',
            'select_amount' => 'Select amount',
            'withdrawal_rules' => 'Withdrawal rules',
            'withdraw' => 'Withdraw',
            'ready' => 'READY',
            'next_payout' => 'Next payout',
            'hearn_coin' => 'HEARN COIN',
            'to_go' => 'to go',
            // Royalty Recoupment (2026-09-06).
            'advance_open' => 'ADVANCE OPEN',
            'you' => 'YOU',
            'your_roster' => 'YOUR ROSTER',
            'on_roster' => 'ON ROSTER',
            'recoup_note' => 'Your advance is released once your catalogue has earned it back. Everyone you brought in counts toward it.',
            'release_payout' => 'Release my payout',
            'not_yet' => 'Not earned back yet',
            'daily_checkin' => 'Daily check-in',
            'minutes_full_note' => 'Full. One listening minute returns every two hours.',
            'minutes_room_note' => 'A rewarded ad can optionally add one minute.',
            'minutes_full_short' => 'Full',
            'next_free_in' => 'Next +1 minute in',
            'add_minutes_now' => 'Optional energy bonus',
            'watch_break_for' => 'Watch a rewarded ad for',
            'minutes_lc' => 'minutes',
            'topups_left' => 'Optional ad top-ups left today',
            'regen_note' => 'One minute returns free every',
            'hours_short' => 'h',
            'checkin_done' => 'Checked in today. Come back tomorrow.',
            'checkin_locked' => 'Keep going',
            'check_in' => 'Check in',
            'checking_in' => 'Checking in…',
            'checked_in' => 'Checked in',
            'day_streak' => 'day streak',
            'listen_to' => 'Listen to',
            'songs_lc' => 'songs',
            'to_check_in' => 'to check in',
            'day' => 'day',
            'cancel_advance' => 'Cancel this advance',
            'advance_cancelled' => 'Advance cancelled. Your balance is untouched.',
            'advance_started' => 'Advance opened. Earn it back to release it.',
            'request_payout' => 'Request payout',
            'payout_fee' => 'Wallet fee',
            'you_receive' => 'You receive',
            'amount' => 'Amount',
            // The payout queue (2026-09-21). Nothing here names, hints at or
            // counts toward what actually releases a payment — a player only
            // ever sees a position, and every refusal reads the same.
            'my_money' => 'My money',
            'convert_streak_aria' => 'Convert streak into Hearn Cash',
            'convert_short' => 'Keep your streak going to convert it.',
            'converted' => 'Streak converted.',
            'pick_amount' => 'Pick an amount first.',
            'account_required' => 'Enter the account we should pay.',
            'account_hint' => 'Where should we send it?',
            'withdraw_sent' => 'withdrawal sent for review.',
            'waiting_for_payment' => 'Payout release requirements',
            'payment_released' => 'REQUEST SENT FOR REVIEW',
            'special_channel' => 'Release threshold',
            'me' => 'Me',
            'success_rate' => 'Success rate',
            'queue_jumping' => 'Queue-jumping',
            'cancel_queue' => 'Cancel queue',
            'queue_cancelled' => 'You left the line. Your balance is untouched.',
            'queue_released' => 'Your request is in payout review. The transfer is complete only after it is marked paid.',
            'need_more_streak' => 'You do not have enough streak for that.',
            'line_not_moving' => 'The line is not moving right now. Try again shortly.',
            'not_in_line' => 'You are not in the line right now.',
            'already_in_line' => 'You are already in the line. Cancel it first to change the amount.',
            'try_again_later' => 'That could not be done right now.',
            // Get Code — the Sound Key (2026-09-21).
            'get_code' => 'Get Code',
            'sound_key' => 'SOUND KEY',
            'your_sound_key' => 'Your Sound Key',
            'fragments' => 'fragments',
            'reveal_fragment' => 'Reveal fragment',
            'reveal_with_ad' => 'Watch ad to reveal fragment',
            'listen_one_song' => 'Listen to one song',
            'cooling' => 'Cooling down',
            'claim_reward' => 'Claim reward',
            'tricks_off' => 'Tricks are closed right now.',
            'rung_claimed' => '+{n} streak. The next rung is open.',
            'gk_step_listen' => 'Finish a song',
            'gk_step_reveal' => 'Reveal a piece',
            'gk_step_claim' => 'Claim the code',
            'key_claimed' => 'Sound Key claimed.',
            'key_claimed_streak' => 'Sound Key claimed. +{n} streak.',
            'keys_done_today' => 'That is every key for today.',
            'get_code_hint' => 'Listen to a different finished song to reveal each fragment. Ads are not required.',
            'get_code_soon' => 'Sound Keys are not open yet.',
            'get_code_off' => 'Come back soon.',
            'no_ads_now' => 'No reward ads available right now.',
            'copied' => 'Copied.',
            // Tricks & Boost (2026-09-21).
            'tricks' => 'Tricks & Boost',
            'tricks_short' => 'Tricks',
            'play_smarter' => 'PLAY SMARTER',
            'tricks_none' => 'Nothing here yet.',
            'open_the_video' => 'Open the video',
            // Admin-only edge indicator (2026-09-21).
            'maintenance_on' => 'MAINTENANCE',
            'maintenance_soon' => 'MAINTENANCE SOON',
            'coming_soon' => 'COMING SOON',
            'admin_view' => 'ADMIN VIEW',
            // The ad-block / DNS screen (2026-09-21).
            'ads_blocked' => 'Ads are being blocked',
            'recommended_dns' => 'Recommended DNS',
            'ab_step_dns' => 'Set your private DNS to the one above and turn off any ad-blocking VPN.',
            'ab_step_restart' => 'Close Telegram completely from your recent apps.',
            'ab_step_open' => 'Open Hearnify again.',
            'check_again' => 'Check again',
            'checking' => 'Checking…',
            'tutorial' => 'Tutorial',
            'tutorial_sub' => 'How to earn · short videos',
        ],
        'tagalog' => [
            'home' => 'Home', 'discover' => 'Tuklasin', 'library' => 'Aklatan',
            'ranking' => 'Ranggo', 'profile' => 'Profile', 'invite' => 'Mag-imbita',
            'streak' => 'Sunod-sunod', 'daily_task' => 'Araw-araw', 'points' => 'Puntos',
            'cash_out' => 'Mag-cash out', 'settings' => 'Mga Setting', 'language' => 'Wika',
            'inbox' => 'Inbox', 'earnings_record' => 'Talaan ng Kita',
            'withdrawal_history' => 'Kasaysayan ng Withdrawal', 'feedback' => 'Feedback',
            'about_us' => 'Tungkol sa amin', 'my' => 'Akin', 'your_profile' => 'IYONG PROFILE',
            'your_wallet' => 'IYONG WALLET', 'payout_method' => 'Paraan ng bayad',
            'your_points' => 'IYONG PUNTOS', 'worth' => 'HALAGA',
            'daily_mission' => 'Misyon Araw-araw', 'resets_every_day' => 'NAGRE-RESET ARAW-ARAW',
            'bonus_beats' => 'Bonus na beats', 'extra_tasks' => 'Karagdagang gawain',
            'claim' => 'Kunin', 'close' => 'Isara', 'back' => 'Bumalik', 'save' => 'I-save',
            'cancel' => 'Kanselahin', 'loading' => 'Naglo-load…', 'listen' => 'Makinig',
            'watch' => 'Panoorin', 'boost' => 'Boost', 'search' => 'Maghanap',
            'favorites' => 'Mga Paborito', 'find_your_sound' => 'HANAPIN ANG IYONG TUNOG',
            'your_music' => 'IYONG MUSIKA', 'language_updated' => 'Na-update ang wika.',
            'account_field' => 'Account number o email',
            'your_account' => 'IYONG ACCOUNT',
            'season_task' => 'Lingguhang Gawain',
            'this_season' => 'NGAYONG LINGGO',
            'hearn_cash' => 'Hearn Cash',
            'withdrawable' => 'MAAARING KUNIN',
            'tempo' => 'TEMPO',
            'select_amount' => 'Pumili ng halaga',
            'withdrawal_rules' => 'Mga patakaran sa withdrawal',
            'withdraw' => 'Kunin',
            'ready' => 'HANDA',
            'next_payout' => 'Susunod na payout',
            'hearn_coin' => 'HEARN COIN',
            'to_go' => 'na lang',
            // Hearn Cash clarity (2026-09-05): the sheet showed a balance far
            // larger than the biggest tier and never said what happens to the
            // rest, so the whole screen read as unexplained.
            'select_amount_hint2' => 'Ibabawas ito sa iyong balanse. Ang matitira ay nananatili sa iyo.',
            'cap_note' => 'Hanggang {max} ang maaaring kunin sa isang beses, isang beses sa isang araw. Ang hindi mo kinuha ay nananatili sa iyong balanse.',
            'send_where' => 'Saan namin ipapadala?',
            'tempo_hint' => 'Makinig araw-araw para tumaas ito',
            // Royalty Recoupment (2026-09-06). Ang advance ay pinapakawalan
            // kapag nabawi na ito ng katalogo — kasama ang roster.
            'advance_open' => 'BUKAS NA ADVANCE',
            'you' => 'IKAW',
            'your_roster' => 'ROSTER MO',
            'on_roster' => 'SA ROSTER',
            'recoup_note' => 'Makukuha mo ang advance kapag nabawi na ito ng iyong katalogo. Bilang din ang lahat ng inimbitahan mo.',
            'release_payout' => 'Kunin na ang bayad',
            'not_yet' => 'Hindi pa nababawi',
            'daily_checkin' => 'Araw-araw na check-in',
            'minutes_full_note' => 'Puno na. Babalik nang libre ang 1 minuto kada 2 oras.',
            'minutes_room_note' => 'Opsyonal ang reward ad para sa dagdag na 1 minuto.',
            'minutes_full_short' => 'Puno na',
            'next_free_in' => 'Susunod na +1 minuto sa',
            'add_minutes_now' => 'Opsyonal na energy bonus',
            'watch_break_for' => 'Manood ng reward ad para sa',
            'minutes_lc' => 'minuto',
            'topups_left' => 'Natitirang opsyonal na dagdag mula sa ad ngayong araw',
            'regen_note' => 'Babalik nang libre ang 1 minuto kada',
            'hours_short' => ' oras',
            'checkin_done' => 'Naka-check in ka na ngayong araw. Balik ka bukas.',
            'checkin_locked' => 'Tuloy lang',
            'check_in' => 'Mag-check in',
            'checking_in' => 'Nagche-check in…',
            'checked_in' => 'Naka-check in',
            'day_streak' => 'araw na sunod-sunod',
            'listen_to' => 'Makinig ng',
            'songs_lc' => 'kanta',
            'to_check_in' => 'para makapag-check in',
            'day' => 'araw',
            'cancel_advance' => 'Kanselahin ang advance',
            'advance_cancelled' => 'Nakansela. Buo pa rin ang balanse mo.',
            'advance_started' => 'Bukas na ang advance. Bawiin ito para makuha.',
            'request_payout' => 'I-request ang bayad',
            'payout_fee' => 'Bayad sa wallet',
            'you_receive' => 'Matatanggap mo',
            'amount' => 'Halaga',
            // Pila ng bayad (2026-09-21). Posisyon lang ang nakikita ng player.
            'my_money' => 'Pera ko',
            'convert_streak_aria' => 'Palitan ang streak papuntang Hearn Cash',
            'convert_short' => 'Ituloy ang streak mo para mapalitan ito.',
            'converted' => 'Napalitan ang streak.',
            'pick_amount' => 'Pumili muna ng halaga.',
            'account_required' => 'Ilagay ang account na babayaran namin.',
            'account_hint' => 'Saan namin ipapadala?',
            'withdraw_sent' => 'naipadala na ang withdrawal para suriin.',
            'waiting_for_payment' => 'Mga kailangan para mailabas ang payout',
            'payment_released' => 'NAIPASA NA PARA SURIIN',
            'special_channel' => 'Hangganan ng release',
            'me' => 'Ako',
            'success_rate' => 'Tagumpay',
            'queue_jumping' => 'Paglundag sa pila',
            'cancel_queue' => 'Kanselahin ang pila',
            'queue_cancelled' => 'Umalis ka sa pila. Buo pa rin ang balanse mo.',
            'queue_released' => 'Nasa pagsusuri na ang request mo. Kumpleto lang ang transfer kapag minarkahang bayad na.',
            'need_more_streak' => 'Kulang ang streak mo para diyan.',
            'line_not_moving' => 'Hindi gumagalaw ang pila ngayon. Subukan ulit mamaya.',
            'not_in_line' => 'Wala ka sa pila ngayon.',
            'already_in_line' => 'Nasa pila ka na. Kanselahin muna ito para mapalitan ang halaga.',
            'try_again_later' => 'Hindi ito naisagawa ngayon.',
            // Get Code — ang Sound Key (2026-09-21).
            'get_code' => 'Kunin ang Code',
            'sound_key' => 'SOUND KEY',
            'your_sound_key' => 'Ang Sound Key mo',
            'fragments' => 'piraso',
            'reveal_fragment' => 'Buksan ang piraso',
            'reveal_with_ad' => 'Manood ng ad para ilabas ang piraso',
            'listen_one_song' => 'Makinig ng isang kanta',
            'cooling' => 'Naghihintay muna',
            'claim_reward' => 'Kunin ang gantimpala',
            'tricks_off' => 'Sarado muna ang Tricks.',
            'rung_claimed' => '+{n} streak. Bukas na ang susunod na baitang.',
            'gk_step_listen' => 'Tapusin ang kanta',
            'gk_step_reveal' => 'Buksan ang piraso',
            'gk_step_claim' => 'Kunin ang code',
            'key_claimed' => 'Nakuha ang Sound Key.',
            'key_claimed_streak' => 'Nakuha ang Sound Key. +{n} streak.',
            'keys_done_today' => 'Ubos na ang mga key para ngayong araw.',
            'get_code_hint' => 'Makinig sa ibang kantang natapos para mabuksan ang bawat piraso. Hindi kailangan ang ads.',
            'get_code_soon' => 'Hindi pa bukas ang mga Sound Key.',
            'get_code_off' => 'Balik ka mamaya.',
            'no_ads_now' => 'Walang reward ads ngayon.',
            'copied' => 'Nakopya.',
            // Tricks & Boost (2026-09-21).
            'tricks' => 'Tricks at Boost',
            'tricks_short' => 'Tricks',
            'play_smarter' => 'MAGLARO NANG MAY DISKARTE',
            'tricks_none' => 'Wala pang laman dito.',
            'open_the_video' => 'Buksan ang video',
            // Pang-admin na indicator (2026-09-21).
            'maintenance_on' => 'MAINTENANCE',
            'maintenance_soon' => 'MALAPIT NANG MAINTENANCE',
            'coming_soon' => 'MALAPIT NA',
            'admin_view' => 'TANAW NG ADMIN',
            // Screen para sa naka-block na ads (2026-09-21).
            'ads_blocked' => 'Naka-block ang mga ad',
            'recommended_dns' => 'Inirerekomendang DNS',
            'ab_step_dns' => 'Itakda ang private DNS mo sa nasa itaas at patayin ang anumang VPN na humaharang ng ads.',
            'ab_step_restart' => 'Isara nang buo ang Telegram mula sa recent apps.',
            'ab_step_open' => 'Buksan ulit ang Hearnify.',
            'check_again' => 'Suriin ulit',
            'checking' => 'Sinusuri…',
            'tutorial' => 'Tutorial',
            'tutorial_sub' => 'Paano kumita · maiikling video',
        ],
        'khmer' => [
            'home' => 'ទំព័រដើម', 'discover' => 'ស្វែងរក', 'library' => 'បណ្ណាល័យ',
            'ranking' => 'ចំណាត់ថ្នាក់', 'profile' => 'ប្រវត្តិរូប', 'invite' => 'អញ្ជើញ',
            'streak' => 'ថ្ងៃជាប់ៗ', 'daily_task' => 'កិច្ចការប្រចាំថ្ងៃ', 'points' => 'ពិន្ទុ',
            'cash_out' => 'ដកប្រាក់', 'settings' => 'ការកំណត់', 'language' => 'ភាសា',
            'inbox' => 'ប្រអប់សំបុត្រ', 'earnings_record' => 'កំណត់ត្រាចំណូល',
            'withdrawal_history' => 'ប្រវត្តិដកប្រាក់', 'feedback' => 'មតិយោបល់',
            'about_us' => 'អំពីយើង', 'my' => 'របស់ខ្ញុំ', 'your_profile' => 'ប្រវត្តិរូបរបស់អ្នក',
            'your_wallet' => 'កាបូបរបស់អ្នក', 'payout_method' => 'វិធីទូទាត់',
            'your_points' => 'ពិន្ទុរបស់អ្នក', 'worth' => 'តម្លៃ',
            'daily_mission' => 'បេសកកម្មប្រចាំថ្ងៃ', 'resets_every_day' => 'កំណត់ឡើងវិញរាល់ថ្ងៃ',
            'bonus_beats' => 'ប៊ីតបន្ថែម', 'extra_tasks' => 'កិច្ចការបន្ថែម',
            'claim' => 'ទាមទារ', 'close' => 'បិទ', 'back' => 'ថយក្រោយ', 'save' => 'រក្សាទុក',
            'cancel' => 'បោះបង់', 'loading' => 'កំពុងផ្ទុក…', 'listen' => 'ស្តាប់',
            'watch' => 'មើល', 'boost' => 'បង្កើន', 'search' => 'ស្វែងរក',
            'favorites' => 'សំណព្វ', 'find_your_sound' => 'ស្វែងរកសំឡេងរបស់អ្នក',
            'your_music' => 'តន្ត្រីរបស់អ្នក', 'language_updated' => 'បានប្តូរភាសា។',
            'your_account' => 'គណនីរបស់អ្នក',
            'season_task' => 'កិច្ចការប្រចាំសប្តាហ៍',
            'this_season' => 'សប្តាហ៍នេះ',
            'hearn_cash' => 'ហ៊ើនខាស់',
            'withdrawable' => 'អាចដកបាន',
            'tempo' => 'ល្បឿន',
            'select_amount' => 'ជ្រើសរើសចំនួន',
            'withdrawal_rules' => 'ច្បាប់ដកប្រាក់',
            'withdraw' => 'ដកប្រាក់',
            'ready' => 'រួចរាល់',
            'next_payout' => 'ការទូទាត់បន្ទាប់',
            'hearn_coin' => 'ហ៊ើនកូអ៊ីន',
            'to_go' => 'ទៀត',
        ],
        'thai' => [
            'home' => 'หน้าแรก', 'discover' => 'ค้นพบ', 'library' => 'คลังเพลง',
            'ranking' => 'อันดับ', 'profile' => 'โปรไฟล์', 'invite' => 'เชิญเพื่อน',
            'streak' => 'สตรีค', 'daily_task' => 'ภารกิจรายวัน', 'points' => 'คะแนน',
            'cash_out' => 'ถอนเงิน', 'settings' => 'ตั้งค่า', 'language' => 'ภาษา',
            'inbox' => 'กล่องข้อความ', 'earnings_record' => 'บันทึกรายได้',
            'withdrawal_history' => 'ประวัติการถอน', 'feedback' => 'ความคิดเห็น',
            'about_us' => 'เกี่ยวกับเรา', 'my' => 'ของฉัน', 'your_profile' => 'โปรไฟล์ของคุณ',
            'your_wallet' => 'กระเป๋าเงินของคุณ', 'payout_method' => 'ช่องทางรับเงิน',
            'your_points' => 'คะแนนของคุณ', 'worth' => 'มูลค่า',
            'daily_mission' => 'ภารกิจประจำวัน', 'resets_every_day' => 'รีเซ็ตทุกวัน',
            'bonus_beats' => 'บีตโบนัส', 'extra_tasks' => 'ภารกิจเสริม',
            'claim' => 'รับรางวัล', 'close' => 'ปิด', 'back' => 'ย้อนกลับ', 'save' => 'บันทึก',
            'cancel' => 'ยกเลิก', 'loading' => 'กำลังโหลด…', 'listen' => 'ฟัง',
            'watch' => 'ดู', 'boost' => 'บูสต์', 'search' => 'ค้นหา',
            'favorites' => 'รายการโปรด', 'find_your_sound' => 'ค้นหาเสียงของคุณ',
            'your_music' => 'เพลงของคุณ', 'language_updated' => 'เปลี่ยนภาษาแล้ว',
            'your_account' => 'บัญชีของคุณ',
            'season_task' => 'ภารกิจประจำสัปดาห์',
            'this_season' => 'สัปดาห์นี้',
            'hearn_cash' => 'Hearn Cash',
            'withdrawable' => 'ถอนได้',
            'tempo' => 'จังหวะ',
            'select_amount' => 'เลือกจำนวน',
            'withdrawal_rules' => 'กฎการถอนเงิน',
            'withdraw' => 'ถอนเงิน',
            'ready' => 'พร้อม',
            'next_payout' => 'การจ่ายครั้งถัดไป',
            'hearn_coin' => 'HEARN COIN',
            'to_go' => 'อีก',
            'tutorial' => 'บทแนะนำ',
            'tutorial_sub' => 'วิธีหารายได้ · วิดีโอสั้น',
        ],
        'vietnamese' => [
            'home' => 'Trang chủ', 'discover' => 'Khám phá', 'library' => 'Thư viện',
            'ranking' => 'Xếp hạng', 'profile' => 'Hồ sơ', 'invite' => 'Mời bạn',
            'streak' => 'Chuỗi ngày', 'daily_task' => 'Nhiệm vụ ngày', 'points' => 'Điểm',
            'cash_out' => 'Rút tiền', 'settings' => 'Cài đặt', 'language' => 'Ngôn ngữ',
            'inbox' => 'Hộp thư', 'earnings_record' => 'Lịch sử thu nhập',
            'withdrawal_history' => 'Lịch sử rút tiền', 'feedback' => 'Phản hồi',
            'about_us' => 'Về chúng tôi', 'my' => 'Của tôi', 'your_profile' => 'HỒ SƠ CỦA BẠN',
            'your_wallet' => 'VÍ CỦA BẠN', 'payout_method' => 'Phương thức nhận tiền',
            'your_points' => 'ĐIỂM CỦA BẠN', 'worth' => 'GIÁ TRỊ',
            'daily_mission' => 'Nhiệm vụ hằng ngày', 'resets_every_day' => 'ĐẶT LẠI MỖI NGÀY',
            'bonus_beats' => 'Beat thưởng', 'extra_tasks' => 'Nhiệm vụ thêm',
            'claim' => 'Nhận', 'close' => 'Đóng', 'back' => 'Quay lại', 'save' => 'Lưu',
            'cancel' => 'Hủy', 'loading' => 'Đang tải…', 'listen' => 'Nghe',
            'watch' => 'Xem', 'boost' => 'Tăng tốc', 'search' => 'Tìm kiếm',
            'favorites' => 'Yêu thích', 'find_your_sound' => 'TÌM ÂM THANH CỦA BẠN',
            'your_music' => 'NHẠC CỦA BẠN', 'language_updated' => 'Đã cập nhật ngôn ngữ.',
            'account_field' => 'Số tài khoản hoặc email',
            'your_account' => 'TÀI KHOẢN CỦA BẠN',
            'season_task' => 'Nhiệm vụ tuần',
            'this_season' => 'TUẦN NÀY',
            'hearn_cash' => 'Hearn Cash',
            'withdrawable' => 'CÓ THỂ RÚT',
            'tempo' => 'NHỊP',
            'select_amount' => 'Chọn số tiền',
            'withdrawal_rules' => 'Quy tắc rút tiền',
            'withdraw' => 'Rút tiền',
            'ready' => 'SẴN SÀNG',
            'next_payout' => 'Lần rút tiếp theo',
            'hearn_coin' => 'HEARN COIN',
            'to_go' => 'nữa',
        ],
        'indonesian' => [
            'home' => 'Beranda', 'discover' => 'Jelajahi', 'library' => 'Pustaka',
            'ranking' => 'Peringkat', 'profile' => 'Profil', 'invite' => 'Undang',
            'streak' => 'Runtutan', 'daily_task' => 'Tugas harian', 'points' => 'Poin',
            'cash_out' => 'Tarik tunai', 'settings' => 'Pengaturan', 'language' => 'Bahasa',
            'inbox' => 'Kotak masuk', 'earnings_record' => 'Catatan penghasilan',
            'withdrawal_history' => 'Riwayat penarikan', 'feedback' => 'Masukan',
            'about_us' => 'Tentang kami', 'my' => 'Milikku', 'your_profile' => 'PROFIL ANDA',
            'your_wallet' => 'DOMPET ANDA', 'payout_method' => 'Metode pembayaran',
            'your_points' => 'POIN ANDA', 'worth' => 'NILAI',
            'daily_mission' => 'Misi harian', 'resets_every_day' => 'DIATUR ULANG SETIAP HARI',
            'bonus_beats' => 'Beat bonus', 'extra_tasks' => 'Tugas tambahan',
            'claim' => 'Klaim', 'close' => 'Tutup', 'back' => 'Kembali', 'save' => 'Simpan',
            'cancel' => 'Batal', 'loading' => 'Memuat…', 'listen' => 'Dengarkan',
            'watch' => 'Tonton', 'boost' => 'Boost', 'search' => 'Cari',
            'favorites' => 'Favorit', 'find_your_sound' => 'TEMUKAN SUARAMU',
            'your_music' => 'MUSIK ANDA', 'language_updated' => 'Bahasa diperbarui.',
            'account_field' => 'Nomor akun atau email',
            'your_account' => 'AKUN ANDA',
            'season_task' => 'Misi mingguan',
            'this_season' => 'MINGGU INI',
            'hearn_cash' => 'Hearn Cash',
            'withdrawable' => 'BISA DITARIK',
            'tempo' => 'TEMPO',
            'select_amount' => 'Pilih jumlah',
            'withdrawal_rules' => 'Aturan penarikan',
            'withdraw' => 'Tarik',
            'ready' => 'SIAP',
            'next_payout' => 'Pembayaran berikutnya',
            'hearn_coin' => 'HEARN COIN',
            'to_go' => 'lagi',
            'tutorial' => 'Tutorial',
            'tutorial_sub' => 'Cara menghasilkan · video singkat',
        ],
        'japanese' => [
            'home' => 'ホーム', 'discover' => 'みつける', 'library' => 'ライブラリ',
            'ranking' => 'ランキング', 'profile' => 'プロフィール', 'invite' => '招待',
            'streak' => '連続記録', 'daily_task' => 'デイリー', 'points' => 'ポイント',
            'cash_out' => '出金', 'settings' => '設定', 'language' => '言語',
            'inbox' => '受信箱', 'earnings_record' => '獲得履歴',
            'withdrawal_history' => '出金履歴', 'feedback' => 'フィードバック',
            'about_us' => '運営情報', 'my' => 'マイページ', 'your_profile' => 'あなたのプロフィール',
            'your_wallet' => 'あなたのウォレット', 'payout_method' => '受取方法',
            'your_points' => '保有ポイント', 'worth' => '換算額',
            'daily_mission' => 'デイリーミッション', 'resets_every_day' => '毎日リセット',
            'bonus_beats' => 'ボーナスビート', 'extra_tasks' => '追加タスク',
            'claim' => '受け取る', 'close' => '閉じる', 'back' => '戻る', 'save' => '保存',
            'cancel' => 'キャンセル', 'loading' => '読み込み中…', 'listen' => '再生',
            'watch' => '見る', 'boost' => 'ブースト', 'search' => '検索',
            'favorites' => 'お気に入り', 'find_your_sound' => '好きな音をみつけよう',
            'your_music' => 'あなたの音楽', 'language_updated' => '言語を変更しました。',
            'account_field' => '口座番号またはメール',
            'your_account' => 'アカウント',
            'season_task' => 'ウィークリータスク',
            'this_season' => '今週',
            'hearn_cash' => 'ハーンキャッシュ',
            'withdrawable' => '出金可能',
            'tempo' => 'テンポ',
            'select_amount' => '金額を選ぶ',
            'withdrawal_rules' => '出金ルール',
            'withdraw' => '出金する',
            'ready' => '受取可',
            'next_payout' => '次の出金',
            'hearn_coin' => 'ハーンコイン',
            'to_go' => '不足',
        ],
        'hindi' => [
            'home' => 'होम', 'discover' => 'खोजें', 'library' => 'लाइब्रेरी',
            'ranking' => 'रैंकिंग', 'profile' => 'प्रोफ़ाइल', 'invite' => 'आमंत्रित करें',
            'streak' => 'स्ट्रीक', 'daily_task' => 'दैनिक कार्य', 'points' => 'पॉइंट्स',
            'cash_out' => 'कैश आउट', 'settings' => 'सेटिंग्स', 'language' => 'भाषा',
            'inbox' => 'इनबॉक्स', 'earnings_record' => 'कमाई रिकॉर्ड',
            'withdrawal_history' => 'निकासी इतिहास', 'feedback' => 'प्रतिक्रिया',
            'about_us' => 'हमारे बारे में', 'my' => 'मेरा', 'your_profile' => 'आपकी प्रोफ़ाइल',
            'your_wallet' => 'आपका वॉलेट', 'payout_method' => 'भुगतान का तरीका',
            'your_points' => 'आपके पॉइंट्स', 'worth' => 'मूल्य',
            'daily_mission' => 'दैनिक मिशन', 'resets_every_day' => 'हर दिन रीसेट',
            'bonus_beats' => 'बोनस बीट्स', 'extra_tasks' => 'अतिरिक्त कार्य',
            'claim' => 'प्राप्त करें', 'close' => 'बंद करें', 'back' => 'वापस', 'save' => 'सहेजें',
            'cancel' => 'रद्द करें', 'loading' => 'लोड हो रहा है…', 'listen' => 'सुनें',
            'watch' => 'देखें', 'boost' => 'बूस्ट', 'search' => 'खोजें',
            'favorites' => 'पसंदीदा', 'find_your_sound' => 'अपनी आवाज़ खोजें',
            'your_music' => 'आपका संगीत', 'language_updated' => 'भाषा अपडेट हो गई।',
            'account_field' => 'खाता नंबर या ईमेल',
            'your_account' => 'आपका खाता',
            'season_task' => 'साप्ताहिक कार्य',
            'this_season' => 'इस सप्ताह',
            'hearn_cash' => 'हर्न कैश',
            'withdrawable' => 'निकाल सकते हैं',
            'tempo' => 'टेम्पो',
            'select_amount' => 'राशि चुनें',
            'withdrawal_rules' => 'निकासी नियम',
            'withdraw' => 'निकालें',
            'ready' => 'तैयार',
            'next_payout' => 'अगला भुगतान',
            'hearn_coin' => 'हर्न कॉइन',
            'to_go' => 'और चाहिए',
        ],
        'german' => [
            'home' => 'Start', 'discover' => 'Entdecken', 'library' => 'Bibliothek',
            'ranking' => 'Rangliste', 'profile' => 'Profil', 'invite' => 'Einladen',
            'streak' => 'Serie', 'daily_task' => 'Tagesaufgabe', 'points' => 'Punkte',
            'cash_out' => 'Auszahlen', 'settings' => 'Einstellungen', 'language' => 'Sprache',
            'inbox' => 'Posteingang', 'earnings_record' => 'Verdienstverlauf',
            'withdrawal_history' => 'Auszahlungsverlauf', 'feedback' => 'Feedback',
            'about_us' => 'Über uns', 'my' => 'Mein Konto', 'your_profile' => 'DEIN PROFIL',
            'your_wallet' => 'DEINE BÖRSE', 'payout_method' => 'Auszahlungsmethode',
            'your_points' => 'DEINE PUNKTE', 'worth' => 'WERT',
            'daily_mission' => 'Tagesmission', 'resets_every_day' => 'WIRD TÄGLICH ZURÜCKGESETZT',
            'bonus_beats' => 'Bonus-Beats', 'extra_tasks' => 'Zusatzaufgaben',
            'claim' => 'Einlösen', 'close' => 'Schließen', 'back' => 'Zurück', 'save' => 'Speichern',
            'cancel' => 'Abbrechen', 'loading' => 'Wird geladen…', 'listen' => 'Hören',
            'watch' => 'Ansehen', 'boost' => 'Boost', 'search' => 'Suchen',
            'favorites' => 'Favoriten', 'find_your_sound' => 'FINDE DEINEN SOUND',
            'your_music' => 'DEINE MUSIK', 'language_updated' => 'Sprache aktualisiert.',
            'account_field' => 'Kontonummer oder E-Mail',
            'your_account' => 'DEIN KONTO',
            'season_task' => 'Wochenaufgabe',
            'this_season' => 'DIESE WOCHE',
            'hearn_cash' => 'Hearn Cash',
            'withdrawable' => 'AUSZAHLBAR',
            'tempo' => 'TEMPO',
            'select_amount' => 'Betrag wählen',
            'withdrawal_rules' => 'Auszahlungsregeln',
            'withdraw' => 'Auszahlen',
            'ready' => 'BEREIT',
            'next_payout' => 'Nächste Auszahlung',
            'hearn_coin' => 'HEARN COIN',
            'to_go' => 'fehlen noch',
        ],
        'turkish' => [
            'home' => 'Ana Sayfa', 'discover' => 'Keşfet', 'library' => 'Kitaplık',
            'ranking' => 'Sıralama', 'profile' => 'Profil', 'invite' => 'Davet Et',
            'streak' => 'Seri', 'daily_task' => 'Günlük görev', 'points' => 'Puan',
            'cash_out' => 'Para çek', 'settings' => 'Ayarlar', 'language' => 'Dil',
            'inbox' => 'Gelen kutusu', 'earnings_record' => 'Kazanç kaydı',
            'withdrawal_history' => 'Çekim geçmişi', 'feedback' => 'Geri bildirim',
            'about_us' => 'Hakkımızda', 'my' => 'Hesabım', 'your_profile' => 'PROFİLİN',
            'your_wallet' => 'CÜZDANIN', 'payout_method' => 'Ödeme yöntemi',
            'your_points' => 'PUANLARIN', 'worth' => 'DEĞER',
            'daily_mission' => 'Günlük görev', 'resets_every_day' => 'HER GÜN SIFIRLANIR',
            'bonus_beats' => 'Bonus beat', 'extra_tasks' => 'Ek görevler',
            'claim' => 'Al', 'close' => 'Kapat', 'back' => 'Geri', 'save' => 'Kaydet',
            'cancel' => 'İptal', 'loading' => 'Yükleniyor…', 'listen' => 'Dinle',
            'watch' => 'İzle', 'boost' => 'Hızlandır', 'search' => 'Ara',
            'favorites' => 'Favoriler', 'find_your_sound' => 'SESİNİ BUL',
            'your_music' => 'MÜZİĞİN', 'language_updated' => 'Dil güncellendi.',
            'account_field' => 'Hesap numarası veya e-posta',
            'your_account' => 'HESABIN',
            'season_task' => 'Haftalık görev',
            'this_season' => 'BU HAFTA',
            'hearn_cash' => 'Hearn Cash',
            'withdrawable' => 'ÇEKİLEBİLİR',
            'tempo' => 'TEMPO',
            'select_amount' => 'Tutar seç',
            'withdrawal_rules' => 'Çekim kuralları',
            'withdraw' => 'Çek',
            'ready' => 'HAZIR',
            'next_payout' => 'Sonraki ödeme',
            'hearn_coin' => 'HEARN COIN',
            'to_go' => 'kaldı',
        ],
    ];
}

/**
 * The strings for one language, with English filling any gap. A half-finished
 * dictionary therefore degrades to English word by word rather than showing
 * blanks, so new languages can be added a few strings at a time.
 */
function hfStrings(string $lang): array
{
    static $cache = [];
    $table   = hfStringTable();
    $english = $table['english'];
    $lang    = strtolower(trim($lang));
    if ($lang === 'english') return $english;
    if (isset($cache[$lang])) return $cache[$lang];
    $own = $table[$lang] ?? [];
    /* A key this table has not translated yet borrows the whole-phrase
       dictionary (hearnify/i18n + Learnify's), so a phrase is translated once
       and both the [data-t] labels and the rendered text use it (2026-10-08).
       Before this, 95 of 150 labels stayed English in 8 of the 9 languages. */
    $phrases = hfPhraseParts($lang)['x'] + (array) hfLearnifyPhrases($lang)['x'];
    $out = $english;
    foreach ($english as $key => $en) {
        if (isset($own[$key]) && trim((string) $own[$key]) !== '') $out[$key] = (string) $own[$key];
        elseif (isset($phrases[$en])) $out[$key] = $phrases[$en];
    }
    return $cache[$lang] = $out + $own;
}

/** Learnify's dictionary (lib/i18n + shared/translations), loaded once. */
function hfLearnifyPhrases(string $lang): array
{
    require_once dirname(__DIR__) . '/learnify/lib/i18n-ui.php';
    return nlUiDictionary($lang);
}

/**
 * Hearnify's own whole-phrase translations: hearnify/i18n/*.php, the same
 * shape as Learnify's parts — ['x' => [English => [9 translations]], 'p' =>
 * [template => [9 translations]]] in NL_UI_LANGS order. A template uses {n}
 * for a number and {s} for any text (a {s} that is itself a known phrase is
 * translated too).
 */
function hfPhraseParts(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) return $cache[$lang];
    require_once dirname(__DIR__) . '/learnify/lib/i18n-ui.php';
    $i = array_search($lang, NL_UI_LANGS, true);
    $x = []; $p = [];
    if ($i !== false) {
        $parts = glob(__DIR__ . '/i18n/*.php') ?: [];
        sort($parts);
        foreach ($parts as $file) {
            $part = require $file;
            if (!is_array($part)) continue;
            foreach (($part['x'] ?? []) as $en => $tr) if (is_array($tr) && ($tr[$i] ?? '') !== '') $x[(string) $en] = (string) $tr[$i];
            foreach (($part['p'] ?? []) as $en => $tr) if (is_array($tr) && ($tr[$i] ?? '') !== '') $p[] = [(string) $en, (string) $tr[$i]];
        }
    }
    return $cache[$lang] = ['x' => $x, 'p' => $p];
}

/** The client's whole-phrase dictionary for one language. */
function hfUiDictionary(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) return $cache[$lang];
    $dictionary = hfLearnifyPhrases($lang);
    $own = hfPhraseParts($lang);
    // Hearnify's own phrasing wins where both apps translate the same words.
    $exact = array_merge((array) $dictionary['x'], $own['x']);
    $english = hfStringTable()['english'];
    foreach (hfStrings($lang) as $key => $translation) {
        if (isset($english[$key]) && $translation !== $english[$key]) $exact[$english[$key]] = $translation;
    }
    $patterns = array_merge($own['p'], $dictionary['p']);
    // A template with a free-text {s} slot goes last, so a more specific one wins.
    usort($patterns, static fn(array $a, array $b): int => (int) str_contains($a[0], '{s}') <=> (int) str_contains($b[0], '{s}'));
    return $cache[$lang] = ['x' => $exact ?: (object) [], 'p' => $patterns];
}

/**
 * A short stamp of one language's dictionary. The bootstrap sends the
 * dictionary (~50–90 KB for a translated language) only when the client does
 * not already hold this version; it is re-fetched after most actions.
 */
function hfUiVersion(string $lang): string
{
    static $stamp = null;
    if ($stamp === null) {
        $files = array_merge([__FILE__], glob(__DIR__ . '/i18n/*.php') ?: [],
            glob(dirname(__DIR__) . '/learnify/lib/i18n/*.php') ?: [], glob(dirname(__DIR__) . '/shared/translations/*.php') ?: [],
            [dirname(__DIR__) . '/learnify/lib/i18n-ui.php']);
        $stamp = '';
        foreach ($files as $f) $stamp .= basename($f) . ':' . (int) @filemtime($f) . ':' . (int) @filesize($f) . ';';
    }
    return substr(md5($lang . '|' . $stamp), 0, 12);
}

function hfStringCoverage(string $lang): int
{
    $table = hfStringTable();
    $lang  = strtolower(trim($lang));
    if ($lang === 'english') return 100;
    // Count only keys the REFERENCE has, and only where the language really
    // has a translation — its own table or a borrowed whole phrase. Counting
    // the target's own key total let a language that had gained keys English
    // lacked report 133%, which is not a coverage figure — it is a bug wearing one.
    $english = $table['english'];
    $total = count($english);
    if (!$total) return 0;
    $strings = hfStrings($lang);
    $have = 0;
    foreach ($english as $key => $en) {
        $own = trim((string) ($table[$lang][$key] ?? ''));
        if ($own !== '' || ($strings[$key] ?? $en) !== $en) $have++;
    }
    return (int) min(100, round($have / $total * 100));
}

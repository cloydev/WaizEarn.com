<?php
/**
 * Interface dictionary — part 8: the Weekly Invite League (2026-10-05).
 * The invite board used to run a calendar month; it now runs Monday → Monday
 * like the Weekly Quiz League. Every sentence that said "this month" says
 * "this week" now, so each needs its own whole-phrase translation.
 * Order: tagalog, khmer, thai, vietnamese, indonesian, japanese, hindi, german, turkish.
 */
declare(strict_types=1);

return [
    'x' => [
        'Weekly prizes' => ['Lingguhang premyo', 'រង្វាន់ប្រចាំសប្ដាហ៍', 'รางวัลรายสัปดาห์', 'Giải thưởng hằng tuần', 'Hadiah mingguan', '週間賞品', 'साप्ताहिक इनाम', 'Wöchentliche Preise', 'Haftalık ödüller'],
        'Weekly invite ranking' => ['Lingguhang invite ranking', 'ចំណាត់ថ្នាក់អញ្ជើញប្រចាំសប្ដាហ៍', 'อันดับชวนเพื่อนรายสัปดาห์', 'Bảng xếp hạng mời bạn hằng tuần', 'Peringkat undangan mingguan', '週間招待ランキング', 'साप्ताहिक इनवाइट रैंकिंग', 'Wöchentliche Einladungs-Rangliste', 'Haftalık davet sıralaması'],
        'Weekly quiz ranking' => ['Lingguhang quiz ranking', 'ចំណាត់ថ្នាក់ក្វីសប្រចាំសប្ដាហ៍', 'อันดับควิซรายสัปดาห์', 'Bảng xếp hạng quiz hằng tuần', 'Peringkat kuis mingguan', '週間クイズランキング', 'साप्ताहिक क्विज़ रैंकिंग', 'Wöchentliche Quiz-Rangliste', 'Haftalık quiz sıralaması'],
        'Invite friends this week — their correct answers decide your place.' => [
            'Mag-imbita ng kaibigan ngayong linggo — ang kanilang tamang sagot ang magpapasya sa iyong puwesto.',
            'អញ្ជើញមិត្តភក្តិនៅសប្ដាហ៍នេះ — ចម្លើយត្រឹមត្រូវរបស់ពួកគេកំណត់ចំណាត់ថ្នាក់របស់អ្នក។',
            'ชวนเพื่อนในสัปดาห์นี้ — คำตอบที่ถูกของพวกเขาจะกำหนดอันดับของคุณ',
            'Mời bạn bè trong tuần này — câu trả lời đúng của họ quyết định thứ hạng của bạn.',
            'Undang teman minggu ini — jawaban benar mereka menentukan peringkatmu.',
            '今週友だちを招待しよう — 友だちの正解数であなたの順位が決まります。',
            'इस हफ़्ते दोस्तों को आमंत्रित करें — उनके सही जवाब आपकी रैंक तय करते हैं।',
            'Lade diese Woche Freunde ein — ihre richtigen Antworten bestimmen deinen Platz.',
            'Bu hafta arkadaşlarını davet et — onların doğru cevapları sıranı belirler.'],
        'Ties go to whoever reached the score first. Only friends who joined this week count.' => [
            'Kung tabla, nananalo ang unang umabot sa iskor. Binibilang lamang ang mga kaibigang sumali ngayong linggo.',
            'បើស្មើគ្នា អ្នកដែលឈានដល់ពិន្ទុមុនគេឈ្នះ។ រាប់តែមិត្តភក្តិដែលចូលរួមនៅសប្ដាហ៍នេះប៉ុណ្ណោះ។',
            'หากคะแนนเท่ากัน ผู้ที่ทำคะแนนได้ก่อนจะชนะ นับเฉพาะเพื่อนที่เข้าร่วมในสัปดาห์นี้',
            'Nếu hòa điểm, người đạt điểm trước sẽ thắng. Chỉ tính bạn bè tham gia trong tuần này.',
            'Jika seri, yang lebih dulu mencapai skor menang. Hanya teman yang bergabung minggu ini yang dihitung.',
            '同点の場合は先にそのスコアに到達した人が上位です。今週参加した友だちだけがカウントされます。',
            'बराबरी होने पर जो पहले स्कोर तक पहुँचा वह जीतता है। सिर्फ़ इस हफ़्ते जुड़े दोस्त गिने जाते हैं।',
            'Bei Gleichstand gewinnt, wer die Punktzahl zuerst erreicht hat. Es zählen nur Freunde, die diese Woche beigetreten sind.',
            'Eşitlikte puana önce ulaşan kazanır. Yalnızca bu hafta katılan arkadaşlar sayılır.'],
        'Friends you invite this week count toward the Weekly Invite League prizes.' => [
            'Ang mga kaibigang inimbitahan mo ngayong linggo ay binibilang para sa premyo ng Weekly Invite League.',
            'មិត្តភក្តិដែលអ្នកអញ្ជើញនៅសប្ដាហ៍នេះត្រូវបានរាប់សម្រាប់រង្វាន់ Weekly Invite League។',
            'เพื่อนที่คุณชวนในสัปดาห์นี้จะถูกนับรวมเพื่อรับรางวัล Weekly Invite League',
            'Bạn bè bạn mời trong tuần này được tính cho giải thưởng Weekly Invite League.',
            'Teman yang kamu undang minggu ini dihitung untuk hadiah Weekly Invite League.',
            '今週招待した友だちは Weekly Invite League の賞品の対象になります。',
            'इस हफ़्ते आमंत्रित किए गए दोस्त Weekly Invite League के इनाम में गिने जाते हैं।',
            'Freunde, die du diese Woche einlädst, zählen für die Preise der Weekly Invite League.',
            'Bu hafta davet ettiğin arkadaşlar Weekly Invite League ödüllerine sayılır.'],
        'Your friends start with a welcome gift and earn as they play. You earn a bonus each time an invited friend reaches a new rank, invite milestones pay extra, and friends you invite this week count toward the Weekly Invite League prizes.' => [
            'May welcome gift ang mga kaibigan mo pagsali at kumikita sila habang naglalaro. Kikita ka ng bonus tuwing aabot sa bagong rank ang kaibigang inimbitahan mo, may dagdag na bayad ang invite milestones, at ang mga kaibigang inimbitahan mo ngayong linggo ay binibilang para sa premyo ng Weekly Invite League.',
            'មិត្តភក្តិរបស់អ្នកចាប់ផ្តើមជាមួយអំណោយស្វាគមន៍ ហើយរកប្រាក់ចំណូលពេលលេង។ អ្នកទទួលបានប្រាក់រង្វាន់បន្ថែមរាល់ពេលមិត្តដែលអ្នកអញ្ជើញឡើងដល់ rank ថ្មី milestone អញ្ជើញផ្តល់ប្រាក់បន្ថែម ហើយមិត្តភក្តិដែលអ្នកអញ្ជើញនៅសប្ដាហ៍នេះត្រូវបានរាប់សម្រាប់រង្វាន់ Weekly Invite League។',
            'เพื่อนของคุณจะได้รับของขวัญต้อนรับและได้รับรายได้ขณะเล่น คุณจะได้รับโบนัสทุกครั้งที่เพื่อนที่ชวนมาขึ้นแรงก์ใหม่ เป้าหมายการชวนเพื่อนจ่ายเพิ่ม และเพื่อนที่คุณชวนในสัปดาห์นี้จะถูกนับรวมเพื่อรับรางวัล Weekly Invite League',
            'Bạn bè của bạn bắt đầu với một món quà chào mừng và kiếm tiền khi chơi. Bạn nhận thưởng mỗi khi một người bạn được mời lên hạng mới, các mốc mời bạn được thưởng thêm, và bạn bè bạn mời trong tuần này được tính cho giải thưởng Weekly Invite League.',
            'Temanmu mendapat hadiah sambutan dan menghasilkan saat bermain. Kamu mendapat bonus setiap kali teman yang kamu undang naik ke peringkat baru, pencapaian undangan memberi hadiah tambahan, dan teman yang kamu undang minggu ini dihitung untuk hadiah Weekly Invite League.',
            '友だちはウェルカムギフトから始めて、プレイしながら稼げます。招待した友だちが新しいランクに上がるたびにボーナスがもらえ、招待のマイルストーンで追加報酬があり、今週招待した友だちは Weekly Invite League の賞品の対象になります。',
            'आपके दोस्तों को स्वागत उपहार मिलता है और वे खेलते हुए कमाते हैं। हर बार जब आमंत्रित दोस्त नई रैंक पर पहुँचता है तो आपको बोनस मिलता है, इनवाइट माइलस्टोन पर अतिरिक्त भुगतान होता है, और इस हफ़्ते आमंत्रित दोस्त Weekly Invite League के इनाम में गिने जाते हैं।',
            'Deine Freunde starten mit einem Willkommensgeschenk und verdienen beim Spielen. Du bekommst einen Bonus, wenn ein eingeladener Freund einen neuen Rang erreicht, Einladungs-Meilensteine zahlen extra, und Freunde, die du diese Woche einlädst, zählen für die Preise der Weekly Invite League.',
            'Arkadaşların hoş geldin hediyesiyle başlar ve oynadıkça kazanır. Davet ettiğin bir arkadaş yeni bir rütbeye ulaştığında bonus kazanırsın, davet kilometre taşları ekstra öder ve bu hafta davet ettiğin arkadaşlar Weekly Invite League ödüllerine sayılır.'],
        'The Weekly Quiz League and the Weekly Invite League pay prizes to the top players.' => [
            'Ang Weekly Quiz League at Weekly Invite League ay nagbibigay ng premyo sa mga top player.',
            'Weekly Quiz League និង Weekly Invite League ផ្តល់រង្វាន់ដល់អ្នកលេងកំពូល។',
            'Weekly Quiz League และ Weekly Invite League มอบรางวัลให้ผู้เล่นอันดับต้น',
            'Weekly Quiz League và Weekly Invite League trao giải cho những người chơi dẫn đầu.',
            'Weekly Quiz League dan Weekly Invite League memberi hadiah kepada pemain teratas.',
            'Weekly Quiz League と Weekly Invite League は上位プレイヤーに賞品を贈ります。',
            'Weekly Quiz League और Weekly Invite League शीर्ष खिलाड़ियों को इनाम देती हैं।',
            'Die Weekly Quiz League und die Weekly Invite League vergeben Preise an die besten Spieler.',
            'Weekly Quiz League ve Weekly Invite League en iyi oyunculara ödül verir.'],
        'Closing…' => ['Nagsasara…', 'កំពុងបិទ…', 'กำลังปิด…', 'Đang đóng…', 'Ditutup…', '締め切り中…', 'बंद हो रहा है…', 'Wird geschlossen…', 'Kapanıyor…'],
    ],
    'p' => [],
];

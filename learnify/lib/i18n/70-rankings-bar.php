<?php
/**
 * Interface dictionary — part 7: the Rankings "you" bar.
 * The small line is one text node: the status, optionally followed by
 * " · N more for your prize". Suffixed templates are listed BEFORE their plain
 * forms, so a lazy {s} in the plain form can never swallow the suffix.
 * Order: tagalog, khmer, thai, vietnamese, indonesian, japanese, hindi, german, turkish.
 */
declare(strict_types=1);

return [
    'x' => [],
    'p' => [
        'You are leading — keep going · {n} more for your prize' => ['Ikaw ay nangunguna — ipagpatuloy · {n} pa para sa iyong premyo', 'អ្នកកំពុងនាំមុខ — បន្តទៀត · {n} ទៀតសម្រាប់រង្វាន់របស់អ្នក', 'คุณนำอยู่ — สู้ต่อไป · อีก {n} เพื่อรับรางวัล', 'Bạn đang dẫn đầu — tiếp tục nhé · còn {n} để nhận thưởng', 'Kamu memimpin — terus semangat · {n} lagi untuk hadiahmu', 'トップです — その調子・賞品まであと{n}', 'आप आगे हैं — जारी रखें · इनाम के लिए {n} और', 'Du führst — weiter so · noch {n} bis zu deinem Preis', 'Öndesin — devam et · ödülün için {n} kaldı'],
        'Keep going to climb higher · {n} more for your prize' => ['Magpatuloy upang tumaas · {n} pa para sa iyong premyo', 'បន្តដើម្បីឡើងខ្ពស់ជាងនេះ · {n} ទៀតសម្រាប់រង្វាន់របស់អ្នក', 'สู้ต่อเพื่อไต่อันดับ · อีก {n} เพื่อรับรางวัล', 'Tiếp tục để lên hạng · còn {n} để nhận thưởng', 'Terus main untuk naik peringkat · {n} lagi untuk hadiahmu', '続けて順位を上げよう・賞品まであと{n}', 'ऊपर चढ़ने के लिए जारी रखें · इनाम के लिए {n} और', 'Mach weiter, um aufzusteigen · noch {n} bis zu deinem Preis', 'Yükselmek için devam et · ödülün için {n} kaldı'],
        '{n} more to pass {s} · {n} more for your prize' => ['{1} pa upang maabutan si {2} · {3} pa para sa iyong premyo', 'ត្រូវការ {1} ទៀតដើម្បីឈ្នះ {2} · {3} ទៀតសម្រាប់រង្វាន់របស់អ្នក', 'อีก {1} จะแซง {2} · อีก {3} เพื่อรับรางวัล', 'Còn {1} để vượt {2} · còn {3} để nhận thưởng', '{1} lagi untuk menyalip {2} · {3} lagi untuk hadiahmu', '{2}まであと{1}・賞品まであと{3}', '{2} से आगे निकलने के लिए {1} और · इनाम के लिए {3} और', 'Noch {1} bis zu {2} · noch {3} bis zu deinem Preis', '{2} kişisini geçmek için {1} kaldı · ödülün için {3} kaldı'],
        '{n} more to enter the Top 30 · {n} more for your prize' => ['{n} pa upang makapasok sa Top 30 · {n} pa para sa iyong premyo', 'ត្រូវការ {n} ទៀតដើម្បីចូល Top 30 · {n} ទៀតសម្រាប់រង្វាន់របស់អ្នក', 'อีก {n} จะติด Top 30 · อีก {n} เพื่อรับรางวัล', 'Còn {n} để vào Top 30 · còn {n} để nhận thưởng', '{n} lagi untuk masuk Top 30 · {n} lagi untuk hadiahmu', 'トップ30まであと{n}・賞品まであと{n}', 'टॉप 30 में आने के लिए {n} और · इनाम के लिए {n} और', 'Noch {n} bis in die Top 30 · noch {n} bis zu deinem Preis', 'İlk 30\'a girmek için {n} kaldı · ödülün için {n} kaldı'],
        '{n} more to pass {s}' => ['{1} pa upang maabutan si {2}', 'ត្រូវការ {1} ទៀតដើម្បីឈ្នះ {2}', 'อีก {1} จะแซง {2}', 'Còn {1} để vượt {2}', '{1} lagi untuk menyalip {2}', '{2}まであと{1}', '{2} से आगे निकलने के लिए {1} और', 'Noch {1} bis zu {2}', '{2} kişisini geçmek için {1} kaldı'],
        '{n} more to enter the Top 30' => ['{n} pa upang makapasok sa Top 30', 'ត្រូវការ {n} ទៀតដើម្បីចូល Top 30', 'อีก {n} จะติด Top 30', 'Còn {n} để vào Top 30', '{n} lagi untuk masuk Top 30', 'トップ30まであと{n}', 'टॉप 30 में आने के लिए {n} और', 'Noch {n} bis in die Top 30', 'İlk 30\'a girmek için {n} kaldı'],
    ],
];

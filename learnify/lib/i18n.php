<?php
/**
 * Learnify (new) — translation.
 *
 * ── WHY THIS FILE EXISTS ─────────────────────────────────────────────────────
 * The old app translated by walking the DOM and replacing WORDS inside finished
 * English sentences (learnify/assets/js/waiz-textpass.js). Its phrase table is
 * good, but when a string is not in it the code falls through to a regex list:
 *
 *     [/\bFriends\b/g, 'Mga Kaibigan'],  [/\bpending\b/g, 'nakabinbin'],
 *
 * applied to ANY string with three letters in it. That is what produced every
 * broken line the operator photographed:
 *
 *   "My Friends (0)"                  -> "MY MGA KAIBIGAN (0)"
 *   "No friends yet — search above…"  -> "No mga kaibigan yet — search above…"
 *   "Friend Requests"                 -> "Kaibigan Requests"
 *   "No pending friend requests."     -> "No nakabinbin kaibigan requests."
 *
 * Half-translating a sentence word by word cannot produce grammatical Tagalog,
 * because Tagalog does not put the words in English order. The only fix is to
 * translate WHOLE PHRASES that a human wrote, and to render them on the server
 * where the sentence is built — never to rewrite finished text in the browser.
 *
 * So this app renders every string through nlT('key'). A key with no Tagalog
 * entry falls back to its English source text, which is honest: the player sees
 * clean English rather than pidgin.
 *
 * The old lang.php is still loaded by functions.php for the BACKEND's own
 * messages (__('login_first') and friends). This table covers the new shell's
 * interface, which lang.php never had keys for.
 */
declare(strict_types=1);

/** The language this request renders in. */
function nlLang(): string
{
    static $lang = null;
    if ($lang !== null) return $lang;

    $raw = '';
    if (!empty($GLOBALS['NL_UID']) && function_exists('getUserLanguage')) {
        try { $raw = (string) getUserLanguage((int) $GLOBALS['NL_UID']); } catch (Throwable $e) { $raw = ''; }
    }
    if ($raw === '') $raw = (string) ($_SESSION['user_language'] ?? $_COOKIE['user_language'] ?? '');
    if ($raw === '') $raw = 'english';

    $lang = function_exists('normalizeLanguageCode') ? normalizeLanguageCode($raw) : strtolower(trim($raw));
    return $lang;
}

/**
 * Whole-phrase translations for the new shell.
 *
 * Every entry is a complete, human-written sentence or label — never a word to
 * be substituted into an English frame. Keys group by screen so a translator
 * can see the context they are writing for.
 */
function nlPhraseTable(): array
{
    static $t = null;
    if ($t !== null) return $t;

    $t = [
        /* ── Tagalog ──────────────────────────────────────────────────────────
           Written as a Filipino player would actually say it. Where the app's
           own product names appear (Learnify, Waiz Cash, BrainPass, Telegram)
           they stay in English, because that is what people call them. */
        'tagalog' => [
            // profile tiles — these match the operator's own screenshot exactly
            'tile.checkin'        => 'Check in',
            'tile.checkin.sub'    => 'Kunin ngayon',
            'tile.redeem'         => 'I-redeem',
            'tile.redeem.sub'     => 'Mag-cash out',
            'tile.invite'         => 'Mag-imbita',
            'tile.invite.sub'     => 'Kumita pa',
            'tile.friends'        => 'Mga Kaibigan',
            'tile.friends.sub'    => '1v1 at koneksyon',
            'tile.chat'           => 'Chat',
            'tile.chat.sub'       => 'Telegram +50',
            'tile.record'         => 'Talaan',
            'tile.record.sub'     => 'Kita',
            'tile.settings'       => 'Mga Setting',
            'tile.settings.sub'   => 'Pamahalaan ang app',
            'tile.language'       => 'Wika',

            // profile hero
            'profile.title'       => 'Profile',
            'profile.points'      => 'Puntos',
            'profile.waizcash'    => 'Waiz Cash',
            'profile.tx'          => 'Mga transaksyon',
            'profile.edit'        => 'I-edit ang profile',
            'profile.ready'       => 'Pwede nang i-redeem',
            'profile.readywc'     => 'Pwede nang i-convert',

            // settings hub — the operator's screenshot, line for line
            'set.title'           => 'Mga Setting',
            'set.wc'              => 'Waiz Cash Conversion',
            'set.wc.sub'          => 'Pamahalaan ang min, max, fee at halaga ng puntos',
            'set.wallet'          => 'Wallet',
            'set.wallet.sub'      => 'Mga paraan ng bayad at payout',
            'set.account'         => 'Account',
            'set.account.sub'     => 'Profile at login details',
            'set.about'           => 'Tungkol',
            'set.about.sub'       => 'Paano gumagana ang Learnify',
            'set.tutorial'        => 'Tutorial',
            'set.tutorial.sub'    => 'Paano kumita · maiikling video',
            'set.bg'              => 'Profile Background',
            'set.bg.sub'          => 'Gamitin ang larawan mo bilang background ng app',
            'set.support'         => 'Feedback at Suporta',
            'set.support.sub'     => 'Kailangan ng tulong? Mag-message sa Waiz Support',
            'set.admin'           => 'Admin',

            // daily check-in — screenshot 4
            'ci.title'            => 'Araw-araw na Check-in',
            'ci.streak'           => 'SUNOD-SUNOD',
            'ci.tap'              => 'I-tap ang card ngayong araw para makuha',
            'ci.tomorrow'         => 'Bumalik bukas',
            'ci.daily'            => 'Mag-check in araw-araw',
            'ci.day'              => 'Araw',
            'ci.claimed'          => 'Nakuha na',
            'ci.locked'           => 'Naka-lock pa',

            // daily mission
            'dm.title'            => 'Araw-araw na Misyon',
            'dm.stars'            => 'Mga bituin ngayong araw',
            'dm.rewards'          => 'Mga gantimpala',
            'dm.claim'            => 'Kunin',
            'dm.claimed'          => 'Nakuha na',
            'dm.locked'           => 'Umabot sa %s%%',
            'dm.watchad'          => 'Manood ng ad para makuha',
            'dm.nothing'          => 'Walang misyon ngayong araw.',

            // friends — the four strings the operator photographed as broken
            'fr.title'            => 'Mga Kaibigan',
            'fr.search'           => 'Maghanap gamit ang username o ID...',
            'fr.mine'             => 'MGA KAIBIGAN KO',
            'fr.none'             => 'Wala ka pang kaibigan — maghanap sa itaas para magdagdag!',
            'fr.requests'         => 'Mga Hiling sa Pagkakaibigan',
            'fr.norequests'       => 'Walang nakabinbing hiling.',
            'fr.add'              => 'Idagdag',
            'fr.accept'           => 'Tanggapin',
            'fr.decline'          => 'Tanggihan',
            'fr.pending'          => 'Nakabinbin',
            'fr.friends'          => 'Magkaibigan',
            'fr.remove'           => 'Alisin',
            'fr.battle'           => 'Hamunin',
            'fr.send'             => 'Magpadala',
            'fr.nousers'          => 'Walang nahanap na user.',
            'fr.searching'        => 'Naghahanap...',
            'fr.removeconfirm'    => 'Alisin si %s sa iyong mga kaibigan?',

            // tricks
            'tr.title'            => 'Mga Trick at Boost',
            'tr.none'            => 'Wala pang trick dito.',
            'tr.open'             => 'Buksan',

            // welcome gift — screenshot 1
            'wg.kicker'           => 'WELCOME GIFT',
            'wg.free'             => 'LIBRENG PUNTOS',
            'wg.body'             => 'Isang beses na regalo para sa iyo. Kunin mo na at magsimulang kumita sa Waiz!',
            'wg.claim'            => 'Kunin ang +%s PUNTOS',
            'wg.once'             => 'Isang beses lang · isang kunin bawat account',

            // rank
            'rank.title'          => 'Ranggo at Badge',
            'rank.ladder'         => 'Ang hagdan',
            'rank.next'           => 'Susunod',
            'rank.togo'           => '%s XP na lang',
            'rank.highest'        => 'Pinakamataas na ranggo',
            'rank.claim'          => 'Kunin ang gantimpala',
            'rank.claimed'        => 'Nakuha na',
            'rank.you'            => 'ikaw',

            // shared
            'ui.loading'          => 'Naglo-load...',
            'ui.back'             => 'Bumalik',
            'ui.close'            => 'Isara',
            'ui.retry'            => 'Subukan muli',
            'ui.save'             => 'I-save',
            'ui.cancel'           => 'Kanselahin',
            'ui.copy'             => 'Kopyahin',
            'ui.copied'           => 'Nakopya',
            'ui.error'            => 'May nangyaring mali. Subukan muli.',
            'ui.empty'            => 'Wala pang laman dito.',
        ],

        /* Other languages carry the structural labels only. An untranslated key
           falls back to English, which is why a partial table is safe here. */
        'indonesian' => [
            'tile.checkin' => 'Absen',        'tile.checkin.sub' => 'Klaim hari ini',
            'tile.redeem'  => 'Tukar',        'tile.redeem.sub'  => 'Tarik tunai',
            'tile.invite'  => 'Undang',       'tile.invite.sub'  => 'Hasilkan lebih',
            'tile.friends' => 'Teman',        'tile.friends.sub' => '1v1 & terhubung',
            'tile.chat'    => 'Obrolan',      'tile.record'      => 'Catatan',
            'tile.record.sub' => 'Penghasilan',
            'tile.settings' => 'Pengaturan',  'tile.settings.sub' => 'Kelola aplikasi',
            'tile.language' => 'Bahasa',
            'profile.title' => 'Profil',      'profile.points' => 'Poin',
            'fr.title' => 'Teman',            'fr.mine' => 'TEMAN SAYA',
            'fr.none' => 'Belum ada teman — cari di atas untuk menambahkan!',
            'fr.requests' => 'Permintaan Pertemanan',
            'fr.norequests' => 'Tidak ada permintaan tertunda.',
            'ui.loading' => 'Memuat...',
            'set.tutorial' => 'Tutorial',     'set.tutorial.sub' => 'Cara menghasilkan · video singkat',
        ],
        'malay' => [
            'tile.checkin' => 'Daftar Masuk', 'tile.checkin.sub' => 'Tuntut hari ini',
            'tile.redeem'  => 'Tebus',        'tile.redeem.sub'  => 'Keluarkan tunai',
            'tile.invite'  => 'Jemput',       'tile.invite.sub'  => 'Dapat lebih',
            'tile.friends' => 'Rakan',        'tile.friends.sub' => '1v1 & sambung',
            'tile.chat'    => 'Sembang',      'tile.record'      => 'Rekod',
            'tile.record.sub' => 'Pendapatan',
            'tile.settings' => 'Tetapan',     'tile.settings.sub' => 'Urus apl',
            'tile.language' => 'Bahasa',
            'profile.title' => 'Profil',      'profile.points' => 'Mata',
            'fr.title' => 'Rakan',            'fr.mine' => 'RAKAN SAYA',
            'fr.none' => 'Belum ada rakan — cari di atas untuk menambah!',
            'fr.requests' => 'Permintaan Rakan',
            'fr.norequests' => 'Tiada permintaan tertunda.',
            'ui.loading' => 'Memuatkan...',
            'set.tutorial' => 'Tutorial',     'set.tutorial.sub' => 'Cara menjana · video pendek',
        ],
    ];
    return $t;
}

/**
 * Translate one key.
 *
 * @param string $key      dotted key from the table above
 * @param string $fallback the English source text — ALWAYS pass it, so an
 *                         untranslated key renders as real English rather than
 *                         as the key itself
 * @param array  $vars     sprintf arguments for keys containing %s
 */
function nlT(string $key, string $fallback = '', array $vars = []): string
{
    $table = nlPhraseTable();
    $out = $table[nlLang()][$key] ?? ($fallback !== '' ? $fallback : $key);
    return $vars ? vsprintf($out, $vars) : $out;
}

/** Translate and escape, for direct echo into markup. */
function nlTe(string $key, string $fallback = '', array $vars = []): string
{
    return nlEsc(nlT($key, $fallback, $vars));
}

/**
 * The phrase table for the CURRENT language, for the client.
 *
 * The client needs these because some strings are built in JS (a friends list,
 * a check-in grid). Handing it the table keeps ONE source of translation —
 * the alternative is a second dictionary in JS that drifts from this one.
 */
function nlClientPhrases(): array
{
    $lang = nlLang();
    $table = nlPhraseTable();
    return $table[$lang] ?? [];
}

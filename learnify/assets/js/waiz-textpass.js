/* Learnify — global text pass (runs on every app page).
 *
 * Two jobs, one DOM walker + MutationObserver:
 *  1) ICONS: every visible "pts" becomes the point icon and every "WC" the
 *     Waiz Cash icon — including text rendered later by JS (modals, lists,
 *     toasts), because the observer re-processes inserted nodes.
 *  2) TAGALOG: when the user's language is Tagalog, force-translate the UI —
 *     exact phrases first (highest quality), then a word-level fallback so
 *     even strings nobody mapped still come out Tagalog where it matters.
 *
 * Safe by construction: text nodes inside scripts, styles, inputs, selects,
 * code blocks and contenteditable regions are never touched, and replaced
 * segments can't match again, so the observer can't loop.
 */
(function () {
    'use strict';

    var PT_ICO = 'images/icons/point.ico';
    var WC_ICO = 'images/icons/waizcash.ico';

    // ---- language detection -------------------------------------------------
    // index.php defines window.currentLanguage; standalone pages (quiz/exam/
    // get_code/get_brainpass) reuse the last language via localStorage.
    var lang = '';
    try {
        if (typeof window.currentLanguage === 'string' && window.currentLanguage) {
            lang = window.currentLanguage.toLowerCase();
            localStorage.setItem('waiz_lang', lang);
        } else {
            lang = (localStorage.getItem('waiz_lang') || '').toLowerCase();
        }
    } catch (e) { /* storage blocked — icons still work */ }
    var isTagalog = lang === 'tagalog' || lang === 'tl' || lang === 'fil' || lang === 'filipino';

    // ---- Tagalog dictionary -------------------------------------------------
    // Exact full-string phrases (matched on the trimmed text, case-insensitive).
    var PHRASES = {
        'home': 'Home',
        'quiz': 'Quiz',
        'earn': 'Kumita',
        'earn more': 'Kumita Pa',
        'invite': 'Mag-imbita',
        'invite friends': 'Mag-imbita ng Kaibigan',
        'profile': 'Profile',
        'ranking': 'Ranking',
        'rankings': 'Mga Ranking',
        'leaderboard': 'Talaan ng Nangunguna',
        'settings': 'Mga Setting',
        'log out': 'Mag-logout',
        'logout': 'Mag-logout',
        'login': 'Mag-login',
        'log in': 'Mag-login',
        'sign up': 'Mag-sign up',
        'register': 'Mag-register',
        'my points': 'Ang Aking Puntos',
        'points': 'Puntos',
        'balance': 'Balanse',
        'redeem': 'I-redeem',
        'redeem points': 'I-redeem ang Puntos',
        'withdraw': 'Mag-withdraw',
        'withdrawal': 'Pag-withdraw',
        'withdrawals': 'Mga Withdrawal',
        'history': 'Kasaysayan',
        'points history': 'Kasaysayan ng Puntos',
        'daily mission': 'Araw-araw na Misyon',
        'daily missions': 'Mga Araw-araw na Misyon',
        'daily check-in': 'Araw-araw na Check-in',
        'get code': 'Kumuha ng Code',
        'enter code': 'Ilagay ang Code',
        'submit': 'Isumite',
        'send': 'Ipadala',
        'cancel': 'Kanselahin',
        'close': 'Isara',
        'back': 'Bumalik',
        'next': 'Susunod',
        'continue': 'Magpatuloy',
        'confirm': 'Kumpirmahin',
        'claim': 'Kunin',
        'claimed': 'Nakuha na',
        'claim reward': 'Kunin ang Gantimpala',
        'claim all': 'Kunin Lahat',
        'watch ad': 'Manood ng Ad',
        'watch ads': 'Manood ng Ads',
        'watch ad to claim': 'Manood ng Ad para Makuha',
        'loading...': 'Naglo-load...',
        'loading': 'Naglo-load',
        'please wait...': 'Maghintay lamang...',
        'please wait': 'Maghintay lamang',
        'copy': 'Kopyahin',
        'copied!': 'Nakopya!',
        'copied': 'Nakopya',
        'copy link': 'Kopyahin ang Link',
        'share': 'Ibahagi',
        'share link': 'Ibahagi ang Link',
        'invite link': 'Link ng Imbitasyon',
        'referral code': 'Referral Code',
        'total invites': 'Kabuuang Naimbitahan',
        'active friends': 'Aktibong Kaibigan',
        'invited friends': 'Mga Naimbitahang Kaibigan',
        'invite milestones': 'Mga Milestone sa Pag-imbita',
        'level-up bonuses (per friend)': 'Level-Up Bonus (bawat kaibigan)',
        'friend reaches earner': 'Umabot ang kaibigan sa Earner',
        'friend reaches grinder': 'Umabot ang kaibigan sa Grinder',
        'friend reaches hustler': 'Umabot ang kaibigan sa Hustler',
        'friend reaches achiever': 'Umabot ang kaibigan sa Achiever',
        'friend reaches waiz vip': 'Umabot ang kaibigan sa Waiz VIP',
        'view list': 'Tingnan ang Listahan',
        'start quiz': 'Simulan ang Quiz',
        'start': 'Simulan',
        'play now': 'Maglaro Na',
        'play': 'Maglaro',
        'correct!': 'Tama!',
        'correct': 'Tama',
        'wrong': 'Mali',
        'wrong answer': 'Maling sagot',
        'correct answer': 'Tamang sagot',
        'correct answers': 'Mga tamang sagot',
        'time left': 'Natitirang oras',
        'score': 'Puntos',
        'streak': 'Sunod-sunod',
        'easy': 'Madali',
        'starter': 'Panimula',
        'challenger': 'Hamon',
        'hard': 'Mahirap',
        'rewards': 'Mga Gantimpala',
        'reward': 'Gantimpala',
        'bonus': 'Bonus',
        'bonuses': 'Mga Bonus',
        'tasks': 'Mga Gawain',
        'task': 'Gawain',
        'pending': 'Nakabinbin',
        'approved': 'Aprubado',
        'declined': 'Tinanggihan',
        'success': 'Tagumpay',
        'failed': 'Nabigo',
        'completed': 'Tapos na',
        'complete': 'Kumpleto',
        'incomplete': 'Hindi kumpleto',
        'online': 'Online',
        'offline': 'Offline',
        'notifications': 'Mga Abiso',
        'notification': 'Abiso',
        'announcement': 'Anunsyo',
        'announcements': 'Mga Anunsyo',
        'support': 'Suporta',
        'waiz support': 'Waiz Support',
        'contact support': 'Makipag-ugnayan sa Suporta',
        'send feedback': 'Magpadala ng Feedback',
        'feedback': 'Feedback',
        'message': 'Mensahe',
        'messages': 'Mga Mensahe',
        'subject': 'Paksa',
        'category': 'Kategorya',
        'reply': 'Sumagot',
        'no messages yet.': 'Wala pang mensahe.',
        'account': 'Account',
        'my account': 'Ang Aking Account',
        'username': 'Username',
        'password': 'Password',
        'change password': 'Palitan ang Password',
        'email': 'Email',
        'phone number': 'Numero ng Telepono',
        'wallet': 'Wallet',
        'payment method': 'Paraan ng Pagbabayad',
        'account name': 'Pangalan ng Account',
        'account number': 'Numero ng Account',
        'save': 'I-save',
        'saved': 'Na-save',
        'save changes': 'I-save ang mga Pagbabago',
        'edit': 'I-edit',
        'edit profile': 'I-edit ang Profile',
        'language': 'Wika',
        'english': 'English',
        'tagalog': 'Tagalog',
        'level': 'Antas',
        'rank': 'Ranggo',
        'your rank': 'Ang Iyong Ranggo',
        'this week': 'Ngayong linggo',
        'last week': 'Nakaraang linggo',
        'today': 'Ngayon',
        'yesterday': 'Kahapon',
        'weekly top earners': 'Lingguhang Nangungunang Kumikita',
        'top earners': 'Nangungunang Kumikita',
        'weekly points': 'Lingguhang Puntos',
        'total points': 'Kabuuang Puntos',
        'total earned': 'Kabuuang Kinita',
        'earned': 'Kinita',
        'spent': 'Nagastos',
        'waiz cash': 'Waiz Cash',
        'keys': 'Mga Susi',
        'key': 'Susi',
        'spin': 'Ikutin',
        'free': 'Libre',
        'new': 'Bago',
        'hot': 'Sikat',
        'view all': 'Tingnan Lahat',
        'see all': 'Tingnan Lahat',
        'see more': 'Tingnan Pa',
        'show more': 'Ipakita Pa',
        'learn more': 'Alamin Pa',
        'more': 'Higit pa',
        'less': 'Mas kaunti',
        'ok': 'OK',
        'okay': 'Sige',
        'yes': 'Oo',
        'no': 'Hindi',
        'done': 'Tapos',
        'try again': 'Subukan Muli',
        'refresh': 'I-refresh',
        'retry': 'Ulitin',
        'error': 'May mali',
        'something went wrong. please try again.': 'May nangyaring mali. Subukan muli.',
        'something went wrong': 'May nangyaring mali',
        'no items found': 'Walang nahanap',
        'no data yet': 'Wala pang datos',
        'nothing here yet': 'Wala pang laman dito',
        'coming soon': 'Malapit na',
        'locked': 'Nakakandado',
        'unlocked': 'Bukas na',
        'unlock': 'I-unlock',
        'requirements': 'Mga Kailangan',
        'progress': 'Progreso',
        'your progress': 'Ang Iyong Progreso',
        'day': 'Araw',
        'days': 'Mga Araw',
        'hours': 'Oras',
        'minutes': 'Minuto',
        'seconds': 'Segundo',
        'expires in': 'Mag-e-expire sa',
        'expired': 'Nag-expire na',
        'available': 'Available',
        'unavailable': 'Hindi available',
        'minimum': 'Minimum',
        'maximum': 'Maximum',
        'amount': 'Halaga',
        'enter amount': 'Ilagay ang halaga',
        'brainpass': 'BrainPass',
        'energy': 'Enerhiya',
        'easy ticket': 'Easy Ticket',
        'easy tickets': 'Mga Easy Ticket',
        'use ticket': 'Gamitin ang Ticket',
        'season task': 'Season Task',
        'exam': 'Eksamen',
        'join exam': 'Sumali sa Eksamen',
        'hall of fame': 'Hall of Fame',
        'participants': 'Mga Kalahok',
        'tricks': 'Mga Trick',
        'boost points': 'Palakasin ang Puntos',
        'read more': 'Basahin Pa',
        'welcome back!': 'Maligayang pagbabalik!',
        'welcome back': 'Maligayang pagbabalik',
        'welcome': 'Maligayang pagdating',
        'congratulations!': 'Binabati kita!',
        'congratulations': 'Binabati kita',
        'you earned': 'Nakakuha ka ng',
        'you received': 'Natanggap mo ang',
        'insufficient points.': 'Hindi sapat ang puntos.',
        'insufficient points': 'Hindi sapat ang puntos',
        'not enough points': 'Kulang ang puntos',
        'processing...': 'Pinoproseso...',
        'processing': 'Pinoproseso',
        'sending...': 'Ipinapadala...',
        'saving...': 'Sine-save...',
        'delete': 'Burahin',
        'remove': 'Alisin',
        'upload': 'Mag-upload',
        'upload proof': 'Mag-upload ng Patunay',
        'screenshot': 'Screenshot',
        'instructions': 'Mga Tagubilin',
        'description': 'Paglalarawan',
        'details': 'Mga Detalye',
        'status': 'Katayuan',
        'date': 'Petsa',
        'time': 'Oras',
        'search': 'Maghanap',
        'search...': 'Maghanap...',
        'filter': 'Salain',
        'all': 'Lahat',
        'open': 'Buksan',
        'closed': 'Sarado',
        'members': 'Mga Miyembro',
        'friends': 'Mga Kaibigan',
        'friend': 'Kaibigan',
        'per friend': 'bawat kaibigan',
        'you': 'Ikaw',
        'me': 'Ako',
        'anonymous': 'Hindi kilala',

        // Whole phrases for the strings the old word-swapper mangled. Keys are
        // the trimmed, lower-cased text exactly as the page renders it.
        'my friends (': 'Mga Kaibigan Ko (',
        'my friends': 'Mga Kaibigan Ko',
        'friend requests': 'Mga Hiling sa Pagkakaibigan',
        'no pending friend requests.': 'Walang nakabinbing hiling.',
        'no friends yet — search above to add some!': 'Wala ka pang kaibigan — maghanap sa itaas para magdagdag!',
        'search by username or id...': 'Maghanap gamit ang username o ID...',
        'no users found.': 'Walang nahanap na user.',
        'search failed.': 'Nabigo ang paghahanap.',
        'could not load friends.': 'Hindi na-load ang mga kaibigan.',
        'searching...': 'Naghahanap...',
        'request sent.': 'Naipadala ang hiling.',
        'accept': 'Tanggapin',
        'decline': 'Tanggihan',
        'add': 'Idagdag',
        "tap today's card to claim": 'I-tap ang card ngayong araw para makuha',
        'come back tomorrow': 'Bumalik bukas',
        'check in daily': 'Mag-check in araw-araw',
        'could not load. try again.': 'Hindi na-load. Subukan muli.',
        'check-in claimed!': 'Nakuha ang check-in!',
        'watch an ad to claim your check-in.': 'Manood ng ad para makuha ang iyong check-in.',
        'check in': 'Check in',
        'claim today': 'Kunin ngayon',
        'cash out': 'Mag-cash out',
        '1v1 & connect': '1v1 at koneksyon',
        'record': 'Talaan',
        'earnings': 'Kita',
        'manage app': 'Pamahalaan ang app',
        'chat': 'Chat',
        'payment methods & payouts': 'Mga paraan ng bayad at payout',
        'profile & login details': 'Profile at login details',
        'about': 'Tungkol',
        'how learnify works': 'Paano gumagana ang Learnify',
        'profile background': 'Profile Background',
        'show your photo as app background': 'Gamitin ang larawan mo bilang background ng app',
        'feedback & support': 'Feedback at Suporta',
        'need help? message waiz support': 'Kailangan ng tulong? Mag-message sa Waiz Support',
        'waiz cash conversion': 'Waiz Cash Conversion',
        'manage min, max, fee, and point value': 'Pamahalaan ang min, max, fee at halaga ng puntos',
        'free points': 'Libreng Puntos',
        'one-time offer · one claim per account': 'Isang beses lang · isang kunin bawat account',
        'my support messages': 'Ang Aking mga Mensahe sa Suporta',
        'no support messages yet.': 'Wala pang mensahe sa suporta.',
        'submit feedback': 'Magpadala ng Feedback'
    };

    // Word-level fallback (applied AFTER phrase pass, only in Tagalog mode).
    // Conservative: common nouns/verbs that read fine mid-sentence.
    var WORDS = [
        [/\bCongratulations\b/g, 'Binabati kita'],
        [/\bpoints\b/g, 'puntos'],
        [/\bPoints\b/g, 'Puntos'],
        [/\bfriends\b/g, 'mga kaibigan'],
        [/\bFriends\b/g, 'Mga Kaibigan'],
        [/\bfriend\b/g, 'kaibigan'],
        [/\bFriend\b/g, 'Kaibigan'],
        [/\breward\b/g, 'gantimpala'],
        [/\bReward\b/g, 'Gantimpala'],
        [/\brewards\b/g, 'mga gantimpala'],
        [/\bRewards\b/g, 'Mga Gantimpala'],
        [/\btoday\b/g, 'ngayong araw'],
        [/\bToday\b/g, 'Ngayong araw'],
        [/\bthis week\b/g, 'ngayong linggo'],
        [/\bearn\b/g, 'kumita'],
        [/\bEarn\b/g, 'Kumita'],
        [/\bwatch\b/g, 'panoorin'],
        [/\bWatch\b/g, 'Panoorin'],
        [/\bclaim\b/g, 'kunin'],
        [/\bClaim\b/g, 'Kunin'],
        [/\binvite\b/g, 'imbitahan'],
        [/\bInvite\b/g, 'Imbitahan'],
        [/\bwithdraw\b/g, 'mag-withdraw'],
        [/\bWithdraw\b/g, 'Mag-withdraw'],
        [/\bcompleted\b/g, 'tapos na'],
        [/\bCompleted\b/g, 'Tapos na'],
        [/\bpending\b/g, 'nakabinbin'],
        [/\bPending\b/g, 'Nakabinbin'],
        [/\bwinner\b/g, 'panalo'],
        [/\bWinner\b/g, 'Panalo'],
        [/\bprize\b/g, 'premyo'],
        [/\bPrize\b/g, 'Premyo'],
        [/\bweek\b/g, 'linggo'],
        [/\bWeek\b/g, 'Linggo']
    ];

    var phraseMap = {};
    Object.keys(PHRASES).forEach(function (k) { phraseMap[k] = PHRASES[k]; });

    // Whole-string patterns for labels that carry a number.
    var PATTERNS = [
        [/^day\s+(\d+)(\s*\uD83C\uDF81)?$/i, function (m) { return 'Araw ' + m[1] + (m[2] || ''); }],
        [/^my friends\s*\((\d+)\)$/i, function (m) { return 'Mga Kaibigan Ko (' + m[1] + ')'; }],
        // The ranking video button (2026-10-31): "Watch ad = +60 to the prizes".
        [/^watch ad = \+([\d,.]+) to the prizes$/i, function (m) { return 'Manood ng ad = +' + m[1] + ' sa mga premyo'; }]
    ];
    function matchPattern(core) {
        for (var i = 0; i < PATTERNS.length; i++) {
            var m = core.match(PATTERNS[i][0]);
            if (m) return PATTERNS[i][1](m);
        }
        return null;
    }

    function translateText(text) {
        if (!isTagalog) return text;
        var core = text.trim();
        if (!core) return text;
        var hit = phraseMap[core.toLowerCase()];
        if (hit !== undefined) {
            return text.replace(core, hit);
        }
        var pattern = matchPattern(core);
        if (pattern !== null) return text.replace(core, pattern);
        // Word fallback only on strings that contain letters (skip pure numbers).
        if (!/[A-Za-z]{3,}/.test(core)) return text;
        /* NEVER on a sentence. Swapping words inside an English sentence cannot
           produce Tagalog, because the word order is wrong — and it is exactly
           what printed "No nakabinbin kaibigan requests." and "MY MGA KAIBIGAN
           (0)" on screen. A one- or two-word label ("Pending", "Rewards") reads
           fine swapped; anything longer stays clean English unless a
           whole-phrase translation exists above. Clean English beats pidgin. */
        if (core.split(/\s+/).length > 2) return text;
        var out = text;
        for (var i = 0; i < WORDS.length; i++) {
            out = out.replace(WORDS[i][0], WORDS[i][1]);
        }
        return out;
    }

    // ---- skip rules ---------------------------------------------------------
    var SKIP_TAGS = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, INPUT: 1, SELECT: 1, OPTION: 1, CODE: 1, PRE: 1, NOSCRIPT: 1, IFRAME: 1, CANVAS: 1 };

    function skippable(el) {
        for (var node = el; node && node.nodeType === 1; node = node.parentNode) {
            if (SKIP_TAGS[node.nodeName]) return true;
            if (node.isContentEditable) return true;
            if (node.getAttribute && node.getAttribute('data-no-textpass') !== null) return true;
        }
        return false;
    }

    // ---- icon pass ----------------------------------------------------------
    // "pts" / "pt" after a number, or standalone "pts"; "WC" as its own word.
    var ICON_RE = /(\bpts?\b|\bWC\b)/;

    function iconFor(token) {
        var img = document.createElement('img');
        var isWc = token === 'WC';
        img.src = isWc ? WC_ICO : PT_ICO;
        img.alt = isWc ? 'WC' : 'pts';
        img.className = 'wtx-ic ' + (isWc ? 'wtx-wc' : 'wtx-pt');
        return img;
    }

    function processTextNode(node) {
        var text = node.nodeValue;
        if (!text) return;

        var translated = translateText(text);
        if (translated !== text) {
            node.nodeValue = translated;
            text = translated;
        }

        if (!ICON_RE.test(text)) return;
        var parent = node.parentNode;
        if (!parent) return;

        var frag = document.createDocumentFragment();
        var rest = text;
        var m;
        var guard = 0;
        while ((m = rest.match(ICON_RE)) && guard++ < 50) {
            var idx = m.index;
            if (idx > 0) frag.appendChild(document.createTextNode(rest.slice(0, idx)));
            frag.appendChild(iconFor(m[0] === 'WC' ? 'WC' : 'pts'));
            rest = rest.slice(idx + m[0].length);
        }
        if (rest) frag.appendChild(document.createTextNode(rest));
        parent.replaceChild(frag, node);
    }

    function processAttributes(el) {
        if (!isTagalog || !el.getAttribute) return;
        ['placeholder', 'title'].forEach(function (attr) {
            var v = el.getAttribute(attr);
            if (v) {
                var t = translateText(v);
                if (t !== v) el.setAttribute(attr, t);
            }
        });
    }

    function processTree(root) {
        if (!root) return;
        if (root.nodeType === 3) {
            if (!skippable(root.parentNode)) processTextNode(root);
            return;
        }
        if (root.nodeType !== 1 && root.nodeType !== 11) return;
        if (root.nodeType === 1) {
            if (SKIP_TAGS[root.nodeName] || root.classList && root.classList.contains('wtx-ic')) return;
            processAttributes(root);
        }
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
            acceptNode: function (n) {
                return skippable(n.parentNode) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT;
            }
        });
        var targets = [];
        while (walker.nextNode()) targets.push(walker.currentNode);
        for (var i = 0; i < targets.length; i++) processTextNode(targets[i]);
        if (isTagalog && root.querySelectorAll) {
            var withAttrs = root.querySelectorAll('[placeholder],[title]');
            for (var j = 0; j < withAttrs.length; j++) {
                if (!skippable(withAttrs[j])) processAttributes(withAttrs[j]);
            }
        }
    }

    // ---- boot + observer ----------------------------------------------------
    function injectStyle() {
        var css = '.wtx-ic{display:inline-block;width:1em;height:1em;vertical-align:-0.14em;margin:0 1px;object-fit:contain;}';
        var style = document.createElement('style');
        style.textContent = css;
        (document.head || document.documentElement).appendChild(style);
    }

    var pending = [];
    var scheduled = false;
    function flush() {
        scheduled = false;
        var batch = pending;
        pending = [];
        for (var i = 0; i < batch.length; i++) {
            try { processTree(batch[i]); } catch (e) { /* never break the app */ }
        }
    }
    function schedule(node) {
        pending.push(node);
        if (!scheduled) {
            scheduled = true;
            (window.requestAnimationFrame || window.setTimeout)(flush);
        }
    }

    function start() {
        injectStyle();
        try { processTree(document.body); } catch (e) {}
        try {
            var mo = new MutationObserver(function (muts) {
                for (var i = 0; i < muts.length; i++) {
                    var mut = muts[i];
                    if (mut.type === 'characterData') {
                        if (mut.target && !skippable(mut.target.parentNode)) schedule(mut.target);
                        continue;
                    }
                    for (var j = 0; j < mut.addedNodes.length; j++) {
                        var added = mut.addedNodes[j];
                        if (added.nodeType === 1 && added.classList && added.classList.contains('wtx-ic')) continue;
                        schedule(added);
                    }
                }
            });
            mo.observe(document.body, { childList: true, subtree: true, characterData: true });
        } catch (e) {}
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * Waiz reward-text pass.
 *
 * WHAT THIS FILE IS FOR NOW
 * ------------------------
 * It used to PREFIX the user's currency symbol onto anything that looked like a
 * reward amount. That was wrong twice over, and both faults were visible on a
 * real phone:
 *
 *  1) POINTS ARE NOT MONEY. 1,000 points = 1 unit of currency, so writing
 *     "+₱500 Points" on the welcome gift advertised a five-hundred-peso gift
 *     for a 500-point (₱0.50) reward — a 1000x overstatement — while the same
 *     popup's headline rendered the identical number bare as "+500". One screen,
 *     two contradictory renderings of one quantity.
 *
 *  2) IT COULD NOT TERMINATE. The old amount regex refused to re-match a number
 *     already carrying ₱ or $ — and nothing else. The engine in waiz-locale.php
 *     can emit ₱ $ ៛ ฿ ₫ Rp ¥ ₹ € ₺, so for NINE of eleven currencies the pass
 *     re-matched its own output:
 *
 *         "Claim +500 Points" -> "+៛500" -> "+៛៛500" -> "+៛៛៛500" -> ...
 *
 *     Each write woke the MutationObserver, which ran the pass again, forever.
 *     That pegs the browser's main thread: rAF stops (which is why the welcome
 *     counter froze part-way at 364 and 455 instead of reaching its target),
 *     taps do nothing, and the app looks like it is stuck loading. A Philippine
 *     or US account never saw it; everyone else was locked out.
 *
 * So the pass no longer adds symbols. It REPAIRS text instead:
 *   - strips currency symbols sitting on a points / pts / Waiz Cash amount,
 *     including runaway repeats already baked into a live screen,
 *   - repairs legacy malformed grouping such as "₱485,₱000".
 *
 * Real money is formatted explicitly by the callers that know a value is money
 * (waizMoney / waizPesos in app.js, and the server). A blind DOM sweep cannot
 * tell 500 points from 500 pesos, which is exactly how this went wrong.
 *
 * LOOP SAFETY IS STRUCTURAL, not a matter of getting a regex right:
 *   - every rewrite only ever REMOVES characters, so it converges by construction;
 *   - the observer drains the records its own writes generated, so a write can
 *     never schedule another pass.
 */
(function () {
    'use strict';

    var ICON_SELECTOR = 'img[src*="/point.ico"],img[src$="point.ico"],img[src*="/point1.ico"],img[src$="point1.ico"],img[src*="/waizcash.ico"],img[src$="waizcash.ico"]';
    var SKIP = /^(SCRIPT|STYLE|TEXTAREA|INPUT|OPTION|CODE|PRE)$/;

    // Every currency symbol, from Unicode's own "Currency_Symbol" category, so a
    // currency added to waiz-locale.php later needs no edit here. The explicit
    // list is the fallback for engines without property escapes; it is written
    // out rather than guessed, because the first attempt missed ฿ (U+0E3F sits
    // in the Thai block, not in the ₠-₿ range everyone reaches for).
    var SYM;
    try {
        new RegExp('\\p{Sc}', 'u');
        SYM = '\\p{Sc}';
    } catch (_) {
        SYM = '\\u0024\\u00A2-\\u00A5\\u058F\\u060B\\u07FE\\u07FF\\u09F2\\u09F3\\u09FB' +
              '\\u0AF1\\u0BF9\\u0E3F\\u17DB\\u20A0-\\u20BF\\uA838\\uFDFC\\uFE69\\uFF04\\uFFE0\\uFFE1\\uFFE5\\uFFE6';
    }
    var SYM_CLASS = SYM === '\\p{Sc}' ? '\\p{Sc}' : '[' + SYM + ']';
    var FLAGS = SYM === '\\p{Sc}' ? 'u' : '';
    // "Rp" (rupiah) is a letter pair, not a symbol character, so it needs its own
    // alternative — and NO \b after it, because there is no word boundary between
    // the "p" and the "5" in "Rp500".
    var SYM_RUN = '(?:' + SYM_CLASS + '|Rp)+';

    // A number that is explicitly labelled as points / pts / Waiz Cash. The unit
    // word is what makes this safe: it can never match a real money amount.
    var POINTS_UNIT = '(\\s*(?:points?|pts?|puntos|waiz\\s*cash|waizcash|wc)\\b)';

    // "+៛៛500 Points" / "₱1,234 pts" -> the bare number plus its unit.
    // The whitespace before the symbol is CAPTURED, not consumed: swallowing it
    // turned "cash and €300 points" into "cash and300 points".
    var SYMBOL_ON_POINTS = new RegExp(
        '([+-]?)(\\s*)' + SYM_RUN + '\\s*(\\d[\\d,]*(?:\\.\\d+)?)' + POINTS_UNIT,
        'gi' + FLAGS
    );

    // Legacy damage: a symbol wedged inside a thousands group, e.g. "₱485,₱000".
    var SYMBOL_INSIDE_GROUP = new RegExp('([,.])' + SYM_RUN + '(?=\\d)', 'g' + FLAGS);
    // Two or more of the same symbol in a row, e.g. "₫₫₫1,200" -> "₫1,200".
    var REPEATED_SYMBOL = new RegExp('(' + SYM_CLASS + ')(?:\\s*\\1)+', 'g' + FLAGS);
    var REPEATED_RP = /(Rp)(?:\s*Rp)+/g;

    // Cheap pre-test so we never walk a subtree that has nothing to repair.
    var WORTH_WALKING = new RegExp(SYM_CLASS + '|Rp\\d', FLAGS);

    var observer = null;

    function repair(text) {
        return text
            .replace(SYMBOL_INSIDE_GROUP, '$1')
            .replace(REPEATED_SYMBOL, '$1')
            .replace(REPEATED_RP, '$1')
            .replace(SYMBOL_ON_POINTS, function (_, sign, space, amount, unit) {
                return sign + space + amount + unit;
            });
    }

    function sweep(root) {
        if (!root || !document.createTreeWalker) return;
        var scope = root.nodeType === 1 ? root : root.parentElement;
        if (!scope) return;
        // textContent on a large subtree is still far cheaper than building a
        // TreeWalker and touching every node.
        if (!WORTH_WALKING.test(scope.textContent || '')) return;

        var walker = document.createTreeWalker(scope, NodeFilter.SHOW_TEXT, {
            acceptNode: function (node) {
                var parent = node.parentElement;
                if (!parent || SKIP.test(parent.tagName)) return NodeFilter.FILTER_REJECT;
                return NodeFilter.FILTER_ACCEPT;
            }
        });
        var node;
        while ((node = walker.nextNode())) {
            var oldText = node.nodeValue;
            if (!WORTH_WALKING.test(oldText)) continue;
            var newText = repair(oldText);
            if (newText !== oldText) node.nodeValue = newText;
        }
    }

    /**
     * Run a sweep and swallow the mutation records it produced.
     *
     * This is the guarantee that replaces the old `busy` flag. `busy` only
     * blocked RE-ENTRANT calls; MutationObserver callbacks are asynchronous, so
     * a write always escaped it and came back as a fresh mutation on the next
     * microtask. Draining takeRecords() after the write means our own edits are
     * never delivered, so a pass can never schedule another one.
     */
    function sweepQuietly(root) {
        sweep(root);
        if (observer) observer.takeRecords();
    }

    function boot() {
        sweepQuietly(document.body);
        if (!window.MutationObserver) return;
        observer = new MutationObserver(function (mutations) {
            var seen = [];
            for (var i = 0; i < mutations.length; i++) {
                var m = mutations[i];
                var scope = m.type === 'characterData' ? m.target.parentElement : m.target;
                if (scope && seen.indexOf(scope) === -1) { seen.push(scope); sweep(scope); }
                for (var j = 0; j < (m.addedNodes ? m.addedNodes.length : 0); j++) {
                    var added = m.addedNodes[j];
                    if (added.nodeType === 1 && seen.indexOf(added) === -1) { seen.push(added); sweep(added); }
                }
            }
            observer.takeRecords(); // drop anything the sweeps above generated
        });
        observer.observe(document.body, { childList: true, subtree: true, characterData: true });
    }

    // Exposed so a caller that has just injected markup can repair it at once
    // instead of waiting for the observer's microtask.
    window.waizRepairRewardText = function (root) { sweepQuietly(root || document.body); };
    // Kept for the pages that still reference it by its old name.
    window.waizPesoFormat = window.waizRepairRewardText;
    // Silences the unused-variable warning while documenting that the icon
    // selector is intentionally no longer used: points next to a point icon are
    // already unambiguous, and stamping a currency symbol on them was the bug.
    void ICON_SELECTOR;

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
    else boot();
}());

/* Whole-phrase translation for static and dynamically rendered app UI. */
(() => {
  'use strict';
  function create(options = {}) {
    let exact = new Map(), patterns = [], cache = new Map();
    const sources = new WeakMap(), attributes = new WeakMap();
    const skip = 'script,style,textarea,code,noscript,template,[data-no-i18n]' + (options.skip ? ',' + options.skip : '');
    // A textarea's TEXT is what the player typed (never translated), but its placeholder / aria-label / title are
    // interface text: attributes use this narrower list (2026-11-12 — textarea hints stayed English in every app).
    const skipAttr = 'script,style,code,noscript,template,[data-no-i18n]' + (options.skip ? ',' + options.skip : '');
    // options.scope (2026-11-12): translate ONLY inside elements matching this selector — the "help language" layer
    // shows instructions in the player's country language while the rest of the interface stays in English.
    const scope = typeof options.scope === 'string' ? options.scope : '';
    const inScope = el => !scope || !!(el && el.closest && el.closest(scope));
    const attrs = ['placeholder', 'aria-label', 'title'];
    const escape = s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    // Server-written English dates ("Nov 9", "Nov 9 – Nov 15") re-read in the player's language (2026-11-12).
    const MONTHS = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const dateRe = /^(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) (\d{1,2})(?:\s*[–-]\s*(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) (\d{1,2}))?$/;
    let dateLocale = '';
    function localDate(key) {
      const m = dateRe.exec(key); if (!m) return undefined;
      try {
        const y = new Date().getFullYear(), f = new Intl.DateTimeFormat(dateLocale, {month: 'short', day: 'numeric'});
        const one = (mon, day) => f.format(new Date(y, MONTHS.indexOf(mon), Number(day)));
        return m[3] ? one(m[1], m[2]) + ' – ' + one(m[3], m[4]) : one(m[1], m[2]);
      } catch (e) { return undefined; }
    }
    function setDictionary(dict = {}, locale = {}) {
      exact = new Map(); cache = new Map();
      dateLocale = locale.code && !/^en\b/i.test(locale.code) ? locale.code : '';
      const upper = locale.code || undefined;
      for (const [en, value] of Object.entries(dict.x || {})) {
        if (typeof value !== 'string' || !value) continue;
        exact.set(en, value);
      }
      // An all-caps label ("YOUR ENERGY") reuses its sentence-case entry unless
      // the dictionary spells the capitals out itself.
      for (const [en, value] of [...exact]) {
        if (/[a-z]/.test(en) && !exact.has(en.toUpperCase())) exact.set(en.toUpperCase(), value.toLocaleUpperCase(upper));
      }
      patterns = (dict.p || []).map(([en, value]) => ({
        // The longest literal piece: a cheap includes() before the regex.
        anchor: en.split(/\{[ns]\}/).reduce((a, b) => (b.trim().length > a.length ? b.trim() : a), ''),
        kinds: [...en.matchAll(/\{([ns])\}/g)].map(m => m[1]),
        re: new RegExp('^' + escape(en).replace(/\\\{n\\\}/g, '([+−-]?[\\d][\\d.,]*)').replace(/\\\{s\\\}/g, '(.+?)') + '$'), value
      }));
      if (locale.code) document.documentElement.lang = locale.code;
      if (locale.rtl !== undefined) document.documentElement.dir = locale.rtl ? 'rtl' : 'ltr';
      if (document.body) apply(document.body);
    }
    function tx(text) {
      if (typeof text !== 'string' || text.length > 1000) return text;
      const key = text.replace(/\s+/g, ' ').trim();
      if (!key) return text;
      let out = cache.get(key);
      if (out === undefined) {
        out = exact.get(key);
        if (out === undefined) {
          for (const p of patterns) {
            if (p.anchor && !key.includes(p.anchor)) continue;
            const match = p.re.exec(key);
            if (!match) continue;
            let slot = 0;
            // Numbers and money stay as written; a {s} slot that is itself a
            // known phrase (a Tour stop, a badge name) is translated with it.
            const cap = (i) => { const v = match[i]; if (v === undefined) return ''; return p.kinds[i - 1] === 's' && exact.has(v) ? exact.get(v) : v; };
            out = p.value.replace(/\{(\d+)\}/g, (_, n) => cap(Number(n))).replace(/\{[ns]\}/g, () => cap(++slot));
            break;
          }
        }
        if (out === undefined && dateLocale) out = localDate(key);
        if (out === undefined) {
          const decorated = /^([＋✓←→♫♪]\s+)(.+)$/.exec(key);
          out = decorated ? decorated[1] + tx(decorated[2]) : key;
        }
        if (cache.size < 6000) cache.set(key, out);
      }
      return text.match(/^\s*/)[0] + out + text.match(/\s*$/)[0];
    }
    function fixText(node) {
      const el = node.parentElement;
      if (!el || el.closest(skip) || !inScope(el)) return;
      const value = node.nodeValue;
      if (!value || !value.trim()) return;
      let record = sources.get(node);
      if (!record || value !== record.output) record = {source: value, output: value};
      const next = tx(record.source);
      record.output = next; sources.set(node, record);
      if (next !== value) node.nodeValue = next;
    }
    function fixAttrs(el) {
      if (!el.getAttribute || el.closest(skipAttr) || !inScope(el)) return;
      const records = attributes.get(el) || {};
      for (const attr of attrs) {
        const value = el.getAttribute(attr);
        if (value === null) { delete records[attr]; continue; }
        let record = records[attr];
        if (!record || value !== record.output) record = {source: value, output: value};
        const next = tx(record.source); record.output = next; records[attr] = record;
        if (next !== value) el.setAttribute(attr, next);
      }
      attributes.set(el, records);
    }
    function apply(root) {
      if (!root) return root;
      if (root.nodeType === 3) { fixText(root); return root; }
      if (root.nodeType !== 1 && root.nodeType !== 11) return root;
      if (root.nodeType === 1) { if (root.closest(skipAttr)) return root; fixAttrs(root); if (root.closest(skip)) return root; }
      root.querySelectorAll('[placeholder],[aria-label],[title]').forEach(fixAttrs);
      const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
      for (let node = walker.nextNode(); node; node = walker.nextNode()) fixText(node);
      return root;
    }
    let queue = new Set(), scheduled = false;
    function enqueue(node) {
      queue.add(node);
      if (scheduled) return;
      scheduled = true;
      requestAnimationFrame(() => {
        scheduled = false;
        const batch = queue; queue = new Set();
        for (const root of batch) if (root.isConnected) apply(root);
      });
    }
    function start() {
      apply(document.body);
      new MutationObserver(records => {
        for (const r of records) {
          if (r.type === 'characterData') enqueue(r.target);
          else if (r.type === 'attributes') fixAttrs(r.target);
          else for (const node of r.addedNodes) enqueue(node);
        }
      }).observe(document.body, {childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: attrs});
    }
    setDictionary(options.dictionary, options.locale);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
    else start();
    return Object.freeze({tx, apply, setDictionary});
  }
  window.WaizI18n = Object.freeze({create});
})();

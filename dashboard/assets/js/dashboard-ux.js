/* ==========================================================================
   Waiz Dashboard — UX kernel (window.WaizUX)
   --------------------------------------------------------------------------
   One place for every "the dashboard is doing something" moment, so approving
   a payout feels like an application instead of a form post:

     WaizUX.run({...})      run an action with confirm → busy → result → refresh
     WaizUX.confirm({...})  themed async confirmation (replaces window.confirm)
     WaizUX.prompt({...})   themed async prompt        (replaces window.prompt)
     WaizUX.alert({...})    themed async alert         (replaces window.alert)
     WaizUX.toast({...})    live toast with loading → success/error transition
     WaizUX.refresh()       re-render the page in place — never a browser reload
     WaizUX.busyScope(el)   lock one card/row while its action is in flight
     WaizUX.saveState(...)  inline Saving… / Saved ✓ pill for forms

   Loaded once by the shell, before every page module, and safe to re-evaluate.
   ========================================================================== */
(() => {
  'use strict';
  if (window.WaizUX) return;

  const REDUCED = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;
  /* One auto-dismiss contract for every transient notice surface in the
     dashboard — toasts, the save pill and the inline .form-message lines that
     ~40 page modules paint and none of them clear. A modal decision is not a
     notice and never gets a timer. NOTICE_CEILING is the last resort for an
     action that never reports back, so a forgotten spinner cannot own the
     screen until the admin reloads. */
  const NOTICE_MS = 10000;
  const NOTICE_CEILING = 120000;
  const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
  const escapeHtml = (value) => { const node = document.createElement('div'); node.textContent = String(value ?? ''); return node.innerHTML; };
  const isAttached = (node) => node instanceof HTMLElement && document.body.contains(node);

  /* ---------------------------------------------------------------- icons */
  const ICONS = {
    check: '<polyline points="4 12.5 9.2 17.5 20 6.5"/>',
    cross: '<path d="M6 6l12 12M18 6L6 18"/>',
    alert: '<path d="M12 3.6 22 20H2z"/><path d="M12 10v4.2M12 17.2h.01"/>',
    question: '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.2a2.5 2.5 0 1 1 3.3 2.4c-1 .4-1 1.1-1 1.9M12 17h.01"/>',
    trash: '<path d="M4 7h16M9.5 7V4.8h5V7M6.5 7l1 13h9l1-13"/><path d="M10.5 11v5.5M13.5 11v5.5"/>',
    cash: '<rect x="2.5" y="6" width="19" height="12" rx="2.5"/><circle cx="12" cy="12" r="2.6"/><path d="M6 12h.01M18 12h.01"/>',
    shield: '<path d="M12 2.6 20 5.6v5.9c0 4.8-3.3 8.3-8 10.5-4.7-2.2-8-5.7-8-10.5V5.6Z"/><path d="m8.8 11.8 2.2 2.2 4.2-4.6"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.8h.01"/>',
    send: '<path d="M21.5 2.5 11 13"/><path d="M21.5 2.5 15 21.5l-4-8.5-8.5-4Z"/>',
    save: '<path d="M4.5 4.5h11l4 4v11h-15z"/><path d="M8 4.5v5h7v-5M8 19.5v-6h8v6"/>',
    bolt: '<path d="M13.5 2.5 4 14h6.5L10 21.5 20 10h-6.5z"/>',
    megaphone: '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15 8.5a4 4 0 0 1 0 7M18 6a7.5 7.5 0 0 1 0 12"/>',
    coins: '<ellipse cx="12" cy="6" rx="7.5" ry="3"/><path d="M4.5 6v5c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3V6"/><path d="M4.5 11v5c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3v-5"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.3l3.4 2"/>',
  };
  const glyph = (name, extraClass = '') =>
    `<span class="ux-glyph ${extraClass}"><svg viewBox="0 0 24 24" aria-hidden="true">${ICONS[name] || ICONS.info}</svg></span>`;
  const spinnerGlyph = () => '<span class="ux-glyph pulse"><span class="ux-spin"></span></span>';

  /* ============================================================ progress */
  /* A single top bar shared by route changes and in-flight actions. It is
     ref-counted so two overlapping actions cannot switch each other off.   */
  const progress = (() => {
    let bar = null, fill = null, pending = 0, value = 0, creep = null, hideTimer = null;
    function mount() {
      if (bar) return;
      bar = document.createElement('div');
      bar.className = 'ux-progress';
      bar.innerHTML = '<i></i>';
      document.body.appendChild(bar);
      fill = bar.querySelector('i');
    }
    function paint(next) { value = Math.min(100, next); if (fill) fill.style.width = value + '%'; }
    function start() {
      mount();
      pending += 1;
      if (pending > 1) return;
      clearTimeout(hideTimer);
      bar.classList.add('on');
      paint(0);
      requestAnimationFrame(() => paint(14));
      clearInterval(creep);
      creep = setInterval(() => { if (value < 88) paint(value + Math.max(0.6, (90 - value) / 14)); }, 260);
    }
    function stop() {
      pending = Math.max(0, pending - 1);
      if (pending > 0) return;
      clearInterval(creep);
      paint(100);
      hideTimer = setTimeout(() => { bar?.classList.remove('on'); setTimeout(() => paint(0), 320); }, 260);
    }
    return { start, done: stop, fail: stop };
  })();

  /* ============================================================== toasts */
  const toasts = (() => {
    let host = null;
    function mount() {
      if (host && document.body.contains(host)) return host;
      host = document.createElement('div');
      host.className = 'ux-toasts';
      host.setAttribute('role', 'status');
      host.setAttribute('aria-live', 'polite');
      document.body.appendChild(host);
      return host;
    }
    function close(node) {
      if (!node || node.classList.contains('leaving')) return;
      node.classList.add('leaving');
      clearTimeout(node.__uxTimer);
      clearTimeout(node.__uxHard);
      /* Tracked, because a result can still land during the 300ms exit: with no
         handle to cancel it, this timer went on to yank out the freshly painted
         success toast that revive() had just put back. */
      clearTimeout(node.__uxExit);
      node.__uxExit = setTimeout(() => node.remove(), REDUCED ? 0 : 300);
    }
    function paint(node, options) {
      const type = options.type || 'info';
      const icon = type === 'loading' ? spinnerGlyph()
        : type === 'success' ? glyph('check')
        : type === 'error' ? glyph('cross')
        : type === 'warn' ? glyph('alert')
        : glyph('info');
      node.className = `ux-toast t-${type}` + (node.classList.contains('leaving') ? ' leaving' : '');
      node.innerHTML = `${icon}<div><b>${escapeHtml(options.title || '')}</b>${options.message ? `<small>${escapeHtml(options.message)}</small>` : ''}${options.action ? `<button type="button" class="ux-undo">${escapeHtml(options.action.label)}</button>` : ''}</div><button type="button" class="ux-toast-x" aria-label="Dismiss">×</button><span class="ux-toast-life"></span>`;
      node.querySelector('.ux-toast-x').onclick = () => close(node);
      if (options.action) node.querySelector('.ux-undo').onclick = () => { close(node); options.action.run(); };
      const life = node.querySelector('.ux-toast-life');
      clearTimeout(node.__uxTimer);
      clearTimeout(node.__uxHard);
      life.classList.remove('run');
      if (type === 'loading') {
        /* A toast that is still waiting must not be on the ten-second clock.
           It used to be, so any action slower than that had its node removed
           mid-flight and settle() then painted into a detached element — the
           ×10 points migration and Telegram broadcasts finished with neither a
           success nor an error ever reaching the screen. .t-loading hides the
           countdown bar in CSS, because there is nothing to count down.
           Only the far ceiling applies, and it reports the stall out loud. */
        node.__uxHard = setTimeout(() => paint(node, { ...options, type: 'error', duration: NOTICE_MS, title: 'This is taking too long', message: 'The dashboard stopped waiting for a reply. Refresh the page to see whether the action went through.' }), NOTICE_CEILING);
      } else {
        /* Settled: ten seconds of its own, counted from this paint, so a result
           that arrives late is still read in full. */
        const duration = Math.min(NOTICE_MS, Math.max(1, Number(options.duration ?? NOTICE_MS) || NOTICE_MS));
        life.style.animationDuration = duration + 'ms';
        void life.offsetWidth;
        life.classList.add('run');
        node.__uxTimer = setTimeout(() => close(node), duration);
      }
    }
    function show(options = {}) {
      const node = document.createElement('div');
      paint(node, options);
      mount().appendChild(node);
      /* A result must never be lost because a ceiling fired first: cancel the
         pending removal, drop `leaving` before paint() reads it back, and
         re-mount if the node has already gone. paint() then re-arms the timer,
         so the final state always gets its own full lifetime. */
      const revive = () => {
        clearTimeout(node.__uxExit);
        node.classList.remove('leaving');
        if (!isAttached(node)) mount().appendChild(node);
      };
      return {
        node,
        update: (next) => { revive(); paint(node, { ...options, ...next }); },
        settle: (type, title, message, extra = {}) => { revive(); paint(node, { ...options, ...extra, type, title, message }); },
        close: () => close(node),
      };
    }
    return { show, close };
  })();

  /* ============================================================= dialogs */
  let openDialogs = 0;
  function lockScroll(lock) {
    openDialogs = Math.max(0, openDialogs + (lock ? 1 : -1));
    document.body.classList.toggle('modal-open', openDialogs > 0);
  }

  function dialog(options = {}) {
    const {
      kind = 'confirm', tone = 'primary', icon = null,
      kicker = kind === 'alert' ? 'NOTICE' : 'CONFIRM ACTION',
      title = 'Are you sure?', message = '', facts = [], note = '',
      field = null, typeToConfirm = null,
      confirmText = kind === 'alert' ? 'Got it' : 'Confirm',
      cancelText = 'Cancel',
    } = options;

    return new Promise((resolve) => {
      const host = document.createElement('div');
      host.className = 'ux-dialog-host';
      const iconName = icon || (tone === 'danger' ? 'alert' : kind === 'alert' ? 'info' : 'question');
      const factRows = facts.filter(Boolean)
        .map(([label, value]) => `<div><small>${escapeHtml(label)}</small><b>${escapeHtml(value)}</b></div>`).join('');

      let fieldHtml = '';
      if (field) {
        const common = `name="uxfield" ${field.required ? 'required' : ''} ${field.maxlength ? `maxlength="${Number(field.maxlength)}"` : ''} placeholder="${escapeHtml(field.placeholder || '')}"`;
        const control = field.type === 'select'
          ? `<select ${common}>${(field.options || []).map(([v, l]) => `<option value="${escapeHtml(v)}"${String(v) === String(field.value ?? '') ? ' selected' : ''}>${escapeHtml(l)}</option>`).join('')}</select>`
          : field.type === 'textarea'
            ? `<textarea ${common} rows="4">${escapeHtml(field.value || '')}</textarea>`
            : `<input type="${escapeHtml(field.type || 'text')}" ${common} value="${escapeHtml(field.value || '')}">`;
        fieldHtml = `<label class="ux-field">${escapeHtml(field.label || 'Details')}${control}${field.hint ? `<em>${escapeHtml(field.hint)}</em>` : ''}</label>`;
      }
      if (typeToConfirm) {
        fieldHtml += `<label class="ux-field ux-typegate"><span>Type <code>${escapeHtml(typeToConfirm)}</code> to continue</span><input type="text" name="uxtype" autocomplete="off" spellcheck="false" placeholder="${escapeHtml(typeToConfirm)}"><em>This protects against an accidental click.</em></label>`;
      }

      host.innerHTML = `<div class="ux-veil-bg" data-ux-cancel></div>
        <section class="ux-dialog tone-${escapeHtml(tone)}" role="alertdialog" aria-modal="true" aria-labelledby="uxDialogTitle" tabindex="-1">
          <header>${glyph(iconName)}<div><span class="ux-kicker">${escapeHtml(kicker)}</span><h3 id="uxDialogTitle">${escapeHtml(title)}</h3>${message ? `<p>${escapeHtml(message)}</p>` : ''}</div></header>
          ${factRows ? `<div class="ux-facts">${factRows}</div>` : ''}
          ${fieldHtml}
          ${note ? `<p class="ux-note">${escapeHtml(note)}</p>` : ''}
          <footer>${kind === 'alert' ? '' : `<button type="button" class="ux-btn off" data-ux-cancel>${escapeHtml(cancelText)}</button>`}<button type="button" class="ux-btn go" data-ux-go>${escapeHtml(confirmText)}</button></footer>
        </section>`;

      document.body.appendChild(host);
      lockScroll(true);
      const box = host.querySelector('.ux-dialog');
      const input = box.querySelector('[name="uxfield"]');
      const typeInput = box.querySelector('[name="uxtype"]');
      const goButton = box.querySelector('[data-ux-go]');
      const returnFocus = document.activeElement;

      if (typeToConfirm) goButton.disabled = true;
      const checkType = () => { goButton.disabled = typeInput.value.trim() !== typeToConfirm; };
      typeInput?.addEventListener('input', checkType);

      setTimeout(() => (input || typeInput || goButton).focus(), REDUCED ? 0 : 90);

      let settled = false;
      function finish(result) {
        if (settled) return;
        settled = true;
        document.removeEventListener('keydown', onKey, true);
        host.classList.add('closing');
        setTimeout(() => { host.remove(); lockScroll(false); if (isAttached(returnFocus)) returnFocus.focus(); }, REDUCED ? 0 : 170);
        resolve(result);
      }
      function accept() {
        if (goButton.disabled) { box.classList.remove('shake'); void box.offsetWidth; box.classList.add('shake'); return; }
        if (field?.required && !String(input?.value || '').trim()) {
          input.focus();
          box.classList.remove('shake'); void box.offsetWidth; box.classList.add('shake');
          return;
        }
        finish(kind === 'alert' ? true : { value: input ? input.value : '', confirmed: true });
      }
      function onKey(event) {
        if (!document.body.contains(host)) return;
        if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); finish(kind === 'alert' ? true : null); return; }
        if (event.key === 'Enter' && !event.shiftKey) {
          const inTextarea = document.activeElement?.tagName === 'TEXTAREA';
          if (inTextarea && !(event.ctrlKey || event.metaKey)) return;
          event.preventDefault(); accept(); return;
        }
        if (event.key !== 'Tab') return;
        const focusable = [...box.querySelectorAll('button:not([disabled]),input,select,textarea')].filter((el) => el.offsetParent !== null);
        if (!focusable.length) return;
        const first = focusable[0], last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
      }

      host.querySelectorAll('[data-ux-cancel]').forEach((el) => el.addEventListener('click', () => finish(kind === 'alert' ? true : null)));
      goButton.addEventListener('click', accept);
      document.addEventListener('keydown', onKey, true);
    });
  }

  const confirmDialog = (options) => dialog({ ...options, kind: 'confirm' });
  const promptDialog = async (options = {}) => {
    const answer = await dialog({
      kind: 'prompt',
      kicker: options.kicker || 'ADD A NOTE',
      confirmText: options.confirmText || 'Save',
      ...options,
      field: { type: 'textarea', label: options.label || 'Message', required: options.required !== false, maxlength: options.maxlength || 500, placeholder: options.placeholder || '', value: options.value || '', hint: options.hint || '', ...(options.field || {}) },
    });
    return answer === null ? null : String(answer.value ?? '');
  };
  const alertDialog = (options) => dialog(typeof options === 'string' ? { kind: 'alert', title: options } : { ...options, kind: 'alert' });

  /* ========================================================= busy states */
  const WORKING_KEY = '__uxOriginalHtml';

  function busyButton(button, label) {
    if (!(button instanceof HTMLElement)) return () => {};
    if (button[WORKING_KEY] !== undefined) return () => {};
    const rect = button.getBoundingClientRect();
    button[WORKING_KEY] = button.innerHTML;
    button.__uxMinWidth = button.style.minWidth;
    if (rect.width) button.style.minWidth = Math.ceil(rect.width) + 'px';
    button.classList.add('ux-working');
    button.setAttribute('aria-busy', 'true');
    button.innerHTML = `<span class="ux-working-label"><span class="ux-spin sm"></span>${escapeHtml(label)}…</span>`;
    return function restore() {
      if (button[WORKING_KEY] === undefined) return;
      button.classList.remove('ux-working', 'ux-done');
      button.removeAttribute('aria-busy');
      button.innerHTML = button[WORKING_KEY];
      button.style.minWidth = button.__uxMinWidth || '';
      delete button[WORKING_KEY];
    };
  }

  function buttonDone(button, label, restore) {
    if (!isAttached(button)) return;
    button.classList.remove('ux-working');
    button.classList.add('ux-done');
    button.innerHTML = `<span class="ux-done-label"><svg viewBox="0 0 24 24" aria-hidden="true">${ICONS.check}</svg>${escapeHtml(label)}</span>`;
    /* If the page disabled the button while finishing up (a one-shot migration
       that has now locked itself, say), leave its final label alone. */
    setTimeout(() => { if (!button.disabled) restore?.(); }, 1500);
  }

  /* Locks a card (veil + spinner) or a table row (dimmed cells + chip) so the
     admin can see exactly which record is being processed.                  */
  function busyScope(element, label = 'Working', subtitle = '') {
    if (!(element instanceof HTMLElement)) return () => {};
    if (element.__uxLocked) return () => {};
    element.__uxLocked = true;
    element.classList.add('ux-scope-busy');
    element.setAttribute('aria-busy', 'true');
    let veil = null;
    if (element.tagName === 'TR') {
      const cell = element.querySelector('.row-actions') || element.lastElementChild;
      if (cell) {
        veil = document.createElement('span');
        veil.className = 'ux-row-chip';
        veil.innerHTML = `<span class="ux-spin"></span>${escapeHtml(label)}…`;
        /* Park the real buttons in a fragment rather than serialising them —
           restoring innerHTML would hand back listener-less clones, leaving a
           dead row behind whenever the action fails. */
        const parked = document.createDocumentFragment();
        while (cell.firstChild) parked.appendChild(cell.firstChild);
        element.__uxParked = parked;
        element.__uxCellOpacity = cell.style.opacity;
        cell.appendChild(veil);
        cell.style.opacity = '1';
        element.__uxCell = cell;
      }
    } else {
      const position = getComputedStyle(element).position;
      if (position === 'static') { element.__uxPosition = element.style.position; element.style.position = 'relative'; }
      veil = document.createElement('div');
      veil.className = 'ux-scope-veil';
      veil.innerHTML = `<span class="ux-spin"></span><b>${escapeHtml(label)}…</b>${subtitle ? `<small>${escapeHtml(subtitle)}</small>` : ''}`;
      element.appendChild(veil);
    }
    return function release(result) {
      if (!element.__uxLocked) return;
      delete element.__uxLocked;
      element.classList.remove('ux-scope-busy');
      element.removeAttribute('aria-busy');
      if (element.__uxCell) {
        veil?.remove();
        if (element.__uxParked) element.__uxCell.appendChild(element.__uxParked);
        element.__uxCell.style.opacity = element.__uxCellOpacity || '';
        delete element.__uxCell; delete element.__uxParked; delete element.__uxCellOpacity;
      } else veil?.remove();
      if (element.__uxPosition !== undefined) { element.style.position = element.__uxPosition; delete element.__uxPosition; }
      if (result === 'ok') flash(element, 'ok');
      if (result === 'bad') flash(element, 'bad');
    };
  }

  function flash(element, kind = 'ok') {
    if (!isAttached(element) || REDUCED) return;
    const className = kind === 'ok' ? 'ux-flash-ok' : 'ux-flash-bad';
    element.classList.remove('ux-flash-ok', 'ux-flash-bad');
    void element.offsetWidth;
    element.classList.add(className);
    setTimeout(() => element.classList.remove(className), 1400);
  }

  /* Slides a resolved record out of a queue instead of blinking the page. */
  function exitElement(element) {
    return new Promise((resolve) => {
      if (!isAttached(element)) return resolve();
      if (REDUCED) { element.remove(); return resolve(); }
      element.style.maxHeight = element.scrollHeight + 'px';
      element.classList.add('ux-exit');
      setTimeout(() => { element.remove(); resolve(); }, 520);
    });
  }

  /* ======================================================== save-state pill */
  function saveState(target, state, text) {
    const anchor = typeof target === 'string' ? document.getElementById(target) : target;
    if (!(anchor instanceof HTMLElement)) return;
    let pill = anchor.matches?.('.ux-save') ? anchor : anchor.querySelector(':scope > .ux-save');
    if (!pill) {
      pill = document.createElement('span');
      pill.className = 'ux-save';
      anchor.appendChild(pill);
    }
    const label = text || (state === 'saving' ? 'Saving…' : state === 'saved' ? 'Saved' : state === 'failed' ? 'Not saved' : '');
    if (!state) { pill.classList.remove('show'); return; }
    pill.className = `ux-save show ${state}`;
    pill.innerHTML = state === 'saving'
      ? `<span class="ux-spin sm"></span>${escapeHtml(label)}`
      : `<svg viewBox="0 0 24 24" aria-hidden="true">${state === 'saved' ? ICONS.check : ICONS.cross}</svg>${escapeHtml(label)}`;
    clearTimeout(pill.__uxHide);
    /* 'Not saved' used to be written once and left there for the life of the
       page — it carries no dismiss control, and morph() keeps the node across
       soft refreshes, so a hard reload was the only way out. Terminal states
       are notices; only the in-flight spinner may sit until the action ends. */
    if (state !== 'saving') pill.__uxHide = setTimeout(() => pill.classList.remove('show'), state === 'saved' ? 2600 : NOTICE_MS);
  }

  /* =============================================== idempotent event binding */
  /* Page modules re-run after a refresh and re-bind their handlers. Because
     morphing keeps the original nodes alive, a plain addEventListener would
     stack a second (then third) copy on every surviving button. Dedupe by
     target + event + handler source, so re-running a module is a no-op for
     anything it already bound and only genuinely new nodes get wired up. */
  (() => {
    const bound = new WeakMap();
    const addNative = EventTarget.prototype.addEventListener;
    const removeNative = EventTarget.prototype.removeEventListener;
    /* Elements only. document/window carry delegated handlers whose source is
       often identical across instances but whose closures are not — every
       dialog binds its own keydown handler to document — so deduping there
       would silently drop the live one. Those call sites guard themselves. */
    const tracked = (target) => target instanceof Element;
    const sign = (type, handler, options) =>
      type + "|" + (options === true || (options && options.capture === true)) + "|" + handler.toString();

    EventTarget.prototype.addEventListener = function (type, handler, options) {
      if (typeof handler === "function" && tracked(this)) {
        const signature = sign(type, handler, options);
        let seen = bound.get(this);
        if (!seen) { seen = new Set(); bound.set(this, seen); }
        if (seen.has(signature)) return;
        seen.add(signature);
      }
      return addNative.call(this, type, handler, options);
    };
    /* Mirror removals, or an element that legitimately unbinds and rebinds the
       same handler would be refused the second time. */
    EventTarget.prototype.removeEventListener = function (type, handler, options) {
      if (typeof handler === "function" && tracked(this)) bound.get(this)?.delete(sign(type, handler, options));
      return removeNative.call(this, type, handler, options);
    };
  })();

  /* ============================================================== morphing */
  /* Live updates instead of re-renders. Replacing innerHTML makes a table
     blink out and come back; this walks the new markup against what is on
     screen and touches only what actually differs, so rows keep their
     identity, scroll stays put, the admin's typing is never interrupted, and
     changed values light up briefly instead of the whole list flashing. */

  const KEY_ATTRS = ['data-key', 'data-uuid', 'data-id', 'id'];
  const keyOf = (node) => {
    if (node.nodeType !== 1) return null;
    for (const attr of KEY_ATTRS) { const value = node.getAttribute(attr); if (value) return `${attr}=${value}`; }
    return null;
  };
  const compatible = (a, b) => a.nodeType === b.nodeType && a.nodeName === b.nodeName;
  const leaving = (node) => node.nodeType === 1 && node.hasAttribute('data-ux-exiting');
  /* Never morph a record that is mid-action, an open dialog, or a live canvas. */
  const frozen = (node) => node.nodeType === 1 && (node.__uxLocked || node.hasAttribute('data-ux-preserve') || node.nodeName === 'CANVAS' || node.classList.contains('ux-scope-busy'));

  function liveFlash(element) {
    if (!(element instanceof HTMLElement) || REDUCED) return;
    element.classList.remove('ux-live');
    void element.offsetWidth;
    element.classList.add('ux-live');
    setTimeout(() => element.classList.remove('ux-live'), 1200);
  }

  function syncAttributes(from, to) {
    for (const { name, value } of [...to.attributes]) {
      if (name === 'data-ux-exiting') continue;
      if (from.getAttribute(name) !== value) from.setAttribute(name, value);
    }
    for (const { name } of [...from.attributes]) {
      if (name === 'data-ux-exiting' || to.hasAttribute(name)) continue;
      from.removeAttribute(name);
    }
  }

  /* Server values overwrite the field only when the admin is not in it and has
     no unsaved edits in that form — a refresh must never eat someone's typing. */
  function syncField(from, to) {
    if (from === document.activeElement) return;
    const form = from.closest('form');
    if (form && isDirty(form)) return;
    if (from.type === 'checkbox' || from.type === 'radio') {
      const next = to.hasAttribute('checked');
      if (from.checked !== next) { from.checked = next; liveFlash(from.parentElement); }
      return;
    }
    if (from.nodeName === 'SELECT') {
      if (from.value !== to.value) from.value = to.value;
      return;
    }
    const next = to.nodeName === 'TEXTAREA' ? to.textContent : to.getAttribute('value');
    if (next !== null && from.value !== next) from.value = next;
  }

  /* Only a whole record leaving a list is worth animating. Incidental nodes —
     a button swapped for a "Resolved" label once a request is approved — must
     go at once, or the old and new both sit on screen while it fades. */
  const isRecord = (node) => node.nodeType === 1
    && (node.hasAttribute('data-key') || node.hasAttribute('data-uuid') || ['TR', 'LI', 'ARTICLE'].includes(node.nodeName));

  function removeNode(node) {
    if (!isRecord(node) || REDUCED) { node.remove(); return; }
    node.setAttribute('data-ux-exiting', '1');
    node.style.pointerEvents = 'none';
    exitElement(node);
  }

  function morph(from, to) {
    if (!compatible(from, to)) { from.replaceWith(to.cloneNode(true)); return; }
    if (from.nodeType === 3 || from.nodeType === 8) {
      if (from.data !== to.data) { from.data = to.data; liveFlash(from.parentElement); }
      return;
    }
    if (from.nodeType !== 1 || frozen(from)) return;
    syncAttributes(from, to);
    if (from.nodeName === 'INPUT' || from.nodeName === 'TEXTAREA' || from.nodeName === 'SELECT') { syncField(from, to); return; }
    morphChildren(from, to);
  }

  function morphChildren(from, to) {
    const keyed = new Map();
    for (let node = from.firstChild; node; node = node.nextSibling) {
      if (leaving(node)) continue;
      const key = keyOf(node);
      if (key) keyed.set(key, node);
    }

    let cursor = from.firstChild;
    const skipLeaving = () => { while (cursor && leaving(cursor)) cursor = cursor.nextSibling; };
    skipLeaving();

    for (let toChild = to.firstChild; toChild; toChild = toChild.nextSibling) {
      const key = keyOf(toChild);
      let match = null;

      if (key) {
        match = keyed.get(key) || null;
        if (match) keyed.delete(key);
      } else {
        for (let probe = cursor; probe; probe = probe.nextSibling) {
          if (leaving(probe) || keyOf(probe)) continue;
          if (compatible(probe, toChild)) { match = probe; break; }
        }
      }

      if (match) {
        if (match !== cursor) from.insertBefore(match, cursor);
        else { cursor = cursor.nextSibling; skipLeaving(); }
        morph(match, toChild);
      } else {
        const fresh = toChild.cloneNode(true);
        from.insertBefore(fresh, cursor);
        if (fresh.nodeType === 1 && !REDUCED) fresh.classList.add('ux-enter');
      }
    }

    while (cursor) {
      const next = cursor.nextSibling;
      if (!leaving(cursor)) removeNode(cursor);
      cursor = next;
    }
    keyed.forEach((node) => { if (node.isConnected && !leaving(node)) removeNode(node); });
  }

  /* Public: bring `target` in line with `markup` (an element or an HTML string)
     without tearing the DOM down. */
  function patch(target, markup) {
    const element = typeof target === 'string' ? document.getElementById(target) : target;
    if (!(element instanceof HTMLElement)) return;
    let incoming = markup;
    if (typeof markup === 'string') {
      incoming = document.createElement(element.nodeName === 'TBODY' ? 'tbody' : 'div');
      if (element.nodeName === 'TBODY') {
        const table = document.createElement('table');
        table.innerHTML = `<tbody>${markup}</tbody>`;
        incoming = table.querySelector('tbody');
      } else incoming.innerHTML = markup;
    }
    morphChildren(element, incoming);
  }

  /* ========================================================= edit guarding */
  /* Management pages are card grids that open one modal per section, so an
     admin can have real edits sitting in a modal. These track what changed,
     mark it, and refuse to throw the work away silently. */
  const BASELINE = new WeakMap();

  function signature(form) {
    return [...form.elements]
      .filter((el) => (el.name || el.id) && el.type !== 'submit' && el.type !== 'button')
      .map((el) => (el.type === 'checkbox' || el.type === 'radio' ? `${el.name}#${el.value}:${el.checked}` : `${el.name || el.id}:${el.value}`))
      .join('|');
  }

  function markClean(form) {
    if (!(form instanceof HTMLFormElement)) return;
    BASELINE.set(form, signature(form));
    paintDirty(form, false);
  }

  function isDirty(form) {
    if (!(form instanceof HTMLFormElement)) return false;
    const base = BASELINE.get(form);
    return base !== undefined && base !== signature(form);
  }

  function paintDirty(form, dirty) {
    form.dataset.uxDirty = dirty ? '1' : '';
    const heading = form.closest('.dash-modal, .modal-dialog, .panel, section')?.querySelector('h3, h4');
    if (!heading) return;
    const existing = heading.querySelector('.ux-dirty-dot');
    if (dirty && !existing) {
      const dot = document.createElement('i');
      dot.className = 'ux-dirty-dot';
      dot.title = 'Unsaved changes';
      heading.appendChild(dot);
    } else if (!dirty) existing?.remove();
  }

  /* Baseline on focus (before the value changes), compare on input. */
  document.addEventListener('focusin', (event) => {
    const form = event.target.closest?.('form');
    if (form && !BASELINE.has(form)) BASELINE.set(form, signature(form));
  }, true);
  const recheck = (event) => {
    const form = event.target.closest?.('form');
    if (form && BASELINE.has(form)) paintDirty(form, isDirty(form));
  };
  document.addEventListener('input', recheck, true);
  document.addEventListener('change', recheck, true);

  /* Only forms the admin can actually see count. The legacy console keeps every
     section in the DOM behind display:none, and a hidden panel must never
     block a logout or a route change. */
  function dirtyForms(scope) {
    const root = scope instanceof HTMLElement ? scope : document;
    return [...root.querySelectorAll('form')].filter((form) => isDirty(form) && form.offsetParent !== null);
  }

  /* Returns true when it is safe to proceed (nothing dirty, or discarded). */
  async function confirmDiscard(scope) {
    const forms = dirtyForms(scope);
    if (!forms.length) return true;
    const answer = await dialog({
      kind: 'confirm', tone: 'warn', icon: 'alert', kicker: 'UNSAVED CHANGES',
      title: 'Discard your changes?',
      message: 'You have edits here that were never saved. Leaving now throws them away.',
      confirmText: 'Discard changes',
      cancelText: 'Keep editing',
    });
    if (answer === null) return false;
    forms.forEach(markClean);
    return true;
  }

  /* Hard navigations (a legacy link, closing the tab) get the browser prompt —
     the only guard available once the page is actually unloading. */
  window.addEventListener('beforeunload', (event) => {
    if (!dirtyForms(document).length) return;
    event.preventDefault();
    event.returnValue = '';
  });

  /* ============================================================== refresh */
  /* The reason this file exists: never call location.reload() again. The
     shell re-fetches the current route and swaps the <main> content in
     place, keeping scroll, sidebar state and the admin's place in the app. */
  let refreshing = null;
  function refresh(options = {}) {
    if (refreshing) return refreshing;
    const run = (async () => {
      try {
        if (typeof window.dashboardNavigate === 'function') {
          await window.dashboardNavigate(location.href, { replace: true, keepScroll: options.keepScroll !== false, soft: true });
        } else {
          location.reload();
        }
      } finally {
        refreshing = null;
      }
    })();
    refreshing = run;
    return run;
  }

  /* ================================================================= run */
  /* The single entry point pages use for a state-changing action. */
  async function run(options = {}) {
    const {
      trigger = null, scope = null, task,
      label = 'Working', done = 'Done', fail = 'Action failed',
      working = '', successMessage = '', subtitle = '',
      confirm: confirmOptions = null, after = null,
      exit = false, toast: withToast = true, rethrow = false,
    } = options;

    if (typeof task !== 'function') throw new Error('WaizUX.run needs a task function.');

    let answer = null;
    if (confirmOptions) {
      answer = await confirmDialog(confirmOptions);
      if (answer === null) return { cancelled: true };
    }

    const scopeElement = scope instanceof HTMLElement ? scope
      : typeof scope === 'string' && trigger ? trigger.closest(scope)
        : null;

    const restore = busyButton(trigger, label);
    const release = busyScope(scopeElement, label, subtitle);
    const ticket = withToast ? toasts.show({ type: 'loading', title: `${label}…`, message: working, duration: 0 }) : null;
    progress.start();

    try {
      const result = await task({ value: answer?.value ?? '', trigger, scope: scopeElement, toast: ticket });
      progress.done();
      /* The work is committed, so whatever form drove it is no longer dirty. */
      const savedForm = trigger?.closest('form') || trigger?.form;
      if (savedForm) markClean(savedForm);
      const message = (result && typeof result === 'object' && result.message) || successMessage || '';
      ticket?.settle('success', done, message);
      release('ok');
      if (exit && scopeElement) await exitElement(scopeElement);
      buttonDone(trigger, done, restore);
      if (typeof after === 'function') await after(result);
      else if (after === 'refresh') await refresh();
      return { ok: true, result };
    } catch (error) {
      progress.fail();
      release('bad');
      restore();
      ticket?.settle('error', fail, error?.message || String(error), { duration: 9000 });
      if (rethrow) throw error;
      return { ok: false, error };
    }
  }

  /* Wraps fetch + JSON + the project's two success envelopes in one place. */
  async function request(url, init = {}) {
    const response = await fetch(url, { credentials: 'same-origin', ...init });
    let data = null;
    try { data = await response.json(); } catch (_) { data = null; }
    if (!response.ok && !data) throw new Error(`The server returned ${response.status}.`);
    if (data && data.success === false) throw new Error(data.message || data.error?.message || 'The action could not be completed.');
    if (!response.ok) throw new Error(data?.message || data?.error?.message || `The server returned ${response.status}.`);
    return data || {};
  }

  /* Posts to the legacy dashboard.php admin_action bus used by Learnify. */
  async function legacyAction(action, payload = {}, endpoint = '../dashboard.php') {
    const body = new FormData();
    body.append('admin_action', action);
    Object.entries(payload).forEach(([key, value]) => body.append(key, value));
    const response = await fetch(endpoint, { method: 'POST', body, credentials: 'same-origin' });
    let data = null;
    try { data = await response.json(); } catch (_) { throw new Error('The dashboard returned an unreadable response.'); }
    if (!data.success) throw new Error(data.message || 'The action could not be completed.');
    return data;
  }

  /* Queue pages reload only their own list, so the sidebar counters need a
     nudge of their own to stay truthful. */
  const syncBadges = () => window.dashboardRefreshBadges?.();

  /* ================================================ inline status sweeper */
  /* Roughly forty page modules paint a result into an inline `.form-message`
     ("Saved.", "Could not save.") and not one of them ever clears it, so the
     dashboard accumulates stale green and red lines beside every form the
     admin has touched — and a red failure keeps sitting next to a form that
     has since saved fine. Fixing it at the call sites means forty edits that
     the next page module forgets again, so it is enforced here instead: one
     observer, the same ten seconds as a toast.

     A line that ARRIVES with text already in it is treated as standing content,
     not as a result — company-users.js builds its "Next: <date>" schedule value
     straight into the markup, and server-rendered notes must survive too. Only
     text written into a line that is already on the page is a status update.
     `data-persist` opts an element out for good. */
  (() => {
    if (typeof MutationObserver !== 'function') return;
    const STATUS = '.form-message, .cloud-result';
    const BASE = (el) => (el.className || '').split(/\s+/)[0] || 'form-message';
    const arm = (el, standing) => {
      if (!(el instanceof HTMLElement) || el.hasAttribute('data-persist') || el.hasAttribute('data-ux-sticky')) return;
      clearTimeout(el.__uxClear);
      if (standing) { el.__uxStanding = true; return; }
      if (el.__uxStanding) { el.__uxStanding = false; return; }
      if (!el.textContent.trim()) return;
      el.__uxClear = setTimeout(() => {
        el.textContent = '';
        /* Reset to the bare class: the tone suffix is success/error on most
           pages but ok/bad on hearnify/control.php, so drop whatever is there
           rather than assuming which variant was applied. */
        el.className = BASE(el);
      }, NOTICE_MS);
    };
    const observer = new MutationObserver((records) => {
      try {
        for (const record of records) {
          const target = record.target.nodeType === 1 ? record.target : record.target.parentElement;
          if (target?.matches?.(STATUS)) arm(target, false);
          for (const added of record.addedNodes || []) {
            if (added.nodeType !== 1) continue;
            if (added.matches?.(STATUS)) arm(added, added.textContent.trim() !== '');
            else added.querySelectorAll?.(STATUS).forEach((el) => arm(el, el.textContent.trim() !== ''));
          }
        }
      } catch (_) { /* a status line must never be able to break a page */ }
    });
    try { observer.observe(document.documentElement, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['class'] }); }
    catch (_) { /* nothing to sweep is better than a dead kernel */ }
  })();
  window.WaizUX = {
    run, request, legacyAction, refresh, syncBadges,
    confirm: confirmDialog, prompt: promptDialog, alert: alertDialog, dialog,
    toast: (options) => toasts.show(typeof options === 'string' ? { title: options } : options),
    notify: (title, type = 'success', message = '') => toasts.show({ type, title, message }),
    fail: (error, title = 'Something went wrong') => toasts.show({ type: 'error', title, message: error?.message || String(error), duration: 9000 }),
    progress, busyButton, busyScope, buttonDone, flash, exitElement, saveState, escapeHtml,
    isDirty, markClean, dirtyForms, confirmDiscard, watchEdits: (root) => (root instanceof HTMLElement ? root : document).querySelectorAll('form').forEach(markClean),
    patch, morph, liveFlash,
    skeleton: (count = 4) => `<div class="ux-skeleton-stack">${'<i></i>'.repeat(count)}</div>`,
    reducedMotion: REDUCED, noticeMs: NOTICE_MS,
  };
})();

/* ==========================================================================
   Linked accounts — the same person across Learnify, Hearnify and PaldEarn.
   Every user modal renders this the same way, so "which app is this?" is
   answered in one place instead of three divergent ones.
   ========================================================================== */
window.waizLinkedAccounts = function (linked, currentApp) {
  const esc = v => { const d = document.createElement('div'); d.textContent = String(v ?? ''); return d.innerHTML; };
  const rows = Array.isArray(linked) ? linked : [];
  const label = { learnify: 'Learnify', hearnify: 'Hearnify', paldearn: 'PaldEarn' };
  const head = `<div class="wz-linked-head"><b>Also on</b><small>Matched by Telegram ID</small></div>`;
  if (!rows.length) {
    return `<section class="wz-linked">${head}<p class="wz-linked-none">No ${label[currentApp] ? 'other' : ''} app account is linked to this Telegram ID.</p></section>`;
  }
  const cards = rows.map(a => {
    const bal = (a.balances || []).map(c =>
      `<span><img src="${esc(c.icon)}" alt="${esc(c.label)}" title="${esc(c.label)}">${Number(c.balance || 0).toLocaleString(undefined, { minimumFractionDigits: c.decimals, maximumFractionDigits: c.decimals })}</span>`).join('');
    return `<article class="wz-linked-card">
      <em class="${esc(a.app)}">${esc(a.label || label[a.app] || a.app)}</em>
      <b>${esc(a.name || 'Account')}</b>
      <small>#${Number(a.id).toLocaleString()} · ${esc(a.status || 'active')} · joined ${esc(String(a.created_at || '').slice(0, 10) || '—')}</small>
      <div class="wz-linked-bal">${bal}</div>
    </article>`;
  }).join('');
  return `<section class="wz-linked">${head}<div class="wz-linked-row">${cards}</div></section>`;
};

/* ==========================================================================
   Reward-kind icons.
   A native <option> cannot hold an image, so every [data-kind-select] is
   paired with an <img class="wz-kind-ico"> that follows its value. Delegated
   and idempotent, so it also covers rows painted in after load.
   ========================================================================== */
(() => {
  const ICONS = {
    points:  '../hearnify/images/icons/points.ico',
    coin:    '../hearnify/images/icons/points.ico',
    cash:    '../hearnify/images/icons/hearncash.ico',
    tickets: '../hearnify/images/icons/drop.ico',
    ticket:  '../hearnify/images/icons/drop.ico',
    xp:      '../learnify/images/icons/Achievements.ico',
    keys:    '../learnify/images/icons/key.ico',
    rank:    '../hearnify/images/icons/rank.ico',
    invite:  '../hearnify/images/icons/invite.ico',
    streak:  '../hearnify/images/icons/daily.ico',
    daily:   '../hearnify/images/icons/daily.ico',
    golden:  '../hearnify/images/icons/golden.ico',
    record:  '../hearnify/images/icons/record.ico',
    playlist:'../hearnify/images/icons/playlist.ico',
    beat:    '../hearnify/images/icons/beat.ico',
    drop:    '../hearnify/images/icons/drop.ico',
  };
  const LABEL = { points: 'Hearn Coin', coin: 'Hearn Coin', cash: 'Hearn Cash', tickets: 'Tickets', ticket: 'Tickets' };

  function sync(select) {
    const wrap = select.closest('.wz-kind');
    const img = wrap && wrap.querySelector('.wz-kind-ico');
    if (!img) return;
    const key = String(select.value || '').trim().toLowerCase();
    const src = ICONS[key];
    // An unmapped value hides the icon rather than showing a broken image.
    if (src) { img.src = src; img.alt = LABEL[key] || key; img.title = LABEL[key] || key; img.hidden = false; }
    else { img.removeAttribute('src'); img.hidden = true; }
  }

  const syncAll = root => (root || document).querySelectorAll('[data-kind-select]').forEach(sync);
  document.addEventListener('change', e => {
    if (e.target instanceof HTMLSelectElement && e.target.hasAttribute('data-kind-select')) sync(e.target);
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => syncAll());
  else syncAll();
  // Rows painted in later (modals, live refresh) still get their icon.
  new MutationObserver(records => {
    for (const r of records) for (const n of r.addedNodes) {
      if (n.nodeType === 1) { if (n.matches?.('[data-kind-select]')) sync(n); else syncAll(n); }
    }
  }).observe(document.documentElement, { childList: true, subtree: true });
  window.waizSyncKindIcons = syncAll;
})();

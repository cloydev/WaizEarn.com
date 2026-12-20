/* Shared by the public chooser and the Mini App hub. No animation frame loop. */
(() => {
  'use strict';
  const root = document.documentElement;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const network = navigator.connection || {};
  const limited = () => !!network.saveData || /2g/.test(network.effectiveType || '');
  const small = matchMedia('(max-width: 760px)');
  const cores = navigator.hardwareConcurrency || 8;
  const memory = navigator.deviceMemory || 8;
  const basic = memory <= 2 || cores <= 2 || (memory <= 4 && cores <= 4);
  const light = () => limited() || basic || root.matches('.wm-lite,.wm-weak,.fx-throttled');
  let warmAfter = 0;

  // Start with the selected scene, then alternate right and left. Never fan out
  // every high-resolution download at once. A click can still request any item.
  function prepare(count, start, load, progress) {
    let cancelled = false, settled = 0, completed = 0;
    const queue = [start];
    for (let d = 1; queue.length < count; d++) {
      queue.push((start + d) % count);
      if (queue.length < count) queue.push((start - d + count) % count);
    }
    // On basic phones prepare smaller variants one at a time. Limit the
    // number of requests on a metered connection regardless of device speed.
    const total = limited() ? 1 : (network.effectiveType === '3g' ? Math.min(3, count) : count);
    queue.length = total;
    const next = () => {
      if (cancelled || !queue.length) return;
      if (document.hidden) {
        document.addEventListener('visibilitychange', next, { once: true });
        return;
      }
      // Leave the first frames of a switch to the selected artwork. Never
      // hold up a direct request or the first neighbour in the queue.
      const remaining = warmAfter - performance.now();
      if (settled >= 2 && remaining > 0) {
        setTimeout(next, Math.ceil(remaining));
        return;
      }
      const index = queue.shift();
      const settle = ok => {
        if (cancelled) return;
        if (ok) completed++;
        settled++;
        progress?.(completed, total, settled === total);
        if (!queue.length || limited()) return;
        if (window.requestIdleCallback) requestIdleCallback(next, {timeout: 180});
        else setTimeout(next, 32);
      };
      Promise.resolve().then(() => load(index)).then(() => settle(true), () => settle(false));
    };
    if (count) {
      progress?.(0, total, false);
      next();
    }
    return () => { cancelled = true; document.removeEventListener('visibilitychange', next); };
  }

  const node = (cls, parent) => {
    const n = document.createElement('span');
    n.className = cls;
    n.setAttribute('aria-hidden', 'true');
    parent.appendChild(n);
    return n;
  };
  function mount(scene, area, hub = false) {
    if (!scene || !area) return;
    const field = node('wz-atmosphere', scene);
    const bloom = node('wz-horizon', field);
    const air = node('wz-air', field);
    const flight = node('wz-flight', area);
    const sweep = node('wz-sweep', flight);
    const arc = node('wz-arc', flight);
    const particles = [];
    let playing = [], inView = true;
    const allowed = () => (root.dataset.effects === 'full' || root.hasAttribute('data-wz-auto-lite')) &&
      !reduced.matches && root.dataset.motion !== 'reduced' && root.dataset.contrast !== 'high' &&
      !root.hasAttribute('data-paused') && !document.hidden && inView;
    const enabled = () => allowed() && !light();
    // Sample only an actual switch. Degrade once per page after repeated
    // long frames, without persisting a device rating or spinning at rest.
    let testing = false, samples = 0;
    function measure() {
      if (testing || samples >= 3 || !enabled()) return;
      testing = true;
      const since = performance.now();
      let last = 0, slow = 0;
      function inspect(now) {
        if (!enabled()) { testing = false; return; }
        if (last && now - last > 41) slow++;
        last = now;
        if (now - since < 670) { requestAnimationFrame(inspect); return; }
        samples++;
        testing = false;
        if (slow >= 4) root.classList.add('fx-throttled');
      }
      requestAnimationFrame(inspect);
    }
    const clear = () => {
      for (const a of playing) a.cancel();
      playing = [];
    };
    // Fixed, staggered seeds keep the decorative lights away from the text.
    function build() {
      if (particles.length) return;
      const count = hub ? 6 : (small.matches ? 8 : 14);
      for (let i = 0; i < count; i++) {
        const p = node('wz-dust', air);
        const edge = 1 + (i * 63.73 % (hub ? 44 : 23));
        p.style.left = (i % 2 ? 100 - edge : edge) + '%';
        p.style.top = (i * 37.07 % 97) + '%';
        p.style.setProperty('--seed', (i * 0.391 % 1).toFixed(3));
        p.style.setProperty('--wait', (-i * 1.41).toFixed(2) + 's');
        p.style.setProperty('--size', (5 + (i * 7 % 10)) + 'px');
      }
      for (let i = 0; i < (hub || small.matches ? 4 : 8); i++) particles.push(node('wz-spark', flight));
    }
    function sync() {
      const on = enabled();
      if (on) build();
      else clear();
      field.hidden = !on;
      area.classList.toggle('wz-compact', light());
      area.classList.toggle('wz-active', allowed());
    }
    const animate = (target, frames, duration, delay = 0, easing = 'cubic-bezier(.19,.84,.27,1)') => {
      if (!target?.animate) return;
      playing.push(target.animate(frames, {duration, delay, easing, fill: 'backwards'}));
    };
    function switchTo(slug, direction, card) {
      warmAfter = performance.now() + 320;
      field.dataset.scene = slug === 'pald-earn' ? 'paldearn' : slug;
      clear();
      if (!allowed() || !card) return;
      const d = direction < 0 ? -1 : 1;
      if (light()) {
        // One small composited glint on basic hardware, no ambient layers.
        animate(sweep, [
          {opacity:0,transform:'translateX('+(-115*d)+'%)'},
          {opacity:.92,offset:.42},
          {opacity:0,transform:'translateX('+(115*d)+'%)'}
        ], 340, 0, 'ease-out');
        if (hub) animate(card, [{opacity:.8,transform:'translateX('+(d*9)+'px)'},{opacity:1,transform:'translateX(0px)'}], 205);
        return;
      }
      measure();
      // A ribbon of light curves around the frame. The middle stays transparent.
      const stretch = hub ? 1 : 1.08;
      animate(arc, [
        {opacity: 0, transform: 'scale(.72,.26) rotate('+(-d*12)+'deg)'},
        {opacity: .9, offset: .36},
        {opacity: 0, transform: 'scale('+stretch+',.86) rotate('+(d*5)+'deg)'}
      ], 770, 25, 'cubic-bezier(.22,.62,.32,1)');
      animate(sweep, [
        {opacity: 0, transform: 'translateX('+(-155*d)+'%) rotate(0deg)'},
        {opacity: .94, offset: .42},
        {opacity: 0, transform: 'translateX('+(155*d)+'%) rotate('+(d*-6)+'deg)'}
      ], 680, 30, 'cubic-bezier(.32,.05,.26,.98)');
      if (!small.matches && !hub) animate(bloom, [{opacity:0, transform:'scale(.6)'},{opacity:.7, offset:.38},{opacity:0,transform:'scale(1.25)'}], 880);
      // The shell has its own perspective. Individual transforms leave its
      // positioning, input hitboxes and the carousel's slide intact.
      if (hub || !small.matches) animate(card, [
        {scale:hub ? '.97' : '.91', rotate:(1.8*d)+'deg'},
        {scale:'1.012', rotate:(-.32*d)+'deg', offset:.69},
        {scale:'1',rotate:'0deg'}
      ], 610);
      const mark = card.querySelector(hub ? '.oc-mark' : '.logo');
      animate(mark, [{scale:'.75',rotate:(-9*d)+'deg'}, {scale:'1.055',rotate:(1.4*d)+'deg',offset:.66},{scale:'1',rotate:'0deg'}], 575, 48);
      const title = card.querySelector(hub ? '.oc-card-title' : '.card-title');
      animate(title, [{opacity:.55,translate:'0 7px'},{opacity:1,translate:'0 0'}], 330, 60);
      particles.forEach((p, i) => {
        const sign = i % 2 ? -1 : 1;
        const x = sign * (hub ? 18 : 32) * (1 + i * .39 % 1.9);
        const y = ((i * 29 % 11) - 5) * (hub ? 6 : 12);
        p.style.left = (sign > 0 ? 96 : 4) + '%';
        p.style.top = (14 + i * 43 % 73) + '%';
        animate(p, [
          {transform:'translate(0,0) scale(.25)',opacity:0},
          {opacity:1,offset:.27},
          {transform:'translate('+x+'px,'+y+'px) scale(.08) rotate(110deg)',opacity:0}
        ], 500 + i % 4 * 64, 60 + i % 5 * 26, 'cubic-bezier(.18,.64,.34,1)');
      });
    }
    sync();
    field.dataset.scene = (hub ? root.dataset.app : root.dataset.world) || '';
    if (field.dataset.scene === 'pald-earn') field.dataset.scene = 'paldearn';
    document.addEventListener('visibilitychange', sync);
    reduced.addEventListener?.('change', sync);
    network.addEventListener?.('change', sync);
    new MutationObserver(sync).observe(root, {attributes:true,attributeFilter:['class','data-motion','data-effects','data-paused','data-contrast','data-wz-auto-lite']});
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(entries => { inView = entries[0].isIntersecting; sync(); }).observe(area);
    }
    return {switchTo};
  }
  window.WaizWorlds = {mount, prepare, light};
})();

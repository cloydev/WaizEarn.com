/*
 * Waiz Earn — optional selection cue.
 *
 * OFF by default (waiz_sound). When the visitor turns it on, a short, soft,
 * synthesised two-note chime plays only when they choose an app themselves —
 * never for automatic rotation, hovers or page load. No audio file, no loop,
 * no autoplay. The AudioContext is created inside the user's own gesture, is
 * suspended while the tab is hidden, and a browser that blocks or lacks Web
 * Audio simply stays silent.
 */

const W = window.Waiz || {};
let ctx = null;

function context() {
  if (!ctx) {
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    try { ctx = new AC(); } catch { return null; }
  }
  if (ctx.state === 'suspended') ctx.resume().catch(() => { /* blocked: stay silent */ });
  return ctx;
}

const NOTES = { learnify: 783.99, hearnify: 659.25, paldearn: 880.0 };

function cue(slug) {
  if (!W.prefs?.soundOn?.() || document.hidden) return;
  const c = context();
  if (!c || c.state === 'closed') return;
  try {
    const now = c.currentTime + .01;
    const base = NOTES[slug] || 739.99;
    const out = c.createGain();
    out.gain.value = 1;
    const lp = c.createBiquadFilter();
    lp.type = 'lowpass'; lp.frequency.value = 3200;
    lp.connect(out); out.connect(c.destination);
    [[base, .055, 0], [base * 1.5, .03, .06]].forEach(([f, peak, delay]) => {
      const o = c.createOscillator(), g = c.createGain();
      o.type = 'sine'; o.frequency.setValueAtTime(f, now + delay);
      g.gain.setValueAtTime(0.0001, now + delay);
      g.gain.exponentialRampToValueAtTime(peak, now + delay + .012);
      g.gain.exponentialRampToValueAtTime(0.0001, now + delay + .48);
      o.connect(g); g.connect(lp);
      o.start(now + delay); o.stop(now + delay + .5);
    });
  } catch { /* never let a cue break the page */ }
}

/* Called from the preferences switch (a user gesture) so the first cue is not blocked. */
function unlock() { context(); }

document.addEventListener('visibilitychange', () => { if (document.hidden && ctx && ctx.state === 'running') ctx.suspend().catch(() => {}); });

window.Waiz = Object.assign(window.Waiz || {}, { sound: { cue, unlock } });

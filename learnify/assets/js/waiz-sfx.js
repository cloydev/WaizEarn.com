/* waiz-sfx.js — Learnify's OWN synthesized sound effects (Web Audio API).
 *
 * No audio files, no external libraries, nothing borrowed from other apps — every
 * effect is generated procedurally from oscillators + gain envelopes, so it is
 * unique to Learnify, tiny, and works offline. Browsers block audio until a user
 * gesture, so the AudioContext is created/resumed lazily on the first tap.
 *
 * Usage:  WaizSFX.play('correct')   ·   WaizSFX.toggle()   ·   WaizSFX.setMuted(true)
 * Effects: tap, correct, wrong, lock, tick, warn, start, reward, win, lose, open, coin.
 */
(function () {
  'use strict';
  if (window.WaizSFX) return;

  var MUTE_KEY = 'waiz_sfx_muted';
  var ctx = null;
  var master = null;
  var unlocked = false;

  function muted() {
    try { return localStorage.getItem(MUTE_KEY) === '1'; } catch (e) { return false; }
  }
  function ensure() {
    if (muted()) return false;
    try {
      if (!ctx) {
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return false;
        ctx = new AC();
        master = ctx.createGain();
        master.gain.value = 0.5;
        master.connect(ctx.destination);
      }
      if (ctx.state === 'suspended') { ctx.resume().catch(function () {}); }
      return ctx.state !== 'suspended';
    } catch (e) { return false; }
  }

  // One tone with an attack/decay envelope.
  function tone(opts) {
    if (!ctx) return;
    var t0 = ctx.currentTime + (opts.delay || 0);
    var dur = opts.dur || 0.14;
    var osc = ctx.createOscillator();
    var g = ctx.createGain();
    osc.type = opts.type || 'sine';
    osc.frequency.setValueAtTime(opts.from || opts.freq || 440, t0);
    if (opts.to && opts.to !== (opts.from || opts.freq)) {
      osc.frequency.exponentialRampToValueAtTime(Math.max(1, opts.to), t0 + dur);
    }
    var peak = opts.gain != null ? opts.gain : 0.6;
    g.gain.setValueAtTime(0.0001, t0);
    g.gain.exponentialRampToValueAtTime(peak, t0 + Math.min(0.02, dur * 0.3));
    g.gain.exponentialRampToValueAtTime(0.0001, t0 + dur);
    osc.connect(g); g.connect(master);
    osc.start(t0); osc.stop(t0 + dur + 0.02);
  }
  function seq(notes, type, step, gain) {
    step = step || 0.09;
    notes.forEach(function (f, i) { tone({ freq: f, type: type || 'triangle', dur: step * 1.15, delay: i * step, gain: gain != null ? gain : 0.5 }); });
  }
  // Short white-noise burst through a filter (register slides, drawer thunks, whooshes).
  function noise(opts) {
    if (!ctx) return;
    var t0 = ctx.currentTime + (opts.delay || 0);
    var dur = opts.dur || 0.12;
    var len = Math.max(1, Math.floor(ctx.sampleRate * dur));
    var buf = ctx.createBuffer(1, len, ctx.sampleRate);
    var d = buf.getChannelData(0);
    for (var i = 0; i < len; i++) d[i] = Math.random() * 2 - 1;
    var src = ctx.createBufferSource(); src.buffer = buf;
    var f = ctx.createBiquadFilter();
    f.type = opts.filter || 'bandpass';
    f.frequency.value = opts.freq || 800;
    f.Q.value = opts.q || 1;
    var g = ctx.createGain();
    var peak = opts.gain != null ? opts.gain : 0.3;
    g.gain.setValueAtTime(0.0001, t0);
    g.gain.exponentialRampToValueAtTime(peak, t0 + 0.008);
    g.gain.exponentialRampToValueAtTime(0.0001, t0 + dur);
    src.connect(f); f.connect(g); g.connect(master);
    src.start(t0); src.stop(t0 + dur + 0.02);
  }

  var EFFECTS = {
    tap:     function () { tone({ from: 520, to: 700, type: 'sine', dur: 0.05, gain: 0.22 }); },
    open:    function () { seq([440, 660], 'sine', 0.06, 0.35); },
    lock:    function () { tone({ from: 300, to: 180, type: 'square', dur: 0.09, gain: 0.3 }); tone({ freq: 720, type: 'sine', dur: 0.05, delay: 0.04, gain: 0.22 }); },
    tick:    function () { tone({ freq: 1100, type: 'sine', dur: 0.03, gain: 0.18 }); },
    // Per-second COUNTDOWN blip — a soft clock tick used while a timer ticks down
    // to zero (exam prep 60s, 1v1 prep 60s). Deliberately gentle so a full minute
    // of ticks isn't grating; the final seconds escalate via 'countdown_go'.
    countdown:    function () { tone({ freq: 760, type: 'sine', dur: 0.06, gain: 0.24 }); },
    // Urgent final-seconds blip (last ~5s of a countdown): brighter + a touch louder.
    countdown_go: function () { tone({ freq: 1180, type: 'triangle', dur: 0.1, gain: 0.34 }); },
    start:   function () { seq([392, 523, 659], 'triangle', 0.08, 0.4); },
    correct: function () { seq([660, 990], 'triangle', 0.08, 0.5); },
    wrong:   function () { tone({ from: 240, to: 130, type: 'sawtooth', dur: 0.28, gain: 0.4 }); },
    coin:    function () { tone({ freq: 988, type: 'square', dur: 0.05, gain: 0.33 }); tone({ freq: 1319, type: 'square', dur: 0.12, delay: 0.05, gain: 0.33 }); },
    // POINTS reward: a cascade of coin dings, like coins dropping into a pouch.
    coins:   function () {
      tone({ freq: 988,  type: 'square', dur: 0.05, gain: 0.3 });
      tone({ freq: 1319, type: 'square', dur: 0.1,  delay: 0.055, gain: 0.32 });
      tone({ freq: 1046, type: 'square', dur: 0.05, delay: 0.16,  gain: 0.26 });
      tone({ freq: 1397, type: 'square', dur: 0.13, delay: 0.215, gain: 0.3 });
      tone({ freq: 1760, type: 'square', dur: 0.16, delay: 0.29,  gain: 0.22 });
    },
    // WAIZ CASH reward: cashier "cha-ching" — register slide, bright bell dyad, drawer thunk.
    cash:    function () {
      noise({ freq: 5200, filter: 'highpass', dur: 0.07, gain: 0.16 });
      tone({ freq: 1567, type: 'triangle', dur: 0.3, delay: 0.05, gain: 0.42 });
      tone({ freq: 2093, type: 'triangle', dur: 0.3, delay: 0.05, gain: 0.3 });
      tone({ freq: 3135, type: 'sine',     dur: 0.2, delay: 0.07, gain: 0.16 });
      noise({ freq: 320, filter: 'lowpass', dur: 0.11, delay: 0.2, gain: 0.42 });
    },
    // KEY reward: metallic key jingle + an unlock click.
    key:     function () {
      tone({ freq: 2637, type: 'square', dur: 0.03, gain: 0.2 });
      tone({ freq: 3135, type: 'square', dur: 0.03, delay: 0.05,  gain: 0.17 });
      tone({ freq: 2793, type: 'square', dur: 0.05, delay: 0.095, gain: 0.2 });
      tone({ from: 260, to: 170, type: 'square', dur: 0.07, delay: 0.16, gain: 0.3 });
      tone({ freq: 1568, type: 'sine', dur: 0.14, delay: 0.2, gain: 0.24 });
    },
    // XP reward: rising "level-up" sweep with a sparkle on top.
    xp:      function () {
      tone({ from: 330, to: 880, type: 'triangle', dur: 0.22, gain: 0.36 });
      noise({ freq: 2400, filter: 'bandpass', q: 2, dur: 0.16, gain: 0.1 });
      tone({ freq: 1760, type: 'sine', dur: 0.11, delay: 0.2,  gain: 0.3 });
      tone({ freq: 2093, type: 'sine', dur: 0.16, delay: 0.27, gain: 0.26 });
    },
    reward:  function () { seq([523, 659, 784, 1047], 'triangle', 0.085, 0.5); },
    win:     function () { seq([523, 659, 784, 1047, 1319], 'triangle', 0.1, 0.55); tone({ freq: 1568, type: 'sine', dur: 0.5, delay: 0.5, gain: 0.4 }); },
    lose:    function () { seq([392, 330, 262], 'sawtooth', 0.14, 0.4); }
  };

  var WaizSFX = {
    play: function (name) {
      try {
        if (!ensure()) return;
        var fn = EFFECTS[name] || EFFECTS.tap;
        fn();
      } catch (e) {}
    },
    // Play the matching sound for each part of a reward payload, gently staggered:
    // points→coins, waiz_cash→cashier, keys→key jingle, xp/exp→level-up sweep.
    // WaizSFX.rewards({points:10, waiz_cash:2, keys:1, xp:5})
    rewards: function (rw) {
      rw = rw || {};
      var self = this;
      var plan = [];
      if (Number(rw.points) > 0) plan.push('coins');
      if (Number(rw.waiz_cash != null ? rw.waiz_cash : rw.wc) > 0) plan.push('cash');
      if (Number(rw.keys) > 0) plan.push('key');
      if (Number(rw.xp != null ? rw.xp : rw.exp) > 0) plan.push('xp');
      if (!plan.length) { self.play('reward'); return; }
      plan.forEach(function (name, i) {
        if (i === 0) self.play(name);
        else setTimeout(function () { self.play(name); }, i * 380);
      });
    },
    isMuted: muted,
    setMuted: function (m) {
      try { localStorage.setItem(MUTE_KEY, m ? '1' : '0'); } catch (e) {}
      return !!m;
    },
    toggle: function () { var m = !muted(); this.setMuted(m); if (!m) this.play('tap'); return m; }
  };
  window.WaizSFX = WaizSFX;

  // Universal light "tap" for every button press (any page that loads this file).
  // Reward/feedback sounds layer on top from their own handlers. Opt out per element
  // with data-sfx="none".
  document.addEventListener('click', function (e) {
    try {
      var el = e.target && e.target.closest
        ? e.target.closest('button, [role="button"], .hub-sat, .hub-earn, .nav-btn, .earn-card')
        : null;
      if (!el || el.disabled) return;
      if (el.getAttribute && el.getAttribute('data-sfx') === 'none') return;
      WaizSFX.play('tap');
    } catch (err) {}
  }, true);

  // Unlock the AudioContext on the first user gesture (browsers require it).
  function unlock() {
    if (unlocked) return;
    unlocked = true;
    ensure();
    ['pointerdown', 'touchstart', 'keydown'].forEach(function (t) {
      document.removeEventListener(t, unlock, true);
    });
  }
  ['pointerdown', 'touchstart', 'keydown'].forEach(function (t) {
    document.addEventListener(t, unlock, true);
  });
})();

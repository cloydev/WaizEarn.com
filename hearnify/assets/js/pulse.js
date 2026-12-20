/* Hearnify Pulse: four dedicated pads and one minute of a seeded melody.
 * Browser and server share the chart, timing windows and normalized score.
 * Server-owned claims credit rewards once, behind the existing ad gate.
 * Boost multiplies score and points (never Hearn Cash); Shield protects combo. Song time stays
 * frozen during ads and minimization: ten seconds after ads, three on return.
 * Gift Drop, rankings and Listening Tour use their existing app integration.
 */
(() => {
  'use strict';
  const H = window.HearnifyApp;
  if (!H) return;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const esc = (v) => H.safeText(v);
  const num = (v) => H.formatNumber(v);
  /* Telegram's own confirm where it exists (window.confirm is muted in some clients). */
  const ask = (message) => new Promise((resolve) => {
    const tgw = window.Telegram && window.Telegram.WebApp;
    try { if (tgw && typeof tgw.showConfirm === 'function' && tgw.initData) { tgw.showConfirm(message, (ok) => resolve(!!ok)); return; } } catch (_) {}
    resolve(window.confirm(message));
  });
  /* The "this costs one ad" mark every ad-backed button carries. */
  const AD = '<i class="ad-mark" aria-label="rewarded ad"><svg viewBox="0 0 16 16" aria-hidden="true"><rect x="1" y="3" width="14" height="10" rx="3"/><path d="M6.5 6v4l3.5-2z"/></svg>AD</i>';
  const SVG = {
    bolt: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>',
    shield: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4.5 6v6c0 4.4 3.2 7.9 7.5 9 4.3-1.1 7.5-4.6 7.5-9V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>',
    solo: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1-5 15-5 16 0"/></svg>',
    friends: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><circle cx="17" cy="9" r="2.8"/><path d="M2.5 20c.7-4.5 12-4.5 13 0M15 14.5c3.3-.6 6 .9 6.5 4.5"/></svg>',
    play: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l10.5-6.5z"/></svg>',
    lock: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.5"/><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7"/></svg>',
    chest: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10h16v9H4zM4 10a8 6 0 0 1 16 0M12 10v4M10.5 14h3"/></svg>',
    check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>',
    map: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 20V5l7 3 7-3v15l-7-3zM12 8v12"/></svg>',
    plus: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    trophy: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4h10v5a5 5 0 0 1-10 0zM7 6H4v1a3 3 0 0 0 3 3m10-4h3v1a3 3 0 0 1-3 3M12 14v3m-4 3h8l-1-3H9z"/></svg>',
  };
  const svg = (k, cls = 'pv-ico') => SVG[k].replace('<svg ', `<svg class="${cls}" `);

  /* ── 1. The chart: identical to PulseService::chart() ──────────────────── */
  const MOD = 2147483647;
  function rng(seed) {
    let s = seed % MOD;
    if (s <= 0) s += MOD - 1;
    return () => (s = (s * 48271) % MOD);
  }
  function pulseChart(seed, bpm, durationMs, version = 2) {
    const next = rng(seed);
    if (version >= 2) {
      bpm = Math.max(72, Math.min(100, bpm));
      const notes = []; let last = -1, previous = -1;
      for (let i = 0; ; i++) {
        const t = 2800 + Math.floor(i * 60000 / bpm);
        if (t > durationMs - 1500) break;
        if (i % 8 === 7 && next() % 1000 < 350) continue;
        let lane = next() % 4;
        if (lane === last && last === previous) lane = (lane + 1 + next() % 3) % 4;
        notes.push([t, lane]); previous = last; last = lane;
      }
      return notes;
    }
    bpm = Math.max(60, Math.min(200, bpm));
    const start = 2000, end = Math.max(start + 4000, durationMs - 2000), notes = [];
    let last = -1, prev = -1;
    for (let i = 0; ; i++) {
      const t = start + Math.floor((i * 30000) / bpm);
      if (t > end) break;
      const onBeat = i % 2 === 0;
      let p, chord;
      if (t < 12000) { p = onBeat ? 700 : 0; chord = 0; }
      else if (t < 30000) { p = onBeat ? 900 : 300; chord = 0; }
      else if (t < 45000) { p = onBeat ? 1000 : 500; chord = 0; }
      else { p = onBeat ? 1000 : 700; chord = 150; }
      if (p <= 0) continue;
      if (next() % 1000 >= p) continue;
      let lane = next() % 3;
      if (lane === last && last === prev) lane = (lane + 1 + (next() % 2)) % 3;
      notes.push([t, lane]);
      if (chord > 0 && next() % 1000 < chord) {
        const lane2 = (lane + 1 + (next() % 2)) % 3;
        notes.push([t, lane2]);
      }
      prev = last; last = lane;
    }
    return notes;
  }
  window.__hfPulseChart = pulseChart;   // parity test hook (tests/pulse_parity.php)

  /* ── 2. Sound: a small synth band, scheduled ahead on the audio clock ──── */
  const Sound = (() => {
    let ctx = null, master = null, music = null, sfx = null, noise = null;
    const sources = new Set();
    function source(kind) {
      const node = ctx[kind](); sources.add(node);
      node.onended = () => { sources.delete(node); node.disconnect(); };
      return node;
    }
    function stop() {
      for (const node of sources) { try { node.stop(); } catch (_) {} }
      sources.clear();
    }
    /* Four songs, picked per run from the seed (then a key shift and a name):
       each a 4-chord loop — bass root and the four lane tones, low to high —
       with its own bass and lead voice, so one minute never sounds like the last. */
    const PROGRESSIONS = [
      { bass: 'sawtooth', lead: 'triangle', chords: [   // minor drive: Am – F – C – G
        { bass: 110.0, lanes: [440.0, 523.25, 659.25, 783.99] }, { bass: 87.31, lanes: [349.23, 440.0, 523.25, 659.25] },
        { bass: 130.81, lanes: [523.25, 659.25, 783.99, 987.77] }, { bass: 98.0, lanes: [392.0, 493.88, 587.33, 739.99] }] },
      { bass: 'triangle', lead: 'sine', chords: [       // bright pop: C – G – Am – F
        { bass: 130.81, lanes: [523.25, 659.25, 783.99, 1046.5] }, { bass: 98.0, lanes: [392.0, 493.88, 587.33, 783.99] },
        { bass: 110.0, lanes: [440.0, 523.25, 659.25, 880.0] }, { bass: 87.31, lanes: [349.23, 440.0, 523.25, 698.46] }] },
      { bass: 'sine', lead: 'triangle', chords: [       // dreamy: Dm – G – Em – A
        { bass: 73.42, lanes: [293.66, 349.23, 440.0, 587.33] }, { bass: 98.0, lanes: [392.0, 493.88, 587.33, 783.99] },
        { bass: 82.41, lanes: [329.63, 392.0, 493.88, 659.25] }, { bass: 110.0, lanes: [440.0, 554.37, 659.25, 880.0] }] },
      { bass: 'sawtooth', lead: 'sine', chords: [       // night ride: Em – C – G – D
        { bass: 82.41, lanes: [329.63, 392.0, 493.88, 659.25] }, { bass: 130.81, lanes: [261.63, 329.63, 392.0, 523.25] },
        { bass: 98.0, lanes: [392.0, 493.88, 587.33, 783.99] }, { bass: 73.42, lanes: [293.66, 369.99, 440.0, 587.33] }] },
    ];
    function ensure() {
      if (ctx) return ctx;
      const AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) return null;
      try { ctx = new AC({ latencyHint: 'interactive' }); } catch (_) { try { ctx = new AC(); } catch (__) { return null; } }
      master = ctx.createGain(); master.gain.value = 0.9; master.connect(ctx.destination);
      music = ctx.createGain(); music.gain.value = 0.55; music.connect(master);
      sfx = ctx.createGain(); sfx.gain.value = 0.75; sfx.connect(master);
      noise = ctx.createBuffer(1, Math.floor(ctx.sampleRate * 0.5), ctx.sampleRate);
      const d = noise.getChannelData(0);
      for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
      return ctx;
    }
    const env = (g, t, peak, decay) => { g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(peak, t + 0.004); g.gain.exponentialRampToValueAtTime(0.0001, t + decay); };
    function kick(t) {
      const o = source('createOscillator'), g = ctx.createGain();
      o.type = 'sine'; o.frequency.setValueAtTime(155, t); o.frequency.exponentialRampToValueAtTime(42, t + 0.16);
      env(g, t, 0.95, 0.32); o.connect(g).connect(music); o.start(t); o.stop(t + 0.35);
    }
    function snare(t) {
      const n = source('createBufferSource'), f = ctx.createBiquadFilter(), g = ctx.createGain();
      n.buffer = noise; f.type = 'highpass'; f.frequency.value = 1500;
      env(g, t, 0.42, 0.17); n.connect(f).connect(g).connect(music); n.start(t); n.stop(t + 0.2);
      const o = source('createOscillator'), g2 = ctx.createGain();
      o.type = 'triangle'; o.frequency.setValueAtTime(200, t);
      env(g2, t, 0.25, 0.09); o.connect(g2).connect(music); o.start(t); o.stop(t + 0.1);
    }
    function hat(t, open) {
      const n = source('createBufferSource'), f = ctx.createBiquadFilter(), g = ctx.createGain();
      n.buffer = noise; f.type = 'highpass'; f.frequency.value = 7200;
      env(g, t, open ? 0.13 : 0.08, open ? 0.14 : 0.04); n.connect(f).connect(g).connect(music); n.start(t); n.stop(t + 0.16);
    }
    function tick(t, high) {
      const o = source('createOscillator'), g = ctx.createGain();
      o.type = 'square'; o.frequency.value = high ? 1760 : 1320;
      env(g, t, 0.12, 0.05); o.connect(g).connect(music); o.start(t); o.stop(t + 0.06);
    }
    function bass(t, freq, dur, type = 'sawtooth') {
      const o = source('createOscillator'), f = ctx.createBiquadFilter(), g = ctx.createGain();
      o.type = type; o.frequency.value = freq; f.type = 'lowpass'; f.frequency.value = 420;
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.2, t + 0.01); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
      o.connect(f).connect(g).connect(music); o.start(t); o.stop(t + dur + 0.02);
    }
    function pluck(freq, strength) {
      if (!ctx || !H.sfxOn()) return;
      const t = ctx.currentTime + 0.001;
      [[freq, 'triangle', 0.32], [freq * 2, 'sine', 0.1]].forEach(([f, type, peak]) => {
        const o = source('createOscillator'), g = ctx.createGain();
        o.type = type; o.frequency.value = f;
        env(g, t, peak * strength, 0.42); o.connect(g).connect(sfx); o.start(t); o.stop(t + 0.45);
      });
    }
    function melody(t, freq, type) {
      const o = source('createOscillator'), g = ctx.createGain();
      o.type = type; o.frequency.value = freq;
      env(g, t, 0.13, 0.3); o.connect(g).connect(music); o.start(t); o.stop(t + 0.32);
    }
    function thud() {
      if (!ctx || !H.sfxOn()) return;
      const t = ctx.currentTime + 0.001, o = source('createOscillator'), g = ctx.createGain();
      o.type = 'sine'; o.frequency.setValueAtTime(90, t); o.frequency.exponentialRampToValueAtTime(50, t + 0.12);
      env(g, t, 0.18, 0.14); o.connect(g).connect(sfx); o.start(t); o.stop(t + 0.15);
    }
    return { ensure, stop, kick, snare, hat, tick, bass, melody, pluck, thud, PROGRESSIONS, get ctx() { return ctx; } };
  })();

  /* ── 3. The run ────────────────────────────────────────────────────────── */
  // Resonance Hall lanes (2026-11-11): lilac, rose, violet, peach. Colour only;
  // lane order, timing and hit detection are untouched.
  const LANE_COLORS = ['#A9AEFF', '#FF8FB1', '#C77DFF', '#FFBE8A'];
  const TRACKS = ['Neon tide', 'Velvet dusk', 'City lights', 'Afterglow', 'Blue horizon', 'Moonrise', 'Daydream', 'Soft current'];
  const JUDGE = [
    { key: 'perfect', label: 'PERFECT', color: '#ffd23f', pts: 100 },
    { key: 'great', label: 'GREAT', color: '#29d3ff', pts: 70 },
    { key: 'good', label: 'GOOD', color: '#5ee6a8', pts: 40 },
  ];
  const APPROACH_MS = 2400;   // time to see and prepare for a note
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const requestId = () => {
    const bytes = new Uint8Array(16);
    if (window.crypto?.getRandomValues) window.crypto.getRandomValues(bytes);
    else for (let i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
    return Array.from(bytes, (x) => x.toString(16).padStart(2, '0')).join('');
  };
  let run = null;             // the live run, or null
  let starting = false;
  let pendingStartId = null;
  const inactive = () => document.hidden || !!run?.tgInactive;

  function stageMarkup(powers) {
    const p = powers || {};
    return `<div class="pls-stage" role="dialog" aria-modal="true" aria-label="Pulse run">
      <div class="pls-bg" aria-hidden="true"></div>
      <header class="pls-top">
        <button type="button" class="pls-quit" aria-label="Quit run">×</button>
        <div class="pls-stat"><small>SCORE</small><b data-pls-score>0</b></div>
        <div class="pls-ring" aria-label="Time left"><svg viewBox="0 0 44 44"><circle cx="22" cy="22" r="19" class="trk"/><circle cx="22" cy="22" r="19" class="val" data-pls-ring/></svg><b data-pls-time>60</b></div>
        <div class="pls-stat right"><small>COMBO</small><b data-pls-combo>0</b></div>
      </header>
      <div class="pls-powers">
        <div class="pls-session"><small>PULSE</small><b data-pls-track>Neon tide</b></div>
        ${p.boost ? `<button type="button" class="pls-power boost" data-pls-power="boost" aria-label="Boost: ×${num(p.boost_mult || 2)} score and points, one ad">${svg('bolt')}<b>×${num(p.boost_mult || 2)}</b>${AD}</button>` : ''}
        ${p.shield ? `<button type="button" class="pls-power shield" data-pls-power="shield" aria-label="Shield: the next ${num(p.shield_misses || 5)} misses still score, one ad">${svg('shield')}<b data-pls-shield>${num(p.shield_misses || 5)}</b>${AD}</button>` : ''}
      </div>
      <div class="pls-track"><canvas class="pls-canvas" aria-hidden="true"></canvas></div>
      <div class="pls-judge" data-pls-judge aria-live="polite"></div>
      <div class="pls-pads">${[0, 1, 2, 3].map((l) => `<button type="button" class="pls-pad l${l}" data-lane="${l}" aria-label="Lane ${l + 1}"><i></i><span>${l + 1}</span></button>`).join('')}</div>
      <div class="pls-count" data-pls-count></div>
      <div class="pls-pause" data-pls-pause hidden><div><i class="pls-spin" aria-hidden="true"></i><b data-pls-pause-text>Loading ad…</b><small data-pls-pause-sub>The run is paused</small></div></div>
      <section class="pls-results" data-pls-results hidden></section>
    </div>`;
  }

  async function startRun() {
    if (run || starting) return;
    if (H.adBusy) { H.toast('Finish the current ad first.', 'error'); return; }
    // The Web Audio clock must be unlocked by THIS tap (iOS / Telegram WebView).
    starting = true;
    const ctx = Sound.ensure();
    // resume() is asked for inside this tap. It can stay pending forever where
    // audio is refused, so it is never waited on for more than a moment.
    if (ctx && ctx.state === 'suspended') { try { await Promise.race([ctx.resume(), sleep(350)]); } catch (_) {} }
    let start;
    pendingStartId = pendingStartId || requestId();
    try { start = await H.api('pulse', { method: 'POST', body: { operation: 'start', chart: 2, request_id: pendingStartId } }); }
    catch (error) {
      starting = false;
      if (error.code === 'PULSE_RUN_IN_PROGRESS' || error.code === 'PULSE_DAILY_LIMIT') pendingStartId = null;
      H.toast(error.message, 'error');
      if (error.code === 'NO_ENERGY') H.openModal('energy');
      return;
    }
    pendingStartId = null;
    if (start.energy) { state = Object.assign({}, state || {}, { energy: start.energy }); stateAt = Date.now(); }
    H.refresh().catch(() => {});
    starting = false;
    if (Number(start.chart_version) !== 2 || Number(start.lanes) !== 4) { H.toast('Pulse was updated. Reopen Hearnify to load the latest game.', 'error'); return; }
    H.closeModal();
    H.pauseMusic();
    const host = document.createElement('div');
    host.className = 'pls-layer';
    host.innerHTML = stageMarkup(start.powers);
    document.body.append(host);
    document.body.classList.add('pls-on');
    requestAnimationFrame(() => host.classList.add('open'));
    const notes = pulseChart(Number(start.seed), Number(start.bpm), Number(start.duration) * 1000);
    run = {
      id: start.run_id, bpm: Number(start.bpm), durationMs: Number(start.duration) * 1000, notes,
      judged: new Array(notes.length).fill(0),   // 0 open · 1..3 hit · -1 missed
      hits: [], score: 0, units: 0, scoreUnit: Number(start.score_unit) || 3000, goodWeight: Number(start.good_weight) || 65,
      combo: 0, maxCombo: 0, counts: [0, 0, 0, 0],
      window: start.window || { perfect: 90, good: 220 },
      tune: Number(start.seed) % 8, transpose: 2 ** ((Number(start.seed) % 5 - 2) / 12),
      powers: start.powers || {}, ladder: start.ladder || [],
      boost: false, shieldMs: null, shieldLeft: 0, powerBusy: false,
      paused: false, pauseReason: '', pausedSong: 0, pauseAt: 0,
      host, stage: host.querySelector('.pls-stage'), canvas: host.querySelector('canvas'),
      t0: 0, perf0: 0, song0: 0, active: false, scheduledUntil: -8, schedTimer: 0, raf: 0,
      particles: [], flash: [0, 0, 0, 0], beatGlow: 0, lastBeat: -1, finishing: false, quitting: false,
      giftCheckPending: false, giftPrompted: false,
      missCursor: 0, drawCursor: 0, melodyCursor: 0,
    };
    run.song = Sound.PROGRESSIONS[Math.floor(Number(start.seed) / 8) % Sound.PROGRESSIONS.length];
    run.stage.querySelector('[data-pls-track]').textContent = TRACKS[run.tune];
    run.ui = Object.fromEntries(['time','ring','score','combo','judge','count'].map((k) => [k, run.stage.querySelector(`[data-pls-${k}]`)]));
    run.pads = [...run.stage.querySelectorAll('.pls-pad')];
    if (notes.length !== Number(start.notes)) console.warn('Pulse chart length differs from the server', notes.length, start.notes);
    bindStage();
    sizeCanvas();
    countIn();
    if (inactive()) pauseRun('Paused', 'hidden');
  }

  function sizeCanvas() {
    if (!run || !run.canvas) return;
    const c = run.canvas, r = c.getBoundingClientRect(), dpr = Math.min(2, window.devicePixelRatio || 1);
    c.width = Math.max(1, Math.round(r.width * dpr)); c.height = Math.max(1, Math.round(r.height * dpr));
    run.dpr = dpr; run.w = r.width; run.h = r.height; run.g = c.getContext('2d');
  }

  /* Song time in ms on the audio clock; the count-in is 0 → 2000. While the
     run is paused (an ad, the app in the background) it stands still. */
  function songMs() {
    if (run.paused) return run.pausedSong;
    const ctx = Sound.ctx;
    if (run.useAudio && ctx && run.t0) return (ctx.currentTime - run.t0) * 1000 - (ctx.outputLatency || ctx.baseLatency || 0) * 1000;
    return performance.now() - run.perf0;
  }

  function countIn() {
    const ctx = Sound.ctx;
    run.active = true;
    /* The audio clock drives the run only when the context is really
       running. A WebView that refused to start audio would otherwise freeze
       the chart at -120 ms forever; the page clock keeps the game playable
       (silently) instead. */
    run.useAudio = !!(ctx && ctx.state === 'running');
    run.t0 = run.useAudio ? ctx.currentTime + 0.12 : 0;
    run.perf0 = performance.now() + 120;
    if (run.useAudio) { scheduleAhead(); run.schedTimer = setInterval(scheduleAhead, 50); }
    const countEl = run.host.querySelector('[data-pls-count]');
    const beatMs = 60000 / run.bpm;
    let shown = -1;
    const paintCount = () => {
      if (!run || !run.active || run.paused) return;
      const left = 2000 - songMs();
      const n = left > 0 ? Math.ceil(left / beatMs) : 0;
      if (n !== shown) { shown = n; countEl.textContent = n > 0 ? String(n) : 'GO'; countEl.classList.remove('pop'); void countEl.offsetWidth; countEl.classList.add('pop'); }
      if (left > -500) requestAnimationFrame(paintCount); else countEl.textContent = '';
    };
    paintCount();
    run.raf = requestAnimationFrame(frame);
  }

  /* The band, scheduled 250 ms ahead on the audio clock. */
  function scheduleAhead() {
    const ctx = Sound.ctx;
    if (!run || !ctx || !run.active || !run.useAudio || run.paused) return;
    const horizon = (ctx.currentTime - run.t0) * 1000 + 250;
    const eighth = 30000 / run.bpm;
    let i = Math.max(-8, Math.ceil(run.scheduledUntil));
    for (; ; i++) {
      const tMs = 2800 + Math.floor((i * 30000) / run.bpm);
      if (tMs > horizon) break;
      if (tMs > run.durationMs - 1200) { i++; break; }
      const at = run.t0 + tMs / 1000;
      if (at < ctx.currentTime - 0.02) continue;
      const q = Math.floor(i / 2), beatInBar = ((q % 4) + 4) % 4, bar = Math.floor(q / 4);
      const onBeat = i % 2 === 0;
      if (tMs < 2800) { if (onBeat) Sound.tick(at, beatInBar === 0); continue; }
      const chord = chordAt(tMs);
      const drop = tMs >= 45000, build = tMs >= 30000 && tMs < 45000, verse = tMs >= 12000;
      if (onBeat) {
        if (beatInBar === 0 || beatInBar === 2 || drop) Sound.kick(at);
        if (verse && (beatInBar === 1 || beatInBar === 3)) Sound.snare(at);
        if (verse) Sound.bass(at, chord.bass * run.transpose, (eighth * 1.8) / 1000, run.song.bass);
      }
      if (onBeat && verse) Sound.hat(at, false);
    }
    run.scheduledUntil = i;
    while (run.melodyCursor < run.notes.length && run.notes[run.melodyCursor][0] <= horizon) {
      const [ms, lane] = run.notes[run.melodyCursor++], at = run.t0 + ms / 1000;
      if (at >= ctx.currentTime - 0.02) Sound.melody(at, chordAt(ms).lanes[lane] * run.transpose, run.song.lead);
    }
  }

  function chordAt(ms) {
    const q = Math.floor(Math.max(0, ms - 2800) / (60000 / run.bpm));
    return run.song.chords[(Math.floor(q / 4) + run.tune) % 4];
  }

  function bindStage() {
    const st = run.stage;
    st.querySelector('.pls-quit').onclick = () => quitRun();
    const press = (lane, ev) => {
      if (!run || !run.active || run.paused) return;
      const pad = run.pads[lane];
      if (pad) pad.animate([{ transform: 'scale(.94)', backgroundColor: 'rgba(255,255,255,.18)' }, { transform: 'scale(1)' }], { duration: 150 });
      // The tap's own time, mapped onto the song clock (frames lag behind taps).
      const now = performance.now();
      const timestamp = ev?.timeStamp;
      const delay = Number.isFinite(timestamp) && Math.abs(now - timestamp) < 1000 ? Math.max(0, now - timestamp) : 0;
      const at = songMs() - delay;
      judgeTap(lane, at);
    };
    $$('.pls-pad', st).forEach((pad) => pad.addEventListener('pointerdown', (e) => { e.preventDefault(); press(Number(pad.dataset.lane), e); }, { passive: false }));
    // Four dedicated targets: tapping the moving note cannot accidentally hit early.
    run.pads.forEach((pad) => pad.addEventListener('click', (e) => { if (e.detail === 0) press(Number(pad.dataset.lane), e); }));
    $$('[data-pls-power]', st).forEach((b) => b.addEventListener('click', (e) => { e.stopPropagation(); usePower(b.dataset.plsPower, b); }));
    run.keys = (e) => {
      const map = { d: 0, f: 1, j: 2, k: 3, arrowleft: 0, arrowdown: 1, arrowup: 2, arrowright: 3, '1': 0, '2': 1, '3': 2, '4': 3 };
      const lane = map[String(e.key || '').toLowerCase()];
      if (lane === undefined || e.repeat) return;
      e.preventDefault(); press(lane, e);
    };
    document.addEventListener('keydown', run.keys);
    /* Leaving the app pauses the run (the clock stops); coming back resumes it
       with a 3-2-1. While a power-up's ad is up the ad owns the pause. */
    run.vis = () => {
      if (!run || run.finishing) return;
      if (inactive()) {
        if (run.resuming) {
          run.resumeGeneration = (run.resumeGeneration || 0) + 1;
          run.resuming = false; run.resumeSeconds = 0;
          run.stage.querySelector('[data-pls-pause-text]').textContent = 'Paused';
          run.stage.querySelector('[data-pls-pause]').classList.remove('counting');
        }
        if (run.active) pauseRun('Paused', 'hidden');
      }
      else if (run.paused && !run.powerBusy && !run.giftModalOpen) resumeRun();
    };
    document.addEventListener('visibilitychange', run.vis);
    const tg = window.Telegram?.WebApp;
    run.tg = tg; run.tgInactive = tg?.isActive === false;
    run.tgDeactivated = () => { if (run) { run.tgInactive = true; run.vis(); } };
    run.tgActivated = () => { if (run) { run.tgInactive = false; run.vis(); } };
    try { tg?.onEvent?.('deactivated', run.tgDeactivated); tg?.onEvent?.('activated', run.tgActivated); } catch (_) {}
    run.resize = () => sizeCanvas();
    window.addEventListener('resize', run.resize);
  }

  /* Freeze the run where it is: the audio clock is suspended (or the page
     clock remembered), frames and the band stop, taps are ignored. */
  function pauseRun(label, reason) {
    if (!run || run.paused || run.finishing) return;
    run.pausedSong = songMs();
    run.paused = true; run.active = false; run.pauseReason = reason || 'ad';
    run.pauseAt = performance.now();
    run.ui.count.textContent = '';
    cancelAnimationFrame(run.raf); clearInterval(run.schedTimer);
    Sound.stop();
    const ctx = Sound.ctx;
    if (run.useAudio && ctx) { try { ctx.suspend().catch(() => {}); } catch (_) {} }
    const ov = run.stage.querySelector('[data-pls-pause]');
    ov.hidden = false;
    ov.classList.remove('counting');
    ov.querySelector('[data-pls-pause-text]').textContent = label || 'Loading ad…';
    ov.querySelector('[data-pls-pause-sub]').textContent = 'The run is paused';
  }

  /* Full seconds: an ad gets ten; returning from the background gets three. */
  async function resumeRun(seconds) {
    if (!run || !run.paused || run.resuming) return;
    if (seconds) run.resumeSeconds = seconds;
    if (inactive() || run.powerBusy) return;
    const current = run;
    const generation = current.resumeGeneration = (current.resumeGeneration || 0) + 1;
    current.resuming = true;
    const ov = current.stage.querySelector('[data-pls-pause]');
    const text = ov.querySelector('[data-pls-pause-text]');
    ov.querySelector('[data-pls-pause-sub]').textContent = 'Get ready';
    ov.classList.add('counting');
    for (let n = current.resumeSeconds || 3; n > 0; n--) {
      if (run !== current || current.resumeGeneration !== generation) return;
      if (inactive()) { current.resuming = false; ov.classList.remove('counting'); text.textContent = 'Paused'; return; }
      text.textContent = String(n); await sleep(1000);
    }
    if (run !== current || current.resumeGeneration !== generation) return;
    if (inactive()) { current.resuming = false; ov.classList.remove('counting'); text.textContent = 'Paused'; return; }
    const ctx = Sound.ctx;
    if (current.useAudio && ctx) {
      try { await Promise.race([ctx.resume(), sleep(400)]); } catch (_) {}
      if (run !== current || current.resumeGeneration !== generation) return;
      if (inactive()) { current.resuming = false; ctx.suspend().catch(() => {}); return; }
      // Audio refused to come back: carry on, silently, on the page clock.
      if (ctx.state !== 'running') current.useAudio = false;
      else current.t0 = ctx.currentTime - (current.pausedSong + (ctx.outputLatency || ctx.baseLatency || 0) * 1000) / 1000;
    }
    current.perf0 = performance.now() - current.pausedSong;
    current.scheduledUntil = Math.ceil((current.pausedSong - 2800) * current.bpm / 30000);
    current.melodyCursor = current.notes.findIndex(([ms]) => ms >= current.pausedSong);
    if (current.melodyCursor < 0) current.melodyCursor = current.notes.length;
    current.paused = false; current.active = true; current.resuming = false; current.pauseReason = ''; current.resumeSeconds = 0;
    ov.hidden = true; ov.classList.remove('counting');
    if (current.useAudio) { scheduleAhead(); current.schedTimer = setInterval(scheduleAhead, 50); }
    current.raf = requestAnimationFrame(frame);
  }

  /* Power-up: pause through the ad, then give ten full seconds to get ready. */
  async function usePower(power, btn) {
    if (!run || !run.active || run.paused || run.powerBusy || run.finishing) return;
    if (btn.classList.contains('on') || btn.classList.contains('cool')) return;
    const at = Math.max(0, Math.round(songMs()));
    if (at > run.durationMs - (power === 'boost' ? 5000 : 8000)) { H.toast('Too late in this run — use it early next time.', 'error'); return; }
    if (!window.HearnifyAds?.enabled) { H.toast('Reward ads need the connected database.', 'error'); return; }
    run.powerBusy = true;
    const current = run;
    pauseRun('Checking power-up…', 'ad');
    const body = { operation: 'power', run_id: run.id, power, at_ms: at, placement: 'pulse_power' };
    // Preflight uses the frozen song time, so a slow ad lookup cannot lose notes.
    let pre = null;
    try { pre = await H.api('pulse', { method: 'POST', body }); }
    catch (error) { if (run === current) { run.powerBusy = false; if (error.message) H.toast(error.message, 'error'); resumeRun(3); } return; }
    if (run !== current) return;
    if (pre?.ads_cooldown || pre?.ads_exhausted) {
      run.powerBusy = false;
      if (pre.ads_exhausted) H.toast(pre.msg || 'No more reward ads today.', 'error');
      else coolButton(btn, Number(pre.seconds_left || 30));
      resumeRun(3);
      return;
    }
    if (pre?.active) { applyPower(power, btn, pre, at); run.powerBusy = false; resumeRun(3); return; }
    run.stage.querySelector('[data-pls-pause-text]').textContent = 'Loading ad…';
    try {
      const r = await window.HearnifyAds.earn('pulse', body);
      if (run !== current) return;
      if (r?.ads_exhausted || r?.ads_cooldown) {
        if (r.ads_cooldown) coolButton(btn, Number(r.seconds_left || 30));
        else H.toast(r.msg || 'No reward ads right now. Try again in a moment.', 'error');
      } else if (r?.active) applyPower(power, btn, r, at);
    } catch (error) {
      if (run === current && error.code !== 'ALREADY_COLLECTED' && error.message) H.toast(error.message, 'error');
    } finally {
      if (run === current) { run.powerBusy = false; resumeRun(10); }
    }
  }
  function applyPower(power, btn, r, at) {
    btn.classList.add('on'); btn.disabled = true;
    if (power === 'boost') { run.boost = true; run.boostMult = Number(r.boost_mult || run.powers.boost_mult || 2); updateScore(); hud(songMs()); showJudge({ label: 'BOOST ON', color: '#ffd23f' }, true); }
    else { run.shieldMs = Number(r.shield_ms ?? at); run.shieldLeft = Number(r.shield_misses || 5); paintShield(); showJudge({ label: 'SHIELD ON', color: '#7ce0ff' }, true); }
    H.haptic('success');
  }
  /* A button the per-player ad pace has paused: it shows the wait, then
     comes back by itself. Works for power-ups, Collect, +1 run, Tour chests. */
  function coolButton(btn, secs) {
    if (!btn || btn.dataset.cooling) return;
    let left = Math.max(1, Math.ceil(secs));
    btn.dataset.cooling = '1';
    btn.classList.add('cool');
    btn.disabled = true;
    const tag = document.createElement('i');
    tag.className = 'cool-tag';
    btn.append(tag);
    const paint = () => { tag.textContent = `${left}s`; };
    paint();
    const t = setInterval(() => {
      left -= 1;
      if (left > 0 && document.body.contains(btn)) { paint(); return; }
      clearInterval(t);
      tag.remove(); btn.classList.remove('cool'); delete btn.dataset.cooling;
      btn.disabled = false;
    }, 1000);
  }

  function paintShield() {
    const el = run && run.stage.querySelector('[data-pls-shield]');
    if (el) el.textContent = num(Math.max(0, run.shieldLeft));
    const b = run && run.stage.querySelector('.pls-power.shield');
    if (b) b.classList.toggle('spent', run.shieldMs !== null && run.shieldLeft <= 0);
  }

  function judgeTap(lane, at) {
    const w = run.window, notes = run.notes;
    let best = -1, bestAbs = 1e9;
    // Notes are time-ordered: only look at the ones near the tap.
    for (let i = 0; i < notes.length; i++) {
      const d = at - notes[i][0];
      if (d > w.good) continue;
      if (d < -w.good) break;
      if (notes[i][1] !== lane || run.judged[i] !== 0) continue;
      if (Math.abs(d) < bestAbs) { bestAbs = Math.abs(d); best = i; }
    }
    if (best < 0) { Sound.thud(); return; }
    const delta = Math.round(at - notes[best][0]);
    const j = Math.abs(delta) <= w.perfect ? 3 : 1;
    run.judged[best] = j;
    run.hits.push([best, delta]);
    run.counts[j]++;
    run.combo++; run.maxCombo = Math.max(run.maxCombo, run.combo);
    run.units += j === 3 ? 100 : run.goodWeight;
    updateScore();
    hud(at); // Immediate input feedback, independent of the next animation frame.
    run.flash[lane] = 1;
    burst(lane, LANE_COLORS[lane], j);
    showJudge(JUDGE[3 - j]);
    Sound.pluck(chordAt(notes[best][0]).lanes[lane] * run.transpose, j === 3 ? 1 : 0.6);
    if (run.combo > 0 && run.combo % 25 === 0) { showJudge({ label: `${run.combo} COMBO`, color: '#ffffff' }, true); H.haptic('light'); }
  }

  function updateScore() {
    run.score = Math.floor(run.scoreUnit * run.units / Math.max(1, run.notes.length * 100)) * (run.boost ? run.boostMult || 2 : 1);
    if (run.score >= 1000 && !run.giftPrompted && !run.giftCheckPending && !run.powerBusy && !run.finishing) {
      requestScoreGift();
    }
  }

  async function requestScoreGift() {
    if (!run || run.giftCheckPending || run.giftPrompted || run.finishing) return;
    const current = run;
    current.giftCheckPending = true;
    pauseRun('Checking your score gift…', 'gift');
    try {
      const gift = await H.api('pulse', { method: 'POST', body: { operation: 'gift_offer', run_id: current.id, hits: current.hits } });
      if (run !== current) return;
      current.giftPrompted = true;
      if (gift.status === 'offered' && gift.offered) showScoreGift(gift.points);
      else resumeRun(3);
    } catch (error) {
      if (run !== current) return;
      if (error.code !== 'PULSE_GIFT_LOCKED') H.toast(error.message || 'The gift could not load. Keep playing.', 'error');
      // A shield can briefly make the client score lead the server score. Let
      // play continue and retry on the next score change.
      current.giftCheckPending = false;
      resumeRun(1);
    }
  }

  function showScoreGift(points) {
    if (!run) return;
    const current = run;
    current.giftModalOpen = true;
    const gift = document.createElement('section');
    gift.className = 'pls-gift-modal';
    gift.setAttribute('role', 'dialog');
    gift.setAttribute('aria-modal', 'true');
    gift.setAttribute('aria-label', 'Pulse score gift');
    gift.innerHTML = `<span class="pls-gift-icon">${H.icon('gift')}</span>
      <small>PULSE GIFT</small><h2>Nice rhythm!</h2>
      <p>You reached 1,000 score. Claim your random gift of <b>+${num(points)} Points</b>.</p>
      <button type="button" class="pls-btn primary" data-gift-claim>${AD}<span>Watch ad to claim</span><b>+${num(points)}</b>${H.icon('points')}</button>
      <button type="button" class="pls-btn ghost" data-gift-skip>Give up this gift</button>`;
    current.stage.append(gift);
    const claim = gift.querySelector('[data-gift-claim]');
    const skip = gift.querySelector('[data-gift-skip]');
    claim.onclick = async () => {
      if (claim.disabled) return;
      if (!window.HearnifyAds?.enabled) { H.toast('Reward ads need the connected database.', 'error'); return; }
      claim.disabled = true;
      skip.disabled = true;
      claim.querySelector('span').textContent = 'Loading ad…';
      try {
        const result = await window.HearnifyAds.earn('pulse', { operation: 'gift_claim', run_id: current.id, placement: 'pulse_score_gift' });
        if (result?.ads_exhausted || result?.ads_cooldown) {
          if (result.ads_cooldown) coolButton(claim, Number(result.seconds_left || 30));
          else { H.toast(result.msg || 'No reward ads right now.', 'error'); claim.disabled = false; }
          skip.disabled = false; claim.querySelector('span').textContent = 'Watch ad to claim';
          return;
        }
        gift.remove();
        current.giftModalOpen = false;
        if (Number(result.points_awarded) > 0) H.toast(`Pulse gift claimed: +${num(result.points_awarded)} Points`, 'success');
        else H.toast('Pulse gift already claimed.', 'success');
        H.haptic('success');
        H.refresh().catch(() => {});
        cacheClear();
        resumeRun(3);
      } catch (error) {
        if (run !== current) return;
        H.toast(error.message || 'The gift was not claimed. You can try again.', 'error');
        claim.disabled = false; skip.disabled = false; claim.querySelector('span').textContent = 'Watch ad to claim';
      }
    };
    skip.onclick = async () => {
      if (skip.disabled) return;
      claim.disabled = true; skip.disabled = true;
      try { await H.api('pulse', { method: 'POST', body: { operation: 'gift_decline', run_id: current.id } }); }
      catch (error) {
        H.toast(error.message || 'Could not save the choice. Please try again.', 'error');
        claim.disabled = false; skip.disabled = false;
        return;
      }
      if (run !== current) return;
      gift.remove();
      current.giftModalOpen = false;
      H.toast('Gift skipped. Pulse resumes in 3 seconds.');
      resumeRun(3);
    };
  }

  function showJudge(j, big) {
    const el = run.ui.judge;
    el.textContent = j.label; el.style.color = j.color;
    el.classList.toggle('big', !!big);
    el.getAnimations().forEach((a) => a.cancel());
    el.animate([{ opacity: 0, transform: 'translateY(7px) scale(.94)' }, { opacity: 1, transform: 'translateY(0) scale(1)', offset: .2 }, { opacity: 0, transform: 'translateY(-12px)' }], { duration: 550 });
  }

  function burst(lane, color, j) {
    const x = (lane + 0.5) / 4, n = j === 3 ? 10 : 6;
    for (let i = 0; i < n; i++) {
      const a = (Math.PI * 2 * i) / n + Math.random() * 0.4;
      run.particles.push({ x, y: 0, vx: Math.cos(a) * (0.0012 + Math.random() * 0.0016), vy: Math.sin(a) * (0.0018 + Math.random() * 0.002) - 0.002, life: 1, color });
    }
  }

  function frame() {
    if (!run || !run.active || run.paused) return;
    const now = songMs();
    // Every note past its window, never hit, is a miss. A live SHIELD keeps
    // the combo for its misses — the same rule PulseService::score() applies.
    const w = run.window;
    for (let i = run.missCursor; i < run.notes.length; i++) {
      if (run.notes[i][0] > now - w.good) break;
      run.missCursor = i + 1;
      if (run.judged[i] !== 0) continue;
      run.judged[i] = -1; run.counts[0]++;
      if (run.shieldLeft > 0 && run.shieldMs !== null && run.notes[i][0] >= run.shieldMs) {
        run.shieldLeft--; run.units += run.goodWeight; updateScore(); paintShield();
        showJudge({ label: 'SHIELD · GOOD', color: '#7ce0ff' }); continue;
      }
      if (run.combo >= 10) showJudge({ label: 'MISS', color: '#8b93a8' });
      run.combo = 0;
    }
    draw(now);
    hud(now);
    if (now >= run.durationMs) { finishRun(); return; }
    run.raf = requestAnimationFrame(frame);
  }

  function hud(now) {
    const st = run.stage;
    const left = Math.max(0, Math.ceil((run.durationMs - Math.max(0, now)) / 1000));
    const timeText = String(Math.min(Math.round(run.durationMs / 1000), left));
    if (run.ui.time.textContent !== timeText) run.ui.time.textContent = timeText;
    const ring = run.ui.ring, c = 2 * Math.PI * 19;
    ring.style.strokeDasharray = `${c}`;
    ring.style.strokeDashoffset = `${c * Math.min(1, Math.max(0, now) / run.durationMs)}`;
    if (run.lastScore !== run.score) { run.ui.score.textContent = num(run.score); run.lastScore = run.score; }
    const combo = run.ui.combo;
    if (run.lastCombo !== run.combo) { combo.textContent = num(run.combo); run.lastCombo = run.combo; }
    combo.parentElement.classList.toggle('hot', run.combo >= 25);
  }

  function draw(now) {
    const g = run.g, dpr = run.dpr || 1, W = run.w, Hh = run.h;
    if (!g || !W || !Hh) return;
    g.setTransform(dpr, 0, 0, dpr, 0, 0);
    g.clearRect(0, 0, W, Hh);
    const lineY = Hh - 24, laneW = W / 4;
    // Beat glow: one soft pulse per beat.
    const beatMs = 60000 / run.bpm, beat = Math.floor((now - 2800) / beatMs);
    if (beat !== run.lastBeat && now >= 2800) { run.lastBeat = beat; run.beatGlow = 1; }
    run.beatGlow *= 0.9;
    for (let l = 0; l < 4; l++) {
      const x = l * laneW;
      const grad = g.createLinearGradient(0, 0, 0, Hh);
      grad.addColorStop(0, 'rgba(255,255,255,0)');
      grad.addColorStop(1, hexA(LANE_COLORS[l], 0.08 + 0.1 * run.beatGlow + 0.25 * run.flash[l]));
      g.fillStyle = grad; g.fillRect(x + 3, 0, laneW - 6, Hh);
      g.strokeStyle = hexA(LANE_COLORS[l], .5 + .5 * run.flash[l]); g.lineWidth = 2;
      roundRect(g, x + laneW * .18, lineY - 12, laneW * .64, 24, 8); g.stroke();
      run.flash[l] *= 0.86;
      if (l) { g.fillStyle = 'rgba(255,255,255,.06)'; g.fillRect(x - 0.5, 0, 1, Hh); }
    }
    // The line (gold while a Boost is on).
    g.fillStyle = run.boost ? `rgba(255,210,63,${0.55 + 0.35 * run.beatGlow})` : `rgba(255,255,255,${0.35 + 0.35 * run.beatGlow})`;
    g.fillRect(8, lineY - 1.5, W - 16, 3);
    // Notes on screen.
    const r = Math.min(laneW * 0.23, 22);
    while (run.drawCursor < run.notes.length && run.notes[run.drawCursor][0] < now - 260) run.drawCursor++;
    for (let i = run.drawCursor; i < run.notes.length; i++) {
      const [t, lane] = run.notes[i];
      const dt = t - now;
      if (dt > APPROACH_MS) break;
      if (run.judged[i] > 0) continue;
      if (dt < -260) continue;
      const y = lineY - (dt / APPROACH_MS) * lineY;
      const x = (lane + 0.5) * laneW;
      const missed = run.judged[i] < 0;
      g.save();
      g.globalAlpha = missed ? 0.25 : 1;
      g.shadowColor = LANE_COLORS[lane]; g.shadowBlur = missed ? 0 : 8;
      g.fillStyle = LANE_COLORS[lane];
      roundRect(g, x - r * 1.35, y - r * 0.55, r * 2.7, r * 1.1, r * 0.55); g.fill();
      g.shadowBlur = 0; g.fillStyle = 'rgba(255,255,255,.85)';
      roundRect(g, x - r * 0.9, y - r * 0.18, r * 1.8, r * 0.36, r * 0.18); g.fill();
      g.restore();
    }
    // Particles from hits.
    run.particles = run.particles.filter((p) => p.life > 0.02);
    for (const p of run.particles) {
      p.x += p.vx * 16; p.y += p.vy * 16; p.vy += 0.00012 * 16; p.life *= 0.9;
      g.globalAlpha = p.life; g.fillStyle = p.color;
      g.beginPath(); g.arc(p.x * W, lineY + p.y * Hh, 3.2 * p.life + 1, 0, Math.PI * 2); g.fill();
    }
    g.globalAlpha = 1;
  }
  function roundRect(g, x, y, w, h, r) {
    g.beginPath(); g.moveTo(x + r, y); g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r);
    g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath();
  }
  function hexA(hex, a) {
    const n = parseInt(hex.slice(1), 16);
    return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${Math.max(0, Math.min(1, a))})`;
  }

  function stopRun() {
    if (!run) return;
    run.active = false;
    clearInterval(run.schedTimer);
    cancelAnimationFrame(run.raf);
    Sound.stop();
    document.removeEventListener('keydown', run.keys);
    document.removeEventListener('visibilitychange', run.vis);
    window.removeEventListener('resize', run.resize);
    try { run.tg?.offEvent?.('deactivated', run.tgDeactivated); run.tg?.offEvent?.('activated', run.tgActivated); } catch (_) {}
  }

  function closeStage() {
    const host = run && run.host;
    stopRun();
    run = null;
    document.body.classList.remove('pls-on');
    try { const ctx = Sound.ctx; if (ctx && ctx.state === 'suspended') ctx.resume().catch(() => {}); } catch (_) {}
    if (host) { host.classList.remove('open'); setTimeout(() => host.remove(), 260); }
    loadState(true);
  }

  async function quitRun() {
    if (!run || run.quitting || run.powerBusy) return;
    // On the results screen × only closes it: the run stays collectable from
    // the lobby for 30 minutes ('Your last run is waiting').
    if (run.finishing) { closeStage(); return; }
    const wasActive = run.active;
    if (wasActive) pauseRun('Paused', 'quit');
    if ((wasActive || run.paused) && !(await ask('Quit this run? It costs 1 energy and will not count toward Pulse missions.'))) { if (run && run.pauseReason === 'quit') resumeRun(); return; }
    run.quitting = true;
    const id = run.id;
    closeStage();
    try {
      const result = await H.api('pulse', { method: 'POST', body: { operation: 'skip', run_id: id } });
      if (result.state) { state = result.state; stateAt = Date.now(); paintButton(state); }
      H.refresh().catch(() => {});
    } catch (_) {}
  }

  async function finishRun() {
    if (!run || run.finishing) return;
    run.finishing = true;
    stopRun();
    $$('[data-pls-power]', run.stage).forEach((b) => { b.disabled = true; });
    const res = run.stage.querySelector('[data-pls-results]');
    res.hidden = false;
    res.innerHTML = '<div class="pls-wait"><i></i><b>Scoring your run…</b></div>';
    let data = null;
    for (const wait of [0, 1500, 3500]) {
      if (wait) await sleep(wait);
      try { data = await H.api('pulse', { method: 'POST', body: { operation: 'finish', run_id: run.id, hits: run.hits } }); break; }
      catch (error) { if (error.code && error.code !== 'SERVER_ERROR' && error.code !== 'DATABASE_UNAVAILABLE') { res.innerHTML = `<div class="pls-wait"><b>${esc(error.message)}</b><button type="button" class="pls-btn ghost" data-pls-done>Close</button></div>`; res.querySelector('[data-pls-done]').onclick = closeStage; return; } }
    }
    if (!data) { res.innerHTML = '<div class="pls-wait"><b>We could not score that run. Check your connection.</b><button type="button" class="pls-btn ghost" data-pls-done>Close</button></div>'; res.querySelector('[data-pls-done]').onclick = closeStage; return; }
    state = data.state || state; stateAt = Date.now(); paintButton(state);
    H.refresh().catch(() => {});
    H.haptic('success');
    paintResults(res, data);
  }

  /* The results: grade, the earned reward (Boost shown when on), the score
     and the tally. The reward follows the score; no caps are shown. */
  function paintResults(res, d) {
    const prof = d.state?.profile || {};
    const lv = prof.level || {};
    const nextXp = lv.next ? Number(lv.next) : null, xpNow = Number(lv.xp || 0);
    const xpAfter = xpNow + Number(d.xp || 0);
    const pctAfter = nextXp ? Math.min(100, Math.round(((xpAfter - Number(lv.floor || 0)) / Math.max(1, nextXp - Number(lv.floor || 0))) * 100)) : 100;
    const boosted = !!d.boost;
    // Hearn Cash rides with every collected run (the earned amount only, never a range).
    const cash = Number(d.reward_cash || 0);
    const cashLine = cash > 0 ? `<span class="pls-res-cash">${H.icon('cash')}<b>+${H.rewardAmount('cash', cash)}</b></span>` : '';
    res.innerHTML = `
      <div class="pls-res-card">
        <div class="pls-res-head">
          <div class="pls-grade g-${esc(d.grade)}"><b>${esc(d.grade)}</b><small>${num(d.accuracy)}%</small></div>
          <div class="pls-res-reward"><small>REWARD</small><b>+${num(d.reward_points)}</b>${H.icon('points')}${boosted ? `<em>${svg('bolt')}×${num(d.boost_mult || 2)}</em>` : ''}${cashLine}</div>
        </div>
        <p class="pv-cap">${d.miss === 0 ? 'Every beat caught. Beautiful run.' : 'Keep finding your rhythm.'}</p>
        <div class="pls-res-score"><small>SCORE</small><b>${num(d.score)}</b>${d.ranked === false ? '<em>not ranked</em>' : `<em class="ok">${svg('trophy')}weekly rank</em>`}</div>
        <div class="pls-res-row">
          <span class="p"><b>${num(d.perfect)}</b><small>Perfect</small></span>
          <span class="o"><b>${num(d.good)}</b><small>Good</small></span>
          <span class="m"><b>${num(d.miss)}</b><small>Miss</small></span>
          <span class="c"><b>${num(d.max_combo)}</b><small>Combo</small></span>
        </div>
        <div class="pls-xp"><span>Lv ${num(lv.level || 1)}</span><div class="pls-xp-bar"><i style="width:${pctAfter}%"></i></div><b>+${num(d.xp)} XP</b></div>
        <button type="button" class="pls-btn primary" data-pls-claim>${AD}<span>Collect</span><b>+${num(d.reward_points)}</b>${H.icon('points')}${cash > 0 ? `<b class="pls-btn-cash">+${H.rewardAmount('cash', cash)}</b>${H.icon('cash')}` : ''}</button>
        <button type="button" class="pls-btn ghost" data-pls-skip>Skip reward</button>
        <p class="pls-res-note">Finished runs count for daily and weekly missions, even if you skip the reward. Collect for Points, rankings and XP.</p>
      </div>`;
    const claimBtn = res.querySelector('[data-pls-claim]');
    claimBtn.onclick = () => collect(d, claimBtn, res);
    res.querySelector('[data-pls-skip]').onclick = async () => {
      if (!(await ask('Give up the Points, XP and ranking credit? This finished run will still count toward Pulse missions.'))) return;
      try {
        const result = await H.api('pulse', { method: 'POST', body: { operation: 'skip', run_id: d.run_id } });
        state = result.state || state; stateAt = Date.now(); paintButton(state);
        H.refresh().catch(() => {});
      } catch (error) { H.toast(error.message || 'Could not skip the reward.', 'error'); return; }
      closeStage();
    };
  }

  async function collect(d, btn, res) {
    if (btn.disabled) return;
    if (!window.HearnifyAds?.enabled) { H.toast('Reward ads need the connected database.', 'error'); return; }
    btn.disabled = true;
    const label = btn.querySelector('span'); const was = label.textContent;
    label.textContent = 'Loading ad…';
    try {
      const r = await window.HearnifyAds.earn('pulse', { operation: 'claim', run_id: d.run_id, placement: 'pulse_claim' });
      if (r?.ads_exhausted || r?.ads_cooldown) { label.textContent = was; btn.disabled = false; if (r.ads_cooldown) coolButton(btn, Number(r.seconds_left || 30)); else H.toast(r.msg || 'No reward ads right now.', 'error'); return; }
      H.haptic('success');
      celebrate(res, r);
      H.refresh().catch(() => {});
      cacheClear();
    } catch (error) {
      if (error.code === 'ALREADY_COLLECTED') { closeStage(); return; }
      H.toast(error.message, 'error');
      label.textContent = was; btn.disabled = false;
    }
  }

  function celebrate(res, r) {
    const left = Number(r.state?.daily?.left ?? 0);
    const extraLeft = Number(r.state?.extra?.left ?? 0);
    const ups = r.level_ups || [];
    res.innerHTML = `<div class="pls-res-card done">
      <div class="pls-confetti" aria-hidden="true">${Array.from({ length: 18 }, (_, i) => `<i style="--i:${i}"></i>`).join('')}</div>
      <span class="pls-done-coin">${H.icon('points')}</span>
      <b class="pls-done-amt">+${num(r.points_awarded)}</b>
      ${Number(r.cash_awarded) > 0 ? `<span class="pls-done-cash">${H.icon('cash')}<b>+${H.rewardAmount('cash', r.cash_awarded)}</b><small>Hearn Cash</small></span>` : ''}
      ${Number(r.hc_minutes) > 0 ? `<span class="pls-done-cash"><span class="hc-min"><b>+${num(r.hc_minutes)} min</b>${H.icon('cash')}</span><small>Hearn Cash running · claim it on the player</small></span>` : ''}
      <small class="pls-done-sub">+${num(r.xp)} XP${r.boosted ? ' · boosted' : ''}</small>
      ${ups.map((u) => `<div class="pls-levelup">${H.icon('pulse')}<b>Level ${num(u.level)} · ${esc(u.title)}</b>${u.points > 0 ? `<em>+${num(u.points)}</em>` : ''}</div>`).join('')}
      <div class="pls-done-actions">
        ${left > 0 ? `<button type="button" class="pls-btn primary" data-pls-again>${H.icon('pulse')}<span>Play again</span><em>${num(left)} left</em></button>`
          : extraLeft > 0 ? `<button type="button" class="pls-btn primary" data-pls-extra>${AD}<span>One more run</span><em>+1</em></button>` : ''}
        <button type="button" class="pls-btn ghost" data-pls-done>Done</button>
      </div></div>`;
    res.querySelector('[data-pls-done]').onclick = closeStage;
    const again = res.querySelector('[data-pls-again]');
    if (again) again.onclick = () => { closeStage(); setTimeout(startRun, 320); };
    const extra = res.querySelector('[data-pls-extra]');
    if (extra) extra.onclick = async () => { if (await buyExtraRun(extra)) { closeStage(); setTimeout(startRun, 320); } };
  }

  /* +1 run for one ad, once today's runs are used. */
  async function buyExtraRun(btn) {
    if (!window.HearnifyAds?.enabled) { H.toast('Reward ads need the connected database.', 'error'); return false; }
    if (btn) btn.disabled = true;
    const label = btn && btn.querySelector('span'); const was = label ? label.textContent : '';
    if (label) label.textContent = 'Loading ad…';
    try {
      const r = await window.HearnifyAds.earn('pulse', { operation: 'extra', placement: 'pulse_extra' });
      if (r?.ads_exhausted || r?.ads_cooldown) { if (r.ads_cooldown && btn) setTimeout(() => coolButton(btn, Number(r.seconds_left || 30)), 0); else H.toast(r.msg || 'No reward ads right now.', 'error'); return false; }
      if (r?.granted) { H.toast('+1 run unlocked — go!', 'success'); H.haptic('success'); state = r.state || state; paintButton(state); return true; }
      return false;
    } catch (error) {
      if (error.code !== 'ALREADY_COLLECTED' && error.message) H.toast(error.message, 'error');
      return false;
    } finally { if (btn) { btn.disabled = false; if (label) label.textContent = was; } }
  }

  /* ── 4. The Pulse lobby (sheet) ────────────────────────────────────────── */
  let state = null, stateAt = 0;
  async function loadState(force) {
    if (!force && state && Date.now() - stateAt < 20000) return state;
    try { state = await H.api('pulse'); stateAt = Date.now(); paintButton(state); } catch (_) {}
    return state;
  }

  /* The home Pulse card: runs left today, and a dot when a run waits. */
  function paintButton(s) {
    const left = $('#pulseLeft'), dot = $('.pulse-launch .pulse-dot');
    if (!s || !s.enabled) { if (left) left.hidden = true; if (dot) dot.hidden = true; return; }
    const n = Number((s.daily && s.daily.left) ?? s.left ?? 0);
    if (left) { left.hidden = false; left.textContent = n > 0 ? String(n) : '+1'; left.classList.toggle('out', n < 1); }
    if (dot) dot.hidden = !(s.open_run);
  }

  function levelRing(lv) {
    const pct = Math.max(0, Math.min(100, Number(lv.percent || 0))), c = 2 * Math.PI * 26;
    return `<span class="pl-ring"><svg viewBox="0 0 60 60"><circle cx="30" cy="30" r="26" class="trk"/><circle cx="30" cy="30" r="26" class="val" style="stroke-dasharray:${c};stroke-dashoffset:${c * (1 - pct / 100)}"/></svg><b>${num(lv.level || 1)}</b></span>`;
  }

  function renderLobby(ctx) {
    ctx.title.textContent = 'Pulse';
    ctx.eyebrow.textContent = '60-SECOND RHYTHM';
    ctx.body.innerHTML = '<div class="empty-library"><span>◌</span><h2>Loading…</h2></div>';
    loadState(true).then((s) => {
      if (!s || !s.enabled) { ctx.body.innerHTML = '<div class="empty-library"><span>◌</span><h2>Pulse is taking a break</h2><p>Come back soon.</p></div>'; return; }
      const p = s.profile || {}, lv = p.level || {};
      const max = Number(s.daily.max || 0), used = Number(s.daily.used || 0), left = Number(s.daily.left || 0);
      const extraLeft = Number(s.extra?.left || 0);
      const energy = s.energy || {}, energyMax = Math.max(1, Number(energy.max || 15));
      const energyNow = Math.max(0, Math.min(energyMax, Number(energy.energy || 0)));
      const energyPct = Math.round(energyNow / energyMax * 100);
      const dots = Array.from({ length: Math.min(max, 16) }, (_, i) => `<i class="${i < used ? 'used' : ''}${i >= Number(s.daily.base || max) ? ' bonus' : ''}"></i>`).join('');
      const ladder = (s.invite_ladder || []).slice(0, 3);
      const open = s.open_run;
      const pw = s.powers || {};
      const startBtn = left > 0
        ? energyNow > 0
          ? `<button type="button" class="pl-start" data-pl-start><span class="pl-start-ico">${svg('play')}</span><span><b>Start</b><small>${num(s.duration)} s · costs 1 energy</small></span></button>`
          : `<button type="button" class="pl-start" data-pl-energy><span class="pl-start-ico">${svg('plus')}</span><span><b>Pulse energy is empty</b><small>Wait for regeneration or open Energy</small></span><em>${num(energyNow)}/${num(energyMax)}</em></button>`
        : extraLeft > 0
          ? energyNow > 0
            ? `<button type="button" class="pl-start extra" data-pl-extra>${AD}<span><b>One more run</b><small>Today's runs are done · costs 1 energy</small></span><em>+1</em></button>`
            : `<button type="button" class="pl-start" data-pl-energy><span class="pl-start-ico">${svg('plus')}</span><span><b>Pulse energy is empty</b><small>Open Energy before buying another run</small></span><em>0/${num(energyMax)}</em></button>`
          : `<button type="button" class="pl-start" disabled><span class="pl-start-ico">${svg('check')}</span><span><b>Come back tomorrow</b><small>Every available run is complete</small></span></button>`;
      ctx.body.innerHTML = `
        <section class="pl-hero">
          ${levelRing(lv)}
          <div class="pl-hero-copy"><small>PULSE LEVEL</small><b>${esc(lv.title || 'Listener')}</b>
            <div class="pl-xp"><i style="width:${Math.max(3, Number(lv.percent || 0))}%"></i></div>
            <em>${lv.next ? `${num(lv.xp)} / ${num(lv.next)} XP` : `${num(lv.xp)} XP · max level`}</em></div>
          <div class="pl-best"><span>${H.icon('points')}<b>${H.waizCompact(p.best_score || 0)}</b><small>best</small></span><span>${svg('bolt')}<b>${num(p.best_combo || 0)}</b><small>combo</small></span></div>
        </section>
        <section class="pl-energy" aria-label="Listening energy">
          <div class="pl-energy-head"><span><b>Listening energy</b><small>One minute per Pulse run</small></span><em>${num(energyNow)}/${num(energyMax)}</em></div>
          <div class="pl-energy-track"><i style="width:${energyPct}%"></i></div>
          <div class="pl-energy-foot"><small>${energyNow >= energyMax ? 'Full energy' : `Next minute in ${esc(energy.next_label || 'about 2h')}`}</small><button type="button" data-pl-energy>Energy options</button></div>
        </section>
        ${open ? `<button type="button" class="pl-open" data-pl-open>${H.icon('gift')}<span><b>Your last run is waiting</b><small>Grade ${esc(open.grade)} · collect within 30 min</small></span><em>+${num(open.reward_points)}${Number(open.reward_cash) > 0 ? `<br>+${H.rewardAmount('cash', open.reward_cash)}` : ''}</em></button>` : ''}
        ${startBtn}
        <div class="pl-dots" aria-label="${num(used)} of ${num(max)} runs completed today">${dots}</div>
        <section class="pl-card pl-how">
          <header><b>Find your rhythm</b><small>A fresh melody every run</small></header>
          <div class="pl-mini-lanes" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
          <p>Tap a pad as its note reaches the target. Close timing is Good; right on the beat is Perfect.</p>
        </section>
        ${(pw.boost || pw.shield) ? `<section class="pl-card pl-powers">
          <header><b>Power-ups</b><small>Tap during a run · the run pauses for the ad</small></header>
          <div>${pw.boost ? `<span class="pl-pw boost">${svg('bolt')}<b>Boost</b><small>score + points</small>${AD}</span>` : ''}${pw.shield ? `<span class="pl-pw shield">${svg('shield')}<b>Shield</b><small>misses still score</small>${AD}</span>` : ''}</div>
        </section>` : ''}
        <div class="pl-tiles">
          <button type="button" data-pl-rank>${svg('trophy')}<b>Rankings</b><small>Solo · Friends</small></button>
          <button type="button" data-pl-invite>${H.icon('invite')}<b>${ladder.length ? `Friend Lv ${num(ladder[0].level)}` : 'Invite'}</b><small>${ladder.length ? `+${num(ladder[0].points)} for you` : 'Grow together'}</small></button>
        </div>
        <details class="pl-levels"><summary>${H.icon('pulse')}<span>Levels & bonuses</span></summary>
          <div class="pl-level-list">${(s.levels || []).map((l) => `<span class="${Number(l.level) <= Number(lv.level || 1) ? 'got' : ''}"><b>Lv ${num(l.level)}</b><small>${esc(l.title)}</small><em>${l.reward_points > 0 ? `+${num(l.reward_points)}` : '—'}</em></span>`).join('')}</div>
          ${ladder.length ? `<p class="pl-ladder">${H.icon('invite')} ${ladder.map((r) => `<span>Friend reaches Lv ${num(r.level)} → +${num(r.points)}</span>`).join(' · ')}</p>` : ''}
        </details>`;
      const b = ctx.body;
      b.querySelector('[data-pl-start]')?.addEventListener('click', startRun);
      $$('[data-pl-energy]', b).forEach((button) => button.addEventListener('click', () => H.openModal('energy')));
      b.querySelector('[data-pl-extra]')?.addEventListener('click', async (e) => { if (await buyExtraRun(e.currentTarget)) startRun(); });
      b.querySelector('[data-pl-rank]')?.addEventListener('click', () => { H.closeModal(); H.navigate('rank'); });
      b.querySelector('[data-pl-invite]')?.addEventListener('click', () => H.openModal('invite'));
      b.querySelector('[data-pl-open]')?.addEventListener('click', () => openSavedRun(open));
    });
  }

  /* A finished run whose results screen was closed: collect it from the lobby. */
  function openSavedRun(open) {
    H.closeModal();
    const host = document.createElement('div');
    host.className = 'pls-layer';
    host.innerHTML = stageMarkup({});
    document.body.append(host);
    document.body.classList.add('pls-on');
    requestAnimationFrame(() => host.classList.add('open'));
    run = { id: open.run_id, host, stage: host.querySelector('.pls-stage'), canvas: host.querySelector('canvas'), active: false, finishing: true, paused: false, keys: () => {}, vis: () => {}, resize: () => {}, schedTimer: 0, raf: 0 };
    run.stage.querySelector('.pls-quit').onclick = () => closeStage();
    const res = run.stage.querySelector('[data-pls-results]');
    res.hidden = false;
    loadState(true).then((s) => paintResults(res, Object.assign({}, open, { state: s, ladder: s && s.ladder })));
  }

  /* ── 5. GIFT DROP ──────────────────────────────────────────────────────── */
  const Gift = {
    cfg: null, nextAt: 0, open: false, lastInput: Date.now(), timer: 0, bound: false,
    start(cfg) {
      this.cfg = cfg;
      if (!cfg || !cfg.enabled) return;
      if (!this.nextAt) this.nextAt = Date.now() + Math.max(15, Number(cfg.first_delay || 90)) * 1000;
      if (!this.bound) {
        this.bound = true;
        ['pointerdown', 'keydown', 'touchstart'].forEach((ev) => document.addEventListener(ev, () => { this.lastInput = Date.now(); }, { passive: true, capture: true }));
      }
      if (!this.timer) this.timer = setInterval(() => this.tick(), 12000);
    },
    busy() {
      return this.open || document.hidden || run || H.modalOpen || H.adBusy
        || !!document.querySelector('.wg-layer.open,.hr-prize-pop,.friend-table-layer,.company-popup,.pls-layer');
    },
    async tick() {
      if (!this.cfg || !this.cfg.enabled || Date.now() < this.nextAt || this.busy()) return;
      if (Date.now() - this.lastInput > 150000) return;   // nobody is looking
      this.nextAt = Date.now() + 60000;                    // one question at a time
      try {
        let st = await H.api('gift');
        if (!st.offer && st.eligible && !this.busy()) st = await H.api('gift', { method: 'POST', body: { operation: 'offer' } });
        if (st.offer && !this.busy()) { this.show(st.offer); return; }
        this.nextAt = Date.now() + Math.max(20, Number(st.retry_in || 300)) * 1000;
      } catch (_) { this.nextAt = Date.now() + 300000; }
    },
    show(offer) {
      this.open = true;
      const cash = Number(offer.cash_php || 0);
      const host = document.createElement('div');
      host.className = 'gd-layer';
      host.innerHTML = `<div class="gd-scrim"></div>
        <section class="gd-card" role="dialog" aria-modal="true" aria-label="Gift drop">
          <div class="gd-rays" aria-hidden="true"></div>
          <span class="gd-kicker">GIFT DROP</span>
          <div class="gd-box" aria-hidden="true">
            <svg viewBox="0 0 120 120"><defs><linearGradient id="gdA" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ff7ab6"/><stop offset="1" stop-color="#8b5cf6"/></linearGradient></defs>
              <g class="gd-lid"><rect x="18" y="34" width="84" height="20" rx="6" fill="url(#gdA)" stroke="#1d1530" stroke-width="3"/><rect x="54" y="34" width="12" height="20" fill="#ffd23f" stroke="#1d1530" stroke-width="3"/>
                <path d="M60 34c-6-12-22-16-24-7-2 8 14 8 24 7zm0 0c6-12 22-16 24-7 2 8-14 8-24 7z" fill="#ffd23f" stroke="#1d1530" stroke-width="3" stroke-linejoin="round"/></g>
              <rect x="24" y="54" width="72" height="50" rx="7" fill="url(#gdA)" stroke="#1d1530" stroke-width="3"/><rect x="54" y="54" width="12" height="50" fill="#ffd23f" stroke="#1d1530" stroke-width="3"/>
            </svg>
            <span class="gd-spark s1"></span><span class="gd-spark s2"></span><span class="gd-spark s3"></span>
          </div>
          <div class="gd-prize" data-gd-prize>
            <span>${H.icon('points')}<b>${num(offer.points_min)}–${num(offer.points_max)}</b></span>
            ${cash > 0 ? `<span class="cash">${H.icon('cash')}<b>${H.rewardAmount('cash', cash)}</b><small>chance</small></span>` : ''}
          </div>
          <small class="gd-timer" data-gd-timer></small>
          <button type="button" class="gd-claim" data-gd-claim>${AD}<span>Watch ad to claim</span></button>
          <button type="button" class="gd-skip" data-gd-skip>Give up</button>
        </section>`;
      document.body.append(host);
      requestAnimationFrame(() => host.classList.add('open'));
      H.haptic('medium');
      let left = Math.max(0, Number(offer.expires_in || 600));
      const timerEl = host.querySelector('[data-gd-timer]');
      const paint = () => { timerEl.textContent = `closes in ${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`; };
      paint();
      const t = setInterval(() => { left = Math.max(0, left - 1); paint(); if (!left) close(); }, 1000);
      const close = () => {
        clearInterval(t); this.open = false;
        host.classList.remove('open'); setTimeout(() => host.remove(), 280);
      };
      host.querySelector('.gd-scrim').onclick = () => { const c = host.querySelector('.gd-card'); c.classList.remove('nudge'); void c.offsetWidth; c.classList.add('nudge'); };
      host.querySelector('[data-gd-skip]').onclick = async () => {
        close();
        try { const r = await H.api('gift', { method: 'POST', body: { operation: 'decline', offer_id: offer.offer_id } }); this.nextAt = Date.now() + Math.max(60, Number(r.retry_in || 600)) * 1000; }
        catch (_) { this.nextAt = Date.now() + 600000; }
      };
      const claim = host.querySelector('[data-gd-claim]');
      claim.onclick = async () => {
        if (claim.disabled) return;
        if (!window.HearnifyAds?.enabled) { H.toast('Reward ads need the connected database.', 'error'); return; }
        claim.disabled = true;
        const label = claim.querySelector('span'); label.textContent = 'Loading ad…';
        try {
          const r = await window.HearnifyAds.earn('gift', { operation: 'claim', offer_id: offer.offer_id, placement: 'gift_claim' });
          if (r?.ads_exhausted || r?.ads_cooldown) { H.toast(r.msg || 'No reward ads right now.', 'error'); label.textContent = 'Watch ad to claim'; claim.disabled = false; return; }
          clearInterval(t);
          host.querySelector('.gd-card').classList.add('opened');
          host.querySelector('[data-gd-prize]').innerHTML = `<span class="won">${H.icon('points')}<b>+${num(r.points_awarded)}</b></span>${Number(r.cash_awarded) > 0 ? `<span class="won cash">${H.icon('cash')}<b>+${H.rewardAmount('cash', r.cash_awarded)}</b></span>` : ''}`;
          timerEl.textContent = 'Added to your balance';
          claim.hidden = true; host.querySelector('[data-gd-skip]').textContent = 'Nice!';
          host.querySelector('[data-gd-skip]').onclick = close;
          H.haptic('success');
          H.refresh().catch(() => {});
          this.nextAt = Date.now() + 300000;
        } catch (error) {
          if (error.code === 'ALREADY_COLLECTED') { close(); return; }
          H.toast(error.message, 'error'); label.textContent = 'Watch ad to claim'; claim.disabled = false;
        }
      };
    },
  };

  /* ── 6. RANKINGS — Pulse weekly: SOLO (open to all) · FRIENDS (invites) ── */
  const rk = { tab: null, cache: {} };
  function cacheClear() { rk.cache = {}; }
  function rkTab() {
    if (rk.tab) return rk.tab;
    // One board since 2026-10-19: the Friends (invite) ranking was retired (operator).
    return (rk.tab = 'solo');
  }
  function setRkTab(tab) {
    rk.tab = tab === 'friends' ? 'friends' : 'solo';
    try { localStorage.setItem('hf_rank_tab', rk.tab); } catch (_) {}
    H.haptic('light');
    paintRanking($('#rankHost'));
  }
  const prizeOf = (r) => (r ? { type: r.type, amount: r.amount, cash: r.cash } : null);

  async function paintRanking(host, opts = {}) {
    if (!host) return;
    const tab = rkTab(), cached = rk.cache[tab];
    if (cached) drawRanking(host, cached.data);
    else host.innerHTML = `${rankTop(null)}${rankTabs(tab, null)}${H.rankSkeleton()}`;
    bindRankTabs(host);
    if (!opts.force && cached && Date.now() - cached.at < 45000) return;
    try {
      const data = await H.api('ranking', { query: `?board=pulse_${tab}` });
      rk.cache[tab] = { data, at: Date.now() };
      if (rkTab() === tab) drawRanking(host, data);
      if (data.prizes && data.prizes.length) H.showRankPrizes(data.prizes);
    } catch (error) {
      if (cached) return;
      host.innerHTML = `${rankTop(null)}${rankTabs(tab, null)}<div class="hr-empty"><b>The ranking is taking a moment</b><small>${esc(error.message)}</small><button type="button" data-rk-retry>Try again</button></div>`;
      bindRankTabs(host);
      host.querySelector('[data-rk-retry]')?.addEventListener('click', () => paintRanking(host, { force: true }));
    }
  }

  function rankTop(data) {
    const p = (data && data.period) || {};
    return `<header class="rk-top">
      <div class="rk-title"><span class="rk-kicker">${svg('trophy', 'rk-k-ico')}PULSE · WEEKLY</span><h1>Rankings</h1>${p.label ? `<small>${esc(p.label)}</small>` : ''}</div>
      ${p.end_iso ? `<div class="rk-clock" data-rank-clock="${esc(p.end_iso)}" aria-label="Time left this week"></div>` : ''}
    </header>`;
  }
  function rankTabs(tab, data) {
    return ''; // Solo only — the Friends tab was retired (2026-10-19).
    const tabs = (data && data.tabs) || {};
    const btn = (key) => {
      const first = tabs[key] && tabs[key].first;
      const sub = key === 'solo' ? 'Open to all' : `Invite ${num((tabs.friends && tabs.friends.min_invites) || 2)}+ friends`;
      return `<button type="button" role="tab" class="rk-tab ${key}${tab === key ? ' on' : ''}" data-rk-tab="${key}" aria-selected="${tab === key}">
        <span class="rk-tab-ico">${svg(key)}</span><span class="rk-tab-copy"><b>${key === 'solo' ? 'Solo' : 'Friends'}</b><small>${sub}</small></span>
        ${first ? `<span class="rk-tab-prize">${H.rankPrize(first, 'hr-prize sm')}</span>` : ''}</button>`;
    };
    return `<div class="rk-tabs" role="tablist" aria-label="Rankings">${btn('solo')}${btn('friends')}</div>`;
  }
  function bindRankTabs(host) {
    $$('[data-rk-tab]', host).forEach((b) => { b.onclick = () => { if (b.dataset.rkTab !== rkTab()) setRkTab(b.dataset.rkTab); }; });
  }

  function drawRanking(host, data) {
    const tab = data.kind === 'friends' ? 'friends' : 'solo';
    if (data.enabled === false) {
      host.innerHTML = `${rankTop(data)}${rankTabs(tab, data)}<div class="hr-empty"><b>This board is taking a break</b><small>Pulse is still on — your runs keep counting for XP and tasks.</small></div>`;
      bindRankTabs(host); return;
    }
    const rows = data.rows || [], me = data.me || {}, rewards = data.rewards || [];
    const by = new Map(rows.map((r) => [Number(r.rank), r])), rw = new Map(rewards.map((r) => [Number(r.place), r]));
    const rowPrize = (r, fallback) => {
      const place = Number(r?.rank || fallback);
      const reward = rw.get(place) || (Number(r?.reward_rank) === place ? r.display_reward : null);
      // Add this place's ad-funded Points and Hearn Cash shares beside/onto its configured prize.
      const bonus = Number(r?.bonus || 0);
      const cashBonus = Number(r?.cash_bonus_php || 0);
      const basePrize = prizeOf(reward);
      const prize = basePrize || (cashBonus > 0 ? { type: 'points', amount: 0, cash: 0 } : null);
      const isPts = !!prize && (prize.type || 'points') === 'points';
      const adjusted = prize ? { ...prize, cash: Number(prize.cash || 0) + cashBonus } : null;
      const chips = (prize ? H.rankPrize(isPts ? { ...adjusted, type: 'points', amount: Number(prize.amount || 0) + bonus } : adjusted, 'hr-prize sm') : '')
        + (bonus > 0 && !isPts ? H.rankPrize({ type: 'points', amount: bonus }, 'hr-prize sm') : '');
      if (!chips) return '<span class="rk-reward empty"><small>No prize configured</small></span>';
      return `<span class="rk-reward" title="Prize for rank #${place}"><small>Weekly prize</small><span class="rk-reward-chips">${chips}</span></span>`;
    };
    const lead = Math.max(1, Number(rows[0]?.score || 0));
    const friends = tab === 'friends', minInv = Number(data.min_invites || 2), inv = Number(data.invites || 0);
    const locked = friends && !data.qualified;
    const meRank = Number(me.rank || 0);
    const line = locked
      ? (Number(me.would_rank) > 0 ? `Invite ${num(Math.max(0, minInv - inv))} more — you'd be <b>#${num(me.would_rank)}</b>` : `Invite ${num(Math.max(0, minInv - inv))} more friends to enter`)
      : meRank === 1 ? 'You lead — hold it till Monday'
      : meRank && me.next_name ? `<b>+${H.waizCompact(me.gap)}</b> to pass ${esc(me.next_name)}`
      : meRank ? 'Keep climbing'
      : 'Collect a run to get on the board';
    const pod = (pos) => {
      const r = by.get(pos);
      return `<div class="rk-pod p${pos}${r?.you ? ' you' : ''}">${r ? H.rankAvatar(r, 'rk-face') : '<span class="rk-face empty">♪</span>'}<i>${pos}</i>
        <b>${esc(r?.name || 'Open')}</b><small>${r ? H.waizCompact(r.score) : '—'}</small>${rowPrize(r, pos)}</div>`;
    };
    const row = (rank, compact) => {
      const r = by.get(rank), w = r ? Math.max(3, Math.round((Number(r.score) / lead) * 100)) : 0;
      return `<li class="rk-row${r?.you ? ' you' : ''}${r ? '' : ' open'}"><span class="rk-pos">${rank}</span>${r ? H.rankAvatar(r, 'rk-ava') : '<span class="rk-ava empty"></span>'}
        <span class="rk-who"><b>${r?.name ? `<span data-no-i18n>${esc(r.name)}</span>` : 'Open spot'}${r?.you ? '<em>YOU</em>' : ''}</b><span class="rk-bar"><i style="width:${w}%"></i></span></span>
        <span class="rk-sc"><b>${r ? H.waizCompact(r.score) : '–'}</b></span>${rowPrize(r, rank)}</li>`;
    };
    const steps = friends
      ? [[svg('friends'), `Invite ${num(minInv)}`, 'friends this week'], [svg('play'), 'Play', 'collect runs'], [svg('trophy'), 'Top 10', 'paid Monday']]
      : [[svg('play'), 'Play', '60 s runs'], [AD, 'Collect', 'each run'], [svg('trophy'), 'Top 10', 'paid Monday']];
    const past = data.last_week_winners || {}, pastRows = Array.isArray(past.rows) ? past.rows : [];
    const payoutLabel = { paid: 'Prize paid', held: 'Awaiting payout', paying: 'Processing', topup: 'Points top-up pending', pending: 'Payout processing', unmet: 'Prize not paid' };
    const lastWeekWinners = `<section class="rk-last-week"><button type="button" class="rk-last-week-toggle" data-rk-winners aria-expanded="false">
      <span>Last week’s winners</span><small>${pastRows.length ? `${num(pastRows.length)} prize recipients` : 'View final results'}</small><i aria-hidden="true">⌄</i></button>
      <div class="rk-last-week-panel" data-rk-winners-panel hidden><header><b>${esc(past.period || 'Last week')}</b><small>Recorded prizes and payout status</small></header>
      ${!past.available ? '<p class="rk-last-week-empty">Last week’s final results are not available yet.</p>' : !pastRows.length ? '<p class="rk-last-week-empty">No prizes were recorded for last week.</p>' :
        `<ol>${pastRows.map(w => `<li><span class="rk-last-week-rank">#${num(w.rank)}</span>${H.rankAvatar(w, 'rk-last-week-ava')}<span class="rk-last-week-who"><b data-no-i18n>${esc(w.name || 'Listener')}</b><small>${num(w.score)} score</small></span><span class="rk-last-week-award">${H.rankPrize(w.prize, 'hr-prize sm')}<small>${esc(payoutLabel[w.status] || 'Prize recorded')}</small></span></li>`).join('')}</ol>`}
      </div></section>`;
    host.innerHTML = `
      ${rankTop(data)}
      ${rankTabs(tab, data)}
      <section class="rk-me${meRank ? ' on' : ''}${locked ? ' locked' : ''}">
        ${H.rankAvatar(me, 'rk-me-ava')}
        <span class="rk-me-mid"><small>YOU</small><b>${meRank ? `#${num(meRank)}` : '—'}</b><em>${line}</em></span>
        <span class="rk-me-score"><small>SCORE</small><b>${H.waizCompact(me.score || 0)}</b></span>
        <button type="button" class="rk-play" data-rk-play aria-label="Play Pulse">${svg('play')}<b>Play</b></button>
        ${meRank || Number(me.would_rank) > 0 ? `<span class="rk-me-reward">${rowPrize(me, meRank || me.would_rank)}</span>` : ''}
      </section>
      ${friends ? `<section class="rk-gate${data.qualified ? ' ok' : ''}">
        <span class="rk-gate-ico">${data.qualified ? svg('check') : svg('friends')}</span>
        <span class="rk-gate-copy"><b>${num(Math.min(inv, minInv))} / ${num(minInv)} friends this week</b><small>${data.qualified ? 'You are in — bigger prizes unlocked' : 'A friend counts after 3 songs'}</small><span class="rk-gate-bar"><i style="width:${Math.min(100, Math.round((inv / Math.max(1, minInv)) * 100))}%"></i></span></span>
        ${data.qualified ? '' : '<button type="button" class="rk-invite" data-rk-invite>Invite</button>'}
      </section>` : ''}
      ${rankPool(data)}
      <section class="rk-podium" aria-label="Top three">${pod(2)}${pod(1)}${pod(3)}</section>
      <section class="rk-block"><ol class="rk-list">${[4, 5, 6, 7, 8, 9, 10].map((r) => row(r, false)).join('')}</ol></section>
      <details class="rk-block rk-more"><summary><span><b>Ranks 11–30</b></span><i aria-hidden="true">⌄</i></summary><ol class="rk-list compact">${Array.from({ length: 20 }, (_, i) => row(i + 11, true)).join('')}</ol></details>
      <ol class="rk-how" data-rk-how role="button" tabindex="0" aria-label="How it works">${steps.map(([ico, b, s], i) => `<li><span class="rk-how-ico">${ico}</span><b>${b}</b><small>${s}</small>${i < 2 ? '<i aria-hidden="true">›</i>' : ''}</li>`).join('')}</ol>
      ${lastWeekWinners}
      ${H.rankChampions(data.champions, 'LAST WEEK')}
      <p class="rk-foot">Your final rank receives the prize shown for that position — it already includes that place's share of the ads watched this week. Prizes are paid automatically when the week closes — Monday 00:00 PH time.</p>`;
    bindRankTabs(host);
    host.querySelector('[data-rk-winners]')?.addEventListener('click', e => {
      const button = e.currentTarget, panel = host.querySelector('[data-rk-winners-panel]');
      const open = button.getAttribute('aria-expanded') !== 'true';
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (panel) panel.hidden = !open;
    });
    $$('[data-rk-how]', host).forEach((b) => b.addEventListener('click', () => rankTutorial(data)));
    host.querySelector('[data-rk-boost]')?.addEventListener('click', (e) => boostPool(e.currentTarget, host));
    host.querySelector('[data-rk-play]')?.addEventListener('click', () => H.openModal('pulse'));
    host.querySelector('[data-rk-invite]')?.addEventListener('click', () => H.openModal('invite'));
    H.startRankClock();
  }

  let rankBoostUntil = 0, rankBoostTimer = 0, rankBoostRemaining = 10, rankBoostReset = 0, rankBoostEach = 0;
  /* What one ranking video gives, in plain words (operator 2026-10-31). The Pulse score comes from play, so a video adds
     no score: it adds points to this week's prize pool, and the button says exactly that. */
  const rankBoostLabel = () => rankBoostEach > 0 ? `+${num(rankBoostEach)} to prizes` : 'Watch ad to grow prizes';
  function rankBoostLimits(s) {
    if (!s) return;
    if (s.next_each != null) rankBoostEach = Math.max(0, Math.floor(Number(s.next_each)));
    const reset = Number(s.daily_reset_at || 0);
    if (reset > rankBoostReset) { rankBoostReset = reset; rankBoostRemaining = Number(s.daily_remaining ?? 10); }
    else if (reset === rankBoostReset && s.daily_remaining != null) rankBoostRemaining = Math.min(rankBoostRemaining, Number(s.daily_remaining));
    rankBoostUntil = Math.max(rankBoostUntil, Number(s.cooldown_until) * 1000 || Date.now() + Math.max(0, Number(s.cooldown_seconds || s.seconds_left) || 0) * 1000);
  }
  function rankBoostClock(seconds = 0) {
    rankBoostUntil = Math.max(rankBoostUntil, Date.now() + Math.max(0, Number(seconds) || 0) * 1000);
    clearTimeout(rankBoostTimer);
    const btn = document.querySelector('[data-rk-boost]');
    if (!btn) return;
    if (rankBoostReset && Date.now() >= rankBoostReset * 1000) rankBoostRemaining = 10;
    const left = Math.max(0, Math.ceil((rankBoostUntil - Date.now()) / 1000));
    btn.disabled = rankBoostRemaining <= 0 || left > 0 || btn.classList.contains('is-busy');
    btn.querySelector('span').textContent = rankBoostRemaining <= 0 ? 'Daily limit reached' : left ? `Watch ads in ${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}` : rankBoostLabel();
    if (left || rankBoostRemaining <= 0) rankBoostTimer = setTimeout(() => rankBoostClock(), 500);
  }

  /* Every completed ranking video grows this week's Solo prizes. */
  function rankPool(data) {
    const ap = data && data.ad_pool;
    if (!ap || !ap.enabled) return '';
    rankBoostLimits(ap);
    // What THIS listener's next ad adds (the server applies the 50-ads-a-day funding curve); full value as a fallback.
    rankBoostEach = ap.next_each != null ? Math.max(0, Math.floor(Number(ap.next_each))) : Math.floor(Number(ap.per_1000 || 0) / 1000);
    setTimeout(() => rankBoostClock(), 0);
    const hcPool = Number(ap.cash_pool_php || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const hcPerThousand = Number(ap.cash_per_1000_php || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return `<section class="rk-pool">
      <span class="rk-pool-flow" aria-hidden="true"><span class="f a">${svg('play')}</span><i></i><i class="d2"></i><span class="f b">${H.icon('points')}</span><i class="d3"></i><span class="f c">${svg('trophy')}</span></span>
      <span class="rk-pool-tx"><b>Prizes grow with ads</b><small>${Number(ap.ads) > 0 ? `${num(ap.ads)} ${Number(ap.ads) === 1 ? 'ad' : 'ads'} this week · in the prizes below` : 'Each ad adds to the prizes below'}</small><small>₱${hcPool} Hearn Cash + ${num(ap.points)} Points in this week’s pool</small><small>Per 1,000 ads: +${num(ap.per_1000 || 0)} Points + ₱${hcPerThousand} Hearn Cash</small><small>One video every 10 minutes</small></span>
      <button type="button" class="rk-pool-how" data-rk-how>How it works</button>
      ${data.closed ? '' : `<button type="button" class="rk-pool-boost" data-rk-boost>${svg('play')}<span>${rankBoostLabel()}</span></button>`}</section>`;
  }
  /* Direct rewarded video: ten-minute wait and ten completed watches per day. */
  async function boostPool(btn, host) {
    if (!window.HearnifyAds?.enabled) { H.toast('Reward ads need the connected database.', 'error'); return; }
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    btn.classList.add('is-busy');
    try {
      const r = await window.HearnifyAds.earn('pulse', { operation: 'boost', placement: 'rank_boost', ad_format: 'end' });
      rankBoostLimits(r); rankBoostClock();
      if (r?.ads_exhausted || r?.ads_cooldown) { H.toast(r.msg || 'No reward ads right now.', 'error'); return; }
      // A Monetag ad counts once Monetag's own confirmation arrives (seconds later): look again after a moment.
      if (r?.boosted) { H.toast(r.msg || 'Added to this week’s prizes.', 'success'); H.haptic('success'); paintRanking(host, { force: true }); setTimeout(() => { if (host.isConnected) paintRanking(host, { force: true }); }, 5000); }
    } catch (error) {
      rankBoostLimits(error?.payload); rankBoostClock();
      if (error.code !== 'ALREADY_COLLECTED' && error.message) H.toast(error.message, 'error');
    } finally {
      btn.classList.remove('is-busy');
      rankBoostClock();
    }
  }

  /* Visual "How it works" (2026-10-19): one animated scene per step, Back / Next, dots. hfTutorial(title, [[scene, title, text]], opts). */
  const HFT_SCENE = {
    play: () => `<div class="hft-sc sc-play"><span class="lane"></span><span class="lane l2"></span><span class="lane l3"></span><i class="note n1"></i><i class="note n2"></i><i class="note n3"></i><span class="hit"></span><b class="sc-plus">+1,240</b></div>`,
    climb: () => `<div class="hft-sc sc-climb"><span class="cb b2"><em>2</em></span><span class="cb b1"><em>1</em></span><span class="cb b3"><em>3</em></span><span class="cb-you">You</span></div>`,
    ads: (o) => `<div class="hft-sc sc-ads"><span class="ad-btn">${svg('play')}</span><span class="coin c1">${H.icon('points')}</span><span class="coin c2">${H.icon('points')}</span><span class="coin c3">${H.icon('points')}</span><span class="jar"><i></i></span><b class="ads-plus">+${num(o.per || 27000)}</b></div>`,
    split: () => `<div class="hft-sc sc-split">${[['#1–3', 30], ['#4+', 70]].map(([l, w], i) => `<span class="sp-row"><em>${l}<br>${w}%</em><i style="--w:${w}%;--d:${i * 0.15}s"></i></span>`).join('')}</div>`,
    pay: (o) => `<div class="hft-sc sc-pay"><span class="cal"><b>${esc(o.day || 'MON')}</b><small>${esc(o.time || '00:00')}</small></span><span class="gift">${svg('trophy')}</span><b class="pay-plus">${esc(o.got || '+ prize + ad bonus')}</b></div>`,
    listen: () => `<div class="hft-sc sc-listen"><span class="hp">${svg('play')}</span><span class="eq"><i></i><i></i><i></i><i></i><i></i></span><b class="sc-plus">+1 min</b></div>`,
    stops: () => `<div class="hft-sc sc-stops"><span class="path"><i></i></span><span class="node n1">${svg('check')}</span><span class="node n2">${svg('check')}</span><span class="node n3">${svg('chest')}</span><span class="node n4">${svg('lock')}</span></div>`,
    chest: () => `<div class="hft-sc sc-chest"><span class="ad-btn">${svg('play')}</span><span class="box">${svg('chest')}</span><b class="sc-plus">+ points</b></div>`,
    lucky: (o) => `<div class="hft-sc sc-lucky"><span class="star">★</span><span class="box">${svg('chest')}</span><b class="ads-plus">LUCKY ×${num(o.mult || 2)}</b></div>`,
  };
  function hfTutorial(title, steps, opts) {
    const o = opts || {};
    document.querySelector('.hft')?.remove();
    const el = document.createElement('div');
    el.className = 'hft';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML = `<div class="hft-back" data-hft-close></div><div class="hft-card"><header><b>${esc(title)}</b><button type="button" class="hft-x" data-hft-close aria-label="Close">×</button></header>
      <div class="hft-stage"></div><div class="hft-dots">${steps.map((_, i) => `<i data-i="${i}"></i>`).join('')}</div>
      <footer><button type="button" class="hft-prev" data-hft-prev>Back</button><button type="button" class="hft-next" data-hft-next>Next</button></footer></div>`;
    document.body.append(el);
    let i = 0;
    const paint = () => {
      const [k, t, s] = steps[i], sc = HFT_SCENE[k];
      el.querySelector('.hft-stage').innerHTML = `${sc ? sc(o) : ''}<b class="hft-t">${i + 1}. ${esc(t)}</b><p class="hft-s">${esc(s)}</p>`;
      $$('.hft-dots i', el).forEach((n, x) => n.classList.toggle('on', x === i));
      el.querySelector('[data-hft-prev]').disabled = i === 0;
      el.querySelector('[data-hft-next]').textContent = i === steps.length - 1 ? 'Got it' : 'Next';
    };
    el.addEventListener('click', (e) => {
      if (e.target.closest('[data-hft-close]')) { el.remove(); return; }
      if (e.target.closest('[data-hft-prev]') && i > 0) { i--; paint(); return; }
      if (e.target.closest('[data-hft-next]')) { if (i < steps.length - 1) { i++; paint(); } else el.remove(); return; }
      const dot = e.target.closest('.hft-dots i'); if (dot) { i = Number(dot.dataset.i); paint(); }
    });
    paint();
    H.haptic('light');
    requestAnimationFrame(() => el.classList.add('in'));
  }
  function rankTutorial(data) {
    const ap = (data && data.ad_pool) || {};
    const hcPerThousand = Number(ap.cash_per_1000_php || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    hfTutorial('How the weekly ranking works', [
      ['play', 'Play Pulse', 'Tap the beats for 60 seconds. Every collected run adds its score to your week.'],
      ['climb', 'Climb the board', 'The highest total score this week wins. Every place in the Top 30 can win a prize.'],
      ['ads', 'Watch ads → bigger prizes', `Every confirmed ad watched in Hearnify grows this week's pool. Per 1,000 ads, the current Watch Value funds +${num(Number(ap.per_1000 || 0))} Points and +₱${hcPerThousand} Hearn Cash for the Top ${num(Number(ap.places || 50))}. Your first 50 ads each day add the full amount; after that each ad adds less and less (your score is never affected). Combined canonical ads across Learnify, Hearnify and Pald Earn reduce ranking pool funding: the first 1,000/day fund at 100%, ads 1,001–1,500 at 80%, ads 1,501–2,500 at 50%, and later ads at 25%. Up to 10 ranking videos per user daily, ten minutes apart. The daily allowance resets at midnight (Manila).`],
      ['split', 'How the pool is shared', 'Ranks 1–3 share 30%; the remaining paid ranks share 70% of both pools. Rewards decrease at every position: #1 > #2 > #3 > #4 and onward. Small boards adjust the split to keep that order. Rounding keeps Points whole and Hearn Cash to cents.'],
      ['pay', 'Paid automatically', 'The week closes Monday 00:00 (PH). Your configured prize, ad-funded Points, and Hearn Cash go straight to your balance — you will see it next time you open Hearnify.'],
    ], { per: Number(ap.per_1000 || 0) });
  }
  function tourTutorial(t) {
    hfTutorial('How the Listening Tour works', [
      ['listen', 'Listen to music', 'Every claimed listening minute this week moves you along the Tour.'],
      ['stops', 'Reach the stops', 'Each stop opens after its minutes. The path resets every Monday.'],
      ['chest', 'Open each chest', 'A short ad opens a stop’s chest — Points straight to your balance.'],
      ['lucky', 'Find the lucky stop', `One stop each week hides a lucky chest worth ×${num((t && t.lucky_mult) || 2)}.`],
    ], { mult: (t && t.lucky_mult) || 2 });
  }

  /* ── 7. LISTENING TOUR — the weekly listening event ────────────────────── */
  let tourSummary = null;
  function paintTour(t) {
    if (!t) return;
    tourSummary = t;
    const total = Array.isArray(t.stops) ? t.stops.length : Number(t.stops || 0);
    const reached = Number(t.reached || 0), ready = Number(t.ready || 0);
    const stop = $('#tourStop'), dot = $('.tour-launch .tour-dot');
    const box = $('#hxTour'), fill = $('#hxTourFill'), text = $('#hxTourText');
    if (!t.enabled || !total) { if (stop) stop.hidden = true; if (dot) dot.hidden = true; if (box) box.hidden = true; return; }
    if (stop) { stop.hidden = false; stop.textContent = `${num(reached)}/${num(total)}`; }
    if (dot) dot.hidden = ready < 1;
    if (box) {
      box.hidden = false;
      const next = t.next, minutes = Number(t.minutes || 0);
      const pct = next ? Math.max(3, Math.min(100, Math.round((minutes / Math.max(1, Number(next.minutes))) * 100))) : 100;
      if (fill) fill.style.width = `${pct}%`;
      box.classList.toggle('ready', ready > 0);
      if (text) text.textContent = ready > 0 ? `${ready} tour chest${ready === 1 ? '' : 's'} ready` : next ? `Tour · ${num(next.left)} min to ${next.name}` : 'Tour complete this week';
    }
  }

  function renderTour(ctx) {
    ctx.title.textContent = 'Listening Tour';
    ctx.eyebrow.textContent = 'WEEKLY EVENT';
    ctx.body.innerHTML = '<div class="empty-library"><span>◌</span><h2>Loading…</h2></div>';
    H.api('tour').then((t) => {
      paintTour(t);
      if (!t || !t.enabled) { ctx.body.innerHTML = '<div class="empty-library"><span>◌</span><h2>The Tour is taking a break</h2><p>Keep listening — it will be back soon.</p></div>'; return; }
      drawTour(ctx.body, t);
    }).catch((e) => { ctx.body.innerHTML = `<div class="empty-library"><span>◌</span><h2>The Tour is taking a moment</h2><p>${esc(e.message)}</p></div>`; });
  }

  function drawTour(body, t) {
    const stops = t.stops || [], next = t.next, minutes = Number(t.minutes || 0);
    const pct = next ? Math.max(3, Math.min(100, Math.round((minutes / Math.max(1, Number(next.minutes))) * 100))) : 100;
    body.innerHTML = `
      <section class="tr-hero">
        <span class="tr-hero-ico">${svg('map')}</span>
        <div class="tr-hero-copy"><b>${num(minutes)}</b><small>minutes this week</small></div>
        <div class="tr-hero-side"><div class="rk-clock tr-clock" data-rank-clock="${esc(t.week?.end_iso || '')}"></div><small>${esc(t.week?.label || '')}</small></div>
        <div class="tr-next"><span class="tr-next-bar"><i style="width:${pct}%"></i></span><small>${next ? `${num(next.left)} min to ${esc(next.name)}` : 'Every stop reached — see you Monday'}</small></div>
      </section>
      <ol class="tr-path">${stops.map((s) => `<li class="tr-stop ${esc(s.state)}${s.lucky ? ' lucky' : ''}">
        <span class="tr-node">${s.state === 'opened' ? (s.lucky ? '★' : svg('check')) : s.state === 'ready' ? svg('chest') : svg('lock')}</span>
        <span class="tr-info"><b>${esc(s.name)}</b><small>${num(s.minutes)} min</small></span>
        ${s.state === 'opened' ? `<span class="tr-got">${H.icon('points')}<b>+${num(s.points)}</b>${s.lucky ? `<em>LUCKY ×${num(t.lucky_mult || 2)}</em>` : ''}</span>`
          : s.state === 'ready' ? `<button type="button" class="tr-open" data-tr-open="${Number(s.no)}">${AD}<b>Open</b><small>up to ${num(s.max)}</small></button>`
          : `<span class="tr-lock"><small>up to</small><b>${num(s.max)}</b></span>`}
      </li>`).join('')}</ol>
      <div class="tr-foot">
        <button type="button" class="tr-listen" data-tr-listen>${svg('play')}<b>Listen</b></button>
        <button type="button" class="rk-pool-how tr-how" data-tr-how>How it works</button>
      </div>
      ${t.earned > 0 ? `<p class="tr-earned">${H.icon('points')} <b>+${num(t.earned)}</b> from the Tour this week</p>` : ''}`;
    $$('[data-tr-open]', body).forEach((b) => b.addEventListener('click', () => openChest(b, body)));
    body.querySelector('[data-tr-listen]')?.addEventListener('click', () => { H.closeModal(); H.navigate('player'); });
    body.querySelector('[data-tr-how]')?.addEventListener('click', () => tourTutorial(t));
    H.startRankClock();
  }

  async function openChest(btn, body) {
    if (btn.disabled) return;
    if (!window.HearnifyAds?.enabled) { H.toast('Reward ads need the connected database.', 'error'); return; }
    btn.disabled = true;
    const label = btn.querySelector('b'); const was = label.textContent;
    label.textContent = '…';
    try {
      const r = await window.HearnifyAds.earn('tour', { operation: 'open', stop: Number(btn.dataset.trOpen), placement: 'tour_chest' });
      if (r?.ads_exhausted || r?.ads_cooldown) { label.textContent = was; btn.disabled = false; if (r.ads_cooldown) coolButton(btn, Number(r.seconds_left || 30)); else H.toast(r.msg || 'No reward ads right now.', 'error'); return; }
      H.haptic('success');
      chestReveal(r);
      if (r.state) { paintTour(r.state); drawTour(body, r.state); }
      H.refresh().catch(() => {});
    } catch (error) {
      if (error.code !== 'ALREADY_COLLECTED' && error.message) H.toast(error.message, 'error');
      label.textContent = was; btn.disabled = false;
    }
  }

  /* The chest opening: gold when it was this week's lucky stop. */
  function chestReveal(r) {
    const host = document.createElement('div');
    host.className = `tr-reveal${r.lucky ? ' lucky' : ''}`;
    host.innerHTML = `<section role="dialog" aria-modal="true" aria-label="Tour chest">
      <span class="tr-reveal-ico">${svg('chest')}</span>
      ${r.lucky ? `<span class="tr-reveal-lucky">LUCKY STOP ×${num(r.lucky_mult || 2)}</span>` : `<span class="tr-reveal-stop">${esc(r.stop || '')}</span>`}
      <b class="tr-reveal-amt">+${num(r.points_awarded)}</b><small>points added</small>
      <button type="button">Nice!</button></section>`;
    document.body.append(host);
    requestAnimationFrame(() => host.classList.add('show'));
    const close = () => { host.classList.remove('show'); setTimeout(() => host.remove(), 240); };
    host.querySelector('button').onclick = close;
    host.addEventListener('click', (e) => { if (e.target === host) close(); });
    setTimeout(close, 4200);
  }

  /* ── 8. Invite sheet: the Pulse ladder row ─────────────────────────────── */
  function inviteSection(pulse) {
    if (!pulse || !(pulse.ladder || []).length) return '';
    const friends = (pulse.friends || []).slice(0, 6);
    return `<section class="pl-invite">
      <header>${H.icon('pulse')}<b>Pulse friends</b><small>Their level pays you</small></header>
      <div class="pl-invite-ladder">${pulse.ladder.map((r) => `<span><b>Lv ${num(r.level)}</b>${H.icon('points')}<em>+${num(r.points)}</em></span>`).join('')}</div>
      ${friends.length ? `<div class="pl-invite-friends">${friends.map((f) => `<span>${H.rankAvatar(f, 'pl-inv-ava')}<b>Lv ${num(f.level)}</b></span>`).join('')}</div>` : ''}
      ${(pulse.rewards || []).length ? `<p class="pl-invite-paid">${H.icon('check')} ${num(pulse.rewards.reduce((a, r) => a + Number(r.points || 0), 0))} earned from Pulse friends</p>` : ''}
    </section>`;
  }


  /* ── 9. Wiring ─────────────────────────────────────────────────────────── */
  window.HearnifyPulse = {
    handles: (type) => type === 'pulse' || type === 'tour',
    render: (type, ctx) => (type === 'tour' ? renderTour(ctx) : renderLobby(ctx)),
    onBootstrap(data) {
      if (data && data.pulse) paintButton({ enabled: data.pulse.enabled, left: data.pulse.left, open_run: data.pulse.open_run });
      if (data && data.gift) Gift.start(data.gift);
      if (data && data.tour) paintTour(data.tour);
    },
    paintRanking, inviteSection,
    start: startRun,
    get running() { return !!run; },
    /* Ask for a gift now (support / local checks): skips only the client timer. */
    giftCheck: () => { Gift.nextAt = 0; Gift.lastInput = Date.now(); return Gift.tick(); },
    /* Read-only view of the live run for automated checks (the server re-scores everything). */
    peek: () => (run && run.notes ? { notes: run.notes, song: songMs(), judged: run.judged.slice(), audio: !!run.useAudio, score: run.score, paused: !!run.paused, boost: !!run.boost, shield: run.shieldMs } : null),
  };
  // app.js may have painted the first bootstrap before this file loaded.
  if (H.data) window.HearnifyPulse.onBootstrap(H.data);
})();

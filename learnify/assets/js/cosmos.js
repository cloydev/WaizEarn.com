/* ============================================================================
 * Waiz Cosmos — custom Canvas ambient engine (mixed-shape particles + depth
 * parallax + twinkle + rare shooting stars). Drives the global background.
 * Vanilla, dependency-free.
 *
 * Central config: window.WAIZ_COSMOS (set before this script, or tweak below).
 * Perf: rAF only, DPR-capped, pauses when tab hidden, auto-scales on weak
 * devices, and respects prefers-reduced-motion (renders one calm static frame).
 * ========================================================================== */
(function () {
  'use strict';

  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var lowEnd = (navigator.deviceMemory && navigator.deviceMemory <= 3) ||
               (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 4);

  var CFG = Object.assign({
    particleColor: cssVar('--cos-particle', '#C4B5FD'),
    count: 'auto',
    speed: parseFloat(cssVar('--cos-speed', '1')) || 1,
    parallax: parseFloat(cssVar('--cos-parallax', '1')) || 1,
    shootingStars: !reduce,
    maxDPR: lowEnd ? 1 : 1.6
  }, window.WAIZ_COSMOS || {});

  var canvas = document.getElementById('cosmosCanvas');
  if (!canvas) return;
  var ctx = canvas.getContext('2d');

  var W = 0, H = 0, DPR = 1;
  var stars = [], shoot = null, raf = 0, running = false;
  var tilt = { x: 0, y: 0 };
  var tiltCur = { x: 0, y: 0 };
  var rgb = hexToRgb(CFG.particleColor) || { r: 196, g: 181, b: 253 };

  // shape types: 0=circle, 1=diamond, 2=cross, 3=4-point-star
  var SHAPES = [0, 0, 0, 1, 1, 2, 3];

  function cssVar(name, fb) {
    try { var v = getComputedStyle(document.documentElement).getPropertyValue(name).trim(); return v || fb; }
    catch (e) { return fb; }
  }
  function hexToRgb(h) {
    var m = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec((h || '').trim());
    return m ? { r: parseInt(m[1], 16), g: parseInt(m[2], 16), b: parseInt(m[3], 16) } : null;
  }

  function targetCount() {
    if (CFG.count !== 'auto') return CFG.count | 0;
    var area = window.innerWidth * window.innerHeight;
    var n = Math.round(area / 4200);
    if (lowEnd) n = Math.round(n * 0.5);
    return Math.max(90, Math.min(reduce ? 80 : 280, n));
  }

  function resize() {
    DPR = Math.min(window.devicePixelRatio || 1, CFG.maxDPR);
    W = window.innerWidth; H = window.innerHeight;
    canvas.width = Math.floor(W * DPR);
    canvas.height = Math.floor(H * DPR);
    ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
    buildStars();
  }

  function buildStars() {
    var n = targetCount();
    stars = [];
    for (var i = 0; i < n; i++) {
      var depth = Math.random();
      stars.push({
        x: Math.random() * W,
        y: Math.random() * H,
        r: 0.8 + depth * 2.2,
        depth: depth,
        shape: SHAPES[Math.floor(Math.random() * SHAPES.length)],
        baseA: 0.45 + depth * 0.52,
        tw: Math.random() * Math.PI * 2,
        twSpd: (0.6 + Math.random() * 1.4) * 0.02 * CFG.speed,
        vy: (0.12 + depth * 0.28) * CFG.speed,
        vx: (Math.random() - 0.5) * 0.03 * CFG.speed,
        sway: Math.random() * Math.PI * 2,
        swaySpd: (0.3 + Math.random() * 0.6) * 0.01 * CFG.speed,
        swayAmp: 2 + depth * 6,
        rot: Math.random() * Math.PI * 2,
        rotSpd: (Math.random() - 0.5) * 0.008 * CFG.speed
      });
    }
  }

  function drawShape(x, y, r, shape, rot) {
    switch (shape) {
      case 1: // diamond
        ctx.save(); ctx.translate(x, y); ctx.rotate(rot);
        ctx.beginPath();
        ctx.moveTo(0, -r * 1.3); ctx.lineTo(r * 0.8, 0);
        ctx.lineTo(0, r * 1.3); ctx.lineTo(-r * 0.8, 0);
        ctx.closePath(); ctx.fill(); ctx.restore();
        break;
      case 2: // cross / plus
        var arm = r * 0.4, len = r * 1.2;
        ctx.save(); ctx.translate(x, y); ctx.rotate(rot);
        ctx.beginPath();
        ctx.rect(-arm, -len, arm * 2, len * 2);
        ctx.rect(-len, -arm, len * 2, arm * 2);
        ctx.fill(); ctx.restore();
        break;
      case 3: // 4-point star
        ctx.save(); ctx.translate(x, y); ctx.rotate(rot);
        ctx.beginPath();
        for (var i = 0; i < 4; i++) {
          var angle = i * Math.PI / 2;
          ctx.lineTo(Math.cos(angle) * r * 1.5, Math.sin(angle) * r * 1.5);
          ctx.lineTo(Math.cos(angle + Math.PI / 4) * r * 0.5, Math.sin(angle + Math.PI / 4) * r * 0.5);
        }
        ctx.closePath(); ctx.fill(); ctx.restore();
        break;
      default: // circle
        ctx.beginPath();
        ctx.arc(x, y, r, 0, 6.283);
        ctx.fill();
    }
  }

  function maybeShoot() {
    if (!CFG.shootingStars || shoot || Math.random() > 0.004) return;
    var fromLeft = Math.random() < 0.5;
    shoot = {
      x: fromLeft ? -40 : W + 40,
      y: Math.random() * H * 0.5,
      vx: (fromLeft ? 1 : -1) * (5 + Math.random() * 4),
      vy: 2 + Math.random() * 2,
      life: 0, max: 60
    };
  }

  function draw() {
    ctx.clearRect(0, 0, W, H);
    tiltCur.x += (tilt.x - tiltCur.x) * 0.06;
    tiltCur.y += (tilt.y - tiltCur.y) * 0.06;

    for (var i = 0; i < stars.length; i++) {
      var s = stars[i];
      var swayX = 0;
      if (!reduce) {
        s.x += s.vx; s.y += s.vy; s.tw += s.twSpd; s.sway += s.swaySpd;
        s.rot += s.rotSpd;
        if (s.y > H + 3) { s.y = -3; s.x = Math.random() * W; }
        if (s.x < -3) s.x = W + 3; else if (s.x > W + 3) s.x = -3;
        swayX = Math.sin(s.sway) * s.swayAmp;
      }
      var px = tiltCur.x * 22 * s.depth * CFG.parallax;
      var py = tiltCur.y * 22 * s.depth * CFG.parallax;
      var a = reduce ? s.baseA : s.baseA * (0.55 + 0.45 * Math.sin(s.tw));
      ctx.fillStyle = 'rgba(' + rgb.r + ',' + rgb.g + ',' + rgb.b + ',' + a.toFixed(3) + ')';
      if (s.depth > 0.7) { ctx.shadowColor = 'rgba(' + rgb.r + ',' + rgb.g + ',' + rgb.b + ',0.6)'; ctx.shadowBlur = 5; }
      else ctx.shadowBlur = 0;
      drawShape(s.x + swayX + px, s.y + py, s.r, s.shape, s.rot);
    }
    ctx.shadowBlur = 0;

    if (!reduce) {
      maybeShoot();
      if (shoot) {
        shoot.x += shoot.vx; shoot.y += shoot.vy; shoot.life++;
        var t = 1 - shoot.life / shoot.max;
        var grad = ctx.createLinearGradient(shoot.x, shoot.y, shoot.x - shoot.vx * 6, shoot.y - shoot.vy * 6);
        grad.addColorStop(0, 'rgba(255,255,255,' + (0.9 * t).toFixed(3) + ')');
        grad.addColorStop(1, 'rgba(' + rgb.r + ',' + rgb.g + ',' + rgb.b + ',0)');
        ctx.strokeStyle = grad; ctx.lineWidth = 2; ctx.lineCap = 'round';
        ctx.beginPath(); ctx.moveTo(shoot.x, shoot.y); ctx.lineTo(shoot.x - shoot.vx * 6, shoot.y - shoot.vy * 6); ctx.stroke();
        if (shoot.life >= shoot.max || shoot.x < -60 || shoot.x > W + 60) shoot = null;
      }
    }
  }

  function loop() { draw(); raf = requestAnimationFrame(loop); }
  function start() { if (running) return; running = true; if (reduce) { draw(); return; } raf = requestAnimationFrame(loop); }
  function stop() { running = false; cancelAnimationFrame(raf); }

  function onPointer(e) {
    var t = e.touches ? e.touches[0] : e;
    if (!t) return;
    tilt.x = (t.clientX / W - 0.5) * 2;
    tilt.y = (t.clientY / H - 0.5) * 2;
  }
  function onOrient(e) {
    if (e.gamma == null) return;
    tilt.x = Math.max(-1, Math.min(1, (e.gamma || 0) / 35));
    tilt.y = Math.max(-1, Math.min(1, ((e.beta || 0) - 45) / 45));
  }

  document.addEventListener('visibilitychange', function () { document.hidden ? stop() : start(); });
  window.addEventListener('resize', function () { clearTimeout(window.__cosRz); window.__cosRz = setTimeout(resize, 180); });
  window.addEventListener('pointermove', onPointer, { passive: true });
  if (window.DeviceOrientationEvent && !reduce) window.addEventListener('deviceorientation', onOrient, { passive: true });

  resize();
  start();

  window.WaizCosmos = { restart: function () { rgb = hexToRgb(cssVar('--cos-particle', '#C4B5FD')) || rgb; resize(); }, stop: stop, start: start };
})();

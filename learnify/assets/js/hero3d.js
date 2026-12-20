/* ============================================================================
 * Waiz Hero 3D — interactive glowing "energy core" centerpiece (home only).
 * Three.js (global THREE, r128) with a transparent renderer so it floats over
 * the CSS cosmos background. Touch-drag to rotate (with inertia), tap for a
 * glow flare, gentle idle rotation + breathing, subtle device-tilt parallax.
 *
 * Drag reward: dragging fills a small progress ring beneath the orb. When full
 * it becomes a clickable "1 pt" button that plays a Monetag ad on tap.
 *
 * Public API: WaizHero3D.init(), .show(), .hide().
 * ========================================================================== */
(function () {
  'use strict';

  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var lowEnd = (navigator.deviceMemory && navigator.deviceMemory <= 3) ||
               (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 4);

  var el, renderer, scene, camera, group, core, glow, ring, pts, logo, raf = 0;
  var inited = false, visible = false, running = false, fallback = false;
  var clock = 0;
  var rot = { x: -0.3, y: 0 }, vel = { x: 0, y: 0 };
  var drag = { on: false, lx: 0, ly: 0, moved: 0, t0: 0, ox: 0, oy: 0 };
  var tilt = { x: 0, y: 0 }, tiltCur = { x: 0, y: 0 };
  var flare = 0;

  // Drag reward state — TIME based: 6 seconds of actual dragging fills the ring.
  // Only motion counts (gaps between moves longer than MOVE_GAP_MS are idle).
  var rewardEl = null, rewardFill = null, rewardLabel = null;
  var dragProgress = 0; // 0..1
  var DRAG_REWARD_MS = 6000;
  var MOVE_GAP_MS = 200;
  var activeDragMs = 0, lastMoveTs = 0;
  var rewardReady = false;
  var rewardCooldown = false;

  // Admin-designed object style (shape/colors/effects) injected by index.php.
  function heroStyle() { return window.WAIZ_HERO_STYLE || {}; }

  // THREE.js readiness — loaded async so may arrive late
  var threeReady = false;
  var pendingShow = false;

  function cssVar(n, fb) { try { return getComputedStyle(document.documentElement).getPropertyValue(n).trim() || fb; } catch (e) { return fb; } }
  function webglOK() { try { var c = document.createElement('canvas'); return !!(window.WebGLRenderingContext && (c.getContext('webgl') || c.getContext('experimental-webgl'))); } catch (e) { return false; } }

  function useFallback() {
    fallback = true;
    if (el && !el.querySelector('.hero3d-fallback')) {
      var d = document.createElement('div'); d.className = 'hero3d-fallback'; el.appendChild(d);
    }
    if (el) el.classList.add('is-in');
  }

  function createRewardRing() {
    if (rewardEl) return;
    rewardEl = document.createElement('div');
    rewardEl.className = 'hero3d-reward';
    rewardEl.innerHTML = '<svg viewBox="0 0 40 40"><circle class="reward-bg" cx="20" cy="20" r="18"/><circle class="reward-fill" cx="20" cy="20" r="18" transform="rotate(-90 20 20)"/></svg><div class="hero3d-reward-label"></div>';
    rewardFill = rewardEl.querySelector('.reward-fill');
    rewardLabel = rewardEl.querySelector('.hero3d-reward-label');
    rewardLabel.textContent = '';
    rewardEl.addEventListener('click', onRewardTap);
    el.appendChild(rewardEl);
  }

  function updateRewardRing() {
    if (!rewardEl || !rewardFill || !rewardLabel) return;
    var circumference = 2 * Math.PI * 18; // ~113
    var offset = circumference * (1 - dragProgress);
    rewardFill.style.strokeDashoffset = offset.toFixed(1);

    if (dragProgress >= 1 && !rewardReady) {
      rewardReady = true;
      rewardEl.classList.add('ready');
      rewardLabel.innerHTML = '<img src="' + (window.WAIZ_ASSET_BASE || '') + 'images/icons/point.webp" style="width:12px;height:12px;display:block;margin:0 auto 1px" onerror="this.style.display=\'none\'">' + heroRewardPoints();
    }
    if (dragProgress > 0 && !rewardCooldown) {
      rewardEl.classList.add('visible');
    }
  }

  function resetRewardRing() {
    dragProgress = 0;
    activeDragMs = 0;
    lastMoveTs = 0;
    rewardReady = false;
    if (rewardEl) {
      rewardEl.classList.remove('visible', 'ready');
      if (rewardFill) rewardFill.style.strokeDashoffset = '113';
      if (rewardLabel) rewardLabel.textContent = '';
    }
  }

  // Admin-set points per rewarded drag (injected as WAIZ_HERO_REWARD_POINTS;
  // the server remains authoritative — this only drives the labels).
  function heroRewardPoints() {
    var n = Number(window.WAIZ_HERO_REWARD_POINTS || 1);
    return isFinite(n) && n >= 1 ? Math.floor(n) : 1;
  }

  function onRewardTap(e) {
    e.stopPropagation();
    if (!rewardReady || rewardCooldown) return;
    rewardCooldown = true;
    var rp = heroRewardPoints();
    var rpLabel = rp + ' point' + (rp === 1 ? '' : 's');

    // Play Monetag ad then award points
    if (window.WaizMonetag && window.WaizMonetag.claimWithAd) {
      WaizMonetag.claimWithAd(
        function (token, proof) {
          return (window.apiPost || function () { return Promise.resolve({ ok: false }); })({
            action: 'hero_drag_reward',
            ad_token: token || '',
            ad_proof: proof ? JSON.stringify(proof) : ''
          });
        },
        { message: 'Watch an ad to earn ' + rpLabel + '!', placement: 'hero_drag', requestVar: 'hero_drag' }
      ).then(function (res) {
        if (res && res.ok) {
          try { if (window.WaizSFX) WaizSFX.play('coins'); } catch (e) {}
          if (window.showToast) showToast(res.msg || '+' + rpLabel + '!', 'success');
          if (res.user && window.currentUser) { window.currentUser = res.user; if (window.updateUIForUser) updateUIForUser(); }
        } else {
          if (window.showToast) showToast((res && res.msg) || 'Ad not completed.', 'error');
        }
        resetRewardRing();
        rewardCooldown = false;
      }).catch(function () {
        resetRewardRing();
        rewardCooldown = false;
      });
    } else {
      if (window.showToast) showToast('Ad system not available.', 'error');
      resetRewardRing();
      rewardCooldown = false;
    }
  }

  // Geometry per admin-selected shape. Flat shading gives the faceted "crystal"
  // look; smooth shapes (sphere, torus knot) disable it.
  function coreGeometryFor(shape) {
    switch (shape) {
      case 'diamond':      return { geo: new THREE.OctahedronGeometry(1.35, 0), flat: true };
      case 'cube':         return { geo: new THREE.BoxGeometry(1.7, 1.7, 1.7), flat: true };
      case 'sphere':       return { geo: new THREE.SphereGeometry(1.3, 32, 24), flat: false };
      case 'dodecahedron': return { geo: new THREE.DodecahedronGeometry(1.3, 0), flat: true };
      case 'torus_knot':   return { geo: new THREE.TorusKnotGeometry(0.9, 0.28, 120, 16), flat: false };
      default:             return { geo: new THREE.IcosahedronGeometry(1.25, 1), flat: true };
    }
  }

  function buildScene() {
    if (!el || typeof THREE === 'undefined' || !webglOK()) { useFallback(); return false; }
    threeReady = true;

    var style = heroStyle();
    var w = el.clientWidth || 280, h = el.clientHeight || 280;
    var heroCol = new THREE.Color(style.color_core || cssVar('--cos-hero', '#A78BFA'));
    var accent = new THREE.Color(style.color_accent || cssVar('--cos-accent', '#818CF8'));
    var violet = new THREE.Color(style.color_particles || cssVar('--cos-orb2', '#A855F7'));

    renderer = new THREE.WebGLRenderer({ alpha: true, antialias: !lowEnd });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, lowEnd ? 1 : 1.7));
    renderer.setSize(w, h);
    renderer.setClearColor(0x000000, 0);
    el.appendChild(renderer.domElement);

    scene = new THREE.Scene();
    camera = new THREE.PerspectiveCamera(45, w / h, 0.1, 100);
    camera.position.set(0, 0, 5.2);

    group = new THREE.Group(); scene.add(group);

    var shaped = coreGeometryFor(String(style.shape || 'icosahedron'));
    var coreGeo = shaped.geo;
    var coreMat = new THREE.MeshStandardMaterial({
      color: heroCol, emissive: heroCol, emissiveIntensity: 0.55,
      metalness: 0.6, roughness: 0.25, flatShading: shaped.flat, transparent: true, opacity: 0.96
    });
    core = new THREE.Mesh(coreGeo, coreMat); group.add(core);

    if (style.wireframe !== 0 && style.wireframe !== '0') {
      var wire = new THREE.Mesh(coreGeo, new THREE.MeshBasicMaterial({ color: accent, wireframe: true, transparent: true, opacity: 0.18 }));
      wire.scale.setScalar(1.02); group.add(wire);
    }

    glow = new THREE.Mesh(new THREE.IcosahedronGeometry(1.55, 2), new THREE.ShaderMaterial({
      uniforms: { c: { value: 1.0 }, p: { value: 2.4 }, glowColor: { value: heroCol }, intensity: { value: 1.0 } },
      vertexShader: 'varying float vI; uniform float c; uniform float p; void main(){ vec3 vn = normalize(normalMatrix * normal); vec3 vp = normalize(normalMatrix * vec3(0.0,0.0,1.0)); vI = pow(c - dot(vn, vp), p); gl_Position = projectionMatrix * modelViewMatrix * vec4(position,1.0); }',
      fragmentShader: 'varying float vI; uniform vec3 glowColor; uniform float intensity; void main(){ gl_FragColor = vec4(glowColor, clamp(vI,0.0,1.0) * 0.9 * intensity); }',
      side: THREE.BackSide, blending: THREE.AdditiveBlending, transparent: true, depthWrite: false
    }));
    group.add(glow);

    if (style.logo !== 0 && style.logo !== '0') {
      try {
        var tex = new THREE.TextureLoader().load((window.WAIZ_ASSET_BASE || '') + 'images/learnify-logo-192.webp');
        if (tex.colorSpace !== undefined && THREE.SRGBColorSpace) tex.colorSpace = THREE.SRGBColorSpace;
        logo = new THREE.Sprite(new THREE.SpriteMaterial({ map: tex, transparent: true, opacity: 0.9, depthTest: false, depthWrite: false, blending: THREE.AdditiveBlending }));
        logo.scale.set(0.85, 0.85, 1); logo.position.set(0, 0, 0.6); group.add(logo);
      } catch (e) {}
    }

    if (style.ring !== 0 && style.ring !== '0') {
      ring = new THREE.Mesh(new THREE.TorusGeometry(2.0, 0.018, 8, 90), new THREE.MeshBasicMaterial({ color: accent, transparent: true, opacity: 0.5 }));
      ring.rotation.x = 1.2; group.add(ring);
    }

    if (!lowEnd && style.particles !== 0 && style.particles !== '0') {
      var N = 160, pos = new Float32Array(N * 3);
      for (var i = 0; i < N; i++) {
        var rr = 1.9 + Math.random() * 0.9, a = Math.random() * 6.283, b = Math.acos(2 * Math.random() - 1);
        pos[i*3] = rr * Math.sin(b) * Math.cos(a); pos[i*3+1] = rr * Math.cos(b); pos[i*3+2] = rr * Math.sin(b) * Math.sin(a);
      }
      var g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.BufferAttribute(pos, 3));
      pts = new THREE.Points(g, new THREE.PointsMaterial({ color: violet, size: 0.05, transparent: true, opacity: 0.8, blending: THREE.AdditiveBlending, depthWrite: false }));
      group.add(pts);
    }

    scene.add(new THREE.AmbientLight(0x5544aa, 0.6));
    var l1 = new THREE.PointLight(accent, 1.6, 50); l1.position.set(4, 3, 5); scene.add(l1);
    var l2 = new THREE.PointLight(violet, 0.9, 50); l2.position.set(-4, -2, 3); scene.add(l2);
    return true;
  }

  function init() {
    if (inited) return;
    el = document.getElementById('waizHero3D');
    if (!el) return;
    inited = true;

    createRewardRing();
    bindDrag();
    window.addEventListener('resize', onResize, { passive: true });
    if (window.DeviceOrientationEvent && !reduce) window.addEventListener('deviceorientation', onOrient, { passive: true });
    document.addEventListener('visibilitychange', syncRun);

    if (typeof THREE !== 'undefined') {
      buildScene();
    } else {
      useFallback();
      waitForThree();
    }
  }

  function waitForThree() {
    var attempts = 0;
    var poll = setInterval(function () {
      attempts++;
      if (typeof THREE !== 'undefined') {
        clearInterval(poll);
        fallback = false;
        var fb = el && el.querySelector('.hero3d-fallback');
        if (fb) fb.remove();
        if (buildScene()) {
          syncRun();
        }
      }
      if (attempts > 120) clearInterval(poll); // give up after 60s
    }, 500);
  }

  function onResize() {
    if (!renderer || !el) return;
    var w = el.clientWidth || 280, h = el.clientHeight || 280;
    renderer.setSize(w, h); camera.aspect = w / h; camera.updateProjectionMatrix();
  }
  function onOrient(e) {
    if (e.gamma == null) return;
    tilt.x = Math.max(-1, Math.min(1, (e.gamma || 0) / 40));
    tilt.y = Math.max(-1, Math.min(1, ((e.beta || 0) - 45) / 50));
  }

  function bindDrag() {
    el.addEventListener('pointerdown', function (e) {
      if (e.cancelable) e.preventDefault();
      drag.on = true; drag.lx = e.clientX; drag.ly = e.clientY; drag.moved = 0; drag.t0 = Date.now();
      lastMoveTs = 0;
      var r = el.getBoundingClientRect();
      drag.ox = e.clientX - (r.left + r.width / 2);
      drag.oy = e.clientY - (r.top + r.height / 2);
      vel.x = vel.y = 0; try { el.setPointerCapture(e.pointerId); } catch (_) {}
    }, { passive: false });
    el.addEventListener('pointermove', function (e) {
      if (!drag.on) return;
      if (e.cancelable) e.preventDefault();
      var dx = e.clientX - drag.lx, dy = e.clientY - drag.ly;
      drag.lx = e.clientX; drag.ly = e.clientY; drag.moved += Math.abs(dx) + Math.abs(dy);
      rot.y += dx * 0.01; rot.x += dy * 0.01;
      rot.x = Math.max(-1.3, Math.min(1.3, rot.x));
      vel.y = dx * 0.01; vel.x = dy * 0.01;
      var w = el.offsetWidth || 220, h = el.offsetHeight || 220;
      var nx = Math.max(w / 2 + 10, Math.min(window.innerWidth - w / 2 - 10, e.clientX - drag.ox));
      var ny = Math.max(h / 2 + 70, Math.min(window.innerHeight - h / 2 - 18, e.clientY - drag.oy));
      el.style.left = nx + 'px';
      el.style.top = ny + 'px';
      el.style.transform = 'translate(-50%, -50%)';

      // Accumulate ACTIVE drag time for reward progress: 6s of real dragging
      // fills the ring. Pauses (no pointer movement) do not count.
      if (!rewardReady && !rewardCooldown && (Math.abs(dx) + Math.abs(dy)) > 0) {
        var now = performance.now();
        if (lastMoveTs && now - lastMoveTs < MOVE_GAP_MS) {
          activeDragMs += now - lastMoveTs;
          dragProgress = Math.min(1, activeDragMs / DRAG_REWARD_MS);
          updateRewardRing();
        }
        lastMoveTs = now;
      }
    }, { passive: false });
    function end(e) {
      if (!drag.on) return; drag.on = false;
      lastMoveTs = 0;
      if (drag.moved < 8 && Date.now() - drag.t0 < 300) doFlare();
    }
    el.addEventListener('pointerup', end);
    el.addEventListener('pointercancel', end);
    el.addEventListener('pointerleave', end);
  }
  function doFlare() { flare = 1; }

  function frame() {
    clock += 0.016;
    tiltCur.x += (tilt.x - tiltCur.x) * 0.05;
    tiltCur.y += (tilt.y - tiltCur.y) * 0.05;

    if (!drag.on) {
      vel.y += (0.0028 - vel.y) * 0.02;
      vel.x *= 0.94;
      rot.y += vel.y; rot.x += vel.x;
      rot.x += (0 - rot.x) * 0.01;
    }

    group.rotation.y = rot.y + tiltCur.x * 0.25;
    group.rotation.x = rot.x + tiltCur.y * 0.2;
    if (ring) { ring.rotation.z += 0.004; ring.rotation.y += 0.002; }
    if (pts) pts.rotation.y -= 0.0016;

    flare *= 0.92;
    var breathe = reduce ? 1 : (1 + Math.sin(clock * 1.4) * 0.035);
    var s = breathe * (1 + flare * 0.18);
    group.scale.setScalar(s);
    if (core) core.material.emissiveIntensity = 0.55 + flare * 0.9 + (reduce ? 0 : Math.sin(clock * 1.4) * 0.08);
    if (glow) glow.material.uniforms.intensity.value = 1 + flare * 1.6;

    renderer.render(scene, camera);
    raf = requestAnimationFrame(frame);
  }

  function syncRun() {
    var should = visible && !document.hidden && !fallback && threeReady;
    if (should && !running) { running = true; raf = requestAnimationFrame(frame); }
    else if (!should && running) { running = false; cancelAnimationFrame(raf); }
  }

  function show() {
    if (!inited) init();
    visible = true;
    if (el) el.classList.add('is-in');
    syncRun();
  }
  function hide() {
    visible = false;
    if (el) el.classList.remove('is-in');
    syncRun();
    resetRewardRing();
  }

  window.WaizHero3D = { init: init, show: show, hide: hide };
  setTimeout(function () {
    try {
      if (window.currentUser && document.getElementById('pageHome') && document.getElementById('pageHome').classList.contains('active')) show();
    } catch (e) {}
  }, 250);
})();

/**
 * Auto-organizing stage layout.
 *
 * This is the anti-bug requirement: adding a 4th, 5th or 6th app from the
 * dashboard must never overlap or overflow. Preset positions get twelve passes
 * of collision relaxation, clamped to the stage on every pass.
 *
 * The same presets and the same algorithm exist in lib/layout.php so the
 * server-rendered screen already matches what this produces.
 */
export const PRESETS = {
  1: [[0.50, 0.50, 1.00]],
  2: [[0.30, 0.40, 0.94], [0.70, 0.62, 0.94]],
  3: [[0.50, 0.22, 1.00], [0.21, 0.66, 0.88], [0.79, 0.70, 0.88]],
  4: [[0.27, 0.24, 0.86], [0.73, 0.28, 0.86], [0.22, 0.70, 0.86], [0.77, 0.74, 0.86]],
  5: [[0.50, 0.17, 0.94], [0.18, 0.44, 0.80], [0.82, 0.47, 0.80], [0.32, 0.79, 0.80], [0.70, 0.82, 0.80]],
  6: [[0.26, 0.19, 0.78], [0.74, 0.21, 0.78], [0.15, 0.50, 0.78], [0.85, 0.53, 0.78], [0.34, 0.81, 0.78], [0.68, 0.84, 0.78]],
};

export function arrange(stageEl, cards, opts = {}) {
  const n = cards.length;
  if (!n) return 'constellation';

  const maxStage = opts.maxStage ?? 6;
  if (n > maxStage || n > 6) {
    // Past the ceiling the stage becomes a horizontal snap rail rather than
    // growing taller, which is the only thing that could add a scrollbar.
    stageEl.dataset.mode = 'rail';
    cards.forEach((el) => {
      el.style.width = '';
      el.style.height = '';
      el.style.transform = '';
    });
    return 'rail';
  }
  stageEl.dataset.mode = 'constellation';

  const W = stageEl.clientWidth;
  const H = stageEl.clientHeight;
  if (!W || !H) return 'constellation';

  // Card size derives from BOTH axes, so a short viewport shrinks the gems
  // instead of letting them spill past the stage.
  const base = Math.min(W * 0.30, H * 0.24);
  const pts = (PRESETS[n] || PRESETS[6]).map(([x, y, s]) => ({
    x: x * W,
    y: y * H,
    r: (base * s) / 2 * 1.18,   // 18% breathing room
  }));

  for (let it = 0; it < 12; it++) {
    for (let i = 0; i < pts.length; i++) {
      for (let j = i + 1; j < pts.length; j++) {
        const a = pts[i];
        const b = pts[j];
        const dx = b.x - a.x;
        const dy = b.y - a.y;
        const d = Math.hypot(dx, dy) || 0.001;
        const min = a.r + b.r;
        if (d < min) {
          const push = (min - d) / 2;
          const ux = dx / d;
          const uy = dy / d;
          a.x -= ux * push; a.y -= uy * push;
          b.x += ux * push; b.y += uy * push;
        }
      }
    }
    for (const p of pts) {
      p.x = Math.min(Math.max(p.x, p.r), W - p.r);
      p.y = Math.min(Math.max(p.y, p.r), H - p.r);
    }
  }

  cards.forEach((el, i) => {
    const p = pts[i];
    const size = (p.r * 2) / 1.18;
    el.style.width = `${size}px`;
    el.style.height = `${size}px`;
    el.style.transform = `translate3d(${p.x - size / 2}px, ${p.y - size / 2}px, 0)`;
    el.style.setProperty('--float-delay', `${(i * 0.62).toFixed(2)}s`);
    el.style.setProperty('--float-dur', `${(5.2 + i * 0.45).toFixed(2)}s`);
  });

  return 'constellation';
}

/**
 * Report overlaps and out-of-bounds cards. The dashboard's Layout Safety Check
 * calls this inside the preview frame.
 */
export function audit(stageEl, cards) {
  const problems = [];
  if (stageEl.dataset.mode === 'rail') return problems;

  const stage = stageEl.getBoundingClientRect();
  const boxes = cards.map((el) => el.getBoundingClientRect());

  boxes.forEach((a, i) => {
    if (a.left < stage.left - 1 || a.top < stage.top - 1
      || a.right > stage.right + 1 || a.bottom > stage.bottom + 1) {
      problems.push(`Card ${i + 1} sits outside the stage.`);
    }
    boxes.forEach((b, j) => {
      if (j <= i) return;
      if (a.left < b.right - 1 && b.left < a.right - 1
        && a.top < b.bottom - 1 && b.top < a.bottom - 1) {
        problems.push(`Cards ${i + 1} and ${j + 1} overlap.`);
      }
    });
  });
  return problems;
}

/** One arrange per animation frame, however many events fire. */
export function debounced(fn) {
  let queued = false;
  return (...args) => {
    if (queued) return;
    queued = true;
    requestAnimationFrame(() => { queued = false; fn(...args); });
  };
}

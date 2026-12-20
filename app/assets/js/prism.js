/**
 * The Prism Core - a slowly rotating faceted W gem, drawn on canvas.
 *
 * It is the light source: its glow colour is a live blend of the accents of all
 * active apps, and it snaps to a single accent when that app is tapped.
 */
export class PrismCore {
  constructor(canvas, opts = {}) {
    this.c = canvas;
    this.ctx = canvas.getContext('2d', { alpha: true });
    this.reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    this.dpr = Math.min(window.devicePixelRatio || 1, 2);
    this.angle = 0;
    this.raf = null;

    this.rgb = hexToRgb(opts.tint || '#7B4DFF');
    this.target = { ...this.rgb };

    const size = 92;
    this.size = size;
    canvas.width = Math.round(size * this.dpr);
    canvas.height = Math.round(size * this.dpr);
    this.ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);

    document.addEventListener('visibilitychange', () => (document.hidden ? this.stop() : this.start()));
    if (this.reduced) this.draw(); else this.start();
  }

  /** Blend a set of accents into one idle glow colour. */
  blend(hexes) {
    const list = (hexes || []).map(hexToRgb).filter(Boolean);
    if (!list.length) return;
    this.target = list.reduce((acc, c) => ({
      r: acc.r + c.r / list.length,
      g: acc.g + c.g / list.length,
      b: acc.b + c.b / list.length,
    }), { r: 0, g: 0, b: 0 });
  }

  /** Snap toward one app's accent when it is tapped. */
  setTint(hex) {
    const c = hexToRgb(hex);
    if (c) this.target = c;
  }

  currentHex() { return rgbToHex(this.rgb); }

  draw() {
    const ctx = this.ctx;
    const s = this.size;
    const cx = s / 2;
    const cy = s / 2;
    const R = s * 0.40;

    ctx.clearRect(0, 0, s, s);

    // Ease the live colour toward the target so a tap reads as a snap, not a cut.
    this.rgb.r += (this.target.r - this.rgb.r) * 0.09;
    this.rgb.g += (this.target.g - this.rgb.g) * 0.09;
    this.rgb.b += (this.target.b - this.rgb.b) * 0.09;
    const tint = `rgb(${this.rgb.r | 0},${this.rgb.g | 0},${this.rgb.b | 0})`;

    ctx.save();
    ctx.translate(cx, cy);
    ctx.rotate(this.angle);

    // Six-sided gem body with a facet seam through the middle.
    const pts = [];
    for (let i = 0; i < 6; i++) {
      const a = (Math.PI / 3) * i - Math.PI / 2;
      pts.push([Math.cos(a) * R, Math.sin(a) * R]);
    }

    const grad = ctx.createLinearGradient(-R, -R, R, R);
    grad.addColorStop(0, `rgba(${this.rgb.r | 0},${this.rgb.g | 0},${this.rgb.b | 0},.92)`);
    grad.addColorStop(1, 'rgba(12,10,28,.95)');

    ctx.beginPath();
    pts.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)));
    ctx.closePath();
    ctx.fillStyle = grad;
    ctx.fill();
    ctx.strokeStyle = 'rgba(255,255,255,.42)';
    ctx.lineWidth = 1;
    ctx.stroke();

    // Internal facets - the cut that makes it read as crystal, not a hexagon.
    ctx.beginPath();
    for (let i = 0; i < 6; i += 2) {
      ctx.moveTo(0, 0);
      ctx.lineTo(pts[i][0], pts[i][1]);
    }
    ctx.strokeStyle = 'rgba(255,255,255,.20)';
    ctx.lineWidth = 0.8;
    ctx.stroke();
    ctx.restore();

    // The W, upright and unrotated so the brand mark stays legible.
    ctx.save();
    ctx.translate(cx, cy);
    ctx.beginPath();
    const w = R * 0.86;
    ctx.moveTo(-w, -w * 0.42);
    ctx.lineTo(-w * 0.42, w * 0.52);
    ctx.lineTo(0, -w * 0.20);
    ctx.lineTo(w * 0.42, w * 0.52);
    ctx.lineTo(w, -w * 0.42);
    ctx.strokeStyle = '#fff';
    ctx.lineWidth = 2.1;
    ctx.lineJoin = 'round';
    ctx.lineCap = 'round';
    ctx.shadowColor = tint;
    ctx.shadowBlur = 10;
    ctx.stroke();
    ctx.restore();

    // Hand the live colour back to CSS so the halo tracks the gem.
    document.getElementById('app')?.style.setProperty('--core-glow', tint);
  }

  frame = () => {
    this.angle += 0.0014;          // ~0.08 degrees per frame
    this.draw();
    this.raf = requestAnimationFrame(this.frame);
  };

  start() { if (!this.raf && !this.reduced) this.raf = requestAnimationFrame(this.frame); }
  stop() { if (this.raf) { cancelAnimationFrame(this.raf); this.raf = null; } }
}

function hexToRgb(hex) {
  if (!hex) return null;
  let h = String(hex).trim().replace('#', '');
  if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
  if (h.length !== 6 || /[^0-9a-f]/i.test(h)) return null;
  return {
    r: parseInt(h.slice(0, 2), 16),
    g: parseInt(h.slice(2, 4), 16),
    b: parseInt(h.slice(4, 6), 16),
  };
}

function rgbToHex(c) {
  const p = (v) => Math.max(0, Math.min(255, v | 0)).toString(16).padStart(2, '0');
  return `#${p(c.r)}${p(c.g)}${p(c.b)}`;
}

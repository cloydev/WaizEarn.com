/**
 * The shard field - never circles.
 *
 * Five polygon types only: diamond, tall rhombus, kite, splinter, hexagon.
 * These are shards of the same crystal the Prism Core is cut from, so the
 * particle budget adapts to the device rather than dropping frames.
 */
const SHAPES = ['diamond', 'rhomb', 'kite', 'splinter', 'hex'];

export class ShardField {
  constructor(canvas, opts = {}) {
    this.c = canvas;
    this.ctx = canvas.getContext('2d', { alpha: true });
    this.tint = opts.tint || '#7B4DFF';
    this.reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    this.dpr = Math.min(window.devicePixelRatio || 1, 2);
    this.attract = null;
    this.raf = null;

    this.resize();
    this.seed();

    this._onResize = () => { this.resize(); this.seed(); };
    window.addEventListener('resize', this._onResize, { passive: true });
    document.addEventListener('visibilitychange', () => (document.hidden ? this.stop() : this.start()));

    if (this.reduced) this.paintOnce(); else this.start();
  }

  resize() {
    const r = this.c.getBoundingClientRect();
    this.w = Math.max(1, r.width);
    this.h = Math.max(1, r.height);
    this.c.width = Math.round(this.w * this.dpr);
    this.c.height = Math.round(this.h * this.dpr);
    this.ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);
  }

  seed() {
    // Adaptive budget: a low-end Android must still hold 60fps.
    const cores = navigator.hardwareConcurrency || 4;
    const budget = this.reduced
      ? 14
      : Math.round(Math.min(64, ((this.w * this.h) / 9000) * (cores >= 6 ? 1 : 0.62)));
    this.parts = Array.from({ length: Math.max(8, budget) }, () => this.mk());
  }

  mk() {
    const depth = Math.random();          // 0 = far, 1 = near -> parallax
    return {
      x: Math.random() * this.w,
      y: Math.random() * this.h,
      s: 3 + depth * 10,
      a: Math.random() * Math.PI * 2,
      spin: (Math.random() - 0.5) * 0.010,
      vx: (Math.random() - 0.5) * 0.16 * (0.4 + depth),
      vy: -(0.08 + Math.random() * 0.26) * (0.4 + depth),
      alpha: 0.10 + depth * 0.42,
      depth,
      shape: SHAPES[(Math.random() * SHAPES.length) | 0],
    };
  }

  path(p) {
    const ctx = this.ctx;
    const s = p.s;
    ctx.beginPath();
    switch (p.shape) {
      case 'diamond':
        ctx.moveTo(0, -s); ctx.lineTo(s * 0.62, 0); ctx.lineTo(0, s); ctx.lineTo(-s * 0.62, 0);
        break;
      case 'rhomb':
        ctx.moveTo(0, -s * 1.5); ctx.lineTo(s * 0.42, 0); ctx.lineTo(0, s * 1.5); ctx.lineTo(-s * 0.42, 0);
        break;
      case 'kite':
        ctx.moveTo(0, -s * 1.25); ctx.lineTo(s * 0.66, -s * 0.1); ctx.lineTo(0, s); ctx.lineTo(-s * 0.66, -s * 0.1);
        break;
      case 'splinter':
        ctx.moveTo(0, -s * 1.9); ctx.lineTo(s * 0.20, s * 0.5); ctx.lineTo(-s * 0.14, s * 1.1);
        break;
      case 'hex':
      default:
        for (let i = 0; i < 6; i++) {
          const A = (Math.PI / 3) * i - Math.PI / 2;
          const x = Math.cos(A) * s;
          const y = Math.sin(A) * s;
          if (i) ctx.lineTo(x, y); else ctx.moveTo(x, y);
        }
        break;
    }
    ctx.closePath();
  }

  draw() {
    const ctx = this.ctx;
    ctx.clearRect(0, 0, this.w, this.h);
    ctx.globalCompositeOperation = 'lighter';
    for (const p of this.parts) {
      ctx.save();
      ctx.translate(p.x, p.y);
      ctx.rotate(p.a);
      ctx.globalAlpha = p.alpha;
      ctx.fillStyle = this.tint;
      this.path(p);
      ctx.fill();
      // The cut edge catching the light.
      ctx.globalAlpha = p.alpha * 0.85;
      ctx.strokeStyle = 'rgba(255,255,255,.55)';
      ctx.lineWidth = 0.6;
      ctx.stroke();
      ctx.restore();
    }
    ctx.globalCompositeOperation = 'source-over';
  }

  frame = () => {
    for (const p of this.parts) {
      if (this.attract) {
        const dx = this.attract.x - p.x;
        const dy = this.attract.y - p.y;
        const d = Math.hypot(dx, dy) || 1;
        const f = this.attract.strength * (1 - Math.min(d / 420, 1));
        p.vx += (dx / d) * f;
        p.vy += (dy / d) * f;
      }
      p.x += p.vx;
      p.y += p.vy;
      p.a += p.spin;
      if (p.y < -30) { p.y = this.h + 20; p.x = Math.random() * this.w; }
      if (p.y > this.h + 40) { p.y = -20; }
      if (p.x < -30) p.x = this.w + 20;
      if (p.x > this.w + 30) p.x = -20;
    }
    this.draw();
    this.raf = requestAnimationFrame(this.frame);
  };

  paintOnce() { this.draw(); }
  setTint(hex) { if (hex) this.tint = hex; }

  /** Pull every shard toward the tapped card for the launch sequence. */
  converge(x, y) {
    if (this.reduced) return;
    this.attract = { x, y, strength: 0.09 };
    setTimeout(() => { this.attract = null; }, 520);
  }

  start() { if (!this.raf && !this.reduced) this.raf = requestAnimationFrame(this.frame); }
  stop() { if (this.raf) { cancelAnimationFrame(this.raf); this.raf = null; } }
}

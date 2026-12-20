/**
 * The earnings rail.
 *
 * Refreshes from the API while the tab is visible, and cycles the secondary
 * rows so more people appear without the rail ever getting taller.
 */
import { runOdometers } from './odometer.js';

const REFRESH_MS = 45000;
const CYCLE_MS = 4500;

export class Rail {
  constructor(root, opts = {}) {
    this.root = root;
    this.body = root.querySelector('#railBody');
    this.label = root.querySelector('.rail-label');
    this.base = opts.base || '';
    this.reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    this.all = [];
    this.offset = 0;
    this.timers = [];

    runOdometers(this.root);
    dropDeadFaces(this.root);
    this.start();
    document.addEventListener('visibilitychange', () => (document.hidden ? this.stop() : this.start()));
  }

  start() {
    this.stop();
    this.timers.push(setInterval(() => this.refresh(), REFRESH_MS));
    if (!this.reduced) this.timers.push(setInterval(() => this.cycle(), CYCLE_MS));
    this.refresh();
  }

  stop() {
    this.timers.forEach(clearInterval);
    this.timers = [];
  }

  async refresh() {
    if (document.hidden) return;
    try {
      const r = await fetch(`${this.base}/api/leaderboard.php`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      const j = await r.json();
      if (!j || !Array.isArray(j.earners)) return;
      this.all = j.earners;
      this.offset = 0;
      if (this.label && j.label) this.label.textContent = j.label;
      const week = this.root.querySelector('.rail-week');
      if (week && j.week) week.textContent = j.week + ' · Mon–Sun';
      this.paint();
    } catch (_) {
      // A failed refresh keeps whatever is already on screen. The rail is
      // decoration for a launcher, never a reason to show an error.
    }
  }

  /** Rotate which of the non-leading earners occupy rows 2..n. */
  cycle() {
    if (this.all.length <= 1) return;
    const followers = this.all.length - 1;
    const slots = Math.max(0, this.root.querySelectorAll('.rail-row').length);
    if (followers <= slots) return;
    this.offset = (this.offset + 1) % followers;
    this.paint(true);
  }

  paint(animated = false) {
    if (!this.body || !this.all.length) return;

    const esc = (v) => {
      const d = document.createElement('div');
      d.textContent = String(v ?? '');
      return d.innerHTML;
    };

    // The same face the server renders, so a refresh never changes the layout.
    // The initial is always there; a photo sits on top and is dropped if it fails.
    const face = (r, small) => `<span class="rail-face${small ? ' sm' : ''}" aria-hidden="true"><span>${esc(r.initial || '?')}</span>${
      r.avatar ? `<img src="${esc(r.avatar)}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">` : ''
    }</span>`;

    const lead = this.all[0];
    const followers = this.all.slice(1);
    const slots = Math.max(0, Math.min(followers.length, (this.root.dataset.rows | 0) || followers.length));
    const shown = [];
    for (let i = 0; i < slots; i++) {
      shown.push(followers[(this.offset + i) % followers.length]);
    }

    // Each app's share in the viewer's money, the same line the server renders.
    // One app: its name, since its share would only repeat the total.
    const parts = Array.isArray(lead.parts) ? lead.parts : [];
    const partsHtml = parts.map((p) => `<span class="rail-part"><i style="--pip:${esc(p.accent)}"></i>${
      esc(parts.length === 1 ? p.name : p.money)}</span>`).join('');

    this.body.innerHTML = `
      <article class="rail-lead">
        <span class="crest" aria-hidden="true">1</span>
        ${face(lead, false)}
        <span class="rail-who">
          <b>${esc(lead.name)}</b>
          ${partsHtml ? `<small class="rail-sub rail-parts" aria-label="${esc(lead.breakdown || '')}">${partsHtml}</small>` : ''}
        </span>
        <span class="rail-money">
          <b>${esc(lead.peso)}</b>
          ${lead.local ? `<small>${esc(lead.local)}</small>` : ''}
        </span>
      </article>
      ${shown.map((r) => `
      <article class="rail-row${animated ? ' cycling' : ''}"${r.breakdown ? ` title="${esc(r.breakdown)}"` : ''}>
        <span class="rail-rank">${Number(r.rank) || ''}</span>
        ${face(r, true)}
        <b>${esc(r.name)}</b>
        <span>${esc(r.peso)}</span>
      </article>`).join('')}`;
    dropDeadFaces(this.body);
  }
}

/* A photo that cannot load (an expired Telegram link, a blocked host) is
   removed, so the initial underneath shows instead of a broken image. */
function dropDeadFaces(root) {
  root.querySelectorAll('.rail-face img').forEach((img) => {
    const drop = () => img.remove();
    if (img.complete && img.naturalWidth === 0) drop();
    else img.addEventListener('error', drop, { once: true });
  });
}

/**
 * The 620ms launch sequence.
 *
 *    0ms  haptic, card presses to 0.96
 *   40ms  core glow snaps to the app accent, shards retint
 *   80ms  shards converge on the card
 *  120ms  card scales to 1.06 with a white edge flare
 *  300ms  accent bloom expands, the rest of the stage dims to 35%
 *  480ms  the click is logged (fire and forget)
 *  620ms  the deep link fires
 *
 * One orchestrated moment, then Telegram takes over.
 */
import { haptic, openLink } from './telegram.js';

let isLaunching = false;

export function bindLaunch({ stage, gems, shards, core, base }) {
  gems.forEach((gem) => {
    // A maintenance or coming-soon card is rendered as a span with no href.
    // It stays on the stage but must never run the launch sequence.
    if (gem.classList.contains('is-locked')) return;
    gem.addEventListener('click', (event) => {
      // Modified clicks keep their normal browser behaviour.
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.button > 0) return;
      event.preventDefault();
      run(gem, { stage, shards, core, base });
    });
  });
}

function run(gem, { stage, shards, core, base }) {
  if (isLaunching) return;      // a double tap must never fire twice
  isLaunching = true;

  const accent = gem.dataset.accent || '#7B4DFF';
  const slug = gem.dataset.slug || '';
  const url = gem.getAttribute('href') || '';
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;

  if (reduced) {
    // No choreography, but the click is still logged before leaving.
    logLaunch(base, slug);
    openLink(url);
    setTimeout(() => { isLaunching = false; }, 1200);
    return;
  }

  const stageBox = stage.getBoundingClientRect();
  const gemBox = gem.getBoundingClientRect();
  const cx = gemBox.left - stageBox.left + gemBox.width / 2;
  const cy = gemBox.top - stageBox.top + gemBox.height / 2;

  haptic('medium');
  gem.classList.add('pressing');

  const at = (ms, fn) => setTimeout(fn, ms);

  at(40, () => {
    if (core) core.setTint(accent);
    if (shards) shards.setTint(accent);
  });

  at(80, () => { if (shards) shards.converge(cx, cy); });

  at(120, () => {
    gem.classList.remove('pressing');
    gem.classList.add('launching');
  });

  at(300, () => {
    const name = gem.querySelector('.app-name')?.textContent?.trim() || 'the app';
    const note = document.createElement('span');
    note.className = 'opening';
    note.style.setProperty('--accent', accent);
    note.innerHTML = '<i></i>';
    note.appendChild(document.createTextNode('Opening ' + name + '\u2026'));
    stage.appendChild(note);
    setTimeout(() => note.remove(), 1400);
  });

  at(300, () => {
    stage.classList.add('dimmed');
    const bloom = document.createElement('span');
    bloom.className = 'launch-bloom';
    bloom.style.setProperty('--accent', accent);
    bloom.style.left = `${cx}px`;
    bloom.style.top = `${cy}px`;
    stage.appendChild(bloom);
    setTimeout(() => bloom.remove(), 460);
  });

  at(480, () => logLaunch(base, slug));

  at(620, () => {
    openLink(url);
    // Telegram may keep this page alive behind the new one, so put the stage
    // back rather than leaving it dimmed if the user returns.
    setTimeout(() => {
      gem.classList.remove('launching');
      stage.classList.remove('dimmed');
      isLaunching = false;
    }, 900);
  });
}

function logLaunch(base, slug) {
  if (!slug) return;
  const initData = (window.Telegram && window.Telegram.WebApp && window.Telegram.WebApp.initData) || '';
  try {
    fetch(`${base}/api/launch.php`, {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: true,                 // survives the navigation
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ slug, initData }),
    }).catch(() => {});
  } catch (_) { /* logging must never block a launch */ }
}

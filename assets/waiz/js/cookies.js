/*
 * Waiz Earn — cookies.php#choices: show which preferences this browser holds
 * and clear them. Only the keys listed on that page are touched.
 */
const KEYS = ['waiz_theme_mode', 'waiz_theme', 'waiz_textsize', 'waiz_contrast', 'waiz_motion', 'waiz_underline', 'waiz_effects', 'waiz_sound'];
const list = document.querySelector('[data-store-list]');
const status = document.querySelector('[data-clear-status]');

function read() {
  const out = [];
  KEYS.forEach((k) => { try { const v = localStorage.getItem(k); if (v !== null) out.push(`${k} = ${v}`); } catch { /* storage blocked */ } });
  return out;
}
function paint() {
  if (!list) return;
  let blocked = false;
  try { localStorage.getItem('waiz_theme_mode'); } catch { blocked = true; }
  const items = read();
  list.textContent = blocked ? 'This browser blocks local storage, so nothing is saved.' : (items.length ? items.join(' · ') : 'Nothing saved — the defaults are in use.');
}
document.querySelector('[data-clear-prefs]')?.addEventListener('click', () => {
  KEYS.forEach((k) => { try { localStorage.removeItem(k); } catch { /* ignore */ } });
  // Re-apply the defaults through the shell, which also updates the footer chips.
  document.querySelector('[data-prefs-reset]')?.click();
  paint();
  if (status) status.textContent = 'Preferences cleared. Defaults are back.';
});
document.addEventListener('waiz:prefs', paint);
paint();
// Arriving on #choices: move focus there so keyboard and screen-reader users land on the controls.
if (location.hash === '#choices') document.getElementById('choices')?.focus({ preventScroll: true });

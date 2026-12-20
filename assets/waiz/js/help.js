/*
 * Waiz Earn — help page: filter the questions as you type.
 * Every answer is in the HTML already; this only hides the ones that do not match.
 */
const input = document.querySelector('[data-faq-search]');
const list = document.querySelector('[data-faq]');
const empty = document.querySelector('[data-faq-empty]');
if (input && list) {
  const items = Array.from(list.querySelectorAll('details'));
  const norm = (s) => s.toLocaleLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  const text = new Map(items.map((d) => [d, norm(d.textContent || '')]));
  let t = 0;
  const run = () => {
    const q = norm(input.value.trim());
    const words = q.split(/\s+/).filter(Boolean);
    let shown = 0;
    items.forEach((d) => {
      const ok = !words.length || words.every((w) => text.get(d).includes(w));
      d.hidden = !ok;
      if (ok) shown++;
    });
    if (empty) empty.hidden = shown > 0;
  };
  input.addEventListener('input', () => { clearTimeout(t); t = setTimeout(run, 120); });
  input.addEventListener('keydown', (e) => { if (e.key === 'Escape' && input.value) { input.value = ''; run(); } });
  // A deep link to one question opens it.
  if (location.hash && /^#q\d+$/.test(location.hash)) { const d = document.querySelector(location.hash); if (d) d.open = true; }
}

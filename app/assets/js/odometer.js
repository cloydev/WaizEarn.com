/**
 * Money count-up.
 *
 * The figure is already correct in the HTML; this only animates from zero to it
 * on first paint. Reduced motion skips straight to the final value, and the
 * currency prefix/suffix are preserved exactly as the server formatted them.
 */
export function odometer(el, opts = {}) {
  if (!el) return;
  const finalText = el.textContent;
  // Split the server's formatted string so the symbol and any suffix survive.
  const match = finalText.match(/^(\D*)([\d.,]+)(.*)$/);
  if (!match) return;
  const [, prefix, , suffix] = match;
  // data-odometer historically carries PHP. Animate the converted number
  // actually printed by the server, so foreign balances never count in pesos.
  const target = Number(match[2].replace(/,/g, ''));
  if (!Number.isFinite(target) || target <= 0) return;

  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const dur = opts.duration ?? 900;
  const decimals = (match[2].split('.')[1] || '').length;
  const start = performance.now();
  const ease = (t) => 1 - Math.pow(1 - t, 3);   // matches --ease-facet closely

  const step = (now) => {
    const t = Math.min(1, (now - start) / dur);
    const value = target * ease(t);
    el.textContent = prefix + value.toLocaleString(undefined, {
      minimumFractionDigits: decimals,
      maximumFractionDigits: decimals,
    }) + suffix;
    if (t < 1) requestAnimationFrame(step);
    else el.textContent = finalText;   // land exactly on the server's string
  };
  el.textContent = prefix + (0).toLocaleString(undefined, {
    minimumFractionDigits: decimals, maximumFractionDigits: decimals,
  }) + suffix;
  requestAnimationFrame(step);
}

export function runOdometers(root = document) {
  root.querySelectorAll('[data-odometer]').forEach((el) => odometer(el));
}

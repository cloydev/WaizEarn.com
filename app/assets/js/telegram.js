/**
 * Telegram WebApp wrapper.
 *
 * Everything here degrades to a no-op outside Telegram so the hub still renders
 * and still launches in a plain browser (the dashboard preview relies on that).
 */
const tg = window.Telegram && window.Telegram.WebApp ? window.Telegram.WebApp : null;

export function boot() {
  if (!tg) {
    // Outside Telegram there is no stable viewport event, so pin the shell to
    // the visual viewport once and follow resizes.
    const setVH = () => document.documentElement.style.setProperty('--tg-vh', window.innerHeight + 'px');
    setVH();
    window.addEventListener('resize', setVH, { passive: true });
    return { ok: false, user: null, initData: '' };
  }

  try { tg.ready(); tg.expand(); } catch (_) { /* older clients */ }
  // Stops Telegram's drag-to-close from fighting the stage.
  if (typeof tg.disableVerticalSwipes === 'function') { try { tg.disableVerticalSwipes(); } catch (_) {} }
  if (typeof tg.setHeaderColor === 'function') { try { tg.setHeaderColor('#06050F'); } catch (_) {} }
  if (typeof tg.setBackgroundColor === 'function') { try { tg.setBackgroundColor('#06050F'); } catch (_) {} }

  const setVH = () => document.documentElement.style
    .setProperty('--tg-vh', (tg.viewportStableHeight || window.innerHeight) + 'px');
  setVH();
  try { tg.onEvent('viewportChanged', setVH); } catch (_) {}
  window.addEventListener('resize', setVH, { passive: true });

  return {
    ok: true,
    user: (tg.initDataUnsafe && tg.initDataUnsafe.user) || null,
    initData: tg.initData || '',
  };
}

export function haptic(style = 'medium') {
  try { tg && tg.HapticFeedback && tg.HapticFeedback.impactOccurred(style); } catch (_) {}
}

export function notify(type = 'success') {
  try { tg && tg.HapticFeedback && tg.HapticFeedback.notificationOccurred(type); } catch (_) {}
}

/** Open a Telegram link, falling back to plain navigation in a browser. */
export function openLink(url, type = 'telegram') {
  if (!url) return;
  try {
    if (tg && type === 'telegram' && typeof tg.openTelegramLink === 'function') {
      tg.openTelegramLink(url);
      return;
    }
    if (tg && typeof tg.openLink === 'function') {
      tg.openLink(url);
      return;
    }
  } catch (_) { /* fall through */ }
  window.location.href = url;
}

export const isTelegram = () => !!tg;

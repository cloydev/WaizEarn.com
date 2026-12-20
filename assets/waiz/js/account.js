/*
 * Waiz Earn — Account tools (legacy migration).
 *
 * Firebase is imported ONLY here, and only when the button is pressed: the same
 * project and the same signInWithPopup flow as before. The ID token is verified
 * on the server; nothing about the identity is trusted from this page.
 * POST contract (unchanged): google_login {credential, photo},
 * merge_to_telegram_username {telegram_username}, logout.
 */
const cfg = {
  apiKey: 'AIzaSyB8xQMc0OB4tC2SjcI7XQnEOAmc6Pd5Il0',
  authDomain: 'waiz-support.firebaseapp.com',
  projectId: 'waiz-support',
  storageBucket: 'waiz-support.firebasestorage.app',
  messagingSenderId: '757219126931',
  appId: '1:757219126931:web:965ab528467ca697946766',
};

let authPromise = null;
function loadAuth() {
  if (!authPromise) {
    authPromise = Promise.all([
      import('https://www.gstatic.com/firebasejs/12.12.1/firebase-app.js'),
      import('https://www.gstatic.com/firebasejs/12.12.1/firebase-auth.js'),
    ]).then(([appMod, authMod]) => {
      const auth = authMod.getAuth(appMod.initializeApp(cfg));
      const provider = new authMod.GoogleAuthProvider();
      provider.setCustomParameters({ prompt: 'select_account' });
      provider.addScope('email'); provider.addScope('profile');
      return { authMod, auth, provider };
    });
    authPromise.catch(() => { authPromise = null; });
  }
  return authPromise;
}

const show = (el, text, tone) => { if (!el) return; el.hidden = !text; el.textContent = text || ''; el.className = 'status-msg' + (tone ? ' is-' + tone : ''); };

async function post(body) {
  const res = await fetch('account-tools.php', {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
    body: new URLSearchParams(body).toString(),
  });
  return res.json();
}

const busy = (btn, on, label) => {
  if (!btn) return;
  const span = btn.querySelector('span');
  if (on) { btn.dataset.label = span ? span.textContent : btn.textContent; btn.setAttribute('aria-disabled', 'true'); if (span) span.textContent = label; }
  else { btn.removeAttribute('aria-disabled'); if (span && btn.dataset.label) span.textContent = btn.dataset.label; }
};

document.getElementById('googleBtn')?.addEventListener('click', async (ev) => {
  const btn = ev.currentTarget, msg = document.getElementById('authMsg');
  if (btn.getAttribute('aria-disabled') === 'true') return;
  busy(btn, true, 'Opening Google…');
  show(msg, '');
  try {
    const { authMod, auth, provider } = await loadAuth();
    const result = await authMod.signInWithPopup(auth, provider);
    const cred = authMod.GoogleAuthProvider.credentialFromResult(result);
    const idToken = String(cred?.idToken || '').trim();
    if (!idToken) throw new Error('no token');
    const out = await post({ action: 'google_login', credential: idToken, photo: String(result?.user?.photoURL || '') });
    if (out && out.ok) { show(msg, 'Signed in. Loading the next step…', 'ok'); location.reload(); return; }
    show(msg, (out && (out.msg || out.error)) || 'Sign-in could not be completed.', 'bad');
  } catch (err) {
    const code = String(err?.code || '');
    show(msg, code.includes('popup-closed') ? 'Sign-in was cancelled.' : code.includes('popup-blocked') ? 'Your browser blocked the Google window. Allow pop-ups for this site and try again.' : 'Sign-in could not be completed. Please try again.', 'bad');
  } finally { busy(btn, false); }
});

const mergeForm = document.getElementById('mergeForm');
mergeForm?.addEventListener('submit', async (ev) => {
  if (ev.submitter && ev.submitter.getAttribute('form') === 'logoutForm') return;
  ev.preventDefault();
  const input = document.getElementById('tgUser');
  const err = document.getElementById('tgErr');
  const field = document.getElementById('tgField');
  const msg = document.getElementById('mergeMsg');
  const btn = mergeForm.querySelector('button[type=submit]:not([form])');
  input.value = input.value.trim().replace(/^@+/, '');
  if (!/^[A-Za-z0-9_.-]{3,32}$/.test(input.value)) {
    err.textContent = 'Enter your Telegram username: 3 to 32 letters, numbers, underscores, dots or hyphens, without the @.';
    err.hidden = false; field.setAttribute('data-invalid', ''); input.setAttribute('aria-invalid', 'true'); input.focus();
    return;
  }
  err.hidden = true; field.removeAttribute('data-invalid'); input.removeAttribute('aria-invalid');
  if (btn?.getAttribute('aria-disabled') === 'true') return;
  busy(btn, true, 'Moving…');
  try {
    const out = await post(Object.fromEntries(new FormData(mergeForm)));
    if (out && out.ok) { show(msg, out.msg || 'Balance moved.', 'ok'); setTimeout(() => location.reload(), 1400); }
    else { show(msg, (out && (out.msg || out.error)) || 'That could not be completed.', 'bad'); input.focus(); }
  } catch {
    show(msg, 'Network problem. Your entry is kept — please try again.', 'bad');
  } finally { busy(btn, false); }
});

/* Sign out without leaving the page on a raw server response. */
document.querySelectorAll('form[data-logout]').forEach((f) => f.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  try { await post({ action: 'logout' }); } catch { /* reload anyway */ }
  location.reload();
}));

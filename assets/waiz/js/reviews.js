/*
 * Waiz Earn — write, edit or delete your review (reviews.php).
 *
 * Talks to the unchanged backend on index.php: get_ratings (who am I, may I
 * review, my review, a CSRF token), submit_rating and delete_review. The server
 * decides eligibility and validates every field; this script shows its answer
 * next to the field and in a summary, and never clears what was typed when a
 * save fails.
 */
const box = document.getElementById('rvWeb');
if (box) init();

function init() {
  const stateEl = document.getElementById('rvWebState');
  const form = document.getElementById('rvForm');
  const msg = document.getElementById('rvWebMsg');
  const errBox = document.getElementById('rvErrors');
  const starsErr = document.getElementById('rvStarsErr');
  const btnSave = document.getElementById('rvWebSave');
  const btnDel = document.getElementById('rvWebDelete');
  const title = document.getElementById('rvWebTitle');
  const body = document.getElementById('rvWebBody');
  const display = document.getElementById('rvWebDisplay');
  const starBtns = Array.from(box.querySelectorAll('[data-star]'));
  let csrf = '', stars = 0, busy = false;

  const setState = (text, tone = '') => {
    stateEl.className = 'status-msg' + (tone ? ' is-' + tone : '');
    const span = stateEl.querySelector('span'); if (span) span.textContent = text; else stateEl.textContent = text;
  };
  const post = (data) => {
    const fd = new FormData();
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    return fetch('index.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });
  };

  /* Stars: a radio group with a roving tab stop and arrow keys. */
  function paintStars() {
    starBtns.forEach((b) => {
      const n = Number(b.dataset.star);
      b.classList.toggle('on', n <= stars);
      b.setAttribute('aria-checked', n === stars ? 'true' : 'false');
      b.tabIndex = (stars ? n === stars : n === 1) ? 0 : -1;
    });
  }
  starBtns.forEach((b) => {
    b.addEventListener('click', () => { stars = Number(b.dataset.star); paintStars(); clearStarErr(); });
    b.addEventListener('keydown', (e) => {
      const i = starBtns.indexOf(b);
      let j = null;
      if (e.key === 'ArrowRight' || e.key === 'ArrowUp') j = Math.min(4, i + 1);
      if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') j = Math.max(0, i - 1);
      if (e.key === 'Home') j = 0;
      if (e.key === 'End') j = 4;
      if (j === null) return;
      e.preventDefault();
      stars = j + 1; paintStars(); clearStarErr(); starBtns[j].focus();
    });
  });
  function clearStarErr() { starsErr.hidden = true; document.getElementById('rvStarsField').removeAttribute('data-invalid'); }

  function showErrors(list) {
    const ul = errBox.querySelector('ul');
    ul.innerHTML = '';
    list.forEach(([text, targetId]) => {
      const li = document.createElement('li');
      const a = document.createElement('a');
      a.href = '#' + targetId; a.textContent = text;
      a.addEventListener('click', (e) => { e.preventDefault(); const t = document.getElementById(targetId); (t?.querySelector?.('[tabindex="0"]') || t)?.focus(); });
      li.appendChild(a); ul.appendChild(li);
    });
    errBox.hidden = list.length === 0;
    if (list.length) errBox.focus();
  }
  function say(text, tone) { msg.hidden = !text; msg.textContent = text || ''; msg.className = 'status-msg' + (tone ? ' is-' + tone : ''); }

  function paint(me) {
    const mine = me && me.mine;
    form.hidden = true;
    if (!me || !me.signed_in) { setState('You are not signed in on this website. Sign in through Account tools, or write your review inside Learnify.'); return; }
    if (mine && mine.status === 'hidden') { setState('Your review was hidden by moderation: ' + (mine.moderation_reason || 'policy') + '. Contact support if you disagree.', 'warn'); return; }
    if (!me.eligible && !mine) { setState(me.reason || 'Reviews open after your first reward in an app.'); return; }
    setState(mine ? 'Your review is published. You can edit or delete it.' : 'One review per account, published as you write it.', 'ok');
    form.hidden = false;
    if (mine) {
      stars = Number(mine.stars) || 0;
      title.value = mine.title || '';
      body.value = mine.body || '';
      display.value = mine.display_mode === 'anonymous' ? 'anonymous' : 'masked';
    }
    btnDel.hidden = !mine;
    btnSave.textContent = mine ? 'Save changes' : 'Publish review';
    paintStars();
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (busy) return;
    say('');
    if (!stars) {
      starsErr.hidden = false;
      document.getElementById('rvStarsField').setAttribute('data-invalid', '');
      showErrors([['Choose 1 to 5 stars.', 'rvStarsField']]);
      return;
    }
    showErrors([]);
    busy = true; btnSave.setAttribute('aria-disabled', 'true');
    post({ action: 'submit_rating', csrf_token: csrf, stars, title: title.value, body: body.value, display: display.value })
      .then((r) => {
        if (r.ok) { say(r.msg || 'Saved.', 'ok'); setTimeout(() => location.reload(), 900); return; }
        // The server's reason, beside the field it concerns when we can tell, and in the summary.
        const m = r.msg || 'Could not save your review.';
        const target = /star/i.test(m) ? 'rvStarsField' : (/phone|email|wallet|characters/i.test(m) ? 'rvWebBody' : 'rvWebSave');
        showErrors([[m, target]]);
        if (r.me) { const keep = { t: title.value, b: body.value, d: display.value, s: stars }; paint(r.me); title.value = keep.t; body.value = keep.b; display.value = keep.d; stars = keep.s; paintStars(); }
      })
      .catch(() => { showErrors([['Could not reach the server. Your text is still here — please try again.', 'rvWebSave']]); })
      .finally(() => { busy = false; btnSave.removeAttribute('aria-disabled'); });
  });

  btnDel.addEventListener('click', () => {
    if (busy || !window.confirm('Delete your review? You can write a new one later.')) return;
    busy = true;
    post({ action: 'delete_review', csrf_token: csrf })
      .then((r) => { say(r.msg || '', r.ok ? 'ok' : 'bad'); if (r.ok) setTimeout(() => location.reload(), 900); })
      .catch(() => say('Could not reach the server. Please try again.', 'bad'))
      .finally(() => { busy = false; });
  });

  post({ action: 'get_ratings' })
    .then((r) => { csrf = r.csrf || ''; paint(r.me); box.dataset.state = 'ready'; })
    .catch(() => { setState('Could not check your sign-in right now. Please try again later.', 'bad'); box.dataset.state = 'error'; });
}

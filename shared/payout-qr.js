/* Payout QR picker (2026-10-22), shared by every app's wallet form.
 *
 * A player chooses "Account details" or "QR code". The QR box reads the image
 * they pick, shrinks it to at most 1200 px on a white background (a transparent
 * QR on a dark screen still scans), and keeps it as a data URL the app sends
 * with its form. The server checks and stores it (shared/payout-qr.php).
 *
 *   root.innerHTML = WaizPayoutQr.switchHtml('details', {details:'Account details', qr:'QR code'})
 *                  + WaizPayoutQr.boxHtml({url: savedQrUrl, title:'Upload your QR', hint:'…'});
 *   const qr = WaizPayoutQr.bind(root, {onMode: m => …});
 *   qr.mode()  → 'details' | 'qr'      qr.image() → data URL of a NEW image, or ''
 *   qr.hasImage() → a new image, or the saved one still shown
 */
(function () {
  'use strict';
  if (window.WaizPayoutQr) return;

  var CSS = '.pqr-mode{display:grid;grid-template-columns:1fr 1fr;gap:4px;padding:4px;border-radius:12px;background:rgba(127,127,160,.16);margin:0 0 10px}' +
    '.pqr-mode button{min-height:38px;border:0;border-radius:9px;background:transparent;color:inherit;font:inherit;font-size:13.5px;font-weight:750;opacity:.72;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px}' +
    '.pqr-mode button[aria-checked="true"]{opacity:1;background:rgba(255,255,255,.14);box-shadow:0 1px 3px rgba(0,0,0,.25),inset 0 0 0 1px rgba(255,255,255,.18)}' +
    '.pqr-mode svg,.pqr-ph svg{width:17px;height:17px;flex:none;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}' +
    '.pqr{display:grid;gap:6px;margin:0 0 10px}.pqr[hidden],.pqr-mode[hidden]{display:none!important}' +
    '.pqr-drop{position:relative;display:grid;place-items:center;width:100%;min-height:150px;padding:10px;border:1.5px dashed rgba(160,160,200,.55);border-radius:14px;background:rgba(127,127,160,.08);color:inherit;font:inherit;cursor:pointer}' +
    '.pqr-drop:focus-visible{outline:2px solid #8B8CF8;outline-offset:2px}' +
    '.pqr-drop img{display:block;max-width:100%;max-height:220px;border-radius:10px;background:#fff;object-fit:contain}' +
    '.pqr-ph{display:grid;justify-items:center;gap:6px;font-size:13.5px;font-weight:750;text-align:center}.pqr-ph svg{width:30px;height:30px;opacity:.8}' +
    '.pqr-ph small{font-weight:600;opacity:.7;font-size:12px}' +
    '.pqr-change{position:absolute;right:8px;bottom:8px;padding:5px 10px;border-radius:999px;background:rgba(10,15,33,.78);color:#fff;font-size:12px;font-weight:750}' +
    '.pqr-note{font-size:12px;opacity:.72;line-height:1.4}.pqr-err{font-size:12.5px;font-weight:700;color:#FF8F9A;min-height:0}.pqr-err:empty{display:none}';
  var QR_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3h-3zM20 14v1M14 20h1M18 18h3v3"/></svg>';
  var TEXT_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M7 10h6M7 14h10"/></svg>';

  function style() {
    if (document.getElementById('pqr-style')) return;
    var s = document.createElement('style'); s.id = 'pqr-style'; s.textContent = CSS;
    (document.head || document.documentElement).appendChild(s);
  }
  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function switchHtml(mode, labels) {
    var l = labels || {};
    var m = mode === 'qr' ? 'qr' : 'details';
    return '<div class="pqr-mode" role="radiogroup" aria-label="' + esc(l.aria || 'Payout details') + '">' +
      '<button type="button" role="radio" data-pqr-mode="details" aria-checked="' + (m === 'details') + '">' + TEXT_ICON + '<span>' + esc(l.details || 'Account details') + '</span></button>' +
      '<button type="button" role="radio" data-pqr-mode="qr" aria-checked="' + (m === 'qr') + '">' + QR_ICON + '<span>' + esc(l.qr || 'QR code') + '</span></button></div>';
  }
  function boxHtml(o) {
    var opt = o || {};
    var img = opt.url ? '<img src="' + esc(opt.url) + '" alt="' + esc(opt.alt || 'Your payout QR code') + '"><span class="pqr-change">' + esc(opt.change || 'Change') + '</span>' : '';
    return '<div class="pqr" data-pqr' + (opt.hidden ? ' hidden' : '') + (opt.url ? ' data-saved="1"' : '') + '>' +
      '<input type="file" accept="image/png,image/jpeg,image/webp,image/*" hidden data-pqr-file>' +
      '<button type="button" class="pqr-drop" data-pqr-pick aria-label="' + esc(opt.title || 'Upload your QR code') + '">' +
      (img || '<span class="pqr-ph">' + QR_ICON + '<span>' + esc(opt.title || 'Upload your QR code') + '</span><small>' + esc(opt.sub || 'PNG, JPG or WebP') + '</small></span>') +
      '</button>' +
      (opt.hint ? '<small class="pqr-note">' + esc(opt.hint) + '</small>' : '') +
      '<small class="pqr-err" role="alert" data-pqr-err></small></div>';
  }

  /** Shrinks the picked image; resolves {dataUrl,width,height}. */
  function read(file) {
    return new Promise(function (resolve, reject) {
      if (!file) return reject(new Error('Choose an image of your QR code.'));
      if (file.size > 15 * 1024 * 1024) return reject(new Error('That image is too large. Use a screenshot of the QR.'));
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        try {
          var w0 = img.naturalWidth, h0 = img.naturalHeight;
          if (w0 < 80 || h0 < 80) throw new Error('That image is too small to scan. Use a clear screenshot of the QR.');
          var s = Math.min(1, 1200 / Math.max(w0, h0));
          var w = Math.max(1, Math.round(w0 * s)), h = Math.max(1, Math.round(h0 * s));
          var c = document.createElement('canvas'); c.width = w; c.height = h;
          var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, w, h);
          g.imageSmoothingEnabled = s < 1; g.drawImage(img, 0, 0, w, h);
          var out = c.toDataURL('image/png');
          if (out.length > 1800000) out = c.toDataURL('image/jpeg', 0.9);
          resolve({ dataUrl: out, width: w, height: h });
        } catch (e) { reject(e); } finally { URL.revokeObjectURL(url); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('That file is not an image this phone can open. Use a PNG or JPG screenshot.')); };
      img.src = url;
    });
  }

  function bind(root, opts) {
    style();
    var o = opts || {};
    var state = { mode: 'details', image: '' };
    var sw = root.querySelector('.pqr-mode');
    var box = root.querySelector('[data-pqr]');
    var file = box && box.querySelector('[data-pqr-file]');
    var err = box && box.querySelector('[data-pqr-err]');
    var on = sw && sw.querySelector('[aria-checked="true"]');
    if (on) state.mode = on.getAttribute('data-pqr-mode');
    function setMode(m) {
      state.mode = m === 'qr' ? 'qr' : 'details';
      if (sw) [].forEach.call(sw.querySelectorAll('[data-pqr-mode]'), function (b) { b.setAttribute('aria-checked', String(b.getAttribute('data-pqr-mode') === state.mode)); });
      if (box) box.hidden = state.mode !== 'qr';
      if (o.onMode) o.onMode(state.mode);
    }
    if (sw) sw.addEventListener('click', function (e) { var b = e.target.closest('[data-pqr-mode]'); if (b) setMode(b.getAttribute('data-pqr-mode')); });
    if (box) {
      box.querySelector('[data-pqr-pick]').addEventListener('click', function () { if (file) { file.value = ''; file.click(); } });
      file.addEventListener('change', function () {
        var f = file.files && file.files[0]; if (!f) return;
        if (err) err.textContent = '';
        read(f).then(function (r) {
          state.image = r.dataUrl;
          var pick = box.querySelector('[data-pqr-pick]');
          pick.innerHTML = '<img src="' + r.dataUrl + '" alt="' + esc(o.alt || 'Your payout QR code') + '"><span class="pqr-change">' + esc(o.change || 'Change') + '</span>';
          box.setAttribute('data-saved', '1');
          if (o.onImage) o.onImage(r);
        }).catch(function (e) { if (err) err.textContent = e.message || String(e); });
      });
    }
    setMode(state.mode);
    return {
      mode: function () { return state.mode; },
      image: function () { return state.image; },
      hasImage: function () { return !!state.image || !!(box && box.getAttribute('data-saved') === '1'); },
      error: function (msg) { if (err) err.textContent = msg || ''; },
      setMode: setMode,
    };
  }

  window.WaizPayoutQr = { switchHtml: switchHtml, boxHtml: boxHtml, bind: bind, read: read, style: style };
})();

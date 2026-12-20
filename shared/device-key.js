/* Waiz device key (2026-11-13) — what the invite guard (shared/invite-guard.php) knows about this phone.
 *
 * Sent as the X-Waiz-Device header on this app's own requests (same origin only — never to an ad network or any other
 * site): "<key>.<hardware print>.<flags>".
 *   key    a random id kept in this Telegram app's web storage, so every Telegram account opened in it on this phone
 *          shares it;
 *   print  a hash of what the page can see of the hardware (screen size, pixel ratio, cores, memory, GPU, platform,
 *          time zone) — no names, numbers or accounts, and it cannot be turned back into them;
 *   flags  g = the GPU was readable, e = a software GPU (an emulator).
 * It is used only to stop one phone from counting as many invited friends. Loaded before the app's own scripts. */
(function () {
  'use strict';
  if (window.WaizDevice) return;
  var STORE = 'waiz_dk';
  function hex(bytes) { var s = ''; for (var i = 0; i < bytes.length; i++) s += (bytes[i] < 16 ? '0' : '') + bytes[i].toString(16); return s; }
  function newKey() {
    var b = new Uint8Array(16);
    try { crypto.getRandomValues(b); } catch (_) { for (var i = 0; i < 16; i++) b[i] = Math.floor(Math.random() * 256); }
    return hex(b);
  }
  var key = '';
  try { key = localStorage.getItem(STORE) || ''; } catch (_) {}
  if (!/^[a-f0-9]{32}$/.test(key)) {
    key = newKey();
    try { localStorage.setItem(STORE, key); } catch (_) {}
  }
  // cyrb53 (public domain): a fast 53-bit string hash; two seeds give a 32-hex print.
  function cyrb53(str, seed) {
    var h1 = 0xdeadbeef ^ seed, h2 = 0x41c6ce57 ^ seed;
    for (var i = 0, ch; i < str.length; i++) {
      ch = str.charCodeAt(i);
      h1 = Math.imul(h1 ^ ch, 2654435761);
      h2 = Math.imul(h2 ^ ch, 1597334677);
    }
    h1 = Math.imul(h1 ^ (h1 >>> 16), 2246822507) ^ Math.imul(h2 ^ (h2 >>> 13), 3266489909);
    h2 = Math.imul(h2 ^ (h2 >>> 16), 2246822507) ^ Math.imul(h1 ^ (h1 >>> 13), 3266489909);
    var n = 4294967296 * (2097151 & h2) + (h1 >>> 0);
    return ('0000000000000000' + n.toString(16)).slice(-16);
  }
  // The GPU's name is read once and kept on the phone (2026-12-08): reading it starts WebGL, which held the page still for
  // 0.1–3 s on the app's first request at every opening. The kept name is the same string, so the print does not change;
  // it is read again when the browser changes (a WebView or Telegram update can rename the GPU). An unreadable GPU is
  // never kept, so it is tried again next time, as before.
  var GPU_STORE = 'waiz_dk_gpu', browser = cyrb53(String(navigator.userAgent || ''), 3);
  function readGpu() {
    var gpu = '';
    try {
      var c = document.createElement('canvas');
      var gl = c.getContext('webgl') || c.getContext('experimental-webgl');
      if (gl) {
        var ext = gl.getExtension('WEBGL_debug_renderer_info');
        gpu = String(ext ? gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER) || '');
        var lose = gl.getExtension('WEBGL_lose_context');
        if (lose) lose.loseContext();
      }
    } catch (_) {}
    return gpu;
  }
  function gpuName() {
    try {
      var kept = JSON.parse(localStorage.getItem(GPU_STORE) || 'null');
      if (kept && kept.b === browser && typeof kept.gpu === 'string' && kept.gpu) return kept.gpu;
    } catch (_) {}
    var gpu = readGpu();
    if (gpu) { try { localStorage.setItem(GPU_STORE, JSON.stringify({ b: browser, gpu: gpu })); } catch (_) {} }
    return gpu;
  }
  var header = '';
  function value() {
    if (header) return header;
    var gpu = gpuName();
    var s = window.screen || {}, w = Number(s.width) || 0, h = Number(s.height) || 0, tz = '';
    try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (_) {}
    var src = [Math.max(w, h), Math.min(w, h), window.devicePixelRatio || 1, navigator.hardwareConcurrency || 0,
      navigator.deviceMemory || 0, navigator.platform || '', navigator.maxTouchPoints || 0, tz, gpu].join('|');
    var flags = (gpu ? 'g' : '') + (/swiftshader|llvmpipe|softpipe|virtualbox|vmware|bluestacks|android emulator|mesa offscreen/i.test(gpu) ? 'e' : '');
    header = key + '.' + cyrb53(src, 1) + cyrb53(src, 7) + (flags ? '.' + flags : '');
    return header;
  }
  function sameOrigin(url) {
    if (!url) return true;
    if (!/^[a-z][a-z0-9+.-]*:/i.test(url) && url.indexOf('//') !== 0) return true;   // relative
    try { return new URL(url, location.href).origin === location.origin; } catch (_) { return false; }
  }
  var nativeFetch = window.fetch;
  if (typeof nativeFetch === 'function') {
    window.fetch = function (input, init) {
      try {
        var url = typeof input === 'string' ? input : (input && input.url) || String(input || '');
        if (sameOrigin(url)) {
          var o = init ? Object.assign({}, init) : {};
          var headers = new Headers(o.headers || (input && typeof input === 'object' && input.headers) || undefined);
          if (!headers.has('X-Waiz-Device')) headers.set('X-Waiz-Device', value());
          o.headers = headers;
          return nativeFetch.call(this, input, o);
        }
      } catch (_) {}
      return nativeFetch.apply(this, arguments);
    };
  }
  window.WaizDevice = { header: value, key: key };
})();

/* Waiz Link Studio — QR code for the Share sheet. 2026-11-15.
   Byte mode, error correction level M, versions 1–40, all eight masks scored (ISO/IEC 18004 penalty rules).
   Loaded only when someone opens Share; exposes window.WLQR = { encode(text), canvas(text, opts) }. */
(function (w) {
  'use strict';
  // Level M: error correction codewords per block and number of blocks, by version (index 0 unused).
  var ECC = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28];
  var BLK = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49];

  function rawModules(v) {
    var r = (16 * v + 128) * v + 64;
    if (v >= 2) { var n = Math.floor(v / 7) + 2; r -= (25 * n - 10) * n - 55; if (v >= 7) r -= 36; }
    return r;
  }
  function dataCodewords(v) { return Math.floor(rawModules(v) / 8) - ECC[v] * BLK[v]; }
  function mul(x, y) {
    var z = 0;
    for (var i = 7; i >= 0; i--) { z = (z << 1) ^ ((z >>> 7) * 0x11D); z ^= ((y >>> i) & 1) * x; }
    return z;
  }
  function divisor(deg) {
    var r = [], root = 1, i, j;
    for (i = 0; i < deg - 1; i++) r.push(0);
    r.push(1);
    for (i = 0; i < deg; i++) {
      for (j = 0; j < r.length; j++) { r[j] = mul(r[j], root); if (j + 1 < r.length) r[j] ^= r[j + 1]; }
      root = mul(root, 2);
    }
    return r;
  }
  function remainder(data, div) {
    var r = div.map(function () { return 0; });
    data.forEach(function (b) {
      var f = b ^ r.shift();
      r.push(0);
      div.forEach(function (c, i) { r[i] ^= mul(c, f); });
    });
    return r;
  }
  function utf8(s) {
    if (w.TextEncoder) return Array.prototype.slice.call(new w.TextEncoder().encode(s));
    var b = unescape(encodeURIComponent(s)), r = [];
    for (var i = 0; i < b.length; i++) r.push(b.charCodeAt(i));
    return r;
  }
  function alignment(v, size) {
    if (v === 1) return [];
    var n = Math.floor(v / 7) + 2, step = Math.floor((v * 8 + n * 3 + 5) / (n * 4 - 4)) * 2, r = [6];
    for (var pos = size - 7; r.length < n; pos -= step) r.splice(1, 0, pos);
    return r;
  }

  function encode(text) {
    var bytes = utf8(String(text)), v, cap = 0, i, j;
    for (v = 1; v <= 40; v++) { cap = dataCodewords(v) * 8; if (4 + (v < 10 ? 8 : 16) + bytes.length * 8 <= cap) break; }
    if (v > 40) throw new Error('Text too long for a QR code');
    var bits = [];
    var put = function (val, len) { for (var k = len - 1; k >= 0; k--) bits.push((val >>> k) & 1); };
    put(4, 4);
    put(bytes.length, v < 10 ? 8 : 16);
    bytes.forEach(function (b) { put(b, 8); });
    put(0, Math.min(4, cap - bits.length));
    put(0, (8 - bits.length % 8) % 8);
    for (var pad = 0xEC; bits.length < cap; pad ^= 0xEC ^ 0x11) put(pad, 8);
    var data = [];
    for (i = 0; i < bits.length; i += 8) { var by = 0; for (j = 0; j < 8; j++) by = (by << 1) | bits[i + j]; data.push(by); }

    // Split into blocks, add Reed–Solomon codewords, interleave.
    var nb = BLK[v], el = ECC[v], raw = Math.floor(rawModules(v) / 8), nShort = nb - raw % nb, shortLen = Math.floor(raw / nb);
    var div = divisor(el), blocks = [], k = 0;
    for (i = 0; i < nb; i++) {
      var dat = data.slice(k, k + shortLen - el + (i < nShort ? 0 : 1));
      k += dat.length;
      var ecc = remainder(dat, div);
      if (i < nShort) dat.push(0);
      blocks.push(dat.concat(ecc));
    }
    var cw = [];
    for (i = 0; i < blocks[0].length; i++) for (j = 0; j < nb; j++) if (i !== shortLen - el || j >= nShort) cw.push(blocks[j][i]);
    return build(v, cw);
  }

  function build(v, cw) {
    var size = v * 4 + 17, m = [], fn = [], i, j, x, y;
    for (y = 0; y < size; y++) { m.push(new Array(size).fill(false)); fn.push(new Array(size).fill(false)); }
    var set = function (px, py, dark) { m[py][px] = dark; fn[py][px] = true; };

    for (i = 0; i < size; i++) { set(6, i, i % 2 === 0); set(i, 6, i % 2 === 0); }
    var finder = function (cx, cy) {
      for (var dy = -4; dy <= 4; dy++) for (var dx = -4; dx <= 4; dx++) {
        var xx = cx + dx, yy = cy + dy, dist = Math.max(Math.abs(dx), Math.abs(dy));
        if (xx >= 0 && xx < size && yy >= 0 && yy < size) set(xx, yy, dist !== 2 && dist !== 4);
      }
    };
    finder(3, 3); finder(size - 4, 3); finder(3, size - 4);
    var al = alignment(v, size), na = al.length;
    for (i = 0; i < na; i++) for (j = 0; j < na; j++) {
      if ((i === 0 && j === 0) || (i === 0 && j === na - 1) || (i === na - 1 && j === 0)) continue;
      for (var ay = -2; ay <= 2; ay++) for (var ax = -2; ax <= 2; ax++) set(al[i] + ax, al[j] + ay, Math.max(Math.abs(ax), Math.abs(ay)) !== 1);
    }
    var format = function (mask) {
      var dataBits = mask, r = dataBits; // level M = 00
      for (var q = 0; q < 10; q++) r = (r << 1) ^ ((r >>> 9) * 0x537);
      var fb = (dataBits << 10 | r) ^ 0x5412, g = function (n) { return ((fb >>> n) & 1) === 1; };
      for (q = 0; q <= 5; q++) set(8, q, g(q));
      set(8, 7, g(6)); set(8, 8, g(7)); set(7, 8, g(8));
      for (q = 9; q < 15; q++) set(14 - q, 8, g(q));
      for (q = 0; q < 8; q++) set(size - 1 - q, 8, g(q));
      for (q = 8; q < 15; q++) set(8, size - 15 + q, g(q));
      set(8, size - 8, true);
    };
    format(0);
    if (v >= 7) {
      var rem = v;
      for (i = 0; i < 12; i++) rem = (rem << 1) ^ ((rem >>> 11) * 0x1F25);
      var vb = v << 12 | rem;
      for (i = 0; i < 18; i++) { var bit = ((vb >>> i) & 1) === 1, a = size - 11 + i % 3, b = Math.floor(i / 3); set(a, b, bit); set(b, a, bit); }
    }

    var idx = 0, total = cw.length * 8;
    for (var right = size - 1; right >= 1; right -= 2) {
      if (right === 6) right = 5;
      for (var vert = 0; vert < size; vert++) for (j = 0; j < 2; j++) {
        x = right - j;
        y = ((right + 1) & 2) === 0 ? size - 1 - vert : vert;
        if (!fn[y][x] && idx < total) { m[y][x] = ((cw[idx >>> 3] >>> (7 - (idx & 7))) & 1) === 1; idx++; }
      }
    }

    var applyMask = function (mask) {
      for (var py = 0; py < size; py++) for (var px = 0; px < size; px++) {
        if (fn[py][px]) continue;
        var inv;
        switch (mask) {
          case 0: inv = (px + py) % 2 === 0; break;
          case 1: inv = py % 2 === 0; break;
          case 2: inv = px % 3 === 0; break;
          case 3: inv = (px + py) % 3 === 0; break;
          case 4: inv = (Math.floor(px / 3) + Math.floor(py / 2)) % 2 === 0; break;
          case 5: inv = px * py % 2 + px * py % 3 === 0; break;
          case 6: inv = (px * py % 2 + px * py % 3) % 2 === 0; break;
          default: inv = ((px + py) % 2 + px * py % 3) % 2 === 0;
        }
        if (inv) m[py][px] = !m[py][px];
      }
    };
    var light = function (line, n) { return n < 0 || n >= line.length || !line[n]; };
    var finderLike = function (line) {
      var n = 0;
      for (var p = 0; p + 7 <= line.length; p++) {
        if (!(line[p] && !line[p + 1] && line[p + 2] && line[p + 3] && line[p + 4] && !line[p + 5] && line[p + 6])) continue;
        if ((light(line, p - 1) && light(line, p - 2) && light(line, p - 3) && light(line, p - 4)) ||
            (light(line, p + 7) && light(line, p + 8) && light(line, p + 9) && light(line, p + 10))) n++;
      }
      return n;
    };
    var penalty = function () {
      var s = 0, dark = 0, pass, a, b, c, run, line, val;
      for (pass = 0; pass < 2; pass++) for (a = 0; a < size; a++) {
        run = 0; c = null; line = [];
        for (b = 0; b < size; b++) {
          val = pass === 0 ? m[a][b] : m[b][a];
          line.push(val);
          if (val === c) { run++; if (run === 5) s += 3; else if (run > 5) s++; } else { c = val; run = 1; }
        }
        s += finderLike(line) * 40;
      }
      for (a = 0; a < size - 1; a++) for (b = 0; b < size - 1; b++) { c = m[a][b]; if (c === m[a][b + 1] && c === m[a + 1][b] && c === m[a + 1][b + 1]) s += 3; }
      for (a = 0; a < size; a++) for (b = 0; b < size; b++) if (m[a][b]) dark++;
      var tot = size * size;
      return s + (Math.ceil(Math.abs(dark * 20 - tot * 10) / tot) - 1) * 10;
    };
    var best = 0, bestScore = Infinity;
    for (var mk = 0; mk < 8; mk++) {
      applyMask(mk); format(mk);
      var sc = penalty();
      if (sc < bestScore) { bestScore = sc; best = mk; }
      applyMask(mk);
    }
    applyMask(best); format(best);
    return { size: size, version: v, mask: best, get: function (px, py) { return m[py][px]; } };
  }

  function canvas(text, o) {
    o = o || {};
    var q = encode(text), scale = o.scale || 8, margin = o.margin == null ? 4 : o.margin, n = q.size + margin * 2;
    var c = document.createElement('canvas');
    c.width = c.height = n * scale;
    var g = c.getContext('2d');
    g.fillStyle = o.light || '#FFFFFF';
    g.fillRect(0, 0, c.width, c.height);
    g.fillStyle = o.dark || '#16112E';
    for (var y = 0; y < q.size; y++) for (var x = 0; x < q.size; x++) if (q.get(x, y)) g.fillRect((x + margin) * scale, (y + margin) * scale, scale, scale);
    return c;
  }

  w.WLQR = { encode: encode, canvas: canvas };
})(window);

/* Tiny QR code generator (byte mode, error-correction level M, versions 1-10) -> real, scannable codes.
   Usage: BVQR.svg("text", 4) returns an <svg> string; BVQR.matrix("text") returns rows of booleans. */
(function (g) {
  "use strict";
  var ECC = [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26], BLOCKS = [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];   // level M
  function rawModules(v) { var r = (16 * v + 128) * v + 64; if (v >= 2) { var n = Math.floor(v / 7) + 2; r -= (25 * n - 10) * n - 55; if (v >= 7) { r -= 36; } } return r; }
  function dataWords(v) { return Math.floor(rawModules(v) / 8) - ECC[v] * BLOCKS[v]; }
  function utf8(s) { var o = [], b = unescape(encodeURIComponent(s)); for (var i = 0; i < b.length; i++) { o.push(b.charCodeAt(i)); } return o; }
  function gfMul(x, y) { var z = 0; for (var i = 7; i >= 0; i--) { z = (z << 1) ^ ((z >>> 7) * 0x11D); z ^= ((y >>> i) & 1) * x; } return z; }
  function rsDivisor(d) { var r = []; for (var i = 0; i < d - 1; i++) { r.push(0); } r.push(1); var root = 1; for (i = 0; i < d; i++) { for (var j = 0; j < d; j++) { r[j] = gfMul(r[j], root); if (j + 1 < d) { r[j] ^= r[j + 1]; } } root = gfMul(root, 0x02); } return r; }
  function rsRemainder(data, div) { var r = div.map(function () { return 0; }); data.forEach(function (b) { var f = b ^ r.shift(); r.push(0); div.forEach(function (c, i) { r[i] ^= gfMul(c, f); }); }); return r; }
  function bits(val, len, out) { for (var i = len - 1; i >= 0; i--) { out.push((val >>> i) & 1); } }
  function build(text) {
    var bytes = utf8(text), ver = 1;
    for (; ver <= 10; ver++) { if (4 + (ver < 10 ? 8 : 16) + 8 * bytes.length <= dataWords(ver) * 8) { break; } }
    if (ver > 10) { throw new Error("QR text too long"); }
    var bb = []; bits(4, 4, bb); bits(bytes.length, ver < 10 ? 8 : 16, bb); bytes.forEach(function (b) { bits(b, 8, bb); });
    var cap = dataWords(ver) * 8; bits(0, Math.min(4, cap - bb.length), bb); while (bb.length % 8) { bb.push(0); }
    for (var pad = 0xEC; bb.length < cap; pad ^= 0xEC ^ 0x11) { bits(pad, 8, bb); }
    var data = []; for (var i = 0; i < bb.length; i += 8) { var v = 0; for (var k = 0; k < 8; k++) { v = (v << 1) | bb[i + k]; } data.push(v); }
    var nb = BLOCKS[ver], el = ECC[ver], raw = Math.floor(rawModules(ver) / 8), ns = nb - raw % nb, sl = Math.floor(raw / nb), div = rsDivisor(el), blocks = [], pos = 0;
    for (i = 0; i < nb; i++) { var len = sl - el + (i < ns ? 0 : 1), d = data.slice(pos, pos + len); pos += len; var e = rsRemainder(d, div); if (i < ns) { d.push(0); } blocks.push(d.concat(e)); }
    var all = []; for (i = 0; i < blocks[0].length; i++) { blocks.forEach(function (b, j) { if (i !== sl - el || j >= ns) { all.push(b[i]); } }); }
    return { ver: ver, words: all };
  }
  function matrixFor(text) {
    var q = build(text), ver = q.ver, n = ver * 4 + 17, m = [], fn = [];
    for (var y = 0; y < n; y++) { m.push([]); fn.push([]); for (var x = 0; x < n; x++) { m[y].push(false); fn[y].push(false); } }
    function set(x, y, d) { m[y][x] = d; fn[y][x] = true; }
    for (var i = 0; i < n; i++) { set(6, i, i % 2 === 0); set(i, 6, i % 2 === 0); }
    function finder(cx, cy) { for (var dy = -4; dy <= 4; dy++) { for (var dx = -4; dx <= 4; dx++) { var d = Math.max(Math.abs(dx), Math.abs(dy)), xx = cx + dx, yy = cy + dy; if (xx >= 0 && xx < n && yy >= 0 && yy < n) { set(xx, yy, d !== 2 && d !== 4); } } } }
    finder(3, 3); finder(n - 4, 3); finder(3, n - 4);
    var ap = []; if (ver > 1) { var na = Math.floor(ver / 7) + 2, step = ver === 32 ? 26 : Math.ceil((ver * 4 + 4) / (na * 2 - 2)) * 2; ap = [6]; for (var p = n - 7; ap.length < na; p -= step) { ap.splice(1, 0, p); } }
    ap.forEach(function (ax, a) { ap.forEach(function (ay, b) { if ((a === 0 && b === 0) || (a === 0 && b === ap.length - 1) || (a === ap.length - 1 && b === 0)) { return; } for (var dy = -2; dy <= 2; dy++) { for (var dx = -2; dx <= 2; dx++) { set(ax + dx, ay + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1); } } }); });
    function formatBits(mask) { var d = (0 << 3) | mask, r = d; for (var k = 0; k < 10; k++) { r = (r << 1) ^ ((r >>> 9) * 0x537); } return ((d << 10) | r) ^ 0x5412; }
    function drawFormat(mask) {
      var fb = formatBits(mask), b = function (k) { return ((fb >>> k) & 1) !== 0; };
      for (var k = 0; k <= 5; k++) { set(8, k, b(k)); } set(8, 7, b(6)); set(8, 8, b(7)); set(7, 8, b(8)); for (k = 9; k < 15; k++) { set(14 - k, 8, b(k)); }
      for (k = 0; k < 8; k++) { set(n - 1 - k, 8, b(k)); } for (k = 8; k < 15; k++) { set(8, n - 15 + k, b(k)); } set(8, n - 8, true);
    }
    drawFormat(0);
    if (ver >= 7) { var rem = ver; for (i = 0; i < 12; i++) { rem = (rem << 1) ^ ((rem >>> 11) * 0x1F25); } var vb = (ver << 12) | rem; for (i = 0; i < 18; i++) { var bit = ((vb >>> i) & 1) !== 0, a = n - 11 + i % 3, c = Math.floor(i / 3); set(a, c, bit); set(c, a, bit); } }
    var idx = 0, total = q.words.length * 8;
    for (var right = n - 1; right >= 1; right -= 2) { if (right === 6) { right = 5; } for (var vert = 0; vert < n; vert++) { for (var j = 0; j < 2; j++) { var x2 = right - j, up = ((right + 1) & 2) === 0, y2 = up ? n - 1 - vert : vert; if (!fn[y2][x2] && idx < total) { m[y2][x2] = ((q.words[idx >>> 3] >>> (7 - (idx & 7))) & 1) !== 0; idx++; } } } }
    function applyMask(mask) { for (var yy = 0; yy < n; yy++) { for (var xx = 0; xx < n; xx++) { var inv; switch (mask) { case 0: inv = (xx + yy) % 2 === 0; break; case 1: inv = yy % 2 === 0; break; case 2: inv = xx % 3 === 0; break; case 3: inv = (xx + yy) % 3 === 0; break; case 4: inv = (Math.floor(xx / 3) + Math.floor(yy / 2)) % 2 === 0; break; case 5: inv = xx * yy % 2 + xx * yy % 3 === 0; break; case 6: inv = (xx * yy % 2 + xx * yy % 3) % 2 === 0; break; default: inv = ((xx + yy) % 2 + xx * yy % 3) % 2 === 0; } if (!fn[yy][xx] && inv) { m[yy][xx] = !m[yy][xx]; } } } }
    function penalty() {
      var s = 0, dark = 0, x, y, k;
      for (y = 0; y < n; y++) { var run = 1; for (x = 1; x < n; x++) { if (m[y][x] === m[y][x - 1]) { run++; if (run === 5) { s += 3; } else if (run > 5) { s++; } } else { run = 1; } } }
      for (x = 0; x < n; x++) { var run2 = 1; for (y = 1; y < n; y++) { if (m[y][x] === m[y - 1][x]) { run2++; if (run2 === 5) { s += 3; } else if (run2 > 5) { s++; } } else { run2 = 1; } } }
      for (y = 0; y < n - 1; y++) { for (x = 0; x < n - 1; x++) { if (m[y][x] === m[y][x + 1] && m[y][x] === m[y + 1][x] && m[y][x] === m[y + 1][x + 1]) { s += 3; } } }
      for (y = 0; y < n; y++) { for (x = 0; x < n; x++) { if (m[y][x]) { dark++; } } }
      k = Math.ceil(Math.abs(dark * 20 - n * n * 10) / (n * n)) - 1; return s + Math.max(0, k) * 10;
    }
    var best = 0, bestP = 1e9;
    for (var mk = 0; mk < 8; mk++) { applyMask(mk); drawFormat(mk); var pp = penalty(); if (pp < bestP) { bestP = pp; best = mk; } applyMask(mk); }
    applyMask(best); drawFormat(best); return m;
  }
  g.BVQR = {
    matrix: matrixFor,
    svg: function (text, scale) {
      var m = matrixFor(text), n = m.length, s = scale || 4, q = 4, size = (n + q * 2) * s, d = "";
      for (var y = 0; y < n; y++) { for (var x = 0; x < n; x++) { if (m[y][x]) { d += "M" + ((x + q) * s) + " " + ((y + q) * s) + "h" + s + "v" + s + "h-" + s + "z"; } } }
      return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + size + " " + size + '" width="100%" height="100%" shape-rendering="crispEdges" role="img" aria-label="QR code"><rect width="100%" height="100%" fill="#fff"/><path d="' + d + '" fill="#000"/></svg>';
    }
  };
})(typeof window !== "undefined" ? window : globalThis);

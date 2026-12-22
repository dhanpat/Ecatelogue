// ecatalogue - small QR encoder (byte mode, error level M, versions 1-20).
// Runs in the browser so store links and UPI IDs are never sent to a QR service.
// Usage: <div data-qr="text"></div>, or ecQR.svg(text) / ecQR.matrix(text)
(function () {
  const EC = [10,16,26,18,24,16,18,22,22,26,30,22,22,24,24,28,28,26,26,26];
  const BL = [1,1,1,2,2,4,4,4,5,5,5,8,9,9,10,10,11,13,14,16];
  const rawModules = v => {
    let r = (16 * v + 128) * v + 64;
    if (v >= 2) { const a = Math.floor(v / 7) + 2; r -= (25 * a - 10) * a - 55; if (v >= 7) r -= 36; }
    return r;
  };
  const dataLen = v => (rawModules(v) >> 3) - EC[v - 1] * BL[v - 1];
  const mul = (x, y) => { let z = 0; for (let i = 7; i >= 0; i--) { z = (z << 1) ^ ((z >>> 7) * 0x11D); z ^= ((y >>> i) & 1) * x; } return z; };
  function divisor(n) {
    const r = new Array(n).fill(0); r[n - 1] = 1; let root = 1;
    for (let i = 0; i < n; i++) { for (let j = 0; j < n; j++) { r[j] = mul(r[j], root); if (j + 1 < n) r[j] ^= r[j + 1]; } root = mul(root, 2); }
    return r;
  }
  function remainder(data, div) {
    const r = div.map(() => 0);
    for (const b of data) { const f = b ^ r.shift(); r.push(0); div.forEach((c, i) => r[i] ^= mul(c, f)); }
    return r;
  }
  function matrix(text) {
    const bytes = [...new TextEncoder().encode(text)];
    let v = 1; while (v <= 20 && 4 + (v < 10 ? 8 : 16) + bytes.length * 8 > dataLen(v) * 8) v++;
    if (v > 20) throw new Error('Text too long for QR');
    const bits = []; const put = (x, n) => { for (let i = n - 1; i >= 0; i--) bits.push((x >>> i) & 1); };
    put(4, 4); put(bytes.length, v < 10 ? 8 : 16); bytes.forEach(b => put(b, 8));
    const cap = dataLen(v) * 8; put(0, Math.min(4, cap - bits.length)); put(0, (8 - bits.length % 8) % 8);
    for (let p = 0xEC; bits.length < cap; p ^= 0xEC ^ 0x11) put(p, 8);
    const data = []; for (let i = 0; i < bits.length; i += 8) data.push(parseInt(bits.slice(i, i + 8).join(''), 2));

    const nb = BL[v - 1], ec = EC[v - 1], raw = rawModules(v) >> 3, short = nb - raw % nb, sl = Math.floor(raw / nb);
    const blocks = [], div = divisor(ec);
    for (let i = 0, k = 0; i < nb; i++) {
      const d = data.slice(k, k + sl - ec + (i < short ? 0 : 1)); k += d.length;
      const e = remainder(d, div); if (i < short) d.push(null); blocks.push(d.concat(e));
    }
    const all = []; for (let i = 0; i < blocks[0].length; i++) blocks.forEach(b => { if (b[i] !== null) all.push(b[i]); });

    const n = v * 4 + 17, m = Array.from({ length: n }, () => new Array(n).fill(false)), fn = m.map(r => r.slice());
    const set = (x, y, d) => { m[y][x] = d; fn[y][x] = true; };
    for (let i = 0; i < n; i++) { set(6, i, i % 2 === 0); set(i, 6, i % 2 === 0); }
    const finder = (cx, cy) => { for (let dy = -4; dy <= 4; dy++) for (let dx = -4; dx <= 4; dx++) {
      const d = Math.max(Math.abs(dx), Math.abs(dy)), x = cx + dx, y = cy + dy;
      if (x >= 0 && x < n && y >= 0 && y < n) set(x, y, d !== 2 && d !== 4); } };
    finder(3, 3); finder(n - 4, 3); finder(3, n - 4);
    if (v > 1) {
      const c = Math.floor(v / 7) + 2, step = Math.ceil((v * 4 + 4) / (c * 2 - 2)) * 2, pos = [6];
      for (let p = n - 7; pos.length < c; p -= step) pos.splice(1, 0, p);
      pos.forEach((x, i) => pos.forEach((y, j) => {
        if ((i === 0 && j === 0) || (i === 0 && j === c - 1) || (i === c - 1 && j === 0)) return;
        for (let dy = -2; dy <= 2; dy++) for (let dx = -2; dx <= 2; dx++) set(x + dx, y + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1);
      }));
    }
    const format = mask => {
      let r = mask; for (let i = 0; i < 10; i++) r = (r << 1) ^ ((r >>> 9) * 0x537);   // level M = 00
      const b = (mask << 10 | r) ^ 0x5412, g = i => ((b >>> i) & 1) !== 0;
      for (let i = 0; i <= 5; i++) set(8, i, g(i)); set(8, 7, g(6)); set(8, 8, g(7)); set(7, 8, g(8));
      for (let i = 9; i < 15; i++) set(14 - i, 8, g(i));
      for (let i = 0; i < 8; i++) set(n - 1 - i, 8, g(i)); for (let i = 8; i < 15; i++) set(8, n - 15 + i, g(i));
      set(8, n - 8, true);
    };
    format(0);
    if (v >= 7) { let r = v; for (let i = 0; i < 12; i++) r = (r << 1) ^ ((r >>> 11) * 0x1F25); const b = v << 12 | r;
      for (let i = 0; i < 18; i++) { const a = n - 11 + i % 3, c = Math.floor(i / 3), d = ((b >>> i) & 1) !== 0; set(a, c, d); set(c, a, d); } }
    for (let r = n - 1, i = 0; r >= 1; r -= 2) { if (r === 6) r = 5;
      for (let k = 0; k < n; k++) for (let j = 0; j < 2; j++) {
        const x = r - j, y = ((r + 1) & 2) === 0 ? n - 1 - k : k;
        if (!fn[y][x] && i < all.length * 8) { m[y][x] = ((all[i >>> 3] >>> (7 - (i & 7))) & 1) !== 0; i++; }
      } }
    const M = [(x, y) => (x + y) % 2, (x, y) => y % 2, x => x % 3, (x, y) => (x + y) % 3, (x, y) => (Math.floor(x / 3) + Math.floor(y / 2)) % 2,
      (x, y) => x * y % 2 + x * y % 3, (x, y) => (x * y % 2 + x * y % 3) % 2, (x, y) => ((x + y) % 2 + x * y % 3) % 2];
    const flip = k => { for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (!fn[y][x] && M[k](x, y) === 0) m[y][x] = !m[y][x]; };
    const penalty = () => { let p = 0, dark = 0;
      const line = get => { let run = 1, s = ''; for (let i = 0; i < n; i++) { s += get(i) ? 1 : 0;
          if (i && get(i) === get(i - 1)) { run++; if (run === 5) p += 3; else if (run > 5) p++; } else run = 1; }
        for (const f of ['10111010000', '00001011101']) for (let i = s.indexOf(f); i >= 0; i = s.indexOf(f, i + 1)) p += 40; };
      for (let a = 0; a < n; a++) { line(i => m[a][i]); line(i => m[i][a]); }
      for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) { if (m[y][x]) dark++;
        if (x < n - 1 && y < n - 1 && m[y][x] === m[y][x + 1] && m[y][x] === m[y + 1][x] && m[y][x] === m[y + 1][x + 1]) p += 3; }
      return p + Math.floor(Math.abs(dark * 20 - n * n * 10) / (n * n)) * 10; };
    let best = 0, low = Infinity;
    for (let k = 0; k < 8; k++) { flip(k); format(k); const p = penalty(); if (p < low) { low = p; best = k; } flip(k); }
    flip(best); format(best);
    return m;
  }
  function svg(text, quiet = 3) {
    const m = matrix(text), n = m.length + quiet * 2; let d = '';
    m.forEach((r, y) => r.forEach((c, x) => { if (c) d += 'M' + (x + quiet) + ' ' + (y + quiet) + 'h1v1h-1z'; }));
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + n + ' ' + n + '" shape-rendering="crispEdges" role="img" aria-label="QR code"><path fill="#fff" d="M0 0h' + n + 'v' + n + 'H0z"/><path fill="#111" d="' + d + '"/></svg>';
  }
  function png(text, size = 1080) {
    const m = matrix(text), n = m.length + 8, s = Math.floor(size / n), c = document.createElement('canvas'); c.width = c.height = s * n;
    const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, s * n, s * n); g.fillStyle = '#111';
    m.forEach((r, y) => r.forEach((d, x) => { if (d) g.fillRect((x + 4) * s, (y + 4) * s, s, s); }));
    return c.toDataURL('image/png');
  }
  const api = { matrix, svg, png };
  if (typeof module !== 'undefined') module.exports = api;
  if (typeof window !== 'undefined') {
    window.ecQR = api;
    const run = () => document.querySelectorAll('[data-qr]').forEach(e => { e.innerHTML = svg(e.dataset.qr); });
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', run) : run();
  }
})();

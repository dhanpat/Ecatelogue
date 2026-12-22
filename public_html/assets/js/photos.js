// ecatalogue - product photo uploader.
// Shrinks each photo on the phone, then uploads them one by one with progress
// and retry. The product form only carries the finished photo references.
(function () {
  const box = document.getElementById('photoBox');
  if (!box) return;
  const form = box.closest('form'), input = document.getElementById('photoInput'), grid = document.getElementById('photoGrid');
  const note = document.getElementById('photoNote'), submit = form.querySelector('button[type=submit]');
  const MAX = Number(box.dataset.max), EDGE = 1600, csrf = form.querySelector('[name=_csrf]').value;
  const label = submit.innerHTML;
  let queue = [], busy = false, saveWhenDone = false;

  const tiles = () => [...grid.querySelectorAll('.ph')];
  const pending = () => tiles().filter(t => t.dataset.state === 'wait' || t.dataset.state === 'up');
  const failed = () => tiles().filter(t => t.dataset.state === 'err');

  function say(msg, bad) { note.textContent = msg || ''; note.classList.toggle('is-bad', !!bad); }

  function refresh() {
    tiles().forEach((t, i) => t.classList.toggle('is-cover', i === 0));
    const total = tiles().length, left = pending().length;
    box.classList.toggle('is-full', total >= MAX);
    if (left) {
      submit.innerHTML = saveWhenDone ? 'Saving after ' + left + ' photo' + (left > 1 ? 's' : '') + '…' : label;
    } else if (!form.dataset.sent) { submit.innerHTML = label; submit.disabled = false; }
    if (!left && saveWhenDone) {
      saveWhenDone = false;
      if (failed().length) say('Some photos did not upload. Retry or remove them, then save.', true);
      else form.requestSubmit();
    }
  }

  function tile(src) {
    const t = document.createElement('div');
    t.className = 'ph'; t.draggable = true;
    t.innerHTML = '<img alt=""><span class="ph-cover">Cover</span><span class="ph-bar"><i></i></span><p class="ph-err"></p>'
      + '<button type="button" class="ph-x" aria-label="Remove photo">×</button>'
      + '<button type="button" class="ph-first">Make cover</button><button type="button" class="ph-retry">Retry</button>'
      + '<input type="hidden" name="photos[]" disabled>';
    if (src) t.querySelector('img').src = src;
    return t;
  }

  async function shrink(file) {
    // Straightens rotated phone photos too. If this browser can't read the
    // file (some HEIC), send the original and let the server explain.
    try {
      const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
      const k = Math.min(1, EDGE / Math.max(bmp.width, bmp.height));
      if (k === 1 && file.size < 700 * 1024 && file.type === 'image/jpeg') { bmp.close(); return file; }
      const c = document.createElement('canvas');
      c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
      const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
      g.imageSmoothingQuality = 'high'; g.drawImage(bmp, 0, 0, c.width, c.height); bmp.close();
      const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.85));
      return blob && blob.size < file.size ? blob : file;
    } catch (e) { return file; }
  }

  function send(t, blob, name) {
    return new Promise(done => {
      const fd = new FormData(); fd.append('_csrf', csrf); fd.append('photo', blob, name);
      const x = new XMLHttpRequest(), bar = t.querySelector('.ph-bar i');
      x.open('POST', '/business/upload.php'); x.timeout = 120000; t._xhr = x;
      x.upload.onprogress = e => { if (e.lengthComputable) bar.style.width = Math.round(e.loaded / e.total * 92) + '%'; };
      const fail = m => { t.dataset.state = 'err'; t.querySelector('.ph-err').textContent = m; done(); };
      x.onload = () => {
        let r = {}; try { r = JSON.parse(x.responseText); } catch (e) {}
        if (x.status === 200 && r.url) {
          const h = t.querySelector('input'); h.value = 'tmp:' + r.url; h.disabled = false; t.dataset.state = 'ok'; t._blob = null;
          const im = t.querySelector('img'); if (!im.src) im.src = r.thumb; done();
        } else fail(r.error || 'Upload failed (' + x.status + ').');
      };
      x.onerror = () => fail('No connection. Check your network and retry.');
      x.ontimeout = () => fail('This took too long. Please retry.');
      x.onabort = done;
      x.send(fd);
    });
  }

  async function work() {
    if (busy) return; busy = true;
    while (queue.length) {
      const t = queue.shift(); if (!t.isConnected) continue;
      t.dataset.state = 'up'; t.querySelector('.ph-bar i').style.width = '4%';
      const n = tiles().length; say('Uploading photo ' + (tiles().indexOf(t) + 1) + ' of ' + n + '…'); refresh();
      const blob = t._blob || (t._blob = await shrink(t._file));
      // Preview the small copy: painting several 12-megapixel originals
      // is what makes the page stall.
      const img = t.querySelector('img');
      if (!img.src && blob !== t._file) img.src = URL.createObjectURL(blob);
      if (t.isConnected) await send(t, blob, t._file.name);
      refresh();
    }
    busy = false;
    if (!failed().length) say(tiles().length ? 'All photos are uploaded.' : '');
    else say(failed().length + ' photo' + (failed().length > 1 ? 's' : '') + ' did not upload.', true);
    refresh();
  }

  function add(files) {
    const list = [...files].filter(f => f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif|heic|heif)$/i.test(f.name));
    const room = MAX - tiles().length;
    list.slice(0, room).forEach(f => {
      const t = tile(); t._file = f; t.dataset.state = 'wait'; grid.appendChild(t); queue.push(t);
    });
    refresh(); work();
    if (list.length > room) say('A product can have up to ' + MAX + ' photos. We added the first ' + Math.max(0, room) + '.', true);
  }

  input.addEventListener('change', () => { add(input.files); input.value = ''; });
  ['dragover', 'drop'].forEach(ev => box.addEventListener(ev, e => {
    if (!e.dataTransfer || ![...e.dataTransfer.types].includes('Files')) return;
    e.preventDefault(); if (ev === 'drop') add(e.dataTransfer.files);
  }));

  grid.addEventListener('click', e => {
    const t = e.target.closest('.ph'); if (!t) return;
    if (e.target.closest('.ph-x')) { if (t._xhr) t._xhr.abort(); t.remove(); refresh(); }
    if (e.target.closest('.ph-first')) { grid.prepend(t); refresh(); }
    if (e.target.closest('.ph-retry')) { t.dataset.state = 'wait'; queue.push(t); refresh(); work(); }
  });

  let held = null;
  grid.addEventListener('dragstart', e => { held = e.target.closest('.ph'); if (held) e.dataTransfer.effectAllowed = 'move'; });
  grid.addEventListener('dragover', e => {
    if (!held) return; e.preventDefault();
    const o = e.target.closest('.ph'); if (!o || o === held) return;
    const r = o.getBoundingClientRect(); grid.insertBefore(held, e.clientX < r.left + r.width / 2 ? o : o.nextSibling);
  });
  grid.addEventListener('dragend', () => { held = null; refresh(); });

  form.addEventListener('submit', e => {
    if (form.dataset.sent) { e.preventDefault(); return; }              // ignore double taps
    if (pending().length) { e.preventDefault(); saveWhenDone = true; submit.disabled = true; refresh(); return; }
    if (failed().length) { e.preventDefault(); say('Retry or remove the photos marked in red, then save.', true); box.scrollIntoView({ block: 'center' }); return; }
    form.dataset.sent = '1'; submit.disabled = true; submit.textContent = 'Saving…';
  });
  // Coming back with the browser's Back button must not leave a dead button.
  window.addEventListener('pageshow', () => { delete form.dataset.sent; submit.disabled = false; refresh(); });
  refresh();
})();

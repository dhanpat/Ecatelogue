// ecatalogue — storefront helpers
(function () {
  // Hide broken images so the stripe placeholder shows through
  document.addEventListener('error', function (e) {
    if (e.target && e.target.tagName === 'IMG') e.target.style.display = 'none';
  }, true);

  // ── Image lightbox ──────────────────────────────────────
  // Usage: any element with `data-lightbox="<gallery-id>"` becomes a trigger.
  // The gallery itself is inferred from all triggers sharing the same id,
  // ordered by DOM position, with src = element's `data-full` (falling back
  // to the contained <img src>). Tap / Esc / swipe to navigate.
  const LB = { el: null, imgEl: null, countEl: null, sources: [], idx: 0, touchX: 0 };

  function ensure() {
    if (LB.el) return;
    const el = document.createElement('div');
    el.className = 'lightbox';
    el.innerHTML =
      '<span class="lightbox-count" id="lbCount"></span>' +
      '<button type="button" class="lightbox-btn lightbox-close" aria-label="Close">×</button>' +
      '<button type="button" class="lightbox-btn lightbox-prev"  aria-label="Previous">‹</button>' +
      '<img class="lightbox-img" alt="">' +
      '<button type="button" class="lightbox-btn lightbox-next"  aria-label="Next">›</button>';
    document.body.appendChild(el);
    LB.el = el;
    LB.imgEl = el.querySelector('.lightbox-img');
    LB.countEl = el.querySelector('#lbCount');
    el.querySelector('.lightbox-close').onclick = close;
    el.querySelector('.lightbox-prev').onclick  = e => { e.stopPropagation(); step(-1); };
    el.querySelector('.lightbox-next').onclick  = e => { e.stopPropagation(); step(1); };
    el.addEventListener('click', e => { if (e.target === el) close(); });
    el.addEventListener('touchstart', e => { LB.touchX = e.touches[0].clientX; }, { passive: true });
    el.addEventListener('touchend',   e => {
      const dx = e.changedTouches[0].clientX - LB.touchX;
      if (Math.abs(dx) > 50) step(dx < 0 ? 1 : -1);
    }, { passive: true });
    document.addEventListener('keydown', e => {
      if (!el.classList.contains('is-open')) return;
      if (e.key === 'Escape')     close();
      if (e.key === 'ArrowLeft')  step(-1);
      if (e.key === 'ArrowRight') step(1);
    });
  }

  function open(sources, startIndex) {
    if (!sources || !sources.length) return;
    ensure();
    LB.sources = sources;
    LB.idx = Math.max(0, Math.min(startIndex | 0, sources.length - 1));
    show();
    LB.el.classList.add('is-open');
    document.body.style.overflow = 'hidden';
  }

  function close() {
    if (!LB.el) return;
    LB.el.classList.remove('is-open');
    document.body.style.overflow = '';
  }

  function step(d) {
    if (!LB.sources.length) return;
    LB.idx = (LB.idx + d + LB.sources.length) % LB.sources.length;
    show();
  }

  function show() {
    LB.imgEl.src = LB.sources[LB.idx];
    LB.countEl.textContent = LB.sources.length > 1
      ? (LB.idx + 1) + ' / ' + LB.sources.length : '';
    LB.countEl.style.display = LB.sources.length > 1 ? '' : 'none';
    const multi = LB.sources.length > 1;
    LB.el.querySelector('.lightbox-prev').style.display = multi ? '' : 'none';
    LB.el.querySelector('.lightbox-next').style.display = multi ? '' : 'none';
  }

  // Delegate clicks from any [data-lightbox] trigger
  document.addEventListener('click', function (e) {
    const t = e.target.closest('[data-lightbox]');
    if (!t) return;
    e.preventDefault();
    const group = t.getAttribute('data-lightbox');
    const triggers = Array.from(document.querySelectorAll('[data-lightbox="' + CSS.escape(group) + '"]'));
    const sources = triggers.map(el =>
      el.getAttribute('data-full') ||
      (el.querySelector('img') && el.querySelector('img').src) ||
      el.getAttribute('src')
    ).filter(Boolean);
    open(sources, triggers.indexOf(t));
  });

  window.ecLightbox = { open, close };
})();

// Copy buttons: <button data-copy="text">
document.addEventListener('click', async e => {
  const b = e.target.closest('[data-copy]');
  if (!b) return;
  try { await navigator.clipboard.writeText(b.dataset.copy); }
  catch (_) {
    const t = document.createElement('textarea'); t.value = b.dataset.copy; document.body.appendChild(t);
    t.select(); document.execCommand('copy'); t.remove();
  }
  const old = b.innerHTML; b.textContent = 'Copied'; setTimeout(() => { b.innerHTML = old; }, 1500);
});

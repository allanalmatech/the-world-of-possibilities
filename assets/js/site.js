/* Small enhancements. Every feature here also works without JavaScript. */
(() => {
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  document.documentElement.classList.add('js');

  const mb = $('.menu-btn'), nav = $('#nav');
  if (mb) {
    mb.hidden = false;
    const set = o => { nav.classList.toggle('open', o); mb.setAttribute('aria-expanded', o); };
    mb.addEventListener('click', () => set(!nav.classList.contains('open')));
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && nav.classList.contains('open')) { set(false); mb.focus(); } });
  }
  $$('[data-autosubmit]').forEach(el => el.addEventListener('change', () => el.form.requestSubmit()));

  $$('.thumbs button').forEach(b => b.addEventListener('click', () => {
    const im = $('#stage img'); im.removeAttribute('srcset'); im.src = b.dataset.full; im.alt = b.dataset.alt;
    $$('.thumbs button').forEach(x => x.removeAttribute('aria-current')); b.setAttribute('aria-current', 'true');
  }));

  // Product options: turn the plain list into one group per option.
  const buy = $('[data-buy]'), raw = $('#variants');
  if (buy && raw) {
    const d = JSON.parse(raw.textContent), sel = $('#variant'), box = $('[data-variants]'), vs = d.variants.filter(v => v.price);
    const cur = () => vs.find(v => v.id == sel.value) || vs[0];
    if (d.names.length && vs.length > 1) {
      const pick = [...cur().options];
      d.names.forEach((n, i) => {
        const fs = document.createElement('fieldset'); fs.className = 'optset'; const lg = document.createElement('legend'); lg.textContent = n; const row = document.createElement('div');
        [...new Set(vs.map(v => v.options[i]))].forEach(val => {
          const l = document.createElement('label'), r = document.createElement('input'), s = document.createElement('span');
          r.type = 'radio'; r.name = 'opt' + i; r.value = val; r.checked = pick[i] === val; s.textContent = val; l.append(r, s); row.append(l);
          r.addEventListener('change', () => {
            pick[i] = val;
            let v = vs.find(x => x.options.every((o, k) => o === pick[k]));
            if (!v) { v = vs.find(x => x.options[i] === val && x.free !== 0) || vs.find(x => x.options[i] === val); v.options.forEach((o, k) => pick[k] = o); }
            choose(v);
          });
        });
        fs.append(lg, row); box.before(fs);
      });
      box.hidden = true;
      const choose = v => {
        let o = [...sel.options].find(x => x.value == v.id); o.disabled = false; sel.value = v.id;
        d.names.forEach((_, i) => $$(`input[name=opt${i}]`, buy).forEach(r => { r.checked = r.value === v.options[i]; const m = vs.find(x => x.options.every((q, k) => q === (k === i ? r.value : v.options[k]))); r.parentNode.classList.toggle('no', !m || m.free === 0); }));
        show(v);
      };
      const show = v => {
        $('[data-price]').textContent = v.price; const w = $('[data-was]'); w.hidden = !v.was; w.textContent = v.was || '';
        const s = $('[data-stock]'); s.textContent = v.digital ? s.dataset.tDl : v.free === 0 ? s.dataset.tOut : v.low ? s.dataset.tLow.replace('{n}', v.free) : s.dataset.tIn;
        $('[data-qty]').hidden = v.digital; $('[data-add]').disabled = v.free === 0;
        const isbn = $('[data-isbn]'); if (isbn && v.isbn) isbn.textContent = v.isbn;
        const im = $('#stage img'); if (v.image && im) { im.removeAttribute('srcset'); im.src = v.image; }
      };
      choose(cur());
    }
  }
  if (buy) buy.addEventListener('submit', async e => {
    e.preventDefault(); const b = $('[data-add]'), out = $('[data-added]'); b.disabled = true;
    try {
      const r = await fetch(location.href, { method: 'POST', keepalive: true, body: new FormData(buy), headers: { Accept: 'application/json' } }), j = await r.json();
      out.className = 'added' + (j.error ? ' err' : ''); out.textContent = j.error || j.message + ' ';
      if (!j.error) { const a = document.createElement('a'), c = $('.cart-link'); a.href = c.href; a.textContent = $('.vh', c).textContent; out.append(a); const n = $('.count'); n.textContent = j.count; n.hidden = false; }
    } catch { buy.submit(); return; }
    b.disabled = false;
  });

  // Checkout: refresh delivery and totals when the country or method changes.
  const co = $('[data-checkout]');
  if (co) {
    let busy = 0;
    co.addEventListener('change', async e => {
      if (!(e.target.matches('[data-quote]') || e.target.name === 'rate' || e.target.name === 'email')) return;
      const mine = ++busy, f = new FormData(co); f.set('do', 'quote'); const btn = $('.sum .btn.wide'), hold = !['email', 'remind'].includes(e.target.name);   // going straight from the email box to the button must not lose the click
      if (hold) btn.disabled = true;
      try { const j = await (await fetch(co.action || location.href, { method: 'POST', body: f, headers: { Accept: 'application/json' } })).json(); if (mine === busy && j.html) { const id = document.activeElement?.name === 'rate' && document.activeElement.value; $('[data-live]').innerHTML = j.html; if (id) $(`[name=rate][value="${id}"]`)?.focus(); } } catch {}
      if (mine === busy && hold) btn.disabled = !$('[name=provider]');
    });
    co.addEventListener('submit', () => { const b = $('.sum .btn.wide'); setTimeout(() => b.disabled = true, 0); });
    addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    $('[aria-invalid]', co)?.focus();
  }
  // Order page: wait for the payment to be confirmed.
  if ($('[data-poll]')) {
    let n = 0, was = null;
    const tick = async () => { try { const j = await (await fetch(location.href, { headers: { Accept: 'application/json' } })).json(); if (was && was !== j.state) return location.reload(); was = j.state; } catch {} if (++n < 24) setTimeout(tick, 4000 + n * 500); };
    tick();
  }
  const pl = $('[data-yt]');
  if (pl) $('.pbtn', pl).addEventListener('click', e => {
    e.preventDefault(); const f = document.createElement('iframe');
    f.src = 'https://www.youtube-nocookie.com/embed/' + pl.dataset.yt + '?autoplay=1&rel=0'; f.title = pl.dataset.title; f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen'; f.allowFullscreen = true; f.referrerPolicy = 'strict-origin-when-cross-origin';
    pl.replaceChildren(f); f.focus();
  });
  $$('[data-copy]').forEach(b => { b.hidden = false; b.addEventListener('click', async () => { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = b.dataset.done; }); });
})();

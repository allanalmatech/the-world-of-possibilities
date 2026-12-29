/* Admin forms. The server sends field definitions and values; this file draws the form, keeps the values, and sends them back for checking. */
(() => {
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)], B = document.body, base = B.dataset.base;
  const el = (tag, props = {}, ...kids) => { const n = document.createElement(tag); for (const [k, v] of Object.entries(props)) { if (k === 'class') n.className = v; else if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else if (k in n && k !== 'list' && !k.startsWith('aria')) n[k] = v; else if (v !== false && v != null) n.setAttribute(k, v); } n.append(...kids.filter(x => x != null)); return n; };
  const nb = $('.navb'); if (nb) nb.addEventListener('click', () => nb.setAttribute('aria-expanded', $('#side').classList.toggle('open')));
  document.addEventListener('submit', e => { const m = e.target.dataset.confirm; if (!m || e.target.dataset.ok) return; e.preventDefault(); ask(m).then(y => { if (y) { e.target.dataset.ok = 1; e.target.requestSubmit(e.submitter); } }); });
  function ask(text) { return new Promise(done => { const d = el('dialog', { class: 'ask' }, el('p', {}, text), el('div', { class: 'acts' }, el('button', { type: 'button', class: 'btn main', onclick: () => { d.close(); done(true); } }, 'Yes, continue'), el('button', { type: 'button', class: 'btn', onclick: () => { d.close(); done(false); } }, 'No, go back'))); d.addEventListener('cancel', () => done(false)); d.addEventListener('close', () => d.remove()); B.append(d); d.showModal(); }); }
  const rf = $('[data-refund]'); if (rf) $$('[data-unit]').forEach(i => i.addEventListener('input', () => { rf.value = ($$('[data-unit]').reduce((s, x) => s + Math.round(x.value * x.dataset.unit), 0) / 100).toFixed(2); }));

  const raw = $('#form-data'); if (!raw) return;
  const F = JSON.parse(raw.textContent), V = F.values, L = F.lookups, media = new Map(); let dirty = false, uid = 0; const nodes = new Map();
  const touch = () => { dirty = true; };
  addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });
  const api = async (url, body, form) => { const r = await fetch(base + url, { method: body ? 'POST' : 'GET', headers: { Accept: 'application/json', 'X-CSRF': B.dataset.csrf, ...(body && !form ? { 'Content-Type': 'application/json' } : {}) }, body: form ? body : body && JSON.stringify(body) }); try { return await r.json(); } catch { return { error: 'The server did not answer properly. Try again.' }; } };

  /* pictures */
  const wanted = new Set(); (function scan(fs, v) { fs.forEach(f => { const x = v?.[f.key]; if (!x) return; if (f.type === 'media') wanted.add(x); if (f.type === 'media_list') x.forEach(i => wanted.add(i)); if (f.type === 'rows') x.forEach(r => scan(f.fields, r)); }); })(F.fields, V); (V.blocks || []).forEach(b => F.blocks[b.type] && (function scan(fs, v) { fs.forEach(f => { const x = v?.[f.key]; if (!x) return; if (f.type === 'media') wanted.add(x); if (f.type === 'rows') x.forEach(r => scan(f.fields, r)); }); })(F.blocks[b.type].fields, b.settings));
  function pickMedia() {
    return new Promise(done => {
      let page = 1, res = null; const grid = el('div', { class: 'pick' }), msg = el('p', { role: 'status' }), q = el('input', { type: 'search', id: 'pq' }), more = el('button', { type: 'button', class: 'btn', onclick: () => load(++page) }, 'Show more');
      const choose = i => { media.set(i.id, i); res = i.id; d.close(); };
      const load = async (p = 1) => { page = p; if (p === 1) grid.replaceChildren(); const j = await api(`media.php?page=${p}&q=${encodeURIComponent(q.value)}`); (j.items || []).forEach(i => grid.append(el('button', { type: 'button', title: i.alt || i.name, onclick: () => choose(i) }, el('img', { src: i.url, alt: i.alt || i.name, loading: 'lazy' })))); more.hidden = p >= (j.pages || 1); msg.textContent = p === 1 && !(j.items || []).length ? 'No pictures found.' : ''; };
      const up = el('input', { type: 'file', id: 'pu', accept: 'image/jpeg,image/png,image/webp,image/gif', onchange: async () => { if (!up.files[0]) return; msg.textContent = 'Uploading…'; const f = new FormData(); f.set('do', 'upload'); f.set('file', up.files[0]); const j = await api('media.php', f, true); if (j.item) choose(j.item); else msg.textContent = j.error; up.value = ''; } });
      const d = el('dialog', { 'aria-label': 'Choose a picture' }, el('h2', {}, 'Choose a picture'), el('div', { class: 'pickbar' }, el('label', { htmlFor: 'pq' }, 'Search', q), el('label', { htmlFor: 'pu' }, 'Or upload a new one', up), el('button', { type: 'button', class: 'btn', onclick: () => d.close() }, 'Close')), msg, grid, more);
      let t; q.addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => load(1), 300); }); d.addEventListener('close', () => { d.remove(); done(res); }); B.append(d); d.showModal(); load();
    });
  }
  const links = () => { const s = el('select', {}, el('option', { value: '' }, 'Nowhere')); for (const [g, items] of Object.entries(L.links || {})) if (items.length) s.append(el('optgroup', { label: g }, ...items.map(([v, n]) => el('option', { value: v }, n)))); s.append(el('option', { value: '*' }, 'A web address, email or phone…')); return s; };

  /* one control per field type */
  const T = {
    text: (f, v, set, id) => el('input', { type: { email: 'email', url: 'url', secret: 'password' }[f.type] || 'text', id, value: v ?? '', maxLength: f.max || 190, autocomplete: f.type === 'secret' ? 'new-password' : 'off', oninput: e => set(e.target.value) }),
    textarea: (f, v, set, id) => el('textarea', { id, value: v ?? '', maxLength: f.max || 2000, oninput: e => set(e.target.value) }),
    int: (f, v, set, id) => el('input', { type: 'number', id, class: 'num', value: v ?? '', min: f.min ?? 0, max: f.max ?? 1000000, oninput: e => set(e.target.value) }),
    money: (f, v, set, id) => el('input', { type: 'text', inputMode: 'decimal', id, class: 'num', value: v ?? '', oninput: e => set(e.target.value) }),
    date: (f, v, set, id) => el('input', { type: 'date', id, value: (v || '').slice(0, 10), oninput: e => set(e.target.value) }),
    datetime: (f, v, set, id) => el('input', { type: 'datetime-local', id, value: v || '', oninput: e => set(e.target.value) }),
    bool: (f, v, set, id) => el('input', { type: 'checkbox', id, checked: !!v, onchange: e => set(e.target.checked) }),
    choice: (f, v, set, id) => { const s = el('select', { id, onchange: e => set(e.target.value) }, ...Object.entries(f.options).map(([k, l]) => el('option', { value: k }, l))); s.value = v ?? ''; if (s.selectedIndex < 0) s.selectedIndex = 0; return s; },
    tags: (f, v, set, id) => el('input', { type: 'text', id, value: (v || []).join(', '), oninput: e => set(e.target.value.split(',').map(x => x.trim()).filter(Boolean)) }),
    color: (f, v, set, id) => { const t = el('input', { type: 'text', id, value: v, maxLength: 7, oninput: () => { set(t.value); if (/^#[0-9a-f]{6}$/i.test(t.value)) c.value = t.value; } }), c = el('input', { type: 'color', value: v, 'aria-label': f.label + ' picker', oninput: () => { t.value = c.value; set(c.value); } }); return el('div', { class: 'colorf' }, c, t); },
    icon: (f, v, set) => { const n = 'ic' + ++uid; return el('div', { class: 'icons', role: 'radiogroup', 'aria-label': f.label }, ...['', ...Object.keys(L.icons)].map(k => { const s = el('span', {}); if (k) s.innerHTML = L.icons[k]; else s.textContent = 'None'; return el('label', { title: k }, el('input', { type: 'radio', name: n, value: k, checked: k === (v || ''), 'aria-label': k || 'None', onchange: () => set(k) }), s); })); },
    link: (f, v, set, id) => { const s = links(); s.id = id; const known = [...s.options].some(o => o.value === v && v !== '*'), u = el('input', { type: 'text', value: known ? '' : v || '', placeholder: 'https://', 'aria-label': f.label + ' address', oninput: () => set(u.value.trim()) }); s.value = known ? v : v ? '*' : ''; u.hidden = s.value !== '*'; s.addEventListener('change', () => { u.hidden = s.value !== '*'; set(s.value === '*' ? u.value : s.value); if (!u.hidden) u.focus(); }); return el('div', {}, s, u); },
    ref: (f, v, set, id) => { const s = el('select', { id, onchange: e => set(+e.target.value || null) }, el('option', { value: '' }, 'None'), ...(L.refs[f.to] || []).map(([i, n]) => el('option', { value: i }, n))); s.value = v ?? ''; return s; },
    refs: (f, v, set, id) => { let a = (v || []).map(Number); const names = new Map(L.refs[f.to] || []), ul = el('ul', { class: 'chosen' }), s = el('select', { id }); const draw = () => { ul.replaceChildren(...a.map((x, i) => el('li', {}, el('span', {}, names.get(x) || '#' + x), ...tools(a, i, n => { a = n; set(a); draw(); }, names.get(x) || 'item')))); s.replaceChildren(el('option', { value: '' }, names.size ? 'Add…' : 'Nothing to add yet'), ...[...names].filter(([i]) => !a.includes(i)).map(([i, n]) => el('option', { value: i }, n))); }; s.addEventListener('change', () => { if (s.value) { a = [...a, +s.value]; set(a); draw(); s.focus(); } }); draw(); return el('div', {}, ul, s); },
    media: (f, v, set, id) => { const w = el('div', { class: 'mediaf' }); const draw = () => { const m = media.get(v); w.replaceChildren(...[v && el('figure', {}, el('img', { src: m?.url || '', alt: m?.alt || '' })), el('button', { type: 'button', class: 'btn small', id, onclick: async () => { const p = await pickMedia(); if (p) { v = p; set(v); draw(); $('button', w).focus(); } } }, v ? 'Change' : 'Choose picture'), v && el('button', { type: 'button', class: 'btn small', onclick: () => { v = null; set(null); draw(); } }, 'Remove')].filter(Boolean)); }; draw(); w.redraw = draw; return w; },
    media_list: (f, v, set, id) => { let a = (v || []).map(Number); const w = el('div', { class: 'mediaf' }); const draw = () => w.replaceChildren(...a.map((x, i) => el('figure', {}, el('img', { src: media.get(x)?.url || '', alt: media.get(x)?.alt || '' }), el('div', { class: 'mini-acts' }, ...tools(a, i, n => { a = n; set(a); draw(); }, 'picture ' + (i + 1), true)))), el('button', { type: 'button', class: 'btn small', id, onclick: async () => { const p = await pickMedia(); if (p && !a.includes(p)) { a = [...a, p]; set(a); draw(); } } }, 'Add picture')); draw(); w.redraw = draw; return w; },
    rich: (f, v, set, id) => rich(f, v, set, id),
    rows: (f, v, set, id, path) => rowsField(f, v, set, path),
  };
  T.slug = T.url = T.email = T.secret = T.text; T.int_null = T.int;
  function tools(a, i, apply, name, side) {
    const mv = (d) => { const n = [...a]; [n[i], n[i + d]] = [n[i + d], n[i]]; apply(n); say(`${name} moved to position ${i + d + 1} of ${a.length}`); };
    return [el('button', { type: 'button', class: 'ic', disabled: i === 0, 'aria-label': `Move ${name} ${side ? 'left' : 'up'}`, onclick: () => mv(-1) }, side ? '←' : '↑'), el('button', { type: 'button', class: 'ic', disabled: i === a.length - 1, 'aria-label': `Move ${name} ${side ? 'right' : 'down'}`, onclick: () => mv(1) }, side ? '→' : '↓'), el('button', { type: 'button', class: 'ic', 'aria-label': `Remove ${name}`, onclick: () => { apply(a.filter((_, k) => k !== i)); say(`${name} removed`); } }, '×')];
  }
  const live = el('p', { class: 'vh', role: 'status' }); B.append(live); const say = t => { live.textContent = t; };

  function rich(f, v, set, id) {
    const ed = el('div', { class: 'rte', contentEditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': f.label, id }); ed.innerHTML = v || '<p><br></p>'; document.execCommand('defaultParagraphSeparator', false, 'p');
    const push = () => set(ed.innerHTML), run = (c, a) => { ed.focus(); document.execCommand(c, false, a); push(); }; let range = null;
    const sel = links(), url = el('input', { type: 'text', placeholder: 'https://', 'aria-label': 'Web address', hidden: true }); sel.setAttribute('aria-label', 'Link to'); sel.addEventListener('change', () => { url.hidden = sel.value !== '*'; });
    const bar = el('div', { class: 'lnk', hidden: true }, sel, url, el('button', { type: 'button', class: 'btn small', onclick: () => { const h = sel.value === '*' ? url.value.trim() : sel.value; const s = getSelection(); s.removeAllRanges(); if (range) s.addRange(range); if (h) run('createLink', h); bar.hidden = true; } }, 'Add link'));
    const b = (l, fn, t) => el('button', { type: 'button', class: 'ic', title: t || l, 'aria-label': t || l, onmousedown: e => e.preventDefault(), onclick: fn }, l);
    ed.addEventListener('input', push); ed.addEventListener('paste', e => { e.preventDefault(); const t = e.clipboardData.getData('text/plain'); document.execCommand('insertText', false, t); });
    return el('div', {}, el('div', { class: 'rte-bar', role: 'toolbar', 'aria-label': 'Formatting' }, b('Text', () => run('formatBlock', 'p'), 'Paragraph'), b('Heading', () => run('formatBlock', 'h2')), b('Subheading', () => run('formatBlock', 'h3')), b('B', () => run('bold'), 'Bold'), b('I', () => run('italic'), 'Italic'), b('• List', () => run('insertUnorderedList'), 'Bulleted list'), b('1. List', () => run('insertOrderedList'), 'Numbered list'), b('Quote', () => run('formatBlock', 'blockquote')), b('Link', () => { const s = getSelection(); if (!s.rangeCount || s.isCollapsed || !ed.contains(s.anchorNode)) { say('Select some words first'); ed.focus(); return; } range = s.getRangeAt(0).cloneRange(); bar.hidden = !bar.hidden; if (!bar.hidden) sel.focus(); }, 'Link the selected words'), b('Unlink', () => run('unlink'), 'Remove link'), b('Clear', () => run('removeFormat'), 'Clear formatting')), ed, bar);
  }

  /* repeating rows */
  function rowsField(f, v, set, path) {
    let a = v || []; const box = el('div', {}), openRows = new Set(a.length === 1 ? [a[0]] : []);
    const draw = () => {
      box.replaceChildren(...a.map((r, i) => {
        const isOpen = openRows.has(r), name = () => (Array.isArray(r.options) && r.options.length ? r.options.join(', ') + ' ' : '') + (r[f.row_label] || 'New'); const title = el('strong', {}, name()), body = el('div', { class: 'blk-b', hidden: !isOpen });
        const row = el('div', { class: 'rowi', 'data-row': `${path}.${i}` }, el('div', { class: 'blk-h' }, el('button', { type: 'button', class: 'blk-t', 'aria-expanded': isOpen, onclick: e => { const o = !openRows.has(r); o ? openRows.add(r) : openRows.delete(r); body.hidden = !o; e.currentTarget.setAttribute('aria-expanded', o); if (o && !body.childNodes.length) fill(); } }, title), ...tools(a, i, n => { a = n; set(a); draw(); }, name())), body);
        const fill = () => fields(f.fields, r, `${path}.${i}.`, body, () => { title.textContent = name(); set(a); }); if (isOpen) fill(); row.open = () => { if (body.hidden) $('.blk-t', row).click(); }; return row;
      }), el('button', { type: 'button', class: 'btn small', disabled: a.length >= (f.max || 30), onclick: () => { const r = {}; f.fields.forEach(x => { if (x.key) r[x.key] = structuredClone(x.default ?? (x.type === 'choice' ? Object.keys(x.options)[0] : ['rows', 'refs', 'tags', 'media_list'].includes(x.type) ? [] : x.type === 'bool' ? false : x.type === 'int' || x.type === 'hidden' ? 0 : ['media', 'ref'].includes(x.type) ? null : '')); }); a = [...a, r]; openRows.add(r); set(a); draw(); $$('.rowi', box).at(-1)?.querySelector('input,select,textarea')?.focus(); } }, 'Add ' + f.label.toLowerCase().replace(/ies$/, 'y').replace(/s$/, '')));
    };
    draw(); return box;
  }

  function fields(defs, vals, path, into, changed = () => {}) {
    const groups = new Map(), shows = []; let card = into;
    if (into.id === 'form') { card = el('div', { class: 'fcard' }); into.append(card); }
    defs.forEach(f => {
      if (!f.key || f.type === 'hidden') return; const id = 'x' + ++uid, p = path + f.key;
      const set = v => { vals[f.key] = v; touch(); const w = nodes.get(p); if (w?.classList.contains('bad')) { w.classList.remove('bad'); $('.er', w)?.remove(); } shows.forEach(s => s()); changed(); };
      const c = (T[f.type] || T.text)(f, vals[f.key], set, id, p), lab = ['rows', 'rich', 'icon'].includes(f.type) ? el('p', { class: 'lab' }, f.label) : el('label', { htmlFor: id }, f.label + (f.required ? '' : ''));
      const help = f.help && el('p', { class: 'hlp', id: id + 'h' }, f.help); const w = el('div', { class: 'fld' + (f.type === 'bool' ? ' b' : '') }, ...(f.type === 'bool' ? [c, lab, help] : [lab, c, help])); if (help) ($('#' + id, w) || c).setAttribute('aria-describedby', id + 'h'); nodes.set(p, w); w.ctrl = c;
      if (f.show) { const s = () => { w.hidden = !Object.entries(f.show).every(([k, ok]) => ok.includes(String(vals[k] ?? ''))); }; shows.push(s); }
      let to = card; if (f.group) { if (!groups.has(f.group)) { const g = el('details', { class: 'fgroup', open: ['Versions and prices', 'Colours', 'Type and shape'].includes(f.group) }, el('summary', {}, f.group), el('div', {})); groups.set(f.group, g); into.append(g); } to = groups.get(f.group).lastChild; } to.append(w);
    });
    shows.forEach(s => s()); groups.forEach(g => { const upd = () => { g.hidden = $$(':scope>div>.fld', g).every(x => x.hidden); }; shows.push(upd); upd(); }); if (card !== into && !card.childNodes.length) card.remove();
  }

  /* page sections */
  function builder(into) {
    const list = el('div', {}), openIds = new Set(), key = b => b._k ||= 'k' + ++uid; let drag = null; V.blocks.forEach(key);
    const move = (i, j) => { const [b] = V.blocks.splice(i, 1); V.blocks.splice(j, 0, b); touch(); draw(); say(`${F.blocks[b.type].label} moved to position ${j + 1} of ${V.blocks.length}`); return b; };
    const draw = focus => {
      list.replaceChildren(...V.blocks.map((b, i) => {
        const def = F.blocks[b.type]; if (!def) return el('p', {}, 'Unknown section'); const k = key(b), name = def.label, open = openIds.has(k); const sum = el('small', {}, summary(b)), body = el('div', { class: 'blk-b', hidden: !open });
        const fill = () => fields(def.fields, b.settings, `blocks.${i}.`, body, () => { sum.textContent = summary(b); });
        const again = (j, sel) => { move(i, j); $$('.blk', list)[j]?.querySelector(sel)?.focus(); };
        const n = el('div', { class: 'blk' + (b.hidden ? ' off' : ''), 'data-row': `blocks.${i}` }, el('div', { class: 'blk-h' }, el('span', { class: 'grip', draggable: true, 'aria-hidden': 'true', title: 'Drag to move', ondragstart: e => { drag = i; n.classList.add('drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setDragImage(n, 10, 10); }, ondragend: () => { drag = null; $$('.blk', list).forEach(x => x.classList.remove('drag', 'over')); } }, '⠿'),
          el('button', { type: 'button', class: 'blk-t', 'aria-expanded': open, onclick: e => { const o = !openIds.has(k); o ? openIds.add(k) : openIds.delete(k); body.hidden = !o; e.currentTarget.setAttribute('aria-expanded', o); if (o && !body.childNodes.length) fill(); } }, el('strong', {}, name + (b.hidden ? ' (hidden)' : '')), sum),
          el('button', { type: 'button', class: 'ic up', disabled: i === 0, 'aria-label': `Move ${name} up`, onclick: () => again(i - 1, i - 1 ? '.up' : '.down') }, '↑'), el('button', { type: 'button', class: 'ic down', disabled: i === V.blocks.length - 1, 'aria-label': `Move ${name} down`, onclick: () => again(i + 1, i + 1 < V.blocks.length - 1 ? '.down' : '.up') }, '↓'),
          el('button', { type: 'button', class: 'ic', 'aria-label': `${b.hidden ? 'Show' : 'Hide'} ${name}`, onclick: () => { b.hidden = !b.hidden; touch(); draw(); } }, b.hidden ? 'Show' : 'Hide'), el('button', { type: 'button', class: 'ic', 'aria-label': `Duplicate ${name}`, onclick: () => { const c = structuredClone(b); c.id = ''; delete c._k; V.blocks.splice(i + 1, 0, c); touch(); draw(); say(`${name} duplicated`); } }, 'Copy'), el('button', { type: 'button', class: 'ic', 'aria-label': `Remove ${name}`, onclick: async () => { if (await ask(`Remove this ${name.toLowerCase()} section?`)) { V.blocks.splice(i, 1); touch(); draw(); say(`${name} removed`); } } }, '×')), body);
        n.addEventListener('dragover', e => { if (drag === null) return; e.preventDefault(); $$('.blk', list).forEach(x => x.classList.toggle('over', x === n)); }); n.addEventListener('drop', e => { e.preventDefault(); if (drag !== null && drag !== i) move(drag, i); }); if (open) fill(); n.open = () => { if (body.hidden) $('.blk-t', n).click(); }; return n;
      }));
      if (!V.blocks.length) list.append(el('p', {}, 'No sections yet. Add the first one.'));
    };
    const summary = b => { const s = b.settings, x = s.heading || s.text || s.caption || (s.body || '').replace(/<[^>]+>/g, ' ') || (s.block && (L.refs.block || []).find(r => r[0] == s.block)?.[1]) || F.blocks[b.type].about; return String(x).trim().slice(0, 70); };
    const add = () => { const d = el('dialog', { 'aria-label': 'Add a section' }, el('h2', {}, 'Add a section'), el('div', { class: 'types' }, ...Object.entries(F.blocks).map(([t, def]) => { const ic = el('span', {}); ic.innerHTML = L.icons[def.icon] || ''; return el('button', { type: 'button', onclick: () => { const b = { id: '', type: t, hidden: false, settings: structuredClone(def.defaults) }; V.blocks.push(b); openIds.add(key(b)); touch(); d.close(); draw(); const n = $$('.blk', list).at(-1); n.scrollIntoView({ block: 'center' }); $('.blk-t', n).focus(); say(def.label + ' added at the end'); } }, ic, el('span', {}, el('strong', {}, def.label), el('small', {}, def.about))); })), el('button', { type: 'button', class: 'btn', onclick: () => d.close() }, 'Close')); d.addEventListener('close', () => d.remove()); B.append(d); d.showModal(); };
    into.append(el('h2', {}, 'Sections'), list, el('p', {}, el('button', { type: 'button', class: 'btn main', onclick: add }, 'Add section'))); draw();
  }

  const root = $('#form');
  (async () => {
    await null;   // let the rest of this file finish first
    if (wanted.size) { const j = await api('media.php?ids=' + [...wanted].join(',')); (j.items || []).forEach(i => media.set(i.id, i)); }
    if (F.blocks) { builder(root); if (F.fields.length) { root.append(el('h2', {}, F.kind === 'page' ? 'Page settings' : 'Settings')); } }
    fields(F.fields, V, '', root); dirty = false;
    if (new URLSearchParams(location.search).get('saved')) { show('Saved.', true); history.replaceState(null, '', location.href.replace(/[?&]saved=1/, '')); }
  })();

  const msg = $('[data-msg]'); function show(t, ok) { msg.hidden = false; msg.className = 'flash ' + (ok ? 'good' : 'bad'); msg.textContent = t; if (!ok) msg.scrollIntoView({ block: 'center' }); }
  function errors(es) {
    $$('.fld.bad').forEach(w => { w.classList.remove('bad'); $('.er', w)?.remove(); }); $$('.err[data-row]').forEach(x => x.classList.remove('err')); let first = null;
    for (const [p, t] of Object.entries(es)) {
      const parts = p.split('.'); for (let i = 1; i <= parts.length; i++) { const r = $(`[data-row="${parts.slice(0, i).join('.')}"]`); if (r) { r.classList.add('err'); r.open(); } }
      const w = nodes.get(p); if (!w || !w.isConnected) continue; w.classList.add('bad'); w.closest('details')?.setAttribute('open', ''); const er = el('p', { class: 'er' }, t); w.append(er); first ||= w;
    }
    first?.querySelector('input,select,textarea,button,.rte')?.focus();
  }
  const clean = o => JSON.parse(JSON.stringify(o, (k, v) => k === '_k' ? undefined : v));
  const btns = $$('[data-save],[data-publish]'); let busy = false;
  async function save(what) {
    if (busy) return; busy = true; btns.forEach(b => b.disabled = true);
    try {
      const j = F.mode === 'doc' ? await api('doc-save.php', { id: F.id, do: what, version: F.version, content: clean(V) }) : await api('save.php', { r: F.r, id: F.id, version: F.version, content: clean(V) });
      if (j.errors) { show(j.error); errors(j.errors); return; } if (j.error) { show(j.error); return; }
      dirty = false; errors({}); if (j.goto) { location.href = j.goto; return; } if (j.reload) { location.reload(); return; } if (j.version) F.version = j.version; show(j.message, true); preview();
      const st = $('[data-state]'); if (st && j.state) st.innerHTML = what === 'publish' ? '<span class="badge ok">Published</span>' : j.state === 'published' ? '<span class="badge ok">Published</span> <span class="badge warn">Unpublished changes</span>' : '<span class="badge mute">Draft</span>';
    } catch { show('We could not reach the server. Your changes are still on this page. Try again.'); } finally { busy = false; btns.forEach(b => b.disabled = false); }
  }
  $('[data-save]')?.addEventListener('click', () => save('save')); $('[data-publish]')?.addEventListener('click', async () => { if (await ask('Publish this now? Visitors will see it straight away.')) save('publish'); });
  addEventListener('keydown', e => { if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); save('save'); } });
  $$('[data-open]').forEach(b => b.addEventListener('click', () => $('#' + b.dataset.open).showModal())); $$('[data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
  $$('[data-restore]').forEach(b => b.addEventListener('click', async () => { const j = await api('doc-save.php', { id: F.id, do: 'restore', revision: +b.dataset.restore }); if (j.ok) { dirty = false; location.reload(); } else { b.closest('dialog').close(); show(j.error); } }));
  const fr = $('#preview'), pw = $('.prev-wrap'); let width = 1280;
  const fit = () => { if (!fr) return; const s = Math.min(1, pw.clientWidth / width); fr.style.width = width + 'px'; fr.style.height = pw.clientHeight / s + 'px'; fr.style.transform = `scale(${s})`; fr.style.marginLeft = Math.max(0, (pw.clientWidth - width * s) / 2) + 'px'; };
  const preview = () => { if (!fr) return; const y = fr.contentWindow.scrollY; fr.onload = () => fr.contentWindow.scrollTo(0, y); fr.contentWindow.location.reload(); };
  $$('[data-w]').forEach(b => b.addEventListener('click', () => { width = +b.dataset.w; $$('[data-w]').forEach(x => x.setAttribute('aria-pressed', x === b)); fit(); })); addEventListener('resize', fit); fit();
})();
document.querySelectorAll('[data-all]').forEach(a => a.addEventListener('change', () => a.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach(x => { x.checked = a.checked; })));

(async () => {
  const li = document.querySelector('[data-probe]'), pretty = document.querySelector('[name=pretty]'), out = [];
  const get = async u => { try { const r = await fetch(u, { cache: 'no-store' }); return [r.status, await r.text()]; } catch { return [0, '']; } };
  const [a, b, c] = await Promise.all([get('../app/migrations/001_core.sql'), get('../storage/.htaccess'), get('../rewrite-check')]);
  out.push(a[0] >= 400 && b[0] >= 400 ? 'Private folders: blocked from the web' : 'WARNING: private folders can be opened from the web on this host. Do not continue. Ask your host to allow .htaccess files.');
  const ok = c[1].trim() === 'rewrite-ok'; pretty.value = ok ? '1' : '0'; out.push(ok ? 'Friendly addresses: ready' : 'Friendly addresses: not available, so plain addresses will be used');
  li.textContent = out.join('. ') + '.'; if (!(a[0] >= 400 && b[0] >= 400)) li.className = 'flash bad';
  const sync = () => { const m = document.querySelector('[name=mode]:checked').value; document.querySelectorAll('[data-when]').forEach(d => { d.hidden = d.dataset.when !== m; }); };
  document.querySelectorAll('[name=mode]').forEach(r => r.addEventListener('change', sync)); sync();
})();

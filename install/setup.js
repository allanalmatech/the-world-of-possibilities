(async () => {
  const li = document.querySelector('[data-probe]'), pretty = document.querySelector('[name=pretty]'), out = [];
  const get = async u => { try { const r = await fetch(u, { cache: 'no-store' }); return [r.status, await r.text()]; } catch { return [0, '']; } };
  const [a, b, c] = await Promise.all([get('../app/vendor/phpmailer/VERSION'), get('../storage/web-check.txt'), get('../rewrite-check')]);
  // Judged by what comes back, not by the status: some servers answer every address with a page.
  const appOpen = /^\d+\.\d+\.\d+\s*$/.test(a[1]), storeOpen = b[1].includes('private-file-open'), unsure = !a[0] || !b[0], ok = c[1].trim() === 'rewrite-ok'; pretty.value = ok ? '1' : '0';
  out.push(appOpen || storeOpen ? 'WARNING: private folders can be opened from the web on this host. On Nginx, add the rules in docs/nginx-rules.conf to the site, reload Nginx, then reload this page. On other hosts, ask for .htaccess files to be allowed' : unsure ? 'Private folders: could not be checked. Reload this page to try again' : 'Private folders: blocked from the web');
  out.push(ok ? 'Friendly addresses: ready' : 'Friendly addresses: not available, so plain addresses will be used');
  li.textContent = out.join('. ') + '.'; if (appOpen || storeOpen) li.className = 'flash bad';
  const folder = document.querySelector('#storage'), local = li.dataset.local, stop = document.querySelector('[data-stop]');
  const guard = () => { const v = folder.value.trim().replace(/\/+$/, ''), no = storeOpen && (v === local || v.startsWith(local + '/')); stop.hidden = !no; stop.parentNode.querySelector('button.main').disabled = no; }; folder.addEventListener('input', guard); guard();
  const sync = () => { const m = document.querySelector('[name=mode]:checked').value; document.querySelectorAll('[data-when]').forEach(d => { d.hidden = d.dataset.when !== m; }); };
  document.querySelectorAll('[name=mode]').forEach(r => r.addEventListener('change', sync)); sync();
})();

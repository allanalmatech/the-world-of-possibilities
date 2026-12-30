<?php
/** Checks, from the web side, that the server closes private files. .htaccess does this on Apache; Nginx needs docs/nginx-rules.conf. */

/** Asks this site for one of its own files. Null means no clear answer. */
function server_fetch(string $path): ?array {
    try { return http_request('GET', rtrim((string)config('base_url'), '/') . "/$path?check=" . bin2hex(random_bytes(4)), [], null, 5); } catch (Throwable) { return null; }
}
/** Puts a harmless file in place, asks for it over the web, and always removes it. True when the web answered with $expect. */
function server_canary(string $dir, string $web, string $ext, string $body, string $expect): ?bool {
    $n = 'web-check-' . bin2hex(random_bytes(6)) . ".$ext";
    if (@file_put_contents("$dir/$n", $body) === false) return null;
    try { $r = server_fetch(($web === '' ? '' : "$web/") . $n); } finally { @unlink("$dir/$n"); }
    return $r ? str_contains($r['body'], $expect) : null;
}
/** Each result: [name, state, what it means]. State is ok, bad, note or unknown. */
function server_check(): array {
    $ctl = server_fetch('assets/css/admin.css');   // a file that must open: without it, "blocked" would prove nothing
    if (!$ctl || $ctl['code'] !== 200) return ['reach' => ['Reaching the site', 'unknown', 'The site could not open its own address (' . config('base_url') . ($ctl ? ", answer {$ctl['code']}" : ', no answer') . '), so nothing below could be checked. Check base_url in config.php, or ask your host to let the server open its own address.']];
    $out = []; $tok = bin2hex(random_bytes(12)); $fix = ' Add the server rules below, or ask your host to.';
    $put = function (string $k, string $name, ?bool $open, string $bad, string $good) use (&$out) { $out[$k] = [$name, $open === null ? 'unknown' : ($open ? 'bad' : 'ok'), $open === null ? 'Could not be checked.' : ($open ? $bad : $good)]; };
    $root = realpath(ROOT); $dirs = array_unique(array_filter([realpath(ROOT . '/storage'), realpath(storage_path())])); $open = false; $inside = false;
    foreach ($dirs as $d) if (str_starts_with("$d/", "$root/")) { if ($d === realpath(storage_path())) $inside = true; $x = server_canary($d, trim(str_replace('\\', '/', substr($d, strlen($root))), '/'), 'txt', $tok, $tok); $open = $x || $open ? true : ($x ?? $open); if ($x === null && !$open) $open = null; }
    $put('storage', 'Private folder', $open, ($inside ? 'Anyone can open files in the private folder, such as logs, backups and paid downloads.' : 'Anyone can open the storage folder inside the website. Your private files are kept elsewhere, but a backup placed there for a restore would be public.') . $fix, $inside ? 'Closed.' : 'Closed, and kept outside the website folder.');
    $r = server_fetch('app/vendor/phpmailer/VERSION'); $put('app', 'Program files', $r ? trim($r['body']) === trim((string)file_get_contents(APP . '/vendor/phpmailer/VERSION')) : null, 'Anyone can read files in the app folder.' . $fix, 'Closed.');
    if (file_exists(ROOT . '/.git')) { $f = is_dir(ROOT . '/.git') ? '.git/HEAD' : '.git'; $r = server_fetch($f); $put('git', 'Git folder', $r ? trim($r['body']) === trim((string)@file_get_contents(ROOT . "/$f")) : null, 'Anyone can copy the .git folder, with the full source history and any password saved in its remote address.' . $fix, 'Closed.'); }
    $put('uploads', 'Scripts in uploads', server_canary(ROOT . '/uploads', 'uploads', 'php', "<?php echo strrev('$tok');", strrev($tok)), 'The server runs scripts placed in the uploads folder.' . $fix, 'Blocked.');
    $r = server_fetch('rewrite-check'); $ok = $r ? trim($r['body']) === 'rewrite-ok' : null; $on = (bool)setting('site.pretty_urls');
    $out['rewrite'] = ['Friendly addresses', $ok === null ? 'unknown' : ($ok === $on ? 'ok' : ($ok ? 'note' : 'bad')), $ok === null ? 'Could not be checked.' : ($ok ? ($on ? 'Working.' : 'The server is ready for them. Turn on Friendly addresses in Settings, Site.') : ($on ? 'Switched on in Settings, but the server does not support them, so most links are broken.' . $fix . ' Or turn them off in Settings, Site.' : 'Off. Plain addresses are used.'))];
    return $out;
}
function server_check_last(): ?array { $v = setting('system.server_check'); return is_array($v) ? $v : null; }
function server_check_bad(): array { return array_filter(server_check_last()['results'] ?? [], fn($r) => $r[1] === 'bad'); }
function job_server_check(): string {
    $r = server_check(); setting_save('system.server_check', ['at' => now(), 'results' => $r]);
    $n = fn($s) => array_column(array_filter($r, fn($x) => $x[1] === $s), 0);
    if ($b = $n('bad')) throw new UserError('Needs fixing: ' . implode(', ', $b) . '. Open Server check.');
    return ($u = $n('unknown')) ? 'Could not check: ' . implode(', ', $u) : 'All closed';
}
/** The rules in docs/nginx-rules.conf, moved under the site's own subfolder when it has one. */
function nginx_rules(string $base): string {
    $s = (string)@file_get_contents(ROOT . '/docs/nginx-rules.conf'); if ($base === '') return $s;
    return preg_replace_callback('~^(?!#).+$~m', fn($m) => preg_replace('~ /(?=[a-z0-9/]+\.php)~', " $base/", str_replace('"^/', '"^' . preg_quote($base) . '/', $m[0])), $s);
}

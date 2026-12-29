<?php
/** Unknown addresses: check Redirects first, then show a helpful page. */
require_once __DIR__ . '/app/bootstrap.php';
$path = trim(substr(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)), strlen(base_path())), '/');
if ($path === 'page.php') $path = input('slug'); if ($path === 'article.php') $path = 'article/' . input('slug');
if ($path !== '' && ($r = row('SELECT * FROM redirects WHERE from_path=?', [mb_substr($path, 0, 190)]))) {
    $to = str_starts_with($r['to_url'], '/') ? base_path() . $r['to_url'] : link_href($r['to_url']);
    if ($to) { q('UPDATE redirects SET hits=hits+1 WHERE id=?', [$r['id']]); redirect($to, (int)$r['code']); }
}
not_found();

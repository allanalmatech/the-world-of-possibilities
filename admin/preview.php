<?php
/** Draft preview. Needs a signed-in editor; never cached or indexed. */
require dirname(__DIR__) . '/app/bootstrap.php'; require_admin('content'); $id = input_int('id'); $d = doc_get($id); preview_mode($id); $c = doc_content($d);
if ($d['kind'] === 'article') render_page('article', article_vars($d, $c));
elseif ($d['kind'] === 'page') render_page('page', ['doc' => $d, 'c' => $c, 'crumbs' => [], 'home' => $id === (int)setting('site.home_id'), 'title' => $c['title'], 'noindex' => true]);
elseif ($d['kind'] === 'block') render_page('page', ['doc' => $d, 'c' => ['blocks' => $c['blocks'], 'show_title' => false], 'title' => $d['title'], 'noindex' => true]);
else { $h = row('SELECT * FROM documents WHERE id=?', [(int)setting('site.home_id')]); render_page('page', ['doc' => $h, 'c' => ($h ? doc_content($h) : null) ?? ['blocks' => []], 'home' => true, 'title' => 'Preview', 'noindex' => true]); }

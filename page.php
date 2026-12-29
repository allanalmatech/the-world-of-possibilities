<?php
/** Database pages by address. */
require __DIR__ . '/app/bootstrap.php';
$slug = input('slug'); $d = row("SELECT * FROM documents WHERE kind='page' AND slug=? AND status='published'", [$slug]); $c = $d ? doc_content($d) : null;
if (!$c) { require __DIR__ . '/404.php'; exit; }
if ((int)$d['id'] === (int)setting('site.home_id')) redirect(url('home'), 301);
$crumbs = []; for ($p = $d['parent_id'], $i = 0; $p && $i < 5; $i++) { $x = row("SELECT id, title, slug, parent_id FROM documents WHERE id=? AND status='published'", [$p]); if (!$x) break; array_unshift($crumbs, [$x['title'], url('page', ['slug' => $x['slug']])]); $p = $x['parent_id']; }
render_page('page', ['doc' => $d, 'c' => $c, 'crumbs' => $crumbs, 'title' => $c['seo_title'] ?: $c['title'], 'description' => $c['seo_description'], 'image' => media_share_url($c['share_image']), 'noindex' => $c['noindex'], 'canonical' => url('page', ['slug' => $slug])]);

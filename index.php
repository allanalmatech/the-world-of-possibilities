<?php
require __DIR__ . '/app/bootstrap.php';
$id = (int)setting('site.home_id'); $d = $id ? row("SELECT * FROM documents WHERE id=? AND kind='page'", [$id]) : null; $c = $d ? doc_content($d) : null;
render_page('page', ['doc' => $d, 'c' => $c ?? ['blocks' => []], 'home' => true, 'title' => ($c['seo_title'] ?? '') ?: theme()['site_name'], 'description' => $c['seo_description'] ?? '', 'image' => media_share_url($c['share_image'] ?? null), 'canonical' => url('home'),
    'jsonld' => [['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => theme()['site_name'], 'url' => abs_url(url('home')), 'sameAs' => array_column(setting('site.social'), 'url')]]]);

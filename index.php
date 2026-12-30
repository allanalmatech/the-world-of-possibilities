<?php
require __DIR__ . '/app/bootstrap.php';
// Many Nginx set-ups send every unknown address here. Those are not the homepage.
if (!in_array(trim(substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/'), ['', 'index.php'], true)) { require __DIR__ . '/404.php'; exit; }
$id = (int)setting('site.home_id'); $d = $id ? row("SELECT * FROM documents WHERE id=? AND kind='page'", [$id]) : null; $c = $d ? doc_content($d) : null;
render_page('page', ['doc' => $d, 'c' => $c ?? ['blocks' => []], 'home' => true, 'title' => ($c['seo_title'] ?? '') ?: theme()['site_name'], 'description' => $c['seo_description'] ?? '', 'image' => media_share_url($c['share_image'] ?? null), 'canonical' => url('home'),
    'jsonld' => [['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => theme()['site_name'], 'url' => abs_url(url('home')), 'sameAs' => array_column(setting('site.social'), 'url')]]]);

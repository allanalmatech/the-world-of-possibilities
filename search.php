<?php
require __DIR__ . '/app/bootstrap.php';
$q = input('q', '', 80); $r = ['products' => [], 'articles' => [], 'videos' => [], 'pages' => []];
if ($q !== '' && search_words($q)) {
    $r = ['products' => products(['q' => $q, 'limit' => 12]), 'articles' => articles(['q' => $q, 'limit' => 6]), 'videos' => videos(['q' => $q, 'limit' => 6])];
    $w = search_words($q); $r['pages'] = rows("SELECT d.title, d.slug FROM documents d JOIN revisions r ON r.id=d.published_revision_id WHERE d.kind='page' AND d.status='published' AND d.id<>?" . str_repeat(' AND LOWER(d.title) LIKE ?', count($w)) . ' LIMIT 6', [(int)setting('site.home_id'), ...array_map(fn($x) => '%' . mb_strtolower($x) . '%', $w)]);
}
render_page('search', ['title' => t('search.title'), 'noindex' => true, 'q' => $q, 'r' => $r]);

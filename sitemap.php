<?php
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8'); $u = [];
if (!setting('site.coming_soon') && !setting('discovery.noindex_all')) {
    $u = [[url('home'), null], [url('book'), null], [url('merch'), null], [url('digital'), null], [url('videos'), null], [url('articles'), null], [url('contact'), null]];
    foreach (rows("SELECT d.id, d.kind, d.slug, d.updated_at, r.content, a.published_on FROM documents d JOIN revisions r ON r.id=d.published_revision_id LEFT JOIN articles a ON a.document_id=d.id WHERE d.kind IN ('page','article') AND d.status='published' LIMIT 20000") as $d) if ((int)$d['id'] !== (int)setting('site.home_id') && empty(unj($d['content'])['noindex']) && ($d['kind'] === 'page' || $d['published_on'] <= now())) $u[] = [url($d['kind'], ['slug' => $d['slug']]), $d['updated_at']];
    foreach (rows("SELECT slug, updated_at FROM products WHERE status='published' LIMIT 20000") as $d) $u[] = [url('product', ['slug' => $d['slug']]), $d['updated_at']];
    foreach (rows("SELECT slug FROM collections WHERE status='published'") as $d) $u[] = [url('collection', ['slug' => $d['slug']]), null];
    foreach (rows("SELECT youtube_id FROM videos WHERE status='published' AND remote_state<>'unavailable' LIMIT 9000") as $d) $u[] = [url('video', ['id' => $d['youtube_id']]), null];
}
echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach ($u as [$l, $m]) echo '<url><loc>' . e(abs_url($l)) . '</loc>' . ($m ? '<lastmod>' . substr($m, 0, 10) . '</lastmod>' : '') . '</url>';
echo '</urlset>';

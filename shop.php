<?php
/** Books, merchandise, digital products and collections. All filters are plain links or a GET form. */
require __DIR__ . '/app/bootstrap.php';
$type = in_array(input('type'), ['book', 'merch', 'digital'], true) ? input('type') : ''; $coll = null;
if ($s = input('collection')) { $coll = row("SELECT * FROM collections WHERE slug=? AND status='published'", [$s]); if (!$coll) not_found(); }
$cats = $type ? rows('SELECT id, slug, name FROM categories WHERE kind=? ORDER BY sort, name', [$type]) : [];
$cat = null; foreach ($cats as $c) if ($c['slug'] === input('category')) $cat = $c;
$sort = in_array(input('sort'), ['newest', 'title', 'price', 'bestseller'], true) ? input('sort') : 'newest';
$formats = $type === 'book' ? col("SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(v.options, '$[0]')) f FROM variants v JOIN products p ON p.id=v.product_id WHERE p.type='book' AND p.status='published' AND v.active=1 HAVING f IS NOT NULL ORDER BY f") : [];
$f = ['type' => $type, 'collection' => $coll['id'] ?? null, 'category' => $cat['id'] ?? null, 'q' => input('q', '', 80), 'age' => $type === 'book' && ctype_digit(input('age')) ? input('age') : '', 'format' => in_array(input('format'), $formats, true) ? input('format') : '', 'in_stock' => input('stock') === '1', 'sort' => $sort];
$res = products($f + ['page' => max(1, input_int('page', 1)), 'per' => 24]);
$title = $coll['name'] ?? ($cat['name'] ?? t('shop.' . ($type ?: 'all')));
$filtered = $f['q'] !== '' || $f['age'] !== '' || $f['format'] !== '' || $f['in_stock'] || $sort !== 'newest';
render_page('shop', ['title' => $title, 'description' => $coll ? plain($coll['description']) : t('shop.intro.' . ($type ?: 'all')), 'image' => media_share_url(isset($coll['media_id']) ? (int)$coll['media_id'] : null), 'noindex' => $filtered,
    'canonical' => $coll ? url('collection', ['slug' => $coll['slug']]) : url($type ?: 'shop', $cat ? ['category' => $cat['slug']] : []), 'type' => $type, 'coll' => $coll, 'cats' => $cats, 'cat' => $cat, 'formats' => $formats, 'f' => $f, 'res' => $res, 'filtered' => $filtered]);

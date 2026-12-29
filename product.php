<?php
require __DIR__ . '/app/bootstrap.php';
$p = product_full(input('slug')); if (!$p) not_found();
if (is_post()) {
    csrf_check(); $back = url('product', ['slug' => $p['slug']]); $c = customer();
    try {
        if (input('do') === 'add') { $v = cart_add(input_int('variant'), input_int('qty', 1)); if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['ok' => true, 'count' => cart_count(), 'message' => t('product.added', ['title' => $v['title']])]); flash(t('product.added', ['title' => $v['title']])); redirect(url('cart')); }
        if (input('do') === 'wish') { if (!$c) redirect(url('account/login', ['to' => $back])); q('DELETE FROM wishlist WHERE customer_id=? AND product_id=?', [$c['id'], $p['id']])->rowCount() || insert('wishlist', ['customer_id' => $c['id'], 'product_id' => $p['id'], 'created_at' => now()]); redirect($back); }
        if (input('do') === 'review' && setting('store.reviews')) {
            if (!$c) redirect(url('account/login', ['to' => $back]));
            if (!rate_ok('review' . $c['id'], 5, 86400)) throw new UserError(t('error.too_many'));
            $r = input_int('rating'); $body = input('body', '', 3000); if ($r < 1 || $r > 5 || mb_strlen($body) < 3) throw new UserError(t('checkout.fix'));
            $ver = (int)(bool)val("SELECT 1 FROM order_lines l JOIN orders o ON o.id=l.order_id WHERE o.customer_id=? AND l.product_id=? AND o.payment_status IN ('paid','partially_refunded') LIMIT 1", [$c['id'], $p['id']]);
            q("INSERT INTO reviews (product_id,customer_id,name,rating,body,verified,status,created_at) VALUES (?,?,?,?,?,?,'pending',?) ON DUPLICATE KEY UPDATE rating=VALUES(rating), body=VALUES(body), verified=VALUES(verified), status='pending'", [$p['id'], $c['id'], explode(' ', $c['name'])[0], $r, $body, $ver, now()]);
            flash(t('review.thanks')); redirect($back . '#reviews');
        }
    } catch (UserError $x) { if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['error' => $x->getMessage()], 422); flash($x->getMessage(), 'error'); redirect($back); }
}
$cur = currency(); $offers = [];
foreach ($p['variants'] as $v) if ($v['amount'] !== null) $offers[] = ['@type' => 'Offer', 'sku' => $v['sku'], 'price' => from_minor((int)$v['amount']), 'priceCurrency' => $cur, 'availability' => 'https://schema.org/' . ($v['free'] === 0 ? 'OutOfStock' : 'InStock'), 'url' => abs_url(url('product', ['slug' => $p['slug']]))];
$ld = ['@context' => 'https://schema.org', '@type' => $p['type'] === 'book' ? ['Product', 'Book'] : 'Product', 'name' => $p['title'], 'description' => plain($p['summary'] ?: $p['description'], 300), 'image' => array_map('media_share_url', array_map('intval', $p['media'])), 'offers' => $offers];
if ($p['type'] === 'book' && $p['author']) $ld['author'] = ['@type' => 'Person', 'name' => $p['author']]; if ($p['type'] === 'book' && $p['page_count']) $ld['numberOfPages'] = (int)$p['page_count'];
if ($p['rating']['n']) $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => (float)$p['rating']['avg'], 'reviewCount' => (int)$p['rating']['n']];
render_page('product', ['title' => $p['seo_title'] ?: $p['title'], 'description' => $p['seo_description'] ?: plain($p['summary'] ?: $p['description']), 'image' => media_share_url((int)($p['media'][0] ?? 0)), 'canonical' => url('product', ['slug' => $p['slug']]), 'p' => $p, 'jsonld' => [$ld],
    'related' => related_products($p), 'vids' => videos(['product' => $p['id'], 'limit' => 3]), 'arts' => articles(['product' => $p['id'], 'limit' => 3]), 'reviews' => rows("SELECT * FROM reviews WHERE product_id=? AND status='published' ORDER BY id DESC LIMIT 20", [$p['id']]), 'wished' => customer() && val('SELECT 1 FROM wishlist WHERE customer_id=? AND product_id=?', [customer()['id'], $p['id']])]);

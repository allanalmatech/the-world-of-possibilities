<?php
/** Product reading: one query builder serves the shop, search, homepage sections, related items and feeds. */

function currencies(): array { static $c; return $c ??= array_values(array_filter(['AED', 'USD', 'GBP'], fn($x) => setting('store.cur_' . strtolower($x)))) ?: ['AED']; }
function currency(): string {
    $c = $_COOKIE['wop_cur'] ?? '';
    if (in_array($c, currencies(), true)) return $c;
    $d = setting('store.default_currency');
    return in_array($d, currencies(), true) ? $d : currencies()[0];
}

/** Published products with their lowest price in the current currency and availability. */
function products(array $o = []): array {
    $cur = $o['currency'] ?? currency(); $w = ["p.status='published'"]; $p = [$cur];
    $avail = "(v.fulfilment='digital' OR v.fulfilment='pod' OR v.track_stock=0 OR v.stock>v.reserved)";
    $sql = "SELECT p.*, b.author, b.age_min, b.age_max, MIN(vp.amount) price, MAX(vp.amount) price_max, MAX(IF(vp.compare_at>vp.amount, vp.compare_at, NULL)) was, COALESCE(MAX($avail),0) available, MAX(v.fulfilment='digital') has_digital,
        (SELECT media_id FROM product_media pm WHERE pm.product_id=p.id ORDER BY pm.sort LIMIT 1) cover_id
        FROM products p LEFT JOIN book_details b ON b.product_id=p.id LEFT JOIN variants v ON v.product_id=p.id AND v.active=1 LEFT JOIN variant_prices vp ON vp.variant_id=v.id AND vp.currency=?";
    if (!empty($o['type'])) { $w[] = 'p.type=?'; $p[] = $o['type']; }
    if (!empty($o['featured'])) $w[] = 'p.featured=1';
    if (!empty($o['collection'])) { $w[] = 'EXISTS (SELECT 1 FROM product_collections pc WHERE pc.product_id=p.id AND pc.collection_id=?)'; $p[] = $o['collection']; }
    if (!empty($o['category'])) { $w[] = 'EXISTS (SELECT 1 FROM product_categories pc WHERE pc.product_id=p.id AND pc.category_id=?)'; $p[] = $o['category']; }
    if (isset($o['age']) && $o['age'] !== '') { $w[] = 'COALESCE(b.age_min,0)<=? AND COALESCE(b.age_max,99)>=? AND (b.age_min IS NOT NULL OR b.age_max IS NOT NULL)'; $p[] = (int)$o['age']; $p[] = (int)$o['age']; }
    if (!empty($o['format'])) { $w[] = "EXISTS (SELECT 1 FROM variants vf WHERE vf.product_id=p.id AND vf.active=1 AND JSON_UNQUOTE(JSON_EXTRACT(vf.options, '$[0]'))=?)"; $p[] = $o['format']; }
    if (!empty($o['ids'])) { $w[] = 'p.id IN (' . marks($o['ids']) . ')'; $p = [...$p, ...$o['ids']]; }
    if (!empty($o['not'])) { $w[] = 'p.id<>?'; $p[] = $o['not']; }
    if (!empty($o['q'])) foreach (search_words($o['q']) as $word) {
        $w[] = '(p.title LIKE ? OR p.subtitle LIKE ? OR p.summary LIKE ? OR b.author LIKE ? OR EXISTS (SELECT 1 FROM variants vs WHERE vs.product_id=p.id AND (vs.sku=? OR vs.isbn=?)))';
        array_push($p, "%$word%", "%$word%", "%$word%", "%$word%", $word, str_replace('-', '', $word));
    }
    $sql .= ' WHERE ' . implode(' AND ', $w) . ' GROUP BY p.id';
    $h = [];
    if (!empty($o['in_stock']) || !setting('store.show_sold_out')) $h[] = 'available=1';
    if ($h) $sql .= ' HAVING ' . implode(' AND ', $h);
    $sort = $o['sort'] ?? 'newest'; $tail = '';
    if ($sort === 'bestseller') {   // units on paid, non-test orders, less refunded units, inside the configured window
        $since = now(-86400 * (int)setting('store.bestseller_days'));
        $sql = "SELECT x.*, COALESCE(s.units,0) units FROM ($sql) x LEFT JOIN (SELECT l.product_id, SUM(l.qty-l.refunded_qty) units FROM order_lines l JOIN orders o ON o.id=l.order_id WHERE o.payment_status IN ('paid','partially_refunded') AND o.is_test=0 AND o.paid_at>=? GROUP BY l.product_id) s ON s.product_id=x.id";
        $p[] = $since;
        if (!empty($o['sold_only'])) $sql .= ' WHERE COALESCE(s.units,0)>0';
        $tail = ' ORDER BY units DESC, id DESC';
    } else $tail = ' ORDER BY ' . (['newest' => 'published_on DESC, id DESC', 'title' => 'title, id', 'price' => 'price IS NULL, price, id'][$sort] ?? 'published_on DESC, id DESC');
    if (isset($o['page'])) return paginate($sql . $tail, $p, $o['page'], $o['per'] ?? 24);
    $r = rows($sql . $tail . ' LIMIT ' . (int)($o['limit'] ?? 24), $p);
    if (!empty($o['ids']) && empty($o['sort'])) { $pos = array_flip($o['ids']); usort($r, fn($a, $b) => $pos[$a['id']] <=> $pos[$b['id']]); }
    return $r;
}
function search_words(string $q): array { return array_slice(array_filter(preg_split('~[\s,]+~u', str_replace(['%', '_', '\\'], ' ', $q))), 0, 6); }

function product_full(string $slug, bool $draft = false): ?array {
    $p = row('SELECT p.*, b.* FROM products p LEFT JOIN book_details b ON b.product_id=p.id WHERE p.slug=?' . ($draft ? '' : " AND p.status='published'"), [$slug]);
    if (!$p) return null;
    $p['id'] = (int)$p['id']; $p['option_names'] = unj($p['option_names']);
    $p['media'] = col('SELECT media_id FROM product_media WHERE product_id=? ORDER BY sort', [$p['id']]);
    $p['variants'] = rows('SELECT v.*, vp.amount, vp.compare_at FROM variants v LEFT JOIN variant_prices vp ON vp.variant_id=v.id AND vp.currency=? WHERE v.product_id=? AND v.active=1 ORDER BY v.sort, v.id', [currency(), $p['id']]);
    foreach ($p['variants'] as &$v) { $v['options'] = unj($v['options']); $v['free'] = variant_free($v); }
    unset($v);
    $p['categories'] = rows('SELECT c.* FROM categories c JOIN product_categories pc ON pc.category_id=c.id WHERE pc.product_id=? ORDER BY c.sort', [$p['id']]);
    $p['collections'] = rows("SELECT c.* FROM collections c JOIN product_collections pc ON pc.collection_id=c.id WHERE pc.product_id=? AND c.status='published' ORDER BY c.sort", [$p['id']]);
    $p['rating'] = row("SELECT COUNT(*) n, ROUND(AVG(rating),1) avg FROM reviews WHERE product_id=? AND status='published'", [$p['id']]);
    return $p;
}
/** Units that can still be bought; null means unlimited. */
function variant_free(array $v): ?int { return $v['fulfilment'] !== 'physical' || !$v['track_stock'] ? null : max(0, (int)$v['stock'] - (int)$v['reserved']); }
function options_text(array $names, array $values): string { $o = []; foreach ($values as $i => $v) $o[] = (isset($names[$i]) ? $names[$i] . ': ' : '') . $v; return implode(', ', $o); }

/** Chosen links first, then shared collections, then shared categories. */
function related_products(array $p, int $n = 4): array {
    $ids = col("SELECT product_id FROM product_links WHERE entity='product' AND entity_id=? ORDER BY sort", [$p['id']]);
    if (count($ids) < $n) $ids = array_merge($ids, col("SELECT DISTINCT y.product_id FROM product_collections x JOIN product_collections y ON y.collection_id=x.collection_id WHERE x.product_id=? AND y.product_id<>? LIMIT 12", [$p['id'], $p['id']]));
    if (count($ids) < $n) $ids = array_merge($ids, col("SELECT DISTINCT y.product_id FROM product_categories x JOIN product_categories y ON y.category_id=x.category_id WHERE x.product_id=? AND y.product_id<>? LIMIT 12", [$p['id'], $p['id']]));
    $ids = array_values(array_unique($ids));
    return $ids ? array_slice(products(['ids' => $ids, 'limit' => 24]), 0, $n) : [];
}
function linked_products(string $entity, int $id): array { $ids = col('SELECT product_id FROM product_links WHERE entity=? AND entity_id=? ORDER BY sort', [$entity, $id]); return $ids ? products(['ids' => $ids]) : []; }

function articles(array $o = []): array {
    $w = ["d.status='published'", 'a.published_on<=?']; $p = [now()];
    if (!empty($o['category'])) { $w[] = 'a.category_id=?'; $p[] = $o['category']; }
    if (!empty($o['featured'])) $w[] = 'a.featured=1';
    if (!empty($o['ids'])) { $w[] = 'd.id IN (' . marks($o['ids']) . ')'; $p = [...$p, ...$o['ids']]; }
    if (!empty($o['not'])) { $w[] = 'd.id<>?'; $p[] = $o['not']; }
    if (!empty($o['product'])) { $w[] = "EXISTS (SELECT 1 FROM product_links pl WHERE pl.entity='article' AND pl.entity_id=d.id AND pl.product_id=?)"; $p[] = $o['product']; }
    if (!empty($o['q'])) foreach (search_words($o['q']) as $x) { $w[] = '(a.search_text LIKE ? OR a.author LIKE ?)'; array_push($p, "%$x%", "%$x%"); }
    $sql = 'SELECT d.id, d.slug, d.title, a.excerpt, a.cover_id, a.author, a.published_on, a.category_id, c.name category FROM documents d JOIN articles a ON a.document_id=d.id LEFT JOIN categories c ON c.id=a.category_id WHERE ' . implode(' AND ', $w) . ' ORDER BY a.published_on DESC, d.id DESC';
    return isset($o['page']) ? paginate($sql, $p, $o['page'], $o['per'] ?? 12) : rows($sql . ' LIMIT ' . (int)($o['limit'] ?? 12), $p);
}
function videos(array $o = []): array {
    $w = ["v.status='published'", "v.remote_state<>'unavailable'"]; $p = []; $j = ''; $order = 'v.published_on DESC, v.id DESC';
    if (!empty($o['playlist'])) { $j = 'JOIN playlist_videos pv ON pv.video_id=v.id AND pv.playlist_id=?'; $p[] = $o['playlist']; $order = 'pv.sort, v.id'; }
    if (!empty($o['category'])) { $w[] = 'v.category_id=?'; $p[] = $o['category']; }
    if (!empty($o['featured'])) $w[] = 'v.featured=1';
    if (!empty($o['ids'])) { $w[] = 'v.id IN (' . marks($o['ids']) . ')'; $p = [...$p, ...$o['ids']]; }
    if (!empty($o['product'])) { $w[] = "EXISTS (SELECT 1 FROM product_links pl WHERE pl.entity='video' AND pl.entity_id=v.id AND pl.product_id=?)"; $p[] = $o['product']; }
    if (!empty($o['q'])) foreach (search_words($o['q']) as $x) { $w[] = '(v.title LIKE ? OR v.description LIKE ?)'; array_push($p, "%$x%", "%$x%"); }
    $sql = "SELECT v.* FROM videos v $j WHERE " . implode(' AND ', $w) . " ORDER BY $order";
    return isset($o['page']) ? paginate($sql, $p, $o['page'], $o['per'] ?? 12) : rows($sql . ' LIMIT ' . (int)($o['limit'] ?? 12), $p);
}

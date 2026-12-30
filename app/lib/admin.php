<?php
/** Admin page frame and helpers. */
function admin_nav(): array {
    return ['Content' => [['Pages', 'documents', ['kind' => 'page'], 'content'], ['Articles', 'documents', ['kind' => 'article'], 'content'], ['Videos', 'list', ['r' => 'videos'], 'videos'], ['Pictures', 'media', [], 'media'], ['Reusable blocks', 'documents', ['kind' => 'block'], 'content'], ['Testimonials', 'list', ['r' => 'testimonials'], 'content']],
        'Shop' => [['Orders', 'orders', [], 'orders'], ['Products', 'list', ['r' => 'products'], 'catalog'], ['Collections', 'list', ['r' => 'collections'], 'catalog'], ['Discount codes', 'list', ['r' => 'coupons'], 'coupons'], ['Reviews', 'list', ['r' => 'reviews'], 'reviews'], ['Returns', 'list', ['r' => 'returns'], 'orders'], ['Customers', 'list', ['r' => 'customers'], 'orders'], ['Sales report', 'reports', [], 'reports']],
        'Site' => [['Brand and appearance', 'document', ['kind' => 'theme', 'slug' => 'theme'], 'content'], ['Menus and shared areas', 'documents', ['kind' => 'menu'], 'content'], ['Wording', 'settings', ['w' => 0], 'wording'], ['Categories', 'list', ['r' => 'categories'], 'content|catalog'], ['Redirects', 'list', ['r' => 'redirects'], 'content'], ['Messages', 'list', ['r' => 'messages'], 'messages'], ['Subscribers', 'list', ['r' => 'subscribers'], 'subscribers']],
        'Setup' => [['Settings', 'settings', ['g' => 'site'], 'settings'], ['Delivery', 'list', ['r' => 'zones'], 'settings'], ['Tax rates', 'list', ['r' => 'taxes'], 'settings'], ['Email wording', 'list', ['r' => 'emails'], 'settings'], ['Integrations', 'integrations', [], 'settings'], ['Team', 'list', ['r' => 'team'], 'team'], ['Server check', 'server', [], 'settings'], ['Backups', 'backup', [], 'backup'], ['Activity', 'audit', [], 'team']]];
}
function can_any(string $p): bool { foreach (explode('|', $p) as $x) if (can($x)) return true; return false; }
function admin_page(string $title, string $html, array $o = []): void {
    header('Content-Type: text/html; charset=utf-8'); $u = admin(); $here = basename($_SERVER['SCRIPT_NAME'], '.php') . ($_GET['r'] ?? $_GET['kind'] ?? '');
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title><?= e($title) ?> | Admin</title><link rel="icon" href="<?= asset('img/favicon.svg') ?>" type="image/svg+xml"><link rel="stylesheet" href="<?= asset('css/admin.css') ?>"></head>
<body class="<?= e($o['class'] ?? '') ?>" data-csrf="<?= csrf_token() ?>" data-base="<?= e(base_path()) ?>/admin/"><a class="skip" href="#main">Skip to content</a>
<?php if ($u): ?><header class="bar"><button type="button" class="navb" aria-expanded="false" aria-controls="side">Menu</button><a class="brand" href="<?= admin_url('index') ?>"><?= e(theme()['site_name']) ?></a><a href="<?= url('home') ?>" target="_blank">View site</a><form method="post" action="<?= admin_url('logout') ?>"><?= csrf_field() ?><span><?= e($u['name']) ?></span><button class="link">Sign out</button></form></header>
<nav id="side" class="side" aria-label="Admin"><?php foreach (admin_nav() as $g => $items): $items = array_filter($items, fn($i) => can_any($i[3])); if (!$items) continue; ?><h2><?= $g ?></h2><ul><?php foreach ($items as [$l, $f, $q, $_]): $h = $f . ($q['r'] ?? $q['kind'] ?? ''); ?><li><a href="<?= e(admin_url($f, $q)) ?>"<?= $here === $h ? ' aria-current="page"' : '' ?>><?= $l ?></a></li><?php endforeach ?></ul><?php endforeach ?></nav><?php endif ?>
<main id="main" class="main"><?php if (empty($o['nohead'])): ?><div class="head"><h1><?= e($title) ?></h1><div class="acts"><?= $o['actions'] ?? '' ?></div></div><?php endif ?>
<?php foreach (flash() as [$k, $m]): ?><p class="flash <?= $k === 'error' ? 'bad' : 'good' ?>" role="<?= $k === 'error' ? 'alert' : 'status' ?>"><?= e($m) ?></p><?php endforeach ?>
<?= $html ?></main>
<?php if (!empty($o['form'])): ?><script type="application/json" id="form-data"><?= json_encode($o['form'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script><?php endif ?>
<script src="<?= asset('js/admin.js') ?>" defer></script></body></html><?php
}
function btn_post(string $label, array $fields, string $class = 'btn', string $confirm = '', string $action = ''): string {
    $h = '<form method="post" class="ib"' . ($action ? ' action="' . e($action) . '"' : '') . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field();
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button class="' . $class . '">' . e($label) . '</button></form>';
}
function badge(string $s): string { static $c = ['published' => 'ok', 'paid' => 'ok', 'active' => 'ok', 'completed' => 'ok', 'done' => 'ok', 'sent' => 'ok', 'delivered' => 'ok', 'succeeded' => 'ok', 'draft' => 'mute', 'pending' => 'warn', 'processing' => 'warn', 'requested' => 'warn', 'failed' => 'bad', 'mismatch' => 'bad', 'duplicate' => 'bad', 'to_do' => 'warn', 'review' => 'bad', 'different' => 'warn', 'waiting' => 'warn', 'check' => 'warn', 'queued' => 'warn', 'shipped' => 'ok', 'sold' => 'ok']; return '<span class="badge ' . ($c[$s] ?? 'mute') . '">' . e(ucfirst(str_replace('_', ' ', $s))) . '</span>'; }
function admin_pager(array $p): string { return str_replace(['class="pager"'], ['class="pager"'], pager($p)); }
/** Names and pictures the browser form needs for pickers. Only sources used by the given fields are loaded. */
function form_lookups(array $schemas): array {
    $need = []; $links = false;
    $walk = function (array $fs) use (&$walk, &$need, &$links) { foreach ($fs as $f) { if (in_array($f['type'], ['ref', 'refs'], true)) $need[$f['to']] = 1; if (in_array($f['type'], ['link', 'rich'], true)) $links = true; if ($f['type'] === 'rows') $walk($f['fields']); } };
    foreach ($schemas as $s) $walk($s);
    $refs = []; foreach ($need as $k => $_) { $refs[$k] = []; foreach (ref_titles($k) as $id => $t) $refs[$k][] = [(int)$id, $t]; }
    $L = [];
    if ($links) { $L['Site screens'] = []; foreach (ROUTES as $r => $n) $L['Site screens'][] = ["route:$r", $n]; foreach (['page' => 'Pages', 'collection' => 'Collections', 'product' => 'Products', 'article' => 'Articles', 'video' => 'Videos'] as $k => $n) { $L[$n] = []; foreach (ref_titles($k) as $id => $t) $L[$n][] = ["$k:$id", $t]; } }
    return ['refs' => $refs, 'links' => $L, 'icons' => array_combine(ICONS, array_map('icon', ICONS))];
}
/** CSV cell that a spreadsheet will not run as a formula. */
function csv_safe($v): string { $s = (string)$v; return $s !== '' && (str_contains("=+-@\t\r", $s[0]) && !is_numeric($s)) ? "'" . $s : $s; }
function csv_out(string $name, array $head, iterable $rows): never {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $name . '-' . gmdate('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $head, ',', '"', ''); foreach ($rows as $r) fputcsv($o, array_map('csv_safe', array_values($r)), ',', '"', ''); exit;
}
class FieldErrors extends RuntimeException { public function __construct(public array $errors) { parent::__construct('Check the highlighted fields.' . (PHP_SAPI === 'cli' ? json_encode($errors) : '')); } }
function resources(): array { static $r; return $r ??= require APP . '/resources.php'; }
function product_form_load(int $id): ?array {
    $p = row('SELECT p.*, b.author, b.illustrator, b.audience, b.age_min, b.age_max, b.page_count, b.language, b.publisher FROM products p LEFT JOIN book_details b ON b.product_id=p.id WHERE p.id=?', [$id]); if (!$p) return null;
    foreach (['author', 'illustrator', 'audience', 'language', 'publisher'] as $k) $p[$k] ??= '';
    $p['option_names'] = unj($p['option_names']); $p['media'] = col('SELECT media_id FROM product_media WHERE product_id=? ORDER BY sort', [$id]); $p['categories'] = col('SELECT category_id FROM product_categories WHERE product_id=?', [$id]); $p['collections'] = col('SELECT collection_id FROM product_collections WHERE product_id=?', [$id]); $p['related'] = col("SELECT product_id FROM product_links WHERE entity='product' AND entity_id=? ORDER BY sort", [$id]);
    $p['variants'] = rows('SELECT * FROM variants WHERE product_id=? ORDER BY sort, id', [$id]);
    foreach ($p['variants'] as &$v) { $v['options'] = unj($v['options']); $v['stock_was'] = $v['stock']; foreach (['aed', 'usd', 'gbp'] as $c) $v["p_$c"] = $v["c_$c"] = null; foreach (rows('SELECT * FROM variant_prices WHERE variant_id=?', [$v['id']]) as $x) { $c = strtolower($x['currency']); $v["p_$c"] = $x['amount']; $v["c_$c"] = $x['compare_at']; } }
    return $p;
}
function product_form_save(?int $id, array $d, int $lock = 0): int {
    $err = []; $d['slug'] = $d['slug'] ?: slugify($d['title']); $n = count($d['option_names']); $seen = []; $combo = [];
    if (val('SELECT id FROM products WHERE slug=? AND id<>?', [$d['slug'], $id ?? 0])) $err['slug'] = 'Another product uses this address.';
    if ($d['type'] === 'book' && $d['age_min'] !== null && $d['age_max'] !== null && $d['age_min'] > $d['age_max']) $err['age_max'] = 'This is lower than the youngest reader.';
    foreach ($d['variants'] as $i => $v) {
        if (isset($seen[strtoupper($v['sku'])]) || val('SELECT id FROM variants WHERE sku=? AND id<>?', [$v['sku'], $v['id']])) $err["variants.$i.sku"] = 'This SKU is already used.'; $seen[strtoupper($v['sku'])] = 1;
        if (count($v['options']) !== $n) $err["variants.$i.options"] = $n ? "Enter $n value" . ($n > 1 ? 's' : '') . ', one for each option.' : 'Add the option name above first, or clear this.';
        $key = j($v['options']); if (isset($combo[$key]) && $n) $err["variants.$i.options"] = 'Another version has the same options.'; $combo[$key] = 1; if (!$n && count($d['variants']) > 1) $err['option_names'] = 'Name the option that tells these versions apart.';
        foreach (['aed', 'usd', 'gbp'] as $c) if ($v["c_$c"] !== null && ($v["p_$c"] === null || $v["c_$c"] <= $v["p_$c"])) $err["variants.$i.c_$c"] = 'Must be higher than the price.';
        if ($d['status'] === 'published' && $v['active'] && $v['p_aed'] === null && $v['p_usd'] === null && $v['p_gbp'] === null) $err["variants.$i.p_aed"] = 'Add at least one price before putting this on sale.';
        if ($d['status'] === 'published' && $v['active'] && $v['fulfilment'] === 'digital' && !($v['id'] && val('SELECT id FROM digital_files WHERE variant_id=? AND current=1', [$v['id']]))) $err["variants.$i.fulfilment"] = 'Save as a draft and upload the file before putting this on sale.';
    }
    if ($err) throw new FieldErrors($err);
    $p = array_intersect_key($d, array_flip(['type', 'title', 'subtitle', 'slug', 'status', 'summary', 'description', 'published_on', 'tax_class', 'seo_title', 'seo_description'])); $p['featured'] = (int)$d['featured']; $p['option_names'] = j($d['option_names']); $p['updated_at'] = now(); if ($p['status'] === 'published') $p['published_on'] ??= gmdate('Y-m-d');
    if ($id) {
        $old = row('SELECT * FROM products WHERE id=? FOR UPDATE', [$id]); if ((int)$old['lock_version'] !== $lock) throw new UserError('Someone else saved this product after you opened it. Copy anything you need, reload, and make your change again.');
        if ($old['slug'] !== $p['slug'] && $old['status'] === 'published') q('INSERT INTO redirects (from_path,to_url,created_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE to_url=VALUES(to_url)', ['product/' . $old['slug'], "product:$id", now()]);
        update('products', $p + ['lock_version' => $lock + 1], 'id=?', [$id]); if ($old['status'] !== $p['status']) audit($p['status'], 'product', $id, $p['title']);
    } else { $id = insert('products', $p + ['created_at' => now()]); audit('create', 'product', $id, $p['title']); }
    if ($d['type'] === 'book') q('REPLACE INTO book_details (product_id,author,illustrator,audience,age_min,age_max,page_count,language,publisher) VALUES (?,?,?,?,?,?,?,?,?)', [$id, $d['author'], $d['illustrator'], $d['audience'], $d['age_min'], $d['age_max'], $d['page_count'], $d['language'], $d['publisher']]);
    $keep = []; $media = $d['media'];
    foreach ($d['variants'] as $i => $v) {
        $row = ['product_id' => $id, 'sku' => $v['sku'], 'options' => j($v['options']), 'isbn' => str_replace('-', '', $v['isbn']), 'fulfilment' => $v['fulfilment'], 'weight_g' => $v['weight_g'], 'track_stock' => (int)$v['track_stock'], 'low_stock' => $v['low_stock'], 'media_id' => $v['media_id'], 'active' => (int)$v['active'], 'sort' => $i];
        if ($v['id'] && val('SELECT id FROM variants WHERE id=? AND product_id=?', [$v['id'], $id])) {
            $vid = $v['id']; update('variants', $row, 'id=?', [$vid]); $delta = $v['stock'] - $v['stock_was'];   // a change, not a replacement, so sales made meanwhile still count
            if ($delta) { q('UPDATE variants SET stock=stock+? WHERE id=?', [$delta, $vid]); stock_move($vid, $delta, 'edit'); audit('stock', 'variant', $vid, "{$v['sku']} " . sprintf('%+d', $delta)); }
        } else { $vid = insert('variants', $row + ['stock' => $v['stock']]); if ($v['stock']) stock_move($vid, $v['stock'], 'first count'); }
        $before = pairs('SELECT currency, amount FROM variant_prices WHERE variant_id=?', [$vid]); q('DELETE FROM variant_prices WHERE variant_id=?', [$vid]); $after = [];
        foreach (['aed', 'usd', 'gbp'] as $c) if ($v["p_$c"] !== null) { insert('variant_prices', ['variant_id' => $vid, 'currency' => strtoupper($c), 'amount' => $v["p_$c"], 'compare_at' => $v["c_$c"]]); $after[strtoupper($c)] = $v["p_$c"]; }
        if ($before && $before != $after) audit('price', 'variant', $vid, $v['sku'] . ' ' . j($before) . ' to ' . j($after));
        $keep[] = $vid; if ($v['media_id']) $media[] = $v['media_id'];
    }
    foreach (col('SELECT id FROM variants WHERE product_id=? AND id NOT IN (' . marks($keep) . ')', [$id, ...$keep]) as $gone) {   // sold versions are switched off, never deleted
        if (val('SELECT 1 FROM order_lines WHERE variant_id=? LIMIT 1', [$gone]) || val('SELECT 1 FROM stock_moves WHERE variant_id=? LIMIT 1', [$gone]) || val('SELECT 1 FROM digital_files WHERE variant_id=? LIMIT 1', [$gone])) update('variants', ['active' => 0, 'sort' => 999], 'id=?', [$gone]); else q('DELETE FROM variants WHERE id=?', [$gone]);
    }
    foreach ([['product_media', 'media_id', $d['media'], true], ['product_categories', 'category_id', $d['categories'], false], ['product_collections', 'collection_id', $d['collections'], false]] as [$t, $c, $list, $sort]) {
        $pos = $t === 'product_collections' ? pairs('SELECT collection_id, sort FROM product_collections WHERE product_id=?', [$id]) : []; q("DELETE FROM $t WHERE product_id=?", [$id]);
        foreach ($list as $i => $x) insert($t, ['product_id' => $id, $c => $x] + ($sort ? ['sort' => $i] : ($t === 'product_collections' ? ['sort' => $pos[$x] ?? 999] : [])));
    }
    q("DELETE FROM product_links WHERE entity='product' AND entity_id=?", [$id]); foreach ($d['related'] as $i => $x) if ($x !== $id) insert('product_links', ['entity' => 'product', 'entity_id' => $id, 'product_id' => $x, 'sort' => $i]);
    media_track('product', $id, $media); return $id;
}

<?php
/** Cart storage and the single pricing routine used by the cart, checkout and order placement. */

function countries(): array { static $c; return $c ??= array_diff_key(require APP . '/countries.php', array_flip(array_map('strtoupper', setting('store.blocked_countries')))); }
function all_countries(): array { static $c; return $c ??= require APP . '/countries.php'; }

function cart(bool $create = false): ?array {
    static $cart = false;
    if ($cart) return $cart;
    $c = customer(); $tok = $_COOKIE['wop_cart'] ?? '';
    $mine = $c ? row('SELECT * FROM carts WHERE customer_id=?', [$c['id']]) : null;
    $guest = preg_match('~^[a-f0-9]{48}$~', $tok) ? row('SELECT * FROM carts WHERE token_hash=? AND (customer_id IS NULL OR customer_id=?)', [hash('sha256', $tok), $c['id'] ?? 0]) : null;
    if ($c && $guest && !$guest['customer_id']) {   // signing in keeps what was added as a guest
        if ($mine) tx(function () use ($mine, $guest) {
            q('INSERT INTO cart_items (cart_id,variant_id,qty,saved,added_at) SELECT ?, g.variant_id, g.qty, g.saved, g.added_at FROM cart_items g WHERE g.cart_id=? ON DUPLICATE KEY UPDATE qty=LEAST(99, GREATEST(cart_items.qty, VALUES(qty))), saved=LEAST(cart_items.saved, VALUES(saved))', [$mine['id'], $guest['id']]);
            q('DELETE FROM carts WHERE id=?', [$guest['id']]);
        });
        else { update('carts', ['customer_id' => $c['id']], 'id=?', [$guest['id']]); $mine = $guest; }
    }
    $cart = $mine ?? $guest;
    if (!$cart && $create) {
        $tok = bin2hex(random_bytes(24));
        $id = insert('carts', ['token_hash' => hash('sha256', $tok), 'customer_id' => $c['id'] ?? null, 'currency' => currency(), 'updated_at' => now()]);
        set_cookie('wop_cart', $tok, 86400 * 60);
        $cart = row('SELECT * FROM carts WHERE id=?', [$id]);
    }
    return $cart ?: null;
}
function set_cookie(string $n, string $v, int $ttl, bool $http = true): void { setcookie($n, $v, ['expires' => $ttl ? time() + $ttl : 1, 'path' => base_path() . '/', 'secure' => is_https(), 'httponly' => $http, 'samesite' => 'Lax']); $_COOKIE[$n] = $v; }
function cart_count(): int { if (empty($_COOKIE['wop_cart']) && !customer()) return 0; $c = cart(); return $c ? (int)val('SELECT COALESCE(SUM(qty),0) FROM cart_items WHERE cart_id=? AND saved=0', [$c['id']]) : 0; }
function cart_add(int $variant, int $qty): array {
    $v = row("SELECT v.*, p.title, p.slug FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=? AND v.active=1 AND p.status='published'", [$variant]);
    if (!$v) throw new UserError(t('cart.gone'));
    $c = cart(true); $free = variant_free($v);
    $have = (int)val('SELECT qty FROM cart_items WHERE cart_id=? AND variant_id=? AND saved=0', [$c['id'], $variant]);
    $new = min(99, $have + max(1, $qty)); if ($v['fulfilment'] === 'digital') $new = 1;
    if ($free !== null && $new > $free) { if ($free <= $have) throw new UserError($free ? t('product.low', ['n' => $free]) : t('product.sold_out')); $new = $free; }
    q('INSERT INTO cart_items (cart_id,variant_id,qty,saved,added_at) VALUES (?,?,?,0,?) ON DUPLICATE KEY UPDATE qty=VALUES(qty), saved=0', [$c['id'], $variant, $new, now()]);
    update('carts', ['updated_at' => now()], 'id=?', [$c['id']]);
    return $v;
}
/** Cart rows checked against today's catalogue. Rows that cannot be bought carry a 'problem'. */
function cart_lines(?array $cart, string $cur, bool $saved = false, bool $lock = false): array {
    if (!$cart) return [];
    $r = rows("SELECT i.qty, i.saved, v.*, vp.amount, vp.compare_at, p.title, p.slug, p.type, p.status pstatus, p.option_names, p.tax_class, (SELECT media_id FROM product_media pm WHERE pm.product_id=p.id ORDER BY pm.sort LIMIT 1) cover_id
        FROM cart_items i JOIN variants v ON v.id=i.variant_id JOIN products p ON p.id=v.product_id LEFT JOIN variant_prices vp ON vp.variant_id=v.id AND vp.currency=? WHERE i.cart_id=? AND i.saved=? ORDER BY i.added_at, v.id", [$cur, $cart['id'], (int)$saved]);
    foreach ($r as &$l) {
        $l['options_text'] = options_text(unj($l['option_names']), unj($l['options'])); $l['free'] = variant_free($l); $l['problem'] = null; $l['notice'] = null;
        if (!$l['active'] || $l['pstatus'] !== 'published') $l['problem'] = t('cart.gone');
        elseif ($l['amount'] === null) $l['problem'] = t('cart.no_price', ['currency' => $cur]);
        elseif ($l['free'] === 0) $l['problem'] = t('product.sold_out');
        elseif (!$saved && $l['free'] !== null && $l['qty'] > $l['free']) { $l['qty'] = $l['free']; q('UPDATE cart_items SET qty=? WHERE cart_id=? AND variant_id=?', [$l['free'], $cart['id'], $l['id']]); $l['notice'] = t('cart.only', ['n' => $l['free']]); }
    }
    return $r;
}

/** Returns [coupon row or null, problem text or null]. $lines need amount, qty and product_id. */
function coupon_check(string $code, array $lines, string $cur, ?int $customer, string $email = '', bool $lock = false): array {
    if ($code === '') return [null, null];
    $c = row('SELECT * FROM coupons WHERE code=? AND active=1' . ($lock ? ' FOR UPDATE' : ''), [strtoupper($code)]);
    if (!$c) return [null, t('coupon.unknown')];
    if (($c['starts_at'] && $c['starts_at'] > now()) || ($c['ends_at'] && $c['ends_at'] <= now())) return [null, t('coupon.expired')];
    if (($c['type'] === 'fixed' || $c['min_subtotal']) && $c['currency'] !== $cur) return [null, t('coupon.currency', ['currency' => $c['currency']])];
    $c['products'] = $c['collection_id'] ? array_flip(col('SELECT product_id FROM product_collections WHERE collection_id=?', [$c['collection_id']])) : null;
    $sum = 0; foreach ($lines as $l) if ($c['products'] === null || isset($c['products'][$l['product_id']])) $sum += $l['amount'] * $l['qty'];
    if ($sum === 0) return [null, t('coupon.items')];
    if ($sum < $c['min_subtotal']) return [null, t('coupon.minimum', ['amount' => money((int)$c['min_subtotal'], $cur)])];
    $live = "coupon_id=? AND status NOT IN ('cancelled','expired')";
    if ($c['usage_limit'] !== null && (int)val("SELECT COUNT(*) FROM orders WHERE $live", [$c['id']]) >= $c['usage_limit']) return [null, t('coupon.used')];
    if ($c['per_customer'] !== null && ($customer || $email) && (int)val("SELECT COUNT(*) FROM orders WHERE $live AND (customer_id=? OR email=?)", [$c['id'], $customer ?? 0, $email]) >= $c['per_customer']) return [null, t('coupon.used')];
    return [$c, null];
}
/** Splits an amount across weights so the parts always add up exactly. */
function allocate(int $amount, array $weights): array {
    $sum = array_sum($weights); $out = array_map(fn($_) => 0, $weights);
    if ($sum <= 0 || $amount <= 0) return $out;
    $rest = []; $left = $amount;
    foreach ($weights as $k => $w) { $x = intdiv($amount * $w, $sum); $out[$k] = $x; $left -= $x; $rest[$k] = $amount * $w % $sum; }
    arsort($rest);
    foreach ($rest as $k => $_) { if ($left-- <= 0) break; $out[$k]++; }
    return $out;
}
function tax_part(int $net, int $bp, bool $incl): int { return $incl ? (int)round($net * $bp / (10000 + $bp)) : (int)round($net * $bp / 10000); }

/**
 * The only place totals are calculated. Everything is integer minor units.
 * Discount is spread over eligible lines; tax is worked out per line after discount.
 */
function price_order(array $lines, string $cur, ?array $coupon, string $country, ?array $rate, int $points = 0): array {
    $incl = setting('store.tax_mode') === 'inclusive';
    $taxes = []; foreach (rows('SELECT * FROM tax_rates WHERE country=?', [$country]) as $r) $taxes[$r['tax_class']] = $r;
    $sub = 0; $elig = [];
    foreach ($lines as $i => $l) { $g = $l['amount'] * $l['qty']; $sub += $g; $elig[$i] = $coupon && ($coupon['products'] === null || isset($coupon['products'][$l['product_id']])) ? $g : 0; }
    $disc = 0;
    if ($coupon) $disc = $coupon['type'] === 'percent' ? (int)round(array_sum($elig) * $coupon['percent_bp'] / 10000) : min((int)$coupon['amount'], array_sum($elig));
    $parts = allocate($disc, $elig);
    [$ptsUsed, $ptsOff] = loyalty_offer($points, $sub - $disc, $cur);   // $points is the balance the shopper chose to use
    if ($ptsOff) { $w = []; foreach ($lines as $i => $l) $w[$i] = $l['amount'] * $l['qty'] - ($parts[$i] ?? 0); foreach (allocate($ptsOff, $w) as $i => $x) $parts[$i] = ($parts[$i] ?? 0) + $x; }
    $tax = 0; $total = 0; $name = '';
    foreach ($lines as $i => &$l) {
        $l['line_discount'] = $parts[$i] ?? 0; $net = $l['amount'] * $l['qty'] - $l['line_discount']; $r = $taxes[$l['tax_class']] ?? null;
        $l['tax_bp'] = (int)($r['rate_bp'] ?? 0); $l['tax_name'] = $r['name'] ?? ''; $l['line_tax'] = tax_part($net, $l['tax_bp'], $incl); $l['line_total'] = $net + ($incl ? 0 : $l['line_tax']);
        $tax += $l['line_tax']; $total += $l['line_total']; if ($l['tax_bp']) $name = $l['tax_name'];
    }
    unset($l);
    $ship = $rate ? ($rate['free_over'] !== null && $sub - $disc - $ptsOff >= $rate['free_over'] ? 0 : (int)$rate['amount']) : 0;
    $std = $taxes['standard'] ?? null; $shipTax = $std && $std['on_shipping'] ? tax_part($ship, (int)$std['rate_bp'], $incl) : 0;
    return ['lines' => $lines, 'subtotal' => $sub, 'discount' => $disc, 'points_used' => $ptsUsed, 'points_discount' => $ptsOff, 'shipping' => $ship, 'shipping_tax' => $shipTax, 'tax' => $tax + $shipTax, 'tax_name' => $name ?: ($std['name'] ?? 'tax'), 'inclusive' => $incl, 'total' => $total + $ship + ($incl ? 0 : $shipTax), 'currency' => $cur];
}
function needs_shipping(array $lines): bool { foreach ($lines as $l) if ($l['fulfilment'] !== 'digital') return true; return false; }
function shipping_options(string $country, string $cur, array $lines): array {
    if (!isset(countries()[$country])) return [];
    $g = 0; foreach ($lines as $l) if ($l['fulfilment'] !== 'digital') $g += $l['weight_g'] * $l['qty'];
    $zones = rows('SELECT * FROM shipping_zones ORDER BY sort, id'); $zone = null;
    foreach ($zones as $z) if (in_array($country, unj($z['countries']), true)) { $zone = $z; break; }
    if (!$zone) foreach ($zones as $z) if (in_array('*', unj($z['countries']), true)) { $zone = $z; break; }
    return $zone ? rows('SELECT * FROM shipping_rates WHERE zone_id=? AND currency=? AND active=1 AND (max_weight_g IS NULL OR max_weight_g>=?) ORDER BY sort, amount', [$zone['id'], $cur, $g]) : [];
}

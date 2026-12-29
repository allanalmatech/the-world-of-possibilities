<?php
require __DIR__ . '/app/bootstrap.php';
if (is_post()) {
    csrf_check(); $cart = cart(true); $v = input_int('variant'); $here = [$cart['id'], $v];
    try {
        switch (input('do')) {
            case 'update':
                foreach ((array)($_POST['qty'] ?? []) as $id => $n) { $n = (int)$n; if ($n < 1) q('DELETE FROM cart_items WHERE cart_id=? AND variant_id=?', [$cart['id'], (int)$id]); else q("UPDATE cart_items i JOIN variants x ON x.id=i.variant_id SET i.qty=IF(x.fulfilment='digital',1,?) WHERE i.cart_id=? AND i.variant_id=?", [min(99, $n), $cart['id'], (int)$id]); } break;
            case 'remove': q('DELETE FROM cart_items WHERE cart_id=? AND variant_id=?', $here); break;
            case 'save': q('UPDATE cart_items SET saved=1 WHERE cart_id=? AND variant_id=?', $here); break;
            case 'move': q('UPDATE cart_items SET saved=0 WHERE cart_id=? AND variant_id=?', $here); break;
            case 'coupon':
                if (!rate_ok('coupon' . client_ip(), 20, 600)) throw new UserError(t('error.too_many'));
                $code = strtoupper(input('code', '', 40)); [$c, $bad] = coupon_check($code, array_filter(cart_lines($cart, currency()), fn($l) => !$l['problem']), currency(), customer()['id'] ?? null, customer()['email'] ?? '');
                if ($bad) throw new UserError($bad); update('carts', ['coupon_code' => $code], 'id=?', [$cart['id']]); flash($code ? t('cart.coupon_ok', ['code' => $code]) : t('cart.coupon_gone')); break;
            case 'coupon_off': update('carts', ['coupon_code' => ''], 'id=?', [$cart['id']]); flash(t('cart.coupon_gone')); break;
        }
        update('carts', ['updated_at' => now()], 'id=?', [$cart['id']]);
    } catch (UserError $x) { flash($x->getMessage(), 'error'); }
    redirect(url('cart'));
}
$cart = cart(); $cur = currency(); $lines = cart_lines($cart, $cur); $ok = array_values(array_filter($lines, fn($l) => !$l['problem']));
$coupon = null; $bad = null; if ($cart && $cart['coupon_code'] !== '' && $ok) [$coupon, $bad] = coupon_check($cart['coupon_code'], $ok, $cur, customer()['id'] ?? null, customer()['email'] ?? '');
render_page('cart', ['title' => t('cart.title'), 'noindex' => true, 'lines' => $lines, 'saved' => cart_lines($cart, $cur, true), 'cur' => $cur, 'coupon' => $coupon, 'coupon_bad' => $bad, 'cart' => $cart, 't' => price_order($ok, $cur, $coupon, '', null), 'ready' => $ok && count($ok) === count($lines)]);

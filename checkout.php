<?php
/** One checkout for books, merchandise and downloads. Totals are always recalculated here before payment. */
require __DIR__ . '/app/bootstrap.php';
shop_session(true); header('Cache-Control: no-store');
$cart = cart(); $cur = currency(); $me = customer();
if (!$me && !setting('store.guest_checkout')) redirect(url('account/login', ['to' => url('checkout')]));
$lines = cart_lines($cart, $cur);
if (!$lines || array_filter($lines, fn($l) => $l['problem'] || $l['notice'])) redirect(url('cart'));
$ship = needs_shipping($lines); $methods = payment_methods($cur); $err = [];
$addr = $me ? row('SELECT * FROM addresses WHERE customer_id=? ORDER BY id DESC LIMIT 1', [$me['id']]) : null;
$d = ['email' => $me['email'] ?? '', 'name' => $addr['name'] ?? $me['name'] ?? '', 'phone' => $addr['phone'] ?? $me['phone'] ?? ''] + array_intersect_key($addr ?? [], array_flip(['line1', 'line2', 'city', 'region', 'postcode', 'country'])) + ['line1' => '', 'line2' => '', 'city' => '', 'region' => '', 'postcode' => '', 'country' => isset(countries()['AE']) ? 'AE' : (string)array_key_first(countries()), 'note' => ''];
if (is_post()) foreach ($d as $k => $_) $d[$k] = input($k, '', $k === 'note' ? 500 : 190);
if ($me) $d['email'] = $me['email'];
if (!isset(($ship ? countries() : all_countries())[$d['country']])) $d['country'] = (string)array_key_first(countries());
$opts = $ship ? shipping_options($d['country'], $cur, $lines) : [];
$rate = $opts[0] ?? null; foreach ($opts as $o) if ((int)$o['id'] === input_int('rate')) $rate = $o;
[$coupon, $bad] = coupon_check($cart['coupon_code'], $lines, $cur, $me['id'] ?? null, $d['email']);
$bal = $me && loyalty_on() ? loyalty_balance((int)$me['id']) : [0, 0]; $usePts = is_post() && input('use_points') === '1'; $pts = $usePts ? $bal[0] : 0;
$t = price_order($lines, $cur, $coupon, $d['country'], $rate, $pts);
$prov = in_array(input('provider'), $methods, true) ? input('provider') : ($methods[0] ?? '');
$part = fn() => view('checkout_live', ['t' => $t, 'cur' => $cur, 'opts' => $opts, 'rate' => $rate, 'ship' => $ship, 'coupon' => $coupon, 'bad' => $bad, 'prov' => $prov, 'me' => $me]);
if (is_post()) {
    csrf_check(); reminder_choice($cart, input('remind') === '1', $d['email'], $d['name'], (bool)$me);
    if (input('do') === 'quote') { if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['html' => $part()]); }
    else {
        foreach (['email', 'name', ...($ship ? ['line1', 'city', 'phone'] : [])] as $k) if ($d[$k] === '') $err[$k] = t('error.required');
        if ($d['email'] !== '' && !valid_email($d['email'])) $err['email'] = t('error.email');
        if (input('terms') !== '1') $err['terms'] = t('error.terms');
        if (!$prov) $err['provider'] = t('checkout.no_payment');
        if (!rate_ok('checkout' . client_ip(), 30, 900)) $err['form'] = t('error.too_many');
        if (!$err) {
            try {
                $a = array_intersect_key($d, array_flip(['name', 'phone', 'line1', 'line2', 'city', 'region', 'postcode', 'country']));
                $sig = j([input('nonce'), $cart['id'], array_map(fn($l) => [$l['id'], $l['qty'], $l['amount']], $lines), $d, $rate['id'] ?? 0, $prov, $cart['coupon_code'], $cur, $t['total']]);
                $o = place_order($cart, ['key' => hash_hmac('sha256', $sig, app_key()), 'currency' => $cur, 'provider' => $prov, 'customer_id' => $me['id'] ?? null, 'email' => $d['email'], 'name' => $d['name'], 'phone' => $d['phone'], 'country' => $d['country'], 'address' => $a, 'rate_id' => (int)($rate['id'] ?? 0), 'note' => $d['note'], 'expect_total' => input_int('expect'), 'use_points' => $usePts]);
                $last = $_SESSION['last_order'] ?? 0; $_SESSION['last_order'] = (int)$o['id'];
                if ($last && $last !== (int)$o['id'] && ($old = row("SELECT * FROM orders WHERE id=? AND status='pending' AND provider<>'manual'", [$last]))) {   // an abandoned attempt gives its stock back
                    $op = row("SELECT * FROM payments WHERE order_id=? AND status='started' AND session_ref<>'' ORDER BY id DESC LIMIT 1", [$last]);
                    try { if ($op) gateway($op['provider'])->cancel($op); close_order($last, 'cancelled'); } catch (Throwable $x) { app_log('cancel previous: ' . $x->getMessage(), 'payments'); }
                }
                if ($me && $ship && !val('SELECT id FROM addresses WHERE customer_id=? AND line1=? AND city=? AND country=?', [$me['id'], $d['line1'], $d['city'], $d['country']])) insert('addresses', ['customer_id' => $me['id'], 'created_at' => now()] + $a);
                redirect(start_payment($o));
            } catch (UserError $x) { $err['form'] = $x->getMessage(); $t = price_order($lines, $cur, $coupon, $d['country'], $rate, $pts); }
        }
    }
}
render_page('checkout', ['title' => t('checkout.title'), 'noindex' => true, 'd' => $d, 'err' => $err, 'lines' => $lines, 'cur' => $cur, 'ship' => $ship, 'methods' => $methods, 'prov' => $prov, 'live' => $part(), 'me' => $me, 'canUse' => loyalty_offer($bal[0], $t['subtotal'] - $t['discount'], $cur), 'bal' => $bal, 'remind' => is_post() ? input('remind') === '1' : (bool)val("SELECT 1 FROM cart_reminders WHERE cart_id=? AND status='waiting'", [$cart['id']]), 'nonce' => bin2hex(random_bytes(8))]);

<?php
define('IN_SUBFOLDER', 1); require dirname(__DIR__) . '/app/bootstrap.php';
$c = require_customer(); $id = (int)$c['id']; $err = [];
if (is_post()) {
    csrf_check(); $self = url('account/index');
    switch (input('do')) {
        case 'profile':
            $n = input('name', '', 120); if ($n === '') { $err['name'] = t('error.required'); break; } update('customers', ['name' => $n, 'phone' => input('phone', '', 40)], 'id=?', [$id]); flash(t('account.saved')); redirect($self);
        case 'password':
            if (!rate_ok("pw$id", 8, 900)) { $err['current'] = t('error.too_many'); break; }
            if (!password_verify((string)($_POST['current'] ?? ''), $c['password_hash'])) { $err['current'] = t('account.wrong'); break; } if ($p = password_problem((string)($_POST['password'] ?? ''))) { $err['password'] = $p; break; }
            q('UPDATE customers SET password_hash=?, session_epoch=session_epoch+1 WHERE id=?', [password_hash((string)$_POST['password'], PASSWORD_DEFAULT), $id]); sign_in_session('customer_id', row('SELECT * FROM customers WHERE id=?', [$id])); flash(t('account.saved')); redirect($self);
        case 'address_add':
            $a = []; foreach (['name' => 120, 'phone' => 40, 'line1' => 190, 'line2' => 190, 'city' => 120, 'region' => 120, 'postcode' => 30, 'country' => 2] as $k => $m) $a[$k] = input($k, '', $m);
            foreach (['name', 'line1', 'city'] as $k) if ($a[$k] === '') $err["a_$k"] = t('error.required'); if (!isset(all_countries()[$a['country']])) $err['a_country'] = t('error.required'); if ($err) break; insert('addresses', $a + ['customer_id' => $id, 'created_at' => now()]); redirect($self . '#addresses');
        case 'address_remove': q('DELETE FROM addresses WHERE id=? AND customer_id=?', [input_int('id'), $id]); redirect($self . '#addresses');
        case 'export':
            $o = rows('SELECT id, number, status, payment_status, currency, total, refunded, address, created_at FROM orders WHERE customer_id=?', [$id]); foreach ($o as &$x) { $x['lines'] = rows('SELECT sku, title, options, qty, total FROM order_lines WHERE order_id=?', [$x['id']]); $x['address'] = unj($x['address']); unset($x['id']); } unset($x);
            header('Content-Type: application/json'); header('Content-Disposition: attachment; filename="my-data.json"'); echo json_encode(['profile' => array_intersect_key($c, array_flip(['name', 'email', 'phone', 'created_at'])), 'addresses' => rows('SELECT name,phone,line1,line2,city,region,postcode,country FROM addresses WHERE customer_id=?', [$id]), 'orders' => $o, 'reviews' => rows('SELECT product_id, rating, body, created_at FROM reviews WHERE customer_id=?', [$id]), 'points' => rows('SELECT kind, points, note, created_at FROM loyalty_ledger WHERE customer_id=?', [$id]), 'cart_reminders' => rows('SELECT status, consent_text, consent_at FROM cart_reminders WHERE email=?', [$c['email']]), 'newsletter' => row('SELECT status, consent_text, consent_at FROM subscribers WHERE email=?', [$c['email']])], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE); exit;
        case 'erase':
            if (!rate_ok("pw$id", 8, 900) || !password_verify((string)($_POST['current'] ?? ''), $c['password_hash'])) { $err['erase'] = t('account.wrong'); break; }
            customer_erase($id); $_SESSION = []; session_regenerate_id(true); flash(t('account.erased')); redirect(url('home'));
    }
}
render_page('account', ['title' => t('account.title'), 'noindex' => true, 'c' => $c, 'err' => $err, 'points' => loyalty_on() ? loyalty_balance($id) : null, 'ledger' => loyalty_on() ? rows('SELECT kind, points, note, created_at FROM loyalty_ledger WHERE customer_id=? AND is_test=? ORDER BY id DESC LIMIT 20', [$id, loyalty_test()]) : [], 'orders' => rows("SELECT * FROM orders WHERE customer_id=? ORDER BY id DESC LIMIT 50", [$id]), 'addrs' => rows('SELECT * FROM addresses WHERE customer_id=? ORDER BY id DESC', [$id]), 'wish' => ($w = col('SELECT product_id FROM wishlist WHERE customer_id=? ORDER BY created_at DESC', [$id])) ? products(['ids' => $w, 'limit' => 60]) : [],
    'dls' => rows("SELECT e.*, l.title, l.options FROM entitlements e JOIN order_lines l ON l.id=e.order_line_id WHERE e.customer_id=? AND e.revoked_at IS NULL ORDER BY e.id DESC", [$id])]);

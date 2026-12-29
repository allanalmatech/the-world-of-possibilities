<?php
define('IN_SUBFOLDER', 1); require dirname(__DIR__) . '/app/bootstrap.php';
$id = use_token('verify', input('t', '', 100));
if ($id) {   // only a proven address may claim earlier guest orders
    $c = row('SELECT * FROM customers WHERE id=?', [$id]); update('customers', ['email_verified_at' => now()], 'id=?', [$id]);
    q('UPDATE entitlements e JOIN orders o ON o.id=e.order_id SET e.customer_id=? WHERE o.email=? AND o.customer_id IS NULL', [$id, $c['email']]); q('UPDATE orders SET customer_id=? WHERE email=? AND customer_id IS NULL', [$id, $c['email']]);
    flash(t('account.verified'));
} else flash(t('news.bad_link'), 'error');
redirect(url('account/index'));
